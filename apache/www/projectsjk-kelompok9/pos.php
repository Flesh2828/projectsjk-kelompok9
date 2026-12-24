<?php
/**
 * Antarmuka Kasir POS Multi-Outlet (F02) + Integrasi Member, Poin & Voucher
 * KopiKita - PHP Native 8.x & MariaDB via PDO
 * Desain Semantik HTML5 & Pure CSS3 (Figma: ui kopikita)
 */
require_once __DIR__ . '/includes/auth.php';
require_login('index.php');
$currentUser = current_user();

// Pembatasan ketat POS hanya untuk Kasir dan Barista
if (!has_role(['kasir', 'barista'])) {
    $roleLabelDenied = get_role_label((string)($currentUser['role'] ?? ''));
    $_SESSION['flash_error'] = "Akses ditolak: Halaman POS hanya dapat diakses oleh Kasir atau Barista (Peran Anda: {$roleLabelDenied}).";
    if (has_role('staff_gudang')) {
        header('Location: inventory.php');
    } elseif (has_role(['owner', 'manajer', 'akuntan'])) {
        header('Location: dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$outletId = isset($currentUser['outlet_id']) ? (int)$currentUser['outlet_id'] : 0;
if ($outletId <= 0) {
    $_SESSION['flash_error'] = 'Akun Anda belum terhubung ke cabang manapun (outlet_id kosong). Hubungi administrator.';
    header('Location: index.php');
    exit;
}

$db = getDb();
$stmtOutlet = $db->prepare('SELECT id, code, name, address FROM outlets WHERE id = ? LIMIT 1');
$stmtOutlet->execute([$outletId]);
$activeOutlet = $stmtOutlet->fetch();
if (!$activeOutlet) {
    $_SESSION['flash_error'] = 'Cabang aktif pengguna tidak ditemukan di database.';
    header('Location: index.php');
    exit;
}

$activeOutletName = (string)$activeOutlet['name'];
$activeOutletCode = (string)$activeOutlet['code'];
$currentUser['outlet_id'] = (int)$activeOutlet['id'];
$currentUser['outlet_name'] = $activeOutletName;
$currentUser['outlet_code'] = $activeOutletCode;

$roleLabel = get_role_label((string)$currentUser['role']);

$stmtCats = $db->query('SELECT * FROM categories ORDER BY id ASC');
$categories = $stmtCats->fetchAll();

$isAllowedCheckout = has_role(['kasir', 'barista']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita - Kasir POS Multi-Outlet (F02)</title>
  <link rel="stylesheet" href="public/css/style.css">
  <link rel="stylesheet" href="public/css/qris-history.css">
  <style>
    /* Scoped styling untuk panel Member & Voucher di sidebar checkout POS */
    .member-panel {
      background: #ffffff;
      border: 1px solid var(--color-border);
      border-radius: var(--radius-md);
      padding: 10px 12px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .member-panel__title {
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      color: var(--color-primary-dark);
    }

    .member-search-row {
      display: flex;
      gap: 6px;
      align-items: center;
    }

    .member-search-row .form-control-native {
      flex: 1;
      height: 32px;
      font-size: 12px;
    }

    .btn-pos-inline {
      height: 32px;
      padding: 0 10px;
      border-radius: var(--radius-md);
      border: 1px solid var(--color-primary);
      background: var(--color-primary);
      color: #ffffff;
      font-size: 11px;
      font-weight: 700;
      white-space: nowrap;
      cursor: pointer;
      transition: background var(--transition-fast);
    }

    .btn-pos-inline:hover:not(:disabled) {
      background: var(--color-primary-hover);
    }

    .btn-pos-inline:disabled {
      opacity: 0.55;
      cursor: not-allowed;
    }

    .btn-pos-inline--ghost {
      background: var(--color-surface);
      border-color: var(--color-border);
      color: var(--color-text-secondary);
    }

    .btn-pos-inline--ghost:hover:not(:disabled) {
      background: var(--color-surface-hover);
      color: var(--color-danger);
      border-color: var(--color-danger-border);
    }

    .member-info-card {
      background: var(--color-primary-subtle);
      border: 1px solid var(--color-border-accent);
      border-radius: var(--radius-md);
      padding: 9px 10px;
      display: flex;
      flex-direction: column;
      gap: 6px;
      font-size: 12px;
    }

    .member-info-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .member-tier-badge {
      font-size: 10px;
      font-weight: 700;
      padding: 2px 7px;
      border-radius: var(--radius-full);
      background: var(--color-accent-light);
      color: var(--color-warning);
      border: 1px solid var(--color-warning-border);
      white-space: nowrap;
    }

    .member-stats-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      font-size: 11px;
    }

    .member-stat-box {
      background: #ffffff;
      border: 1px solid var(--color-border-subtle);
      border-radius: var(--radius-sm);
      padding: 5px 7px;
    }

    .member-stat-box .lbl {
      color: var(--color-text-tertiary);
      font-size: 10px;
    }

    .member-stat-box .val {
      font-weight: 700;
      color: var(--color-text-primary);
    }

    .voucher-subbox {
      margin-top: 2px;
      padding-top: 7px;
      border-top: 1px dashed var(--color-border-accent);
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .member-feedback {
      font-size: 11px;
      line-height: 1.35;
      padding: 5px 8px;
      border-radius: var(--radius-sm);
    }

    .member-feedback--error {
      background: var(--color-danger-bg);
      color: var(--color-danger);
      border: 1px solid var(--color-danger-border);
    }

    .member-feedback--success {
      background: var(--color-success-bg);
      color: var(--color-success);
      border: 1px solid var(--color-success-border);
    }

    .member-feedback--warning {
      background: var(--color-warning-bg);
      color: var(--color-warning);
      border: 1px solid var(--color-warning-border);
    }
  </style>
</head>
<body class="app-shell">

  <!-- Shared Top Navigation Bar -->
  <?php include __DIR__ . '/includes/navbar.php'; ?>

  <!-- ====================================================================
       3-PANE APPLICATION WORKSPACE (Figma Frame Structure)
       ==================================================================== -->
  <div class="workspace-3pane">

    <!-- ------------------------------------------------------------------
         PANE 1: LEFT NAVIGATION RAIL (256px Fixed, Rich Espresso)
         ------------------------------------------------------------------ -->
    <aside class="nav-rail">
      <div>
        <div class="outlet-switcher-card">
          <div class="label">Cabang Aktif</div>
          <div class="outlet-name">
            📍 <?= htmlspecialchars((string)$currentUser['outlet_name'], ENT_QUOTES, 'UTF-8') ?>
          </div>
          <span class="role-tag">Peran: <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <ul class="rail-menu-list">
          <?php if (can_access_page('pos.php', $currentUser)): ?>
            <li class="rail-menu-item active">
              <a href="pos.php"><span class="icon">🧾</span> POS &amp; Fast Billing</a>
            </li>
          <?php endif; ?>
          <li class="rail-menu-item">
            <a href="transactions.php"><span class="icon">📜</span> Riwayat Transaksi</a>
          </li>
          <?php if (can_access_page('dashboard.php', $currentUser)): ?>
            <li class="rail-menu-item">
              <a href="dashboard.php"><span class="icon">📊</span> Multi-Outlet P&amp;L</a>
            </li>
          <?php endif; ?>
          <?php if (can_access_page('recipes.php', $currentUser)): ?>
            <li class="rail-menu-item">
              <a href="recipes.php"><span class="icon">📖</span> Resep &amp; HPP Dinamis</a>
            </li>
          <?php endif; ?>
          <?php if (can_access_page('inventory.php', $currentUser)): ?>
            <li class="rail-menu-item">
              <a href="inventory.php"><span class="icon">📦</span> Live Inventori &amp; Stok</a>
            </li>
          <?php endif; ?>
        </ul>
      </div>

      <div class="rail-footer-card">
        <div style="font-weight:700; color:var(--color-text-primary); margin-bottom:2px;">Shift Aktif</div>
        <div><?= htmlspecialchars((string)$currentUser['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
        <div style="font-size:10px; color:var(--color-text-tertiary); margin-top:4px;">SLA Simpan Transaksi &le; 1,5s</div>
        <a href="index.php?logout=1" class="btn-switch-role" style="display:block; text-align:center; text-decoration:none; margin-top:8px;">
          🚪 Keluar Akun
        </a>
      </div>
    </aside>

    <!-- ------------------------------------------------------------------
         PANE 2: CENTRAL WORK CANVAS (Dynamic Menu & Live Stock HPP)
         ------------------------------------------------------------------ -->
    <main class="work-canvas">
      <section class="canvas-header-strip">
        <div class="canvas-header-strip__top" style="flex-wrap:wrap;">
          <div class="canvas-title-box">
            <div class="pos-title-row">
              <h1>☕ Katalog Menu KopiKita</h1>
              <span class="pos-branch-badge" title="Cabang aktif dari sesi pengguna">
                📍 <?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($activeOutletCode, ENT_QUOTES, 'UTF-8') ?>)
              </span>
            </div>
            <p>Pilih menu kopi atau camilan untuk ditambahkan ke keranjang kasir</p>
          </div>

          <div class="pos-header-actions">
            <form id="menuSearchForm" class="pos-search-form" role="search" aria-label="Cari katalog menu">
              <div class="search-input-wrap">
                <span class="search-icon">🔍</span>
                <input type="text" id="searchMenuInput" placeholder="Cari nama menu / SKU..." autocomplete="off">
                <button type="button" id="btnClearMenuSearch" class="pos-search-clear" title="Hapus pencarian" style="display:none;" aria-label="Hapus pencarian">&times;</button>
              </div>
              <button type="submit" id="btnSearchMenu" class="btn-kk-search">
                🔍 Search
              </button>
            </form>

            <button type="button" id="btnOpenPosHistory" class="btn-kk-secondary" title="Cari nomor invoice atau cetak ulang struk cabang">
              📜 Cari Invoice / Riwayat
            </button>
          </div>
        </div>

        <div id="menuSearchMeta" class="menu-search-meta" style="display:none;"></div>

        <!-- Hidden input for app.js filter synchronization -->
        <input type="hidden" id="categoryFilter" value="all">

        <nav class="category-filter-strip" aria-label="Filter Kategori">
          <button class="filter-pill active" onclick="selectCategoryFilter('all', this)">
            Semua Menu
          </button>
          <?php foreach ($categories as $cat): ?>
            <button class="filter-pill" onclick="selectCategoryFilter('<?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>', this)">
              <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
            </button>
          <?php endforeach; ?>
        </nav>
      </section>

      <section class="catalog-grid-wrap">
        <div class="catalog-grid" id="menuGrid">
          <!-- Diisi secara dinamis oleh public/app.js dari database MariaDB -->
        </div>
      </section>
    </main>

    <!-- ------------------------------------------------------------------
         PANE 3: RIGHT SIDEBAR - ACTIVE CHECKOUT & ORDER LEDGER (380px Fixed)
         ------------------------------------------------------------------ -->
    <aside class="order-ledger">
      <header class="ledger-header">
        <h2>🛒 Keranjang Transaksi</h2>
        <button class="btn-clear-cart" onclick="clearCart()" title="Hapus semua item">
          🗑️ Kosongkan
        </button>
      </header>

      <!-- Cart Items List (Scrollable) -->
      <section class="cart-items-scroll" id="cartItemsList" style="min-height:110px;">
        <div class="cart-empty-state">
          <span class="icon">🛒</span>
          <p>Keranjang masih kosong</p>
        </div>
      </section>

      <!-- Financial Calculations, Member & Voucher, and Checkout Form -->
      <footer class="ledger-checkout-box" style="max-height:64vh; overflow-y:auto;">
        <!-- SECTION: MEMBER & VOUCHER (OPSIONAL) -->
        <div class="member-panel">
          <div class="member-panel__title">
            <span>🎁 Member &amp; Voucher (Opsional)</span>
            <button type="button" id="btnResetMember" class="btn-clear-cart" style="display:none; font-size:10px;" onclick="resetMember()">
              &times; Reset
            </button>
          </div>

          <div class="member-search-row">
            <input
              type="text"
              id="memberSearchInput"
              class="form-control-native"
              placeholder="No. HP / Kode Member (0812... / KK-MBR-...)"
              aria-label="Nomor HP atau Kode Member"
              onkeydown="if (event.key === 'Enter') { event.preventDefault(); lookupMember(); }"
            >
            <button type="button" id="btnLookupMember" class="btn-pos-inline" onclick="lookupMember()">
              Cek Member
            </button>
          </div>

          <div id="memberLookupFeedback" class="member-feedback" style="display:none;"></div>

          <!-- Kartu Info Member (tampil saat ditemukan) -->
          <div id="memberInfoCard" class="member-info-card" style="display:none;">
            <div class="member-info-top">
              <div>
                <div style="font-weight:800; color:var(--color-primary-dark);" id="memberNameDisplay">-</div>
                <div style="font-size:10px; color:var(--color-text-tertiary);" id="memberCodeDisplay">-</div>
              </div>
              <span class="member-tier-badge" id="memberTierBadge">Regular</span>
            </div>

            <div class="member-stats-grid">
              <div class="member-stat-box">
                <div class="lbl">Poin Aktif</div>
                <div class="val" id="memberPointsDisplay">0 poin</div>
              </div>
              <div class="member-stat-box">
                <div class="lbl">Estimasi Poin Baru</div>
                <div class="val" style="color:var(--color-success);" id="memberEstPointsDisplay">+0 poin</div>
              </div>
            </div>

            <div class="voucher-subbox">
              <label for="memberVoucherSelect" style="font-size:10px; font-weight:700; color:var(--color-text-secondary); text-transform:uppercase;">
                Voucher Aktif Member
              </label>
              <select id="memberVoucherSelect" class="form-control-native" style="height:30px; font-size:11px;" onchange="onVoucherSelectChange()">
                <option value="">-- Tidak ada voucher dipilih --</option>
              </select>

              <div class="member-search-row">
                <input
                  type="text"
                  id="voucherCodeInput"
                  class="form-control-native"
                  style="height:30px; font-size:11px;"
                  placeholder="Atau ketik kode voucher..."
                  aria-label="Kode Voucher Member"
                  onkeydown="if (event.key === 'Enter') { event.preventDefault(); applySelectedVoucher(); }"
                >
                <button type="button" id="btnApplyVoucher" class="btn-pos-inline" style="height:30px; font-size:11px;" onclick="applySelectedVoucher()">
                  Pakai Voucher
                </button>
                <button type="button" id="btnRemoveVoucher" class="btn-pos-inline btn-pos-inline--ghost" style="display:none; height:30px; font-size:11px;" onclick="removeVoucher()">
                  Batal
                </button>
              </div>

              <div id="voucherFeedback" class="member-feedback" style="display:none;"></div>
            </div>
          </div>
        </div>

        <div class="calc-breakdown-row">
          <span>Subtotal Belanja</span>
          <span id="cartSubtotalAmount" style="font-weight:700;">Rp 0</span>
        </div>
        <div class="calc-breakdown-row" id="cartDiscountRow" style="display:none;">
          <span style="color:var(--color-success);">Diskon Voucher (<span id="cartDiscountCode">-</span>)</span>
          <span id="cartDiscountAmount" style="color:var(--color-success); font-weight:700;">-Rp 0</span>
        </div>
        <div class="calc-breakdown-row">
          <span>Total HPP (Est. Biaya Bahan)</span>
          <span id="cartTotalHpp" style="color:var(--color-danger); font-weight:700;">Rp 0</span>
        </div>
        <div class="calc-breakdown-row">
          <span>Estimasi Margin Laba</span>
          <span id="cartEstimatedMargin" style="color:var(--color-success); font-weight:700;">Rp 0 (0%)</span>
        </div>

        <div class="calc-breakdown-row total-row">
          <span class="total-label">Total Bayar</span>
          <span class="total-value" id="cartTotalAmount">Rp 0</span>
        </div>

        <div class="form-group-custom">
          <label for="custNameInput">Nama Pelanggan (Opsional)</label>
          <input type="text" id="custNameInput" class="form-control-native" value="Pelanggan Walk-in" placeholder="Nama pemesan">
        </div>

        <div class="form-group-custom">
          <label>Metode Pembayaran</label>
          <div class="payment-toggle-grid">
            <button type="button" class="payment-toggle-btn active" id="btnPayCash" onclick="setPaymentMethod('cash')">
              💵 Tunai (Cash)
            </button>
            <button type="button" class="payment-toggle-btn" id="btnPayQris" onclick="setPaymentMethod('qris_sandbox')">
              📱 QRIS Sandbox
            </button>
          </div>
          <!-- Hidden radio inputs to maintain compatibility with app.js -->
          <input type="radio" name="paymentMethod" id="payCash" value="cash" checked style="display:none;">
          <input type="radio" name="paymentMethod" id="payQris" value="qris_sandbox" style="display:none;">
        </div>

        <div id="cashInputGroup" class="form-group-custom">
          <label for="cashGivenInput">Uang Diterima (Rp)</label>
          <input type="number" id="cashGivenInput" class="form-control-native" placeholder="0" oninput="calculateChange()">
          <div style="display:flex; justify-content:space-between; font-size:11px; margin-top:2px;">
            <span style="color:var(--color-text-muted);">Kembalian:</span>
            <span id="changeDueText" style="font-weight:700; color:var(--color-text-primary);">Rp 0</span>
          </div>
        </div>

        <button id="btnCheckout" class="btn-checkout-primary" onclick="processCheckout()" <?= !$isAllowedCheckout ? 'disabled title="Peran Anda tidak diizinkan melakukan transaksi checkout"' : '' ?>>
          ✅ Simpan Transaksi &amp; Potong Stok
        </button>

        <?php if (!$isAllowedCheckout): ?>
          <div style="font-size:11px; color:var(--color-warning); text-align:center;">
            ⚠️ Peran <strong><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></strong> bersifat Read-Only untuk checkout POS.
          </div>
        <?php endif; ?>
      </footer>
    </aside>

  </div>

  <!-- ====================================================================
       MODAL: STRUK INVOICE / PRINT RECEIPT ESC/POS SIMULATION
       ==================================================================== -->
  <div class="native-modal" id="receiptModal">
    <div class="native-modal-backdrop" onclick="closeModal('receiptModal')"></div>
    <div class="native-modal-dialog native-modal-dialog--sm">
      <header class="native-modal-header">
        <h3>🧾 Nota Pembayaran (ESC/POS)</h3>
        <button class="btn-close-modal" onclick="closeModal('receiptModal')">&times;</button>
      </header>
      <div class="native-modal-body">
        <div id="receiptPrintArea" class="receipt-box">
          <div style="text-align:center; font-weight:700; font-size:14px;">KOPIKITA COFFEE</div>
          <div style="text-align:center; font-size:11px;" id="receiptOutletName"><?= htmlspecialchars((string)$currentUser['outlet_name'], ENT_QUOTES, 'UTF-8') ?></div>
          <hr class="receipt-divider">
          <div>Inv : <span id="receiptInvoiceNo">KPK-01-000000</span></div>
          <div>Tgl : <span id="receiptDate"><?= date('d/m/Y H:i') ?></span></div>
          <div>Kas : <span id="receiptCashier"><?= htmlspecialchars((string)$currentUser['full_name'], ENT_QUOTES, 'UTF-8') ?></span></div>
          <div>Plg : <span id="receiptCustomer">Pelanggan</span></div>
          <div id="receiptMemberRow" style="display:none;">Mbr : <strong id="receiptMemberName">-</strong></div>
          <hr class="receipt-divider">
          <table style="width:100%; border-collapse:collapse; margin-bottom:8px;" id="receiptItemsTable">
            <!-- Dynamic via app.js -->
          </table>
          <hr class="receipt-divider">
          <div id="receiptSubtotalRow" style="display:none; justify-content:space-between;">
            <span>Subtotal :</span> <span id="receiptSubtotalAmount">Rp 0</span>
          </div>
          <div id="receiptDiscountRow" style="display:none; justify-content:space-between; color:#047857;">
            <span>Diskon (<span id="receiptVoucherCode">-</span>) :</span> <span id="receiptDiscountAmount">-Rp 0</span>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span>Total Bayar :</span> <strong id="receiptTotalAmount">Rp 0</strong>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span>Bayar (<span id="receiptPaymentMethod">Cash</span>) :</span> <span id="receiptCashGiven">Rp 0</span>
          </div>
          <div id="receiptQrisRefRow" style="display:none; justify-content:space-between;">
            <span>Ref QRIS :</span> <code id="receiptQrisRef" style="font-size:10px;">-</code>
          </div>
          <div id="receiptPaymentStatusRow" style="display:flex; justify-content:space-between;">
            <span>Status :</span> <strong id="receiptPaymentStatus" style="color:#047857;">LUNAS (PAID)</strong>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span>Kembali :</span> <span id="receiptChangeDue">Rp 0</span>
          </div>
          <div id="receiptPointsSection" style="display:none; margin-top:8px; padding-top:8px; border-top:1px dashed #999; font-size:11px;">
            <div style="display:flex; justify-content:space-between;">
              <span>Poin Didapat :</span> <strong id="receiptPointsEarned" style="color:#047857;">+0 poin</strong>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span>Saldo Poin Baru :</span> <strong id="receiptNewPointsBalance">0 poin</strong>
            </div>
          </div>
          <hr class="receipt-divider">
          <div style="display:flex; justify-content:space-between; color:#666; font-size:10px;">
            <span>Total HPP Bahan :</span> <span id="receiptTotalHpp">Rp 0</span>
          </div>
          <div style="display:flex; justify-content:space-between; color:#666; font-size:10px;">
            <span>Laba Kotor :</span> <span id="receiptGrossProfit">Rp 0</span>
          </div>
          <div style="text-align:center; margin-top:12px; font-size:11px;">
            Terima Kasih atas Kunjungan Anda!<br>
            <em>Kopi Nikmat, Transaksi Halal Berkah</em>
          </div>
        </div>
      </div>
      <footer class="native-modal-footer">
        <button type="button" class="filter-pill" onclick="closeModal('receiptModal')">Tutup</button>
        <button type="button" class="btn-checkout-primary" style="padding:6px 14px; font-size:12px;" onclick="printReceipt()">
          🖨️ Cetak Struk
        </button>
      </footer>
    </div>
  </div>

  <!-- ====================================================================
       NATIVE DIALOG: PAYMENT GATEWAY QRIS SANDBOX
       ==================================================================== -->
  <dialog id="qrisGatewayDialog" class="kk-dialog kk-dialog--qris" closedby="none" aria-labelledby="qrisGatewayTitle">
    <header class="kk-dialog__header qris-header">
      <div class="qris-header__brand">
        <div class="qris-logo-box" aria-hidden="true">
          QRIS
          <span>SANDBOX</span>
        </div>
        <div>
          <h2 id="qrisGatewayTitle" class="kk-dialog__title">Payment Gateway KopiKita QRIS</h2>
          <div class="qris-header__sub">
            KOPIKITA COFFEE &bull; <span id="qrisOutletName"><?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
      </div>
      <span id="qrisStatusBadge" class="tx-badge tx-badge--pending">⏳ Menunggu Pembayaran...</span>
    </header>

    <div class="kk-dialog__body">
      <div id="qrisSuccessBanner" class="qris-success-banner" style="display:none; margin-bottom:14px;">
        ✅ Pembayaran QRIS Berhasil! Menyiapkan struk...
      </div>
      <div id="qrisErrorBanner" class="qris-error-banner" style="display:none; margin-bottom:14px;"></div>

      <div class="qris-gateway-grid">
        <div class="qris-qr-panel">
          <div class="qris-mode-toggle" role="group" aria-label="Pilih mode isi QR Code">
            <button type="button" class="qris-mode-btn active" id="btnQrModeEmvco">QRIS EMVCo</button>
            <button type="button" class="qris-mode-btn" id="btnQrModeLink">Link Bayar HP</button>
          </div>

          <div class="qris-qr-frame" id="qrisQrContainer" aria-label="Gambar QR Code QRIS Sandbox">
            <span style="font-size:12px; color:var(--color-text-muted);">Membuat QR Code...</span>
          </div>

          <div style="font-size:11px; text-align:center; color:var(--color-text-secondary);" id="qrisModeHint">
            QR dinamis standar EMVCo (Simulasi) — ter-render lokal &amp; siap di-scan
          </div>

          <details class="qris-payload-details">
            <summary>Lihat Payload EMVCo / Salin</summary>
            <div class="qris-payload-code" id="qrisPayloadText">-</div>
            <button type="button" class="btn-kk-secondary" id="btnCopyQrisPayload" style="width:100%; height:28px; font-size:11px; justify-content:center; margin-top:6px;">
              📋 Salin Payload
            </button>
          </details>
        </div>

        <div class="qris-info-panel">
          <div class="qris-amount-box">
            <div class="qris-amount-box__lbl">Total Tagihan Pembayaran</div>
            <div class="qris-amount-box__val" id="qrisAmountDisplay">Rp 0</div>
            <div id="qrisDiscountNote" style="display:none; font-size:12px; color:var(--color-success); font-weight:700; margin-top:4px;"></div>
          </div>

          <div class="qris-meta-table">
            <div class="qris-meta-row">
              <span>Merchant</span>
              <strong>KOPIKITA COFFEE</strong>
            </div>
            <div class="qris-meta-row">
              <span>Cabang</span>
              <strong id="qrisMetaOutlet"><?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
            <div class="qris-meta-row">
              <span>No. Invoice</span>
              <strong><code id="qrisInvoiceNo">-</code></strong>
            </div>
            <div class="qris-meta-row">
              <span>Ref QRIS</span>
              <strong><code id="qrisRefCode">-</code></strong>
            </div>
            <div class="qris-meta-row">
              <span>Pelanggan</span>
              <strong id="qrisCustomerName">-</strong>
            </div>
          </div>

          <div class="qris-countdown-wrap">
            <div class="qris-countdown-top">
              <span>⏱️ Batas Waktu Pembayaran</span>
              <strong id="qrisCountdown">05:00</strong>
            </div>
            <div class="qris-countdown-track">
              <div class="qris-countdown-bar" id="qrisCountdownBar"></div>
            </div>
          </div>

          <div class="qris-polling-hint" id="qrisPollingHint">
            <span class="qris-pulse-dot" aria-hidden="true"></span>
            <span>Memantau status pembayaran otomatis setiap 2 detik...</span>
          </div>

          <div class="qris-actions-stack" id="qrisActionButtons">
            <button type="button" id="btnQrisConfirm" class="btn-qris-confirm">
              ✅ Simulasi Pelanggan Scan &amp; Bayar Berhasil (Webhook Sandbox)
            </button>
            <div class="qris-actions-row">
              <a id="btnQrisOpenTab" href="#" target="_blank" rel="noopener noreferrer" class="btn-qris-tab">
                🔗 Buka Gateway di Tab Baru
              </a>
              <button type="button" id="btnQrisCancel" class="btn-qris-cancel">
                ❌ Batalkan Pembayaran
              </button>
            </div>
          </div>

          <div id="qrisClosedActions" style="display:none;">
            <button type="button" id="btnQrisCloseDone" class="btn-kk-secondary" style="width:100%; justify-content:center;">
              Tutup Panel Gateway
            </button>
          </div>
        </div>
      </div>
    </div>
  </dialog>

  <!-- ====================================================================
       NATIVE DIALOG: CARI INVOICE & RIWAYAT TRANSAKSI CABANG (POS)
       ==================================================================== -->
  <dialog id="posHistoryDialog" class="kk-dialog kk-dialog--wide" closedby="any" aria-labelledby="posHistoryTitle">
    <header class="kk-dialog__header">
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <h2 id="posHistoryTitle" class="kk-dialog__title">📜 Cari &amp; Riwayat Transaksi Cabang</h2>
        <span class="pos-branch-badge">📍 <?= htmlspecialchars($activeOutletName, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div style="display:flex; align-items:center; gap:8px;">
        <a href="transactions.php" class="btn-kk-secondary" style="height:32px; font-size:11px;">
          Buka Riwayat Lengkap ↗
        </a>
        <button type="button" class="btn-close-modal" id="btnClosePosHistory" aria-label="Tutup dialog">&times;</button>
      </div>
    </header>

    <form id="posHistorySearchForm" class="history-filter-form" role="search" aria-label="Cari invoice cabang">
      <div class="history-search-bar">
        <input
          type="text"
          id="posHistorySearchInput"
          class="form-control-native"
          placeholder="Cari No. Invoice, Nama Pelanggan, HP Member, atau Ref QRIS..."
          autofocus
        >
        <select id="posHistoryMethodFilter" class="form-control-native" style="width:auto; min-width:150px; height:38px;">
          <option value="all">Semua Metode</option>
          <option value="cash">Cash (Tunai)</option>
          <option value="qris_sandbox">QRIS Sandbox</option>
        </select>
        <button type="submit" id="btnPosHistorySearch" class="btn-kk-search" style="height:38px;">
          🔍 Search Invoice
        </button>
        <button type="button" id="btnPosHistoryReset" class="btn-kk-secondary" style="height:38px;">
          Reset
        </button>
        <button type="button" id="btnPosHistoryShowAll" class="filter-pill" style="height:38px;">
          Tampilkan Semua
        </button>
      </div>
      <div id="posHistoryMeta" style="font-size:12px; color:var(--color-text-secondary);"></div>
    </form>

    <div class="kk-dialog__body" style="padding:0;">
      <div tabindex="0" role="region" aria-labelledby="posHistoryTitle" class="table-wrapper" style="max-block-size:52vh;">
        <table class="tx-table">
          <caption>Riwayat transaksi cabang aktif</caption>
          <thead>
            <tr>
              <th>No. Invoice / Ref</th>
              <th>Tanggal / Jam</th>
              <th>Pelanggan / Member</th>
              <th>Metode</th>
              <th>Status</th>
              <th>Total</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody id="posHistoryTableBody">
            <tr><td colspan="7" style="text-align:center; padding:24px; color:var(--color-text-muted);">Tekan tombol Cari Invoice untuk memuat riwayat cabang.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </dialog>

  <script>
    // State pengguna dari sesi PHP terautentikasi
    const currentPhpUser = <?= json_encode($currentUser) ?>;

    // Helper Filter Kategori
    function selectCategoryFilter(categoryName, btn) {
      document.querySelectorAll('.category-filter-strip .filter-pill').forEach(el => el.classList.remove('active'));
      btn.classList.add('active');
      const catInput = document.getElementById('categoryFilter');
      if (catInput) {
        catInput.value = categoryName;
        filterMenu();
      }
    }

    // Helper Switch Payment Method
    function setPaymentMethod(method) {
      const btnCash = document.getElementById('btnPayCash');
      const btnQris = document.getElementById('btnPayQris');
      const radioCash = document.getElementById('payCash');
      const radioQris = document.getElementById('payQris');
      const cashGroup = document.getElementById('cashInputGroup');

      if (method === 'cash') {
        btnCash.classList.add('active');
        btnQris.classList.remove('active');
        radioCash.checked = true;
        cashGroup.style.display = 'flex';
      } else {
        btnQris.classList.add('active');
        btnCash.classList.remove('active');
        radioQris.checked = true;
        cashGroup.style.display = 'none';
      }
    }
  </script>
  <script src="public/app.js"></script>
  <script src="public/js/pos-qris.js"></script>
</body>
</html>
