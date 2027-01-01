<?php
/**
 * Dashboard Laba-Rugi & Konsolidasi Multi-Outlet (F06)
 * KopiKita - PHP Native 8.x & MySQL XAMPP
 * Pure Semantic HTML5 & CSS3
 */
require_once __DIR__ . '/includes/auth.php';
require_role(['owner', 'manajer_pusat', 'manajer', 'akuntan'], 'index.php');
$currentUser = current_user();
$isCrossOutlet = has_role(['owner', 'manajer_pusat', 'akuntan']);
$userOutletId = !empty($currentUser['outlet_id']) ? (int)$currentUser['outlet_id'] : null;

$db = getDb();
$typeFilter = hasOutletTypeColumn($db) ? " AND type = 'cabang'" : '';
$stmtOutlets = $db->query("SELECT * FROM outlets WHERE is_active = 1{$typeFilter} ORDER BY id ASC");
$outlets = $stmtOutlets->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita - Dashboard Laba-Rugi & Konsolidasi</title>
  <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
</head>
<body class="app-shell" style="overflow-y:auto;">

  <?php include __DIR__ . '/includes/navbar.php'; ?>

  <main class="page-container">
    <!-- Filter Bar Ribbon -->
    <div class="data-card" style="margin-bottom:16px;">
      <div class="data-card__header" style="padding:12px 20px;">
        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
          <span style="font-weight:700; color:var(--color-text-primary);">📍 Filter Cabang Outlet:</span>
          <?php if ($isCrossOutlet): ?>
            <select id="dashboardOutletFilter" class="form-control-native" style="width:auto; min-width:260px;" onchange="loadDashboardStats()">
              <option value="all">Semua Cabang (Konsolidasi)</option>
              <?php foreach ($outlets as $o): ?>
                <option value="<?= (int)$o['id'] ?>"><?= htmlspecialchars($o['name'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
          <?php else: ?>
            <select id="dashboardOutletFilter" class="form-control-native" style="width:auto; min-width:260px; opacity:0.85; cursor:not-allowed;" disabled>
              <?php foreach ($outlets as $o): ?>
                <?php if ((int)$o['id'] === $userOutletId): ?>
                  <option value="<?= (int)$o['id'] ?>" selected><?= htmlspecialchars($o['name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endif; ?>
              <?php endforeach; ?>
            </select>
            <span class="status-pill" style="font-size:11px;">🔒 Terkunci ke Cabang Anda</span>
          <?php endif; ?>
        </div>
        <button class="filter-pill" onclick="loadDashboardStats()">
          🔄 Segarkan Data
        </button>
      </div>
    </div>

    <!-- KPI Metric Cards (Bento Architecture) -->
    <div class="kpi-grid">
      <div class="kpi-card kpi-card--primary">
        <span class="kpi-label">Total Omzet Penjualan</span>
        <div class="kpi-value" id="dashOmzet">Rp 0</div>
        <span class="kpi-sub">📈 Real-time Multi-Outlet MySQL</span>
      </div>

      <div class="kpi-card kpi-card--danger">
        <span class="kpi-label">Total HPP (Biaya Bahan Baku)</span>
        <div class="kpi-value" id="dashHpp" style="color:var(--color-danger);">Rp 0</div>
        <span class="kpi-sub">🧮 Terkalkulasi otomatis dari BOM</span>
      </div>

      <div class="kpi-card kpi-card--success">
        <span class="kpi-label">Laba Kotor (Gross Profit)</span>
        <div class="kpi-value" id="dashProfit" style="color:var(--color-success);">Rp 0</div>
        <span class="kpi-sub" id="dashMarginPct">Margin: 0%</span>
      </div>

      <div class="kpi-card kpi-card--dark">
        <span class="kpi-label">Total Pesanan Selesai</span>
        <div class="kpi-value" id="dashTransactions">0 Order</div>
        <span class="kpi-sub">⚡ SLA Respon POS &le; 1,5s tercapai</span>
      </div>
    </div>

    <!-- Performance Comparison & Recent Orders Grid -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(480px, 1fr)); gap:20px;">
      <!-- Tabel Performa Per Cabang -->
      <section class="data-card">
        <header class="data-card__header">
          <h3>📊 Performa Omzet & Laba Per Cabang</h3>
        </header>
        <div class="table-responsive">
          <table class="native-table">
            <thead>
              <tr>
                <th>Cabang Outlet</th>
                <th>Pesanan</th>
                <th>Omzet</th>
                <th>HPP</th>
                <th>Laba Kotor</th>
              </tr>
            </thead>
            <tbody id="outletPerformanceTableBody">
              <!-- Dynamic via app.js -->
            </tbody>
          </table>
        </div>
      </section>

      <!-- Tabel Transaksi Terakhir & Pencarian Invoice -->
      <section class="data-card">
        <header class="data-card__header" style="flex-wrap:wrap; gap:10px;">
          <h3>🕒 Transaksi Penjualan Terakhir</h3>
          <form onsubmit="event.preventDefault(); loadDashboardStats();" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
            <input
              type="text"
              id="dashboardSearchInput"
              class="form-control-native"
              style="width:210px; height:32px; font-size:12px;"
              placeholder="Cari invoice / pelanggan..."
            >
            <button type="submit" id="dashboardSearchBtn" class="filter-pill" style="padding:5px 12px; font-size:12px;">
              🔍 Cari
            </button>
            <button type="button" class="filter-pill" style="padding:5px 10px; font-size:12px;" onclick="resetDashboardSearch()" title="Reset pencarian">
              ✕
            </button>
          </form>
        </header>
        <div class="table-responsive">
          <table class="native-table">
            <thead>
              <tr>
                <th>Invoice</th>
                <th>Outlet</th>
                <th>Metode</th>
                <th>Total</th>
                <th>Laba</th>
              </tr>
            </thead>
            <tbody id="recentOrdersTableBody">
              <!-- Dynamic via app.js -->
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>

  <script>
    const currentPhpUser = <?= json_encode($currentUser) ?>;
  </script>
  <script src="public/app.js?v=<?= filemtime(__DIR__ . '/public/app.js') ?>"></script>
</body>
</html>
