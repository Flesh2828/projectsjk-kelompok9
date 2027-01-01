/**
 * KopiKita — Halaman Riwayat Transaksi (Multi-Outlet RBAC + Full DB Search + Reprint Struk)
 * Script mandiri tanpa ketergantungan pada public/app.js.
 */
(() => {
  'use strict';

  const config = window.historyPageConfig || { is_global: false };

  const state = {
    q: '',
    outletId: 'all',
    method: 'all',
    status: 'all',
    dateFrom: '',
    dateTo: '',
    page: 1,
    limit: 20,
    showAll: false,
    totalPages: 1,
  };

  const esc = (str) => {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  };

  const fmtRp = (num) =>
    new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(num) || 0);

  const fmtDate = (str) => {
    if (!str) return '-';
    const d = new Date(String(str).replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return String(str);
    return d.toLocaleString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  function statusBadgeHtml(status) {
    const s = String(status || 'paid').toLowerCase();
    const map = {
      paid: { cls: 'tx-badge--paid', label: '✅ PAID' },
      pending: { cls: 'tx-badge--pending', label: '⏳ PENDING' },
      expired: { cls: 'tx-badge--expired', label: '⌛ EXPIRED' },
      cancelled: { cls: 'tx-badge--cancelled', label: '❌ CANCELLED' },
    };
    const info = map[s] || map.paid;
    return `<span class="tx-badge ${info.cls}">${info.label}</span>`;
  }

  function methodBadgeHtml(method) {
    if (method === 'qris_sandbox') {
      return '<span class="tx-badge tx-badge--qris">📱 QRIS Sandbox</span>';
    }
    return '<span class="tx-badge tx-badge--cash">💵 Cash</span>';
  }

  function installLightDismissFallback() {
    if ('closedBy' in HTMLDialogElement.prototype) return;
    const isOutside = (e, dialog) => {
      const r = dialog.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    document.querySelectorAll('dialog[closedby="any"]').forEach((dialog) => {
      let pressedOutside = false;
      dialog.addEventListener('pointerdown', (e) => { pressedOutside = isOutside(e, dialog); });
      dialog.addEventListener('pointerup', (e) => { if (pressedOutside && isOutside(e, dialog)) dialog.close(); });
    });
  }

  function readFiltersFromForm() {
    state.q = (document.getElementById('historySearchInput')?.value || '').trim();
    const outletEl = document.getElementById('historyOutletFilter');
    state.outletId = outletEl ? outletEl.value : 'all';
    state.method = document.getElementById('historyMethodFilter')?.value || 'all';
    state.status = document.getElementById('historyStatusFilter')?.value || 'all';
    state.dateFrom = document.getElementById('historyDateFrom')?.value || '';
    state.dateTo = document.getElementById('historyDateTo')?.value || '';
  }

  async function fetchTransactions() {
    const tbody = document.getElementById('historyTableBody');
    const metaEl = document.getElementById('historyResultMeta');
    const kwEl = document.getElementById('historyActiveKeyword');
    if (!tbody) return;

    tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:28px; color:var(--color-text-muted);">Memuat riwayat transaksi dari MariaDB...</td></tr>';

    const params = new URLSearchParams();
    params.set('action', 'list');
    if (state.q) params.set('q', state.q);
    if (config.is_global && state.outletId && state.outletId !== 'all') {
      params.set('outlet_id', state.outletId);
    }
    if (state.method !== 'all') params.set('payment_method', state.method);
    if (state.status !== 'all') params.set('payment_status', state.status);
    if (state.dateFrom) params.set('date_from', state.dateFrom);
    if (state.dateTo) params.set('date_to', state.dateTo);
    if (state.showAll) {
      params.set('show_all', '1');
    } else {
      params.set('page', String(state.page));
      params.set('limit', String(state.limit));
    }

    try {
      const res = await fetch(`api/transactions.php?${params.toString()}`);
      const data = await res.json();
      if (!res.ok) {
        tbody.innerHTML = `<tr><td colspan="9" style="text-align:center; padding:28px; color:var(--color-danger);">⚠️ ${esc(data.error || 'Gagal memuat transaksi.')}</td></tr>`;
        return;
      }

      // Notice kompatibilitas jika kolom kontrak DB belum dimigrasi
      const notice = document.getElementById('historySchemaNotice');
      if (notice) {
        notice.style.display = data.schema_has_qris_columns ? 'none' : 'flex';
      }

      // Update KPI cards
      const s = data.summary || {};
      document.getElementById('histTotalCount').textContent = Number(s.total_transactions || 0).toLocaleString('id-ID');
      document.getElementById('histPaidCountSub').textContent = `${Number(s.paid_transactions || 0).toLocaleString('id-ID')} transaksi lunas (paid)`;
      document.getElementById('histCashOmzet').textContent = fmtRp(s.cash_omzet || 0);
      document.getElementById('histCashCountSub').textContent = `${Number(s.cash_count || 0).toLocaleString('id-ID')} transaksi tunai lunas`;
      document.getElementById('histQrisOmzet').textContent = fmtRp(s.qris_omzet || 0);
      document.getElementById('histQrisCountSub').textContent = `${Number(s.qris_count || 0).toLocaleString('id-ID')} transaksi QRIS lunas`;
      document.getElementById('histTotalOmzet').textContent = fmtRp(s.total_omzet || 0);
      document.getElementById('histGrossProfitSub').textContent = `Laba kotor: ${fmtRp(s.gross_profit || 0)}`;

      // Update pagination & meta
      const p = data.pagination || { page: 1, total_pages: 1, total_items: 0, show_all: false };
      state.page = Number(p.page || 1);
      state.totalPages = Number(p.total_pages || 1);
      const list = Array.isArray(data.transactions) ? data.transactions : [];

      if (metaEl) {
        metaEl.innerHTML = p.show_all
          ? `Menampilkan <strong>semua ${list.length}</strong> dari <strong>${p.total_items}</strong> transaksi yang cocok.`
          : `Menampilkan <strong>${list.length}</strong> dari <strong>${p.total_items}</strong> transaksi (Halaman ${state.page} / ${state.totalPages}).`;
      }
      if (kwEl) {
        kwEl.textContent = state.q ? `Pencarian aktif: "${state.q}"` : '';
      }

      document.getElementById('historyPageInfo').textContent = p.show_all
        ? `Mode Tampilkan Semua (${list.length} baris)`
        : `Halaman ${state.page} dari ${state.totalPages}`;
      document.getElementById('btnPrevPage').disabled = p.show_all || state.page <= 1;
      document.getElementById('btnNextPage').disabled = p.show_all || state.page >= state.totalPages;

      if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="9" style="text-align:center; padding:32px; color:var(--color-text-muted);">Tidak ada data transaksi yang sesuai dengan filter atau pencarian Anda.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map((tx) => `
        <tr>
          <th>
            <code>${esc(tx.invoice_no)}</code>
            ${tx.qris_reference ? `<div style="font-size:10px; color:var(--color-info); font-weight:600; margin-top:2px;">${esc(tx.qris_reference)}</div>` : ''}
          </th>
          <td data-label="Tanggal / Jam" style="white-space:nowrap;">${esc(fmtDate(tx.created_at))}</td>
          <td data-label="Cabang">${esc(tx.outlet_name)}</td>
          <td data-label="Kasir">${esc(tx.cashier_name)}</td>
          <td data-label="Member / Pelanggan">
            <strong>${esc(tx.customer_name)}</strong>
            ${tx.member_name ? `<div style="font-size:11px; color:var(--color-primary);">⭐ ${esc(tx.member_name)} (${esc(tx.member_tier || 'Bronze')})</div>` : ''}
          </td>
          <td data-label="Metode">${methodBadgeHtml(tx.payment_method)}</td>
          <td data-label="Status">${statusBadgeHtml(tx.payment_status)}</td>
          <td data-label="Total" style="font-weight:800; color:var(--color-primary); white-space:nowrap;">
            ${esc(fmtRp(tx.total_amount))}
            ${Number(tx.discount_amount || 0) > 0 ? `<div style="font-size:10px; color:var(--color-success);">Diskon -${esc(fmtRp(tx.discount_amount))}</div>` : ''}
          </td>
          <td data-label="Aksi">
            <button type="button" class="filter-pill btn-tx-detail" data-tx-id="${Number(tx.id)}" style="padding:5px 10px; font-size:11px;">
              🧾 Detail / Struk
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.btn-tx-detail').forEach((btn) => {
        btn.addEventListener('click', () => openTransactionDetail(btn.dataset.txId));
      });
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="9" style="text-align:center; padding:28px; color:var(--color-danger);">Gagal menghubungi server: ${esc(err.message)}</td></tr>`;
    }
  }

  async function openTransactionDetail(txId) {
    const dialog = document.getElementById('transactionDetailDialog');
    const loading = document.getElementById('txDetailLoading');
    const content = document.getElementById('txDetailContent');
    if (!dialog || !txId) return;

    loading.style.display = 'block';
    content.style.display = 'none';
    if (!dialog.open) dialog.showModal();

    try {
      const res = await fetch(`api/transactions.php?action=detail&id=${encodeURIComponent(txId)}`);
      const tx = await res.json();
      if (!res.ok) {
        KKNotify.toast(tx.error || 'Gagal memuat detail transaksi.', 'error');
        dialog.close();
        return;
      }

      // Structured detail section
      document.getElementById('detInvoiceNo').textContent = tx.invoice_no;
      const badgeWrap = document.getElementById('detStatusBadge');
      badgeWrap.outerHTML = statusBadgeHtml(tx.payment_status).replace('<span ', '<span id="detStatusBadge" ');

      document.getElementById('detDate').textContent = fmtDate(tx.created_at);
      document.getElementById('detOutlet').textContent = tx.outlet_name;
      document.getElementById('detCashier').textContent = tx.cashier_name;
      document.getElementById('detCustomer').textContent = tx.customer_name || 'Pelanggan Walk-in';
      document.getElementById('detMethod').textContent = tx.payment_method === 'qris_sandbox' ? 'QRIS Sandbox' : 'Cash (Tunai)';

      const detMemberRow = document.getElementById('detMemberRow');
      if (tx.member_name) {
        detMemberRow.style.display = 'flex';
        document.getElementById('detMember').textContent = `${tx.member_name} (${tx.member_code || '-'} • ${tx.member_tier || 'Bronze'})`;
      } else {
        detMemberRow.style.display = 'none';
      }

      const detQrisRow = document.getElementById('detQrisRefRow');
      if (tx.qris_reference) {
        detQrisRow.style.display = 'flex';
        document.getElementById('detQrisRef').textContent = tx.qris_reference;
      } else {
        detQrisRow.style.display = 'none';
      }

      const detVoucherRow = document.getElementById('detVoucherRow');
      if (tx.voucher_code && Number(tx.discount_amount || 0) > 0) {
        detVoucherRow.style.display = 'flex';
        document.getElementById('detVoucher').textContent = `${tx.voucher_code} (-${fmtRp(tx.discount_amount)})`;
      } else {
        detVoucherRow.style.display = 'none';
      }

      const detPointsRow = document.getElementById('detPointsRow');
      if (tx.member_name) {
        detPointsRow.style.display = 'flex';
        document.getElementById('detPoints').textContent = `+${Number(tx.points_earned || 0).toLocaleString('id-ID')} poin`;
      } else {
        detPointsRow.style.display = 'none';
      }

      const hideProductCode = ['kasir', 'barista'].includes(String(config.role || '').toLowerCase());
      const itemsBody = document.getElementById('detItemsBody');
      itemsBody.innerHTML = (tx.items || []).map((it) => `
        <tr>
          <th>${esc(it.name)}${hideProductCode ? '' : ` <div style="font-size:10px; color:var(--color-text-muted);">${esc(it.code)}</div>`}</th>
          <td data-label="Qty">${Number(it.quantity)}</td>
          <td data-label="Harga">${esc(fmtRp(it.unit_price))}</td>
          <td data-label="Subtotal" style="font-weight:700;">${esc(fmtRp(it.subtotal))}</td>
        </tr>
      `).join('');

      // ESC/POS print preview
      document.getElementById('prOutletName').textContent = tx.outlet_name;
      document.getElementById('prInvoiceNo').textContent = tx.invoice_no;
      document.getElementById('prDate').textContent = fmtDate(tx.created_at);
      document.getElementById('prCashier').textContent = tx.cashier_name;
      document.getElementById('prCustomer').textContent = tx.customer_name || 'Pelanggan Walk-in';

      const prMemberRow = document.getElementById('prMemberRow');
      if (tx.member_name) {
        prMemberRow.style.display = 'block';
        document.getElementById('prMember').textContent = `${tx.member_name} (${tx.member_tier || 'Bronze'})`;
      } else {
        prMemberRow.style.display = 'none';
      }

      const prItems = document.getElementById('prItemsTable');
      prItems.innerHTML = (tx.items || []).map((it) => `
        <tr>
          <td style="padding:2px 0;">${esc(it.name)}<br><small style="color:#666;">${Number(it.quantity)} x ${esc(fmtRp(it.unit_price))}</small></td>
          <td style="text-align:right; font-weight:700; vertical-align:middle;">${esc(fmtRp(it.subtotal))}</td>
        </tr>
      `).join('');

      const hasDisc = Number(tx.discount_amount || 0) > 0;
      document.getElementById('prSubtotalRow').style.display = hasDisc ? 'flex' : 'none';
      document.getElementById('prSubtotal').textContent = fmtRp(tx.subtotal_amount || tx.total_amount);
      document.getElementById('prDiscountRow').style.display = hasDisc ? 'flex' : 'none';
      document.getElementById('prVoucherCode').textContent = tx.voucher_code || 'VOUCHER';
      document.getElementById('prDiscount').textContent = `-${fmtRp(tx.discount_amount)}`;
      document.getElementById('prTotal').textContent = fmtRp(tx.total_amount);
      document.getElementById('prMethod').textContent = tx.payment_method === 'qris_sandbox' ? 'QRIS' : 'Cash';
      document.getElementById('prCashGiven').textContent = fmtRp(tx.cash_given || tx.total_amount);

      const prQrisRow = document.getElementById('prQrisRefRow');
      if (tx.qris_reference) {
        prQrisRow.style.display = 'flex';
        document.getElementById('prQrisRef').textContent = tx.qris_reference;
      } else {
        prQrisRow.style.display = 'none';
      }

      document.getElementById('prStatus').textContent = String(tx.payment_status || 'paid').toUpperCase();
      document.getElementById('prChange').textContent = fmtRp(tx.change_due || 0);

      const prPointsRow = document.getElementById('prPointsRow');
      if (tx.member_name) {
        prPointsRow.style.display = 'flex';
        document.getElementById('prPoints').textContent = `+${Number(tx.points_earned || 0).toLocaleString('id-ID')} poin`;
      } else {
        prPointsRow.style.display = 'none';
      }

      loading.style.display = 'none';
      content.style.display = 'grid';
    } catch (err) {
      KKNotify.toast(`Gagal memuat rincian: ${err.message}`, 'error');
      dialog.close();
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    installLightDismissFallback();

    document.getElementById('historyFilterForm')?.addEventListener('submit', (e) => {
      e.preventDefault();
      readFiltersFromForm();
      state.page = 1;
      fetchTransactions();
    });

    ['historyOutletFilter', 'historyMethodFilter', 'historyStatusFilter', 'historyDateFrom', 'historyDateTo'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', () => {
        readFiltersFromForm();
        state.page = 1;
        fetchTransactions();
      });
    });

    document.getElementById('btnHistoryReset')?.addEventListener('click', () => {
      document.getElementById('historySearchInput').value = '';
      const outEl = document.getElementById('historyOutletFilter');
      if (outEl) outEl.value = 'all';
      document.getElementById('historyMethodFilter').value = 'all';
      document.getElementById('historyStatusFilter').value = 'all';
      document.getElementById('historyDateFrom').value = '';
      document.getElementById('historyDateTo').value = '';
      state.showAll = false;
      document.getElementById('btnHistoryShowAll')?.classList.remove('active');
      readFiltersFromForm();
      state.page = 1;
      fetchTransactions();
    });

    document.getElementById('btnHistoryShowAll')?.addEventListener('click', (e) => {
      state.showAll = !state.showAll;
      e.currentTarget.classList.toggle('active', state.showAll);
      readFiltersFromForm();
      state.page = 1;
      fetchTransactions();
    });

    document.getElementById('btnPrevPage')?.addEventListener('click', () => {
      if (state.page > 1) {
        state.page -= 1;
        fetchTransactions();
      }
    });

    document.getElementById('btnNextPage')?.addEventListener('click', () => {
      if (state.page < state.totalPages) {
        state.page += 1;
        fetchTransactions();
      }
    });

    const detailDialog = document.getElementById('transactionDetailDialog');
    document.getElementById('btnCloseTxDetail')?.addEventListener('click', () => detailDialog?.close());
    document.getElementById('btnCloseTxDetailFooter')?.addEventListener('click', () => detailDialog?.close());
    document.getElementById('btnPrintHistoryReceipt')?.addEventListener('click', () => window.print());

    fetchTransactions();
  });
})();
