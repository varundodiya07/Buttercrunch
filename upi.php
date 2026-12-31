<?php
require_once __DIR__.'/config/config.php';
require_once __DIR__.'/includes/store.php';
require_login();
require_once __DIR__.'/includes/bcup.php';
require_once __DIR__.'/includes/bcup-provider.php';
header('Cache-Control: no-store, private');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://rzp.io https://*.razorpay.com https://*.razorpay.in https://*.amazonaws.com; form-action 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: no-referrer');
$uid=(int)$_SESSION['user_id'];$oid=(int)($_GET['id']??0);
try{$r=upIntent($oid,$uid);}catch(Throwable $e){http_response_code(404);exit('UPI order unavailable.');}
$error=$_SESSION['up_note']??'';unset($_SESSION['up_note']);
if($_SERVER['REQUEST_METHOD']==='POST'){
    $error='';
    $action=$_POST['action']??'';
    try{
        upNeed(verify_csrf($_POST['csrf']??''),'Session expired. Reload and try again.');
        if($action==='claim')upClaim($oid,$uid,$_POST['utr']??'',upEvidence($_FILES['proof']??null));
        elseif($action==='issue')upCreateQR($oid,$uid);
        elseif($action==='poll'||$action==='check')upPoll($oid,$uid);
        else throw new DomainException('Unknown action.');
    }catch(Throwable $e){$error=upFailure($e);}
    if($action==='poll'){
        header('Content-Type: application/json');
        $latest=upIntent($oid,$uid);
        echo json_encode(['reload'=>!upOpen($latest)||$latest['close_at']<=time(),'error'=>$error]);exit;
    }
    $_SESSION['up_note']=$error;
    header('Location: upi.php?id='.$oid,true,303);exit;
}
$claim=upOne('SELECT utr,reason,state FROM bc_upi_claims WHERE order_id=? ORDER BY id DESC LIMIT 1',[$oid]);
$paid=$r['payment_status']==='Paid';$open=upOpen($r);
$automatic=$r['channel']==='auto';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>UPI payment · ButterCrunch</title><link rel="stylesheet" href="assets/bcup/pay.css?v=2"></head>
<body class="up-body">
<main class="up customer">
<header><a href="index.php" class="brand">ButterCrunch</a><a href="orders.php">My orders ↗</a></header>
<div class="paper">
<div class="line"><span class="kicker">UPI · <?=upH($r['order_number'])?></span><b class="badge"><?=upH($r['order_status']==='Cancelled'?'Cancelled':($open?$r['state']:$r['payment_status']))?></b></div>
<h1><?=upInr($r['amount'])?></h1>
<p class="note">Reference · <?=upH($r['ref'])?></p>
<?php if($error):?><p role="alert"><?=upH($error)?></p><?php endif?>
<?php if(!$open):?>
<h2><?=$paid?'Payment received':($r['order_status']==='Cancelled'?'Order cancelled':'Payment window closed')?></h2>
<p>Do not pay again. <?=upH($r['payment_status'])?> · <?=upH($r['order_status'])?></p>
<a class="primary" href="orders.php?ord=<?=urlencode($r['order_number'])?>">View order →</a>
<?php elseif($r['state']==='Review'):?>
<h2>Waiting for bank verification</h2><p>We received your reference ending <?=upH(substr($claim['utr']??'',-4))?>. Please do not pay again. Your payment status will update in My orders.</p>
<a class="primary" href="upi.php?id=<?=$oid?>">Refresh status</a>
<?php elseif(!$automatic):?>
<?php if($r['state']==='Rejected'):?><p role="alert">Review the details · <?=upH($claim['reason']??'')?>. If money was debited, correct the UTR or contact us. Do not pay twice.</p><?php endif?>
<h2>Scan &amp; pay</h2><p>Check the receiving account in your UPI app before paying.</p>
<?php $uri=upUri($r);?>
<div class="qr" data-uri="<?=upH($uri)?>"></div>
<strong><?=upH($r['merchant'])?></strong><p class="note"><?=upH($r['vpa'])?></p>
<a class="primary" href="<?=upH($uri)?>">Open UPI app</a>
<hr><h2>Already paid?</h2><form method="post" enctype="multipart/form-data">
<?=upCsrf()?><input type="hidden" name="action" value="claim">
<label>12-digit UPI reference (UTR)<input name="utr" required inputmode="numeric" pattern="[0-9]{12}" maxlength="12" placeholder="From your bank receipt" autocomplete="off"></label>
<?php if(extension_loaded('gd')):?><label>Optional screenshot · PNG or JPG, up to 2 MB<input type="file" name="proof" accept="image/jpeg,image/png"></label><?php endif?>
<p class="note">Hide private details in the image. Never share a PIN or OTP. Screenshots are not payment confirmation.</p>
<button>Submit for review →</button></form>
<?php else:?>
<h2><?=!$r['qr_id']?'Create your payment QR':'Merchant verification'?></h2>
<?php if(!$r['qr_id']):?>
<p>Generate one single-use QR for this order. It expires after 30 minutes.</p>
<form method="post"><?=upCsrf()?><button name="action" value="issue">Generate UPI QR</button></form>
<?php else:?>
<?php if($r['close_at']>time()):?>
<img class="provider" src="<?=upH($r['qr_url'])?>" alt="Order-specific UPI QR">
<p>Valid until <?=gmdate('d M, g:i a',$r['close_at']+19800)?> IST · Verify the merchant in your app.</p>
<p id="watch" class="note" role="status">Checking your payment automatically…</p>
<?php else:?><p role="alert">QR expired. Check status or contact support. Do not pay again.</p><?php endif?>
<form method="post" id="check"><?=upCsrf()?><button name="action" value="check">Check payment status</button></form>
<?php endif;endif?>
</div>
<p class="note">Need help? <a href="contact.php">Contact the bakery</a></p>
</main><script src="assets/bcup/qr.js"></script><script src="assets/bcup/pay.js"></script></body></html>
