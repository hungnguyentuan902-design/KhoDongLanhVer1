<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function oauthRedirectHome(string $message, string $type = 'error'): never
{
    if ($type === 'success') {
        $_SESSION['flash_success'] = $message;
    } else {
        $_SESSION['flash_error'] = $message;
    }
    header('Location: index.php');
    exit;
}

function getDiscordRedirectUri(): string
{
    if (defined('DISCORD_REDIRECT_URI') && trim((string) DISCORD_REDIRECT_URI) !== '') {
        return trim((string) DISCORD_REDIRECT_URI);
    }

    $baseUrl = defined('SITE_BASE_URL') ? rtrim(trim((string) SITE_BASE_URL), '/') : '';
    if ($baseUrl !== '') {
        return $baseUrl . '/discord_oauth.php';
    }

    $scheme = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        ? 'https'
        : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    return $scheme . '://' . $host . '/discord_oauth.php';
}

function httpPostForm(string $url, array $data): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ],
    ]);

    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        throw new RuntimeException('Lỗi kết nối tới Discord Token API: ' . $curlErr);
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Phản hồi Token API từ Discord không phải JSON hợp lệ.');
    }

    if ($status < 200 || $status >= 300 || isset($decoded['error'])) {
        $errMsg = (string) ($decoded['error_description'] ?? $decoded['error'] ?? ('HTTP ' . $status));
        throw new RuntimeException('Discord từ chối cấp token: ' . $errMsg);
    }

    return $decoded;
}

function httpGetJson(string $url, string $accessToken): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Accept: application/json',
        ],
    ]);

    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        throw new RuntimeException('Lỗi kết nối tới Discord User API: ' . $curlErr);
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Phản hồi thông tin người dùng từ Discord không hợp lệ.');
    }

    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('Không thể lấy thông tin người dùng Discord (HTTP ' . $status . ').');
    }

    return $decoded;
}

$clientId = defined('DISCORD_CLIENT_ID') ? trim((string) DISCORD_CLIENT_ID) : '';
$clientSecret = defined('DISCORD_CLIENT_SECRET') ? trim((string) DISCORD_CLIENT_SECRET) : '';

if (
    $clientId === '' ||
    $clientSecret === '' ||
    $clientId === 'YOUR_DISCORD_CLIENT_ID' ||
    $clientSecret === 'YOUR_DISCORD_CLIENT_SECRET'
) {
    oauthRedirectHome('Chưa cấu hình DISCORD_CLIENT_ID / DISCORD_CLIENT_SECRET trong config.php hoặc Environment trên Render.');
}

$redirectUri = getDiscordRedirectUri();

// Nếu Discord trả về lỗi khi người dùng bấm Hủy hoặc sai cấu hình
if (!empty($_GET['error'])) {
    $discordError = (string) ($_GET['error_description'] ?? $_GET['error']);
    oauthRedirectHome('Đăng nhập Discord bị hủy hoặc lỗi: ' . $discordError);
}

// Bước 1: Chưa có ?code -> tạo state và chuyển hướng sang Discord OAuth2
if (!isset($_GET['code']) || trim((string) $_GET['code']) === '') {
    $state = bin2hex(random_bytes(16));
    $_SESSION['discord_oauth_state'] = $state;

    $authUrl = 'https://discord.com/oauth2/authorize?' . http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'identify email',
        'state' => $state,
    ]);

    header('Location: ' . $authUrl);
    exit;
}

// Bước 2: Nhận ?code từ Discord -> xác thực state
$expectedState = (string) ($_SESSION['discord_oauth_state'] ?? '');
$actualState = (string) ($_GET['state'] ?? '');
unset($_SESSION['discord_oauth_state']);

if ($expectedState === '' || $actualState === '' || !hash_equals($expectedState, $actualState)) {
    oauthRedirectHome('Phiên xác thực Discord không hợp lệ (state mismatch). Vui lòng thử lại.');
}

try {
    $tokenData = httpPostForm('https://discord.com/api/oauth2/token', [
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'grant_type' => 'authorization_code',
        'code' => trim((string) $_GET['code']),
        'redirect_uri' => $redirectUri,
    ]);

    $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
    if ($accessToken === '') {
        throw new RuntimeException('Không nhận được access_token từ Discord.');
    }

    $discordUser = httpGetJson('https://discord.com/api/users/@me', $accessToken);

    $discordId = trim((string) ($discordUser['id'] ?? ''));
    if ($discordId === '') {
        throw new RuntimeException('Không lấy được Discord ID của tài khoản.');
    }

    $username = trim((string) ($discordUser['global_name'] ?? $discordUser['username'] ?? ('discord_' . $discordId)));
    $email = isset($discordUser['email']) && is_string($discordUser['email']) && trim($discordUser['email']) !== ''
        ? trim($discordUser['email'])
        : null;
    $avatarHash = isset($discordUser['avatar']) && is_string($discordUser['avatar']) && $discordUser['avatar'] !== ''
        ? $discordUser['avatar']
        : null;
    $avatarUrl = $avatarHash !== null
        ? sprintf('https://cdn.discordapp.com/avatars/%s/%s.png?size=256', $discordId, $avatarHash)
        : null;

    $pdo = getPDO();

    // Tìm user theo discord_id (hoặc email nếu có)
    $stmt = $pdo->prepare('SELECT * FROM users WHERE discord_id = :discord_id LIMIT 1');
    $stmt->execute(['discord_id' => $discordId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user && $email !== null) {
        $stmtEmail = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmtEmail->execute(['email' => $email]);
        $user = $stmtEmail->fetch(PDO::FETCH_ASSOC);
    }

    if ($user) {
        $userId = (int) $user['id'];
        $updateStmt = $pdo->prepare(
            'UPDATE users
             SET discord_id = :discord_id,
                 username = COALESCE(NULLIF(:username, ""), username),
                 email = COALESCE(:email, email),
                 avatar = COALESCE(:avatar, avatar),
                 updated_at = NOW()
             WHERE id = :id'
        );
        $updateStmt->execute([
            'discord_id' => $discordId,
            'username' => $username,
            'email' => $email,
            'avatar' => $avatarUrl,
            'id' => $userId,
        ]);
    } else {
        $insertStmt = $pdo->prepare(
            'INSERT INTO users (discord_id, username, email, avatar, created_at, updated_at)
             VALUES (:discord_id, :username, :email, :avatar, NOW(), NOW())'
        );
        $insertStmt->execute([
            'discord_id' => $discordId,
            'username' => $username,
            'email' => $email,
            'avatar' => $avatarUrl,
        ]);
        $userId = (int) $pdo->lastInsertId();
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['discord_id'] = $discordId;
    $_SESSION['username'] = $username;

    oauthRedirectHome('Đăng nhập Discord thành công!', 'success');
} catch (Throwable $e) {
    error_log('[Discord OAuth Error] ' . $e->getMessage());
    oauthRedirectHome('Đăng nhập Discord thất bại: ' . $e->getMessage());
}
