/**
 * KopiKita — Central HQ (Pusat & Distribusi) Controller
 * Pure Vanilla JavaScript (ES6+), zero framework dependencies.
 */
(function () {
  'use strict';

  const cfg = window.CENTRAL_CONFIG || {};
  const state = {
    activeTab: cfg.initialTab || 'transfers',
    hqStockItems: [],
    hqBranches: Array.isArray(cfg.branches) ? cfg.branches : [],
    transfers: [],
    transferStatusFilter: 'all',
    transferOutletFilter: 'all',
    branchIngredientsCache: {},
    staffData: null,
  };

  const ROLE_LABELS = {
    owner: 'Owner',
    manajer_pusat: 'Manajer Pusat',
    gudang_pusat: 'Gudang Pusat',
    akuntan: 'Akuntan',
    manajer: 'Manajer Outlet',
    kasir: 'Kasir',
    barista: 'Barista',
    staff_gudang: 'Staf Gudang',
  };

  const STATUS_META = {
    requested: { label: 'Menunggu Approval', cls: 'central-badge--requested' },
    in_transit: { label: 'Dalam Pengiriman', cls: 'central-badge--in_transit' },
    received: { label: 'Diterima', cls: 'central-badge--received' },
    rejected: { label: 'Ditolak', cls: 'central-badge--rejected' },
    cancelled: { label: 'Dibatalkan', cls: 'central-badge--cancelled' },
  };

  const LOG_TYPE_LABELS = {
    supplier_in: 'Barang Masuk Supplier',
    opname_adjust: 'Penyesuaian Opname',
    transfer_out: 'Kirim ke Cabang',
    transfer_return: 'Retur Transfer',
  };

  function escHtml(value) {
    if (value === null || value === undefined) return '';
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatRupiah(amount) {
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      maximumFractionDigits: 0,
    }).format(Number(amount || 0));
  }

  function formatQty(val) {
    const num = Number(val || 0);
    return new Intl.NumberFormat('id-ID', {
      minimumFractionDigits: 0,
      maximumFractionDigits: 2,
    }).format(num);
  }

  function formatDateTime(dt) {
    if (!dt) return '-';
    return String(dt).replace('T', ' ').slice(0, 16);
  }

  function showBanner(message, type = 'success') {
    const el = document.getElementById('centralBanner');
    if (!el) return;
    el.hidden = false;
    el.className = `central-banner central-banner--${type === 'error' ? 'error' : 'success'}`;
    el.innerHTML = `<span>${escHtml(message)}</span><button type="button" class="btn-close-modal" aria-label="Tutup">&times;</button>`;
    const closeBtn = el.querySelector('button');
    if (closeBtn) {
      closeBtn.addEventListener('click', () => {
        el.hidden = true;
      });
    }
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function syncModalScrollLock() {
    const hasOpenModal = document.querySelectorAll('.native-modal.show').length > 0;
    if (hasOpenModal) {
      document.documentElement.classList.add('modal-open');
      document.body.classList.add('modal-open');
      document.documentElement.style.overflow = 'hidden';
      document.body.style.overflow = 'hidden';
    } else {
      document.documentElement.classList.remove('modal-open', 'no-scroll');
      document.body.classList.remove('modal-open', 'no-scroll');
      document.documentElement.style.overflow = '';
      document.body.style.overflow = '';
    }
  }

  window.openModal = function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add('show');
    syncModalScrollLock();
  };

  window.closeModal = function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
      modal.classList.remove('show');
    }
    syncModalScrollLock();
  };

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const openModals = document.querySelectorAll('.native-modal.show');
    if (openModals.length === 0) return;
    const topModal = openModals[openModals.length - 1];
    if (topModal && topModal.id) {
      window.closeModal(topModal.id);
    }
  });

  async function apiFetch(url, options = {}) {
    const fetchOpts = {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      ...options,
    };
    if (fetchOpts.body && typeof fetchOpts.body !== 'string') {
      fetchOpts.headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(fetchOpts.body);
    }

    const res = await fetch(url, fetchOpts);
    let data = {};
    try {
      data = await res.json();
    } catch (_) {
      data = {};
    }
    if (!res.ok) {
      throw new Error(data.error || `Gagal memproses permintaan (HTTP ${res.status}).`);
    }
    return data;
  }

  function switchTab(tabName) {
    const panel = document.getElementById(`panel-${tabName}`);
    if (!panel) return;
    state.activeTab = tabName;

    document.querySelectorAll('.central-tab').forEach((btn) => {
      btn.classList.toggle('is-active', btn.dataset.tab === tabName);
    });
    document.querySelectorAll('.central-panel').forEach((p) => {
      p.classList.toggle('is-active', p.id === `panel-${tabName}`);
    });

    try {
      const url = new URL(window.location.href);
      url.searchParams.set('tab', tabName);
      window.history.replaceState({}, '', url.toString());
    } catch (_) {
      // Abaikan bila history API dibatasi
    }

    if (tabName === 'overview' && cfg.canViewOverview) loadOverview();
    if (tabName === 'hq_stock' && cfg.canViewHqStock) {
      loadHqStock();
      loadHqLogs();
    }
    if (tabName === 'transfers') loadTransfers();
    if (tabName === 'master' && cfg.canViewMaster) loadBranchesAndStaff();
  }

  function updatePendingBadge(count) {
    const badge = document.getElementById('tabBadgePending');
    if (!badge) return;
    const n = Number(count || 0);
    badge.textContent = String(n);
    badge.hidden = n <= 0;
  }

  // =========================================================================
  // TAB 1: OVERVIEW
  // =========================================================================
  async function loadOverview() {
    if (!cfg.canViewOverview) return;
    const tbody = document.getElementById('overviewBranchesBody');
    try {
      const data = await apiFetch('api/central.php?action=overview');
      const kpi = data.kpi || {};
      const elVal = document.getElementById('kpiHqValuation');
      const elSkus = document.getElementById('kpiHqSkus');
      const elReq = document.getElementById('kpiRequestedCount');
      const elTr = document.getElementById('kpiInTransitCount');
      const elCrit = document.getElementById('kpiBranchCritical');

      if (elVal) elVal.textContent = formatRupiah(kpi.hq_valuation);
      if (elSkus) elSkus.textContent = `${kpi.total_skus || 0} SKU aktif di HQ (${kpi.hq_critical_count || 0} menipis)`;
      if (elReq) elReq.textContent = String(kpi.requested_count || 0);
      if (elTr) elTr.textContent = String(kpi.in_transit_count || 0);
      if (elCrit) elCrit.textContent = String(kpi.total_branch_critical || 0);
      updatePendingBadge(kpi.requested_count || 0);

      if (!tbody) return;
      const branches = Array.isArray(data.branches) ? data.branches : [];
      if (!branches.length) {
        tbody.innerHTML = `<tr><td colspan="${cfg.canViewFinance ? 8 : 5}" class="central-empty">Belum ada cabang ritel aktif.</td></tr>`;
        return;
      }

      tbody.innerHTML = branches.map((b) => {
        const critBadge = b.critical_count > 0
          ? `<span class="central-badge central-badge--critical">⚠️ ${escHtml(b.critical_count)} Kritis</span>`
          : `<span class="central-badge central-badge--received">✓ Aman</span>`;

        const financeCells = cfg.canViewFinance
          ? `
            <td><strong>${escHtml(formatRupiah(b.today_omzet))}</strong></td>
            <td>${escHtml(b.today_transactions || 0)} trx</td>
            <td>${escHtml(formatRupiah(b.total_omzet))}</td>
          `
          : '';

        const dashBtn = cfg.canViewFinance
          ? `<a href="dashboard.php" class="filter-pill" style="padding:4px 9px; font-size:11px;">📊 Dashboard</a>`
          : '';
        const sendBtn = cfg.canManageHq
          ? `<button type="button" class="filter-pill central-btn-accent" style="padding:4px 9px; font-size:11px;" data-quick-dispatch="${escHtml(b.id)}">🚚 Kirim Restok</button>`
          : '';

        return `
          <tr>
            <td>
              <strong>${escHtml(b.name)}</strong>
              <div style="font-size:11px; color:var(--color-text-tertiary);">${escHtml(b.code)}</div>
            </td>
            ${financeCells}
            <td>${critBadge}</td>
            <td>${b.pending_requests > 0 ? `<span class="central-badge central-badge--requested">${escHtml(b.pending_requests)}</span>` : '0'}</td>
            <td>${b.in_transit_count > 0 ? `<span class="central-badge central-badge--in_transit">${escHtml(b.in_transit_count)}</span>` : '0'}</td>
            <td><div class="central-action-group">${dashBtn}${sendBtn}</div></td>
          </tr>
        `;
      }).join('');

      tbody.querySelectorAll('[data-quick-dispatch]').forEach((btn) => {
        btn.addEventListener('click', () => {
          openTransferCreateModal('direct', Number(btn.dataset.quickDispatch));
        });
      });
    } catch (err) {
      if (tbody) {
        tbody.innerHTML = `<tr><td colspan="${cfg.canViewFinance ? 8 : 5}" class="central-empty">${escHtml(err.message)}</td></tr>`;
      }
      showBanner(err.message, 'error');
    }
  }

  // =========================================================================
  // TAB 2: INVENTARIS GUDANG PUSAT & LOG MUTASI
  // =========================================================================
  async function loadHqStock() {
    if (!cfg.canViewHqStock) return;
    const thead = document.getElementById('hqStockThead');
    const tbody = document.getElementById('hqStockTbody');
    try {
      const data = await apiFetch('api/central.php?action=hq_stock');
      const branches = Array.isArray(data.branches) ? data.branches : [];
      const items = Array.isArray(data.items) ? data.items : [];
      state.hqBranches = branches;
      state.hqStockItems = items;

      if (thead) {
        const branchHeaders = branches.map((b) => {
          const shortName = String(b.name || '').replace(/^KopiKita\s+/i, '');
          return `<th>${escHtml(shortName)}</th>`;
        }).join('');
        thead.innerHTML = `
          <tr>
            <th>SKU</th>
            <th>Nama Bahan Baku</th>
            <th>Harga / Unit</th>
            <th>Stok HQ</th>
            <th>Valuasi HQ</th>
            ${branchHeaders}
            ${cfg.canManageHq ? '<th>Aksi HQ</th>' : ''}
          </tr>
        `;
      }

      if (!tbody) return;
      if (!items.length) {
        tbody.innerHTML = `<tr><td colspan="${5 + branches.length + (cfg.canManageHq ? 1 : 0)}" class="central-empty">Belum ada bahan baku terdaftar.</td></tr>`;
        return;
      }

      tbody.innerHTML = items.map((it) => {
        const hqCls = it.hq_is_critical ? 'central-stock-cell--critical' : 'central-stock-cell--ok';
        const branchCells = branches.map((b) => {
          const info = (it.branches && it.branches[String(b.id)]) || { current_stock: 0, is_critical: true };
          const cls = info.is_critical ? 'central-stock-cell--critical' : 'central-stock-cell--ok';
          const tag = info.is_critical ? '<span style="font-size:10px;">⚠️ Kritis</span>' : '<span style="font-size:10px; color:var(--color-success);">Aman</span>';
          return `<td><div class="central-stock-cell ${cls}">${escHtml(formatQty(info.current_stock))} ${escHtml(it.unit)}${tag}</div></td>`;
        }).join('');

        const actionCell = cfg.canManageHq
          ? `<td>
              <div class="central-action-group">
                <button type="button" class="filter-pill central-btn-success" style="padding:4px 8px; font-size:11px;" data-hq-in="${escHtml(it.ingredient_id)}">+ Masuk</button>
                <button type="button" class="filter-pill" style="padding:4px 8px; font-size:11px;" data-hq-adj="${escHtml(it.ingredient_id)}">Opname</button>
              </div>
            </td>`
          : '';

        return `
          <tr>
            <td><code>${escHtml(it.sku)}</code></td>
            <td>
              <strong>${escHtml(it.name)}</strong>
              <div style="font-size:11px; color:var(--color-text-tertiary);">Min Alert: ${escHtml(formatQty(it.min_stock_alert))} ${escHtml(it.unit)}</div>
            </td>
            <td>${escHtml(formatRupiah(it.cost_per_unit))}</td>
            <td><div class="central-stock-cell ${hqCls}">${escHtml(formatQty(it.hq_stock))} ${escHtml(it.unit)}</div></td>
            <td>${escHtml(formatRupiah(it.hq_valuation))}</td>
            ${branchCells}
            ${actionCell}
          </tr>
        `;
      }).join('');

      tbody.querySelectorAll('[data-hq-in]').forEach((btn) => {
        btn.addEventListener('click', () => openHqAdjustModal('supplier_in', Number(btn.dataset.hqIn)));
      });
      tbody.querySelectorAll('[data-hq-adj]').forEach((btn) => {
        btn.addEventListener('click', () => openHqAdjustModal('opname_adjust', Number(btn.dataset.hqAdj)));
      });
    } catch (err) {
      if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="central-empty">${escHtml(err.message)}</td></tr>`;
      showBanner(err.message, 'error');
    }
  }

  async function loadHqLogs() {
    if (!cfg.canViewHqStock) return;
    const tbody = document.getElementById('hqLogsTbody');
    const typeFilter = document.getElementById('hqLogTypeFilter')?.value || 'all';
    try {
      const data = await apiFetch(`api/central.php?action=hq_logs&change_type=${encodeURIComponent(typeFilter)}`);
      const logs = Array.isArray(data.logs) ? data.logs : [];
      if (!tbody) return;
      if (!logs.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="central-empty">Belum ada riwayat mutasi stok Gudang Pusat.</td></tr>';
        return;
      }

      tbody.innerHTML = logs.map((l) => {
        const diff = Number(l.qty_change || 0);
        const diffText = `${diff >= 0 ? '+' : ''}${formatQty(diff)} ${l.unit}`;
        const diffColor = diff >= 0 ? 'var(--color-success)' : 'var(--color-danger)';
        const label = LOG_TYPE_LABELS[l.change_type] || l.change_type;
        return `
          <tr>
            <td style="white-space:nowrap; font-size:12px;">${escHtml(formatDateTime(l.created_at))}</td>
            <td><span class="central-badge central-badge--cabang">${escHtml(label)}</span></td>
            <td><strong>${escHtml(l.ingredient_name)}</strong> <small>(${escHtml(l.sku)})</small></td>
            <td style="font-weight:700; color:${diffColor};">${escHtml(diffText)}</td>
            <td style="font-size:12px;">${escHtml(formatQty(l.stock_before))} → <strong>${escHtml(formatQty(l.stock_after))}</strong> ${escHtml(l.unit)}</td>
            <td><code>${escHtml(l.reference_code || '-')}</code></td>
            <td style="font-size:12px;">${escHtml(l.user_name || l.username)}</td>
            <td style="font-size:12px; color:var(--color-text-secondary);">${escHtml(l.notes || '-')}</td>
          </tr>
        `;
      }).join('');
    } catch (err) {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="central-empty">${escHtml(err.message)}</td></tr>`;
    }
  }

  function populateHqAdjustSelect(selectedId = 0) {
    const sel = document.getElementById('hqAdjustIngredient');
    if (!sel) return;
    sel.innerHTML = state.hqStockItems.map((it) => `
      <option value="${escHtml(it.ingredient_id)}" ${Number(it.ingredient_id) === Number(selectedId) ? 'selected' : ''}>
        ${escHtml(it.name)} (${escHtml(it.sku)}) — Stok HQ: ${escHtml(formatQty(it.hq_stock))} ${escHtml(it.unit)}
      </option>
    `).join('');
    syncHqAdjustIngredientInfo();
  }

  function syncHqAdjustIngredientInfo() {
    const sel = document.getElementById('hqAdjustIngredient');
    const infoEl = document.getElementById('hqAdjustCurrentInfo');
    const unitEl = document.getElementById('hqAdjustUnitLabel');
    const opUnitEl = document.getElementById('hqAdjustOpnameUnitLabel');
    const newStockEl = document.getElementById('hqAdjustNewStock');
    if (!sel) return;

    const ing = state.hqStockItems.find((i) => Number(i.ingredient_id) === Number(sel.value));
    if (!ing) return;
    if (infoEl) infoEl.textContent = `Stok HQ saat ini: ${formatQty(ing.hq_stock)} ${ing.unit} | Harga saat ini: ${formatRupiah(ing.cost_per_unit)}/${ing.unit}`;
    if (unitEl) unitEl.textContent = ing.unit;
    if (opUnitEl) opUnitEl.textContent = ing.unit;
    if (newStockEl && document.getElementById('hqAdjustMode').value === 'opname_adjust') {
      newStockEl.value = String(ing.hq_stock);
    }
  }

  async function openHqAdjustModal(mode, ingredientId = 0) {
    if (!state.hqStockItems.length) {
      await loadHqStock();
    }
    const modeInput = document.getElementById('hqAdjustMode');
    const titleEl = document.getElementById('hqAdjustModalTitle');
    const supRow = document.getElementById('hqSupplierQtyRow');
    const opnRow = document.getElementById('hqOpnameStockRow');
    const form = document.getElementById('hqAdjustForm');
    if (form) form.reset();

    modeInput.value = mode;
    if (mode === 'supplier_in') {
      titleEl.textContent = '➕ Barang Masuk Supplier (Gudang Pusat)';
      supRow.hidden = false;
      opnRow.hidden = true;
    } else {
      titleEl.textContent = '⚖️ Sesuaikan Stok Opname (Gudang Pusat)';
      supRow.hidden = true;
      opnRow.hidden = false;
    }

    populateHqAdjustSelect(ingredientId);
    openModal('hqAdjustModal');
  }

  async function submitHqAdjust() {
    const mode = document.getElementById('hqAdjustMode').value;
    const ingredientId = Number(document.getElementById('hqAdjustIngredient').value);
    const referenceCode = document.getElementById('hqAdjustRef').value.trim();
    const notes = document.getElementById('hqAdjustNotes').value.trim();

    const payload = {
      mode,
      ingredient_id: ingredientId,
      reference_code: referenceCode,
      notes,
    };

    if (mode === 'supplier_in') {
      const qty = Number(document.getElementById('hqAdjustQty').value);
      const newCostRaw = document.getElementById('hqAdjustNewCost').value.trim();
      if (!qty || qty <= 0) {
        showBanner('Jumlah barang masuk harus lebih dari 0.', 'error');
        return;
      }
      payload.qty = qty;
      if (newCostRaw !== '') payload.new_cost_per_unit = Number(newCostRaw);
    } else {
      const newStockRaw = document.getElementById('hqAdjustNewStock').value.trim();
      if (newStockRaw === '' || Number(newStockRaw) < 0) {
        showBanner('Stok fisik opname HQ tidak boleh negatif.', 'error');
        return;
      }
      payload.new_stock = Number(newStockRaw);
    }

    try {
      const res = await apiFetch('api/central.php?action=hq_stock_adjust', {
        method: 'POST',
        body: payload,
      });
      closeModal('hqAdjustModal');
      showBanner(res.message || 'Stok Gudang Pusat berhasil diperbarui.', 'success');
      await Promise.all([loadHqStock(), loadHqLogs(), loadOverview()]);
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  // =========================================================================
  // TAB 3: DISTRIBUSI & REQUEST RESTOK
  // =========================================================================
  async function loadTransfers() {
    const tbody = document.getElementById('transfersTbody');
    const qs = new URLSearchParams({
      action: 'transfers',
      status: state.transferStatusFilter,
    });
    if (!cfg.isBranchRole && state.transferOutletFilter !== 'all') {
      qs.set('outlet_id', state.transferOutletFilter);
    }

    try {
      const data = await apiFetch(`api/central.php?${qs.toString()}`);
      const list = Array.isArray(data.transfers) ? data.transfers : [];
      state.transfers = list;

      if (state.transferStatusFilter === 'all') {
        const pendingCount = list.filter((t) => t.status === 'requested').length;
        updatePendingBadge(pendingCount);
      }

      if (!tbody) return;
      if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="central-empty">Tidak ada data distribusi/permintaan restok pada filter ini.</td></tr>';
        return;
      }

      tbody.innerHTML = list.map((tr) => {
        const meta = STATUS_META[tr.status] || { label: tr.status, cls: 'central-badge--cancelled' };
        const itemsSummary = (tr.items || []).slice(0, 3).map((it) => {
          const qtyDisp = tr.status === 'received'
            ? formatQty(it.qty_received ?? it.qty_sent ?? it.qty_requested)
            : (tr.status === 'in_transit' ? formatQty(it.qty_sent ?? it.qty_requested) : formatQty(it.qty_requested));
          return `${escHtml(it.ingredient_name)} (<strong>${escHtml(qtyDisp)} ${escHtml(it.unit)}</strong>)`;
        }).join('<br>');
        const moreCount = (tr.items || []).length > 3 ? `<div style="font-size:11px; color:var(--color-text-tertiary);">+${(tr.items.length - 3)} item lainnya</div>` : '';

        const actions = [];
        if (tr.status === 'requested' && cfg.canManageHq) {
          actions.push(`<button type="button" class="filter-pill central-btn-success" style="padding:4px 9px; font-size:11px;" data-dispatch-id="${escHtml(tr.id)}">Setujui &amp; Kirim</button>`);
          actions.push(`<button type="button" class="filter-pill central-btn-danger" style="padding:4px 9px; font-size:11px;" data-reject-id="${escHtml(tr.id)}">Tolak</button>`);
        }
        if (tr.status === 'requested' && !cfg.isAkuntan && (cfg.isBranchRole || cfg.canManageHq)) {
          actions.push(`<button type="button" class="filter-pill" style="padding:4px 9px; font-size:11px;" data-cancel-id="${escHtml(tr.id)}">Batal</button>`);
        }
        if (tr.status === 'in_transit' && cfg.canReceiveTransfer) {
          actions.push(`<button type="button" class="filter-pill central-btn-accent" style="padding:4px 9px; font-size:11px;" data-receive-id="${escHtml(tr.id)}">Konfirmasi Terima</button>`);
        }
        actions.push(`<button type="button" class="filter-pill" style="padding:4px 9px; font-size:11px;" data-detail-id="${escHtml(tr.id)}">Detail</button>`);

        return `
          <tr>
            <td>
              <code><strong>${escHtml(tr.transfer_code)}</strong></code>
              ${tr.notes ? `<div style="font-size:11px; color:var(--color-text-tertiary); max-width:200px;">${escHtml(tr.notes)}</div>` : ''}
            </td>
            <td style="font-size:12px;">
              <div>${escHtml(tr.from_outlet_name)}</div>
              <div style="font-weight:700; color:var(--color-primary-dark);">→ ${escHtml(tr.to_outlet_name)}</div>
            </td>
            <td style="font-size:12px; line-height:1.45;">${itemsSummary}${moreCount}</td>
            <td>
              <span class="central-badge ${escHtml(meta.cls)}">${escHtml(meta.label)}</span>
              ${tr.reject_reason ? `<div style="font-size:11px; color:var(--color-danger); margin-top:4px;">${escHtml(tr.reject_reason)}</div>` : ''}
            </td>
            <td style="font-size:12px;">
              <div>${escHtml(tr.requested_by_name)}</div>
              <div style="color:var(--color-text-tertiary);">${escHtml(formatDateTime(tr.requested_at))}</div>
            </td>
            <td><div class="central-action-group">${actions.join('')}</div></td>
          </tr>
        `;
      }).join('');

      tbody.querySelectorAll('[data-dispatch-id]').forEach((btn) => {
        btn.addEventListener('click', () => openDispatchModal(Number(btn.dataset.dispatchId)));
      });
      tbody.querySelectorAll('[data-reject-id]').forEach((btn) => {
        btn.addEventListener('click', () => openRejectModal(Number(btn.dataset.rejectId)));
      });
      tbody.querySelectorAll('[data-cancel-id]').forEach((btn) => {
        btn.addEventListener('click', () => cancelTransfer(Number(btn.dataset.cancelId)));
      });
      tbody.querySelectorAll('[data-receive-id]').forEach((btn) => {
        btn.addEventListener('click', () => openReceiveModal(Number(btn.dataset.receiveId)));
      });
      tbody.querySelectorAll('[data-detail-id]').forEach((btn) => {
        btn.addEventListener('click', () => openDetailModal(Number(btn.dataset.detailId)));
      });
    } catch (err) {
      if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="central-empty">${escHtml(err.message)}</td></tr>`;
      showBanner(err.message, 'error');
    }
  }

  async function fetchBranchIngredients(outletId) {
    const data = await apiFetch(`api/central.php?action=branch_ingredients&outlet_id=${encodeURIComponent(outletId)}`);
    const items = Array.isArray(data.items) ? data.items : [];
    state.branchIngredientsCache[String(outletId)] = items;
    return items;
  }

  function buildIngredientOptions(items, selectedId = 0) {
    return items.map((it) => {
      const critTag = it.is_critical ? ' [KRITIS]' : '';
      return `<option value="${escHtml(it.ingredient_id)}" ${Number(it.ingredient_id) === Number(selectedId) ? 'selected' : ''}>
        ${escHtml(it.name)} (${escHtml(it.unit)})${escHtml(critTag)} — Cab: ${escHtml(formatQty(it.branch_stock))} | HQ: ${escHtml(formatQty(it.hq_stock))}
      </option>`;
    }).join('');
  }

  function appendTransferItemRow(items, preset = null) {
    const container = document.getElementById('transferItemRows');
    if (!container || !items.length) return;

    const row = document.createElement('div');
    row.className = 'central-item-row';
    const selId = preset ? preset.ingredient_id : items[0].ingredient_id;
    const qtyVal = preset ? preset.qty : '';
    const noteVal = preset ? (preset.item_note || '') : '';

    row.innerHTML = `
      <select class="form-control-native" data-role="ing">${buildIngredientOptions(items, selId)}</select>
      <input type="number" class="form-control-native" data-role="qty" min="0.01" step="any" placeholder="Jumlah" value="${escHtml(qtyVal)}">
      <input type="text" class="form-control-native" data-role="note" placeholder="Catatan item (opsional)" value="${escHtml(noteVal)}">
      <button type="button" class="central-btn-remove-row" title="Hapus baris">&times;</button>
    `;

    row.querySelector('.central-btn-remove-row').addEventListener('click', () => {
      row.remove();
    });
    container.appendChild(row);
  }

  async function openTransferCreateModal(mode, branchId = 0) {
    const modeInput = document.getElementById('transferCreateMode');
    const titleEl = document.getElementById('transferCreateTitle');
    const submitBtn = document.getElementById('btnSubmitTransferCreate');
    const branchSel = document.getElementById('transferTargetBranch');
    const hintEl = document.getElementById('transferCreateHint');
    const notesEl = document.getElementById('transferCreateNotes');
    const container = document.getElementById('transferItemRows');

    modeInput.value = mode;
    notesEl.value = '';
    container.innerHTML = '';

    if (mode === 'direct') {
      titleEl.textContent = '🚚 Kirim Stok Langsung dari Gudang Pusat';
      submitBtn.textContent = '🚚 Potong Stok HQ & Kirim';
      hintEl.textContent = 'Stok Gudang Pusat langsung dipotong saat pengiriman diberangkatkan (status: Dalam Pengiriman).';
    } else {
      titleEl.textContent = '➕ Ajukan Permintaan Restok ke Pusat';
      submitBtn.textContent = '📤 Kirim Permintaan Restok';
      hintEl.textContent = 'Permintaan akan menunggu persetujuan Gudang Pusat / Manajer Pusat.';
    }

    if (!cfg.isBranchRole && branchId > 0) {
      branchSel.value = String(branchId);
    }

    const activeBranchId = Number(branchSel.value || cfg.outletId || 0);
    if (activeBranchId > 0) {
      try {
        const items = await fetchBranchIngredients(activeBranchId);
        appendTransferItemRow(items);
      } catch (err) {
        showBanner(err.message, 'error');
      }
    }
    openModal('transferCreateModal');
  }

  async function autofillCriticalItems() {
    const branchSel = document.getElementById('transferTargetBranch');
    const container = document.getElementById('transferItemRows');
    const branchId = Number(branchSel.value || cfg.outletId || 0);
    if (branchId <= 0) return;

    try {
      const items = await fetchBranchIngredients(branchId);
      const critical = items.filter((it) => it.is_critical);
      if (!critical.length) {
        showBanner('Tidak ada bahan baku berstatus kritis di cabang tersebut saat ini.', 'success');
        return;
      }
      container.innerHTML = '';
      critical.forEach((it) => {
        appendTransferItemRow(items, {
          ingredient_id: it.ingredient_id,
          qty: it.suggested_qty,
          item_note: `Stok cabang ${formatQty(it.branch_stock)}/${formatQty(it.min_stock_alert)} ${it.unit}`,
        });
      });
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  async function submitTransferCreate() {
    const mode = document.getElementById('transferCreateMode').value;
    const toOutletId = Number(document.getElementById('transferTargetBranch').value || cfg.outletId || 0);
    const notes = document.getElementById('transferCreateNotes').value.trim();
    const rows = Array.from(document.querySelectorAll('#transferItemRows .central-item-row'));

    const items = [];
    for (const row of rows) {
      const ingId = Number(row.querySelector('[data-role="ing"]').value);
      const qty = Number(row.querySelector('[data-role="qty"]').value);
      const note = row.querySelector('[data-role="note"]').value.trim();
      if (!ingId || !qty || qty <= 0) continue;
      items.push({ ingredient_id: ingId, qty, item_note: note });
    }

    if (!items.length) {
      showBanner('Masukkan minimal 1 bahan baku dengan jumlah > 0.', 'error');
      return;
    }

    try {
      let res;
      if (mode === 'direct') {
        res = await apiFetch('api/central.php?action=transfer_dispatch', {
          method: 'POST',
          body: { mode: 'direct', to_outlet_id: toOutletId, notes, items },
        });
      } else {
        res = await apiFetch('api/central.php?action=transfer_request', {
          method: 'POST',
          body: { to_outlet_id: toOutletId, notes, items },
        });
      }
      closeModal('transferCreateModal');
      showBanner(res.message || 'Transfer berhasil diproses.', 'success');
      await loadTransfers();
      if (cfg.canViewOverview) loadOverview();
      if (cfg.canViewHqStock && mode === 'direct') {
        loadHqStock();
        loadHqLogs();
      }
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  function openDispatchModal(transferId) {
    const tr = state.transfers.find((t) => t.id === transferId);
    if (!tr) return;
    document.getElementById('dispatchTransferId').value = String(tr.id);
    document.getElementById('dispatchNotes').value = '';
    document.getElementById('dispatchSummary').innerHTML = `
      <strong>${escHtml(tr.transfer_code)}</strong> — Permintaan dari <strong>${escHtml(tr.to_outlet_name)}</strong>
      oleh ${escHtml(tr.requested_by_name)}.
    `;

    const tbody = document.getElementById('dispatchItemsTbody');
    tbody.innerHTML = (tr.items || []).map((it) => {
      const shortage = Number(it.hq_current_stock) < Number(it.qty_requested);
      return `
        <tr>
          <td><strong>${escHtml(it.ingredient_name)}</strong> <small>(${escHtml(it.sku)})</small></td>
          <td>${escHtml(formatQty(it.qty_requested))} ${escHtml(it.unit)}</td>
          <td>
            <span style="font-weight:700; color:${shortage ? 'var(--color-danger)' : 'var(--color-success)'};">
              ${escHtml(formatQty(it.hq_current_stock))} ${escHtml(it.unit)}
            </span>
            ${shortage ? '<div class="central-shortage-note">⚠️ Stok HQ kurang dari diminta!</div>' : ''}
          </td>
          <td style="width:160px;">
            <input type="number" class="form-control-native" min="0.01" step="any"
                   data-dispatch-ing="${escHtml(it.ingredient_id)}"
                   value="${escHtml(it.qty_requested)}">
          </td>
        </tr>
      `;
    }).join('');
    openModal('dispatchModal');
  }

  async function submitDispatch() {
    const transferId = Number(document.getElementById('dispatchTransferId').value);
    const notes = document.getElementById('dispatchNotes').value.trim();
    const items = Array.from(document.querySelectorAll('#dispatchItemsTbody [data-dispatch-ing]')).map((inp) => ({
      ingredient_id: Number(inp.dataset.dispatchIng),
      qty_sent: Number(inp.value),
    }));

    try {
      const res = await apiFetch('api/central.php?action=transfer_dispatch', {
        method: 'POST',
        body: { mode: 'approve', transfer_id: transferId, notes, items },
      });
      closeModal('dispatchModal');
      showBanner(res.message || 'Transfer berhasil dikirim.', 'success');
      await loadTransfers();
      if (cfg.canViewOverview) loadOverview();
      if (cfg.canViewHqStock) {
        loadHqStock();
        loadHqLogs();
      }
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  function openReceiveModal(transferId) {
    const tr = state.transfers.find((t) => t.id === transferId);
    if (!tr) return;
    document.getElementById('receiveTransferId').value = String(tr.id);
    document.getElementById('receiveNotes').value = '';
    document.getElementById('receiveSummary').innerHTML = `
      <strong>${escHtml(tr.transfer_code)}</strong> — Kiriman dari <strong>${escHtml(tr.from_outlet_name)}</strong>
      ke <strong>${escHtml(tr.to_outlet_name)}</strong>. Pastikan jumlah riil sesuai fisik.
    `;

    const tbody = document.getElementById('receiveItemsTbody');
    tbody.innerHTML = (tr.items || []).map((it) => {
      const sent = it.qty_sent !== null ? it.qty_sent : it.qty_requested;
      return `
        <tr data-recv-row="${escHtml(it.ingredient_id)}">
          <td><strong>${escHtml(it.ingredient_name)}</strong> <small>(${escHtml(it.sku)})</small></td>
          <td><strong>${escHtml(formatQty(sent))} ${escHtml(it.unit)}</strong></td>
          <td style="width:140px;">
            <input type="number" class="form-control-native" min="0" step="any" data-recv-qty value="${escHtml(sent)}">
          </td>
          <td>
            <input type="text" class="form-control-native" data-recv-note placeholder="Kosong bila sesuai">
          </td>
        </tr>
      `;
    }).join('');
    openModal('receiveModal');
  }

  async function submitReceive() {
    const transferId = Number(document.getElementById('receiveTransferId').value);
    const notes = document.getElementById('receiveNotes').value.trim();
    const items = Array.from(document.querySelectorAll('#receiveItemsTbody [data-recv-row]')).map((row) => ({
      ingredient_id: Number(row.dataset.recvRow),
      qty_received: Number(row.querySelector('[data-recv-qty]').value),
      item_note: row.querySelector('[data-recv-note]').value.trim(),
    }));

    try {
      const res = await apiFetch('api/central.php?action=transfer_receive', {
        method: 'POST',
        body: { transfer_id: transferId, notes, items },
      });
      closeModal('receiveModal');
      showBanner(res.message || 'Barang diterima dan stok cabang bertambah.', 'success');
      await loadTransfers();
      if (cfg.canViewOverview) loadOverview();
      if (cfg.canViewHqStock) loadHqStock();
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  function openRejectModal(transferId) {
    const tr = state.transfers.find((t) => t.id === transferId);
    if (!tr) return;
    document.getElementById('rejectTransferId').value = String(tr.id);
    document.getElementById('rejectReasonInput').value = '';
    document.getElementById('rejectTransferText').textContent = `Tolak permintaan ${tr.transfer_code} dari ${tr.to_outlet_name}?`;
    openModal('rejectModal');
  }

  async function submitReject() {
    const transferId = Number(document.getElementById('rejectTransferId').value);
    const reason = document.getElementById('rejectReasonInput').value.trim();
    if (reason.length < 3) {
      showBanner('Alasan penolakan wajib diisi minimal 3 karakter.', 'error');
      return;
    }

    try {
      const res = await apiFetch('api/central.php?action=transfer_reject', {
        method: 'POST',
        body: { transfer_id: transferId, reject_reason: reason },
      });
      closeModal('rejectModal');
      showBanner(res.message || 'Permintaan ditolak.', 'success');
      await loadTransfers();
      if (cfg.canViewOverview) loadOverview();
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  async function cancelTransfer(transferId) {
    const tr = state.transfers.find((t) => t.id === transferId);
    if (!tr) return;
    const confirmed = await KKNotify.confirm(`Batalkan permintaan restok ${tr.transfer_code}?`, {
      title: 'Batalkan Permintaan Restok',
      confirmText: 'Ya, Batalkan',
      cancelText: 'Kembali',
      danger: true,
    });
    if (!confirmed) return;

    try {
      const res = await apiFetch('api/central.php?action=transfer_cancel', {
        method: 'POST',
        body: { transfer_id: transferId },
      });
      showBanner(res.message || 'Permintaan dibatalkan.', 'success');
      await loadTransfers();
      if (cfg.canViewOverview) loadOverview();
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  function openDetailModal(transferId) {
    const tr = state.transfers.find((t) => t.id === transferId);
    if (!tr) return;
    const meta = STATUS_META[tr.status] || { label: tr.status, cls: 'central-badge--cancelled' };
    document.getElementById('detailModalTitle').textContent = `Detail ${tr.transfer_code}`;
    const body = document.getElementById('detailModalBody');

    const rowsHtml = (tr.items || []).map((it) => `
      <tr>
        <td><strong>${escHtml(it.ingredient_name)}</strong> <small>(${escHtml(it.sku)})</small></td>
        <td>${escHtml(formatQty(it.qty_requested))} ${escHtml(it.unit)}</td>
        <td>${it.qty_sent !== null ? `${escHtml(formatQty(it.qty_sent))} ${escHtml(it.unit)}` : '-'}</td>
        <td>${it.qty_received !== null ? `${escHtml(formatQty(it.qty_received))} ${escHtml(it.unit)}` : '-'}</td>
        <td style="font-size:12px;">${escHtml(it.item_note || '-')}</td>
      </tr>
    `).join('');

    body.innerHTML = `
      <div class="central-detail-meta">
        <div>Status<span style="display:block; margin-top:4px;"><span class="central-badge ${escHtml(meta.cls)}">${escHtml(meta.label)}</span></span></div>
        <div>Asal → Tujuan<strong>${escHtml(tr.from_outlet_name)} → ${escHtml(tr.to_outlet_name)}</strong></div>
        <div>Pemohon<strong>${escHtml(tr.requested_by_name)} (${escHtml(formatDateTime(tr.requested_at))})</strong></div>
        <div>Disetujui Oleh<strong>${escHtml(tr.approved_by_name || '-')} ${tr.approved_at ? `(${escHtml(formatDateTime(tr.approved_at))})` : ''}</strong></div>
        <div>Diterima Oleh<strong>${escHtml(tr.received_by_name || '-')} ${tr.received_at ? `(${escHtml(formatDateTime(tr.received_at))})` : ''}</strong></div>
        ${tr.reject_reason ? `<div>Alasan Penolakan<strong style="color:var(--color-danger);">${escHtml(tr.reject_reason)}</strong></div>` : ''}
      </div>
      ${tr.notes ? `<p style="font-size:12.5px; color:var(--color-text-secondary); margin-bottom:10px;"><strong>Catatan:</strong> ${escHtml(tr.notes)}</p>` : ''}
      <div class="table-responsive">
        <table class="native-table central-table">
          <thead>
            <tr>
              <th>Bahan Baku</th>
              <th>Diminta</th>
              <th>Dikirim</th>
              <th>Diterima</th>
              <th>Catatan Item</th>
            </tr>
          </thead>
          <tbody>${rowsHtml}</tbody>
        </table>
      </div>
    `;
    openModal('detailModal');
  }

  // =========================================================================
  // TAB 4: MASTER CABANG & AKUN
  // =========================================================================
  async function loadBranchesAndStaff() {
    if (!cfg.canViewMaster) return;
    const grid = document.getElementById('masterUnitsGrid');
    const unitSel = document.getElementById('staffUnitFilter');
    try {
      const data = await apiFetch('api/central.php?action=branches_and_staff');
      state.staffData = data;
      const outlets = Array.isArray(data.outlets) ? data.outlets : [];

      if (grid) {
        grid.innerHTML = outlets.map((o) => {
          const isHq = o.type === 'pusat';
          return `
            <article class="central-unit-card ${isHq ? 'central-unit-card--hq' : ''}">
              <div class="central-unit-card__top">
                <span class="central-badge ${isHq ? 'central-badge--pusat' : 'central-badge--cabang'}">
                  ${isHq ? '🏢 KANTOR & GUDANG PUSAT' : '☕ CABANG RITEL'}
                </span>
                <code>${escHtml(o.code || '')}</code>
              </div>
              <h3>${escHtml(o.name)}</h3>
              <p>${escHtml(o.address || '-')}</p>
              <p style="font-size:11px; color:var(--color-text-tertiary);">ID: ${escHtml(o.id)} · Telp: ${escHtml(o.phone || '-')}</p>
            </article>
          `;
        }).join('');
      }

      if (unitSel) {
        const current = unitSel.value || 'all';
        unitSel.innerHTML = '<option value="all">Semua Unit</option><option value="global">Lintas Cabang (Owner/Pusat/Akuntan)</option>' +
          outlets.map((o) => `<option value="${escHtml(o.id)}">${escHtml(o.name)}</option>`).join('');
        unitSel.value = current;
      }

      renderStaffTable();
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  function renderStaffTable() {
    const tbody = document.getElementById('masterStaffTbody');
    if (!tbody || !state.staffData) return;
    const filter = document.getElementById('staffUnitFilter')?.value || 'all';
    let list = Array.isArray(state.staffData.staff) ? state.staffData.staff : [];

    if (filter === 'global') {
      list = list.filter((u) => u.outlet_id === null);
    } else if (filter !== 'all') {
      list = list.filter((u) => String(u.outlet_id) === filter);
    }

    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="6" class="central-empty">Tidak ada akun staf pada filter ini.</td></tr>';
      return;
    }

    tbody.innerHTML = list.map((u) => {
      const statusBadge = u.is_active
        ? '<span class="central-badge central-badge--received">Aktif</span>'
        : '<span class="central-badge central-badge--cancelled">Nonaktif</span>';
      const toggleBtn = u.can_toggle
        ? `<button type="button" class="filter-pill ${u.is_active ? 'central-btn-danger' : 'central-btn-success'}" style="padding:4px 9px; font-size:11px;" data-toggle-user="${escHtml(u.id)}" data-next-active="${u.is_active ? 0 : 1}">
            ${u.is_active ? 'Nonaktifkan' : 'Aktifkan'}
          </button>`
        : '<span style="font-size:11px; color:var(--color-text-muted);">🔒 Terlindungi</span>';

      return `
        <tr>
          <td><code><strong>${escHtml(u.username)}</strong></code></td>
          <td>${escHtml(u.full_name)}</td>
          <td><span class="central-badge central-badge--cabang">${escHtml(u.role_label)}</span></td>
          <td>${escHtml(u.outlet_name)}</td>
          <td>${statusBadge}</td>
          <td>${toggleBtn}</td>
        </tr>
      `;
    }).join('');

    tbody.querySelectorAll('[data-toggle-user]').forEach((btn) => {
      btn.addEventListener('click', () => toggleStaff(Number(btn.dataset.toggleUser), Number(btn.dataset.nextActive)));
    });
  }

  function syncStaffOutletField() {
    const roleSel = document.getElementById('staffRole');
    const outletGroup = document.getElementById('staffOutletGroup');
    const outletSel = document.getElementById('staffOutletId');
    if (!roleSel || !outletGroup || !outletSel || !state.staffData) return;

    const chosen = roleSel.value;
    const branchRoles = ['manajer', 'kasir', 'barista', 'staff_gudang'];
    const outlets = Array.isArray(state.staffData.outlets) ? state.staffData.outlets : [];

    if (branchRoles.includes(chosen)) {
      outletGroup.hidden = false;
      outletSel.innerHTML = outlets.filter((o) => o.type === 'cabang').map((o) =>
        `<option value="${escHtml(o.id)}">${escHtml(o.name)}</option>`
      ).join('');
    } else if (chosen === 'gudang_pusat') {
      outletGroup.hidden = false;
      outletSel.innerHTML = outlets.filter((o) => o.type === 'pusat').map((o) =>
        `<option value="${escHtml(o.id)}">${escHtml(o.name)}</option>`
      ).join('');
    } else {
      outletGroup.hidden = true;
      outletSel.innerHTML = '';
    }
  }

  async function openCreateStaffModal() {
    if (!state.staffData) {
      await loadBranchesAndStaff();
    }
    const form = document.getElementById('createStaffForm');
    if (form) form.reset();

    const roleSel = document.getElementById('staffRole');
    const allowed = (state.staffData && state.staffData.allowed_create_roles) || [];
    roleSel.innerHTML = allowed.map((r) => `<option value="${escHtml(r)}">${escHtml(ROLE_LABELS[r] || r)}</option>`).join('');
    syncStaffOutletField();
    openModal('createStaffModal');
  }

  async function submitCreateStaff() {
    const payload = {
      username: document.getElementById('staffUsername').value.trim(),
      password: document.getElementById('staffPassword').value,
      full_name: document.getElementById('staffFullName').value.trim(),
      role: document.getElementById('staffRole').value,
      outlet_id: document.getElementById('staffOutletId').value || null,
    };

    try {
      const res = await apiFetch('api/central.php?action=create_staff', {
        method: 'POST',
        body: payload,
      });
      closeModal('createStaffModal');
      showBanner(res.message || 'Akun staf berhasil dibuat.', 'success');
      await loadBranchesAndStaff();
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  async function toggleStaff(userId, nextActive) {
    try {
      const res = await apiFetch('api/central.php?action=toggle_staff', {
        method: 'POST',
        body: { user_id: userId, is_active: nextActive },
      });
      showBanner(res.message || 'Status akun berhasil diubah.', 'success');
      await loadBranchesAndStaff();
    } catch (err) {
      showBanner(err.message, 'error');
    }
  }

  // =========================================================================
  // EVENT BINDINGS & INIT
  // =========================================================================
  function bindEvents() {
    document.querySelectorAll('.central-tab').forEach((btn) => {
      btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });

    document.getElementById('btnRefreshOverview')?.addEventListener('click', loadOverview);
    document.getElementById('btnRefreshHqStock')?.addEventListener('click', loadHqStock);
    document.getElementById('btnRefreshHqLogs')?.addEventListener('click', loadHqLogs);
    document.getElementById('hqLogTypeFilter')?.addEventListener('change', loadHqLogs);

    document.getElementById('btnOpenSupplierIn')?.addEventListener('click', () => openHqAdjustModal('supplier_in'));
    document.getElementById('btnOpenHqAdjust')?.addEventListener('click', () => openHqAdjustModal('opname_adjust'));
    document.getElementById('hqAdjustIngredient')?.addEventListener('change', syncHqAdjustIngredientInfo);
    document.getElementById('btnSubmitHqAdjust')?.addEventListener('click', submitHqAdjust);

    document.getElementById('btnOpenRequestModal')?.addEventListener('click', () => openTransferCreateModal('request'));
    document.getElementById('btnOpenDirectDispatchModal')?.addEventListener('click', () => openTransferCreateModal('direct'));
    document.getElementById('btnRefreshTransfers')?.addEventListener('click', loadTransfers);

    document.querySelectorAll('#transferStatusPills .filter-pill').forEach((pill) => {
      pill.addEventListener('click', () => {
        document.querySelectorAll('#transferStatusPills .filter-pill').forEach((p) => p.classList.remove('active'));
        pill.classList.add('active');
        state.transferStatusFilter = pill.dataset.status || 'all';
        loadTransfers();
      });
    });

    document.getElementById('transferOutletFilter')?.addEventListener('change', (e) => {
      state.transferOutletFilter = e.target.value || 'all';
      loadTransfers();
    });

    document.getElementById('transferTargetBranch')?.addEventListener('change', async (e) => {
      const branchId = Number(e.target.value || 0);
      if (branchId <= 0) return;
      const container = document.getElementById('transferItemRows');
      container.innerHTML = '';
      try {
        const items = await fetchBranchIngredients(branchId);
        appendTransferItemRow(items);
      } catch (err) {
        showBanner(err.message, 'error');
      }
    });

    document.getElementById('btnAutofillCritical')?.addEventListener('click', autofillCriticalItems);
    document.getElementById('btnAddTransferItemRow')?.addEventListener('click', async () => {
      const branchId = Number(document.getElementById('transferTargetBranch').value || cfg.outletId || 0);
      if (branchId <= 0) return;
      const items = state.branchIngredientsCache[String(branchId)] || (await fetchBranchIngredients(branchId));
      appendTransferItemRow(items);
    });
    document.getElementById('btnSubmitTransferCreate')?.addEventListener('click', submitTransferCreate);

    document.getElementById('btnSubmitDispatch')?.addEventListener('click', submitDispatch);
    document.getElementById('btnSubmitReceive')?.addEventListener('click', submitReceive);
    document.getElementById('btnSubmitReject')?.addEventListener('click', submitReject);

    document.getElementById('staffUnitFilter')?.addEventListener('change', renderStaffTable);
    document.getElementById('btnOpenCreateStaff')?.addEventListener('click', openCreateStaffModal);
    document.getElementById('staffRole')?.addEventListener('change', syncStaffOutletField);
    document.getElementById('btnSubmitCreateStaff')?.addEventListener('click', submitCreateStaff);
  }

  document.addEventListener('DOMContentLoaded', () => {
    bindEvents();
    if (!cfg.schemaReady) return;
    switchTab(state.activeTab);
    if (state.activeTab !== 'transfers') {
      loadTransfers();
    }
  });
})();
