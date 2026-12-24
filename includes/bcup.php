<?php
// ButterCrunch v7. The existing store owns login, CSRF, session and database bootstrap.
if (!isset($pdo)) { http_response_code(404); exit; }
function upQ(string $sql,array $args=[]): PDOStatement {
    global $pdo;
    $s=$pdo->prepare($sql);
    if(!$s->execute($args))throw new RuntimeException('Query failed');
    return $s;
}
function upOne(string $sql,array $args=[]): ?array {
    return upQ($sql,$args)->fetch(PDO::FETCH_ASSOC)?:null;
}
function upTx(callable $work) {
    global $pdo;
    $pdo->beginTransaction();
    try { $result=$work(); $pdo->commit(); return $result; }
    catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}
function upNeed($condition,string $message):void {
    if(!$condition)throw new DomainException($message);
}
function upH($v):string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function upTime(int $delta=0):string {return gmdate('Y-m-d H:i:s',time()+19800+$delta);}
function upInr($v):string {return '₹'.number_format((float)$v,2);}
function upPaise($v):int {
    $s=(string)$v;
    upNeed(preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$s),'Invalid rupee amount.');
    $t=explode('.',$s);
    return 100*(int)$t[0]+(int)str_pad($t[1]??'',2,'0');
}
function upLog(int $admin,?int $order,string $event,string $detail):void {
    upQ("INSERT INTO bc_upi_audit(actor,order_id,action_name,detail,recorded_at) VALUES(?,?,?,?,?)",
        [$admin,$order,$event,mb_substr($detail,0,512),upTime()]);
}
function upCfg(bool $lock=false):array {
    $r=upOne('SELECT * FROM bc_upi_config WHERE id=1'.($lock?' FOR UPDATE':''));
    upNeed($r,'Payment settings missing. Contact the store.');
    return $r;
}
function upReady():bool {
    return extension_loaded('curl') && str_starts_with((string)getenv('BC_UPI_KEY_ID'),'rzp_live_')
        && strlen((string)getenv('BC_UPI_KEY_SECRET'))>=12;
}
function upAdmin(int $id):?array {
    return upOne("SELECT a.id,a.password FROM admins a JOIN bc_admin_access x ON a.id=x.admin_id WHERE a.id=? AND x.role='Super Admin'",[$id]);
}
function upUnlock(int $id,string $password):void {
    $row=upAdmin($id);
    $count=upOne("SELECT COUNT(*) n FROM bc_upi_audit WHERE actor=? AND action_name='Failed unlock' AND recorded_at>=?",[$id,upTime(-900)]);
    upNeed($count['n']<5,'Too many attempts. Try again in 15 minutes.');
    if(!$row||!password_verify($password,$row['password'])){
        upLog($id,null,'Failed unlock','Password check failed');
        throw new DomainException('Check your current admin password.');
    }
}
function upSettings(int $id,array $form):void {
    upUnlock($id,$form['password']??'');
    upNeed(($form['confirm']??'')==='yes','Confirm the receiving details.');
    $mode=$form['channel']??'';
    $vpa=trim($form['vpa']??'');
    $name=trim($form['merchant']??'');
    $cod=(int)isset($form['cod']);
    upNeed(in_array($mode,['off','manual','auto'],true)&&($cod||$mode!=='off'),'Keep at least one payment method available.');
    upNeed(preg_match("/^[a-zA-Z0-9][a-zA-Z0-9 .&'-]{1,59}$/D",$name),'Check merchant name. Use 2–60 letters, spaces or digits.');
    upNeed(($mode!=='manual'&&$vpa==='')||(strlen($vpa)<=100 && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,79}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,29}$/D',$vpa)),'Enter a valid receiving UPI ID.');
    upNeed($mode!=='auto'||upReady(),'Live QR API credentials and PHP cURL are required for automatic verification.');
    if($mode==='auto'){
        $ping=upGateway(['merchant_key'=>hash('sha256',getenv('BC_UPI_KEY_ID'))],'?count=1');
        upNeed(is_array($ping['items']??null),'Verify access to the QR API before enabling automatic checks.');
    }
    upTx(function()use($id,$mode,$name,$cod,$vpa,$form){
        $old=upCfg(true);
        upNeed((int)$old['revision']===(int)($form['revision']??0),'Settings changed. Reload and review.');
        upQ("UPDATE bc_upi_config SET channel=?,merchant=?,vpa=?,cod_enabled=?,revision=revision+1,edited_by=?,edited_at=? WHERE id=1",[$mode,$name,$vpa,$cod,$id,upTime()]);
        upLog($id,null,'Settings changed',implode(' | ',[$old['channel'],$old['merchant'],$old['vpa'],'COD '.$old['cod_enabled']]).' → '.implode(' | ',[$mode,$name,$vpa,'COD '.$cod]));
    });
}
function upMethodError($method,array $cfg):string {
    if($method==='COD')return $cfg['cod_enabled']?'':'COD is turned off.';
    if($method!=='UPI'||!in_array($cfg['channel'],['manual','auto'],true))return 'Choose an available payment method.';
    if($cfg['channel']==='auto'&&!upReady())return 'UPI is temporarily unavailable.';
    return '';
}
function upCheckoutError($area,$bag,$type,$method,$cfg):string {
    if($method==='UPI'){
        $area['cod_available']=true;
        $area['cod_limit']=null;
    }
    return upMethodError($method,$cfg)?:bc_delivery_error($area,$bag,$type);
}
// Called within checkout's existing order/stock transaction.
function upAttach($number,$uid,$method,$revision):void {
    global $pdo;
    upNeed($pdo->inTransaction(),'Order transaction required.');
    $cfg=upCfg(true);
    upNeed((int)$revision===(int)$cfg['revision'] && upMethodError($method,$cfg)==='','Payment settings changed. Please reload checkout.');
    if($method==='COD')return;
    $o=upOne('SELECT * FROM orders WHERE order_number=? AND user_id=? FOR UPDATE',[$number,$uid]);
    upNeed($o && $o['payment_method']==='UPI' && $o['payment_status']==='Pending' && upPaise($o['total_amount'])>0,'Check the UPI amount or select COD.');
    $auto=$cfg['channel']==='auto';
    upQ("INSERT INTO bc_upi_intents(order_id,ref,channel,merchant,vpa,amount,revision,merchant_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)",
        [$o['id'],'BC'.strtoupper(bin2hex(random_bytes(10))),$cfg['channel'],$cfg['merchant'],$auto?'':$cfg['vpa'],$o['total_amount'],$revision,
         $auto?hash('sha256',getenv('BC_UPI_KEY_ID')):null,upTime(),upTime()]);
}
function upIntent(int $oid,?int $uid=null,bool $lock=false):array {
    if($lock)upOne('SELECT id FROM orders WHERE id=? FOR UPDATE',[$oid]);
    $r=upOne('SELECT i.*,o.order_number,o.total_amount,o.user_id,o.payment_method,o.payment_status,o.order_status FROM bc_upi_intents i JOIN orders o ON o.id=i.order_id WHERE i.order_id=?'.
        ($uid!==null?' AND o.user_id=?':'').($lock?' FOR UPDATE':''),$uid!==null?[$oid,$uid]:[$oid]);
    upNeed($r && $r['payment_method']==='UPI' && upPaise($r['total_amount'])===upPaise($r['amount']),'UPI order unavailable.');
    return $r;
}
function upOpen(array $r):bool {
    return $r['payment_status']==='Pending' && $r['order_status']==='Pending' && in_array($r['state'],['Awaiting','Review','Rejected'],true);
}
function upUri(array $r):string {
    upNeed(upOpen($r)&&$r['channel']==='manual'&&$r['state']!=='Review','Payment not available.');
    return 'upi://pay?'.http_build_query(['pa'=>$r['vpa'],'pn'=>$r['merchant'],'tr'=>$r['ref'],'tn'=>'ButterCrunch '.$r['ref'],'am'=>number_format($r['amount'],2,'.',''),'cu'=>'INR'],'','&',PHP_QUERY_RFC3986);
}
function upEvidence(?array $f):?string {
    if(!$f || $f['error']===UPLOAD_ERR_NO_FILE)return null;
    upNeed(extension_loaded('gd') && $f['error']===UPLOAD_ERR_OK && $f['size']<=2097152 && is_uploaded_file($f['tmp_name']),'Use a PNG or JPG under 2 MB. Without GD, submit only the UTR.');
    $meta=@getimagesize($f['tmp_name']);
    upNeed($meta && in_array($meta[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)&&$meta[0]<=4000&&$meta[1]<=4000&&$meta[0]*$meta[1]<=8000000,'Invalid or oversized screenshot.');
    $img=@imagecreatefromstring(file_get_contents($f['tmp_name']));
    upNeed($img,'Cannot read screenshot.');
    if(max($meta[0],$meta[1])>1500)$img=imagescale($img,max(1,(int)($meta[0]*1500/max($meta[0],$meta[1]))));
    ob_start();imagejpeg($img,null,80);$jpeg=ob_get_clean();
    upNeed($jpeg && strlen($jpeg)<2097152,'Use a smaller screenshot.');
    return $jpeg;
}
function upClaim(int $oid,int $uid,string $utr,?string $proof):void {
    $utr=trim($utr);
    upNeed(preg_match('/^[0-9]{12}$/D',$utr),'Enter the 12-digit UPI reference from the payment receipt.');
    upTx(function()use($oid,$uid,$utr,$proof){
        $r=upIntent($oid,$uid,true);
        upNeed(upOpen($r)&&$r['channel']==='manual'&&$r['state']!=='Review','This order is not accepting another payment claim.');
        $attempts=upOne("SELECT COUNT(*) n FROM bc_upi_claims WHERE order_id=? AND created_at>=?",[$oid,upTime(-86400)]);
        upNeed($attempts['n']<5,'Too many submissions. Contact support.');
        upNeed(!upOne('SELECT order_id FROM bc_upi_intents WHERE received_ref=?',[$utr]),'Check the reference or contact support.');
        upQ('INSERT INTO bc_upi_claims(order_id,utr,evidence,created_at) VALUES(?,?,?,?)',[$oid,$utr,$proof,upTime()]);
        upQ("UPDATE bc_upi_intents SET state='Review',updated_at=? WHERE order_id=?",[upTime(),$oid]);
        upLog(0,$oid,'Submitted','Customer submitted UTR ending '.substr($utr,-4));
    });
}
function upPaid(array $r,string $receipt,int $actor):void {
    global $pdo;
    upNeed($pdo->inTransaction() && upOpen($r),'The payment window has closed.');
    $id=$r['order_id'];
    upNeed(!upOne("SELECT id FROM bc_payment_events WHERE order_id=? AND kind='Collection'",[$id]),'Already collected.');
    upQ("UPDATE bc_upi_intents SET state='Paid',received_ref=?,updated_at=? WHERE order_id=?",[$receipt,upTime(),$id]);
    upQ("INSERT INTO bc_payment_events(order_id,kind,amount,receipt,memo,actor,token,recorded_at) VALUES(?,'Collection',?,?,?,?,?,?)",
      [$id,$r['amount'],'UPI-'.$receipt,$actor?'UPI · bank statement verified':'UPI · verified merchant API',$actor,bin2hex(random_bytes(16)),upTime()]);
    $changed=upQ("UPDATE orders SET payment_status='Paid',payment_reference=? WHERE id=? AND payment_status='Pending' AND order_status='Pending'",[$receipt,$id]);
    upNeed($changed->rowCount()===1,'Order changed. Check the transaction.');
    upLog($actor,$id,'Payment verified',$receipt);
    bc_notify_user((int)$r['user_id'],'UPI payment confirmed',$r['order_number'].' · '.upInr($r['amount']).' received.','orders.php?ord='.urlencode($r['order_number']));
}
function upReview(int $admin,int $oid,array $form):void {
    upNeed(upAdmin($admin),'Super Admin required.');
    upTx(function()use($admin,$oid,$form){
        $r=upIntent($oid,null,true);
        $c=upOne("SELECT * FROM bc_upi_claims WHERE id=? AND order_id=? AND state='Review' FOR UPDATE",[(int)($form['claim']??0),$oid]);
        upNeed($c && $r['state']==='Review' && $r['channel']==='manual','Claim has changed.');
        $reason=trim($form['reason']??'');
        if(($form['action']??'')==='approve'){
            upNeed(($form['verified']??'')==='yes' && hash_equals($c['utr'],trim($form['utr']??'')) && upPaise($form['amount']??'')===upPaise($r['amount']),'Match the UTR, payee and amount with the actual bank credit first.');
            upPaid($r,$c['utr'],$admin);
            $state='Approved';$reason='';
        }else{
            upNeed(($form['action']??'')==='reject' && mb_strlen($reason)>=3 && mb_strlen($reason)<=200,'Explain why you are rejecting this claim.');
            $state='Rejected';
            upQ("UPDATE bc_upi_intents SET state='Rejected',updated_at=? WHERE order_id=?",[upTime(),$oid]);
            upLog($admin,$oid,'Rejected',$reason);
            bc_notify_user((int)$r['user_id'],'Check UPI details',$r['order_number'].' · '.$reason,'upi.php?id='.$oid);
        }
        upQ("UPDATE bc_upi_claims SET state=?,reason=?,reviewed_by=?,reviewed_at=? WHERE id=?",[$state,$reason,$admin,upTime(),$c['id']]);
    });
}
function upCsrf():string {return '<input type="hidden" name="csrf" value="'.upH(get_csrf_token()).'">';}
function upFailure(Throwable $e):string {
    if($e instanceof DomainException)return $e->getMessage();
    if((string)$e->getCode()==='23000')return 'Duplicate reference or conflicting entry. No payment was recorded.';
    error_log('ButterCrunch UPI: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
    return 'Unable to complete the request. Check payment history before trying again.';
}
