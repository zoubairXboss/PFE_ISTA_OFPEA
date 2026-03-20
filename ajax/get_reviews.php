<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

$product_id = $_GET['product_id'] ?? null;

if (!$product_id) {
    echo json_encode(['success' => false, 'message' => 'ID produit manquant']);
    exit;
}

// Récupérer tous les avis (sans filtre de statut)
$stmt = $pdo->prepare("
    SELECT r.*, u.username, u.full_name 
    FROM reviews r
    JOIN users u ON r.user_id = u.id
    WHERE r.product_id = ?
    ORDER BY r.created_at DESC
");
$stmt->execute([$product_id]);
$reviews = $stmt->fetchAll();

// Vérifier si l'utilisateur connecté a déjà laissé un avis
$user_review = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("
        SELECT * FROM reviews 
        WHERE product_id = ? AND user_id = ?
    ");
    $stmt->execute([$product_id, $_SESSION['user_id']]);
    $user_review = $stmt->fetch();
}

// Statistiques des notes
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        AVG(rating) as average,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as rating_5,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as rating_4,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as rating_3,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as rating_2,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as rating_1
    FROM reviews 
    WHERE product_id = ?
");
$stmt->execute([$product_id]);
$stats = $stmt->fetch();

echo json_encode([
    'success' => true,
    'reviews' => $reviews,
    'user_review' => $user_review,
    'stats' => $stats,
    'can_review' => isset($_SESSION['user_id']) && !$user_review
]);
?>