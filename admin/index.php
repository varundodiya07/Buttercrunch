<?php
require_once __DIR__.'/../config/config.php';
require_admin();
require __DIR__.'/worklist.php';
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Kolkata');
$days=in_array((int)($_GET['days']??30),[7,30,90],true)?(int)($_GET['days']??30):30;
$start=new DateTimeImmutable('today -'.($days-1).' days');
$previous=bcq("SELECT COUNT(*) AS orders_count, COALESCE(SUM(CASE WHEN order_status='Delivered' THEN total_amount ELSE 0 END),0) AS sales,
 COUNT(CASE WHEN order_status='Delivered' THEN 1 END) AS delivered, COUNT(CASE WHEN order_status='Cancelled' THEN 1 END) AS cancelled
 FROM orders WHERE created_at>=? AND created_at<?",[$start->modify("-$days days")->format('Y-m-d'),$start->format('Y-m-d')])->fetch();
$dates=[];
for($i=0;$i<$days;$i++) $dates[$start->modify("+$i days")->format('Y-m-d')]=0;
$totals=bcq("SELECT COUNT(*) AS orders_count,COALESCE(SUM(CASE WHEN order_status='Delivered' THEN total_amount ELSE 0 END),0) AS sales,
COUNT(CASE WHEN order_status='Delivered' THEN 1 END) AS delivered,COUNT(CASE WHEN order_status='Cancelled' THEN 1 END) AS cancelled FROM orders WHERE created_at>=? AND created_at<?",[$start->format('Y-m-d'),date('Y-m-d',strtotime('tomorrow'))])->fetch();
foreach(bcq("SELECT DATE(created_at) AS d,SUM(total_amount) AS sales FROM orders WHERE order_status='Delivered' AND created_at>=? GROUP BY DATE(created_at)",[$start->format('Y-m-d')]) as $row){
 if(isset($dates[$row['d']]))$dates[$row['d']]=(float)$row['sales'];
}
$peak=max(1,max($dates));
$points=[];
foreach(array_values($dates) as $i=>$n)$points[]=round(640*$i/($days-1),2).','.round(177-160*$n/$peak,2);
$line=implode(' ',$points);
$queue=['Pending'=>0,'Processing'=>0,'Shipped'=>0];
foreach(bcq('SELECT order_status,COUNT(*) AS n FROM orders GROUP BY order_status') as $r)if(isset($queue[$r['order_status']]))$queue[$r['order_status']]=$r['n'];
$latest=bcq('SELECT o.order_number,o.order_status,o.total_amount,u.name FROM orders o LEFT JOIN users u ON o.user_id=u.id ORDER BY o.id DESC LIMIT 6')->fetchAll();
$stock=bcq('SELECT name,weight,stock FROM products WHERE stock<=5 ORDER BY stock,name LIMIT 5')->fetchAll();
$low=bcq('SELECT COUNT(*) FROM products WHERE stock<=5')->fetchColumn();
$range='&amp;from='.$start->format('Y-m-d').'&amp;to='.date('Y-m-d');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard · ButterCrunch</title><link rel="stylesheet" href="studio.css?v=5"></head>
<body class="bc home"><?php require __DIR__.'/shell.php';?>
<main>
<div class="bc-row"><div><div class="eyebrow"><?=date('l · j F Y')?></div><h1>Store overview</h1></div>
<div class="bc-actions"><a class="outline" href="operations.php?view=sales<?=$range?>&amp;csv=1">↓ Export orders</a><a class="gold" href="products.php#add">＋ Add product</a></div></div>
<div class="bc-row period"><span>Orders placed in the last <?=$days?> days</span><div class="segments"><?php foreach([7,30,90] as $n):?><a href="?days=<?=$n?>" <?=$days===$n?'aria-current="true"':''?>><?=$n?> days</a><?php endforeach?></div></div>
<div class="metrics">
<?php foreach(['Delivered sales'=>'₹'.number_format($totals['sales'],2),'Orders placed'=>number_format($totals['orders_count']),'Delivered'=>number_format($totals['delivered']),'Cancelled'=>number_format($totals['cancelled'])] as $k=>$v):
$field=match($k){'Delivered sales'=>'sales','Orders placed'=>'orders_count','Delivered'=>'delivered','Cancelled'=>'cancelled'};
$delta=$totals[$field]-$previous[$field];?>
<a href="operations.php?view=<?=$k==='Delivered sales'?'overview':'sales'?><?=$range?>"><span><?=$k?> <i>↗</i></span><b><?=$v?></b><small class="work-delta"><?=$delta==0?'No change':(($delta>0?'+':'−').($field==='sales'?'₹':'').number_format(abs($delta),$field==='sales'?2:0))?> vs prior <?=$days?> days</small></a>
<?php endforeach?></div>
<section class="work-strip">
<div class="bc-row"><h2>Needs attention</h2><a href="actions.php">Action centre →</a></div>
<p>Open tasks across all dates</p>
<div class="work-links">
<?php foreach (['orders','dispatch','shipped','upi','cod','refunds','requests','tickets','questions','reviews','contact','stock','packs','balance'] as $key):
if(empty($workCounts[$key])) continue; ?>
<a href="actions.php?group=<?=$key?>"><b><?=$workCounts[$key]?></b> <?=$work[$key][0]?></a>
<?php endforeach ?>
<?php if (!array_sum($workCounts)): ?>All queues are clear.<?php endif ?>
</div></section>
<div class="dash-grid">
<section><div class="bc-row"><h2>Sales trend</h2><a href="operations.php?view=overview<?=$range?>">Daily report ↗</a></div>
<p>Delivered sales by order date</p>
<?php if(max($dates)>0):?>
<div class="plot"><span>₹<?=number_format($peak,2)?></span>
<svg viewBox="0 0 640 182" preserveAspectRatio="none" role="img" aria-label="Daily delivered sales, peak ₹<?=number_format($peak,2)?>">
<defs><linearGradient id="fill" x2="0" y2="1"><stop stop-color="#ed9d38" stop-opacity=".48"/><stop offset="1" stop-color="#ed9d38" stop-opacity=".02"/></linearGradient></defs>
<path d="M0 17H640M0 57H640M0 97H640M0 137H640M0 177H640" stroke="#e9e5dd" stroke-dasharray="5 5"/>
<polygon points="0,177 <?=$line?> 640,177" fill="url(#fill)"/><polyline points="<?=$line?>" fill="none" stroke="#c56114" stroke-width="3" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
<?php foreach($points as $i=>$pt):[$x,$y]=explode(',',$pt);?><circle cx="<?=$x?>" cy="<?=$y?>" r="<?=$days===7?4:2.5?>" fill="#b55911"><title><?=array_keys($dates)[$i]?> · ₹<?=number_format(array_values($dates)[$i],2)?></title></circle><?php endforeach?></svg>
<div class="bc-row"><?php for($i=0;$i<=3;$i++):?><span><?=$start->modify('+'.round(($days-1)*$i/3).' days')->format('j M')?></span><?php endfor?></div></div>
<?php else:?><div class="empty">No delivered sales in this period.<br><a href="orders.php">Review orders →</a></div><?php endif?>
</section>
<section><h2>Fulfilment</h2><p>All open orders</p>
<?php foreach($queue as $state=>$count):?><a class="queue <?=$state?>" href="orders.php?status=<?=$state?>"><span><?=$state?></span><b><?=$count?> →</b></a><?php endforeach?>
<a class="queue" href="operations.php?view=inventory"><span>Low or empty stock</span><b><?=$low?> →</b></a></section>
<section><div class="bc-row"><h2>Latest orders</h2><a href="orders.php">View all ↗</a></div>
<?php if(!$latest):?><p>No orders yet.</p><?php endif?>
<?php foreach($latest as $r):?><a class="bc-order" href="orders.php?search=<?=urlencode($r['order_number'])?>"><span><?=sanitize($r['name']??'Customer')?><small><?=sanitize($r['order_number'])?></small></span><em class="<?=sanitize($r['order_status'])?>"><?=sanitize($r['order_status'])?></em><b>₹<?=number_format($r['total_amount'],2)?></b></a><?php endforeach?></section>
<section><div class="bc-row"><h2>Stock alerts</h2><a href="operations.php?view=inventory">Inventory ↗</a></div><p>Five units or fewer</p>
<?php if(!$stock):?><p>No low-stock products.</p><?php endif?>
<?php foreach($stock as $r):?><a class="queue" href="products.php?search=<?=urlencode($r['name'])?>"><span><?=sanitize($r['name'])?><small><?=sanitize($r['weight'])?></small></span><b><?=$r['stock']?> left</b></a><?php endforeach?></section>
</div></main></body></html>