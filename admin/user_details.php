<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Vérifier si l'ID utilisateur est fourni
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: users.php');
    exit;
}

$user_id = $_GET['id'];

// Récupérer les informations de l'utilisateur
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: users.php');
    exit;
}

// Récupérer l'historique des commandes de l'utilisateur
$stmt = $pdo->prepare("
    SELECT * FROM orders 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt->execute([$user_id]);
$orders = $stmt->fetchAll();

// Statistiques de l'utilisateur
$stats = [];

// Total des commandes
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
$stmt->execute([$user_id]);
$stats['total_orders'] = $stmt->fetchColumn();

// Total dépensé
$stmt = $pdo->prepare("SELECT SUM(total_amount) FROM orders WHERE user_id = ? AND status != 'cancelled'");
$stmt->execute([$user_id]);
$stats['total_spent'] = $stmt->fetchColumn() ?? 0;

// Dernière commande
$stmt = $pdo->prepare("SELECT created_at FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$user_id]);
$stats['last_order'] = $stmt->fetchColumn();

// Panier actuel (si connecté)
$stmt = $pdo->prepare("
    SELECT COUNT(*) as items, SUM(quantity) as total_quantity 
    FROM cart WHERE user_id = ?
");
$stmt->execute([$user_id]);
$cart_stats = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails utilisateur - Administration OFPEA</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .profile-header {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 2rem;
            flex-wrap: wrap;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-blue) 0%, #003d8a 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            font-weight: bold;
        }
        
        .profile-info {
            flex: 1;
        }
        
        .profile-info h2 {
            margin-bottom: 0.5rem;
            font-size: 1.8rem;
        }
        
        .profile-info .role-badge {
            display: inline-block;
            padding: 0.3rem 1rem;
            border-radius: 50px;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }
        
        .role-admin {
            background: #dc3545;
            color: white;
        }
        
        .role-user {
            background: #28a745;
            color: white;
        }
        
        .profile-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #666;
        }
        
        .meta-item i {
            width: 20px;
            color: var(--primary-blue);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: var(--shadow);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-card .stat-icon {
            font-size: 2rem;
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }
        
        .stat-card .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary-blue);
            margin: 0.5rem 0;
        }
        
        .stat-card .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .orders-table {
            background: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        
        .orders-table table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .orders-table th {
            background: var(--primary-blue);
            color: white;
            padding: 1rem;
            text-align: left;
        }
        
        .orders-table td {
            padding: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .orders-table tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-processing { background: #d1ecf1; color: #0c5460; }
        .status-shipped { background: #cce5ff; color: #004085; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn-icon {
            width: 35px;
            height: 35px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        
        .btn-icon:hover {
            transform: translateY(-2px);
        }
        
        .btn-view {
            background: var(--primary-blue);
            color: white;
        }
        
        .btn-edit {
            background: #ffc107;
            color: #333;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #ccc;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar -->
        <div class="admin-sidebar">
            <h2 style="padding: 1rem 1.5rem; margin-bottom: 1.5rem; font-size: 1.3rem; border-bottom: 1px solid #444;">
                <i class="fas fa-crown" style="color: #ffc107;"></i> OFPEA Admin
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
            <a href="orders.php">
                <i class="fas fa-shopping-cart" style="margin-right: 0.8rem; width: 20px;"></i> Commandes
            </a>
            <a href="users.php" class="active">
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
            <!-- En-tête avec bouton retour -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
                <h1 style="font-size: 1.8rem;">
                    <i class="fas fa-user" style="color: var(--primary-blue);"></i> 
                    Détails de l'utilisateur
                </h1>
                <a href="users.php" class="btn" style="background: #6c757d;">
                    <i class="fas fa-arrow-left"></i> Retour à la liste
                </a>
            </div>

            <!-- Profil utilisateur -->
            <div class="profile-header">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h2><?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></h2>
                    <div class="role-badge <?php echo $user['role'] === 'admin' ? 'role-admin' : 'role-user'; ?>">
                        <i class="fas <?php echo $user['role'] === 'admin' ? 'fa-crown' : 'fa-user'; ?>"></i>
                        <?php echo $user['role'] === 'admin' ? 'Administrateur' : 'Utilisateur'; ?>
                    </div>
                    
                    <div class="profile-meta">
                        <div class="meta-item">
                            <i class="fas fa-user"></i>
                            <span>Pseudo: <strong><?php echo htmlspecialchars($user['username']); ?></strong></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-envelope"></i>
                            <span>Email: <strong><?php echo htmlspecialchars($user['email']); ?></strong></span>
                        </div>
                        <?php if (!empty($user['phone'])): ?>
                        <div class="meta-item">
                            <i class="fas fa-phone"></i>
                            <span>Tél: <strong><?php echo htmlspecialchars($user['phone']); ?></strong></span>
                        </div>
                        <?php endif; ?>
                        <div class="meta-item">
                            <i class="fas fa-calendar"></i>
                            <span>Inscrit le: <strong><?php echo date('d/m/Y', strtotime($user['created_at'])); ?></strong></span>
                        </div>
                        <?php if (!empty($user['address'])): ?>
                        <div class="meta-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <span>Adresse: <strong><?php echo nl2br(htmlspecialchars($user['address'])); ?></strong></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Statistiques -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-shopping-bag"></i>
                    </div>
                    <div class="stat-value"><?php echo $stats['total_orders']; ?></div>
                    <div class="stat-label">Commandes totales</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-coins"></i>
                    </div>
                    <div class="stat-value"><?php echo number_format($stats['total_spent'], 2); ?> MAD</div>
                    <div class="stat-label">Total dépensé</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="stat-value"><?php echo $cart_stats['items'] ?? 0; ?></div>
                    <div class="stat-label">Articles dans le panier</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-value"><?php echo $stats['last_order'] ? date('d/m/Y', strtotime($stats['last_order'])) : 'Jamais'; ?></div>
                    <div class="stat-label">Dernière commande</div>
                </div>
            </div>

            <!-- Historique des commandes -->
            <h2 style="margin: 2rem 0 1rem;">
                <i class="fas fa-history"></i> Historique des commandes
            </h2>

            <?php if (empty($orders)): ?>
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <h3>Aucune commande</h3>
                    <p>Cet utilisateur n'a pas encore passé de commande.</p>
                </div>
            <?php else: ?>
                <div class="orders-table">
                    <table>
                        <thead>
                            <tr>
                                <th>N° commande</th>
                                <th>Date</th>
                                <th>Total</th>
                                <th>Statut</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><strong>#<?php echo $order['order_number']; ?></strong></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></td>
                                <td><strong style="color: var(--primary-blue);"><?php echo number_format($order['total_amount'], 2); ?> MAD</strong></td>
                                <td>
                                    <?php
                                    $status_class = '';
                                    $status_text = '';
                                    switch($order['status']) {
                                        case 'pending':
                                            $status_class = 'status-pending';
                                            $status_text = 'En attente';
                                            break;
                                        case 'processing':
                                            $status_class = 'status-processing';
                                            $status_text = 'En traitement';
                                            break;
                                        case 'shipped':
                                            $status_class = 'status-shipped';
                                            $status_text = 'Expédiée';
                                            break;
                                        case 'delivered':
                                            $status_class = 'status-delivered';
                                            $status_text = 'Livrée';
                                            break;
                                        case 'cancelled':
                                            $status_class = 'status-cancelled';
                                            $status_text = 'Annulée';
                                            break;
                                    }
                                    ?>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="order_details.php?id=<?php echo $order['id']; ?>" class="btn-icon btn-view" title="Voir la commande">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/script.js"></script>
</body>
</html>