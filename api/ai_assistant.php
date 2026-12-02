<?php
require_once __DIR__ . '/../config/auth.php';

$user = requireAuthAPI();
$pdo = getDB();

$method = $_SERVER['REQUEST_METHOD'];

function getAiNameByRole(string $role): string {
    return match ($role) {
        'karyawan' => 'Asisten AI Karyawan',
        'kepala_divisi' => 'Asisten AI Kadiv',
        'anggota_hrd', 'kepala_hrd' => 'Asisten AI HRD',
        default => 'Asisten AI CrewSync',
    };
}

function analyzePeriodData(PDO $pdo, string $period, array $user): array {
    $where = "r.payroll_period = ?";
    $params = [$period];

    if ($user['role'] === 'karyawan') {
        $where .= " AND r.user_id = ?";
        $params[] = $user['id'];
    } elseif ($user['role'] === 'kepala_divisi') {
        $where .= " AND u.division_id = ?";
        $params[] = $user['division_id'];
    } elseif ($user['role'] === 'anggota_hrd') {
        $where .= " AND NOT (u.role = 'kepala_hrd' AND r.status = 'pending_kepala_hrd')";
    }

    $stmt = $pdo->prepare("
        SELECT r.*, u.name AS employee_name, u.employee_code, u.role AS requester_role, d.name AS division_name
        FROM requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN divisions d ON d.id = u.division_id
        WHERE $where
        ORDER BY r.start_date ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $pendingKadiv = [];
    $pendingHrd = [];
    $pendingKepalaHrd = [];
    $anomalies = [];
    $approvedIzin = 0;
    $approvedLemburHours = 0.0;
    $izinList = [];
    $lemburList = [];

    $userDates = [];
    foreach ($rows as $r) {
        if ($r['category'] === 'izin') $izinList[] = $r;
        if ($r['category'] === 'lembur') $lemburList[] = $r;

        if ($r['status'] === 'rejected') continue;

        if ($r['status'] === 'pending_kadiv') {
            $pendingKadiv[] = $r;
        } elseif ($r['status'] === 'pending_hrd') {
            $pendingHrd[] = $r;
        } elseif ($r['status'] === 'pending_kepala_hrd') {
            $pendingKepalaHrd[] = $r;
        } elseif ($r['status'] === 'approved') {
            if ($r['category'] === 'izin') $approvedIzin += (int)$r['duration_days'];
            if ($r['category'] === 'lembur') $approvedLemburHours += (float)$r['duration_hours'];
        }

        if ($r['category'] === 'izin' && $r['sub_type'] === 'Izin Sakit' && (int)$r['duration_days'] > 1 && empty($r['attachment_path'])) {
            $anomalies[] = [
                'type' => 'missing_attachment',
                'severity' => 'warning',
                'request_id' => (int)$r['id'],
                'request_code' => $r['request_code'],
                'employee_name' => $r['employee_name'],
                'title' => 'Izin Sakit > 1 Hari Tanpa Surat Dokter',
                'detail' => "{$r['employee_name']} ({$r['request_code']}) mengajukan Izin Sakit {$r['duration_days']} hari pada {$r['start_date']} tanpa lampiran surat dokter."
            ];
        }

        if ($r['category'] === 'lembur' && (float)$r['duration_hours'] > 6) {
            $anomalies[] = [
                'type' => 'high_overtime',
                'severity' => 'info',
                'request_id' => (int)$r['id'],
                'request_code' => $r['request_code'],
                'employee_name' => $r['employee_name'],
                'title' => 'Durasi Lembur Tinggi (> 6 Jam)',
                'detail' => "{$r['employee_name']} ({$r['request_code']}) mencatat lembur {$r['duration_hours']} jam pada {$r['start_date']}."
            ];
        }

        $curr = strtotime($r['start_date']);
        $end = strtotime($r['end_date']);
        while ($curr <= $end) {
            $dStr = date('Y-m-d', $curr);
            $userDates[$r['user_id']][$dStr][] = $r;
            $curr = strtotime('+1 day', $curr);
        }
    }

    foreach ($userDates as $uid => $dates) {
        foreach ($dates as $dStr => $items) {
            $hasIzin = false;
            $hasLembur = false;
            $empName = $items[0]['employee_name'];
            $codes = [];
            foreach ($items as $it) {
                if ($it['category'] === 'izin') $hasIzin = true;
                if ($it['category'] === 'lembur') $hasLembur = true;
                $codes[] = $it['request_code'];
            }
            if ($hasIzin && $hasLembur) {
                $anomalies[] = [
                    'type' => 'overlap',
                    'severity' => 'critical',
                    'request_id' => (int)$items[0]['id'],
                    'request_code' => implode(' & ', $codes),
                    'employee_name' => $empName,
                    'title' => 'Bentrok Izin & Lembur di Tanggal Sama',
                    'detail' => "{$empName} memiliki pengajuan Izin dan Lembur di tanggal yang sama ({$dStr}: " . implode(' & ', $codes) . "). Perlu konfirmasi sebelum masuk slip gaji."
                ];
            }
        }
    }

    $totalPending = count($pendingKadiv) + count($pendingHrd) + count($pendingKepalaHrd);
    $totalIssues = $totalPending + count($anomalies);
    $readinessScore = count($rows) > 0
        ? max(0, round(100 - ((count($pendingKadiv) * 15 + (count($pendingHrd) + count($pendingKepalaHrd)) * 10 + count($anomalies) * 15) / max(1, count($rows))) * 2))
        : 100;

    $summaryLines = [];
    $summaryLines[] = "Ringkasan Periode {$period}: Terdapat " . count($rows) . " pengajuan tercatat.";
    if (count($pendingKadiv) > 0) {
        $summaryLines[] = "• " . count($pendingKadiv) . " pengajuan masih menunggu persetujuan Kepala Divisi.";
    }
    if (count($pendingHrd) > 0) {
        $summaryLines[] = "• " . count($pendingHrd) . " pengajuan menunggu verifikasi HRD (belum sinkron ke rekap gaji).";
    }
    if (count($pendingKepalaHrd) > 0) {
        $summaryLines[] = "• " . count($pendingKepalaHrd) . " pengajuan menunggu persetujuan Kepala HRD.";
    }
    if (count($anomalies) > 0) {
        $summaryLines[] = "• Terdeteksi " . count($anomalies) . " anomali/catatan yang perlu dicek silang sebelum proses payroll.";
    }
    if ($totalIssues === 0) {
        $summaryLines[] = "• Semua data izin dan lembur telah tersinkronisasi dan siap.";
    }

    $mapReq = fn($r) => [
        'id' => (int)$r['id'],
        'request_code' => $r['request_code'],
        'employee_name' => $r['employee_name'],
        'division_name' => $r['division_name'],
        'category' => $r['category'],
        'sub_type' => $r['sub_type'],
        'start_date' => $r['start_date'],
        'end_date' => $r['end_date'],
        'duration_days' => (int)$r['duration_days'],
        'duration_hours' => (float)$r['duration_hours'],
        'status' => $r['status']
    ];

    return [
        'ai_name' => getAiNameByRole($user['role']),
        'period' => $period,
        'total_requests' => count($rows),
        'approved_izin_days' => $approvedIzin,
        'approved_lembur_hours' => round($approvedLemburHours, 2),
        'readiness_score' => min(100, $readinessScore),
        'pending_kadiv' => array_map($mapReq, $pendingKadiv),
        'pending_hrd' => array_map($mapReq, $pendingHrd),
        'pending_kepala_hrd' => array_map($mapReq, $pendingKepalaHrd),
        'izin_items' => array_map($mapReq, $izinList),
        'lembur_items' => array_map($mapReq, $lemburList),
        'anomalies' => $anomalies,
        'summary_text' => implode("\n", $summaryLines)
    ];
}

function answerWithSmartAnalyzer(PDO $pdo, string $prompt, array $analysis, array $user): string {
    $aiName = $analysis['ai_name'];
    $pLower = mb_strtolower($prompt);
    $period = $analysis['period'];

    if (str_contains($pLower, 'pengingat') || str_contains($pLower, 'chat') || str_contains($pLower, 'reminder')) {
        if (empty($analysis['pending_kadiv'])) {
            return "[{$aiName}] Tidak ada pengajuan yang tertahan di Kepala Divisi untuk periode {$period}. Semua persetujuan divisi sudah beres!";
        }
        $list = array_map(fn($p) => "- {$p['employee_name']} ({$p['division_name']}): {$p['sub_type']} tgl {$p['start_date']} [{$p['request_code']}]", $analysis['pending_kadiv']);
        return "[{$aiName}] Draft Pesan Pengingat untuk Kepala Divisi:\n\n\"Halo Bapak/Ibu Kepala Divisi, menjelang cut-off payroll periode {$period}, mohon bantuannya untuk meninjau & menyetujui pengajuan berikut di CrewSync:\n" . implode("\n", $list) . "\nTerima kasih!\"";
    }

    if (str_contains($pLower, 'anomali') || str_contains($pLower, 'selisih') || str_contains($pLower, 'masalah') || str_contains($pLower, 'bentrok')) {
        if (empty($analysis['anomalies'])) {
            return "[{$aiName}] Tidak ditemukan anomali atau potensi selisih pada periode {$period}.";
        }
        $items = array_map(fn($a) => "• [{$a['title']}] {$a['detail']}", $analysis['anomalies']);
        return "[{$aiName}] Ditemukan " . count($analysis['anomalies']) . " anomali yang perlu dicek silang:\n\n" . implode("\n", $items);
    }

    if (str_contains($pLower, 'kuota') || str_contains($pLower, 'sisa cuti')) {
        return "[{$aiName}] Halo {$user['name']}, sisa kuota cuti tahunan Anda saat ini adalah {$user['leave_quota']} hari.";
    }

    if (str_contains($pLower, 'karyawan') || str_contains($pLower, 'pegawai') || str_contains($pLower, 'staf')) {
        if (isHRDRole($user['role'])) {
            $cnt = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
            return "[{$aiName}] Saat ini terdapat {$cnt} akun karyawan terdaftar di CrewSync. Anda dapat menambah atau menghapus data karyawan melalui tab 'Kelola Karyawan'.";
        }
    }

    if (str_contains($pLower, 'gaji') || str_contains($pLower, 'payroll') || str_contains($pLower, 'tunjangan')) {
        return "[{$aiName}] Status Kesiapan Payroll periode {$period}: {$analysis['readiness_score']}%.\n"
             . "• Total lembur disetujui: {$analysis['approved_lembur_hours']} jam\n"
             . "• Total izin/cuti disetujui: {$analysis['approved_izin_days']} hari\n"
             . "• Pengajuan belum selesai: " . (count($analysis['pending_kadiv']) + count($analysis['pending_hrd']) + count($analysis['pending_kepala_hrd'])) . " item.";
    }

    if (str_contains($pLower, 'pending') || str_contains($pLower, 'menunggu') || str_contains($pLower, 'belum') || str_contains($pLower, 'status')) {
        $lines = [];
        foreach ($analysis['pending_kadiv'] as $p) {
            $lines[] = "• [Menunggu Kadiv] {$p['employee_name']} - {$p['sub_type']} ({$p['start_date']}) [{$p['request_code']}]";
        }
        foreach ($analysis['pending_hrd'] as $p) {
            $lines[] = "• [Menunggu HRD] {$p['employee_name']} - {$p['sub_type']} ({$p['start_date']}) [{$p['request_code']}]";
        }
        foreach ($analysis['pending_kepala_hrd'] as $p) {
            $lines[] = "• [Menunggu Kepala HRD] {$p['employee_name']} - {$p['sub_type']} ({$p['start_date']}) [{$p['request_code']}]";
        }
        if (empty($lines)) {
            return "[{$aiName}] Tidak ada pengajuan yang tertunda pada periode {$period}.";
        }
        return "[{$aiName}] Daftar pengajuan yang masih menunggu persetujuan pada periode {$period}:\n\n" . implode("\n", $lines);
    }

    if (str_contains($pLower, 'lembur')) {
        if (empty($analysis['lembur_items'])) {
            return "[{$aiName}] Belum ada catatan lembur pada periode {$period}.";
        }
        $lines = array_map(fn($l) => "• {$l['employee_name']} ({$l['request_code']}): {$l['sub_type']} {$l['duration_hours']} jam tgl {$l['start_date']} — status: {$l['status']}", $analysis['lembur_items']);
        return "[{$aiName}] Total lembur disetujui periode {$period}: {$analysis['approved_lembur_hours']} jam.\n\nRincian catatan lembur:\n" . implode("\n", $lines);
    }

    if (str_contains($pLower, 'izin') || str_contains($pLower, 'cuti') || str_contains($pLower, 'sakit')) {
        if (empty($analysis['izin_items'])) {
            return "[{$aiName}] Belum ada pengajuan izin/cuti pada periode {$period}.";
        }
        $lines = array_map(fn($i) => "• {$i['employee_name']} ({$i['request_code']}): {$i['sub_type']} {$i['duration_days']} hari tgl {$i['start_date']} — status: {$i['status']}", $analysis['izin_items']);
        return "[{$aiName}] Total izin/cuti disetujui periode {$period}: {$analysis['approved_izin_days']} hari.\n\nRincian pengajuan:\n" . implode("\n", $lines);
    }

    $reply = "[{$aiName}] " . $analysis['summary_text'];
    if (!empty($analysis['anomalies'])) {
        $reply .= "\n\nPrioritas Crosscheck:\n" . implode("\n", array_map(fn($a) => "- " . $a['detail'], $analysis['anomalies']));
    }
    $reply .= "\n\nTips: Anda bisa menanyakan tentang 'izin', 'lembur', 'pending', 'anomali', 'sisa cuti', atau 'gaji'.";
    return $reply;
}

if ($method === 'GET') {
    $period = $_GET['period'] ?? date('Y-m');
    $analysis = analyzePeriodData($pdo, $period, $user);
    jsonResponse(['success' => true, 'analysis' => $analysis]);
}

if ($method === 'POST') {
    $input = getJsonInput();
    $period = $input['period'] ?? date('Y-m');
    $prompt = trim($input['prompt'] ?? 'Buat ringkasan kesiapan gaji dan daftar tindakan prioritas.');
    $analysis = analyzePeriodData($pdo, $period, $user);

    $aiReply = answerWithSmartAnalyzer($pdo, $prompt, $analysis, $user);

    jsonResponse([
        'success' => true,
        'ai_name' => $analysis['ai_name'],
        'reply' => $aiReply,
        'analysis' => $analysis
    ]);
}
