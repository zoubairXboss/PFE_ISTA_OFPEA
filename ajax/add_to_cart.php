<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$product_id = $_POST['product_id'] ?? null;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

if (!$product_id) {
    echo json_encode(['success' => false, 'message' => 'ID produit manquant']);
    exit;
}

// Vérifier si le produit existe et a assez de stock
$stmt = $pdo->prepare("SELECT stock, name FROM products WHERE id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    echo json_encode(['success' => false, 'message' => 'Produit introuvable']);
    exit;
}

// Générer un ID de session pour le panier si nécessaire
if (!isset($_SESSION['cart_session'])) {
    $_SESSION['cart_session'] = session_id();
}

try {
    $pdo->beginTransaction();
    
    // Vérifier si le produit existe déjà dans le panier
    if (isset($_SESSION['user_id'])) {
        // Utilisateur connecté
        $stmt = $pdo->prepare("
            SELECT id, quantity FROM cart 
            WHERE user_id = ? AND product_id = ?
        ");
        $stmt->execute([$_SESSION['user_id'], $product_id]);
    } else {
        // Utilisateur non connecté
        $stmt = $pdo->prepare("
            SELECT id, quantity FROM cart 
            WHERE session_id = ? AND product_id = ?
        ");
        $stmt->execute([$_SESSION['cart_session'], $product_id]);
    }
    
    $existing_item = $stmt->fetch();
    
    if ($existing_item) {
        // Le produit existe déjà, on augmente la quantité
        $new_quantity = $existing_item['quantity'] + $quantity;
        
        // Vérifier le stock
        if ($new_quantity > $product['stock']) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => 'Stock insuffisant. Maximum disponible: ' . $product['stock']
            ]);
            exit;
        }
        
        // Mettre à jour la quantité
        $stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
        $stmt->execute([$new_quantity, $existing_item['id']]);
        
        $message = 'Quantité augmentée de ' . $quantity;
        
    } else {
        // Le produit n'existe pas, on l'ajoute
        // Vérifier le stock
        if ($quantity > $product['stock']) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => 'Stock insuffisant. Maximum disponible: ' . $product['stock']
            ]);
            exit;
        }
        
        // Ajouter au panier
        if (isset($_SESSION['user_id'])) {
            $stmt = $pdo->prepare("
                INSERT INTO cart (user_id, product_id, quantity) 
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$_SESSION['user_id'], $product_id, $quantity]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO cart (session_id, product_id, quantity) 
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$_SESSION['cart_session'], $product_id, $quantity]);
        }
        
        $message = 'Produit ajouté au panier';
    }
    
    // Récupérer le nouveau total du panier
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("SELECT SUM(quantity) as total FROM cart WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
    } else {
        $stmt = $pdo->prepare("SELECT SUM(quantity) as total FROM cart WHERE session_id = ?");
        $stmt->execute([$_SESSION['cart_session']]);
    }
    $total = $stmt->fetch()['total'] ?? 0;
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => $message,
        'cart_total' => $total,
        'is_existing' => $existing_item ? true : false
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'ajout au panier']);
}
?>