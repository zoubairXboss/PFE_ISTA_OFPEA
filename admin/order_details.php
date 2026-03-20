<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: orders.php');
    exit;
}

$order_id = $_GET['id'];

// Récupérer les détails de la commande
$stmt = $pdo->prepare("
    SELECT o.*, u.username, u.email, u.full_name, u.phone 
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: orders.php');
    exit;
}

// Récupérer les articles de la commande
$stmt = $pdo->prepare("
    SELECT oi.*, p.name, p.image 
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails de la commande - Administration</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Styles spécifiques pour la page de détails */
        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        
        .status-processing {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .status-shipped {
            background: #cce5ff;
            color: #004085;
            border: 1px solid #b8daff;
        }
        
        .status-delivered {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .info-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
            border: 1px solid #eee;
        }
        
        .info-card h2 {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            font-size: 1.2rem;
            color: var(--primary-blue);
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 0.8rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }
        
        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 0.8rem;
            padding: 0.5rem;
            background: #f8f9fa;
            border-radius: 8px;
            transition: transform 0.2s;
        }
        
        .info-item:hover {
            transform: translateY(-2px);
            background: #e9ecef;
        }
        
        .info-icon {
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-blue);
            font-size: 1.2rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .info-content {
            flex: 1;
        }
        
        .info-content .label {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 0.2rem;
        }
        
        .info-content .value {
            font-weight: 600;
            color: #333;
            font-size: 1rem;
        }
        
        .products-table-container {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: var(--shadow);
            margin: 2rem 0;
        }
        
        .products-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .products-table th {
            background: var(--primary-blue);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .products-table td {
            padding: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .products-table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .product-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 5px;
            background: #f5f5f5;
        }
        
        .total-row {
            background: #f8f9fa;
            font-weight: bold;
        }
        
        .total-row td {
            border-top: 2px solid #dee2e6;
            font-size: 1.1rem;
        }
        
        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }
        
        .btn-back {
            background: var(--primary-blue);
            color: white;
            padding: 0.8rem 2rem;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }
        
        .btn-back:hover {
            background: #003d8a;
            transform: translateY(-2px);
        }
        
        .btn-print {
            background: #6c757d;
            color: white;
            padding: 0.8rem 2rem;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }
        
        .btn-print:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        .quantity-badge {
            background: #e9ecef;
            padding: 0.2rem 0.8rem;
            border-radius: 50px;
            font-size: 0.9rem;
            display: inline-block;
        }
        
        .price-highlight {
            color: var(--primary-blue);
            font-weight: 600;
        }
        
        @media print {
            .admin-sidebar,
            .action-buttons {
                display: none !important;
            }
            
            .admin-content {
                margin: 0;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar avec icônes -->
        <div class="admin-sidebar">
            <h2 style="padding: 1rem 1.5rem; margin-bottom: 1.5rem; font-size: 1.3rem; border-bottom: 1px solid #444;">
                <i class="fas fa-crown" style="color: #ffc107; margin-right: 0.5rem;"></i> OFPEA Admin
            </h2>
            <a href="dashboard.php">
                <i class="fas fa-tachometer-alt" style="margin-right: 0.8rem; width: 20px;"></i> Dashboard
            </a>
            <a href="products.php">
                <i class="fas fa-box" style="margin-right: 0.8rem; width: 20px;"></i> Produits
            </a>
            <a href="categories.php">
                <i class="fas fa-tags" style="margin-right: 0.8rem; width: 20px;"></i> Catégories
            </a>
            <a href="orders.php" class="active">
                <i class="fas fa-shopping-cart" style="margin-right: 0.8rem; width: 20px;"></i> Commandes
            </a>
            <a href="users.php">
                <i class="fas fa-users" style="margin-right: 0.8rem; width: 20px;"></i> Utilisateurs
            </a>
            <a href="contacts.php">
                <i class="fas fa-envelope" style="margin-right: 0.8rem; width: 20px;"></i> Contacts
            </a>
            <hr style="margin: 1.5rem 0; border-color: #444;">
            <a href="../index.php" target="_blank">
                <i class="fas fa-external-link-alt" style="margin-right: 0.8rem; width: 20px;"></i> Voir le site
            </a>
            <a href="../logout.php">
                <i class="fas fa-sign-out-alt" style="margin-right: 0.8rem; width: 20px;"></i> Déconnexion
            </a>
        </div>

        <!-- Contenu principal -->
        <div class="admin-content">
            <!-- En-tête avec numéro de commande et statut -->
            <div class="order-header">
                <h1 style="display: flex; align-items: center; gap: 1rem;">
                    <i class="fas fa-shopping-cart" style="color: var(--primary-blue);"></i>
                    Commande <span style="color: var(--primary-blue);">#<?php echo $order['order_number']; ?></span>
                </h1>
                
                <?php
                $status_config = [
                    'pending' => ['label' => 'En attente', 'class' => 'status-pending', 'icon' => 'fa-clock'],
                    'processing' => ['label' => 'En traitement', 'class' => 'status-processing', 'icon' => 'fa-cog'],
                    'shipped' => ['label' => 'Expédiée', 'class' => 'status-shipped', 'icon' => 'fa-truck'],
                    'delivered' => ['label' => 'Livrée', 'class' => 'status-delivered', 'icon' => 'fa-check-circle'],
                    'cancelled' => ['label' => 'Annulée', 'class' => 'status-cancelled', 'icon' => 'fa-times-circle']
                ];
                $status = $status_config[$order['status']];
                ?>
                <span class="status-badge <?php echo $status['class']; ?>">
                    <i class="fas <?php echo $status['icon']; ?>"></i>
                    <?php echo $status['label']; ?>
                </span>
            </div>

            <!-- Informations client -->
            <div class="info-card">
                <h2>
                    <i class="fas fa-user-circle"></i>
                    Informations client
                </h2>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Nom complet</div>
                            <div class="value"><?php echo htmlspecialchars($order['full_name'] ?: $order['username']); ?></div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Email</div>
                            <div class="value"><?php echo htmlspecialchars($order['email']); ?></div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Téléphone</div>
                            <div class="value"><?php echo htmlspecialchars($order['phone'] ?: 'Non renseigné'); ?></div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Adresse de livraison</div>
                            <div class="value"><?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Informations commande -->
            <div class="info-card">
                <h2>
                    <i class="fas fa-info-circle"></i>
                    Informations commande
                </h2>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Date de commande</div>
                            <div class="value"><?php echo date('d/m/Y', strtotime($order['created_at'])); ?></div>
                            <div style="font-size: 0.8rem; color: #999;"><?php echo date('H:i', strtotime($order['created_at'])); ?></div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Mode de paiement</div>
                            <div class="value">
                                <?php if ($order['payment_method'] === 'cash'): ?>
                                    <i class="fas fa-money-bill-wave" style="color: #28a745;"></i>
                                    Paiement à la livraison
                                <?php else: ?>
                                    <i class="fas fa-credit-card" style="color: var(--primary-blue);"></i>
                                    Carte bancaire
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-tag"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Statut</div>
                            <div class="value">
                                <span class="status-badge <?php echo $status['class']; ?>" style="padding: 0.2rem 1rem; font-size: 0.85rem;">
                                    <i class="fas <?php echo $status['icon']; ?>"></i>
                                    <?php echo $status['label']; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-icon">
                            <i class="fas fa-boxes"></i>
                        </div>
                        <div class="info-content">
                            <div class="label">Nombre d'articles</div>
                            <div class="value"><?php echo count($items); ?> article<?php echo count($items) > 1 ? 's' : ''; ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Articles commandés -->
            <h2 style="display: flex; align-items: center; gap: 0.5rem; margin: 2rem 0 1rem;">
                <i class="fas fa-box" style="color: var(--primary-blue);"></i>
                Articles commandés
            </h2>
            
            <div class="products-table-container">
                <table class="products-table">
                    <thead>
                        <tr>
                            <th>Produit</th>
                            <th>Image</th>
                            <th>Prix unitaire</th>
                            <th>Quantité</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                            </td>
                            <td>
                                <img src="../assets/images/products/<?php echo $item['image']; ?>" 
                                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                                     class="product-image"
                                     onerror="this.src='../assets/images/default-product.jpg'">
                            </td>
                            <td class="price-highlight">
                                <?php echo number_format($item['price'], 2); ?> MAD
                            </td>
                            <td>
                                <span class="quantity-badge">
                                    <i class="fas fa-times" style="font-size: 0.7rem; margin-right: 0.2rem;"></i>
                                    <?php echo $item['quantity']; ?>
                                </span>
                            </td>
                            <td class="price-highlight">
                                <?php echo number_format($item['price'] * $item['quantity'], 2); ?> MAD
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td colspan="4" style="text-align: right;">
                                <strong>Total général</strong>
                            </td>
                            <td>
                                <strong style="color: var(--primary-blue); font-size: 1.2rem;">
                                    <?php echo number_format($order['total_amount'], 2); ?> MAD
                                </strong>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Boutons d'action -->
            <div class="action-buttons">
                <a href="orders.php" class="btn-back">
                    <i class="fas fa-arrow-left"></i>
                    Retour à la liste
                </a>
                <a href="javascript:window.print()" class="btn-print">
                    <i class="fas fa-print"></i>
                    Imprimer
                </a>
            </div>
        </div>
    </div>
</body>
</html>