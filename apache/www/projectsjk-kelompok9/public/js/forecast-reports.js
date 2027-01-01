(function () {
  "use strict";

  var config = window.KK_FORECAST || { serverToday: "", role: "" };
  var outletSelect = document.getElementById("frOutlet");
  var lookbackSelect = document.getElementById("frLookback");
  var targetSelect = document.getElementById("frTarget");
  var safetyInput = document.getElementById("frSafety");
  var startInput = document.getElementById("frStart");
  var endInput = document.getElementById("frEnd");
  var forecastForm = document.getElementById("forecastForm");
  var statusNode = document.getElementById("forecastStatus");
  var forecastError = document.getElementById("forecastError");
  var exportError = document.getElementById("exportError");
  var activeRange = "today";

  function text(id, value) {
    var node = document.getElementById(id);
    if (node) {
      node.textContent = value;
    }
  }

  function rp(amount) {
    var rounded = Math.round(Number(amount) || 0);
    var sign = rounded < 0 ? "-" : "";
    var digits = String(Math.abs(rounded)).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    return "Rp " + sign + digits;
  }

  function qty(amount) {
    var value = Number(amount) || 0;
    return new Intl.NumberFormat("id-ID", { maximumFractionDigits: 2 }).format(value);
  }

  function showError(node, message) {
    if (!node) {
      return;
    }
    var cleaned = String(message || "").trim();
    if (!cleaned) {
      hideError(node);
      return;
    }
    node.textContent = cleaned;
    node.hidden = false;
  }

  function hideError(node) {
    if (!node) {
      return;
    }
    node.hidden = true;
    node.textContent = "";
  }

  function outletValue() {
    return outletSelect ? outletSelect.value : "all";
  }

  function shiftIso(iso, days) {
    var parts = String(iso).split("-").map(Number);
    var date = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    date.setUTCDate(date.getUTCDate() + days);
    var month = String(date.getUTCMonth() + 1).padStart(2, "0");
    var day = String(date.getUTCDate()).padStart(2, "0");
    return date.getUTCFullYear() + "-" + month + "-" + day;
  }

  function applyRange(kind) {
    var today = config.serverToday;
    activeRange = kind;
    if (kind === "7d") {
      startInput.value = shiftIso(today, -6);
      endInput.value = today;
    } else if (kind === "month") {
      startInput.value = today.slice(0, 8) + "01";
      endInput.value = today;
    } else if (kind === "today") {
      startInput.value = today;
      endInput.value = today;
    }
    document.querySelectorAll("[data-range]").forEach(function (button) {
      button.classList.toggle("is-active", button.getAttribute("data-range") === kind);
    });
  }

  function setTab(name) {
    var forecast = name === "forecast";
    document.getElementById("panelForecast").hidden = !forecast;
    document.getElementById("panelExport").hidden = forecast;
    document.getElementById("tabBtnForecast").classList.toggle("is-active", forecast);
    document.getElementById("tabBtnExport").classList.toggle("is-active", !forecast);
    document.getElementById("tabBtnForecast").setAttribute("aria-selected", forecast ? "true" : "false");
    document.getElementById("tabBtnExport").setAttribute("aria-selected", forecast ? "false" : "true");
    if (history.replaceState) {
      history.replaceState(null, "", forecast ? "#prediksi" : "#ekspor");
    }
  }

  function paramsFor(type, format) {
    var params = new URLSearchParams();
    params.set("type", type);
    params.set("format", format);
    params.set("outlet_id", outletValue());
    params.set("start_date", startInput.value);
    params.set("end_date", endInput.value);
    if (type === "forecast") {
      params.set("lookback_days", lookbackSelect.value);
      params.set("target_days", targetSelect.value);
      params.set("safety_pct", safetyInput.value === "" ? "20" : safetyInput.value);
    }
    return params;
  }

  function openExport(type, format) {
    hideError(exportError);
    if (!startInput.value || !endInput.value) {
      showError(exportError, "Isi tanggal mulai dan tanggal akhir.");
      setTab("export");
      return;
    }
    if (startInput.value > endInput.value) {
      showError(exportError, "Tanggal mulai tidak boleh lebih besar dari tanggal akhir.");
      setTab("export");
      return;
    }
    if (type === "forecast") {
      var safety = Number(safetyInput.value);
      if (safetyInput.value === "" || Number.isNaN(safety) || safety < 0 || safety > 100) {
        showError(exportError, "Safety stock harus di antara 0 dan 100.");
        setTab("forecast");
        return;
      }
    }
    var link = document.createElement("a");
    link.href = "api/export.php?" + paramsFor(type, format).toString();
    link.target = "_blank";
    link.rel = "noopener";
    document.body.appendChild(link);
    link.click();
    link.remove();
  }

  function emptyChart(host, message) {
    host.replaceChildren();
    var note = document.createElement("p");
    note.className = "fr-empty";
    note.textContent = message;
    host.appendChild(note);
  }

  function usageChart(items) {
    var host = document.getElementById("usageChart");
    var ranked = items
      .filter(function (item) { return Number(item.avg_daily_usage) > 0; })
      .sort(function (a, b) { return Number(b.avg_daily_usage) - Number(a.avg_daily_usage); })
      .slice(0, 8);
    if (!ranked.length) {
      emptyChart(host, "Belum ada pemakaian bahan pada histori ini.");
      return;
    }
    var ns = "http://www.w3.org/2000/svg";
    var width = 640;
    var rowHeight = 32;
    var height = ranked.length * rowHeight + 8;
    var max = Math.max.apply(null, ranked.map(function (item) { return Number(item.avg_daily_usage); }));
    var svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 " + width + " " + height);
    svg.setAttribute("role", "img");
    svg.setAttribute("aria-label", "Grafik batang pemakaian rata-rata harian bahan teratas");
    ranked.forEach(function (item, index) {
      var y = index * rowHeight + 6;
      var label = document.createElementNS(ns, "text");
      label.setAttribute("x", "0");
      label.setAttribute("y", String(y + 14));
      label.setAttribute("class", "fr-chart-label");
      label.textContent = item.name + " · " + item.outlet_name;
      var barWidth = Math.max(4, (Number(item.avg_daily_usage) / max) * 280);
      var rect = document.createElementNS(ns, "rect");
      rect.setAttribute("x", "250");
      rect.setAttribute("y", String(y));
      rect.setAttribute("width", String(barWidth));
      rect.setAttribute("height", "18");
      rect.setAttribute("rx", "4");
      rect.setAttribute("fill", item.priority === "kritis" ? "#ba1a1a" : (item.priority === "segera" ? "#b45309" : "#7d562d"));
      var value = document.createElementNS(ns, "text");
      value.setAttribute("x", String(256 + barWidth));
      value.setAttribute("y", String(y + 14));
      value.setAttribute("class", "fr-chart-value");
      value.textContent = qty(item.avg_daily_usage) + " " + item.unit;
      svg.appendChild(label);
      svg.appendChild(rect);
      svg.appendChild(value);
    });
    host.replaceChildren(svg);
  }

  function trendChart(payload) {
    var host = document.getElementById("trendChart");
    var top = payload.top_ingredients || [];
    var first = top[0];
    if (!first || !first.daily || !first.daily.length) {
      text("trendTitle", "Tren harian bahan teratas");
      emptyChart(host, "Belum ada tren pemakaian pada histori ini.");
      return;
    }
    text("trendTitle", "Tren harian · " + first.name);
    var ns = "http://www.w3.org/2000/svg";
    var width = 640;
    var height = 220;
    var daily = first.daily;
    var max = Math.max.apply(null, daily.map(function (day) { return Number(day.used); }).concat([1]));
    var slot = width / daily.length;
    var svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 " + width + " " + height);
    svg.setAttribute("role", "img");
    svg.setAttribute("aria-label", "Grafik batang pemakaian harian " + first.name + ", total " + qty(first.total_used) + " " + first.unit);
    daily.forEach(function (day, index) {
      var barHeight = Math.max(2, (Number(day.used) / max) * 150);
      var x = index * slot + 8;
      var y = 170 - barHeight;
      var rect = document.createElementNS(ns, "rect");
      rect.setAttribute("x", String(x));
      rect.setAttribute("y", String(y));
      rect.setAttribute("width", String(Math.max(6, slot - 12)));
      rect.setAttribute("height", String(barHeight));
      rect.setAttribute("rx", "3");
      rect.setAttribute("fill", Number(day.used) > 0 ? "#c58940" : "#e5e2dc");
      var title = document.createElementNS(ns, "title");
      title.textContent = day.date + ": " + qty(day.used) + " " + first.unit;
      rect.appendChild(title);
      svg.appendChild(rect);
      if (daily.length <= 16 || index % 2 === 0) {
        var label = document.createElementNS(ns, "text");
        label.setAttribute("x", String(x));
        label.setAttribute("y", "198");
        label.setAttribute("class", "fr-chart-tick");
        label.textContent = day.date.slice(8);
        svg.appendChild(label);
      }
    });
    host.replaceChildren(svg);
  }

  function priorityBadge(priority) {
    var badge = document.createElement("span");
    var key = priority === "kritis" || priority === "segera" || priority === "aman" ? priority : "aman";
    badge.className = "fr-badge fr-badge--" + key;
    badge.textContent = key.charAt(0).toUpperCase() + key.slice(1);
    return badge;
  }

  function cell(textValue, numeric) {
    var td = document.createElement("td");
    if (numeric) {
      td.className = "fr-num";
    }
    td.textContent = textValue;
    return td;
  }

  function renderPlan(payload) {
    var summary = payload.summary || {};
    var meta = payload.meta || {};
    text("kpiTotal", String(summary.total_ingredients || 0));
    text("kpiCritical", String(summary.critical_restock || 0));
    text("kpiCost", rp(summary.estimated_cost || 0));
    var fastest = summary.fastest_deplete;
    if (fastest) {
      text("kpiFast", fastest.supply_label || "–");
      text("kpiFastSub", fastest.name + " · " + fastest.outlet_name);
    } else {
      text("kpiFast", "Aman");
      text("kpiFastSub", "Tidak ada pemakaian pada histori ini");
    }
    text(
      "frWindowLabel",
      "Histori " + (meta.lookback_days || "") + " hari (" + (meta.window_start || "") + " s.d. " + (meta.window_end || "") + "), target " + (meta.target_days || "") + " hari, safety " + (meta.safety_pct || 0) + "%."
    );

    var body = document.getElementById("forecastTable");
    var items = payload.items || [];
    body.replaceChildren();
    if (!items.length) {
      var emptyRow = document.createElement("tr");
      var emptyCell = document.createElement("td");
      emptyCell.colSpan = 10;
      emptyCell.textContent = "Tidak ada bahan pada cakupan ini.";
      emptyRow.appendChild(emptyCell);
      body.appendChild(emptyRow);
    } else {
      items.forEach(function (item) {
        var row = document.createElement("tr");
        row.appendChild(cell(item.outlet_name, false));
        row.appendChild(cell(item.sku, false));
        var nameCell = cell(item.name, false);
        nameCell.title = item.priority_reason || "";
        row.appendChild(nameCell);
        row.appendChild(cell(qty(item.current_stock) + " " + item.unit, true));
        row.appendChild(cell(qty(item.total_used) + " " + item.unit, true));
        row.appendChild(cell(qty(item.avg_daily_usage), true));
        row.appendChild(cell(item.supply_label || "", true));
        row.appendChild(cell(qty(item.recommended_restock) + " " + item.unit, true));
        row.appendChild(cell(rp(item.estimated_cost), true));
        var badgeCell = document.createElement("td");
        badgeCell.appendChild(priorityBadge(item.priority));
        row.appendChild(badgeCell);
        body.appendChild(row);
      });
    }
    usageChart(items);
  }

  function loadForecast() {
    hideError(forecastError);
    statusNode.textContent = "Menghitung rencana restok…";
    var planParams = new URLSearchParams();
    planParams.set("action", "restock_plan");
    planParams.set("outlet_id", outletValue());
    planParams.set("lookback_days", lookbackSelect.value);
    planParams.set("target_days", targetSelect.value);
    planParams.set("safety_pct", safetyInput.value === "" ? "20" : safetyInput.value);
    var trendParams = new URLSearchParams(planParams);
    trendParams.set("action", "trend_summary");

    Promise.all([
      fetch("api/forecast.php?" + planParams.toString(), { headers: { Accept: "application/json" } }),
      fetch("api/forecast.php?" + trendParams.toString(), { headers: { Accept: "application/json" } })
    ]).then(function (responses) {
      return Promise.all(responses.map(function (response) {
        return response.json().then(function (data) {
          if (!response.ok) {
            throw new Error(data.error || "Permintaan prediksi gagal.");
          }
          return data;
        });
      }));
    }).then(function (payloads) {
      renderPlan(payloads[0]);
      trendChart(payloads[1]);
      statusNode.textContent = "Rencana restok siap.";
    }).catch(function (error) {
      statusNode.textContent = "Prediksi belum dapat ditampilkan.";
      showError(forecastError, error.message || "Gagal menghitung prediksi.");
    });
  }

  document.querySelectorAll(".fr-tab").forEach(function (button) {
    button.addEventListener("click", function () {
      setTab(button.getAttribute("data-tab"));
    });
  });

  document.querySelectorAll("[data-range]").forEach(function (button) {
    button.addEventListener("click", function () {
      applyRange(button.getAttribute("data-range"));
    });
  });

  if (startInput) {
    startInput.addEventListener("change", function () { applyRange("custom"); });
    endInput.addEventListener("change", function () { applyRange("custom"); });
  }

  if (forecastForm) {
    forecastForm.addEventListener("submit", function (event) {
      event.preventDefault();
      loadForecast();
    });
  }

  if (outletSelect && !outletSelect.disabled) {
    outletSelect.addEventListener("change", loadForecast);
  }

  document.querySelectorAll("[data-export-type]").forEach(function (button) {
    button.addEventListener("click", function () {
      openExport(button.getAttribute("data-export-type"), button.getAttribute("data-export-format"));
    });
  });

  applyRange("today");
  if (window.location.hash === "#ekspor" || window.location.hash === "#f11") {
    setTab("export");
  } else {
    setTab("forecast");
  }
  loadForecast();
})();
