<?php
function bcq($sql,$args=[]){
 global $pdo;
 $stmt=$pdo->prepare($sql);
 $stmt->execute($args);
 return $stmt;
}
function bcnow(){return gmdate('Y-m-d H:i:s');}
function bcLog($id,$event,$detail='',$actor=null){
 bcq('INSERT INTO bc_history(person,actor,event,detail,happened) VALUES(?,?,?,?,?)',[$id,$actor??$_SESSION['admin_id'],$event,$detail,bcnow()]);
}
function bcRecord($id){
 global $pdo;
$driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$verb=$driver==='sqlite'?'INSERT OR IGNORE':($driver==='pgsql'?'INSERT':'INSERT IGNORE');
$suffix=$driver==='pgsql'?' ON CONFLICT DO NOTHING':'';
if ($driver==='mysql') {
    bcq("INSERT INTO bc_customer(user_id) VALUES(?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)",[$id]);
}
bcq("$verb INTO bc_people(user_id) VALUES(?)$suffix",[$id]);
}
function bcAllowed($r){
 return !$r || (!$r['archived'] && ($r['state']==='active'||($r['state']==='suspended' && $r['until_at'] && $r['until_at']<=bcnow())));
}
function bcLogin($id){
 bcRecord($id);
 $r=bcq('SELECT * FROM bc_people WHERE user_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
 if(!$r||!bcAllowed($r))return false;
 session_regenerate_id(true);
 $_SESSION['bc_rev']=(int)$r['revision'];
 bcq('UPDATE bc_people SET last_login=?,seen=? WHERE user_id=?',[bcnow(),bcnow(),$id]);
 bcLog($id,'Customer login','',0);
 return true;
}
function bcGuard(){
 if(empty($_SESSION['user_id']))return;
 $id=(int)$_SESSION['user_id'];
 $r=bcq('SELECT * FROM bc_people WHERE user_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
 if(!bcAllowed($r)||(int)($r['revision']??0)!==($_SESSION['bc_rev']??0)){
 unset($_SESSION["cart"],$_SESSION["bc_cart_synced"],$_SESSION["coupon_code"],$_SESSION["checkout_idempotency"],$_SESSION["active_bc_sid"],$_SESSION['user_id'],$_SESSION['user_name'],$_SESSION['user_email'],$_SESSION['bc_rev']);
 return;
 }
 if(!$r)bcRecord($id);
 if(empty($r['seen'])||$r['seen']<gmdate('Y-m-d H:i:s',time()-60))bcq('UPDATE bc_people SET seen=? WHERE user_id=?',[bcnow(),$id]);
}
function bcCheck($ok,$message){if(!$ok)throw new DomainException($message);}
function bcField($name,$max){
 $v=trim((string)($_POST[$name]??''));
 bcCheck(preg_match('/^.{0,'.$max.'}$/usD',$v)===1,"Check $name (maximum $max characters).");
 return $v;
}
function bcChange(){
 global $pdo;
 bcCheck(verify_csrf($_POST['token']??''),'Session expired. Refresh the page.');
 $op=$_POST['op']??'';
 $ids=array_unique(array_map('intval',(array)($_POST['ids']??[])));
 $note=bcField('reason',500);
 $pdo->beginTransaction();
 $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
 if($op==='add'||$op==='edit'){
 $name=bcField('name',100);$email=strtolower(bcField('email',100));$phone=bcField('phone',20);
 $addr=bcField('address',500);$city=bcField('city',80);$pin=bcField('pin',6);
 $pw=$_POST['password']??'';
 bcCheck($name!==''&&filter_var($email,FILTER_VALIDATE_EMAIL),'Enter a name and valid email.');
 bcCheck($phone===''||preg_match('/^\+?[0-9]{7,15}$/D',$phone),'Use 7–15 phone digits.');
 bcCheck($pin===''||preg_match('/^[1-9]\d{5}$/D',$pin),'Enter a six-digit Indian PIN.');
 if($op==='add'||$pw!=='')bcCheck(strlen($pw)>=12&&strlen($pw)<=72&&$pw===($_POST['confirm']??''),'Passwords must match and contain 12–72 bytes.');
 $id=$op==='add'?0:(int)($_POST['id']??0);
 bcCheck(!bcq('SELECT id FROM users WHERE LOWER(email)=? AND id<>?',[$email,$id])->fetchColumn(),'Email already registered. Check the recycle bin too.');
 if(!$id&&$op==='add'){
 $insertStmt=bcq('INSERT INTO users(name,email,phone,address,password,created_at) VALUES(?,?,?,?,?,CURRENT_TIMESTAMP)'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql'?' RETURNING id':''),[$name,$email,$phone,$addr,password_hash($pw,PASSWORD_DEFAULT)]);
 $id=(int)($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql'?$insertStmt->fetchColumn():$pdo->lastInsertId());
 if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
     bcq('INSERT INTO bc_user_preferences(user_id) VALUES(?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)',[$id]);
 }
 }else{
 $old=bcq("SELECT email FROM users WHERE id=?".$lock,[$id])->fetchColumn();
 bcCheck($old&&!bcq('SELECT archived FROM bc_people WHERE user_id=?',[$id])->fetchColumn(),'Restore this account first.');
 bcq('UPDATE users SET name=?,email=?,phone=?,address=? WHERE id=?',[$name,$email,$phone,$addr,$id]);
 if($pw!=='')bcq('UPDATE users SET password=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$id]);
 }
 bcRecord($id);
 bcq('UPDATE bc_people SET city=?,pin=?,verified=CASE WHEN ?=1 THEN 0 ELSE verified END,revision=revision+? WHERE user_id=?',[$city,$pin,(int)(isset($old)&&$old!==$email),(int)($op==='edit'&&($pw!==''||$old!==$email)),$id]);
 bcLog($id,$op,$op==='edit'&&$pw!==''?'Password reset':'');
 }else{
 bcCheck($ids&&count($ids)<=100&&min($ids)>0,'Select 1–100 customers.');
 sort($ids);
 if(in_array($op,['blocked','suspended','archive','note'],true))bcCheck($note!=='','Enter a reason or note.');
 foreach($ids as $id){
 bcCheck(bcq('SELECT id FROM users WHERE id=?'.$lock,[$id])->fetchColumn(),'Customer missing.');
 bcRecord($id);
 $deleted=bcq('SELECT archived FROM bc_people WHERE user_id=?'.$lock,[$id])->fetchColumn();
 bcCheck((bool)$deleted===($op==='restore'),'Account status changed. Refresh.');
 $until=null;
 if($op==='suspended'){
 $days=(int)($_POST['days']??0);
 bcCheck($days>=1&&$days<=365,'Choose 1–365 days.');
 $until=gmdate('Y-m-d H:i:s',time()+86400*$days);
 $noteText=$note.' · '.$days.' days';
 }
 [$set,$args]=match($op){
 'active','blocked','suspended'=>['state=?,until_at=?,revision=revision+1,seen=NULL',[$op,$until]],
 'archive','restore'=>['archived=?,revision=revision+1,seen=NULL',[$op==='archive'?bcnow():null]],
 'logout'=>['revision=revision+1,seen=NULL',[]],
 'verify'=>['verified=1',[]],'unverify'=>['verified=0',[]],
 'vip'=>['vip=1',[]],'standard'=>['vip=0',[]],
 'note'=>['user_id=user_id',[]],
 default=>throw new DomainException('Unknown action.')
 };
 bcq("UPDATE bc_people SET $set WHERE user_id=?",[...$args,$id]);
 bcLog($id,$op,$noteText??$note);
 }
 }
 $pdo->commit();
}
if(isset($pdo))bcGuard();