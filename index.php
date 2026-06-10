<?php
/**
 * CatatKeu - PHP Native Index (SQL Server / Azure SQL Database Edition)
 * Serves the frontend and pre-renders database records to avoid initial load layout shifting.
 */

$db_connection_error = null;
require_once 'db_connect.php';

$categories = [];
$transactions = [];

if (!$db_connection_error) {
    try {
        // Fetch categories
        $stmt = $pdo->query("SELECT * FROM categories");
        $categories = $stmt->fetchAll();

        // Fetch transactions
        $stmt = $pdo->query("SELECT * FROM transactions ORDER BY date DESC, id DESC");
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $transactions[] = [
                "id" => $row['id'],
                "type" => $row['type'],
                "amount" => (float) $row['amount'],
                "categoryId" => $row['category_id'],
                "date" => $row['date'],
                "note" => $row['note']
            ];
        }
    } catch (\PDOException $e) {
        $db_connection_error = $e->getMessage();
    }
}

// Helpers
function formatRupiah($number) {
    return 'Rp ' . number_format($number, 0, ',', '.');
}

function formatDisplayDate($dateStr) {
    if (strpos($dateStr, 'T') !== false) {
        $dateStr = explode('T', $dateStr)[0];
    }
    $timestamp = strtotime($dateStr);
    if (!$timestamp) return $dateStr;
    
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];
    
    $day = date('j', $timestamp);
    $month = $months[(int)date('n', $timestamp)];
    $year = date('Y', $timestamp);
    
    return "$day $month $year";
}

function findCategory($categories, $catId) {
    foreach ($categories as $cat) {
        if ($cat['id'] === $catId) {
            return $cat;
        }
    }
    return ['icon' => '💰', 'name' => 'Lainnya', 'color' => '#64748b'];
}

function countTransactionsForCategory($transactions, $catId) {
    $count = 0;
    foreach ($transactions as $t) {
        if ($t['categoryId'] === $catId) {
            $count++;
        }
    }
    return $count;
}

// Compute total balance and summaries
$totalIncome = 0;
$totalExpense = 0;
foreach ($transactions as $t) {
    if ($t['type'] === 'income') {
        $totalIncome += $t['amount'];
    } else {
        $totalExpense += $t['amount'];
    }
}
$totalBalance = $totalIncome - $totalExpense;

// Compute this month's summaries
$thisMonthIncome = 0;
$thisMonthExpense = 0;
$currentMonth = date('m');
$currentYear = date('Y');
foreach ($transactions as $t) {
    $tDate = strtotime($t['date']);
    if ($tDate && date('m', $tDate) === $currentMonth && date('Y', $tDate) === $currentYear) {
        if ($t['type'] === 'income') {
            $thisMonthIncome += $t['amount'];
        } else {
            $thisMonthExpense += $t['amount'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Aplikasi Catatan Keuangan Pribadi modern untuk mencatat pemasukan, pengeluaran, saldo, dan visualisasi grafik laporan bulanan secara real-time.">
    <title>CatatKeu - Catatan Keuangan Pribadi</title>
    <link rel="stylesheet" href="style.css">
    <!-- Chart.js CDN for interactive reporting charts -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

    <div class="app-container">
        <!-- Sidebar Navigation -->
        <aside class="sidebar" id="app-sidebar">
            <div class="sidebar-brand">
                <div class="brand-logo">💰</div>
                <div class="brand-name">CatatKeu</div>
            </div>
            
            <ul class="sidebar-menu">
                <li class="menu-item active" data-view="dashboard">
                    <a href="#dashboard">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2v-4zM14 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2v-4z" />
                        </svg>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="menu-item" data-view="transactions">
                    <a href="#transactions">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                        </svg>
                        <span>Transaksi</span>
                    </a>
                </li>
                <li class="menu-item" data-view="reports">
                    <a href="#reports">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 002 2h2a2 2 0 002-2z" />
                        </svg>
                        <span>Laporan</span>
                    </a>
                </li>
                <li class="menu-item" data-view="categories">
                    <a href="#categories">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <span>Kategori</span>
                    </a>
                </li>
            </ul>
            
            <div class="sidebar-footer">
                <div class="user-profile">
                    <div class="user-avatar" id="avatar-initials">U</div>
                    <div class="user-info">
                        <span class="user-name">Pengguna CatatKeu</span>
                        <span class="user-role">Catatan Pribadi</span>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <main class="main-content">
            <!-- Top Header -->
            <header class="top-header">
                <div class="page-title">
                    <h1 id="current-view-title">Dashboard</h1>
                </div>
                <div class="header-actions">
                    <button class="btn btn-primary" id="btn-add-transaction-trigger">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Transaksi Baru</span>
                    </button>
                </div>
            </header>

            <!-- Dynamic View Containers -->
            <div class="content-wrapper">
                
                <!-- 1. DASHBOARD VIEW -->
                <section id="dashboard-view" class="view-section active">


                    <!-- Financial Summary Cards -->
                    <div class="summary-grid">
                        <!-- Card: Saldo -->
                        <div class="glass-card card-finance card-balance">
                            <div class="card-header-small">
                                <span>SALDO TOTAL</span>
                                <div class="icon-wrapper">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                    </svg>
                                </div>
                            </div>
                            <div class="amount" id="sum-balance" <?php echo ($totalBalance < 0) ? 'style="color: var(--color-expense);"' : ''; ?>><?php echo !$db_connection_error ? formatRupiah($totalBalance) : 'Rp 0'; ?></div>
                            <div class="footer-text">Total sisa dana yang dapat digunakan</div>
                        </div>
                        
                        <!-- Card: Pemasukan -->
                        <div class="glass-card card-finance card-income">
                            <div class="card-header-small">
                                <span>PEMASUKAN</span>
                                <div class="icon-wrapper">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                    </svg>
                                </div>
                            </div>
                            <div class="amount" id="sum-income"><?php echo !$db_connection_error ? formatRupiah($thisMonthIncome) : 'Rp 0'; ?></div>
                            <div class="footer-text" id="income-percentage-info">Bulan ini</div>
                        </div>

                        <!-- Card: Pengeluaran -->
                        <div class="glass-card card-finance card-expense">
                            <div class="card-header-small">
                                <span>PENGELUARAN</span>
                                <div class="icon-wrapper">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0v-8m0 8l-8-8-4 4-6-6" />
                                    </svg>
                                </div>
                            </div>
                            <div class="amount" id="sum-expense"><?php echo !$db_connection_error ? formatRupiah($thisMonthExpense) : 'Rp 0'; ?></div>
                            <div class="footer-text" id="expense-percentage-info">Bulan ini</div>
                        </div>
                    </div>

                    <!-- Dashboard Layout: Chart + Recent list -->
                    <div class="dashboard-grid">
                        <!-- Chart Card -->
                        <div class="glass-card">
                            <div class="card-title-row">
                                <h3>Aliran Kas (Pemasukan vs Pengeluaran)</h3>
                                <div style="display: flex; gap: 8px;">
                                    <span style="font-size: 0.8rem; color: var(--text-secondary);">6 Bulan Terakhir</span>
                                </div>
                            </div>
                            <div class="chart-container">
                                <canvas id="chart-dashboard-flow"></canvas>
                            </div>
                        </div>

                        <!-- Recent Transactions -->
                        <div class="glass-card">
                            <div class="card-title-row">
                                <h3>Transaksi Terbaru</h3>
                                <a href="#transactions" class="btn btn-secondary" style="padding: 6px 12px; font-size: 0.75rem;" onclick="app.switchView('transactions')">Lihat Semua</a>
                            </div>
                            <div class="transaction-list-short" id="dashboard-recent-list">
                                <?php if ($db_connection_error): ?>
                                    <!-- Handled by JavaScript offline state -->
                                <?php elseif (empty($transactions)): ?>
                                    <div class="empty-state">
                                        <div class="empty-state-title">Belum Ada Transaksi</div>
                                        <div class="empty-state-desc">Masukkan transaksi pertama Anda dengan menekan tombol di kanan atas.</div>
                                    </div>
                                <?php else: ?>
                                    <?php 
                                    $recentTx = array_slice($transactions, 0, 5);
                                    foreach ($recentTx as $tx):
                                        $cat = findCategory($categories, $tx['categoryId']);
                                        $dateFormatted = formatDisplayDate($tx['date']);
                                    ?>
                                        <div class="transaction-item">
                                            <div class="trans-details">
                                                <div class="trans-icon" style="background-color: <?php echo $cat['color']; ?>15; color: <?php echo $cat['color']; ?>;">
                                                    <?php echo $cat['icon']; ?>
                                                </div>
                                                <div class="trans-info">
                                                    <span class="trans-title"><?php echo htmlspecialchars($tx['note'] ?: $cat['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <span class="trans-meta"><?php echo htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8'); ?> • <?php echo $dateFormatted; ?></span>
                                                </div>
                                            </div>
                                            <div class="trans-amount-group">
                                                <span class="trans-amount <?php echo $tx['type']; ?>"><?php echo $tx['type'] === 'income' ? '+' : '-'; ?> <?php echo formatRupiah($tx['amount']); ?></span>
                                                <div class="trans-actions">
                                                    <button class="btn-action-small edit" onclick="app.openTransactionModal('<?php echo $tx['id']; ?>')" title="Edit">✏</button>
                                                    <button class="btn-action-small delete" onclick="app.triggerDeleteTransaction('<?php echo $tx['id']; ?>')" title="Hapus">🗑</button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 2. TRANSACTIONS VIEW -->
                <section id="transactions-view" class="view-section">
                    <!-- Filters Glass Card -->
                    <div class="glass-card" style="margin-bottom: 24px;">
                        <div class="filter-bar">
                            <div class="filter-group-search">
                                <label class="form-label" for="filter-search">Cari Deskripsi</label>
                                <input type="text" id="filter-search" class="form-control" placeholder="Cari transaksi...">
                            </div>
                            <div class="filter-group">
                                <label class="form-label" for="filter-type">Tipe</label>
                                <select id="filter-type" class="form-control">
                                    <option value="all">Semua Tipe</option>
                                    <option value="income">Pemasukan</option>
                                    <option value="expense">Pengeluaran</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label class="form-label" for="filter-category">Kategori</label>
                                <select id="filter-category" class="form-control">
                                    <option value="all">Semua Kategori</option>
                                    <?php if (!$db_connection_error): ?>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?php echo $cat['id']; ?>"><?php echo $cat['icon'] . ' ' . htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label class="form-label" for="filter-period">Periode</label>
                                <select id="filter-period" class="form-control">
                                    <option value="all">Semua Periode</option>
                                    <option value="today">Hari Ini</option>
                                    <option value="this-month">Bulan Ini</option>
                                    <option value="last-month">Bulan Lalu</option>
                                    <option value="custom">Rentang Kustom</option>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Custom Date Range Filters (Hidden by default, shown when custom selected) -->
                        <div class="filter-bar" id="custom-date-container" style="display: none; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 8px;">
                            <div class="filter-group">
                                <label class="form-label" for="filter-start-date">Tanggal Mulai</label>
                                <input type="date" id="filter-start-date" class="form-control">
                            </div>
                            <div class="filter-group">
                                <label class="form-label" for="filter-end-date">Tanggal Selesai</label>
                                <input type="date" id="filter-end-date" class="form-control">
                            </div>
                            <div style="display: flex; align-items: flex-end; padding-bottom: 2px;">
                                <button class="btn btn-secondary" id="btn-apply-custom-date">Terapkan Rentang</button>
                            </div>
                        </div>
                    </div>

                    <!-- Transactions Table Card -->
                    <div class="glass-card">
                        <div class="table-container">
                            <table class="finance-table">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kategori</th>
                                        <th>Catatan</th>
                                        <th style="text-align: right;">Nominal</th>
                                        <th style="text-align: right; width: 100px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="transactions-table-body">
                                    <?php if ($db_connection_error): ?>
                                        <!-- Handled by JavaScript offline state -->
                                    <?php elseif (empty($transactions)): ?>
                                        <tr>
                                            <td colspan="5">
                                                <div class="empty-state">
                                                    <div class="empty-state-title">Tidak Menemukan Hasil</div>
                                                    <div class="empty-state-desc">Coba ubah filter pencarian Anda atau tambahkan transaksi baru.</div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php 
                                        $firstPageTxs = array_slice($transactions, 0, 10);
                                        foreach ($firstPageTxs as $tx):
                                            $cat = findCategory($categories, $tx['categoryId']);
                                        ?>
                                            <tr>
                                                <td style="color: var(--text-secondary); font-weight: 500;">
                                                    <?php echo formatDisplayDate($tx['date']); ?>
                                                </td>
                                                <td>
                                                    <span class="badge-category" style="background-color: <?php echo $cat['color']; ?>15; color: <?php echo $cat['color']; ?>; border: 1px solid <?php echo $cat['color']; ?>25;">
                                                        <span><?php echo $cat['icon']; ?></span> <?php echo htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($tx['note'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                                </td>
                                                <td style="text-align: right; font-weight: 700;" class="<?php echo $tx['type']; ?>">
                                                    <?php echo $tx['type'] === 'income' ? '+' : '-'; ?> <?php echo formatRupiah($tx['amount']); ?>
                                                </td>
                                                <td style="text-align: right;">
                                                    <button class="btn-action-small edit" onclick="app.openTransactionModal('<?php echo $tx['id']; ?>')" title="Edit">✏</button>
                                                    <button class="btn-action-small delete" onclick="app.triggerDeleteTransaction('<?php echo $tx['id']; ?>')" title="Hapus">🗑</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div class="pagination">
                            <div class="pagination-info" id="pagination-info-text">
                                <?php 
                                $totalCount = count($transactions);
                                if ($totalCount > 0) {
                                    $endRange = min(10, $totalCount);
                                    echo "Menampilkan 1-$endRange dari $totalCount transaksi";
                                } else {
                                    echo "Menampilkan 0-0 dari 0 transaksi";
                                }
                                ?>
                            </div>
                            <div class="pagination-buttons">
                                <button class="btn btn-secondary" style="padding: 6px 12px;" id="btn-prev-page" disabled>Sebelumnya</button>
                                <button class="btn btn-secondary" style="padding: 6px 12px;" id="btn-next-page" <?php echo ($totalCount <= 10) ? 'disabled' : ''; ?>>Selanjutnya</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 3. REPORTS VIEW -->
                <section id="reports-view" class="view-section">
                    <!-- Report Filter -->
                    <div class="glass-card" style="margin-bottom: 24px;">
                        <div class="filter-bar" style="margin-bottom: 0;">
                            <div class="filter-group">
                                <label class="form-label" for="report-period">Filter Periode Laporan</label>
                                <select id="report-period" class="form-control">
                                    <option value="this-month">Bulan Ini</option>
                                    <option value="last-3-months">3 Bulan Terakhir</option>
                                    <option value="this-year">Tahun Ini</option>
                                    <option value="all">Semua Waktu</option>
                                </select>
                            </div>
                            <div style="flex-grow: 3;"></div>
                        </div>
                    </div>

                    <!-- Reports Charts Grid -->
                    <div class="reports-layout">
                        <!-- Chart: Monthly / Daily Trend -->
                        <div class="glass-card">
                            <div class="card-title-row">
                                <h3>Perkembangan Harian Keuangan</h3>
                                <span style="font-size: 0.8rem; color: var(--text-secondary);" id="report-trend-label">Bulan Ini</span>
                            </div>
                            <div class="chart-container" style="height: 320px;">
                                <canvas id="chart-report-trend"></canvas>
                            </div>
                        </div>

                        <!-- Chart: Categories breakdown -->
                        <div class="glass-card">
                            <div class="card-title-row">
                                <h3>Distribusi Pengeluaran</h3>
                                <span style="font-size: 0.8rem; color: var(--text-secondary);">Berdasarkan Kategori</span>
                            </div>
                            <div class="chart-container" style="height: 320px; display: flex; align-items: center; justify-content: center;">
                                <canvas id="chart-report-categories"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Statistics Summary Grid -->
                    <div class="report-stats-grid">
                        <div class="glass-card report-stat-card">
                            <div class="report-stat-label">Rata-rata Pengeluaran Per Transaksi</div>
                            <div class="report-stat-val" id="stat-avg-expense">Rp 0</div>
                        </div>
                        <div class="glass-card report-stat-card">
                            <div class="report-stat-label">Rata-rata Pemasukan Per Transaksi</div>
                            <div class="report-stat-val" id="stat-avg-income">Rp 0</div>
                        </div>
                        <div class="glass-card report-stat-card">
                            <div class="report-stat-label">Kategori Pengeluaran Terbesar</div>
                            <div class="report-stat-val" id="stat-top-expense-cat">-</div>
                        </div>
                        <div class="glass-card report-stat-card">
                            <div class="report-stat-label">Total Volume Transaksi</div>
                            <div class="report-stat-val" id="stat-total-volume">0 Transaksi</div>
                        </div>
                    </div>
                </section>

                <!-- 4. CATEGORIES VIEW -->
                <section id="categories-view" class="view-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                        <h2 style="font-size: 1.1rem; font-weight: 700;">Daftar Kategori Transaksi</h2>
                        <button class="btn btn-primary" id="btn-add-category-trigger">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Kategori Baru</span>
                        </button>
                    </div>

                    <div class="category-grid" id="categories-list-container">
                        <?php if (!$db_connection_error): ?>
                            <?php foreach ($categories as $cat): 
                                $count = countTransactionsForCategory($transactions, $cat['id']);
                            ?>
                                <div class="glass-card category-card">
                                    <div class="category-card-info">
                                        <div class="category-circle-icon" style="background-color: <?php echo $cat['color']; ?>15; color: <?php echo $cat['color']; ?>; border: 1px solid <?php echo $cat['color']; ?>25;">
                                            <?php echo $cat['icon']; ?>
                                        </div>
                                        <div>
                                            <div class="category-name"><?php echo htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 2px;"><?php echo $count; ?> Transaksi</div>
                                        </div>
                                    </div>
                                    <div>
                                        <button class="btn-action-small delete" onclick="app.deleteCategory('<?php echo $cat['id']; ?>')" title="Hapus Kategori">🗑</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

            </div>
        </main>
    </div>

    <!-- ==================== MODALS ==================== -->

    <!-- Modal: Add / Edit Transaction -->
    <div class="modal-overlay" id="modal-transaction">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modal-transaction-title">Tambah Transaksi</h3>
                <button class="btn-close" id="btn-close-transaction-modal">&times;</button>
            </div>
            <form id="form-transaction">
                <div class="modal-body">
                    <!-- Hidden ID for edit state -->
                    <input type="hidden" id="trans-id">

                    <!-- Tipe Radio Toggle -->
                    <div class="form-group">
                        <label class="form-label">Tipe Transaksi</label>
                        <div class="btn-group-toggle">
                            <label id="lbl-type-income" class="active-income">
                                <input type="radio" name="trans-type" id="type-income" value="income" checked> Pemasukan
                            </label>
                            <label id="lbl-type-expense">
                                <input type="radio" name="trans-type" id="type-expense" value="expense"> Pengeluaran
                            </label>
                        </div>
                    </div>

                    <!-- Nominal -->
                    <div class="form-group">
                        <label class="form-label" for="trans-amount-input">Nominal (Rupiah)</label>
                        <input type="number" id="trans-amount-input" class="form-control" placeholder="Contoh: 50000" required min="1">
                    </div>

                    <!-- Kategori -->
                    <div class="form-group">
                        <label class="form-label" for="trans-category-input">Kategori</label>
                        <select id="trans-category-input" class="form-control" required>
                            <option value="" disabled selected>Pilih Kategori...</option>
                            <?php if (!$db_connection_error): ?>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"><?php echo $cat['icon'] . ' ' . htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <!-- Tanggal -->
                    <div class="form-group">
                        <label class="form-label" for="trans-date-input">Tanggal</label>
                        <input type="date" id="trans-date-input" class="form-control" required>
                    </div>

                    <!-- Catatan / Deskripsi -->
                    <div class="form-group">
                        <label class="form-label" for="trans-note-input">Catatan (Opsional)</label>
                        <input type="text" id="trans-note-input" class="form-control" placeholder="Contoh: Beli nasi goreng">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="btn-cancel-transaction">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btn-save-transaction">Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Add Category -->
    <div class="modal-overlay" id="modal-category">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Kategori Baru</h3>
                <button class="btn-close" id="btn-close-category-modal">&times;</button>
            </div>
            <form id="form-category">
                <div class="modal-body">
                    <!-- Nama Kategori -->
                    <div class="form-group">
                        <label class="form-label" for="cat-name-input">Nama Kategori</label>
                        <input type="text" id="cat-name-input" class="form-control" placeholder="Contoh: Kesehatan, Investasi" required maxlength="20">
                    </div>

                    <!-- Icon / Emoji -->
                    <div class="form-group">
                        <label class="form-label" for="cat-icon-input">Icon (Emoji)</label>
                        <input type="text" id="cat-icon-input" class="form-control" placeholder="Contoh: 🏥, 📈, 🛍️" required maxlength="2">
                    </div>

                    <!-- Pilihan Warna -->
                    <div class="form-group">
                        <label class="form-label" for="cat-color-input">Warna Tag</label>
                        <input type="color" id="cat-color-input" class="form-control" value="#6366f1" style="height: 48px; padding: 4px; cursor: pointer;">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="btn-cancel-category">Batal</button>
                    <button type="submit" class="btn btn-primary">Tambah Kategori</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Delete Confirmation -->
    <div class="modal-overlay" id="modal-delete-confirm">
        <div class="modal-content" style="max-width: 400px;">
            <div class="modal-header">
                <h3>Hapus Transaksi</h3>
                <button class="btn-close" id="btn-close-delete-modal">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color: var(--text-secondary); font-size: 0.9rem; line-height: 1.5;">Apakah Anda yakin ingin menghapus transaksi ini? Tindakan ini tidak dapat dibatalkan.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="btn-cancel-delete">Batal</button>
                <button type="button" class="btn btn-danger" id="btn-confirm-delete">Hapus</button>
            </div>
        </div>
    </div>

    <!-- Toast Notification System -->
    <div id="toast-container" style="position: fixed; bottom: 24px; right: 24px; z-index: 2000; display: flex; flex-direction: column; gap: 8px;"></div>

    <!-- Pass PHP data to JavaScript -->
    <script>
        window.phpCategories = <?php echo json_encode($categories); ?>;
        window.phpTransactions = <?php echo json_encode($transactions); ?>;
        window.phpDbError = <?php echo json_encode($db_connection_error); ?>;
    </script>

    <!-- App Script -->
    <script src="app.js"></script>
</body>
</html>
