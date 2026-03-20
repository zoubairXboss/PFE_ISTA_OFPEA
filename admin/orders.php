<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Message flash
$flash = null;
if (isset($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
}

// Mise à jour du statut d'une commande avec gestion du stock
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    try {
        $order_id = $_POST['order_id'];
        $new_status = $_POST['status'];
        
        // Récupérer l'ancien statut
        $stmt = $pdo->prepare("SELECT status FROM orders WHERE id = ?");
        $stmt->execute([$order_id]);
        $old_status = $stmt->fetchColumn();
        
        $pdo->beginTransaction();
        
        // Si on annule une commande qui n'était pas annulée, remettre le stock
        if ($new_status === 'cancelled' && $old_status !== 'cancelled') {
            // Récupérer les articles de la commande
            $stmt = $pdo->prepare("
                SELECT oi.product_id, oi.quantity 
                FROM order_items oi 
                WHERE oi.order_id = ?
            ");
            $stmt->execute([$order_id]);
            $items = $stmt->fetchAll();
            
            // Remettre chaque article en stock
            foreach ($items as $item) {
                $stmt = $pdo->prepare("
                    UPDATE products 
                    SET stock = stock + ? 
                    WHERE id = ?
                ");
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
        }
        
        // Si on réactive une commande annulée, enlever le stock
        if ($old_status === 'cancelled' && $new_status !== 'cancelled') {
            // Récupérer les articles de la commande
            $stmt = $pdo->prepare("
                SELECT oi.product_id, oi.quantity 
                FROM order_items oi 
                WHERE oi.order_id = ?
            ");
            $stmt->execute([$order_id]);
            $items = $stmt->fetchAll();
            
            // Vérifier le stock disponible avant de réactiver
            foreach ($items as $item) {
                $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ?");
                $stmt->execute([$item['product_id']]);
                $current_stock = $stmt->fetchColumn();
                
                if ($current_stock < $item['quantity']) {
                    throw new Exception("Stock insuffisant pour réactiver cette commande");
                }
            }
            
            // Enlever le stock
            foreach ($items as $item) {
                $stmt = $pdo->prepare("
                    UPDATE products 
                    SET stock = stock - ? 
                    WHERE id = ?
                ");
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
        }
        
        // Mettre à jour le statut
        $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $order_id]);
        
        $pdo->commit();
        
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Statut de la commande mis à jour'];
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Erreur : ' . $e->getMessage()];
    }
    
    header('Location: orders.php');
    exit;
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// CONSTRUCTION SIMPLE DE LA REQUÊTE
$sql = "SELECT o.*, u.username, u.email FROM orders o JOIN users u ON o.user_id = u.id";
$count_sql = "SELECT COUNT(*) FROM orders o JOIN users u ON o.user_id = u.id";

$conditions = [];
$params = [];

// Filtre par statut
if (!empty($_GET['status'])) {
    $conditions[] = "o.status = ?";
    $params[] = $_GET['status'];
}

// Filtre par recherche
if (!empty($_GET['search'])) {
    $search = '%' . $_GET['search'] . '%';
    
    // Version SIMPLE - recherche dans tous les champs
    $conditions[] = "(o.order_number LIKE ? OR o.id LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

// Ajouter les conditions à la requête
if (!empty($conditions)) {
    $where = " WHERE " . implode(" AND ", $conditions);
    $sql .= $where;
    $count_sql .= $where;
}

// Ajouter ORDER BY et LIMIT
$sql .= " ORDER BY o.created_at DESC LIMIT ? OFFSET ?";

// Compter le total
$count_stmt = $pdo->prepare($count_sql);
for ($i = 0; $i < count($params); $i++) {
    $count_stmt->bindValue($i + 1, $params[$i]);
}
$count_stmt->execute();
$total_orders = $count_stmt->fetchColumn();
$total_pages = $total_orders > 0 ? ceil($total_orders / $limit) : 1;

// Récupérer les commandes
$stmt = $pdo->prepare($sql);

// Lier les paramètres
for ($i = 0; $i < count($params); $i++) {
    $stmt->bindValue($i + 1, $params[$i]);
}
$stmt->bindValue(count($params) + 1, (int)$limit, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$orders = $stmt->fetchAll();

// Statistiques des commandes
$stats = [];
$stats_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
    SUM(CASE WHEN status = 'shipped' THEN 1 ELSE 0 END) as shipped,
    SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
    SUM(total_amount) as revenue
    FROM orders";
$stats_stmt = $pdo->query($stats_sql);
$stats = $stats_stmt->fetch();

$status_options = [
    'pending' => ['label' => 'En attente', 'color' => '#ffc107', 'icon' => 'fa-clock', 'bg' => '#fff3cd'],
    'processing' => ['label' => 'En traitement', 'color' => '#17a2b8', 'icon' => 'fa-cog', 'bg' => '#d1ecf1'],
    'shipped' => ['label' => 'Expédiée', 'color' => '#007bff', 'icon' => 'fa-truck', 'bg' => '#cce5ff'],
    'delivered' => ['label' => 'Livrée', 'color' => '#28a745', 'icon' => 'fa-check-circle', 'bg' => '#d4edda'],
    'cancelled' => ['label' => 'Annulée', 'color' => '#dc3545', 'icon' => 'fa-times-circle', 'bg' => '#f8d7da']
];

// Construire l'URL de base pour la pagination
$query_params = $_GET;
unset($query_params['page']);
$base_url = '?' . http_build_query($query_params);
$base_url = $base_url ? $base_url . '&' : '?';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des commandes - Administration OFPEA</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* FIX POUR SIDEBAR FIXE */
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
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        
        .admin-content {
            margin-left: 250px;
            flex: 1;
            padding: 2rem;
            background: #f8f9fa;
            min-height: 100vh;
        }
        
        /* Responsive */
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
            .admin-sidebar h2 {
                font-size: 0;
                padding: 1rem 0;
                text-align: center;
            }
            .admin-sidebar h2 i {
                font-size: 1.3rem;
                margin: 0;
            }
        }

        /* Styles existants */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .filter-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }
        .stats-card {
            transition: transform 0.3s ease;
        }
        .stats-card:hover {
            transform: translateY(-3px);
        }
        .stock-warning {
            color: #dc3545;
            font-size: 0.8rem;
            margin-top: 0.2rem;
        }
        .table-container {
            background: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            overflow-x: auto;
        }
        .admin-table th {
            background: var(--primary-blue);
            color: white;
            padding: 1rem;
            text-align: left;
        }
        .admin-table td {
            padding: 1rem;
            border-bottom: 1px solid #eee;
        }
        .admin-table tr:hover {
            background: #f8f9fa;
        }
        .order-number {
            font-weight: 600;
            color: var(--primary-blue);
        }
        .search-hint {
            font-size: 0.8rem;
            color: #666;
            margin-top: 0.3rem;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar avec icônes - FIXE -->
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

        <!-- Contenu principal - SCROLLABLE -->
        <div class="admin-content">
            <!-- En-tête -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
                <h1 style="font-size: 1.8rem; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-shopping-cart" style="color: var(--primary-blue);"></i> 
                    Gestion des commandes
                </h1>
                <div style="color: #666;">
                    <i class="far fa-clock"></i> 
                    Total: <strong><?php echo $stats['total']; ?></strong> commandes
                </div>
            </div>

            <!-- Message flash -->
            <?php if ($flash): ?>
            <div style="padding: 1rem; margin-bottom: 1.5rem; border-radius: 6px; background: <?php echo $flash['type'] === 'success' ? '#d4edda' : '#f8d7da'; ?>; color: <?php echo $flash['type'] === 'success' ? '#155724' : '#721c24'; ?>; border: 1px solid <?php echo $flash['type'] === 'success' ? '#c3e6cb' : '#f5c6cb'; ?>;">
                <i class="fas <?php echo $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" style="margin-right: 0.5rem;"></i>
                <?php echo $flash['message']; ?>
            </div>
            <?php endif; ?>

            <!-- Statistiques rapides -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                <div class="stats-card" style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-clock" style="color: #ffc107; font-size: 1.5rem;"></i>
                    <h4 style="margin: 0.5rem 0 0; font-size: 0.9rem;">En attente</h4>
                    <p style="font-size: 1.3rem; font-weight: bold; color: #ffc107;"><?php echo $stats['pending']; ?></p>
                </div>
                <div class="stats-card" style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-cog" style="color: #17a2b8; font-size: 1.5rem;"></i>
                    <h4 style="margin: 0.5rem 0 0; font-size: 0.9rem;">En traitement</h4>
                    <p style="font-size: 1.3rem; font-weight: bold; color: #17a2b8;"><?php echo $stats['processing']; ?></p>
                </div>
                <div class="stats-card" style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-truck" style="color: #007bff; font-size: 1.5rem;"></i>
                    <h4 style="margin: 0.5rem 0 0; font-size: 0.9rem;">Expédiée</h4>
                    <p style="font-size: 1.3rem; font-weight: bold; color: #007bff;"><?php echo $stats['shipped']; ?></p>
                </div>
                <div class="stats-card" style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-check-circle" style="color: #28a745; font-size: 1.5rem;"></i>
                    <h4 style="margin: 0.5rem 0 0; font-size: 0.9rem;">Livrée</h4>
                    <p style="font-size: 1.3rem; font-weight: bold; color: #28a745;"><?php echo $stats['delivered']; ?></p>
                </div>
                <div class="stats-card" style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-times-circle" style="color: #dc3545; font-size: 1.5rem;"></i>
                    <h4 style="margin: 0.5rem 0 0; font-size: 0.9rem;">Annulée</h4>
                    <p style="font-size: 1.3rem; font-weight: bold; color: #dc3545;"><?php echo $stats['cancelled']; ?></p>
                </div>
                <div class="stats-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-chart-line" style="font-size: 1.5rem;"></i>
                    <h4 style="margin: 0.5rem 0 0; font-size: 0.9rem;">CA total</h4>
                    <p style="font-size: 1.3rem; font-weight: bold;"><?php echo number_format($stats['revenue'] ?? 0, 0); ?> MAD</p>
                </div>
            </div>

            <!-- Filtres -->
            <div class="filter-section">
                <form method="GET" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
                    <div style="flex: 1; min-width: 250px;">
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #333;">
                            <i class="fas fa-search"></i> Rechercher
                        </label>
                        <input type="text" name="search" class="form-control" 
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                               placeholder="Numéro de commande, ID, nom ou email...">
                    </div>
                    
                    <div style="width: 200px;">
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #333;">
                            <i class="fas fa-filter"></i> Statut
                        </label>
                        <select name="status" class="form-control">
                            <option value="">Tous les statuts</option>
                            <?php foreach ($status_options as $value => $info): ?>
                            <option value="<?php echo $value; ?>" <?php echo (isset($_GET['status']) && $_GET['status'] == $value) ? 'selected' : ''; ?>>
                                <?php echo $info['label']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 0.5rem;">
                        <button type="submit" class="btn">
                            <i class="fas fa-filter"></i> Filtrer
                        </button>
                        
                        <?php if (!empty($_GET)): ?>
                        <a href="orders.php" class="btn" style="background: #6c757d;">
                            <i class="fas fa-times"></i> Réinitialiser
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Informations sur les résultats -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <p style="color: #666;">
                    <i class="fas fa-box"></i> <?php echo $total_orders; ?> commande<?php echo $total_orders > 1 ? 's' : ''; ?> trouvée<?php echo $total_orders > 1 ? 's' : ''; ?>
                </p>
                <p style="color: #666;">
                    <i class="fas fa-eye"></i> Page <?php echo $page; ?> sur <?php echo $total_pages; ?>
                </p>
            </div>

            <!-- Tableau des commandes -->
            <?php if (empty($orders)): ?>
                <div style="background: white; padding: 3rem; text-align: center; border-radius: 10px; box-shadow: var(--shadow);">
                    <i class="fas fa-shopping-cart" style="font-size: 4rem; color: #ccc; margin-bottom: 1rem;"></i>
                    <h3>Aucune commande trouvée</h3>
                    <p style="color: #666;">Essayez de modifier vos filtres de recherche.</p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="admin-table" style="min-width: 1200px;">
                        <thead>
                            <tr>
                                <th>N° commande</th>
                                <th>Client</th>
                                <th>Email</th>
                                <th>Total</th>
                                <th>Date</th>
                                <th>Statut</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>
                                    <span class="order-number">#<?php echo $order['order_number']; ?></span>
                                    <br>
                                    <small style="color: #999;">ID: <?php echo $order['id']; ?></small>
                                </td>
                                <td>
                                    <i class="fas fa-user" style="color: #666; margin-right: 0.3rem;"></i>
                                    <?php echo htmlspecialchars($order['username']); ?>
                                </td>
                                <td>
                                    <i class="fas fa-envelope" style="color: #666; margin-right: 0.3rem;"></i>
                                    <?php echo htmlspecialchars($order['email']); ?>
                                </td>
                                <td>
                                    <strong style="color: var(--primary-blue);"><?php echo number_format($order['total_amount'], 2); ?></strong> MAD
                                </td>
                                <td>
                                    <i class="far fa-calendar-alt" style="color: #666; margin-right: 0.3rem;"></i>
                                    <?php echo date('d/m/Y', strtotime($order['created_at'])); ?>
                                    <br>
                                    <small style="color: #999;"><?php echo date('H:i', strtotime($order['created_at'])); ?></small>
                                </td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                        <select name="status" onchange="this.form.submit()" style="padding: 0.3rem; border-radius: 5px; border: 1px solid <?php echo $status_options[$order['status']]['color']; ?>; background: <?php echo $status_options[$order['status']]['bg']; ?>; color: <?php echo $status_options[$order['status']]['color']; ?>; font-weight: 500;">
                                            <?php foreach ($status_options as $value => $info): ?>
                                            <option value="<?php echo $value; ?>" <?php echo $order['status'] == $value ? 'selected' : ''; ?> style="background: white; color: <?php echo $info['color']; ?>;">
                                                <?php echo $info['label']; ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="hidden" name="update_status" value="1">
                                    </form>
                                    <?php if ($order['status'] === 'cancelled'): ?>
                                        <div style="margin-top: 0.3rem; font-size: 0.75rem; color: #dc3545;">
                                            <i class="fas fa-undo-alt"></i> Stock remis à jour
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="order_details.php?id=<?php echo $order['id']; ?>" class="btn" style="padding: 0.3rem 0.8rem; background: transparent; border: 1px solid var(--primary-blue); color: var(--primary-blue);">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div style="display: flex; gap: 0.5rem; justify-content: center; margin-top: 2rem; flex-wrap: wrap;">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>" style="padding: 0.5rem 1rem; background: white; border: 1px solid #ddd; border-radius: 5px; text-decoration: none; color: #333;">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    <?php endif; ?>
                    
                    <?php
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    
                    for ($i = $start; $i <= $end; $i++): 
                    ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $i; ?>" style="padding: 0.5rem 1rem; background: <?php echo $i == $page ? 'var(--primary-blue)' : 'white'; ?>; border: 1px solid #ddd; border-radius: 5px; text-decoration: none; color: <?php echo $i == $page ? 'white' : '#333'; ?>;">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>" style="padding: 0.5rem 1rem; background: white; border: 1px solid #ddd; border-radius: 5px; text-decoration: none; color: #333;">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>