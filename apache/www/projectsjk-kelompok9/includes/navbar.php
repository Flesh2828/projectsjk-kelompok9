<?php
/**
 * Shared Top Navigation Bar KopiKita (Pure Semantic HTML5 & CSS3)
 * Strict 6-Stakeholder RBAC — tanpa simulasi ganti peran demo.
 */
$currentUser = current_user();
$roleLabel = $currentUser ? get_role_label((string)$currentUser['role']) : '';
$activePage = basename($_SERVER['PHP_SELF'] ?? '');

$canonicalRole = $currentUser ? normalize_role((string)($currentUser['role'] ?? '')) : '';
$displayName = $currentUser ? trim((string)($currentUser['full_name'] ?? '')) : '';
$roleKeywords = match ($canonicalRole) {
    'owner' => ['owner'],
    'manajer_pusat' => ['manajer pusat', 'manajer operasional', 'hq'],
    'gudang_pusat' => ['gudang pusat', 'admin gudang pusat', 'hq'],
    'manajer' => ['manajer', 'manager'],
    'kasir' => ['kasir', 'cashier'],
    'barista' => ['barista'],
    'staff_gudang' => ['gudang', 'warehouse', 'staf gudang', 'staff gudang'],
    'akuntan' => ['akuntan', 'accountant', 'auditor'],
    default => [$roleLabel],
};
$showRoleSuffix = $roleLabel !== '' && $displayName !== '';
if ($showRoleSuffix) {
    foreach ($roleKeywords as $kw) {
        if ($kw !== '' && stripos($displayName, $kw) !== false) {
            $showRoleSuffix = false;
            break;
        }
    }
}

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
            $typeFilter = hasOutletTypeColumn($db) ? " AND o.type = 'cabang'" : '';
            $alertStmt = $db->query("
                SELECT COUNT(*) AS alert_count
                FROM outlet_stocks os
                JOIN ingredients i ON os.ingredient_id = i.id
                JOIN outlets o ON os.outlet_id = o.id
                WHERE o.is_active = 1{$typeFilter} AND os.current_stock <= i.min_stock_alert
            ");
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
$kkNotifyCssVer = @filemtime(__DIR__ . '/../public/css/kopikita-notify.css') ?: 1;
$kkNotifyJsVer  = @filemtime(__DIR__ . '/../public/js/kopikita-notify.js') ?: 1;
?>
<link rel="stylesheet" href="public/css/kopikita-notify.css?v=<?= $kkNotifyCssVer ?>">
<script src="public/js/kopikita-notify.js?v=<?= $kkNotifyJsVer ?>"></script>
<!-- Top Navigation Header -->
<header class="top-navbar">
  <div class="top-navbar__left">
    <div class="brand-title">
      <img src="public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="brand-logo-img">
      <span>KopiKita <small>| Multi-Outlet System</small></span>
    </div>

    <nav class="top-nav-links" aria-label="Navigasi Halaman Utama">
      <?php if ($currentUser && has_role(['owner', 'manajer_pusat', 'gudang_pusat', 'akuntan'])): ?>
        <a href="central.php" class="top-nav-link <?= $activePage === 'central.php' ? 'active' : '' ?>">Pusat &amp; Distribusi</a>
      <?php elseif ($currentUser && has_role(['manajer', 'staff_gudang'])): ?>
        <a href="central.php?tab=transfers" class="top-nav-link <?= $activePage === 'central.php' ? 'active' : '' ?>">Request Restok</a>
      <?php endif; ?>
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
      <?php if ($currentUser && has_role(['owner', 'manajer_pusat', 'manajer', 'akuntan', 'kasir', 'barista', 'staff_gudang'])): ?>
        <a href="shifts.php" class="top-nav-link <?= $activePage === 'shifts.php' ? 'active' : '' ?>">Jadwal Shift</a>
      <?php endif; ?>
      <?php if ($currentUser && has_role(['owner', 'manajer_pusat', 'manajer', 'akuntan', 'staff_gudang'])): ?>
        <a href="audit.php" class="top-nav-link <?= $activePage === 'audit.php' ? 'active' : '' ?>">Audit &amp; Opname</a>
        <a href="forecast_reports.php" class="top-nav-link <?= $activePage === 'forecast_reports.php' ? 'active' : '' ?>">Prediksi &amp; Ekspor</a>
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
      <?php
        $profileTitle = $displayName !== ''
            ? ($showRoleSuffix ? "{$displayName} ({$roleLabel})" : $displayName)
            : $roleLabel;
      ?>
      <div class="user-profile-badge" style="cursor:default;" title="<?= htmlspecialchars($profileTitle, ENT_QUOTES, 'UTF-8') ?>">
        <div class="user-avatar-circle">
          <?= htmlspecialchars(strtoupper(substr((string)($currentUser['username'] ?? 'U'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="user-profile-meta">
          <div class="user-profile-name" id="currentRoleBadge">
            <?= htmlspecialchars($displayName !== '' ? $displayName : $roleLabel, ENT_QUOTES, 'UTF-8') ?>
            <?php if ($showRoleSuffix): ?>
              <span class="user-profile-role">(<?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?>)</span>
            <?php endif; ?>
          </div>
          <div class="user-profile-outlet" id="currentOutletDisplay">
            <?php
              $unitBadge = match ($canonicalRole) {
                  'owner' => 'Owner (Semua Cabang)',
                  'akuntan' => 'Akuntan (Semua Cabang)',
                  'manajer_pusat', 'gudang_pusat' => 'KopiKita HQ (Pusat)',
                  default => !empty($currentUser['outlet_id'])
                      ? (string)($currentUser['outlet_name'] ?? 'Cabang #' . (int)$currentUser['outlet_id'])
                      : 'Cabang Tidak Terdaftar',
              };
            ?>
            <?= htmlspecialchars($unitBadge, ENT_QUOTES, 'UTF-8') ?>
          </div>
        </div>
      </div>

      <a href="index.php?logout=1" class="top-nav-link top-nav-link--logout" title="Keluar dari akun">
        <span aria-hidden="true">🚪</span><span>Keluar</span>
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
