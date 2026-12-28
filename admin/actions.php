<?php
require_once __DIR__.'/../config/config.php';
require_admin();
header('Cache-Control: no-store, private');
require __DIR__.'/worklist.php';
$group=$_GET['group']??null;
if (!is_string($group)||!isset($work[$group])) $group=array_key_first(array_filter($workCounts))??'orders';
[$label,$cta,$fields,$source]=$work[$group];
$limit=20;
$pages=max(1,(int)ceil($workCounts[$group]/$limit));
$page=max(1,min($pages,(int)($_GET['page']??1)));
$offset=($page-1)*$limit;
$sort=match($group){'stock'=>'stock,id','packs'=>'v.stock,v.id',default=>'stamp,id'};
$items=bcq("SELECT $fields FROM $source ORDER BY $sort LIMIT $limit OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=sanitize($label)?> · Action centre · ButterCrunch</title><link rel="stylesheet" href="studio.css?v=5"></head>
<body class="bc home"><?php require __DIR__.'/shell.php';?>
<main>
<div class="bc-row"><div><div class="eyebrow">STORE OPERATIONS</div><h1>Action centre</h1></div>
<div class="bc-actions"><a class="outline" href="index.php">Dashboard</a><a class="gold" href="?group=<?=$group?>&amp;page=<?=$page?>">Refresh</a></div></div>
<div class="work-split">
<nav class="work-tabs" aria-label="Task groups">
<?php foreach($work as $key=>$spec): ?>
<a href="?group=<?=$key?>" <?=$group===$key?'aria-current="page"':''?>><span><?=$spec[0]?></span><b><?=$workCounts[$key]?></b></a>
<?php endforeach ?>
</nav>
<section class="work-items">
<div class="bc-row"><h2><?=$label?></h2><span><?=number_format($workCounts[$group])?> total</span></div>
<p><?=match($group){
 'stock','packs'=>'Five units or fewer, lowest stock first.',
 'refunds'=>'Approved requests without a linked refund entry. Check the ledger for prior direct refunds before recording a payment.',
 'balance'=>'Recorded totals differ from the itemized charges. Verify the original invoice before making any adjustment.',
 'cod'=>'Delivered orders without a recorded collection. Confirm receipt before marking them paid.',
 'orders'=>'Pending COD and paid UPI orders, oldest first.',
 'upi'=>'Match the amount and bank reference before approval.',
 default=>'Oldest first. Open a record to take action.'
}?></p>
<?php if (!$items): ?><div class="empty">No items in this queue.</div><?php endif ?>
<?php foreach($items as $item): ?>
<a class="work-item" href="<?=htmlspecialchars(workLink($group,$item),ENT_QUOTES,'UTF-8')?>">
<span><strong><?=sanitize($item['title']?:'Record #'.$item['id'])?></strong>
<small><?=sanitize(mb_strimwidth((string)$item['detail'],0,140,'…'))?></small></span>
<?php if ($item['stamp']): ?><time><?=date('d M Y',strtotime($item['stamp']))?></time><?php endif ?>
<b><?=$cta?> →</b></a>
<?php endforeach ?>
<?php if ($pages>1): ?><nav class="bc-row" aria-label="Results pages">
<?php if($page>1):?><a href="?group=<?=$group?>&amp;page=<?=$page-1?>">← Previous</a><?php endif ?>
<span>Page <?=$page?> of <?=$pages?></span>
<?php if($page<$pages):?><a href="?group=<?=$group?>&amp;page=<?=$page+1?>">Next →</a><?php endif ?>
</nav><?php endif ?>
</section></div></main></body></html>