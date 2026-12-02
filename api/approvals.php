<?php
require_once __DIR__ . '/../config/auth.php';

$user = requireAuthAPI();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method tidak didukung.'], 405);
}

$input = getJsonInput();
$action = $input['action'] ?? '';
$note = trim($input['note'] ?? '');

if ($action === 'bulk_verify_hrd') {
    if (!isHRDRole($user['role'])) {
        jsonResponse(['success' => false, 'message' => 'Hanya HRD/Payroll yang dapat melakukan verifikasi massal.'], 403);
    }
    $ids = $input['ids'] ?? [];
    if (!is_array($ids) || empty($ids)) {
        jsonResponse(['success' => false, 'message' => 'Pilih minimal satu pengajuan.'], 400);
    }

    $verifiedCount = 0;
    $pdo->beginTransaction();
    try {
        foreach ($ids as $rid) {
            $rid = (int)$rid;
            $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'pending_hrd'");
            $stmt->execute([$rid]);
            $req = $stmt->fetch();
            if (!$req) continue;

            $upd = $pdo->prepare("
                UPDATE requests
                SET status = 'approved', hrd_id = ?, hrd_note = ?, hrd_action_at = NOW(), is_payroll_synced = 1
                WHERE id = ?
            ");
            $upd->execute([$user['id'], $note ?: 'Verifikasi massal HRD/Payroll.', $rid]);

            if ($req['category'] === 'izin' && $req['sub_type'] === 'Cuti Tahunan') {
                $pdo->prepare("UPDATE users SET leave_quota = GREATEST(0, leave_quota - ?) WHERE id = ?")
                    ->execute([(int)$req['duration_days'], $req['user_id']]);
            }

            $pdo->prepare("INSERT INTO request_logs (request_id, actor_id, actor_name, action, note) VALUES (?, ?, ?, ?, ?)")
                ->execute([$rid, $user['id'], $user['name'], 'Diverifikasi HRD & Siap Gaji', $note ?: 'Verifikasi massal HRD/Payroll.']);
            $verifiedCount++;
        }
        $pdo->commit();
        jsonResponse(['success' => true, 'message' => "$verifiedCount pengajuan berhasil diverifikasi & disinkronkan ke rekap gaji."]);
    } catch (Exception $e) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'Gagal memproses verifikasi massal: ' . $e->getMessage()], 500);
    }
}

$requestId = (int)($input['request_id'] ?? 0);
if ($requestId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    jsonResponse(['success' => false, 'message' => 'Parameter tidak valid.'], 400);
}

$stmt = $pdo->prepare("
    SELECT r.*, u.division_id, u.name AS employee_name, u.role AS requester_role
    FROM requests r
    JOIN users u ON u.id = r.user_id
    WHERE r.id = ?
");
$stmt->execute([$requestId]);
$req = $stmt->fetch();

if (!$req) {
    jsonResponse(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
}

if ($user['role'] === 'karyawan') {
    jsonResponse(['success' => false, 'message' => 'Karyawan tidak memiliki wewenang persetujuan.'], 403);
}

if ($user['role'] === 'kepala_divisi') {
    if ((int)$req['division_id'] !== (int)$user['division_id'] || (int)$req['user_id'] === (int)$user['id']) {
        jsonResponse(['success' => false, 'message' => 'Anda hanya dapat memproses pengajuan dari anggota divisi Anda.'], 403);
    }
    if ($req['status'] !== 'pending_kadiv') {
        jsonResponse(['success' => false, 'message' => 'Pengajuan ini sudah melewati tahap Kepala Divisi.'], 400);
    }

    if ($action === 'approve') {
        $pdo->prepare("
            UPDATE requests
            SET status = 'pending_hrd', kadiv_id = ?, kadiv_note = ?, kadiv_action_at = NOW()
            WHERE id = ?
        ")->execute([$user['id'], $note ?: 'Disetujui oleh Kepala Divisi.', $requestId]);

        $pdo->prepare("INSERT INTO request_logs (request_id, actor_id, actor_name, action, note) VALUES (?, ?, ?, ?, ?)")
            ->execute([$requestId, $user['id'], $user['name'], 'Disetujui Kepala Divisi', $note ?: 'Diteruskan ke HRD/Payroll untuk verifikasi akhir.']);

        jsonResponse(['success' => true, 'message' => 'Pengajuan disetujui dan diteruskan ke HRD/Payroll.']);
    } else {
        $pdo->prepare("
            UPDATE requests
            SET status = 'rejected', kadiv_id = ?, kadiv_note = ?, kadiv_action_at = NOW(), is_payroll_synced = 0
            WHERE id = ?
        ")->execute([$user['id'], $note ?: 'Ditolak oleh Kepala Divisi.', $requestId]);

        $pdo->prepare("INSERT INTO request_logs (request_id, actor_id, actor_name, action, note) VALUES (?, ?, ?, ?, ?)")
            ->execute([$requestId, $user['id'], $user['name'], 'Ditolak Kepala Divisi', $note ?: 'Pengajuan ditolak.']);

        jsonResponse(['success' => true, 'message' => 'Pengajuan ditolak.']);
    }
}

if (isHRDRole($user['role'])) {
    if ($req['status'] === 'approved' || $req['status'] === 'rejected') {
        jsonResponse(['success' => false, 'message' => 'Pengajuan ini sudah selesai diproses.'], 400);
    }

    // Revision 3: HRD tidak bisa confirm pengajuan karyawan sebelum Kepala Divisi confirm
    if ($req['status'] === 'pending_kadiv') {
        jsonResponse(['success' => false, 'message' => 'Kepala Divisi belum menyetujui pengajuan ini. HRD belum dapat melakukan konfirmasi.'], 400);
    }

    // Revision 2 & 7: pending_kepala_hrd hanya bisa dikonfirmasi oleh kepala_hrd
    if ($req['status'] === 'pending_kepala_hrd') {
        if ($user['role'] !== 'kepala_hrd') {
            jsonResponse(['success' => false, 'message' => 'Pengajuan ini hanya dapat disetujui oleh Kepala HRD.'], 403);
        }
        if ($req['requester_role'] === 'kepala_hrd' && (int)$req['user_id'] !== (int)$user['id']) {
            jsonResponse(['success' => false, 'message' => 'Pengajuan Kepala HRD hanya dapat dikonfirmasi oleh dirinya sendiri.'], 403);
        }
    }

    if ($action === 'approve') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                UPDATE requests
                SET status = 'approved', hrd_id = ?, hrd_note = ?, hrd_action_at = NOW(), is_payroll_synced = 1
                WHERE id = ?
            ")->execute([$user['id'], $note ?: 'Terverifikasi HRD & masuk rekap gaji.', $requestId]);

            if ($req['category'] === 'izin' && $req['sub_type'] === 'Cuti Tahunan') {
                $pdo->prepare("UPDATE users SET leave_quota = GREATEST(0, leave_quota - ?) WHERE id = ?")
                    ->execute([(int)$req['duration_days'], $req['user_id']]);
            }

            $logTitle = ($req['status'] === 'pending_kepala_hrd')
                ? 'Disetujui Kepala HRD & Siap Gaji'
                : 'Diverifikasi HRD & Siap Gaji';

            $pdo->prepare("INSERT INTO request_logs (request_id, actor_id, actor_name, action, note) VALUES (?, ?, ?, ?, ?)")
                ->execute([$requestId, $user['id'], $user['name'], $logTitle, $note ?: 'Terverifikasi & masuk rekap gaji.']);

            $pdo->commit();
            jsonResponse(['success' => true, 'message' => 'Pengajuan disetujui & disinkronkan ke Rekap Siap Gaji.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage()], 500);
        }
    } else {
        $pdo->prepare("
            UPDATE requests
            SET status = 'rejected', hrd_id = ?, hrd_note = ?, hrd_action_at = NOW(), is_payroll_synced = 0
            WHERE id = ?
        ")->execute([$user['id'], $note ?: 'Ditolak oleh HRD/Payroll.', $requestId]);

        $pdo->prepare("INSERT INTO request_logs (request_id, actor_id, actor_name, action, note) VALUES (?, ?, ?, ?, ?)")
            ->execute([$requestId, $user['id'], $user['name'], 'Ditolak HRD/Payroll', $note ?: 'Ditolak saat verifikasi HRD/Payroll.']);

        jsonResponse(['success' => true, 'message' => 'Pengajuan ditolak oleh HRD.']);
    }
}
