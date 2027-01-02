<?php
$publicPage = $publicPage ?? false; // flag to hide global UI for login/register pages
$activePage = $activePage ?? '';
$pageTitle  = $pageTitle ?? 'Portal Member';
$styleCssVer    = @filemtime(__DIR__ . '/../public/css/style.css') ?: 1;
$memberCssVer   = @filemtime(__DIR__ . '/../public/css/member.css') ?: 1;
$kkNotifyCssVer = @filemtime(__DIR__ . '/../public/css/kopikita-notify.css') ?: 1;
$kkNotifyJsVer  = @filemtime(__DIR__ . '/../public/js/kopikita-notify.js') ?: 1;
$memberJsVer    = @filemtime(__DIR__ . '/../public/js/member.js') ?: 1;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KopiKita — <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/jpeg" href="../public/img/kopikita-logo.jpeg">
    <link rel="stylesheet" href="../public/css/style.css?v=<?= $styleCssVer ?>">
    <link rel="stylesheet" href="../public/css/kopikita-notify.css?v=<?= $kkNotifyCssVer ?>">
    <link rel="stylesheet" href="../public/css/member.css?v=<?= $memberCssVer ?>">
    <script src="../public/js/kopikita-notify.js?v=<?= $kkNotifyJsVer ?>"></script>
    <script src="../public/js/member-data.js" defer></script>
    <script src="../public/js/member.js?v=<?= $memberJsVer ?>" defer></script>
</head>
<body class="<?= $publicPage ? 'staff-login-page member-auth-page' : 'app-shell member-app-shell' ?>"<?= $publicPage ? '' : ' style="overflow-y:auto;"' ?>>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
      <symbol id="icon-cup" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v2M14 2v2M6 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/></symbol>
      <symbol id="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
      <symbol id="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 10 8 10 8a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3 8 10 8a9.74 9.74 0 0 0 5.39-1.61"/><path d="M14.12 14.12A3 3 0 1 1 9.88 9.88"/><line x1="2" y1="2" x2="22" y2="22"/></symbol>
      <symbol id="icon-star" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></symbol>
      <symbol id="icon-ticket" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/><path d="M13 5v2M13 11v2M13 17v2"/></symbol>
      <symbol id="icon-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
      <symbol id="icon-home" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></symbol>
      <symbol id="icon-history" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></symbol>
      <symbol id="icon-user" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></symbol>
    </svg>

<?php if (!$publicPage): ?>
    <!-- Top Navigation Header (konsisten dengan includes/navbar.php) -->
    <header class="top-navbar">
      <div class="top-navbar__left">
        <a href="dashboard.php" class="brand-title">
          <img src="../public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="brand-logo-img">
          <span>KopiKita <small>| Portal Member</small></span>
        </a>

        <nav class="top-nav-links" aria-label="Navigasi Halaman Member">
          <a href="dashboard.php" class="top-nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
          <a href="history.php" class="top-nav-link <?= $activePage === 'history' ? 'active' : '' ?>">Riwayat Transaksi</a>
          <a href="vouchers.php" class="top-nav-link <?= $activePage === 'vouchers' ? 'active' : '' ?>">Voucher</a>
          <a href="profile.php" class="top-nav-link <?= $activePage === 'profile' ? 'active' : '' ?>">Profil</a>
        </nav>
      </div>

      <div class="top-navbar__right">
        <span class="status-pill">
          <span class="dot dot--online"></span> Online
        </span>

        <a href="profile.php" class="user-profile-badge" title="Profil Member">
          <div class="user-avatar-circle" id="nav-member-avatar">M</div>
          <div class="user-profile-meta">
            <div class="user-profile-name" id="nav-member-name">Member KopiKita</div>
            <div class="user-profile-outlet" id="nav-member-tier">Portal Loyalitas</div>
          </div>
        </a>

        <button type="button" id="nav-logout-btn" class="top-nav-link top-nav-link--logout" title="Keluar dari akun" style="border:none; cursor:pointer;">
          <span aria-hidden="true">🚪</span><span>Logout</span>
        </button>
      </div>
    </header>
<?php endif; ?>

    <!-- Main content -->
    <main class="<?= $publicPage ? 'member-auth-main' : 'page-container' ?>" id="main-content">
        <?php if (isset($pageContent)) echo $pageContent; ?>
    </main>

    <!-- Toast container (fallback bila KKNotify tidak aktif) -->
    <div id="toast" style="position:fixed; top:16px; right:16px; z-index:9999;"></div>

<?php if (!$publicPage): ?>
    <script>
      document.addEventListener('DOMContentLoaded', async function () {
        var logoutBtn = document.getElementById('nav-logout-btn');
        if (logoutBtn) {
          logoutBtn.addEventListener('click', async function () {
            try { if (window.MemberAPI) await MemberAPI.logout(); } catch (e) {}
            window.location.replace('login.php');
          });
        }
        if (window.MemberAPI && typeof MemberAPI.getSession === 'function') {
          try {
            var m = await MemberAPI.getSession();
            if (m) {
              var name = String(m.name || 'Member KopiKita').trim();
              var av = document.getElementById('nav-member-avatar');
              var nm = document.getElementById('nav-member-name');
              var tr = document.getElementById('nav-member-tier');
              if (av) av.textContent = (name.charAt(0) || 'M').toUpperCase();
              if (nm) nm.textContent = name;
              if (tr) tr.textContent = (m.tier === 'Gold' ? 'Member Gold' : 'Member Regular') + ' • ' + (m.pointsActive || 0) + ' pts';
            }
          } catch (e) {}
        }
      });
    </script>
<?php endif; ?>
</body>
</html>
