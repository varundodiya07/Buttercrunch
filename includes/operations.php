<?php
function opDate($date){
    return is_string($date) && preg_match('/^\d{4}-\d\d-\d\d$/D',$date)
        && checkdate((int)substr($date,5,2),(int)substr($date,8),(int)$date);
}
function opTables(){
    global $pdo;
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql') { bcq('SELECT 1 FROM bc_operations LIMIT 0'); bcq('SELECT 1 FROM bc_order_events LIMIT 0'); return; }

    bcq("CREATE TABLE IF NOT EXISTS bc_operations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, actor INT NOT NULL, kind VARCHAR(30) NOT NULL,
        ref_id INT NOT NULL, detail VARCHAR(500) NOT NULL, units INT NOT NULL DEFAULT 0,
        amount DECIMAL(12,2) NOT NULL DEFAULT 0, batch VARCHAR(50), expires DATE,
        recorded DATETIME NOT NULL, INDEX(kind, recorded), INDEX(expires)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    bcq("CREATE TABLE IF NOT EXISTS bc_order_events (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, status VARCHAR(32) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function opLog($kind,$id,$detail,$units=0,$amount=0,$batch=null,$expires=null){
    bcq('INSERT INTO bc_operations(actor,kind,ref_id,detail,units,amount,batch,expires,recorded)
         VALUES(?,?,?,?,?,?,?,?,?)',[$_SESSION['admin_id'],$kind,$id,$detail,$units,$amount,$batch,$expires,
         (new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s')]);
}
function opCheck($ok,$message='Please check the submitted values.'){
    if(!$ok) throw new DomainException($message);
}
function opApply($input){
    global $pdo;
    $id=(int)($input['id']??0);
    $action=$input['action']??'';
    $note=trim($input['note']??'');
    $amount=$input['amount']??'0';
    $date=$input['expires']??'';
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $lock=in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME),['mysql','pgsql'],true)?' FOR UPDATE':'';
    opCheck(strlen($note)<=360 && preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$amount));
    $pdo->beginTransaction();
    try {
        switch($action){
        case 'order':
            $ordRow=bcq('SELECT * FROM orders WHERE id=?'.$lock,[$id])->fetch(PDO::FETCH_ASSOC);
            $old=$ordRow['order_status']??false;
            $next=$input['status']??'';
            $steps=['Pending'=>['Processing','Cancelled'],'Processing'=>['Shipped','Cancelled'],'Shipped'=>['Delivered']];
            opCheck(in_array($next,$steps[$old]??[],true),'Refresh the order and choose the next valid step.');
            if($next!=='Cancelled') bcRequireDispatchCredit($ordRow);
            if($next==='Cancelled'){
                bcRestoreOrder($id);
            }
            bcq('UPDATE orders SET order_status=?,fulfillment_stage=? WHERE id=?',[$next,$next,$id]);
            bcq('INSERT INTO bc_order_events(order_id,status,note,actor_type) VALUES(?,?,?,?)',[$id,$next,"Updated by bakery admin",'admin']);
            if(function_exists('bc_notify_user') && !empty($ordRow['user_id'])){
                bc_notify_user((int)$ordRow['user_id'],"Order {$ordRow['order_number']} Updated","Your order status is now: {$next}.","orders.php?ord=".urlencode($ordRow['order_number']));
            }
            opLog('Order',$id,"$old → $next");
            break;
        case 'stock':
            $qty=filter_var($input['units']??0,FILTER_VALIDATE_INT);
            $batch=trim($input['batch']??'');
            opCheck($qty && abs($qty)<=1000000 && $note!=='' && strlen($batch)<=50);
            opCheck(($date==='' && $batch==='') || ($batch!=='' && opDate($date) && $date>=$today && $qty>0),'Supply both a batch and a valid expiry for receipts, or leave both blank.');
            opCheck(bcq('UPDATE products SET stock=stock+? WHERE id=? AND stock+? >= 0',[$qty,$id,$qty])->rowCount(),'Check available stock.');
            opLog('Stock',$id,$note,$qty,0,$batch?:null,$date?:null);
            break;
        case 'expense':
            opCheck($note!=='' && $amount>0);
            opLog('Expense',0,$note,0,$amount);
            break;
        case 'coupon':
            $code=strtoupper(trim($input['code']??''));
            $pct=$input['percent']??'';
            opCheck(preg_match('/^[A-Z0-9_-]{3,40}$/D',$code) && preg_match('/^\d{1,3}(\.\d{1,2})?$/D',$pct)
                && $pct>0 && $pct<=100 && opDate($date) && $date>=$today);
            $couponStmt=bcq("INSERT INTO coupons(code,discount_percentage,min_order_amount,expiry_date,status) VALUES(?,?,?,?,'active')" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? ' RETURNING id' : ''),[$code,$pct,$amount,$date]);
            opLog('Coupon',($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? $couponStmt->fetchColumn() : $pdo->lastInsertId()),"$code · $pct% off");
            break;
        case 'toggle':
            $status=$input['status']??'';
            opCheck(in_array($status,['active','inactive'],true));
            opCheck(bcq('UPDATE coupons SET status=? WHERE id=? AND status<>?',[$status,$id,$status])->rowCount());
            opLog('Coupon',$id,$status);
            break;
        case 'ticket':
            $status=$input['status']??'';
            opCheck(in_array($status,['Open','In progress','Resolved'],true) && $note!=='');
            opCheck(bcq('SELECT id FROM bc_tickets WHERE id=?'.$lock,[$id])->fetchColumn());
            bcq('INSERT INTO bc_ticket_messages(ticket_id,admin_id,body) VALUES(?,?,?)',[$id,$_SESSION['admin_id'],$note]);
            bcq('UPDATE bc_tickets SET status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$status,$id]);
            bc_notify_user((int)bcq("SELECT user_id FROM bc_tickets WHERE id=?",[$id])->fetchColumn(),"Support reply","Your ticket #$id was updated.","account.php?tab=support");
            opLog('Ticket',$id,$status);
            break;
        default: throw new DomainException('Unknown action.');
        }
        $pdo->commit();
    } catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}