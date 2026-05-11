<?php
// ============================================================
// ⚜️  ARTHURIUM CONFIG (TEMPLATE)
// ============================================================
// 1. Copy file ini, rename jadi config.php
// 2. Isi semua field yang ada tulisan "GANTI INI"
// 3. config.php udah di-gitignore - aman dari GitHub
// ============================================================

return [

    // === 1. ANTHROPIC API KEY ===
    // Get di: https://console.anthropic.com/settings/keys
    'ANTHROPIC_API_KEY' => 'sk-ant-api03-GANTI-INI-DENGAN-API-KEY',

    // Model: haiku (cheap) / sonnet / opus
    'CLAUDE_MODEL' => 'claude-haiku-4-5-20251001',


    // === 2. JWT SECRET ===
    // Generate via terminal:
    //   php -r "echo bin2hex(random_bytes(48));"
    // atau:
    //   openssl rand -hex 48
    'JWT_SECRET'   => 'GENERATE-DAN-PASTE-96-CHAR-RANDOM-STRING-DI-SINI',
    'JWT_TTL_DAYS' => 30,


    // === 3. SMTP (cPanel mailbox) ===
    'SMTP_HOST' => 'smtp.hostinger.com',  // atau 'mail.yourdomain.com' untuk cPanel
    'SMTP_PORT' => 465,
    'SMTP_USER' => 'noreply@yourdomain.com',
    'SMTP_PASS' => 'GANTI-INI-PASSWORD-MAILBOX',

    'FROM_EMAIL' => 'noreply@yourdomain.com',
    'FROM_NAME'  => 'Arthurium',


    // === 4. DATABASE MySQL ===
    // Bikin di cPanel: Database + User + ALL PRIVILEGES
    'DB_HOST' => 'localhost',
    'DB_NAME' => 'cpaneluser_arthurium',
    'DB_USER' => 'cpaneluser_arth_user',
    'DB_PASS' => 'GANTI-INI-PASSWORD-DB',
    'DB_CHARSET' => 'utf8mb4',


    // === 5. CORS ===
    'CORS_ORIGIN' => 'https://yourdomain.com',


    // === 6. MIGRATE SECRET (optional) ===
    'MIGRATE_SECRET' => '',

];
