<?php
/**
 * F10 - Audit Log, Void Transaksi & Stock Opname
 * KopiKita
 */
require_once __DIR__ . '/includes/auth.php';
init_default_session();

require_role(
    ['owner', 'manajer_pusat', 'manager', 'accountant', 'warehouse'],
    'index.php'
);

$currentUser = current_user();
$userRole = normalize_role((string)$currentUser['role']);

$db = getDb();
$outlets = $db->query(
    'SELECT id, name FROM outlets WHERE is_active = 1 ORDER BY id ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$isOwner = in_array($userRole, ['owner', 'manajer_pusat'], true);
$isManager = $userRole === 'manajer';
$isAccountant = $userRole === 'akuntan';
$isWarehouse = $userRole === 'staff_gudang';

$canViewLogs = $isOwner || $isManager || $isAccountant;
$canVoid = $isOwner || $isManager;
$canOpname = $isOwner || $isManager || $isWarehouse;
$canChooseOutlet = $isOwner;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KopiKita - Audit Log & Stock Opname</title>
    <link rel="icon" type="image/jpeg" href="public/img/kopikita-logo.jpeg">
    <link rel="stylesheet" href="public/css/style.css?v=<?= filemtime(__DIR__ . '/public/css/style.css') ?>">
    <link rel="stylesheet" href="public/css/audit.css?v=<?= filemtime(__DIR__ . '/public/css/audit.css') ?>">
</head>
<body class="app-shell" style="overflow-y:auto;">

<?php include __DIR__ . '/includes/navbar.php'; ?>

<main class="page-container audit-page">

    <section class="audit-page-heading">
        <div>
            <h1>Audit Log & Pengawasan Stok</h1>
            <p>Riwayat aktivitas, pembatalan transaksi, dan pemeriksaan stok outlet.</p>
        </div>
    </section>

    <nav class="category-filter-strip audit-tabs" aria-label="Menu Audit">

        <?php if ($canViewLogs): ?>
        <button type="button" class="filter-pill active"
                data-audit-tab="logs">
            Audit Log
        </button>
        <?php endif; ?>

        <?php if ($canVoid): ?>
        <button type="button" class="filter-pill"
                data-audit-tab="void">
            Void Transaksi
        </button>
        <?php endif; ?>

        <?php if ($canOpname): ?>
        <button type="button" class="filter-pill"
                data-audit-tab="opname">
            Stock Opname
        </button>
        <?php endif; ?>

    </nav>

    <?php if ($canViewLogs): ?>
    <section class="data-card audit-panel"
             id="auditLogsPanel">
        <header class="data-card__header">
            <div>
                <h2>Audit Log</h2>
                <p>Catatan aktivitas dan perubahan data sistem.</p>
            </div>
        </header>

        <div class="audit-toolbar">
            <input type="search" id="auditSearch"
                   class="form-control-native"
                   placeholder="Cari pengguna atau alasan...">

            <select id="auditActionFilter"
                    class="form-control-native">
                <option value="">Semua aktivitas</option>
                <option value="void_transaction">Void transaksi</option>
                <option value="stock_opname">Stock opname</option>
                <option value="stock_adjust">Penyesuaian stok</option>
            </select>

            <button type="button" class="btn-checkout-primary"
                    id="refreshAuditLogs">
                Muat Ulang
            </button>
        </div>

        <div class="table-responsive">
            <table class="native-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Role</th>
                        <th>Aktivitas</th>
                        <th>Target</th>
                        <th>ID Target</th>
                        <th>Alasan</th>
                        <th>Detail</th>
                    </tr>
                </thead>
                <tbody id="auditLogsBody"></tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($canVoid): ?>
    <section class="data-card audit-panel"
             id="auditVoidPanel" hidden>
        <header class="data-card__header">
            <div>
                <h2>Void Transaksi</h2>
                <p>Cari transaksi berdasarkan nomor invoice sebelum membatalkannya.</p>
            </div>
        </header>

        <form id="auditFindTransactionForm" class="audit-form">
            <label for="auditInvoice">Nomor Invoice</label>
            <div class="audit-inline-form">
                <input type="text" id="auditInvoice"
                       class="form-control-native"
                       placeholder="Masukkan nomor invoice (contoh: KPK-01-20261224-BA91)"
                       autocomplete="off"
                       required>
                <button type="submit" class="btn-checkout-primary">
                    Cari Transaksi
                </button>
            </div>
        </form>

        <div id="auditTransactionResult" hidden></div>

        <form id="auditVoidForm" class="audit-form" hidden>
            <div class="form-group-custom">
                <label for="auditVoidReason">Alasan pembatalan</label>
                <textarea id="auditVoidReason"
                          class="form-control-native"
                          minlength="5" required
                          placeholder="Jelaskan alasan pembatalan..."></textarea>
            </div>
            <button type="submit" class="btn-checkout-primary">
                Konfirmasi Void
            </button>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($canOpname): ?>
    <section class="data-card audit-panel"
             id="auditOpnamePanel"
             <?= $canViewLogs || $canVoid ? 'hidden' : '' ?>>

        <header class="data-card__header">
            <div>
                <h2>Stock Opname & Shrinkage</h2>
                <p>Bandingkan stok sistem dengan hasil penghitungan fisik.</p>
            </div>
        </header>

        <div class="audit-metrics">
            <div class="audit-metric">
                <span>Rata-rata Shrinkage (30 hari)</span>
                <strong id="averageShrinkage">0%</strong>
                <small>Target maksimal 2%</small>
            </div>
        </div>

        <form id="auditOpnameForm" class="audit-form">

            <?php if ($canChooseOutlet): ?>
            <div class="form-group-custom">
                <label for="auditOutlet">Outlet</label>
                <select id="auditOutlet" class="form-control-native">
                    <?php foreach ($outlets as $outlet): ?>
                    <option value="<?= (int)$outlet['id'] ?>">
                        <?= htmlspecialchars($outlet['name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group-custom">
                <label for="auditIngredient">Bahan Baku</label>
                <select id="auditIngredient"
                        class="form-control-native" required>
                    <option value="">Pilih bahan baku</option>
                </select>
            </div>

            <div class="form-group-custom">
                <label for="auditSystemStock">Stok Sistem</label>
                <input type="text" id="auditSystemStock"
                       class="form-control-native" readonly>
            </div>

            <div class="form-group-custom">
                <label for="auditPhysicalStock">Stok Fisik</label>
                <input type="number" id="auditPhysicalStock"
                       class="form-control-native"
                       min="0" step="0.01" required>
            </div>

            <div class="form-group-custom">
                <label for="auditDifference">Selisih Stok</label>
                <input type="text" id="auditDifference"
                       class="form-control-native" readonly>
            </div>

            <div class="form-group-custom">
                <label for="auditOpnameReason">Alasan / Catatan</label>
                <textarea id="auditOpnameReason"
                          class="form-control-native"
                          minlength="5" required
                          placeholder="Jelaskan hasil pemeriksaan stok..."></textarea>
            </div>

            <button type="submit" class="btn-checkout-primary">
                Simpan Stock Opname
            </button>
        </form>

        <div class="table-responsive audit-history">
            <h3>Riwayat Stock Opname</h3>
            <table class="native-table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Tanggal</th>
                        <th>Outlet</th>
                        <th>Bahan</th>
                        <th>Stok Sistem</th>
                        <th>Stok Fisik</th>
                        <th>Selisih</th>
                        <th>Dampak Biaya</th>
                    </tr>
                </thead>
                <tbody id="auditOpnameHistoryBody"></tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <div id="auditNotification"
         class="audit-notification"
         role="status" aria-live="polite"></div>

</main>

<script>
window.auditConfig = <?= json_encode([
    'role' => $userRole,
    'canViewLogs' => $canViewLogs,
    'canVoid' => $canVoid,
    'canOpname' => $canOpname,
    'canChooseOutlet' => $canChooseOutlet,
    'outlets' => $outlets
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>

<script src="public/js/audit.js?v=<?= filemtime(__DIR__ . '/public/js/audit.js') ?>" defer></script>
</body>
</html>
