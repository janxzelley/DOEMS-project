<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

header('Content-Type: application/json');

$adminId = (int)($_SESSION['admin_id'] ?? 0);
if ($adminId > 0) {
    $stmt = $pdo->prepare("UPDATE admins SET notif_read_at = NOW() WHERE id = :id");
    $stmt->execute(['id' => $adminId]);
}

echo json_encode(['ok' => true]);
