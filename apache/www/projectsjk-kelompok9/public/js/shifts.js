(function () {
  'use strict';

  var config = window.shiftPageConfig || {};
  var apiUrl = 'api/shifts.php';
  var monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  var dayNames = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
  var roleNames = {
    owner: 'Owner',
    manager: 'Manager',
    accountant: 'Akuntan',
    cashier: 'Kasir',
    barista: 'Barista',
    warehouse: 'Gudang'
  };
  var typeNames = { pagi: 'Pagi', siang: 'Siang', malam: 'Malam', full: 'Full' };
  var statusNames = {
    scheduled: 'Terjadwal',
    checked_in: 'Sedang Shift',
    completed: 'Selesai',
    absent: 'Absen'
  };
  var currentWeek = mondayOf(new Date());
  var selectedWeek = new Date(currentWeek.getTime());
  var rosterData = { shifts: [], summary: [] };
  var staffCache = {};
  var outletFilter = document.getElementById('outletFilter');
  var mineOnlyToggle = document.getElementById('mineOnlyToggle');
  var alertBox = document.getElementById('shiftAlert');
  var calendar = document.getElementById('shiftCalendar');
  var loading = document.getElementById('shiftLoading');
  var modal = document.getElementById('shiftModal');
  var form = document.getElementById('shiftForm');

  function pad(value) {
    return String(value).padStart(2, '0');
  }

  function toIsoDate(date) {
    return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
  }

  function fromIsoDate(value) {
    var parts = String(value).split('-');
    return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
  }

  function mondayOf(date) {
    var monday = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    monday.setDate(monday.getDate() - ((monday.getDay() + 6) % 7));
    return monday;
  }

  function addDays(date, amount) {
    var result = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    result.setDate(result.getDate() + amount);
    return result;
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
      return {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
      }[character];
    });
  }

  function showAlert(message, kind) {
    alertBox.textContent = message;
    alertBox.className = 'native-alert shift-alert ' + (kind === 'success' ? 'native-alert--success' : 'native-alert--error');
    alertBox.hidden = false;
  }

  function clearAlert() {
    alertBox.hidden = true;
    alertBox.textContent = '';
  }

  function clearFormError() {
    var error = document.getElementById('shiftFormError');
    if (!error) return;
    error.hidden = true;
    error.textContent = '';
  }

  function apiRequest(url, options) {
    return fetch(url, options || {}).then(function (response) {
      return response.json().catch(function () {
        throw new Error('Server mengirim respons yang tidak dapat dibaca.');
      }).then(function (data) {
        if (!response.ok) {
          throw new Error(data.error || 'Permintaan gagal.');
        }
        return data;
      });
    });
  }

  function weekLabel(start) {
    var end = addDays(start, 6);
    return start.getDate() + ' ' + monthNames[start.getMonth()] + ' – ' +
      end.getDate() + ' ' + monthNames[end.getMonth()] + ' ' + end.getFullYear();
  }

  function selectedOutletId() {
    if (outletFilter) return outletFilter.value;
    return config.outletId == null ? '' : String(config.outletId);
  }

  function updateWeekLabel() {
    document.getElementById('weekLabel').textContent = weekLabel(selectedWeek);
  }

  function loadRoster() {
    clearAlert();
    updateWeekLabel();
    loading.hidden = false;
    loading.textContent = 'Memuat roster…';
    calendar.innerHTML = '';

    var params = new URLSearchParams({
      action: 'roster',
      week_start: toIsoDate(selectedWeek)
    });
    var outletId = selectedOutletId();
    if (outletId) params.set('outlet_id', outletId);
    if (mineOnlyToggle.checked) params.set('mine_only', '1');

    apiRequest(apiUrl + '?' + params.toString())
      .then(function (data) {
        rosterData = {
          shifts: Array.isArray(data.shifts) ? data.shifts : [],
          summary: Array.isArray(data.summary) ? data.summary : []
        };
        renderCalendar();
        renderSummary();
        renderStatistics();
        renderAttendanceActions();
        loading.hidden = true;
      })
      .catch(function (error) {
        calendar.innerHTML = '';
        loading.hidden = false;
        loading.textContent = 'Roster gagal dimuat.';
        document.getElementById('staffSummaryBody').innerHTML =
          '<tr><td colspan="8" class="shift-table-empty">Ringkasan tidak tersedia.</td></tr>';
        showAlert(error.message, 'error');
      });
  }

  function shiftCard(shift, date) {
    var type = typeNames[shift.shift_type] ? shift.shift_type : 'full';
    var status = statusNames[shift.status] ? shift.status : 'scheduled';
    var sameDate = shift.shift_date === toIsoDate(new Date());
    var isMine = Number(shift.user_id) === Number(config.userId);
    var actions = '';

    if (config.canManage && shift.status === 'scheduled') {
      actions += '<button class="shift-card__action" type="button" data-shift-action="edit" data-shift-id="' +
        escapeHtml(shift.id) + '" aria-label="Edit shift">Edit</button>' +
        '<button class="shift-card__action shift-card__action--delete" type="button" data-shift-action="delete" data-shift-id="' +
        escapeHtml(shift.id) + '" aria-label="Hapus shift">Hapus</button>';
    }
    if (config.canAttend && isMine && sameDate) {
      if (shift.status === 'scheduled') {
        actions += '<button class="shift-card__action shift-card__action--attend" type="button" data-shift-action="check_in" data-shift-id="' +
          escapeHtml(shift.id) + '">Check-in</button>';
      } else if (shift.status === 'checked_in') {
        actions += '<button class="shift-card__action shift-card__action--attend" type="button" data-shift-action="check_out" data-shift-id="' +
          escapeHtml(shift.id) + '">Check-out</button>';
      }
    }

    return '<article class="shift-card shift-card--' + type + '">' +
      '<div class="shift-card__top"><span class="shift-type shift-type--' + type + '">' + typeNames[type] + '</span>' +
      '<span class="shift-status shift-status--' + status + '">' + statusNames[status] + '</span></div>' +
      '<strong class="shift-card__name">' + escapeHtml(shift.full_name) + '</strong>' +
      '<span class="shift-card__role">' + escapeHtml(roleNames[shift.user_role] || shift.user_role || '') + '</span>' +
      '<span class="shift-card__time">' + escapeHtml(String(shift.start_time).slice(0, 5)) + ' – ' +
      escapeHtml(String(shift.end_time).slice(0, 5)) + '</span>' +
      (shift.notes ? '<span class="shift-card__notes">' + escapeHtml(shift.notes) + '</span>' : '') +
      (actions ? '<div class="shift-card__actions">' + actions + '</div>' : '') +
      '</article>';
  }

  function renderCalendar() {
    var html = '';
    var today = toIsoDate(new Date());
    for (var day = 0; day < 7; day++) {
      var date = addDays(selectedWeek, day);
      var iso = toIsoDate(date);
      var dayShifts = rosterData.shifts.filter(function (shift) {
        return shift.shift_date === iso;
      });
      var dayClass = iso === today ? ' shift-day--today' : '';
      var addButton = config.canManage
        ? '<button class="shift-day__add" type="button" data-add-date="' + iso + '" aria-label="Tambah shift tanggal ' + iso + '">+</button>'
        : '';
      html += '<section class="shift-day' + dayClass + '">' +
        '<header class="shift-day__header"><div><span>' + dayNames[day] + '</span><strong>' +
        date.getDate() + ' ' + monthNames[date.getMonth()] + '</strong></div>' + addButton + '</header>' +
        '<div class="shift-day__items">' +
        (dayShifts.length ? dayShifts.map(function (shift) { return shiftCard(shift, date); }).join('') :
          '<p class="shift-day__empty">Belum ada shift</p>') +
        '</div></section>';
    }
    calendar.innerHTML = html;
  }

  function renderStatistics() {
    var today = toIsoDate(new Date());
    var todayStaff = {};
    rosterData.shifts.forEach(function (shift) {
      if (shift.shift_date === today && shift.status !== 'absent') {
        todayStaff[String(shift.user_id)] = true;
      }
    });
    var totalHours = rosterData.summary.reduce(function (sum, staff) {
      return sum + (Number(staff.scheduled_hours) || 0);
    }, 0);

    document.getElementById('totalShiftValue').textContent = String(rosterData.shifts.length);
    document.getElementById('todayStaffValue').textContent = String(Object.keys(todayStaff).length);
    document.getElementById('totalHoursValue').textContent = totalHours.toLocaleString('id-ID', {
      maximumFractionDigits: 1
    }) + ' jam';
  }

  function renderAttendanceActions() {
    var container = document.getElementById('attendanceActions');
    var today = toIsoDate(new Date());
    if (!config.canAttend) {
      container.innerHTML = '<span class="kpi-sub">Presensi mandiri tersedia untuk staf cabang.</span>';
      return;
    }
    var ownShifts = rosterData.shifts.filter(function (shift) {
      return Number(shift.user_id) === Number(config.userId) && shift.shift_date === today;
    });
    var buttons = [];
    ownShifts.forEach(function (shift) {
      if (shift.status === 'scheduled') {
        buttons.push('<button class="shift-attendance-button" type="button" data-shift-action="check_in" data-shift-id="' +
          escapeHtml(shift.id) + '">Check-in · ' + escapeHtml(String(shift.start_time).slice(0, 5)) + '</button>');
      } else if (shift.status === 'checked_in') {
        buttons.push('<button class="shift-attendance-button shift-attendance-button--out" type="button" data-shift-action="check_out" data-shift-id="' +
          escapeHtml(shift.id) + '">Check-out · ' + escapeHtml(String(shift.end_time).slice(0, 5)) + '</button>');
      }
    });
    container.innerHTML = buttons.length ? buttons.join('') :
      '<span class="kpi-sub">Tidak ada shift presensi untuk akun ini hari ini.</span>';
  }

  function renderSummary() {
    var body = document.getElementById('staffSummaryBody');
    if (!rosterData.summary.length) {
      body.innerHTML = '<tr><td colspan="8" class="shift-table-empty">Tidak ada staf atau jadwal pada filter ini.</td></tr>';
      return;
    }
    body.innerHTML = rosterData.summary.map(function (staff) {
      return '<tr><td><strong>' + escapeHtml(staff.full_name) + '</strong><small>' +
        escapeHtml(staff.username) + '</small></td><td>' + escapeHtml(staff.outlet_name) + '</td><td>' +
        escapeHtml(roleNames[staff.user_role] || staff.user_role) + '</td><td>' +
        escapeHtml(staff.shift_count) + '</td><td>' +
        (Number(staff.scheduled_hours) || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jam</td><td>' +
        escapeHtml(staff.checked_in_count) + '</td><td>' + escapeHtml(staff.completed_count) + '</td><td>' +
        escapeHtml(staff.absent_count) + '</td></tr>';
    }).join('');
  }

  function loadStaff(outletId, selectedUserId) {
    if (!outletId) {
      return Promise.reject(new Error('Pilih satu cabang sebelum menambah atau mengedit shift.'));
    }
    if (staffCache[outletId]) {
      populateStaff(staffCache[outletId], selectedUserId);
      return Promise.resolve();
    }
    var params = new URLSearchParams({ action: 'staff', outlet_id: outletId });
    return apiRequest(apiUrl + '?' + params.toString()).then(function (data) {
      staffCache[outletId] = Array.isArray(data.staff) ? data.staff : [];
      populateStaff(staffCache[outletId], selectedUserId);
    });
  }

  function populateStaff(staffList, selectedUserId) {
    var select = document.getElementById('shiftStaff');
    select.replaceChildren(new Option('Pilih staf…', ''));
    staffList.forEach(function (staff) {
      var label = staff.full_name + ' · ' + (roleNames[staff.role] || staff.role);
      select.add(new Option(label, String(staff.id)));
    });
    if (selectedUserId != null) select.value = String(selectedUserId);
  }

  function openModal(shift) {
    if (!modal) return;
    clearAlert();
    clearFormError();
    var outletId = shift ? String(shift.outlet_id) : selectedOutletId();
    document.getElementById('shiftModalTitle').textContent = shift ? 'Edit Shift' : 'Tambah Shift';
    document.getElementById('shiftId').value = shift ? String(shift.id) : '';
    document.getElementById('shiftOutletId').value = outletId;
    document.getElementById('shiftDate').value = shift ? shift.shift_date : toIsoDate(selectedWeek);
    document.getElementById('shiftType').value = shift ? shift.shift_type : 'pagi';
    document.getElementById('shiftStartTime').value = shift ? String(shift.start_time).slice(0, 5) : '08:00';
    document.getElementById('shiftEndTime').value = shift ? String(shift.end_time).slice(0, 5) : '14:00';
    document.getElementById('shiftNotes').value = shift ? (shift.notes || '') : '';
    document.getElementById('shiftStaff').disabled = true;
    document.getElementById('saveShiftButton').disabled = true;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    loadStaff(outletId, shift ? shift.user_id : null).then(function () {
      document.getElementById('shiftStaff').disabled = false;
      document.getElementById('saveShiftButton').disabled = false;
      document.getElementById('shiftStaff').focus();
    }).catch(function (error) {
      closeModal();
      showAlert(error.message, 'error');
    });
  }

  function closeModal() {
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    form.reset();
  }

  function postAction(action, data) {
    var body = Object.assign({}, data, { action: action });
    return apiRequest(apiUrl + '?action=' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
  }

  function saveShift(event) {
    event.preventDefault();
    clearFormError();
    var id = document.getElementById('shiftId').value;
    var outletId = document.getElementById('shiftOutletId').value;
    if (!outletId) {
      showAlert('Pilih cabang terlebih dahulu.', 'error');
      return;
    }
    var data = {
      outlet_id: Number(outletId),
      user_id: Number(document.getElementById('shiftStaff').value),
      shift_date: document.getElementById('shiftDate').value,
      shift_type: document.getElementById('shiftType').value,
      start_time: document.getElementById('shiftStartTime').value,
      end_time: document.getElementById('shiftEndTime').value,
      notes: document.getElementById('shiftNotes').value
    };
    if (id) data.id = Number(id);
    var button = document.getElementById('saveShiftButton');
    button.disabled = true;
    postAction(id ? 'update' : 'create', data).then(function (result) {
      closeModal();
      showAlert(result.message || 'Shift berhasil disimpan.', 'success');
      loadRoster();
    }).catch(function (error) {
      var formError = document.getElementById('shiftFormError');
      formError.textContent = error.message;
      formError.hidden = false;
    }).finally(function () {
      button.disabled = false;
    });
  }

  async function handleShiftAction(action, shiftId) {
    var shift = rosterData.shifts.find(function (item) {
      return Number(item.id) === Number(shiftId);
    });
    if (!shift) {
      showAlert('Shift tidak ditemukan. Muat ulang roster.', 'error');
      return;
    }
    if (action === 'edit') {
      openModal(shift);
      return;
    }
    if (action === 'delete') {
      const confirmed = await KKNotify.confirm('Hapus shift ' + shift.full_name + ' tanggal ' + shift.shift_date + '?', {
        title: 'Hapus Jadwal Shift',
        confirmText: 'Ya, Hapus',
        cancelText: 'Batal',
        danger: true
      });
      if (!confirmed) return;
      postAction('delete', { id: Number(shift.id), outlet_id: Number(shift.outlet_id) })
        .then(function (result) {
          showAlert(result.message || 'Shift berhasil dihapus.', 'success');
          loadRoster();
        })
        .catch(function (error) { showAlert(error.message, 'error'); });
      return;
    }
    if (action === 'check_in' || action === 'check_out') {
      postAction(action, { id: Number(shift.id), outlet_id: Number(shift.outlet_id) })
        .then(function (result) {
          showAlert(result.message || 'Presensi berhasil dicatat.', 'success');
          loadRoster();
        })
        .catch(function (error) { showAlert(error.message, 'error'); });
    }
  }

  async function copyPreviousWeek() {
    var outletId = selectedOutletId();
    if (!outletId) {
      showAlert('Pilih satu cabang sebelum menyalin roster.', 'error');
      return;
    }
    const confirmed = await KKNotify.confirm('Salin roster minggu sebelumnya ke minggu yang sedang ditampilkan? Jadwal yang bentrok akan dilewati.', {
      title: 'Salin Roster Minggu Lalu',
      confirmText: 'Ya, Salin Roster',
      cancelText: 'Batal',
      danger: false
    });
    if (!confirmed) return;
    postAction('copy_prev_week', {
      outlet_id: Number(outletId),
      week_start: toIsoDate(selectedWeek)
    }).then(function (result) {
      showAlert((result.message || 'Roster disalin.') + ' Disalin: ' + result.copied + ', dilewati: ' + result.skipped + '.', 'success');
      loadRoster();
    }).catch(function (error) {
      showAlert(error.message, 'error');
    });
  }

  document.getElementById('previousWeekButton').addEventListener('click', function () {
    selectedWeek = addDays(selectedWeek, -7);
    loadRoster();
  });
  document.getElementById('nextWeekButton').addEventListener('click', function () {
    selectedWeek = addDays(selectedWeek, 7);
    loadRoster();
  });
  document.getElementById('thisWeekButton').addEventListener('click', function () {
    selectedWeek = new Date(currentWeek.getTime());
    loadRoster();
  });
  if (outletFilter) outletFilter.addEventListener('change', loadRoster);
  mineOnlyToggle.addEventListener('change', loadRoster);

  calendar.addEventListener('click', function (event) {
    var actionButton = event.target.closest('[data-shift-action]');
    if (actionButton) {
      handleShiftAction(actionButton.dataset.shiftAction, actionButton.dataset.shiftId);
      return;
    }
    var addButton = event.target.closest('[data-add-date]');
    if (addButton && modal) {
      openModal(null);
      document.getElementById('shiftDate').value = addButton.dataset.addDate;
    }
  });

  if (modal) {
    modal.addEventListener('click', function (event) {
      if (event.target.matches('[data-close-modal]')) closeModal();
    });
    document.getElementById('closeShiftModalButton').addEventListener('click', closeModal);
    document.getElementById('cancelShiftButton').addEventListener('click', closeModal);
    form.addEventListener('submit', saveShift);
    document.getElementById('addShiftButton').addEventListener('click', function () { openModal(null); });
    document.getElementById('copyRosterButton').addEventListener('click', copyPreviousWeek);
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });
  }

  loadRoster();
}());
