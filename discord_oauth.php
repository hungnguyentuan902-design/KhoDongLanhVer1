<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$pdo = getPDO();

if (!isset($_GET['code'])) {
    if (DISCORD_CLIENT_ID === 'YOUR_DISCORD_CLIENT_ID' || DISCORD_CLIENT_SECRET === 'YOUR_DISCORD_CLIENT_SECRET') {
        $_SESSION['flash_error'] = 'Chưa cấu hình DISCORD_CLIENT_ID / DISCORD_CLIENT_SECRET trong config.php.';
        header('Location: index.php');
        exit;
    }

    $state = bin2hex(random_bytes(16));
    $_SESSION['dc_oauth_state'] = $state;

    $query = http_build_query([
        'client_id' => DISCORD_CLIENT_ID,
        'redirect_uri' => DISCORD_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'identify',
        'state' => $state,
    ]);

    header('Location: https://discord.com/api/oauth2/authorize?' . $query, true, 302);
    exit;
}

$state = (string)($_GET['state'] ?? '');
if ($state === '' || empty($_SESSION['dc_oauth_state']) || !hash_equals((string)$_SESSION['dc_oauth_state'], $state)) {
    unset($_SESSION['dc_oauth_state']);
    $_SESSION['flash_error'] = 'Phiên xác thực Discord không hợp lệ.';
    header('Location: index.php');
    exit;
}
unset($_SESSION['dc_oauth_state']);

if (!empty($_GET['error'])) {
    $_SESSION['flash_error'] = 'Bạn đã hủy đăng nhập Discord.';
    header('Location: index.php');
    exit;
}

$tokenResp = httpPostFormJson('https://discord.com/api/oauth2/token', [
    'client_id' => DISCORD_CLIENT_ID,
    'client_secret' => DISCORD_CLIENT_SECRET,
    'grant_type' => 'authorization_code',
    'code' => trim((string)$_GET['code']),
    'redirect_uri' => DISCORD_REDIRECT_URI,
]);

$accessToken = (string)($tokenResp['data']['access_token'] ?? '');
if ($accessToken === '') {
    $_SESSION['flash_error'] = 'Không thể đổi mã xác thực Discord.';
    header('Location: index.php');
    exit;
}

$meResp = httpGetRaw('https://discord.com/api/users/@me', [
    'Authorization: Bearer ' . $accessToken,
    'User-Agent: KhoDongLanh (https://khodonglanhver1-1.onrender.com/discord_oauth.php, 1.0)',
]);
unset($accessToken, $tokenResp);

$meData = json_decode((string)$meResp['body'], true);
$discordId = is_array($meData) ? (string)($meData['id'] ?? '') : '';
$discordName = is_array($meData) ? (string)($meData['global_name'] ?? $meData['username'] ?? 'discord_user') : 'discord_user';

if ($discordId === '' || !preg_match('/^[0-9]{15,25}$/', $discordId)) {
    $_SESSION['flash_error'] = 'Không lấy được thông tin tài khoản Discord.';
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id FROM users WHERE discord_id = ? LIMIT 1');
$stmt->execute([$discordId]);
$existing = $stmt->fetch();

if ($existing) {
    $userId = (int)$existing['id'];
    $upd = $pdo->prepare('UPDATE users SET discord_username = ? WHERE id = ?');
    $upd->execute([$discordName, $userId]);
} else {
    $username = createUniqueUsername($pdo, $discordName, $discordId);
    $randomHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $ins = $pdo->prepare(
        'INSERT INTO users (username, password_hash, discord_id, discord_username, balance)
         VALUES (?, ?, ?, ?, 0)'
    );
    $ins->execute([$username, $randomHash, $discordId, $discordName]);
    $userId = (int)$pdo->lastInsertId();
}

session_regenerate_id(true);
$_SESSION['user_id'] = $userId;
$_SESSION['flash_success'] = 'Đăng nhập Discord (' . $discordName . ') thành công!';
header('Location: index.php');
exit;
