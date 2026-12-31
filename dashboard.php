<?php
session_start();

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    header('Location: auth.php');
    exit;
}

if (empty($_SESSION['user_id'])) {
    header('Location: auth.php');
    exit;
}

$sessionUser = [
    'id'        => (int) $_SESSION['user_id'],
    'full_name' => (string) ($_SESSION['full_name'] ?? 'Trader'),
    'username'  => (string) ($_SESSION['username'] ?? 'trader'),
    'currency'  => (string) ($_SESSION['currency'] ?? 'KES'),
];

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Exotradeoption — Trading Dashboard</title>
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
                        <span class="text-xs text-ex-muted font-medium currency-code"><?php echo e($sessionUser['currency']); ?></span>
                        <span id="balance-display" class="text-base font-bold text-white tabular-nums tracking-tight">10,035.40</span>
                    </div>
                </button>

                <div id="account-dropdown" class="hidden absolute top-11 left-0 w-52 bg-ex-card border border-ex-border rounded-2xl p-2 shadow-2xl z-40">
                    <button onclick="switchAccount('demo')" class="w-full flex items-center justify-between p-2.5 rounded-xl hover:bg-ex-surface transition text-left">
                        <div>
                            <div class="text-xs font-bold text-ex-lavender">DEMO</div>
                            <div class="text-xs text-ex-muted tabular-nums"><span class="currency-code"><?php echo e($sessionUser['currency']); ?></span> <span id="dropdown-demo-bal">10,035.40</span></div>
                        </div>
                        <i id="check-demo" class="fa-solid fa-circle-check text-ex-violet text-sm"></i>
                    </button>
                    <button onclick="switchAccount('real')" class="w-full flex items-center justify-between p-2.5 rounded-xl hover:bg-ex-surface transition text-left mt-1">
                        <div>
                            <div class="text-xs font-bold text-emerald-400">REAL</div>
                            <div class="text-xs text-ex-muted tabular-nums"><span class="currency-code"><?php echo e($sessionUser['currency']); ?></span> <span id="dropdown-real-bal">2,500.00</span></div>
                        </div>
                        <i id="check-real" class="fa-solid fa-circle-check text-ex-violet text-sm hidden"></i>
                    </button>
                    <div class="border-t border-ex-border mt-2 pt-2 space-y-1">
                        <button onclick="refillDemo()" class="w-full text-center text-xs font-semibold text-ex-lavender hover:text-white py-1">
                            <i class="fa-solid fa-rotate-right mr-1"></i> Reset Demo Funds
                        </button>
                        <a href="dashboard.php?logout=1" class="block w-full text-center text-xs font-semibold text-rose-400 hover:text-rose-300 py-1">
                            <i class="fa-solid fa-right-from-bracket mr-1"></i> Sign Out (@<?php echo e($sessionUser['username']); ?>)
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <div class="hidden sm:flex flex-col text-right mr-1 leading-tight">
                <span class="text-xs font-bold text-white"><?php echo e($sessionUser['full_name']); ?></span>
                <span class="text-[10px] text-ex-lavender">@<?php echo e($sessionUser['username']); ?></span>
            </div>
            <button onclick="openDepositModal()" class="ex-gradient-btn text-white text-sm font-bold px-3.5 py-2 rounded-xl ex-glow-sm active:scale-95 transition">
                Deposit
            </button>
            <a href="dashboard.php?logout=1" title="Sign Out" class="relative w-9 h-9 rounded-full bg-ex-card border border-ex-violet/50 flex items-center justify-center hover:border-ex-lavender transition text-ex-lavender">
                <i class="fa-solid fa-right-from-bracket text-xs"></i>
            </a>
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
                    <button id="chart-theme-btn" onclick="toggleChartTheme()" class="w-9 h-9 rounded-xl bg-ex-card border border-ex-border flex items-center justify-center text-ex-lavender hover:bg-ex-surface transition" title="Toggle Light/Dark Mode">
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
                    +54.60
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
                            <div class="text-xs font-bold text-white tabular-nums"><span id="trade-amount-display">60</span> <span class="text-[10px] text-ex-muted font-normal currency-code"><?php echo e($sessionUser['currency']); ?></span></div>
                        </div>
                        <button onclick="adjustAmount(20)" class="w-8 h-8 rounded-xl hover:bg-ex-surface text-ex-lavender font-bold text-base flex items-center justify-center active:scale-95 transition">+</button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-[10px] font-semibold px-1">
                    <span class="text-rose-400">Potential: <span id="payout-loss-preview">0 <?php echo e($sessionUser['currency']); ?></span></span>
                    <div class="w-1/3 h-1 bg-ex-card rounded-full overflow-hidden flex">
                        <div class="bg-rose-500 h-full" style="width: 38%"></div>
                        <div class="bg-emerald-500 h-full" style="width: 62%"></div>
                    </div>
                    <span class="text-emerald-400">Profit: <span id="payout-win-preview" class="tabular-nums">+114.60 <?php echo e($sessionUser['currency']); ?></span></span>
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
                <div class="text-3xl font-extrabold mt-1 tabular-nums"><span class="currency-code"><?php echo e($sessionUser['currency']); ?></span> <span id="finance-real-bal">2,500.00</span></div>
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
                            <div class="text-xs text-ex-muted">Exotradeoption Crypto Gateway</div>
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
                    <span class="text-xs font-bold bg-ex-purple/30 text-ex-lavender px-2.5 py-1 rounded-full">EXOTRADE SPECIAL</span>
                    <span class="text-xs text-emerald-400 font-bold">+100% Match</span>
                </div>
                <h3 class="text-base font-bold text-white">Double Your First Deposit</h3>
                <p class="text-xs text-ex-muted leading-relaxed">Deposit <?php echo e($sessionUser['currency']); ?> 1,000 or more today and receive an instant 100% trading bonus with zero hidden fees.</p>
                <button onclick="openDepositModal()" class="w-full ex-gradient-btn text-white font-bold py-2.5 rounded-xl text-sm">Claim Bonus</button>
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
                        <div class="text-2xl font-extrabold text-ex-lavender"><?php echo e($sessionUser['currency']); ?> 500,000</div>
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

    <!-- ASSET SELECTOR MODAL -->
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
                <button onclick="setDepositAmt(500)" class="bg-ex-card hover:border-ex-violet border border-ex-border rounded-xl py-2 text-xs font-bold text-white">500 <?php echo e($sessionUser['currency']); ?></button>
                <button onclick="setDepositAmt(1000)" class="bg-ex-card hover:border-ex-violet border border-ex-border rounded-xl py-2 text-xs font-bold text-white">1,000 <?php echo e($sessionUser['currency']); ?></button>
                <button onclick="setDepositAmt(5000)" class="bg-ex-card hover:border-ex-violet border border-ex-border rounded-xl py-2 text-xs font-bold text-white">5,000 <?php echo e($sessionUser['currency']); ?></button>
            </div>
            <div>
                <label class="text-[11px] font-semibold text-ex-muted uppercase">Amount (<?php echo e($sessionUser['currency']); ?>)</label>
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
        const SESSION_USER = <?php echo json_encode($sessionUser, JSON_UNESCAPED_SLASHES); ?>;
        const CURRENCY = SESSION_USER.currency || 'KES';

        const pairIcons = {
            EUR: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#003399"/><circle cx="16" cy="9" r="1.2" fill="#FFCC00"/><circle cx="20.9" cy="11.1" r="1.2" fill="#FFCC00"/><circle cx="23" cy="16" r="1.2" fill="#FFCC00"/><circle cx="20.9" cy="20.9" r="1.2" fill="#FFCC00"/><circle cx="16" cy="23" r="1.2" fill="#FFCC00"/><circle cx="11.1" cy="20.9" r="1.2" fill="#FFCC00"/><circle cx="9" cy="16" r="1.2" fill="#FFCC00"/><circle cx="11.1" cy="11.1" r="1.2" fill="#FFCC00"/></svg>`,
            USD: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#FFFFFF"/><path d="M0 16h32v4H0zm0 8h32v3H0zM0 8h32v4H0z" fill="#B22234"/><path d="M0 0h16v16H0z" fill="#3C3B6E"/></svg>`,
            GBP: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#012169"/><path d="M0 0l32 32M32 0L0 32" stroke="#FFF" stroke-width="5"/><path d="M16 0v32M0 16h32" stroke="#C8102E" stroke-width="4.5"/></svg>`,
            JPY: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#FFFFFF"/><circle cx="16" cy="16" r="7" fill="#BC002D"/></svg>`,
            BTC: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#F7931A"/><text x="16" y="21" font-size="14" font-weight="800" text-anchor="middle" fill="#FFF">₿</text></svg>`,
            ETH: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#627EEA"/><text x="16" y="21" font-size="14" font-weight="800" text-anchor="middle" fill="#FFF">Ξ</text></svg>`,
            GOLD: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#EAB308"/><text x="16" y="20.5" font-size="11" font-weight="800" text-anchor="middle" fill="#422006">Au</text></svg>`,
            SOL: `<svg viewBox="0 0 32 32" class="w-5 h-5 rounded-full border border-ex-card shrink-0"><circle cx="16" cy="16" r="16" fill="#14141F"/><text x="16" y="20.5" font-size="11" font-weight="800" text-anchor="middle" fill="#9945FF">S</text></svg>`
        };

        const state = {
            accountType: 'demo',
            balances: { demo: 10035.40, real: 2500.00 },
            tradeAmount: 60,
            tradeTime: 15,
            timeframe: '1m',
            chartType: 'candles',
            chartTheme: 'dark',
            assets: [
                { symbol: 'EUR / USD', payout: 91, basePrice: 1.07317, decimals: 5, icon1: 'EUR', icon2: 'USD', binanceSymbol: null },
                { symbol: 'BTC / USD', payout: 88, basePrice: 94250.50, decimals: 2, icon1: 'BTC', icon2: 'USD', binanceSymbol: 'BTCUSDT' },
                { symbol: 'GBP / JPY', payout: 85, basePrice: 192.410, decimals: 3, icon1: 'GBP', icon2: 'JPY', binanceSymbol: null },
                { symbol: 'ETH / USD', payout: 86, basePrice: 3412.80, decimals: 2, icon1: 'ETH', icon2: 'USD', binanceSymbol: 'ETHUSDT' },
                { symbol: 'SOL / USD', payout: 87, basePrice: 214.65, decimals: 2, icon1: 'SOL', icon2: 'USD', binanceSymbol: 'SOLUSDT' },
                { symbol: 'XAU / USD', payout: 89, basePrice: 2648.20, decimals: 2, icon1: 'GOLD', icon2: 'USD', binanceSymbol: 'PAXGUSDT' }
            ],
            activeAssetIndex: 0,
            candles: [],
            currentPrice: 1.07317,
            activeTrades: [],
            history: []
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
            document.getElementById('payout-loss-preview').textContent = `0 ${CURRENCY}`;
            document.getElementById('payout-win-preview').textContent = `+${winTotal.toFixed(2)} ${CURRENCY}`;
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
            showToast(`Switched to ${type.toUpperCase()} account`, 'info');
        }

        function refillDemo() {
            state.balances.demo = 10035.40;
            updateBalanceUI();
            document.getElementById('account-dropdown').classList.add('hidden');
            showToast(`Demo balance reset to ${CURRENCY} 10,035.40`, 'success');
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
            setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity 0.3s ease'; setTimeout(() => el.remove(), 300); }, 2600);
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
            return ({ '1m': 60, '5m': 300, '15m': 900, '1h': 3600, '1d': 86400 })[tf] || 60;
        }

        function changeTimeframe(tf) {
            state.timeframe = tf;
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
            document.body.classList.toggle('light-mode', isLight);
            document.getElementById('chart-theme-btn').innerHTML = isLight
                ? '<i class="fa-solid fa-moon text-sm text-ex-purple"></i>'
                : '<i class="fa-solid fa-sun text-sm"></i>';
            createTVChart();
        }

        function openDepositModal() { document.getElementById('deposit-modal').classList.remove('hidden'); }
        function closeDepositModal() { document.getElementById('deposit-modal').classList.add('hidden'); }
        function setDepositAmt(val) { document.getElementById('deposit-input').value = val; }
        function processDeposit() {
            const amt = parseFloat(document.getElementById('deposit-input').value);
            if (!amt || amt < 100) { showToast(`Minimum deposit is ${CURRENCY} 100`, 'loss'); return; }
            state.balances.real += amt;
            updateBalanceUI();
            closeDepositModal();
            showToast(`Deposited ${CURRENCY} ${formatMoney(amt)}!`, 'success');
        }

        const chartContainer = document.getElementById('tv-chart-container');
        let lwChart = null, mainSeries = null, liveWS = null, aggTradeWS = null, spotPollTimer = null, usingRealFeed = false, lastCandle = null;

        function updateLivePriceReadout(price) {
            const el = document.getElementById('live-price-readout');
            const asset = getActiveAsset();
            if (el && typeof price === 'number' && !Number.isNaN(price)) {
                el.textContent = price.toLocaleString('en-US', { minimumFractionDigits: asset.decimals, maximumFractionDigits: asset.decimals });
            }
        }

        function resizeCanvas() {
            if (lwChart && chartContainer) {
                lwChart.applyOptions({ width: chartContainer.clientWidth, height: chartContainer.clientHeight });
            }
        }
        window.addEventListener('resize', resizeCanvas);

        function createTVChart() {
            if (!chartContainer || typeof LightweightCharts === 'undefined') { setTimeout(createTVChart, 200); return; }
            if (lwChart) { lwChart.remove(); lwChart = null; mainSeries = null; }
            chartContainer.innerHTML = '';
            const isLight = state.chartTheme === 'light';
            lwChart = LightweightCharts.createChart(chartContainer, {
                width: chartContainer.clientWidth,
                height: chartContainer.clientHeight,
                layout: { background: { type: 'solid', color: isLight ? '#FFFFFF' : '#050507' }, textColor: isLight ? '#374151' : '#9CA3AF', attributionLogo: false },
                grid: { vertLines: { color: isLight ? 'rgba(0,0,0,0.06)' : 'rgba(157,78,221,0.08)' }, horzLines: { color: isLight ? 'rgba(0,0,0,0.06)' : 'rgba(157,78,221,0.08)' } },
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
                if (state.candles.length) mainSeries.setData(state.candles);
            } else {
                mainSeries = lwChart.addAreaSeries({
                    topColor: 'rgba(157,78,221,0.4)', bottomColor: 'rgba(157,78,221,0.02)', lineColor: '#C77DFF', lineWidth: 2,
                    priceFormat: { type: 'price', precision: asset.decimals, minMove: Math.pow(10, -asset.decimals) }
                });
                if (state.candles.length) mainSeries.setData(state.candles.map(c => ({ time: c.time, value: c.close })));
            }
            updateLivePriceReadout(state.currentPrice);
        }

        function disconnectLiveFeed() {
            [liveWS, aggTradeWS].forEach(ws => { if (ws) { try { ws.close(); } catch (e) {} } });
            liveWS = null; aggTradeWS = null;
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
                mainSeries.update(state.chartType === 'candles' ? lastCandle : { time: lastCandle.time, value: lastCandle.close });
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
                candles.push({
                    time,
                    open: Number(open.toFixed(decimals)),
                    high: Number((Math.max(open, close) + Math.random() * volatility * 0.6).toFixed(decimals)),
                    low: Number((Math.min(open, close) - Math.random() * volatility * 0.6).toFixed(decimals)),
                    close: Number(close.toFixed(decimals))
                });
                price = close;
            }
            return candles;
        }

        async function initChartData() {
            disconnectLiveFeed();
            createTVChart();
            const asset = getActiveAsset();
            const tfSec = getTimeframeSeconds(state.timeframe);
            state.candles = generateFallbackCandles(asset.basePrice, asset.decimals, tfSec, 240);
            lastCandle = { ...state.candles[state.candles.length - 1] };
            state.currentPrice = lastCandle.close;
            rebuildSeries();
        }

        setInterval(() => {
            if (usingRealFeed) return;
            const asset = getActiveAsset();
            applyTickPrice(state.currentPrice + (Math.random() - 0.5) * asset.basePrice * 0.00025);
        }, 500);

        function placeTrade(direction) {
            if (state.balances[state.accountType] < state.tradeAmount) { showToast('Insufficient balance', 'loss'); return; }
            const asset = getActiveAsset();
            state.balances[state.accountType] -= state.tradeAmount;
            updateBalanceUI();
            state.activeTrades.push({
                id: Math.random().toString(16).slice(2, 10),
                symbol: asset.symbol,
                direction,
                amount: state.tradeAmount,
                payout: asset.payout,
                entryPrice: state.currentPrice,
                decimals: asset.decimals,
                duration: state.tradeTime,
                timeRemaining: state.tradeTime
            });
            updateActiveTrades();
            showToast(`${direction.toUpperCase()} trade placed: ${CURRENCY} ${state.tradeAmount}`, 'info');
        }

        function updateActiveTrades() {
            const floatEl = document.getElementById('floating-profit');
            if (!floatEl) return;
            if (!state.activeTrades.length) { floatEl.classList.add('hidden'); return; }
            let projected = 0;
            state.activeTrades.forEach(t => {
                const win = t.direction === 'up' ? state.currentPrice > t.entryPrice : state.currentPrice < t.entryPrice;
                if (win) projected += t.amount * (t.payout / 100);
            });
            floatEl.classList.remove('hidden');
            floatEl.textContent = `+${projected.toFixed(2)} ${CURRENCY} (${state.activeTrades[0].timeRemaining}s)`;
        }

        function populateTicker() {
            const ticker = document.getElementById('traders-ticker');
            if (!ticker) return;
            const sample = [
                { name: 'Agilan R.', amt: '+$1,128', icon: 'USD' },
                { name: 'Dharma V.', amt: '+$442', icon: 'BTC' },
                { name: 'Dhaval S.', amt: '+$478', icon: 'GBP' },
                { name: 'Kamau M.', amt: '+$690', icon: 'ETH' }
            ];
            ticker.innerHTML = sample.map(i => `<div class="flex items-center gap-1.5 bg-ex-card border border-ex-border rounded-xl px-2.5 py-1 shrink-0">${pairIcons[i.icon] || ''}<span class="font-bold text-emerald-400">${i.amt}</span><span class="text-ex-muted">${i.name}</span></div>`).join('');
        }

        setInterval(() => {
            for (let i = state.activeTrades.length - 1; i >= 0; i--) {
                const t = state.activeTrades[i];
                t.timeRemaining -= 1;
                if (t.timeRemaining <= 0) {
                    const won = t.direction === 'up' ? state.currentPrice > t.entryPrice : state.currentPrice < t.entryPrice;
                    const profit = won ? t.amount * (t.payout / 100) : 0;
                    if (won) {
                        state.balances[state.accountType] += (t.amount + profit);
                        updateBalanceUI();
                        showToast(`WIN! +${CURRENCY} ${(t.amount + profit).toFixed(2)}`, 'success');
                    } else {
                        showToast(`CLOSED: -${CURRENCY} ${t.amount.toFixed(2)}`, 'loss');
                    }
                    state.history.unshift({ ...t, won, closePrice: state.currentPrice });
                    state.activeTrades.splice(i, 1);
                }
            }
            updateActiveTrades();
        }, 1000);

        window.onload = () => {
            updateActiveAssetIcons();
            initChartData();
            populateTicker();
            updateBalanceUI();
            updatePayoutPreview();
            resizeCanvas();
        };
    </script>
</body>
</html>
