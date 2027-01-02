<?php
$pageTitle = 'Masuk Member';
$publicPage = true; // hide global header/nav
ob_start();
?>
<div class="staff-login-shell">
  <!-- Panel Kiri: Identitas KopiKita & Keuntungan Member -->
  <section class="staff-login-brand" aria-label="Informasi Portal Member KopiKita">
    <div>
      <div class="staff-brand-top" style="margin-bottom:26px;">
        <img src="../public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="staff-login-logo">
        <div>
          <div style="font-size:18px; font-weight:800; line-height:1.1;">KopiKita</div>
          <div style="font-size:11px; color:var(--color-accent-sand);">Portal Member Resmi</div>
        </div>
      </div>

      <h1>Teman Ngopi &amp; Keuntungan Spesial Member</h1>
      <p>
        Kumpulkan poin setiap kali bertransaksi di seluruh cabang KopiKita dan tukarkan
        dengan beragam voucher minuman, camilan, hingga biji kopi pilihan.
      </p>
    </div>

    <div class="role-summary-box">
      <div class="role-summary-title">Keuntungan Eksklusif Member</div>
      <div class="role-chip-grid">
        <span class="role-info-chip">
          <svg aria-hidden="true"><use href="#icon-star"/></svg> Poin Tiap Pembelian
        </span>
        <span class="role-info-chip">
          <svg aria-hidden="true"><use href="#icon-ticket"/></svg> Voucher Hemat
        </span>
        <span class="role-info-chip">
          <svg aria-hidden="true"><use href="#icon-cup"/></svg> Bonus Gold 1,25&times;
        </span>
      </div>
      <div style="font-size:11px; color:var(--color-accent-sand); margin-top:10px; line-height:1.45;">
        Sebutkan nomor HP terdaftar Anda kepada kasir saat pembayaran agar poin langsung tercatat.
      </div>
    </div>

    <div class="role-summary-box" style="margin-top:12px;">
      <div class="role-summary-title">Informasi Keamanan Akun</div>
      <div style="font-size:11px; color:var(--color-accent-sand); line-height:1.55;">
        Lupa PIN? Reset PIN dilakukan langsung tatap muka di gerai KopiKita terdekat melalui <strong style="color:#fff;">Manajer Outlet</strong> demi menjaga keamanan poin Anda.
      </div>
    </div>
  </section>

  <!-- Panel Kanan: Formulir Login Member -->
  <section class="staff-login-form-pane" aria-label="Formulir Login Member">
    <h2>Masuk ke Akun Member</h2>
    <p class="staff-login-subtitle">Masukkan nomor HP dan PIN 6 digit untuk melihat poin &amp; voucher Anda.</p>

    <form id="login-form" style="display:flex; flex-direction:column; gap:14px;">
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
          autofocus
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
            autocomplete="current-password"
            required
          >
          <button
            type="button"
            id="toggle-pin"
            class="btn-toggle-pw"
            aria-label="Tampilkan PIN"
            aria-pressed="false"
            title="Tampilkan / sembunyikan PIN"
          >
            <svg class="icon" aria-hidden="true"><use href="#icon-eye"/></svg>
          </button>
        </div>
      </div>

      <button type="submit" class="btn-checkout-primary" style="margin-top:6px; padding:12px 16px;">
        🔐 Masuk ke Portal Member
      </button>
    </form>

    <div style="font-size:12px; color:var(--color-text-tertiary); margin-top:14px; text-align:center;">
      Belum punya akun member?
      <a href="register.php" style="color:var(--color-primary); font-weight:700;">Daftar Sekarang</a>
    </div>

    <div class="staff-login-divider">Atau</div>

    <div class="member-portal-card">
      <div>
        <div style="font-size:12px; font-weight:700; color:var(--color-primary-dark);">Staf atau Manajemen KopiKita?</div>
        <div style="font-size:11px; color:var(--color-text-tertiary);">Masuk ke modul POS Kasir, Inventori, dan Laba-Rugi.</div>
      </div>
      <a href="../index.php" class="member-portal-link">
        Portal Staf &rarr;
      </a>
    </div>
  </section>
</div>

<script>
  document.getElementById('toggle-pin').addEventListener('click', function () {
    const pin = document.getElementById('pin');
    const use = this.querySelector('use');
    const showing = pin.type === 'text';
    pin.type = showing ? 'password' : 'text';
    this.setAttribute('aria-pressed', showing ? 'false' : 'true');
    this.setAttribute('aria-label', showing ? 'Tampilkan PIN' : 'Sembunyikan PIN');
    use.setAttribute('href', showing ? '#icon-eye' : '#icon-eye-off');
    pin.focus();
  });
</script>
<?php
$pageContent = ob_get_clean();
include __DIR__ . '/../includes/member_layout.php';
?>
