<?php
if (isAdminLoggedIn()) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $lockSeconds = getAdminLoginLockoutSeconds($username);
    if ($lockSeconds > 0) {
        $minutes = (int) ceil($lockSeconds / 60);
        $error = 'به دلیل تلاش‌های ناموفق متعدد، ورود موقتاً محدود شده است. لطفاً ' . $minutes . ' دقیقه دیگر دوباره تلاش کنید.';
    } elseif (attemptAdminLogin($username, $password)) {
        redirect('index.php');
    } else {
        $error = 'نام کاربری یا رمز عبور اشتباه است، یا این حساب غیرفعال شده است.';
    }
}

renderView('admin/login', compact('error'));
