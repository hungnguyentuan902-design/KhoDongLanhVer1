<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$action = $_POST['action'] ?? 'login';
$username = trim((string)($_POST['username'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username) || strlen($password) < 6) {
    $_SESSION['flash_error'] = 'Username 3-30 ký tự (chữ, số, _) và mật khẩu tối thiểu 6 ký tự.';
    header('Location: index.php');
    exit;
}

$pdo = getPDO();

if ($action === 'register') {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        $_SESSION['flash_error'] = 'Tên đăng nhập đã tồn tại.';
        header('Location: index.php');
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (username, password_hash, balance) VALUES (?, ?, 0)');
    $ins->execute([$username, $hash]);

    $_SESSION['user_id'] = (int)$pdo->lastInsertId();
    $_SESSION['username'] = $username;
    $_SESSION['flash_success'] = 'Đăng ký tài khoản KhoDongLanh thành công!';
    header('Location: index.php');
    exit;
}

// Login
$stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    $_SESSION['flash_error'] = 'Sai tên đăng nhập hoặc mật khẩu.';
    header('Location: index.php');
    exit;
}

$_SESSION['user_id'] = (int)$user['id'];
$_SESSION['username'] = (string)$user['username'];
$_SESSION['flash_success'] = 'Đăng nhập thành công!';
header('Location: index.php');
exit;
