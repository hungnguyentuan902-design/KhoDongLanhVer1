<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$token = trim((string)($_GET['token'] ?? ''));
if ($token === '' || !preg_match('/^KDL-[A-F0-9]{16}$/', $token)) {
    $_SESSION['flash_error'] = 'Mã xác nhận nhiệm vụ không hợp lệ.';
    header('Location: index.php?tab=tasks');
    exit;
}

$pdo = getPDO();

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM task_logs WHERE token = ? FOR UPDATE');
    $stmt->execute([$token]);
    $log = $stmt->fetch();

    if (!$log || $log['status'] !== 'pending') {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Nhiệm vụ không tồn tại hoặc đã nhận thưởng.';
        header('Location: index.php?tab=tasks');
        exit;
    }

    $elapsed = time() - (int)$log['created_at'];
    if ($elapsed < MIN_VERIFY_SECONDS) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Vượt link quá nhanh (' . $elapsed . 's). Vui lòng làm đúng quy trình.';
        header('Location: index.php?tab=tasks');
        exit;
    }

    $now = time();
    $updLog = $pdo->prepare('UPDATE task_logs SET status = "completed", completed_at = ? WHERE id = ? AND status = "pending"');
    $updLog->execute([$now, (int)$log['id']]);

    if ($updLog->rowCount() !== 1) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Không thể xác nhận nhiệm vụ.';
        header('Location: index.php?tab=tasks');
        exit;
    }

    $updUser = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
    $updUser->execute([(int)$log['reward'], (int)$log['user_id']]);

    $pdo->commit();
    $_SESSION['flash_success'] = 'Hoàn tất nhiệm vụ! Cộng +' . formatVnd((int)$log['reward']) . ' vào số dư.';
    header('Location: index.php?tab=tasks');
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Lỗi hệ thống khi cộng thưởng.';
    header('Location: index.php?tab=tasks');
    exit;
}
