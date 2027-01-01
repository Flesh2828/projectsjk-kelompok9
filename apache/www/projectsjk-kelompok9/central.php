<?php
/**
 * Command Center Operasional Pusat (Head Office / HQ) & Distribusi Stok
 * KopiKita - PHP Native 8.x, HTML5, Pure CSS3, Vanilla JS
 */
require_once __DIR__ . '/includes/auth.php';
require_role(['owner', 'manajer_pusat', 'gudang_pusat', 'akuntan', 'manajer', 'staff_gudang'], 'index.php');

$currentUser = current_user();
$role = normalize_role((string)($currentUser['role'] ?? ''));
$roleLabel = get_role_label($role);

$isOwner = ($role === 'owner');
$isManajerPusat = ($role === 'manajer_pusat');
$isGudangPusat = ($role === 'gudang_pusat');
$isAkuntan = ($role === 'akuntan');
$isBranchRole = in_array($role, ['manajer', 'staff_gudang'], true);

$canViewOverview = in_array($role, ['owner', 'manajer_pusat', 'gudang_pusat', 'akuntan'], true);
$canViewHqStock = $canViewOverview;
$canManageHq = in_array($role, ['owner', 'manajer_pusat', 'gudang_pusat'], true);
$canViewFinance = in_array($role, ['owner', 'manajer_pusat', 'akuntan'], true);
$canViewMaster = in_array($role, ['owner', 'manajer_pusat', 'akuntan'], true);
$canManageStaff = in_array($role, ['owner', 'manajer_pusat'], true);
$canRequestRestock = in_array($role, ['owner', 'manajer_pusat', 'gudang_pusat', 'manajer', 'staff_gudang'], true);
$canReceiveTransfer = in_array($role, ['owner', 'manajer_pusat', 'manajer', 'staff_gudang'], true);

$db = getDb();
$hasTypeCol = hasOutletTypeColumn($db);
$schemaReady = false;
if ($hasTypeCol) {
    $stmtSchema = $db->query("
        SELECT 1
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'stock_transfers'
        LIMIT 1
    ");
    $schemaReady = (bool)$stmtSchema->fetchColumn();
}

$branches = [];
$hqOutlet = null;
if ($hasTypeCol) {
    $branches = $db->query("SELECT id, code, name, address, phone FROM outlets WHERE is_active = 1 AND type = 'cabang' ORDER BY id ASC")->fetchAll();
    $hqOutlet = $db->query("SELECT id, code, name, address, phone FROM outlets WHERE is_active = 1 AND type = 'pusat' ORDER BY id ASC LIMIT 1")->fetch() ?: null;
} else {
    $branches = $db->query('SELECT id, code, name, address, phone FROM outlets WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
}

$requestedTab = trim((string)($_GET['tab'] ?? ''));
$allowedTabs = ['transfers'];
if ($canViewOverview) {
    array_unshift($allowedTabs, 'overview');
}
if ($canViewHqStock) {
    $allowedTabs[] = 'hq_stock';
}
if ($canViewMaster) {
    $allowedTabs[] = 'master';
}

$defaultTab = $canViewOverview ? 'overview' : 'transfers';
$initialTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : $defaultTab;

$centralConfig = [
    'userId' => (int)($currentUser['id'] ?? 0),
    'role' => $role,
    'roleLabel' => $roleLabel,
    'outletId' => !empty($currentUser['outlet_id']) ? (int)$currentUser['outlet_id'] : null,
    'outletName' => (string)($currentUser['outlet_name'] ?? ''),
    'isOwner' => $isOwner,
    'isManajerPusat' => $isManajerPusat,
    'isGudangPusat' => $isGudangPusat,
    'isAkuntan' => $isAkuntan,
    'isBranchRole' => $isBranchRole,
    'canViewOverview' => $canViewOverview,
    'canViewHqStock' => $canViewHqStock,
    'canManageHq' => $canManageHq,
    'canViewFinance' => $canViewFinance,
    'canViewMaster' => $canViewMaster,
    'canManageStaff' => $canManageStaff,
    'canRequestRestock' => $canRequestRestock,
    'canReceiveTransfer' => $canReceiveTransfer,
    'initialTab' => $initialTab,
    'schemaReady' => $schemaReady,
    'branches' => $branches,
    'hqOutlet' => $hqOutlet,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita — Pusat &amp; Distribusi (Head Office)</title>
  <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
  <link rel="stylesheet" href="public/css/central.css?v=<?= filemtime(__DIR__ . '/public/css/central.css') ?>">
</head>
<body class="app-shell central-shell">

  <?php include __DIR__ . '/includes/navbar.php'; ?>

  <main class="page-container central-page">
    <!-- Hero Header -->
    <header class="central-hero">
      <div class="central-hero__info">
        <span class="central-eyebrow">
          <?= $isBranchRole ? 'Permintaan Restok Cabang' : 'Head Office · Gudang Pusat &amp; Distribusi' ?>
        </span>
        <h1>
          <?= $isBranchRole ? 'Request Restok ke Gudang Pusat' : 'KopiKita HQ — Pusat &amp; Distribusi' ?>
        </h1>
        <p>
          <?php if ($isBranchRole): ?>
            Ajukan permintaan restok bahan baku dari <strong><?= htmlspecialchars((string)($currentUser['outlet_name'] ?? 'Cabang Anda'), ENT_QUOTES, 'UTF-8') ?></strong> ke KopiKita HQ, pantau pengiriman, dan konfirmasi barang diterima.
          <?php elseif ($isAkuntan): ?>
            Mode <strong>Read-Only</strong>: pantau valuasi stok Gudang Pusat, pergerakan distribusi cabang, dan master unit tanpa mengubah data.
          <?php else: ?>
            Kelola stok induk Gudang Pusat, distribusi bahan baku lintas cabang, dan koordinasi operasional ritel dari satu Command Center.
          <?php endif; ?>
        </p>
      </div>
      <div class="central-hero__meta">
        <span class="central-unit-chip">
          <?= htmlspecialchars($hqOutlet ? (string)$hqOutlet['name'] : 'KopiKita HQ (Pusat)', ENT_QUOTES, 'UTF-8') ?>
        </span>
        <span class="central-role-chip"><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </header>

    <?php if (!$schemaReady): ?>
      <div class="native-alert native-alert--danger" role="alert">
        <span>⚠️</span>
        <span>
          Migrasi database <code>database/migrations/03_central_hq.sql</code> belum dijalankan pada database <code>kopikita</code>.
          Silakan impor file migrasi tersebut ke container <code>dbserver</code> terlebih dahulu.
        </span>
      </div>
    <?php endif; ?>

    <!-- Global Feedback Banner -->
    <div id="centralBanner" class="central-banner" role="status" aria-live="polite" hidden></div>

    <!-- Navigation Tabs -->
    <nav class="central-tabs" role="tablist" aria-label="Menu Pusat &amp; Distribusi">
      <?php if ($canViewOverview): ?>
        <button type="button" class="central-tab <?= $initialTab === 'overview' ? 'is-active' : '' ?>" role="tab" data-tab="overview">
          🏢 Ringkasan Pusat
        </button>
      <?php endif; ?>
      <?php if ($canViewHqStock): ?>
        <button type="button" class="central-tab <?= $initialTab === 'hq_stock' ? 'is-active' : '' ?>" role="tab" data-tab="hq_stock">
          📦 Inventaris Gudang Pusat
        </button>
      <?php endif; ?>
      <button type="button" class="central-tab <?= $initialTab === 'transfers' ? 'is-active' : '' ?>" role="tab" data-tab="transfers">
        🚚 Distribusi &amp; Request Restok
        <span class="central-tab-badge" id="tabBadgePending" hidden>0</span>
      </button>
      <?php if ($canViewMaster): ?>
        <button type="button" class="central-tab <?= $initialTab === 'master' ? 'is-active' : '' ?>" role="tab" data-tab="master">
          👥 Master Cabang &amp; Akun
        </button>
      <?php endif; ?>
    </nav>

    <!-- =================================================================
         TAB 1: RINGKASAN PUSAT (COMMAND CENTER)
         ================================================================= -->
    <?php if ($canViewOverview): ?>
      <section class="central-panel <?= $initialTab === 'overview' ? 'is-active' : '' ?>" id="panel-overview" role="tabpanel">
        <div class="kpi-grid central-kpi-grid">
          <article class="kpi-card kpi-card--primary">
            <span class="kpi-label">Valuasi Stok Gudang Pusat</span>
            <div class="kpi-value" id="kpiHqValuation">Rp 0</div>
            <span class="kpi-sub" id="kpiHqSkus">0 SKU bahan aktif di HQ</span>
          </article>

          <article class="kpi-card kpi-card--warning-accent">
            <span class="kpi-label">Request Menunggu Approval</span>
            <div class="kpi-value" id="kpiRequestedCount" style="color:var(--color-warning);">0</div>
            <span class="kpi-sub">Permintaan restok baru dari cabang</span>
          </article>

          <article class="kpi-card kpi-card--info-accent">
            <span class="kpi-label">Pengiriman Dalam Perjalanan</span>
            <div class="kpi-value" id="kpiInTransitCount" style="color:var(--color-info);">0</div>
            <span class="kpi-sub">Menunggu konfirmasi terima cabang</span>
          </article>

          <article class="kpi-card kpi-card--danger">
            <span class="kpi-label">Total Bahan Kritis Cabang</span>
            <div class="kpi-value" id="kpiBranchCritical" style="color:var(--color-danger);">0</div>
            <span class="kpi-sub">Akumulasi seluruh cabang ritel aktif</span>
          </article>
        </div>

        <section class="data-card">
          <header class="data-card__header central-card-header">
            <div>
              <h2>📍 Matriks Status Operasional Cabang Ritel</h2>
              <p class="central-card-sub">
                Hanya menampilkan unit bertipe <code>cabang</code> (KopiKita HQ tidak dihitung sebagai cabang penjualan).
              </p>
            </div>
            <button type="button" class="filter-pill" id="btnRefreshOverview">🔄 Segarkan Data</button>
          </header>
          <div class="table-responsive">
            <table class="native-table central-table">
              <thead>
                <tr>
                  <th>Cabang Ritel</th>
                  <?php if ($canViewFinance): ?>
                    <th>Omzet Hari Ini</th>
                    <th>Transaksi Hari Ini</th>
                    <th>Total Omzet</th>
                  <?php endif; ?>
                  <th>Stok Kritis</th>
                  <th>Request Pending</th>
                  <th>Dalam Kirim</th>
                  <th>Aksi Cepat</th>
                </tr>
              </thead>
              <tbody id="overviewBranchesBody">
                <tr><td colspan="<?= $canViewFinance ? 8 : 5 ?>" class="central-empty">Memuat ringkasan cabang...</td></tr>
              </tbody>
            </table>
          </div>
        </section>
      </section>
    <?php endif; ?>

    <!-- =================================================================
         TAB 2: INVENTARIS GUDANG PUSAT
         ================================================================= -->
    <?php if ($canViewHqStock): ?>
      <section class="central-panel <?= $initialTab === 'hq_stock' ? 'is-active' : '' ?>" id="panel-hq_stock" role="tabpanel">
        <section class="data-card" style="margin-bottom:20px;">
          <header class="data-card__header central-card-header">
            <div>
              <h2>📦 Stok Induk Gudang Pusat &amp; Perbandingan Cabang</h2>
              <p class="central-card-sub">Pantau stok HQ berdampingan dengan saldo setiap cabang untuk deteksi dini kebutuhan restok.</p>
            </div>
            <div class="central-toolbar-actions">
              <?php if ($canManageHq): ?>
                <button type="button" class="btn-checkout-primary central-btn-sm" id="btnOpenSupplierIn">
                  ➕ Barang Masuk (Supplier)
                </button>
                <button type="button" class="filter-pill central-btn-accent" id="btnOpenHqAdjust">
                  ⚖️ Sesuaikan Stok HQ
                </button>
              <?php endif; ?>
              <button type="button" class="filter-pill" id="btnRefreshHqStock">🔄 Segarkan</button>
            </div>
          </header>
          <div class="table-responsive">
            <table class="native-table central-table">
              <thead id="hqStockThead">
                <tr>
                  <th>SKU</th>
                  <th>Nama Bahan Baku</th>
                  <th>Harga / Unit</th>
                  <th>Stok HQ</th>
                  <th>Valuasi HQ</th>
                  <th>Batas Min</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody id="hqStockTbody">
                <tr><td colspan="7" class="central-empty">Memuat inventaris Gudang Pusat...</td></tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="data-card">
          <header class="data-card__header central-card-header">
            <div>
              <h2>🧾 Riwayat Mutasi Stok Gudang Pusat</h2>
              <p class="central-card-sub">Log barang masuk supplier, penyesuaian opname HQ, dan pengiriman keluar ke cabang.</p>
            </div>
            <div class="central-toolbar-actions">
              <select id="hqLogTypeFilter" class="form-control-native central-select-sm" aria-label="Filter tipe mutasi">
                <option value="all">Semua Tipe</option>
                <option value="supplier_in">Barang Masuk Supplier</option>
                <option value="transfer_out">Pengiriman ke Cabang</option>
                <option value="opname_adjust">Penyesuaian Opname</option>
                <option value="transfer_return">Retur Transfer</option>
              </select>
              <button type="button" class="filter-pill" id="btnRefreshHqLogs">🔄 Muat Ulang</button>
            </div>
          </header>
          <div class="table-responsive">
            <table class="native-table central-table">
              <thead>
                <tr>
                  <th>Waktu</th>
                  <th>Tipe</th>
                  <th>Bahan Baku</th>
                  <th>Perubahan</th>
                  <th>Stok Sebelum → Sesudah</th>
                  <th>Ref</th>
                  <th>Petugas</th>
                  <th>Catatan</th>
                </tr>
              </thead>
              <tbody id="hqLogsTbody">
                <tr><td colspan="8" class="central-empty">Memuat riwayat mutasi HQ...</td></tr>
              </tbody>
            </table>
          </div>
        </section>
      </section>
    <?php endif; ?>

    <!-- =================================================================
         TAB 3: DISTRIBUSI & REQUEST RESTOK
         ================================================================= -->
    <section class="central-panel <?= $initialTab === 'transfers' ? 'is-active' : '' ?>" id="panel-transfers" role="tabpanel">
      <section class="data-card">
        <header class="data-card__header central-card-header">
          <div>
            <h2>🚚 Distribusi &amp; Permintaan Restok Pusat ↔ Cabang</h2>
            <p class="central-card-sub">
              Seluruh pemotongan stok HQ dan penambahan stok cabang dijalankan secara atomik dengan transaksi basis data.
            </p>
          </div>
          <div class="central-toolbar-actions">
            <?php if ($canRequestRestock): ?>
              <button type="button" class="btn-checkout-primary central-btn-sm" id="btnOpenRequestModal">
                ➕ Ajukan Permintaan Restok
              </button>
            <?php endif; ?>
            <?php if ($canManageHq): ?>
              <button type="button" class="filter-pill central-btn-accent" id="btnOpenDirectDispatchModal">
                🚚 Kirim Stok Langsung
              </button>
            <?php endif; ?>
          </div>
        </header>

        <div class="central-filter-bar">
          <div class="central-status-pills" id="transferStatusPills">
            <button type="button" class="filter-pill active" data-status="all">Semua</button>
            <button type="button" class="filter-pill" data-status="requested">Menunggu Approval</button>
            <button type="button" class="filter-pill" data-status="in_transit">Dalam Pengiriman</button>
            <button type="button" class="filter-pill" data-status="received">Diterima</button>
            <button type="button" class="filter-pill" data-status="rejected">Ditolak</button>
            <button type="button" class="filter-pill" data-status="cancelled">Dibatalkan</button>
          </div>

          <div class="central-filter-right">
            <?php if (!$isBranchRole): ?>
              <select id="transferOutletFilter" class="form-control-native central-select-sm" aria-label="Filter cabang tujuan">
                <option value="all">Semua Cabang</option>
                <?php foreach ($branches as $b): ?>
                  <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars((string)$b['name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <button type="button" class="filter-pill" id="btnRefreshTransfers">🔄 Segarkan</button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="native-table central-table">
            <thead>
              <tr>
                <th>Kode Transfer</th>
                <th>Rute</th>
                <th>Ringkasan Item</th>
                <th>Status</th>
                <th>Pemohon / Tanggal</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody id="transfersTbody">
              <tr><td colspan="6" class="central-empty">Memuat daftar distribusi stok...</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </section>

    <!-- =================================================================
         TAB 4: MASTER CABANG & AKUN
         ================================================================= -->
    <?php if ($canViewMaster): ?>
      <section class="central-panel <?= $initialTab === 'master' ? 'is-active' : '' ?>" id="panel-master" role="tabpanel">
        <div class="central-units-grid" id="masterUnitsGrid">
          <!-- Diisi dinamis: HQ terpisah dari 3 cabang ritel -->
        </div>

        <section class="data-card">
          <header class="data-card__header central-card-header">
            <div>
              <h2>👥 Daftar Akun Staf per Unit</h2>
              <p class="central-card-sub">
                <?php if ($isOwner): ?>
                  Akses penuh Owner: kelola seluruh akun Pusat dan cabang ritel.
                <?php elseif ($isManajerPusat): ?>
                  Batasan Manajer Pusat: hanya dapat menambah &amp; mengelola akun staf cabang (Manajer, Kasir, Barista, Staf Gudang).
                <?php else: ?>
                  Mode Read-Only untuk Akuntan.
                <?php endif; ?>
              </p>
            </div>
            <div class="central-toolbar-actions">
              <select id="staffUnitFilter" class="form-control-native central-select-sm" aria-label="Filter unit staf">
                <option value="all">Semua Unit</option>
              </select>
              <?php if ($canManageStaff): ?>
                <button type="button" class="btn-checkout-primary central-btn-sm" id="btnOpenCreateStaff">
                  ➕ Tambah Akun Staf
                </button>
              <?php endif; ?>
            </div>
          </header>
          <div class="table-responsive">
            <table class="native-table central-table">
              <thead>
                <tr>
                  <th>Username</th>
                  <th>Nama Lengkap</th>
                  <th>Peran</th>
                  <th>Unit / Cabang</th>
                  <th>Status</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody id="masterStaffTbody">
                <tr><td colspan="6" class="central-empty">Memuat daftar akun staf...</td></tr>
              </tbody>
            </table>
          </div>
        </section>
      </section>
    <?php endif; ?>
  </main>

  <!-- ===================================================================
       MODAL: BARANG MASUK SUPPLIER / SESUAIKAN STOK HQ
       =================================================================== -->
  <div class="native-modal" id="hqAdjustModal">
    <div class="native-modal-backdrop" onclick="closeModal('hqAdjustModal')"></div>
    <div class="native-modal-dialog">
      <header class="native-modal-header">
        <h3 id="hqAdjustModalTitle">➕ Barang Masuk Supplier (HQ)</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('hqAdjustModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <form id="hqAdjustForm" class="central-form">
          <input type="hidden" id="hqAdjustMode" value="supplier_in">
          <div class="form-group-custom">
            <label for="hqAdjustIngredient">Bahan Baku *</label>
            <select id="hqAdjustIngredient" class="form-control-native" required></select>
            <small class="central-field-hint" id="hqAdjustCurrentInfo">Stok HQ saat ini: -</small>
          </div>

          <div class="central-form-row" id="hqSupplierQtyRow">
            <div class="form-group-custom">
              <label for="hqAdjustQty">Jumlah Masuk (<span id="hqAdjustUnitLabel">unit</span>) *</label>
              <input type="number" id="hqAdjustQty" class="form-control-native" min="0.01" step="any" placeholder="Contoh: 5000">
            </div>
            <div class="form-group-custom">
              <label for="hqAdjustNewCost">Harga Beli Baru / Unit (Opsional)</label>
              <input type="number" id="hqAdjustNewCost" class="form-control-native" min="0.01" step="any" placeholder="Kosongkan bila tetap">
            </div>
          </div>

          <div class="form-group-custom" id="hqOpnameStockRow" hidden>
            <label for="hqAdjustNewStock">Stok Fisik Riil HQ (<span id="hqAdjustOpnameUnitLabel">unit</span>) *</label>
            <input type="number" id="hqAdjustNewStock" class="form-control-native" min="0" step="any" placeholder="Contoh: 12000">
          </div>

          <div class="form-group-custom">
            <label for="hqAdjustRef">No. PO / Referensi (Opsional)</label>
            <input type="text" id="hqAdjustRef" class="form-control-native" placeholder="Contoh: PO-SUP-20261230-01">
          </div>

          <div class="form-group-custom">
            <label for="hqAdjustNotes">Catatan *</label>
            <input type="text" id="hqAdjustNotes" class="form-control-native" placeholder="Keterangan penerimaan / hasil opname">
          </div>
        </form>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('hqAdjustModal')">Batal</button>
        <button type="button" class="btn-checkout-primary central-btn-sm" id="btnSubmitHqAdjust">💾 Simpan Mutasi HQ</button>
      </footer>
    </div>
  </div>

  <!-- ===================================================================
       MODAL: REQUEST RESTOK / KIRIM STOK LANGSUNG
       =================================================================== -->
  <div class="native-modal" id="transferCreateModal">
    <div class="native-modal-backdrop" onclick="closeModal('transferCreateModal')"></div>
    <div class="native-modal-dialog native-modal-dialog--lg">
      <header class="native-modal-header">
        <h3 id="transferCreateTitle">➕ Ajukan Permintaan Restok</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('transferCreateModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <form id="transferCreateForm" class="central-form">
          <input type="hidden" id="transferCreateMode" value="request">
          <div class="central-form-row">
            <div class="form-group-custom">
              <label for="transferTargetBranch">Cabang Tujuan *</label>
              <select id="transferTargetBranch" class="form-control-native" <?= $isBranchRole ? 'disabled' : '' ?>>
                <?php foreach ($branches as $b): ?>
                  <option value="<?= (int)$b['id'] ?>" <?= ($isBranchRole && (int)$b['id'] === (int)($currentUser['outlet_id'] ?? 0)) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)$b['name'], ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group-custom">
              <label for="transferCreateNotes">Catatan Permintaan / Pengiriman</label>
              <input type="text" id="transferCreateNotes" class="form-control-native" placeholder="Contoh: Restok rutin akhir pekan">
            </div>
          </div>

          <div class="central-items-toolbar">
            <strong>Daftar Bahan Baku</strong>
            <div class="central-toolbar-actions">
              <button type="button" class="filter-pill central-btn-accent" id="btnAutofillCritical">
                ⚡ Ambil Bahan Kritis Cabang
              </button>
              <button type="button" class="filter-pill" id="btnAddTransferItemRow">
                ➕ Tambah Baris
              </button>
            </div>
          </div>

          <div class="central-item-rows" id="transferItemRows">
            <!-- Baris dinamis via central.js -->
          </div>
          <small class="central-field-hint" id="transferCreateHint"></small>
        </form>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('transferCreateModal')">Batal</button>
        <button type="button" class="btn-checkout-primary central-btn-sm" id="btnSubmitTransferCreate">Kirim</button>
      </footer>
    </div>
  </div>

  <!-- ===================================================================
       MODAL: SETUJUI & KIRIM (APPROVE DISPATCH)
       =================================================================== -->
  <div class="native-modal" id="dispatchModal">
    <div class="native-modal-backdrop" onclick="closeModal('dispatchModal')"></div>
    <div class="native-modal-dialog native-modal-dialog--lg">
      <header class="native-modal-header">
        <h3>🚚 Setujui &amp; Kirim Transfer Stok</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('dispatchModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <input type="hidden" id="dispatchTransferId" value="0">
        <div class="central-modal-summary" id="dispatchSummary"></div>
        <div class="table-responsive">
          <table class="native-table central-table">
            <thead>
              <tr>
                <th>Bahan Baku</th>
                <th>Diminta</th>
                <th>Stok HQ Tersedia</th>
                <th>Jumlah Dikirim *</th>
              </tr>
            </thead>
            <tbody id="dispatchItemsTbody"></tbody>
          </table>
        </div>
        <div class="form-group-custom" style="margin-top:12px;">
          <label for="dispatchNotes">Catatan Pengiriman (Opsional)</label>
          <input type="text" id="dispatchNotes" class="form-control-native" placeholder="Contoh: Dikirim via kurir internal pukul 14:00">
        </div>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('dispatchModal')">Batal</button>
        <button type="button" class="btn-checkout-primary central-btn-sm" id="btnSubmitDispatch">✅ Potong Stok HQ &amp; Kirim</button>
      </footer>
    </div>
  </div>

  <!-- ===================================================================
       MODAL: KONFIRMASI BARANG DITERIMA (CABANG)
       =================================================================== -->
  <div class="native-modal" id="receiveModal">
    <div class="native-modal-backdrop" onclick="closeModal('receiveModal')"></div>
    <div class="native-modal-dialog native-modal-dialog--lg">
      <header class="native-modal-header">
        <h3>✅ Konfirmasi Barang Diterima</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('receiveModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <input type="hidden" id="receiveTransferId" value="0">
        <div class="central-modal-summary" id="receiveSummary"></div>
        <div class="table-responsive">
          <table class="native-table central-table">
            <thead>
              <tr>
                <th>Bahan Baku</th>
                <th>Dikirim HQ</th>
                <th>Diterima Riil *</th>
                <th>Catatan Selisih / Kondisi</th>
              </tr>
            </thead>
            <tbody id="receiveItemsTbody"></tbody>
          </table>
        </div>
        <div class="form-group-custom" style="margin-top:12px;">
          <label for="receiveNotes">Catatan Penerimaan Umum (Opsional)</label>
          <input type="text" id="receiveNotes" class="form-control-native" placeholder="Contoh: Semua dus tersegel baik">
        </div>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('receiveModal')">Batal</button>
        <button type="button" class="btn-checkout-primary central-btn-sm" id="btnSubmitReceive">📥 Konfirmasi &amp; Tambah Stok Cabang</button>
      </footer>
    </div>
  </div>

  <!-- ===================================================================
       MODAL: TOLAK PERMINTAAN RESTOK
       =================================================================== -->
  <div class="native-modal" id="rejectModal">
    <div class="native-modal-backdrop" onclick="closeModal('rejectModal')"></div>
    <div class="native-modal-dialog native-modal-dialog--sm">
      <header class="native-modal-header">
        <h3>❌ Tolak Permintaan Restok</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('rejectModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <input type="hidden" id="rejectTransferId" value="0">
        <p class="central-modal-text" id="rejectTransferText"></p>
        <div class="form-group-custom">
          <label for="rejectReasonInput">Alasan Penolakan (Wajib) *</label>
          <textarea id="rejectReasonInput" class="form-control-native central-textarea" rows="3" placeholder="Jelaskan alasan penolakan permintaan ini..."></textarea>
        </div>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('rejectModal')">Batal</button>
        <button type="button" class="filter-pill central-btn-danger" id="btnSubmitReject">Tolak Permintaan</button>
      </footer>
    </div>
  </div>

  <!-- ===================================================================
       MODAL: DETAIL TRANSFER
       =================================================================== -->
  <div class="native-modal" id="detailModal">
    <div class="native-modal-backdrop" onclick="closeModal('detailModal')"></div>
    <div class="native-modal-dialog native-modal-dialog--lg">
      <header class="native-modal-header">
        <h3 id="detailModalTitle">Detail Transfer Stok</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('detailModal')">&times;</button>
      </header>
      <div class="native-modal-body" id="detailModalBody"></div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('detailModal')">Tutup</button>
      </footer>
    </div>
  </div>

  <!-- ===================================================================
       MODAL: TAMBAH AKUN STAF BARU
       =================================================================== -->
  <div class="native-modal" id="createStaffModal">
    <div class="native-modal-backdrop" onclick="closeModal('createStaffModal')"></div>
    <div class="native-modal-dialog">
      <header class="native-modal-header">
        <h3>➕ Tambah Akun Staf Baru</h3>
        <button type="button" class="btn-close-modal" onclick="closeModal('createStaffModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <form id="createStaffForm" class="central-form">
          <div class="central-form-row">
            <div class="form-group-custom">
              <label for="staffUsername">Username *</label>
              <input type="text" id="staffUsername" class="form-control-native" placeholder="mis. kasir_kaliurang2" required>
            </div>
            <div class="form-group-custom">
              <label for="staffPassword">Password Awal *</label>
              <input type="password" id="staffPassword" class="form-control-native" placeholder="Minimal 6 karakter" minlength="6" required>
            </div>
          </div>
          <div class="form-group-custom">
            <label for="staffFullName">Nama Lengkap *</label>
            <input type="text" id="staffFullName" class="form-control-native" placeholder="Nama lengkap karyawan" required>
          </div>
          <div class="central-form-row">
            <div class="form-group-custom">
              <label for="staffRole">Peran (Role) *</label>
              <select id="staffRole" class="form-control-native" required></select>
            </div>
            <div class="form-group-custom" id="staffOutletGroup">
              <label for="staffOutletId">Unit / Cabang *</label>
              <select id="staffOutletId" class="form-control-native"></select>
            </div>
          </div>
        </form>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('createStaffModal')">Batal</button>
        <button type="button" class="btn-checkout-primary central-btn-sm" id="btnSubmitCreateStaff">💾 Buat Akun</button>
      </footer>
    </div>
  </div>

  <script>
    window.CENTRAL_CONFIG = <?= json_encode($centralConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="public/js/central.js?v=<?= filemtime(__DIR__ . '/public/js/central.js') ?>"></script>
</body>
</html>
