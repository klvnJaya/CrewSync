<?php
require_once __DIR__ . '/config/auth.php';

$user = currentUser();
if (!$user) {
    header('Location: index.php');
    exit;
}

$roleLabels = [
    'karyawan' => ['label' => 'Karyawan / Staf', 'badge' => 'bg-sky-100 text-sky-700', 'ai_name' => 'Asisten AI Karyawan'],
    'kepala_divisi' => ['label' => 'Kepala Divisi', 'badge' => 'bg-amber-100 text-amber-800', 'ai_name' => 'Asisten AI Kadiv'],
    'anggota_hrd' => ['label' => 'Anggota HRD', 'badge' => 'bg-emerald-100 text-emerald-800', 'ai_name' => 'Asisten AI HRD'],
    'kepala_hrd' => ['label' => 'Kepala HRD', 'badge' => 'bg-purple-100 text-purple-800', 'ai_name' => 'Asisten AI HRD'],
];
$currentRoleInfo = $roleLabels[$user['role']] ?? $roleLabels['karyawan'];
$isHRD = isHRDRole($user['role']);
$aiAssistantName = $currentRoleInfo['ai_name'];
$currentPeriod = date('Y-m');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrewSync — Dashboard Operasional HR</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="min-h-screen flex flex-col">
    <!-- Top Navbar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30 no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-600 flex items-center justify-center shadow-sm">
                    <i data-lucide="layers" class="w-5 h-5 text-white"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-lg text-slate-900 tracking-tight">CrewSync</span>
                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full <?= $currentRoleInfo['badge'] ?>">
                            <?= htmlspecialchars($currentRoleInfo['label']) ?>
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 hidden sm:block">
                        <?= htmlspecialchars($user['name']) ?> &bull; <?= htmlspecialchars($user['division_name'] ?? 'Perusahaan') ?>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <div class="flex items-center gap-1.5 bg-slate-100 px-2.5 py-1.5 rounded-xl border border-slate-200">
                    <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-500"></i>
                    <input type="month" id="periodPicker" value="<?= $currentPeriod ?>"
                           class="bg-transparent text-xs font-semibold text-slate-700 focus:outline-none cursor-pointer">
                </div>

                <button onclick="logout()" title="Keluar"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold flex items-center gap-1.5 transition">
                    <i data-lucide="log-out" class="w-4 h-4"></i>
                    <span class="hidden sm:inline">Keluar</span>
                </button>
            </div>
        </div>

        <!-- Sub-Navigation Tabs -->
        <div class="max-w-7xl mx-auto px-4 sm:px-6 flex items-center gap-1 overflow-x-auto border-t border-slate-100">
            <button onclick="switchTab('tracker')" data-tab="tracker"
                    class="tab-btn px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 border-indigo-600 text-indigo-600 flex items-center gap-2 whitespace-nowrap">
                <i data-lucide="activity" class="w-4 h-4"></i>
                <span>Pengajuan &amp; Status Tracker</span>
            </button>

            <?php if ($user['role'] !== 'karyawan'): ?>
            <button onclick="switchTab('approvals')" data-tab="approvals"
                    class="tab-btn px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center gap-2 whitespace-nowrap">
                <i data-lucide="check-square" class="w-4 h-4"></i>
                <span>Antrean Persetujuan</span>
                <span id="badgePendingCount" class="hidden px-1.5 py-0.5 text-[10px] rounded-full bg-amber-100 text-amber-800 font-bold">0</span>
            </button>
            <?php endif; ?>

            <button onclick="switchTab('ai')" data-tab="ai"
                    class="tab-btn px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center gap-2 whitespace-nowrap">
                <i data-lucide="sparkles" class="w-4 h-4"></i>
                <span><?= htmlspecialchars($aiAssistantName) ?></span>
                <span id="badgeAnomalyCount" class="hidden px-1.5 py-0.5 text-[10px] rounded-full bg-rose-100 text-rose-700 font-bold">0</span>
            </button>

            <button onclick="switchTab('payroll')" data-tab="payroll"
                    class="tab-btn px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center gap-2 whitespace-nowrap">
                <i data-lucide="wallet" class="w-4 h-4"></i>
                <span><?= $user['role'] === 'karyawan' ? 'Estimasi Slip Gaji' : 'Rekap Siap Gaji' ?></span>
            </button>

            <?php if ($isHRD): ?>
            <button onclick="switchTab('employees')" data-tab="employees"
                    class="tab-btn px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center gap-2 whitespace-nowrap">
                <i data-lucide="users" class="w-4 h-4"></i>
                <span>Kelola Karyawan</span>
            </button>
            <?php endif; ?>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-6 space-y-6">
        <!-- KPI Row -->
        <section id="kpiRow" class="grid grid-cols-2 lg:grid-cols-4 gap-4 no-print">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium mb-1">
                    <span>Total Pengajuan</span>
                    <i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i>
                </div>
                <p id="kpiTotal" class="text-2xl font-bold text-slate-900">0</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Periode terpilih</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium mb-1">
                    <span>Menunggu Proses</span>
                    <i data-lucide="clock" class="w-4 h-4 text-amber-500"></i>
                </div>
                <p id="kpiPending" class="text-2xl font-bold text-amber-600">0</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Kadiv / HRD / Kepala HRD</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium mb-1">
                    <span>Siap Gaji (Sinkron)</span>
                    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-500"></i>
                </div>
                <p id="kpiApproved" class="text-2xl font-bold text-emerald-600">0</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Terverifikasi final</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium mb-1">
                    <span>Sisa Cuti Tahunan</span>
                    <i data-lucide="sun" class="w-4 h-4 text-sky-500"></i>
                </div>
                <p id="kpiQuota" class="text-2xl font-bold text-slate-900"><?= (int)$user['leave_quota'] ?> <span class="text-sm font-normal text-slate-500">hari</span></p>
                <p class="text-[11px] text-slate-400 mt-0.5">Kuota aktif Anda</p>
            </div>
        </section>

        <!-- TAB 1: TRACKER & PENGAJUAN -->
        <section id="tab-tracker" class="tab-panel space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Daftar Izin &amp; Lembur</h2>
                    <p class="text-xs text-slate-500">Klik pengajuan untuk melihat Status Tracker 4-Tahap secara transparan.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="openRequestModal('izin')"
                            class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold flex items-center gap-1.5 shadow-sm transition">
                        <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                        <span>Ajukan Izin</span>
                    </button>
                    <button onclick="openRequestModal('lembur')"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold flex items-center gap-1.5 shadow-sm transition">
                        <i data-lucide="clock-4" class="w-4 h-4"></i>
                        <span>Catat Lembur</span>
                    </button>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white p-3 rounded-2xl border border-slate-200/80 flex flex-wrap items-center gap-2">
                <select id="filterCategory" class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 bg-slate-50">
                    <option value="all">Semua Kategori</option>
                    <option value="izin">Izin / Cuti</option>
                    <option value="lembur">Lembur</option>
                </select>
                <select id="filterStatus" class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 bg-slate-50">
                    <option value="all">Semua Status</option>
                    <option value="pending_kadiv">Menunggu Kepala Divisi</option>
                    <option value="pending_hrd">Menunggu HRD</option>
                    <option value="pending_kepala_hrd">Menunggu Kepala HRD</option>
                    <option value="approved">Siap Gaji (Disetujui)</option>
                    <option value="rejected">Ditolak</option>
                </select>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-3">Kode &amp; Karyawan</th>
                                <th class="px-4 py-3">Jenis Pengajuan</th>
                                <th class="px-4 py-3">Tanggal &amp; Durasi</th>
                                <th class="px-4 py-3">Status Tracker</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="requestsTableBody" class="divide-y divide-slate-100 text-sm">
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 text-xs">Memuat data...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 2: ANTREAN PERSETUJUAN (KADIV & HRD) -->
        <?php if ($user['role'] !== 'karyawan'): ?>
        <section id="tab-approvals" class="tab-panel hidden space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">
                        <?= $user['role'] === 'kepala_divisi'
                            ? 'Antrean Persetujuan Kepala Divisi'
                            : ($user['role'] === 'kepala_hrd' ? 'Antrean Persetujuan &amp; Verifikasi Kepala HRD' : 'Verifikasi HRD &amp; Payroll') ?>
                    </h2>
                    <p class="text-xs text-slate-500">
                        <?= $user['role'] === 'kepala_divisi'
                            ? 'Tinjau pengajuan izin & lembur dari anggota divisi Anda sebelum diteruskan ke HRD.'
                            : 'HRD hanya dapat mengonfirmasi pengajuan karyawan setelah disetujui Kepala Divisi.' ?>
                    </p>
                </div>
                <?php if ($isHRD): ?>
                <button onclick="bulkVerifyHRD()" id="bulkVerifyBtn"
                        class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold flex items-center gap-1.5 shadow-sm transition">
                    <i data-lucide="check-check" class="w-4 h-4"></i>
                    <span>Verifikasi Semua Siap Sinkron</span>
                </button>
                <?php endif; ?>
            </div>

            <div id="approvalsList" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="col-span-full bg-white p-8 rounded-2xl border border-slate-200 text-center text-slate-400 text-xs">Memuat antrean...</div>
            </div>
        </section>
        <?php endif; ?>

        <!-- TAB 3: ASISTEN AI SESUAI JABATAN -->
        <section id="tab-ai" class="tab-panel hidden space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="sparkles" class="w-5 h-5 text-indigo-600"></i>
                        <span id="aiHeadingTitle"><?= htmlspecialchars($aiAssistantName) ?></span>
                    </h2>
                    <p class="text-xs text-slate-500">Tanyakan langsung mengenai status izin, lembur, sisa cuti, anomali, atau kesiapan penggajian.</p>
                </div>
                <span class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 text-xs font-semibold text-indigo-700 flex items-center gap-1.5">
                    <i data-lucide="cpu" class="w-3.5 h-3.5 text-indigo-600"></i>
                    <span>Smart Analyzer</span>
                </span>
            </div>

            <!-- AI Summary & Score -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                    <div>
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Skor Kesiapan Data</span>
                        <div class="mt-2 flex items-baseline gap-2">
                            <span id="aiReadinessScore" class="text-4xl font-bold text-indigo-600">--%</span>
                            <span class="text-xs text-slate-500">Sinkronisasi</span>
                        </div>
                        <div class="w-full bg-slate-100 h-2.5 rounded-full mt-3 overflow-hidden">
                            <div id="aiReadinessBar" class="bg-indigo-600 h-2.5 rounded-full transition-all duration-500" style="width: 0%"></div>
                        </div>
                    </div>
                    <p id="aiSummaryBox" class="mt-4 text-xs text-slate-600 whitespace-pre-line leading-relaxed bg-slate-50 p-3 rounded-xl border border-slate-100"></p>
                </div>

                <!-- Interactive AI Prompt -->
                <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                            <span class="text-xs font-semibold text-slate-700 uppercase tracking-wider"><?= htmlspecialchars($aiAssistantName) ?></span>
                            <div class="flex flex-wrap gap-1.5">
                                <button onclick="askAI('Buat ringkasan kesiapan gaji dan daftar tindakan prioritas.')"
                                        class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-[11px] font-semibold transition">
                                    Ringkas Rekap
                                </button>
                                <button onclick="askAI('Jelaskan semua anomali dan potensi selisih yang ditemukan.')"
                                        class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-semibold transition">
                                    Cek Anomali
                                </button>
                                <?php if ($user['role'] === 'kepala_divisi'): ?>
                                <button onclick="askAI('Siapa saja anggota divisi saya yang masih memiliki pengajuan belum disetujui?')"
                                        class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-semibold transition">
                                    Cek Pending Divisi
                                </button>
                                <?php elseif ($isHRD): ?>
                                <button onclick="askAI('Siapa saja yang masih memiliki pengajuan belum diproses atau belum sinkron ke rekap gaji?')"
                                        class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-semibold transition">
                                    Cek Data Belum Sinkron
                                </button>
                                <?php else: ?>
                                <button onclick="askAI('Berapa sisa kuota cuti tahunan saya?')"
                                        class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 text-[11px] font-semibold transition">
                                    Cek Sisa Cuti
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div id="aiResponseBox" class="min-h-[140px] max-h-64 overflow-y-auto bg-slate-50 border border-slate-200/70 rounded-xl p-4 text-xs text-slate-700 whitespace-pre-line leading-relaxed">
                            Halo <?= htmlspecialchars($user['name']) ?>! Saya <?= htmlspecialchars($aiAssistantName) ?>. Silakan ketik pertanyaan Anda atau klik tombol cepat di atas.
                        </div>
                    </div>
                    <form id="aiPromptForm" class="mt-3 flex gap-2">
                        <input type="text" id="aiPromptInput" placeholder="Tanyakan sesuatu (misal: siapa saja yang lembur, data pending, sisa cuti...)"
                               class="flex-1 px-3.5 py-2 rounded-xl border border-slate-300 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold flex items-center gap-1.5">
                            <i data-lucide="send" class="w-3.5 h-3.5"></i>
                            <span>Tanya AI</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Anomaly & Unsynced Lists -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-500"></i>
                        <span>Anomali &amp; Potensi Selisih</span>
                    </h3>
                    <div id="aiAnomaliesList" class="space-y-2.5 text-xs"></div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                        <i data-lucide="refresh-cw" class="w-4 h-4 text-amber-500"></i>
                        <span>Data Belum Disetujui / Belum Sinkron</span>
                    </h3>
                    <div id="aiUnsyncedList" class="space-y-2.5 text-xs"></div>
                </div>
            </div>
        </section>

        <!-- TAB 4: REKAP SIAP GAJI -->
        <section id="tab-payroll" class="tab-panel hidden space-y-4 print-full">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 no-print">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">
                        <?= $user['role'] === 'karyawan' ? 'Estimasi Slip Gaji Bulanan' : 'Rekap Siap Gaji (Payroll Readiness)' ?>
                    </h2>
                    <p class="text-xs text-slate-500">Kalkulasi otomatis gaji pokok, tunjangan lembur disetujui, dan status sinkronisasi.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="exportPayrollCSV()"
                            class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5">
                        <i data-lucide="download" class="w-4 h-4"></i>
                        <span>Export CSV</span>
                    </button>
                    <button onclick="window.print()"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold flex items-center gap-1.5">
                        <i data-lucide="printer" class="w-4 h-4"></i>
                        <span>Cetak Rekap</span>
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-3">Karyawan</th>
                                <th class="px-4 py-3 text-right">Gaji Pokok</th>
                                <th class="px-4 py-3 text-center">Izin/Cuti</th>
                                <th class="px-4 py-3 text-center">Lembur Disetujui</th>
                                <th class="px-4 py-3 text-right">Tunj. Lembur</th>
                                <th class="px-4 py-3 text-right">Estimasi Bersih</th>
                                <th class="px-4 py-3 text-center">Status Sinkron</th>
                            </tr>
                        </thead>
                        <tbody id="payrollTableBody" class="divide-y divide-slate-100 text-xs sm:text-sm">
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Memuat rekap gaji...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 5: KELOLA KARYAWAN (KHUSUS ANGGOTA HRD & KEPALA HRD) -->
        <?php if ($isHRD): ?>
        <section id="tab-employees" class="tab-panel hidden space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Kelola Data Karyawan</h2>
                    <p class="text-xs text-slate-500">Lihat seluruh data karyawan (termasuk email &amp; password), tambah karyawan baru, atau hapus akun karyawan. Kepala HRD hanya boleh ada 1 orang.</p>
                </div>
                <button onclick="openEmployeeModal()"
                        class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold flex items-center gap-1.5 shadow-sm transition">
                    <i data-lucide="user-plus" class="w-4 h-4"></i>
                    <span>Tambah Karyawan</span>
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-3">Kode &amp; Nama</th>
                                <th class="px-4 py-3">Email</th>
                                <th class="px-4 py-3">Password</th>
                                <th class="px-4 py-3">Role &amp; Jabatan</th>
                                <th class="px-4 py-3">Divisi</th>
                                <th class="px-4 py-3 text-right">Gaji Pokok</th>
                                <th class="px-4 py-3 text-center">Cuti</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="employeesTableBody" class="divide-y divide-slate-100 text-xs sm:text-sm">
                            <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">Memuat data karyawan...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <!-- MODAL: AJUKAN IZIN / CATAT LEMBUR -->
    <div id="requestModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 id="requestModalTitle" class="font-bold text-slate-900">Ajukan Izin</h3>
                <button onclick="closeRequestModal()" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form id="requestForm" class="p-6 space-y-4">
                <input type="hidden" id="reqCategory" name="category" value="izin">

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis / Kategori</label>
                    <select id="reqSubType" name="sub_type" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"></select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Mulai</label>
                        <input type="date" id="reqStartDate" name="start_date" required value="<?= date('Y-m-d') ?>"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                    <div id="endDateWrapper">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Selesai</label>
                        <input type="date" id="reqEndDate" name="end_date" value="<?= date('Y-m-d') ?>"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                </div>

                <div id="timeWrapper" class="hidden grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Mulai</label>
                        <input type="time" id="reqStartTime" name="start_time" value="18:00"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Selesai</label>
                        <input type="time" id="reqEndTime" name="end_time" value="21:00"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan / Deskripsi Pekerjaan</label>
                    <textarea id="reqReason" name="reason" rows="3" required placeholder="Tuliskan keterangan singkat dan jelas..."
                              class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
                </div>

                <div id="attachmentWrapper">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Lampiran Surat (Opsional, wajib untuk Sakit &gt; 1 hari)</label>
                    <input type="file" id="reqAttachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf"
                           class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                </div>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeRequestModal()" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: TAMBAH KARYAWAN (HRD ONLY) -->
    <?php if ($isHRD): ?>
    <div id="employeeModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="font-bold text-slate-900">Tambah Karyawan Baru</h3>
                <button onclick="closeEmployeeModal()" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form id="employeeForm" class="p-6 space-y-3.5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap</label>
                        <input type="text" id="empName" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Perusahaan</label>
                        <input type="email" id="empEmail" required placeholder="nama@crewsync.id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Password Awal</label>
                        <input type="text" id="empPassword" required minlength="6" value="crewsync123" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Role / Wewenang</label>
                        <select id="empRole" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                            <option value="karyawan">Karyawan / Staf</option>
                            <option value="kepala_divisi">Kepala Divisi</option>
                            <option value="anggota_hrd">Anggota HRD</option>
                            <option value="kepala_hrd">Kepala HRD (Maks. 1)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Divisi</label>
                        <select id="empDivision" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Jabatan / Posisi</label>
                        <input type="text" id="empPosition" required placeholder="cth: Staff Finance" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Gaji Pokok (Rp)</label>
                        <input type="number" id="empSalary" required value="6000000" min="0" step="100000" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kuota Cuti (Hari)</label>
                        <input type="number" id="empQuota" required value="12" min="0" max="30" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
                    </div>
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeEmployeeModal()" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">Simpan Karyawan</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- DRAWER: INTERACTIVE STATUS TRACKER -->
    <div id="trackerDrawer" class="fixed inset-0 z-50 hidden bg-slate-900/40 backdrop-blur-xs flex justify-end">
        <div class="bg-white w-full max-w-md h-full shadow-2xl flex flex-col overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <span id="drawerCode" class="text-xs font-bold text-indigo-600">IZN-000</span>
                    <h3 id="drawerTitle" class="font-bold text-slate-900 text-base">Detail Status Tracker</h3>
                </div>
                <button onclick="closeTrackerDrawer()" class="p-1.5 rounded-lg hover:bg-slate-100 text-slate-500">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="drawerBody" class="flex-1 overflow-y-auto p-6 space-y-6"></div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="fixed bottom-5 right-5 z-50 hidden px-4 py-3 rounded-xl shadow-lg text-xs font-semibold text-white transition-all"></div>

    <script>
        window.CREWSYNC_USER = <?= json_encode($user, JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>
