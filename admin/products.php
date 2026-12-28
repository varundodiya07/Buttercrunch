<?php
require_once __DIR__ . '/../config/config.php';
require_admin();

$message = '';
$error = '';

// Detect if POST payload exceeded server post_max_size
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
    $max_post = ini_get('post_max_size');
    $error = "Uploaded file size exceeds the server limit of {$max_post}. Please compress your video/images or increase 'post_max_size' in php.ini.";
}

// Helper function to safely build slug
function generate_clean_slug($string) {
    $string = str_replace(['&amp;', '&'], 'and', $string);
    $string = preg_replace('/[^a-zA-Z0-9\s-]/', '', $string);
    $string = preg_replace('/[\s-]+/', '-', $string);
    return strtolower(trim($string, '-'));
}

if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
    if ($id && verify_csrf($_GET['csrf'] ?? '')) {
        try {
            if (bcq("SELECT 1 FROM order_items WHERE product_id=? LIMIT 1",[$id])->fetchColumn()) {
                http_response_code(409); exit("This product has order history. Set stock to zero to stop sales.");
            }
            $stmt_img = $pdo->prepare("SELECT image FROM products WHERE id = ?");
            $stmt_img->execute([$id]);
            $old_img = $stmt_img->fetchColumn();

            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);

            if ($old_img && $old_img !== 'default.jpg' && file_exists(__DIR__ . "/../uploads/" . $old_img)) {
                @unlink(__DIR__ . "/../uploads/" . $old_img);
            }

            header("Location: products.php?msg=deleted");
            exit();
        } catch (PDOException $e) {
            $error = "Failed to delete product: " . $e->getMessage();
        }
    } elseif ($id) {
        $error = "Security validation token expired. Please refresh the page and try again.";
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "Product deleted successfully from the catalog.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['name'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security validation token expired. Please refresh the page and try again.";
    }
    $product_id = filter_var($_POST['product_id'] ?? 0, FILTER_VALIDATE_INT);
    $name = sanitize($_POST['name'] ?? '');
    $category_id = filter_var($_POST['category_id'] ?? 0, FILTER_VALIDATE_INT);
    $weight = sanitize($_POST['weight'] ?? '250g');
    $price = filter_var($_POST['price'] ?? 0, FILTER_VALIDATE_FLOAT);
    $discount_price = !empty($_POST['discount_price']) ? filter_var($_POST['discount_price'], FILTER_VALIDATE_FLOAT) : NULL;
    $stock = filter_var($_POST['stock'] ?? 0, FILTER_VALIDATE_INT);
    $description = sanitize($_POST['description'] ?? '');
    $ingredients = sanitize($_POST['ingredients'] ?? '');
    $nutrition_facts = sanitize($_POST['nutrition_facts'] ?? '');
    $featured = isset($_POST['featured']) ? 1 : 0;
    $best_seller = isset($_POST['best_seller']) ? 1 : 0;
    $video_input = sanitize($_POST['video_url'] ?? '');

    $slug = generate_clean_slug($name);

    if (!empty($error)) {
        // CSRF check already failed above; skip processing.
    } elseif (empty($name) || $category_id <= 0 || $price <= 0) {
        $error = "Please fill in all required fields (Product Name, Valid Category, and Price).";
    } else {
        $target_dir = __DIR__ . "/../uploads/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        // 1. Process Main Featured Image
        $image_filename = '';
        if (!empty($_FILES['image']['name'])) {
            $file_ext = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));
            $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];

            if (in_array($file_ext, $allowed_exts)) {
                $image_filename = 'prod_' . time() . '_' . rand(100, 999) . '.' . $file_ext;
                if (!move_uploaded_file($_FILES["image"]["tmp_name"], $target_dir . $image_filename)) {
                    $error = "Failed to save uploaded main image file.";
                }
            } else {
                $error = "Only JPG, PNG, and WEBP image files are allowed for main image.";
            }
        }

        // 2. Process Multi-Photo Gallery Uploads
        $gallery_files = [];
        if (!empty($_FILES['gallery']['name'][0])) {
            $allowed_gallery = ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'webm', 'mov'];
            foreach ($_FILES['gallery']['name'] as $key => $g_name) {
                if (!empty($g_name) && $_FILES['gallery']['error'][$key] === UPLOAD_ERR_OK) {
                    $g_ext = strtolower(pathinfo($g_name, PATHINFO_EXTENSION));
                    if (in_array($g_ext, $allowed_gallery)) {
                        $g_filename = 'gallery_' . time() . '_' . rand(1000, 9999) . '.' . $g_ext;
                        if (move_uploaded_file($_FILES['gallery']['tmp_name'][$key], $target_dir . $g_filename)) {
                            $gallery_files[] = $g_filename;
                        }
                    }
                }
            }
        }

        // 3. Process Direct Video File Upload
        $video_filename = $video_input;
        if (!empty($_FILES['video_file']['name']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
            $v_ext = strtolower(pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION));
            if (in_array($v_ext, ['mp4', 'webm', 'mov', 'ogg'])) {
                $v_filename = 'vid_' . time() . '_' . rand(100, 999) . '.' . $v_ext;
                if (move_uploaded_file($_FILES['video_file']['tmp_name'], $target_dir . $v_filename)) {
                    $video_filename = $v_filename;
                }
            }
        }

        if (empty($error)) {
            try {
                if ($product_id > 0) {
                    // Fetch existing gallery and video to preserve if no new files uploaded
                    $ex_stmt = $pdo->prepare("SELECT image, gallery, video FROM products WHERE id = ?");
                    $ex_stmt->execute([$product_id]);
                    $existing = $ex_stmt->fetch(PDO::FETCH_ASSOC);

                    $final_image = !empty($image_filename) ? $image_filename : ($existing['image'] ?? 'default.jpg');
                    
                    if (!empty($gallery_files)) {
                        $final_gallery = json_encode($gallery_files);
                    } else {
                        $final_gallery = $existing['gallery'] ?? '';
                    }

                    $final_video = !empty($video_filename) ? $video_filename : ($existing['video'] ?? '');

                    $sql = "UPDATE products SET category_id = ?, name = ?, slug = ?, description = ?, ingredients = ?, nutrition_facts = ?, weight = ?, price = ?, discount_price = ?, stock = ?, featured = ?, best_seller = ?, image = ?, gallery = ?, video = ? WHERE id = ?";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$category_id, $name, $slug, $description, $ingredients, $nutrition_facts, $weight, $price, $discount_price, $stock, $featured, $best_seller, $final_image, $final_gallery, $final_video, $product_id]);
                    
                    $message = "Product details and media gallery updated successfully!";
                } else {
                    $final_image = !empty($image_filename) ? $image_filename : 'default.jpg';
                    $final_gallery = !empty($gallery_files) ? json_encode($gallery_files) : '';
                    $final_video = $video_filename;

                    $sql = "INSERT INTO products (category_id, name, slug, description, ingredients, nutrition_facts, weight, price, discount_price, stock, featured, best_seller, image, gallery, video) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') $sql .= ' RETURNING id';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$category_id, $name, $slug, $description, $ingredients, $nutrition_facts, $weight, $price, $discount_price, $stock, $featured, $best_seller, $final_image, $final_gallery, $final_video]);
                    
                    $newId = (int)($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? $stmt->fetchColumn() : $pdo->lastInsertId());
                    bcq("UPDATE products SET sku=? WHERE id=? AND sku IS NULL",["BC-CK-".str_pad((string)$newId,4,"0",STR_PAD_LEFT),$newId]);
                    $message = "Product added to the storefront.";
                }
            } catch (PDOException $e) {
                $error = "Database operation failed: " . $e->getMessage();
            }
        }
    }
}

$search = sanitize($_GET['search'] ?? '');
$filter_cat = filter_var($_GET['category'] ?? 0, FILTER_VALIDATE_INT);

$sql = "SELECT p.*, c.name AS category_name FROM products p JOIN categories c ON p.category_id = c.id WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($filter_cat > 0) {
    $sql .= " AND p.category_id = ?";
    $params[] = $filter_cat;
}

$sql .= " ORDER BY p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch categories for dropdowns
$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Total counts for KPI badges
$total_prod_count = count($products);
$low_stock_count = $pdo->query("SELECT COUNT(*) FROM products WHERE stock <= 5")->fetchColumn() ?: 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products | <?= SITE_NAME ?> Admin</title>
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

        .prod-img-thumb {
            width: 55px;
            height: 55px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }

        .badge-low-stock {
            background-color: #dc3545;
            color: #fff;
        }
    </style>
<link rel="stylesheet" href="studio.css?v=5"></head><body class="bc legacy"><?php require __DIR__."/shell.php"; ?><div class="bc-page"><div><div>
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 bg-white p-3 rounded-3 shadow-sm">
                <div>
                    <h4 class="fw-bold text-dark mb-0"><i class="fas fa-cookie text-warning me-2"></i>Products</h4>
                    <p class="text-muted small mb-0">Create, edit, restock, and organize gourmet biscuit items.</p>
                </div>
                <div class="mt-2 mt-sm-0 d-flex gap-2">
                    <button type="button" class="btn btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#productModal" onclick="resetProductForm()">
                        <i class="fas fa-plus-circle me-1"></i> Add New Product
                    </button>
                </div>
            </div>

            <!-- Alerts -->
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

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <form method="GET" action="products.php" class="row g-3">
                        <div class="col-md-5">
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control" placeholder="Search product name or description..." value="<?= $search ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <select name="category" class="form-select">
                                <option value="0">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= $filter_cat == $cat['id'] ? 'selected' : '' ?>><?= sanitize($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-dark w-100"><i class="fas fa-filter me-1"></i> Filter</button>
                        </div>
                        <div class="col-md-1">
                            <a href="products.php" class="btn btn-outline-secondary w-100">Reset</a>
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
                                    <th style="width: 70px;">Image</th>
                                    <th>Product Details</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th>Stock</th>
                                    <th>Status Badges</th>
                                    <th class="text-end me-3" style="width: 150px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($products)): ?>
                                    <?php foreach ($products as $p): ?>
                                        <?php 
                                            $has_discount = (!empty($p['discount_price']) && $p['discount_price'] < $p['price']);
                                            $is_low_stock = ($p['stock'] <= 5);
                                        ?>
                                        <tr>
                                            <td>
                                                <img src="../uploads/<?= sanitize(!empty($p['image']) ? $p['image'] : 'default.jpg') ?>" class="prod-img-thumb" onerror="this.hidden=true">
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark fs-6"><?= sanitize($p['name']) ?></div>
                                                <small class="text-muted"><i class="fas fa-weight-hanging me-1"></i><?= sanitize($p['weight']) ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border"><?= sanitize($p['category_name']) ?></span>
                                            </td>
                                            <td>
                                                <?php if ($has_discount): ?>
                                                    <div class="fw-bold text-success"><?= CURRENCY . number_format($p['discount_price'], 2) ?></div>
                                                    <small class="text-muted text-decoration-line-through"><?= CURRENCY . number_format($p['price'], 2) ?></small>
                                                <?php else: ?>
                                                    <div class="fw-bold text-dark"><?= CURRENCY . number_format($p['price'], 2) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($is_low_stock): ?>
                                                    <span class="badge bg-danger px-2 py-1"><i class="fas fa-exclamation-triangle me-1"></i><?= $p['stock'] ?> Left</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success-subtle text-success border border-success px-2 py-1"><?= $p['stock'] ?> In Stock</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($p['featured']): ?>
                                                    <span class="badge bg-warning text-dark me-1"><i class="fas fa-star me-1"></i>Featured</span>
                                                <?php endif; ?>
                                                <?php if ($p['best_seller']): ?>
                                                    <span class="badge bg-info text-dark"><i class="fas fa-fire me-1"></i>Best Seller</span>
                                                <?php endif; ?>
                                                <?php if (!$p['featured'] && !$p['best_seller']): ?>
                                                    <span class="text-muted small">Standard</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary me-1" onclick='editProduct(<?= json_encode($p, JSON_HEX_APOS) ?>)'>
                                                    Edit
                                                </button>
                                                <a href="products.php?action=delete&id=<?= $p['id'] ?>&csrf=<?= urlencode(get_csrf_token()) ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this product?')">
                                                    Delete
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="fas fa-cookie display-5 d-block mb-2 text-secondary"></i>
                                            No products found matching your search query or filter.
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

<dialog class="modal" id="productModal" >
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-3 border-0">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold" id="productModalTitle">Add New Biscuit Product</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close">×</button>
            </div>
            <form method="POST" action="products.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
                <div class="modal-body p-4">
                    <input type="hidden" name="product_id" id="product_id" value="0">

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="name" class="form-label fw-bold small">Product Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="name" class="form-control" placeholder="e.g. Classic Golden Butter Delight" required>
                        </div>

                        <div class="col-md-4">
                            <label for="category_id" class="form-label fw-bold small">Category <span class="text-danger">*</span></label>
                            <select name="category_id" id="category_id" class="form-select" required>
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>"><?= sanitize($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label for="weight" class="form-label fw-bold small">Weight / Size</label>
                            <input type="text" name="weight" id="weight" class="form-control" placeholder="e.g. 250g" value="250g" required>
                        </div>

                        <div class="col-md-3">
                            <label for="price" class="form-label fw-bold small">Price (<?= CURRENCY ?>) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="price" id="price" class="form-control" placeholder="12.99" required>
                        </div>

                        <div class="col-md-3">
                            <label for="discount_price" class="form-label fw-bold small">Discount Price (<?= CURRENCY ?>)</label>
                            <input type="number" step="0.01" name="discount_price" id="discount_price" class="form-control" placeholder="Optional">
                        </div>

                        <div class="col-md-3">
                            <label for="stock" class="form-label fw-bold small">Stock Quantity <span class="text-danger">*</span></label>
                            <input type="number" name="stock" id="stock" class="form-control" placeholder="50" value="50" required>
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label fw-bold small">Product Description <span class="text-danger">*</span></label>
                            <textarea name="description" id="description" class="form-control" rows="3" placeholder="Handcrafted using traditional recipes with 100% real dairy butter..." required></textarea>
                        </div>

                        <div class="col-md-6">
                            <label for="ingredients" class="form-label fw-bold small">Ingredients</label>
                            <textarea name="ingredients" id="ingredients" class="form-control" rows="2" placeholder="Wheat Flour, Pure Butter, Sugar, Vanilla..."></textarea>
                        </div>

                        <div class="col-md-6">
                            <label for="nutrition_facts" class="form-label fw-bold small">Nutrition Facts</label>
                            <textarea name="nutrition_facts" id="nutrition_facts" class="form-control" rows="2" placeholder="Calories: 150/biscuit, Fat: 8g, Carbs: 18g..."></textarea>
                        </div>

                        <div class="col-md-6">
                            <label for="image" class="form-label fw-bold small">Primary Showcase Image</label>
                            <input type="file" name="image" id="image" class="form-control" accept="image/*">
                            <small class="text-muted">Main photo on product cards.</small>
                        </div>

                        <div class="col-md-6">
                            <label for="gallery" class="form-label fw-bold small"><i class="fas fa-images text-warning me-1"></i> Multi-Photo Gallery (Multiple Files)</label>
                            <input type="file" name="gallery[]" id="gallery" class="form-control" accept="image/*,video/*" multiple>
                            <small class="text-muted">Hold Ctrl/Cmd to select multiple extra photos or clips.</small>
                        </div>

                        <div class="col-md-6">
                            <label for="video_file" class="form-label fw-bold small"><i class="fas fa-video text-warning me-1"></i> Product Video File (Optional)</label>
                            <input type="file" name="video_file" id="video_file" class="form-control" accept="video/mp4,video/webm,video/mov">
                            <small class="text-muted">Upload local MP4 or WebM video clip.</small>
                        </div>

                        <div class="col-md-6">
                            <label for="video_url" class="form-label fw-bold small"><i class="fab fa-youtube text-danger me-1"></i> YouTube / Video Embed URL</label>
                            <input type="text" name="video_url" id="video_url" class="form-control" placeholder="https://www.youtube.com/watch?v=...">
                            <small class="text-muted">Or paste YouTube video link.</small>
                        </div>

                        <div class="col-12 d-flex align-items-center gap-4 pt-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="featured" id="featured" value="1">
                                <label class="form-check-label fw-bold small" for="featured">Featured Item</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="best_seller" id="best_seller" value="1">
                                <label class="form-check-label fw-bold small" for="best_seller">Best Seller</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning fw-bold px-4">Save Product &amp; Media</button>
                </div>
            </form>
        </div>
    </div>
</dialog>
<script>
document.querySelector('#productModal form').addEventListener('submit', function(e) {
    const mainImg = document.getElementById('image').files[0];
    const galleryFiles = document.getElementById('gallery').files;
    const videoFile = document.getElementById('video_file').files[0];

    let totalSize = 0;
    if (mainImg) totalSize += mainImg.size;
    if (videoFile) totalSize += videoFile.size;
    if (galleryFiles) {
        for (let i = 0; i < galleryFiles.length; i++) {
            totalSize += galleryFiles[i].size;
        }
    }

    // Check if total payload exceeds ~400MB (adjust as per server php.ini setting)
    const maxAllowedSize = 400 * 1024 * 1024; // 400MB in bytes
    if (totalSize > maxAllowedSize) {
        e.preventDefault();
        alert('Total uploaded file size (' + (totalSize / (1024*1024)).toFixed(1) + ' MB) exceeds the max allowed limit (400 MB). Please compress your video or select smaller images.');
    }
});

function resetProductForm() {
    document.getElementById('productModalTitle').textContent = 'Add New Biscuit Product';
    document.getElementById('product_id').value = '0';
    document.getElementById('name').value = '';
    document.getElementById('category_id').value = '';
    document.getElementById('weight').value = '250g';
    document.getElementById('price').value = '';
    document.getElementById('discount_price').value = '';
    document.getElementById('stock').value = '50';
    document.getElementById('description').value = '';
    document.getElementById('ingredients').value = '';
    document.getElementById('nutrition_facts').value = '';
    document.getElementById('video_url').value = '';
    document.getElementById('gallery').value = '';
    document.getElementById('video_file').value = '';
    document.getElementById('featured').checked = false;
    document.getElementById('best_seller').checked = false;
}

function editProduct(p) {
    document.getElementById('productModalTitle').textContent = 'Edit Product: ' + p.name;
    document.getElementById('product_id').value = p.id;
    document.getElementById('name').value = p.name;
    document.getElementById('category_id').value = p.category_id;
    document.getElementById('weight').value = p.weight || '250g';
    document.getElementById('price').value = p.price;
    document.getElementById('discount_price').value = p.discount_price || '';
    document.getElementById('stock').value = p.stock;
    document.getElementById('description').value = p.description || '';
    document.getElementById('ingredients').value = p.ingredients || '';
    document.getElementById('nutrition_facts').value = p.nutrition_facts || '';
    document.getElementById('video_url').value = p.video || '';
    document.getElementById('featured').checked = (parseInt(p.featured) === 1);
    document.getElementById('best_seller').checked = (parseInt(p.best_seller) === 1);

    document.getElementById('productModal').showModal();
}
</script>

</body>
</html>