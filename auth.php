<?php
// auth.php — Full single-file Exotradeoption Auth (MySQLi SSL + Register + Login + Forgot + HTML)

session_start();

// 1. Database connection (Aiven MySQL + SSL via MySQLi)
$host = getenv('DB_HOST') ?: 'bitrex-dennyfx314-b857.i.aivencloud.com';
$port = (int) (getenv('DB_PORT') ?: 27964);
$db   = getenv('DB_NAME') ?: 'exotradeoption';
$user = getenv('DB_USER') ?: 'avnadmin';
$pass = getenv('DB_PASS') ?: '';
$ca   = getenv('DB_SSL_CA') ?: '/etc/secrets/aiven-ca.pem';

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

function getDbConnection(string $host, int $port, string $db, string $user, string $pass, string $ca): mysqli {
    $conn = mysqli_init();
    if (!$conn) {
        throw new RuntimeException('mysqli_init() failed.');
    }

    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    $caPath = resolveSslCaPath($ca);
    $conn->ssl_set(NULL, NULL, $caPath, NULL, NULL);

    $flags = MYSQLI_CLIENT_SSL;
    $verify = filter_var(getenv('DB_SSL_VERIFY') ?: 'false', FILTER_VALIDATE_BOOLEAN);
    if (!$verify && defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
        $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
    }

    $connected = @$conn->real_connect($host, $user, $pass, $db, $port, NULL, $flags);
    if (!$connected || $conn->connect_errno) {
        $errno = $conn->connect_errno ?: 0;
        $msg   = $conn->connect_error ?: 'Unknown MySQLi connection error';
        throw new RuntimeException("MySQLi [{$errno}]: {$msg}");
    }

    $conn->set_charset('utf8mb4');
    return $conn;
}

function sendResendApiMail(string $toEmail, string $toName, string $subject, string $htmlBody): bool {
    $resendApiKey = getenv('RESEND_API_KEY') ?: '';
    $senderEmail  = getenv('RESEND_FROM_EMAIL') ?: 'noreply@bitrexadvanced.site';

    if ($resendApiKey === '') {
        error_log('Resend API key is not configured.');
        return false;
    }

    $payload = json_encode([
        'from'    => 'Exotradeoption <' . $senderEmail . '>',
        'to'      => [$toEmail],
        'subject' => $subject,
        'html'    => $htmlBody,
    ]);

    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $resendApiKey,
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);

    $response  = curl_exec($ch);
    $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode >= 200 && $httpCode < 300) {
        return true;
    }

    error_log("Resend error HTTP {$httpCode} | {$curlError} | {$response}");
    return false;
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
        $conn = getDbConnection($host, $port, $db, $user, $pass, $ca);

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
            if ($chk->get_result()->fetch_assoc()) {
                http_response_code(409);
                echo json_encode(['ok' => false, 'message' => 'Email or Username is already registered.']);
                exit;
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $conn->prepare('
                INSERT INTO users (full_name, username, email, country, currency, phone, referral_code, password_hash)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ins->bind_param('ssssssss', $fullName, $username, $email, $country, $currency, $phone, $referral, $hash);
            $ins->execute();

            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $conn->insert_id;
            $_SESSION['full_name'] = $fullName;
            $_SESSION['username']  = $username;
            $_SESSION['currency']  = $currency;

            echo json_encode([
                'ok'       => true,
                'message'  => "Welcome, {$fullName} (@{$username})!",
                'redirect' => 'dashboard.php',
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
            $userRow = $stmt->get_result()->fetch_assoc();

            if (!$userRow || !password_verify($password, $userRow['password_hash'])) {
                http_response_code(401);
                echo json_encode(['ok' => false, 'message' => 'Invalid credentials.']);
                exit;
            }

            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $userRow['id'];
            $_SESSION['full_name'] = $userRow['full_name'];
            $_SESSION['username']  = $userRow['username'];
            $_SESSION['currency']  = $userRow['currency'];

            echo json_encode([
                'ok'       => true,
                'message'  => "Welcome back, {$userRow['full_name']}!",
                'redirect' => 'dashboard.php',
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

            $stmt = $conn->prepare('SELECT id, username FROM users WHERE email = ? LIMIT 1');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $userRow = $stmt->get_result()->fetch_assoc();

            if ($userRow) {
                $code = (string) random_int(1000, 9999);
                $_SESSION['reset_user_id'] = (int) $userRow['id'];
                $_SESSION['reset_email']   = $email;
                $_SESSION['reset_code']    = $code;
                $_SESSION['reset_expires'] = time() + 600;

                $html = '<p>Hello <strong>' . htmlspecialchars($userRow['username']) . '</strong>, your reset code is: <strong>' . $code . '</strong></p>';
                sendResendApiMail($email, $userRow['username'], 'Exotradeoption Password Reset Code', $html);
            }

            echo json_encode([
                'ok'      => true,
                'message' => "If {$email} is registered, a password reset link has been sent.",
            ]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Unknown action.']);
        exit;
    } catch (Throwable $e) {
        error_log('Auth error: ' . $e->getMessage());
        http_response_code(500);
        $debug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN);
        echo json_encode([
            'ok'      => false,
            'message' => $debug ? $e->getMessage() : 'Database connection failed. Check DB env vars and SSL CA.',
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
                            bg: '#050507', surface: '#111116', card: '#181822', border: '#252436',
                            purple: '#7B2CBF', violet: '#9D4EDD', lavender: '#C77DFF', accent: '#6E14EF'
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
        body.light-mode .reg-muted { color: #64748B; }
        body.light-mode .reg-title { color: #0F172A; }
        body.light-mode .reg-divider { border-color: #E2E8F0; }
        body.light-mode .reg-theme-btn { background-color: #FFFFFF; border-color: #CBD5E1; color: #7B2CBF; }
        body.light-mode .country-dropdown { background-color: #FFFFFF; border-color: #CBD5E1; color: #0F172A; }
        body.light-mode .country-item:hover { background-color: #F1F5F9; }
        @keyframes slideDown { from { transform: translate(-50%, -18px); opacity: 0; } to { transform: translate(-50%, 0); opacity: 1; } }
        .toast-enter { animation: slideDown 0.25s ease-out forwards; }
        html, body { touch-action: manipulation; overflow-x: hidden; -webkit-text-size-adjust: 100%; }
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
            <div class="text-3xl font-extrabold tracking-tight">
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
                        <input id="reg-fullname" type="text" required placeholder="Alex Kamau" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-3.5 py-2.5 text-sm text-white font-medium outline-none transition">
                    </div>
                    <div>
                        <label for="reg-username" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Username</label>
                        <input id="reg-username" type="text" required minlength="3" placeholder="alex_trader" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-3.5 py-2.5 text-sm text-white font-medium outline-none transition">
                    </div>
                </div>
                <div>
                    <label for="reg-email" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Email Address</label>
                    <input id="reg-email" type="email" required placeholder="you@example.com" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-3.5 py-2.5 text-sm text-white font-medium outline-none transition">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="relative" id="country-picker-wrap">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Country / Region</label>
                        <button type="button" onclick="toggleCountryDropdown()" class="reg-input w-full flex items-center justify-between bg-ex-bg border border-ex-border hover:border-ex-violet rounded-2xl px-3 py-2.5 text-sm text-white font-medium transition">
                            <span id="selected-country-display" class="flex items-center gap-2 truncate"><span>🇰🇪</span><span class="truncate">Kenya</span></span>
                            <i class="fa-solid fa-chevron-down text-[10px] text-gray-400 ml-2"></i>
                        </button>
                        <div id="country-dropdown" class="country-dropdown hidden absolute left-0 right-0 mt-1.5 bg-ex-card border border-ex-border rounded-2xl shadow-2xl z-40 overflow-hidden">
                            <div class="p-2 border-b border-ex-border reg-divider">
                                <input id="country-search" type="text" oninput="filterCountries(this.value)" placeholder="Search country..." class="reg-input w-full bg-ex-bg border border-ex-border rounded-xl px-3 py-2 text-xs text-white outline-none">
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
                        <label for="reg-referral" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Referral Code</label>
                        <input id="reg-referral" type="text" placeholder="EXOTRADE26" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-3.5 py-2.5 text-sm text-white font-medium outline-none uppercase transition">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="reg-password" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Password</label>
                        <input id="reg-password" type="password" required minlength="8" placeholder="Min 8 chars" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-3.5 py-2.5 text-sm text-white font-medium outline-none transition">
                    </div>
                    <div>
                        <label for="reg-confirm" class="block text-[11px] font-bold uppercase tracking-wider text-gray-400 reg-muted mb-1">Confirm Password</label>
                        <input id="reg-confirm" type="password" required minlength="8" placeholder="Re-enter password" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-3.5 py-2.5 text-sm text-white font-medium outline-none transition">
                    </div>
                </div>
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
                    <input id="login-password" type="password" required placeholder="Enter your password" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-4 py-3 text-sm text-white font-medium outline-none transition">
                </div>
                <button type="submit" id="btn-login" class="w-full ex-gradient-btn text-white font-bold py-3.5 rounded-2xl text-sm ex-glow active:scale-[0.98] transition">Sign In to Terminal</button>
                <p class="text-center text-xs reg-muted text-gray-400 pt-1">Don't have an account? <button type="button" onclick="switchAuthMode('register')" class="text-ex-lavender font-bold hover:underline ml-1">Create Account</button></p>
            </form>

            <form id="form-forgot" onsubmit="handleForgot(event)" class="hidden space-y-4">
                <div>
                    <h1 class="reg-title text-xl font-extrabold text-white">Reset your password</h1>
                    <p class="reg-muted text-xs text-gray-400 mt-0.5">Enter your registered email and we'll send a reset code.</p>
                </div>
                <input id="forgot-email" type="email" required placeholder="you@example.com" class="reg-input w-full bg-ex-bg border border-ex-border focus:border-ex-violet rounded-2xl px-4 py-3 text-sm text-white font-medium outline-none transition">
                <button type="submit" id="btn-forgot" class="w-full ex-gradient-btn text-white font-bold py-3.5 rounded-2xl text-sm ex-glow active:scale-[0.98] transition">Send Reset Code</button>
                <button type="button" onclick="switchAuthMode('login')" class="w-full text-center text-xs font-bold text-ex-lavender hover:underline py-1">← Back to Sign In</button>
            </form>
        </section>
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
            const el = document.getElementById('country-list');
            el.innerHTML = list.map(c => `<button type="button" onclick="selectCountry('${c.code}')" class="country-item w-full flex items-center justify-between px-3 py-2.5 text-left text-xs"><span>${codeToFlag(c.code)} ${c.name}</span><span class="text-ex-lavender font-bold">${c.cur}</span></button>`).join('');
        }
        function toggleCountryDropdown() { document.getElementById('country-dropdown').classList.toggle('hidden'); }
        function filterCountries(q) { const s = q.toLowerCase(); renderCountryList(COUNTRIES.filter(c => c.name.toLowerCase().includes(s) || c.cur.toLowerCase().includes(s))); }
        function selectCountry(code) {
            selectedCountry = COUNTRIES.find(c => c.code === code) || COUNTRIES[0];
            document.getElementById('selected-country-display').innerHTML = `<span>${codeToFlag(selectedCountry.code)}</span><span class="truncate">${selectedCountry.name}</span>`;
            document.getElementById('reg-currency').value = `${selectedCountry.cur} — ${selectedCountry.curName}`;
            document.getElementById('phone-dial').textContent = selectedCountry.dial;
            document.getElementById('country-dropdown').classList.add('hidden');
        }
        function switchAuthMode(mode) { ['register', 'login', 'forgot'].forEach(m => document.getElementById(`form-${m}`).classList.toggle('hidden', m !== mode)); }
        function toggleTheme() { const isLight = document.body.classList.toggle('light-mode'); document.getElementById('theme-icon').className = isLight ? 'fa-solid fa-moon text-sm' : 'fa-solid fa-sun text-sm'; }
        function showToast(msg, type = 'success') {
            const c = document.getElementById('toast-container'), el = document.createElement('div');
            const colors = { success: 'bg-emerald-950/95 border-emerald-500 text-emerald-300', error: 'bg-rose-950/95 border-rose-500 text-rose-300', info: 'bg-ex-card/95 border-ex-violet text-ex-lavender' };
            el.className = `toast-enter border px-4 py-3 rounded-2xl text-xs font-bold text-center shadow-2xl ${colors[type] || colors.info}`;
            el.textContent = msg;
            c.appendChild(el);
            setTimeout(() => el.remove(), 3200);
        }
        async function postAuth(action, payload) {
            const url = new URL('auth.php', window.location.href);
            url.searchParams.set('action', action);
            const res = await fetch(url.toString(), { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify(payload) });
            const text = await res.text();
            let data;
            try { data = JSON.parse(text); } catch { throw new Error(text.slice(0, 140) || `HTTP ${res.status}`); }
            return { ok: res.ok && Boolean(data.ok), data };
        }
        async function handleRegister(e) {
            e.preventDefault();
            const pw = document.getElementById('reg-password').value, cf = document.getElementById('reg-confirm').value;
            if (pw !== cf) { showToast('Passwords do not match.', 'error'); return; }
            const { ok, data } = await postAuth('register', {
                full_name: document.getElementById('reg-fullname').value.trim(),
                username: document.getElementById('reg-username').value.trim(),
                email: document.getElementById('reg-email').value.trim(),
                country: selectedCountry.name,
                currency: selectedCountry.cur,
                phone: `${document.getElementById('phone-dial').textContent.trim()}${document.getElementById('reg-phone').value.replace(/\s+/g, '')}`,
                referral_code: document.getElementById('reg-referral').value.trim().toUpperCase(),
                password: pw
            });
            if (!ok) { showToast(data.message || 'Registration failed', 'error'); return; }
            showToast(data.message, 'success');
            setTimeout(() => { window.location.href = data.redirect || 'dashboard.php'; }, 800);
        }
        async function handleLogin(e) {
            e.preventDefault();
            const { ok, data } = await postAuth('login', {
                identifier: document.getElementById('login-id').value.trim(),
                password: document.getElementById('login-password').value
            });
            if (!ok) { showToast(data.message || 'Sign in failed', 'error'); return; }
            showToast(data.message, 'success');
            setTimeout(() => { window.location.href = data.redirect || 'dashboard.php'; }, 800);
        }
        async function handleForgot(e) {
            e.preventDefault();
            const { ok, data } = await postAuth('forgot', { email: document.getElementById('forgot-email').value.trim() });
            showToast(data.message || 'Reset code sent.', ok ? 'success' : 'error');
        }
        renderCountryList(COUNTRIES);
    </script>
</body>
</html>
