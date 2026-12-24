<?php
require_once __DIR__.'/../config/config.php';
require_admin();
header('Cache-Control: no-store');
if(!bcq('SELECT id FROM admins WHERE id=?',[$_SESSION['admin_id']])->fetchColumn()){http_response_code(403);exit;}
function esc($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}

/** Find the customer linked to an email address or a phone number. */
function notifyFindUser(string $id){
    $id=trim($id);
    if($id==='')return null;
    if(strpos($id,'@')!==false){
        $sql='SELECT u.id,u.name,u.email,u.phone,p.archived FROM users u LEFT JOIN bc_people p ON p.user_id=u.id WHERE LOWER(u.email)=LOWER(?) LIMIT 1';
        $args=[$id];
    }else{
        $digits=preg_replace('/\D+/','',$id);
        if(strlen($digits)<10)return false;               // not a valid phone
        $ten=substr($digits,-10);                           // ignore +91 / 91 / 0 prefix
        $clean="REPLACE(REPLACE(REPLACE(REPLACE(u.phone,' ',''),'-',''),'+',''),'(','')";
        $sql="SELECT u.id,u.name,u.email,u.phone,p.archived FROM users u LEFT JOIN bc_people p ON p.user_id=u.id WHERE $clean LIKE ? ORDER BY u.id DESC LIMIT 1";
        $args=['%'.$ten];
    }
    $row=bcq($sql,$args)->fetch(PDO::FETCH_ASSOC);
    return $row?:null;
}

$allowedLinks=['account.php?tab=notifications'=>'My Notifications','products.php'=>'Products','orders.php'=>'My Orders','account.php'=>'My Account','cart.php'=>'Cart'];
$f=['to'=>trim((string)($_GET['to']??'')),'title'=>'','body'=>'','link'=>'account.php?tab=notifications','custom'=>''];
$results=[];$error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
    $f['to']=trim((string)($_POST['to']??''));
    $f['title']=trim((string)($_POST['title']??''));
    $f['body']=trim((string)($_POST['body']??''));
    $f['link']=(string)($_POST['link']??'account.php');
    $f['custom']=trim((string)($_POST['custom']??''));
    try{
        if(!verify_csrf($_POST['csrf']??''))throw new DomainException('Session expired. Refresh and try again.');
        if($f['title']===''||$f['body']==='')throw new DomainException('Title and message are required.');
        if(mb_strlen($f['title'])>120)throw new DomainException('Title can be at most 120 characters.');
        if(mb_strlen($f['body'])>400)throw new DomainException('Message can be at most 400 characters.');
        $link=$f['link']==='custom'?$f['custom']:$f['link'];
        // only site-relative links (blocks javascript:, http://evil, //evil)
        if($link===''||!preg_match('/^(?![a-z][a-z0-9+.\-]*:)(?!\/\/)[A-Za-z0-9_\-.\/?=&%#]{1,200}$/i',$link))
            throw new DomainException('Link must be a page on this site, like products.php or orders.php.');
        $ids=array_values(array_unique(array_filter(array_map('trim',preg_split('/[\s,;]+/',$f['to'])))));
        if(!$ids)throw new DomainException('Enter at least one customer email or phone number.');
        if(count($ids)>50)throw new DomainException('You can send to at most 50 customers at once.');
        $sent=[];
        foreach($ids as $id){
            $u=notifyFindUser($id);
            if($u===false){$results[]=[$id,'bad','Not a valid email or 10-digit phone number'];continue;}
            if(!$u){$results[]=[$id,'bad','No customer is linked to this email/phone'];continue;}
            if(!empty($u['archived'])){$results[]=[$id,'bad',$u['name'].' is in the recycle bin'];continue;}
            if(isset($sent[$u['id']])){$results[]=[$id,'bad','Same customer as above, skipped'];continue;}
            bcq('INSERT INTO bc_notifications (user_id,title,body,link) VALUES (?,?,?,?)',[(int)$u['id'],$f['title'],$f['body'],$link]);
            $sent[$u['id']]=1;
            if(function_exists('bcLog'))bcLog((int)$u['id'],'Notification sent',$f['title']);
            $results[]=[$id,'ok','Sent to '.$u['name'].' ('.$u['email'].')'];
        }
        if($sent){$f['title']=$f['body']='';$f['to']=implode(', ',array_column(array_filter($results,fn($r)=>$r[1]==='bad'),0));}
    }catch(DomainException $e){$error=$e->getMessage();}
    catch(Throwable $e){$error='Could not send. Make sure the notifications table exists (run database/migrations_v2.sql).';}
}
$token=esc(get_csrf_token());
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Send notification · <?=esc(SITE_NAME)?></title><link rel="stylesheet" href="operations.css">
<link rel="stylesheet" href="studio.css?v=4">
<style>
.nf{display:grid;gap:14px;max-width:680px}
.nf label{display:grid;gap:5px;font-weight:600;font-size:13px}
.nf input,.nf textarea,.nf select{width:100%;padding:10px 12px;border:1px solid var(--line,#e7e1d8);border-radius:9px;font:inherit;background:#fff;color:inherit}
.nf small{font-weight:400;color:#756960}
.nf button{justify-self:start}
.nres{list-style:none;padding:0;margin:0 0 16px;display:grid;gap:6px}
.nres li{padding:9px 12px;border-radius:9px;font-size:13px}
.nres .ok{background:#e9f6ec;color:#1d5b2b}.nres .bad{background:#fdecea;color:#8a1f17}
</style>
<body class="bc ops"><?php require __DIR__.'/shell.php'; ?><main>
<header><div><small>BUTTERCRUNCH &nbsp; / &nbsp; ADMIN</small><h1>Send notification</h1></div></header>
<?php if($error): ?><p role="alert"><?=esc($error)?></p><?php endif ?>
<?php if($results): ?><ul class="nres"><?php foreach($results as [$id,$st,$msg]): ?><li class="<?=$st?>"><b><?=esc($id)?></b> — <?=esc($msg)?></li><?php endforeach ?></ul><?php endif ?>
<section style="padding:22px">
<p>Enter the customer's registered <b>email or phone number</b>. The notification appears in that customer's bell icon and in My Notifications.</p>
<form method="post" class="nf"><input type="hidden" name="csrf" value="<?=$token?>">
<label>Customer email or phone
<textarea name="to" rows="2" required placeholder="name@example.com, 9876543210"><?=esc($f['to'])?></textarea>
<small>Separate multiple customers with commas or new lines (max 50). Phone works with or without +91.</small></label>
<label>Title <input name="title" required maxlength="120" value="<?=esc($f['title'])?>" placeholder="e.g. A special offer for you"></label>
<label>Message <textarea name="body" required rows="4" maxlength="400" placeholder="Write the notification text"><?=esc($f['body'])?></textarea></label>
<label>When the customer taps it, open
<select name="link" id="nlink"><?php foreach($allowedLinks as $k=>$v): ?><option value="<?=esc($k)?>" <?=$f['link']===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?><option value="custom" <?=$f['link']==='custom'?'selected':''?>>Other page…</option></select></label>
<label id="ncustom" <?=$f['link']==='custom'?'':'hidden'?>>Page on this site <input name="custom" maxlength="200" value="<?=esc($f['custom'])?>" placeholder="product-details.php?id=3"></label>
<button class="btn" type="submit">Send notification</button>
</form></section></main>
<script>
const s=document.getElementById('nlink'),c=document.getElementById('ncustom');
s.onchange=()=>{c.hidden=s.value!=='custom'};
</script>
</body></html>
