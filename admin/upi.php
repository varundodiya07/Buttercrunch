<?php
require_once __DIR__.'/../config/config.php';
require_admin();
require_once __DIR__.'/../includes/bcup.php';
require_once __DIR__.'/../includes/bcup-provider.php';
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$admin=(int)$_SESSION['admin_id'];
if(!upAdmin($admin)){http_response_code(403);exit('Super Admin required.');}
if(isset($_GET['proof'])){
    $proof=upOne('SELECT evidence,order_id FROM bc_upi_claims WHERE id=?',[(int)$_GET['proof']]);
    if(empty($proof['evidence'])){http_response_code(404);exit;}
    upLog($admin,$proof['order_id'],'Proof viewed','Claim #'.(int)$_GET['proof']);
    header('Content-Type: image/jpeg');header("Content-Security-Policy: default-src 'none'; sandbox");
    echo $proof['evidence'];exit;
}
$tab=$_GET['tab']??'orders';
$tabs=['orders'=>'UPI orders','review'=>'Needs review','settings'=>'QR & COD settings','history'=>'Activity'];
if(!isset($tabs[$tab]))$tab='orders';
$oid=(int)($_POST['order_id']??$_GET['order']??0);
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        upNeed(verify_csrf($_POST['csrf']??''),'Reload the page and try again.');
        $action=$_POST['action']??'';
        if($action==='save'){
            upSettings($admin,$_POST);
            $message='Payment settings updated. Changes are locked again.';
        }elseif($action==='check'){
            upPoll($oid,null);$message='Status checked. Only a verified credit marks an order paid.';
        }else{
            upReview($admin,$oid,$_POST);
            $message=$action==='approve'?'Bank credit recorded.':'Customer notified of rejection.';
        }
        $_SESSION['up_admin']=['notice',$message];
    }catch(Throwable $e){$_SESSION['up_admin']=['alert',upFailure($e)];}
    header('Location: upi.php?tab='.$tab.($oid?'&order='.$oid:''),true,303);exit;
}
$cfg=upCfg();
$flash=$_SESSION['up_admin']??null;unset($_SESSION['up_admin']);
$stats=upOne("SELECT COUNT(*) n,SUM(CASE WHEN state IS NULL THEN NULL WHEN state='Review' THEN 1 ELSE 0 END) pending,SUM(CASE WHEN state IS NULL THEN NULL WHEN state='Exception' THEN 1 ELSE 0 END) issues FROM bc_upi_intents");
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>UPI &amp; COD · ButterCrunch</title><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="../assets/bcup/pay.css"></head>
<body class="bc"><?php require __DIR__.'/shell.php';?>
<main class="up desk">
<header><div><span class="kicker">Payments / Merchant desk</span><h1>UPI &amp; COD</h1></div><a class="sub" href="payments.php">All payments →</a></header>
<div class="metrics">
<a href="?tab=settings">UPI channel<strong><?=upH(['manual'=>'Bank review','auto'=>'Merchant API','off'=>'Off'][$cfg['channel']])?></strong></a>
<a href="connections.php?section=pins">Cash on delivery<strong><?=$cfg['cod_enabled']?'By PIN':'Off'?></strong></a>
<a href="?tab=review">Awaiting review<strong><?=(int)$stats['pending']?></strong></a>
<a href="?tab=review">Late credits<strong><?=(int)$stats['issues']?></strong></a>
</div>
<nav><?php foreach($tabs as $key=>$name):?><a class="<?=$tab===$key?'primary':'sub'?>" href="?tab=<?=$key?>"><?=$name?></a><?php endforeach?></nav>
<?php if($flash):?><p role="<?=upH($flash[0])?>"><?=upH($flash[1])?></p><?php endif?>
<?php if($tab==='settings'):?>
<div class="split">
<section class="paper">
<div class="line"><h2>Receiving account</h2><span class="badge">Locked · v<?=(int)$cfg['revision']?></span></div>
<p>Only a Super Admin can change where customers pay. Existing orders keep the original recipient.</p>
<div class="info"><strong><?=upH($cfg['merchant'])?></strong><br><?=upH($cfg['channel']==='auto'?'Provider merchant account':($cfg['vpa']?:'No manual UPI ID saved'))?></div>
<details><summary>Change payment settings</summary>
<form method="post">
<?=upCsrf()?><input type="hidden" name="action" value="save"><input type="hidden" name="revision" value="<?=(int)$cfg['revision']?>">
<label>UPI verification<select name="channel">
<?php foreach(['off'=>'Off','manual'=>'Manual · verify bank credit','auto'=>'Automatic · Razorpay QR API'] as $key=>$label):?>
<option value="<?=$key?>" <?=$cfg['channel']===$key?'selected':''?> <?=$key==='auto'&&!upReady()&&$cfg['channel']!=='auto'?'disabled':''?>><?=$label?></option>
<?php endforeach?></select></label>
<label>Merchant display name<input name="merchant" required minlength="2" maxlength="60" value="<?=upH($cfg['merchant'])?>"></label>
<label>Manual receiving UPI ID<input name="vpa" autocomplete="off" placeholder="yourshop@bank" maxlength="100" value="<?=upH($cfg['vpa'])?>"></label>
<label><input type="checkbox" name="cod" <?=$cfg['cod_enabled']?'checked':''?>> Allow COD for eligible PIN codes</label>
<label>Current admin password<input type="password" name="password" required autocomplete="current-password"></label>
<label><input type="checkbox" name="confirm" value="yes" required> I checked the receiving account and payment methods.</label>
<button>Verify password &amp; save</button></form></details>
</section>
<section class="paper"><h2>How approval works</h2><p><b>Manual UPI</b> generates each order QR locally from the saved UPI ID and total. Match the UTR, payee and amount against a bank credit.</p>
<p><b>Automatic UPI</b> uses the account bound to the server API keys. The manual UPI ID is ignored. No upload or screenshot can trigger approval.</p>
<p class="info">Merchant API · <?=upReady()?'Credentials present. Confirm QR access before use.':'Not configured. Manual UPI and COD remain available.'?></p>
<a href="connections.php?section=pins">Manage COD limits by PIN →</a></section></div>
<?php elseif($oid):
try{$i=upIntent($oid);}catch(Throwable $e){echo '<p>Order not found.</p></main></body></html>';exit;}
$claims=upQ("SELECT id,utr,state,created_at,reason,evidence IS NOT NULL proof FROM bc_upi_claims WHERE order_id=? ORDER BY id DESC",[$oid])->fetchAll(PDO::FETCH_ASSOC);?>
<section class="paper">
<div class="line"><h2><?=upH($i['order_number'])?> · <?=upInr($i['amount'])?></h2><a href="payments.php?order=<?=$oid?>">Ledger &amp; refunds →</a></div>
<p><?=upH(implode(' · ',[$i['order_status'],$i['payment_status'],$i['channel'],$i['state']]))?></p>
<p class="info"><?=upH(implode(' · ',[$i['merchant'],$i['vpa']?:'Provider account',$i['ref'],$i['received_ref']?:'No verified credit']))?></p>
<?php if($i['state']==='Exception'):?><p role="alert">Payment arrived after cancellation. Reconcile and refund through your merchant account. Do not ship.</p><?php endif?>
<?php if($i['channel']==='auto' && $i['qr_id'] && !$i['received_ref']):?>
<form method="post"><?=upCsrf()?><input type="hidden" name="order_id" value="<?=$oid?>"><button name="action" value="check">Check merchant API</button></form>
<?php endif?>
<?php foreach($claims as $claim):?>
<hr><p><b><?=upH($claim['state'])?> · UTR <?=upH($claim['utr'])?></b> · <?=upH($claim['created_at'])?></p>
<?php if($claim['proof']):?><a href="?proof=<?=(int)$claim['id']?>" target="_blank" rel="noopener">View private screenshot ↗</a><?php endif?>
<p><?=upH($claim['reason'])?></p>
<?php if($claim['state']==='Review'):?>
<p>Verify against a real credit to <?=upH($i['vpa'])?>. A screenshot can be edited. Never use it as proof by itself.</p>
<?php if(upOpen($i)):?>
<form method="post"><?=upCsrf()?><input type="hidden" name="order_id" value="<?=$oid?>"><input type="hidden" name="claim" value="<?=(int)$claim['id']?>">
<div class="split"><label>UTR from bank statement<input name="utr" required pattern="[0-9]{12}" maxlength="12" autocomplete="off"></label><label>Credited amount (₹)<input name="amount" required type="number" step="0.01" min=".01"></label></div>
<label><input type="checkbox" name="verified" required value="yes"> I verified the bank credit, payee and reference.</label>
<button name="action" value="approve">Approve verified credit</button></form>
<?php else:?><p role="alert">This order is closed. Investigate any credit with the bank before resolving.</p><?php endif?>
<details><summary>Reject claim</summary><form method="post"><?=upCsrf()?><input type="hidden" name="order_id" value="<?=$oid?>"><input type="hidden" name="claim" value="<?=(int)$claim['id']?>">
<label>Reason shown to customer<input name="reason" required minlength="3" maxlength="200"></label><button name="action" value="reject">Reject &amp; notify</button></form></details>
<?php endif;endforeach?></section>
<?php else:
$page=max(1,min(100000,(int)($_GET['page']??1)));$offset=($page-1)*30;
$q=trim((string)($_GET['q']??''));
if($tab==='history'){
    $rows=upQ("SELECT recorded_at,actor,order_id,action_name,detail FROM bc_upi_audit ORDER BY id DESC LIMIT 31 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
}else{
    $where=$tab==='review'?"i.state IN ('Review','Exception')":'1=1';
    $args=[];
    if($q!==''){$where.=' AND (o.order_number LIKE ? OR i.ref=? OR i.received_ref=? OR EXISTS (SELECT 1 FROM bc_upi_claims c WHERE c.order_id=o.id AND c.utr=?))';$args=['%'.$q.'%',$q,$q,$q];}
    $rows=upQ("SELECT i.order_id,o.order_number,i.channel,i.amount,i.state,o.order_status,o.payment_status,i.updated_at FROM bc_upi_intents i JOIN orders o ON i.order_id=o.id WHERE $where ORDER BY i.updated_at DESC,i.order_id DESC LIMIT 31 OFFSET $offset",$args)->fetchAll(PDO::FETCH_ASSOC);
}?>
<section class="paper"><h2><?=$tabs[$tab]?></h2>
<?php if($tab!=='history'):?><form class="line"><input type="hidden" name="tab" value="<?=$tab?>"><input type="search" placeholder="Order, UTR or reference" aria-label="Search orders" name="q" value="<?=upH($q)?>"><button>Search</button></form><?php endif?>
<?php if(!$rows):?><p>No entries here yet.</p><a href="?tab=settings">View QR settings →</a>
<?php else:?><div class="scroll"><table><thead><tr><?php foreach(array_keys($rows[0]) as $k):?><th><?=upH(ucwords(str_replace('_',' ',$k)))?></th><?php endforeach?></tr></thead><tbody>
<?php foreach(array_slice($rows,0,30) as $row):?><tr><?php foreach($row as $key=>$value):?><td>
<?php if($key==='order_id' && $value):?><a href="?order=<?=(int)$value?>">#<?=(int)$value?> ↗</a>
<?php else:?><?=$key==='amount'?upInr($value):upH($key==='actor'&&!$value?'System / customer':$value)?><?php endif?></td><?php endforeach?></tr><?php endforeach?>
</tbody></table></div><?php endif?>
<?php foreach([-1=>'Previous',1=>'Next'] as $n=>$link)if($n<0?$page>1:count($rows)>30):?><a href="?<?=upH(http_build_query(['tab'=>$tab,'page'=>$page+$n,'q'=>$q]))?>"><?=$link?></a> <?php endif?></section>
<?php endif?></main></body></html>
