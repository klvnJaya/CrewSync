/**
 * CrewSync Frontend Application Logic
 */

const currentUser = window.CREWSYNC_USER;
let currentPeriod = document.getElementById('periodPicker')?.value || new Date().toISOString().slice(0, 7);
let cachedRequests = [];
let cachedDivisions = [];

const isHRD = currentUser.role === 'anggota_hrd' || currentUser.role === 'kepala_hrd';

const SUB_TYPES = {
    izin: [
        'Cuti Tahunan',
        'Izin Sakit',
        'Izin Keluar / Terlambat',
        'Dinas Luar',
        'Izin Tanpa Upah'
    ],
    lembur: [
        'Lembur Hari Kerja',
        'Lembur Akhir Pekan'
    ]
};

const STATUS_META = {
    pending_kadiv: { label: 'Menunggu Kadiv', badge: 'bg-amber-100 text-amber-800', step: 2 },
    pending_hrd: { label: 'Menunggu HRD', badge: 'bg-sky-100 text-sky-800', step: 3 },
    pending_kepala_hrd: { label: 'Menunggu Kepala HRD', badge: 'bg-purple-100 text-purple-800', step: 3 },
    approved: { label: 'Siap Gaji', badge: 'bg-emerald-100 text-emerald-800', step: 4 },
    rejected: { label: 'Ditolak', badge: 'bg-rose-100 text-rose-700', step: 0 }
};

const ROLE_LABELS = {
    karyawan: 'Karyawan / Staf',
    kepala_divisi: 'Kepala Divisi',
    anggota_hrd: 'Anggota HRD',
    kepala_hrd: 'Kepala HRD'
};

document.addEventListener('DOMContentLoaded', () => {
    lucide.createIcons();
    refreshAllData();

    document.getElementById('periodPicker')?.addEventListener('change', (e) => {
        currentPeriod = e.target.value;
        refreshAllData();
    });

    document.getElementById('filterCategory')?.addEventListener('change', loadRequests);
    document.getElementById('filterStatus')?.addEventListener('change', loadRequests);

    document.getElementById('requestForm')?.addEventListener('submit', submitRequestForm);
    document.getElementById('employeeForm')?.addEventListener('submit', submitEmployeeForm);
    document.getElementById('aiPromptForm')?.addEventListener('submit', (e) => {
        e.preventDefault();
        const input = document.getElementById('aiPromptInput');
        if (input.value.trim()) {
            askAI(input.value.trim());
            input.value = '';
        }
    });
});

function showToast(msg, type = 'success') {
    const el = document.getElementById('toast');
    el.textContent = msg;
    el.className = `fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl shadow-lg text-xs font-semibold text-white transition-all ${
        type === 'error' ? 'bg-rose-600' : 'bg-slate-900'
    }`;
    el.classList.remove('hidden');
    setTimeout(() => el.classList.add('hidden'), 3200);
}

function formatRupiah(num) {
    return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

async function logout() {
    await fetch('api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'logout' })
    });
    window.location.href = 'index.php';
}

function switchTab(tabName) {
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.add('hidden'));
    document.getElementById(`tab-${tabName}`)?.classList.remove('hidden');

    document.querySelectorAll('.tab-btn').forEach(btn => {
        const active = btn.dataset.tab === tabName;
        btn.classList.toggle('border-indigo-600', active);
        btn.classList.toggle('text-indigo-600', active);
        btn.classList.toggle('border-transparent', !active);
        btn.classList.toggle('text-slate-500', !active);
    });

    if (tabName === 'ai') loadAiAnalysis();
    if (tabName === 'payroll') loadPayrollRecap();
    if (tabName === 'approvals') renderApprovals();
    if (tabName === 'employees' && isHRD) loadEmployees();
}

async function refreshAllData() {
    const tasks = [loadRequests(), loadAiAnalysis(), loadPayrollRecap()];
    if (isHRD) tasks.push(loadEmployees());
    await Promise.all(tasks);
}

async function loadRequests() {
    const cat = document.getElementById('filterCategory')?.value || 'all';
    const st = document.getElementById('filterStatus')?.value || 'all';

    try {
        const res = await fetch(`api/requests.php?period=${encodeURIComponent(currentPeriod)}&category=${cat}&status=${st}`);
        const data = await res.json();
        if (!data.success) return;

        cachedRequests = data.requests || [];
        renderRequestsTable(cachedRequests);
        updateKPIs(cachedRequests);
        renderApprovals();
    } catch (e) {
        console.error(e);
    }
}

function canApproveRequest(r) {
    if (currentUser.role === 'kepala_divisi') {
        return r.status === 'pending_kadiv' && Number(r.user_id) !== Number(currentUser.id);
    }
    if (currentUser.role === 'anggota_hrd') {
        // Anggota HRD hanya boleh confirm pending_hrd (tidak bisa pending_kadiv atau pending_kepala_hrd)
        return r.status === 'pending_hrd';
    }
    if (currentUser.role === 'kepala_hrd') {
        // Kepala HRD bisa confirm pending_hrd (yang sudah diapprove kadiv) & pending_kepala_hrd (dari anggota_hrd atau diri sendiri)
        if (r.status === 'pending_hrd') return true;
        if (r.status === 'pending_kepala_hrd') {
            if (r.requester_role === 'kepala_hrd') {
                return Number(r.user_id) === Number(currentUser.id);
            }
            return true;
        }
    }
    return false;
}

function updateKPIs(rows) {
    const total = rows.length;
    const pending = rows.filter(r => ['pending_kadiv', 'pending_hrd', 'pending_kepala_hrd'].includes(r.status)).length;
    const approved = rows.filter(r => r.status === 'approved').length;

    document.getElementById('kpiTotal').textContent = total;
    document.getElementById('kpiPending').textContent = pending;
    document.getElementById('kpiApproved').textContent = approved;

    const badgePending = document.getElementById('badgePendingCount');
    if (badgePending) {
        const actionNeeded = rows.filter(canApproveRequest).length;
        badgePending.textContent = actionNeeded;
        badgePending.classList.toggle('hidden', actionNeeded === 0);
    }
}

function renderMiniTracker(status, requesterRole) {
    if (status === 'rejected') {
        return `<span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1 rounded-full bg-rose-100 text-rose-700">Ditolak</span>`;
    }
    const meta = STATUS_META[status] || STATUS_META.pending_kadiv;
    const isHrdRequester = requesterRole === 'anggota_hrd' || requesterRole === 'kepala_hrd';
    // Pengajuan HRD tidak melalui Kadiv: hanya 3 tahap (Diajukan -> Kepala HRD -> Siap Gaji)
    const totalSteps = isHrdRequester ? 3 : 4;
    const step = isHrdRequester ? (status === 'approved' ? 3 : 2) : meta.step;
    return `
        <div class="space-y-1">
            <span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full ${meta.badge}">
                ${meta.label}
            </span>
            <div class="flex items-center gap-1 w-28">
                ${Array.from({ length: totalSteps }, (_, i) => i + 1).map(s => `<div class="h-1.5 flex-1 rounded-full ${s <= step ? 'bg-indigo-600' : 'bg-slate-200'}"></div>`).join('')}
            </div>
        </div>
    `;
}

function renderRequestsTable(rows) {
    const tbody = document.getElementById('requestsTableBody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-10 text-center text-slate-400 text-xs">Belum ada pengajuan izin atau lembur pada periode ${currentPeriod}.</td></tr>`;
        return;
    }

    tbody.innerHTML = rows.map(r => {
        const isIzin = r.category === 'izin';
        const durLabel = isIzin
            ? `${r.duration_days} hari`
            : `${r.duration_hours} jam (${(r.start_time || '').slice(0, 5)} - ${(r.end_time || '').slice(0, 5)})`;
        const dateRange = r.start_date === r.end_date ? r.start_date : `${r.start_date} s/d ${r.end_date}`;
        const canCancel = Number(r.user_id) === Number(currentUser.id) && ['pending_kadiv', 'pending_hrd', 'pending_kepala_hrd'].includes(r.status);

        return `
            <tr onclick="openTrackerDrawer(${r.id})" class="hover:bg-slate-50/90 cursor-pointer transition">
                <td class="px-4 py-3.5">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-indigo-600">${escapeHtml(r.request_code)}</span>
                        ${r.attachment_path ? `<i data-lucide="paperclip" class="w-3.5 h-3.5 text-slate-400" title="Ada lampiran"></i>` : ''}
                    </div>
                    <p class="text-xs font-semibold text-slate-800 mt-0.5">${escapeHtml(r.employee_name)}</p>
                    <p class="text-[11px] text-slate-400">${escapeHtml(r.division_name || '')}</p>
                </td>
                <td class="px-4 py-3.5">
                    <span class="inline-block text-[10px] font-bold uppercase px-2 py-0.5 rounded-md mb-1 ${isIzin ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-700'}">
                        ${isIzin ? 'Izin / Cuti' : 'Lembur'}
                    </span>
                    <p class="text-xs font-semibold text-slate-800">${escapeHtml(r.sub_type)}</p>
                </td>
                <td class="px-4 py-3.5">
                    <p class="text-xs font-medium text-slate-800">${dateRange}</p>
                    <p class="text-[11px] text-slate-500">${durLabel}</p>
                </td>
                <td class="px-4 py-3.5">
                    ${renderMiniTracker(r.status, r.requester_role)}
                </td>
                <td class="px-4 py-3.5 text-right" onclick="event.stopPropagation()">
                    <div class="inline-flex items-center gap-1.5">
                        <button onclick="openTrackerDrawer(${r.id})" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold">
                            Lacak
                        </button>
                        ${canCancel ? `
                            <button onclick="cancelRequest(${r.id})" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 text-[11px] font-semibold">
                                Batal
                            </button>
                        ` : ''}
                    </div>
                </td>
            </tr>
        `;
    }).join('');
    lucide.createIcons();
}

function renderApprovals() {
    const container = document.getElementById('approvalsList');
    if (!container) return;

    const targetRows = cachedRequests.filter(canApproveRequest);

    if (!targetRows.length) {
        container.innerHTML = `
            <div class="col-span-full bg-white p-10 rounded-2xl border border-slate-200 text-center">
                <i data-lucide="check-circle-2" class="w-8 h-8 text-emerald-500 mx-auto mb-2"></i>
                <p class="text-sm font-bold text-slate-800">Semua Antrean Beres!</p>
                <p class="text-xs text-slate-500 mt-1">Tidak ada pengajuan yang dapat Anda proses saat ini pada periode ini.</p>
            </div>
        `;
        lucide.createIcons();
        return;
    }

    container.innerHTML = targetRows.map(r => {
        const isIzin = r.category === 'izin';
        const durLabel = isIzin ? `${r.duration_days} hari (${r.start_date})` : `${r.duration_hours} jam (${r.start_date})`;
        const statusBadge = STATUS_META[r.status]?.badge || '';
        const statusLabel = STATUS_META[r.status]?.label || '';

        return `
            <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-sm flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold text-indigo-600">${escapeHtml(r.request_code)}</span>
                        <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full ${statusBadge}">${statusLabel}</span>
                    </div>
                    <h4 class="text-sm font-bold text-slate-900">${escapeHtml(r.employee_name)} <span class="font-normal text-slate-500 text-xs">(${escapeHtml(r.division_name || '')})</span></h4>
                    <p class="text-xs font-semibold text-indigo-700 mt-1">${escapeHtml(r.sub_type)} &bull; ${durLabel}</p>
                    <p class="text-xs text-slate-600 mt-2 bg-slate-50 p-3 rounded-xl border border-slate-100">${escapeHtml(r.reason)}</p>
                    ${r.attachment_path ? `
                        <a href="${escapeHtml(r.attachment_path)}" target="_blank" class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:underline mt-2">
                            <i data-lucide="paperclip" class="w-3.5 h-3.5"></i> Lihat Lampiran Surat
                        </a>
                    ` : ''}
                </div>
                <div class="pt-3 border-t border-slate-100 space-y-2">
                    <input type="text" id="note-${r.id}" placeholder="Catatan persetujuan (opsional)..."
                           class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <div class="flex items-center gap-2">
                        <button onclick="processApproval(${r.id}, 'approve')"
                                class="flex-1 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition">
                            ${isHRD ? 'Verifikasi & Sinkron' : 'Setujui'}
                        </button>
                        <button onclick="processApproval(${r.id}, 'reject')"
                                class="px-4 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition">
                            Tolak
                        </button>
                    </div>
                </div>
            </div>
        `;
    }).join('');
    lucide.createIcons();
}

async function processApproval(requestId, action) {
    const note = document.getElementById(`note-${requestId}`)?.value || '';
    const res = await fetch('api/approvals.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ request_id: requestId, action, note })
    });
    const data = await res.json();
    if (!data.success) {
        showToast(data.message || 'Gagal memproses.', 'error');
        return;
    }
    showToast(data.message);
    refreshAllData();
}

async function bulkVerifyHRD() {
    const pendingIds = cachedRequests.filter(r => r.status === 'pending_hrd').map(r => r.id);
    if (!pendingIds.length) {
        showToast('Tidak ada pengajuan berstatus Menunggu HRD.', 'error');
        return;
    }
    const res = await fetch('api/approvals.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'bulk_verify_hrd', ids: pendingIds })
    });
    const data = await res.json();
    if (data.success) {
        showToast(data.message);
        refreshAllData();
    } else {
        showToast(data.message || 'Gagal verifikasi massal.', 'error');
    }
}

// Modal Request
function openRequestModal(category) {
    document.getElementById('reqCategory').value = category;
    const isIzin = category === 'izin';
    document.getElementById('requestModalTitle').textContent = isIzin ? 'Ajukan Izin / Cuti Terstruktur' : 'Catat Lembur Karyawan';

    const subSel = document.getElementById('reqSubType');
    subSel.innerHTML = SUB_TYPES[category].map(s => `<option value="${s}">${s}</option>`).join('');

    document.getElementById('endDateWrapper').classList.toggle('hidden', !isIzin);
    document.getElementById('attachmentWrapper').classList.toggle('hidden', !isIzin);
    document.getElementById('timeWrapper').classList.toggle('hidden', isIzin);

    document.getElementById('requestModal').classList.remove('hidden');
}

function closeRequestModal() {
    document.getElementById('requestModal').classList.add('hidden');
    document.getElementById('requestForm').reset();
}

async function submitRequestForm(e) {
    e.preventDefault();
    const formData = new FormData(e.target);

    const res = await fetch('api/requests.php', {
        method: 'POST',
        body: formData
    });
    const data = await res.json();
    if (!data.success) {
        showToast(data.message || 'Gagal mengirim pengajuan.', 'error');
        return;
    }
    showToast(data.message);
    closeRequestModal();
    refreshAllData();
}

async function cancelRequest(id) {
    if (!confirm('Batalkan pengajuan ini?')) return;
    const res = await fetch(`api/requests.php?id=${id}`, { method: 'DELETE' });
    const data = await res.json();
    if (data.success) {
        showToast(data.message);
        refreshAllData();
    } else {
        showToast(data.message, 'error');
    }
}

// Status Tracker Drawer
async function openTrackerDrawer(id) {
    const drawer = document.getElementById('trackerDrawer');
    const body = document.getElementById('drawerBody');
    drawer.classList.remove('hidden');
    body.innerHTML = '<p class="text-xs text-slate-400">Memuat detail tracker...</p>';

    const res = await fetch(`api/requests.php?id=${id}`);
    const data = await res.json();
    if (!data.success) {
        body.innerHTML = `<p class="text-xs text-rose-600">${escapeHtml(data.message)}</p>`;
        return;
    }

    const r = data.request;
    document.getElementById('drawerCode').textContent = r.request_code;
    document.getElementById('drawerTitle').textContent = `${r.sub_type} — ${r.employee_name}`;

    const step = STATUS_META[r.status]?.step ?? 0;
    const isHrdRequester = ['anggota_hrd', 'kepala_hrd'].includes(r.requester_role);
    const isKadivRequester = r.requester_role === 'kepala_divisi';

    let steps = [];
    if (isHrdRequester) {
        const hrdStep = r.status === 'approved' ? 3 : (r.status === 'rejected' ? 0 : 1);
        steps = [
            { num: 1, title: 'Diajukan', desc: r.created_at, done: r.status !== 'rejected' && hrdStep >= 1 },
            { num: 2, title: 'Persetujuan Kepala HRD', desc: r.hrd_action_at ? `${r.hrd_name || 'Kepala HRD'} (${r.hrd_action_at})` : 'Menunggu persetujuan Kepala HRD', done: r.status !== 'rejected' && hrdStep >= 2 },
            { num: 3, title: 'Tersinkron & Siap Gaji', desc: Number(r.is_payroll_synced) === 1 ? `Periode ${r.payroll_period}` : 'Belum masuk rekap final', done: r.status !== 'rejected' && hrdStep >= 3 }
        ];
    } else if (isKadivRequester) {
        steps = [
            { num: 1, title: 'Diajukan Kepala Divisi', desc: r.created_at, done: r.status !== 'rejected' && step >= 1 },
            { num: 2, title: 'Verifikasi HRD & Payroll', desc: r.hrd_action_at ? `${r.hrd_name || 'HRD'} (${r.hrd_action_at})` : 'Menunggu verifikasi HRD', done: r.status !== 'rejected' && step >= 3 },
            { num: 3, title: 'Tersinkron & Siap Gaji', desc: Number(r.is_payroll_synced) === 1 ? `Periode ${r.payroll_period}` : 'Belum masuk rekap final', done: r.status !== 'rejected' && step >= 4 }
        ];
    } else {
        steps = [
            { num: 1, title: 'Diajukan Karyawan', desc: r.created_at, done: r.status !== 'rejected' && step >= 1 },
            { num: 2, title: 'Persetujuan Kepala Divisi', desc: r.kadiv_action_at ? `${r.kadiv_name || 'Kadiv'} (${r.kadiv_action_at})` : 'Menunggu tinjauan Kadiv', done: r.status !== 'rejected' && step >= 2 },
            { num: 3, title: 'Verifikasi HRD & Payroll', desc: r.hrd_action_at ? `${r.hrd_name || 'HRD'} (${r.hrd_action_at})` : 'Menunggu verifikasi HRD', done: r.status !== 'rejected' && step >= 3 },
            { num: 4, title: 'Tersinkron & Siap Gaji', desc: Number(r.is_payroll_synced) === 1 ? `Periode ${r.payroll_period}` : 'Belum masuk rekap final', done: r.status !== 'rejected' && step >= 4 }
        ];
    }

    const totalSteps = steps.length;
    const timelineHtml = steps.map((s, idx) => {
        const done = s.done;
        return `
            <div class="flex gap-3">
                <div class="flex flex-col items-center">
                    <div class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold ${done ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-500'}">
                        ${done ? '✓' : s.num}
                    </div>
                    ${idx < totalSteps - 1 ? `<div class="w-0.5 flex-1 my-1 ${done ? 'bg-indigo-600' : 'bg-slate-200'}"></div>` : ''}
                </div>
                <div class="pb-4">
                    <p class="text-xs font-bold ${done ? 'text-slate-900' : 'text-slate-500'}">${s.title}</p>
                    <p class="text-[11px] text-slate-400">${escapeHtml(s.desc)}</p>
                </div>
            </div>
        `;
    }).join('');

    const logsHtml = (r.logs || []).map(l => `
        <div class="bg-slate-50 p-3 rounded-xl border border-slate-100">
            <div class="flex items-center justify-between text-[11px]">
                <span class="font-bold text-slate-800">${escapeHtml(l.action)}</span>
                <span class="text-slate-400">${escapeHtml(l.created_at)}</span>
            </div>
            <p class="text-[11px] text-slate-600 mt-1">${escapeHtml(l.actor_name)}: ${escapeHtml(l.note || '-')}</p>
        </div>
    `).join('');

    body.innerHTML = `
        <div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/70 space-y-2 text-xs">
            <div class="flex justify-between"><span class="text-slate-500">Divisi</span><span class="font-semibold">${escapeHtml(r.division_name || '-')}</span></div>
            <div class="flex justify-between"><span class="text-slate-500">Tanggal</span><span class="font-semibold">${r.start_date}${r.end_date !== r.start_date ? ' s/d ' + r.end_date : ''}</span></div>
            <div class="flex justify-between"><span class="text-slate-500">Durasi</span><span class="font-semibold">${r.category === 'izin' ? r.duration_days + ' hari' : r.duration_hours + ' jam'}</span></div>
            <div class="pt-2 border-t border-slate-200/70">
                <span class="text-slate-500 block mb-1">Alasan / Keterangan:</span>
                <p class="text-slate-800 font-medium">${escapeHtml(r.reason)}</p>
            </div>
            ${r.attachment_path ? `<a href="${escapeHtml(r.attachment_path)}" target="_blank" class="inline-flex items-center gap-1 text-indigo-600 font-semibold pt-1 hover:underline">Lihat Lampiran</a>` : ''}
        </div>

        <div>
            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-3">Status Tracker (${totalSteps} Tahap)</h4>
            <div>${timelineHtml}</div>
        </div>

        <div>
            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2">Riwayat Aktivitas</h4>
            <div class="space-y-2">${logsHtml}</div>
        </div>
    `;
}

function closeTrackerDrawer() {
    document.getElementById('trackerDrawer').classList.add('hidden');
}

// AI Crosscheck & Anomaly
async function loadAiAnalysis() {
    try {
        const res = await fetch(`api/ai_assistant.php?action=analyze&period=${encodeURIComponent(currentPeriod)}`);
        const data = await res.json();
        if (!data.success) return;

        const a = data.analysis;
        document.getElementById('aiReadinessScore').textContent = `${a.readiness_score}%`;
        document.getElementById('aiReadinessBar').style.width = `${a.readiness_score}%`;
        document.getElementById('aiSummaryBox').textContent = a.summary_text;

        const badgeAnom = document.getElementById('badgeAnomalyCount');
        if (badgeAnom) {
            badgeAnom.textContent = a.anomalies.length;
            badgeAnom.classList.toggle('hidden', a.anomalies.length === 0);
        }

        const anomList = document.getElementById('aiAnomaliesList');
        if (!a.anomalies.length) {
            anomList.innerHTML = `<p class="text-slate-400 py-4 text-center">Tidak ada anomali terdeteksi pada periode ini.</p>`;
        } else {
            anomList.innerHTML = a.anomalies.map(item => `
                <div onclick="openTrackerDrawer(${item.request_id})" class="p-3 rounded-xl border cursor-pointer hover:opacity-90 transition ${
                    item.severity === 'critical' ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-900'
                }">
                    <p class="font-bold">${escapeHtml(item.title)}</p>
                    <p class="mt-1 opacity-90">${escapeHtml(item.detail)}</p>
                </div>
            `).join('');
        }

        const unsyncedList = document.getElementById('aiUnsyncedList');
        const combinedUnsynced = [
            ...a.pending_kadiv.map(x => ({ ...x, tag: 'Belum Disetujui Kadiv', cls: 'bg-amber-100 text-amber-800' })),
            ...a.pending_hrd.map(x => ({ ...x, tag: 'Menunggu HRD', cls: 'bg-sky-100 text-sky-800' })),
            ...(a.pending_kepala_hrd || []).map(x => ({ ...x, tag: 'Menunggu Kepala HRD', cls: 'bg-purple-100 text-purple-800' }))
        ];
        if (!combinedUnsynced.length) {
            unsyncedList.innerHTML = `<p class="text-slate-400 py-4 text-center">Semua pengajuan sudah disetujui dan tersinkronisasi.</p>`;
        } else {
            unsyncedList.innerHTML = combinedUnsynced.map(u => `
                <div onclick="openTrackerDrawer(${u.id})" class="p-3 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 cursor-pointer flex items-center justify-between gap-2">
                    <div>
                        <p class="font-bold text-slate-800">${escapeHtml(u.employee_name)} <span class="text-indigo-600">(${escapeHtml(u.request_code)})</span></p>
                        <p class="text-slate-500">${escapeHtml(u.sub_type)} &bull; ${u.start_date}</p>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-1 rounded-full shrink-0 ${u.cls}">${u.tag}</span>
                </div>
            `).join('');
        }
    } catch (e) {
        console.error(e);
    }
}

async function askAI(prompt) {
    const box = document.getElementById('aiResponseBox');
    box.textContent = 'Sedang memproses pertanyaan Anda...';

    try {
        const res = await fetch('api/ai_assistant.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'ask', period: currentPeriod, prompt })
        });
        const data = await res.json();
        if (data.success) {
            box.textContent = data.reply;
        } else {
            box.textContent = data.message || 'Gagal memproses permintaan AI.';
        }
    } catch (e) {
        box.textContent = 'Terjadi kesalahan koneksi saat menghubungi Asisten AI.';
    }
}

// Payroll Recap
async function loadPayrollRecap() {
    try {
        const res = await fetch(`api/payroll_recap.php?period=${encodeURIComponent(currentPeriod)}`);
        const data = await res.json();
        if (!data.success) return;

        const tbody = document.getElementById('payrollTableBody');
        if (!data.recap.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Tidak ada data karyawan.</td></tr>`;
            return;
        }

        tbody.innerHTML = data.recap.map(r => {
            const isReady = r.sync_status === 'Siap Gaji';
            return `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3">
                        <p class="font-bold text-slate-900">${escapeHtml(r.name)}</p>
                        <p class="text-[11px] text-slate-400">${escapeHtml(r.employee_code)} &bull; ${escapeHtml(r.division_name || '')}</p>
                    </td>
                    <td class="px-4 py-3 text-right font-medium text-slate-700">${formatRupiah(r.base_salary)}</td>
                    <td class="px-4 py-3 text-center text-slate-700">${r.approved_leave_days} hr</td>
                    <td class="px-4 py-3 text-center text-slate-700">${r.approved_overtime_hours} jam</td>
                    <td class="px-4 py-3 text-right font-medium text-emerald-700">+${formatRupiah(r.overtime_pay)}</td>
                    <td class="px-4 py-3 text-right font-bold text-slate-900">${formatRupiah(r.net_salary)}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1 rounded-full ${
                            isReady ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                        }">
                            ${isReady ? 'Siap Gaji' : `Perlu Crosscheck (${r.pending_kadiv + r.pending_hrd})`}
                        </span>
                    </td>
                </tr>
            `;
        }).join('');
    } catch (e) {
        console.error(e);
    }
}

function exportPayrollCSV() {
    window.location.href = `api/payroll_recap.php?period=${encodeURIComponent(currentPeriod)}&export=csv`;
}

// Kelola Karyawan (HRD Only)
function renderEmployeesMessage(html) {
    const tbody = document.getElementById('employeesTableBody');
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="px-4 py-8 text-center text-xs">${html}</td></tr>`;
}

async function loadEmployees() {
    if (!isHRD) return;
    renderEmployeesMessage('<span class="text-slate-400">Memuat data karyawan...</span>');
    try {
        const res = await fetch('api/employees.php', { cache: 'no-store' });
        const raw = await res.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch (parseErr) {
            console.error('Respons api/employees.php bukan JSON:', raw);
            throw new Error(res.status === 404
                ? 'File api/employees.php tidak ditemukan di server.'
                : 'Server mengembalikan respons tidak valid (status ' + res.status + '). Cek log error PHP/Apache.');
        }
        if (!data.success) {
            throw new Error(data.message || 'Gagal memuat data karyawan.');
        }

        cachedDivisions = data.divisions || [];
        const divSel = document.getElementById('empDivision');
        if (divSel) {
            divSel.innerHTML = cachedDivisions.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
        }
        // Kepala HRD hanya boleh 1: nonaktifkan opsi bila sudah ada
        const kepalaOpt = document.querySelector('#empRole option[value="kepala_hrd"]');
        if (kepalaOpt) {
            kepalaOpt.disabled = !!data.has_kepala_hrd;
            kepalaOpt.textContent = data.has_kepala_hrd ? 'Kepala HRD (sudah ada)' : 'Kepala HRD (Maks. 1)';
        }

        const tbody = document.getElementById('employeesTableBody');
        if (!tbody) return;

        if (!data.employees.length) {
            renderEmployeesMessage('<span class="text-slate-400">Belum ada data karyawan.</span>');
            return;
        }

        tbody.innerHTML = data.employees.map(emp => {
            const isSelf = Number(emp.id) === Number(currentUser.id);
            const isKepala = emp.role === 'kepala_hrd';
            const pwId = `pw-${emp.id}`;
            const hasPw = !!emp.password_plain;
            return `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3">
                        <span class="text-[11px] font-bold text-indigo-600">${escapeHtml(emp.employee_code)}</span>
                        <p class="font-bold text-slate-900">${escapeHtml(emp.name)}</p>
                    </td>
                    <td class="px-4 py-3 text-slate-600 text-xs">${escapeHtml(emp.email)}</td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-1.5">
                            <span id="${pwId}" data-pw="${escapeHtml(emp.password_plain || '')}" data-visible="0" class="text-xs font-mono text-slate-500 select-all">${hasPw ? '••••••••' : '(tidak tersedia)'}</span>
                            ${hasPw ? `
                            <button type="button" onclick="togglePw('${pwId}')" title="Tampilkan/sembunyikan"
                                    class="text-slate-400 hover:text-indigo-600">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>` : ''}
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 mb-0.5">${escapeHtml(ROLE_LABELS[emp.role] || emp.role)}</span>
                        <p class="text-xs text-slate-700">${escapeHtml(emp.position)}</p>
                    </td>
                    <td class="px-4 py-3 text-slate-600 text-xs">${escapeHtml(emp.division_name || '-')}</td>
                    <td class="px-4 py-3 text-right font-medium text-slate-800">${formatRupiah(emp.base_salary)}</td>
                    <td class="px-4 py-3 text-center text-slate-700">${emp.leave_quota} hr</td>
                    <td class="px-4 py-3 text-right">
                        ${isSelf ? `<span class="text-[11px] text-slate-400 italic">Akun Aktif</span>`
                          : isKepala ? `<span class="text-[11px] text-slate-400 italic">Dilindungi</span>`
                          : `<button type="button" data-del-id="${emp.id}" data-del-name="${escapeHtml(emp.name)}"
                                    class="btn-delete-emp px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 text-[11px] font-semibold">
                                Hapus
                            </button>`}
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('.btn-delete-emp').forEach(btn => {
            btn.addEventListener('click', () => deleteEmployee(btn.dataset.delId, btn.dataset.delName));
        });
    } catch (e) {
        console.error(e);
        renderEmployeesMessage(`
            <p class="text-rose-600 font-semibold">${escapeHtml(e.message || 'Gagal memuat data karyawan.')}</p>
            <button type="button" onclick="loadEmployees()" class="mt-3 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold">Coba lagi</button>
        `);
    }
}

function togglePw(id) {
    const el = document.getElementById(id);
    if (!el) return;
    const visible = el.dataset.visible === '1';
    el.textContent = visible ? '••••••••' : el.dataset.pw;
    el.dataset.visible = visible ? '0' : '1';
}

async function openEmployeeModal() {
    if (!cachedDivisions.length) {
        await loadEmployees();
    }
    document.getElementById('employeeModal')?.classList.remove('hidden');
}

function closeEmployeeModal() {
    document.getElementById('employeeModal').classList.add('hidden');
    document.getElementById('employeeForm').reset();
}

async function submitEmployeeForm(e) {
    e.preventDefault();
    const payload = {
        name: document.getElementById('empName').value.trim(),
        email: document.getElementById('empEmail').value.trim(),
        password: document.getElementById('empPassword').value,
        role: document.getElementById('empRole').value,
        division_id: document.getElementById('empDivision').value,
        position: document.getElementById('empPosition').value.trim(),
        base_salary: document.getElementById('empSalary').value,
        leave_quota: document.getElementById('empQuota').value
    };

    const res = await fetch('api/employees.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (!data.success) {
        showToast(data.message || 'Gagal menambahkan karyawan.', 'error');
        return;
    }
    showToast(data.message);
    closeEmployeeModal();
    loadEmployees();
    loadPayrollRecap();
}

async function deleteEmployee(id, name) {
    if (!confirm(`Hapus karyawan ${name}? Semua pengajuan miliknya juga akan terhapus.`)) return;
    const res = await fetch(`api/employees.php?id=${id}`, { method: 'DELETE' });
    const data = await res.json();
    if (data.success) {
        showToast(data.message);
        loadEmployees();
        loadPayrollRecap();
        loadRequests();
    } else {
        showToast(data.message || 'Gagal menghapus karyawan.', 'error');
    }
}
