<?php
/**
 * CrewSync - Kelola Karyawan (khusus Anggota HRD & Kepala HRD)
 * Semua error dikembalikan sebagai JSON agar tampil jelas di layar.
 */
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../config/auth.php';

try {
    $user = requireAuthAPI();
    $pdo = getDB();

    if (!isHRDRole($user['role'])) {
        jsonResponse(['success' => false, 'message' => 'Hanya Anggota HRD dan Kepala HRD yang dapat mengelola data karyawan.'], 403);
    }

    // Pastikan kolom password_plain ada (self-healing untuk database lama)
    $hasPw = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'password_plain'")->fetch();
    if (!$hasPw) {
        $pdo->exec("ALTER TABLE `users` ADD `password_plain` VARCHAR(255) NULL AFTER `password_hash`");
    }

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $employees = $pdo->query("
            SELECT u.id, u.employee_code, u.name, u.email, u.password_plain, u.role, u.division_id,
                   u.position, u.base_salary, u.leave_quota, u.created_at,
                   d.name AS division_name
            FROM users u
            LEFT JOIN divisions d ON d.id = u.division_id
            ORDER BY CASE u.role
                        WHEN 'kepala_hrd' THEN 1
                        WHEN 'anggota_hrd' THEN 2
                        WHEN 'kepala_divisi' THEN 3
                        ELSE 4 END,
                     u.employee_code ASC
        ")->fetchAll();

        $divisions = $pdo->query("SELECT id, name, code FROM divisions ORDER BY id ASC")->fetchAll();
        $hasKepala = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'kepala_hrd'")->fetchColumn() >= 1;

        jsonResponse([
            'success' => true,
            'employees' => $employees,
            'divisions' => $divisions,
            'has_kepala_hrd' => $hasKepala,
        ]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $name = trim($input['name'] ?? '');
        $email = strtolower(trim($input['email'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $role = $input['role'] ?? 'karyawan';
        $divisionId = !empty($input['division_id']) ? (int)$input['division_id'] : null;
        $position = trim($input['position'] ?? '');
        $baseSalary = (float)($input['base_salary'] ?? 0);
        $leaveQuota = (int)($input['leave_quota'] ?? 12);

        if ($name === '' || $email === '' || $password === '' || $position === '') {
            jsonResponse(['success' => false, 'message' => 'Nama, email, password, dan jabatan wajib diisi.'], 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['success' => false, 'message' => 'Format email tidak valid.'], 400);
        }
        if (strlen($password) < 6) {
            jsonResponse(['success' => false, 'message' => 'Password minimal 6 karakter.'], 400);
        }
        if ($baseSalary < 0 || $leaveQuota < 0) {
            jsonResponse(['success' => false, 'message' => 'Gaji dan kuota cuti tidak boleh negatif.'], 400);
        }
        if (!in_array($role, ['karyawan', 'kepala_divisi', 'anggota_hrd', 'kepala_hrd'], true)) {
            jsonResponse(['success' => false, 'message' => 'Role tidak valid.'], 400);
        }
        if ($divisionId !== null) {
            $chkDiv = $pdo->prepare("SELECT id FROM divisions WHERE id = ?");
            $chkDiv->execute([$divisionId]);
            if (!$chkDiv->fetch()) {
                jsonResponse(['success' => false, 'message' => 'Divisi tidak valid.'], 400);
            }
        }
        if ($role === 'kepala_hrd') {
            $chk = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'kepala_hrd'")->fetchColumn();
            if ($chk >= 1) {
                jsonResponse(['success' => false, 'message' => 'Kepala HRD hanya boleh ada 1 orang.'], 400);
            }
        }

        $dup = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $dup->execute([$email]);
        if ($dup->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Email sudah terdaftar.'], 400);
        }

        // Kode karyawan unik berikutnya (EMP-001, EMP-002, ...)
        $maxNum = 0;
        foreach ($pdo->query("SELECT employee_code FROM users")->fetchAll() as $row) {
            if (preg_match('/(\d+)$/', $row['employee_code'], $m)) {
                $maxNum = max($maxNum, (int)$m[1]);
            }
        }
        $empCode = sprintf('EMP-%03d', $maxNum + 1);

        $stmt = $pdo->prepare("
            INSERT INTO users (employee_code, name, email, password_hash, password_plain, role, division_id, position, base_salary, leave_quota)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $empCode, $name, $email, password_hash($password, PASSWORD_DEFAULT), $password,
            $role, $divisionId, $position, $baseSalary, $leaveQuota
        ]);

        jsonResponse(['success' => true, 'message' => "Karyawan $name ($empCode) berhasil ditambahkan!"], 201);
    }

    if ($method === 'DELETE') {
        $targetId = (int)($_GET['id'] ?? 0);
        if ($targetId <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID karyawan tidak valid.'], 400);
        }
        if ($targetId === (int)$user['id']) {
            jsonResponse(['success' => false, 'message' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id, name, role FROM users WHERE id = ?");
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonResponse(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
        }
        if ($target['role'] === 'kepala_hrd') {
            jsonResponse(['success' => false, 'message' => 'Akun Kepala HRD tidak dapat dihapus.'], 400);
        }

        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
        jsonResponse(['success' => true, 'message' => "Karyawan {$target['name']} berhasil dihapus."]);
    }

    jsonResponse(['success' => false, 'message' => 'Method tidak didukung.'], 405);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
