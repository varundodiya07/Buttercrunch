<?php
if (!defined('SITE_NAME')) { http_response_code(404); exit; }
require_admin();
$workRole = bcq("SELECT COALESCE(x.role,'') FROM admins a LEFT JOIN bc_admin_access x ON x.admin_id=a.id WHERE a.id=?",[(int)$_SESSION['admin_id']])->fetchColumn();
if ($workRole === false) { http_response_code(403); exit; }

// Keys and SQL fragments are internal. Never interpolate a request parameter into SQL.
$work = [
 'orders'=>['New orders','Open order',"o.id, o.order_number AS title, CONCAT(o.payment_method,' · ',o.payment_status) AS detail, o.created_at AS stamp",
    "orders o WHERE o.order_status='Pending' AND (o.payment_method='COD' OR o.payment_status='Paid')"],
 'dispatch'=>['Processing','Track order',"o.id, o.order_number AS title, o.fulfillment_stage AS detail, o.created_at AS stamp",
    "orders o WHERE o.order_status='Processing'"],
 'shipped'=>['In transit','Update tracking',"o.id, o.order_number AS title, o.fulfillment_stage AS detail, o.created_at AS stamp",
    "orders o WHERE o.order_status='Shipped'"],
 'requests'=>['Returns & issues','Review request',"r.id,o.order_number AS title,r.request_type AS detail,r.created_at AS stamp",
    "bc_order_requests r JOIN orders o ON o.id=r.order_id WHERE r.status='Pending'"],
 'tickets'=>['Support tickets','Reply',"id,subject AS title,CONCAT(category,' · ',status) AS detail,updated_at AS stamp",
    "bc_tickets WHERE status IN ('Open','In progress')"],
 'questions'=>['Product questions','Answer',"q.id,p.name AS title,q.question AS detail,q.created_at AS stamp",
    "bc_product_qa q JOIN products p ON p.id=q.product_id WHERE COALESCE(TRIM(q.answer),'')=''"],
 'reviews'=>['Flagged reviews','Moderate',"r.id,p.name AS title,r.comment AS detail,r.created_at AS stamp",
    "reviews r JOIN products p ON p.id=r.product_id WHERE r.status='flagged'"],
 'contact'=>['Unread messages','Read message',"id,subject AS title,name AS detail,created_at AS stamp",
    "contact_messages WHERE status='Unread'"],
 'stock'=>['Low stock','Check product',"id,name AS title,CONCAT(stock,' left · ',COALESCE(weight,'')) AS detail,NULL AS stamp",
    "products WHERE stock<=5"],
 'packs'=>['Low pack stock','Check packs',"v.id,p.name AS title,CONCAT(v.label,' · ',v.stock,' left') AS detail,NULL AS stamp",
    "product_variants v JOIN products p ON p.id=v.product_id WHERE v.stock<=5"]
];
if ($workRole==='Super Admin') {
 $work += [
  'upi'=>['UPI review','Verify receipt',"i.order_id AS id,o.order_number AS title,i.state AS detail,i.updated_at AS stamp",
   "bc_upi_intents i JOIN orders o ON o.id=i.order_id WHERE i.state IN ('Review','Exception') AND o.order_status<>'Cancelled'"],
  'cod'=>['COD to collect','Check payment',"id,order_number AS title,CONCAT('₹',FORMAT(total_amount,2),' · Delivered') AS detail,created_at AS stamp",
   "orders WHERE order_status='Delivered' AND payment_method='COD' AND payment_status='Pending'"],
  'refunds'=>['Approved refunds','Review payment',"r.id,r.order_id,o.order_number AS title,CONCAT('Request #',r.id,' · ',r.request_type,IF(EXISTS(SELECT 1 FROM bc_payment_events c WHERE c.order_id=r.order_id AND c.kind='Collection'),' · ',' · No collection recorded · '),IF(r.refund_amount>0,CONCAT('₹',FORMAT(r.refund_amount,2)),'Amount to confirm')) AS detail,r.updated_at AS stamp",
   "bc_order_requests r JOIN orders o ON o.id=r.order_id WHERE r.status='Approved' AND (r.refund_amount>0 OR r.request_type='refund') AND NOT EXISTS (SELECT 1 FROM bc_payment_events e WHERE e.request_id=r.id AND e.kind='Refund')"],
  'balance'=>['Total differences','Inspect ledger',"id,order_number AS title,CONCAT('Unitemized ₹',FORMAT(total_amount-subtotal+discount-shipping_fee-gift_wrap_fee,2)) AS detail,created_at AS stamp",
   "orders WHERE total_amount<>subtotal-discount+shipping_fee+gift_wrap_fee"]
 ];
}
$workQueries=[];
foreach ($work as $key=>$spec) $workQueries[]="SELECT '$key' AS work_key,COUNT(*) AS qty FROM ".$spec[3];
$workCounts=bcq(implode(' UNION ALL ',$workQueries))->fetchAll(PDO::FETCH_KEY_PAIR);
function workLink(string $key,array $row):string {
 $id=(int)$row['id'];
 return match($key){
   'dispatch','shipped'=>'storefront.php?focus=tracking&item='.$id.'#tracking',
   'orders'=>'orders.php?search='.rawurlencode($row['title']),
   'stock'=>'products.php?search='.rawurlencode($row['title']),
   'packs'=>'connections.php?section=packs#pack-'.$id,
   'contact'=>'connections.php?section=contact#contact-'.$id,
   'tickets'=>'operations.php?view=support#ticket-'.$id,
   'questions','reviews','requests'=>'storefront.php?focus='.$key.'&item='.$id.'#'.$key.'-'.$id,
   'upi'=>'upi.php?order='.$id,
   'refunds'=>'payments.php?order='.(int)$row['order_id'].'&request='.$id.'#refund-request',
   'balance','cod'=>'payments.php?order='.$id
 };
}
