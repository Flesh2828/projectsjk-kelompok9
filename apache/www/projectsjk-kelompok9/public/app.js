// ==========================================
// STATE & CONFIG (KopiKita Design System)
// ==========================================
let currentUser = (typeof currentPhpUser !== 'undefined' && currentPhpUser) ? currentPhpUser : null;

let allProducts = [];
let allIngredients = (typeof initialIngredientsData !== 'undefined' && initialIngredientsData) ? initialIngredientsData : [];
let allCategories = (typeof initialCategoriesData !== 'undefined' && initialCategoriesData) ? initialCategoriesData : [];
let cart = []; // { product, quantity }
let lastCheckoutResult = null;

// State Member & Voucher (POS)
let selectedMember = null;
let memberVouchers = [];
let appliedVoucher = null;
let memberAutoFilledCustomer = false;

const normalizeRole = (role) => {
  const key = String(role || '').toLowerCase().trim();
  const map = {
    owner: 'owner',
    manajer_pusat: 'manajer_pusat',
    central_manager: 'manajer_pusat',
    hq_manager: 'manajer_pusat',
    gudang_pusat: 'gudang_pusat',
    central_warehouse: 'gudang_pusat',
    hq_warehouse: 'gudang_pusat',
    manajer: 'manajer',
    manager: 'manajer',
    kasir: 'kasir',
    cashier: 'kasir',
    barista: 'barista',
    staff_gudang: 'staff_gudang',
    staf_gudang: 'staff_gudang',
    warehouse: 'staff_gudang',
    akuntan: 'akuntan',
    accountant: 'akuntan',
    auditor: 'akuntan'
  };
  return map[key] || key;
};

const canViewFinancialMetrics = () => {
  const role = currentUser ? normalizeRole(currentUser.role) : '';
  return ['owner', 'manajer_pusat', 'manajer', 'akuntan'].includes(role);
};

const formatRupiah = (number) => {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(number);
};

const escapeHtml = (str) => {
  if (!str) return '';
  return String(str).replace(/'/g, "\\'").replace(/"/g, '&quot;');
};

const escapeHtmlText = (str) => {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
};

const getCategoryIcon = (categoryName) => {
  const iconMap = {
    'Coffee Espresso Based': '☕',
    'Manual Brew': '🫖',
    'Non-Coffee & Mocktails': '🍹',
    'Pastry & Snacks': '🥐'
  };
  return iconMap[categoryName] || '☕';
};

const sanitizeImageFit = (val) => (String(val || '').toLowerCase() === 'contain' ? 'contain' : 'cover');

const clampNumber = (val, min, max, fallback) => {
  const n = Number(val);
  if (!Number.isFinite(n)) return fallback;
  return Math.max(min, Math.min(max, Math.round(n)));
};

const sanitizeMenuImgUrl = (url) => {
  const raw = String(url || '').trim();
  if (!raw) return '';
  if (/^https?:\/\//i.test(raw) || raw.startsWith('blob:') || raw.startsWith('public/uploads/')) {
    return raw;
  }
  return '';
};

window.handleMenuImgError = function(imgEl) {
  if (!imgEl) return;
  imgEl.style.display = 'none';
  const wrap = imgEl.parentElement;
  if (!wrap) return;
  wrap.classList.remove('has-photo');
  const fallback = wrap.querySelector('.menu-card__fallback-icon, .recipe-thumb-fallback');
  if (fallback) {
    fallback.style.display = 'inline-flex';
  }
};

// State sementara editor foto pada modal recipes.php
let menuModalExistingImageUrl = '';
let menuModalObjectUrl = null;

function revokeMenuPreviewObjectUrl() {
  if (menuModalObjectUrl) {
    URL.revokeObjectURL(menuModalObjectUrl);
    menuModalObjectUrl = null;
  }
}

// ==========================================
// NATIVE MODAL SYSTEM (No Bootstrap JS Required)
// ==========================================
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

window.openModal = function(id) {
  const modal = document.getElementById(id);
  if (modal) {
    modal.classList.add('show');
    syncModalScrollLock();
  }
};

window.closeModal = function(id) {
  const modal = document.getElementById(id);
  if (modal) {
    modal.classList.remove('show');
  }
  if (id === 'menuFormModal' && typeof revokeMenuPreviewObjectUrl === 'function') {
    revokeMenuPreviewObjectUrl();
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

// Polyfill window.bootstrap.Modal for backwards compatibility
window.bootstrap = window.bootstrap || {};
window.bootstrap.Modal = class {
  constructor(el) {
    this.el = typeof el === 'string' ? document.getElementById(el) : el;
  }
  show() {
    if (this.el) {
      this.el.classList.add('show');
      syncModalScrollLock();
    }
  }
  hide() {
    if (this.el) {
      this.el.classList.remove('show');
    }
    syncModalScrollLock();
  }
  static getInstance(el) {
    const element = typeof el === 'string' ? document.getElementById(el) : el;
    return new window.bootstrap.Modal(element);
  }
  static getOrCreateInstance(el) {
    const element = typeof el === 'string' ? document.getElementById(el) : el;
    return new window.bootstrap.Modal(element);
  }
};

/**
 * Helper untuk menentukan URL API PHP backend yang dinamis & kompatibel di XAMPP
 */
function apiUrl(path) {
  let basePath = window.location.pathname;
  if (basePath.includes('/public/')) {
    basePath = basePath.substring(0, basePath.indexOf('/public/')) + '/';
  } else if (basePath.endsWith('.php') || basePath.endsWith('.html')) {
    basePath = basePath.substring(0, basePath.lastIndexOf('/') + 1);
  } else if (!basePath.endsWith('/')) {
    basePath = basePath + '/';
  }

  let clean = path.startsWith('/') ? path.substring(1) : path;

  // 1. Recipe Detail: api/products/:id/recipe -> api/recipes.php?id=:id
  const recipeMatch = clean.match(/^api\/products\/(\d+)\/recipe$/);
  if (recipeMatch) {
    return `${basePath}api/recipes.php?id=${recipeMatch[1]}`;
  }

  // 2. POS Checkout: api/pos/checkout -> api/pos.php
  if (clean === 'api/pos/checkout') {
    return `${basePath}api/pos.php`;
  }

  // 3. Inventory Critical Alerts: api/inventory/critical-alerts
  if (clean.startsWith('api/inventory/critical-alerts')) {
    const query = clean.includes('?') ? '&' + clean.split('?')[1] : '';
    return `${basePath}api/inventory.php?action=critical-alerts${query}`;
  }

  // 4. Inventory Actions
  if (clean.startsWith('api/inventory?action=')) {
    return `${basePath}${clean.replace('api/inventory?', 'api/inventory.php?')}`;
  }
  if (clean === 'api/inventory/restock') {
    return `${basePath}api/inventory.php?action=restock`;
  }

  // 5. Inventory: api/inventory -> api/inventory.php
  if (clean.startsWith('api/inventory')) {
    const query = clean.includes('?') ? '?' + clean.split('?')[1] : '';
    return `${basePath}api/inventory.php${query}`;
  }

  // 6. Products Actions: api/products?action=... -> api/products.php?action=...
  if (clean.startsWith('api/products?action=')) {
    return `${basePath}${clean.replace('api/products?', 'api/products.php?')}`;
  }
  if (clean.startsWith('api/products')) {
    const query = clean.includes('?') ? '?' + clean.split('?')[1] : '';
    return `${basePath}api/products.php${query}`;
  }

  // 7. Dashboard: api/dashboard/stats -> api/dashboard.php
  if (clean.startsWith('api/dashboard/stats')) {
    const query = clean.includes('?') ? '?' + clean.split('?')[1] : '';
    return `${basePath}api/dashboard.php${query}`;
  }

  // 8. Auth: api/auth/login -> api/auth.php?action=login
  if (clean === 'api/auth/login') {
    return `${basePath}api/auth.php?action=login`;
  }

  return `${basePath}${clean}`;
}

// ==========================================
// INITIALIZATION
// ==========================================
document.addEventListener('DOMContentLoaded', () => {
  if (typeof currentPhpUser !== 'undefined' && currentPhpUser) {
    currentUser = currentPhpUser;
  }
  updateUserDisplay();

  const hasMenuGrid = Boolean(document.getElementById('menuGrid'));
  const hasRecipeTable = Boolean(document.getElementById('recipeMenuTableBody'));
  const hasDashboard = Boolean(document.getElementById('dashOmzet'));
  const hasInventoryTable = Boolean(document.getElementById('inventoryTableBody'));
  const hasRecipeForm = Boolean(document.getElementById('menuFormRecipeContainer'));
  const hasAlerts = Boolean(document.getElementById('alertsContainer') || document.getElementById('alertBadgeCount'));

  if (hasMenuGrid || hasRecipeTable) {
    loadCategories();
    loadProducts();
  }
  if (hasDashboard) {
    loadDashboardStats();
  }
  if (hasInventoryTable || hasRecipeForm) {
    loadInventory();
  }
  if (hasAlerts) {
    loadCriticalAlerts();
  }

  const menuCatSelect = document.getElementById('menuFormCategory');
  if (menuCatSelect) {
    menuCatSelect.addEventListener('change', () => updateMenuImagePreview());
  }
});

// Load Categories
async function loadCategories() {
  try {
    const res = await fetch(apiUrl('api/categories.php'));
    if (res.ok) {
      allCategories = await res.json();
    }
  } catch (e) {
    console.warn('Gagal memuat kategori:', e);
  }
}

// Switch Tab (untuk Single Page mode di public/index.html)
function showTab(tabId) {
  const panes = document.querySelectorAll('.tab-pane-content');
  if (panes.length > 0) {
    panes.forEach(el => el.style.display = 'none');
    const target = document.getElementById(tabId);
    if (target) target.style.display = 'block';

    document.querySelectorAll('#navTabs .nav-link').forEach(btn => btn.classList.remove('active'));
    const activeBtn = Array.from(document.querySelectorAll('#navTabs .nav-link')).find(btn => btn.getAttribute('onclick')?.includes(tabId));
    if (activeBtn) activeBtn.classList.add('active');
  }

  if (tabId === 'dashboardTab') loadDashboardStats();
  if (tabId === 'inventoryTab') loadInventory();
  if (tabId === 'recipeTab') loadProducts();
  if (tabId === 'alertsTab') loadCriticalAlerts();
}

function updateUserDisplay() {
  if (!currentUser || !currentUser.role) return;

  const role = normalizeRole(currentUser.role);
  const outletDisp = document.getElementById('currentOutletDisplay');
  if (outletDisp && currentUser.outlet_name) {
    outletDisp.textContent = currentUser.outlet_name;
  }

  // RBAC permissions check
  const btnRestock = document.querySelector('[data-bs-target="#restockModal"], [data-modal-target="restockModal"]');
  if (btnRestock) {
    if (!['owner', 'manajer_pusat', 'manajer', 'staff_gudang'].includes(role)) {
      btnRestock.style.display = 'none';
    } else {
      btnRestock.style.display = 'inline-block';
    }
  }

  const btnCheckout = document.getElementById('btnCheckout');
  if (btnCheckout) {
    if (!['owner', 'manajer_pusat', 'manajer', 'kasir'].includes(role)) {
      btnCheckout.disabled = true;
      btnCheckout.title = 'Peran Anda tidak diizinkan melakukan transaksi checkout POS';
    } else {
      btnCheckout.disabled = false;
      btnCheckout.title = '';
    }
  }
}

// ==========================================
// F02: POS KASIR & MENU SELECTION
// ==========================================
async function loadProducts() {
  try {
    const res = await fetch(apiUrl('api/products.php'));
    allProducts = await res.json();
    renderMenuGrid(allProducts);
    renderRecipeTable(allProducts);
  } catch (err) {
    console.error('Gagal mengambil data produk:', err);
  }
}

function renderMenuGrid(products) {
  const grid = document.getElementById('menuGrid');
  if (!grid) return;
  grid.innerHTML = '';

  products.forEach(p => {
    const card = document.createElement('article');
    card.className = 'menu-card';
    card.onclick = () => addToCart(p.id);

    const icon = getCategoryIcon(p.category_name);
    const imgSrc = sanitizeMenuImgUrl(p.image_url);
    const imgFit = sanitizeImageFit(p.image_fit);
    const imgScale = clampNumber(p.image_scale, 60, 180, 100);
    const imgPosY = clampNumber(p.image_pos_y, 0, 100, 50);
    const visualClass = imgSrc ? 'menu-card__visual has-photo' : 'menu-card__visual';
    const mediaHtml = imgSrc
      ? `<img class="menu-card__img" src="${escapeHtmlText(imgSrc)}" alt="${escapeHtmlText(p.name)}" loading="lazy" style="object-fit:${imgFit}; object-position:50% ${imgPosY}%; transform:scale(${(imgScale / 100).toFixed(2)});" onerror="handleMenuImgError(this)">
         <span class="icon menu-card__fallback-icon" style="display:none;">${icon}</span>`
      : `<span class="icon menu-card__fallback-icon">${icon}</span>`;

    const marginBadgeHtml = (canViewFinancialMetrics() && p.margin_pct !== undefined && p.margin_pct !== null)
      ? `<span class="menu-card__margin-badge" title="Estimasi Margin Laba Kotor">+${escapeHtmlText(p.margin_pct)}%</span>`
      : '';

    card.innerHTML = `
      <div class="${visualClass}">
        <span class="category-badge-pill">${escapeHtmlText(p.category_name || 'Menu')}</span>
        ${mediaHtml}
      </div>
      <div class="menu-card__body">
        <div>
          <h3 class="menu-card__title">${escapeHtmlText(p.name)}</h3>
          <p class="menu-card__desc">${escapeHtmlText(p.description || '')}</p>
        </div>
        <div class="menu-card__footer">
          <div class="menu-card__price-row">
            <span class="menu-card__price">${formatRupiah(p.price)}</span>
            ${marginBadgeHtml}
          </div>
          <button class="btn-add-item" onclick="event.stopPropagation(); addToCart(${Number(p.id)})">
            + Tambah
          </button>
        </div>
      </div>
    `;
    grid.appendChild(card);
  });
}

function filterMenu() {
  const searchEl = document.getElementById('searchMenuInput');
  const catEl = document.getElementById('categoryFilter');
  if (!searchEl) return;

  const query = searchEl.value.toLowerCase();
  const category = catEl ? catEl.value : 'all';

  const filtered = allProducts.filter(p => {
    const matchQuery = String(p.name || '').toLowerCase().includes(query)
      || String(p.category_name || '').toLowerCase().includes(query);
    const matchCat = (category === 'all' || p.category_name === category);
    return matchQuery && matchCat;
  });

  renderMenuGrid(filtered);
}

// Cart operations
function addToCart(productId) {
  const product = allProducts.find(p => p.id === productId);
  if (!product) return;

  const existing = cart.find(item => item.product.id === productId);
  if (existing) {
    existing.quantity += 1;
  } else {
    cart.push({ product, quantity: 1 });
  }

  renderCart();
}

function updateCartQty(productId, delta) {
  const item = cart.find(i => i.product.id === productId);
  if (!item) return;

  item.quantity += delta;
  if (item.quantity <= 0) {
    cart = cart.filter(i => i.product.id !== productId);
  }
  renderCart();
}

function setFeedback(elId, message, type = 'info') {
  const el = document.getElementById(elId);
  if (!el) return;
  if (!message) {
    el.style.display = 'none';
    el.textContent = '';
    el.className = 'member-feedback';
    return;
  }
  el.style.display = 'block';
  el.textContent = message;
  el.className = `member-feedback member-feedback--${type}`;
}

function formatVoucherOptionLabel(v) {
  const discountLabel = v.discount_type === 'percent'
    ? `Diskon ${v.discount_value}%`
    : `Potongan ${formatRupiah(v.discount_value)}`;
  const minLabel = Number(v.min_purchase) > 0
    ? ` (min. ${formatRupiah(v.min_purchase)})`
    : '';
  return `${v.voucher_code} — ${v.title || discountLabel}${minLabel}`;
}

function getCartTotals() {
  let subtotal = 0;
  let totalHpp = 0;

  cart.forEach(item => {
    subtotal += Number(item.product.price) * item.quantity;
    totalHpp += (Number(item.product.dynamic_hpp) || 0) * item.quantity;
  });

  let discount = 0;
  let voucherWarning = '';

  if (appliedVoucher) {
    const minPurchase = Number(appliedVoucher.min_purchase) || 0;
    if (subtotal <= 0) {
      discount = 0;
    } else if (subtotal < minPurchase) {
      discount = 0;
      voucherWarning = `Minimum pembelian voucher ${formatRupiah(minPurchase)} (kurang ${formatRupiah(minPurchase - subtotal)}).`;
    } else if (appliedVoucher.discount_type === 'percent') {
      discount = Math.floor(subtotal * (Number(appliedVoucher.discount_value) / 100));
    } else {
      discount = Number(appliedVoucher.discount_value) || 0;
    }
    discount = Math.max(0, Math.min(subtotal, discount));
  }

  const finalTotal = Math.max(0, subtotal - discount);
  const estPoints = selectedMember ? Math.floor(finalTotal / 1000) : 0;

  return { subtotal, discount, finalTotal, totalHpp, estPoints, voucherWarning };
}

function renderMemberVouchers() {
  const select = document.getElementById('memberVoucherSelect');
  if (!select) return;

  select.innerHTML = '';
  if (!memberVouchers || memberVouchers.length === 0) {
    const opt = document.createElement('option');
    opt.value = '';
    opt.textContent = '-- Tidak ada voucher aktif --';
    select.appendChild(opt);
    return;
  }

  const placeholder = document.createElement('option');
  placeholder.value = '';
  placeholder.textContent = `-- Pilih dari ${memberVouchers.length} voucher aktif --`;
  select.appendChild(placeholder);

  memberVouchers.forEach(v => {
    const opt = document.createElement('option');
    opt.value = v.voucher_code;
    opt.textContent = formatVoucherOptionLabel(v);
    if (appliedVoucher && appliedVoucher.voucher_code === v.voucher_code) {
      opt.selected = true;
    }
    select.appendChild(opt);
  });
}

async function lookupMember() {
  const input = document.getElementById('memberSearchInput');
  const btn = document.getElementById('btnLookupMember');
  if (!input) return;

  const q = input.value.trim();
  if (!q) {
    setFeedback('memberLookupFeedback', 'Masukkan nomor HP atau kode member.', 'error');
    return;
  }

  if (btn) {
    btn.disabled = true;
    btn.textContent = 'Mencari...';
  }
  setFeedback('memberLookupFeedback', '', 'info');

  try {
    const res = await fetch(apiUrl(`api/pos.php?action=lookup_member&q=${encodeURIComponent(q)}`));
    const data = await res.json();

    if (!res.ok) {
      selectedMember = null;
      memberVouchers = [];
      appliedVoucher = null;
      const card = document.getElementById('memberInfoCard');
      if (card) card.style.display = 'none';
      const resetBtn = document.getElementById('btnResetMember');
      if (resetBtn) resetBtn.style.display = 'none';
      setFeedback('memberLookupFeedback', data.error || 'Member tidak ditemukan.', 'error');
      renderCart();
      return;
    }

    selectedMember = data.member;
    memberVouchers = Array.isArray(data.vouchers) ? data.vouchers : [];
    appliedVoucher = null;

    const card = document.getElementById('memberInfoCard');
    if (card) card.style.display = 'flex';
    const resetBtn = document.getElementById('btnResetMember');
    if (resetBtn) resetBtn.style.display = 'inline-flex';

    const nameEl = document.getElementById('memberNameDisplay');
    if (nameEl) nameEl.textContent = selectedMember.name;
    const codeEl = document.getElementById('memberCodeDisplay');
    if (codeEl) codeEl.textContent = `${selectedMember.member_code} • ${selectedMember.phone}`;
    const tierEl = document.getElementById('memberTierBadge');
    if (tierEl) tierEl.textContent = selectedMember.tier || 'Bronze';
    const pointsEl = document.getElementById('memberPointsDisplay');
    if (pointsEl) pointsEl.textContent = `${Number(selectedMember.points_active || 0).toLocaleString('id-ID')} poin`;

    const voucherInput = document.getElementById('voucherCodeInput');
    if (voucherInput) voucherInput.value = '';
    const removeBtn = document.getElementById('btnRemoveVoucher');
    if (removeBtn) removeBtn.style.display = 'none';
    setFeedback('voucherFeedback', '', 'info');

    renderMemberVouchers();

    const custInput = document.getElementById('custNameInput');
    if (custInput && (custInput.value.trim() === '' || custInput.value.trim() === 'Pelanggan Walk-in' || memberAutoFilledCustomer)) {
      custInput.value = selectedMember.name;
      memberAutoFilledCustomer = true;
    }

    setFeedback('memberLookupFeedback', `Member ditemukan (${memberVouchers.length} voucher aktif tersedia).`, 'success');
    renderCart();
  } catch (err) {
    setFeedback('memberLookupFeedback', `Gagal menghubungi server: ${err.message}`, 'error');
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.textContent = 'Cek Member';
    }
  }
}

function resetMember() {
  const prevName = selectedMember ? selectedMember.name : null;
  selectedMember = null;
  memberVouchers = [];
  appliedVoucher = null;

  const searchInput = document.getElementById('memberSearchInput');
  if (searchInput) searchInput.value = '';
  const card = document.getElementById('memberInfoCard');
  if (card) card.style.display = 'none';
  const resetBtn = document.getElementById('btnResetMember');
  if (resetBtn) resetBtn.style.display = 'none';
  const voucherInput = document.getElementById('voucherCodeInput');
  if (voucherInput) voucherInput.value = '';
  const removeBtn = document.getElementById('btnRemoveVoucher');
  if (removeBtn) removeBtn.style.display = 'none';

  setFeedback('memberLookupFeedback', '', 'info');
  setFeedback('voucherFeedback', '', 'info');

  const custInput = document.getElementById('custNameInput');
  if (custInput && memberAutoFilledCustomer && (!prevName || custInput.value.trim() === prevName)) {
    custInput.value = 'Pelanggan Walk-in';
  }
  memberAutoFilledCustomer = false;

  renderMemberVouchers();
  renderCart();
}

function onVoucherSelectChange() {
  const select = document.getElementById('memberVoucherSelect');
  const input = document.getElementById('voucherCodeInput');
  if (select && input) {
    input.value = select.value;
  }
}

function applySelectedVoucher() {
  if (!selectedMember) {
    setFeedback('voucherFeedback', 'Silakan cek member terlebih dahulu sebelum memakai voucher.', 'error');
    return;
  }

  const input = document.getElementById('voucherCodeInput');
  const select = document.getElementById('memberVoucherSelect');
  const code = (input && input.value.trim()) ? input.value.trim() : (select ? select.value.trim() : '');

  if (!code) {
    setFeedback('voucherFeedback', 'Pilih voucher aktif atau masukkan kode voucher.', 'error');
    return;
  }

  const match = memberVouchers.find(v => v.voucher_code.toUpperCase() === code.toUpperCase());
  if (!match) {
    setFeedback('voucherFeedback', `Voucher "${code}" tidak ditemukan atau tidak aktif pada akun member ini.`, 'error');
    return;
  }

  const totals = getCartTotals();
  const minPurchase = Number(match.min_purchase) || 0;
  if (totals.subtotal <= 0) {
    setFeedback('voucherFeedback', 'Tambahkan minimal 1 item ke keranjang sebelum memakai voucher.', 'warning');
    return;
  }
  if (totals.subtotal < minPurchase) {
    setFeedback('voucherFeedback', `Belum memenuhi minimum pembelian ${formatRupiah(minPurchase)}.`, 'warning');
    return;
  }

  appliedVoucher = match;
  if (input) input.value = match.voucher_code;
  if (select) select.value = match.voucher_code;
  const removeBtn = document.getElementById('btnRemoveVoucher');
  if (removeBtn) removeBtn.style.display = 'inline-flex';

  const newTotals = getCartTotals();
  setFeedback('voucherFeedback', `Voucher ${match.voucher_code} dipasang! Potongan ${formatRupiah(newTotals.discount)}.`, 'success');
  renderCart();
}

function removeVoucher() {
  appliedVoucher = null;
  const input = document.getElementById('voucherCodeInput');
  if (input) input.value = '';
  const select = document.getElementById('memberVoucherSelect');
  if (select) select.value = '';
  const removeBtn = document.getElementById('btnRemoveVoucher');
  if (removeBtn) removeBtn.style.display = 'none';
  setFeedback('voucherFeedback', '', 'info');
  renderCart();
}

async function clearCart() {
  if (cart.length === 0) {
    KKNotify.toast('Keranjang belanja sudah kosong.', 'info');
    return;
  }
  const ok = await KKNotify.confirm('Kosongkan seluruh item di keranjang belanja?', {
    title: 'Kosongkan Keranjang',
    confirmText: 'Ya, Kosongkan',
    cancelText: 'Batal',
    danger: true
  });
  if (!ok) return;
  cart = [];
  renderCart();
  KKNotify.toast('Keranjang belanja berhasil dikosongkan.', 'info');
}

function renderCart() {
  const listEl = document.getElementById('cartItemsList');
  if (!listEl) return;

  const subtotalEl = document.getElementById('cartSubtotalAmount');
  const discountRow = document.getElementById('cartDiscountRow');
  const discountCodeEl = document.getElementById('cartDiscountCode');
  const discountAmountEl = document.getElementById('cartDiscountAmount');
  const totalEl = document.getElementById('cartTotalAmount');
  const hppEl = document.getElementById('cartTotalHpp');
  const marginEl = document.getElementById('cartEstimatedMargin');
  const estPointsEl = document.getElementById('memberEstPointsDisplay');

  if (cart.length === 0) {
    listEl.innerHTML = `
      <div class="cart-empty-state">
        <span class="icon">🛒</span>
        <p>Keranjang masih kosong</p>
        <small style="font-size:11px; color:var(--color-text-muted);">Pilih menu dari katalog di sebelah kiri</small>
      </div>`;
    if (subtotalEl) subtotalEl.textContent = 'Rp 0';
    if (discountRow) discountRow.style.display = 'none';
    if (totalEl) totalEl.textContent = 'Rp 0';
    if (hppEl) hppEl.textContent = 'Rp 0';
    if (marginEl) marginEl.textContent = 'Rp 0 (0%)';
    if (estPointsEl) estPointsEl.textContent = '+0 poin';
    calculateChange();
    return;
  }

  listEl.innerHTML = '';
  cart.forEach(item => {
    const subtotal = item.product.price * item.quantity;
    const hppSuffix = (canViewFinancialMetrics() && item.product.dynamic_hpp !== undefined && item.product.dynamic_hpp !== null)
      ? ` &bull; HPP: ${formatRupiah(item.product.dynamic_hpp)}`
      : '';
    const row = document.createElement('div');
    row.className = 'cart-item-row';
    row.innerHTML = `
      <div class="cart-item-info">
        <div class="title">${escapeHtmlText(item.product.name)}</div>
        <div class="sub">${formatRupiah(item.product.price)}${hppSuffix}</div>
      </div>
      <div class="cart-item-stepper">
        <button class="stepper-btn" onclick="updateCartQty(${item.product.id}, -1)">&minus;</button>
        <span class="stepper-qty">${item.quantity}</span>
        <button class="stepper-btn" onclick="updateCartQty(${item.product.id}, 1)">&#43;</button>
      </div>
      <div class="cart-item-subtotal">
        ${formatRupiah(subtotal)}
      </div>
    `;
    listEl.appendChild(row);
  });

  const totals = getCartTotals();
  const grossProfit = totals.finalTotal - totals.totalHpp;
  const marginPct = totals.finalTotal > 0 ? ((grossProfit / totals.finalTotal) * 100).toFixed(1) : 0;

  if (subtotalEl) subtotalEl.textContent = formatRupiah(totals.subtotal);
  if (discountRow) {
    if (appliedVoucher && totals.discount > 0) {
      discountRow.style.display = 'flex';
      if (discountCodeEl) discountCodeEl.textContent = appliedVoucher.voucher_code;
      if (discountAmountEl) discountAmountEl.textContent = `-${formatRupiah(totals.discount)}`;
    } else {
      discountRow.style.display = 'none';
    }
  }

  if (appliedVoucher && totals.voucherWarning) {
    setFeedback('voucherFeedback', totals.voucherWarning, 'warning');
  } else if (appliedVoucher && totals.discount > 0) {
    setFeedback('voucherFeedback', `Voucher ${appliedVoucher.voucher_code} aktif! Potongan ${formatRupiah(totals.discount)}.`, 'success');
  }

  if (totalEl) totalEl.textContent = formatRupiah(totals.finalTotal);
  if (hppEl) hppEl.textContent = formatRupiah(totals.totalHpp);
  if (marginEl) marginEl.textContent = `${formatRupiah(grossProfit)} (${marginPct}%)`;
  if (estPointsEl) estPointsEl.textContent = `+${totals.estPoints.toLocaleString('id-ID')} poin`;

  calculateChange();
}

function calculateChange() {
  const totals = getCartTotals();
  const cashGivenInput = document.getElementById('cashGivenInput');
  const cashGiven = cashGivenInput ? (parseFloat(cashGivenInput.value) || 0) : 0;
  const change = Math.max(0, cashGiven - totals.finalTotal);
  const changeDueText = document.getElementById('changeDueText');
  if (changeDueText) changeDueText.textContent = formatRupiah(change);
}

// Checkout POS process (F02, F03, F04 + Member & Voucher)
async function processCheckout() {
  if (cart.length === 0) {
    KKNotify.toast('Keranjang belanja masih kosong!', 'warning');
    return;
  }

  // Guard: jika kasir sudah mengetik nomor HP / kode member tetapi belum menekan "Cek Member"
  const memberSearchEl = document.getElementById('memberSearchInput');
  const pendingMemberQuery = memberSearchEl ? memberSearchEl.value.trim() : '';
  if (!selectedMember && pendingMemberQuery !== '') {
    await lookupMember();
    if (!selectedMember) {
      KKNotify.toast(`Member "${pendingMemberQuery}" tidak ditemukan. Perbaiki nomor HP/kode member atau kosongkan kolom member untuk lanjut sebagai Walk-in.`, 'warning', { duration: 4800 });
      return;
    }
  }

  const totals = getCartTotals();
  if (appliedVoucher && totals.voucherWarning) {
    KKNotify.toast(`Voucher ${appliedVoucher.voucher_code} belum bisa digunakan:\n${totals.voucherWarning}\n\nTambahkan item atau klik "Batal" pada voucher.`, 'warning', { duration: 5000 });
    return;
  }

  const paymentMethodEl = document.querySelector('input[name="paymentMethod"]:checked');
  const paymentMethod = paymentMethodEl ? paymentMethodEl.value : 'cash';
  const customerNameEl = document.getElementById('custNameInput');
  const customerName = (customerNameEl && customerNameEl.value.trim()) ? customerNameEl.value.trim() : 'Pelanggan Walk-in';
  const cashGivenInput = document.getElementById('cashGivenInput');
  const cashGiven = cashGivenInput ? (parseFloat(cashGivenInput.value) || 0) : 0;

  if (paymentMethod === 'cash' && cashGiven > 0 && cashGiven < totals.finalTotal) {
    KKNotify.toast(`Uang diterima (${formatRupiah(cashGiven)}) kurang dari total bayar (${formatRupiah(totals.finalTotal)}).`, 'warning');
    return;
  }

  const payload = {
    customer_name: customerName,
    payment_method: paymentMethod,
    cash_given: cashGiven,
    member_id: selectedMember ? selectedMember.id : null,
    voucher_code: appliedVoucher ? appliedVoucher.voucher_code : null,
    items: cart.map(i => ({ product_id: i.product.id, quantity: i.quantity }))
  };

  const btn = document.getElementById('btnCheckout');
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = `⏳ Menyimpan ke MariaDB...`;
  }

  try {
    const res = await fetch(apiUrl('api/pos/checkout'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });

    const data = await res.json();
    if (!res.ok) {
      KKNotify.toast(`Gagal transaksi: ${data.error || 'Terjadi kesalahan.'}`, 'error');
      return;
    }

    lastCheckoutResult = data;
    showReceiptModal(data);

    // Refresh state
    cart = [];
    if (cashGivenInput) cashGivenInput.value = '';
    resetMember();
    renderCart();
    if (document.getElementById('dashOmzet')) loadDashboardStats();
    if (document.getElementById('inventoryTableBody')) loadInventory();
    if (document.getElementById('alertBadgeCount') || document.getElementById('alertsContainer')) loadCriticalAlerts();

    if (data.critical_alerts && data.critical_alerts.length > 0) {
      console.warn('⚠️ Alert Stok Kritis Terpicu:', data.critical_alerts);
    }
  } catch (err) {
    KKNotify.toast(`Terjadi kesalahan server: ${err.message}`, 'error');
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = `✅ Simpan Transaksi & Potong Stok`;
      updateUserDisplay();
    }
  }
}

// Show ESC/POS Receipt Modal
function showReceiptModal(data) {
  const outNameEl = document.getElementById('receiptOutletName');
  if (outNameEl && currentUser) outNameEl.textContent = currentUser.outlet_name;

  const invEl = document.getElementById('receiptInvoiceNo');
  if (invEl) invEl.textContent = data.invoice_no;

  const dateEl = document.getElementById('receiptDate');
  if (dateEl) dateEl.textContent = new Date().toLocaleString('id-ID');

  const cashierEl = document.getElementById('receiptCashier');
  if (cashierEl && currentUser) cashierEl.textContent = currentUser.full_name;

  const custEl = document.getElementById('receiptCustomer');
  if (custEl) custEl.textContent = data.customer_name || 'Pelanggan Walk-in';

  const memberRow = document.getElementById('receiptMemberRow');
  const memberNameEl = document.getElementById('receiptMemberName');
  if (memberRow && memberNameEl) {
    if (data.member_name) {
      memberRow.style.display = 'block';
      memberNameEl.textContent = data.member_tier ? `${data.member_name} (${data.member_tier})` : data.member_name;
    } else {
      memberRow.style.display = 'none';
    }
  }

  const table = document.getElementById('receiptItemsTable');
  if (table) {
    table.innerHTML = '';
    data.items.forEach(it => {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td style="padding:2px 0;">${escapeHtmlText(it.name)} <br> <small style="color:#666;">${it.quantity} x ${formatRupiah(it.unit_price)}</small></td>
        <td style="text-align:right; font-weight:700; vertical-align:middle; padding:2px 0;">${formatRupiah(it.subtotal)}</td>
      `;
      table.appendChild(tr);
    });
  }

  const hasDiscount = Number(data.discount_amount || 0) > 0;
  const subRow = document.getElementById('receiptSubtotalRow');
  const subAmt = document.getElementById('receiptSubtotalAmount');
  if (subRow && subAmt) {
    if (hasDiscount) {
      subRow.style.display = 'flex';
      subAmt.textContent = formatRupiah(data.subtotal_amount ?? (Number(data.total_amount) + Number(data.discount_amount)));
    } else {
      subRow.style.display = 'none';
    }
  }

  const discRow = document.getElementById('receiptDiscountRow');
  const discCode = document.getElementById('receiptVoucherCode');
  const discAmt = document.getElementById('receiptDiscountAmount');
  if (discRow && discCode && discAmt) {
    if (hasDiscount) {
      discRow.style.display = 'flex';
      discCode.textContent = data.voucher_code || 'VOUCHER';
      discAmt.textContent = `-${formatRupiah(data.discount_amount)}`;
    } else {
      discRow.style.display = 'none';
    }
  }

  const totEl = document.getElementById('receiptTotalAmount');
  if (totEl) totEl.textContent = formatRupiah(data.total_amount);

  const methEl = document.getElementById('receiptPaymentMethod');
  if (methEl) methEl.textContent = data.payment_method === 'cash' ? 'Cash' : 'QRIS Sandbox';

  const cashGivenEl = document.getElementById('receiptCashGiven');
  if (cashGivenEl) {
    const paid = data.cash_given !== undefined ? data.cash_given : data.total_amount;
    cashGivenEl.textContent = formatRupiah(paid);
  }

  const changeEl = document.getElementById('receiptChangeDue');
  if (changeEl) changeEl.textContent = formatRupiah(data.change_due);

  const pointsSection = document.getElementById('receiptPointsSection');
  const pointsEarnedEl = document.getElementById('receiptPointsEarned');
  const newPointsEl = document.getElementById('receiptNewPointsBalance');
  if (pointsSection && pointsEarnedEl && newPointsEl) {
    if (data.member_name) {
      pointsSection.style.display = 'block';
      pointsEarnedEl.textContent = `+${Number(data.points_earned || 0).toLocaleString('id-ID')} poin`;
      newPointsEl.textContent = `${Number(data.new_points_balance || 0).toLocaleString('id-ID')} poin`;
    } else {
      pointsSection.style.display = 'none';
    }
  }

  const hppEl = document.getElementById('receiptTotalHpp');
  if (hppEl && data.total_hpp !== undefined && data.total_hpp !== null) hppEl.textContent = formatRupiah(data.total_hpp);

  const profitEl = document.getElementById('receiptGrossProfit');
  if (profitEl && data.gross_profit !== undefined && data.gross_profit !== null) profitEl.textContent = formatRupiah(data.gross_profit);

  openModal('receiptModal');
}

function printReceipt() {
  window.print();
}

// ==========================================
// F06: DASHBOARD LABA-RUGI & OMZET
// ==========================================
async function loadDashboardStats() {
  const filterEl = document.getElementById('dashboardOutletFilter');
  const outletFilter = filterEl ? filterEl.value : 'all';
  const searchEl = document.getElementById('dashboardSearchInput');
  const searchQuery = searchEl ? searchEl.value.trim() : '';

  try {
    let url = `api/dashboard/stats?outlet_id=${encodeURIComponent(outletFilter)}`;
    if (searchQuery !== '') {
      url += `&search=${encodeURIComponent(searchQuery)}`;
    }
    const res = await fetch(apiUrl(url));
    const data = await res.json();
    if (!res.ok) {
      console.error('Gagal mengambil data dashboard:', data.error || res.statusText);
      return;
    }

    const omzetEl = document.getElementById('dashOmzet');
    if (omzetEl) omzetEl.textContent = formatRupiah(data.summary.total_omzet);

    const hppEl = document.getElementById('dashHpp');
    if (hppEl) hppEl.textContent = formatRupiah(data.summary.total_hpp);

    const profitEl = document.getElementById('dashProfit');
    if (profitEl) profitEl.textContent = formatRupiah(data.summary.gross_profit);

    const marginEl = document.getElementById('dashMarginPct');
    if (marginEl) marginEl.textContent = `Margin Kotor: ${data.summary.margin_pct}%`;

    const txEl = document.getElementById('dashTransactions');
    if (txEl) txEl.textContent = `${data.summary.total_transactions} Order`;

    const outTbody = document.getElementById('outletPerformanceTableBody');
    if (outTbody && data.outlet_performance) {
      outTbody.innerHTML = '';
      data.outlet_performance.forEach(op => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td>${escapeHtmlText(op.outlet_name)}</td>
          <td>${op.transactions_count}</td>
          <td style="font-weight:700; color:var(--color-primary);">${formatRupiah(op.total_omzet)}</td>
          <td style="color:var(--color-danger);">${formatRupiah(op.total_hpp)}</td>
          <td style="font-weight:700; color:var(--color-success);">${formatRupiah(op.gross_profit)}</td>
        `;
        outTbody.appendChild(tr);
      });
    }

    const recTbody = document.getElementById('recentOrdersTableBody');
    if (recTbody && data.recent_orders) {
      recTbody.innerHTML = '';
      if (data.recent_orders.length === 0) {
        const emptyMsg = searchQuery !== ''
          ? `Tidak ada transaksi yang cocok dengan pencarian "${escapeHtmlText(searchQuery)}"`
          : 'Belum ada transaksi';
        recTbody.innerHTML = `<tr><td colspan="5" style="text-align:center; color:var(--color-text-muted);">${emptyMsg}</td></tr>`;
      } else {
        data.recent_orders.forEach(ro => {
          const tr = document.createElement('tr');
          tr.innerHTML = `
            <td>
              <code>${escapeHtmlText(ro.invoice_no)}</code>
              <div style="font-size:11px; color:var(--color-text-muted);">${escapeHtmlText(ro.customer_name || 'Walk-in')}</div>
            </td>
            <td>${escapeHtmlText(ro.outlet_name)}</td>
            <td><span class="status-pill">${escapeHtmlText(ro.payment_method)}</span></td>
            <td style="font-weight:700;">${formatRupiah(ro.total_amount)}</td>
            <td style="color:var(--color-success); font-weight:600;">+${formatRupiah(ro.gross_profit)}</td>
          `;
          recTbody.appendChild(tr);
        });
      }
    }
  } catch (err) {
    console.error('Gagal mengambil data dashboard:', err);
  }
}

function resetDashboardSearch() {
  const searchEl = document.getElementById('dashboardSearchInput');
  if (searchEl) searchEl.value = '';
  loadDashboardStats();
}

// ==========================================
// F03: RESEP & HPP DINAMIS CRUD (TABLE & MODALS)
// ==========================================
function renderRecipeTable(products) {
  const tbody = document.getElementById('recipeMenuTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  const isManagerOrOwner = currentUser && ['owner', 'manajer_pusat', 'manajer'].includes(normalizeRole(currentUser.role));

  const showFinancials = canViewFinancialMetrics();

  products.forEach(p => {
    const hasFinancialData = showFinancials && p.dynamic_hpp !== undefined && p.dynamic_hpp !== null;
    const hppCellHtml = hasFinancialData
      ? `<td style="font-weight:700; color:var(--color-danger);">${formatRupiah(p.dynamic_hpp)}</td>`
      : `<td><span style="color:var(--color-text-muted);">Terbatas (RBAC)</span></td>`;
    const marginCellHtml = hasFinancialData
      ? `<td><span class="menu-card__margin-badge">+${formatRupiah(p.gross_margin)} (${escapeHtmlText(p.margin_pct)}%)</span></td>`
      : `<td><span style="color:var(--color-text-muted);">Terbatas (RBAC)</span></td>`;

    const icon = getCategoryIcon(p.category_name);
    const imgSrc = sanitizeMenuImgUrl(p.image_url);
    const imgFit = sanitizeImageFit(p.image_fit);
    const imgScale = clampNumber(p.image_scale, 60, 180, 100);
    const imgPosY = clampNumber(p.image_pos_y, 0, 100, 50);
    const thumbHtml = imgSrc
      ? `<div class="recipe-menu-thumb">
           <img src="${escapeHtmlText(imgSrc)}" alt="${escapeHtmlText(p.name)}" loading="lazy" style="object-fit:${imgFit}; object-position:50% ${imgPosY}%; transform:scale(${(imgScale / 100).toFixed(2)});" onerror="handleMenuImgError(this)">
           <span class="recipe-thumb-fallback" style="display:none;">${icon}</span>
         </div>`
      : `<div class="recipe-menu-thumb"><span class="recipe-thumb-fallback">${icon}</span></div>`;

    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td><code>${escapeHtmlText(p.code)}</code></td>
      <td>
        <div class="recipe-menu-cell">
          ${thumbHtml}
          <span style="font-weight:700;">${escapeHtmlText(p.name)}</span>
        </div>
      </td>
      <td><span class="status-pill">${escapeHtmlText(p.category_name || '-')}</span></td>
      <td style="font-weight:700; color:var(--color-primary);">${formatRupiah(p.price)}</td>
      ${hppCellHtml}
      ${marginCellHtml}
      <td>
        <div style="display:flex; gap:6px; align-items:center;">
          <button class="filter-pill" style="padding:4px 10px;" onclick="showRecipeDetail(${Number(p.id)})" title="Lihat Takaran BOM">
            👁️ Detail
          </button>
          ${isManagerOrOwner ? `
            <button class="filter-pill" style="padding:4px 10px; color:var(--color-primary);" onclick="openEditMenuModal(${Number(p.id)})" title="Edit Menu & Resep">
              ✏️ Edit
            </button>
            <button class="filter-pill" style="padding:4px 10px; color:var(--color-danger);" onclick="deleteMenu(${Number(p.id)}, '${escapeHtml(p.name)}')" title="Hapus/Arsipkan Menu">
              🗑️
            </button>
          ` : ''}
        </div>
      </td>
    `;
    tbody.appendChild(tr);
  });
}

// View Detail Modal
async function showRecipeDetail(productId) {
  try {
    const res = await fetch(apiUrl(`api/products.php?id=${productId}`));
    const data = await res.json();

    const titleEl = document.getElementById('recipeModalTitle');
    if (titleEl) titleEl.textContent = `BOM: ${data.product.name} (${data.product.code})`;

    const tbody = document.getElementById('recipeModalBody');
    if (tbody) {
      tbody.innerHTML = '';
      if (!data.recipes || data.recipes.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" style="text-align:center; color:var(--color-text-muted);">Belum ada resep bahan baku</td></tr>`;
      } else {
        data.recipes.forEach(r => {
          const tr = document.createElement('tr');
          tr.innerHTML = `
            <td><strong>${escapeHtmlText(r.ingredient_name)}</strong> <small style="color:var(--color-text-muted);">(${escapeHtmlText(r.ingredient_sku || '')})</small></td>
            <td>${escapeHtmlText(r.dosage)} ${escapeHtmlText(r.unit)}</td>
            <td>${formatRupiah(r.cost_per_unit)} / ${escapeHtmlText(r.unit)}</td>
            <td style="font-weight:700;">${formatRupiah(r.subtotal_cost)}</td>
          `;
          tbody.appendChild(tr);
        });
      }
    }

    const totHppEl = document.getElementById('recipeModalTotalHpp');
    if (totHppEl) totHppEl.textContent = formatRupiah(data.total_hpp);

    openModal('recipeModal');
  } catch (err) {
    KKNotify.toast('Gagal mengambil data BOM: ' + err.message, 'error');
  }
}

// ==========================================
// EDITOR FOTO & FRAMING KATALOG (recipes.php)
// ==========================================
function setMenuImageFit(fit) {
  const safeFit = sanitizeImageFit(fit);
  const input = document.getElementById('menuFormImageFit');
  if (input) input.value = safeFit;

  const btnCover = document.getElementById('btnFitCover');
  const btnContain = document.getElementById('btnFitContain');
  if (btnCover) btnCover.classList.toggle('active', safeFit === 'cover');
  if (btnContain) btnContain.classList.toggle('active', safeFit === 'contain');

  updateMenuImagePreview();
}

function resetMenuImageFraming() {
  const scaleInput = document.getElementById('menuFormImageScale');
  const posYInput = document.getElementById('menuFormImagePosY');
  if (scaleInput) scaleInput.value = '100';
  if (posYInput) posYInput.value = '50';
  setMenuImageFit('cover');
}

function onMenuImageFileChange(inputEl) {
  const hint = document.getElementById('menuFormImageHint');
  const removeFlag = document.getElementById('menuFormRemoveImage');
  const file = inputEl && inputEl.files && inputEl.files[0] ? inputEl.files[0] : null;

  if (!file) {
    revokeMenuPreviewObjectUrl();
    updateMenuImagePreview();
    return;
  }

  const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
  if (!allowedTypes.includes(String(file.type || '').toLowerCase())) {
    KKNotify.toast('Format foto tidak didukung. Pilih file JPG, PNG, atau WEBP.', 'warning');
    inputEl.value = '';
    revokeMenuPreviewObjectUrl();
    updateMenuImagePreview();
    return;
  }

  const maxBytes = 3 * 1024 * 1024;
  if (file.size > maxBytes) {
    KKNotify.toast('Ukuran foto melebihi batas maksimal 3 MB.', 'warning');
    inputEl.value = '';
    revokeMenuPreviewObjectUrl();
    updateMenuImagePreview();
    return;
  }

  revokeMenuPreviewObjectUrl();
  menuModalObjectUrl = URL.createObjectURL(file);
  if (removeFlag) removeFlag.value = '0';
  if (hint) hint.textContent = `File dipilih: ${file.name} (${(file.size / 1024).toFixed(0)} KB)`;
  updateMenuImagePreview();
}

function removeMenuImageSelection() {
  const fileInput = document.getElementById('menuFormImage');
  const removeFlag = document.getElementById('menuFormRemoveImage');
  const hint = document.getElementById('menuFormImageHint');

  revokeMenuPreviewObjectUrl();
  if (fileInput) fileInput.value = '';
  if (removeFlag) removeFlag.value = '1';
  if (hint) hint.textContent = 'Foto akan dihapus saat menu disimpan (kembali ke ikon default).';
  updateMenuImagePreview();
}

function updateMenuImagePreview() {
  const box = document.getElementById('menuImgPreviewBox');
  const img = document.getElementById('menuImgPreview');
  const fallback = document.getElementById('menuImgPreviewFallback');
  const catBadge = document.getElementById('menuImgPreviewCategory');
  const catSelect = document.getElementById('menuFormCategory');
  const fitInput = document.getElementById('menuFormImageFit');
  const scaleInput = document.getElementById('menuFormImageScale');
  const posYInput = document.getElementById('menuFormImagePosY');
  const scaleVal = document.getElementById('menuFormImageScaleVal');
  const posYVal = document.getElementById('menuFormImagePosYVal');
  const removeFlag = document.getElementById('menuFormRemoveImage');
  const removeBtn = document.getElementById('btnRemoveMenuImage');

  if (!box || !img || !fallback) return;

  const catLabel = catSelect && catSelect.options[catSelect.selectedIndex]
    ? catSelect.options[catSelect.selectedIndex].textContent.trim()
    : 'Kategori Menu';
  if (catBadge) catBadge.textContent = catLabel;
  fallback.textContent = getCategoryIcon(catLabel);

  const fit = sanitizeImageFit(fitInput ? fitInput.value : 'cover');
  const scale = clampNumber(scaleInput ? scaleInput.value : 100, 60, 180, 100);
  const posY = clampNumber(posYInput ? posYInput.value : 50, 0, 100, 50);

  if (scaleVal) scaleVal.textContent = `${scale}%`;
  if (posYVal) posYVal.textContent = `${posY}%`;

  const isRemoved = removeFlag && removeFlag.value === '1';
  const activeSrc = menuModalObjectUrl || (!isRemoved ? sanitizeMenuImgUrl(menuModalExistingImageUrl) : '');

  if (activeSrc) {
    box.classList.add('has-photo');
    if (img.getAttribute('src') !== activeSrc) {
      img.setAttribute('src', activeSrc);
    }
    img.style.display = 'block';
    img.style.objectFit = fit;
    img.style.objectPosition = `50% ${posY}%`;
    img.style.transform = `scale(${(scale / 100).toFixed(2)})`;
    fallback.style.display = 'none';
    if (removeBtn) removeBtn.style.display = 'inline-flex';
  } else {
    box.classList.remove('has-photo');
    img.style.display = 'none';
    img.removeAttribute('src');
    fallback.style.display = 'inline-flex';
    if (removeBtn) removeBtn.style.display = 'none';
  }
}

// Open Modal Tambah Menu Baru
function openCreateMenuModal() {
  document.getElementById('menuFormId').value = '0';
  document.getElementById('menuFormModalTitle').textContent = '➕ Tambah Menu Baru & Resep BOM';
  document.getElementById('menuFormName').value = '';
  document.getElementById('menuFormCode').value = '';
  document.getElementById('menuFormPrice').value = '';
  document.getElementById('menuFormDesc').value = '';

  revokeMenuPreviewObjectUrl();
  menuModalExistingImageUrl = '';
  const fileInput = document.getElementById('menuFormImage');
  if (fileInput) fileInput.value = '';
  const removeFlag = document.getElementById('menuFormRemoveImage');
  if (removeFlag) removeFlag.value = '0';
  const hint = document.getElementById('menuFormImageHint');
  if (hint) hint.textContent = 'Kosongkan untuk memakai ikon default kategori.';
  resetMenuImageFraming();

  const container = document.getElementById('menuFormRecipeContainer');
  if (container) {
    container.innerHTML = '';
    // Tambah 1 baris bahan default
    addRecipeIngredientRow();
  }

  recalculateModalHpp();
  openModal('menuFormModal');
}

// Open Modal Edit Menu
async function openEditMenuModal(productId) {
  try {
    const res = await fetch(apiUrl(`api/products.php?id=${productId}`));
    const data = await res.json();

    document.getElementById('menuFormId').value = data.product.id;
    document.getElementById('menuFormModalTitle').textContent = `✏️ Edit Menu: ${data.product.name}`;
    document.getElementById('menuFormName').value = data.product.name;
    document.getElementById('menuFormCode').value = data.product.code;
    document.getElementById('menuFormPrice').value = Math.round(data.product.price);
    document.getElementById('menuFormDesc').value = data.product.description || '';
    if (document.getElementById('menuFormCategory') && data.product.category_id) {
      document.getElementById('menuFormCategory').value = data.product.category_id;
    }

    revokeMenuPreviewObjectUrl();
    menuModalExistingImageUrl = sanitizeMenuImgUrl(data.product.image_url);
    const fileInput = document.getElementById('menuFormImage');
    if (fileInput) fileInput.value = '';
    const removeFlag = document.getElementById('menuFormRemoveImage');
    if (removeFlag) removeFlag.value = '0';
    const scaleInput = document.getElementById('menuFormImageScale');
    if (scaleInput) scaleInput.value = String(clampNumber(data.product.image_scale, 60, 180, 100));
    const posYInput = document.getElementById('menuFormImagePosY');
    if (posYInput) posYInput.value = String(clampNumber(data.product.image_pos_y, 0, 100, 50));
    const hint = document.getElementById('menuFormImageHint');
    if (hint) {
      hint.textContent = menuModalExistingImageUrl
        ? 'Biarkan kosong untuk mempertahankan foto saat ini, atau pilih file baru untuk mengganti.'
        : 'Belum ada foto menu. Upload JPG/PNG/WEBP atau biarkan kosong untuk ikon default.';
    }
    setMenuImageFit(data.product.image_fit || 'cover');

    const container = document.getElementById('menuFormRecipeContainer');
    if (container) {
      container.innerHTML = '';
      if (data.recipes && data.recipes.length > 0) {
        data.recipes.forEach(r => {
          addRecipeIngredientRow(r.ingredient_id, r.dosage);
        });
      } else {
        addRecipeIngredientRow();
      }
    }

    recalculateModalHpp();
    openModal('menuFormModal');
  } catch (err) {
    KKNotify.toast('Gagal mengambil data menu untuk diedit: ' + err.message, 'error');
  }
}

// Dynamic Recipe Row Builder
function addRecipeIngredientRow(selectedIngId = '', dosage = '') {
  const container = document.getElementById('menuFormRecipeContainer');
  if (!container) return;

  const row = document.createElement('div');
  row.className = 'recipe-row';
  row.style.cssText = 'display:flex; align-items:center; gap:8px; background:var(--color-surface); padding:8px 10px; border-radius:var(--radius-md); border:1px solid var(--color-border-subtle);';

  // Build ingredient select options
  let optionsHtml = '<option value="">-- Pilih Bahan Baku --</option>';
  allIngredients.forEach(ing => {
    const isSel = String(ing.ingredient_id) === String(selectedIngId) ? 'selected' : '';
    optionsHtml += `<option value="${ing.ingredient_id}" data-unit="${ing.unit}" data-cost="${ing.cost_per_unit}" ${isSel}>${ing.ingredient_name} (${formatRupiah(ing.cost_per_unit)}/${ing.unit})</option>`;
  });

  row.innerHTML = `
    <select class="form-control-native recipe-row-ing" style="flex:2;" onchange="onRecipeIngredientChange(this)" required>
      ${optionsHtml}
    </select>
    <div style="display:flex; align-items:center; gap:4px; flex:1;">
      <input type="number" class="form-control-native recipe-row-dosage" placeholder="Takaran" step="any" min="0" value="${dosage}" style="width:100%;" oninput="recalculateModalHpp()" required>
      <span class="recipe-row-unit" style="font-size:11px; font-weight:700; color:var(--color-text-tertiary); min-width:35px;">unit</span>
    </div>
    <div class="recipe-row-subtotal" style="font-size:12px; font-weight:700; color:var(--color-primary); min-width:75px; text-align:right;">
      Rp 0
    </div>
    <button type="button" class="btn-clear-cart" style="font-size:14px; padding:4px;" onclick="this.closest('.recipe-row').remove(); recalculateModalHpp();" title="Hapus bahan ini">
      🗑️
    </button>
  `;

  container.appendChild(row);

  // Trigger unit update
  const selectEl = row.querySelector('.recipe-row-ing');
  if (selectEl) {
    onRecipeIngredientChange(selectEl);
  }
}

function onRecipeIngredientChange(selectEl) {
  const row = selectEl.closest('.recipe-row');
  if (!row) return;

  const selectedOpt = selectEl.options[selectEl.selectedIndex];
  const unit = selectedOpt ? (selectedOpt.dataset.unit || 'unit') : 'unit';
  const unitSpan = row.querySelector('.recipe-row-unit');
  if (unitSpan) unitSpan.textContent = unit;

  recalculateModalHpp();
}

function recalculateModalHpp() {
  const rows = document.querySelectorAll('#menuFormRecipeContainer .recipe-row');
  let totalHpp = 0;

  rows.forEach(row => {
    const selectEl = row.querySelector('.recipe-row-ing');
    const dosageInput = row.querySelector('.recipe-row-dosage');
    const subtotalEl = row.querySelector('.recipe-row-subtotal');

    const selectedOpt = selectEl ? selectEl.options[selectEl.selectedIndex] : null;
    const cost = selectedOpt ? parseFloat(selectedOpt.dataset.cost || 0) : 0;
    const dosage = dosageInput ? parseFloat(dosageInput.value || 0) : 0;
    const subtotal = cost * dosage;

    totalHpp += subtotal;
    if (subtotalEl) {
      subtotalEl.textContent = formatRupiah(subtotal);
    }
  });

  totalHpp = Math.round(totalHpp);
  const liveHppEl = document.getElementById('menuFormLiveHpp');
  if (liveHppEl) liveHppEl.textContent = formatRupiah(totalHpp);

  const priceInput = document.getElementById('menuFormPrice');
  const price = priceInput ? parseFloat(priceInput.value || 0) : 0;
  const grossMargin = price - totalHpp;
  const marginPct = price > 0 ? ((grossMargin / price) * 100).toFixed(1) : 0;

  const liveMarginEl = document.getElementById('menuFormLiveMargin');
  if (liveMarginEl) {
    liveMarginEl.textContent = `${formatRupiah(grossMargin)} (${marginPct}%)`;
    liveMarginEl.style.color = grossMargin >= 0 ? 'var(--color-success)' : 'var(--color-danger)';
  }
}

// Submit Create / Edit Menu (FormData mendukung upload foto + framing)
async function submitMenuForm() {
  const id = parseInt(document.getElementById('menuFormId').value || '0', 10);
  const name = document.getElementById('menuFormName').value.trim();
  const categoryId = document.getElementById('menuFormCategory').value;
  const code = document.getElementById('menuFormCode').value.trim();
  const price = parseFloat(document.getElementById('menuFormPrice').value || '0');
  const description = document.getElementById('menuFormDesc').value.trim();
  const imageFit = sanitizeImageFit(document.getElementById('menuFormImageFit')?.value || 'cover');
  const imageScale = clampNumber(document.getElementById('menuFormImageScale')?.value || 100, 60, 180, 100);
  const imagePosY = clampNumber(document.getElementById('menuFormImagePosY')?.value || 50, 0, 100, 50);
  const removeImage = document.getElementById('menuFormRemoveImage')?.value === '1' ? '1' : '0';
  const fileInput = document.getElementById('menuFormImage');
  const imageFile = fileInput && fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;

  if (!name) {
    KKNotify.toast('Nama menu wajib diisi!', 'warning');
    return;
  }

  // Collect recipe items
  const recipes = [];
  const rows = document.querySelectorAll('#menuFormRecipeContainer .recipe-row');
  rows.forEach(row => {
    const ingId = parseInt(row.querySelector('.recipe-row-ing').value || '0', 10);
    const dosage = parseFloat(row.querySelector('.recipe-row-dosage').value || '0');
    if (ingId > 0 && dosage > 0) {
      recipes.push({ ingredient_id: ingId, dosage: dosage });
    }
  });

  const action = id > 0 ? 'update' : 'create';
  const formData = new FormData();
  formData.append('id', String(id));
  formData.append('name', name);
  formData.append('category_id', String(categoryId));
  formData.append('code', code);
  formData.append('price', String(price));
  formData.append('description', description);
  formData.append('recipes', JSON.stringify(recipes));
  formData.append('image_fit', imageFit);
  formData.append('image_scale', String(imageScale));
  formData.append('image_pos_y', String(imagePosY));
  formData.append('remove_image', removeImage);
  if (imageFile) {
    formData.append('image', imageFile);
  }

  try {
    const res = await fetch(apiUrl(`api/products.php?action=${action}`), {
      method: 'POST',
      body: formData
    });

    const data = await res.json();
    if (!res.ok || data.success === false) {
      KKNotify.toast(data.error || data.message || 'Gagal menyimpan menu.', 'error');
      return;
    }

    KKNotify.toast(data.message || 'Menu berhasil disimpan.', 'success');
    revokeMenuPreviewObjectUrl();
    closeModal('menuFormModal');

    // Reload products & menu grid
    await loadProducts();
  } catch (err) {
    KKNotify.toast('Terjadi kesalahan server: ' + err.message, 'error');
  }
}

// Delete Menu
async function deleteMenu(productId, menuName) {
  const ok = await KKNotify.confirm(`Apakah Anda yakin ingin menghapus/menonaktifkan menu "${menuName}"?`, {
    title: 'Hapus Menu',
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    danger: true
  });
  if (!ok) {
    return;
  }

  try {
    const res = await fetch(apiUrl('api/products.php?action=delete'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: productId })
    });

    const data = await res.json();
    if (!res.ok) {
      KKNotify.toast(data.error || 'Gagal menghapus menu.', 'error');
      return;
    }

    KKNotify.toast(data.message || 'Menu berhasil dihapus.', 'success');
    await loadProducts();
  } catch (err) {
    KKNotify.toast('Terjadi kesalahan: ' + err.message, 'error');
  }
}

// ==========================================
// F04 & F05: INVENTORI CRUD (TABLE & MODALS)
// ==========================================
async function loadInventory() {
  const filterEl = document.getElementById('inventoryOutletFilter');
  const outletId = filterEl ? filterEl.value : (currentUser.outlet_id || 1);

  try {
    const res = await fetch(apiUrl(`api/inventory.php?outlet_id=${outletId}`));
    allIngredients = await res.json();

    const tbody = document.getElementById('inventoryTableBody');
    if (tbody) {
      tbody.innerHTML = '';
      const role = currentUser ? normalizeRole(currentUser.role) : '';
      const isWarehouseOrManager = ['owner', 'manajer_pusat', 'manajer', 'staff_gudang'].includes(role);
      const isManagerOrOwner = ['owner', 'manajer_pusat', 'manajer'].includes(role);

      allIngredients.forEach(ing => {
        const isCritical = parseInt(ing.is_critical, 10) === 1;
        const tr = document.createElement('tr');
        if (isCritical) tr.style.backgroundColor = 'var(--color-danger-bg)';

        tr.innerHTML = `
          <td><code>${ing.sku}</code></td>
          <td style="font-weight:600;">${ing.ingredient_name}</td>
          <td>${ing.unit}</td>
          <td>${formatRupiah(ing.cost_per_unit)} / ${ing.unit}</td>
          <td style="font-weight:700; color:${isCritical ? 'var(--color-danger)' : 'var(--color-text-primary)'};">${ing.current_stock} ${ing.unit}</td>
          <td style="color:var(--color-text-muted);">${ing.min_stock_alert} ${ing.unit}</td>
          <td>
            ${isCritical 
              ? '<span class="status-pill" style="background:var(--color-danger-bg); color:var(--color-danger); border-color:var(--color-danger-border);">⚠️ STOK KRITIS</span>' 
              : '<span class="status-pill" style="background:var(--color-success-bg); color:var(--color-success); border-color:var(--color-success-border);">Aman</span>'}
          </td>
          <td>
            <div style="display:flex; gap:6px; align-items:center;">
              ${isWarehouseOrManager ? `
                <button class="filter-pill" style="padding:4px 10px; color:var(--color-success);" onclick="openRestockForIngredient(${ing.ingredient_id})" title="Catat Restok">
                  📥 Restok
                </button>
                <button class="filter-pill" style="padding:4px 10px; color:var(--color-primary);" onclick="openEditIngredientModal(${ing.ingredient_id})" title="Edit Bahan & Opname">
                  ✏️ Edit
                </button>
              ` : ''}
              ${isManagerOrOwner ? `
                <button class="filter-pill" style="padding:4px 10px; color:var(--color-danger);" onclick="deleteIngredient(${ing.ingredient_id}, '${escapeHtml(ing.ingredient_name)}')" title="Hapus Bahan Baku">
                  🗑️
                </button>
              ` : ''}
            </div>
          </td>
        `;
        tbody.appendChild(tr);
      });
    }

    populateRestockSelect();
  } catch (err) {
    console.error('Gagal mengambil inventori:', err);
  }
}

// Modal Tambah Bahan Baku Baru
function openCreateIngredientModal() {
  const form = document.getElementById('createIngredientForm');
  if (form) form.reset();
  openModal('createIngredientModal');
}

async function submitCreateIngredient() {
  const name = document.getElementById('newIngName').value.trim();
  const sku = document.getElementById('newIngSku').value.trim();
  const unit = document.getElementById('newIngUnit').value;
  const cost = parseFloat(document.getElementById('newIngCost').value || '0');
  const minAlert = parseFloat(document.getElementById('newIngMinAlert').value || '100');
  const initialStock = parseFloat(document.getElementById('newIngInitialStock').value || '0');
  const filterEl = document.getElementById('inventoryOutletFilter');
  const outletId = filterEl ? parseInt(filterEl.value, 10) : currentUser.outlet_id;

  if (!name) {
    KKNotify.toast('Nama bahan baku wajib diisi!', 'warning');
    return;
  }

  try {
    const res = await fetch(apiUrl('api/inventory.php?action=create'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: name,
        sku: sku,
        unit: unit,
        cost_per_unit: cost,
        min_stock_alert: minAlert,
        initial_stock: initialStock,
        outlet_id: outletId,
        user_id: currentUser.id
      })
    });

    const data = await res.json();
    if (!res.ok) {
      KKNotify.toast(data.error || 'Gagal menambahkan bahan baku.', 'error');
      return;
    }

    KKNotify.toast(data.message || 'Bahan baku berhasil ditambahkan.', 'success');
    closeModal('createIngredientModal');

    await loadInventory();
    await loadProducts();
    await loadCriticalAlerts();
  } catch (err) {
    KKNotify.toast('Terjadi kesalahan: ' + err.message, 'error');
  }
}

// Modal Edit Bahan Baku & Opname
function openEditIngredientModal(ingId) {
  const ing = allIngredients.find(i => parseInt(i.ingredient_id, 10) === parseInt(ingId, 10));
  if (!ing) return;

  document.getElementById('editIngId').value = ing.ingredient_id;
  document.getElementById('editIngName').value = ing.ingredient_name;
  document.getElementById('editIngSku').value = ing.sku;
  document.getElementById('editIngUnit').value = ing.unit;
  document.getElementById('editIngCost').value = Math.round(ing.cost_per_unit);
  document.getElementById('editIngMinAlert').value = Math.round(ing.min_stock_alert);
  document.getElementById('editIngCurrentStock').value = ing.current_stock;
  document.getElementById('editIngNotes').value = '';

  openModal('editIngredientModal');
}

async function submitEditIngredient() {
  const id = parseInt(document.getElementById('editIngId').value, 10);
  const name = document.getElementById('editIngName').value.trim();
  const sku = document.getElementById('editIngSku').value.trim();
  const unit = document.getElementById('editIngUnit').value.trim();
  const cost = parseFloat(document.getElementById('editIngCost').value || '0');
  const minAlert = parseFloat(document.getElementById('editIngMinAlert').value || '0');
  const currentStock = parseFloat(document.getElementById('editIngCurrentStock').value || '0');
  const notes = document.getElementById('editIngNotes').value.trim();
  const filterEl = document.getElementById('inventoryOutletFilter');
  const outletId = filterEl ? parseInt(filterEl.value, 10) : currentUser.outlet_id;

  if (!name || !unit) {
    KKNotify.toast('Nama dan satuan bahan baku wajib diisi!', 'warning');
    return;
  }

  try {
    const res = await fetch(apiUrl('api/inventory.php?action=update'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id: id,
        name: name,
        sku: sku,
        unit: unit,
        cost_per_unit: cost,
        min_stock_alert: minAlert,
        outlet_id: outletId,
        current_stock: currentStock,
        adjustment_notes: notes || 'Penyesuaian stok opname',
        user_id: currentUser.id
      })
    });

    const data = await res.json();
    if (!res.ok) {
      KKNotify.toast(data.error || 'Gagal memperbarui bahan baku.', 'error');
      return;
    }

    KKNotify.toast(data.message || 'Bahan baku berhasil diperbarui.', 'success');
    closeModal('editIngredientModal');

    await loadInventory();
    await loadProducts();
    await loadCriticalAlerts();
  } catch (err) {
    KKNotify.toast('Terjadi kesalahan: ' + err.message, 'error');
  }
}

// Delete Bahan Baku
async function deleteIngredient(ingId, ingName) {
  const ok = await KKNotify.confirm(`Hapus bahan baku "${ingName}" dari sistem?\nPerhatian: Hanya dapat dihapus jika tidak sedang digunakan di resep menu.`, {
    title: 'Hapus Bahan Baku',
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    danger: true
  });
  if (!ok) {
    return;
  }

  try {
    const res = await fetch(apiUrl('api/inventory.php?action=delete'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: ingId })
    });

    const data = await res.json();
    if (!res.ok) {
      KKNotify.toast(data.error || 'Gagal menghapus bahan baku.', 'error');
      return;
    }

    KKNotify.toast(data.message || 'Bahan baku berhasil dihapus.', 'success');
    await loadInventory();
    await loadProducts();
    await loadCriticalAlerts();
  } catch (err) {
    KKNotify.toast('Terjadi kesalahan: ' + err.message, 'error');
  }
}

function openRestockForIngredient(ingId) {
  const filterEl = document.getElementById('inventoryOutletFilter');
  const outSelect = document.getElementById('restockOutletSelect');
  if (filterEl && outSelect && !outSelect.disabled) {
    outSelect.value = filterEl.value;
  }
  const select = document.getElementById('restockIngredientSelect');
  if (select) {
    select.value = ingId;
    onRestockIngredientChange();
  }
  openModal('restockModal');
}

function populateRestockSelect() {
  const select = document.getElementById('restockIngredientSelect');
  if (!select) return;
  select.innerHTML = '';

  const uniqueIngs = [];
  const map = new Map();
  for (const item of allIngredients) {
    if(!map.has(item.ingredient_id)){
      map.set(item.ingredient_id, true);
      uniqueIngs.push(item);
    }
  }

  uniqueIngs.forEach(ing => {
    const opt = document.createElement('option');
    opt.value = ing.ingredient_id;
    opt.textContent = `${ing.ingredient_name} (${ing.sku}) - Satuan: ${ing.unit}`;
    opt.dataset.unit = ing.unit;
    opt.dataset.cost = ing.cost_per_unit;
    select.appendChild(opt);
  });

  onRestockIngredientChange();
}

function onRestockIngredientChange() {
  const select = document.getElementById('restockIngredientSelect');
  if (!select) return;
  const selectedOpt = select.options[select.selectedIndex];
  if (selectedOpt) {
    const unitLabel = document.getElementById('restockUnitLabel');
    if (unitLabel) unitLabel.textContent = selectedOpt.dataset.unit || 'unit';
    const costInput = document.getElementById('restockNewCostInput');
    if (costInput) costInput.placeholder = `Saat ini: ${formatRupiah(selectedOpt.dataset.cost)}`;
  }
}

async function submitRestock() {
  const outSelect = document.getElementById('restockOutletSelect');
  const ingSelect = document.getElementById('restockIngredientSelect');
  const qtyInput = document.getElementById('restockQtyInput');
  const costInput = document.getElementById('restockNewCostInput');
  const notesInput = document.getElementById('restockNotesInput');

  const outletId = outSelect ? outSelect.value : 1;
  const ingredientId = ingSelect ? ingSelect.value : 1;
  const quantity = qtyInput ? parseFloat(qtyInput.value) : 0;
  const newCost = (costInput && costInput.value) ? parseFloat(costInput.value) : null;
  const notes = notesInput ? notesInput.value : '';

  if (!quantity || quantity <= 0) {
    KKNotify.toast('Harap masukkan jumlah restok yang valid!', 'warning');
    return;
  }

  try {
    const res = await fetch(apiUrl('api/inventory.php?action=restock'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        outlet_id: outletId,
        ingredient_id: ingredientId,
        quantity: quantity,
        new_cost_per_unit: newCost,
        notes: notes,
        user_id: currentUser.id
      })
    });

    const data = await res.json();
    if (!res.ok) {
      KKNotify.toast(data.error || 'Gagal mencatat restok.', 'error');
      return;
    }

    KKNotify.toast(data.message || 'Stok berhasil direstok.', 'success');
    closeModal('restockModal');

    if (qtyInput) qtyInput.value = '';
    if (costInput) costInput.value = '';
    if (notesInput) notesInput.value = '';

    await loadInventory();
    await loadProducts();
    await loadCriticalAlerts();
  } catch (err) {
    KKNotify.toast('Terjadi kesalahan: ' + err.message, 'error');
  }
}

// Critical Alerts Tab (F05)
async function loadCriticalAlerts() {
  try {
    let alertUrl = 'api/inventory.php?action=critical-alerts';
    if (currentUser && currentUser.outlet_id) {
      alertUrl += `&outlet_id=${encodeURIComponent(currentUser.outlet_id)}`;
    }
    const res = await fetch(apiUrl(alertUrl));
    const alerts = await res.json();

    const badge = document.getElementById('alertBadgeCount');
    if (badge) badge.textContent = alerts.length;

    const container = document.getElementById('alertsContainer');
    if (!container) return;

    if (alerts.length === 0) {
      container.innerHTML = `
        <div style="text-align:center; padding:40px 20px; color:var(--color-success);">
          <div style="font-size:42px; margin-bottom:12px;">✅</div>
          <h3>Semua Stok Bahan Baku Aman</h3>
          <p style="color:var(--color-text-muted); font-size:13px;">Tidak ada bahan baku yang berada di bawah ambang batas minimum alert.</p>
        </div>
      `;
      return;
    }

    container.innerHTML = `
      <div style="background:var(--color-warning-bg); border:1px solid var(--color-warning-border); border-radius:var(--radius-md); padding:12px 16px; margin-bottom:16px; font-size:13px; color:var(--color-warning);">
        🔔 Terdapat <strong>${alerts.length}</strong> bahan baku yang memerlukan pengadaan restok segera!
      </div>
      <table style="width:100%; border-collapse:collapse; font-size:13px;">
        <thead>
          <tr style="background:var(--color-surface); border-bottom:1px solid var(--color-border); text-align:left;">
            <th style="padding:10px;">Cabang Outlet</th>
            <th style="padding:10px;">SKU</th>
            <th style="padding:10px;">Bahan Baku</th>
            <th style="padding:10px;">Sisa Stok</th>
            <th style="padding:10px;">Batas Minimum</th>
            <th style="padding:10px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          ${alerts.map(a => `
            <tr style="border-bottom:1px solid var(--color-border);">
              <td style="padding:10px; font-weight:700;">${a.outlet_name}</td>
              <td style="padding:10px;"><code>${a.sku}</code></td>
              <td style="padding:10px; color:var(--color-danger); font-weight:600;">${a.ingredient_name}</td>
              <td style="padding:10px; color:var(--color-danger); font-weight:700;">${a.current_stock} ${a.unit}</td>
              <td style="padding:10px;">${a.min_stock_alert} ${a.unit}</td>
              <td style="padding:10px;">
                <button class="filter-pill" onclick="handleAlertRestock('${a.outlet_id}', '${a.ingredient_id}')">
                  📥 Restok
                </button>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    `;
  } catch (err) {
    console.error('Gagal mengambil data alert:', err);
  }
}

function handleAlertRestock(outletId, ingredientId) {
  const filter = document.getElementById('inventoryOutletFilter');
  if (filter) filter.value = outletId;
  loadInventory();
  if (ingredientId) {
    openRestockForIngredient(ingredientId);
  } else {
    openModal('restockModal');
  }
}
