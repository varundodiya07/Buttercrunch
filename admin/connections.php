<?php
require_once __DIR__.'/../config/config.php';
require_admin();
require_once __DIR__.'/../includes/operations.php';
header('Cache-Control: no-store');
bcCheck(bcq('SELECT id FROM admins WHERE id=?',[$_SESSION['admin_id']])->fetchColumn(),'Sign in again.');
$sections=['packs'=>'Product packs','pins'=>'Delivery PINs','contact'=>'Contact messages','feedback'=>'Feedback','reports'=>'Reported reviews','newsletter'=>'Newsletter','search'=>'Popular searches'];
$section=$_GET['section']??'packs';
if(!isset($sections[$section]))$section='packs';
$notice=$_SESSION['links_notice']??'';
unset($_SESSION['links_notice']);
function fieldValue($k,$max){
    $s=trim($_POST[$k]??'');
    bcCheck($s!=='' && mb_strlen($s)<=$max,"Check $k.");
    return $s;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
    bcCheck(verify_csrf($_POST['csrf']??''),'Refresh and try again.');
    $pdo->beginTransaction();
    $id=(int)($_POST['id']??0);
    if($section==='packs'){
        $pid=(int)($_POST['product']??0);
        $stock=filter_var($_POST['stock']??'',FILTER_VALIDATE_INT);
        $price=fieldValue('price',11);
        bcCheck($stock!==false && $stock>=0 && $stock<=1000000 && preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$price) && $price>0,'Check price and quantity.');
        $product=bcq('SELECT * FROM products WHERE id=? FOR UPDATE',[$pid])->fetch();
        bcCheck($product && $stock<=$product['stock'],'Pack stock cannot exceed total stock. Update inventory first.');
        $label=fieldValue('label',80);
        $weight=fieldValue('weight',50);
        if($id){
            $pack=bcq('SELECT * FROM product_variants WHERE id=? AND product_id=? FOR UPDATE',[$id,$pid])->fetch();
            bcCheck($pack && $pack['label']===$label && $pack['weight']===$weight,'Check the original pack details.');
            bcCheck((int)$pack['stock']===(int)$_POST['previous'],'Stock changed. Reload before updating.');
            bcq('UPDATE product_variants SET price=?,stock=? WHERE id=?',[$price,$stock,$id]);
        }else{
            bcCheck(!bcq('SELECT id FROM product_variants WHERE product_id=? AND label=? AND weight=?',[$pid,$label,$weight])->fetchColumn(),'That pack already exists.');
            $variantStmt=bcq('INSERT INTO product_variants(product_id,label,weight,price,stock) VALUES(?,?,?,?,?)' . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? ' RETURNING id' : ''),[$pid,$label,$weight,$price,$stock]);
            $id=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? $variantStmt->fetchColumn() : $pdo->lastInsertId();
        }
        opLog('Pack',$id,"Product #$pid · $label · $weight · ₹$price · $stock available");
    }elseif($section==='pins'){
        $pin=fieldValue('pin',6);
        $days=filter_var($_POST['days']??0,FILTER_VALIDATE_INT);
        bcCheck(preg_match('/^[1-9][0-9]{5}$/D',$pin)&&$days>=1&&$days<=90,'Check PIN and delivery days.');
        $rates=[];
        foreach(['standard_fee','express_fee','min_order','cod_limit'] as $key){
            bcCheck(isset($_POST[$key]) && is_string($_POST[$key]),'Reload the PIN form.');
            $value=trim($_POST[$key]);
            bcCheck($value==='' || preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$value),'Use a positive amount or zero, up to two decimals.');
            $rates[]=$value===''?null:$value;
        }
        bcq('INSERT INTO bc_pincodes(pincode,city,state,delivery_days,express_available,cod_available,is_serviceable,standard_fee,express_fee,min_order,cod_limit) VALUES(?,?,?,?,?,?,?,?,?,?,?) ' . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'ON CONFLICT (pincode) DO UPDATE SET city=EXCLUDED.city,state=EXCLUDED.state,delivery_days=EXCLUDED.delivery_days,express_available=EXCLUDED.express_available,cod_available=EXCLUDED.cod_available,is_serviceable=EXCLUDED.is_serviceable,standard_fee=EXCLUDED.standard_fee,express_fee=EXCLUDED.express_fee,min_order=EXCLUDED.min_order,cod_limit=EXCLUDED.cod_limit' : 'ON DUPLICATE KEY UPDATE city=VALUES(city),state=VALUES(state),delivery_days=VALUES(delivery_days),express_available=VALUES(express_available),cod_available=VALUES(cod_available),is_serviceable=VALUES(is_serviceable),standard_fee=VALUES(standard_fee),express_fee=VALUES(express_fee),min_order=VALUES(min_order),cod_limit=VALUES(cod_limit)'),[$pin,fieldValue('city',80),fieldValue('state',80),$days,(int)isset($_POST['express']),(int)isset($_POST['cod']),(int)isset($_POST['active']),...$rates]);
        opLog('Delivery',$pin,'PIN settings updated');
    }elseif($section==='contact'){
        bcq("UPDATE contact_messages SET status='Read' WHERE id=?",[$id]);
        opLog('Contact',$id,'Marked read');
    }else throw new DomainException('Read-only report.');
    $pdo->commit();
    $_SESSION['links_notice']='Saved.';
    header('Location: connections.php?section='.$section,true,303);exit;
 }catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    $notice=$e instanceof DomainException?$e->getMessage():'Unable to save changes.';
 }
}
$rows=bcq(match($section){
 'pins'=>'SELECT * FROM bc_pincodes ORDER BY pincode',
 'packs'=>'SELECT v.id,p.name,v.product_id,v.label,v.weight,v.stock,v.price FROM product_variants v JOIN products p ON p.id=v.product_id ORDER BY p.name,v.id',
 'contact'=>'SELECT id,created_at,name,email,subject,message,status FROM contact_messages ORDER BY id DESC',
 'feedback'=>'SELECT created_at,name,rating,category,message FROM bc_feedback ORDER BY id DESC',
 'reports'=>'SELECT rr.created_at,r.product_id,r.comment,rr.reason,r.status FROM bc_review_reports rr JOIN reviews r ON r.id=rr.review_id ORDER BY rr.id DESC',
 'newsletter'=>'SELECT email,status,created_at FROM bc_newsletter ORDER BY id DESC',
 'search'=>'SELECT query,COUNT(*) AS searches,MAX(results_count) AS results FROM bc_search_logs GROUP BY query ORDER BY searches DESC LIMIT 100'
})->fetchAll(PDO::FETCH_ASSOC);
function startLinkForm($id=0){echo '<form method="post"><input type="hidden" name="csrf" value="'.get_csrf_token().'"><input type="hidden" name="id" value="'.(int)$id.'">';}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Store links · ButterCrunch</title><link rel="stylesheet" href="operations.css"><link rel="stylesheet" href="studio.css?v=5">
<body class="bc ops"><?php require __DIR__.'/shell.php';?><main><small>STORE LINKS</small><h1><?=$sections[$section]?></h1>
<div class="tasks"><?php foreach($sections as $k=>$label):?><a href="?section=<?=$k?>"><?=$label?></a><?php endforeach?></div>
<?php if($notice):?><p role="alert"><?=sanitize($notice)?></p><?php endif?>
<?php if($section==='packs'):?><p>Pack purchases reduce both pack and product stock. Set pack stock to zero to stop sales of that pack.</p>
<?php startLinkForm();?><select name="product" required><option value="">Select product</option><?php foreach(bcq('SELECT id,name,stock FROM products ORDER BY name') as $p):?><option value="<?=$p['id']?>"><?=sanitize($p['name'])?> · <?=$p['stock']?> available</option><?php endforeach?></select>
<input name="label" placeholder="Pack label" required maxlength="80"><input name="weight" placeholder="Weight" required maxlength="50"><input type="number" name="price" step=".01" min=".01" placeholder="Price ₹" required><input type="number" name="stock" min="0" placeholder="Stock" required><button>Add pack</button></form>
<?php elseif($section==='pins'):?><p>Only listed PINs are eligible. Enter a new PIN or edit a listed PIN. Checkout requires an enabled delivery area and cash on delivery.</p>
<?php startLinkForm();?><input name="pin" placeholder="PIN" required pattern="[1-9][0-9]{5}"><input name="city" required placeholder="City"><input name="state" required placeholder="State"><input type="number" name="days" min="1" max="90" required placeholder="Days">
<fieldset style="flex:1 0 100%;grid-column:1/-1;border:0;padding:0;min-width:0">
<legend style="font-size:15px;font-weight:700">Delivery pricing &amp; order limits (₹)</legend>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:12px">
<?php foreach(['standard_fee'=>'Standard fee','express_fee'=>'Express fee','min_order'=>'Minimum subtotal','cod_limit'=>'COD maximum'] as $key=>$title):?>
<label style="display:grid;gap:6px"><?=$title?><input style="width:100%;min-width:0;box-sizing:border-box" type="number" min="0" max="99999999.99" step="0.01" name="<?=$key?>" placeholder="<?=str_contains($key,'fee')?'Store default':'No limit'?>"></label>
<?php endforeach?></div>
<p>Free standard delivery still applies above the store threshold. Minimum uses the subtotal before discounts. COD maximum uses the final payable amount.</p></fieldset>
<label><input type="checkbox" name="active"  checked> Active</label><label><input type="checkbox" name="express"> Express</label><label><input type="checkbox" name="cod" checked> COD</label><button>Save PIN</button></form>
<?php elseif($section==='reports'):?><a href="storefront.php">Manage reviews →</a><?php endif?>
<section><header><h2><?=count($rows)?> records</h2><input type="search" id="lookup" placeholder="Filter rows"></header>
<?php if($rows):?><div class="scroll"><table><thead><tr><?php foreach(array_keys($rows[0]) as $col):?><th><?=sanitize(str_replace('_',' ',$col))?></th><?php endforeach?><th></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr <?= in_array($section,['packs','contact'],true)?'id="'.($section==='packs'?'pack':'contact').'-'.(int)$r['id'].'"':'' ?>><?php foreach($r as $v):?><td><?=sanitize($v??"—")?></td><?php endforeach?><td>
<?php if($section==='packs'):startLinkForm($r['id']);?>
<input type="hidden" name="product" value="<?=$r['product_id']?>"><input type="hidden" name="label" value="<?=sanitize($r['label'])?>"><input type="hidden" name="weight" value="<?=sanitize($r['weight'])?>"><input type="hidden" name="previous" value="<?=$r['stock']?>">
<label>Price ₹ <input type="number" name="price" min=".01" step=".01" required value="<?=$r['price']?>"></label><label>Stock <input type="number" name="stock" min="0" required value="<?=$r['stock']?>"></label><button>Update</button></form>
<?php elseif($section==='pins'):?><button data-pin="<?=sanitize(json_encode($r))?>">Edit</button>
<?php elseif($section==='contact' && $r['status']!=='Read'):startLinkForm($r['id']);?><button>Mark read</button></form><?php endif?>
</td></tr><?php endforeach?></tbody></table></div><?php endif?></section></main>
<script>
document.querySelector('#lookup').oninput=function(){for(const row of document.querySelectorAll('tbody tr'))row.hidden=!row.textContent.toLowerCase().includes(this.value.toLowerCase())};
for(const button of document.querySelectorAll('[data-pin]'))button.onclick=()=>{
 const p=JSON.parse(button.dataset.pin),f=document.querySelector('main form').elements;
 for(const key of ['standard_fee','express_fee','min_order','cod_limit']) f[key].value=p[key]??'';
 f.pin.value=p.pincode;f.city.value=p.city;f.state.value=p.state;f.days.value=p.delivery_days;
 f.active.checked=!!Number(p.is_serviceable);f.express.checked=!!Number(p.express_available);f.cod.checked=!!Number(p.cod_available);f.pin.focus();
};
</script></body></html>