<?php
require_once __DIR__.'/../config/config.php';
require_admin();
header('Cache-Control: no-store');
if(!bcq('SELECT id FROM admins WHERE id=?',[$_SESSION['admin_id']])->fetchColumn()){http_response_code(403);exit;}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function urlp($changes=[]){return 'users.php?'.http_build_query(array_replace($_GET,['export'=>null],$changes));}
function opts($list,$current){foreach($list as $k=>$v)echo '<option value="'.h($k).'" '.((string)$k===(string)$current?'selected':'').'>'.h($v).'</option>';}
function stamp($v){return $v?gmdate('d M Y, H:i',strtotime("$v UTC")+19800):'—';}
function codeid($id){return sprintf('CUS-%06d',$id);}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{bcChange();$_SESSION['notice']='Changes saved.';}
 catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();
 $_SESSION['notice']=$e instanceof DomainException?$e->getMessage():'Could not save. Check your input and database.';
 }
 header('Location: '.urlp(['view'=>null]),true,303);exit;
}
$now=bcnow();
$recent=gmdate('Y-m-d H:i:s',time()-300);
$state="CASE WHEN p.archived IS NOT NULL THEN 'archived' WHEN p.state='suspended' AND p.until_at<='$now' THEN 'active' ELSE COALESCE(p.state,'active') END";
$from=' FROM users u LEFT JOIN bc_people p ON p.user_id=u.id ';
$fields="u.id,u.name,u.email,u.phone,u.address,u.avatar,u.created_at,p.city,p.pin,p.last_login,p.seen,p.until_at,p.verified,p.vip,$state AS status";
$stats=bcq("SELECT $state AS status,COUNT(*) AS n FROM users u LEFT JOIN bc_people p ON p.user_id=u.id GROUP BY $state")->fetchAll(PDO::FETCH_KEY_PAIR);
$statuses=[''=>'All customers','active'=>'Active','blocked'=>'Blocked','suspended'=>'Suspended','archived'=>'Recycle bin'];
$status=$_GET['status']??'';
$bin=$status==='archived';
$where=[$bin?'p.archived IS NOT NULL':'p.archived IS NULL'];$args=[];
if(!$bin&&isset($statuses[$status])&&$status!==''){$where[]="($state)=?";$args[]=$status;}
$q=trim($_GET['q']??'');
if($q!==''){
 $where[]='(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR p.city LIKE ? OR p.pin LIKE ? OR u.id=?)';
 $args=array_fill(0,5,'%'.$q.'%');$args[]=(int)preg_replace('/^CUS-/i','',$q);
}
$tag=$_GET['tag']??'';
$where[]=match($tag){'vip'=>'p.vip=1','verified'=>'p.verified=1','pending'=>'COALESCE(p.verified,0)=0','recent'=>"p.seen>='$recent'",default=>'1=1'};
foreach(['from'=>'>=','to'=>'<='] as $key=>$operator){
 if(preg_match('/^\d{4}-\d\d-\d\d$/D',$_GET[$key]??'')){
 $where[]="u.created_at $operator ?";$args[]=$_GET[$key].($key==='to'?' 23:59:59':' 00:00:00');
 }}
$from.=' WHERE '.implode(' AND ',$where);
$sort=$_GET['sort']??'new';
$order=match($sort){'az'=>'u.name ASC','za'=>'u.name DESC','old'=>'u.id ASC','login'=>'p.last_login DESC',default=>'u.id DESC'};
$total=(int)bcq('SELECT COUNT(*)'.$from,$args)->fetchColumn();
$size=(int)($_GET['size']??25);if(!in_array($size,[10,25,50,100]))$size=25;
$pages=max(1,ceil($total/$size));$page=min($pages,max(1,(int)($_GET['page']??1)));
$offset=($page-1)*$size;
$sql="SELECT $fields $from ORDER BY $order,u.id DESC";
if(in_array($_GET['export']??'',['csv','json'],true)){
 $csv=$_GET['export']==='csv';
 $rows=bcq($sql,$args);
 bcLog(0,'Export',($csv?'CSV':'JSON').' · '.$total.' records');
 header('Content-Type: '.($csv?'text/csv':'application/json').'; charset=utf-8');
 header('Content-Disposition: attachment; filename="customers.'.($csv?'csv':'json').'"');
 $out=fopen('php://output','w');$first=true;
 if($csv){echo "\xEF\xBB\xBF";fputcsv($out,['ID','Name','Email','Phone','City','PIN','Status','VIP','Reviewed','Joined']);}else echo '[';
 foreach($rows as $r){
 $row=array_intersect_key($r,array_flip(['id','name','email','phone','city','pin','status','vip','verified','created_at']));
 if($csv){
 $vals=[];foreach(['id','name','email','phone','city','pin','status','vip','verified','created_at'] as $k){
 $v=(string)$row[$k];$vals[]=preg_match('/^[\s]*[=+@-]|^[\t\r\n]/',$v)?"'".$v:$v;}
 fputcsv($out,$vals,',','"','');
 }else{echo ($first?'':',').json_encode($row,JSON_INVALID_UTF8_SUBSTITUTE);$first=false;}
 }
 if(!$csv)echo ']';exit;
}
$rows=bcq("$sql LIMIT $size OFFSET $offset",$args)->fetchAll();
$id=(int)($_GET['view']??0);
$person=$id?bcq("SELECT $fields FROM users u LEFT JOIN bc_people p ON p.user_id=u.id WHERE u.id=?",[$id])->fetch():null;
$token='<input type="hidden" name="token" value="'.h($_SESSION['csrf_token']).'">';
$back=h(urlp(['view'=>null,'log'=>null]));
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Customers · <?=h(SITE_NAME)?></title><link rel="stylesheet" href="people.css"><script defer src="people.js"></script></head>
<link rel="stylesheet" href="studio.css?v=4"><body class="bc people"><?php require __DIR__."/shell.php"; ?><main><header><div><small>ADMIN &nbsp; / &nbsp; CUSTOMERS</small><h1><?=$bin?'Recycle bin':'Customers'?></h1></div>
<div class="tools"><a href="users.php?log=1">Activity log</a><a href="users.php?status=archived">Recycle bin</a><button onclick="print()">Print</button><button class="primary" id="new">＋ Add customer</button></div></header>
<?php if(isset($_SESSION['notice'])): ?><p class="notice" role="status"><?=h($_SESSION['notice'])?></p><?php unset($_SESSION['notice']);endif?>
<section class="stats"><?php foreach($statuses as $key=>$label):?>
<a class="<?=$status===$key?'chosen':''?>" href="users.php?status=<?=$key?>"><?=$label?><b><?=number_format($key===''?array_sum($stats)-($stats['archived']??0):($stats[$key]??0))?></b></a>
<?php endforeach?></section>
<article><form class="tools" id="filters">
<input type="search" name="q" aria-label="Search" value="<?=h($q)?>" placeholder="Name, email, ID, mobile, city or PIN">
<select name="status" aria-label="Status"><?php opts($statuses,$status)?></select>
<select name="tag" aria-label="Tag"><?php opts([''=>'All tags','vip'=>'VIP','verified'=>'Reviewed','pending'=>'Unreviewed','recent'=>'Seen in last 5 min'],$tag)?></select>
<select name="sort" aria-label="Sort"><?php opts(['new'=>'Newest','old'=>'Oldest','az'=>'Name A–Z','za'=>'Name Z–A','login'=>'Last login'],$sort)?></select>
<label>Joined from <input type="date" name="from" value="<?=h($_GET['from']??'')?>"></label>
<label>To <input type="date" name="to" value="<?=h($_GET['to']??'')?>"></label>
<select name="size" aria-label="Rows"><?php opts([10=>10,25=>25,50=>50,100=>100],$size)?></select>
<button class="primary">Apply</button><a href="users.php">Reset</a></form>
<header><b><?=$total?> matches</b><div class="tools">Export filtered <a href="<?=h(urlp(['export'=>'csv']))?>">CSV</a><a href="<?=h(urlp(['export'=>'json']))?>">JSON</a></div></header>
<form method="post" id="batch"><?=$token?>
<div class="scroll"><table><thead><tr><th><input type="checkbox" aria-label="Select page" id="all"></th><th>Customer</th><th>Contact</th><th>Status</th><th>Joined</th><th>Last login · IST</th><th></th></tr></thead><tbody>
<?php foreach($rows as $r):$link=h(urlp(['view'=>$r['id']]));?>
<tr><td><input type="checkbox" name="ids[]" value="<?=$r['id']?>" aria-label="Select <?=h($r['name'])?>"></td>
<td><a href="<?=$link?>"><?=h($r['name'])?></a> <?=$r['vip']?'★ VIP':''?> <?=$r['verified']?'✓ Reviewed':''?><small><?=codeid($r['id'])?></small></td>
<td><?=h($r['email'])?><small><?=h($r['phone']?:'—')?> · <?=h($r['city'])?></small></td>
<td><span class="<?=h($r['status'])?>"><?=h(ucfirst($r['status']))?></span><?php if($r['seen']>=$recent):?><small>Seen recently</small><?php endif?></td>
<td><?=h(substr($r['created_at'],0,10))?></td><td><?=stamp($r['last_login'])?></td><td><a href="<?=$link?>">View →</a></td></tr>
<?php endforeach;if(!$rows):?><tr><td colspan="7">No matching customers. <a href="users.php">Clear filters</a></td></tr><?php endif?>
</tbody></table></div>
<?php function actions($arch){?>
<div class="tools actions"><select name="op" required aria-label="Choose action"><?php opts($arch?[''=>'Choose action','restore'=>'Restore']:[''=>'Choose action','active'=>'Activate','blocked'=>'Block','suspended'=>'Suspend','logout'=>'Force sign-out','vip'=>'Mark VIP','standard'=>'Remove VIP','verify'=>'Mark reviewed','unverify'=>'Clear review','note'=>'Add internal note','archive'=>'Move to recycle bin'],'')?></select>
<label hidden>Days <input name="days" type="number" min="1" max="365" value="7"></label>
<input name="reason" placeholder="Reason or internal note" maxlength="500"><button>Confirm action</button></div>
<?php }?><p id="count">0 selected</p><?php actions($bin)?></form>
<header><a href="<?=h(urlp(['page'=>max(1,$page-1)]))?>">← Previous</a> Page <?=$page?> of <?=$pages?> <a href="<?=h(urlp(['page'=>min($pages,$page+1)]))?>">Next →</a></header></article>
<?php if($person||isset($_GET['log'])):?>
<dialog id="profile"><header><h2><?=h($person?$person['name']:'Activity log')?></h2><a href="<?=$back?>">Close ×</a></header>
<?php if($person):$r=$person;$arch=$r['status']==='archived';?>
<p><?=codeid($id)?> · <?=h($r['status'])?> <?=($r['status']==='suspended'?' until '.stamp($r['until_at']).' IST':'')?></p>
<div class="tools"><a href="mailto:<?=h($r['email'])?>"><?=h($r['email'])?></a><button data-copy="<?=h($r['email'])?>">Copy email</button><a href="notify.php?to=<?=urlencode($r['email'])?>">Send notification</a>
<a href="tel:<?=h($r['phone'])?>"><?=h($r['phone'])?></a><?php if(!$arch):?><button id="edit">Edit profile</button><?php endif?><button onclick="print()">Print</button></div>
<p><?=h(implode(' · ',array_filter([$r['address'],$r['city'],$r['pin']])))?></p>
<p>Last seen <?=stamp($r['seen'])?> IST</p>
<form method="post"><?=$token?><input type="hidden" name="ids[]" value="<?=$id?>"><?php actions($arch)?></form>
<?php $orders=bcq('SELECT order_number,order_status,total_amount,payment_method,created_at FROM orders WHERE user_id=? ORDER BY id DESC',[$id])->fetchAll();
$sum=0;foreach($orders as $o)if($o['order_status']!=='Cancelled')$sum+=$o['total_amount'];?>
<h3><?=count($orders)?> orders · ₹<?=number_format($sum,2)?> excluding cancellations</h3>
<div class="scroll"><table><?php foreach($orders as $o):?><tr><?php foreach(array_values(array_intersect_key($o,array_flip(["order_number","order_status","total_amount","payment_method","created_at"]))) as $v):?><td><?=h($v)?></td><?php endforeach?></tr><?php endforeach?></table></div>
<?php endif?>
<h3>Latest 100 events · IST</h3>
<?php foreach(bcq('SELECT l.*,a.name AS actor_name FROM bc_history l LEFT JOIN admins a ON a.id=l.actor '.($person?'WHERE l.person=?':'').' ORDER BY l.id DESC LIMIT 100',$person?[$id]:[]) as $l):?>
<p><b><?=h($l['event'])?></b> <?=h($l['detail'])?><small><?=stamp($l['happened'])?> · <?=h($l['actor']?($l['actor_name']??'Admin #'.$l['actor']):'Customer')?> · <?=$l['person']?codeid($l['person']):'Directory'?></small></p><?php endforeach?></dialog><?php endif?>
<dialog id="editor"><form method="post" id="save"><?=$token?><header><h2 id="heading">Add customer</h2><button type="button" onclick="this.closest('dialog').close()">Close ×</button></header>
<input type="hidden" name="op" value="add"><input type="hidden" name="id">
<div class="grid"><?php foreach(['name'=>100,'email'=>100,'phone'=>20,'city'=>80,'pin'=>6,'address'=>500,'password'=>72,'confirm'=>72] as $k=>$len):?>
<label><?=ucfirst($k)?><input name="<?=$k?>" maxlength="<?=$len?>" type="<?=in_array($k,['password','confirm'])?'password':($k==='email'?'email':'text')?>" autocomplete="<?=in_array($k,['password','confirm'])?'new-password':'off'?>" <?=in_array($k,['name','email','password','confirm'])?'required':''?> data-value="<?=h($person[$k]??'')?>"></label>
<?php endforeach?></div><p>Use 12–72 bytes. Leave both password fields blank when editing to keep the password.</p>
<div class="tools"><button type="button" id="reveal">Show passwords</button><button class="primary">Save customer</button></div></form></dialog>
</main></body></html>