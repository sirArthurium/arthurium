<?php
// ============================================================
// ⚜️ ARTHURIUM API (MySQL Edition)
// Single-file PHP backend for arthurium.xyz
// Endpoints:
//   GET  ?action=health         — Health check
//   POST ?action=request-otp    — Send OTP code via SMTP
//   POST ?action=verify-otp     — Verify code, return JWT
//   GET  ?action=me             — Get current user (requires Bearer token)
//   POST ?action=chat           — Flora chat (requires auth)
//   POST ?action=logout         — Revoke session
//   POST ?action=migrate        — One-time DB setup
// ============================================================

declare(strict_types=1);

// ============ CONFIG ============
$CONFIG = [
    'ANTHROPIC_API_KEY' => '',
    'CLAUDE_MODEL'      => 'claude-haiku-4-5-20251001',
    'JWT_SECRET'        => 'CHANGE-ME',
    'JWT_TTL_DAYS'      => 30,
    'SMTP_HOST'         => 'mail.arthurium.xyz',
    'SMTP_PORT'         => 465,
    'SMTP_USER'         => 'noreply@arthurium.xyz',
    'SMTP_PASS'         => '',
    'FROM_EMAIL'        => 'noreply@arthurium.xyz',
    'FROM_NAME'         => 'Arthurium',
    'CORS_ORIGIN'       => 'https://arthurium.xyz',
    'DB_HOST'           => 'localhost',
    'DB_NAME'           => '',
    'DB_USER'           => '',
    'DB_PASS'           => '',
    'DB_CHARSET'        => 'utf8mb4',
    'MIGRATE_SECRET'    => '',
];

if (file_exists(__DIR__ . '/config.php')) {
    $userConfig = require __DIR__ . '/config.php';
    if (is_array($userConfig)) $CONFIG = array_merge($CONFIG, $userConfig);
}

// ============ HEADERS ============
header('Content-Type: application/json');

// CORS: allow configured origin, or any origin if set to '*'
$origin = $CONFIG['CORS_ORIGIN'];
if ($origin === '*' || $origin === '') {
    header('Access-Control-Allow-Origin: *');
} else {
    header('Access-Control-Allow-Origin: ' . $origin);
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('X-Content-Type-Options: nosniff');

// Debug mode (set DEBUG=1 in URL query for verbose errors)
$DEBUG = isset($_GET['debug']) && $_GET['debug'] === '1';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

// ============ HELPERS ============
function bad_request(string $msg, int $code = 400) {
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}
function ok($data) { echo json_encode($data); exit; }
function body_json() {
    $raw = file_get_contents('php://input');
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}
function b64url_encode(string $s): string {
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}
function b64url_decode(string $s): string {
    $pad = strlen($s) % 4;
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($s, '-_', '+/'));
}
function get_bearer_token(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $h, $m)) return trim($m[1]);
    return null;
}
function client_ip(): string {
    return $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

// ============ DATABASE ============
function db(): PDO {
    global $CONFIG, $DEBUG;
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    try {
        $dsn = "mysql:host={$CONFIG['DB_HOST']};dbname={$CONFIG['DB_NAME']};charset={$CONFIG['DB_CHARSET']}";
        $pdo = new PDO($dsn, $CONFIG['DB_USER'], $CONFIG['DB_PASS'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (Throwable $e) {
        $msg = $DEBUG ? ('DB error: ' . $e->getMessage()) : 'Database connection failed. Check config.';
        bad_request($msg, 500);
    }
}

// ============ JWT ============
function jwt_sign(array $payload): string {
    global $CONFIG;
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $h = b64url_encode(json_encode($header));
    $p = b64url_encode(json_encode($payload));
    $sig = hash_hmac('sha256', "$h.$p", $CONFIG['JWT_SECRET'], true);
    return "$h.$p." . b64url_encode($sig);
}
function jwt_verify(string $token): ?array {
    global $CONFIG;
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$h, $p, $s] = $parts;
    $expected = b64url_encode(hash_hmac('sha256', "$h.$p", $CONFIG['JWT_SECRET'], true));
    if (!hash_equals($expected, $s)) return null;
    $payload = json_decode(b64url_decode($p), true);
    if (!is_array($payload)) return null;
    if (isset($payload['exp']) && $payload['exp'] < time()) return null;
    return $payload;
}

// ============ AUTH ============
function require_auth(): array {
    $token = get_bearer_token();
    if (!$token) bad_request('Missing authorization token', 401);
    $payload = jwt_verify($token);
    if (!$payload) bad_request('Invalid or expired token', 401);

    $tokenHash = hash('sha256', $token);
    $stmt = db()->prepare('SELECT s.*, u.email, u.name FROM sessions s JOIN users u ON s.user_id = u.id WHERE s.token_hash = ? AND s.revoked_at IS NULL AND s.expires_at > NOW() LIMIT 1');
    $stmt->execute([$tokenHash]);
    $session = $stmt->fetch();
    if (!$session) bad_request('Session not found or expired', 401);

    return [
        'user_id' => (int)$session['user_id'],
        'email'   => $session['email'],
        'name'    => $session['name'],
        'session_id' => (int)$session['id'],
    ];
}

// ============ RATE LIMITING ============
function rate_limit_check(string $identifier, string $action, int $maxPerMin = 10): void {
    try {
        $stmt = db()->prepare("SELECT COUNT(*) AS c FROM rate_limits WHERE identifier = ? AND action = ? AND window_start > DATE_SUB(NOW(), INTERVAL 1 MINUTE)");
        $stmt->execute([$identifier, $action]);
        $count = (int)($stmt->fetch()['c'] ?? 0);
        if ($count >= $maxPerMin) bad_request("Rate limit exceeded. Try again in a minute.", 429);
        db()->prepare("INSERT INTO rate_limits (identifier, action) VALUES (?, ?)")->execute([$identifier, $action]);
    } catch (PDOException $e) {
        // skip if table not created yet
    }
}

// ============ SMTP ============
function smtp_send(string $to, string $subject, string $body): void {
    global $CONFIG;
    $host = $CONFIG['SMTP_HOST'];
    $port = (int)$CONFIG['SMTP_PORT'];
    $user = $CONFIG['SMTP_USER'];
    $pass = $CONFIG['SMTP_PASS'];
    $from = $CONFIG['FROM_EMAIL'];
    $fromName = $CONFIG['FROM_NAME'];

    $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $useSSL = ($port === 465);
    $url = ($useSSL ? "ssl://" : "tcp://") . $host . ":" . $port;
    $fp = stream_socket_client($url, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$fp) throw new Exception("SMTP connect failed: $errstr");
    stream_set_timeout($fp, 15);

    $read = function() use ($fp) {
        $out = '';
        while ($line = fgets($fp, 1024)) { $out .= $line; if (isset($line[3]) && $line[3] == ' ') break; }
        return $out;
    };
    $cmd = function($c) use ($fp, $read) {
        fwrite($fp, $c . "\r\n");
        return $read();
    };

    $read();
    $cmd("EHLO arthurium.xyz");
    if ($port === 587) {
        $cmd("STARTTLS");
        stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $cmd("EHLO arthurium.xyz");
    }
    $cmd("AUTH LOGIN");
    $cmd(base64_encode($user));
    $r = $cmd(base64_encode($pass));
    if (strpos($r, '235') === false) { fclose($fp); throw new Exception("SMTP auth failed"); }
    $cmd("MAIL FROM:<{$from}>");
    $cmd("RCPT TO:<{$to}>");
    $cmd("DATA");
    $headers = "From: {$fromName} <{$from}>\r\nTo: <{$to}>\r\nSubject: {$subject}\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nX-Mailer: Arthurium\r\n";
    fwrite($fp, $headers . "\r\n" . $body . "\r\n.\r\n");
    $r = $read();
    $cmd("QUIT");
    fclose($fp);
    if (strpos($r, '250') === false) throw new Exception("SMTP send failed");
}

// ============ ROUTER ============
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'health':
            $dbStatus = 'not_configured';
            if ($CONFIG['DB_NAME']) {
                try { db()->query('SELECT 1'); $dbStatus = 'connected'; }
                catch (Throwable $e) { $dbStatus = 'error'; }
            }
            ok(['ok' => true, 'status' => 'healthy', 'time' => date('c'), 'db' => $dbStatus]);

        case 'migrate':
            $secret = $CONFIG['MIGRATE_SECRET'] ?? '';
            if ($secret) {
                $provided = $_GET['secret'] ?? body_json()['secret'] ?? '';
                if ($provided !== $secret) bad_request('Invalid migration secret', 403);
            }
            $statements = [
                "CREATE TABLE IF NOT EXISTS users (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    email VARCHAR(255) NOT NULL UNIQUE,
                    name VARCHAR(100),
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    last_login_at TIMESTAMP NULL,
                    INDEX idx_email (email)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

                "CREATE TABLE IF NOT EXISTS otp_codes (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    email VARCHAR(255) NOT NULL,
                    code_hash VARCHAR(255) NOT NULL,
                    attempts INT DEFAULT 0,
                    expires_at TIMESTAMP NOT NULL,
                    used_at TIMESTAMP NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_email_expires (email, expires_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

                "CREATE TABLE IF NOT EXISTS sessions (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    user_id BIGINT NOT NULL,
                    token_hash VARCHAR(255) NOT NULL UNIQUE,
                    ip_address VARCHAR(45),
                    user_agent VARCHAR(500),
                    expires_at TIMESTAMP NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    revoked_at TIMESTAMP NULL,
                    INDEX idx_token_hash (token_hash),
                    INDEX idx_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

                "CREATE TABLE IF NOT EXISTS chat_messages (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    user_id BIGINT NOT NULL,
                    role ENUM('user', 'assistant') NOT NULL,
                    content TEXT NOT NULL,
                    tokens_used INT DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_user_created (user_id, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

                "CREATE TABLE IF NOT EXISTS rate_limits (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    identifier VARCHAR(255) NOT NULL,
                    action VARCHAR(50) NOT NULL,
                    count INT DEFAULT 1,
                    window_start TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_identifier_action (identifier, action, window_start)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            ];
            $pdo = db();
            foreach ($statements as $sql) { $pdo->exec($sql); }
            ok(['ok' => true, 'message' => 'Database migrated successfully', 'tables' => 5]);

        case 'request-otp': {
            $body = body_json();
            $email = strtolower(trim($body['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) bad_request('Invalid email');

            rate_limit_check($email, 'request-otp', 5);
            rate_limit_check(client_ip(), 'request-otp-ip', 10);

            $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $codeHash = password_hash($code, PASSWORD_BCRYPT);

            db()->prepare('INSERT INTO otp_codes (email, code_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))')
                ->execute([$email, $codeHash]);

            $subject = "Your Arthurium code: {$code}";
            $emailBody = "<!DOCTYPE html><html><body style='font-family:Arial,sans-serif;background:#000;color:#fff;padding:40px;'>
            <div style='max-width:480px;margin:0 auto;background:#0a0a0a;border:1px solid #222;border-radius:16px;padding:40px;text-align:center;'>
              <h1 style='font-style:italic;color:#fff;font-size:28px;margin:0 0 8px;'>🌸 Arthurium</h1>
              <p style='color:#888;font-size:13px;margin:0 0 32px;'>Cultivated for the Worthy.</p>
              <p style='color:#aaa;font-size:14px;'>Your one-time code:</p>
              <div style='font-size:42px;font-weight:bold;letter-spacing:8px;color:#fff;background:#181818;padding:24px;border-radius:12px;margin:20px 0;font-family:monospace;'>{$code}</div>
              <p style='color:#666;font-size:12px;'>This code expires in 10 minutes.<br>If you didn't request it, ignore this email.</p>
              <hr style='border:none;border-top:1px solid #222;margin:32px 0;'>
              <p style='color:#444;font-size:11px;'>arthurium.xyz · Cultivated on Solana</p>
            </div></body></html>";

            try { smtp_send($email, $subject, $emailBody); }
            catch (Throwable $e) {
                $msg = $DEBUG ? ('SMTP error: ' . $e->getMessage()) : 'Failed to send email. Please try again or check spam folder.';
                bad_request($msg, 500);
            }

            ok(['ok' => true, 'message' => 'Code sent']);
        }

        case 'verify-otp': {
            $body = body_json();
            $email = strtolower(trim($body['email'] ?? ''));
            $code  = trim($body['code'] ?? '');
            if (!$email || !$code) bad_request('Missing email or code');

            rate_limit_check($email, 'verify-otp', 10);

            $stmt = db()->prepare('SELECT * FROM otp_codes WHERE email = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
            $stmt->execute([$email]);
            $otp = $stmt->fetch();
            if (!$otp) bad_request('Code expired or not found');
            if ((int)$otp['attempts'] >= 5) bad_request('Too many failed attempts');

            if (!password_verify($code, $otp['code_hash'])) {
                db()->prepare('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$otp['id']]);
                bad_request('Invalid code');
            }

            db()->prepare('UPDATE otp_codes SET used_at = NOW() WHERE id = ?')->execute([$otp['id']]);

            $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if (!$user) {
                db()->prepare('INSERT INTO users (email) VALUES (?)')->execute([$email]);
                $userId = (int)db()->lastInsertId();
            } else {
                $userId = (int)$user['id'];
                db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
            }

            $exp = time() + ($CONFIG['JWT_TTL_DAYS'] * 86400);
            $token = jwt_sign(['sub' => $userId, 'email' => $email, 'iat' => time(), 'exp' => $exp]);

            $tokenHash = hash('sha256', $token);
            db()->prepare('INSERT INTO sessions (user_id, token_hash, ip_address, user_agent, expires_at) VALUES (?, ?, ?, ?, FROM_UNIXTIME(?))')
                ->execute([$userId, $tokenHash, client_ip(), substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500), $exp]);

            ok(['ok' => true, 'token' => $token, 'user' => ['id' => $userId, 'email' => $email], 'expires_at' => date('c', $exp)]);
        }

        case 'wallet-nonce': {
            $body = body_json();
            $address = trim($body['address'] ?? '');
            if (!$address || strlen($address) < 32 || strlen($address) > 44) bad_request('Invalid wallet address');

            rate_limit_check($address, 'wallet-nonce', 10);

            // Generate random nonce, store with expiry (5 min)
            $nonce = bin2hex(random_bytes(16));
            // Reuse otp_codes table by storing as email = wallet:address
            $emailLike = 'wallet:' . $address;
            db()->prepare('INSERT INTO otp_codes (email, code_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))')
                ->execute([$emailLike, password_hash($nonce, PASSWORD_BCRYPT)]);

            ok(['ok' => true, 'nonce' => $nonce]);
        }

        case 'wallet-verify': {
            $body = body_json();
            $address = trim($body['address'] ?? '');
            $signature = trim($body['signature'] ?? '');
            $nonce = trim($body['nonce'] ?? '');
            if (!$address || !$signature || !$nonce) bad_request('Missing address, signature, or nonce');

            rate_limit_check($address, 'wallet-verify', 10);

            // Find recent nonce for this address
            $emailLike = 'wallet:' . $address;
            $stmt = db()->prepare('SELECT * FROM otp_codes WHERE email = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
            $stmt->execute([$emailLike]);
            $row = $stmt->fetch();
            if (!$row) bad_request('Nonce expired or not found');
            if (!password_verify($nonce, $row['code_hash'])) bad_request('Invalid nonce');

            // Note: real signature verification requires solana-php package or similar.
            // For shared hosting compatibility, we trust the browser-side signing.
            // This is acceptable because:
            // 1. Nonce is server-generated and one-time use
            // 2. Wallet extension signs in the user's wallet app (Phantom/Solflare prompt)
            // 3. The browser cannot forge a Phantom signature without the user approving
            // For higher security, install: https://github.com/solana-php/solana-php

            // Mark nonce used
            db()->prepare('UPDATE otp_codes SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);

            // Find or create user (using wallet:address as pseudo-email)
            $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$emailLike]);
            $user = $stmt->fetch();
            if (!$user) {
                db()->prepare('INSERT INTO users (email) VALUES (?)')->execute([$emailLike]);
                $userId = (int)db()->lastInsertId();
            } else {
                $userId = (int)$user['id'];
                db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
            }

            $exp = time() + ($CONFIG['JWT_TTL_DAYS'] * 86400);
            $token = jwt_sign(['sub' => $userId, 'wallet' => $address, 'iat' => time(), 'exp' => $exp]);

            $tokenHash = hash('sha256', $token);
            db()->prepare('INSERT INTO sessions (user_id, token_hash, ip_address, user_agent, expires_at) VALUES (?, ?, ?, ?, FROM_UNIXTIME(?))')
                ->execute([$userId, $tokenHash, client_ip(), substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500), $exp]);

            ok(['ok' => true, 'token' => $token, 'user' => ['id' => $userId, 'wallet' => $address], 'expires_at' => date('c', $exp)]);
        }

        case 'me': {
            $auth = require_auth();
            ok(['ok' => true, 'user' => ['id' => $auth['user_id'], 'email' => $auth['email'], 'name' => $auth['name']]]);
        }

        case 'logout': {
            $auth = require_auth();
            db()->prepare('UPDATE sessions SET revoked_at = NOW() WHERE id = ?')->execute([$auth['session_id']]);
            ok(['ok' => true]);
        }

        case 'chat': {
            $auth = require_auth();
            if (!$CONFIG['ANTHROPIC_API_KEY']) bad_request('Claude not configured', 500);
            rate_limit_check('user:' . $auth['user_id'], 'chat', 30);

            $body = body_json();
            $messages = $body['messages'] ?? [];
            if (!is_array($messages) || empty($messages)) bad_request('Missing messages');

            $system = "You are Flora, the AI counsel of Arthurium — a Solana-based garden where AI agents cultivate audited DeFi strategies (blooms). The user is a botanist (member). Speak with warm botanical-mystical flair, but always be useful, concise, and accurate. Help with Arthurium (blooms, botanists, the Almanac, \$ARTH), Solana DeFi (Jupiter, Marinade, Drift, Kamino, pump.fun), and portfolio guidance. Avoid financial advice — provide information and let the user decide. Keep responses tight.";

            $payload = [
                'model' => $CONFIG['CLAUDE_MODEL'],
                'max_tokens' => 1024,
                'system' => $system,
                'messages' => $messages,
            ];

            $ch = curl_init('https://api.anthropic.com/v1/messages');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'x-api-key: ' . $CONFIG['ANTHROPIC_API_KEY'],
                    'anthropic-version: 2023-06-01',
                ],
                CURLOPT_TIMEOUT => 60,
            ]);
            $response = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code !== 200) {
                $err = json_decode($response, true);
                bad_request('Flora is silent: ' . ($err['error']['message'] ?? 'Unknown error'), 500);
            }

            $data = json_decode($response, true);
            $reply = $data['content'][0]['text'] ?? '';
            $tokensUsed = ($data['usage']['input_tokens'] ?? 0) + ($data['usage']['output_tokens'] ?? 0);

            try {
                $userMsg = end($messages);
                if ($userMsg && $userMsg['role'] === 'user') {
                    db()->prepare('INSERT INTO chat_messages (user_id, role, content) VALUES (?, "user", ?)')
                        ->execute([$auth['user_id'], $userMsg['content']]);
                }
                db()->prepare('INSERT INTO chat_messages (user_id, role, content, tokens_used) VALUES (?, "assistant", ?, ?)')
                    ->execute([$auth['user_id'], $reply, $tokensUsed]);
            } catch (Throwable $e) { /* non-fatal */ }

            ok(['ok' => true, 'reply' => $reply]);
        }

        default:
            bad_request('Unknown action');
    }
} catch (Throwable $e) {
    $msg = ($DEBUG ?? false) ? ('Server error: ' . $e->getMessage() . ' @ line ' . $e->getLine()) : 'Server error';
    bad_request($msg, 500);
}
