// public/js/member-data.js
// Lapisan data Portal Member KopiKita: terhubung langsung ke REST API PHP + MariaDB (../api/member.php).

/* Nomor HP: hanya angka, awalan 62/+62 diubah jadi 0 */
function normalizePhone(raw) {
  var digits = String(raw == null ? "" : raw).replace(/\D/g, "");
  return digits.replace(/^62/, "0");
}

var API_BASE = "../api/member.php";

async function apiRequest(action, options) {
  options = options || {};
  var url = API_BASE + "?action=" + encodeURIComponent(action);
  if (options.query) {
    var qs = new URLSearchParams();
    Object.keys(options.query).forEach(function (k) {
      var v = options.query[k];
      if (v !== undefined && v !== null && v !== "") {
        qs.set(k, String(v));
      }
    });
    var qStr = qs.toString();
    if (qStr) url += "&" + qStr;
  }

  var fetchOpts = {
    method: options.method || "GET",
    credentials: "same-origin",
    headers: { "Accept": "application/json" }
  };

  if (options.body !== undefined) {
    fetchOpts.headers["Content-Type"] = "application/json";
    fetchOpts.body = JSON.stringify(options.body);
  }

  var res = await fetch(url, fetchOpts);
  var data = null;
  try {
    data = await res.json();
  } catch (e) {
    data = { success: false, error: "Respons server tidak valid." };
  }
  return { ok: res.ok, status: res.status, data: data };
}

window.MemberAPI = {
  _norm: function (phone) {
    return normalizePhone(phone);
  },

  getMember: async function () {
    return await this.getSession();
  },

  getOutlets: async function () {
    var res = await fetch("../api/outlets.php", {
      method: "GET",
      credentials: "same-origin",
      headers: { "Accept": "application/json" }
    });
    if (!res.ok) return [];
    var rows = await res.json();
    if (!Array.isArray(rows)) return [];
    return rows.map(function (o) {
      return { id: String(o.id), name: o.name };
    });
  },

  getVouchers: async function () {
    var r = await apiRequest("vouchers");
    if (!r.ok || !r.data || !Array.isArray(r.data.catalog)) return [];
    return r.data.catalog;
  },

  register: async function (data) {
    var r = await apiRequest("register", {
      method: "POST",
      body: {
        name: data && data.name ? data.name : "",
        phone: data && data.phone ? normalizePhone(data.phone) : "",
        pin: data && data.pin ? String(data.pin) : ""
      }
    });
    return r.data || { success: false, error: "Registrasi gagal." };
  },

  login: async function (rawPhone, pin) {
    var r = await apiRequest("login", {
      method: "POST",
      body: {
        phone: normalizePhone(rawPhone),
        pin: String(pin == null ? "" : pin)
      }
    });
    return r.data || { success: false, error: "Gagal masuk." };
  },

  getSession: async function () {
    var r = await apiRequest("session");
    if (!r.ok || !r.data || !r.data.authenticated) return null;
    return r.data.member || null;
  },

  logout: async function () {
    var r = await apiRequest("logout", { method: "POST" });
    return r.data || { success: true };
  },

  getDashboard: async function () {
    var r = await apiRequest("dashboard");
    return r.data || { success: false, error: "Gagal memuat dashboard." };
  },

  getLedger: async function (opts) {
    opts = opts || {};
    var r = await apiRequest("ledger", {
      query: {
        outlet_id: opts.outletId || "",
        type: opts.type && opts.type !== "Semua" ? opts.type : "",
        direction: opts.direction || "",
        page: opts.page || 1,
        pageSize: opts.pageSize || 10
      }
    });
    if (!r.ok || !r.data) {
      return {
        total: 0,
        page: opts.page || 1,
        pageSize: opts.pageSize || 10,
        summary: { totalIn: 0, totalOut: 0 },
        data: []
      };
    }
    return r.data;
  },

  getMyVouchers: async function () {
    var r = await apiRequest("vouchers");
    if (!r.ok || !r.data || !Array.isArray(r.data.mine)) return [];
    return r.data.mine;
  },

  claimVoucher: async function (catalogId) {
    var r = await apiRequest("claim_voucher", {
      method: "POST",
      body: { catalog_id: catalogId }
    });
    return r.data || { success: false, error: "Penukaran gagal." };
  },

  updateName: async function (rawName) {
    var r = await apiRequest("update_profile", {
      method: "POST",
      body: { name: rawName }
    });
    return r.data || { success: false, error: "Nama gagal disimpan." };
  },

  changePin: async function (oldPin, newPin) {
    var r = await apiRequest("change_pin", {
      method: "POST",
      body: { old_pin: String(oldPin), new_pin: String(newPin) }
    });
    return r.data || { success: false, error: "PIN gagal diganti." };
  },

  lookup: async function (q) {
    var r = await apiRequest("lookup", { query: { q: q } });
    return r.data || { success: false, found: false };
  }
};

window.MemberAPI._exported = Object.keys(window.MemberAPI);
