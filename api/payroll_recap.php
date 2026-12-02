<?php
require_once __DIR__ . '/../config/auth.php';

$user = requireAuthAPI();
$pdo = getDB();

$period = $_GET['period'] ?? date('Y-m');
$export = $_GET['export'] ?? '';

// Get overtime rate
$rateStmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'overtime_rate_per_hour'");
$rateStmt->execute();
$baseOvertimeRate = (float)($rateStmt->fetchColumn() ?: 50000);

$whereUser = "1=1";
$params = [];
if ($user['role'] === 'karyawan') {
    $whereUser = "u.id = ?";
    $params[] = $user['id'];
} elseif ($user['role'] === 'kepala_divisi') {
    $whereUser = "u.division_id = ?";
    $params[] = $user['division_id'];
}

$sqlUsers = "
    SELECT u.id, u.employee_code, u.name, u.position, u.role, u.base_salary, u.leave_quota, d.name AS division_name
    FROM users u
    LEFT JOIN divisions d ON d.id = u.division_id
    WHERE $whereUser
    ORDER BY d.id ASC, u.employee_code ASC
";
$stmtUsers = $pdo->prepare($sqlUsers);
$stmtUsers->execute($params);
$employees = $stmtUsers->fetchAll();

$reqStmt = $pdo->prepare("SELECT * FROM requests WHERE payroll_period = ?");
$reqStmt->execute([$period]);
$allRequests = $reqStmt->fetchAll();

$byUser = [];
foreach ($allRequests as $r) {
    $byUser[$r['user_id']][] = $r;
}

$recap = [];
$totals = [
    'employees' => 0,
    'ready_count' => 0,
    'crosscheck_count' => 0,
    'total_overtime_hours' => 0,
    'total_overtime_pay' => 0,
    'total_net_salary' => 0,
];

foreach ($employees as $emp) {
    $reqs = $byUser[$emp['id']] ?? [];
    $approvedLeaveDays = 0;
    $unpaidLeaveDays = 0;
    $approvedOvertimeHours = 0.0;
    $overtimePay = 0.0;
    $pendingKadiv = 0;
    $pendingHrd = 0;

    foreach ($reqs as $r) {
        if ($r['status'] === 'pending_kadiv') {
            $pendingKadiv++;
        } elseif ($r['status'] === 'pending_hrd' || $r['status'] === 'pending_kepala_hrd') {
            $pendingHrd++;
        } elseif ($r['status'] === 'approved') {
            if ($r['category'] === 'izin') {
                $approvedLeaveDays += (int)$r['duration_days'];
                if (stripos($r['sub_type'], 'Tanpa Upah') !== false) {
                    $unpaidLeaveDays += (int)$r['duration_days'];
                }
            } elseif ($r['category'] === 'lembur') {
                $hrs = (float)$r['duration_hours'];
                $approvedOvertimeHours += $hrs;
                $multiplier = (stripos($r['sub_type'], 'Akhir Pekan') !== false) ? 1.5 : 1.0;
                $overtimePay += $hrs * $baseOvertimeRate * $multiplier;
            }
        }
    }

    $dailyRate = round((float)$emp['base_salary'] / 22, 2);
    $deduction = round($unpaidLeaveDays * $dailyRate, 2);
    $netSalary = round((float)$emp['base_salary'] + $overtimePay - $deduction, 2);
    $isReady = ($pendingKadiv === 0 && $pendingHrd === 0);

    $row = [
        'user_id' => (int)$emp['id'],
        'employee_code' => $emp['employee_code'],
        'name' => $emp['name'],
        'position' => $emp['position'],
        'division_name' => $emp['division_name'],
        'leave_quota' => (int)$emp['leave_quota'],
        'base_salary' => (float)$emp['base_salary'],
        'approved_leave_days' => $approvedLeaveDays,
        'unpaid_leave_days' => $unpaidLeaveDays,
        'approved_overtime_hours' => round($approvedOvertimeHours, 2),
        'overtime_pay' => round($overtimePay, 2),
        'deduction' => $deduction,
        'net_salary' => $netSalary,
        'pending_kadiv' => $pendingKadiv,
        'pending_hrd' => $pendingHrd,
        'sync_status' => $isReady ? 'Siap Gaji' : 'Perlu Crosscheck',
    ];

    $recap[] = $row;
    $totals['employees']++;
    if ($isReady) $totals['ready_count']++; else $totals['crosscheck_count']++;
    $totals['total_overtime_hours'] += $row['approved_overtime_hours'];
    $totals['total_overtime_pay'] += $row['overtime_pay'];
    $totals['total_net_salary'] += $row['net_salary'];
}

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="CrewSync_Rekap_Gaji_' . $period . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
    fputcsv($out, ['Kode Karyawan', 'Nama', 'Divisi', 'Jabatan', 'Periode', 'Gaji Pokok', 'Izin/Cuti Disetujui (Hari)', 'Jam Lembur Disetujui', 'Tunjangan Lembur', 'Potongan', 'Estimasi Gaji Bersih', 'Pending Kadiv', 'Pending HRD', 'Status Sinkronisasi']);
    foreach ($recap as $r) {
        fputcsv($out, [
            $r['employee_code'],
            $r['name'],
            $r['division_name'],
            $r['position'],
            $period,
            $r['base_salary'],
            $r['approved_leave_days'],
            $r['approved_overtime_hours'],
            $r['overtime_pay'],
            $r['deduction'],
            $r['net_salary'],
            $r['pending_kadiv'],
            $r['pending_hrd'],
            $r['sync_status']
        ]);
    }
    fclose($out);
    exit;
}

jsonResponse([
    'success' => true,
    'period' => $period,
    'overtime_rate' => $baseOvertimeRate,
    'totals' => $totals,
    'recap' => $recap
]);
