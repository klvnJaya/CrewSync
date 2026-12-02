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

    if ($action === 'logout') {
        session_destroy();
        jsonResponse(['success' => true]);
    }

    jsonResponse(['success' => false, 'message' => 'Action tidak valid'], 400);
}
