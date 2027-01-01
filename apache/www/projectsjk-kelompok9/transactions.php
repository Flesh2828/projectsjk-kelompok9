<?php
/**
 * Halaman Riwayat Transaksi Multi-Outlet KopiKita
 * RBAC:
 * - kasir, barista, manajer : hanya melihat transaksi cabang sendiri (outlet_id sesi).
 * - owner, akuntan          : melihat seluruh 3 cabang + filter dropdown cabang.
 * - staff_gudang            : ditolak & diarahkan ke inventory.php.
 */
require_once __DIR__ . '/includes/auth.php';
require_role(['kasir', 'barista', 'manajer', 'manajer_pusat', 'owner', 'akuntan'], 'index.php');

$currentUser = current_user();
$canonicalRole = normalize_role((string)$currentUser['role']);
$roleLabel = get_role_label($canonicalRole);
$isGlobalRole = has_role(['owner', 'manajer_pusat', 'akuntan']);
$userOutletId = isset($currentUser['outlet_id']) ? (int)$currentUser['outlet_id'] : 0;

$db = getDb();
$outlets = [];
$activeOutletName = 'Semua Cabang (Konsolidasi)';

if ($isGlobalRole) {
    $typeFilter = hasOutletTypeColumn($db) ? " AND type = 'cabang'" : '';
    $stmtOutlets = $db->query("SELECT id, code, name FROM outlets WHERE is_active = 1{$typeFilter} ORDER BY id ASC");
    $outlets = $stmtOutlets->fetchAll();
} else {
    if ($userOutletId <= 0) {
        $_SESSION['flash_error'] = 'Akun Anda belum terhubung ke cabang manapun (outlet_id kosong).';
        header('Location: index.php');
        exit;
    }
    $stmtOutlet = $db->prepare('SELECT id, code, name FROM outlets WHERE id = ? LIMIT 1');
    $stmtOutlet->execute([$userOutletId]);
    $rowOutlet = $stmtOutlet->fetch();
    $activeOutletName = $rowOutlet ? (string)$rowOutlet['name'] : ((string)($currentUser['outlet_name'] ?? 'Cabang #' . $userOutletId));
}

$pageConfig = [
    'role' => $canonicalRole,
    'role_label' => $roleLabel,
    'is_global' => $isGlobalRole,
    'outlet_id' => $isGlobalRole ? null : $userOutletId,
    'outlet_name' => $activeOutletName,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita - Riwayat Transaksi</title>
  <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
  <link rel="stylesheet" href="public/css/qris-history.css?v=<?= filemtime(__DIR__ . '/public/css/qris-history.css') ?>">
</head>
<body class="app-shell" style="overflow-y:auto;">

  <?php include __DIR__ . '/includes/navbar.php'; ?>

  <main class="page-container" style="width:100%;">
    <div class="history-page-header">
      <div>
        <h1>📜 Riwayat Transaksi KopiKita</h1>
        <p>
          Cakupan data:
          <?php if ($isGlobalRole): ?>
            <strong>Semua Cabang (Konsolidasi)</strong> &bull; Peran <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?>
          <?php else: ?>
            <strong><?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?></strong> &bull; Peran <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?>
          <?php endif; ?>
        </p>
      </div>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php if (has_role(['kasir', 'barista'])): ?>
          <a href="pos.php" class="btn-kk-search" style="text-decoration:none;">
            🧾 Kembali ke POS Kasir
          </a>
        <?php endif; ?>
        <?php if (can_access_page('dashboard.php', $currentUser)): ?>
          <a href="dashboard.php" class="btn-kk-secondary" style="text-decoration:none;">
            📊 Dashboard Laba-Rugi
          </a>
        <?php endif; ?>
      </div>
    </div>

    <div id="historySchemaNotice" class="native-alert native-alert--warning" style="display:none;">
      <span>ℹ️</span>
      <span>Mode kompatibilitas aktif: kolom <code>payment_status</code> &amp; <code>qris_reference</code> belum ditambahkan pada tabel <code>transactions</code>. Jalankan perintah <code>ALTER TABLE</code> sementara sebelum merge untuk penyimpanan kolom penuh.</span>
    </div>

    <!-- KPI Ringkasan -->
    <section class="kpi-grid" aria-label="Ringkasan transaksi">
      <div class="kpi-card kpi-card--dark">
        <span class="kpi-label">Total Transaksi</span>
        <div class="kpi-value" id="histTotalCount">0</div>
        <span class="kpi-sub" id="histPaidCountSub">0 transaksi lunas (paid)</span>
      </div>

      <div class="kpi-card kpi-card--success">
        <span class="kpi-label">Total Omzet Cash (Tunai)</span>
        <div class="kpi-value" id="histCashOmzet" style="color:var(--color-success);">Rp 0</div>
        <span class="kpi-sub" id="histCashCountSub">0 transaksi tunai lunas</span>
      </div>

      <div class="kpi-card kpi-card--primary">
        <span class="kpi-label">Total Omzet QRIS Sandbox</span>
        <div class="kpi-value" id="histQrisOmzet" style="color:var(--color-info);">Rp 0</div>
        <span class="kpi-sub" id="histQrisCountSub">0 transaksi QRIS lunas</span>
      </div>

      <div class="kpi-card kpi-card--primary">
        <span class="kpi-label">Total Omzet Gabungan</span>
        <div class="kpi-value" id="histTotalOmzet" style="color:var(--color-primary);">Rp 0</div>
        <span class="kpi-sub" id="histGrossProfitSub">Laba kotor: Rp 0</span>
      </div>
    </section>

    <!-- Data Card: Pencarian, Filter & Tabel -->
    <section class="data-card">
      <header class="data-card__header" style="flex-wrap:wrap; gap:10px;">
        <h2 id="historyTableHeading">📋 Daftar Transaksi</h2>
        <span class="pos-branch-badge">
          📍 <?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?>
        </span>
      </header>

      <form id="historyFilterForm" class="history-filter-form" role="search" aria-label="Cari dan filter riwayat transaksi">
        <div class="history-search-bar">
          <input
            type="text"
            id="historySearchInput"
            class="form-control-native"
            placeholder="Cari No. Invoice, Nama/No. HP Member, Nama Kasir, atau Kode Ref QRIS..."
            autocomplete="off"
          >
          <button type="submit" id="btnHistorySearch" class="btn-kk-search" style="height:38px;">
            🔍 Search
          </button>
          <button type="button" id="btnHistoryReset" class="btn-kk-secondary" style="height:38px;">
            🔄 Reset
          </button>
          <button type="button" id="btnHistoryShowAll" class="filter-pill" style="height:38px;">
            📋 Tampilkan Semua
          </button>
        </div>

        <div class="history-filters-grid">
          <div class="history-filter-field">
            <label for="historyOutletFilter">Cabang Outlet</label>
            <?php if ($isGlobalRole): ?>
              <select id="historyOutletFilter" class="form-control-native">
                <option value="all">Semua Cabang (3 Outlet)</option>
                <?php foreach ($outlets as $o): ?>
                  <option value="<?= (int)$o['id'] ?>">
                    <?= htmlspecialchars((string)$o['name'], ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="text" class="form-control-native" value="<?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?>" readonly disabled>
            <?php endif; ?>
          </div>

          <div class="history-filter-field">
            <label for="historyMethodFilter">Metode Bayar</label>
            <select id="historyMethodFilter" class="form-control-native">
              <option value="all">Semua Metode</option>
              <option value="cash">Cash (Tunai)</option>
              <option value="qris_sandbox">QRIS Sandbox</option>
            </select>
          </div>

          <div class="history-filter-field">
            <label for="historyStatusFilter">Status Bayar</label>
            <select id="historyStatusFilter" class="form-control-native">
              <option value="all">Semua Status</option>
              <option value="paid">Paid (Lunas)</option>
              <option value="pending">Pending (Menunggu)</option>
              <option value="expired">Expired (Kedaluwarsa)</option>
              <option value="cancelled">Cancelled (Batal)</option>
            </select>
          </div>

          <div class="history-filter-field">
            <label for="historyDateFrom">Dari Tanggal</label>
            <input type="date" id="historyDateFrom" class="form-control-native">
          </div>

          <div class="history-filter-field">
            <label for="historyDateTo">Sampai Tanggal</label>
            <input type="date" id="historyDateTo" class="form-control-native">
          </div>
        </div>
      </form>

      <div class="history-toolbar-meta">
        <span id="historyResultMeta">Memuat data transaksi...</span>
        <span id="historyActiveKeyword" style="font-weight:700; color:var(--color-primary);"></span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="historyTableHeading" class="table-wrapper">
        <table class="tx-table">
          <caption>Riwayat transaksi penjualan KopiKita</caption>
          <thead>
            <tr>
              <th>No. Invoice</th>
              <th>Tanggal / Jam</th>
              <th>Cabang</th>
              <th>Kasir</th>
              <th>Member / Pelanggan</th>
              <th>Metode</th>
              <th>Status</th>
              <th>Total</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody id="historyTableBody">
            <tr>
              <td colspan="9" style="text-align:center; padding:28px; color:var(--color-text-muted);">
                Memuat riwayat transaksi...
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="history-pagination" id="historyPaginationBar">
        <span id="historyPageInfo">Halaman 1 dari 1</span>
        <div class="pagination-buttons">
          <button type="button" id="btnPrevPage" class="filter-pill" disabled>&laquo; Sebelumnya</button>
          <button type="button" id="btnNextPage" class="filter-pill" disabled>Berikutnya &raquo;</button>
        </div>
      </div>
    </section>
  </main>

  <!-- Native Dialog: Detail Transaksi & Cetak Ulang Struk -->
  <dialog id="transactionDetailDialog" class="kk-dialog kk-dialog--wide" closedby="any" aria-labelledby="txDetailTitle">
    <header class="kk-dialog__header">
      <h2 id="txDetailTitle" class="kk-dialog__title">🧾 Detail Transaksi &amp; Cetak Ulang Struk</h2>
      <button type="button" class="btn-close-modal" id="btnCloseTxDetail" aria-label="Tutup dialog">&times;</button>
    </header>

    <div class="kk-dialog__body">
      <div id="txDetailLoading" style="text-align:center; padding:32px; color:var(--color-text-muted); display:none;">
        Memuat rincian transaksi...
      </div>

      <div id="txDetailContent" class="detail-grid" style="display:none;">
        <div>
          <div class="detail-meta-card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
              <strong style="font-size:15px;"><code id="detInvoiceNo">-</code></strong>
              <span id="detStatusBadge" class="tx-badge tx-badge--paid">PAID</span>
            </div>
            <div class="qris-meta-row"><span>Tanggal / Jam</span><strong id="detDate">-</strong></div>
            <div class="qris-meta-row"><span>Cabang</span><strong id="detOutlet">-</strong></div>
            <div class="qris-meta-row"><span>Kasir</span><strong id="detCashier">-</strong></div>
            <div class="qris-meta-row"><span>Pelanggan</span><strong id="detCustomer">-</strong></div>
            <div class="qris-meta-row" id="detMemberRow" style="display:none;"><span>Member</span><strong id="detMember">-</strong></div>
            <div class="qris-meta-row"><span>Metode Bayar</span><strong id="detMethod">-</strong></div>
            <div class="qris-meta-row" id="detQrisRefRow" style="display:none;"><span>Referensi QRIS</span><strong><code id="detQrisRef">-</code></strong></div>
            <div class="qris-meta-row" id="detVoucherRow" style="display:none;"><span>Voucher</span><strong id="detVoucher">-</strong></div>
            <div class="qris-meta-row" id="detPointsRow" style="display:none;"><span>Poin Didapat</span><strong id="detPoints" style="color:var(--color-success);">-</strong></div>
          </div>

          <h3 style="font-size:13px; text-transform:uppercase; color:var(--color-text-secondary); margin-bottom:8px;">
            Rincian Item Pesanan
          </h3>
          <div class="table-wrapper" style="max-block-size:280px; border:1px solid var(--color-border); border-radius:var(--radius-md);">
            <table class="tx-table">
              <thead>
                <tr>
                  <th>Menu</th>
                  <th>Qty</th>
                  <th>Harga</th>
                  <th>Subtotal</th>
                </tr>
              </thead>
              <tbody id="detItemsBody"></tbody>
            </table>
          </div>
        </div>

        <!-- Preview Struk ESC/POS untuk dicetak ulang -->
        <div>
          <div id="historyReceiptPrintArea" class="receipt-box">
            <img src="public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="receipt-brand-logo">
            <div style="text-align:center; font-weight:700; font-size:14px;">KOPIKITA COFFEE</div>
            <div style="text-align:center; font-size:11px;" id="prOutletName">-</div>
            <div style="text-align:center; font-size:10px; color:#666;">SALINAN / CETAK ULANG STRUK</div>
            <hr class="receipt-divider">
            <div>Inv : <span id="prInvoiceNo">-</span></div>
            <div>Tgl : <span id="prDate">-</span></div>
            <div>Kas : <span id="prCashier">-</span></div>
            <div>Plg : <span id="prCustomer">-</span></div>
            <div id="prMemberRow" style="display:none;">Mbr : <strong id="prMember">-</strong></div>
            <hr class="receipt-divider">
            <table style="width:100%; border-collapse:collapse; margin-bottom:8px;" id="prItemsTable"></table>
            <hr class="receipt-divider">
            <div id="prSubtotalRow" style="display:none; justify-content:space-between;">
              <span>Subtotal :</span> <span id="prSubtotal">Rp 0</span>
            </div>
            <div id="prDiscountRow" style="display:none; justify-content:space-between; color:#047857;">
              <span>Diskon (<span id="prVoucherCode">-</span>) :</span> <span id="prDiscount">-Rp 0</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span>Total Bayar :</span> <strong id="prTotal">Rp 0</strong>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span>Metode (<span id="prMethod">-</span>) :</span> <span id="prCashGiven">Rp 0</span>
            </div>
            <div id="prQrisRefRow" style="display:none; justify-content:space-between;">
              <span>Ref QRIS :</span> <code id="prQrisRef" style="font-size:10px;">-</code>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span>Status :</span> <strong id="prStatus">-</strong>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span>Kembali :</span> <span id="prChange">Rp 0</span>
            </div>
            <div id="prPointsRow" style="display:none; justify-content:space-between; margin-top:6px; padding-top:6px; border-top:1px dashed #999;">
              <span>Poin Didapat :</span> <strong id="prPoints" style="color:#047857;">+0 poin</strong>
            </div>
            <hr class="receipt-divider">
            <div style="text-align:center; font-size:11px;">
              Terima Kasih atas Kunjungan Anda!<br>
              <em>Kopi Nikmat, Transaksi Halal Berkah</em>
            </div>
          </div>
        </div>
      </div>
    </div>

    <footer class="kk-dialog__footer">
      <button type="button" class="filter-pill" id="btnCloseTxDetailFooter">Tutup</button>
      <button type="button" class="btn-kk-search" id="btnPrintHistoryReceipt">
        🖨️ Cetak Ulang Struk
      </button>
    </footer>
  </dialog>

  <script>
    window.historyPageConfig = <?= json_encode($pageConfig) ?>;
  </script>
  <script src="public/js/transactions-history.js?v=<?= filemtime(__DIR__ . '/public/js/transactions-history.js') ?>"></script>
</body>
</html>
