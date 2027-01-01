<?php
require_once __DIR__ . '/includes/auth.php';
init_default_session();
require_role(['owner', 'manajer_pusat', 'manager', 'accountant', 'cashier', 'barista', 'warehouse'], 'index.php');

$currentUser = current_user();
$db = getDb();
$outlets = $db->query('SELECT id, name FROM outlets WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$normalizedRole = normalize_role((string) ($currentUser['role'] ?? ''));
$canManage = in_array($normalizedRole, ['owner', 'manajer_pusat', 'manajer'], true);
$canChooseOutlet = in_array($normalizedRole, ['owner', 'manajer_pusat', 'manajer', 'akuntan'], true);
$canAttend = in_array($normalizedRole, ['kasir', 'barista', 'staff_gudang'], true);
$initialOutletId = $currentUser['outlet_id'] ?? null;
if ($canChooseOutlet && empty($initialOutletId) && !empty($outlets)) {
    $initialOutletId = $outlets[0]['id'];
}
$shiftPageConfig = [
    'userId' => (int) $currentUser['id'],
    'role' => $currentUser['role'],
    'outletId' => $initialOutletId !== null ? (int) $initialOutletId : null,
    'canManage' => $canManage,
    'canChooseOutlet' => $canChooseOutlet,
    'canAttend' => $canAttend,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita - Jadwal Shift & Presensi</title>
  <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
  <link rel="stylesheet" href="public/css/shifts.css?v=<?= filemtime(__DIR__ . '/public/css/shifts.css') ?>">
</head>
<body class="app-shell shift-shell">
  <?php include __DIR__ . '/includes/navbar.php'; ?>

  <main class="page-container shift-page" id="shiftApp">
    <header class="shift-heading">
      <div>
        <p class="shift-eyebrow">Operasional SDM</p>
        <h1>Jadwal Shift & Presensi</h1>
        <p class="shift-heading__sub">Roster mingguan untuk tim KopiKita di setiap cabang.</p>
      </div>
      <div class="shift-heading__role">
        <span class="shift-role-pill"><?= htmlspecialchars(strtoupper($currentUser['role']), ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars($currentUser['full_name'] ?? $currentUser['username'], ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </header>

    <div class="native-alert shift-alert" id="shiftAlert" role="alert" hidden></div>

    <section class="shift-toolbar data-card" aria-label="Filter jadwal">
      <div class="shift-week-nav">
        <button class="filter-pill" id="previousWeekButton" type="button" aria-label="Minggu lalu">‹ Minggu Lalu</button>
        <button class="filter-pill shift-this-week" id="thisWeekButton" type="button">Minggu Ini</button>
        <button class="filter-pill" id="nextWeekButton" type="button" aria-label="Minggu depan">Minggu Depan ›</button>
        <span class="shift-week-label" id="weekLabel" aria-live="polite"></span>
      </div>
      <div class="shift-filters">
        <?php if ($canChooseOutlet): ?>
          <label class="shift-filter-field" for="outletFilter">
            <span>Cabang</span>
            <select class="form-control-native" id="outletFilter">
              <option value="">Semua Cabang</option>
              <?php foreach ($outlets as $outlet): ?>
                <option value="<?= (int) $outlet['id'] ?>" <?= (string) $initialOutletId === (string) $outlet['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($outlet['name'], ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php else: ?>
          <div class="shift-filter-field">
            <span>Cabang</span>
            <strong><?= htmlspecialchars($currentUser['outlet_name'] ?? 'Cabang akun', ENT_QUOTES, 'UTF-8') ?></strong>
          </div>
        <?php endif; ?>
        <label class="shift-toggle">
          <input type="checkbox" id="mineOnlyToggle">
          <span>Jadwal Saya</span>
        </label>
        <?php if ($canManage): ?>
          <button class="btn-checkout-primary shift-add-button" id="addShiftButton" type="button">＋ Tambah Shift</button>
          <button class="filter-pill shift-copy-button" id="copyRosterButton" type="button">Salin Roster Minggu Lalu</button>
        <?php endif; ?>
      </div>
    </section>

    <section class="shift-summary-cards" aria-label="Ringkasan roster">
      <article class="kpi-card kpi-card--primary">
        <span class="kpi-label">Total Shift Minggu Ini</span>
        <strong class="kpi-value" id="totalShiftValue">—</strong>
        <span class="kpi-sub">Shift terjadwal pada minggu terpilih</span>
      </article>
      <article class="kpi-card kpi-card--success">
        <span class="kpi-label">Staf Dijadwalkan Hari Ini</span>
        <strong class="kpi-value" id="todayStaffValue">—</strong>
        <span class="kpi-sub">Staf unik dengan jadwal hari ini</span>
      </article>
      <article class="kpi-card kpi-card--dark">
        <span class="kpi-label">Total Jam Terjadwal</span>
        <strong class="kpi-value" id="totalHoursValue">—</strong>
        <span class="kpi-sub">Akumulasi jam roster minggu ini</span>
      </article>
      <article class="kpi-card shift-attendance-card">
        <span class="kpi-label">Presensi Hari Ini</span>
        <div class="shift-attendance-actions" id="attendanceActions">
          <span class="kpi-sub">Tidak ada shift presensi untuk akun ini.</span>
        </div>
      </article>
    </section>

    <section class="data-card shift-calendar-card">
      <header class="data-card__header shift-section-header">
        <div>
          <h2>Kalender Roster Mingguan</h2>
          <p class="shift-section-sub">Senin sampai Minggu · klik tanggal untuk menambah shift</p>
        </div>
        <div class="shift-legend" aria-label="Legenda tipe shift">
          <span class="shift-type shift-type--pagi">Pagi</span>
          <span class="shift-type shift-type--siang">Siang</span>
          <span class="shift-type shift-type--malam">Malam</span>
          <span class="shift-type shift-type--full">Full</span>
        </div>
      </header>
      <div class="shift-calendar-scroll">
        <div class="shift-calendar" id="shiftCalendar" aria-live="polite"></div>
      </div>
      <div class="shift-empty" id="shiftLoading">Memuat roster…</div>
    </section>

    <section class="data-card shift-work-summary">
      <header class="data-card__header shift-section-header">
        <div>
          <h2>Jam Kerja & Kehadiran per Staf</h2>
          <p class="shift-section-sub">Rekap berdasarkan roster minggu terpilih</p>
        </div>
      </header>
      <div class="table-responsive">
        <table class="native-table">
          <thead>
            <tr>
              <th>Staf</th>
              <th>Cabang</th>
              <th>Role</th>
              <th>Total Shift</th>
              <th>Jam Terjadwal</th>
              <th>Sedang Shift</th>
              <th>Selesai</th>
              <th>Absen</th>
            </tr>
          </thead>
          <tbody id="staffSummaryBody">
            <tr><td colspan="8" class="shift-table-empty">Memuat ringkasan…</td></tr>
          </tbody>
        </table>
      </div>
    </section>
  </main>

  <?php if ($canManage): ?>
    <div class="shift-modal" id="shiftModal" aria-hidden="true">
      <div class="shift-modal__backdrop" data-close-modal></div>
      <section class="shift-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="shiftModalTitle">
        <header class="shift-modal__header">
          <div>
            <p class="shift-eyebrow">Roster Cabang</p>
            <h2 id="shiftModalTitle">Tambah Shift</h2>
          </div>
          <button class="shift-modal__close" id="closeShiftModalButton" type="button" aria-label="Tutup">&times;</button>
        </header>
        <form id="shiftForm">
          <div class="shift-modal__body">
            <input type="hidden" id="shiftId">
            <input type="hidden" id="shiftOutletId">
            <label class="form-group-custom">
              <span>Staf *</span>
              <select class="form-control-native" id="shiftStaff" required>
                <option value="">Pilih staf…</option>
              </select>
            </label>
            <label class="form-group-custom">
              <span>Tanggal *</span>
              <input class="form-control-native" id="shiftDate" type="date" required>
            </label>
            <label class="form-group-custom">
              <span>Tipe Shift *</span>
              <select class="form-control-native" id="shiftType" required>
                <option value="pagi">Pagi</option>
                <option value="siang">Siang</option>
                <option value="malam">Malam</option>
                <option value="full">Full</option>
              </select>
            </label>
            <div class="shift-time-fields">
              <label class="form-group-custom">
                <span>Jam Mulai *</span>
                <input class="form-control-native" id="shiftStartTime" type="time" required>
              </label>
              <label class="form-group-custom">
                <span>Jam Selesai *</span>
                <input class="form-control-native" id="shiftEndTime" type="time" required>
              </label>
            </div>
            <label class="form-group-custom">
              <span>Catatan</span>
              <textarea class="form-control-native shift-notes-input" id="shiftNotes" maxlength="255" rows="3"></textarea>
            </label>
            <p class="shift-form-hint">Shift harus selesai setelah jam mulai dan tidak dapat melewati tengah malam.</p>
            <p class="shift-form-error" id="shiftFormError" role="alert" hidden></p>
          </div>
          <footer class="shift-modal__footer">
            <button class="filter-pill" id="cancelShiftButton" type="button">Batal</button>
            <button class="btn-checkout-primary" id="saveShiftButton" type="submit">Simpan Shift</button>
          </footer>
        </form>
      </section>
    </div>
  <?php endif; ?>

  <script>
    window.shiftPageConfig = <?= json_encode($shiftPageConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  </script>
  <script src="public/js/shifts.js?v=<?= filemtime(__DIR__ . '/public/js/shifts.js') ?>" defer></script>
</body>
</html>
