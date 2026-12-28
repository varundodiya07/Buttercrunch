<?php
require_once __DIR__.'/../config/config.php';
require_admin();
require_once __DIR__.'/../includes/operations.php';
header('Cache-Control: no-store');
$actor=(int)$_SESSION['admin_id'];
if (!bcq("SELECT a.id FROM admins a JOIN bc_admin_access x ON x.admin_id=a.id WHERE a.id=? AND x.role='Super Admin'",[$actor])->fetchColumn()){
    http_response_code(403); exit('Payments requires Super Admin access.');
}
function moneyInr($amount){return '₹'.number_format((float)$amount,2);}
function payCents($n){return (int)round(100*(float)$n);}
function payEsc($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function paymentBalance($id){
    return bcq("SELECT COALESCE(SUM(CASE WHEN kind='Collection' THEN amount ELSE 0 END),0) collected,
      COALESCE(SUM(CASE WHEN kind='Refund' THEN amount ELSE 0 END),0) refunded,
      COALESCE(SUM(CASE WHEN kind='Settlement' THEN amount ELSE 0 END),0) settled FROM bc_payment_events WHERE order_id=?",[$id])->fetch(PDO::FETCH_ASSOC);
}
$oid=(int)($_POST['order']??$_GET['order']??0);
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
    bcCheck(verify_csrf($_POST['csrf']??'') && isset($_POST['confirmed']),'Confirm the entry and refresh if your session expired.');
    $kind=$_POST['kind']??'';
    $receipt=trim($_POST['receipt']??'');
    $memo=trim($_POST['memo']??'');
    $token=$_POST['token']??'';
    $amount=trim($_POST['amount']??'');
    $rid=(int)($_POST['request']??0);
    bcCheck(in_array($kind,['Collection','Refund','Settlement'],true) && preg_match('/^[a-f0-9]{32}$/D',$token),'Invalid action.');
    bcCheck(preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]{2,79}$~D',$receipt),'Enter a unique receipt reference of 3–80 characters.');
    bcCheck(preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$amount) && payCents($amount)>0,'Enter a positive amount with up to two decimal places.');
    bcCheck(mb_strlen($memo)<=255 && ($kind!=='Refund'||$memo!==''),'A refund reason is required. Limit notes to 255 characters.');
    $pdo->beginTransaction();
    $o=bcq('SELECT * FROM orders WHERE id=? FOR UPDATE',[$oid])->fetch(PDO::FETCH_ASSOC);
    bcCheck($o && ($o['payment_method']==='COD' || ($o['payment_method']==='UPI' && $kind==='Refund')),'Only recorded UPI credits may be refunded.');
    $b=paymentBalance($oid);
    $received=payCents($b['collected']);
    $remaining=$received-payCents($b['refunded']);
    $value=payCents($amount);
    if($kind==='Collection'){
        bcCheck(!$received && $o['payment_status']==='Pending' && $o['order_status']==='Delivered' && $value===payCents($o['total_amount']),'Only the full unpaid balance of a delivered COD order can be recorded.');
        bcq("UPDATE orders SET payment_status='Paid',payment_reference=? WHERE id=?",[$receipt,$oid]);
    }elseif($kind==='Refund'){
        bcCheck($value<=$remaining,'Refund exceeds the remaining collected amount.');
        if($rid){
            $req=bcq("SELECT * FROM bc_order_requests WHERE id=? AND order_id=? AND user_id=? AND status='Approved' FOR UPDATE",[$rid,$oid,$o['user_id']])->fetch();
            bcCheck($req && (!payCents($req['refund_amount']) || payCents($req['refund_amount'])===$value),'Check the approved request and amount.');
            bcq("UPDATE bc_order_requests SET status='Refunded', refund_amount=? WHERE id=?",[$amount,$rid]);
        }
        bcq('UPDATE orders SET payment_status=? WHERE id=?',[$value===$remaining?'Refunded':'Partially refunded',$oid]);
    }else{
        bcCheck($value<=$received-payCents($b['settled']),'Settlement exceeds unremitted COD collections.');
    }
    bcq('INSERT INTO bc_payment_events(order_id,kind,amount,receipt,memo,actor,request_id,token,recorded_at) VALUES(?,?,?,?,?,?,?,?,?)',
      [$oid,$kind,$amount,$receipt,$memo,$actor,$kind==='Refund' && $rid?$rid:null,$token,(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s')]);
    opLog('Payment',$oid,$kind.' · '.$receipt,0,$kind==='Refund'?-$amount:$amount);
    if($kind!=='Settlement')bc_notify_user($o['user_id'],$kind.' recorded',$o['order_number'].' · '.moneyInr($amount),'orders.php?ord='.urlencode($o['order_number']));
    $pdo->commit();
    $_SESSION['pay_msg']=$kind.' recorded for '.moneyInr($amount).'.';
 }catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    $_SESSION['pay_msg']=$e instanceof DomainException?$e->getMessage():($e->getCode()==23000?'Duplicate entry or reference. No change made.':'Unable to save. No change made.');
 }
 header('Location: payments.php?order='.$oid, true,303);exit;
}
$tabs=['all'=>'Overview','due'=>'COD due','paid'=>'Paid','refund'=>'Refunds','settle'=>'Settlements','ledger'=>'Transactions','methods'=>'Payment methods'];
$tab=$_GET['tab']??'all';
if(!isset($tabs[$tab]))$tab='all';
$flash=$_SESSION['pay_msg']??'';unset($_SESSION['pay_msg']);
$summary=bcq("SELECT COALESCE(SUM(CASE WHEN kind='Collection' THEN amount ELSE 0 END),0) gross,COALESCE(SUM(CASE WHEN kind='Refund' THEN amount ELSE 0 END),0) refunds,COALESCE(SUM(CASE WHEN kind='Settlement' THEN amount ELSE 0 END),0) banked,COALESCE(SUM(CASE WHEN kind='Collection' AND order_id IN (SELECT id FROM orders WHERE payment_method='COD') THEN amount ELSE 0 END),0) cash_collected FROM bc_payment_events")->fetch();
$due="o.payment_method='COD' AND o.order_status='Delivered' AND o.payment_status='Pending'";
$outstanding=bcq("SELECT COUNT(*) qty,COALESCE(SUM(total_amount),0) due FROM orders o WHERE $due")->fetch();
$log=$tab==='ledger';
$filter=['all'=>'1','due'=>$due,'paid'=>"o.payment_status='Paid'",'refund'=>"(b.refunded>0 OR EXISTS(SELECT 1 FROM bc_order_requests r WHERE r.order_id=o.id AND r.status IN ('Pending','Approved')) OR b.collected>b.refunded)",'settle'=>"b.collected>0 AND o.payment_method='COD'",'ledger'=>'1','methods'=>'1'];
$from=$log?'bc_payment_events e JOIN orders o ON o.id=e.order_id LEFT JOIN admins a ON a.id=e.actor':"orders o LEFT JOIN (SELECT order_id,SUM(CASE WHEN kind='Collection' THEN amount ELSE 0 END) collected,SUM(CASE WHEN kind='Refund' THEN amount ELSE 0 END) refunded,SUM(CASE WHEN kind='Settlement' THEN amount ELSE 0 END) settled FROM bc_payment_events GROUP BY order_id) b ON b.order_id=o.id";
$cols=$log?'e.recorded_at,o.order_number,e.kind,e.amount,e.receipt,e.memo,COALESCE(a.name,\'Merchant API\') AS administrator':"o.created_at,o.order_number,o.payment_method,o.order_status,CASE WHEN o.order_status='Cancelled' AND o.payment_status='Pending' THEN 'No payment due' ELSE o.payment_status END payment,o.total_amount,COALESCE(b.refunded,0) refunded,COALESCE(b.settled,0) settled";
$stamp=$log?'e.recorded_at':'o.created_at';
$where=$filter[$tab];$args=[];
$q=trim((string)($_GET['q']??''));
if($q!==''){
 $where.=' AND (o.order_number LIKE ? OR '.($log?'e.receipt LIKE ?':'EXISTS(SELECT 1 FROM bc_payment_events p WHERE p.order_id=o.id AND p.receipt LIKE ?) ').')';
 $args=['%'.$q.'%','%'.$q.'%'];
}
foreach(['from'=>'>=','to'=>'<='] as $k=>$op)if(opDate($_GET[$k]??'')){$where.=" AND DATE($stamp) $op ?";$args[]=$_GET[$k];}
$query="SELECT o.id,$cols FROM $from WHERE $where ORDER BY $stamp DESC,".($log?'e.id':'o.id').' DESC';
if(isset($_GET['csv'])){
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="payments-'.$tab.'.csv"');
 $fp=fopen('php://output','w');fwrite($fp,"\xEF\xBB\xBF");
 $stmt=bcq($query,$args);$first=true;
 while($row=$stmt->fetch(PDO::FETCH_ASSOC)){
    if($first)fputcsv($fp,array_keys($row),',','"','');
    $first=false;
    foreach($row as &$v)if(preg_match('/^\s*[=+@-]/',(string)$v))$v="'".$v;
    unset($v);fputcsv($fp,$row,',','"','');
 }exit;
}
$page=max(1,min(100000,(int)($_GET['page']??1)));
$rows=bcq($query.' LIMIT 31 OFFSET '.(($page-1)*30),$args)->fetchAll(PDO::FETCH_ASSOC);
$o=$oid?bcq('SELECT * FROM orders WHERE id=?',[$oid])->fetch(PDO::FETCH_ASSOC):null;
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payments · ButterCrunch</title><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="payments.css"></head>
<body class="bc"><?php require __DIR__.'/shell.php';?>
<main class="pay">
<small>WORKSPACE &nbsp; / &nbsp; FINANCE</small>
<div class="row"><h1>Payments</h1><a class="btn" href="upi.php">UPI &amp; COD →</a><!-- BC-UPI7 --><span>INR &nbsp; · &nbsp; All-time totals</span></div>
<div class="metrics">
<?php foreach(['COD due · '.$outstanding['qty'].' delivered'=>$outstanding['due'],'Collected'=>$summary['gross'],'Refunded'=>$summary['refunds'],'Net collected'=>$summary['gross']-$summary['refunds'],'Awaiting remittance'=>$summary['cash_collected']-$summary['banked']] as $title=>$amount):?>
<a href="?tab=<?=str_starts_with($title,'COD')?'due':($title==='Refunded'?'refund':($title==='Awaiting remittance'?'settle':'ledger'))?>"><?=$title?><strong><?=moneyInr($amount)?></strong></a>
<?php endforeach?></div>
<nav aria-label="Payment sections"><?php foreach($tabs as $key=>$name):?><a href="?tab=<?=$key?>" <?=!$oid && $tab===$key?'aria-current="page"':''?>><?=$name?></a><?php endforeach?></nav>
<?php if($flash):?><p role="status"><?=payEsc($flash)?></p><?php endif?>
<?php if($o):
$b=paymentBalance($oid);$balance=round($b['collected']-$b['refunded'],2);$unsettled=round($b['collected']-$b['settled'],2);
$requests=bcq("SELECT id,status,request_type,refund_amount FROM bc_order_requests WHERE order_id=? ORDER BY id DESC",[$oid])->fetchAll(PDO::FETCH_ASSOC);?>
<section><div class="row"><h2><?=payEsc($o['order_number'])?> · <?=moneyInr($o['total_amount'])?></h2><a href="?tab=all">All orders →</a></div>
<p><?=payEsc($o['payment_method'].' · '.$o['order_status'].' · '.($o['order_status']==='Cancelled' && $o['payment_status']==='Pending'?'No payment due':$o['payment_status']))?></p>
<p>Collected <?=moneyInr($b['collected'])?> &nbsp; / &nbsp; Refunded <?=moneyInr($b['refunded'])?> &nbsp; / &nbsp; Remitted <?=moneyInr($b['settled'])?></p>
<?php if($gap=bcUnitemizedPaise($o)): ?>
<p role="note"><strong>Unitemized difference <?=moneyInr($gap/100)?></strong> · Check the original invoice. The recorded total has not been adjusted.</p>
<?php endif ?>
<div id="refund-request">
<?php if($balance<=0 && array_filter($requests,static fn($r)=>$r['status']==='Approved' && ($r['refund_amount']>0 || $r['request_type']==='refund'))): ?>
<p role="note"><strong>Refund on hold.</strong> <?= $b['collected']>0?'No refundable balance remains.':'No collection is recorded for this order.'?> Check the original receipt and ledger before taking action.</p>
<?php endif ?>
<?php foreach($requests as $r):?><p>Request #<?=$r['id']?> · <?=payEsc($r['request_type'].' · '.$r['status'])?> · <?=moneyInr($r['refund_amount'])?></p><?php endforeach?></div>
<p>Record only completed payments. These entries do not transfer money. Never enter card numbers, PINs or passwords.</p>
<?php $actions=[];
if($o['payment_method']==='COD'){
 if($o['order_status']==='Delivered' && $o['payment_status']==='Pending' && payCents($b['collected'])===0)$actions['Collection']=$o['total_amount'];
 if($balance>0)$actions['Refund']=$balance;
 if($unsettled>0)$actions['Settlement']=$unsettled;
}
if($o['payment_method']==='UPI' && $balance>0)$actions['Refund']=$balance;
if($o['payment_method']==='UPI'):?><a href="upi.php?order=<?=$oid?>">UPI verification details →</a><?php endif;
if(!$actions):?><p>No ledger action available. For UPI, check payment details. COD collection requires delivery.</p><?php endif?>
<?php foreach($actions as $kind=>$max):?>
<details><summary>Record <?=strtolower($kind)?> · <?=moneyInr($max)?> available</summary>
<form method="post" class="entry">
<input type="hidden" name="order" value="<?=$oid?>"><input type="hidden" name="kind" value="<?=$kind?>">
<input type="hidden" name="csrf" value="<?=get_csrf_token()?>"><input type="hidden" name="token" value="<?=bin2hex(random_bytes(16))?>">
<?php if($kind==='Refund'):?><label>Approved request<select name="request"><option value="0">Direct refund</option>
<?php foreach($requests as $r)if($r['status']==='Approved'):?><option value="<?=$r['id']?>" <?= (int)($_GET['request']??0)===(int)$r['id']?'selected':'' ?>>#<?=$r['id']?> · <?=moneyInr($r['refund_amount'])?></option><?php endif?></select></label><?php endif?>
<label>Amount (₹)<input type="number" name="amount" step=".01" min=".01" max="<?=$max?>" <?=$kind==='Collection'?'readonly value="'.$max.'"':''?> required></label>
<label>Unique receipt / reference<input name="receipt" required minlength="3" maxlength="80"></label>
<label><?=$kind==='Refund'?'Refund reason':'Notes'?><input name="memo" maxlength="255" <?=$kind==='Refund'?'required':''?>></label>
<label><input type="checkbox" name="confirmed" required> I verified the amount and receipt</label>
<button>Record <?=strtolower($kind)?></button></form></details>
<?php endforeach?>
<h3>Payment history</h3>
<?php $events=bcq('SELECT * FROM bc_payment_events WHERE order_id=? ORDER BY id DESC',[$oid])->fetchAll(PDO::FETCH_ASSOC);
if(!$events)echo '<p>No entries yet.</p>';
foreach($events as $e):?><p><?=payEsc(implode(' · ',[$e['recorded_at'],$e['kind'],moneyInr($e['amount']),$e['receipt'],$e['memo'],'Admin #'.$e['actor']]))?></p><?php endforeach?></section>
<?php elseif($tab==='methods'):?>
<section><h2>UPI &amp; cash on delivery</h2>
<p>Set the receiving account, choose bank review or merchant verification and control COD availability.</p>
<a class="btn" href="upi.php?tab=settings">Locked payment settings →</a> <a class="btn" href="connections.php?section=pins">Delivery PIN limits →</a></section><?php else:?>
<section><div class="row"><h2><?=$tab==='all'?'All orders':$tabs[$tab]?></h2><a class="btn" href="?<?=payEsc(http_build_query(['csv'=>1]+$_GET))?>">↓ Export CSV</a></div>
<?php if($tab==='settle'):?><p>Record gross COD remittances received from delivery partners. Customer refunds are tracked separately.</p>
<?php elseif($tab==='refund'):?><p>Review customer requests and record completed full or partial refunds against collected orders.</p>
<?php elseif($tab==='due'):?><p>Only delivered orders awaiting cash confirmation appear here.</p><?php endif?>
<form class="entry"><input type="hidden" name="tab" value="<?=$tab?>"><label>Order or reference<input name="q" value="<?=payEsc($q)?>" placeholder="Search payments"></label>
<?php foreach(['from','to'] as $k):?><label><?=$log?'Transaction':'Order'?> <?=$k?><input type="date" name="<?=$k?>" value="<?=payEsc($_GET[$k]??'')?>"></label><?php endforeach?>
<button>Apply filters</button><a href="?tab=<?=$tab?>">Clear</a></form>
<?php if(!$rows):?><p>No matching records.</p><?php else:?>
<div class="tablewrap"><table><thead><tr><th>Order</th><?php foreach(array_keys($rows[0]) as $k)if(!in_array($k,['id','order_number'])):?><th><?=ucwords(str_replace('_',' ',$k))?></th><?php endif?></tr></thead>
<tbody><?php foreach(array_slice($rows,0,30) as $r):?><tr><td><a href="?order=<?=$r['id']?>"><?=payEsc($r['order_number'])?> ↗</a></td>
<?php foreach($r as $k=>$v)if(!in_array($k,['id','order_number'])):?><td><?=in_array($k,['total_amount','refunded','settled','amount'])?moneyInr($v):payEsc($v)?></td><?php endif?></tr><?php endforeach?></tbody></table></div>
<?php foreach([-1=>'Previous',1=>'Next'] as $step=>$label)if($step<0?$page>1:count($rows)>30):?><a href="?<?=payEsc(http_build_query(['page'=>$page+$step]+$_GET))?>"><?=$label?> </a><?php endif;endif?></section>
<?php endif?></main></body></html>
