<?php
require_once __DIR__ . '/config/auth.php';
getDB();

if (currentUser()) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrewSync — Masuk ke Portal Operasional HR</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-slate-50 via-indigo-50/40 to-slate-100">
    <div class="w-full max-w-4xl grid md:grid-cols-5 bg-white rounded-2xl shadow-xl shadow-slate-200/70 border border-slate-200/80 overflow-hidden">
        <!-- Left Brand Panel -->
        <div class="md:col-span-2 bg-slate-900 text-white p-8 flex flex-col justify-between">
            <div>
                <div class="flex items-center gap-2.5 mb-8">
                    <div class="w-9 h-9 rounded-xl bg-indigo-500 flex items-center justify-center shadow-lg shadow-indigo-500/30">
                        <i data-lucide="layers" class="w-5 h-5 text-white"></i>
                    </div>
                    <span class="text-xl font-bold tracking-tight">CrewSync</span>
                </div>
                <h1 class="text-2xl font-bold leading-snug mb-3">
                    Operasional HR Terpusat, Transparan &amp; Siap Gaji.
                </h1>
                <p class="text-sm text-slate-300 leading-relaxed">
                    Kelola pengajuan izin, catatan lembur, persetujuan Kepala Divisi, hingga crosscheck rekap gaji dengan asisten AI dalam satu tempat.
                </p>
            </div>
            <div class="mt-8 space-y-3 text-xs text-slate-300">
                <div class="flex items-center gap-2">
                    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                    <span>Status Tracker 4-Tahap Real-Time</span>
                </div>
                <div class="flex items-center gap-2">
                    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                    <span>Asisten AI Sesuai Jabatan</span>
                </div>
                <div class="flex items-center gap-2">
                    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                    <span>Rekap Siap Gaji &amp; Export CSV</span>
                </div>
            </div>
        </div>

        <!-- Right Login Form -->
        <div class="md:col-span-3 p-8 sm:p-10 flex flex-col justify-center">
            <div class="mb-6">
                <h2 class="text-xl font-bold text-slate-900">Masuk ke CrewSync</h2>
                <p class="text-sm text-slate-500 mt-1">Masukkan email perusahaan dan password akun Anda.</p>
            </div>

            <div id="loginError" class="hidden mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm"></div>

            <form id="loginForm" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Email Perusahaan</label>
                    <input type="email" id="email" required placeholder="nama@crewsync.id"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Password</label>
                    <input type="password" id="password" required placeholder="••••••••"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>
                <button type="submit" id="loginBtn"
                        class="w-full py-2.5 px-4 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl text-sm transition flex items-center justify-center gap-2 shadow-sm">
                    <span>Masuk</span>
                    <i data-lucide="arrow-right" class="w-4 h-4"></i>
                </button>
            </form>

            <p class="mt-6 text-xs text-slate-400">
                Belum memiliki akun? Hubungi <strong>HRD</strong> perusahaan untuk mendaftarkan akun karyawan Anda.
            </p>
        </div>
    </div>

    <script>
        lucide.createIcons();

        document.getElementById('loginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const errEl = document.getElementById('loginError');
            errEl.classList.add('hidden');

            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;

            try {
                const res = await fetch('api/auth.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'login', email, password })
                });
                const data = await res.json();
                if (!data.success) {
                    errEl.textContent = data.message || 'Gagal masuk.';
                    errEl.classList.remove('hidden');
                    return;
                }
                window.location.href = 'dashboard.php';
            } catch (err) {
                errEl.textContent = 'Terjadi kesalahan koneksi ke server.';
                errEl.classList.remove('hidden');
            }
        });
    </script>
</body>
</html>
