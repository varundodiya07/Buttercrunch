<?php
require_once __DIR__ . '/../config/config.php';

// Redirect to dashboard if already authenticated
if (is_admin()) {
    header("Location: index.php");
    exit();
}

$error = '';
$message = '';

// Check for logout notice
if (isset($_GET['logged_out']) && $_GET['logged_out'] == 1) {
    $message = "You have been logged out safely.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security validation token expired. Please refresh the page and try again.";
    } elseif (empty($email) || empty($password)) {
        $error = "Please enter both your admin email address and password.";
    } else {
        try {
            // Query database with prepared statement for SQL injection prevention
            $stmt = $pdo->prepare("SELECT * FROM admins WHERE LOWER(email) = LOWER(?) LIMIT 1");
            $stmt->execute([$email]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$admin) {
                $error = "Invalid email or password.";
            } else if (!password_verify($password, $admin['password'])) {
                $error = "Invalid email or password.";
            } else {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_name'] = $admin['name'];
                $_SESSION['admin_email'] = $admin['email'];

                header("Location: index.php");
                exit();
            }
        } catch (PDOException $e) {
            $error = "A system database error occurred. Please try again later.";
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin sign in · ButterCrunch</title><link rel="stylesheet" href="studio.css?v=5"></head>
<body class="signin">
<aside><div class="bc-brand"><span></span>ButterCrunch</div><div class="biscuit" aria-hidden="true"></div>
<h2>Every bite,<br>pure delight.</h2></aside>
<main><div class="eyebrow">ButterCrunch · Store admin</div><h1>Welcome back</h1><p>Sign in to manage your store.</p>
<?php if($error||$message): ?><p role="alert"><?=sanitize($error?:$message)?></p><?php endif ?>
<form method="post" action="login.php">
<input type="hidden" name="csrf_token" value="<?=get_csrf_token()?>">
<label for="email">Email address</label>
<input type="email" name="email" id="email" autocomplete="username" placeholder="you@example.com" value="<?=sanitize($_POST['email']??'')?>" required>
<label for="password">Password</label>
<div><input type="password" name="password" id="password" autocomplete="current-password" required><button id="show" type="button" aria-controls="password">Show</button></div>
<button type="submit">Sign in →</button>
</form><a href="../index.php">← Back to store</a></main>
<script>
document.getElementById('show').onclick=function(){
 const field=document.getElementById('password');
 field.type=field.type==='password'?'text':'password';
 this.textContent=field.type==='password'?'Show':'Hide';
};
</script></body></html>