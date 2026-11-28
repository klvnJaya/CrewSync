<?php
require_once __DIR__ . '/../config/auth.php';

$user = requireAuthAPI();
$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $requestId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if ($requestId > 0) {
        $stmt = $pdo->prepare("
            SELECT r.*, u.name AS employee_name, u.employee_code, u.position, d.name AS division_name, d.id AS division_id,
                   k.name AS kadiv_name, h.name AS hrd_name
            FROM requests r
            JOIN users u ON u.id = r.user_id
            LEFT JOIN divisions d ON d.id = u.division_id
            LEFT JOIN users k ON k.id = r.kadiv_id
            LEFT JOIN users h ON h.id = r.hrd_id
            WHERE r.id = ?
        ");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();
        if (!$req) {
            jsonResponse(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
        }

        // Authorization check
        if ($user['role'] === 'karyawan' && (int)$req['user_id'] !== (int)$user['id']) {
            jsonResponse(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }
        if ($user['role'] === 'kepala_divisi' && (int)$req['division_id'] !== (int)$user['division_id'] && (int)$req['user_id'] !== (int)$user['id']) {
            jsonResponse(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $logStmt = $pdo->prepare("SELECT * FROM request_logs WHERE request_id = ? ORDER BY created_at ASC, id ASC");
        $logStmt->execute([$requestId]);
        $req['logs'] = $logStmt->fetchAll();

        jsonResponse(['success' => true, 'request' => $req]);
    }

    // List requests
    $period = $_GET['period'] ?? date('Y-m');
    $category = $_GET['category'] ?? 'all';
    $status = $_GET['status'] ?? 'all';

    $where = ["r.payroll_period = ?"];
    $params = [$period];

    if ($user['role'] === 'karyawan') {
        $where[] = "r.user_id = ?";
        $params[] = $user['id'];
    } elseif ($user['role'] === 'kepala_divisi') {
        $where[] = "(u.division_id = ? OR r.user_id = ?)";
        $params[] = $user['division_id'];
        $params[] = $user['id'];
    }

    if ($category !== 'all' && in_array($category, ['izin', 'lembur'], true)) {
        $where[] = "r.category = ?";
        $params[] = $category;
    }

    if ($status !== 'all' && in_array($status, ['pending_kadiv', 'pending_hrd', 'approved', 'rejected'], true)) {
        $where[] = "r.status = ?";
        $params[] = $status;
    }

    $sql = "
        SELECT r.*, u.name AS employee_name, u.employee_code, u.position, d.name AS division_name,
               k.name AS kadiv_name, h.name AS hrd_name
        FROM requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN divisions d ON d.id = u.division_id
        LEFT JOIN users k ON k.id = r.kadiv_id
        LEFT JOIN users h ON h.id = r.hrd_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY r.created_at DESC, r.id DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    jsonResponse(['success' => true, 'requests' => $rows]);
}

if ($method === 'POST') {
    $data = $_POST;
    if (empty($data)) {
        $data = getJsonInput();
    }

    $category = $data['category'] ?? '';
    $subType = trim($data['sub_type'] ?? '');
    $startDate = $data['start_date'] ?? '';
    $endDate = $data['end_date'] ?? $startDate;
    $startTime = !empty($data['start_time']) ? $data['start_time'] : null;
    $endTime = !empty($data['end_time']) ? $data['end_time'] : null;
    $reason = trim($data['reason'] ?? '');

    if (!in_array($category, ['izin', 'lembur'], true) || $subType === '' || $startDate === '' || $reason === '') {
        jsonResponse(['success' => false, 'message' => 'Mohon lengkapi semua kolom wajib.'], 400);
    }

    if (strtotime($endDate) < strtotime($startDate)) {
        jsonResponse(['success' => false, 'message' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.'], 400);
    }

    $durationDays = (int)floor((strtotime($endDate) - strtotime($startDate)) / 86400) + 1;
    $durationHours = 0.0;

    if ($category === 'lembur') {
        if (!$startTime || !$endTime) {
            jsonResponse(['success' => false, 'message' => 'Jam mulai dan jam selesai wajib diisi untuk lembur.'], 400);
        }
        $t1 = strtotime($startDate . ' ' . $startTime);
        $t2 = strtotime($startDate . ' ' . $endTime);
        if ($t2 <= $t1) {
            // Support crossing midnight
            $t2 = strtotime($startDate . ' ' . $endTime . ' +1 day');
        }
        $durationHours = round(($t2 - $t1) / 3600, 2);
        if ($durationHours <= 0 || $durationHours > 16) {
            jsonResponse(['success' => false, 'message' => 'Durasi lembur tidak valid (maksimal 16 jam per sesi).'], 400);
        }
        $endDate = $startDate;
        $durationDays = 1;
    }

    // Handle optional file upload
    $attachmentPath = null;
    if (!empty($_FILES['attachment']['name']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'pdf', 'webp'];
        if (!in_array($ext, $allowed, true)) {
            jsonResponse(['success' => false, 'message' => 'Format lampiran harus JPG, PNG, WEBP, atau PDF.'], 400);
        }
        if ($_FILES['attachment']['size'] > 5 * 1024 * 1024) {
            jsonResponse(['success' => false, 'message' => 'Ukuran file maksimal 5MB.'], 400);
        }
        $filename = 'att_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadDir . '/' . $filename)) {
            $attachmentPath = 'uploads/' . $filename;
        }
    }

    $prefix = $category === 'izin' ? 'IZN' : 'LMB';
    $ym = date('ym', strtotime($startDate));
    $countStmt = $pdo->query("SELECT COUNT(*) FROM requests");
    $seq = (int)$countStmt->fetchColumn() + 1;
    $requestCode = sprintf('%s-%s-%03d', $prefix, $ym, $seq);
    $payrollPeriod = date('Y-m', strtotime($startDate));

    $stmt = $pdo->prepare("
        INSERT INTO requests
        (request_code, user_id, category, sub_type, start_date, end_date, start_time, end_time, duration_hours, duration_days, reason, attachment_path, status, payroll_period)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_kadiv', ?)
    ");
    $stmt->execute([
        $requestCode,
        $user['id'],
        $category,
        $subType,
        $startDate,
        $endDate,
        $startTime,
        $endTime,
        $durationHours,
        $durationDays,
        $reason,
        $attachmentPath,
        $payrollPeriod
    ]);

    $newId = (int)$pdo->lastInsertId();
    $logStmt = $pdo->prepare("INSERT INTO request_logs (request_id, actor_id, actor_name, action, note) VALUES (?, ?, ?, ?, ?)");
    $logStmt->execute([
        $newId,
        $user['id'],
        $user['name'],
        'Diajukan',
        ($category === 'izin' ? "Pengajuan $subType ($durationDays hari)" : "Pencatatan $subType ($durationHours jam)") . ' menunggu persetujuan Kepala Divisi.'
    ]);

    jsonResponse(['success' => true, 'message' => 'Pengajuan berhasil dikirim!', 'id' => $newId, 'request_code' => $requestCode], 201);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
    $stmt->execute([$id]);
    $req = $stmt->fetch();

    if (!$req) {
        jsonResponse(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
    }
    if ((int)$req['user_id'] !== (int)$user['id'] && $user['role'] !== 'hrd') {
        jsonResponse(['success' => false, 'message' => 'Akses ditolak.'], 403);
    }
    if ($req['status'] !== 'pending_kadiv' && $user['role'] !== 'hrd') {
        jsonResponse(['success' => false, 'message' => 'Pengajuan yang sudah diproses tidak dapat dibatalkan.'], 400);
    }

    $del = $pdo->prepare("DELETE FROM requests WHERE id = ?");
    $del->execute([$id]);
    jsonResponse(['success' => true, 'message' => 'Pengajuan berhasil dibatalkan.']);
}

jsonResponse(['success' => false, 'message' => 'Method tidak didukung.'], 405);
