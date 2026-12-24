<?php
require_once __DIR__ . '/../config/config.php';
require_admin();

$message = '';
$error = '';

// Helper Function: Safe Clean Slug Generator
function generate_clean_slug($string) {
    $string = str_replace(['&amp;', '&'], 'and', $string);
    $string = preg_replace('/[^a-zA-Z0-9\s-]/', '', $string);
    $string = preg_replace('/[\s-]+/', '-', $string);
    return strtolower(trim($string, '-'));
}

// -------------------------------------------------------------
// 1. DELETE CATEGORY
// -------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
    if ($id && !verify_csrf($_GET['csrf'] ?? '')) {
        $error = "Security validation token expired. Please refresh the page and try again.";
    } elseif ($id) {
        try {
            // Check if any products exist in this category
            $check_prod = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
            $check_prod->execute([$id]);
            $count = $check_prod->fetchColumn();

            if ($count > 0) {
                $error = "Cannot delete category! There are {$count} product(s) assigned to this category. Please reassign or delete those products first.";
            } else {
                // Fetch image to remove from disk if not default
                $stmt_img = $pdo->prepare("SELECT image FROM categories WHERE id = ?");
                $stmt_img->execute([$id]);
                $old_img = $stmt_img->fetchColumn();

                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$id]);

                if ($old_img && $old_img !== 'default-category.jpg' && file_exists(__DIR__ . "/../uploads/" . $old_img)) {
                    @unlink(__DIR__ . "/../uploads/" . $old_img);
                }

                header("Location: categories.php?msg=deleted");
                exit();
            }
        } catch (PDOException $e) {
            $error = "Failed to delete category: " . $e->getMessage();
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "Category successfully deleted from database.";
}

// -------------------------------------------------------------
// 2. ADD OR UPDATE CATEGORY
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cat_id = filter_var($_POST['category_id'] ?? 0, FILTER_VALIDATE_INT);
    $name = sanitize($_POST['name'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    
    $slug = generate_clean_slug($name);

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security validation token expired. Please refresh the page and try again.";
    } elseif (empty($name)) {
        $error = "Category Name is required.";
    } else {
        // Check duplicate slug/name for other existing records
        $check_stmt = $pdo->prepare("SELECT id FROM categories WHERE slug = ? AND id != ?");
        $check_stmt->execute([$slug, $cat_id]);

        if ($check_stmt->fetch()) {
            $error = "A category with this name or URL slug already exists.";
        } else {
            // Image Upload Handling
            $image_filename = '';
            if (!empty($_FILES['image']['name'])) {
                $target_dir = __DIR__ . "/../uploads/";
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0777, true);
                }
                $file_ext = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];

                if (in_array($file_ext, $allowed)) {
                    $image_filename = 'cat_' . time() . '_' . rand(100, 999) . '.' . $file_ext;
                    if (!move_uploaded_file($_FILES["image"]["tmp_name"], $target_dir . $image_filename)) {
                        $error = "Failed to upload image file to server.";
                    }
                } else {
                    $error = "Only JPG, PNG, and WEBP image files are allowed.";
                }
            }

            if (empty($error)) {
                try {
                    if ($cat_id > 0) {
                        // UPDATE OPERATION
                        if (!empty($image_filename)) {
                            $update_sql = "UPDATE categories SET name = ?, slug = ?, description = ?, image = ? WHERE id = ?";
                            $stmt = $pdo->prepare($update_sql);
                            $stmt->execute([$name, $slug, $description, $image_filename, $cat_id]);
                        } else {
                            $update_sql = "UPDATE categories SET name = ?, slug = ?, description = ? WHERE id = ?";
                            $stmt = $pdo->prepare($update_sql);
                            $stmt->execute([$name, $slug, $description, $cat_id]);
                        }
                        $message = "Category details updated successfully!";
                    } else {
                        // INSERT OPERATION
                        $final_image = !empty($image_filename) ? $image_filename : 'default-category.jpg';
                        $insert_sql = "INSERT INTO categories (name, slug, description, image) VALUES (?, ?, ?, ?)";
                        $stmt = $pdo->prepare($insert_sql);
                        $stmt->execute([$name, $slug, $description, $final_image]);
                        $message = "New biscuit category created successfully!";
                    }
                } catch (PDOException $e) {
                    $error = "Database operation failed: " . $e->getMessage();
                }
            }
        }
    }
}

// -------------------------------------------------------------
// 3. FETCH CATEGORIES WITH PRODUCT COUNT & SEARCH
// -------------------------------------------------------------
$search = sanitize($_GET['search'] ?? '');

$query = "SELECT c.*, COUNT(p.id) AS total_products 
          FROM categories c 
          LEFT JOIN products p ON c.id = p.category_id 
          WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (c.name LIKE ? OR c.description LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$query .= " GROUP BY c.id ORDER BY c.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Metrics for Analytics Cards
$total_cat_count = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn() ?: 0;
$total_products_count = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn() ?: 0;
$empty_cat_count = $pdo->query("SELECT COUNT(*) FROM categories WHERE id NOT IN (SELECT DISTINCT category_id FROM products)")->fetchColumn() ?: 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Categories | <?= SITE_NAME ?> Admin</title>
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

        .cat-thumb {
            width: 55px;
            height: 55px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }
    </style>
<link rel="stylesheet" href="studio.css?v=4"></head><body class="bc legacy"><?php require __DIR__."/shell.php"; ?><div class="bc-page"><div><div>
            
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 bg-white p-3 rounded-3 shadow-sm">
                <div>
                    <h4 class="fw-bold text-dark mb-0"><i class="fas fa-tags text-warning me-2"></i>Categories</h4>
                    <p class="text-muted small mb-0">Organize and group gourmet biscuits into storefront categories.</p>
                </div>
                <div class="mt-2 mt-sm-0">
                    <button type="button" class="btn btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#categoryModal" onclick="resetCategoryForm()">
                        <i class="fas fa-plus-circle me-1"></i> Add New Category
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

            <!-- Metrics Summary Cards -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-primary">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">Total Categories</span>
                                <h3 class="fw-bold text-primary mb-0 mt-1"><?= $total_cat_count ?></h3>
                            </div>
                            <div class="bg-primary text-white rounded-3 p-3">
                                <i class="fas fa-list fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-success">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">Total Products Listed</span>
                                <h3 class="fw-bold text-success mb-0 mt-1"><?= $total_products_count ?></h3>
                            </div>
                            <div class="bg-success text-white rounded-3 p-3">
                                <i class="fas fa-cookie fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-warning">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <span class="text-muted small fw-bold text-uppercase">Unassigned / Empty</span>
                                <h3 class="fw-bold text-warning mb-0 mt-1"><?= $empty_cat_count ?></h3>
                            </div>
                            <div class="bg-warning text-dark rounded-3 p-3">
                                <i class="fas fa-folder-open fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <form method="GET" action="categories.php" class="row g-3">
                        <div class="col-md-9">
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control" placeholder="Search category name or description..." value="<?= $search ?>">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-dark w-100"><i class="fas fa-filter me-1"></i> Filter</button>
                        </div>
                        <div class="col-md-1">
                            <a href="categories.php" class="btn btn-outline-secondary w-100" title="Reset Search">Reset</a>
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
                                    <th style="width: 75px;">Image</th>
                                    <th>Category Name</th>
                                    <th>URL Slug</th>
                                    <th>Description</th>
                                    <th class="text-center">Products Count</th>
                                    <th class="text-end me-3" style="width: 150px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($categories)): ?>
                                    <?php foreach ($categories as $cat): ?>
                                        <tr>
                                            <td>
                                                <img src="../uploads/<?= sanitize(!empty($cat['image']) ? $cat['image'] : 'default-category.jpg') ?>" class="cat-thumb" onerror="this.hidden=true">
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark fs-6"><?= sanitize($cat['name']) ?></div>
                                            </td>
                                            <td>
                                                <code class="text-primary bg-light px-2 py-1 rounded border"><?= sanitize($cat['slug']) ?></code>
                                            </td>
                                            <td>
                                                <span class="text-muted small"><?= sanitize(substr($cat['description'], 0, 75)) ?><?= strlen($cat['description']) > 75 ? '...' : '' ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-info-subtle text-info border border-info rounded-pill px-3 py-2 fw-bold">
                                                    <i class="fas fa-box me-1"></i><?= $cat['total_products'] ?> Products
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary me-1" onclick='editCategory(<?= json_encode($cat, JSON_HEX_APOS) ?>)'>
                                                    Edit
                                                </button>
                                                <a href="categories.php?action=delete&id=<?= $cat['id'] ?>&csrf=<?= urlencode(get_csrf_token()) ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this category?')">
                                                    Delete
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <i class="fas fa-folder-open display-5 d-block mb-2 text-secondary"></i>
                                            No categories found matching your search term.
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

<dialog class="modal" id="categoryModal" >
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-3 border-0">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold" id="categoryModalTitle">Add New Category</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close">×</button>
            </div>
            <form method="POST" action="categories.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
                <div class="modal-body p-4">
                    <input type="hidden" name="category_id" id="category_id" value="0">
                    
                    <div class="mb-3">
                        <label for="name" class="form-label fw-bold small">Category Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="name" class="form-control" placeholder="e.g. Nut & Oatmeal Crunch" required>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label fw-bold small">Description</label>
                        <textarea name="description" id="description" class="form-control" rows="3" placeholder="Brief description for category banner..."></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="image" class="form-label fw-bold small">Category Banner Image</label>
                        <input type="file" name="image" id="image" class="form-control" accept="image/*">
                        <small class="text-muted">Leave empty when editing to keep current image.</small>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning fw-bold px-4">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</dialog>
<script>
function resetCategoryForm() {
    document.getElementById('categoryModalTitle').textContent = 'Add New Category';
    document.getElementById('category_id').value = '0';
    document.getElementById('name').value = '';
    document.getElementById('description').value = '';
}

function editCategory(cat) {
    document.getElementById('categoryModalTitle').textContent = 'Edit Category: ' + cat.name;
    document.getElementById('category_id').value = cat.id;
    document.getElementById('name').value = cat.name;
    document.getElementById('description').value = cat.description || '';
    
    document.getElementById('categoryModal').showModal();
}
</script>

</body>
</html>