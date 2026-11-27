<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$userId = currentUserId();
if ($userId === null) {
    $_SESSION['flash_error'] = 'Vui lòng đăng nhập trước khi làm nhiệm vụ.';
    header('Location: index.php');
    exit;
}

$source = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['source'] ?? 'bbmkts'));
if (!isset(DAILY_LIMITS[$source])) {
    $_SESSION['flash_error'] = 'Nguồn nhiệm vụ không hợp lệ.';
    header('Location: index.php?tab=tasks');
    exit;
}

$pdo = getPDO();
$todayStart = strtotime('today');
$now = time();

// PCS HIỂN THỊ: +20.000đ, chờ duyệt 10 ngày mới cộng tiền
if ($source === 'pcs_hienthi') {
    $cntStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM pending_rewards
         WHERE user_id = ? AND source = "pcs_hienthi" AND created_at >= ?'
    );
    $cntStmt->execute([$userId, $todayStart]);
    if ((int)$cntStmt->fetchColumn() >= DAILY_LIMITS['pcs_hienthi']) {
        $_SESSION['flash_error'] = 'Bạn đã hết lượt PCS HIỂN THỊ hôm nay.';
        header('Location: index.php?tab=tasks');
        exit;
    }

    $alias = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['alias'] ?? PCS_HIENTHI_DEFAULT_ALIAS));
    if ($alias === '') {
        $alias = PCS_HIENTHI_DEFAULT_ALIAS;
    }

    $unlockAt = strtotime('+' . PCS_HIENTHI_HOLD_DAYS . ' days', $now);
    $ins = $pdo->prepare(
        'INSERT INTO pending_rewards (user_id, source, alias_code, reward, status, created_at, unlock_at)
         VALUES (?, "pcs_hienthi", ?, ?, "pending_approval", ?, ?)'
    );
    $ins->execute([$userId, $alias, PCS_HIENTHI_REWARD, $now, $unlockAt]);

    $_SESSION['flash_success'] = 'Đã ghi nhận PCS HIỂN THỊ (+20.000đ) — chờ duyệt ' . PCS_HIENTHI_HOLD_DAYS . ' ngày mới cộng tiền.';
    header('Location: ' . PCS_HIENTHI_BASE_URL . '?alias=' . urlencode($alias), true, 302);
    exit;
}

// Các task vượt link / review / từ khoá: thưởng ngẫu nhiên 1.000đ - 2.500đ
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM task_logs
     WHERE user_id = ? AND source = ? AND status = "completed" AND created_at >= ?'
);
$stmt->execute([$userId, $source, $todayStart]);
if ((int)$stmt->fetchColumn() >= DAILY_LIMITS[$source]) {
    $_SESSION['flash_error'] = 'Bạn đã hết lượt làm nhiệm vụ ' . strtoupper($source) . ' hôm nay.';
    header('Location: index.php?tab=tasks');
    exit;
}

$token = 'KDL-' . strtoupper(bin2hex(random_bytes(8)));
$reward = randomTaskReward();
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

$ins = $pdo->prepare(
    'INSERT INTO task_logs (token, user_id, source, reward, ip_address, status, created_at)
     VALUES (?, ?, ?, ?, ?, "pending", ?)'
);
$ins->execute([$token, $userId, $source, $reward, $ip, $now]);

$verifyUrl = rtrim(SITE_BASE_URL, '/') . '/verify.php?token=' . urlencode($token);

if ($source === 'bbmkts') {
    $redirectUrl = 'https://bbmkts.com/ql?token=' . urlencode(BBMKTS_API_TOKEN)
                 . '&longurl=' . urlencode($verifyUrl);
    header('Location: ' . $redirectUrl, true, 302);
    exit;
}

if ($source === 'layma') {
    $apiUrl = 'https://api.layma.net/api/admin/shortlink/quicklink'
        . '?tokenUser=' . urlencode(LAYMA_TOKEN_USER)
        . '&format=text'
        . '&url=' . urlencode($verifyUrl)
        . '&link_du_phong=' . urlencode($verifyUrl);
    $res = httpGetRaw($apiUrl);
    header('Location: ' . extractUrlFromResponse($res['body'], $res['effective_url'], $apiUrl), true, 302);
    exit;
}

if ($source === 'link4m') {
    $apiUrl = 'https://link4m.co/api-shorten/v2'
        . '?api=' . urlencode(LINK4M_API_KEY)
        . '&url=' . urlencode($verifyUrl);
    $res = httpGetRaw($apiUrl);
    $target = extractUrlFromResponse($res['body'], $res['effective_url'], '');
    if ($target === '') {
        $_SESSION['flash_error'] = 'Không thể tạo link Link4M lúc này, vui lòng thử lại.';
        header('Location: index.php?tab=tasks');
        exit;
    }
    header('Location: ' . $target, true, 302);
    exit;
}

if ($source === 'pcs_review') {
    $apiUrl = 'https://api.phienchoso.com/review.php'
        . '?token=' . urlencode(PHIENCHOSO_REVIEW_TOKEN)
        . '&url=' . urlencode($verifyUrl);
    $res = httpGetRaw($apiUrl);
    header('Location: ' . extractUrlFromResponse($res['body'], $res['effective_url'], $apiUrl), true, 302);
    exit;
}

// pcs_tukhoa
$apiUrl = 'https://api.phienchoso.com/tukhoa.php'
    . '?token=' . urlencode(PHIENCHOSO_TUKHOA_TOKEN)
    . '&url=' . urlencode($verifyUrl);
$res = httpGetRaw($apiUrl);
header('Location: ' . extractUrlFromResponse($res['body'], $res['effective_url'], $apiUrl), true, 302);
exit;
