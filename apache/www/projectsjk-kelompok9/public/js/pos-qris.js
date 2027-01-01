/**
 * KopiKita POS — QRIS Sandbox Payment Gateway, Search Katalog, & Cari Invoice Cabang
 * Dimuat SETELAH public/app.js sehingga tidak perlu memodifikasi public/app.js.
 */
(() => {
  'use strict';

  // =========================================================================
  // 1. PURE-JS OFFLINE QR CODE SVG GENERATOR (ISO/IEC 18004, Byte, EC-L, V1-V10)
  // =========================================================================
  const QR_SPEC = [
    null,
    { data: 19, ec: 7, g1: [1, 19], g2: [0, 0], align: [] },
    { data: 34, ec: 10, g1: [1, 34], g2: [0, 0], align: [6, 18] },
    { data: 55, ec: 15, g1: [1, 55], g2: [0, 0], align: [6, 22] },
    { data: 80, ec: 20, g1: [1, 80], g2: [0, 0], align: [6, 26] },
    { data: 108, ec: 26, g1: [1, 108], g2: [0, 0], align: [6, 30] },
    { data: 136, ec: 18, g1: [2, 68], g2: [0, 0], align: [6, 34] },
    { data: 156, ec: 20, g1: [2, 78], g2: [0, 0], align: [6, 22, 38] },
    { data: 194, ec: 24, g1: [2, 97], g2: [0, 0], align: [6, 24, 42] },
    { data: 232, ec: 30, g1: [2, 116], g2: [0, 0], align: [6, 26, 46] },
    { data: 274, ec: 18, g1: [2, 68], g2: [2, 69], align: [6, 28, 50] },
  ];

  const GF_EXP = new Uint8Array(512);
  const GF_LOG = new Uint8Array(256);
  (() => {
    let x = 1;
    for (let i = 0; i < 255; i++) {
      GF_EXP[i] = x;
      GF_LOG[x] = i;
      x <<= 1;
      if (x & 0x100) x ^= 0x11d;
    }
    for (let i = 255; i < 512; i++) GF_EXP[i] = GF_EXP[i - 255];
  })();

  function gfMul(a, b) {
    if (a === 0 || b === 0) return 0;
    return GF_EXP[GF_LOG[a] + GF_LOG[b]];
  }

  function rsGeneratorPoly(degree) {
    let poly = [1];
    for (let i = 0; i < degree; i++) {
      const next = new Array(poly.length + 1).fill(0);
      const factor = GF_EXP[i];
      for (let j = 0; j < poly.length; j++) {
        next[j] ^= poly[j];
        next[j + 1] ^= gfMul(poly[j], factor);
      }
      poly = next;
    }
    return poly;
  }

  function rsRemainder(dataBytes, ecLen) {
    const gen = rsGeneratorPoly(ecLen);
    const res = new Uint8Array(ecLen);
    for (let i = 0; i < dataBytes.length; i++) {
      const factor = dataBytes[i] ^ res[0];
      res.copyWithin(0, 1);
      res[ecLen - 1] = 0;
      if (factor !== 0) {
        for (let j = 0; j < ecLen; j++) {
          res[j] ^= gfMul(gen[j + 1], factor);
        }
      }
    }
    return res;
  }

  function utf8Bytes(str) {
    if (typeof TextEncoder !== 'undefined') {
      return new TextEncoder().encode(str);
    }
    const out = [];
    for (let i = 0; i < str.length; i++) {
      out.push(str.charCodeAt(i) & 0xff);
    }
    return new Uint8Array(out);
  }

  function pickQrVersion(byteLen) {
    for (let v = 1; v < QR_SPEC.length; v++) {
      const ccBits = v <= 9 ? 8 : 16;
      const neededBits = 4 + ccBits + byteLen * 8;
      if (neededBits <= QR_SPEC[v].data * 8) return v;
    }
    return -1;
  }

  function buildQrCodewords(bytes, version) {
    const spec = QR_SPEC[version];
    const totalData = spec.data;
    const ccBits = version <= 9 ? 8 : 16;
    const bits = [];
    const pushBits = (val, len) => {
      for (let i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1);
    };

    pushBits(0b0100, 4); // Byte mode
    pushBits(bytes.length, ccBits);
    for (let i = 0; i < bytes.length; i++) pushBits(bytes[i], 8);

    const maxBits = totalData * 8;
    const terminator = Math.min(4, maxBits - bits.length);
    for (let i = 0; i < terminator; i++) bits.push(0);
    while (bits.length % 8 !== 0) bits.push(0);

    const dataCodewords = [];
    for (let i = 0; i < bits.length; i += 8) {
      let b = 0;
      for (let j = 0; j < 8; j++) b = (b << 1) | bits[i + j];
      dataCodewords.push(b);
    }
    const padBytes = [0xec, 0x11];
    let pIdx = 0;
    while (dataCodewords.length < totalData) {
      dataCodewords.push(padBytes[pIdx % 2]);
      pIdx++;
    }

    // Split into RS blocks
    const dataBlocks = [];
    const ecBlocks = [];
    let offset = 0;
    const addBlocks = (count, size) => {
      for (let i = 0; i < count; i++) {
        const block = dataCodewords.slice(offset, offset + size);
        offset += size;
        dataBlocks.push(block);
        ecBlocks.push(rsRemainder(block, spec.ec));
      }
    };
    addBlocks(spec.g1[0], spec.g1[1]);
    addBlocks(spec.g2[0], spec.g2[1]);

    // Interleave data then EC codewords
    const finalBytes = [];
    const maxDataLen = Math.max(...dataBlocks.map((b) => b.length));
    for (let i = 0; i < maxDataLen; i++) {
      for (const blk of dataBlocks) {
        if (i < blk.length) finalBytes.push(blk[i]);
      }
    }
    for (let i = 0; i < spec.ec; i++) {
      for (const blk of ecBlocks) finalBytes.push(blk[i]);
    }
    return finalBytes;
  }

  function formatInfoBits(mask) {
    // EC Level L = 01
    const data = (0b01 << 3) | mask;
    let rem = data << 10;
    for (let i = 14; i >= 10; i--) {
      if ((rem >>> i) & 1) rem ^= 0x537 << (i - 10);
    }
    return ((data << 10) | rem) ^ 0x5412;
  }

  function versionInfoBits(version) {
    let rem = version << 12;
    for (let i = 17; i >= 12; i--) {
      if ((rem >>> i) & 1) rem ^= 0x1f25 << (i - 12);
    }
    return (version << 12) | rem;
  }

  function generateQrMatrix(text) {
    const bytes = utf8Bytes(text);
    const version = pickQrVersion(bytes.length);
    if (version < 1) {
      throw new Error('Payload QR melebihi kapasitas V1-V10');
    }
    const spec = QR_SPEC[version];
    const size = 17 + 4 * version;
    const base = Array.from({ length: size }, () => new Uint8Array(size));
    const isFunc = Array.from({ length: size }, () => new Uint8Array(size));

    const setFunc = (r, c, dark) => {
      if (r < 0 || c < 0 || r >= size || c >= size) return;
      base[r][c] = dark ? 1 : 0;
      isFunc[r][c] = 1;
    };

    const drawFinder = (r0, c0) => {
      for (let dr = -1; dr <= 7; dr++) {
        for (let dc = -1; dc <= 7; dc++) {
          const r = r0 + dr;
          const c = c0 + dc;
          if (r < 0 || c < 0 || r >= size || c >= size) continue;
          const inOuter = dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6;
          const onBorder = dr === 0 || dr === 6 || dc === 0 || dc === 6;
          const inInner = dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4;
          setFunc(r, c, inOuter && (onBorder || inInner));
        }
      }
    };

    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    // Alignment patterns
    const centers = spec.align;
    for (let i = 0; i < centers.length; i++) {
      for (let j = 0; j < centers.length; j++) {
        if ((i === 0 && j === 0) || (i === 0 && j === centers.length - 1) || (i === centers.length - 1 && j === 0)) {
          continue;
        }
        const cr = centers[i];
        const cc = centers[j];
        for (let dr = -2; dr <= 2; dr++) {
          for (let dc = -2; dc <= 2; dc++) {
            const dist = Math.max(Math.abs(dr), Math.abs(dc));
            setFunc(cr + dr, cc + dc, dist !== 1);
          }
        }
      }
    }

    // Timing patterns
    for (let i = 8; i < size - 8; i++) {
      if (!isFunc[6][i]) setFunc(6, i, i % 2 === 0);
      if (!isFunc[i][6]) setFunc(i, 6, i % 2 === 0);
    }

    // Dark module
    setFunc(4 * version + 9, 8, true);

    // Reserve format info
    for (let i = 0; i <= 8; i++) {
      if (!isFunc[8][i]) setFunc(8, i, false);
      if (!isFunc[i][8]) setFunc(i, 8, false);
    }
    for (let i = size - 8; i < size; i++) {
      setFunc(8, i, false);
      if (i < size - 7 || !isFunc[i][8]) setFunc(i, 8, false);
    }

    // Version info for V7+
    if (version >= 7) {
      const vBits = versionInfoBits(version);
      for (let i = 0; i < 18; i++) {
        const bit = ((vBits >>> i) & 1) === 1;
        const a = size - 11 + (i % 3);
        const b = Math.floor(i / 3);
        setFunc(a, b, bit);
        setFunc(b, a, bit);
      }
    }

    // Place data bits in zig-zag order
    const codewords = buildQrCodewords(bytes, version);
    const dataBits = [];
    for (const byte of codewords) {
      for (let b = 7; b >= 0; b--) dataBits.push((byte >>> b) & 1);
    }

    let bitIdx = 0;
    let upward = true;
    for (let right = size - 1; right >= 1; right -= 2) {
      if (right === 6) right = 5;
      for (let step = 0; step < size; step++) {
        const r = upward ? size - 1 - step : step;
        for (let lr = 0; lr < 2; lr++) {
          const c = right - lr;
          if (!isFunc[r][c]) {
            base[r][c] = bitIdx < dataBits.length ? dataBits[bitIdx++] : 0;
          }
        }
      }
      upward = !upward;
    }

    const applyMaskAndFormat = (mask) => {
      const m = base.map((row) => new Uint8Array(row));
      for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
          if (isFunc[r][c]) continue;
          let invert = false;
          switch (mask) {
            case 0: invert = (r + c) % 2 === 0; break;
            case 1: invert = r % 2 === 0; break;
            case 2: invert = c % 3 === 0; break;
            case 3: invert = (r + c) % 3 === 0; break;
            case 4: invert = (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0; break;
            case 5: invert = ((r * c) % 2) + ((r * c) % 3) === 0; break;
            case 6: invert = (((r * c) % 2) + ((r * c) % 3)) % 2 === 0; break;
            case 7: invert = (((r + c) % 2) + ((r * c) % 3)) % 2 === 0; break;
          }
          if (invert) m[r][c] ^= 1;
        }
      }

      const fBits = formatInfoBits(mask);
      // ISO/IEC 18004 Copy 1 (top-left): bit 14 (MSB) at (8,0) .. bit 0 (LSB) at (0,8)
      for (let i = 0; i <= 5; i++) m[8][i] = (fBits >>> (14 - i)) & 1;
      m[8][7] = (fBits >>> 8) & 1;
      m[8][8] = (fBits >>> 7) & 1;
      m[7][8] = (fBits >>> 6) & 1;
      for (let i = 0; i <= 5; i++) m[5 - i][8] = (fBits >>> (5 - i)) & 1;
      // Wait: for i=0..5, m[i][8] gets bit i (0 at (0,8), 5 at (5,8)) -> above loop maps (5,8)=5..(0,8)=0!
      // ISO/IEC 18004 Copy 2: bottom-left (size-1,8)=bit 14 .. (size-7,8)=bit 8, top-right (8,size-8)=bit 7 .. (8,size-1)=bit 0
      for (let i = 0; i < 7; i++) m[size - 1 - i][8] = (fBits >>> (14 - i)) & 1;
      for (let i = 0; i < 8; i++) m[8][size - 8 + i] = (fBits >>> (7 - i)) & 1;
      return m;
    };

    const penaltyScore = (m) => {
      let score = 0;
      for (let r = 0; r < size; r++) {
        let run = 1;
        for (let c = 1; c < size; c++) {
          if (m[r][c] === m[r][c - 1]) {
            run++;
            if (run === 5) score += 3;
            else if (run > 5) score += 1;
          } else run = 1;
        }
      }
      for (let c = 0; c < size; c++) {
        let run = 1;
        for (let r = 1; r < size; r++) {
          if (m[r][c] === m[r - 1][c]) {
            run++;
            if (run === 5) score += 3;
            else if (run > 5) score += 1;
          } else run = 1;
        }
      }
      for (let r = 0; r < size - 1; r++) {
        for (let c = 0; c < size - 1; c++) {
          const v = m[r][c];
          if (m[r][c + 1] === v && m[r + 1][c] === v && m[r + 1][c + 1] === v) score += 3;
        }
      }
      return score;
    };

    let bestMask = 0;
    let bestMatrix = null;
    let bestScore = Infinity;
    for (let mask = 0; mask < 8; mask++) {
      const candidate = applyMaskAndFormat(mask);
      const sc = penaltyScore(candidate);
      if (sc < bestScore) {
        bestScore = sc;
        bestMask = mask;
        bestMatrix = candidate;
      }
    }
    return { matrix: bestMatrix, size, version, mask: bestMask };
  }

  function renderQrSvg(text) {
    const { matrix, size } = generateQrMatrix(text);
    const quiet = 4;
    const dim = size + quiet * 2;
    let path = '';
    for (let r = 0; r < size; r++) {
      for (let c = 0; c < size; c++) {
        if (matrix[r][c]) {
          path += `M${c + quiet},${r + quiet}h1v1h-1z`;
        }
      }
    }
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${dim} ${dim}" shape-rendering="crispEdges" role="img" aria-label="QR Code QRIS Sandbox"><rect width="${dim}" height="${dim}" fill="#ffffff"/><path d="${path}" fill="#1a0d05"/></svg>`;
  }

  // Expose minimal debug hook if needed
  window.__kopiKitaQr = { generateQrMatrix, renderQrSvg };

  // =========================================================================
  // 2. HELPERS & STATE
  // =========================================================================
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

  const apiEndpoint = (relPath) => {
    if (typeof window.apiUrl === 'function') return window.apiUrl(relPath);
    return relPath;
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
      return '<span class="tx-badge tx-badge--qris">📱 QRIS</span>';
    }
    return '<span class="tx-badge tx-badge--cash">💵 Cash</span>';
  }

  // Fallback light-dismiss untuk browser tanpa HTMLDialogElement.prototype.closedBy
  function installDialogLightDismissFallback() {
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

  // =========================================================================
  // 3. WRAP UPDATE USER DISPLAY & PAYMENT METHOD (Aktifkan Checkout Barista)
  // =========================================================================
  function syncCheckoutButtonState() {
    const btn = document.getElementById('btnCheckout');
    if (!btn) return;
    const user = (typeof currentUser !== 'undefined' && currentUser) ? currentUser : (typeof currentPhpUser !== 'undefined' ? currentPhpUser : null);
    if (user && user.role && typeof normalizeRole === 'function') {
      const role = normalizeRole(user.role);
      if (['kasir', 'barista'].includes(role)) {
        btn.disabled = false;
        btn.title = '';
      }
    }
    const payEl = document.querySelector('input[name="paymentMethod"]:checked');
    const method = payEl ? payEl.value : 'cash';
    if (method === 'qris_sandbox') {
      btn.innerHTML = '📱 Bayar via QRIS Sandbox';
    } else {
      btn.innerHTML = '✅ Simpan Transaksi &amp; Potong Stok';
    }
  }

  const origUpdateUserDisplay = window.updateUserDisplay;
  if (typeof origUpdateUserDisplay === 'function') {
    window.updateUserDisplay = function () {
      origUpdateUserDisplay.apply(this, arguments);
      syncCheckoutButtonState();
    };
  }

  const origSetPaymentMethod = window.setPaymentMethod;
  if (typeof origSetPaymentMethod === 'function') {
    window.setPaymentMethod = function (method) {
      origSetPaymentMethod.call(this, method);
      syncCheckoutButtonState();
    };
  }

  // =========================================================================
  // 4. PERKAYA MODAL STRUK (Ref QRIS, Status Bayar, Tanggal/Kasir/Cabang Asli)
  // =========================================================================
  const origShowReceiptModal = window.showReceiptModal;
  window.openPosReceiptWithExtras = function (data) {
    if (typeof origShowReceiptModal === 'function') {
      origShowReceiptModal(data);
    }

    const outNameEl = document.getElementById('receiptOutletName');
    if (outNameEl && data.outlet_name) outNameEl.textContent = data.outlet_name;

    const dateEl = document.getElementById('receiptDate');
    if (dateEl && data.created_at) dateEl.textContent = fmtDate(data.created_at);

    const cashierEl = document.getElementById('receiptCashier');
    if (cashierEl && data.cashier_name) cashierEl.textContent = data.cashier_name;

    const qrisRow = document.getElementById('receiptQrisRefRow');
    const qrisRefEl = document.getElementById('receiptQrisRef');
    if (qrisRow && qrisRefEl) {
      if (data.qris_reference) {
        qrisRow.style.display = 'flex';
        qrisRefEl.textContent = data.qris_reference;
      } else {
        qrisRow.style.display = 'none';
      }
    }

    const statusEl = document.getElementById('receiptPaymentStatus');
    if (statusEl) {
      const ps = String(data.payment_status || 'paid').toUpperCase();
      if (ps === 'PAID') {
        statusEl.textContent = 'LUNAS (PAID)';
        statusEl.style.color = '#047857';
      } else if (ps === 'PENDING') {
        statusEl.textContent = 'MENUNGGU (PENDING)';
        statusEl.style.color = '#b45309';
      } else {
        statusEl.textContent = ps;
        statusEl.style.color = '#ba1a1a';
      }
    }

    // Jika cetak ulang dari riwayat transaksi, tampilkan bagian poin jika ada member
    const pointsSection = document.getElementById('receiptPointsSection');
    const pointsEarnedEl = document.getElementById('receiptPointsEarned');
    const newPointsEl = document.getElementById('receiptNewPointsBalance');
    if (pointsSection && pointsEarnedEl && newPointsEl && data.member_name) {
      pointsSection.style.display = 'block';
      pointsEarnedEl.textContent = `+${Number(data.points_earned || 0).toLocaleString('id-ID')} poin`;
      newPointsEl.textContent = data.new_points_balance !== null && data.new_points_balance !== undefined
        ? `${Number(data.new_points_balance).toLocaleString('id-ID')} poin`
        : '-';
    }
  };

  if (typeof origShowReceiptModal === 'function') {
    window.showReceiptModal = function (data) {
      window.openPosReceiptWithExtras(data);
    };
  }

  // =========================================================================
  // 5. QRIS SANDBOX GATEWAY FLOW (Create, QR Render, Countdown, Poll, Confirm, Cancel)
  // =========================================================================
  let activeQrisSession = null;
  let qrisCountdownTimer = null;
  let qrisPollTimer = null;
  let qrisRemainingSec = 300;
  let qrisFinalized = false;
  let qrisQrMode = 'emvco';

  function stopQrisTimers() {
    if (qrisCountdownTimer) {
      clearInterval(qrisCountdownTimer);
      qrisCountdownTimer = null;
    }
    if (qrisPollTimer) {
      clearInterval(qrisPollTimer);
      qrisPollTimer = null;
    }
  }

  function formatCountdown(sec) {
    const s = Math.max(0, sec);
    const m = String(Math.floor(s / 60)).padStart(2, '0');
    const r = String(s % 60).padStart(2, '0');
    return `${m}:${r}`;
  }

  function updateCountdownUi() {
    const txt = document.getElementById('qrisCountdown');
    const bar = document.getElementById('qrisCountdownBar');
    if (txt) txt.textContent = formatCountdown(qrisRemainingSec);
    if (bar) {
      const total = activeQrisSession ? (activeQrisSession.expires_in_seconds || 300) : 300;
      const pct = Math.max(0, Math.min(100, (qrisRemainingSec / total) * 100));
      bar.style.width = `${pct}%`;
    }
  }

  function renderActiveQrCode() {
    const container = document.getElementById('qrisQrContainer');
    const hint = document.getElementById('qrisModeHint');
    const btnEmvco = document.getElementById('btnQrModeEmvco');
    const btnLink = document.getElementById('btnQrModeLink');
    if (!container || !activeQrisSession) return;

    const payload = qrisQrMode === 'link'
      ? (activeQrisSession.pay_page_absolute_url || activeQrisSession.emvco_payload)
      : activeQrisSession.emvco_payload;

    if (btnEmvco) btnEmvco.classList.toggle('active', qrisQrMode === 'emvco');
    if (btnLink) btnLink.classList.toggle('active', qrisQrMode === 'link');
    if (hint) {
      hint.textContent = qrisQrMode === 'link'
        ? 'Scan dengan kamera HP untuk membuka halaman simulasi bayar'
        : 'QR dinamis standar EMVCo (Simulasi) — ter-render lokal & siap di-scan';
    }

    try {
      container.innerHTML = renderQrSvg(payload);
    } catch (err) {
      // Fallback API QR eksternal bila payload terlalu panjang / error encoder
      const fallbackUrl = `https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=${encodeURIComponent(payload)}`;
      container.innerHTML = `<img src="${esc(fallbackUrl)}" alt="QR Code QRIS Sandbox">`;
    }
  }

  function setQrisError(msg) {
    const el = document.getElementById('qrisErrorBanner');
    if (!el) return;
    if (!msg) {
      el.style.display = 'none';
      el.textContent = '';
    } else {
      el.style.display = 'block';
      el.textContent = `⚠️ ${msg}`;
    }
  }

  function setQrisEndedState(badgeClass, badgeText, errorMsg) {
    stopQrisTimers();
    const badge = document.getElementById('qrisStatusBadge');
    if (badge) {
      badge.className = `tx-badge ${badgeClass}`;
      badge.textContent = badgeText;
    }
    const pollingHint = document.getElementById('qrisPollingHint');
    if (pollingHint) pollingHint.style.display = 'none';
    const actBtns = document.getElementById('qrisActionButtons');
    if (actBtns) actBtns.style.display = 'none';
    const closedActs = document.getElementById('qrisClosedActions');
    if (closedActs) closedActs.style.display = 'block';
    if (errorMsg) setQrisError(errorMsg);
  }

  function finalizeQrisSuccess(receiptData) {
    if (qrisFinalized) return;
    qrisFinalized = true;
    stopQrisTimers();

    const badge = document.getElementById('qrisStatusBadge');
    if (badge) {
      badge.className = 'tx-badge tx-badge--paid';
      badge.textContent = '✅ Pembayaran Berhasil!';
    }
    const successBanner = document.getElementById('qrisSuccessBanner');
    if (successBanner) successBanner.style.display = 'block';
    setQrisError('');
    const pollingHint = document.getElementById('qrisPollingHint');
    if (pollingHint) pollingHint.style.display = 'none';
    const actBtns = document.getElementById('qrisActionButtons');
    if (actBtns) actBtns.style.display = 'none';

    // Reset keranjang & state kasir
    if (typeof cart !== 'undefined') cart = [];
    const cashInput = document.getElementById('cashGivenInput');
    if (cashInput) cashInput.value = '';
    if (typeof window.resetMember === 'function') window.resetMember();
    if (typeof window.renderCart === 'function') window.renderCart();
    if (typeof window.loadCriticalAlerts === 'function' && (document.getElementById('alertBadgeCount') || document.getElementById('alertsContainer'))) {
      window.loadCriticalAlerts();
    }

    setTimeout(() => {
      const dialog = document.getElementById('qrisGatewayDialog');
      if (dialog && dialog.open) dialog.close();
      activeQrisSession = null;
      window.openPosReceiptWithExtras(receiptData);
    }, 850);
  }

  function openQrisGatewayModal(session) {
    activeQrisSession = session;
    qrisFinalized = false;
    qrisQrMode = 'emvco';
    qrisRemainingSec = Number(session.expires_in_seconds || 300);

    const dialog = document.getElementById('qrisGatewayDialog');
    if (!dialog) return;

    document.getElementById('qrisOutletName').textContent = session.outlet_name || '-';
    document.getElementById('qrisMetaOutlet').textContent = session.outlet_name || '-';
    document.getElementById('qrisInvoiceNo').textContent = session.invoice_no || '-';
    document.getElementById('qrisRefCode').textContent = session.qris_reference || '-';
    document.getElementById('qrisCustomerName').textContent = session.customer_name || 'Pelanggan Walk-in';
    document.getElementById('qrisAmountDisplay').textContent = fmtRp(session.total_amount);
    document.getElementById('qrisPayloadText').textContent = session.emvco_payload || '-';

    const discNote = document.getElementById('qrisDiscountNote');
    if (discNote) {
      if (Number(session.discount_amount || 0) > 0) {
        discNote.style.display = 'block';
        discNote.textContent = `Termasuk diskon voucher ${session.voucher_code || ''}: -${fmtRp(session.discount_amount)}`;
      } else {
        discNote.style.display = 'none';
      }
    }

    const openTabLink = document.getElementById('btnQrisOpenTab');
    if (openTabLink) {
      openTabLink.href = session.pay_page_url || '#';
    }

    const badge = document.getElementById('qrisStatusBadge');
    if (badge) {
      badge.className = 'tx-badge tx-badge--pending';
      badge.textContent = '⏳ Menunggu Pembayaran...';
    }
    const successBanner = document.getElementById('qrisSuccessBanner');
    if (successBanner) successBanner.style.display = 'none';
    setQrisError('');

    document.getElementById('qrisPollingHint').style.display = 'flex';
    document.getElementById('qrisActionButtons').style.display = 'flex';
    document.getElementById('qrisClosedActions').style.display = 'none';

    const btnConfirm = document.getElementById('btnQrisConfirm');
    const btnCancel = document.getElementById('btnQrisCancel');
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.textContent = '✅ Simulasi Pelanggan Scan & Bayar Berhasil (Webhook Sandbox)';
    }
    if (btnCancel) {
      btnCancel.disabled = false;
    }

    renderActiveQrCode();
    updateCountdownUi();

    if (!dialog.open) dialog.showModal();

    stopQrisTimers();
    qrisCountdownTimer = setInterval(() => {
      qrisRemainingSec -= 1;
      updateCountdownUi();
      if (qrisRemainingSec <= 0) {
        setQrisEndedState('tx-badge--expired', '⌛ Kedaluwarsa', 'Batas waktu 5 menit telah habis. Silakan buat transaksi QRIS baru.');
      }
    }, 1000);

    qrisPollTimer = setInterval(async () => {
      if (!activeQrisSession || qrisFinalized) return;
      try {
        const res = await fetch(apiEndpoint(`api/qris_sandbox.php?action=status&ref=${encodeURIComponent(activeQrisSession.qris_reference)}`));
        if (!res.ok) return;
        const st = await res.json();
        if (typeof st.remaining_seconds === 'number') {
          qrisRemainingSec = st.remaining_seconds;
          updateCountdownUi();
        }
        if (st.payment_status === 'paid' && st.receipt) {
          finalizeQrisSuccess(st.receipt);
        } else if (st.payment_status === 'cancelled') {
          setQrisEndedState('tx-badge--cancelled', '❌ Dibatalkan', 'Pembayaran dibatalkan dari halaman gateway pelanggan. Stok tidak terpotong.');
        } else if (st.payment_status === 'expired') {
          setQrisEndedState('tx-badge--expired', '⌛ Kedaluwarsa', 'Sesi QRIS telah kedaluwarsa. Stok tidak terpotong.');
        }
      } catch (e) {
        // Polling retry silently
      }
    }, 2000);
  }

  async function startQrisSandboxCheckout() {
    if (typeof cart === 'undefined' || cart.length === 0) {
      KKNotify.toast('Keranjang belanja masih kosong!', 'warning');
      return;
    }

    const memberSearchEl = document.getElementById('memberSearchInput');
    const pendingMemberQuery = memberSearchEl ? memberSearchEl.value.trim() : '';
    if ((!selectedMember) && pendingMemberQuery !== '' && typeof window.lookupMember === 'function') {
      await window.lookupMember();
      if (!selectedMember) {
        KKNotify.toast(`Member "${pendingMemberQuery}" tidak ditemukan. Perbaiki nomor HP/kode member atau kosongkan kolom member.`, 'warning', { duration: 4800 });
        return;
      }
    }

    if (typeof window.getCartTotals === 'function') {
      const totals = window.getCartTotals();
      if (appliedVoucher && totals.voucherWarning) {
        KKNotify.toast(`Voucher ${appliedVoucher.voucher_code} belum bisa digunakan:\n${totals.voucherWarning}`, 'warning', { duration: 5000 });
        return;
      }
    }

    const customerNameEl = document.getElementById('custNameInput');
    const customerName = (customerNameEl && customerNameEl.value.trim()) ? customerNameEl.value.trim() : 'Pelanggan Walk-in';
    const payload = {
      customer_name: customerName,
      member_id: (typeof selectedMember !== 'undefined' && selectedMember) ? selectedMember.id : null,
      voucher_code: (typeof appliedVoucher !== 'undefined' && appliedVoucher) ? appliedVoucher.voucher_code : null,
      items: cart.map((i) => ({ product_id: i.product.id, quantity: i.quantity })),
    };

    const btn = document.getElementById('btnCheckout');
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '⏳ Membuat Tagihan QRIS...';
    }

    try {
      const res = await fetch(apiEndpoint('api/qris_sandbox.php?action=create'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!res.ok) {
        KKNotify.toast(`Gagal membuat sesi QRIS: ${data.error || 'Terjadi kesalahan.'}`, 'error');
        return;
      }
      openQrisGatewayModal(data);
    } catch (err) {
      KKNotify.toast(`Gagal menghubungi QRIS Gateway: ${err.message}`, 'error');
    } finally {
      syncCheckoutButtonState();
    }
  }

  async function confirmActiveQris() {
    if (!activeQrisSession || qrisFinalized) return;
    const btnConfirm = document.getElementById('btnQrisConfirm');
    const btnCancel = document.getElementById('btnQrisCancel');
    if (btnConfirm) {
      btnConfirm.disabled = true;
      btnConfirm.textContent = '⏳ Memverifikasi Pembayaran...';
    }
    if (btnCancel) btnCancel.disabled = true;
    setQrisError('');

    try {
      const res = await fetch(apiEndpoint('api/qris_sandbox.php?action=confirm'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ qris_reference: activeQrisSession.qris_reference }),
      });
      const data = await res.json();
      if (!res.ok) {
        setQrisError(data.error || 'Gagal mengonfirmasi pembayaran QRIS.');
        if (btnConfirm) {
          btnConfirm.disabled = false;
          btnConfirm.textContent = '✅ Simulasi Pelanggan Scan & Bayar Berhasil (Webhook Sandbox)';
        }
        if (btnCancel) btnCancel.disabled = false;
        return;
      }
      finalizeQrisSuccess(data);
    } catch (err) {
      setQrisError(`Gagal menghubungi server: ${err.message}`);
      if (btnConfirm) {
        btnConfirm.disabled = false;
        btnConfirm.textContent = '✅ Simulasi Pelanggan Scan & Bayar Berhasil (Webhook Sandbox)';
      }
      if (btnCancel) btnCancel.disabled = false;
    }
  }

  async function cancelActiveQris() {
    if (!activeQrisSession || qrisFinalized) return;
    const ok = await KKNotify.confirm('Batalkan pembayaran QRIS ini? Stok bahan baku tidak akan dipotong.', {
      title: 'Batalkan Pembayaran QRIS',
      confirmText: 'Ya, Batalkan',
      cancelText: 'Kembali',
      danger: true,
    });
    if (!ok) return;

    const btnConfirm = document.getElementById('btnQrisConfirm');
    const btnCancel = document.getElementById('btnQrisCancel');
    if (btnConfirm) btnConfirm.disabled = true;
    if (btnCancel) btnCancel.disabled = true;

    try {
      const res = await fetch(apiEndpoint('api/qris_sandbox.php?action=cancel'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ qris_reference: activeQrisSession.qris_reference }),
      });
      const data = await res.json();
      if (!res.ok) {
        setQrisError(data.error || 'Gagal membatalkan pembayaran QRIS.');
        if (btnConfirm) btnConfirm.disabled = false;
        if (btnCancel) btnCancel.disabled = false;
        return;
      }
      setQrisEndedState('tx-badge--cancelled', '❌ Dibatalkan', 'Pembayaran dibatalkan. Stok cabang tidak terpotong; keranjang tetap tersimpan.');
    } catch (err) {
      setQrisError(`Gagal menghubungi server: ${err.message}`);
      if (btnConfirm) btnConfirm.disabled = false;
      if (btnCancel) btnCancel.disabled = false;
    }
  }

  // Intercept processCheckout: cash -> original, qris_sandbox -> gateway
  const origProcessCheckout = window.processCheckout;
  window.processCheckout = async function () {
    const payEl = document.querySelector('input[name="paymentMethod"]:checked');
    const method = payEl ? payEl.value : 'cash';
    if (method === 'qris_sandbox') {
      await startQrisSandboxCheckout();
      return;
    }
    if (typeof origProcessCheckout === 'function') {
      await origProcessCheckout.apply(this, arguments);
      syncCheckoutButtonState();
    }
  };

  // =========================================================================
  // 6. UPGRADE SEARCH KATALOG MENU (Tombol Search + Empty State)
  // =========================================================================
  const origFilterMenu = window.filterMenu;
  window.filterMenu = function () {
    if (typeof origFilterMenu === 'function') {
      origFilterMenu.apply(this, arguments);
    }
    const searchEl = document.getElementById('searchMenuInput');
    const clearBtn = document.getElementById('btnClearMenuSearch');
    const metaEl = document.getElementById('menuSearchMeta');
    const grid = document.getElementById('menuGrid');
    const query = searchEl ? searchEl.value.trim() : '';

    if (clearBtn) clearBtn.style.display = query ? 'inline-block' : 'none';

    if (grid && grid.children.length === 0) {
      const catEl = document.getElementById('categoryFilter');
      const cat = catEl ? catEl.value : 'all';
      grid.innerHTML = `
        <div class="menu-empty-state">
          <div style="font-size:32px; margin-bottom:6px;">🔍</div>
          <strong>Menu tidak ditemukan</strong>
          <p style="font-size:12px; margin-top:4px;">Tidak ada produk yang cocok dengan pencarian "${esc(query)}"${cat !== 'all' ? ` pada kategori "${esc(cat)}"` : ''}.</p>
        </div>`;
    }

    if (metaEl && grid) {
      const catEl = document.getElementById('categoryFilter');
      const cat = catEl ? catEl.value : 'all';
      if (query || cat !== 'all') {
        const count = grid.querySelector('.menu-empty-state') ? 0 : grid.children.length;
        metaEl.style.display = 'flex';
        metaEl.innerHTML = `Menampilkan <strong>${count}</strong> menu${query ? ` untuk kata kunci "<strong>${esc(query)}</strong>"` : ''}${cat !== 'all' ? ` • Kategori: <strong>${esc(cat)}</strong>` : ''}`;
      } else {
        metaEl.style.display = 'none';
      }
    }
  };

  // =========================================================================
  // 7. MODAL CARI INVOICE & RIWAYAT CABANG DI HALAMAN POS
  // =========================================================================
  let posHistoryShowAll = false;

  async function loadPosHistory() {
    const tbody = document.getElementById('posHistoryTableBody');
    const metaEl = document.getElementById('posHistoryMeta');
    const q = (document.getElementById('posHistorySearchInput')?.value || '').trim();
    const method = document.getElementById('posHistoryMethodFilter')?.value || 'all';

    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:22px; color:var(--color-text-muted);">Mencari transaksi cabang...</td></tr>';

    const params = new URLSearchParams();
    params.set('action', 'list');
    if (q) params.set('q', q);
    if (method && method !== 'all') params.set('payment_method', method);
    if (posHistoryShowAll) {
      params.set('show_all', '1');
    } else {
      params.set('limit', '15');
    }

    try {
      const res = await fetch(apiEndpoint(`api/transactions.php?${params.toString()}`));
      const data = await res.json();
      if (!res.ok) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:22px; color:var(--color-danger);">⚠️ ${esc(data.error || 'Gagal memuat riwayat.')}</td></tr>`;
        return;
      }

      const list = Array.isArray(data.transactions) ? data.transactions : [];
      if (metaEl) {
        const totalItems = data.pagination?.total_items ?? list.length;
        metaEl.innerHTML = `Ditemukan <strong>${totalItems}</strong> transaksi${q ? ` untuk "<strong>${esc(q)}</strong>"` : ''} (menampilkan ${list.length} baris).`;
      }

      if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:26px; color:var(--color-text-muted);">Tidak ada transaksi yang cocok${q ? ` dengan "${esc(q)}"` : ''}.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map((tx) => `
        <tr>
          <th>
            <code>${esc(tx.invoice_no)}</code>
            ${tx.qris_reference ? `<div style="font-size:10px; color:var(--color-info); font-weight:600;">${esc(tx.qris_reference)}</div>` : ''}
          </th>
          <td data-label="Waktu" style="white-space:nowrap;">${esc(fmtDate(tx.created_at))}</td>
          <td data-label="Pelanggan">
            <strong>${esc(tx.customer_name)}</strong>
            ${tx.member_name ? `<div style="font-size:10px; color:var(--color-primary);">⭐ ${esc(tx.member_name)}</div>` : ''}
          </td>
          <td data-label="Metode">${methodBadgeHtml(tx.payment_method)}</td>
          <td data-label="Status">${statusBadgeHtml(tx.payment_status)}</td>
          <td data-label="Total" style="font-weight:800; color:var(--color-primary); white-space:nowrap;">${esc(fmtRp(tx.total_amount))}</td>
          <td data-label="Aksi">
            <button type="button" class="filter-pill btn-reprint-pos" data-tx-id="${Number(tx.id)}" style="padding:4px 10px; font-size:11px;">
              🧾 Cetak Ulang
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.btn-reprint-pos').forEach((btn) => {
        btn.addEventListener('click', () => reprintTransactionById(btn.dataset.txId));
      });
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:22px; color:var(--color-danger);">Gagal menghubungi server: ${esc(err.message)}</td></tr>`;
    }
  }

  async function reprintTransactionById(txId) {
    if (!txId) return;
    try {
      const res = await fetch(apiEndpoint(`api/transactions.php?action=detail&id=${encodeURIComponent(txId)}`));
      const data = await res.json();
      if (!res.ok) {
        KKNotify.toast(data.error || 'Gagal memuat detail transaksi.', 'error');
        return;
      }
      const posHistDialog = document.getElementById('posHistoryDialog');
      if (posHistDialog && posHistDialog.open) posHistDialog.close();
      window.openPosReceiptWithExtras(data);
    } catch (err) {
      KKNotify.toast(`Gagal memuat struk: ${err.message}`, 'error');
    }
  }

  // =========================================================================
  // 8. INIT LISTENERS
  // =========================================================================
  document.addEventListener('DOMContentLoaded', () => {
    installDialogLightDismissFallback();
    syncCheckoutButtonState();

    // Prevent Escape from accidentally dismissing active QRIS gateway dialog while pending
    const qrisDialog = document.getElementById('qrisGatewayDialog');
    if (qrisDialog) {
      qrisDialog.addEventListener('cancel', (e) => {
        if (activeQrisSession && !qrisFinalized) {
          e.preventDefault();
        }
      });
      qrisDialog.addEventListener('close', () => {
        stopQrisTimers();
      });
    }

    document.getElementById('btnQrModeEmvco')?.addEventListener('click', () => {
      qrisQrMode = 'emvco';
      renderActiveQrCode();
    });
    document.getElementById('btnQrModeLink')?.addEventListener('click', () => {
      qrisQrMode = 'link';
      renderActiveQrCode();
    });
    document.getElementById('btnCopyQrisPayload')?.addEventListener('click', async () => {
      const txt = activeQrisSession?.emvco_payload || '';
      if (!txt) return;
      try {
        await navigator.clipboard.writeText(txt);
        KKNotify.toast('Payload QRIS EMVCo berhasil disalin.', 'success');
      } catch (e) {
        await KKNotify.prompt('Salin payload QRIS EMVCo berikut secara manual:', txt, {
          title: 'Salin Payload QRIS',
          confirmText: 'Tutup',
          cancelText: 'Batal',
          readOnly: true,
        });
      }
    });
    document.getElementById('btnQrisConfirm')?.addEventListener('click', confirmActiveQris);
    document.getElementById('btnQrisCancel')?.addEventListener('click', cancelActiveQris);
    document.getElementById('btnQrisCloseDone')?.addEventListener('click', () => {
      activeQrisSession = null;
      qrisDialog?.close();
    });

    // Menu search form
    document.getElementById('menuSearchForm')?.addEventListener('submit', (e) => {
      e.preventDefault();
      window.filterMenu();
    });
    document.getElementById('searchMenuInput')?.addEventListener('input', () => {
      window.filterMenu();
    });
    document.getElementById('btnClearMenuSearch')?.addEventListener('click', () => {
      const inp = document.getElementById('searchMenuInput');
      if (inp) {
        inp.value = '';
        inp.focus();
      }
      window.filterMenu();
    });

    // POS embedded invoice history dialog
    const posHistDialog = document.getElementById('posHistoryDialog');
    document.getElementById('btnOpenPosHistory')?.addEventListener('click', () => {
      if (posHistDialog && !posHistDialog.open) {
        posHistDialog.showModal();
        loadPosHistory();
      }
    });
    document.getElementById('btnClosePosHistory')?.addEventListener('click', () => posHistDialog?.close());
    document.getElementById('posHistorySearchForm')?.addEventListener('submit', (e) => {
      e.preventDefault();
      loadPosHistory();
    });
    document.getElementById('posHistoryMethodFilter')?.addEventListener('change', loadPosHistory);
    document.getElementById('btnPosHistoryReset')?.addEventListener('click', () => {
      const inp = document.getElementById('posHistorySearchInput');
      const meth = document.getElementById('posHistoryMethodFilter');
      if (inp) inp.value = '';
      if (meth) meth.value = 'all';
      posHistoryShowAll = false;
      const allBtn = document.getElementById('btnPosHistoryShowAll');
      if (allBtn) allBtn.classList.remove('active');
      loadPosHistory();
    });
    document.getElementById('btnPosHistoryShowAll')?.addEventListener('click', (e) => {
      posHistoryShowAll = !posHistoryShowAll;
      e.currentTarget.classList.toggle('active', posHistoryShowAll);
      loadPosHistory();
    });
  });
})();
