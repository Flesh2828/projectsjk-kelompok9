<?php
$pageTitle = 'Daftar Member';
$publicPage = true; // hide global header/nav
ob_start();
?>
<div class="staff-login-shell">
  <!-- Panel Kiri: Identitas KopiKita & Keuntungan Member -->
  <section class="staff-login-brand" aria-label="Informasi Pendaftaran Member KopiKita">
    <div>
      <div class="staff-brand-top" style="margin-bottom:26px;">
        <img src="../public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="staff-login-logo">
        <div>
          <div style="font-size:18px; font-weight:800; line-height:1.1;">KopiKita</div>
          <div style="font-size:11px; color:var(--color-accent-sand);">Portal Member Resmi</div>
        </div>
      </div>

      <h1>Bergabung Jadi Member KopiKita</h1>
      <p>
        Daftar gratis dalam hitungan detik menggunakan nomor HP aktif Anda.
        Nikmati poin loyalitas dan penawaran eksklusif di semua cabang KopiKita.
      </p>
    </div>

    <div class="role-summary-box">
      <div class="role-summary-title">Cara Kerja Poin Loyalitas</div>
      <div class="role-chip-grid">
        <span class="role-info-chip">
          <svg aria-hidden="true"><use href="#icon-star"/></svg> Rp10.000 = 1 Poin
        </span>
        <span class="role-info-chip">
          <svg aria-hidden="true"><use href="#icon-ticket"/></svg> Tukar Voucher
        </span>
        <span class="role-info-chip">
          <svg aria-hidden="true"><use href="#icon-cup"/></svg> Tier Gold 100 Poin
        </span>
      </div>
      <div style="font-size:11px; color:var(--color-accent-sand); margin-top:10px; line-height:1.45;">
        Gunakan PIN 6 angka yang mudah diingat untuk menjaga keamanan saldo poin dan voucher Anda.
      </div>
    </div>
  </section>

  <!-- Panel Kanan: Formulir Registrasi Member -->
  <section class="staff-login-form-pane" aria-label="Formulir Pendaftaran Member">
    <h2>Buat Akun Member Baru</h2>
    <p class="staff-login-subtitle">Isi data diri di bawah ini untuk mulai mengumpulkan poin.</p>

    <form id="register-form" style="display:flex; flex-direction:column; gap:12px;">
      <div class="form-group-custom">
        <label for="name">Nama Lengkap</label>
        <input
          type="text"
          id="name"
          name="name"
          class="form-control-native"
          style="height:42px;"
          placeholder="Contoh: Raka Pratama"
          autocomplete="name"
          required
          autofocus
        >
      </div>

      <div class="form-group-custom">
        <label for="phone">Nomor HP</label>
        <input
          type="tel"
          id="phone"
          name="phone"
          class="form-control-native"
          style="height:42px;"
          placeholder="08xx xxxx xxxx"
          autocomplete="tel"
          inputmode="tel"
          required
        >
      </div>

      <div class="form-group-custom">
        <label for="pin">PIN 6 Digit</label>
        <div class="password-input-wrap">
          <input
            type="password"
            id="pin"
            name="pin"
            class="form-control-native"
            inputmode="numeric"
            minlength="6"
            maxlength="6"
            placeholder="••••••"
            autocomplete="new-password"
            required
          >
          <button
            type="button"
            class="btn-toggle-pw js-toggle-pin"
            data-target="pin"
            aria-label="Tampilkan PIN"
            aria-pressed="false"
            title="Tampilkan / sembunyikan PIN"
          >
            <svg class="icon" aria-hidden="true"><use href="#icon-eye"/></svg>
          </button>
        </div>
      </div>

      <div class="form-group-custom">
        <label for="pin2">Konfirmasi PIN</label>
        <div class="password-input-wrap">
          <input
            type="password"
            id="pin2"
            name="pin2"
            class="form-control-native"
            inputmode="numeric"
            minlength="6"
            maxlength="6"
            placeholder="••••••"
            autocomplete="new-password"
            required
          >
          <button
            type="button"
            class="btn-toggle-pw js-toggle-pin"
            data-target="pin2"
            aria-label="Tampilkan Konfirmasi PIN"
            aria-pressed="false"
            title="Tampilkan / sembunyikan PIN"
          >
            <svg class="icon" aria-hidden="true"><use href="#icon-eye"/></svg>
          </button>
        </div>
      </div>

      <button type="submit" class="btn-checkout-primary" style="margin-top:6px; padding:12px 16px;">
        ✨ Daftar Sekarang
      </button>
    </form>

    <div style="font-size:12px; color:var(--color-text-tertiary); margin-top:14px; text-align:center;">
      Sudah punya akun member?
      <a href="login.php" style="color:var(--color-primary); font-weight:700;">Masuk di sini</a>
    </div>

    <div class="staff-login-divider">Atau</div>

    <div class="member-portal-card">
      <div>
        <div style="font-size:12px; font-weight:700; color:var(--color-primary-dark);">Staf atau Manajemen KopiKita?</div>
        <div style="font-size:11px; color:var(--color-text-tertiary);">Masuk ke portal operasional internal.</div>
      </div>
      <a href="../index.php" class="member-portal-link">
        Portal Staf &rarr;
      </a>
    </div>
  </section>
</div>

<script>
  document.querySelectorAll('.js-toggle-pin').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(this.getAttribute('data-target'));
      if (!input) return;
      var use = this.querySelector('use');
      var showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      this.setAttribute('aria-pressed', showing ? 'false' : 'true');
      if (use) use.setAttribute('href', showing ? '#icon-eye' : '#icon-eye-off');
      input.focus();
    });
  });
</script>
<?php
$pageContent = ob_get_clean();
include __DIR__ . '/../includes/member_layout.php';
?>
