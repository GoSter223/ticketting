(function () {
  let config = {
    serverUrl: 'http://10.1.70.101:8080/tickettingIT/public',
    apiKey: 'IT-SUPPORT-LOCAL-2026',
    technicianName: 'Tim IT Support',
    pollIntervalSec: 3,
    soundEnabled: true,
    badgeMode: 'active',
    keepInTaskbarOnClose: true,
    autoStartup: false,
  };

  // Halaman: 'dashboard' | 'analytics' | 'it_problem' | 'request_program' | 'history_it' | 'history_program'
  let currentView = 'dashboard';
  let analyticsTab = 'departments'; // 'departments' | 'users' | 'longest'
  let analyticsLoadedOnce = false;
  let lastAnalyticsSig = '';
  let itStatusFilter = 'active'; // 'active' | 'pending' | 'in_progress' | 'waiting_sparepart'
  let progStatusFilter = 'not_completed'; // 'not_completed' | 'waiting' | 'in_progress' | 'delay' | 'declined'

  let tickets = [];
  let selectedTicketId = null;
  let selectedTicketDetail = null;

  let programRequests = [];
  let selectedProgramId = null;
  let selectedProgramDetail = null;

  let historyItItems = [];
  let historyItSort = { key: 'id', dir: 'desc' };

  let historyProgItems = [];
  let historyProgSort = { key: 'id', dir: 'desc' };

  let historyModalTarget = null; // { type: 'it' | 'program', id: number }

  let lastSeenProgramId = 0;
  let initializedProgramPoll = false;
  let lastSeenTicketId = 0;
  let initializedPoll = false;
  let pollTimer = null;
  let lastBadgeCount = -1;
  let baseIconLoaded = false;

  let latestSummary = {
    pending_count: 0,
    in_progress_count: 0,
    waiting_sparepart_count: 0,
    active_count: 0,
    completed_today_count: 0,
    completed_total_count: 0,
    total_all_count: 0,
    avg_handling_minutes: 0,
    current_handling: [],
    waiting_queue: [],
    server_time: '',
  };

  let latestProgSummary = {
    waiting_count: 0,
    in_progress_count: 0,
    delay_count: 0,
    declined_count: 0,
    active_count: 0,
    completed_today_count: 0,
    completed_total_count: 0,
    total_all_count: 0,
    current_working: [],
    waiting_queue: [],
    server_time: '',
  };

  const baseIconImg = document.getElementById('baseIconImg');
  baseIconImg.addEventListener('load', () => {
    baseIconLoaded = true;
    if (lastBadgeCount >= 0) {
      pushBadgeToWindows(lastBadgeCount, true);
    }
  });
  if (baseIconImg.complete) {
    baseIconLoaded = true;
  }

  // =========================================================================
  // BADGE GENERATOR (LINGKARAN BIRU + ANGKA PUTIH DI TENGAH — SEPERTI WA)
  // =========================================================================
  function renderOverlayBadgeDataUrl(count, size = 16) {
    if (!count || count <= 0) return null;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');

    ctx.clearRect(0, 0, size, size);

    const cx = size / 2;
    const cy = size / 2;
    const ring = size >= 32 ? 2 : 1;
    const r = cx - ring;

    ctx.beginPath();
    ctx.arc(cx, cy, cx, 0, Math.PI * 2);
    ctx.fillStyle = '#ffffff';
    ctx.fill();

    const grad = ctx.createLinearGradient(0, 0, size, size);
    grad.addColorStop(0, '#38bdf8');
    grad.addColorStop(0.35, '#2563eb');
    grad.addColorStop(1, '#1d4ed8');
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fillStyle = grad;
    ctx.fill();

    const label = count > 99 ? '99+' : String(count);
    let fontSize;
    if (size >= 32) {
      fontSize = label.length === 1 ? 22 : label.length === 2 ? 18 : 13;
    } else {
      fontSize = label.length === 1 ? 11 : label.length === 2 ? 9.5 : 7;
    }

    ctx.fillStyle = '#ffffff';
    ctx.font = `900 ${fontSize}px "Segoe UI", Arial, sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(label, cx, cy + (size >= 32 ? 1 : 0.7));

    return canvas.toDataURL('image/png');
  }

  function renderTrayIconDataUrl(count) {
    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, size, size);

    if (baseIconLoaded && baseIconImg.naturalWidth > 0) {
      ctx.drawImage(baseIconImg, 0, 0, size, size);
    } else {
      ctx.fillStyle = '#1e293b';
      ctx.fillRect(4, 4, size - 8, size - 8);
    }

    if (count > 0) {
      const cx = 44;
      const cy = 44;
      const r = 18;

      ctx.beginPath();
      ctx.arc(cx, cy, r + 3, 0, Math.PI * 2);
      ctx.fillStyle = '#ffffff';
      ctx.fill();

      ctx.beginPath();
      ctx.arc(cx, cy, r, 0, Math.PI * 2);
      ctx.fillStyle = '#2563eb';
      ctx.fill();

      const label = count > 99 ? '99+' : String(count);
      let fontSize = 23;
      if (label.length === 2) fontSize = 19;
      if (label.length >= 3) fontSize = 14;

      ctx.fillStyle = '#ffffff';
      ctx.font = `900 ${fontSize}px "Segoe UI", Arial, sans-serif`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(label, cx, cy + 1.5);
    }

    return canvas.toDataURL('image/png');
  }

  function renderBadgedIconAtSize(count, size) {
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, size, size);

    if (baseIconLoaded && baseIconImg.naturalWidth > 0) {
      ctx.drawImage(baseIconImg, 0, 0, size, size);
    } else {
      ctx.fillStyle = '#1e293b';
      ctx.fillRect(0, 0, size, size);
    }

    if (count > 0) {
      const r = Math.round(size * 0.25);
      const ring = Math.max(2, Math.round(size * 0.035));
      const cx = size - r - ring;
      const cy = r + ring;

      ctx.beginPath();
      ctx.arc(cx, cy, r + ring, 0, Math.PI * 2);
      ctx.fillStyle = '#ffffff';
      ctx.fill();

      const grad = ctx.createLinearGradient(cx - r, cy - r, cx + r, cy + r);
      grad.addColorStop(0, '#38bdf8');
      grad.addColorStop(0.35, '#2563eb');
      grad.addColorStop(1, '#1d4ed8');
      ctx.beginPath();
      ctx.arc(cx, cy, r, 0, Math.PI * 2);
      ctx.fillStyle = grad;
      ctx.fill();

      const label = count > 99 ? '99+' : String(count);
      let fontRatio = 1.25;
      if (label.length === 2) fontRatio = 1.04;
      if (label.length >= 3) fontRatio = 0.78;

      const fontSize = Math.max(10, Math.round(r * fontRatio));
      ctx.fillStyle = '#ffffff';
      ctx.font = `900 ${fontSize}px "Segoe UI", Arial, sans-serif`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(label, cx, cy + Math.max(1, Math.round(size * 0.012)));
    }

    return canvas.toDataURL('image/png');
  }

  function pushBadgeToWindows(count, force = false) {
    const num = Math.max(0, parseInt(count, 10) || 0);
    if (!force && num === lastBadgeCount) return;
    lastBadgeCount = num;

    const headerBadge = document.getElementById('headerBadge');
    if (num > 0) {
      headerBadge.textContent = num > 99 ? '99+' : String(num);
      headerBadge.classList.add('visible');
    } else {
      headerBadge.classList.remove('visible');
    }

    const overlay16DataUrl = num > 0 ? renderOverlayBadgeDataUrl(num, 16) : null;
    const overlay32DataUrl = num > 0 ? renderOverlayBadgeDataUrl(num, 32) : null;
    const trayDataUrl = renderTrayIconDataUrl(num);
    const shortcutPngs =
      num > 0
        ? [256, 64, 48, 32].map((size) => ({
            size,
            dataUrl: renderBadgedIconAtSize(num, size),
          }))
        : [];

    window.itDesktop.updateBadge({
      count: num,
      overlay16DataUrl,
      overlay32DataUrl,
      trayDataUrl,
      shortcutPngs,
    });
  }

  // =========================================================================
  // HELPER API & UI
  // =========================================================================
  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = String(value ?? '');
  }

  function showToast(msg, type = 'info') {
    const box = document.getElementById('toastContainer');
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(() => {
      el.remove();
    }, 3600);
  }

  function setConnectionState(online, message) {
    const dot = document.getElementById('connDot');
    const txt = document.getElementById('connText');
    dot.className = 'conn-dot ' + (online ? 'online' : 'offline');
    txt.textContent = message;
  }

  async function apiFetch(endpoint, options = {}) {
    const base = String(config.serverUrl || '').replace(/\/+$/, '');
    const url = `${base}${endpoint}`;
    const headers = {
      'X-API-KEY': config.apiKey || '',
      Accept: 'application/json',
      ...(options.headers || {}),
    };
    const fetchOpts = { ...options, headers, cache: 'no-store' };
    if (fetchOpts.body && typeof fetchOpts.body === 'object') {
      headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(fetchOpts.body);
    }

    const res = await fetch(url, fetchOpts);
    const text = await res.text();
    let json = null;
    try {
      json = JSON.parse(text);
    } catch (e) {
      throw new Error(`Respons server tidak valid (HTTP ${res.status})`);
    }
    if (!res.ok) {
      throw new Error(json?.message || `HTTP Error ${res.status}`);
    }
    return json;
  }

  const STATUS_LABEL = {
    pending: 'Waiting',
    in_progress: 'On Repair',
    waiting_sparepart: 'Waiting Sparepart',
    completed: 'OK',
    cancelled: 'Dibatalkan',
  };

  const PRIO_LABEL = {
    low: 'Rendah',
    normal: 'Tidak Urgent',
    high: 'Tinggi',
    critical: 'URGENT',
  };

  const PROG_STATUS_LABEL = {
    waiting: 'Waiting',
    in_progress: 'In Progress',
    delay: 'Delay',
    declined: 'Declined',
    completed: 'OK',
  };

  function isProgramContext(view = currentView) {
    return view === 'request_program' || view === 'history_program';
  }

  // =========================================================================
  // SWITCH VIEW & LAYOUT (5 MENU SIDEBAR)
  // =========================================================================
  function syncViewLayout() {
    const root = document.getElementById('workspaceRoot');
    const dashView = document.getElementById('dashboardView');
    const splitList = document.getElementById('splitListCol');
    const detailPane = document.getElementById('detailPane');
    const histItView = document.getElementById('historyItView');
    const histProgView = document.getElementById('historyProgramView');
    const analyticsView = document.getElementById('analyticsView');
    const ticketTb = document.getElementById('ticketToolbar');
    const progTb = document.getElementById('programToolbar');

    const isSplit = currentView === 'it_problem' || currentView === 'request_program';
    root.classList.toggle('full-view', !isSplit);

    dashView.style.display = currentView === 'dashboard' ? '' : 'none';
    splitList.style.display = isSplit ? '' : 'none';
    detailPane.style.display = isSplit ? '' : 'none';
    histItView.style.display = currentView === 'history_it' ? '' : 'none';
    histProgView.style.display = currentView === 'history_program' ? '' : 'none';
    if (analyticsView) analyticsView.style.display = currentView === 'analytics' ? '' : 'none';

    if (ticketTb) ticketTb.style.display = currentView === 'it_problem' ? '' : 'none';
    if (progTb) progTb.style.display = currentView === 'request_program' ? '' : 'none';

    const activeNavKey = currentView === 'analytics' ? 'dashboard' : currentView;
    document.querySelectorAll('#mainNavMenu .nav-btn').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.view === activeNavKey);
    });

    syncStatusFilterChipUi();
  }

  function syncStatusFilterChipUi() {
    document.querySelectorAll('#ticketStatusFilter [data-it-status]').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.itStatus === itStatusFilter);
    });
    document.querySelectorAll('#programStatusFilter [data-prog-status]').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.progStatus === progStatusFilter);
    });
  }

  async function navigateToView(view, opts = {}) {
    currentView = view;

    if (view === 'it_problem' && opts.status) {
      itStatusFilter = opts.status;
    }
    if (view === 'request_program' && opts.status) {
      progStatusFilter = opts.status;
    }
    if (view === 'analytics' && opts.tab) {
      analyticsTab = opts.tab;
      const searchEl = document.getElementById('analyticsSearchInput');
      const statusEl = document.getElementById('analyticsStatusFilter');
      if (searchEl) searchEl.value = '';
      if (statusEl) statusEl.value = '';
    }
    if (view === 'history_it' && (typeof opts.status === 'string' || opts.department || opts.reporter)) {
      resetHistoryItFilters(false);
      if (typeof opts.status === 'string') {
        const stEl = document.getElementById('histItFilterStatus');
        if (stEl) stEl.value = opts.status;
      }
      if (opts.reporter) {
        const repEl = document.getElementById('histItFilterReporter');
        if (repEl) repEl.value = opts.reporter;
      }
    }
    if (view === 'history_program' && typeof opts.status === 'string') {
      resetHistoryProgramFilters(false);
      const stEl = document.getElementById('histProgFilterStatus');
      if (stEl) stEl.value = opts.status;
    }

    syncViewLayout();

    if (view === 'dashboard') {
      renderDashboard();
      renderDashboardAnalytics();
      await Promise.all([pollSummary(), loadDashboardAnalytics(analyticsLoadedOnce)]);
    } else if (view === 'analytics') {
      renderAnalyticsView();
      await loadDashboardAnalytics(analyticsLoadedOnce);
    } else if (view === 'it_problem') {
      if (opts.selectId) {
        selectedTicketId = Number(opts.selectId);
        selectedTicketDetail = null;
      } else if (!opts.keepSelection) {
        selectedTicketId = null;
        selectedTicketDetail = null;
      }
      await loadTickets(false);
      if (opts.selectId) {
        await selectTicket(Number(opts.selectId));
      }
    } else if (view === 'request_program') {
      if (opts.selectId) {
        selectedProgramId = Number(opts.selectId);
        selectedProgramDetail = null;
      } else if (!opts.keepSelection) {
        selectedProgramId = null;
        selectedProgramDetail = null;
      }
      await loadProgramRequests(false);
      if (opts.selectId) {
        await selectProgramRequest(Number(opts.selectId));
      }
    } else if (view === 'history_it') {
      await loadHistoryIt(false);
      if (opts.department) {
        const deptEl = document.getElementById('histItFilterDept');
        if (deptEl) {
          deptEl.value = opts.department;
          renderHistoryItTable();
        }
      }
    } else if (view === 'history_program') {
      await loadHistoryProgram(false);
    }
  }

  // =========================================================================
  // POLLING REAL-TIME & NOTIFIKASI WINDOWS 11 (IT PROBLEM + REQUEST PROGRAM)
  // =========================================================================
  async function pollSummary() {
    try {
      const qs = initializedPoll && lastSeenTicketId > 0 ? `?since_id=${lastSeenTicketId}` : '';
      const progQs =
        initializedProgramPoll && lastSeenProgramId > 0 ? `?since_id=${lastSeenProgramId}` : '';

      const [res, progRes] = await Promise.all([
        apiFetch(`/api/tickets/summary${qs}`),
        apiFetch(`/api/program-requests/summary${progQs}`).catch(() => null),
      ]);

      const d = res.data || {};
      latestSummary = { ...latestSummary, ...d };
      updateDeleteModalCounts();

      const syncTime = d.server_time?.slice(11, 19) || 'OK';
      setConnectionState(true, `Terhubung • Sync ${syncTime}`);

      // Sidebar & Chip Counts untuk IT Problem
      const itPending = d.pending_count ?? 0;
      const itRepair = d.in_progress_count ?? 0;
      const itSparepart = d.waiting_sparepart_count ?? 0;
      const itActive = d.active_count ?? itPending + itRepair + itSparepart;
      const itTotalAll = d.total_all_count ?? itActive + (d.completed_total_count ?? 0);

      setText('pillItActive', itActive);
      setText('pillHistoryIt', itTotalAll);
      setText('chipItAll', itActive);
      setText('chipItWaiting', itPending);
      setText('chipItRepair', itRepair);
      setText('chipItSparepart', itSparepart);

      // Sidebar & Chip Counts untuk Request Program
      let progBadge = 0;
      if (progRes && progRes.data) {
        const pd = progRes.data;
        latestProgSummary = { ...latestProgSummary, ...pd };

        const pWait = pd.waiting_count ?? 0;
        const pProg = pd.in_progress_count ?? 0;
        const pDelay = pd.delay_count ?? 0;
        const pDec = pd.declined_count ?? 0;
        const pNotCompleted = pWait + pProg + pDelay + pDec;
        const pActive = pd.active_count ?? pWait + pProg + pDelay;
        const pTotalAll = pd.total_all_count ?? pNotCompleted + (pd.completed_total_count ?? 0);

        setText('pillProgActive', pActive);
        setText('pillHistoryProg', pTotalAll);
        setText('chipProgAll', pNotCompleted);
        setText('chipProgWaiting', pWait);
        setText('chipProgProgress', pProg);
        setText('chipProgDelay', pDelay);
        setText('chipProgDeclined', pDec);

        progBadge = config.badgeMode === 'pending' ? pWait : pActive;

        const latestProgId = parseInt(pd.latest_request_id, 10) || 0;
        if (!initializedProgramPoll) {
          lastSeenProgramId = latestProgId;
          initializedProgramPoll = true;
        } else {
          const newProgs = Array.isArray(pd.new_requests) ? pd.new_requests : [];
          if (newProgs.length > 0) {
            newProgs.forEach((p, idx) => {
              window.itDesktop.showNotification({
                title: `Request Program Baru ${p.queue_number}`,
                body: `${p.reporter_name} • ${p.department}\n${p.program_name} — ${p.program_purpose}`,
                ticketId: -Number(p.id),
                queueNumber: p.queue_number,
                playSound: idx === 0 && Boolean(config.soundEnabled),
              });
            });
            showToast(
              `${newProgs.length} Request Program baru masuk (${newProgs[newProgs.length - 1].queue_number})!`,
              'info'
            );
            if (latestProgId > lastSeenProgramId) {
              lastSeenProgramId = latestProgId;
            }
            if (currentView === 'request_program') {
              await loadProgramRequests(true);
            } else if (currentView === 'history_program') {
              await loadHistoryProgram(true);
            }
          } else if (latestProgId > lastSeenProgramId) {
            lastSeenProgramId = latestProgId;
            if (currentView === 'request_program') {
              await loadProgramRequests(true);
            } else if (currentView === 'history_program') {
              await loadHistoryProgram(true);
            }
          }
        }
      }

      const ticketBadge = config.badgeMode === 'pending' ? itPending : itActive;
      pushBadgeToWindows(ticketBadge + progBadge);

      const sig = `${d.total_all_count ?? 0}:${d.active_count ?? 0}:${d.completed_total_count ?? 0}:${d.latest_ticket_id ?? 0}`;
      const sigChanged = sig !== lastAnalyticsSig;
      if (sigChanged) {
        lastAnalyticsSig = sig;
      }

      if (currentView === 'dashboard') {
        renderDashboard();
        if (sigChanged || !analyticsLoadedOnce) {
          loadDashboardAnalytics(true);
        }
      } else if (currentView === 'analytics' && (sigChanged || !analyticsLoadedOnce)) {
        loadDashboardAnalytics(true);
      }

      const latestId = parseInt(d.latest_ticket_id, 10) || 0;
      if (!initializedPoll) {
        lastSeenTicketId = latestId;
        initializedPoll = true;
      } else {
        const newItems = Array.isArray(d.new_tickets) ? d.new_tickets : [];
        if (newItems.length > 0) {
          newItems.forEach((t, idx) => {
            const locSuffix = t.location && t.location !== '-' ? ` (${t.location})` : '';
            const urgentTag = t.priority === 'critical' ? ' [URGENT]' : '';
            window.itDesktop.showNotification({
              title: `Antrian Baru ${t.queue_number}${urgentTag}`,
              body: `${t.reporter_name} • ${t.department}${locSuffix}\n${t.description || t.subject}`,
              ticketId: Number(t.id),
              queueNumber: t.queue_number,
              playSound: idx === 0 && Boolean(config.soundEnabled),
            });
          });
          showToast(
            `${newItems.length} permintaan antrian baru masuk (${newItems[newItems.length - 1].queue_number})!`,
            'info'
          );
          if (latestId > lastSeenTicketId) {
            lastSeenTicketId = latestId;
          }
          if (currentView === 'it_problem') {
            await loadTickets(true);
          } else if (currentView === 'history_it') {
            await loadHistoryIt(true);
          }
        } else if (latestId > lastSeenTicketId) {
          lastSeenTicketId = latestId;
          if (currentView === 'it_problem') {
            await loadTickets(true);
          } else if (currentView === 'history_it') {
            await loadHistoryIt(true);
          }
        }
      }
    } catch (err) {
      setConnectionState(false, `Terputus: ${err.message}`);
      setText('dashSyncInfo', `Gagal terhubung ke server: ${err.message}`);
    }
  }

  function startPolling() {
    if (pollTimer) clearInterval(pollTimer);
    const ms = Math.max(2, parseInt(config.pollIntervalSec, 10) || 3) * 1000;
    pollSummary();
    pollTimer = setInterval(pollSummary, ms);
  }

  // =========================================================================
  // VIEW 1: RENDER DASHBOARD
  // =========================================================================
  function renderDashboard() {
    const d = latestSummary;
    const pd = latestProgSummary;

    const itPending = d.pending_count ?? 0;
    const itRepair = d.in_progress_count ?? 0;
    const itSparepart = d.waiting_sparepart_count ?? 0;
    const itDoneToday = d.completed_today_count ?? 0;
    const itDoneTotal = d.completed_total_count ?? 0;
    const itTotalAll = d.total_all_count ?? itPending + itRepair + itSparepart + itDoneTotal;
    const avgMin = d.avg_handling_minutes ?? 0;

    setText('dashSyncInfo', `Pembaruan real-time • Server: ${d.server_time || '-'}`);
    setText('dashItPending', itPending);
    setText('dashItProgress', itRepair);
    setText('dashItSparepart', itSparepart);
    setText('dashItDoneToday', itDoneToday);
    setText('dashItDoneTotalSub', `Hari ini • Total ${itDoneTotal} selesai`);
    setText('dashItAvgMin', `${avgMin} mnt`);
    setText('dashItTotalAllSub', `Total ${itTotalAll} tiket tercatat`);

    const pWait = pd.waiting_count ?? 0;
    const pProg = pd.in_progress_count ?? 0;
    const pDelay = pd.delay_count ?? 0;
    const pDec = pd.declined_count ?? 0;
    const pDoneToday = pd.completed_today_count ?? 0;
    const pDoneTotal = pd.completed_total_count ?? 0;

    setText('dashProgWaiting', pWait);
    setText('dashProgProgress', pProg);
    setText('dashProgDelay', pDelay);
    setText('dashProgDeclined', pDec);
    setText('dashProgDoneToday', pDoneToday);
    setText('dashProgDoneTotalSub', `Hari ini • Total ${pDoneTotal} selesai`);

    // Daftar Antrian IT Problem Aktif
    const itListEl = document.getElementById('dashItQueueList');
    if (itListEl) {
      const combinedIt = [...(d.waiting_queue || []), ...(d.current_handling || [])];
      if (!combinedIt.length) {
        itListEl.innerHTML = `<div class="dash-empty">Tidak ada antrian IT Problem aktif saat ini.</div>`;
      } else {
        itListEl.innerHTML = combinedIt
          .slice(0, 10)
          .map(
            (t) => `
              <div class="dash-queue-item" data-dash-ticket="${t.id}">
                <div class="dash-queue-main">
                  <div style="display:flex; align-items:center; gap:6px; margin-bottom:3px;">
                    <span class="queue-chip">${esc(t.queue_number)}</span>
                    <span class="badge pr-${esc(t.priority)}">${esc(PRIO_LABEL[t.priority] || t.priority)}</span>
                  </div>
                  <div class="dash-queue-title">${esc(t.subject)}</div>
                  <div class="dash-queue-meta">${esc(t.reporter_name)} • ${esc(t.department)} • ${esc(t.category)}</div>
                </div>
                <span class="badge st-${esc(t.status)}">${esc(STATUS_LABEL[t.status] || t.status)}</span>
              </div>
            `
          )
          .join('');

        itListEl.querySelectorAll('[data-dash-ticket]').forEach((el) => {
          el.addEventListener('click', () => {
            navigateToView('it_problem', { status: 'active', selectId: Number(el.dataset.dashTicket) });
          });
        });
      }
    }

    // Daftar Antrian Request Program Aktif
    const progListEl = document.getElementById('dashProgQueueList');
    if (progListEl) {
      const combinedProg = [...(pd.waiting_queue || []), ...(pd.current_working || [])];
      if (!combinedProg.length) {
        progListEl.innerHTML = `<div class="dash-empty">Tidak ada antrian Request Program aktif saat ini.</div>`;
      } else {
        progListEl.innerHTML = combinedProg
          .slice(0, 10)
          .map(
            (r) => `
              <div class="dash-queue-item" data-dash-prog="${r.id}">
                <div class="dash-queue-main">
                  <div style="display:flex; align-items:center; gap:6px; margin-bottom:3px;">
                    <span class="queue-chip">${esc(r.queue_number)}</span>
                    ${r.flowchart_url ? '<span class="badge st-cancelled">Flowchart</span>' : ''}
                  </div>
                  <div class="dash-queue-title">${esc(r.program_name)}</div>
                  <div class="dash-queue-meta">${esc(r.reporter_name)} • ${esc(r.department)} • ${esc(r.program_purpose)}</div>
                </div>
                <span class="badge st-${esc(r.status)}">${esc(PROG_STATUS_LABEL[r.status] || r.status)}</span>
              </div>
            `
          )
          .join('');

        progListEl.querySelectorAll('[data-dash-prog]').forEach((el) => {
          el.addEventListener('click', () => {
            navigateToView('request_program', {
              status: 'not_completed',
              selectId: Number(el.dataset.dashProg),
            });
          });
        });
      }
    }
  }

  // =========================================================================
  // ANALISIS DASHBOARD (TOP 5) & VIEW 6: HALAMAN ANALISIS LENGKAP
  // =========================================================================
  function parseSqlDateMs(str) {
    if (!str || typeof str !== 'string') return null;
    const normalized = str.trim().replace(' ', 'T');
    const ms = Date.parse(normalized);
    return Number.isFinite(ms) ? ms : null;
  }

  function formatDurationMs(ms) {
    if (!Number.isFinite(ms) || ms < 0) return '-';
    const totalMinutes = Math.floor(ms / 60000);
    if (totalMinutes < 1) return '< 1 mnt';
    const days = Math.floor(totalMinutes / 1440);
    const hours = Math.floor((totalMinutes % 1440) / 60);
    const mins = totalMinutes % 60;
    if (days > 0) {
      return hours > 0 ? `${days} hari ${hours} jam` : `${days} hari`;
    }
    if (hours > 0) {
      return mins > 0 ? `${hours} jam ${mins} mnt` : `${hours} jam`;
    }
    return `${mins} mnt`;
  }

  // Kalkulator jam kerja lokal (sinkron dengan DowntimeCalculator.php) untuk tick live di layar
  const MON_THU_WORK_SEGS = [
    [7 * 3600, 9 * 3600 + 30 * 60],
    [9 * 3600 + 40 * 60, 12 * 3600],
    [12 * 3600 + 50 * 60, 14 * 3600 + 30 * 60],
    [14 * 3600 + 40 * 60, 16 * 3600 + 10 * 60],
  ];
  const FRI_WORK_SEGS = [
    [7 * 3600, 9 * 3600 + 30 * 60],
    [9 * 3600 + 40 * 60, 11 * 3600 + 40 * 60],
    [13 * 3600, 14 * 3600 + 30 * 60],
    [14 * 3600 + 40 * 60, 16 * 3600 + 40 * 60],
  ];

  function getWorkSegsForDate(dateObj) {
    const day = dateObj.getDay(); // 0 = Minggu, 6 = Sabtu
    if (day === 0 || day === 6) return [];
    return day === 5 ? FRI_WORK_SEGS : MON_THU_WORK_SEGS;
  }

  function isWithinWorkHoursNow(nowDate = new Date()) {
    const segs = getWorkSegsForDate(nowDate);
    if (!segs.length) return false;
    const sec = nowDate.getHours() * 3600 + nowDate.getMinutes() * 60 + nowDate.getSeconds();
    return segs.some(([s, e]) => sec >= s && sec < e);
  }

  function calcWorkingSecondsBetween(startStr, endDate = new Date()) {
    const startMs = parseSqlDateMs(startStr);
    const endMs = endDate.getTime();
    if (startMs === null || endMs <= startMs) return 0;

    const startTs = Math.floor(startMs / 1000);
    const endTs = Math.floor(endMs / 1000);
    const cursor = new Date(startMs);
    cursor.setHours(0, 0, 0, 0);
    const endDay = new Date(endMs);
    endDay.setHours(0, 0, 0, 0);

    let total = 0;
    while (cursor <= endDay) {
      const segs = getWorkSegsForDate(cursor);
      if (segs.length) {
        const dayMidTs = Math.floor(cursor.getTime() / 1000);
        for (const [s, e] of segs) {
          const ovStart = Math.max(startTs, dayMidTs + s);
          const ovEnd = Math.min(endTs, dayMidTs + e);
          if (ovEnd > ovStart) total += ovEnd - ovStart;
        }
      }
      cursor.setDate(cursor.getDate() + 1);
    }
    return total;
  }

  function formatDowntimeSec(sec) {
    const s = Math.max(0, Math.floor(Number(sec) || 0));
    if (s === 0) return '0 mnt';
    if (s < 60) return `${s} dtk`;
    const totalMin = Math.floor(s / 60);
    const hours = Math.floor(totalMin / 60);
    const mins = totalMin % 60;
    if (hours > 0) return mins > 0 ? `${hours} jam ${mins} mnt` : `${hours} jam`;
    return `${mins} mnt`;
  }

  function computeLiveTicketDowntime(t) {
    if (!t) {
      return { repairSec: 0, sparepartSec: 0, repairLabel: '0 mnt', sparepartLabel: '0 mnt', workingNow: isWithinWorkHoursNow() };
    }
    const now = new Date();
    const workingNow = isWithinWorkHoursNow(now);
    const hasBanked = typeof t.downtime_repair_banked_seconds === 'number' || typeof t.downtime_sparepart_banked_seconds === 'number';
    let repairSec = hasBanked
      ? Math.max(0, Number(t.downtime_repair_banked_seconds) || 0)
      : Math.max(0, Number(t.downtime_repair_seconds) || 0);
    let sparepartSec = hasBanked
      ? Math.max(0, Number(t.downtime_sparepart_banked_seconds) || 0)
      : Math.max(0, Number(t.downtime_sparepart_seconds) || 0);

    if (hasBanked && (t.status === 'in_progress' || t.status === 'waiting_sparepart')) {
      const since = t.status_changed_at || t.started_at || t.updated_at || t.created_at;
      const delta = calcWorkingSecondsBetween(since, now);
      if (t.status === 'in_progress') repairSec += delta;
      if (t.status === 'waiting_sparepart') sparepartSec += delta;
    }

    return {
      repairSec,
      sparepartSec,
      repairLabel: formatDowntimeSec(repairSec),
      sparepartLabel: formatDowntimeSec(sparepartSec),
      workingNow,
    };
  }

  function getDowntimeStateMeta(ticketStatus, kind, workingNow) {
    if (ticketStatus === 'completed') {
      return { text: 'Selesai', cls: 'done' };
    }
    const isTarget =
      (kind === 'repair' && ticketStatus === 'in_progress') ||
      (kind === 'sparepart' && ticketStatus === 'waiting_sparepart');
    if (!isTarget) {
      return { text: 'Berhenti', cls: '' };
    }
    if (!workingNow) {
      return { text: 'Dijeda (Istirahat / Libur)', cls: 'paused-schedule' };
    }
    return kind === 'repair'
      ? { text: 'Menghitung', cls: 'running-repair' }
      : { text: 'Menghitung', cls: 'running-sparepart' };
  }

  function refreshActiveDetailDowntimeUi() {
    if (currentView !== 'it_problem' || !selectedTicketDetail) return;
    const t = selectedTicketDetail;
    const dt = computeLiveTicketDowntime(t);
    const repVal = document.getElementById('detailDowntimeRepairVal');
    const spVal = document.getElementById('detailDowntimeSparepartVal');
    const repState = document.getElementById('detailDowntimeRepairState');
    const spState = document.getElementById('detailDowntimeSparepartState');
    if (repVal) repVal.textContent = dt.repairLabel;
    if (spVal) spVal.textContent = dt.sparepartLabel;
    if (repState) {
      const m = getDowntimeStateMeta(t.status, 'repair', dt.workingNow);
      repState.textContent = m.text;
      repState.className = `dt-state-pill ${m.cls}`;
    }
    if (spState) {
      const m = getDowntimeStateMeta(t.status, 'sparepart', dt.workingNow);
      spState.textContent = m.text;
      spState.className = `dt-state-pill ${m.cls}`;
    }
  }

  function computeItAnalytics(items) {
    const valid = (Array.isArray(items) ? items : []).filter((t) => t && t.status !== 'cancelled');
    const total = valid.length;
    const nowMs = parseSqlDateMs(latestSummary.server_time) || Date.now();

    const deptMap = new Map();
    const userMap = new Map();
    const longestList = [];

    valid.forEach((t) => {
      const deptKey = String(t.department || '-').trim() || '-';
      const userKey = String(t.reporter_name || '-').trim() || '-';
      const isDone = t.status === 'completed';
      const isActive = t.status === 'pending' || t.status === 'in_progress' || t.status === 'waiting_sparepart';
      const isUrgent = t.priority === 'critical' || t.priority === 'high';

      if (!deptMap.has(deptKey)) {
        deptMap.set(deptKey, { department: deptKey, total: 0, active: 0, completed: 0, urgent: 0 });
      }
      const dEntry = deptMap.get(deptKey);
      dEntry.total += 1;
      if (isActive) dEntry.active += 1;
      if (isDone) dEntry.completed += 1;
      if (isUrgent) dEntry.urgent += 1;

      if (!userMap.has(userKey)) {
        userMap.set(userKey, {
          user: userKey,
          department: deptKey,
          total: 0,
          active: 0,
          completed: 0,
          lastAt: t.created_at || '',
        });
      }
      const uEntry = userMap.get(userKey);
      uEntry.total += 1;
      if (isActive) uEntry.active += 1;
      if (isDone) uEntry.completed += 1;
      if ((t.created_at || '') > uEntry.lastAt) {
        uEntry.lastAt = t.created_at || '';
        uEntry.department = deptKey;
      }

      const createdMs = parseSqlDateMs(t.created_at);
      const startedMs = parseSqlDateMs(t.started_at);
      const completedMs = parseSqlDateMs(t.completed_at);

      let durationMs = 0;
      let ongoing = false;
      if (isDone && completedMs !== null) {
        const refStart = startedMs !== null && startedMs <= completedMs ? startedMs : createdMs;
        durationMs = refStart !== null ? Math.max(0, completedMs - refStart) : 0;
      } else {
        const refStart = startedMs !== null ? startedMs : createdMs;
        durationMs = refStart !== null ? Math.max(0, nowMs - refStart) : 0;
        ongoing = true;
      }

      longestList.push({
        ...t,
        durationMs,
        durationLabel: formatDurationMs(durationMs),
        ongoing,
      });
    });

    const departments = Array.from(deptMap.values())
      .map((d) => ({
        ...d,
        pct: total > 0 ? Math.round((d.total / total) * 1000) / 10 : 0,
      }))
      .sort((a, b) => b.total - a.total || b.active - a.active || a.department.localeCompare(b.department, 'id'));

    const users = Array.from(userMap.values())
      .map((u) => ({
        ...u,
        pct: total > 0 ? Math.round((u.total / total) * 1000) / 10 : 0,
      }))
      .sort((a, b) => b.total - a.total || b.active - a.active || a.user.localeCompare(b.user, 'id'));

    longestList.sort((a, b) => b.durationMs - a.durationMs || Number(b.id) - Number(a.id));

    return { total, departments, users, longest: longestList };
  }

  async function loadDashboardAnalytics(silent = false) {
    try {
      const res = await apiFetch('/api/tickets?status=all&limit=2000');
      historyItItems = Array.isArray(res.data) ? res.data : [];
      analyticsLoadedOnce = true;

      if (currentView === 'dashboard') {
        renderDashboardAnalytics();
      } else if (currentView === 'analytics') {
        renderAnalyticsView();
      } else if (currentView === 'history_it') {
        populateSelectOptionsPreservingValue(
          'histItFilterDept',
          historyItItems.map((i) => i.department),
          'Semua Dept'
        );
        renderHistoryItTable();
      }
    } catch (err) {
      if (!silent) {
        const msg = `<div class="dash-empty" style="color:var(--red);">Gagal memuat data: ${esc(err.message)}</div>`;
        const dEl = document.getElementById('dashTopDeptList');
        const uEl = document.getElementById('dashTopUserList');
        const lEl = document.getElementById('dashTopLongestList');
        if (dEl) dEl.innerHTML = msg;
        if (uEl) uEl.innerHTML = msg;
        if (lEl) lEl.innerHTML = msg;
      }
    }
  }

  function renderDashboardAnalytics() {
    const deptEl = document.getElementById('dashTopDeptList');
    const userEl = document.getElementById('dashTopUserList');
    const longEl = document.getElementById('dashTopLongestList');
    if (!deptEl || !userEl || !longEl) return;

    if (!analyticsLoadedOnce && !historyItItems.length) {
      return;
    }

    const { departments, users, longest } = computeItAnalytics(historyItItems);

    // 1. Top 5 Departemen
    const topDepts = departments.slice(0, 5);
    if (!topDepts.length) {
      deptEl.innerHTML = `<div class="dash-empty">Belum ada data permasalahan IT.</div>`;
    } else {
      const maxDept = topDepts[0].total || 1;
      deptEl.innerHTML = topDepts
        .map((d, idx) => {
          const barPct = Math.max(6, Math.round((d.total / maxDept) * 100));
          return `
            <div class="dash-rank-item" data-rank-dept="${esc(d.department)}">
              <span class="rank-badge rank-${idx + 1}">${idx + 1}</span>
              <div class="rank-body">
                <div class="rank-row-top">
                  <span class="rank-name">${esc(d.department)}</span>
                  <span class="rank-metric">${d.total} tiket</span>
                </div>
                <div class="rank-bar-track">
                  <div class="rank-bar-fill fill-blue" style="width:${barPct}%;"></div>
                </div>
                <div class="rank-sub">${d.completed} OK • ${d.active} aktif • ${d.pct}%</div>
              </div>
            </div>
          `;
        })
        .join('');

      deptEl.querySelectorAll('[data-rank-dept]').forEach((el) => {
        el.addEventListener('click', () => {
          navigateToView('history_it', { department: el.dataset.rankDept });
        });
      });
    }

    // 2. Top 5 User
    const topUsers = users.slice(0, 5);
    if (!topUsers.length) {
      userEl.innerHTML = `<div class="dash-empty">Belum ada data user pelapor.</div>`;
    } else {
      const maxUser = topUsers[0].total || 1;
      userEl.innerHTML = topUsers
        .map((u, idx) => {
          const barPct = Math.max(6, Math.round((u.total / maxUser) * 100));
          return `
            <div class="dash-rank-item" data-rank-user="${esc(u.user)}">
              <span class="rank-badge rank-${idx + 1}">${idx + 1}</span>
              <div class="rank-body">
                <div class="rank-row-top">
                  <span class="rank-name">${esc(u.user)}</span>
                  <span class="rank-metric">${u.total} tiket</span>
                </div>
                <div class="rank-bar-track">
                  <div class="rank-bar-fill fill-purple" style="width:${barPct}%;"></div>
                </div>
                <div class="rank-sub">${esc(u.department)} • ${u.completed} OK • ${u.active} aktif</div>
              </div>
            </div>
          `;
        })
        .join('');

      userEl.querySelectorAll('[data-rank-user]').forEach((el) => {
        el.addEventListener('click', () => {
          navigateToView('history_it', { reporter: el.dataset.rankUser });
        });
      });
    }

    // 3. Top 5 Permasalahan Terlama
    const topLongest = longest.slice(0, 5);
    if (!topLongest.length) {
      longEl.innerHTML = `<div class="dash-empty">Belum ada data permasalahan IT.</div>`;
    } else {
      longEl.innerHTML = topLongest
        .map(
          (t, idx) => `
            <div class="dash-rank-item" data-rank-ticket="${t.id}">
              <span class="rank-badge rank-${idx + 1}">${idx + 1}</span>
              <div class="rank-body">
                <div class="rank-row-top">
                  <span class="rank-name">${esc(t.subject)}</span>
                  <span class="rank-duration ${t.ongoing ? 'is-ongoing' : ''}">${esc(t.durationLabel)}</span>
                </div>
                <div class="rank-sub">
                  <span class="queue-chip" style="font-size:0.7rem; padding:1px 6px;">${esc(t.queue_number)}</span>
                  <span class="badge st-${esc(t.status)}" style="font-size:0.65rem; padding:1px 6px;">${esc(STATUS_LABEL[t.status] || t.status)}</span>
                  <span>${esc(t.reporter_name)} • ${esc(t.department)}</span>
                </div>
              </div>
            </div>
          `
        )
        .join('');

      longEl.querySelectorAll('[data-rank-ticket]').forEach((el) => {
        el.addEventListener('click', () => {
          openHistoryDetailModal('it', Number(el.dataset.rankTicket));
        });
      });
    }
  }

  function renderAnalyticsView() {
    const thead = document.getElementById('analyticsThead');
    const tbody = document.getElementById('analyticsTbody');
    const statusFilterEl = document.getElementById('analyticsStatusFilter');
    const searchEl = document.getElementById('analyticsSearchInput');
    if (!thead || !tbody) return;

    const { total, departments, users, longest } = computeItAnalytics(historyItItems);

    setText('tabCountDepts', departments.length);
    setText('tabCountUsers', users.length);
    setText('tabCountLongest', longest.length);

    document.querySelectorAll('#analyticsTabs [data-analytics-tab]').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.analyticsTab === analyticsTab);
    });

    if (statusFilterEl) {
      statusFilterEl.style.display = analyticsTab === 'longest' ? '' : 'none';
    }

    const q = (searchEl?.value || '').trim().toLowerCase();
    const stFilter = statusFilterEl?.value || '';

    if (analyticsTab === 'departments') {
      setText('analyticsPageTitle', 'Departemen Paling Banyak Permasalahan');
      const rows = departments.filter((d) => !q || d.department.toLowerCase().includes(q));
      setText('analyticsCountInfo', `Menampilkan ${rows.length} dari ${departments.length} departemen (total ${total} tiket IT Problem)`);

      thead.innerHTML = `
        <tr class="table-head-row">
          <th style="width:72px; text-align:center;">Rank</th>
          <th style="min-width:220px;">Departemen</th>
          <th style="width:120px; text-align:right;">Total Tiket</th>
          <th style="width:110px; text-align:right;">OK (Selesai)</th>
          <th style="width:100px; text-align:right;">Aktif</th>
          <th style="width:100px; text-align:right;">Urgent</th>
          <th style="min-width:190px;">Proporsi</th>
          <th style="width:110px; text-align:center;">Aksi</th>
        </tr>
      `;

      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="table-empty-cell">Tidak ada data departemen.</td></tr>`;
        return;
      }

      const maxVal = departments[0]?.total || 1;
      tbody.innerHTML = rows
        .map((d) => {
          const rank = departments.indexOf(d) + 1;
          const barPct = Math.max(4, Math.round((d.total / maxVal) * 100));
          return `
            <tr data-an-dept="${esc(d.department)}">
              <td style="text-align:center;"><span class="rank-badge rank-${rank <= 3 ? rank : 'n'}">${rank}</span></td>
              <td><div class="cell-main">${esc(d.department)}</div></td>
              <td style="text-align:right; font-weight:700; color:var(--accent);">${d.total}</td>
              <td style="text-align:right; color:var(--green);">${d.completed}</td>
              <td style="text-align:right; color:var(--amber);">${d.active}</td>
              <td style="text-align:right; color:var(--red);">${d.urgent}</td>
              <td>
                <div style="display:flex; align-items:center; gap:8px;">
                  <div class="rank-bar-track" style="flex:1;"><div class="rank-bar-fill fill-blue" style="width:${barPct}%;"></div></div>
                  <span style="font-size:0.76rem; color:var(--text-muted); width:42px; text-align:right;">${d.pct}%</span>
                </div>
              </td>
              <td style="text-align:center;">
                <button type="button" class="btn btn-sm" data-go-dept="${esc(d.department)}">Lihat Tiket</button>
              </td>
            </tr>
          `;
        })
        .join('');

      tbody.querySelectorAll('[data-go-dept]').forEach((btn) => {
        btn.addEventListener('click', (ev) => {
          ev.stopPropagation();
          navigateToView('history_it', { department: btn.dataset.goDept });
        });
      });
      tbody.querySelectorAll('tr[data-an-dept]').forEach((tr) => {
        tr.addEventListener('click', () => {
          navigateToView('history_it', { department: tr.dataset.anDept });
        });
      });
    } else if (analyticsTab === 'users') {
      setText('analyticsPageTitle', 'User Paling Banyak Permasalahan');
      const rows = users.filter(
        (u) => !q || u.user.toLowerCase().includes(q) || u.department.toLowerCase().includes(q)
      );
      setText('analyticsCountInfo', `Menampilkan ${rows.length} dari ${users.length} user (total ${total} tiket IT Problem)`);

      thead.innerHTML = `
        <tr class="table-head-row">
          <th style="width:72px; text-align:center;">Rank</th>
          <th style="min-width:210px;">User Pelapor</th>
          <th style="width:165px;">Departemen</th>
          <th style="width:115px; text-align:right;">Total Tiket</th>
          <th style="width:105px; text-align:right;">OK (Selesai)</th>
          <th style="width:95px; text-align:right;">Aktif</th>
          <th style="min-width:175px;">Proporsi</th>
          <th style="width:135px;">Terakhir Lapor</th>
          <th style="width:110px; text-align:center;">Aksi</th>
        </tr>
      `;

      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="9" class="table-empty-cell">Tidak ada data user.</td></tr>`;
        return;
      }

      const maxVal = users[0]?.total || 1;
      tbody.innerHTML = rows
        .map((u) => {
          const rank = users.indexOf(u) + 1;
          const barPct = Math.max(4, Math.round((u.total / maxVal) * 100));
          return `
            <tr data-an-user="${esc(u.user)}">
              <td style="text-align:center;"><span class="rank-badge rank-${rank <= 3 ? rank : 'n'}">${rank}</span></td>
              <td><div class="cell-main">${esc(u.user)}</div></td>
              <td>${esc(u.department)}</td>
              <td style="text-align:right; font-weight:700; color:var(--purple);">${u.total}</td>
              <td style="text-align:right; color:var(--green);">${u.completed}</td>
              <td style="text-align:right; color:var(--amber);">${u.active}</td>
              <td>
                <div style="display:flex; align-items:center; gap:8px;">
                  <div class="rank-bar-track" style="flex:1;"><div class="rank-bar-fill fill-purple" style="width:${barPct}%;"></div></div>
                  <span style="font-size:0.76rem; color:var(--text-muted); width:42px; text-align:right;">${u.pct}%</span>
                </div>
              </td>
              <td><div class="cell-sub" style="margin-top:0;">${esc((u.lastAt || '-').slice(0, 16))}</div></td>
              <td style="text-align:center;">
                <button type="button" class="btn btn-sm" data-go-user="${esc(u.user)}">Lihat Tiket</button>
              </td>
            </tr>
          `;
        })
        .join('');

      tbody.querySelectorAll('[data-go-user]').forEach((btn) => {
        btn.addEventListener('click', (ev) => {
          ev.stopPropagation();
          navigateToView('history_it', { reporter: btn.dataset.goUser });
        });
      });
      tbody.querySelectorAll('tr[data-an-user]').forEach((tr) => {
        tr.addEventListener('click', () => {
          navigateToView('history_it', { reporter: tr.dataset.anUser });
        });
      });
    } else {
      setText('analyticsPageTitle', 'Permasalahan Paling Lama');
      const rows = longest.filter((t) => {
        if (stFilter && t.status !== stFilter) return false;
        if (!q) return true;
        const hay = `${t.queue_number || ''} ${t.ticket_code || ''} ${t.subject || ''} ${t.reporter_name || ''} ${t.department || ''} ${t.category || ''} ${t.handled_by || ''}`.toLowerCase();
        return hay.includes(q);
      });
      setText('analyticsCountInfo', `Menampilkan ${rows.length} dari ${longest.length} permasalahan IT (diurutkan dari durasi terlama)`);

      thead.innerHTML = `
        <tr class="table-head-row">
          <th style="width:68px; text-align:center;">Rank</th>
          <th style="width:125px;">Antrian / Kode</th>
          <th style="min-width:230px;">Permasalahan</th>
          <th style="width:140px;">Pelapor</th>
          <th style="width:130px;">Departemen</th>
          <th style="width:130px;">Status</th>
          <th style="width:130px;">Durasi</th>
          <th style="width:120px;">DT Repair</th>
          <th style="width:125px;">DT Sparepart</th>
          <th style="width:120px;">Teknisi IT</th>
          <th style="width:82px; text-align:center;">Aksi</th>
        </tr>
      `;

      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="11" class="table-empty-cell">Tidak ada data permasalahan.</td></tr>`;
        return;
      }

      tbody.innerHTML = rows
        .map((t) => {
          const rank = longest.indexOf(t) + 1;
          return `
            <tr data-an-ticket="${t.id}">
              <td style="text-align:center;"><span class="rank-badge rank-${rank <= 3 ? rank : 'n'}">${rank}</span></td>
              <td>
                <span class="queue-chip">${esc(t.queue_number)}</span>
                <div class="cell-sub">${esc(t.ticket_code || '')}</div>
              </td>
              <td>
                <div class="cell-main cell-clamp">${esc(t.subject)}</div>
                <div class="cell-sub cell-clamp">${esc(t.category || '')}</div>
              </td>
              <td>${esc(t.reporter_name)}</td>
              <td>${esc(t.department)}</td>
              <td><span class="badge st-${esc(t.status)}">${esc(STATUS_LABEL[t.status] || t.status)}</span></td>
              <td><span class="rank-duration ${t.ongoing ? 'is-ongoing' : ''}">${esc(t.durationLabel)}</span></td>
              <td>${esc(t.downtime_repair_label || formatDowntimeSec(t.downtime_repair_seconds))}</td>
              <td>${esc(t.downtime_sparepart_label || formatDowntimeSec(t.downtime_sparepart_seconds))}</td>
              <td>${esc(t.handled_by || '-')}</td>
              <td style="text-align:center;">
                <button type="button" class="btn btn-sm" data-open-an-ticket="${t.id}">Detail</button>
              </td>
            </tr>
          `;
        })
        .join('');

      tbody.querySelectorAll('[data-open-an-ticket]').forEach((btn) => {
        btn.addEventListener('click', (ev) => {
          ev.stopPropagation();
          openHistoryDetailModal('it', Number(btn.dataset.openAnTicket));
        });
      });
      tbody.querySelectorAll('tr[data-an-ticket]').forEach((tr) => {
        tr.addEventListener('click', () => {
          openHistoryDetailModal('it', Number(tr.dataset.anTicket));
        });
      });
    }
  }

  // =========================================================================
  // VIEW 2: IT PROBLEM (TIDAK MENAMPILKAN STATUS OK + FILTER STATUS)
  // =========================================================================
  async function loadTickets(silent = false) {
    if (currentView !== 'it_problem') return;
    const search = document.getElementById('searchInput').value.trim();
    const priority = document.getElementById('filterPriority').value;
    const category = document.getElementById('filterCategory').value;

    const allowedStatuses = ['active', 'pending', 'in_progress', 'waiting_sparepart'];
    const queryStatus = allowedStatuses.includes(itStatusFilter) ? itStatusFilter : 'active';

    try {
      const params = new URLSearchParams();
      params.set('status', queryStatus);
      if (search) params.set('search', search);
      if (priority) params.set('priority', priority);
      if (category) params.set('category', category);

      const res = await apiFetch(`/api/tickets?${params.toString()}`);
      const raw = Array.isArray(res.data) ? res.data : [];

      // Pastikan tiket OK (completed) & dibatalkan tidak pernah tampil di halaman IT Problem
      tickets = raw.filter((t) => t.status !== 'completed' && t.status !== 'cancelled');
      renderTicketList();

      if (selectedTicketId) {
        const stillExists = tickets.find((t) => Number(t.id) === Number(selectedTicketId));
        if (stillExists) {
          renderDetail(stillExists, silent);
        } else if (!silent) {
          selectedTicketId = null;
          selectedTicketDetail = null;
          renderEmptyDetail();
        }
      } else if (tickets.length > 0 && !silent) {
        selectTicket(Number(tickets[0].id));
      } else if (tickets.length === 0 && !silent) {
        renderEmptyDetail();
      }
    } catch (err) {
      if (!silent) {
        document.getElementById('ticketList').innerHTML = `
          <div style="text-align:center; padding:26px 14px; color:var(--red); font-size:0.84rem;">
            Gagal mengambil data dari server CI4:<br><strong>${esc(err.message)}</strong><br><br>
            Pastikan Laragon/Apache berjalan dan cek tombol <strong>Pengaturan</strong>.
          </div>
        `;
      }
    }
  }

  function renderTicketList() {
    const container = document.getElementById('ticketList');
    if (!tickets.length) {
      container.innerHTML = `
        <div style="text-align:center; padding:34px 16px; color:var(--text-muted); font-size:0.85rem;">
          Tidak ada tiket aktif.
        </div>
      `;
      return;
    }

    container.innerHTML = tickets
      .map((t) => {
        const isSel = Number(t.id) === Number(selectedTicketId);
        const prioClass =
          t.priority === 'critical'
            ? 'critical-card'
            : t.priority === 'high'
            ? 'high-card'
            : '';
        return `
          <div class="ticket-card ${isSel ? 'selected' : ''} ${prioClass}" data-id="${t.id}">
            <div class="tc-top">
              <div style="display:flex; align-items:center; gap:6px;">
                <span class="queue-chip">${esc(t.queue_number)}</span>
                <span class="badge pr-${esc(t.priority)}">${esc(PRIO_LABEL[t.priority] || t.priority)}</span>
              </div>
              <span class="badge st-${esc(t.status)}">${esc(STATUS_LABEL[t.status] || t.status)}</span>
            </div>
            <div class="tc-subject">${esc(t.subject)}</div>
            <div class="tc-meta">
              <span>${esc(t.reporter_name)} • ${esc(t.department)}</span>
              <span>${esc((t.created_at || '').slice(11, 16))}</span>
            </div>
            <div style="font-size:0.72rem; color:var(--text-muted); margin-top:4px;">
              ${esc(t.category)}${t.location && t.location !== '-' ? ' • ' + esc(t.location) : ''}
            </div>
          </div>
        `;
      })
      .join('');

    container.querySelectorAll('.ticket-card').forEach((card) => {
      card.addEventListener('click', () => {
        selectTicket(Number(card.dataset.id));
      });
    });
  }

  async function selectTicket(id) {
    selectedTicketId = id;
    renderTicketList();

    const cached = tickets.find((t) => Number(t.id) === Number(id));
    if (cached) {
      renderDetail(cached, false);
    }

    try {
      const res = await apiFetch(`/api/tickets/${id}`);
      if (res.data) {
        selectedTicketDetail = res.data;
        renderDetail(res.data, false);
      }
    } catch (e) {}
  }

  function renderEmptyDetail() {
    const pane = document.getElementById('detailPane');
    delete pane.dataset.ticketId;
    delete pane.dataset.progId;
    selectedTicketDetail = null;
    pane.innerHTML = `
      <div class="empty-detail">
        <svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
          <rect x="3" y="4" width="18" height="14" rx="2"></rect>
          <line x1="8" y1="21" x2="16" y2="21"></line>
          <line x1="12" y1="18" x2="12" y2="21"></line>
        </svg>
        <div style="font-size:1rem; font-weight:700; color:var(--text);">Pilih Tiket Antrian</div>
      </div>
    `;
  }

  function renderLogsInnerHtml(logs) {
    if (!Array.isArray(logs) || logs.length === 0) return '';
    return `
      <div class="section-card">
        <h3 class="section-title">Riwayat Aktivitas</h3>
        <div style="display:flex; flex-direction:column; gap:8px;">
          ${logs
            .map(
              (l) => `
              <div style="font-size:0.8rem; color:var(--text-soft); border-left:2px solid var(--accent); padding-left:10px;">
                <div style="font-weight:700; color:var(--text);">${esc(l.action.toUpperCase())} &bull; ${esc(l.actor)}</div>
                <div style="color:var(--text-muted);">${esc(l.note || '')} (${esc(l.created_at || '')})</div>
              </div>
            `
            )
            .join('')}
        </div>
      </div>
    `;
  }

  function renderDetail(t, preserveDraft = false) {
    const pane = document.getElementById('detailPane');
    delete pane.dataset.progId;

    if (
      !Array.isArray(t.logs) &&
      selectedTicketDetail &&
      Number(selectedTicketDetail.id) === Number(t.id) &&
      Array.isArray(selectedTicketDetail.logs)
    ) {
      t = { ...t, logs: selectedTicketDetail.logs };
    }

    if (preserveDraft && pane.dataset.ticketId === String(t.id)) {
      const formEl = document.getElementById('completeForm');
      if (formEl && t.status !== 'completed') {
        return;
      }
      const activeEl = document.activeElement;
      if (activeEl && pane.contains(activeEl) && ['TEXTAREA', 'INPUT'].includes(activeEl.tagName)) {
        return;
      }
    }

    pane.dataset.ticketId = String(t.id);
    if (Array.isArray(t.logs)) {
      selectedTicketDetail = t;
    }

    const isCompleted = t.status === 'completed';
    const dtInfo = computeLiveTicketDowntime(t);
    const dtRepairMeta = getDowntimeStateMeta(t.status, 'repair', dtInfo.workingNow);
    const dtSparepartMeta = getDowntimeStateMeta(t.status, 'sparepart', dtInfo.workingNow);

    const attachmentHtml = t.attachment_url
      ? `
        <div style="margin-top:12px;">
          <div class="info-label" style="margin-bottom:6px;">Lampiran Foto / Screenshot User</div>
          <img src="${esc(t.attachment_url)}" alt="Lampiran"
               id="attachmentPreview"
               style="max-width:100%; max-height:260px; border-radius:10px; border:1px solid rgba(148,163,184,0.25); cursor:pointer;"
               title="Klik untuk buka ukuran penuh di browser">
        </div>
      `
      : '';

    const completedHtml = isCompleted
      ? `
          <div class="completed-banner">
            <h3>Status Penanganan: OK (Tiket Selesai)</h3>
            <div style="font-size:0.78rem; color:#a8e6a0; margin-bottom:10px; line-height:1.55;">
              Teknisi: <strong>${esc(t.handled_by || '-')}</strong> &bull;
              Mulai: <strong>${esc(t.started_at || '-')}</strong> &bull;
              Selesai: <strong>${esc(t.completed_at || '-')}</strong> &bull;
              Downtime Repair: <strong>${esc(t.downtime_repair_label || dtInfo.repairLabel)}</strong> &bull;
              Downtime Sparepart: <strong>${esc(t.downtime_sparepart_label || dtInfo.sparepartLabel)}</strong>
            </div>
            <div class="info-label" style="color:var(--green); margin-bottom:4px;">Hasil Analisis Permasalahan</div>
            <div class="solution-block">${esc(t.root_cause_analysis || '-')}</div>
            <div class="info-label" style="color:var(--green); margin-bottom:4px;">Cara Mengatasinya / Langkah Solusi</div>
            <div class="solution-block">${esc(t.resolution_steps || '-')}</div>
            ${
              t.it_notes
                ? `<div class="info-label" style="color:var(--green); margin-bottom:4px;">Catatan Tambahan IT</div>
                   <div class="solution-block">${esc(t.it_notes)}</div>`
                : ''
            }
          </div>
        `
      : `
          <div class="section-card" style="border-color: rgba(59,130,246,0.35);">
            <h3 class="section-title">
              <span>Penanganan &amp; Penyelesaian Tiket</span>
              <span class="badge st-${esc(t.status)}" id="sectionStatusBadge">${esc(STATUS_LABEL[t.status] || t.status)}</span>
            </h3>

            <form id="completeForm">
              <div class="form-field">
                <div class="status-label-row">
                  <label>Status Penanganan <span class="req">*</span></label>
                  <span class="status-save-hint" id="statusSaveHint"></span>
                </div>
                <div class="status-selector" id="statusSelector">
                  <label class="status-opt opt-waiting">
                    <input type="radio" name="handlingStatus" value="pending" ${t.status === 'pending' ? 'checked' : ''}>
                    <span>Waiting</span>
                  </label>
                  <label class="status-opt opt-repair">
                    <input type="radio" name="handlingStatus" value="in_progress" ${t.status === 'in_progress' ? 'checked' : ''}>
                    <span>On Repair</span>
                  </label>
                  <label class="status-opt opt-sparepart">
                    <input type="radio" name="handlingStatus" value="waiting_sparepart" ${t.status === 'waiting_sparepart' ? 'checked' : ''}>
                    <span>Waiting Sparepart</span>
                  </label>
                </div>
              </div>

              <div class="form-field">
                <label for="inpHandledBy">Nama Teknisi IT <span class="req">*</span></label>
                <input type="text" id="inpHandledBy" class="text-input" required
                       value="${esc(t.handled_by || config.technicianName || 'Tim IT Support')}">
              </div>

              <div class="form-field">
                <label for="inpAnalysis">Hasil Analisis Permasalahan <span class="req">*</span></label>
                <textarea id="inpAnalysis" class="textarea-input">${esc(t.root_cause_analysis || '')}</textarea>
              </div>

              <div class="form-field">
                <label for="inpResolution">Cara Mengatasinya <span class="req">*</span></label>
                <textarea id="inpResolution" class="textarea-input">${esc(t.resolution_steps || '')}</textarea>
              </div>

              <div class="form-field">
                <label for="inpNotes">Catatan Tambahan</label>
                <input type="text" id="inpNotes" class="text-input"
                       value="${esc(t.it_notes || '')}">
              </div>

              <div style="display:flex; align-items:center; justify-content:flex-end; gap:10px; margin-top:14px;">
                <button type="submit" class="btn btn-green" id="btnCompleteSubmit" style="padding:10px 24px; font-size:0.9rem; flex-shrink:0;">
                  Selesai
                </button>
              </div>
            </form>
          </div>
        `;

    const logsHtml = `<div id="logsSectionContainer">${renderLogsInnerHtml(t.logs)}</div>`;

    const headerActionHtml = isCompleted
      ? `
          <span class="locked-badge" title="Tiket sudah selesai (status OK) dan terkunci permanen">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
              <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            Selesai (OK) &bull; Terkunci
          </span>
        `
      : `
          <button type="button" class="btn btn-red-outline" id="btnDeleteSingleTicket" title="Hapus tiket antrian ini">
            Hapus Tiket
          </button>
        `;

    pane.innerHTML = `
      <div class="detail-header">
        <div>
          <div style="display:flex; align-items:center; gap:10px;">
            <span class="detail-queue-big">${esc(t.queue_number)}</span>
            <span class="badge st-${esc(t.status)}" id="detailHeaderStatusBadge" style="font-size:0.78rem; padding:4px 10px;">${esc(STATUS_LABEL[t.status] || t.status)}</span>
            <span class="badge pr-${esc(t.priority)}" style="font-size:0.78rem; padding:4px 10px;">Urgensi: ${esc(PRIO_LABEL[t.priority] || t.priority)}</span>
          </div>
          <div class="detail-subject">${esc(t.subject)}</div>
          <div style="font-size:0.8rem; color:var(--text-muted);">
            Kode Tiket: <code style="color:var(--accent); font-weight:600;">${esc(t.ticket_code)}</code> &bull; Masuk: ${esc(t.created_at)}
          </div>
        </div>
        <div>
          ${headerActionHtml}
        </div>
      </div>

      <div class="info-grid">
        <div class="info-box">
          <div class="info-label">Pelapor</div>
          <div class="info-val">${esc(t.reporter_name)}${t.employee_id ? ` (${esc(t.employee_id)})` : ''}</div>
        </div>
        <div class="info-box">
          <div class="info-label">Departemen</div>
          <div class="info-val">${esc(t.department)}</div>
        </div>
        <div class="info-box">
          <div class="info-label">Lokasi / Line / PC</div>
          <div class="info-val">${esc(t.location)}</div>
        </div>
        <div class="info-box">
          <div class="info-label">Kategori Masalah</div>
          <div class="info-val">${esc(t.category)}</div>
        </div>
        <div class="info-box">
          <div class="info-label">Kontak / Ext</div>
          <div class="info-val">${esc(t.contact_ext || '-')}</div>
        </div>
        <div class="info-box">
          <div class="info-label">Teknisi IT</div>
          <div class="info-val" id="detailTechName">${esc(t.handled_by || 'Belum ditugaskan')}</div>
        </div>
      </div>

      <div class="time-grid">
        <div class="time-box time-created">
          <div class="info-label">Waktu Antrian Dibuat</div>
          <div class="time-val">${esc(t.created_at || '-')}</div>
        </div>
        <div class="time-box time-started">
          <div class="info-label">Waktu Mulai Penanganan</div>
          <div class="time-val ${t.started_at ? '' : 'is-empty'}" id="detailStartedAt">${esc(t.started_at || 'Belum dimulai')}</div>
        </div>
        <div class="time-box time-completed">
          <div class="info-label">Waktu Selesai Penanganan</div>
          <div class="time-val ${t.completed_at ? '' : 'is-empty'}" id="detailCompletedAt">${esc(t.completed_at || 'Belum selesai')}</div>
        </div>
      </div>

      <div class="downtime-grid">
        <div class="time-box time-downtime-repair">
          <div class="downtime-head">
            <div class="info-label">Downtime On Repair</div>
            <span class="dt-state-pill ${dtRepairMeta.cls}" id="detailDowntimeRepairState">${esc(dtRepairMeta.text)}</span>
          </div>
          <div class="time-val" id="detailDowntimeRepairVal">${esc(t.downtime_repair_label || dtInfo.repairLabel)}</div>
        </div>
        <div class="time-box time-downtime-sparepart">
          <div class="downtime-head">
            <div class="info-label">Downtime Waiting Sparepart</div>
            <span class="dt-state-pill ${dtSparepartMeta.cls}" id="detailDowntimeSparepartState">${esc(dtSparepartMeta.text)}</span>
          </div>
          <div class="time-val" id="detailDowntimeSparepartVal">${esc(t.downtime_sparepart_label || dtInfo.sparepartLabel)}</div>
        </div>
      </div>

      <div class="section-card">
        <h3 class="section-title">Deskripsi Keluhan User</h3>
        <div class="desc-text">${esc(t.description)}</div>
        ${attachmentHtml}
      </div>

      ${completedHtml}
      ${logsHtml}
    `;

    const attachImg = document.getElementById('attachmentPreview');
    if (attachImg && t.attachment_url) {
      attachImg.addEventListener('click', () => window.itDesktop.openExternal(t.attachment_url));
    }

    const completeForm = document.getElementById('completeForm');
    if (completeForm) {
      const submitBtn = document.getElementById('btnCompleteSubmit');
      const statusSelector = document.getElementById('statusSelector');
      const statusSaveHint = document.getElementById('statusSaveHint');
      const statusRadios = Array.from(completeForm.querySelectorAll('input[name="handlingStatus"]'));
      let currentStatus = t.status;
      let isSavingStatus = false;

      const setRadiosDisabled = (disabled) => {
        statusRadios.forEach((radio) => {
          radio.disabled = disabled;
        });
        if (statusSelector) {
          statusSelector.classList.toggle('is-saving', disabled);
        }
      };

      statusRadios.forEach((radio) => {
        radio.addEventListener('change', async () => {
          if (!radio.checked || isSavingStatus) return;
          const chosenStatus = radio.value;
          if (chosenStatus === currentStatus) return;

          const prevStatus = currentStatus;
          const handledBy = document.getElementById('inpHandledBy').value.trim();
          const analysis = document.getElementById('inpAnalysis').value.trim();
          const resolution = document.getElementById('inpResolution').value.trim();
          const notes = document.getElementById('inpNotes').value.trim();

          isSavingStatus = true;
          setRadiosDisabled(true);
          if (statusSaveHint) {
            statusSaveHint.textContent = 'Menyimpan ke database...';
            statusSaveHint.className = 'status-save-hint saving';
          }

          try {
            if (handledBy && handledBy !== config.technicianName) {
              config = await window.itDesktop.saveConfig({ technicianName: handledBy });
            }

            const res = await apiFetch(`/api/tickets/${t.id}/status`, {
              method: 'POST',
              body: {
                status: chosenStatus,
                handled_by: handledBy || 'Tim IT Support',
                root_cause_analysis: analysis,
                resolution_steps: resolution,
                it_notes: notes,
              },
            });

            const updated = res.data || { ...t, status: chosenStatus, handled_by: handledBy || 'Tim IT Support' };
            currentStatus = updated.status;
            selectedTicketDetail = updated;

            const stLabel = STATUS_LABEL[currentStatus] || currentStatus;
            const headerBadge = document.getElementById('detailHeaderStatusBadge');
            if (headerBadge) {
              headerBadge.className = `badge st-${currentStatus}`;
              headerBadge.textContent = stLabel;
            }
            const sectionBadge = document.getElementById('sectionStatusBadge');
            if (sectionBadge) {
              sectionBadge.className = `badge st-${currentStatus}`;
              sectionBadge.textContent = stLabel;
            }
            const techEl = document.getElementById('detailTechName');
            if (techEl) techEl.textContent = updated.handled_by || 'Belum ditugaskan';
            const startedEl = document.getElementById('detailStartedAt');
            if (startedEl) {
              startedEl.textContent = updated.started_at || 'Belum dimulai';
              startedEl.classList.toggle('is-empty', !updated.started_at);
            }
            refreshActiveDetailDowntimeUi();
            const logsContainer = document.getElementById('logsSectionContainer');
            if (logsContainer && Array.isArray(updated.logs)) {
              logsContainer.innerHTML = renderLogsInnerHtml(updated.logs);
            }
            if (statusSaveHint) {
              statusSaveHint.textContent = `Tersimpan (${stLabel})`;
              statusSaveHint.className = 'status-save-hint saved';
            }

            showToast(`Status tiket ${t.queue_number} diperbarui menjadi ${stLabel}.`, 'success');
            await Promise.all([pollSummary(), loadTickets(true)]);
          } catch (err) {
            statusRadios.forEach((r) => {
              r.checked = r.value === prevStatus;
            });
            if (statusSaveHint) {
              statusSaveHint.textContent = 'Gagal menyimpan — coba lagi';
              statusSaveHint.className = 'status-save-hint';
            }
            showToast(`Gagal memperbarui status: ${err.message}`, 'error');
          } finally {
            isSavingStatus = false;
            setRadiosDisabled(false);
          }
        });
      });

      completeForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (isSavingStatus) {
          showToast('Sedang menyimpan perubahan status, tunggu sebentar...', 'info');
          return;
        }

        const handledBy = document.getElementById('inpHandledBy').value.trim();
        const analysisEl = document.getElementById('inpAnalysis');
        const resolutionEl = document.getElementById('inpResolution');
        const analysis = analysisEl.value.trim();
        const resolution = resolutionEl.value.trim();
        const notes = document.getElementById('inpNotes').value.trim();

        if (!analysis) {
          showToast('Hasil analisis permasalahan wajib diisi sebelum menekan Selesai.', 'error');
          analysisEl.focus();
          return;
        }
        if (!resolution) {
          showToast('Cara mengatasinya / langkah penyelesaian wajib diisi sebelum menekan Selesai.', 'error');
          resolutionEl.focus();
          return;
        }

        const confirmed = window.confirm(
          `Selesaikan tiket ${t.queue_number} dengan status OK?\n\nSetelah selesai, tiket akan terkunci permanen dan berpindah ke Histori IT Problem.`
        );
        if (!confirmed) return;

        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyelesaikan...';
        setRadiosDisabled(true);

        try {
          if (handledBy && handledBy !== config.technicianName) {
            config = await window.itDesktop.saveConfig({ technicianName: handledBy });
          }

          const res = await apiFetch(`/api/tickets/${t.id}/complete`, {
            method: 'POST',
            body: {
              handled_by: handledBy || 'Tim IT Support',
              root_cause_analysis: analysis,
              resolution_steps: resolution,
              it_notes: notes,
            },
          });

          const completedTicket = res.data || {
            ...t,
            status: 'completed',
            handled_by: handledBy || 'Tim IT Support',
            root_cause_analysis: analysis,
            resolution_steps: resolution,
            it_notes: notes || null,
          };
          selectedTicketDetail = completedTicket;

          showToast(`Tiket ${t.queue_number} selesai (OK) dan dipindahkan ke Histori IT Problem!`, 'success');
          renderDetail(completedTicket, false);
          await Promise.all([pollSummary(), loadTickets(true)]);
        } catch (err) {
          showToast(`Gagal menyelesaikan tiket: ${err.message}`, 'error');
          submitBtn.disabled = false;
          submitBtn.textContent = 'Selesai';
          setRadiosDisabled(false);
        }
      });
    }

    const deleteBtn = document.getElementById('btnDeleteSingleTicket');
    if (deleteBtn) {
      deleteBtn.addEventListener('click', async () => {
        const stText = STATUS_LABEL[t.status] || t.status;
        const ok = window.confirm(
          `Hapus permanen antrian ${t.queue_number} (${t.reporter_name} — Status: ${stText})?\n\nData tiket dan riwayatnya akan dihapus dari database.`
        );
        if (!ok) return;

        deleteBtn.disabled = true;
        deleteBtn.textContent = 'Menghapus...';
        try {
          await apiFetch(`/api/tickets/${t.id}/delete`, { method: 'POST' });
          selectedTicketId = null;
          selectedTicketDetail = null;
          renderEmptyDetail();
          showToast(`Antrian ${t.queue_number} berhasil dihapus.`, 'success');
          await Promise.all([pollSummary(), loadTickets(true)]);
        } catch (err) {
          showToast(`Gagal menghapus tiket: ${err.message}`, 'error');
          deleteBtn.disabled = false;
          deleteBtn.textContent = 'Hapus Tiket';
        }
      });
    }
  }

  // =========================================================================
  // VIEW 3: REQUEST PROGRAM (TIDAK MENAMPILKAN STATUS OK + FILTER STATUS)
  // =========================================================================
  async function loadProgramRequests(silent = false) {
    if (currentView !== 'request_program') return;
    const search = document.getElementById('programSearchInput')?.value.trim() || '';
    const allowedStatuses = ['not_completed', 'waiting', 'in_progress', 'delay', 'declined'];
    const status = allowedStatuses.includes(progStatusFilter) ? progStatusFilter : 'not_completed';

    try {
      const params = new URLSearchParams();
      params.set('status', status);
      if (search) params.set('search', search);

      const res = await apiFetch(`/api/program-requests?${params.toString()}`);
      const raw = Array.isArray(res.data) ? res.data : [];

      // Pastikan status OK (completed) tidak pernah tampil di halaman Request Program
      programRequests = raw.filter((r) => r.status !== 'completed');
      renderProgramRequestList();

      if (selectedProgramId) {
        const stillExists = programRequests.find((r) => Number(r.id) === Number(selectedProgramId));
        if (stillExists) {
          renderProgramDetail(stillExists, silent);
        } else if (!silent) {
          selectedProgramId = null;
          selectedProgramDetail = null;
          renderEmptyProgramDetail();
        }
      } else if (programRequests.length > 0 && !silent) {
        selectProgramRequest(Number(programRequests[0].id));
      } else if (programRequests.length === 0 && !silent) {
        renderEmptyProgramDetail();
      }
    } catch (err) {
      if (!silent) {
        document.getElementById('ticketList').innerHTML = `
          <div style="text-align:center; padding:26px 14px; color:var(--red); font-size:0.84rem;">
            Gagal mengambil data Request Program:<br><strong>${esc(err.message)}</strong>
          </div>
        `;
      }
    }
  }

  function renderProgramRequestList() {
    const container = document.getElementById('ticketList');
    if (!programRequests.length) {
      container.innerHTML = `
        <div style="text-align:center; padding:34px 16px; color:var(--text-muted); font-size:0.85rem;">
          Tidak ada Request Program aktif.
        </div>
      `;
      return;
    }

    container.innerHTML = programRequests
      .map((r) => {
        const isSel = Number(r.id) === Number(selectedProgramId);
        return `
          <div class="ticket-card ${isSel ? 'selected' : ''}" data-prog-id="${r.id}">
            <div class="tc-top">
              <div style="display:flex; align-items:center; gap:6px;">
                <span class="queue-chip">${esc(r.queue_number)}</span>
                ${r.flowchart_url ? '<span class="badge st-cancelled">Flowchart</span>' : ''}
              </div>
              <span class="badge st-${esc(r.status)}">${esc(PROG_STATUS_LABEL[r.status] || r.status)}</span>
            </div>
            <div class="tc-subject">${esc(r.program_name)}</div>
            <div class="tc-meta">
              <span>${esc(r.reporter_name)} • ${esc(r.department)}</span>
              <span>${esc((r.created_at || '').slice(11, 16))}</span>
            </div>
            <div style="font-size:0.72rem; color:var(--text-muted); margin-top:4px;">
              Tujuan: ${esc(r.program_purpose)}
            </div>
          </div>
        `;
      })
      .join('');

    container.querySelectorAll('[data-prog-id]').forEach((card) => {
      card.addEventListener('click', () => {
        selectProgramRequest(Number(card.dataset.progId));
      });
    });
  }

  async function selectProgramRequest(id) {
    selectedProgramId = id;
    renderProgramRequestList();

    const cached = programRequests.find((r) => Number(r.id) === Number(id));
    if (cached) {
      renderProgramDetail(cached, false);
    }

    try {
      const res = await apiFetch(`/api/program-requests/${id}`);
      if (res.data) {
        selectedProgramDetail = res.data;
        renderProgramDetail(res.data, false);
      }
    } catch (e) {}
  }

  function renderEmptyProgramDetail() {
    const pane = document.getElementById('detailPane');
    delete pane.dataset.ticketId;
    delete pane.dataset.progId;
    selectedProgramDetail = null;
    pane.innerHTML = `
      <div class="empty-detail">
        <svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
          <polyline points="16 18 22 12 16 6"></polyline>
          <polyline points="8 6 2 12 8 18"></polyline>
        </svg>
        <div style="font-size:1rem; font-weight:700; color:var(--text);">Pilih Request Program</div>
      </div>
    `;
  }

  function renderProgramDetail(r, preserveDraft = false) {
    const pane = document.getElementById('detailPane');
    delete pane.dataset.ticketId;

    if (
      !Array.isArray(r.logs) &&
      selectedProgramDetail &&
      Number(selectedProgramDetail.id) === Number(r.id) &&
      Array.isArray(selectedProgramDetail.logs)
    ) {
      r = { ...r, logs: selectedProgramDetail.logs };
    }

    if (preserveDraft && pane.dataset.progId === String(r.id)) {
      const formEl = document.getElementById('programStatusForm');
      if (formEl && r.status !== 'completed') {
        return;
      }
    }

    pane.dataset.progId = String(r.id);
    if (Array.isArray(r.logs)) {
      selectedProgramDetail = r;
    }

    const isCompleted = r.status === 'completed';

    const flowchartHtml = r.flowchart_url
      ? `
        <div style="margin-top:14px;">
          <div class="info-label" style="margin-bottom:6px;">Lampiran Flowchart</div>
          ${
            r.flowchart_is_image
              ? `<img src="${esc(r.flowchart_url)}" alt="Flowchart" id="flowchartImgPreview"
                      style="max-width:100%; max-height:280px; border-radius:10px; border:1px solid rgba(148,163,184,0.25); cursor:pointer; display:block; margin-bottom:8px;"
                      title="Klik untuk buka ukuran penuh di browser">`
              : ''
          }
          <div class="flowchart-card">
            <div style="font-size:0.85rem; font-weight:700; color:var(--text);">${esc(r.flowchart_original_name || 'Lampiran Flowchart')}</div>
            <button type="button" class="btn btn-blue" id="btnOpenFlowchart">Buka / Unduh Flowchart</button>
          </div>
        </div>
      `
      : '';

    const handlingHtml = isCompleted
      ? `
        <div class="completed-banner">
          <h3>Status Request Program: OK (Selesai &amp; Terkunci)</h3>
          <div style="font-size:0.78rem; color:#a8e6a0; margin-bottom:10px;">
            PIC IT: <strong>${esc(r.handled_by || '-')}</strong> &bull;
            Mulai: <strong>${esc(r.started_at || '-')}</strong> &bull;
            Selesai: <strong>${esc(r.completed_at || '-')}</strong>
          </div>
          ${
            r.it_notes
              ? `<div class="info-label" style="color:var(--green); margin-bottom:4px;">Catatan IT</div>
                 <div class="solution-block">${esc(r.it_notes)}</div>`
              : ''
          }
        </div>
      `
      : `
        <div class="section-card" style="border-color: rgba(59,130,246,0.35);">
          <h3 class="section-title">
            <span>Status &amp; Pengerjaan Request Program</span>
            <span class="badge st-${esc(r.status)}" id="progSectionBadge">${esc(PROG_STATUS_LABEL[r.status] || r.status)}</span>
          </h3>

          <form id="programStatusForm">
            <div class="form-field">
              <div class="status-label-row">
                <label>Status Pengerjaan <span class="req">*</span></label>
                <span class="status-save-hint" id="progSaveHint"></span>
              </div>
              <div class="status-selector cols-4" id="progStatusSelector">
                <label class="status-opt opt-waiting">
                  <input type="radio" name="progStatus" value="waiting" ${r.status === 'waiting' ? 'checked' : ''}>
                  <span>Waiting</span>
                </label>
                <label class="status-opt opt-repair">
                  <input type="radio" name="progStatus" value="in_progress" ${r.status === 'in_progress' ? 'checked' : ''}>
                  <span>In Progress</span>
                </label>
                <label class="status-opt opt-delay">
                  <input type="radio" name="progStatus" value="delay" ${r.status === 'delay' ? 'checked' : ''}>
                  <span>Delay</span>
                </label>
                <label class="status-opt opt-declined">
                  <input type="radio" name="progStatus" value="declined" ${r.status === 'declined' ? 'checked' : ''}>
                  <span>Declined</span>
                </label>
              </div>
            </div>

            <div class="form-field">
              <label for="inpProgHandledBy">PIC / Developer IT <span class="req">*</span></label>
              <input type="text" id="inpProgHandledBy" class="text-input" required
                     value="${esc(r.handled_by || config.technicianName || 'Tim IT Support')}">
            </div>

            <div class="form-field">
              <label for="inpProgNotes">Catatan IT</label>
              <textarea id="inpProgNotes" class="textarea-input">${esc(r.it_notes || '')}</textarea>
            </div>

            <div style="display:flex; align-items:center; justify-content:flex-end; gap:10px; margin-top:14px;">
              <button type="submit" class="btn btn-green" id="btnProgComplete" style="padding:10px 24px; font-size:0.9rem; flex-shrink:0;">
                Selesai
              </button>
            </div>
          </form>
        </div>
      `;

    const headerActionHtml = isCompleted
      ? `
        <span class="locked-badge" title="Request Program sudah selesai (OK) dan terkunci permanen">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
          </svg>
          Selesai (OK) &bull; Terkunci
        </span>
      `
      : `
        <button type="button" class="btn btn-red-outline" id="btnDeleteProgramReq">Hapus Request</button>
      `;

    pane.innerHTML = `
      <div class="detail-header">
        <div>
          <div style="display:flex; align-items:center; gap:10px;">
            <span class="detail-queue-big">${esc(r.queue_number)}</span>
            <span class="badge st-${esc(r.status)}" id="progHeaderBadge" style="font-size:0.78rem; padding:4px 10px;">${esc(PROG_STATUS_LABEL[r.status] || r.status)}</span>
            <span class="badge st-cancelled" style="font-size:0.75rem; padding:4px 10px;">Request Program</span>
          </div>
          <div class="detail-subject">${esc(r.program_name)}</div>
          <div style="font-size:0.8rem; color:var(--text-muted);">
            Kode Request: <code style="color:var(--accent); font-weight:600;">${esc(r.request_code)}</code> &bull; Diajukan: ${esc(r.created_at)}
          </div>
        </div>
        <div>${headerActionHtml}</div>
      </div>

      <div class="info-grid">
        <div class="info-box">
          <div class="info-label">User Pemohon</div>
          <div class="info-val">${esc(r.reporter_name)}</div>
        </div>
        <div class="info-box">
          <div class="info-label">Departement</div>
          <div class="info-val">${esc(r.department)}</div>
        </div>
        <div class="info-box">
          <div class="info-label">PC / IP Pengaju</div>
          <div class="info-val">${esc(r.location || '-')}</div>
        </div>
        <div class="info-box" style="grid-column: span 2;">
          <div class="info-label">Tujuan Program</div>
          <div class="info-val">${esc(r.program_purpose)}</div>
        </div>
        <div class="info-box">
          <div class="info-label">PIC IT</div>
          <div class="info-val" id="progTechName">${esc(r.handled_by || 'Belum ditugaskan')}</div>
        </div>
      </div>

      <div class="time-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
        <div class="time-box time-created">
          <div class="info-label">Waktu Request Dibuat</div>
          <div class="time-val">${esc(r.created_at || '-')}</div>
        </div>
        <div class="time-box time-started">
          <div class="info-label">Waktu Mulai Dikerjakan</div>
          <div class="time-val ${r.started_at ? '' : 'is-empty'}" id="progStartedAt">${esc(r.started_at || 'Belum dimulai')}</div>
        </div>
        <div class="time-box time-completed">
          <div class="info-label">Waktu Selesai (OK)</div>
          <div class="time-val ${r.completed_at ? '' : 'is-empty'}">${esc(r.completed_at || 'Belum selesai')}</div>
        </div>
      </div>

      <div class="section-card">
        <h3 class="section-title">Detail Kebutuhan Aplikasi &amp; Flowchart</h3>
        <div class="desc-text">${esc(r.detail)}</div>
        ${flowchartHtml}
      </div>

      ${handlingHtml}
      <div id="progLogsContainer">${renderLogsInnerHtml(r.logs)}</div>
    `;

    const openFc = () => r.flowchart_url && window.itDesktop.openExternal(r.flowchart_url);
    document.getElementById('btnOpenFlowchart')?.addEventListener('click', openFc);
    document.getElementById('flowchartImgPreview')?.addEventListener('click', openFc);

    const progForm = document.getElementById('programStatusForm');
    if (progForm) {
      const submitBtn = document.getElementById('btnProgComplete');
      const selector = document.getElementById('progStatusSelector');
      const hintEl = document.getElementById('progSaveHint');
      const radios = Array.from(progForm.querySelectorAll('input[name="progStatus"]'));
      let curStatus = r.status;
      let saving = false;

      const setDisabled = (dis) => {
        radios.forEach((el) => {
          el.disabled = dis;
        });
        selector?.classList.toggle('is-saving', dis);
      };

      radios.forEach((radio) => {
        radio.addEventListener('change', async () => {
          if (!radio.checked || saving) return;
          const nextStatus = radio.value;
          if (nextStatus === curStatus) return;

          const prevStatus = curStatus;
          const handledBy = document.getElementById('inpProgHandledBy').value.trim();
          const notes = document.getElementById('inpProgNotes').value.trim();

          saving = true;
          setDisabled(true);
          if (hintEl) {
            hintEl.textContent = 'Menyimpan ke database...';
            hintEl.className = 'status-save-hint saving';
          }

          try {
            if (handledBy && handledBy !== config.technicianName) {
              config = await window.itDesktop.saveConfig({ technicianName: handledBy });
            }

            const res = await apiFetch(`/api/program-requests/${r.id}/status`, {
              method: 'POST',
              body: {
                status: nextStatus,
                handled_by: handledBy || 'Tim IT Support',
                it_notes: notes,
              },
            });

            const updated = res.data || { ...r, status: nextStatus, handled_by: handledBy, it_notes: notes };
            curStatus = updated.status;
            selectedProgramDetail = updated;

            const stLabel = PROG_STATUS_LABEL[curStatus] || curStatus;
            const hBadge = document.getElementById('progHeaderBadge');
            if (hBadge) {
              hBadge.className = `badge st-${curStatus}`;
              hBadge.textContent = stLabel;
            }
            const sBadge = document.getElementById('progSectionBadge');
            if (sBadge) {
              sBadge.className = `badge st-${curStatus}`;
              sBadge.textContent = stLabel;
            }
            const techEl = document.getElementById('progTechName');
            if (techEl) techEl.textContent = updated.handled_by || 'Belum ditugaskan';
            const startEl = document.getElementById('progStartedAt');
            if (startEl) {
              startEl.textContent = updated.started_at || 'Belum dimulai';
              startEl.classList.toggle('is-empty', !updated.started_at);
            }
            const logsEl = document.getElementById('progLogsContainer');
            if (logsEl && Array.isArray(updated.logs)) {
              logsEl.innerHTML = renderLogsInnerHtml(updated.logs);
            }
            if (hintEl) {
              hintEl.textContent = `Tersimpan (${stLabel})`;
              hintEl.className = 'status-save-hint saved';
            }

            showToast(`Status Request ${r.queue_number} diubah menjadi ${stLabel}.`, 'success');
            await Promise.all([pollSummary(), loadProgramRequests(true)]);
          } catch (err) {
            radios.forEach((el) => {
              el.checked = el.value === prevStatus;
            });
            if (hintEl) {
              hintEl.textContent = 'Gagal menyimpan — coba lagi';
              hintEl.className = 'status-save-hint';
            }
            showToast(`Gagal mengubah status: ${err.message}`, 'error');
          } finally {
            saving = false;
            setDisabled(false);
          }
        });
      });

      progForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (saving) return;

        const handledBy = document.getElementById('inpProgHandledBy').value.trim();
        const notes = document.getElementById('inpProgNotes').value.trim();

        const ok = window.confirm(
          `Tandai Request Program ${r.queue_number} ("${r.program_name}") sebagai SELESAI (OK)?\n\nSetelah selesai, request akan terkunci permanen dan berpindah ke Histori Request Program.`
        );
        if (!ok) return;

        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyelesaikan...';
        setDisabled(true);

        try {
          if (handledBy && handledBy !== config.technicianName) {
            config = await window.itDesktop.saveConfig({ technicianName: handledBy });
          }

          const res = await apiFetch(`/api/program-requests/${r.id}/complete`, {
            method: 'POST',
            body: {
              handled_by: handledBy || 'Tim IT Support',
              it_notes: notes,
            },
          });

          const done = res.data || { ...r, status: 'completed', handled_by: handledBy, it_notes: notes };
          selectedProgramDetail = done;
          showToast(`Request Program ${r.queue_number} selesai (OK) dan dipindahkan ke Histori!`, 'success');
          renderProgramDetail(done, false);
          await Promise.all([pollSummary(), loadProgramRequests(true)]);
        } catch (err) {
          showToast(`Gagal menyelesaikan request: ${err.message}`, 'error');
          submitBtn.disabled = false;
          submitBtn.textContent = 'Selesai';
          setDisabled(false);
        }
      });
    }

    document.getElementById('btnDeleteProgramReq')?.addEventListener('click', async () => {
      const ok = window.confirm(
        `Hapus permanen Request Program ${r.queue_number} ("${r.program_name}")?\n\nData request dan lampiran flowchart akan dihapus dari database.`
      );
      if (!ok) return;
      try {
        await apiFetch(`/api/program-requests/${r.id}/delete`, { method: 'POST' });
        selectedProgramId = null;
        selectedProgramDetail = null;
        renderEmptyProgramDetail();
        showToast(`Request Program ${r.queue_number} berhasil dihapus.`, 'success');
        await Promise.all([pollSummary(), loadProgramRequests(true)]);
      } catch (err) {
        showToast(`Gagal menghapus: ${err.message}`, 'error');
      }
    });
  }

  // =========================================================================
  // VIEW 4: HISTORI IT PROBLEM (TABEL SEMUA IT PROBLEM + FILTER DI HEADER)
  // =========================================================================
  function populateSelectOptionsPreservingValue(selectId, values, defaultLabel) {
    const sel = document.getElementById(selectId);
    if (!sel) return;
    const prev = sel.value;
    const unique = Array.from(new Set(values.filter(Boolean))).sort((a, b) => a.localeCompare(b));
    sel.innerHTML =
      `<option value="">${esc(defaultLabel)}</option>` +
      unique.map((v) => `<option value="${esc(v)}">${esc(v)}</option>`).join('');
    if (prev && unique.includes(prev)) {
      sel.value = prev;
    }
  }

  async function loadHistoryIt(silent = false) {
    const tbody = document.getElementById('historyItTbody');
    if (!silent && tbody && !historyItItems.length) {
      tbody.innerHTML = `<tr><td colspan="12" class="table-empty-cell">Memuat semua data histori IT Problem...</td></tr>`;
    }

    try {
      const res = await apiFetch('/api/tickets?status=all&limit=2000');
      historyItItems = Array.isArray(res.data) ? res.data : [];
      populateSelectOptionsPreservingValue(
        'histItFilterDept',
        historyItItems.map((i) => i.department),
        'Semua Dept'
      );
      renderHistoryItTable();
    } catch (err) {
      if (!silent && tbody) {
        tbody.innerHTML = `<tr><td colspan="12" class="table-empty-cell" style="color:var(--red) !important;">Gagal memuat histori IT Problem: ${esc(err.message)}</td></tr>`;
      }
    }
  }

  function compareValues(a, b, dir) {
    const va = String(a ?? '').toLowerCase();
    const vb = String(b ?? '').toLowerCase();
    const cmp = va.localeCompare(vb, 'id', { numeric: true });
    return dir === 'asc' ? cmp : -cmp;
  }

  function renderHistoryItTable() {
    const tbody = document.getElementById('historyItTbody');
    if (!tbody) return;

    const fCode = (document.getElementById('histItFilterCode')?.value || '').trim().toLowerCase();
    const fDate = (document.getElementById('histItFilterDate')?.value || '').trim();
    const fReporter = (document.getElementById('histItFilterReporter')?.value || '').trim().toLowerCase();
    const fDept = (document.getElementById('histItFilterDept')?.value || '').trim();
    const fCat = (document.getElementById('histItFilterCategory')?.value || '').trim();
    const fProblem = (document.getElementById('histItFilterProblem')?.value || '').trim().toLowerCase();
    const fPrio = (document.getElementById('histItFilterPriority')?.value || '').trim();
    const fStatus = (document.getElementById('histItFilterStatus')?.value || '').trim();
    const fTech = (document.getElementById('histItFilterTech')?.value || '').trim().toLowerCase();
    const fDtRepair = (document.getElementById('histItFilterDowntimeRepair')?.value || '').trim().toLowerCase();
    const fDtSparepart = (document.getElementById('histItFilterDowntimeSparepart')?.value || '').trim().toLowerCase();

    const filtered = historyItItems.filter((t) => {
      if (fCode) {
        const hay = `${t.queue_number || ''} ${t.ticket_code || ''}`.toLowerCase();
        if (!hay.includes(fCode)) return false;
      }
      if (fDate) {
        const rowDate = (t.queue_date || (t.created_at || '').slice(0, 10));
        if (rowDate !== fDate) return false;
      }
      if (fReporter && !String(t.reporter_name || '').toLowerCase().includes(fReporter)) {
        return false;
      }
      if (fDept && t.department !== fDept) return false;
      if (fCat && t.category !== fCat) return false;
      if (fProblem) {
        const hay = `${t.subject || ''} ${t.description || ''} ${t.root_cause_analysis || ''} ${t.resolution_steps || ''} ${t.it_notes || ''}`.toLowerCase();
        if (!hay.includes(fProblem)) return false;
      }
      if (fPrio && t.priority !== fPrio) return false;
      if (fStatus && t.status !== fStatus) return false;
      if (fTech && !String(t.handled_by || '').toLowerCase().includes(fTech)) return false;
      const repLabel = String(t.downtime_repair_label || formatDowntimeSec(t.downtime_repair_seconds)).toLowerCase();
      const spLabel = String(t.downtime_sparepart_label || formatDowntimeSec(t.downtime_sparepart_seconds)).toLowerCase();
      if (fDtRepair && !repLabel.includes(fDtRepair)) return false;
      if (fDtSparepart && !spLabel.includes(fDtSparepart)) return false;
      return true;
    });

    filtered.sort((a, b) => {
      if (historyItSort.key === 'id') {
        return historyItSort.dir === 'asc' ? Number(a.id) - Number(b.id) : Number(b.id) - Number(a.id);
      }
      if (historyItSort.key === 'downtime_repair_seconds' || historyItSort.key === 'downtime_sparepart_seconds') {
        const na = Number(a[historyItSort.key]) || 0;
        const nb = Number(b[historyItSort.key]) || 0;
        return historyItSort.dir === 'asc' ? na - nb : nb - na;
      }
      return compareValues(a[historyItSort.key], b[historyItSort.key], historyItSort.dir);
    });

    // Update indikator sort di header
    document.querySelectorAll('#historyItTable th[data-it-sort]').forEach((th) => {
      const ind = th.querySelector('.sort-ind');
      if (!ind) return;
      if (th.dataset.itSort === historyItSort.key) {
        ind.textContent = historyItSort.dir === 'asc' ? '▲' : '▼';
      } else {
        ind.textContent = '↕';
      }
    });

    setText(
      'histItCountInfo',
      `Menampilkan ${filtered.length} dari ${historyItItems.length} total tiket IT Problem`
    );

    if (!filtered.length) {
      tbody.innerHTML = `<tr><td colspan="12" class="table-empty-cell">Tidak ada data IT Problem yang sesuai dengan filter.</td></tr>`;
      return;
    }

    tbody.innerHTML = filtered
      .map(
        (t) => `
          <tr data-hist-it-id="${t.id}">
            <td>
              <span class="queue-chip">${esc(t.queue_number)}</span>
              <div class="cell-sub">${esc(t.ticket_code || '')}</div>
            </td>
            <td>
              <div class="cell-main">${esc((t.created_at || t.queue_date || '-').slice(0, 10))}</div>
              <div class="cell-sub">${esc((t.created_at || '').slice(11, 16))}</div>
            </td>
            <td>
              <div class="cell-main">${esc(t.reporter_name)}</div>
              <div class="cell-sub">${esc(t.location && t.location !== '-' ? t.location : '')}</div>
            </td>
            <td>${esc(t.department)}</td>
            <td>${esc(t.category)}</td>
            <td>
              <div class="cell-main cell-clamp">${esc(t.subject)}</div>
              ${
                t.root_cause_analysis
                  ? `<div class="cell-sub cell-clamp">Analisis: ${esc(t.root_cause_analysis)}</div>`
                  : `<div class="cell-sub cell-clamp">${esc(t.description || '')}</div>`
              }
            </td>
            <td><span class="badge pr-${esc(t.priority)}">${esc(PRIO_LABEL[t.priority] || t.priority)}</span></td>
            <td><span class="badge st-${esc(t.status)}">${esc(STATUS_LABEL[t.status] || t.status)}</span></td>
            <td>${esc(t.handled_by || '-')}</td>
            <td>${esc(t.downtime_repair_label || formatDowntimeSec(t.downtime_repair_seconds))}</td>
            <td>${esc(t.downtime_sparepart_label || formatDowntimeSec(t.downtime_sparepart_seconds))}</td>
            <td style="text-align:center;">
              <button type="button" class="btn btn-sm" data-open-hist-it="${t.id}">Detail</button>
            </td>
          </tr>
        `
      )
      .join('');

    tbody.querySelectorAll('tr[data-hist-it-id]').forEach((row) => {
      row.addEventListener('click', (ev) => {
        if (ev.target.closest('button')) return;
        openHistoryDetailModal('it', Number(row.dataset.histItId));
      });
    });
    tbody.querySelectorAll('[data-open-hist-it]').forEach((btn) => {
      btn.addEventListener('click', () => {
        openHistoryDetailModal('it', Number(btn.dataset.openHistIt));
      });
    });
  }

  function resetHistoryItFilters(rerender = true) {
    [
      'histItFilterCode',
      'histItFilterDate',
      'histItFilterReporter',
      'histItFilterDept',
      'histItFilterCategory',
      'histItFilterProblem',
      'histItFilterPriority',
      'histItFilterStatus',
      'histItFilterTech',
      'histItFilterDowntimeRepair',
      'histItFilterDowntimeSparepart',
    ].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.value = '';
    });
    historyItSort = { key: 'id', dir: 'desc' };
    if (rerender) renderHistoryItTable();
  }

  // =========================================================================
  // VIEW 5: HISTORI REQUEST PROGRAM (TABEL SEMUA REQUEST + FILTER DI HEADER)
  // =========================================================================
  async function loadHistoryProgram(silent = false) {
    const tbody = document.getElementById('historyProgramTbody');
    if (!silent && tbody && !historyProgItems.length) {
      tbody.innerHTML = `<tr><td colspan="10" class="table-empty-cell">Memuat semua data histori Request Program...</td></tr>`;
    }

    try {
      const res = await apiFetch('/api/program-requests?status=all&limit=2000');
      historyProgItems = Array.isArray(res.data) ? res.data : [];
      populateSelectOptionsPreservingValue(
        'histProgFilterDept',
        historyProgItems.map((i) => i.department),
        'Semua Dept'
      );
      renderHistoryProgramTable();
    } catch (err) {
      if (!silent && tbody) {
        tbody.innerHTML = `<tr><td colspan="10" class="table-empty-cell" style="color:var(--red) !important;">Gagal memuat histori Request Program: ${esc(err.message)}</td></tr>`;
      }
    }
  }

  function renderHistoryProgramTable() {
    const tbody = document.getElementById('historyProgramTbody');
    if (!tbody) return;

    const fCode = (document.getElementById('histProgFilterCode')?.value || '').trim().toLowerCase();
    const fDate = (document.getElementById('histProgFilterDate')?.value || '').trim();
    const fUser = (document.getElementById('histProgFilterUser')?.value || '').trim().toLowerCase();
    const fDept = (document.getElementById('histProgFilterDept')?.value || '').trim();
    const fName = (document.getElementById('histProgFilterName')?.value || '').trim().toLowerCase();
    const fPurpose = (document.getElementById('histProgFilterPurpose')?.value || '').trim().toLowerCase();
    const fStatus = (document.getElementById('histProgFilterStatus')?.value || '').trim();
    const fPic = (document.getElementById('histProgFilterPic')?.value || '').trim().toLowerCase();
    const fFlow = (document.getElementById('histProgFilterFlowchart')?.value || '').trim();

    const filtered = historyProgItems.filter((r) => {
      if (fCode) {
        const hay = `${r.queue_number || ''} ${r.request_code || ''}`.toLowerCase();
        if (!hay.includes(fCode)) return false;
      }
      if (fDate) {
        const rowDate = (r.queue_date || (r.created_at || '').slice(0, 10));
        if (rowDate !== fDate) return false;
      }
      if (fUser && !String(r.reporter_name || '').toLowerCase().includes(fUser)) return false;
      if (fDept && r.department !== fDept) return false;
      if (fName && !String(r.program_name || '').toLowerCase().includes(fName)) return false;
      if (fPurpose) {
        const hay = `${r.program_purpose || ''} ${r.detail || ''} ${r.it_notes || ''}`.toLowerCase();
        if (!hay.includes(fPurpose)) return false;
      }
      if (fStatus && r.status !== fStatus) return false;
      if (fPic && !String(r.handled_by || '').toLowerCase().includes(fPic)) return false;
      if (fFlow === 'yes' && !r.flowchart_url) return false;
      if (fFlow === 'no' && r.flowchart_url) return false;
      return true;
    });

    filtered.sort((a, b) => {
      if (historyProgSort.key === 'id') {
        return historyProgSort.dir === 'asc' ? Number(a.id) - Number(b.id) : Number(b.id) - Number(a.id);
      }
      return compareValues(a[historyProgSort.key], b[historyProgSort.key], historyProgSort.dir);
    });

    document.querySelectorAll('#historyProgramTable th[data-prog-sort]').forEach((th) => {
      const ind = th.querySelector('.sort-ind');
      if (!ind) return;
      if (th.dataset.progSort === historyProgSort.key) {
        ind.textContent = historyProgSort.dir === 'asc' ? '▲' : '▼';
      } else {
        ind.textContent = '↕';
      }
    });

    setText(
      'histProgCountInfo',
      `Menampilkan ${filtered.length} dari ${historyProgItems.length} total Request Program`
    );

    if (!filtered.length) {
      tbody.innerHTML = `<tr><td colspan="10" class="table-empty-cell">Tidak ada data Request Program yang sesuai dengan filter.</td></tr>`;
      return;
    }

    tbody.innerHTML = filtered
      .map(
        (r) => `
          <tr data-hist-prog-id="${r.id}">
            <td>
              <span class="queue-chip">${esc(r.queue_number)}</span>
              <div class="cell-sub">${esc(r.request_code || '')}</div>
            </td>
            <td>
              <div class="cell-main">${esc((r.created_at || r.queue_date || '-').slice(0, 10))}</div>
              <div class="cell-sub">${esc((r.created_at || '').slice(11, 16))}</div>
            </td>
            <td>
              <div class="cell-main">${esc(r.reporter_name)}</div>
              <div class="cell-sub">${esc(r.location && r.location !== '-' ? r.location : '')}</div>
            </td>
            <td>${esc(r.department)}</td>
            <td><div class="cell-main cell-clamp">${esc(r.program_name)}</div></td>
            <td>
              <div class="cell-clamp">${esc(r.program_purpose || '-')}</div>
              ${r.it_notes ? `<div class="cell-sub cell-clamp">Catatan IT: ${esc(r.it_notes)}</div>` : ''}
            </td>
            <td><span class="badge st-${esc(r.status)}">${esc(PROG_STATUS_LABEL[r.status] || r.status)}</span></td>
            <td>${esc(r.handled_by || '-')}</td>
            <td>
              ${
                r.flowchart_url
                  ? `<span class="badge st-completed">Ada</span>`
                  : `<span style="color:var(--text-muted);">-</span>`
              }
            </td>
            <td style="text-align:center;">
              <button type="button" class="btn btn-sm" data-open-hist-prog="${r.id}">Detail</button>
            </td>
          </tr>
        `
      )
      .join('');

    tbody.querySelectorAll('tr[data-hist-prog-id]').forEach((row) => {
      row.addEventListener('click', (ev) => {
        if (ev.target.closest('button')) return;
        openHistoryDetailModal('program', Number(row.dataset.histProgId));
      });
    });
    tbody.querySelectorAll('[data-open-hist-prog]').forEach((btn) => {
      btn.addEventListener('click', () => {
        openHistoryDetailModal('program', Number(btn.dataset.openHistProg));
      });
    });
  }

  function resetHistoryProgramFilters(rerender = true) {
    [
      'histProgFilterCode',
      'histProgFilterDate',
      'histProgFilterUser',
      'histProgFilterDept',
      'histProgFilterName',
      'histProgFilterPurpose',
      'histProgFilterStatus',
      'histProgFilterPic',
      'histProgFilterFlowchart',
    ].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.value = '';
    });
    historyProgSort = { key: 'id', dir: 'desc' };
    if (rerender) renderHistoryProgramTable();
  }

  // =========================================================================
  // MODAL DETAIL HISTORI (UNTUK BARIS TABEL HISTORI IT & REQUEST PROGRAM)
  // =========================================================================
  function closeHistoryDetailModal() {
    document.getElementById('historyDetailModal').classList.remove('open');
    historyModalTarget = null;
  }

  async function openHistoryDetailModal(type, id) {
    const modal = document.getElementById('historyDetailModal');
    const titleEl = document.getElementById('historyDetailTitle');
    const bodyEl = document.getElementById('historyDetailBody');
    const handleBtn = document.getElementById('btnHandleFromHistory');

    historyModalTarget = { type, id };
    titleEl.textContent = type === 'it' ? 'Detail Histori IT Problem' : 'Detail Histori Request Program';
    bodyEl.innerHTML = `<div style="text-align:center; padding:28px; color:var(--text-muted);">Memuat detail...</div>`;
    handleBtn.style.display = 'none';
    modal.classList.add('open');

    try {
      const endpoint = type === 'it' ? `/api/tickets/${id}` : `/api/program-requests/${id}`;
      const res = await apiFetch(endpoint);
      const item = res.data;
      if (!item) throw new Error('Data tidak ditemukan.');

      if (type === 'it') {
        titleEl.textContent = `Histori IT Problem — ${item.queue_number} (${item.ticket_code})`;
        const isDone = item.status === 'completed';
        handleBtn.style.display = !isDone && item.status !== 'cancelled' ? '' : 'none';
        handleBtn.textContent = 'Tangani di Menu IT Problem';

        bodyEl.innerHTML = `
          <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:12px;">
            <span class="queue-chip" style="font-size:1rem;">${esc(item.queue_number)}</span>
            <span class="badge st-${esc(item.status)}" style="font-size:0.78rem; padding:4px 10px;">${esc(STATUS_LABEL[item.status] || item.status)}</span>
            <span class="badge pr-${esc(item.priority)}" style="font-size:0.78rem; padding:4px 10px;">Urgensi: ${esc(PRIO_LABEL[item.priority] || item.priority)}</span>
          </div>
          <div class="detail-subject" style="margin-bottom:12px;">${esc(item.subject)}</div>

          <div class="info-grid">
            <div class="info-box"><div class="info-label">Pelapor</div><div class="info-val">${esc(item.reporter_name)}</div></div>
            <div class="info-box"><div class="info-label">Departemen</div><div class="info-val">${esc(item.department)}</div></div>
            <div class="info-box"><div class="info-label">Lokasi / PC</div><div class="info-val">${esc(item.location || '-')}</div></div>
            <div class="info-box"><div class="info-label">Kategori</div><div class="info-val">${esc(item.category)}</div></div>
            <div class="info-box"><div class="info-label">Teknisi IT</div><div class="info-val">${esc(item.handled_by || '-')}</div></div>
            <div class="info-box"><div class="info-label">Total Downtime</div><div class="info-val">${esc(item.downtime_total_label || formatDowntimeSec((Number(item.downtime_repair_seconds) || 0) + (Number(item.downtime_sparepart_seconds) || 0)))}</div></div>
          </div>

          <div class="time-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            <div class="time-box time-created"><div class="info-label">Dibuat</div><div class="time-val">${esc(item.created_at || '-')}</div></div>
            <div class="time-box time-started"><div class="info-label">Mulai Penanganan</div><div class="time-val ${item.started_at ? '' : 'is-empty'}">${esc(item.started_at || 'Belum dimulai')}</div></div>
            <div class="time-box time-completed"><div class="info-label">Selesai</div><div class="time-val ${item.completed_at ? '' : 'is-empty'}">${esc(item.completed_at || 'Belum selesai')}</div></div>
          </div>

          <div class="downtime-grid">
            <div class="time-box time-downtime-repair">
              <div class="info-label">Downtime On Repair</div>
              <div class="time-val">${esc(item.downtime_repair_label || formatDowntimeSec(item.downtime_repair_seconds))}</div>
            </div>
            <div class="time-box time-downtime-sparepart">
              <div class="info-label">Downtime Waiting Sparepart</div>
              <div class="time-val">${esc(item.downtime_sparepart_label || formatDowntimeSec(item.downtime_sparepart_seconds))}</div>
            </div>
          </div>

          <div class="section-card">
            <h3 class="section-title">Deskripsi Keluhan</h3>
            <div class="desc-text">${esc(item.description || '-')}</div>
            ${
              item.attachment_url
                ? `<div style="margin-top:10px;"><img src="${esc(item.attachment_url)}" id="histModalAttachImg" style="max-width:100%; max-height:240px; border-radius:9px; cursor:pointer; border:1px solid rgba(148,163,184,0.25);"></div>`
                : ''
            }
          </div>

          ${
            item.root_cause_analysis || item.resolution_steps || item.it_notes
              ? `
                <div class="completed-banner">
                  <h3>Hasil Analisis &amp; Penanganan IT</h3>
                  <div class="info-label" style="color:var(--green); margin-bottom:4px;">Hasil Analisis Permasalahan</div>
                  <div class="solution-block">${esc(item.root_cause_analysis || '-')}</div>
                  <div class="info-label" style="color:var(--green); margin-bottom:4px;">Cara Mengatasinya</div>
                  <div class="solution-block">${esc(item.resolution_steps || '-')}</div>
                  ${
                    item.it_notes
                      ? `<div class="info-label" style="color:var(--green); margin-bottom:4px;">Catatan IT</div>
                         <div class="solution-block">${esc(item.it_notes)}</div>`
                      : ''
                  }
                </div>
              `
              : ''
          }
          ${renderLogsInnerHtml(item.logs)}
        `;

        document.getElementById('histModalAttachImg')?.addEventListener('click', () => {
          window.itDesktop.openExternal(item.attachment_url);
        });
      } else {
        titleEl.textContent = `Histori Request Program — ${item.queue_number} (${item.request_code})`;
        const isDone = item.status === 'completed';
        handleBtn.style.display = !isDone ? '' : 'none';
        handleBtn.textContent = 'Tangani di Menu Request Program';

        bodyEl.innerHTML = `
          <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:12px;">
            <span class="queue-chip" style="font-size:1rem;">${esc(item.queue_number)}</span>
            <span class="badge st-${esc(item.status)}" style="font-size:0.78rem; padding:4px 10px;">${esc(PROG_STATUS_LABEL[item.status] || item.status)}</span>
          </div>
          <div class="detail-subject" style="margin-bottom:12px;">${esc(item.program_name)}</div>

          <div class="info-grid">
            <div class="info-box"><div class="info-label">User Pemohon</div><div class="info-val">${esc(item.reporter_name)}</div></div>
            <div class="info-box"><div class="info-label">Departement</div><div class="info-val">${esc(item.department)}</div></div>
            <div class="info-box"><div class="info-label">PC / IP</div><div class="info-val">${esc(item.location || '-')}</div></div>
            <div class="info-box" style="grid-column: span 2;"><div class="info-label">Tujuan Program</div><div class="info-val">${esc(item.program_purpose)}</div></div>
            <div class="info-box"><div class="info-label">PIC IT</div><div class="info-val">${esc(item.handled_by || '-')}</div></div>
          </div>

          <div class="time-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            <div class="time-box time-created"><div class="info-label">Diajukan</div><div class="time-val">${esc(item.created_at || '-')}</div></div>
            <div class="time-box time-started"><div class="info-label">Mulai Dikerjakan</div><div class="time-val ${item.started_at ? '' : 'is-empty'}">${esc(item.started_at || 'Belum dimulai')}</div></div>
            <div class="time-box time-completed"><div class="info-label">Selesai (OK)</div><div class="time-val ${item.completed_at ? '' : 'is-empty'}">${esc(item.completed_at || 'Belum selesai')}</div></div>
          </div>

          <div class="section-card">
            <h3 class="section-title">Detail Kebutuhan &amp; Flowchart</h3>
            <div class="desc-text">${esc(item.detail || '-')}</div>
            ${
              item.flowchart_url
                ? `
                  <div style="margin-top:12px;">
                    ${
                      item.flowchart_is_image
                        ? `<img src="${esc(item.flowchart_url)}" id="histModalFlowImg" style="max-width:100%; max-height:240px; border-radius:9px; cursor:pointer; display:block; margin-bottom:8px; border:1px solid rgba(148,163,184,0.25);">`
                        : ''
                    }
                    <div class="flowchart-card">
                      <div style="font-size:0.84rem; font-weight:700;">${esc(item.flowchart_original_name || 'Lampiran Flowchart')}</div>
                      <button type="button" class="btn btn-blue btn-sm" id="btnHistOpenFlowchart">Buka / Unduh Flowchart</button>
                    </div>
                  </div>
                `
                : ''
            }
          </div>

          ${
            item.it_notes
              ? `
                <div class="completed-banner">
                  <h3>Catatan IT / Hasil Penyelesaian</h3>
                  <div class="solution-block">${esc(item.it_notes)}</div>
                </div>
              `
              : ''
          }
          ${renderLogsInnerHtml(item.logs)}
        `;

        const openFc = () => item.flowchart_url && window.itDesktop.openExternal(item.flowchart_url);
        document.getElementById('btnHistOpenFlowchart')?.addEventListener('click', openFc);
        document.getElementById('histModalFlowImg')?.addEventListener('click', openFc);
      }
    } catch (err) {
      bodyEl.innerHTML = `<div style="text-align:center; padding:24px; color:var(--red);">Gagal memuat detail: ${esc(err.message)}</div>`;
    }
  }

  document.getElementById('btnCloseHistoryDetail').addEventListener('click', closeHistoryDetailModal);
  document.getElementById('btnCancelHistoryDetail').addEventListener('click', closeHistoryDetailModal);
  document.getElementById('btnHandleFromHistory').addEventListener('click', () => {
    if (!historyModalTarget) return;
    const { type, id } = historyModalTarget;
    closeHistoryDetailModal();
    if (type === 'it') {
      navigateToView('it_problem', { status: 'active', selectId: id });
    } else {
      navigateToView('request_program', { status: 'not_completed', selectId: id });
    }
  });

  // =========================================================================
  // HAPUS MASSAL ANTRIAN AKTIF BERDASARKAN STATUS (TIKET OK TERKUNCI PERMANEN)
  // =========================================================================
  function updateDeleteModalCounts() {
    const p = latestSummary.pending_count ?? 0;
    const ip = latestSummary.in_progress_count ?? 0;
    const sp = latestSummary.waiting_sparepart_count ?? 0;
    const a = latestSummary.active_count ?? p + ip + sp;

    setText('delCountPending', p);
    setText('delCountProgress', ip);
    setText('delCountSparepart', sp);
    setText('delCountActive', a);
  }

  function openDeleteModal() {
    updateDeleteModalCounts();
    document.getElementById('deleteModal').classList.add('open');
  }

  function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('open');
  }

  document.getElementById('btnBulkDeleteModal').addEventListener('click', openDeleteModal);
  document.getElementById('btnCloseDeleteModal').addEventListener('click', closeDeleteModal);
  document.getElementById('btnCancelDeleteModal').addEventListener('click', closeDeleteModal);

  const BULK_SCOPE_DESC = {
    pending: 'SEMUA antrian Waiting',
    in_progress: 'SEMUA antrian On Repair',
    waiting_sparepart: 'SEMUA antrian Waiting Sparepart',
    active: 'SEMUA antrian belum selesai (Waiting, On Repair, Waiting Sparepart)',
  };

  document.querySelectorAll('[data-bulk-delete]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const scope = btn.dataset.bulkDelete;
      const desc = BULK_SCOPE_DESC[scope] || scope;
      const confirmed = window.confirm(
        `Apakah Anda yakin ingin menghapus ${desc} secara permanen?\n\nTindakan ini tidak dapat dibatalkan.`
      );
      if (!confirmed) return;

      const originalText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Menghapus...';
      try {
        const res = await apiFetch('/api/tickets/bulk-delete', {
          method: 'POST',
          body: { scope },
        });
        showToast(res.message || 'Antrian berhasil dihapus.', 'success');
        selectedTicketId = null;
        selectedTicketDetail = null;
        if (currentView === 'it_problem') {
          renderEmptyDetail();
        }
        await refreshCurrentView();
        updateDeleteModalCounts();
      } catch (err) {
        showToast(`Gagal menghapus antrian: ${err.message}`, 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = originalText;
      }
    });
  });

  // =========================================================================
  // PENGATURAN & EVENT LISTENERS
  // =========================================================================
  function openSettingsModal() {
    document.getElementById('cfgServerUrl').value = config.serverUrl || '';
    document.getElementById('cfgApiKey').value = config.apiKey || '';
    document.getElementById('cfgTechName').value = config.technicianName || '';
    document.getElementById('cfgPollInterval').value = config.pollIntervalSec || 3;
    document.getElementById('cfgBadgeMode').value = config.badgeMode || 'active';
    document.getElementById('cfgAutoStartup').checked = Boolean(config.autoStartup);
    document.getElementById('cfgSound').checked = Boolean(config.soundEnabled);
    document.getElementById('cfgKeepTaskbar').checked = config.keepInTaskbarOnClose !== false;
    document.getElementById('settingsStatus').textContent = '';
    document.getElementById('settingsModal').classList.add('open');
  }

  function closeSettingsModal() {
    document.getElementById('settingsModal').classList.remove('open');
  }

  document.getElementById('btnSettings').addEventListener('click', openSettingsModal);
  document.getElementById('btnCloseSettings').addEventListener('click', closeSettingsModal);
  document.getElementById('btnCancelSettings').addEventListener('click', closeSettingsModal);

  document.getElementById('btnSaveSettings').addEventListener('click', async () => {
    const newCfg = {
      serverUrl: document.getElementById('cfgServerUrl').value.trim().replace(/\/+$/, ''),
      apiKey: document.getElementById('cfgApiKey').value.trim(),
      technicianName: document.getElementById('cfgTechName').value.trim() || 'Tim IT Support',
      pollIntervalSec: Math.max(2, parseInt(document.getElementById('cfgPollInterval').value, 10) || 3),
      badgeMode: document.getElementById('cfgBadgeMode').value,
      autoStartup: document.getElementById('cfgAutoStartup').checked,
      soundEnabled: document.getElementById('cfgSound').checked,
      keepInTaskbarOnClose: document.getElementById('cfgKeepTaskbar').checked,
    };

    config = await window.itDesktop.saveConfig(newCfg);
    closeSettingsModal();
    showToast('Pengaturan berhasil disimpan.', 'success');
    lastBadgeCount = -1;
    startPolling();
    await refreshCurrentView();
  });

  document.getElementById('btnTestConn').addEventListener('click', async () => {
    const statusEl = document.getElementById('settingsStatus');
    const url = document.getElementById('cfgServerUrl').value.trim().replace(/\/+$/, '');
    statusEl.textContent = 'Menguji koneksi...';
    try {
      const res = await fetch(`${url}/api/health`, { cache: 'no-store' });
      const json = await res.json();
      if (res.ok && json.status === 'ok') {
        statusEl.textContent = `OK! Terhubung (${json.total_tickets} tiket di database).`;
        statusEl.style.color = '#6ccb5f';
      } else {
        throw new Error(json.message || 'Gagal');
      }
    } catch (e) {
      statusEl.textContent = `Gagal: ${e.message}`;
      statusEl.style.color = '#ff99a4';
    }
  });

  document.getElementById('btnTestNotif').addEventListener('click', () => {
    window.itDesktop.showNotification({
      title: 'Test Notifikasi Ticketting (A-999)',
      body: 'Notifikasi & suara aktif! Klik notifikasi ini untuk membuka Ticketting.',
      ticketId: selectedTicketId || 0,
      queueNumber: 'A-999',
      playSound: true,
    });
    showToast('Notifikasi & suara dikirim!', 'success');
  });

  document.getElementById('btnCreateShortcut').addEventListener('click', async () => {
    const statusEl = document.getElementById('settingsStatus');
    statusEl.textContent = 'Membuat shortcut di Desktop...';
    const res = await window.itDesktop.createDesktopShortcut();
    statusEl.textContent = res.message || (res.ok ? 'Berhasil!' : 'Gagal');
    statusEl.style.color = res.ok ? '#6ccb5f' : '#ff99a4';
  });

  // =========================================================================
  // EVENT BINDINGS: SIDEBAR, DASHBOARD, FILTERS & EXPORT
  // =========================================================================
  document.querySelectorAll('#mainNavMenu .nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      navigateToView(btn.dataset.view);
    });
  });

  // Dashboard quick buttons & KPI jump cards
  document.getElementById('dashGoIt')?.addEventListener('click', () => {
    navigateToView('it_problem', { status: 'active' });
  });
  document.getElementById('dashGoProg')?.addEventListener('click', () => {
    navigateToView('request_program', { status: 'not_completed' });
  });
  document.querySelectorAll('[data-jump-view]').forEach((el) => {
    el.addEventListener('click', () => {
      navigateToView(el.dataset.jumpView, { status: el.dataset.jumpStatus });
    });
  });

  // Tombol "Lihat Semua" Analitik di Dashboard + kontrol halaman Analitik
  document.querySelectorAll('[data-open-analytics]').forEach((btn) => {
    btn.addEventListener('click', () => {
      navigateToView('analytics', { tab: btn.dataset.openAnalytics });
    });
  });
  document.getElementById('btnBackFromAnalytics')?.addEventListener('click', () => {
    navigateToView('dashboard');
  });
  document.querySelectorAll('#analyticsTabs [data-analytics-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      analyticsTab = btn.dataset.analyticsTab;
      const searchEl = document.getElementById('analyticsSearchInput');
      const statusEl = document.getElementById('analyticsStatusFilter');
      if (searchEl) searchEl.value = '';
      if (statusEl) statusEl.value = '';
      renderAnalyticsView();
    });
  });
  document.getElementById('analyticsSearchInput')?.addEventListener('input', () => renderAnalyticsView());
  document.getElementById('analyticsStatusFilter')?.addEventListener('change', () => renderAnalyticsView());

  // Status filter chips di halaman IT Problem
  document.querySelectorAll('#ticketStatusFilter [data-it-status]').forEach((btn) => {
    btn.addEventListener('click', () => {
      itStatusFilter = btn.dataset.itStatus;
      syncStatusFilterChipUi();
      selectedTicketId = null;
      selectedTicketDetail = null;
      loadTickets(false);
    });
  });

  // Status filter chips di halaman Request Program
  document.querySelectorAll('#programStatusFilter [data-prog-status]').forEach((btn) => {
    btn.addEventListener('click', () => {
      progStatusFilter = btn.dataset.progStatus;
      syncStatusFilterChipUi();
      selectedProgramId = null;
      selectedProgramDetail = null;
      loadProgramRequests(false);
    });
  });

  // Search & Filters IT Problem
  let searchDebounce = null;
  document.getElementById('searchInput').addEventListener('input', () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => loadTickets(false), 250);
  });
  document.getElementById('filterPriority').addEventListener('change', () => loadTickets(false));
  document.getElementById('filterCategory').addEventListener('change', () => loadTickets(false));

  // Search Request Program
  let progSearchDebounce = null;
  document.getElementById('programSearchInput')?.addEventListener('input', () => {
    clearTimeout(progSearchDebounce);
    progSearchDebounce = setTimeout(() => loadProgramRequests(false), 250);
  });

  // Header table filters — Histori IT Problem
  [
    'histItFilterCode',
    'histItFilterDate',
    'histItFilterReporter',
    'histItFilterDept',
    'histItFilterCategory',
    'histItFilterProblem',
    'histItFilterPriority',
    'histItFilterStatus',
    'histItFilterTech',
    'histItFilterDowntimeRepair',
    'histItFilterDowntimeSparepart',
  ].forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;
    const evt = el.tagName === 'SELECT' || el.type === 'date' ? 'change' : 'input';
    el.addEventListener(evt, () => renderHistoryItTable());
  });

  document.querySelectorAll('#historyItTable th[data-it-sort]').forEach((th) => {
    th.addEventListener('click', () => {
      const key = th.dataset.itSort;
      if (historyItSort.key === key) {
        historyItSort.dir = historyItSort.dir === 'asc' ? 'desc' : 'asc';
      } else {
        historyItSort = { key, dir: key === 'created_at' ? 'desc' : 'asc' };
      }
      renderHistoryItTable();
    });
  });

  document.getElementById('btnResetHistItFilter')?.addEventListener('click', () => resetHistoryItFilters(true));
  document.getElementById('btnThResetIt')?.addEventListener('click', () => resetHistoryItFilters(true));

  // Header table filters — Histori Request Program
  [
    'histProgFilterCode',
    'histProgFilterDate',
    'histProgFilterUser',
    'histProgFilterDept',
    'histProgFilterName',
    'histProgFilterPurpose',
    'histProgFilterStatus',
    'histProgFilterPic',
    'histProgFilterFlowchart',
  ].forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;
    const evt = el.tagName === 'SELECT' || el.type === 'date' ? 'change' : 'input';
    el.addEventListener(evt, () => renderHistoryProgramTable());
  });

  document.querySelectorAll('#historyProgramTable th[data-prog-sort]').forEach((th) => {
    th.addEventListener('click', () => {
      const key = th.dataset.progSort;
      if (historyProgSort.key === key) {
        historyProgSort.dir = historyProgSort.dir === 'asc' ? 'desc' : 'asc';
      } else {
        historyProgSort = { key, dir: key === 'created_at' ? 'desc' : 'asc' };
      }
      renderHistoryProgramTable();
    });
  });

  document.getElementById('btnResetHistProgFilter')?.addEventListener('click', () => resetHistoryProgramFilters(true));
  document.getElementById('btnThResetProg')?.addEventListener('click', () => resetHistoryProgramFilters(true));

  async function refreshCurrentView() {
    await pollSummary();
    if (currentView === 'dashboard') {
      renderDashboard();
      await loadDashboardAnalytics(false);
    } else if (currentView === 'analytics') {
      await loadDashboardAnalytics(false);
    } else if (currentView === 'it_problem') {
      await loadTickets(false);
    } else if (currentView === 'request_program') {
      await loadProgramRequests(false);
    } else if (currentView === 'history_it') {
      await loadHistoryIt(false);
    } else if (currentView === 'history_program') {
      await loadHistoryProgram(false);
    }
  }

  document.getElementById('btnRefresh').addEventListener('click', async () => {
    await refreshCurrentView();
    showToast('Data berhasil diperbarui.', 'info');
  });

  document.getElementById('btnOpenWeb').addEventListener('click', () => {
    const suffix = isProgramContext() ? '/request-program' : '/';
    window.itDesktop.openExternal(`${config.serverUrl}${suffix}`);
  });

  function triggerBrowserDownload(bytes, filename, mimeType) {
    const blob = new Blob([bytes], { type: mimeType });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 5000);
  }

  async function exportExcel(exportingPrograms) {
    try {
      const base = String(config.serverUrl || '').replace(/\/+$/, '');
      const endpoint = exportingPrograms
        ? '/api/program-requests/export?format=xlsx'
        : '/api/tickets/export?format=xlsx';
      const res = await fetch(`${base}${endpoint}`, {
        headers: { 'X-API-KEY': config.apiKey || '' },
        cache: 'no-store',
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const arrayBuf = await res.arrayBuffer();
      const bytes = new Uint8Array(arrayBuf);
      const today = new Date().toISOString().slice(0, 10).replace(/-/g, '');
      const filename = exportingPrograms
        ? `laporan-request-program-${today}.xlsx`
        : `laporan-tiket-it-${today}.xlsx`;

      let saved = null;
      if (typeof window.itDesktop.saveExcelFile === 'function') {
        try {
          saved = await window.itDesktop.saveExcelFile({ filename, data: bytes });
        } catch (ipcErr) {
          if (String(ipcErr?.message || '').includes('No handler registered')) {
            triggerBrowserDownload(
              bytes,
              filename,
              'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
            showToast('Laporan Excel (.xlsx) diunduh ke folder Downloads!', 'success');
            return;
          }
          throw ipcErr;
        }
      } else {
        triggerBrowserDownload(
          bytes,
          filename,
          'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        showToast('Laporan Excel (.xlsx) diunduh ke folder Downloads!', 'success');
        return;
      }

      if (saved && saved.ok) {
        showToast('Laporan Excel (.xlsx) berhasil disimpan!', 'success');
      }
    } catch (err) {
      showToast(`Gagal export laporan Excel: ${err.message}`, 'error');
    }
  }

  document.getElementById('btnExport').addEventListener('click', () => exportExcel(isProgramContext()));
  document.getElementById('btnExportHistIt')?.addEventListener('click', () => exportExcel(false));
  document.getElementById('btnExportHistProg')?.addEventListener('click', () => exportExcel(true));

  // Klik Notifikasi Windows 11 -> langsung pilih tiket / request program terkait
  window.itDesktop.onNotificationClick(async ({ ticketId }) => {
    if (ticketId && Number(ticketId) < 0) {
      const progId = Math.abs(Number(ticketId));
      await navigateToView('request_program', { status: 'not_completed', selectId: progId });
    } else if (ticketId) {
      await navigateToView('it_problem', { status: 'active', selectId: Number(ticketId) });
    }
  });

  window.itDesktop.onTrayCommand((cmd) => {
    if (cmd === 'refresh') {
      refreshCurrentView();
    } else if (cmd === 'settings') {
      openSettingsModal();
    }
  });

  // =========================================================================
  // BOOTSTRAP
  // =========================================================================
  async function init() {
    config = await window.itDesktop.getConfig();
    syncViewLayout();
    startPolling();
    loadDashboardAnalytics(true);
    setInterval(refreshActiveDetailDowntimeUi, 5000);
  }

  init();
})();
