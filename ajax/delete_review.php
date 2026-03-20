<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Vous devez être connecté']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$review_id = $_POST['review_id'] ?? null;
$product_id = $_POST['product_id'] ?? null;

if (!$review_id || !$product_id) {
    echo json_encode(['success' => false, 'message' => 'Données invalides']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Vérifier que l'avis appartient bien à l'utilisateur
    $stmt = $pdo->prepare("SELECT id FROM reviews WHERE id = ? AND user_id = ?");
    $stmt->execute([$review_id, $_SESSION['user_id']]);
    
    if (!$stmt->fetch()) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Vous ne pouvez pas supprimer cet avis']);
        exit;
    }

    // Supprimer l'avis
    $stmt = $pdo->prepare("DELETE FROM reviews WHERE id = ? AND user_id = ?");
    $stmt->execute([$review_id, $_SESSION['user_id']]);

    // Mettre à jour les statistiques du produit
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

    echo json_encode(['success' => true, 'message' => 'Avis supprimé avec succès']);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur lors de la suppression']);
}
?>