<?php
/**
 * Shared Top Navigation Bar KopiKita (Pure Semantic HTML5 & CSS3)
 * Strict 6-Stakeholder RBAC — tanpa simulasi ganti peran demo.
 */
$currentUser = current_user();
$roleLabel = $currentUser ? get_role_label((string)$currentUser['role']) : '';
$activePage = basename($_SERVER['PHP_SELF'] ?? '');

// Ambil jumlah alert stok kritis hanya untuk peran yang berhak mengakses Inventori
$alertCount = 0;
if ($currentUser && can_access_page('inventory.php', $currentUser)) {
    try {
        $db = getDb();
        if (!empty($currentUser['outlet_id'])) {
            $alertStmt = $db->prepare('
                SELECT COUNT(*) AS alert_count
                FROM outlet_stocks os
                JOIN ingredients i ON os.ingredient_id = i.id
                WHERE os.outlet_id = ? AND os.current_stock <= i.min_stock_alert
            ');
            $alertStmt->execute([(int)$currentUser['outlet_id']]);
        } else {
            $alertStmt = $db->query('
                SELECT COUNT(*) AS alert_count
                FROM outlet_stocks os
                JOIN ingredients i ON os.ingredient_id = i.id
                WHERE os.current_stock <= i.min_stock_alert
            ');
        }
        $alertCount = (int)($alertStmt->fetch()['alert_count'] ?? 0);
    } catch (Exception $e) {
        $alertCount = 0;
    }
}

$flashError = '';
if (!empty($_SESSION['flash_error'])) {
    $flashError = (string)$_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}
?>
<!-- Top Navigation Header -->
<header class="top-navbar">
  <div class="top-navbar__left">
    <div class="brand-title">
      <span class="brand-badge">☕</span>
      <span>KopiKita <small>| Multi-Outlet System</small></span>
    </div>

    <nav class="top-nav-links" aria-label="Navigasi Halaman Utama">
      <?php if ($currentUser && can_access_page('dashboard.php', $currentUser)): ?>
        <a href="dashboard.php" class="top-nav-link <?= $activePage === 'dashboard.php' ? 'active' : '' ?>">Laba-Rugi</a>
      <?php endif; ?>
      <?php if ($currentUser && can_access_page('pos.php', $currentUser)): ?>
        <a href="pos.php" class="top-nav-link <?= $activePage === 'pos.php' ? 'active' : '' ?>">POS Kasir</a>
      <?php endif; ?>
      <?php if ($currentUser && can_access_page('transactions.php', $currentUser)): ?>
        <a href="transactions.php" class="top-nav-link <?= $activePage === 'transactions.php' ? 'active' : '' ?>">Riwayat Transaksi</a>
      <?php endif; ?>
      <?php if ($currentUser && can_access_page('recipes.php', $currentUser)): ?>
        <a href="recipes.php" class="top-nav-link <?= $activePage === 'recipes.php' ? 'active' : '' ?>">Resep &amp; BOM</a>
      <?php endif; ?>
      <?php if ($currentUser && can_access_page('inventory.php', $currentUser)): ?>
        <a href="inventory.php" class="top-nav-link <?= $activePage === 'inventory.php' ? 'active' : '' ?>">Inventori</a>
      <?php endif; ?>
      <?php if ($currentUser && has_role(['owner', 'manajer', 'akuntan', 'kasir', 'barista', 'staff_gudang'])): ?>
        <a href="shifts.php" class="top-nav-link <?= $activePage === 'shifts.php' ? 'active' : '' ?>">Jadwal Shift</a>
      <?php endif; ?>
    </nav>
  </div>

  <div class="top-navbar__right">
    <span class="status-pill">
      <span class="dot dot--online"></span> Online
    </span>

    <?php if ($currentUser && can_access_page('inventory.php', $currentUser)): ?>
      <a href="inventory.php#alertsTab" class="btn-bell" title="Peringatan Stok Kritis">
        🔔
        <span class="badge-count" id="alertBadgeCount"><?= (int)$alertCount ?></span>
      </a>
    <?php endif; ?>

    <?php if ($currentUser): ?>
      <div class="user-profile-badge" style="cursor:default;" title="<?= htmlspecialchars($currentUser['full_name'] . ' — ' . $roleLabel, ENT_QUOTES, 'UTF-8') ?>">
        <div class="user-avatar-circle">
          <?= htmlspecialchars(strtoupper(substr((string)($currentUser['username'] ?? 'U'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div style="line-height:1.2;">
          <div style="font-size:12px; font-weight:700;" id="currentRoleBadge">
            <?= htmlspecialchars($currentUser['full_name'] ?? $roleLabel, ENT_QUOTES, 'UTF-8') ?>
            <span style="font-weight:500; opacity:0.8;">(<?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?>)</span>
          </div>
          <div style="font-size:10px; color:var(--color-accent-sand);" id="currentOutletDisplay">
            <?= htmlspecialchars(
              !empty($currentUser['outlet_id'])
                ? (string)($currentUser['outlet_name'] ?? 'Cabang #' . (int)$currentUser['outlet_id'])
                : 'Semua Cabang (Pusat)',
              ENT_QUOTES,
              'UTF-8'
            ) ?>
          </div>
        </div>
      </div>

      <a href="index.php?logout=1" class="top-nav-link" style="color:var(--color-danger-bg); background:rgba(186,26,26,0.28); padding:6px 10px;" title="Keluar dari akun">
        🚪 Keluar
      </a>
    <?php endif; ?>
  </div>
</header>

<?php if ($flashError !== ''): ?>
  <div style="padding:10px 20px 0;">
    <div class="native-alert native-alert--danger" role="alert" style="margin-bottom:0;">
      <span>⚠️</span> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
    </div>
  </div>
<?php endif; ?>
