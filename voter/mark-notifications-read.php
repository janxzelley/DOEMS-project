<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_voter();

header('Content-Type: application/json');

$voterId = (int)($_SESSION['voter_id'] ?? 0);
if ($voterId > 0) {
    $stmt = $pdo->prepare("UPDATE voters SET notif_read_at = NOW() WHERE id = :id");
    $stmt->execute(['id' => $voterId]);
}

echo json_encode(['ok' => true]);
