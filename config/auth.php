<?php
/**
 * CrewSync Authentication & Session Helpers
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

function isHRDRole(string $role): bool {
    return in_array($role, ['anggota_hrd', 'kepala_hrd'], true);
}

function currentUser(): ?array {
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT u.id, u.employee_code, u.name, u.email, u.role, u.division_id, u.position, u.base_salary, u.leave_quota,
               d.name AS division_name, d.code AS division_code
        FROM users u
        LEFT JOIN divisions d ON d.id = u.division_id
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function requireAuthAPI(): array {
    $user = currentUser();
    if (!$user) {
        jsonResponse(['success' => false, 'message' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    return $user;
}

function jsonResponse(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function getJsonInput(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}
