<?php
if(!defined('SITE_NAME')){http_response_code(404);exit;}
$bcSections=[
 'Workspace'=>['index'=>'Dashboard','actions'=>'Action centre','orders'=>'Orders','payments'=>'Payments','upi'=>'UPI & COD', /* BC-UPI7 */'products'=>'Products','categories'=>'Categories','users'=>'Customers','storefront'=>'Storefront','notify'=>'Send notification','connections'=>'Store links'],
 'Operations'=>['inventory'=>'Inventory','expiry'=>'Batch expiry','coupons'=>'Coupons','support'=>'Support desk','reviews'=>'Reviews','expenses'=>'Expenses'],
 'Insights'=>['overview'=>'Sales overview','sales'=>'Order report','rank'=>'Product sales','clients'=>'Top customers','history'=>'Order timeline','audit'=>'Activity log']
];
$bcIcons=[
 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
 'M9 5h12M9 12h12M9 19h12M2 5l2 2 3-4M2 12l2 2 3-4M2 19l2 2 3-4',
 'M4 8h16l1 13H3L4 8 M8 10V6a4 4 0 0 1 8 0v4',
 'M2 5h20v14H2zM2 10h20M6 15h4',
 'M3 3h6v6H3zM15 3h6v6h-6zM3 15h6v6H3zM14 14h3v3h4v4M14 20h2',
 'M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10M7 5l9 5',
 'M3 5h7l2 3h9v12H3zM3 11h18',
 'M15 21v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M16 4q6 3 0 7M18 15q4 1 4 6',
 'M3 9l2-5h14l2 5M3 9h18v11H3zM9 20v-7h6v7',
 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
 'M3 21V8l9-6 9 6v13H3M7 21V11h10v10M7 15h10',
 'M3 5h18v16H3zM3 10h18M7 3v4M17 3v4M8 15h3',
 'M3 3h9l10 10-9 9L3 12zM8 8h.1',
 'M3 18V9a9 9 0 0 1 18 0v9h-4v-7h4M3 11h4v7H3M19 18q0 4-7 4',
 'M12 2l3 7 7 .5-5.5 5 2 7-6.5-4-6.5 4 2-7-5.5-5L9 9z',
 'M20 7V4H3v16h17V7H3M21 11h-6v5h6z',
 'M3 3v18h18M6 15l5-6 4 3 6-8',
 'M5 2h14v20H5zM9 7h6M9 12h6M9 17h4',
 'M4 20v-7h3v7zM11 20V4h3v16zM18 20V9h3v11z',
 'M5 3h14v5a7 7 0 0 1-14 0zM5 5H2q0 6 5 6M19 5h3q0 6-5 6M12 15v6M8 21h8',
 'M3 11a9 9 0 1 1 2 7M3 5v6h6M12 7v5l4 2',
 'M2 12h5l3-8 4 16 3-8h5'
];
$bcActive=basename($_SERVER['SCRIPT_NAME'],'.php');
if($bcActive==='operations')$bcActive=$view;
$bcI=0;
$bcShowFinance=($workRole??bcq("SELECT role FROM bc_admin_access WHERE admin_id=?",[(int)$_SESSION['admin_id']])->fetchColumn())==='Super Admin';
?>
<link rel="stylesheet" href="workspace.css?v=3">
<link rel="stylesheet" href="admin-polish.css?v=1.0">
<nav class="bc-side" id="bcSide" aria-label="Admin sections">
<a class="bc-brand" href="index.php"><span></span>ButterCrunch</a>
<?php foreach($bcSections as $bcGroup=>$bcLinks):?>
<div class="bc-label"><?=$bcGroup?></div>
<?php foreach($bcLinks as $bcKey=>$bcTitle):
if(!$bcShowFinance && in_array($bcKey,['upi','payments'],true)){ $bcI++; continue; }
?>
<a class="bc-route" href="<?=$bcGroup==='Workspace'?$bcKey.'.php':'operations.php?view='.$bcKey?>" <?=$bcKey===$bcActive?'aria-current="page"':''?>>
<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="<?=$bcIcons[$bcI++]??$bcIcons[0]?>"/></svg><?=$bcTitle?></a>
<?php endforeach;endforeach;?>
<div class="bc-label">Security Center</div>
<?php
$bcSecLinks = [
    'overview' => 'Security Overview',
    'account'  => 'Account Information',
    'email'    => 'Email Management',
    'password' => 'Password Management',
    'google'   => 'Google Authentication',
    'sessions' => 'Active Sessions',
    'devices'  => 'Trusted Devices',
    'logins'   => 'Login History',
    'activity' => 'Security Activity',
    'recovery' => 'Recovery Settings',
];
$bcSecCurrent = $bcActive === 'security' ? (string)($_GET['section'] ?? 'overview') : '';
?>
<a class="bc-route" href="security.php?section=overview" <?= $bcActive === 'security' && $bcSecCurrent === 'overview' ? 'aria-current="page"' : '' ?>>
<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M12 2l8 4v6c0 5-3.5 9.5-8 10-4.5-.5-8-5-8-10V6l8-4zm-2 10l2 2 4-4"/></svg>Security Overview</a>
<?php foreach (array_slice($bcSecLinks, 1, null, true) as $bcSecKey => $bcSecLabel): ?>
<a class="bc-route bc-shortcut" href="security.php?section=<?= $bcSecKey ?>" <?= $bcActive === 'security' && $bcSecCurrent === $bcSecKey ? 'aria-current="page"' : '' ?>><?= sanitize($bcSecLabel) ?></a>
<?php endforeach ?>
<div class="bc-label">Customer care</div>
<?php foreach (['storefront.php#tracking'=>'Order tracking','storefront.php#returns'=>'Return requests','storefront.php#moderation'=>'Reviews & Q&A','connections.php?section=contact'=>'Messages','connections.php?section=pins'=>'Delivery PINs','connections.php?section=feedback'=>'Feedback','connections.php?section=newsletter'=>'Newsletter','connections.php?section=search'=>'Search trends'] as $bcUrl=>$bcText):?>
<a class="bc-route bc-shortcut" href="<?=$bcUrl?>"><?=sanitize($bcText)?></a>
<?php endforeach ?>
<div class="bc-label">Account</div><a class="bc-route" href="logout.php">Sign out →</a>
</nav>
<div id="bcShade"></div>
<div class="bc-top">
<button type="button" id="bcMenu" aria-label="Toggle navigation" aria-controls="bcSide" aria-expanded="false">☰</button>
<button type="button" id="bcFind"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/></svg> Search <span>the store</span><kbd>Ctrl K</kbd></button>
<a href="../index.php" target="_blank" rel="noopener" class="bc-store-pill"><i class="bc-live-dot" aria-hidden="true"></i><span>View store ↗</span></a>
<?php $bcAdminInit = strtoupper(substr(trim((string)($_SESSION['admin_name'] ?? 'Admin')), 0, 2)); ?>
<details><summary aria-label="Account menu"><b><?= sanitize($bcAdminInit) ?></b><span><?=sanitize($_SESSION['admin_name']??'Admin')?> ▾</span></summary>
<div><button type="button" id="bcTheme">Dark mode</button><a href="security.php?section=overview">Security Center</a><a href="users.php?log=1">Customer activity</a><a href="users.php?status=archived">Recycle bin</a><a href="logout.php">Sign out</a></div></details>
</div>
<dialog id="bcPalette" aria-label="Search store"><div><input id="bcQuery" type="search" placeholder="Find a page, product, order or customer" aria-label="Search"><button type="button" aria-label="Close search">×</button></div><div id="bcMatches"></div></dialog>
<script src="shell.js?v=5" defer></script>
