<?php
session_start();
require_once '../config/database.php';

// Vérifier si l'utilisateur est admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Statistiques
$stats = [];

// Nombre de produits
$stmt = $pdo->query("SELECT COUNT(*) as count FROM products");
$stats['products'] = $stmt->fetch()['count'];

// Nombre de commandes
$stmt = $pdo->query("SELECT COUNT(*) as count FROM orders");
$stats['orders'] = $stmt->fetch()['count'];

// Nombre d'utilisateurs
$stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'user'");
$stats['users'] = $stmt->fetch()['count'];

// Chiffre d'affaires total
$stmt = $pdo->query("SELECT SUM(total_amount) as total FROM orders WHERE status != 'cancelled'");
$stats['revenue'] = $stmt->fetch()['total'] ?? 0;

// Dernières commandes
$stmt = $pdo->query("
    SELECT o.*, u.username 
    FROM orders o 
    JOIN users u ON o.user_id = u.id 
    ORDER BY o.created_at DESC 
    LIMIT 5
");
$recent_orders = $stmt->fetchAll();

// Commandes par statut pour les graphiques (optionnel)
$stmt = $pdo->query("
    SELECT status, COUNT(*) as count 
    FROM orders 
    GROUP BY status
");
$orders_by_status = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - Administration OFPEA</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* SEULEMENT LE FIX POUR LA SIDEBAR */
        .admin-container {
            display: flex;
            min-height: 100vh;
        }
        
        .admin-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            width: 250px;
            overflow-y: auto;
            background: var(--dark-gray);
            color: white;
            z-index: 100;
        }
        
        .admin-content {
            margin-left: 250px;
            flex: 1;
        }
        
        /* Le reste du style reste inchangé */
        .stat-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }
        .recent-orders {
            margin-top: 2rem;
        }
        
        /* Responsive gardé */
        @media (max-width: 768px) {
            .admin-sidebar {
                width: 60px;
            }
            .admin-content {
                margin-left: 60px;
            }
            .admin-sidebar a span {
                display: none;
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
            <a href="dashboard.php" class="active">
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
            <!-- En-tête -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
                <h1 style="font-size: 1.8rem; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-tachometer-alt" style="color: var(--primary-blue);"></i> 
                    Tableau de bord
                </h1>
                <div style="color: #666;">
                    <i class="far fa-calendar-alt"></i> 
                    <?php echo date('d/m/Y H:i'); ?>
                </div>
            </div>

            <!-- Statistiques avec icônes améliorées -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin: 2rem 0;">
                <div class="stat-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <i class="fas fa-box" style="font-size: 2.5rem; opacity: 0.8;"></i>
                        </div>
                        <div style="text-align: right;">
                            <h3 style="margin: 0; font-size: 1rem; opacity: 0.9;">Produits</h3>
                            <p style="font-size: 2.5rem; font-weight: bold; margin: 0;"><?php echo $stats['products']; ?></p>
                        </div>
                    </div>
                </div>

                <div class="stat-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <i class="fas fa-shopping-cart" style="font-size: 2.5rem; opacity: 0.8;"></i>
                        </div>
                        <div style="text-align: right;">
                            <h3 style="margin: 0; font-size: 1rem; opacity: 0.9;">Commandes</h3>
                            <p style="font-size: 2.5rem; font-weight: bold; margin: 0;"><?php echo $stats['orders']; ?></p>
                        </div>
                    </div>
                </div>

                <div class="stat-card" style="background: linear-gradient(135deg, #5f2c82 0%, #49a09d 100%); color: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <i class="fas fa-users" style="font-size: 2.5rem; opacity: 0.8;"></i>
                        </div>
                        <div style="text-align: right;">
                            <h3 style="margin: 0; font-size: 1rem; opacity: 0.9;">Utilisateurs</h3>
                            <p style="font-size: 2.5rem; font-weight: bold; margin: 0;"><?php echo $stats['users']; ?></p>
                        </div>
                    </div>
                </div>

                <div class="stat-card" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <i class="fas fa-chart-line" style="font-size: 2.5rem; opacity: 0.8;"></i>
                        </div>
                        <div style="text-align: right;">
                            <h3 style="margin: 0; font-size: 1rem; opacity: 0.9;">CA total</h3>
                            <p style="font-size: 2rem; font-weight: bold; margin: 0;"><?php echo number_format($stats['revenue'], 0); ?> MAD</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Dernières commandes avec style amélioré -->
            <div class="recent-orders">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                    <h2 style="display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-history" style="color: var(--primary-blue);"></i>
                        Dernières commandes
                    </h2>
                    <a href="orders.php" class="btn" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                        Voir toutes les commandes <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
                    </a>
                </div>

                <?php if (empty($recent_orders)): ?>
                    <div style="background: white; padding: 3rem; text-align: center; border-radius: 10px; box-shadow: var(--shadow);">
                        <i class="fas fa-shopping-cart" style="font-size: 4rem; color: #ccc; margin-bottom: 1rem;"></i>
                        <p style="color: #666;">Aucune commande pour le moment</p>
                    </div>
                <?php else: ?>
                    <div style="background: white; border-radius: 10px; box-shadow: var(--shadow); overflow: hidden;">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>N° commande</th>
                                    <th>Client</th>
                                    <th>Total</th>
                                    <th>Date</th>
                                    <th>Statut</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_orders as $order): ?>
                                <tr>
                                    <td>
                                        <strong>#<?php echo substr($order['order_number'], -8); ?></strong>
                                    </td>
                                    <td>
                                        <i class="fas fa-user" style="color: #666; margin-right: 0.3rem;"></i>
                                        <?php echo htmlspecialchars($order['username']); ?>
                                    </td>
                                    <td>
                                        <strong style="color: var(--primary-blue);"><?php echo number_format($order['total_amount'], 2); ?></strong> MAD
                                    </td>
                                    <td>
                                        <i class="far fa-clock" style="color: #666; margin-right: 0.3rem;"></i>
                                        <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?>
                                    </td>
                                    <td>
                                        <?php
                                        $status_config = [
                                            'pending' => ['label' => 'En attente', 'color' => '#ffc107', 'icon' => 'fa-clock'],
                                            'processing' => ['label' => 'En traitement', 'color' => '#17a2b8', 'icon' => 'fa-cog'],
                                            'shipped' => ['label' => 'Expédiée', 'color' => '#007bff', 'icon' => 'fa-truck'],
                                            'delivered' => ['label' => 'Livrée', 'color' => '#28a745', 'icon' => 'fa-check-circle'],
                                            'cancelled' => ['label' => 'Annulée', 'color' => '#dc3545', 'icon' => 'fa-times-circle']
                                        ];
                                        $status = $status_config[$order['status']];
                                        ?>
                                        <span style="display: inline-flex; align-items: center; gap: 0.3rem; background: <?php echo $status['color']; ?>20; color: <?php echo $status['color']; ?>; padding: 0.3rem 0.8rem; border-radius: 20px; font-size: 0.85rem;">
                                            <i class="fas <?php echo $status['icon']; ?>"></i>
                                            <?php echo $status['label']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="order_details.php?id=<?php echo $order['id']; ?>" class="btn" style="padding: 0.3rem 1rem; font-size: 0.85rem; background: transparent; border: 1px solid var(--primary-blue); color: var(--primary-blue);">
                                            <i class="fas fa-eye"></i> Détails
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Liens rapides -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-top: 2rem;">
                <a href="products.php" style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow); text-decoration: none; color: inherit; display: flex; align-items: center; gap: 1rem; transition: transform 0.3s;">
                    <i class="fas fa-box" style="font-size: 2rem; color: var(--primary-blue);"></i>
                    <div>
                        <h3 style="margin: 0; font-size: 1rem;">Gérer les produits</h3>
                        <small style="color: #666;"><?php echo $stats['products']; ?> produits</small>
                    </div>
                </a>
                
                <a href="categories.php" style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow); text-decoration: none; color: inherit; display: flex; align-items: center; gap: 1rem; transition: transform 0.3s;">
                    <i class="fas fa-tags" style="font-size: 2rem; color: #28a745;"></i>
                    <div>
                        <h3 style="margin: 0; font-size: 1rem;">Gérer les catégories</h3>
                        <small style="color: #666;">Organiser les produits</small>
                    </div>
                </a>
                
                <a href="users.php" style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow); text-decoration: none; color: inherit; display: flex; align-items: center; gap: 1rem; transition: transform 0.3s;">
                    <i class="fas fa-users" style="font-size: 2rem; color: #17a2b8;"></i>
                    <div>
                        <h3 style="margin: 0; font-size: 1rem;">Gérer les utilisateurs</h3>
                        <small style="color: #666;"><?php echo $stats['users']; ?> inscrits</small>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <script src="../assets/js/script.js"></script>
</body>
</html>