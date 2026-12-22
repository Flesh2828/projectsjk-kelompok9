<?php
/**
 * Antarmuka Kasir POS Multi-Outlet (F02) + Integrasi Member, Poin & Voucher
 * KopiKita - PHP Native 8.x & MariaDB via PDO
 * Desain Semantik HTML5 & Pure CSS3 (Figma: ui kopikita)
 */
require_once __DIR__ . '/includes/auth.php';
require_role(['owner', 'manajer', 'kasir', 'barista'], 'index.php');
$currentUser = current_user();
$roleLabel = get_role_label((string)$currentUser['role']);

$db = getDb();
$stmtCats = $db->query('SELECT * FROM categories ORDER BY id ASC');
$categories = $stmtCats->fetchAll();

$isAllowedCheckout = has_role(['owner', 'manajer', 'kasir']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita - Kasir POS Multi-Outlet (F02)</title>
  <link rel="stylesheet" href="public/css/style.css">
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
        <div class="canvas-header-strip__top">
          <div class="canvas-title-box">
            <h1>☕ Katalog Menu KopiKita</h1>
            <p>Pilih menu kopi atau camilan untuk ditambahkan ke keranjang kasir</p>
          </div>

          <div class="search-input-wrap">
            <span class="search-icon">🔍</span>
            <input type="text" id="searchMenuInput" placeholder="Cari nama menu / SKU..." onkeyup="filterMenu()">
          </div>
        </div>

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
</body>
</html>
