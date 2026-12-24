<?php
require_once __DIR__ . '/config/config.php';
require_login();
$tabMap = ['info' => 'profile', 'avatar' => 'profile', 'security' => 'password', 'activity' => 'dashboard'];
$t = $tabMap[$_GET['tab'] ?? 'info'] ?? 'profile';
header('Location: account.php?tab=' . $t);
exit;
