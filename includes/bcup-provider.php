<?php
if(!function_exists('upQ')){http_response_code(404);exit;}
// Only the merchant API may supply receipts for auto mode. No public "paid" callback.
function upGateway(array $intent,string $path,?array $post=null):array {
    $key=(string)getenv('BC_UPI_KEY_ID');
    upNeed(upReady() && hash_equals((string)$intent['merchant_key'],hash('sha256',$key)),'Merchant connection unavailable. Contact the store.');
    $c=curl_init('https://api.razorpay.com/v1/payments/qr_codes'.$path);
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,
        CURLOPT_USERPWD=>$key.':'.getenv('BC_UPI_KEY_SECRET'),CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    if($post!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($post,JSON_THROW_ON_ERROR));
    $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);
    $data=is_string($raw)?json_decode($raw,true):null;
    upNeed($status>=200 && $status<300 && is_array($data),'The merchant API is unavailable. Check your bank before retrying.');
    return $data;
}
function upCheckQR(array $qr,array $r):void{
    upNeed(preg_match('/^qr_[a-zA-Z0-9]{6,70}$/D',$qr['id']??'') &&
        ($qr['type']??'')==='upi_qr' && ($qr['usage']??'')==='single_use' &&
        ($qr['fixed_amount']??false)===true && ($qr['payment_amount']??0)===upPaise($r['amount']) &&
        ($qr['status']??'')==='active' && ($qr['notes']['bc_reference']??'')===$r['ref'] &&
        ($qr['close_by']??0)>time() && preg_match('~^https://(?:rzp\.io|[a-z0-9.-]+\.razorpay\.com)/[a-zA-Z0-9_./-]+$~D',$qr['image_url']??''),
        'The provider did not return a valid order QR.');
}
function upCreateQR(int $oid,int $uid):void {
    $r=upTx(function()use($oid,$uid){
        $i=upIntent($oid,$uid,true);
        upNeed(upOpen($i)&&$i['channel']==='auto'&&!$i['qr_id']&&$i['started']<time()-60,'Check the current QR before trying again.');
        upQ('UPDATE bc_upi_intents SET started=? WHERE order_id=?',[time(),$oid]);
        return $i;
    });
    $qr=upGateway($r,'',['name'=>'ButterCrunch','type'=>'upi_qr','usage'=>'single_use','fixed_amount'=>true,
        'payment_amount'=>upPaise($r['amount']),'close_by'=>time()+1800,'notes'=>['bc_reference'=>$r['ref']]]);
    upCheckQR($qr,$r);
    upTx(function()use($oid,$uid,$qr,$r){
        $i=upIntent($oid,$uid,true);
        upNeed(upOpen($i)&&!$i['qr_id']&&$i['ref']===$r['ref'],'Order changed. Please reload.');
        upQ('UPDATE bc_upi_intents SET qr_id=?,qr_url=?,close_at=?,updated_at=? WHERE order_id=?',[$qr['id'],$qr['image_url'],$qr['close_by'],upTime(),$oid]);
        upLog(0,$oid,'QR issued',$qr['id']);
    });
}
function upCaptured(array $p,array $r):bool {
    return ($p['entity']??'')==='payment' && preg_match('/^pay_[a-zA-Z0-9]{6,70}$/D',$p['id']??'') &&
       ($p['status']??'')==='captured' && ($p['captured']??false)===true &&
       ($p['currency']??'')==='INR' && ($p['method']??'')==='upi' &&
       ($p['amount']??0)===upPaise($r['amount']) && ($p['amount_refunded']??-1)===0 &&
       empty($p['refund_status']);
}
function upApplyProvider(array $snapshot,array $p):void {
    upTx(function()use($snapshot,$p){
        $i=upIntent($snapshot['order_id'],null,true);
        upNeed($i['channel']==='auto' && !empty($i['qr_id']) && $i['qr_id']===$snapshot['qr_id'] &&
            $i['merchant_key']===$snapshot['merchant_key'] && upCaptured($p,$i),'Unverified payment.');
        if($i['received_ref']===$p['id'])return;
        if(!upOpen($i)){
            if($i['order_status']==='Cancelled' && !$i['received_ref']){
                upQ("UPDATE bc_upi_intents SET state='Exception',received_ref=?,updated_at=? WHERE order_id=?",[$p['id'],upTime(),$i['order_id']]);
                upLog(0,$i['order_id'],'Credit after cancellation',$p['id'].' · investigate and refund externally');
            }
            return;
        }
        upPaid($i,$p['id'],0);
    });
}
function upPoll(int $oid,?int $uid):void {
    $r=upIntent($oid,$uid);
    if($r['channel']!=='auto'||!$r['qr_id']||$r['received_ref'])return;
    upNeed(preg_match('/^qr_[a-zA-Z0-9]{6,70}$/D',$r['qr_id']),'Invalid QR.');
    if(!upQ('UPDATE bc_upi_intents SET last_checked=? WHERE order_id=? AND last_checked<?',[time(),$oid,time()-9])->rowCount())return;
    // The authenticated, QR-scoped endpoint binds this payment to the stored, single-use QR.
    $payments=upGateway($r,'/'.rawurlencode($r['qr_id']).'/payments?count=100');
    upNeed(is_array($payments['items']??null),'Unable to verify this payment.');
    foreach($payments['items'] as $p){
        if(upCaptured($p,$r)){upApplyProvider($r,$p);return;}
    }
}
