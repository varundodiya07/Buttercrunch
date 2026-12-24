<?php
// Call only in a transaction after locking the parent order.
function bcRestoreOrder(int $id): void {
    foreach(bcq('SELECT product_id,variant_id,quantity FROM order_items WHERE order_id=? ORDER BY product_id,variant_id',[$id])->fetchAll() as $item){
        $qty=(int)$item['quantity'];
        if($qty<=0 || !bcq('UPDATE products SET stock=stock+? WHERE id=?',[$qty,$item['product_id']])->rowCount())
            throw new DomainException('Cannot restore stock for this order.');
        if($item['variant_id'] && !bcq('UPDATE product_variants SET stock=stock+? WHERE product_id=? AND id=?',[$qty,$item['product_id'],$item['variant_id']])->rowCount())
            throw new DomainException('Pack unavailable. Check the product before cancelling.');
    }
    bcq("INSERT INTO bc_loyalty_points (user_id,order_id,points,type,description,expires_at)
        SELECT user_id,order_id,-points,'adjust','Order cancelled',expires_at FROM bc_loyalty_points
        WHERE order_id=? AND type='earn'",[$id]);
}
function bcUpdateTracking(int $id,string $stage,string $courier,string $tracking):void {
    global $pdo;
    $states=['Order Placed'=>'Pending','Confirmed'=>'Processing','Processing'=>'Processing','Packed'=>'Processing','Ready to Dispatch'=>'Processing','Shipped'=>'Shipped','In Transit'=>'Shipped','Out for Delivery'=>'Shipped','Delivered'=>'Delivered'];
    $keys=array_keys($states);
    bcCheck(isset($states[$stage]) && mb_strlen($courier)<=80 && mb_strlen($tracking)<=80,'Check tracking details.');
    $pdo->beginTransaction();
    try{
        $row=bcq('SELECT * FROM orders WHERE id=? FOR UPDATE',[$id])->fetch();
        bcCheck($row && !in_array($row['order_status'],['Cancelled','Delivered'],true),'Order is closed or unavailable.');
        $last=max((int)array_search($row['fulfillment_stage'],$keys,true),$row['order_status']==='Shipped'?5:($row['order_status']==='Processing'?1:0));
        bcCheck(array_search($stage,$keys,true)>=$last,'Tracking cannot move backwards.');
        $courier=$courier?:$row['courier_name'];
        $tracking=$tracking?:$row['tracking_number'];
        bcq('UPDATE orders SET order_status=?,fulfillment_stage=?,courier_name=?,tracking_number=? WHERE id=?',[$states[$stage],$stage,$courier,$tracking,$id]);
        bcq("INSERT INTO bc_order_events(order_id,status,note,actor_type) VALUES(?,?,?,'admin')",[$id,$stage,trim("$courier $tracking")]);
        bc_notify_user($row['user_id'],'Order '.$row['order_number'],$stage,'orders.php?ord='.urlencode($row['order_number']));
        $pdo->commit();
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
