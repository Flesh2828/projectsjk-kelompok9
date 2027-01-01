<?php
/**
 * F07 Prediksi Restok & F11 Pusat Ekspor.
 * Halaman baru. Tautan navbar diserahkan ke PM (file navbar tidak diubah).
 */
require_once __DIR__ . '/includes/auth.php';
require_role(['owner', 'manajer_pusat', 'manajer', 'akuntan', 'staff_gudang'], 'index.php');

$currentUser = current_user();
$role = normalize_role((string)($currentUser['role'] ?? ''));
$isGlobal = in_array($role, ['owner', 'manajer_pusat', 'akuntan'], true);
$isWarehouse = $role === 'staff_gudang';
$userOutletId = !empty($currentUser['outlet_id']) ? (int)$currentUser['outlet_id'] : 0;
$serverToday = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

$db = getDb();
$typeFilter = hasOutletTypeColumn($db) ? " AND type = 'cabang'" : '';
$outletStmt = $db->query("SELECT id, name FROM outlets WHERE is_active = 1{$typeFilter} ORDER BY id ASC");
$outlets = $outletStmt->fetchAll();

$reportCards = [
    'sales_pl' => [
        'title' => 'Laba Kotor Penjualan',
        'text' => 'Omzet, HPP, laba kotor, dan margin per cabang serta rincian harian.',
    ],
    'transactions' => [
        'title' => 'Daftar Transaksi',
        'text' => 'Invoice, tanggal, cabang, kasir, metode bayar, status, diskon, dan total.',
    ],
    'inventory' => [
        'title' => 'Valuasi Inventori',
        'text' => 'SKU, bahan, satuan, stok, batas minimum, status, dan valuasi rupiah.',
    ],
    'recipes_hpp' => [
        'title' => 'Resep & HPP Menu',
        'text' => 'Bill of materials, harga jual, HPP per porsi, dan margin menu.',
    ],
    'forecast' => [
        'title' => 'Rencana Restok',
        'text' => 'Saran restok dari histori penjualan. Mengikuti filter histori, target, dan safety di tab Prediksi.',
    ],
];
$visibleReports = $isWarehouse ? ['inventory'] : array_keys($reportCards);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita — Prediksi Bahan &amp; Pusat Ekspor</title>
  <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
  <link rel="stylesheet" href="public/css/forecast-reports.css?v=<?= filemtime(__DIR__ . '/public/css/forecast-reports.css') ?>">
</head>
<body class="app-shell" style="overflow-y:auto;">
  <?php include __DIR__ . '/includes/navbar.php'; ?>

  <main class="page-container fr-page">
    <header class="fr-hero">
      <p class="fr-kicker">PERENCANAAN &amp; LAPORAN</p>
      <h1>Prediksi Bahan &amp; Pusat Ekspor</h1>
      <p>Rencana restok mingguan dihitung dari penjualan lunas, lalu laporan yang sama bisa diunduh sebagai CSV, Excel, atau halaman siap cetak.</p>
    </header>

    <section class="data-card fr-outlet-card">
      <div class="data-card__header">
        <label for="frOutlet">Filter cabang</label>
        <?php if ($isGlobal): ?>
          <select id="frOutlet" class="form-control-native">
            <option value="all">Semua Cabang (Konsolidasi)</option>
            <?php foreach ($outlets as $outlet): ?>
              <option value="<?= (int)$outlet['id'] ?>"><?= htmlspecialchars((string)$outlet['name'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <select id="frOutlet" class="form-control-native" disabled>
            <?php foreach ($outlets as $outlet): ?>
              <?php if ((int)$outlet['id'] === $userOutletId): ?>
                <option value="<?= (int)$outlet['id'] ?>" selected><?= htmlspecialchars((string)$outlet['name'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
          <span class="status-pill">Terkunci ke cabang Anda</span>
        <?php endif; ?>
      </div>
    </section>

    <div class="fr-tabs" role="tablist" aria-label="Jenis pekerjaan">
      <button type="button" class="fr-tab is-active" id="tabBtnForecast" role="tab" aria-selected="true" aria-controls="panelForecast" data-tab="forecast">Prediksi Restok</button>
      <button type="button" class="fr-tab" id="tabBtnExport" role="tab" aria-selected="false" aria-controls="panelExport" data-tab="export">Pusat Ekspor</button>
    </div>

    <section id="panelForecast" role="tabpanel" aria-labelledby="tabBtnForecast">
      <form id="forecastForm" class="data-card">
        <div class="data-card__header fr-form-head">
          <h2>Parameter prediksi</h2>
          <button type="submit" class="filter-pill">Hitung ulang</button>
        </div>
        <div class="fr-filter-grid">
          <label>
            Histori penjualan
            <select id="frLookback" class="form-control-native">
              <option value="7">7 hari</option>
              <option value="14" selected>14 hari</option>
              <option value="30">30 hari</option>
            </select>
          </label>
          <label>
            Target stok
            <select id="frTarget" class="form-control-native">
              <option value="7" selected>7 hari</option>
              <option value="14">14 hari</option>
            </select>
          </label>
          <label>
            Safety stock (%)
            <input id="frSafety" class="form-control-native" type="number" min="0" max="100" step="1" value="20">
          </label>
          <p class="fr-formula" id="frWindowLabel">Jendela pemakaian mengikuti tanggal basis data.</p>
        </div>
      </form>

      <p id="forecastStatus" class="fr-status" role="status">Menghitung rencana restok…</p>
      <div id="forecastError" class="native-alert native-alert--danger" hidden></div>

      <div class="kpi-grid">
        <article class="kpi-card kpi-card--dark">
          <span class="kpi-label">Total bahan</span>
          <div class="kpi-value" id="kpiTotal">–</div>
          <span class="kpi-sub">Baris bahan pada cakupan cabang</span>
        </article>
        <article class="kpi-card kpi-card--danger">
          <span class="kpi-label">Restok kritis</span>
          <div class="kpi-value" id="kpiCritical">–</div>
          <span class="kpi-sub">Di bawah minimum atau habis ≤ 3 hari</span>
        </article>
        <article class="kpi-card kpi-card--primary">
          <span class="kpi-label">Estimasi biaya</span>
          <div class="kpi-value" id="kpiCost">–</div>
          <span class="kpi-sub">Saran restok × harga beli</span>
        </article>
        <article class="kpi-card kpi-card--success">
          <span class="kpi-label">Tercepat habis</span>
          <div class="kpi-value" id="kpiFast">–</div>
          <span class="kpi-sub" id="kpiFastSub">Menunggu data pemakaian</span>
        </article>
      </div>

      <div class="fr-chart-grid">
        <section class="data-card">
          <header class="data-card__header"><h3>Pemakaian rata-rata harian</h3></header>
          <div class="fr-chart" id="usageChart"></div>
        </section>
        <section class="data-card">
          <header class="data-card__header"><h3 id="trendTitle">Tren harian bahan teratas</h3></header>
          <div class="fr-chart" id="trendChart"></div>
        </section>
      </div>

      <section class="data-card">
        <header class="data-card__header fr-form-head">
          <h3>Rekomendasi restok</h3>
          <?php if (!$isWarehouse): ?>
            <div class="fr-actions">
              <button type="button" class="fr-btn" data-export-type="forecast" data-export-format="xls">Excel</button>
              <button type="button" class="fr-btn fr-btn--primary" data-export-type="forecast" data-export-format="pdf_view">Cetak / PDF</button>
            </div>
          <?php else: ?>
            <span class="fr-lock-note">Ekspor rencana restok tidak tersedia untuk staf gudang.</span>
          <?php endif; ?>
        </header>
        <div class="table-responsive">
          <table class="native-table">
            <thead>
              <tr>
                <th>Cabang</th>
                <th>SKU</th>
                <th>Bahan</th>
                <th>Stok</th>
                <th>Terpakai</th>
                <th>Rata/hari</th>
                <th>Hari tersisa</th>
                <th>Saran restok</th>
                <th>Estimasi</th>
                <th>Prioritas</th>
              </tr>
            </thead>
            <tbody id="forecastTable"></tbody>
          </table>
        </div>
      </section>
    </section>

    <section id="panelExport" role="tabpanel" aria-labelledby="tabBtnExport" hidden>
      <form id="exportForm" class="data-card">
        <div class="data-card__header fr-form-head">
          <h2>Periode laporan</h2>
        </div>
        <div class="fr-presets" role="group" aria-label="Preset periode">
          <button type="button" class="filter-pill is-active" data-range="today">Hari Ini</button>
          <button type="button" class="filter-pill" data-range="7d">7 Hari</button>
          <button type="button" class="filter-pill" data-range="month">Bulan Ini</button>
          <button type="button" class="filter-pill" data-range="custom">Kustom</button>
        </div>
        <div class="fr-filter-grid fr-filter-grid--dates">
          <label>
            Dari tanggal
            <input id="frStart" class="form-control-native" type="date" value="<?= htmlspecialchars($serverToday, ENT_QUOTES, 'UTF-8') ?>" required>
          </label>
          <label>
            Sampai tanggal
            <input id="frEnd" class="form-control-native" type="date" value="<?= htmlspecialchars($serverToday, ENT_QUOTES, 'UTF-8') ?>" required>
          </label>
        </div>
      </form>

      <div id="exportError" class="native-alert native-alert--danger" hidden></div>

      <div class="fr-report-grid">
        <?php foreach ($visibleReports as $reportKey): ?>
          <?php $card = $reportCards[$reportKey]; ?>
          <article class="fr-report-card">
            <h3><?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?></h3>
            <p><?= htmlspecialchars($card['text'], ENT_QUOTES, 'UTF-8') ?></p>
            <div class="fr-actions">
              <button type="button" class="fr-btn" data-export-type="<?= htmlspecialchars($reportKey, ENT_QUOTES, 'UTF-8') ?>" data-export-format="csv">CSV</button>
              <button type="button" class="fr-btn" data-export-type="<?= htmlspecialchars($reportKey, ENT_QUOTES, 'UTF-8') ?>" data-export-format="xls">Excel</button>
              <button type="button" class="fr-btn fr-btn--primary" data-export-type="<?= htmlspecialchars($reportKey, ENT_QUOTES, 'UTF-8') ?>" data-export-format="pdf_view">Cetak / PDF</button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  </main>

  <script>
    window.KK_FORECAST = <?= json_encode([
        'serverToday' => $serverToday,
        'role' => $role,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="public/js/forecast-reports.js?v=<?= filemtime(__DIR__ . '/public/js/forecast-reports.js') ?>"></script>
</body>
</html>
