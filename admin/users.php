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

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Filtres
$where = [];
$params = [];

// Filtre par recherche
if (!empty($_GET['search'])) {
    $where[] = "(username LIKE ? OR email LIKE ? OR full_name LIKE ? OR phone LIKE ?)";
    $search_term = '%' . $_GET['search'] . '%';
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

// Filtre par rôle
if (!empty($_GET['role']) && in_array($_GET['role'], ['user', 'admin'])) {
    $where[] = "role = ?";
    $params[] = $_GET['role'];
}

// Construction de la clause WHERE
$where_clause = "";
if (!empty($where)) {
    $where_clause = " WHERE " . implode(" AND ", $where);
}

// Compter le total des utilisateurs
$count_sql = "SELECT COUNT(*) as total FROM users" . $where_clause;
$count_stmt = $pdo->prepare($count_sql);
foreach ($params as $index => $value) {
    $count_stmt->bindValue($index + 1, $value);
}
$count_stmt->execute();
$count_result = $count_stmt->fetch();
$total_users = $count_result['total'] ?? 0;
$total_pages = $total_users > 0 ? ceil($total_users / $limit) : 1;

// Récupérer les utilisateurs avec pagination
$sql = "SELECT * FROM users" . $where_clause . " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);

// Lier les paramètres
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index, $value);
    $param_index++;
}
$stmt->bindValue($param_index, (int)$limit, PDO::PARAM_INT);
$param_index++;
$stmt->bindValue($param_index, (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$users = $stmt->fetchAll();

// Statistiques
$stats = [];
$stats_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
    SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) as users
    FROM users";
$stats_stmt = $pdo->query($stats_sql);
$stats = $stats_stmt->fetch();

// Construire l'URL de base pour la pagination
$query_params = $_GET;
unset($query_params['page']);
$base_url = '?' . http_build_query($query_params);
if (!empty($query_params)) {
    $base_url .= '&';
} else {
    $base_url = '?';
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des utilisateurs - Administration OFPEA</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .stats-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: var(--shadow);
        }
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }
        .filter-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.4rem 1rem;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .table-container {
            background: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            overflow-x: auto;
        }
        .pagination {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
            margin-top: 2rem;
            flex-wrap: wrap;
        }
        .pagination a, .pagination span {
            padding: 0.5rem 1rem;
            background: white;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-decoration: none;
            color: #333;
            transition: all 0.3s;
        }
        .pagination a:hover {
            background: var(--primary-blue);
            color: white;
            border-color: var(--primary-blue);
        }
        .pagination a.active {
            background: var(--primary-blue);
            color: white;
            border-color: var(--primary-blue);
        }
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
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
            <!-- En-tête -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
                <h1 style="font-size: 1.8rem; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-users" style="color: var(--primary-blue);"></i> 
                    Gestion des utilisateurs
                </h1>
                <div style="color: #666;">
                    <i class="far fa-clock"></i> 
                    Total: <strong><?php echo $stats['total']; ?></strong> utilisateurs
                </div>
            </div>

            <!-- Message flash -->
            <?php if ($flash): ?>
            <div style="padding: 1rem; margin-bottom: 1.5rem; border-radius: 6px; background: <?php echo $flash['type'] === 'success' ? '#d4edda' : '#f8d7da'; ?>; color: <?php echo $flash['type'] === 'success' ? '#155724' : '#721c24'; ?>; border: 1px solid <?php echo $flash['type'] === 'success' ? '#c3e6cb' : '#f5c6cb'; ?>;">
                <i class="fas <?php echo $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" style="margin-right: 0.5rem;"></i>
                <?php echo $flash['message']; ?>
            </div>
            <?php endif; ?>

            <!-- Statistiques -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
                <div class="stats-card">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="background: rgba(0,81,186,0.1); padding: 1rem; border-radius: 10px;">
                            <i class="fas fa-users" style="font-size: 2rem; color: var(--primary-blue);"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 0.9rem; color: #666;">Total utilisateurs</h3>
                            <p style="font-size: 2rem; font-weight: bold; margin: 0; color: var(--primary-blue);"><?php echo $stats['total']; ?></p>
                        </div>
                    </div>
                </div>

                <div class="stats-card">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="background: rgba(40,167,69,0.1); padding: 1rem; border-radius: 10px;">
                            <i class="fas fa-user" style="font-size: 2rem; color: #28a745;"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 0.9rem; color: #666;">Utilisateurs</h3>
                            <p style="font-size: 2rem; font-weight: bold; margin: 0; color: #28a745;"><?php echo $stats['users']; ?></p>
                        </div>
                    </div>
                </div>

                <div class="stats-card">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="background: rgba(220,53,69,0.1); padding: 1rem; border-radius: 10px;">
                            <i class="fas fa-crown" style="font-size: 2rem; color: #dc3545;"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 0.9rem; color: #666;">Administrateurs</h3>
                            <p style="font-size: 2rem; font-weight: bold; margin: 0; color: #dc3545;"><?php echo $stats['admins']; ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtres -->
            <div class="filter-section">
                <form method="GET" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
                    <div style="flex: 2; min-width: 250px;">
                        <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem; color: #666; font-weight: 600;">
                            <i class="fas fa-search"></i> Rechercher
                        </label>
                        <input type="text" name="search" class="form-control" 
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                               placeholder="Nom, email, téléphone...">
                    </div>
                    
                    <div style="flex: 1; min-width: 180px;">
                        <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem; color: #666; font-weight: 600;">
                            <i class="fas fa-filter"></i> Rôle
                        </label>
                        <select name="role" class="form-control">
                            <option value="">Tous les rôles</option>
                            <option value="user" <?php echo (isset($_GET['role']) && $_GET['role'] == 'user') ? 'selected' : ''; ?>>Utilisateurs</option>
                            <option value="admin" <?php echo (isset($_GET['role']) && $_GET['role'] == 'admin') ? 'selected' : ''; ?>>Administrateurs</option>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 0.5rem;">
                        <button type="submit" class="btn">
                            <i class="fas fa-filter"></i> Filtrer
                        </button>
                        
                        <?php if (!empty($_GET)): ?>
                        <a href="users.php" class="btn" style="background: #6c757d;">
                            <i class="fas fa-times"></i> Réinitialiser
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Informations sur les résultats -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <p style="color: #666;">
                    <i class="fas fa-users"></i> <?php echo $total_users; ?> utilisateur<?php echo $total_users > 1 ? 's' : ''; ?> trouvé<?php echo $total_users > 1 ? 's' : ''; ?>
                </p>
                <p style="color: #666;">
                    <i class="fas fa-eye"></i> Page <?php echo $page; ?> sur <?php echo $total_pages; ?>
                </p>
            </div>

            <!-- Tableau des utilisateurs -->
            <?php if (empty($users)): ?>
                <div style="background: white; padding: 3rem; text-align: center; border-radius: 10px; box-shadow: var(--shadow);">
                    <i class="fas fa-users-slash" style="font-size: 4rem; color: #ccc; margin-bottom: 1rem;"></i>
                    <h3>Aucun utilisateur trouvé</h3>
                    <p style="color: #666;">Essayez de modifier vos filtres de recherche.</p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="admin-table" style="min-width: 1000px;">
                        <thead>
                            <tr>
                                <th style="width: 50px;">ID</th>
                                <th style="width: 60px;"></th>
                                <th>Utilisateur</th>
                                <th>Email</th>
                                <th>Téléphone</th>
                                <th>Rôle</th>
                                <th>Inscription</th>
                                <th style="width: 100px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td><strong>#<?php echo $user['id']; ?></strong></td>
                                <td>
                                    <div class="user-avatar">
                                        <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                                    </div>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                                    <br>
                                    <small style="color: #666;"><?php echo htmlspecialchars($user['full_name'] ?? 'Non renseigné'); ?></small>
                                </td>
                                <td>
                                    <i class="fas fa-envelope" style="color: #666; margin-right: 0.3rem;"></i>
                                    <?php echo htmlspecialchars($user['email']); ?>
                                </td>
                                <td>
                                    <?php if (!empty($user['phone'])): ?>
                                        <i class="fas fa-phone" style="color: #666; margin-right: 0.3rem;"></i>
                                        <?php echo htmlspecialchars($user['phone']); ?>
                                    <?php else: ?>
                                        <span style="color: #999;">Non renseigné</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'admin'): ?>
                                        <span class="role-badge" style="background: #dc3545; color: white;">
                                            <i class="fas fa-crown"></i> Administrateur
                                        </span>
                                    <?php else: ?>
                                        <span class="role-badge" style="background: #28a745; color: white;">
                                            <i class="fas fa-user"></i> Utilisateur
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <i class="far fa-calendar-alt" style="color: #666; margin-right: 0.3rem;"></i>
                                    <?php echo date('d/m/Y', strtotime($user['created_at'])); ?>
                                    <br>
                                    <small style="color: #999;"><?php echo date('H:i', strtotime($user['created_at'])); ?></small>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 0.3rem;">
                                        <button class="btn" onclick="viewUser(<?php echo $user['id']; ?>)" style="padding: 0.3rem 0.8rem; background: transparent; border: 1px solid var(--primary-blue); color: var(--primary-blue);" title="Voir détails">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                        <button class="btn" onclick="toggleRole(<?php echo $user['id']; ?>, '<?php echo $user['role']; ?>')" style="padding: 0.3rem 0.8rem; background: transparent; border: 1px solid #ffc107; color: #ffc107;" title="Changer rôle">
                                            <i class="fas fa-exchange-alt"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    <?php endif; ?>
                    
                    <?php
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    
                    if ($start > 1) {
                        echo '<a href="' . $base_url . 'page=1">1</a>';
                        if ($start > 2) {
                            echo '<span>...</span>';
                        }
                    }
                    
                    for ($i = $start; $i <= $end; $i++): 
                    ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $i; ?>" <?php echo $i == $page ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($end < $total_pages): ?>
                        <?php if ($end < $total_pages - 1) {
                            echo '<span>...</span>';
                        } ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $total_pages; ?>">
                            <?php echo $total_pages; ?>
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
    function viewUser(userId) {
        window.location.href = 'user_details.php?id=' + userId;
    }
    
    function toggleRole(userId, currentRole) {
        const newRole = currentRole === 'admin' ? 'user' : 'admin';
        const action = currentRole === 'admin' ? 'rétrograder' : 'promouvoir';
        
        if (confirm(`Êtes-vous sûr de vouloir ${action} cet utilisateur ?`)) {
            fetch('ajax/update_user_role.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'user_id=' + userId + '&role=' + newRole
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Erreur lors de la mise à jour du rôle');
                }
            });
        }
    }
    </script>
</body>
</html>