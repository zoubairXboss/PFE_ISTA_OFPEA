<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

$count = 0;

if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT SUM(quantity) as count FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $result = $stmt->fetch();
    $count = $result['count'] ?? 0;
} elseif (isset($_SESSION['cart_session'])) {
    $stmt = $pdo->prepare("SELECT SUM(quantity) as count FROM cart WHERE session_id = ?");
    $stmt->execute([$_SESSION['cart_session']]);
    $result = $stmt->fetch();
    $count = $result['count'] ?? 0;
}

echo json_encode(['count' => $count]);
?>