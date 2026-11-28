<?php
require_once __DIR__ . '/../config/auth.php';

$pdo = getDB();
$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'me') {
        $user = currentUser();
        if (!$user) {
            jsonResponse(['success' => false, 'user' => null], 200);
        }
        jsonResponse(['success' => true, 'user' => $user]);
    }

    if ($action === 'demo_accounts') {
        $stmt = $pdo->query("
            SELECT u.id, u.employee_code, u.name, u.email, u.role, u.position, d.name AS division_name
            FROM users u
            LEFT JOIN divisions d ON d.id = u.division_id
            ORDER BY FIELD(u.role, 'karyawan', 'kepala_divisi', 'hrd'), u.id
        ");
        jsonResponse(['success' => true, 'accounts' => $stmt->fetchAll()]);
    }

    jsonResponse(['success' => false, 'message' => 'Action tidak valid'], 400);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = getJsonInput();
    $action = $input['action'] ?? $action;

    if ($action === 'login') {
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        if ($email === '' || $password === '') {
            jsonResponse(['success' => false, 'message' => 'Email dan password wajib diisi.'], 400);
        }

        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            jsonResponse(['success' => false, 'message' => 'Email atau password salah.'], 401);
        }

        $_SESSION['user_id'] = (int)$user['id'];
        jsonResponse(['success' => true, 'user' => currentUser()]);
    }

    if ($action === 'quick_switch') {
        $userId = (int)($input['user_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        if (!$stmt->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Akun demo tidak ditemukan.'], 404);
        }
        $_SESSION['user_id'] = $userId;
        jsonResponse(['success' => true, 'user' => currentUser()]);
    }

    if ($action === 'logout') {
        session_destroy();
        jsonResponse(['success' => true]);
    }

    jsonResponse(['success' => false, 'message' => 'Action tidak valid'], 400);
}
