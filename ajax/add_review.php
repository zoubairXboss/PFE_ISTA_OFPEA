<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Vous devez être connecté pour laisser un avis']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$product_id = $_POST['product_id'] ?? null;
$rating = $_POST['rating'] ?? null;
$comment = trim($_POST['comment'] ?? '');

if (!$product_id || !$rating || $rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Données invalides']);
    exit;
}

if (empty($comment)) {
    echo json_encode(['success' => false, 'message' => 'Le commentaire ne peut pas être vide']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Vérifier si l'utilisateur a déjà commenté ce produit
    $stmt = $pdo->prepare("SELECT id FROM reviews WHERE product_id = ? AND user_id = ?");
    $stmt->execute([$product_id, $_SESSION['user_id']]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Mettre à jour l'avis existant (sans statut pending)
        $stmt = $pdo->prepare("
            UPDATE reviews 
            SET rating = ?, comment = ?, updated_at = NOW() 
            WHERE product_id = ? AND user_id = ?
        ");
        $stmt->execute([$rating, $comment, $product_id, $_SESSION['user_id']]);
        $message = 'Votre avis a été mis à jour';
    } else {
        // Ajouter un nouvel avis (sans statut pending)
        $stmt = $pdo->prepare("
            INSERT INTO reviews (product_id, user_id, rating, comment) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$product_id, $_SESSION['user_id'], $rating, $comment]);
        $message = 'Votre avis a été ajouté';
    }

    // Mettre à jour la moyenne des notes du produit
    $stmt = $pdo->prepare("
        SELECT AVG(rating) as avg_rating, COUNT(*) as total 
        FROM reviews 
        WHERE product_id = ?
    ");
    $stmt->execute([$product_id]);
    $stats = $stmt->fetch();

    $stmt = $pdo->prepare("
        UPDATE products 
        SET avg_rating = ?, total_reviews = ? 
        WHERE id = ?
    ");
    $stmt->execute([$stats['avg_rating'] ?? 0, $stats['total'] ?? 0, $product_id]);

    $pdo->commit();

    // Récupérer les informations de l'utilisateur pour le retour AJAX
    $stmt = $pdo->prepare("SELECT username, full_name FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    echo json_encode([
        'success' => true, 
        'message' => $message,
        'avg_rating' => number_format($stats['avg_rating'] ?? 0, 1),
        'total_reviews' => $stats['total'] ?? 0,
        'review' => [
            'id' => $existing['id'] ?? $pdo->lastInsertId(),
            'rating' => $rating,
            'comment' => $comment,
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'created_at' => date('Y-m-d H:i:s')
        ]
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'ajout de l\'avis']);
}
?>