<?php
require_once __DIR__ . '/../config/config.php';

// Session se Admin details clear karna
unset($_SESSION['admin_id']);
unset($_SESSION['admin_name']);
unset($_SESSION['admin_email']);

// Pure session ko destroy karna (Optional safety cleanup)
if (isset($_SESSION['user_id'])) {
    // Agar normal user session bhi active hai toh admin clear karke rakho
} else {
    session_destroy();
}

// Redirect to Admin Login Page
header("Location: login.php?logged_out=1");
exit();
?>