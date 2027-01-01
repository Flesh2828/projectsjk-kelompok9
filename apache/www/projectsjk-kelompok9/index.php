<?php
/**
 * Halaman Login Staf & 6 Stakeholder RBAC (F01)
 * KopiKita - PHP Native 8.x & MariaDB via PDO
 * Login demo 1-klik telah dihapus; autentikasi wajib menggunakan password_verify().
 */
require_once __DIR__ . '/includes/auth.php';

// Handle Logout
if (isset($_GET['logout'])) {
    logout_user();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['flash_success'] = 'Anda telah berhasil keluar dari sistem.';
    header('Location: index.php');
    exit;
}

// Jika sudah login, langsung arahkan ke halaman utama sesuai peran
if (is_logged_in()) {
    $activeUser = current_user();
    header('Location: ' . get_role_home_page((string)($activeUser['role'] ?? '')));
    exit;
}

$error = '';
$success = '';
$lastUsername = '';

if (!empty($_SESSION['flash_error'])) {
    $error = (string)$_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}
if (!empty($_SESSION['flash_success'])) {
    $success = (string)$_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// Handle Form Login POST
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $lastUsername = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($lastUsername === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $user = login_user($lastUsername, $password);
        if ($user) {
            header('Location: ' . get_role_home_page((string)$user['role']));
            exit;
        }
        $error = 'Username atau password salah, atau akun tidak aktif. Silakan periksa kembali.';
    }
}

$rbacRoles = get_rbac_matrix();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita — Login Staf &amp; Manajemen</title>
  <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
  <link rel="stylesheet" href="public/css/kopikita-notify.css?v=<?= @filemtime(__DIR__ . '/public/css/kopikita-notify.css') ?: 1 ?>">
  <script src="public/js/kopikita-notify.js?v=<?= @filemtime(__DIR__ . '/public/js/kopikita-notify.js') ?: 1 ?>"></script>
  <style>
    .staff-login-page {
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 28px 16px;
      background:
        radial-gradient(circle at 12% 18%, rgba(197, 137, 64, 0.14) 0%, transparent 42%),
        radial-gradient(circle at 88% 82%, rgba(61, 35, 20, 0.12) 0%, transparent 45%),
        var(--color-bg-canvas);
      overflow-y: auto;
    }

    .staff-login-shell {
      width: 100%;
      max-width: 920px;
      display: grid;
      grid-template-columns: 1.05fr 1fr;
      background: #ffffff;
      border: 1px solid var(--color-border);
      border-radius: var(--radius-xl);
      box-shadow: var(--elevation-9);
      overflow: hidden;
    }

    .staff-login-brand {
      background: linear-gradient(155deg, var(--color-primary-darker) 0%, var(--color-primary-dark) 58%, var(--color-primary) 100%);
      color: #ffffff;
      padding: 36px 32px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 24px;
    }

    .staff-brand-top {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .staff-login-logo {
      width: 76px;
      height: 76px;
      object-fit: cover;
      border-radius: 14px;
      background: #faf5ee;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.28);
      flex-shrink: 0;
      display: block;
    }

    .staff-login-brand h1 {
      font-size: 26px;
      font-weight: 800;
      letter-spacing: -0.4px;
      line-height: 1.2;
      margin-bottom: 10px;
    }

    .staff-login-brand p {
      font-size: 13px;
      color: var(--color-accent-sand);
      line-height: 1.6;
    }

    .role-summary-box {
      background: rgba(255, 255, 255, 0.07);
      border: 1px solid rgba(255, 255, 255, 0.14);
      border-radius: var(--radius-lg);
      padding: 14px 16px;
    }

    .role-summary-title {
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--color-primary-light);
      margin-bottom: 10px;
    }

    .role-chip-grid {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }

    .role-info-chip {
      font-size: 11px;
      font-weight: 600;
      padding: 4px 10px;
      border-radius: var(--radius-full);
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid rgba(255, 255, 255, 0.16);
      color: #ffffff;
    }

    .staff-login-form-pane {
      padding: 36px 32px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .staff-login-form-pane h2 {
      font-size: 21px;
      font-weight: 800;
      color: var(--color-text-primary);
      margin-bottom: 4px;
    }

    .staff-login-subtitle {
      font-size: 13px;
      color: var(--color-text-tertiary);
      margin-bottom: 22px;
    }

    .password-input-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }

    .password-input-wrap .form-control-native {
      height: 42px;
      padding-right: 44px;
    }

    .btn-toggle-pw {
      position: absolute;
      right: 6px;
      width: 32px;
      height: 32px;
      border: none;
      border-radius: var(--radius-md);
      background: transparent;
      color: var(--color-text-tertiary);
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: background var(--transition-fast), color var(--transition-fast);
    }

    .btn-toggle-pw:hover,
    .btn-toggle-pw:focus-visible {
      background: var(--color-surface);
      color: var(--color-primary-dark);
      outline: none;
    }

    .staff-login-divider {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 22px 0 14px;
      font-size: 11px;
      color: var(--color-text-muted);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .staff-login-divider::before,
    .staff-login-divider::after {
      content: "";
      flex: 1;
      height: 1px;
      background: var(--color-border);
    }

    .member-portal-card {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 12px 14px;
      background: var(--color-primary-subtle);
      border: 1px solid var(--color-border-accent);
      border-radius: var(--radius-lg);
    }

    .member-portal-link {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 7px 12px;
      background: #ffffff;
      border: 1px solid var(--color-primary);
      border-radius: var(--radius-md);
      color: var(--color-primary);
      font-size: 12px;
      font-weight: 700;
      white-space: nowrap;
      transition: all var(--transition-fast);
    }

    .member-portal-link:hover {
      background: var(--color-primary);
      color: #ffffff;
    }

    @media (max-width: 760px) {
      .staff-login-shell {
        grid-template-columns: 1fr;
      }

      .staff-login-brand,
      .staff-login-form-pane {
        padding: 24px 20px;
      }

      .member-portal-card {
        flex-direction: column;
        align-items: flex-start;
      }
    }
  </style>
</head>
<body class="staff-login-page">

  <main class="staff-login-shell">
    <!-- Panel Kiri: Identitas KopiKita & Informasi Stakeholder -->
    <section class="staff-login-brand" aria-label="Informasi Sistem KopiKita">
      <div>
        <div class="staff-brand-top" style="margin-bottom:26px;">
          <img src="public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="staff-login-logo">
          <div>
            <div style="font-size:18px; font-weight:800; line-height:1.1;">KopiKita</div>
            <div style="font-size:11px; color:var(--color-accent-sand);">Multi-Outlet Operations System</div>
          </div>
        </div>

        <h1>Portal Operasional Staf &amp; Manajemen</h1>
        <p>
          Masuk dengan akun kerja terdaftar Anda untuk mengakses modul POS Kasir,
          Resep &amp; HPP Dinamis, Inventori Stok, atau Dashboard Laba-Rugi sesuai hak akses RBAC.
        </p>
      </div>

      <div class="role-summary-box">
        <div class="role-summary-title"><?= count($rbacRoles) ?> Peran Stakeholder Terdaftar (RBAC Ketat)</div>
        <div class="role-chip-grid">
          <?php foreach ($rbacRoles as $roleKey => $meta): ?>
            <span class="role-info-chip"><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php endforeach; ?>
        </div>
        <div style="font-size:11px; color:var(--color-accent-sand); margin-top:10px; line-height:1.45;">
          Setelah autentikasi berhasil, Anda otomatis diarahkan ke halaman kerja utama sesuai peran &amp; cabang akun.
        </div>
      </div>

      <div class="role-summary-box" style="margin-top:12px;">
        <div class="role-summary-title">Akun Pengujian Multi-Outlet (Password: <code style="color:#fff;">password123</code>)</div>
        <div style="font-size:11px; color:var(--color-accent-sand); line-height:1.55;">
          <div><strong style="color:#fff;">Pusat (HQ):</strong> <code>owner</code>, <code>manajer_pusat</code>, <code>gudang_pusat</code>, <code>akuntan</code></div>
          <div><strong style="color:#fff;">Kaliurang (1):</strong> <code>manajer_kaliurang</code>, <code>kasir_kaliurang</code>, <code>barista_kaliurang</code>, <code>gudang_kaliurang</code></div>
          <div><strong style="color:#fff;">Gejayan (2):</strong> <code>manajer_gejayan</code>, <code>kasir_gejayan</code>, <code>barista_gejayan</code>, <code>gudang_gejayan</code></div>
          <div><strong style="color:#fff;">Malioboro (3):</strong> <code>manajer_malioboro</code>, <code>kasir_malioboro</code>, <code>barista_malioboro</code>, <code>gudang_malioboro</code></div>
        </div>
      </div>
    </section>

    <!-- Panel Kanan: Form Login Asli -->
    <section class="staff-login-form-pane" aria-label="Formulir Login Staf">
      <h2>Masuk ke Akun Staf</h2>
      <p class="staff-login-subtitle">Gunakan username dan password yang diberikan administrator.</p>

      <?php if ($error !== ''): ?>
        <div class="native-alert native-alert--danger" role="alert" style="margin-bottom:16px;">
          <span>⚠️</span> <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <?php if ($success !== ''): ?>
        <div class="native-alert native-alert--success" role="status" style="margin-bottom:16px;">
          <span>✅</span> <span><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="index.php" style="display:flex; flex-direction:column; gap:14px;">
        <div class="form-group-custom">
          <label for="username">Username</label>
          <input
            type="text"
            id="username"
            name="username"
            class="form-control-native"
            style="height:42px;"
            value="<?= htmlspecialchars($lastUsername, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Masukkan username kerja"
            autocomplete="username"
            spellcheck="false"
            autocorrect="off"
            autocapitalize="none"
            enterkeyhint="next"
            required
            autofocus
          >
        </div>

        <div class="form-group-custom">
          <label for="password">Password</label>
          <div class="password-input-wrap">
            <input
              type="password"
              id="password"
              name="password"
              class="form-control-native"
              placeholder="Masukkan password akun"
              autocomplete="current-password"
              enterkeyhint="done"
              required
            >
            <button
              type="button"
              id="togglePasswordBtn"
              class="btn-toggle-pw"
              aria-label="Tampilkan password"
              aria-pressed="false"
              title="Tampilkan / sembunyikan password"
            >
              <svg id="eyeIconShow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg id="eyeIconHide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-checkout-primary" style="margin-top:6px; padding:12px 16px;">
          🔐 Masuk ke Sistem
        </button>
      </form>

      <div style="font-size:11px; color:var(--color-text-muted); margin-top:12px; text-align:center;">
        Lupa password? Hubungi <strong>Owner</strong> atau <strong>Manajer Outlet</strong> untuk reset akun.
      </div>

      <div class="staff-login-divider">Atau</div>

      <div class="member-portal-card">
        <div>
          <div style="font-size:12px; font-weight:700; color:var(--color-primary-dark);">Pelanggan KopiKita?</div>
          <div style="font-size:11px; color:var(--color-text-tertiary);">Cek saldo poin loyalitas &amp; voucher aktif Anda.</div>
        </div>
        <a href="member/login.php" class="member-portal-link">
          Portal Member &rarr;
        </a>
      </div>
    </section>
  </main>

  <script>
    (function () {
      const toggleBtn = document.getElementById('togglePasswordBtn');
      const passwordInput = document.getElementById('password');
      const eyeShow = document.getElementById('eyeIconShow');
      const eyeHide = document.getElementById('eyeIconHide');

      if (!toggleBtn || !passwordInput) return;

      toggleBtn.addEventListener('click', function () {
        const isShowing = passwordInput.type === 'text';
        passwordInput.type = isShowing ? 'password' : 'text';
        toggleBtn.setAttribute('aria-pressed', isShowing ? 'false' : 'true');
        toggleBtn.setAttribute('aria-label', isShowing ? 'Tampilkan password' : 'Sembunyikan password');
        if (eyeShow) eyeShow.style.display = isShowing ? 'block' : 'none';
        if (eyeHide) eyeHide.style.display = isShowing ? 'none' : 'block';
        passwordInput.focus();
      });
    })();
  </script>
</body>
</html>
