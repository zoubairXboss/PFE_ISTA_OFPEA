<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$cart_item_id = $_POST['cart_item_id'] ?? null;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : null;

if (!$cart_item_id || !$quantity || $quantity < 1) {
    echo json_encode(['success' => false, 'message' => 'Données invalides']);
    exit;
}

try {
    // Vérifier le stock disponible
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("
            SELECT p.stock 
            FROM cart c
            JOIN products p ON c.product_id = p.id
            WHERE c.id = ? AND c.user_id = ?
        ");
        $stmt->execute([$cart_item_id, $_SESSION['user_id']]);
    } else {
        $stmt = $pdo->prepare("
            SELECT p.stock 
            FROM cart c
            JOIN products p ON c.product_id = p.id
            WHERE c.id = ? AND c.session_id = ?
        ");
        $stmt->execute([$cart_item_id, $_SESSION['cart_session'] ?? '']);
    }
    
    $product = $stmt->fetch();
    
    if (!$product) {
        echo json_encode(['success' => false, 'message' => 'Article non trouvé']);
        exit;
    }
    
    if ($quantity > $product['stock']) {
        echo json_encode([
            'success' => false, 
            'message' => 'Stock insuffisant. Maximum: ' . $product['stock']
        ]);
        exit;
    }
    
    // Mettre à jour la quantité
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([$quantity, $cart_item_id, $_SESSION['user_id']]);
    } else {
        $stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND session_id = ?");
        $stmt->execute([$quantity, $cart_item_id, $_SESSION['cart_session'] ?? '']);
    }
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Quantité mise à jour']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la mise à jour']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur de base de données']);
}
?>