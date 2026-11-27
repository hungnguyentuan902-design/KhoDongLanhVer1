<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?tab=withdraw');
    exit;
}

$userId = currentUserId();
if ($userId === null) {
    $_SESSION['flash_error'] = 'Vui lòng đăng nhập trước khi rút tiền.';
    header('Location: index.php');
    exit;
}

$method = trim((string)($_POST['method'] ?? 'Ngân hàng (VietQR)'));
$accountInfo = trim((string)($_POST['account_info'] ?? ''));
$amount = filter_var($_POST['amount'] ?? 0, FILTER_VALIDATE_INT);

$allowedMethods = ['Ngân hàng (VietQR)', 'Ví MoMo', 'Ví ZaloPay'];
if (!in_array($method, $allowedMethods, true)) {
    $method = 'Ngân hàng (VietQR)';
}

if ($accountInfo === '' || strlen($accountInfo) < 5 || strlen($accountInfo) > 180) {
    $_SESSION['flash_error'] = 'Vui lòng nhập thông tin tài khoản/ví nhận tiền hợp lệ.';
    header('Location: index.php?tab=withdraw');
    exit;
}

if ($amount === false || $amount < 1000 || $amount > MAX_WITHDRAW_AMOUNT) {
    $_SESSION['flash_error'] = 'Số tiền rút phải từ 1.000 đ và tối đa ' . formatVnd(MAX_WITHDRAW_AMOUNT) . '.';
    header('Location: index.php?tab=withdraw');
    exit;
}

$pdo = getPDO();

try {
    $pdo->beginTransaction();

    $deduct = $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?');
    $deduct->execute([$amount, $userId, $amount]);

    if ($deduct->rowCount() !== 1) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Số dư không đủ để rút ' . formatVnd($amount) . '.';
        header('Location: index.php?tab=withdraw');
        exit;
    }

    $payDeadline = date('Y-m-d', strtotime('+' . PAY_DAYS_LIMIT . ' days'));
    $ins = $pdo->prepare(
        'INSERT INTO withdraws (user_id, method, account_info, amount, status, pay_deadline)
         VALUES (?, ?, ?, ?, "pending", ?)'
    );
    $ins->execute([$userId, $method, $accountInfo, $amount, $payDeadline]);

    $pdo->commit();
    $_SESSION['flash_success'] = 'Tạo lệnh rút ' . formatVnd($amount) . ' thành công! Hạn Pay tối đa: ' . $payDeadline . ' (≤ ' . PAY_DAYS_LIMIT . ' ngày).';
    header('Location: index.php?tab=withdraw');
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Lỗi hệ thống khi xử lý rút tiền.';
    header('Location: index.php?tab=withdraw');
    exit;
}
