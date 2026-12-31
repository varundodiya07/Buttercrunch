<?php
require_once __DIR__ . '/../config/config.php';
require_admin();
require_once __DIR__ . '/../includes/pdf_invoice.php';

$ordNum = trim((string)($_GET['ord'] ?? ''));
$ordId = (int)($_GET['id'] ?? 0);

if ($ordNum !== '') {
    $order = bcq("SELECT * FROM orders WHERE order_number = ? LIMIT 1", [$ordNum])->fetch(PDO::FETCH_ASSOC);
} elseif ($ordId > 0) {
    $order = bcq("SELECT * FROM orders WHERE id = ? LIMIT 1", [$ordId])->fetch(PDO::FETCH_ASSOC);
} else {
    $order = false;
}

if (!$order) {
    http_response_code(404);
    exit('Order invoice not found.');
}

$items = bcq("SELECT oi.*, p.name, COALESCE(NULLIF(oi.variant_label,''),p.weight) AS weight, p.sku FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?", [(int)$order['id']])->fetchAll(PDO::FETCH_ASSOC);
$customer = bcq("SELECT name, email, phone FROM users WHERE id=?", [(int)$order['user_id']])->fetch(PDO::FETCH_ASSOC) ?: [];

bc_output_invoice_pdf($order, $items, $customer);
