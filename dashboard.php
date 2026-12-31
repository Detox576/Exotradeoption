<?php
declare(strict_types=1);

session_start();

// Default server-side session state (replace with MySQL/PDO queries when wiring to Aiven)
if (!isset($_SESSION['exbotix_state'])) {
    $_SESSION['exbotix_state'] = [
        'accountType' => 'demo',
        'balances' => [
            'demo' => 10035.40,
            'real' => 2500.00,
        ],
        'history' => [],
    ];
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Optional lightweight JSON API endpoint for server-side persistence
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true);
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], (string)$token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }

    $action = $payload['action'] ?? '';
    $state = &$_SESSION['exbotix_state'];

    switch ($action) {
        case 'sync':
            $accountType = ($payload['accountType'] ?? 'demo') === 'real' ? 'real' : 'demo';
            $state['accountType'] = $accountType;
            if (isset($payload['balances']['demo']) && is_numeric($payload['balances']['demo'])) {
                $state['balances']['demo'] = max(0, round((float)$payload['balances']['demo'], 2));
            }
            if (isset($payload['balances']['real']) && is_numeric($payload['balances']['real'])) {
                $state['balances']['real'] = max(0, round((float)$payload['balances']['real'], 2));
            }
            if (isset($payload['history']) && is_array($payload['history'])) {
                $state['history'] = array_slice($payload['history'], 0, 100);
            }
            echo json_encode(['ok' => true, 'state' => $state]);
            exit;

        case 'deposit':
            $amount = isset($payload['amount']) ? (float)$payload['amount'] : 0.0;
            if ($amount < 100) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Minimum deposit is Ksh 100']);
                exit;
            }
            $state['balances']['real'] = round($state['balances']['real'] + $amount, 2);
            echo json_encode(['ok' => true, 'balances' => $state['balances']]);
            exit;

        case 'reset_demo':
            $state['balances']['demo'] = 10035.40;
            $state['accountType'] = 'demo';
            echo json_encode(['ok' => true, 'balances' => $state['balances']]);
            exit;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action']);
            exit;
    }
}

$initialStateJson = json_encode($_SESSION['exbotix_state'], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
$csrfToken = htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="<?= $csrfToken ?>">
    <title>Exbotix Trade — Binary Options</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Lightweight Charts (Real-time charting, NO TradingView watermark) -->
    <script src="https://unpkg.com/lightweight-charts@4.2.0/dist/lightweight-charts.standalone.production.js"></script>
    <!-- Google Fonts: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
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
                            loss: '#EF4444',
                            text: '#F3F4F6',
                            muted: '#9CA3AF'
                        }
                    }
                }
            }
        }
    </script>

    <style>
        ::-webkit-scrollbar { width: 4px; height: 4px; }
        ::-webkit-scrollbar-track { background: #050507; }
        ::-webkit-scrollbar-thumb { background: #252436; border-radius: 9999px; }
        ::-webkit-scrollbar-thumb:hover { background: #7B2CBF; }

        body {
            background-color: #050507;
            color: #F3F4F6;
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            -webkit-tap-highlight-color: transparent;
        }

        .ex-glow { box-shadow: 0 0 25px rgba(123, 44, 191, 0.35); }
        .ex-glow-sm { box-shadow: 0 0 12px rgba(157, 78, 221, 0.25); }
        .ex-gradient-btn { background: linear-gradient(135deg, #6E14EF 0%, #9D4EDD 100%); }
        .ex-gradient-btn:hover { background: linear-gradient(135deg, #7B2CBF 0%, #C77DFF 100%); }

        @keyframes pulse-ring {
            0% { transform: scale(0.8); opacity: 0.9; }
            100% { transform: scale(2.4); opacity: 0; }
        }
        .pulse-dot::before {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 50%;
            background: #C77DFF;
            animation: pulse-ring 1.8s cubic-bezier(0.215, 0.61, 0.355, 1) infinite;
        }

        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .select-none { user-select: none; }

        @keyframes slideDown {
            from { transform: translate(-50%, -20px); opacity: 0; }
            to { transform: translate(-50%, 0); opacity: 1; }
        }
        .toast-enter { animation: slideDown 0.25s ease-out forwards; }

        body.light-mode { background-color: #F4F5F7 !important; color: #111827 !important; }
        body.light-mode .bg-ex-bg { background-color: #F4F5F7 !important; }
        body.light-mode .bg-ex-surface,
        body.light-mode .bg-ex-surface\/95,
        body.light-mode .bg-ex-surface\/80 { background-color: #FFFFFF !important; }
        body.light-mode .bg-ex-card,
        body.light-mode .bg-ex-card\/80,
        body.light-mode .bg-ex-card\/70 { background-color: #F8FAFC !important; }
        body.light-mode .border-ex-border,
        body.light-mode .border-ex-border\/60 { border-color: #E2E8F0 !important; }
        body.light-mode .text-white { color: #0F172A !important; }
        body.light-mode .text-ex-muted { color: #64748B !important; }
        body.light-mode .ex-gradient-btn,
        body.light-mode .ex-gradient-btn .text-white,
        body.light-mode .bg-gradient-to-b .text-white,
        body.light-mode .bg-gradient-to-b { color: #FFFFFF !important; }
        body.light-mode .receipt-card {
            background-color: #FFFFFF !important;
            border-color: #E2E8F0 !important;
            color: #0F172A !important;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08) !important;
        }
        body.light-mode .receipt-card .receipt-divider { border-color: #E2E8F0 !important; }
        body.light-mode .receipt-card .receipt-label { color: #64748B !important; }
        body.light-mode .receipt-card .receipt-value { color: #0F172A !important; }
        body.light-mode .receipt-card .receipt-progress-track { background-color: #E2E8F0 !important; }
    </style>
</head>
<body class="h-[100dvh] flex flex-col justify-between bg-ex-bg text-ex-text overflow-hidden">

    <div id="toast-container" class="fixed top-16 left-1/2 -translate-x-1/2 z-50 pointer-events-none flex flex-col gap-2 w-[90%] max-w-sm"></div>

    <!-- TOP HEADER BAR -->
    <header class="flex items-center justify-between px-3 py-2.5 bg-ex-surface/95 backdrop-blur-md border-b border-ex-border shrink-0 z-30">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-xl ex-gradient-btn flex items-center justify-center ex-glow-sm shrink-0">
                <span class="font-extrabold text-white text-lg tracking-tighter">EX</span>
            </div>

            <div class="relative">
                <button id="account-toggle" class="flex flex-col text-left leading-tight group">
                    <div class="flex items-center gap-1">
                        <span id="account-label" class="text-[11px] font-bold tracking-wider uppercase text-ex-lavender">DEMO</span>
                        <i class="fa-solid fa-caret-down text-[10px] text-ex-muted group-hover:text-white transition"></i>
                    </div>
                    <div class="flex items-baseline gap-1">
                        <span class="text-xs text-ex-muted font-medium">Ksh</span>
                        <span id="balance-display" class="text-base font-bold text-white tabular-nums tracking-tight">10,035.40</span>
                    </div>
                </button>

                <div id="account-dropdown" class="hidden absolute top-11 left-0 w-48 bg-ex-card border border-ex-border rounded-2xl p-2 shadow-2xl z-40">
                    <button onclick="switchAccount('demo')" class="w-full flex items-center justify-between p-2.5 rounded-xl hover:bg-ex-surface transition text-left">
                        <div>
                            <div class="text-xs font-bold text-ex-lavender">DEMO</div>
                            <div class="text-xs text-ex-muted tabular-nums">Ksh <span id="dropdown-demo-bal">10,035.40</span></div>
                        </div>
                        <i id="check-demo" class="fa-solid fa-circle-check text-ex-violet text-sm"></i>
                    </button>
                    <button onclick="switchAccount('real')" class="w-full flex items-center justify-between p-2.5 rounded-xl hover:bg-ex-surface transition text-left mt-1">
                        <div>
                            <div class="text-xs font-bold text-emerald-400">REAL</div>
                            <div class="text-xs text-ex-muted tabular-nums">Ksh <span id="dropdown-real-bal">2,500.00</span></div>
                        </div>
                        <i id="check-real" class="fa-solid fa-circle-check text-ex-violet text-sm hidden"></i>
                    </button>
                    <div class="border-t border-ex-border mt-2 pt-2">
                        <button onclick="refillDemo()" class="w-full text-center text-xs font-semibold text-ex-lavender hover:text-white py-1">
                            <i class="fa-solid fa-rotate-right mr-1"></i> Reset Demo Funds
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2.5">
            <button onclick="openDepositModal()" class="ex-gradient-btn text-white text-sm font-bold px-4 py-2 rounded-xl ex-glow-sm active:scale-95 transition">
                Deposit
            </button>
            <button onclick="showToast('Profile settings & verification active', 'info')" class="relative w-9 h-9 rounded-full bg-ex-card border border-ex-violet/50 flex items-center justify-center overflow-hidden hover:border-ex-lavender transition">
                <i class="fa-solid fa-robot text-ex-lavender text-sm"></i>
                <span class="absolute top-0.5 right-0.5 w-2.5 h-2.5 bg-ex-lavender rounded-full border-2 border-ex-surface"></span>
            </button>
        </div>
    </header>

    <!-- MAIN CONTENT VIEWS -->
    <main class="flex-1 relative overflow-hidden flex flex-col">
        <!-- VIEW 1: TRADING DASHBOARD -->
        <section id="view-trading" class="flex-1 flex flex-col h-full overflow-hidden">
            <div class="flex items-center justify-between px-3 py-2 bg-ex-bg border-b border-ex-border/60 shrink-0 z-20 gap-2">
                <button onclick="toggleAssetModal()" class="flex-1 max-w-[230px] flex items-center justify-between bg-ex-card hover:bg-ex-surface border border-ex-border rounded-2xl px-3 py-2 transition">
                    <div class="flex items-center gap-2">
                        <div class="flex -space-x-1.5" id="active-pair-icons"></div>
                        <span id="active-pair-name" class="text-sm font-bold text-white tracking-wide">EUR / USD</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span id="active-pair-payout" class="text-xs font-bold text-ex-lavender bg-ex-purple/20 px-1.5 py-0.5 rounded-md">91%</span>
                        <i class="fa-solid fa-chevron-right text-[10px] text-ex-muted"></i>
                    </div>
                </button>

                <div class="flex items-center gap-1.5">
                    <button id="chart-theme-btn" onclick="toggleChartTheme()" class="w-9 h-9 rounded-xl bg-ex-card border border-ex-border flex items-center justify-center text-ex-lavender hover:bg-ex-surface transition" title="Toggle Chart Light/Dark Mode">
                        <i class="fa-solid fa-sun text-sm"></i>
                    </button>
                    <select id="timeframe-select" onchange="changeTimeframe(this.value)" class="h-9 rounded-xl bg-ex-card border border-ex-border px-2 text-[11px] font-bold text-ex-lavender hover:bg-ex-surface outline-none transition cursor-pointer" title="Select Timeframe">
                        <option value="1m" selected>1m</option>
                        <option value="5m">5m</option>
                        <option value="15m">15m</option>
                        <option value="1h">1h</option>
                        <option value="1d">1D</option>
                    </select>
                    <button id="chart-type-btn" onclick="toggleChartType()" class="w-9 h-9 rounded-xl bg-ex-card border border-ex-border flex items-center justify-center text-ex-lavender hover:bg-ex-surface transition" title="Toggle Chart Type">
                        <i class="fa-solid fa-chart-column text-sm"></i>
                    </button>
                </div>
            </div>

            <div class="relative flex-1 min-h-[220px] max-h-[54dvh] w-full bg-ex-bg overflow-hidden transition-colors duration-300" id="chart-wrapper">
                <div id="chart-glow" class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_50%_40%,rgba(123,44,191,0.12),transparent_65%)] z-0 transition-opacity duration-300"></div>
                <div id="live-data-badge" class="absolute top-3 left-3 z-20 flex items-center gap-1.5 bg-ex-card/80 border border-ex-border backdrop-blur-md px-2.5 py-1 rounded-full text-[10px] font-bold text-ex-lavender">
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                    </span>
                    <span id="feed-status-text">LIVE</span>
                    <span id="live-price-readout" class="text-white tabular-nums ml-0.5"></span>
                </div>

                <div id="tv-chart-container" class="w-full h-full relative z-10"></div>
                <div id="watermark-cover" class="pointer-events-none absolute bottom-1 left-1 z-30 w-28 h-7 rounded-md bg-[#050507] transition-colors duration-300"></div>
                <div id="trade-lines-overlay" class="pointer-events-none absolute inset-0 z-20 overflow-hidden"></div>

                <div id="floating-profit" class="hidden absolute top-4 right-20 z-20 bg-emerald-500/20 border border-emerald-500/60 text-emerald-400 backdrop-blur-md px-3 py-1 rounded-xl text-xs font-bold tabular-nums shadow-lg">
                    +54.60 Ksh
                </div>

                <div class="hidden sm:flex absolute left-2 top-1/2 -translate-y-1/2 z-20 flex-col items-center gap-1 bg-ex-card/70 backdrop-blur-sm p-1 rounded-full border border-ex-border">
                    <span class="text-[9px] font-bold text-emerald-400" id="sentiment-up">62%</span>
                    <div class="w-1.5 h-24 rounded-full bg-ex-loss/80 overflow-hidden flex flex-col justify-start">
                        <div id="sentiment-bar" class="w-full bg-ex-win transition-all duration-700" style="height: 62%;"></div>
                    </div>
                    <span class="text-[9px] font-bold text-rose-400" id="sentiment-down">38%</span>
                </div>
            </div>

            <div class="bg-ex-surface/80 border-t border-ex-border/60 px-3 py-1.5 flex items-center gap-2 shrink-0 overflow-hidden">
                <div id="traders-ticker" class="flex items-center gap-2 overflow-x-auto no-scrollbar flex-1 text-xs"></div>
                <button onclick="showToast('Live global trades feed', 'info')" class="w-6 h-6 rounded-lg bg-ex-card border border-ex-border flex items-center justify-center text-ex-lavender shrink-0">
                    <i class="fa-solid fa-filter text-[10px]"></i>
                </button>
            </div>

            <div class="bg-ex-surface border-t border-ex-border px-3 pt-2 pb-2.5 shrink-0 space-y-2 z-20">
                <div class="grid grid-cols-2 gap-2">
                    <div class="flex items-center justify-between bg-ex-card border border-ex-border rounded-2xl p-1">
                        <button onclick="adjustTime(-15)" class="w-8 h-8 rounded-xl hover:bg-ex-surface text-ex-lavender font-bold text-base flex items-center justify-center active:scale-95 transition">−</button>
                        <div class="text-center leading-tight">
                            <div class="text-[9px] uppercase tracking-wider text-ex-muted font-semibold">Time</div>
                            <div id="trade-time-display" class="text-xs font-bold text-white tabular-nums">00:15</div>
                        </div>
                        <button onclick="adjustTime(15)" class="w-8 h-8 rounded-xl hover:bg-ex-surface text-ex-lavender font-bold text-base flex items-center justify-center active:scale-95 transition">+</button>
                    </div>

                    <div class="flex items-center justify-between bg-ex-card border border-ex-border rounded-2xl p-1">
                        <button onclick="adjustAmount(-20)" class="w-8 h-8 rounded-xl hover:bg-ex-surface text-ex-lavender font-bold text-base flex items-center justify-center active:scale-95 transition">−</button>
                        <div class="text-center leading-tight">
                            <div class="text-[9px] uppercase tracking-wider text-ex-muted font-semibold">Amount</div>
                            <div class="text-xs font-bold text-white tabular-nums"><span id="trade-amount-display">60</span> <span class="text-[10px] text-ex-muted font-normal">Ksh</span></div>
                        </div>
                        <button onclick="adjustAmount(20)" class="w-8 h-8 rounded-xl hover:bg-ex-surface text-ex-lavender font-bold text-base flex items-center justify-center active:scale-95 transition">+</button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-[10px] font-semibold px-1">
                    <span class="text-rose-400">Potential: <span id="payout-loss-preview">0 Ksh</span></span>
                    <div class="w-1/3 h-1 bg-ex-card rounded-full overflow-hidden flex">
                        <div class="bg-rose-500 h-full" style="width: 38%"></div>
                        <div class="bg-emerald-500 h-full" style="width: 62%"></div>
                    </div>
                    <span class="text-emerald-400">Profit: <span id="payout-win-preview" class="tabular-nums">+114.60 Ksh</span></span>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <button onclick="placeTrade('down')" class="select-none relative overflow-hidden bg-gradient-to-b from-rose-500 to-red-600 hover:from-rose-400 hover:to-red-500 active:scale-[0.98] text-white font-bold py-3 rounded-2xl shadow-lg shadow-red-900/30 transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-angles-down text-base"></i>
                        <span class="text-xs tracking-wider uppercase">Lower</span>
                    </button>
                    <button onclick="placeTrade('up')" class="select-none relative overflow-hidden bg-gradient-to-b from-emerald-400 to-emerald-600 hover:from-emerald-300 hover:to-emerald-500 active:scale-[0.98] text-white font-bold py-3 rounded-2xl shadow-lg shadow-emerald-900/30 transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-angles-up text-base"></i>
                        <span class="text-xs tracking-wider uppercase">Higher</span>
                    </button>
                </div>
            </div>
        </section>

        <!-- VIEW 2: TRADE HISTORY -->
        <section id="view-history" class="hidden flex-1 overflow-y-auto p-4 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-white">Trade History</h2>
                <span id="history-count" class="text-xs font-semibold text-ex-lavender bg-ex-purple/20 px-2.5 py-1 rounded-full">0 Trades</span>
            </div>
            <div id="history-list" class="space-y-2.5 pb-6">
                <div class="bg-ex-card border border-ex-border rounded-2xl p-6 text-center text-ex-muted text-sm">
                    <i class="fa-solid fa-clock-rotate-left text-2xl text-ex-violet mb-2 block"></i>
                    No trades completed yet. Place a trade on the chart to see results here.
                </div>
            </div>
        </section>

        <!-- VIEW 3: FINANCE / WALLET -->
        <section id="view-finance" class="hidden flex-1 overflow-y-auto p-4 space-y-4">
            <div class="rounded-3xl p-5 ex-gradient-btn ex-glow text-white relative overflow-hidden">
                <div class="text-xs uppercase tracking-wider opacity-80 font-semibold">Total Real Balance</div>
                <div class="text-3xl font-extrabold mt-1 tabular-nums">Ksh <span id="finance-real-bal">2,500.00</span></div>
                <div class="mt-4 flex gap-2">
                    <button onclick="openDepositModal()" class="flex-1 bg-white text-ex-bg font-bold py-2.5 rounded-xl text-sm active:scale-95 transition">Deposit</button>
                    <button onclick="showToast('Withdrawal requests processed within 15 mins', 'info')" class="flex-1 bg-black/30 hover:bg-black/40 text-white font-bold py-2.5 rounded-xl text-sm border border-white/20 transition">Withdraw</button>
                </div>
            </div>

            <div class="space-y-2.5">
                <h3 class="text-sm font-bold text-ex-muted uppercase tracking-wider px-1">Payment Methods</h3>
                <div class="bg-ex-card border border-ex-border rounded-2xl p-3.5 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-sm">MP</div>
                        <div>
                            <div class="text-sm font-bold text-white">M-Pesa Express</div>
                            <div class="text-xs text-ex-muted">Instant • Zero fees</div>
                        </div>
                    </div>
                    <i class="fa-solid fa-chevron-right text-ex-muted text-xs"></i>
                </div>
                <div class="bg-ex-card border border-ex-border rounded-2xl p-3.5 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-ex-purple/20 text-ex-lavender flex items-center justify-center"><i class="fa-brands fa-bitcoin text-lg"></i></div>
                        <div>
                            <div class="text-sm font-bold text-white">USDT (TRC-20) / BTC</div>
                            <div class="text-xs text-ex-muted">Exbotix Crypto Gateway</div>
                        </div>
                    </div>
                    <i class="fa-solid fa-chevron-right text-ex-muted text-xs"></i>
                </div>
            </div>
        </section>

        <!-- VIEW 4: BONUSES -->
        <section id="view-bonuses" class="hidden flex-1 overflow-y-auto p-4 space-y-4">
            <h2 class="text-lg font-bold text-white">Exclusive Bonuses</h2>
            <div class="bg-ex-card border border-ex-violet/40 rounded-3xl p-4 space-y-3 ex-glow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold bg-ex-purple/30 text-ex-lavender px-2.5 py-1 rounded-full">EXBOTIX SPECIAL</span>
                    <span class="text-xs text-emerald-400 font-bold">+100% Match</span>
                </div>
                <h3 class="text-base font-bold text-white">Double Your First Deposit</h3>
                <p class="text-xs text-ex-muted leading-relaxed">Deposit Ksh 1,000 or more today and receive an instant 100% trading bonus with zero hidden fees.</p>
                <button onclick="openDepositModal()" class="w-full ex-gradient-btn text-white font-bold py-2.5 rounded-xl text-sm">Claim Bonus</button>
            </div>
            <div class="bg-ex-card border border-ex-border rounded-3xl p-4 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold bg-ex-surface text-ex-muted px-2.5 py-1 rounded-full">PROMO CODE</span>
                    <i class="fa-solid fa-gift text-ex-lavender"></i>
                </div>
                <h3 class="text-sm font-bold text-white">Use code: EXBOTIX26</h3>
                <p class="text-xs text-ex-muted">Get 5 risk-free trades on EUR/USD and BTC/USD OTC pairs.</p>
            </div>
        </section>

        <!-- VIEW 5: TOURNAMENTS -->
        <section id="view-tournaments" class="hidden flex-1 overflow-y-auto p-4 space-y-4">
            <h2 class="text-lg font-bold text-white">Live Tournaments</h2>
            <div class="bg-ex-card border border-ex-border rounded-3xl p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-trophy text-yellow-400"></i>
                        <span class="text-sm font-bold text-white">Purple Cup Weekly</span>
                    </div>
                    <span class="text-xs font-bold text-emerald-400">LIVE</span>
                </div>
                <div class="flex items-end justify-between">
                    <div>
                        <div class="text-[10px] text-ex-muted uppercase">Prize Pool</div>
                        <div class="text-2xl font-extrabold text-ex-lavender">Ksh 500,000</div>
                    </div>
                    <button onclick="showToast('Joined Purple Cup Weekly!', 'success')" class="ex-gradient-btn text-white text-xs font-bold px-4 py-2 rounded-xl">Join Free</button>
                </div>
                <div class="text-[11px] text-ex-muted flex justify-between pt-2 border-t border-ex-border">
                    <span>Participants: 1,428</span>
                    <span>Ends in: 2d 14h</span>
                </div>
            </div>
        </section>
    </main>

    <!-- BOTTOM NAVIGATION BAR -->
    <nav class="bg-ex-surface/95 backdrop-blur-md border-t border-ex-border px-2 py-1.5 flex items-center justify-around shrink-0 z-30">
        <button onclick="switchTab('trading')" id="nav-trading" class="nav-btn flex flex-col items-center gap-1 py-1 px-3 rounded-xl text-ex-lavender transition">
            <i class="fa-solid fa-chart-line text-lg"></i>
            <span class="text-[10px] font-semibold">Trading</span>
        </button>
        <button onclick="switchTab('history')" id="nav-history" class="nav-btn flex flex-col items-center gap-1 py-1 px-3 rounded-xl text-ex-muted hover:text-white transition">
            <i class="fa-solid fa-clock-rotate-left text-lg"></i>
            <span class="text-[10px] font-semibold">History</span>
        </button>
        <button onclick="switchTab('finance')" id="nav-finance" class="nav-btn flex flex-col items-center gap-1 py-1 px-3 rounded-xl text-ex-muted hover:text-white transition">
            <i class="fa-solid fa-wallet text-lg"></i>
            <span class="text-[10px] font-semibold">Finance</span>
        </button>
        <button onclick="switchTab('bonuses')" id="nav-bonuses" class="nav-btn flex flex-col items-center gap-1 py-1 px-3 rounded-xl text-ex-muted hover:text-white transition">
            <i class="fa-solid fa-gift text-lg"></i>
            <span class="text-[10px] font-semibold">Bonuses</span>
        </button>
        <button onclick="switchTab('tournaments')" id="nav-tournaments" class="nav-btn flex flex-col items-center gap-1 py-1 px-3 rounded-xl text-ex-muted hover:text-white transition">
            <i class="fa-solid fa-trophy text-lg"></i>
            <span class="text-[10px] font-semibold">Tournaments</span>
        </button>
    </nav>

    <!-- ASSET MODAL -->
    <div id="asset-modal" class="hidden fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="bg-ex-surface border border-ex-border rounded-t-3xl sm:rounded-3xl w-full max-w-md max-h-[75vh] flex flex-col overflow-hidden shadow-2xl">
            <div class="flex items-center justify-between px-4 py-3.5 border-b border-ex-border">
                <h3 class="text-base font-bold text-white">Select Asset</h3>
                <button onclick="toggleAssetModal()" class="w-8 h-8 rounded-full bg-ex-card text-ex-muted hover:text-white flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="p-3 overflow-y-auto space-y-2" id="asset-list"></div>
        </div>
    </div>

    <!-- DEPOSIT MODAL -->
    <div id="deposit-modal" class="hidden fixed inset-0 bg-black/75 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-ex-surface border border-ex-border rounded-3xl w-full max-w-sm p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-white">Quick Deposit</h3>
                <button onclick="closeDepositModal()" class="w-8 h-8 rounded-full bg-ex-card text-ex-muted hover:text-white flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <p class="text-xs text-ex-muted">Top up your <span class="text-ex-lavender font-semibold">REAL</span> account instantly via M-Pesa or Crypto.</p>
            <div class="grid grid-cols-3 gap-2">
                <button onclick="setDepositAmt(500)" class="bg-ex-card hover:border-ex-violet border border-ex-border rounded-xl py-2 text-xs font-bold text-white">500 Ksh</button>
                <button onclick="setDepositAmt(1000)" class="bg-ex-card hover:border-ex-violet border border-ex-border rounded-xl py-2 text-xs font-bold text-white">1,000 Ksh</button>
                <button onclick="setDepositAmt(5000)" class="bg-ex-card hover:border-ex-violet border border-ex-border rounded-xl py-2 text-xs font-bold text-white">5,000 Ksh</button>
            </div>
            <div>
                <label class="text-[11px] font-semibold text-ex-muted uppercase">Amount (Ksh)</label>
                <input id="deposit-input" type="number" value="1000" min="100" class="w-full mt-1 bg-ex-bg border border-ex-border focus:border-ex-violet rounded-xl px-3.5 py-2.5 text-white font-bold outline-none">
            </div>
            <button onclick="processDeposit()" class="w-full ex-gradient-btn text-white font-bold py-3 rounded-xl text-sm shadow-lg active:scale-95 transition">
                Deposit Instantly
            </button>
        </div>
    </div>

    <!-- RECEIPT MODAL -->
    <div id="receipt-modal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div id="receipt-modal-content" class="w-full max-w-sm"></div>
    </div>

    <script>
        const PHP_CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const PHP_INITIAL_STATE = <?= $initialStateJson ?>;

        async function syncStateToServer(action = 'sync', extra = {}) {
            try {
                const payload = Object.assign({
                    action,
                    accountType: state.accountType,
                    balances: state.balances,
                    history: state.history.slice(0, 50)
                }, extra);

                const res = await fetch('?api=1', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': PHP_CSRF_TOKEN
                    },
                    body: JSON.stringify(payload)
                });
                if (!res.ok) return null;
                return await res.json();
            } catch (e) {
                return null;
            }
        }

        const pairIcons = {
            EUR: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#003399"/><circle cx="16" cy="9" r="1.2" fill="#FFCC00"/><circle cx="20.9" cy="11.1" r="1.2" fill="#FFCC00"/><circle cx="23" cy="16" r="1.2" fill="#FFCC00"/><circle cx="20.9" cy="20.9" r="1.2" fill="#FFCC00"/><circle cx="16" cy="23" r="1.2" fill="#FFCC00"/><circle cx="11.1" cy="20.9" r="1.2" fill="#FFCC00"/><circle cx="9" cy="16" r="1.2" fill="#FFCC00"/><circle cx="11.1" cy="11.1" r="1.2" fill="#FFCC00"/></svg>`,
            USD: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#FFFFFF"/><path d="M0 16h32v4H0zm0 8h32v3H0zM0 8h32v4H0z" fill="#B22234"/><path d="M0 0h16v16H0z" fill="#3C3B6E"/><circle cx="4" cy="4" r="1" fill="#fff"/><circle cx="8" cy="4" r="1" fill="#fff"/><circle cx="12" cy="4" r="1" fill="#fff"/><circle cx="6" cy="8" r="1" fill="#fff"/><circle cx="10" cy="8" r="1" fill="#fff"/><circle cx="4" cy="12" r="1" fill="#fff"/><circle cx="8" cy="12" r="1" fill="#fff"/><circle cx="12" cy="12" r="1" fill="#fff"/></svg>`,
            GBP: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#012169"/><path d="M0 0l32 32M32 0L0 32" stroke="#FFF" stroke-width="5"/><path d="M0 0l32 32M32 0L0 32" stroke="#C8102E" stroke-width="2.5"/><path d="M16 0v32M0 16h32" stroke="#FFF" stroke-width="8"/><path d="M16 0v32M0 16h32" stroke="#C8102E" stroke-width="4.5"/></svg>`,
            JPY: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#FFFFFF"/><circle cx="16" cy="16" r="7" fill="#BC002D"/></svg>`,
            BTC: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#F7931A"/><path d="M21.4 13.7c.3-2-1.2-3-3.3-3.7l.7-2.7-1.6-.4-.6 2.6c-.4-.1-.9-.2-1.3-.3l.7-2.6-1.6-.4-.7 2.7c-.3-.1-.7-.2-1-.2l-2.2-.6-.4 1.7s1.2.3 1.2.3c.7.2.8.6.8 1l-.8 3.1c.1 0 .1 0 .2.1l-.2-.1-1.1 4.4c-.1.2-.3.5-.8.4 0 0-1.2-.3-1.2-.3l-.8 1.9 2.1.5c.4.1.8.2 1.2.3l-.7 2.7 1.6.4.7-2.7c.4.1.9.2 1.3.3l-.7 2.7 1.6.4.7-2.7c2.8.5 4.9.3 5.8-2.2.7-2 0-3.2-1.5-4 1.1-.2 1.9-.9 2.1-2.3zm-3.8 5.3c-.5 2-4 .9-5.1.7l.9-3.6c1.1.3 4.7.8 4.2 2.9zm.5-5.4c-.5 1.8-3.4.9-4.3.7l.8-3.3c.9.2 4 .7 3.5 2.6z" fill="#FFF"/></svg>`,
            ETH: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#627EEA"/><path d="M16 5.5v7.8l6.6 2.9L16 5.5z" fill="#FFF" fill-opacity=".6"/><path d="M16 5.5L9.4 16.2 16 13.3V5.5z" fill="#FFF"/><path d="M16 21.3v5.2l6.6-9.1-6.6 3.9z" fill="#FFF" fill-opacity=".6"/><path d="M16 26.5v-5.2l-6.6-3.9 6.6 9.1z" fill="#FFF"/><path d="M16 20l6.6-3.8-6.6-2.9V20z" fill="#FFF" fill-opacity=".2"/><path d="M9.4 16.2L16 20v-6.7l-6.6 2.9z" fill="#FFF" fill-opacity=".6"/></svg>`,
            GOLD: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#EAB308"/><text x="16" y="20.5" font-size="11" font-weight="800" text-anchor="middle" fill="#422006" font-family="Inter, sans-serif">Au</text></svg>`,
            SOL: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#14141F"/><path d="M9.5 19.8l2-2.1h11l-2 2.1h-11zm0-5.4l2-2.1h11l-2 2.1h-11zm11-5.4l-2 2.1h-11l2-2.1h11z" fill="#9945FF"/></svg>`
        };

        const state = {
            accountType: PHP_INITIAL_STATE.accountType || 'demo',
            balances: {
                demo: Number(PHP_INITIAL_STATE.balances?.demo ?? 10035.40),
                real: Number(PHP_INITIAL_STATE.balances?.real ?? 2500.00)
            },
            tradeAmount: 60,
            tradeTime: 15,
            timeframe: '1m',
            chartType: 'candles',
            chartTheme: 'dark',
            assets: [
                { symbol: 'EUR / USD', tvSymbol: 'FX:EURUSD', payout: 91, basePrice: 1.07317, decimals: 5, icon1: 'EUR', icon2: 'USD', binanceSymbol: null },
                { symbol: 'BTC / USD', tvSymbol: 'BINANCE:BTCUSDT', payout: 88, basePrice: 94250.50, decimals: 2, icon1: 'BTC', icon2: 'USD', binanceSymbol: 'BTCUSDT' },
                { symbol: 'GBP / JPY', tvSymbol: 'FX:GBPJPY', payout: 85, basePrice: 192.410, decimals: 3, icon1: 'GBP', icon2: 'JPY', binanceSymbol: null },
                { symbol: 'ETH / USD', tvSymbol: 'BINANCE:ETHUSDT', payout: 86, basePrice: 3412.80, decimals: 2, icon1: 'ETH', icon2: 'USD', binanceSymbol: 'ETHUSDT' },
                { symbol: 'SOL / USD', tvSymbol: 'BINANCE:SOLUSDT', payout: 87, basePrice: 214.65, decimals: 2, icon1: 'SOL', icon2: 'USD', binanceSymbol: 'SOLUSDT' },
                { symbol: 'XAU / USD', tvSymbol: 'OANDA:XAUUSD', payout: 89, basePrice: 2648.20, decimals: 2, icon1: 'GOLD', icon2: 'USD', binanceSymbol: 'PAXGUSDT' }
            ],
            activeAssetIndex: 0,
            candles: [],
            currentPrice: 1.07317,
            activeTrades: [],
            history: Array.isArray(PHP_INITIAL_STATE.history) ? PHP_INITIAL_STATE.history : []
        };

        function getActiveAsset() { return state.assets[state.activeAssetIndex]; }
        function formatMoney(num) { return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

        function updateBalanceUI() {
            const bal = state.balances[state.accountType];
            document.getElementById('balance-display').textContent = formatMoney(bal);
            document.getElementById('dropdown-demo-bal').textContent = formatMoney(state.balances.demo);
            document.getElementById('dropdown-real-bal').textContent = formatMoney(state.balances.real);
            document.getElementById('finance-real-bal').textContent = formatMoney(state.balances.real);

            const label = document.getElementById('account-label');
            if (state.accountType === 'demo') {
                label.textContent = 'DEMO';
                label.className = 'text-[11px] font-bold tracking-wider uppercase text-ex-lavender';
                document.getElementById('check-demo').classList.remove('hidden');
                document.getElementById('check-real').classList.add('hidden');
            } else {
                label.textContent = 'REAL';
                label.className = 'text-[11px] font-bold tracking-wider uppercase text-emerald-400';
                document.getElementById('check-demo').classList.add('hidden');
                document.getElementById('check-real').classList.remove('hidden');
            }
        }

        function updatePayoutPreview() {
            const payoutPct = getActiveAsset().payout / 100;
            const winTotal = state.tradeAmount + (state.tradeAmount * payoutPct);
            document.getElementById('payout-win-preview').textContent = `+${winTotal.toFixed(2)} Ksh`;
        }

        document.getElementById('account-toggle').addEventListener('click', (e) => {
            e.stopPropagation();
            document.getElementById('account-dropdown').classList.toggle('hidden');
        });
        document.addEventListener('click', () => document.getElementById('account-dropdown').classList.add('hidden'));

        function switchAccount(type) {
            state.accountType = type;
            updateBalanceUI();
            document.getElementById('account-dropdown').classList.add('hidden');
            syncStateToServer('sync');
            showToast(`Switched to ${type.toUpperCase()} account`, 'info');
        }

        function refillDemo() {
            state.balances.demo = 10035.40;
            updateBalanceUI();
            document.getElementById('account-dropdown').classList.add('hidden');
            syncStateToServer('reset_demo');
            showToast('Demo balance reset to Ksh 10,035.40', 'success');
        }

        function adjustTime(delta) {
            state.tradeTime = Math.max(15, Math.min(300, state.tradeTime + delta));
            const mins = String(Math.floor(state.tradeTime / 60)).padStart(2, '0');
            const secs = String(state.tradeTime % 60).padStart(2, '0');
            document.getElementById('trade-time-display').textContent = `${mins}:${secs}`;
        }

        function adjustAmount(delta) {
            state.tradeAmount = Math.max(20, Math.min(50000, state.tradeAmount + delta));
            document.getElementById('trade-amount-display').textContent = state.tradeAmount;
            updatePayoutPreview();
        }

        function switchTab(tab) {
            ['trading', 'history', 'finance', 'bonuses', 'tournaments'].forEach(t => {
                document.getElementById(`view-${t}`).classList.toggle('hidden', t !== tab);
                const btn = document.getElementById(`nav-${t}`);
                btn.classList.toggle('text-ex-lavender', t === tab);
                btn.classList.toggle('text-ex-muted', t !== tab);
            });
            if (tab === 'trading') resizeCanvas();
        }

        function showToast(message, type = 'info') {
            const container = document.getElementById('toast-container');
            const el = document.createElement('div');
            const colors = {
                success: 'bg-emerald-950/90 border-emerald-500/70 text-emerald-300',
                loss: 'bg-rose-950/90 border-rose-500/70 text-rose-300',
                info: 'bg-ex-card/95 border-ex-violet/70 text-ex-lavender'
            };
            el.className = `toast-enter border backdrop-blur-md px-4 py-2.5 rounded-2xl text-xs font-bold text-center shadow-2xl ${colors[type] || colors.info}`;
            el.textContent = message;
            container.appendChild(el);
            setTimeout(() => {
                el.style.opacity = '0';
                el.style.transition = 'opacity 0.3s ease';
                setTimeout(() => el.remove(), 300);
            }, 2600);
        }

        function renderAssetList() {
            const list = document.getElementById('asset-list');
            list.innerHTML = state.assets.map((a, idx) => `
                <button onclick="selectAsset(${idx})" class="w-full flex items-center justify-between p-3 rounded-2xl ${idx === state.activeAssetIndex ? 'bg-ex-purple/20 border-ex-violet' : 'bg-ex-card border-ex-border'} border hover:border-ex-lavender transition">
                    <div class="flex items-center gap-3">
                        <div class="flex -space-x-2">${pairIcons[a.icon1]}${pairIcons[a.icon2]}</div>
                        <span class="text-sm font-bold text-white">${a.symbol}</span>
                    </div>
                    <span class="text-xs font-bold text-ex-lavender bg-ex-bg px-2 py-1 rounded-lg">${a.payout}%</span>
                </button>
            `).join('');
        }

        function toggleAssetModal() { renderAssetList(); document.getElementById('asset-modal').classList.toggle('hidden'); }

        function updateActiveAssetIcons() {
            const asset = getActiveAsset();
            document.getElementById('active-pair-icons').innerHTML = `${pairIcons[asset.icon1] || ''}${pairIcons[asset.icon2] || ''}`;
            document.getElementById('active-pair-name').textContent = asset.symbol;
            document.getElementById('active-pair-payout').textContent = `${asset.payout}%`;
        }

        function selectAsset(idx) {
            state.activeAssetIndex = idx;
            updateActiveAssetIcons();
            updatePayoutPreview();
            toggleAssetModal();
            initChartData();
            showToast(`Selected ${getActiveAsset().symbol}`, 'info');
        }

        function getTimeframeSeconds(tf = state.timeframe) {
            return { '1m': 60, '5m': 300, '15m': 900, '1h': 3600, '1d': 86400 }[tf] || 60;
        }

        function changeTimeframe(tf) {
            state.timeframe = tf;
            if (lwChart) {
                lwChart.applyOptions({ timeScale: { timeVisible: tf !== '1d', secondsVisible: false } });
            }
            initChartData();
            showToast(`Timeframe switched to ${tf.toUpperCase()}`, 'info');
        }

        function toggleChartType() {
            state.chartType = state.chartType === 'candles' ? 'line' : 'candles';
            document.getElementById('chart-type-btn').innerHTML = state.chartType === 'candles'
                ? '<i class="fa-solid fa-chart-column text-sm"></i>'
                : '<i class="fa-solid fa-chart-area text-sm"></i>';
            rebuildSeries();
        }

        function toggleChartTheme() {
            state.chartTheme = state.chartTheme === 'dark' ? 'light' : 'dark';
            const isLight = state.chartTheme === 'light';
            const btn = document.getElementById('chart-theme-btn');
            const wrapper = document.getElementById('chart-wrapper');
            const glow = document.getElementById('chart-glow');
            const badge = document.getElementById('live-data-badge');
            const wmCover = document.getElementById('watermark-cover');

            document.body.classList.toggle('light-mode', isLight);
            btn.innerHTML = isLight ? '<i class="fa-solid fa-moon text-sm text-ex-purple"></i>' : '<i class="fa-solid fa-sun text-sm"></i>';
            wrapper.classList.toggle('bg-ex-bg', !isLight);
            wrapper.classList.toggle('bg-white', isLight);
            glow.classList.toggle('opacity-0', isLight);
            badge.className = isLight
                ? 'absolute top-3 left-3 z-20 flex items-center gap-1.5 bg-gray-100/90 border border-gray-300 backdrop-blur-md px-2.5 py-1 rounded-full text-[10px] font-bold text-gray-800'
                : 'absolute top-3 left-3 z-20 flex items-center gap-1.5 bg-ex-card/80 border border-ex-border backdrop-blur-md px-2.5 py-1 rounded-full text-[10px] font-bold text-ex-lavender';
            if (wmCover) {
                wmCover.className = isLight
                    ? 'pointer-events-none absolute bottom-1 left-1 z-30 w-28 h-7 rounded-md bg-white transition-colors duration-300'
                    : 'pointer-events-none absolute bottom-1 left-1 z-30 w-28 h-7 rounded-md bg-[#050507] transition-colors duration-300';
            }
            createTVChart();
            showToast(`Dashboard switched to ${state.chartTheme.toUpperCase()} mode`, 'info');
        }

        function openDepositModal() { document.getElementById('deposit-modal').classList.remove('hidden'); }
        function closeDepositModal() { document.getElementById('deposit-modal').classList.add('hidden'); }
        function setDepositAmt(val) { document.getElementById('deposit-input').value = val; }

        async function processDeposit() {
            const amt = parseFloat(document.getElementById('deposit-input').value);
            if (!amt || amt < 100) {
                showToast('Minimum deposit is Ksh 100', 'loss');
                return;
            }
            state.balances.real += amt;
            updateBalanceUI();
            closeDepositModal();
            await syncStateToServer('deposit', { amount: amt });
            showToast(`Successfully deposited Ksh ${formatMoney(amt)}!`, 'success');
        }

        const chartContainer = document.getElementById('tv-chart-container');
        let lwChart = null, mainSeries = null, liveWS = null, aggTradeWS = null, spotPollTimer = null;
        let usingRealFeed = false, lastCandle = null;

        function updateLivePriceReadout(price) {
            const el = document.getElementById('live-price-readout');
            const asset = getActiveAsset();
            if (!el || typeof price !== 'number' || Number.isNaN(price)) return;
            el.textContent = price.toLocaleString('en-US', { minimumFractionDigits: asset.decimals, maximumFractionDigits: asset.decimals });
        }

        function resizeCanvas() {
            if (lwChart && chartContainer) {
                lwChart.applyOptions({ width: chartContainer.clientWidth, height: chartContainer.clientHeight });
            }
        }
        window.addEventListener('resize', resizeCanvas);

        function createTVChart() {
            if (!chartContainer || typeof LightweightCharts === 'undefined') {
                setTimeout(createTVChart, 200);
                return;
            }
            if (lwChart) { lwChart.remove(); lwChart = null; mainSeries = null; }
            chartContainer.innerHTML = '';
            const isLight = state.chartTheme === 'light';
            lwChart = LightweightCharts.createChart(chartContainer, {
                width: chartContainer.clientWidth,
                height: chartContainer.clientHeight,
                layout: { background: { type: 'solid', color: isLight ? '#FFFFFF' : '#050507' }, textColor: isLight ? '#374151' : '#9CA3AF', attributionLogo: false },
                grid: {
                    vertLines: { color: isLight ? 'rgba(0,0,0,0.06)' : 'rgba(157,78,221,0.08)' },
                    horzLines: { color: isLight ? 'rgba(0,0,0,0.06)' : 'rgba(157,78,221,0.08)' }
                },
                crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
                rightPriceScale: { borderColor: isLight ? 'rgba(0,0,0,0.12)' : 'rgba(37,36,54,0.8)', autoScale: true },
                timeScale: { borderColor: isLight ? 'rgba(0,0,0,0.12)' : 'rgba(37,36,54,0.8)', timeVisible: true, secondsVisible: false }
            });
            rebuildSeries();
        }

        function rebuildSeries() {
            if (!lwChart) return;
            if (mainSeries) { lwChart.removeSeries(mainSeries); mainSeries = null; }
            const asset = getActiveAsset();
            if (state.chartType === 'candles') {
                mainSeries = lwChart.addCandlestickSeries({
                    upColor: '#10B981', downColor: '#EF4444', borderVisible: false, wickUpColor: '#10B981', wickDownColor: '#EF4444',
                    priceFormat: { type: 'price', precision: asset.decimals, minMove: Math.pow(10, -asset.decimals) }
                });
                if (state.candles.length > 0) mainSeries.setData(state.candles);
            } else {
                mainSeries = lwChart.addAreaSeries({
                    topColor: 'rgba(157, 78, 221, 0.4)', bottomColor: 'rgba(157, 78, 221, 0.02)', lineColor: '#C77DFF', lineWidth: 2,
                    priceFormat: { type: 'price', precision: asset.decimals, minMove: Math.pow(10, -asset.decimals) }
                });
                if (state.candles.length > 0) mainSeries.setData(state.candles.map(c => ({ time: c.time, value: c.close })));
            }
            const visibleBars = Math.min(state.candles.length, 90);
            if (visibleBars > 0) lwChart.timeScale().setVisibleLogicalRange({ from: state.candles.length - visibleBars, to: state.candles.length + 4 });
            updateLivePriceReadout(state.currentPrice);
        }

        function disconnectLiveFeed() {
            [liveWS, aggTradeWS].forEach(ws => {
                if (ws) { ws.onopen = ws.onmessage = ws.onerror = ws.onclose = null; try { ws.close(); } catch (e) {} }
            });
            liveWS = aggTradeWS = null;
            if (spotPollTimer) { clearInterval(spotPollTimer); spotPollTimer = null; }
            usingRealFeed = false;
        }

        function applyTickPrice(price, tickTimeSec = null) {
            if (typeof price !== 'number' || Number.isNaN(price) || price <= 0) return;
            state.currentPrice = price;
            updateLivePriceReadout(price);
            const tfSec = getTimeframeSeconds(state.timeframe);
            const bucket = tickTimeSec ? Math.floor(tickTimeSec / tfSec) * tfSec : Math.floor(Date.now() / (tfSec * 1000)) * tfSec;
            if (!lastCandle || bucket > lastCandle.time) {
                lastCandle = { time: bucket, open: price, high: price, low: price, close: price };
                state.candles.push({ ...lastCandle });
                if (state.candles.length > 500) state.candles.shift();
            } else {
                lastCandle.close = price;
                lastCandle.high = Math.max(lastCandle.high, price);
                lastCandle.low = Math.min(lastCandle.low, price);
                state.candles[state.candles.length - 1] = { ...lastCandle };
            }
            if (mainSeries) {
                state.chartType === 'candles' ? mainSeries.update(lastCandle) : mainSeries.update({ time: lastCandle.time, value: lastCandle.close });
            }
            updateActiveTrades();
        }

        function generateFallbackCandles(basePrice, decimals, tfSec, count = 240) {
            const nowSec = Math.floor(Date.now() / 1000);
            const bucketNow = Math.floor(nowSec / tfSec) * tfSec;
            const volatility = basePrice * (tfSec >= 3600 ? 0.0025 : 0.00055);
            const candles = [];
            let price = basePrice * (1 - (Math.random() - 0.5) * 0.004);
            for (let i = count - 1; i >= 0; i--) {
                const time = bucketNow - i * tfSec;
                const open = price;
                const close = Math.max(Math.pow(10, -decimals), open + (Math.random() - 0.495) * volatility);
                const high = Math.max(open, close) + Math.random() * volatility * 0.6;
                const low = Math.min(open, close) - Math.random() * volatility * 0.6;
                candles.push({ time, open: Number(open.toFixed(decimals)), high: Number(high.toFixed(decimals)), low: Number(low.toFixed(decimals)), close: Number(close.toFixed(decimals)) });
                price = close;
            }
            candles[candles.length - 1].close = Number(basePrice.toFixed(decimals));
            return candles;
        }

        async function fetchCryptoSpotFallback(asset) {
            const idMap = { BTCUSDT: 'bitcoin', ETHUSDT: 'ethereum', SOLUSDT: 'solana', PAXGUSDT: 'pax-gold' };
            const cgId = idMap[asset.binanceSymbol];
            if (!cgId) return null;
            try {
                const res = await fetch(`https://api.coingecko.com/api/v3/simple/price?ids=${cgId}&vs_currencies=usd`);
                const data = res.ok ? await res.json() : null;
                return typeof data?.[cgId]?.usd === 'number' ? data[cgId].usd : null;
            } catch (e) { return null; }
        }

        async function initChartData() {
            disconnectLiveFeed();
            createTVChart();
            const asset = getActiveAsset();
            const tfSec = getTimeframeSeconds(state.timeframe);
            const statusEl = document.getElementById('feed-status-text');
            if (statusEl) statusEl.textContent = `SYNC • ${state.timeframe.toUpperCase()}`;

            if (asset.binanceSymbol) {
                const endpoints = [
                    `https://api.binance.com/api/v3/klines?symbol=${asset.binanceSymbol}&interval=${state.timeframe}&limit=400`,
                    `https://data-api.binance.vision/api/v3/klines?symbol=${asset.binanceSymbol}&interval=${state.timeframe}&limit=400`
                ];
                let loaded = false;
                for (const url of endpoints) {
                    try {
                        const res = await fetch(url);
                        if (!res.ok) continue;
                        const raw = await res.json();
                        if (!Array.isArray(raw) || !raw.length) continue;
                        state.candles = raw.map(k => ({ time: Math.floor(k[0] / 1000), open: parseFloat(k[1]), high: parseFloat(k[2]), low: parseFloat(k[3]), close: parseFloat(k[4]) }));
                        lastCandle = { ...state.candles[state.candles.length - 1] };
                        state.currentPrice = asset.basePrice = lastCandle.close;
                        rebuildSeries();
                        loaded = true;
                        break;
                    } catch (e) {}
                }
                if (!loaded) {
                    const spot = await fetchCryptoSpotFallback(asset);
                    if (spot) asset.basePrice = spot;
                    state.candles = generateFallbackCandles(asset.basePrice, asset.decimals, tfSec, 240);
                    lastCandle = { ...state.candles[state.candles.length - 1] };
                    state.currentPrice = lastCandle.close;
                    rebuildSeries();
                }
                usingRealFeed = true;
                if (statusEl) statusEl.textContent = `LIVE • ${state.timeframe.toUpperCase()}`;

                const base = asset.binanceSymbol.toLowerCase();
                liveWS = new WebSocket(`wss://stream.binance.com:9443/ws/${base}@kline_${state.timeframe}`);
                liveWS.onmessage = (ev) => {
                    try {
                        const k = JSON.parse(ev.data).k;
                        if (!k) return;
                        const candle = { time: Math.floor(k.t / 1000), open: parseFloat(k.o), high: parseFloat(k.h), low: parseFloat(k.l), close: parseFloat(k.c) };
                        lastCandle = candle;
                        state.currentPrice = candle.close;
                        updateLivePriceReadout(state.currentPrice);
                        if (mainSeries) state.chartType === 'candles' ? mainSeries.update(candle) : mainSeries.update({ time: candle.time, value: candle.close });
                        updateActiveTrades();
                    } catch (e) {}
                };
                aggTradeWS = new WebSocket(`wss://stream.binance.com:9443/ws/${base}@aggTrade`);
                aggTradeWS.onmessage = (ev) => {
                    try {
                        const msg = JSON.parse(ev.data);
                        const price = parseFloat(msg.p);
                        if (!Number.isNaN(price)) applyTickPrice(price, msg.T ? Math.floor(msg.T / 1000) : null);
                    } catch (e) {}
                };
                spotPollTimer = setInterval(async () => { const s = await fetchCryptoSpotFallback(asset); if (s) applyTickPrice(s); }, 10000);
                return;
            }

            if (asset.symbol === 'EUR / USD' || asset.symbol === 'GBP / JPY') {
                try {
                    const pairQuery = asset.symbol === 'EUR / USD' ? 'from=EUR&to=USD' : 'from=GBP&to=JPY';
                    const res = await fetch(`https://api.frankfurter.app/latest?${pairQuery}`);
                    if (res.ok) {
                        const data = await res.json();
                        const rate = asset.symbol === 'EUR / USD' ? data.rates?.USD : data.rates?.JPY;
                        if (rate) asset.basePrice = Number(rate);
                    }
                } catch (e) {}
            }
            state.candles = generateFallbackCandles(asset.basePrice, asset.decimals, tfSec, 240);
            lastCandle = { ...state.candles[state.candles.length - 1] };
            state.currentPrice = lastCandle.close;
            rebuildSeries();
            if (statusEl) statusEl.textContent = `LIVE • ${state.timeframe.toUpperCase()}`;
        }

        setInterval(() => {
            if (usingRealFeed) return;
            const asset = getActiveAsset();
            applyTickPrice(state.currentPrice + (Math.random() - 0.5) * asset.basePrice * 0.00025);
        }, 500);

        function generateTradeId() {
            const seg = (len) => Math.random().toString(16).substring(2, 2 + len).padEnd(len, '0');
            return `${seg(8)}-${seg(4)}-${seg(4)}-${seg(4)}-${seg(12)}`;
        }

        function formatTimestamp(date) {
            const pad = (n) => String(n).padStart(2, '0');
            return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}, ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
        }

        function buildReceiptCardHTML(t, isOpen, isModal = false) {
            const currentOrClose = isOpen ? state.currentPrice : t.closePrice;
            const isWinning = t.direction === 'up' ? currentOrClose > t.entryPrice : currentOrClose < t.entryPrice;
            const commonPL = isWinning ? t.amount + (t.amount * (t.payout / 100)) : 0;
            const arrowIcon = t.direction === 'up' ? `<span class="text-emerald-400 font-bold">↗</span>` : `<span class="text-rose-400 font-bold">↘</span>`;
            const statusBadge = isOpen
                ? `<span class="text-[10px] font-bold bg-ex-purple/30 text-ex-lavender px-2 py-0.5 rounded-full tabular-nums">OPEN • ${t.timeRemaining}s</span>`
                : `<span class="text-[10px] font-bold ${isWinning ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'} px-2 py-0.5 rounded-full">${isWinning ? 'WON' : 'CLOSED'}</span>`;

            return `
                <div class="receipt-card bg-[#181924] border border-white/10 rounded-2xl p-4 shadow-2xl text-white font-sans space-y-3 transition-colors duration-300">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="flex -space-x-2">${pairIcons[t.icon1] || ''}${pairIcons[t.icon2] || ''}</div>
                            <span class="receipt-value text-sm font-bold tracking-wide text-white">${t.symbol}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            ${statusBadge}
                            ${isModal ? `<button onclick="closeReceiptModal()" class="w-6 h-6 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-xs"><i class="fa-solid fa-xmark"></i></button>` : ''}
                        </div>
                    </div>
                    <div class="receipt-divider space-y-1.5 text-xs pt-1 border-t border-white/10">
                        <div class="flex items-center justify-between"><span class="receipt-label text-gray-400">Opened (UTC+03:00)</span><span class="receipt-value text-gray-100 font-medium tabular-nums">${t.openedAt}</span></div>
                        <div class="flex items-center justify-between"><span class="receipt-label text-gray-400">Executed (UTC+03:00)</span><span class="receipt-value text-gray-100 font-medium tabular-nums">${t.executedAt}</span></div>
                        <div class="flex items-center justify-between"><span class="receipt-label text-gray-400">Investments</span><span class="receipt-value text-gray-100 font-semibold tabular-nums">+Ksh ${Number(t.amount).toFixed(2)}</span></div>
                        <div class="flex items-center justify-between"><span class="receipt-label text-gray-400">Common P/L</span><span class="font-bold tabular-nums ${isWinning ? 'text-emerald-400' : 'text-rose-400'}">${isWinning ? `+Ksh ${commonPL.toFixed(2)}` : 'Ksh 0.00'}</span></div>
                    </div>
                    <div class="receipt-divider space-y-1.5 text-xs pt-2 border-t border-white/10">
                        <div class="flex items-start justify-between gap-4"><span class="receipt-label text-gray-400 shrink-0">ID</span><span class="receipt-value text-gray-200 font-mono text-[11px] text-right break-all leading-tight">${t.id}</span></div>
                        <div class="flex items-center justify-between"><span class="receipt-label text-gray-400">Opening price</span><span class="receipt-value text-gray-100 font-semibold tabular-nums flex items-center gap-1">${arrowIcon} ${Number(t.entryPrice).toFixed(t.decimals)}</span></div>
                        <div class="flex items-center justify-between"><span class="receipt-label text-gray-400">${isOpen ? 'Current price' : 'Closing price'}</span><span class="receipt-value text-gray-100 font-semibold tabular-nums">${Number(currentOrClose).toFixed(t.decimals)}</span></div>
                    </div>
                    ${isOpen ? `<div class="receipt-progress-track w-full h-1.5 bg-white/10 rounded-full overflow-hidden"><div class="h-full bg-ex-lavender transition-all duration-1000" style="width: ${Math.max(0, (t.timeRemaining / t.duration) * 100)}%;"></div></div>` : ''}
                </div>
            `;
        }

        let currentModalTradeId = null;
        function openReceiptModal(id) { currentModalTradeId = id; document.getElementById('receipt-modal').classList.remove('hidden'); updateReceiptModal(); }
        function closeReceiptModal() { currentModalTradeId = null; document.getElementById('receipt-modal').classList.add('hidden'); }
        function updateReceiptModal() {
            if (!currentModalTradeId) return;
            const content = document.getElementById('receipt-modal-content');
            const openTrade = state.activeTrades.find(t => t.id === currentModalTradeId);
            if (openTrade) { content.innerHTML = buildReceiptCardHTML(openTrade, true, true); return; }
            const closedTrade = state.history.find(h => h.id === currentModalTradeId);
            if (closedTrade) content.innerHTML = buildReceiptCardHTML(closedTrade, false, true);
        }

        function placeTrade(direction) {
            if (state.balances[state.accountType] < state.tradeAmount) {
                showToast('Insufficient balance for this trade', 'loss');
                return;
            }
            const asset = getActiveAsset();
            state.balances[state.accountType] -= state.tradeAmount;
            updateBalanceUI();
            const now = new Date();
            const trade = {
                id: generateTradeId(),
                symbol: asset.symbol,
                icon1: asset.icon1,
                icon2: asset.icon2,
                decimals: asset.decimals,
                direction,
                amount: state.tradeAmount,
                payout: asset.payout,
                entryPrice: state.currentPrice,
                closePrice: state.currentPrice,
                duration: state.tradeTime,
                timeRemaining: state.tradeTime,
                openedAt: formatTimestamp(now),
                executedAt: formatTimestamp(new Date(now.getTime() + state.tradeTime * 1000))
            };
            state.activeTrades.push(trade);
            updateActiveTrades();
            renderHistory();
            syncStateToServer('sync');
            showToast(`${direction === 'up' ? 'HIGHER' : 'LOWER'} trade placed: Ksh ${trade.amount}`, 'info');
        }

        function updateActiveTrades() {
            const floatEl = document.getElementById('floating-profit');
            const overlayEl = document.getElementById('trade-lines-overlay');
            if (overlayEl) {
                if (!state.activeTrades.length) {
                    overlayEl.innerHTML = '';
                } else {
                    const asset = getActiveAsset();
                    overlayEl.innerHTML = state.activeTrades.map((t, idx) => {
                        const isWinning = t.direction === 'up' ? state.currentPrice > t.entryPrice : state.currentPrice < t.entryPrice;
                        const topPct = Math.min(72, Math.max(28, 50 + (idx * 10) - ((state.activeTrades.length - 1) * 5)));
                        return `
                            <div class="absolute left-0 right-0 flex items-center" style="top: ${topPct}%; transform: translateY(-50%);">
                                <div class="w-full border-t-2 border-dashed" style="border-color: ${isWinning ? '#10B981' : '#EF4444'};"></div>
                                <div class="absolute left-3 ${isWinning ? 'bg-emerald-500/90' : 'bg-rose-500/90'} text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full shadow-lg flex items-center gap-1.5 tabular-nums whitespace-nowrap">
                                    <span>${t.direction === 'up' ? '▲ UP' : '▼ DOWN'}</span>
                                    <span>${t.entryPrice.toFixed(asset.decimals)}</span>
                                    <span class="bg-black/25 px-1.5 rounded">${t.timeRemaining}s</span>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }
            if (!floatEl) return;
            if (!state.activeTrades.length) { floatEl.classList.add('hidden'); return; }
            let projected = 0;
            state.activeTrades.forEach(t => {
                if (t.direction === 'up' ? state.currentPrice > t.entryPrice : state.currentPrice < t.entryPrice) {
                    projected += t.amount * (t.payout / 100);
                }
            });
            floatEl.classList.remove('hidden');
            floatEl.textContent = `${projected >= 0 ? '+' : ''}${projected.toFixed(2)} Ksh (${state.activeTrades[0].timeRemaining}s)`;
        }

        function renderHistory() {
            const countEl = document.getElementById('history-count');
            const listEl = document.getElementById('history-list');
            const total = state.activeTrades.length + state.history.length;
            if (countEl) countEl.textContent = `${total} Trade${total === 1 ? '' : 's'}`;
            if (!listEl) return;
            if (!total) {
                listEl.innerHTML = `<div class="bg-ex-card border border-ex-border rounded-2xl p-6 text-center text-ex-muted text-sm"><i class="fa-solid fa-clock-rotate-left text-2xl text-ex-violet mb-2 block"></i>No trades completed yet. Place a trade on the chart to see results here.</div>`;
                return;
            }
            const openHtml = state.activeTrades.length ? `<div class="space-y-2.5"><div class="flex items-center justify-between px-1"><span class="text-xs font-bold uppercase tracking-wider text-ex-lavender">Open Positions (${state.activeTrades.length})</span><span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span></div>${state.activeTrades.slice().reverse().map(t => buildReceiptCardHTML(t, true, false)).join('')}</div>` : '';
            const closedHtml = state.history.length ? `<div class="space-y-2.5 ${state.activeTrades.length ? 'pt-3 border-t border-ex-border/60' : ''}"><div class="px-1"><span class="text-xs font-bold uppercase tracking-wider text-ex-muted">Closed Trades (${state.history.length})</span></div>${state.history.map(h => buildReceiptCardHTML(h, false, false)).join('')}</div>` : '';
            listEl.innerHTML = openHtml + closedHtml;
        }

        function populateTicker() {
            const ticker = document.getElementById('traders-ticker');
            if (!ticker) return;
            const sample = [
                { name: 'Agilan R.', amt: '+$1,128', icon: 'USD' },
                { name: 'Dharma V.', amt: '+$442', icon: 'BTC' },
                { name: 'Dhaval S.', amt: '+$478', icon: 'GBP' },
                { name: 'Kamau M.', amt: '+$690', icon: 'ETH' },
                { name: 'Wanjiku K.', amt: '+$315', icon: 'SOL' }
            ];
            ticker.innerHTML = sample.map(item => `<div class="flex items-center gap-1.5 bg-ex-card border border-ex-border rounded-xl px-2.5 py-1 shrink-0">${pairIcons[item.icon] || ''}<span class="font-bold text-emerald-400 tabular-nums">${item.amt}</span><span class="text-ex-muted font-medium">${item.name}</span></div>`).join('');
        }

        setInterval(() => {
            let settled = false;
            for (let i = state.activeTrades.length - 1; i >= 0; i--) {
                const t = state.activeTrades[i];
                t.timeRemaining -= 1;
                if (t.timeRemaining <= 0) {
                    settled = true;
                    const won = t.direction === 'up' ? state.currentPrice > t.entryPrice : state.currentPrice < t.entryPrice;
                    const profit = won ? t.amount * (t.payout / 100) : 0;
                    if (won) {
                        state.balances[state.accountType] += (t.amount + profit);
                        updateBalanceUI();
                        showToast(`WIN! +Ksh ${(t.amount + profit).toFixed(2)} on ${t.symbol}`, 'success');
                    } else {
                        showToast(`CLOSED: -Ksh ${t.amount.toFixed(2)} on ${t.symbol}`, 'loss');
                    }
                    state.history.unshift({
                        id: t.id, symbol: t.symbol, icon1: t.icon1, icon2: t.icon2, decimals: t.decimals,
                        direction: t.direction, amount: t.amount, payout: t.payout, entryPrice: t.entryPrice,
                        closePrice: state.currentPrice, openedAt: t.openedAt, executedAt: t.executedAt,
                        won, result: profit + t.amount
                    });
                    state.activeTrades.splice(i, 1);
                }
            }
            if (settled) syncStateToServer('sync');
            updateActiveTrades();
            renderHistory();
            updateReceiptModal();
        }, 1000);

        window.onload = () => {
            updateActiveAssetIcons();
            initChartData();
            populateTicker();
            updateBalanceUI();
            renderHistory();
            updatePayoutPreview();
            resizeCanvas();
        };
    </script>
</body>
</html>
