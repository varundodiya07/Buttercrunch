<?php
require_once __DIR__ . '/../config/config.php';
require_admin();

$message = '';
$error = '';

require_once __DIR__.'/../includes/operations.php';
$steps=['Pending'=>['Processing','Cancelled'],'Processing'=>['Shipped','Cancelled'],'Shipped'=>['Delivered']];
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['update_status'])) {
    try {
        opCheck(verify_csrf($_POST['csrf_token']??''),'Refresh the page and retry.');
        opCheck(bcq('SELECT id FROM admins WHERE id=?',[$_SESSION['admin_id']])->fetchColumn());
        opTables();
        opApply(['action'=>'order','id'=>$_POST['order_id']??0,'status'=>$_POST['order_status']??'']);
        $message='Order updated and recorded.';
    } catch(Throwable $e){
        $error=$e instanceof DomainException?$e->getMessage():'Order update failed. Please refresh.';
    }
}
$status_filter = sanitize($_GET['status'] ?? '');
$search_query = sanitize($_GET['search'] ?? '');

$sql = "SELECT o.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone 
        FROM orders o 
        LEFT JOIN users u ON o.user_id = u.id 
        WHERE 1=1";
$params = [];

if (!empty($status_filter)) {
    $sql .= " AND o.order_status = ?";
    $params[] = $status_filter;
}

if (!empty($search_query)) {
    $sql .= " AND (o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
    $params[] = "%{$search_query}%";
    $params[] = "%{$search_query}%";
    $params[] = "%{$search_query}%";
}

$sql .= " ORDER BY o.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_orders_count = $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn() ?: 0;
$pending_orders_count = $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'Pending'")->fetchColumn() ?: 0;
$processing_orders_count = $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'Processing'")->fetchColumn() ?: 0;
$shipped_orders_count = $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'Shipped'")->fetchColumn() ?: 0;
$completed_orders_count = $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'Delivered'")->fetchColumn() ?: 0;
$total_sales_value = $pdo->query("SELECT SUM(total_amount) FROM orders WHERE order_status != 'Cancelled'")->fetchColumn() ?: 0.00;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders | <?= SITE_NAME ?> Admin Panel</title>
    <!-- Bootstrap 5 CSS -->
    <link href="catalog.css?v=2" rel="stylesheet">
    <!-- Font Awesome -->
    
    <style>
        :root {
            --sidebar-bg: #2C1810;
            --sidebar-hover: #3D2314;
            --accent-gold: #D4A359;
        }

        body {
            background-color: #F8F9FA;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        .sidebar-link {
            color: #D1C4BC;
            text-decoration: none;
            padding: 12px 18px;
            display: flex;
            align-items: center;
            border-radius: 8px;
            margin-bottom: 4px;
            transition: all 0.2s ease;
            font-weight: 500;
        }

        .sidebar-link:hover, .sidebar-link.active {
            background-color: var(--sidebar-hover);
            color: var(--accent-gold);
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .badge-pending { background-color: #6c757d; color: #fff; }
        .badge-processing { background-color: #ffc107; color: #000; }
        .badge-shipped { background-color: #0dcaf0; color: #000; }
        .badge-delivered { background-color: #198754; color: #fff; }
        .badge-cancelled { background-color: #dc3545; color: #fff; }

        .order-status-select {
            font-size: 0.85rem;
            border-radius: 20px;
            padding: 4px 12px;
            cursor: pointer;
        }
    </style>
<link rel="stylesheet" href="studio.css?v=4"></head><body class="bc legacy"><?php require __DIR__."/shell.php"; ?><div class="bc-page"><div><div>
            
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 bg-white p-3 rounded-3 shadow-sm">
                <div>
                    <h4 class="fw-bold text-dark mb-0"><i class="fas fa-shopping-bag text-warning me-2"></i>Orders</h4>
                    <p class="text-muted small mb-0">Track order statuses, view items, print invoices, and update fulfillments.</p>
                </div>
                <div class="mt-2 mt-sm-0">
                    <span class="badge bg-dark text-warning fs-6 px-3 py-2 rounded-pill">
                        <i class="fas fa-sack-dollar me-1"></i> Non-cancelled value: <?= CURRENCY . number_format($total_sales_value, 2) ?>
                    </span>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-1"></i> <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss">×</button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-1"></i> <?= $error ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss">×</button>
                </div>
            <?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-primary">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">Total Orders</span>
                                <h3 class="fw-bold text-primary mb-0 mt-1"><?= $total_orders_count ?></h3>
                            </div>
                            <div class="bg-primary text-white rounded-3 p-3">
                                <i class="fas fa-boxes-packing fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-secondary">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">Pending Fulfillments</span>
                                <h3 class="fw-bold text-secondary mb-0 mt-1"><?= $pending_orders_count ?></h3>
                            </div>
                            <div class="bg-secondary text-white rounded-3 p-3">
                                <i class="fas fa-clock fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-warning">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">In Processing / Transit</span>
                                <h3 class="fw-bold text-warning mb-0 mt-1"><?= $processing_orders_count + $shipped_orders_count ?></h3>
                            </div>
                            <div class="bg-warning text-dark rounded-3 p-3">
                                <i class="fas fa-truck-fast fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-success">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">Completed & Delivered</span>
                                <h3 class="fw-bold text-success mb-0 mt-1"><?= $completed_orders_count ?></h3>
                            </div>
                            <div class="bg-success text-white rounded-3 p-3">
                                <i class="fas fa-circle-check fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <form method="GET" action="orders.php" class="row g-3">
                        <div class="col-md-5">
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control" placeholder="Search Order #, Customer Name, or Email..." value="<?= $search_query ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <select name="status" class="form-select">
                                <option value="">All Order Statuses</option>
                                <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="Processing" <?= $status_filter === 'Processing' ? 'selected' : '' ?>>Processing</option>
                                <option value="Shipped" <?= $status_filter === 'Shipped' ? 'selected' : '' ?>>Shipped</option>
                                <option value="Delivered" <?= $status_filter === 'Delivered' ? 'selected' : '' ?>>Delivered</option>
                                <option value="Cancelled" <?= $status_filter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-dark w-100"><i class="fas fa-filter me-1"></i> Filter</button>
                        </div>
                        <div class="col-md-1">
                            <a href="orders.php" class="btn btn-outline-secondary w-100" title="Reset Filters">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Order #</th>
                                    <th>Customer Details</th>
                                    <th>Amount</th>
                                    <th>Payment</th>
                                    <th>Fulfillment Status</th>
                                    <th>Order Date</th>
                                    <th class="text-end me-3" style="width: 150px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($orders)): ?>
                                    <?php foreach ($orders as $order): ?>
                                        <?php
                                            // Fetch items for this order for modal injection
                                            $item_stmt = $pdo->prepare("SELECT oi.*, p.name, p.image 
                                                                        FROM order_items oi 
                                                                        JOIN products p ON oi.product_id = p.id 
                                                                        WHERE oi.order_id = ?");
                                            $item_stmt->execute([$order['id']]);
                                            $order_items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);

                                            $badge_class = 'badge-' . strtolower($order['order_status']);
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-light text-dark border fs-6 fw-bold"><?= sanitize($order['order_number']) ?></span>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark fs-6"><?= sanitize($order['customer_name'] ?? 'Guest Customer') ?></div>
                                                <small class="text-muted"><i class="fas fa-envelope me-1"></i><?= sanitize($order['customer_email'] ?? 'N/A') ?></small>
                                            </td>
                                            <td class="fw-bold text-success fs-6">
                                                <?= CURRENCY . number_format($order['total_amount'], 2) ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary px-2 py-1">
                                                    <i class="fas fa-credit-card me-1"></i><?= sanitize($order['payment_method']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <!-- Quick Update Status Form -->
                                                <form method="POST" action="orders.php" class="d-inline-block">
                                                    <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
                                                    <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                    <input type="hidden" name="update_status" value="1">
                                                    <select name="order_status" class="form-select form-select-sm fw-bold border-0 shadow-sm order-status-select <?= $badge_class ?>" onchange="if(this.value!=='Cancelled' || confirm('Cancel and restore stock?')) this.form.submit(); else this.selectedIndex=0">
                                                        <option selected disabled><?= sanitize($order['order_status']) ?></option><?php foreach($steps[$order['order_status']]??[] as $choice): ?><option><?= $choice ?></option><?php endforeach ?></select>
                                                </form>
                                            </td>
                                            <td class="small text-muted">
                                                <i class="far fa-calendar-alt me-1"></i><?= date('M d, Y', strtotime($order['created_at'])) ?><br>
                                                <small class="text-muted"><?= date('h:i A', strtotime($order['created_at'])) ?></small>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary me-1" onclick='viewAdminOrderDetails(<?= json_encode($order, JSON_HEX_APOS) ?>, <?= json_encode($order_items, JSON_HEX_APOS) ?>)'>
                                                    View
                                                </button>
                                                <a class="btn btn-sm btn-outline-secondary" href="operations.php?view=history&amp;order=<?= (int)$order['id'] ?>">History</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="fas fa-receipt display-5 d-block mb-2 text-secondary"></i>
                                            No customer orders found matching your search query or status filter.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<dialog class="modal" id="adminOrderModal" >
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-3 border-0">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold" id="adminModalOrderTitle">Order Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close">×</button>
            </div>
            <div class="modal-body p-4" id="adminModalOrderBody">
                <!-- Dynamically Populated via JS -->
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning fw-bold px-4" onclick="window.print()"><i class="fas fa-print me-1"></i> Print Invoice</button>
            </div>
        </div>
    </div>
</dialog>
<script>
function viewAdminOrderDetails(order, items) {
    document.getElementById('adminModalOrderTitle').textContent = 'Order Breakdown #' + order.order_number;

    const safe = row => Object.fromEntries(Object.entries(row).map(([key,value])=>[
        key, typeof value==='string' ? value.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#39;') : value
    ]));
    order=safe(order);
    items=items.map(safe);
    let itemsHtml = items.map(item => `
        <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div class="d-flex align-items-center">
                <img src="../uploads/${item.image || 'default.jpg'}" style="width: 48px; height: 48px; object-fit: cover;" class="rounded me-3 border" onerror="this.hidden=true">
                <div>
                    <h6 class="mb-0 fw-bold text-dark">${item.name} ${item.variant_label || ""}</h6>
                    <small class="text-muted">Quantity: ${item.quantity} × <?= CURRENCY ?>${parseFloat(item.price).toFixed(2)}</small>
                </div>
            </div>
            <span class="fw-bold text-dark"><?= CURRENCY ?>${(parseFloat(item.price) * parseInt(item.quantity)).toFixed(2)}</span>
        </div>
    `).join('');

    let bodyHtml = `
        <div class="row g-3 mb-4 p-3 bg-light rounded-3 border">
            <div class="col-md-6">
                <h6 class="fw-bold text-dark mb-2"><i class="fas fa-user me-1 text-warning"></i>Customer Profile</h6>
                <div class="small mb-1"><strong>Name:</strong> ${order.customer_name || 'Guest Customer'}</div>
                <div class="small mb-1"><strong>Email:</strong> ${order.customer_email || 'N/A'}</div>
                <div class="small"><strong>Phone:</strong> ${order.customer_phone || 'N/A'}</div>
            </div>
            <div class="col-md-6 border-start-md">
                <h6 class="fw-bold text-dark mb-2"><i class="fas fa-location-dot me-1 text-warning"></i>Shipping Address</h6>
                <div class="small text-muted">${order.shipping_address ? order.shipping_address.replace(/\n/g, '<br>') : 'N/A'}</div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold text-dark mb-0"><i class="fas fa-cookie me-1 text-warning"></i>Purchased Items</h6>
            <span class="badge bg-dark text-warning fw-bold">Payment Method: ${order.payment_method}</span>
        </div>

        <div class="mb-4">${itemsHtml}</div>

        <div class="p-3 border rounded-3 bg-white">
            <div class="d-flex justify-content-between small mb-1">
                <span class="text-muted">Subtotal:</span>
                <span><?= CURRENCY ?>${parseFloat(order.subtotal).toFixed(2)}</span>
            </div>
            <div class="d-flex justify-content-between small mb-1 text-danger">
                <span>Discount Code Savings:</span>
                <span>-<?= CURRENCY ?>${parseFloat(order.discount).toFixed(2)}</span>
            </div>
            <div class="d-flex justify-content-between small"><span>Delivery + gift wrap</span><span><?= CURRENCY ?>${(Number(order.shipping_fee||0)+Number(order.gift_wrap_fee||0)).toFixed(2)}</span></div><hr class="my-2">
            <div class="d-flex justify-content-between fw-bold fs-5">
                <span>Order total:</span>
                <span class="text-success"><?= CURRENCY ?>${parseFloat(order.total_amount).toFixed(2)}</span>
            </div>
        </div>
    `;

    document.getElementById('adminModalOrderBody').innerHTML = bodyHtml;
    document.getElementById('adminOrderModal').showModal();
}
</script>

</body>
</html>