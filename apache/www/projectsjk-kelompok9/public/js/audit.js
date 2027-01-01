(function () {
    'use strict';

    const config = window.auditConfig || {};
    const API_URL = 'api/audit.php';

    const $ = (selector) => document.querySelector(selector);

    const state = {
        transaction: null,
        ingredients: [],
        activeTab: null
    };

    function escapeHTML(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }

    let notifyTimer = null;

    function notify(message, type = 'success') {
        const element = $('#auditNotification');
        if (!element) return;

        element.textContent = message;
        element.className = `audit-notification ${type} show`;
        element.hidden = false;

        if (notifyTimer) {
            window.clearTimeout(notifyTimer);
        }

        notifyTimer = window.setTimeout(() => {
            element.classList.remove('show');
        }, 4500);
    }

    async function request(action, options = {}) {
        const url = new URL(API_URL, window.location.href);

        if (options.method !== 'POST') {
            url.searchParams.set('action', action);
        }

        const response = await fetch(url, {
            method: options.method || 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                ...(options.method === 'POST'
                    ? { 'Content-Type': 'application/json' }
                    : {})
            },
            body: options.method === 'POST'
                ? JSON.stringify({ action, ...options.data })
                : undefined
        });

        let result;

        try {
            result = await response.json();
        } catch {
            throw new Error('Respons server tidak dapat dibaca.');
        }

        if (!response.ok || result.success === false) {
            throw new Error(result.error || result.message || 'Permintaan gagal.');
        }

        return result;
    }

    function setLoading(element, message = 'Memuat data...') {
        if (element) {
            element.innerHTML = `<tr><td colspan="8" class="audit-loading">${escapeHTML(message)}</td></tr>`;
        }
    }

    function formatNumber(value, digits = 2) {
        return Number(value || 0).toLocaleString('id-ID', {
            minimumFractionDigits: 0,
            maximumFractionDigits: digits
        });
    }

    function formatDate(value) {
        if (!value) return '-';

        const date = new Date(String(value).replace(' ', 'T'));

        return Number.isNaN(date.getTime())
            ? escapeHTML(value)
            : date.toLocaleString('id-ID');
    }

    function activateTab(tabName) {
    state.activeTab = tabName;
    const panelIds = { logs: 'auditLogsPanel', void: 'auditVoidPanel', opname: 'auditOpnamePanel' };
    const activePanelId = panelIds[tabName];
    document.querySelectorAll('[data-audit-tab]').forEach((button) => {
        const active = button.dataset.auditTab === tabName;
        button.classList.toggle('active', active);
        button.setAttribute('aria-selected', String(active));
    });
    document.querySelectorAll('.audit-panel').forEach((panel) => {
        panel.hidden = panel.id !== activePanelId;
    });
    if (tabName === 'logs') loadLogs();
    if (tabName === 'opname') loadOpnames();
    if (tabName === 'void' && !state.transaction) {
        const resultEl = $('#auditTransactionResult');
        const voidFormEl = $('#auditVoidForm');
        if (resultEl) {
            resultEl.hidden = true;
            resultEl.innerHTML = '';
        }
        if (voidFormEl) {
            voidFormEl.hidden = true;
        }
    }
}
function initializeTabs() {
        const buttons = [...document.querySelectorAll('[data-audit-tab]')];

        buttons.forEach((button) => {
            button.addEventListener('click', () => {
                activateTab(button.dataset.auditTab);
            });
        });

        if (buttons.length) {
            activateTab(buttons[0].dataset.auditTab);
        }
    }

    async function loadLogs() {
        const body = $('#auditLogsBody');
        if (!body) return;

        setLoading(body);

        const params = new URLSearchParams();
        const search = $('#auditSearch')?.value.trim();
        const actionType = $('#auditActionFilter')?.value;

        if (search) params.set('search', search);
        if (actionType) params.set('action_type', actionType);

        try {
            const url = new URL(API_URL, window.location.href);
            url.searchParams.set('action', 'logs');

            params.forEach((value, key) => url.searchParams.set(key, value));

            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });

            const result = await response.json();

            if (!response.ok || result.success === false) {
                throw new Error(result.error || 'Gagal memuat audit log.');
            }

            const rows = result.data || [];

            if (!rows.length) {
                body.innerHTML = '<tr><td colspan="8" class="audit-empty">Belum ada data audit.</td></tr>';
                return;
            }

            body.innerHTML = rows.map((item) => `
                <tr>
                    <td>${escapeHTML(formatDate(item.created_at))}</td>
                    <td>${escapeHTML(item.username)}</td>
                    <td>${escapeHTML(item.user_role)}</td>
                    <td>${escapeHTML(item.action_type)}</td>
                    <td>${escapeHTML(item.target_table || '-')}</td>
                    <td>${escapeHTML(item.target_id ?? '-')}</td>
                    <td>${escapeHTML(item.reason || '-')}</td>
                    <td>
                        <details>
                            <summary>Detail</summary>
                            <strong>Sebelum</strong>
                            <pre>${escapeHTML(JSON.stringify(item.before_data, null, 2) || '-')}</pre>
                            <strong>Sesudah</strong>
                            <pre>${escapeHTML(JSON.stringify(item.after_data, null, 2) || '-')}</pre>
                        </details>
                    </td>
                </tr>
            `).join('');
        } catch (error) {
            body.innerHTML = `<tr><td colspan="8" class="audit-error">${escapeHTML(error.message)}</td></tr>`;
        }
    }

    function initializeLogFilters() {
        $('#refreshAuditLogs')?.addEventListener('click', loadLogs);
        $('#auditSearch')?.addEventListener('input', debounce(loadLogs, 400));
        $('#auditActionFilter')?.addEventListener('change', loadLogs);
    }

    function debounce(callback, delay) {
        let timer;

        return (...args) => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => callback(...args), delay);
        };
    }

    async function loadOpnames() {
        const body = $('#auditOpnameHistoryBody');
        if (!body) return;

        setLoading(body);

        try {
            const result = await request('opnames');
            const rows = result.data || [];

            const metric = $('#averageShrinkage');

            if (metric) {
                metric.textContent = `${formatNumber(result.average_shrinkage)}%`;
            }

            if (!rows.length) {
                body.innerHTML = '<tr><td colspan="8" class="audit-empty">Belum ada riwayat stock opname.</td></tr>';
                return;
            }

            body.innerHTML = rows.map((item) => `
                <tr>
                    <td>${escapeHTML(item.opname_code)}</td>
                    <td>${escapeHTML(item.ingredient_name || '-')}</td>
                    <td>${escapeHTML(item.outlet_name || '-')}</td>
                    <td>${formatNumber(item.system_stock)}</td>
                    <td>${formatNumber(item.physical_stock)}</td>
                    <td>${formatNumber(item.diff_qty)}</td>
                    <td>${formatNumber(item.diff_pct)}%</td>
                    <td>${escapeHTML(item.reason || '-')}</td>
                </tr>
            `).join('');
        } catch (error) {
            body.innerHTML = `<tr><td colspan="8" class="audit-error">${escapeHTML(error.message)}</td></tr>`;
        }
    }

    async function loadIngredients() {
        const select = $('#auditIngredient');
        if (!select) return;

        select.innerHTML = '<option value="">Memuat bahan baku...</option>';

        const params = new URLSearchParams();
        const outletId = $('#auditOutlet')?.value;

        if (config.canChooseOutlet && outletId) {
            params.set('outlet_id', outletId);
        }

        try {
            const url = new URL(API_URL, window.location.href);
            url.searchParams.set('action', 'ingredients');

            params.forEach((value, key) => url.searchParams.set(key, value));

            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });

            const result = await response.json();

            if (!response.ok || result.success === false) {
                throw new Error(result.error || 'Gagal memuat bahan baku.');
            }

            state.ingredients = result.data || [];

            select.innerHTML = '<option value="">Pilih bahan baku</option>' +
                state.ingredients.map((item) => `
                    <option value="${escapeHTML(item.ingredient_id)}">
                        ${escapeHTML(item.name)} (${escapeHTML(item.unit || '')})
                    </option>
                `).join('');

            updateSystemStock();
        } catch (error) {
            select.innerHTML = '<option value="">Gagal memuat bahan baku</option>';
            notify(error.message, 'error');
        }
    }

    function updateSystemStock() {
        const select = $('#auditIngredient');
        const stockInput = $('#auditSystemStock');
        const selected = state.ingredients.find(
            (item) => String(item.ingredient_id) === String(select?.value)
        );

        if (stockInput) {
            stockInput.value = selected ? selected.current_stock : '';
        }

        updateDifference();
    }

    function updateDifference() {
        const system = Number($('#auditSystemStock')?.value || 0);
        const physicalInput = $('#auditPhysicalStock');
        const output = $('#auditDifference');

        if (!physicalInput || !output) return;

        if (physicalInput.value === '') {
            output.value = '-';
            return;
        }

        const difference = Number(physicalInput.value) - system;
        const prefix = difference > 0 ? '+' : '';

        output.value = `${prefix}${formatNumber(difference)}`;
    }

    function initializeOpname() {
        $('#auditOutlet')?.addEventListener('change', loadIngredients);
        $('#auditIngredient')?.addEventListener('change', updateSystemStock);
        $('#auditPhysicalStock')?.addEventListener('input', updateDifference);

        $('#auditOpnameForm')?.addEventListener('submit', async (event) => {
            event.preventDefault();

            const ingredientId = $('#auditIngredient')?.value;
            const physicalStock = $('#auditPhysicalStock')?.value;
            const reason = $('#auditOpnameReason')?.value.trim();

            if (!ingredientId || physicalStock === '' || !reason) {
                notify('Lengkapi semua data stock opname.', 'error');
                return;
            }

            const data = {
                ingredient_id: Number(ingredientId),
                physical_stock: Number(physicalStock),
                reason
            };

            if (config.canChooseOutlet) {
                data.outlet_id = Number($('#auditOutlet')?.value);
            }

            try {
                const result = await request('stock_opname', {
                    method: 'POST',
                    data
                });

                notify(result.message || 'Stock opname berhasil disimpan.');

                $('#auditPhysicalStock').value = '';
                $('#auditOpnameReason').value = '';

                await loadIngredients();
                await loadOpnames();
            } catch (error) {
                notify(error.message, 'error');
            }
        });

        if (config.canOpname) {
            loadIngredients();
        }
    }

    function renderTransaction(transaction) {
        const container = $('#auditTransactionResult');
        if (!container) return;

        const items = transaction.items || [];

        container.innerHTML = `
            <div class="audit-transaction-card">
                <h3>Detail Transaksi</h3>
                <div class="audit-transaction-details">
                    <div class="audit-detail-item">
                        <strong>Invoice</strong>
                        <span>${escapeHTML(transaction.invoice_no)}</span>
                    </div>
                    <div class="audit-detail-item">
                        <strong>Outlet</strong>
                        <span>${escapeHTML(transaction.outlet_name || '-')}</span>
                    </div>
                    <div class="audit-detail-item">
                        <strong>Kasir</strong>
                        <span>${escapeHTML(transaction.cashier_name || '-')}</span>
                    </div>
                    <div class="audit-detail-item">
                        <strong>Pelanggan</strong>
                        <span>${escapeHTML(transaction.customer_name || transaction.member_name || '-')}</span>
                    </div>
                    <div class="audit-detail-item">
                        <strong>Total</strong>
                        <span>Rp ${formatNumber(transaction.total_amount)}</span>
                    </div>
                </div>
                <h4>Item Transaksi</h4>
                <ul>
                    ${items.map((item) => `
                        <li>${escapeHTML(item.menu_name || item.name || '-')}
                        × ${formatNumber(item.quantity)}</li>
                    `).join('')}
                </ul>
            </div>
        `;

        container.hidden = false;

        const voidForm = $('#auditVoidForm');
        if (voidForm) voidForm.hidden = !config.canVoid;
    }

    function initializeVoid() {
        $('#auditFindTransactionForm')?.addEventListener('submit', async (event) => {
            event.preventDefault();

            const invoiceInput = $('#auditInvoice');
            const invoice = invoiceInput?.value.trim();
            const container = $('#auditTransactionResult');
            const voidForm = $('#auditVoidForm');

            if (!invoice) {
                state.transaction = null;
                if (container) {
                    container.hidden = true;
                    container.innerHTML = '';
                }
                if (voidForm) voidForm.hidden = true;
                notify('Masukkan nomor invoice terlebih dahulu.', 'error');
                invoiceInput?.focus();
                return;
            }

            state.transaction = null;
            if (voidForm) voidForm.hidden = true;

            if (container) {
                container.hidden = false;
                container.innerHTML = '<div class="audit-transaction-status">Mencari transaksi...</div>';
            }

            try {
                const url = new URL(API_URL, window.location.href);
                url.searchParams.set('action', 'find_transaction');
                url.searchParams.set('invoice_no', invoice);

                const response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                });

                const transactionResult = await response.json();

                if (!response.ok || transactionResult.success === false) {
                    throw new Error(transactionResult.error || 'Transaksi tidak ditemukan.');
                }

                state.transaction = transactionResult.data;
                renderTransaction(state.transaction);
            } catch (error) {
                if (voidForm) voidForm.hidden = true;
                if (container) {
                    container.hidden = false;
                    container.innerHTML = `<div class="audit-transaction-alert native-alert native-alert--danger">${escapeHTML(error.message)}</div>`;
                }
                state.transaction = null;
            }
        });

        $('#auditVoidForm')?.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (!state.transaction) {
                notify('Cari transaksi terlebih dahulu.', 'error');
                return;
            }

            const reason = $('#auditVoidReason')?.value.trim();

            if (!reason || reason.length < 5) {
                notify('Alasan void minimal 5 karakter.', 'error');
                return;
            }

            const confirmed = await KKNotify.confirm(`Yakin ingin membatalkan transaksi ${state.transaction.invoice_no}? Stok dan poin akan diproses kembali.`, {
                title: 'Konfirmasi Void Transaksi',
                confirmText: 'Ya, Void Transaksi',
                cancelText: 'Batal',
                danger: true
            });
            if (!confirmed) {
                return;
            }

            try {
                const result = await request('void_transaction', {
                    method: 'POST',
                    data: {
                        invoice_no: state.transaction.invoice_no,
                        reason
                    }
                });

                notify(result.message || 'Transaksi berhasil di-void.');

                state.transaction = null;
                const container = $('#auditTransactionResult');
                if (container) {
                    container.hidden = true;
                    container.innerHTML = '';
                }
                const voidForm = $('#auditVoidForm');
                if (voidForm) voidForm.hidden = true;
                $('#auditVoidReason').value = '';
                $('#auditInvoice').value = '';
            } catch (error) {
                notify(error.message, 'error');
            }
        });
    }

    function initialize() {
        initializeTabs();
        initializeLogFilters();
        initializeVoid();
        initializeOpname();
    }

    document.addEventListener('DOMContentLoaded', initialize);
})();
