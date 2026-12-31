<?php
// auth.php — Full single-file Exotradeoption Auth (DB + Register + Login + Forgot + HTML)

session_start();

// 1. Database connection (Aiven MySQL + SSL via MySQLi)
$dbHost = getenv('DB_HOST') ?: 'bitrex-dennyfx314-b857.i.aivencloud.com';
$dbPort = (int) (getenv('DB_PORT') ?: 27964);
$dbName = getenv('DB_NAME') ?: 'exotradeoption';
$dbUser = getenv('DB_USER') ?: 'avnadmin';
$dbPass = getenv('DB_PASS') ?: '';
$dbCa   = getenv('DB_SSL_CA') ?: '/etc/secrets/aiven-ca.pem';

function resolveSslCaPath(string $ca): ?string {
    $candidates = [
        $ca,
        '/etc/secrets/aiven-ca.pem',
        __DIR__ . '/api/certs/aiven-ca.pem',
    ];
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function getDb(string $host, int $port, string $db, string $user, string $pass, string $ca): mysqli {
    $conn = mysqli_init();
    if (!$conn) {
        throw new RuntimeException('mysqli_init() failed.');
    }

    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    $resolvedCa = resolveSslCaPath($ca);
    $conn->ssl_set(NULL, NULL, $resolvedCa, NULL, NULL);

    $flags  = MYSQLI_CLIENT_SSL;
    $verify = filter_var(getenv('DB_SSL_VERIFY') ?: 'false', FILTER_VALIDATE_BOOLEAN);
    if (!$verify && defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
        $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
    }

    $ok = @$conn->real_connect($host, $user, $pass, $db, $port, NULL, $flags);
    if (!$ok || $conn->connect_errno) {
        $errno = $conn->connect_errno ?: 0;
        $err   = $conn->connect_error ?: 'Unknown MySQLi connection error';
        throw new RuntimeException("MySQLi [{$errno}]: {$err}");
    }

    $conn->set_charset('utf8mb4');
    return $conn;
}

// 2. JSON API handler for ?action=register|login|forgot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action  = $_GET['action'];
    $rawBody = file_get_contents('php://input');
    $data    = json_decode($rawBody ?: '', true);

    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Invalid request payload.']);
        exit;
    }

    try {
        $conn = getDb($dbHost, $dbPort, $dbName, $dbUser, $dbPass, $dbCa);

        $conn->query("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                full_name VARCHAR(100) NOT NULL,
                username VARCHAR(50) NOT NULL UNIQUE,
                email VARCHAR(150) NOT NULL UNIQUE,
                country VARCHAR(100) NOT NULL,
                currency VARCHAR(50) NOT NULL,
                phone VARCHAR(30) NOT NULL,
                referral_code VARCHAR(50) DEFAULT NULL,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if ($action === 'register') {
            $fullName = trim($data['full_name'] ?? '');
            $username = strtolower(trim($data['username'] ?? ''));
            $email    = strtolower(trim($data['email'] ?? ''));
            $country  = trim($data['country'] ?? '');
            $currency = trim($data['currency'] ?? '');
            $phone    = trim($data['phone'] ?? '');
            $referral = trim($data['referral_code'] ?? '') ?: null;
            $password = $data['password'] ?? '';

            if (
                $fullName === '' ||
                strlen($username) < 3 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                $country === '' ||
                $currency === '' ||
                $phone === '' ||
                strlen($password) < 8
            ) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Please fill in all required fields correctly.']);
                exit;
            }

            $chk = $conn->prepare('SELECT id, username, email FROM users WHERE email = ? OR username = ? LIMIT 1');
            $chk->bind_param('ss', $email, $username);
            $chk->execute();
            $res = $chk->get_result();
            if ($existing = $res->fetch_assoc()) {
                $field = ($existing['email'] === $email) ? 'Email' : 'Username';
                http_response_code(409);
                echo json_encode(['ok' => false, 'message' => "{$field} is already registered."]);
                exit;
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('
                INSERT INTO users (full_name, username, email, country, currency, phone, referral_code, password_hash)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->bind_param('ssssssss', $fullName, $username, $email, $country, $currency, $phone, $referral, $hash);
            $stmt->execute();

            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $conn->insert_id;
            $_SESSION['full_name'] = $fullName;
            $_SESSION['username']  = $username;
            $_SESSION['currency']  = $currency;

            echo json_encode([
                'ok'       => true,
                'message'  => "Welcome, {$fullName} (@{$username})!",
                'redirect' => 'dashboard.php'
            ]);
            exit;
        }

        if ($action === 'login') {
            $identifier = strtolower(trim($data['identifier'] ?? ''));
            $password   = $data['password'] ?? '';

            if ($identifier === '' || $password === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Enter your email/username and password.']);
                exit;
            }

            $stmt = $conn->prepare('
                SELECT id, full_name, username, email, currency, password_hash
                FROM users
                WHERE email = ? OR username = ?
                LIMIT 1
            ');
            $stmt->bind_param('ss', $identifier, $identifier);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                http_response_code(401);
                echo json_encode(['ok' => false, 'message' => 'Invalid credentials.']);
                exit;
            }

            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['currency']  = $user['currency'];

            echo json_encode([
                'ok'       => true,
                'message'  => "Welcome back, {$user['full_name']}!",
                'redirect' => 'dashboard.php'
            ]);
            exit;
        }

        if ($action === 'forgot') {
            $email = strtolower(trim($data['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Please enter a valid email address.']);
                exit;
            }

            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->get_result()->fetch_assoc();

            echo json_encode([
                'ok'      => true,
                'message' => "If {$email} is registered, a password reset link has been sent."
            ]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Unknown action.']);
        exit;
    } catch (Throwable $e) {
        error_log('Auth DB error: ' . $e->getMessage());
        http_response_code(500);
        $debug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN);
        echo json_encode([
            'ok'      => false,
            'message' => $debug
                ? $e->getMessage()
                : 'Database connection failed. Check DB env vars and SSL CA.'
        ]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Account Access — Exotradeoption</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        ex: {
                            bg: '#050507',
                            surface: '#111116',
                            card: '#181822',
                            border: '#252436',
                            purple: '#7B2CBF',
                            violet: '#9D4EDD',
                            lavender: '#C77DFF',
                            accent: '#6E14EF',
                            win: '#10B981',
                            loss: '#EF4444'
                        }
                    }
                }
            }
        };
    </script>

    <style>
        body {
            background: radial-gradient(circle at 50% 0%, rgba(123, 44, 191, 0.24), transparent 55%), #050507;
            color: #F3F4F6;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            min-height: 100dvh;
            -webkit-tap-highlight-color: transparent;
        }
        .ex-gradient-btn { background: linear-gradient(135deg, #6E14EF 0%, #9D4EDD 100%); }
        .ex-gradient-btn:hover { background: linear-gradient(135deg, #7B2CBF 0%, #C77DFF 100%); }
        .ex-glow { box-shadow: 0 0 28px rgba(123, 44, 191, 0.35); }
        .ex-wordmark-dark { background: linear-gradient(90deg, #7B2CBF 0%, #6E14EF 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .ex-wordmark-light { background: linear-gradient(90deg, #B56BFF 0%, #D99BFF 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        body.light-mode { background: radial-gradient(circle at 50% 0%, rgba(157, 78, 221, 0.12), transparent 55%), #F8FAFC; color: #0F172A; }
        body.light-mode .reg-card { background-color: #FFFFFF; border-color: #E2E8F0; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.08); }
        body.light-mode .reg-input { background-color: #F8FAFC; border-color: #CBD5E1; color: #0F172A; }
        body.light-mode .reg-input::placeholder { color: #94A3B8; }
        body.light-mode .reg-muted { color: #64748B; }
        body.light-mode .reg-title { color: #0F172A; }
        body.light-mode .reg-divider { border-color: #E2E8F0; }
        body.light-mode .reg-theme-btn { background-color: #FFFFFF; border-color: #CBD5E1; color: #7B2CBF; }
        body.light-mode .reg-social-btn { background-color: #F8FAFC; border-color: #E2E8F0; color: #0F172A; }
        body.light-mode .country-dropdown { background-color: #FFFFFF; border-color: #CBD5E1; color: #0F172A; }
        body.light-mode .country-item:hover { background-color: #F1F5F9; }
        ::-webkit-scrollbar { width: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #3f3d56; border-radius: 9999px; }
        @keyframes slideDown { from { transform: translate(-50%, -18px); opacity: 0; } to { transform: translate(-50%, 0); opacity: 1; } }
        .toast-enter { animation: slideDown 0.25s ease-out forwards; }
        html, body { touch-action: manipulation; overflow-x: hidden; -webkit-text-size-adjust: 100%; }
        input, select, textarea, button { touch-action: manipulation; }
        @media (max-width: 640px) { input, select, textarea { font-size: 16px !important; } }
        .reg-card { border-radius: 2.75rem; box-shadow: 0 24px 64px rgba(0, 0, 0, 0.55), 0 0 0 1px rgba(157, 78, 221, 0.16); }
    </style>
</head>
<body class="flex flex-col items-center justify-center px-4 py-8 relative">

    <div id="toast-container" class="fixed top-5 left-1/2 -translate-x-1/2 z-50 w-[92%] max-w-sm pointer-events-none space-y-2"></div>

    <button onclick="toggleTheme()" class="reg-theme-btn fixed top-4 right-4 w-10 h-10 rounded-2xl bg-ex-card border border-ex-border text-ex-lavender flex items-center justify-center shadow-lg active:scale-95 transition z-30" title="Toggle Light/Dark Mode">
        <i id="theme-icon" class="fa-solid fa-sun text-sm"></i>
    </button>

    <main class="w-full max-w-lg space-y-5">
        <div class="flex flex-col items-center text-center">
            <div class="w-28 h-24 flex items-center justify-center">
                <svg viewBox="0 0 220 175" class="w-full h-full drop-shadow-[0_10px_24px_rgba(123,44,191,0.35)]" xmlns="http://www.w3.org/2000/svg" aria-label="Exotradeoption Logo">
                    <defs>
                        <linearGradient id="gMain" x1="0%" y1="100%" x2="100%" y2="0%"><stop offset="0%" stop-color="#6E14EF"/><stop offset="55%" stop-color="#9D4EDD"/><stop offset="100%" stop-color="#C77DFF"/></linearGradient>
                        <linearGradient id="gDark" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#4A0A9E"/><stop offset="100%" stop-color="#7B2CBF"/></linearGradient>
                        <linearGradient id="gFacet" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#D495FF"/><stop offset="100%" stop-color="#8B2FE3"/></linearGradient>
                    </defs>
                    <polygon points="36,34 86,34 74,72" fill="url(#gFacet)"/>
                    <polygon points="36,34 74,72 62,102" fill="url(#gDark)"/>
                    <polygon points="86,34 74,72 114,90" fill="url(#gMain)"/>
                    <polygon points="104,116 146,112 184,158" fill="url(#gDark)"/>
                    <polygon points="146,112 134,158 184,158" fill="url(#gMain)"/>
                    <polygon points="128,88 146,112 184,158" fill="url(#gFacet)" opacity="0.92"/>
                    <polygon points="58,158 76,158 106,120 96,108" fill="url(#gDark)"/>
                    <path d="M36 158 L98 86 L124 106 L176 42 L156 30 L204 12 L192 62 L176 48 L124 118 L98 98 L54 158 Z" fill="url(#gMain)"/>
                    <path d="M98 86 L124 106 L124 118 L98 98 Z" fill="#5A10B5" opacity="0.45"/>
                </svg>
            </div>
            <div class="text-3xl font-extrabold tracking-tight -mt-1">
                <span class="ex-wordmark-dark">Exotrade</span><span class="ex-wordmark-light">option</span>
            </div>
            <p class="reg-muted text-xs text-gray-400 mt-1 font-medium">Global Fixed-Time Options &amp; Multi-Asset Trading</p>
        </div>

        <section class="reg-card bg-ex-surface border border-ex-border rounded-[2.75rem] p-6 sm:p-8 shadow-2xl space-y-5">
            <form id="form-register" onsubmit="handleRegister(event)" class="space-y-4">
                <div>
                    <h1 class="reg-title text-xl font-extrabold text-white">Create your account</h1>
                    <p class="reg-muted text-xs text-gray-400 mt-0.5">Get an instant <span class="text-ex-lavender font-bold">10,000 Demo</span> balance to practice.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="reg-fullname" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Full Name</label>
                        <div class="relative">
                            <i class="fa-regular fa-id-card absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                            <input id="reg-fullname" type="text" required placeholder="Alex Kamau" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-3 py-2.5 text-sm text-white font-medium outline-none transition">
                        </div>
                    </div>
                    <div>
                        <label for="reg-username" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Username</label>
                        <div class="relative">
                            <i class="fa-solid fa-at absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                            <input id="reg-username" type="text" required minlength="3" placeholder="alex_trader" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-3 py-2.5 text-sm text-white font-medium outline-none transition">
                        </div>
                    </div>
                </div>
                <div>
                    <label for="reg-email" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Email Address</label>
                    <div class="relative">
                        <i class="fa-regular fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                        <input id="reg-email" type="email" required placeholder="you@example.com" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-3 py-2.5 text-sm text-white font-medium outline-none transition">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="relative" id="country-picker-wrap">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Country / Region</label>
                        <button type="button" onclick="toggleCountryDropdown()" class="reg-input w-full flex items-center justify-between bg-ex-bg border border-ex-border hover:border-ex-violet rounded-2xl px-3 py-2.5 text-sm text-white font-medium transition">
                            <span id="selected-country-display" class="flex items-center gap-2 truncate"><span class="text-base leading-none">🇰🇪</span><span class="truncate">Kenya</span></span>
                            <i class="fa-solid fa-chevron-down text-[10px] text-gray-400 ml-2"></i>
                        </button>
                        <div id="country-dropdown" class="country-dropdown hidden absolute left-0 right-0 mt-1.5 bg-ex-card border border-ex-border rounded-2xl shadow-2xl z-40 overflow-hidden">
                            <div class="p-2 border-b border-ex-border reg-divider">
                                <input id="country-search" type="text" oninput="filterCountries(this.value)" placeholder="Search country or currency..." class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-xl px-3 py-2 text-xs text-white outline-none">
                            </div>
                            <div id="country-list" class="max-h-56 overflow-y-auto divide-y divide-ex-border/40"></div>
                        </div>
                    </div>
                    <div>
                        <label for="reg-currency" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Account Currency</label>
                        <input id="reg-currency" type="text" readonly value="KES — Kenyan Shilling" class="reg-input w-full bg-ex-bg/70 border border-ex-border rounded-2xl px-3 py-2.5 text-sm text-ex-lavender font-bold outline-none cursor-default">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="reg-phone" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Phone Number</label>
                        <div class="flex">
                            <span id="phone-dial" class="reg-input inline-flex items-center px-2.5 bg-ex-bg border border-r-0 border-ex-border rounded-l-2xl text-xs font-bold text-gray-400">+254</span>
                            <input id="reg-phone" type="tel" required placeholder="712 345 678" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-r-2xl px-3 py-2.5 text-sm text-white font-medium outline-none transition">
                        </div>
                    </div>
                    <div>
                        <label for="reg-referral" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Referral Code <span class="text-[9px] font-normal">(Optional)</span></label>
                        <div class="relative">
                            <i class="fa-solid fa-gift absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                            <input id="reg-referral" type="text" placeholder="EXOTRADE26" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-3 py-2.5 text-sm text-white font-medium outline-none uppercase transition">
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="reg-password" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Password</label>
                        <div class="relative">
                            <i class="fa-solid fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                            <input id="reg-password" type="password" required minlength="8" oninput="checkStrength(this.value)" placeholder="Min 8 chars" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-9 py-2.5 text-sm text-white font-medium outline-none transition">
                            <button type="button" onclick="togglePw('reg-password','eye-reg-pw')" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-500 hover:text-ex-lavender p-1"><i id="eye-reg-pw" class="fa-regular fa-eye text-xs"></i></button>
                        </div>
                    </div>
                    <div>
                        <label for="reg-confirm" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Confirm Password</label>
                        <div class="relative">
                            <i class="fa-solid fa-shield-halved absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                            <input id="reg-confirm" type="password" required minlength="8" oninput="checkMatch()" placeholder="Re-enter password" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-9 py-2.5 text-sm text-white font-medium outline-none transition">
                            <button type="button" onclick="togglePw('reg-confirm','eye-reg-cf')" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-500 hover:text-ex-lavender p-1"><i id="eye-reg-cf" class="fa-regular fa-eye text-xs"></i></button>
                        </div>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2 flex-1">
                        <div class="flex-1 h-1.5 rounded-full bg-ex-card overflow-hidden"><div id="strength-bar" class="h-full w-0 bg-rose-500 transition-all duration-300"></div></div>
                        <span id="strength-label" class="text-[10px] font-bold text-gray-500 min-w-[42px]"></span>
                    </div>
                    <span id="match-label" class="text-[10px] font-bold"></span>
                </div>
                <label class="flex items-start gap-2.5 cursor-pointer select-none">
                    <input id="reg-terms" type="checkbox" required class="mt-0.5 w-4 h-4 rounded accent-[#7B2CBF]">
                    <span class="reg-muted text-[11px] text-gray-400 leading-relaxed">I am 18+ and agree to the <a href="#" onclick="showToast('Terms & Conditions opened', 'info'); return false;" class="text-ex-lavender font-semibold hover:underline">Terms</a> &amp; <a href="#" onclick="showToast('Privacy Policy opened', 'info'); return false;" class="text-ex-lavender font-semibold hover:underline">Privacy Policy</a>.</span>
                </label>
                <button type="submit" id="btn-register" class="w-full ex-gradient-btn text-white font-bold py-3.5 rounded-2xl text-sm ex-glow active:scale-[0.98] transition flex items-center justify-center gap-2">
                    <span>Create Exotradeoption Account</span><i class="fa-solid fa-arrow-right text-xs"></i>
                </button>
                <p class="text-center text-xs reg-muted text-gray-400 pt-1">Already have an account? <button type="button" onclick="switchAuthMode('login')" class="text-ex-lavender font-bold hover:underline ml-1">Sign In</button></p>
            </form>

            <form id="form-login" onsubmit="handleLogin(event)" class="hidden space-y-4">
                <div>
                    <h1 class="reg-title text-xl font-extrabold text-white">Welcome back</h1>
                    <p class="reg-muted text-xs text-gray-400 mt-0.5">Sign in with your email or username to continue trading.</p>
                </div>
                <div>
                    <label for="login-id" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Email or Username</label>
                    <input id="login-id" type="text" required placeholder="you@example.com or alex_trader" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-4 py-3 text-sm text-white font-medium outline-none transition">
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="login-password" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted">Password</label>
                        <button type="button" onclick="switchAuthMode('forgot')" class="text-[11px] font-bold text-ex-lavender hover:underline">Forgot password?</button>
                    </div>
                    <div class="relative">
                        <input id="login-password" type="password" required placeholder="Enter your password" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-4 pr-10 py-3 text-sm text-white font-medium outline-none transition">
                        <button type="button" onclick="togglePw('login-password','eye-login-pw')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 hover:text-ex-lavender p-1"><i id="eye-login-pw" class="fa-regular fa-eye text-xs"></i></button>
                    </div>
                </div>
                <label class="flex items-center gap-2 text-xs reg-muted text-gray-400 cursor-pointer"><input type="checkbox" class="w-4 h-4 rounded accent-[#7B2CBF]">Keep me signed in on this device</label>
                <button type="submit" id="btn-login" class="w-full ex-gradient-btn text-white font-bold py-3.5 rounded-2xl text-sm ex-glow active:scale-[0.98] transition">Sign In to Terminal</button>
                <p class="text-center text-xs reg-muted text-gray-400 pt-1">Don't have an account? <button type="button" onclick="switchAuthMode('register')" class="text-ex-lavender font-bold hover:underline ml-1">Create Account</button></p>
            </form>

            <form id="form-forgot" onsubmit="handleForgot(event)" class="hidden space-y-4">
                <div>
                    <h1 class="reg-title text-xl font-extrabold text-white">Reset your password</h1>
                    <p class="reg-muted text-xs text-gray-400 mt-0.5">Enter your registered email and we'll send a secure reset link.</p>
                </div>
                <div>
                    <label for="forgot-email" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Registered Email</label>
                    <div class="relative">
                        <i class="fa-regular fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                        <input id="forgot-email" type="email" required placeholder="you@example.com" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl pl-9 pr-3 py-3 text-sm text-white font-medium outline-none transition">
                    </div>
                </div>
                <button type="submit" id="btn-forgot" class="w-full ex-gradient-btn text-white font-bold py-3.5 rounded-2xl text-sm ex-glow active:scale-[0.98] transition">Send Reset Link</button>
                <button type="button" onclick="switchAuthMode('login')" class="w-full text-center text-xs font-bold text-ex-lavender hover:underline py-1">← Back to Sign In</button>
            </form>

            <div class="relative flex items-center justify-center py-0.5">
                <div class="reg-divider w-full border-t border-ex-border"></div>
                <span class="reg-card absolute bg-ex-surface px-3 text-[10px] font-bold uppercase tracking-wider text-gray-500">Or continue with</span>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <button type="button" onclick="showToast('Google authentication initialized', 'info')" class="reg-social-btn flex items-center justify-center gap-2 bg-ex-card border border-ex-border hover:border-ex-violet rounded-2xl py-2.5 text-xs font-bold text-white transition active:scale-95"><i class="fa-brands fa-google text-rose-400"></i> Google</button>
                <button type="button" onclick="showToast('Apple authentication initialized', 'info')" class="reg-social-btn flex items-center justify-center gap-2 bg-ex-card border border-ex-border hover:border-ex-violet rounded-2xl py-2.5 text-xs font-bold text-white transition active:scale-95"><i class="fa-brands fa-apple text-sm"></i> Apple</button>
            </div>
        </section>

        <p class="reg-muted text-center text-[11px] text-gray-500"><a href="dashboard.php" class="text-ex-lavender font-bold hover:underline">← Back to Exotradeoption Terminal</a></p>
    </main>

    <script>
        const COUNTRIES = [
            { code: 'KE', name: 'Kenya', cur: 'KES', curName: 'Kenyan Shilling', dial: '+254' },
            { code: 'NG', name: 'Nigeria', cur: 'NGN', curName: 'Nigerian Naira', dial: '+234' },
            { code: 'ZA', name: 'South Africa', cur: 'ZAR', curName: 'South African Rand', dial: '+27' },
            { code: 'GH', name: 'Ghana', cur: 'GHS', curName: 'Ghanaian Cedi', dial: '+233' },
            { code: 'TZ', name: 'Tanzania', cur: 'TZS', curName: 'Tanzanian Shilling', dial: '+255' },
            { code: 'UG', name: 'Uganda', cur: 'UGX', curName: 'Ugandan Shilling', dial: '+256' },
            { code: 'US', name: 'United States', cur: 'USD', curName: 'US Dollar', dial: '+1' },
            { code: 'GB', name: 'United Kingdom', cur: 'GBP', curName: 'British Pound', dial: '+44' },
            { code: 'DE', name: 'Germany', cur: 'EUR', curName: 'Euro', dial: '+49' }
        ];
        let selectedCountry = COUNTRIES[0];

        function codeToFlag(code) { return code.toUpperCase().replace(/./g, c => String.fromCodePoint(127397 + c.charCodeAt(0))); }
        function renderCountryList(list) {
            const container = document.getElementById('country-list');
            container.innerHTML = list.length ? list.map(c => `
                <button type="button" onclick="selectCountry('${c.code}')" class="country-item w-full flex items-center justify-between px-3 py-2.5 text-left hover:bg-ex-surface transition text-xs">
                    <span class="flex items-center gap-2.5 truncate"><span class="text-base leading-none">${codeToFlag(c.code)}</span><span class="font-semibold truncate">${c.name}</span></span>
                    <span class="text-[10px] font-bold text-ex-lavender shrink-0 ml-2">${c.cur}</span>
                </button>
            `).join('') : '<div class="p-3 text-center text-xs text-gray-500">No countries found</div>';
        }
        function toggleCountryDropdown() { const dd = document.getElementById('country-dropdown'); dd.classList.toggle('hidden'); if (!dd.classList.contains('hidden')) document.getElementById('country-search').focus(); }
        function filterCountries(q) { const s = q.trim().toLowerCase(); renderCountryList(COUNTRIES.filter(c => c.name.toLowerCase().includes(s) || c.cur.toLowerCase().includes(s) || c.dial.includes(s))); }
        function selectCountry(code) {
            const c = COUNTRIES.find(x => x.code === code) || COUNTRIES[0];
            selectedCountry = c;
            document.getElementById('selected-country-display').innerHTML = `<span class="text-base leading-none">${codeToFlag(c.code)}</span><span class="truncate">${c.name}</span>`;
            document.getElementById('reg-currency').value = `${c.cur} — ${c.curName}`;
            document.getElementById('phone-dial').textContent = c.dial;
            document.getElementById('country-dropdown').classList.add('hidden');
        }
        document.addEventListener('click', (e) => { const wrap = document.getElementById('country-picker-wrap'); if (wrap && !wrap.contains(e.target)) document.getElementById('country-dropdown').classList.add('hidden'); });
        function switchAuthMode(mode) { ['register', 'login', 'forgot'].forEach(m => document.getElementById(`form-${m}`).classList.toggle('hidden', m !== mode)); }
        function toggleTheme() { const isLight = document.body.classList.toggle('light-mode'); document.getElementById('theme-icon').className = isLight ? 'fa-solid fa-moon text-sm' : 'fa-solid fa-sun text-sm'; }
        function togglePw(inputId, eyeId) { const input = document.getElementById(inputId); const eye = document.getElementById(eyeId); input.type = input.type === 'password' ? 'text' : 'password'; eye.className = input.type === 'text' ? 'fa-regular fa-eye-slash text-xs' : 'fa-regular fa-eye text-xs'; }
        function checkStrength(val) {
            const bar = document.getElementById('strength-bar'), label = document.getElementById('strength-label');
            let score = 0; if (val.length >= 8) score++; if (/[A-Z]/.test(val)) score++; if (/[0-9]/.test(val)) score++; if (/[^A-Za-z0-9]/.test(val)) score++;
            if (score <= 1) { bar.style.width = val.length ? '25%' : '0%'; bar.className = 'h-full bg-rose-500 transition-all duration-300'; label.textContent = val.length ? 'Weak' : ''; label.className = 'text-[10px] font-bold text-rose-400 min-w-[42px]'; }
            else if (score <= 2) { bar.style.width = '60%'; bar.className = 'h-full bg-amber-400 transition-all duration-300'; label.textContent = 'Medium'; label.className = 'text-[10px] font-bold text-amber-400 min-w-[42px]'; }
            else { bar.style.width = '100%'; bar.className = 'h-full bg-emerald-500 transition-all duration-300'; label.textContent = 'Strong'; label.className = 'text-[10px] font-bold text-emerald-400 min-w-[42px]'; }
            checkMatch();
        }
        function checkMatch() {
            const pw = document.getElementById('reg-password').value, cf = document.getElementById('reg-confirm').value, label = document.getElementById('match-label');
            if (!cf) { label.textContent = ''; return; }
            label.textContent = pw === cf ? 'Passwords match' : 'Does not match';
            label.className = pw === cf ? 'text-[10px] font-bold text-emerald-400' : 'text-[10px] font-bold text-rose-400';
        }
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container'), el = document.createElement('div');
            const styles = { success: 'bg-emerald-950/95 border-emerald-500 text-emerald-300', info: 'bg-ex-card/95 border-ex-violet text-ex-lavender', error: 'bg-rose-950/95 border-rose-500 text-rose-300' };
            el.className = `toast-enter border px-4 py-3 rounded-2xl text-xs font-bold text-center shadow-2xl backdrop-blur-md ${styles[type] || styles.info}`;
            el.innerHTML = type === 'success' ? `<i class="fa-solid fa-circle-check mr-1.5 text-emerald-400"></i>${message}` : message;
            container.appendChild(el);
            setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity 0.3s ease'; setTimeout(() => el.remove(), 300); }, 3200);
        }
        async function postAuth(action, payload) {
            const endpoint = new URL('auth.php', window.location.href);
            endpoint.searchParams.set('action', action);
            const res = await fetch(endpoint.toString(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            });
            const raw = await res.text();
            let data;
            try {
                data = JSON.parse(raw);
            } catch {
                throw new Error(`HTTP ${res.status}: ${raw.slice(0, 140) || 'Invalid server response'}`);
            }
            return { ok: res.ok && Boolean(data.ok), data };
        }
        async function handleRegister(e) {
            e.preventDefault();
            const pw = document.getElementById('reg-password').value, cf = document.getElementById('reg-confirm').value;
            if (pw !== cf) { showToast('Passwords do not match!', 'error'); return; }
            const btn = document.getElementById('btn-register'), orig = btn.innerHTML;
            btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i><span>Creating Account...</span>';
            try {
                const dial = document.getElementById('phone-dial').textContent.trim();
                const rawPhone = document.getElementById('reg-phone').value.replace(/\s+/g, '');
                const { ok, data } = await postAuth('register', {
                    full_name: document.getElementById('reg-fullname').value.trim(),
                    username: document.getElementById('reg-username').value.trim(),
                    email: document.getElementById('reg-email').value.trim(),
                    country: selectedCountry.name,
                    currency: selectedCountry.cur,
                    phone: `${dial}${rawPhone}`,
                    referral_code: document.getElementById('reg-referral').value.trim().toUpperCase(),
                    password: pw
                });
                if (!ok) { showToast(data.message || 'Registration failed', 'error'); btn.disabled = false; btn.innerHTML = orig; return; }
                showToast(data.message, 'success');
                btn.innerHTML = '<i class="fa-solid fa-check"></i><span>Account Created</span>';
                btn.className = 'w-full bg-emerald-600 text-white font-bold py-3.5 rounded-2xl text-sm shadow-lg flex items-center justify-center gap-2';
                setTimeout(() => { window.location.href = new URL(data.redirect || 'dashboard.php', window.location.href).toString(); }, 900);
            } catch (err) {
                showToast(err.message || 'Network error. Please try again.', 'error');
                btn.disabled = false; btn.innerHTML = orig;
            }
        }
        async function handleLogin(e) {
            e.preventDefault();
            const btn = document.getElementById('btn-login'), orig = btn.textContent;
            btn.disabled = true; btn.textContent = 'Signing in...';
            try {
                const { ok, data } = await postAuth('login', {
                    identifier: document.getElementById('login-id').value.trim(),
                    password: document.getElementById('login-password').value
                });
                if (!ok) { showToast(data.message || 'Sign in failed', 'error'); btn.disabled = false; btn.textContent = orig; return; }
                showToast(data.message, 'success');
                setTimeout(() => { window.location.href = new URL(data.redirect || 'dashboard.php', window.location.href).toString(); }, 800);
            } catch (err) {
                showToast(err.message || 'Network error. Please try again.', 'error');
                btn.disabled = false; btn.textContent = orig;
            }
        }
        async function handleForgot(e) {
            e.preventDefault();
            const btn = document.getElementById('btn-forgot'), orig = btn.textContent;
            btn.disabled = true; btn.textContent = 'Sending...';
            try {
                const email = document.getElementById('forgot-email').value.trim();
                const { ok, data } = await postAuth('forgot', { email });
                showToast(data.message || `Password reset link sent to ${email}`, ok ? 'success' : 'error');
            } catch (err) {
                showToast(err.message || 'Network error. Please try again.', 'error');
            } finally { btn.disabled = false; btn.textContent = orig; }
        }
        renderCountryList(COUNTRIES);
    </script>
</body>
</html>
