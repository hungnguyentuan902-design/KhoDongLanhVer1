<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}

function envValue(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string)$val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string)$_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string)$_SERVER[$key];
    }
    return $default;
}

define('DB_HOST', envValue('DB_HOST', '127.0.0.1'));
define('DB_PORT', envValue('DB_PORT', '3306'));
define('DB_NAME', envValue('DB_NAME', 'khodonglanh_db'));
define('DB_USER', envValue('DB_USER', 'root'));
define('DB_PASS', envValue('DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');
define('DB_SSL_CA', envValue('DB_SSL_CA', ''));

define('SITE_BASE_URL', rtrim(envValue('SITE_BASE_URL', 'https://khodonglanhver1.onrender.com'), '/'));

// Token & Key nguồn nhiệm vụ
const BBMKTS_API_TOKEN        = '6a739d301ab6d72232932602';
const LAYMA_TOKEN_USER        = '00636ad95eba89210b87943d7aa23542';
const LINK4M_API_KEY          = '6a5449c1efb4cd39cd4f3103';
const PHIENCHOSO_REVIEW_TOKEN = '622bdd1b5af39ed0936ec5a4f7be1ba175fa926ce5f27baa114e73406a2928a6';
const PHIENCHOSO_TUKHOA_TOKEN = '622bdd1b5af39ed0936ec5a4f7be1ba175fa926ce5f27baa114e73406a2928a6';

const PCS_HIENTHI_BASE_URL      = 'https://api.phienchoso.com/review-show.php';
const PCS_HIENTHI_DEFAULT_ALIAS = 'HKhruiYHUIfii';
const PCS_HIENTHI_REWARD        = 20000;
const PCS_HIENTHI_HOLD_DAYS     = 10;

// Luật thưởng, rút tiền & thời gian pay
const REWARD_MIN          = 1000;
const REWARD_MAX          = 2500;
const REWARD_STEP         = 100;
const MAX_WITHDRAW_AMOUNT = 50000;
const PAY_DAYS_LIMIT      = 15;
const MIN_VERIFY_SECONDS  = 10;

define('ADMIN_ACCESS_CODE', envValue('ADMIN_ACCESS_CODE', 'KDL_ADMIN_2026_SECRET'));

const DAILY_LIMITS = [
    'bbmkts'      => 5,
    'layma'       => 5,
    'link4m'      => 5,
    'pcs_review'  => 5,
    'pcs_tukhoa'  => 5,
    'pcs_hienthi' => 2,
];

define('DISCORD_CLIENT_ID', envValue('DISCORD_CLIENT_ID', 'YOUR_DISCORD_CLIENT_ID'));
define('DISCORD_CLIENT_SECRET', envValue('DISCORD_CLIENT_SECRET', 'YOUR_DISCORD_CLIENT_SECRET'));
define('DISCORD_REDIRECT_URI', SITE_BASE_URL . '/discord_oauth.php');

define('TOKEN_HASH_KEY', envValue('TOKEN_HASH_KEY', 'kdl_hmac_secret_change_me_2026_x9z4'));
define('TOKEN_ENC_KEY', envValue('TOKEN_ENC_KEY', 'kdl_aes_secret_change_me_2026_m7q2'));

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if (DB_SSL_CA !== '' && is_readable(DB_SSL_CA) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    } elseif (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

function e(string $str): string
{
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatVnd(int $amount): string
{
    return number_format($amount, 0, ',', '.') . ' đ';
}

function randomTaskReward(): int
{
    $steps = intdiv(REWARD_MAX - REWARD_MIN, REWARD_STEP);
    return REWARD_MIN + (random_int(0, $steps) * REWARD_STEP);
}

function hashDiscordToken(string $rawToken): string
{
    return hash_hmac('sha256', trim($rawToken), TOKEN_HASH_KEY);
}

function encryptDiscordToken(string $rawToken): string
{
    $key = hash('sha256', TOKEN_ENC_KEY, true);
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt(trim($rawToken), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false) {
        throw new RuntimeException('Không thể mã hóa token.');
    }
    return base64_encode($iv . $tag . $cipher);
}

function httpGetRaw(string $url, array $headers = [], bool $followLocation = true): array
{
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => '', 'effective_url' => $url];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $followLocation,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $eff = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return [
        'status' => $code,
        'body' => is_string($raw) ? trim($raw) : '',
        'effective_url' => $eff !== '' ? $eff : $url,
    ];
}

function httpPostFormJson(string $url, array $fields): array
{
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'data' => null];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($raw) || $raw === '') {
        return ['status' => $code, 'data' => null];
    }
    $decoded = json_decode($raw, true);
    return ['status' => $code, 'data' => is_array($decoded) ? $decoded : null];
}

function extractUrlFromResponse(string $body, string $effectiveUrl, string $fallbackUrl): string
{
    $decoded = json_decode($body, true);
    if (is_array($decoded)) {
        $candidate = (string)(
            $decoded['shortenedUrl']
            ?? $decoded['url']
            ?? $decoded['link']
            ?? ($decoded['data']['shortenedUrl'] ?? '')
            ?? ($decoded['data']['url'] ?? '')
            ?? ($decoded['data']['link'] ?? '')
        );
        if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_URL)) {
            return $candidate;
        }
    }
    if (filter_var($body, FILTER_VALIDATE_URL)) {
        return $body;
    }
    if ($effectiveUrl !== $fallbackUrl && filter_var($effectiveUrl, FILTER_VALIDATE_URL)) {
        return $effectiveUrl;
    }
    return $fallbackUrl;
}

function createUniqueUsername(PDO $pdo, string $preferredBase, string $discordId): string
{
    $base = preg_replace('/[^a-zA-Z0-9_]/', '_', strtolower($preferredBase));
    $base = substr((string)$base, 0, 18);
    if (strlen($base) < 3) {
        $base = 'kdl_dc';
    }
    $candidate = $base . '_' . substr($discordId, -4);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$candidate]);
    if (!$stmt->fetch()) {
        return $candidate;
    }
    return 'dc_' . $discordId;
}

function currentUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function releaseDuePendingRewards(PDO $pdo, ?int $onlyUserId = null): int
{
    $now = time();
    $releasedTotal = 0;

    $pdo->beginTransaction();
    try {
        if ($onlyUserId !== null) {
            $sel = $pdo->prepare(
                'SELECT id, user_id, reward FROM pending_rewards
                 WHERE status = "pending_approval" AND unlock_at <= ? AND user_id = ?
                 FOR UPDATE'
            );
            $sel->execute([$now, $onlyUserId]);
        } else {
            $sel = $pdo->prepare(
                'SELECT id, user_id, reward FROM pending_rewards
                 WHERE status = "pending_approval" AND unlock_at <= ?
                 FOR UPDATE'
            );
            $sel->execute([$now]);
        }

        $rows = $sel->fetchAll();
        foreach ($rows as $row) {
            $updRow = $pdo->prepare(
                'UPDATE pending_rewards SET status = "approved", approved_at = ?
                 WHERE id = ? AND status = "pending_approval"'
            );
            $updRow->execute([$now, (int)$row['id']]);

            if ($updRow->rowCount() === 1) {
                $updBal = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
                $updBal->execute([(int)$row['reward'], (int)$row['user_id']]);
                $releasedTotal += (int)$row['reward'];
            }
        }

        $pdo->commit();
        return $releasedTotal;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return 0;
    }
}
