<?php
require_once __DIR__ . '/../config/auth.php';

$user = requireAuthAPI();
$pdo = getDB();

$method = $_SERVER['REQUEST_METHOD'];

function getGeminiKey(PDO $pdo): string {
    $stmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'gemini_api_key'");
    $stmt->execute();
    return trim((string)$stmt->fetchColumn());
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
    }

    $stmt = $pdo->prepare("
        SELECT r.*, u.name AS employee_name, u.employee_code, d.name AS division_name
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
    $anomalies = [];
    $approvedIzin = 0;
    $approvedLemburHours = 0.0;

    // Group by user+date for overlap detection
    $userDates = [];
    foreach ($rows as $r) {
        if ($r['status'] === 'rejected') continue;

        if ($r['status'] === 'pending_kadiv') {
            $pendingKadiv[] = $r;
        } elseif ($r['status'] === 'pending_hrd') {
            $pendingHrd[] = $r;
        } elseif ($r['status'] === 'approved') {
            if ($r['category'] === 'izin') $approvedIzin += (int)$r['duration_days'];
            if ($r['category'] === 'lembur') $approvedLemburHours += (float)$r['duration_hours'];
        }

        // Check missing attachment on sick leave > 1 day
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

        // Check single session overtime > 6 hours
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

        // Track dates for overlap detection
        $curr = strtotime($r['start_date']);
        $end = strtotime($r['end_date']);
        while ($curr <= $end) {
            $dStr = date('Y-m-d', $curr);
            $userDates[$r['user_id']][$dStr][] = $r;
            $curr = strtotime('+1 day', $curr);
        }
    }

    // Detect same-day Izin + Lembur overlap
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

    $totalIssues = count($pendingKadiv) + count($pendingHrd) + count($anomalies);
    $readinessScore = count($rows) > 0
        ? max(0, round(100 - ((count($pendingKadiv) * 15 + count($pendingHrd) * 10 + count($anomalies) * 15) / max(1, count($rows))) * 2))
        : 100;

    $summaryLines = [];
    $summaryLines[] = "Ringkasan Periode {$period}: Terdapat " . count($rows) . " pengajuan tercatat.";
    if (count($pendingKadiv) > 0) {
        $summaryLines[] = "• " . count($pendingKadiv) . " pengajuan masih menunggu persetujuan Kepala Divisi.";
    }
    if (count($pendingHrd) > 0) {
        $summaryLines[] = "• " . count($pendingHrd) . " pengajuan sudah disetujui Kepala Divisi namun belum diverifikasi HRD (belum sinkron ke rekap gaji).";
    }
    if (count($anomalies) > 0) {
        $summaryLines[] = "• Terdeteksi " . count($anomalies) . " anomali/catatan yang perlu dicek silang sebelum proses payroll.";
    }
    if ($totalIssues === 0) {
        $summaryLines[] = "• Semua data izin dan lembur telah tersinkronisasi dan siap untuk proses penggajian.";
    }

    return [
        'period' => $period,
        'total_requests' => count($rows),
        'approved_izin_days' => $approvedIzin,
        'approved_lembur_hours' => round($approvedLemburHours, 2),
        'readiness_score' => min(100, $readinessScore),
        'pending_kadiv' => array_map(fn($r) => [
            'id' => (int)$r['id'],
            'request_code' => $r['request_code'],
            'employee_name' => $r['employee_name'],
            'division_name' => $r['division_name'],
            'category' => $r['category'],
            'sub_type' => $r['sub_type'],
            'start_date' => $r['start_date']
        ], $pendingKadiv),
        'pending_hrd' => array_map(fn($r) => [
            'id' => (int)$r['id'],
            'request_code' => $r['request_code'],
            'employee_name' => $r['employee_name'],
            'division_name' => $r['division_name'],
            'category' => $r['category'],
            'sub_type' => $r['sub_type'],
            'start_date' => $r['start_date']
        ], $pendingHrd),
        'anomalies' => $anomalies,
        'summary_text' => implode("\n", $summaryLines)
    ];
}

function callGemini(string $apiKey, string $prompt, array $analysis): ?string {
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }

    $contextJson = json_encode($analysis, JSON_UNESCAPED_UNICODE);
    $systemInstruction = "Anda adalah Asisten AI HRD CrewSync. Jawablah dalam Bahasa Indonesia yang ringkas, profesional, dan langsung pada inti tindakan. Gunakan data JSON berikut sebagai fakta:\n" . $contextJson;

    $payload = [
        'contents' => [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $systemInstruction . "\n\nPertanyaan/Permintaan User: " . $prompt]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature' => 0.3,
            'maxOutputTokens' => 600
        ]
    ];

    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 15
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || !$response) {
        return null;
    }
    $decoded = json_decode($response, true);
    return $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
}

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'analyze';
    $period = $_GET['period'] ?? date('Y-m');

    if ($action === 'status') {
        $hasKey = getGeminiKey($pdo) !== '';
        jsonResponse(['success' => true, 'gemini_configured' => $hasKey]);
    }

    $analysis = analyzePeriodData($pdo, $period, $user);
    $analysis['gemini_configured'] = getGeminiKey($pdo) !== '';
    jsonResponse(['success' => true, 'analysis' => $analysis]);
}

if ($method === 'POST') {
    $input = getJsonInput();
    $action = $input['action'] ?? 'ask';

    if ($action === 'save_key') {
        $key = trim($input['api_key'] ?? '');
        $stmt = $pdo->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('gemini_api_key', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([$key]);
        jsonResponse(['success' => true, 'gemini_configured' => $key !== '', 'message' => $key !== '' ? 'Gemini API Key berhasil disimpan!' : 'Gemini API Key dihapus (menggunakan Smart Analyzer bawaan).']);
    }

    $period = $input['period'] ?? date('Y-m');
    $prompt = trim($input['prompt'] ?? 'Buat ringkasan kesiapan gaji dan daftar tindakan prioritas.');
    $analysis = analyzePeriodData($pdo, $period, $user);
    $apiKey = getGeminiKey($pdo);

    $aiReply = null;
    $mode = 'smart_analyzer';

    if ($apiKey !== '') {
        $aiReply = callGemini($apiKey, $prompt, $analysis);
        if ($aiReply !== null) {
            $mode = 'gemini_live';
        }
    }

    if ($aiReply === null) {
        // Smart built-in natural response
        $pLower = mb_strtolower($prompt);
        if (str_contains($pLower, 'pengingat') || str_contains($pLower, 'chat') || str_contains($pLower, 'reminder')) {
            if (empty($analysis['pending_kadiv'])) {
                $aiReply = "Tidak ada pengajuan yang tertahan di Kepala Divisi untuk periode {$period}. Semua persetujuan divisi sudah beres!";
            } else {
                $list = array_map(fn($p) => "- {$p['employee_name']} ({$p['division_name']}): {$p['sub_type']} tgl {$p['start_date']} [{$p['request_code']}]", $analysis['pending_kadiv']);
                $aiReply = "Draft Pesan Pengingat untuk Kepala Divisi:\n\n\"Halo Bapak/Ibu Kepala Divisi, menjelang cut-off payroll periode {$period}, mohon bantuannya untuk meninjau & menyetujui pengajuan berikut di CrewSync:\n" . implode("\n", $list) . "\nTerima kasih!\"";
            }
        } elseif (str_contains($pLower, 'anomali') || str_contains($pLower, 'selisih') || str_contains($pLower, 'masalah')) {
            if (empty($analysis['anomalies'])) {
                $aiReply = "Tidak ditemukan anomali atau potensi selisih pada periode {$period}.";
            } else {
                $items = array_map(fn($a) => "• [{$a['title']}] {$a['detail']}", $analysis['anomalies']);
                $aiReply = "Ditemukan " . count($analysis['anomalies']) . " anomali yang perlu dicek silang:\n\n" . implode("\n", $items);
            }
        } else {
            $aiReply = $analysis['summary_text'];
            if (!empty($analysis['anomalies'])) {
                $aiReply .= "\n\nPrioritas Crosscheck:\n" . implode("\n", array_map(fn($a) => "- " . $a['detail'], $analysis['anomalies']));
            }
        }
    }

    jsonResponse([
        'success' => true,
        'mode' => $mode,
        'reply' => $aiReply,
        'analysis' => $analysis
    ]);
}
