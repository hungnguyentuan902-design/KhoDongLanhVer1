<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$rawToken = trim((string)($_POST['discord_token'] ?? ''));

if ($rawToken === '' || strlen($rawToken) < 20 || strlen($rawToken) > 220 || preg_match('/\s/', $rawToken)) {
    $rawToken = '';
    $_SESSION['flash_error'] = 'Discord Token không đúng định dạng.';
    header('Location: index.php');
    exit;
}

$authVal = (str_starts_with($rawToken, 'Bot ') || str_starts_with($rawToken, 'Bearer '))
    ? $rawToken
    : 'Bot ' . $rawToken;

$meResp = httpGetRaw('https://discord.com/api/v10/users/@me', [
    'Authorization: ' . $authVal,
    'User-Agent: KhoDongLanh (https://khodonglanh.online, 1.0)',
]);

$meData = json_decode((string)$meResp['body'], true);
$discordId = is_array($meData) ? (string)($meData['id'] ?? '') : '';
$discordName = is_array($meData) ? (string)($meData['global_name'] ?? $meData['username'] ?? '') : '';

if (($meResp['status'] ?? 0) !== 200 || $discordId === '' || !preg_match('/^[0-9]{15,25}$/', $discordId)) {
    $rawToken = str_repeat('*', strlen($rawToken));
    unset($rawToken, $authVal, $meResp, $meData);
    $_SESSION['flash_error'] = 'Token Discord không hợp lệ hoặc đã hết hạn.';
    header('Location: index.php');
    exit;
}

$tokenHash = hashDiscordToken($rawToken);
$tokenEnc = encryptDiscordToken($rawToken);

// Ghi đè và xóa biến chứa token thô ngay lập tức để tránh rò rỉ
$rawToken = str_repeat('*', strlen($rawToken));
unset($rawToken, $authVal, $meResp, $meData);

$pdo = getPDO();
$stmt = $pdo->prepare('SELECT id, username FROM users WHERE discord_id = ? LIMIT 1');
$stmt->execute([$discordId]);
$user = $stmt->fetch();

if ($user) {
    $userId = (int)$user['id'];
    $displayName = $discordName !== '' ? $discordName : (string)$user['username'];
    $upd = $pdo->prepare(
        'UPDATE users
         SET discord_username = ?, discord_token_hash = ?, discord_token_enc = ?
         WHERE id = ?'
    );
    $upd->execute([$displayName, $tokenHash, $tokenEnc, $userId]);
} else {
    $displayName = $discordName !== '' ? $discordName : 'dc_user';
    $username = createUniqueUsername($pdo, $displayName, $discordId);
    $passHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $ins = $pdo->prepare(
        'INSERT INTO users (username, password_hash, discord_id, discord_username, discord_token_hash, discord_token_enc, balance)
         VALUES (?, ?, ?, ?, ?, ?, 0)'
    );
    $ins->execute([$username, $passHash, $discordId, $displayName, $tokenHash, $tokenEnc]);
    $userId = (int)$pdo->lastInsertId();
}

unset($tokenHash, $tokenEnc);

session_regenerate_id(true);
$_SESSION['user_id'] = $userId;
$_SESSION['flash_success'] = 'Đăng nhập thành công! Token đã được mã hóa kín trên máy chủ.';
header('Location: index.php');
exit;
