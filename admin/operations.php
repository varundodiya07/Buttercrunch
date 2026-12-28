<?php
require_once __DIR__.'/../config/config.php';
require_admin();
require_once __DIR__.'/../includes/operations.php';
header('Cache-Control: no-store');
if(!bcq('SELECT id FROM admins WHERE id=?',[$_SESSION['admin_id']])->fetchColumn()){http_response_code(403);exit;}
date_default_timezone_set('Asia/Kolkata');
function esc($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function money($n){return '₹'.number_format((float)$n,2);}
function formStart($action,$id=0){
    echo '<form method="post"><input type="hidden" name="csrf" value="'.esc(get_csrf_token()).'"><input type="hidden" name="action" value="'.$action.'"><input type="hidden" name="id" value="'.(int)$id.'">';
}
$pages=['overview'=>'Sales overview','sales'=>'Order report','inventory'=>'Inventory','expiry'=>'Batch reminders','rank'=>'Product sales','clients'=>'Top customers','coupons'=>'Coupons','expenses'=>'Expenses','support'=>'Support desk','reviews'=>'Reviews','history'=>'Order timeline','audit'=>'Activity log'];
$view=$_GET['view']??'overview';
if(!is_string($view)||!isset($pages[$view])) $view='overview';
$today=date('Y-m-d');
$from=opDate($_GET['from']??null)?$_GET['from']:date('Y-m-d',strtotime('-29 days'));
$to=opDate($_GET['to']??null)?$_GET['to']:$today;
if($to<$from) [$from,$to]=[$to,$from];
$range=[$from.' 00:00:00',$to.' 23:59:59'];
$order=(int)($_GET['order']??0);
$flash=$_SESSION['ops_flash']??'';
unset($_SESSION['ops_flash']);
$error='';
try{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') opTables();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        opCheck(verify_csrf($_POST['csrf']??''),'Refresh to renew your session.');
        opCheck(in_array($_POST['action']??'',['stock','expense','coupon','ticket','toggle'],true));
        opApply($_POST);
        $_SESSION['ops_flash']='Changes saved.';
        header('Location: operations.php?'.http_build_query(compact('view','from','to')),true,303);exit;
    }
}catch(Throwable $ex){
    $error=$ex instanceof DomainException?$ex->getMessage():'Could not save. Check for duplicate codes and database permissions.';
}
$dated=in_array($view,['overview','sales','rank','clients','expenses','audit','reviews'])||($view==='history'&&!$order);
$delivered="o.order_status='Delivered' AND o.created_at BETWEEN ? AND ?";
try{
    $rows=match($view){
        'overview'=>bcq("SELECT DATE(o.created_at) AS Day, COUNT(*) AS Orders, SUM(o.total_amount) AS Sales FROM orders o WHERE $delivered GROUP BY DATE(o.created_at) ORDER BY Day DESC",$range),
        'sales'=>bcq("SELECT order_number AS Reference,created_at AS Placed,order_status AS Status,payment_method AS Method,discount AS Discount,total_amount AS Total FROM orders WHERE created_at BETWEEN ? AND ? ORDER BY id DESC",$range),
        'inventory'=>bcq("SELECT p.id,p.name AS Product,p.weight AS Pack,c.name AS Category,p.stock AS Units,CASE WHEN p.stock<=0 THEN 'Out' WHEN p.stock<=5 THEN 'Low' ELSE 'Available' END AS Availability FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.stock,p.name"),
        'expiry'=>bcq("SELECT b.batch AS Batch,p.name AS Product,b.units AS Received,b.expires AS Expiry,b.detail AS Note FROM bc_operations b LEFT JOIN products p ON p.id=b.ref_id WHERE b.kind='Stock' AND b.expires IS NOT NULL ORDER BY b.expires"),
        'rank'=>bcq("SELECT p.name AS Product,p.weight AS Pack,SUM(i.quantity) AS Units,SUM(i.price*i.quantity) AS Gross FROM order_items i JOIN orders o ON o.id=i.order_id JOIN products p ON p.id=i.product_id WHERE $delivered GROUP BY p.id,p.name,p.weight ORDER BY Units DESC",$range),
        'clients'=>bcq("SELECT u.id,u.name AS Customer,COUNT(*) AS Orders,SUM(o.total_amount) AS Sales FROM users u JOIN orders o ON o.user_id=u.id WHERE $delivered GROUP BY u.id,u.name ORDER BY Sales DESC",$range),
        'coupons'=>bcq('SELECT id,code AS Code,discount_percentage AS PercentOff,min_order_amount AS Minimum,expiry_date AS Expiry,status AS Status FROM coupons ORDER BY id DESC'),
        'expenses'=>bcq("SELECT recorded AS Recorded,detail AS Description,amount AS Cost FROM bc_operations WHERE kind='Expense' AND recorded BETWEEN ? AND ? ORDER BY id DESC",$range),
        'support'=>bcq("SELECT t.id,u.name AS Customer,t.category AS Category,t.subject AS Subject,t.status AS Status,t.updated_at AS Updated FROM bc_tickets t LEFT JOIN users u ON u.id=t.user_id ORDER BY t.updated_at DESC"),
        'reviews'=>bcq("SELECT p.name AS Product,r.rating AS Stars,r.comment AS Review,r.created_at AS Posted FROM reviews r JOIN products p ON p.id=r.product_id WHERE r.created_at BETWEEN ? AND ? ORDER BY r.rating,r.id DESC",$range),
        'history'=>bcq('SELECT o.order_number AS Reference,e.status AS Status,e.created_at AS Recorded FROM bc_order_events e JOIN orders o ON o.id=e.order_id WHERE '.($order?'e.order_id=?':'e.created_at BETWEEN ? AND ?').' ORDER BY e.id DESC',$order?[$order]:$range),
        'audit'=>bcq('SELECT b.recorded AS Recorded,a.name AS Admin,b.kind AS Action,b.ref_id AS Record,b.detail AS Details,b.units AS Units,b.amount AS Amount,b.batch AS Batch FROM bc_operations b LEFT JOIN admins a ON b.actor=a.id WHERE b.recorded BETWEEN ? AND ? ORDER BY b.id DESC',$range)
    };
    $rows=$rows->fetchAll(PDO::FETCH_ASSOC);
    if($view==='expiry') foreach($rows as $k=>$r){
        $days=(int)(new DateTime($today))->diff(new DateTime($r['Expiry']))->format('%r%a');
        $rows[$k]['Window']=$days<0?'Expired':($days===0?'Today':$days.' days');
    }
    if($view==='overview'){
        $sales=array_sum(array_column($rows,'Sales'));
        $count=array_sum(array_column($rows,'Orders'));
        $cost=bcq("SELECT SUM(amount) FROM bc_operations WHERE kind='Expense' AND recorded BETWEEN ? AND ?",$range)->fetchColumn();
        $peak=max([1,...array_column($rows,'Sales')]);
        $pending=bcq("SELECT COUNT(*) FROM orders WHERE order_status='Pending'")->fetchColumn();
        $low=bcq('SELECT COUNT(*) FROM products WHERE stock<=5')->fetchColumn();
        $due=bcq('SELECT COUNT(*) FROM bc_operations WHERE expires BETWEEN ? AND ?',[$today,date('Y-m-d',strtotime('+30 days'))])->fetchColumn();
    }
}catch(Throwable $ex){
    $rows=[];$error='Report unavailable. Check the selected database and required tables.';
}
if(isset($_GET['csv']) && !$error){
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=buttercrunch-$view.csv");
    $fp=fopen('php://output','w');fwrite($fp,"\xEF\xBB\xBF");
    if($rows) fputcsv($fp,array_keys($rows[0]),',','"','');
    foreach($rows as $r) fputcsv($fp,array_map(fn($x)=>!is_numeric($x)&&preg_match('/^\s*[=+@-]/',(string)$x)?"'".$x:$x,$r),',','"','');
    exit;
}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=esc($pages[$view])?> · ButterCrunch</title><link rel="stylesheet" href="operations.css">
<link rel="stylesheet" href="studio.css?v=5"><body class="bc ops"><?php require __DIR__."/shell.php"; ?><main><header><div><small>BUTTERCRUNCH &nbsp; / &nbsp; ADMIN</small><h1><?=$pages[$view]?></h1></div>
<a class="btn" href="?<?=esc(http_build_query(compact('view','from','to','order')+['csv'=>1]))?>">Export CSV</a></header>
<?php if($error||$flash): ?><p role="alert"><?=esc($error?:$flash)?></p><?php endif ?>
<?php if($dated): ?><form><input type="hidden" name="view" value="<?=$view?>"><label>From <input type="date" name="from" value="<?=$from?>"></label><label>Through <input type="date" name="to" value="<?=$to?>"></label><button>Apply</button><a href="?view=<?=$view?>&amp;from=<?=$today?>">Today</a><a href="?view=<?=$view?>">Last 30 days</a></form><?php endif ?>
<?php if($view==='overview'&&isset($due)): ?>
<div class="cards"><?php foreach(['Delivered sales'=>money($sales),'Delivered orders'=>$count,'Average order'=>money($count?$sales/$count:0),'Recorded expenses'=>money($cost)] as $label=>$value): ?><article><?=$label?><strong><?=$value?></strong></article><?php endforeach ?></div>
<div class="tasks"><a href="orders.php?status=Pending"><?=$pending?> pending orders ↗</a><a href="?view=inventory"><?=$low?> low or empty ↗</a><a href="?view=expiry"><?=$due?> batches due within 30 days ↗</a></div>
<h2>Delivered sales by order date</h2>
<?php elseif($view==='inventory'): ?>
<h2>Adjust stock</h2><p>Use a positive quantity for receipts or a negative quantity for losses. Batch and expiry are optional for receipts.</p>
<?php formStart('stock'); ?><select required name="id" aria-label="Product"><option value="">Select product</option><?php foreach($rows as $r): ?><option value="<?=$r['id']?>"><?=esc($r['Product'].' · '.$r['Pack'].' (#'.$r['id'].')')?></option><?php endforeach ?></select>
<input required type="number" name="units" placeholder="Quantity ±"><input name="note" required placeholder="Reason or supplier" maxlength="120"><input name="batch" placeholder="Batch number" maxlength="50"><label>Expiry <input type="date" min="<?=$today?>" name="expires"></label><button>Record change</button></form>
<?php elseif($view==='coupons'): formStart('coupon'); ?>
<input required name="code" placeholder="Coupon code" pattern="[A-Za-z0-9_\-]{3,40}"><input type="number" name="percent" required min=".01" step=".01" max="100" placeholder="Discount %"><input type="number" min="0" step=".01" name="amount" required placeholder="Minimum ₹"><label>Expiry <input type="date" name="expires" min="<?=$today?>" required></label><button>Create coupon</button></form>
<?php elseif($view==='expenses'): formStart('expense'); ?><input required name="note" placeholder="Expense description" maxlength="120"><input required name="amount" type="number" step=".01" min=".01" placeholder="Amount ₹"><button>Record today</button></form><h2>Total <?=money(array_sum(array_column($rows,'Cost')))?></h2>
<?php elseif($view==='expiry'): ?><p>Receipt dates only. Check remaining quantities physically. These reminders do not block checkout.</p>
<?php elseif($view==='history'): ?><p>Recorded status changes since activation. <?=$order?'Order #'.$order:''?></p>
<?php elseif(in_array($view,['rank','clients'])): ?><p>Delivered orders by order date. Product totals exclude order-level discounts.</p>
<?php endif ?>
<section><header><h2 id="total"><?=count($rows)?> <?=count($rows)===1?'record':'records'?></h2><input id="filter" type="search" placeholder="Search this report" aria-label="Search this report"></header>
<?php if(!$rows): ?><p>No records for this selection.</p><?php else: ?>
<div class="scroll"><table><thead><tr><?php foreach(array_keys($rows[0]) as $key): ?><th><?=esc($key)?></th><?php endforeach ?>
<?php if(in_array($view,['overview','support','coupons'])): ?><th><?=$view==='overview'?'Daily comparison':'Manage'?></th><?php endif ?></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr <?= $view==='support'?'id="ticket-'.(int)$r['id'].'"':'' ?>><?php foreach($r as $key=>$value): ?>
<td class="<?=in_array($value,['Out','Low','Expired','Today'],true)||($key==='Expiry'&&$value<=date('Y-m-d',strtotime('+30 days')))?'warn':''?>"><?=in_array($key,['Sales','Cost','Total','Gross','Minimum','Discount','Amount'])?money($value):esc($value)?></td>
<?php endforeach ?>
<?php if($view==='overview'): ?><td><meter min="0" max="<?=$peak?>" value="<?=$r['Sales']?>"></meter></td>
<?php elseif($view==='coupons'): ?><td><?php formStart('toggle',$r['id']); ?><button name="status" value="<?=$r['Status']==='active'?'inactive':'active'?>"><?=$r['Status']==='active'?'Pause':'Enable'?></button></form></td>
<?php elseif($view==='support'): ?><td><details><summary>Conversation</summary>
<?php foreach(bcq('SELECT admin_id,body,created_at FROM bc_ticket_messages WHERE ticket_id=? ORDER BY id',[$r['id']]) as $m): ?><p><?=$m['admin_id']?'Staff':'Customer'?> · <?=esc($m['created_at'])?><br><?=esc($m['body'])?></p><?php endforeach ?>
<?php formStart('ticket',$r['id']); ?><textarea name="note" required maxlength="120" placeholder="Reply"></textarea><select name="status"><option>In progress</option><option>Resolved</option><option>Open</option></select><button>Save reply</button></form></details></td><?php endif ?>
</tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<footer>ButterCrunch · CSV exports include the full selected report.</footer></main>
<script>
document.querySelector('#filter').oninput=function(){
 let count=0;
 for(const row of document.querySelectorAll('tbody tr')){
  row.hidden=!row.textContent.toLowerCase().includes(this.value.trim().toLowerCase());
  if(!row.hidden) count++;
 }
 document.querySelector('#total').textContent=count+' records';
};
</script></body></html>