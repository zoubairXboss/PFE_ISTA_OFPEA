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

// Marquer un message comme lu
if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $stmt = $pdo->prepare("UPDATE contacts SET status = 'read' WHERE id = ?");
    $stmt->execute([$_GET['mark_read']]);
    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Message marqué comme lu'];
    header('Location: contacts.php');
    exit;
}

// Marquer comme traité
if (isset($_GET['mark_replied']) && is_numeric($_GET['mark_replied'])) {
    $stmt = $pdo->prepare("UPDATE contacts SET status = 'replied' WHERE id = ?");
    $stmt->execute([$_GET['mark_replied']]);
    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Message marqué comme traité'];
    header('Location: contacts.php');
    exit;
}

// Supprimer un message
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM contacts WHERE id = ?");
        $stmt->execute([$_GET['delete']]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Message supprimé avec succès'];
    } catch (Exception $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Erreur lors de la suppression'];
    }
    header('Location: contacts.php');
    exit;
}

// Voir les détails d'un message
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    // Marquer automatiquement comme lu quand on voit les détails
    $stmt = $pdo->prepare("UPDATE contacts SET status = 'read' WHERE id = ? AND status = 'new'");
    $stmt->execute([$_GET['view']]);
    
    // Récupérer les détails du message
    $stmt = $pdo->prepare("
        SELECT c.*, u.username, u.email as user_email, u.full_name 
        FROM contacts c 
        LEFT JOIN users u ON c.user_id = u.id 
        WHERE c.id = ?
    ");
    $stmt->execute([$_GET['view']]);
    $message_details = $stmt->fetch();
    
    if (!$message_details) {
        header('Location: contacts.php');
        exit;
    }
}

// Filtres
$where = [];
$params = [];

if (!empty($_GET['status'])) {
    $where[] = "c.status = ?";
    $params[] = $_GET['status'];
}

if (!empty($_GET['search'])) {
    $where[] = "(c.name LIKE ? OR c.email LIKE ? OR c.subject LIKE ? OR c.message LIKE ?)";
    $search_term = '%' . $_GET['search'] . '%';
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

// Construction de la clause WHERE
$where_clause = "";
if (!empty($where)) {
    $where_clause = " WHERE " . implode(" AND ", $where);
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Compter le total avec filtres
$count_sql = "SELECT COUNT(*) FROM contacts c" . $where_clause;
$count_stmt = $pdo->prepare($count_sql);
foreach ($params as $index => $value) {
    $count_stmt->bindValue($index + 1, $value);
}
$count_stmt->execute();
$totalMessages = $count_stmt->fetchColumn();
$totalPages = ceil($totalMessages / $limit);

// Récupérer les messages avec filtres
$sql = "
    SELECT c.*, u.username 
    FROM contacts c 
    LEFT JOIN users u ON c.user_id = u.id 
    " . $where_clause . "
    ORDER BY 
        CASE c.status 
            WHEN 'new' THEN 1 
            WHEN 'read' THEN 2 
            WHEN 'replied' THEN 3 
        END,
        c.created_at DESC 
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($sql);

$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index, $value);
    $param_index++;
}
$stmt->bindValue($param_index, (int)$limit, PDO::PARAM_INT);
$param_index++;
$stmt->bindValue($param_index, (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$messages = $stmt->fetchAll();

// Statistiques - CORRIGÉ (avec backticks autour de "read")
$stats = [];
$stats_sql = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) as new,
        SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) as `read`,
        SUM(CASE WHEN status = 'replied' THEN 1 ELSE 0 END) as replied
    FROM contacts
";
$stats_stmt = $pdo->query($stats_sql);
$stats = $stats_stmt->fetch();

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
    <title>Gestion des contacts - Administration</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Variables */
        :root {
            --new-color: #28a745;
            --read-color: #ffc107;
            --replied-color: #17a2b8;
        }
        
        /* Statistiques */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }
        
        .stat-icon.new {
            background: rgba(40, 167, 69, 0.1);
            color: var(--new-color);
        }
        
        .stat-icon.read {
            background: rgba(255, 193, 7, 0.1);
            color: var(--read-color);
        }
        
        .stat-icon.replied {
            background: rgba(23, 162, 184, 0.1);
            color: var(--replied-color);
        }
        
        .stat-icon.total {
            background: rgba(0, 81, 186, 0.1);
            color: var(--primary-blue);
        }
        
        .stat-content h3 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: bold;
        }
        
        .stat-content p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Filtres */
        .filters-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }
        
        .filters-form {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 0.3rem;
            font-weight: 600;
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Badges de statut */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.4rem 1rem;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .status-new {
            background: rgba(40, 167, 69, 0.15);
            color: var(--new-color);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }
        
        .status-read {
            background: rgba(255, 193, 7, 0.15);
            color: #856404;
            border: 1px solid rgba(255, 193, 7, 0.3);
        }
        
        .status-replied {
            background: rgba(23, 162, 184, 0.15);
            color: #0c5460;
            border: 1px solid rgba(23, 162, 184, 0.3);
        }
        
        /* Tableau */
        .table-container {
            background: white;
            border-radius: 15px;
            box-shadow: var(--shadow);
            overflow-x: auto;
        }
        
        .admin-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .admin-table th {
            background: var(--primary-blue);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .admin-table td {
            padding: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .admin-table tr:hover {
            background: #f8f9fa;
        }
        
        .admin-table tr.new-message {
            background: rgba(40, 167, 69, 0.05);
            font-weight: 500;
        }
        
        .admin-table tr.new-message:hover {
            background: rgba(40, 167, 69, 0.1);
        }
        
        .message-preview {
            max-width: 250px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: #666;
        }
        
        /* Actions */
        .action-buttons {
            display: flex;
            gap: 0.3rem;
            flex-wrap: wrap;
        }
        
        .btn-icon {
            width: 32px;
            height: 32px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
        }
        
        .btn-icon:hover {
            transform: translateY(-2px);
        }
        
        .btn-view {
            background: var(--primary-blue);
        }
        
        .btn-read {
            background: var(--read-color);
            color: #333;
        }
        
        .btn-reply {
            background: var(--replied-color);
        }
        
        .btn-delete {
            background: #dc3545;
        }
        
        /* Message flash */
        .flash-message {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            animation: slideDown 0.3s ease;
        }
        
        .flash-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .flash-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Modal de détails améliorée */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            overflow-y: auto;
        }
        
        .modal-content {
            background: white;
            max-width: 700px;
            width: 90%;
            margin: 30px auto;
            padding: 2rem;
            border-radius: 15px;
            position: relative;
            animation: modalSlide 0.3s ease;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        @keyframes modalSlide {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .modal-close {
            position: absolute;
            top: 15px;
            right: 20px;
            font-size: 1.5rem;
            cursor: pointer;
            color: #666;
            z-index: 10;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #f8f9fa;
            transition: all 0.2s;
        }
        
        .modal-close:hover {
            background: #e9ecef;
            color: #333;
        }
        
        .modal-header {
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f0f0f0;
            position: sticky;
            top: 0;
            background: white;
            z-index: 5;
        }
        
        .modal-header h2 {
            margin: 0;
            padding-right: 30px;
        }
        
        .modal-body {
            margin-bottom: 1.5rem;
        }
        
        .message-meta {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .meta-item {
            display: flex;
            flex-direction: column;
        }
        
        .meta-label {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 0.2rem;
        }
        
        .meta-value {
            font-weight: 600;
            color: #333;
            word-break: break-word;
        }
        
        .message-full {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 8px;
            line-height: 1.8;
            white-space: pre-wrap;
            word-wrap: break-word;
            overflow-wrap: break-word;
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #e0e0e0;
            font-size: 0.95rem;
        }
        
        .message-full p {
            margin: 0 0 1rem 0;
        }
        
        .message-full p:last-child {
            margin-bottom: 0;
        }
        
        .modal-footer {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid #eee;
            position: sticky;
            bottom: 0;
            background: white;
            z-index: 5;
        }
        
        /* Pagination */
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
            transition: all 0.2s;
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
        
        /* Barre de défilement personnalisée */
        .message-full::-webkit-scrollbar {
            width: 8px;
        }
        
        .message-full::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        .message-full::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 4px;
        }
        
        .message-full::-webkit-scrollbar-thumb:hover {
            background: #003d8a;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .filters-form {
                flex-direction: column;
            }
            
            .filter-group {
                width: 100%;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .modal-content {
                width: 95%;
                margin: 10px auto;
                padding: 1rem;
            }
            
            .message-meta {
                grid-template-columns: 1fr;
            }
            
            .message-full {
                max-height: 300px;
            }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar -->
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
            <a href="users.php">
                <i class="fas fa-users" style="margin-right: 0.8rem; width: 20px;"></i> Utilisateurs
            </a>
            <a href="contacts.php" class="active">
                <i class="fas fa-envelope" style="margin-right: 0.8rem; width: 20px;"></i> Contacts
                <?php if ($stats['new'] > 0): ?>
                    <span style="background: #dc3545; color: white; padding: 0.2rem 0.5rem; border-radius: 50px; font-size: 0.7rem; margin-left: 0.5rem;">
                        <?php echo $stats['new']; ?> nouveau(x)
                    </span>
                <?php endif; ?>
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
                    <i class="fas fa-envelope" style="color: var(--primary-blue);"></i>
                    Messages de contact
                </h1>
                <?php if ($stats['new'] > 0): ?>
                    <span style="background: #28a745; color: white; padding: 0.5rem 1rem; border-radius: 50px;">
                        <i class="fas fa-envelope"></i>
                        <?php echo $stats['new']; ?> message<?php echo $stats['new'] > 1 ? 's' : ''; ?> non lu<?php echo $stats['new'] > 1 ? 's' : ''; ?>
                    </span>
                <?php endif; ?>
            </div>
            
            <!-- Message flash -->
            <?php if ($flash): ?>
                <div class="flash-message flash-<?php echo $flash['type']; ?>">
                    <i class="fas <?php echo $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <?php echo $flash['message']; ?>
                </div>
            <?php endif; ?>

            <!-- Statistiques -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon total">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['total']; ?></h3>
                        <p>Total messages</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon new">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['new']; ?></h3>
                        <p>Nouveaux</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon read">
                        <i class="fas fa-check"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['read']; ?></h3>
                        <p>Lus</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon replied">
                        <i class="fas fa-reply"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['replied']; ?></h3>
                        <p>Traités</p>
                    </div>
                </div>
            </div>

            <!-- Filtres -->
            <div class="filters-section">
                <form method="GET" class="filters-form">
                    <div class="filter-group">
                        <label for="search">
                            <i class="fas fa-search"></i> Rechercher
                        </label>
                        <input type="text" name="search" id="search" class="form-control" 
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                               placeholder="Nom, email, sujet, message...">
                    </div>
                    
                    <div class="filter-group">
                        <label for="status">
                            <i class="fas fa-filter"></i> Statut
                        </label>
                        <select name="status" id="status" class="form-control">
                            <option value="">Tous les statuts</option>
                            <option value="new" <?php echo (isset($_GET['status']) && $_GET['status'] == 'new') ? 'selected' : ''; ?>>Nouveaux</option>
                            <option value="read" <?php echo (isset($_GET['status']) && $_GET['status'] == 'read') ? 'selected' : ''; ?>>Lus</option>
                            <option value="replied" <?php echo (isset($_GET['status']) && $_GET['status'] == 'replied') ? 'selected' : ''; ?>>Traités</option>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 0.5rem;">
                        <button type="submit" class="btn">
                            <i class="fas fa-filter"></i> Filtrer
                        </button>
                        <?php if (!empty($_GET)): ?>
                            <a href="contacts.php" class="btn" style="background: #6c757d;">
                                <i class="fas fa-times"></i> Réinitialiser
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Informations sur les résultats -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <p style="color: #666;">
                    <i class="fas fa-envelope"></i> <?php echo $totalMessages; ?> message<?php echo $totalMessages > 1 ? 's' : ''; ?> trouvé<?php echo $totalMessages > 1 ? 's' : ''; ?>
                </p>
                <p style="color: #666;">
                    <i class="fas fa-eye"></i> Page <?php echo $page; ?> sur <?php echo $totalPages; ?>
                </p>
            </div>

            <!-- Tableau des messages -->
            <?php if (empty($messages)): ?>
                <div style="background: white; padding: 3rem; text-align: center; border-radius: 15px; box-shadow: var(--shadow);">
                    <i class="fas fa-envelope-open" style="font-size: 4rem; color: #ccc; margin-bottom: 1rem;"></i>
                    <h3>Aucun message trouvé</h3>
                    <p style="color: #666;">Essayez de modifier vos filtres de recherche.</p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>Nom</th>
                                <th>Email</th>
                                <th>Sujet</th>
                                <th>Message</th>
                                <th>Statut</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($messages as $msg): ?>
                            <tr class="<?php echo $msg['status'] === 'new' ? 'new-message' : ''; ?>">
                                <td><strong>#<?php echo $msg['id']; ?></strong></td>
                                <td>
                                    <?php echo date('d/m/Y', strtotime($msg['created_at'])); ?>
                                    <br>
                                    <small style="color: #999;"><?php echo date('H:i', strtotime($msg['created_at'])); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($msg['name']); ?></strong>
                                    <?php if ($msg['username']): ?>
                                        <br>
                                        <small style="color: #666;">
                                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($msg['username']); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="mailto:<?php echo $msg['email']; ?>" style="color: var(--primary-blue); text-decoration: none;">
                                        <?php echo htmlspecialchars($msg['email']); ?>
                                    </a>
                                </td>
                                <td>
                                    <span style="font-weight: 500;"><?php echo htmlspecialchars($msg['subject']); ?></span>
                                </td>
                                <td class="message-preview" title="<?php echo htmlspecialchars($msg['message']); ?>">
                                    <?php echo htmlspecialchars(substr($msg['message'], 0, 80)) . (strlen($msg['message']) > 80 ? '...' : ''); ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $msg['status']; ?>">
                                        <?php if ($msg['status'] === 'new'): ?>
                                            <i class="fas fa-envelope"></i>
                                        <?php elseif ($msg['status'] === 'read'): ?>
                                            <i class="fas fa-check"></i>
                                        <?php else: ?>
                                            <i class="fas fa-reply"></i>
                                        <?php endif; ?>
                                        <?php
                                        $status_text = [
                                            'new' => 'Nouveau',
                                            'read' => 'Lu',
                                            'replied' => 'Traité'
                                        ];
                                        echo $status_text[$msg['status']];
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="?view=<?php echo $msg['id']; ?>" class="btn-icon btn-view" title="Voir détails">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <?php if ($msg['status'] === 'new'): ?>
                                            <a href="?mark_read=<?php echo $msg['id']; ?>" class="btn-icon btn-read" title="Marquer comme lu">
                                                <i class="fas fa-check"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($msg['status'] !== 'replied'): ?>
                                            <a href="?mark_replied=<?php echo $msg['id']; ?>" class="btn-icon btn-reply" title="Marquer comme traité">
                                                <i class="fas fa-reply"></i>
                                            </a>
                                        <?php endif; ?>
                                        <a href="?delete=<?php echo $msg['id']; ?>" class="btn-icon btn-delete" onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce message ?')" title="Supprimer">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    <?php endif; ?>
                    
                    <?php
                    $start = max(1, $page - 2);
                    $end = min($totalPages, $page + 2);
                    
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
                    
                    <?php if ($end < $totalPages): ?>
                        <?php if ($end < $totalPages - 1): ?>
                            <span>...</span>
                        <?php endif; ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $totalPages; ?>">
                            <?php echo $totalPages; ?>
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal de détails du message améliorée -->
    <?php if (isset($message_details)): ?>
    <div id="detailsModal" class="modal" style="display: block;">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal()">&times;</span>
            
            <div class="modal-header">
                <h2 style="color: var(--primary-blue);">
                    <i class="fas fa-envelope"></i>
                    Détails du message #<?php echo $message_details['id']; ?>
                </h2>
            </div>
            
            <div class="modal-body">
                <div class="message-meta">
                    <div class="meta-item">
                        <span class="meta-label">Nom</span>
                        <span class="meta-value"><?php echo htmlspecialchars($message_details['name']); ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Email</span>
                        <span class="meta-value">
                            <a href="mailto:<?php echo $message_details['email']; ?>" style="color: var(--primary-blue); text-decoration: none;">
                                <?php echo htmlspecialchars($message_details['email']); ?>
                            </a>
                        </span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Date</span>
                        <span class="meta-value"><?php echo date('d/m/Y H:i', strtotime($message_details['created_at'])); ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Sujet</span>
                        <span class="meta-value"><?php echo htmlspecialchars($message_details['subject']); ?></span>
                    </div>
                    <?php if ($message_details['username']): ?>
                    <div class="meta-item">
                        <span class="meta-label">Utilisateur</span>
                        <span class="meta-value"><?php echo htmlspecialchars($message_details['username']); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="meta-item">
                        <span class="meta-label">IP</span>
                        <span class="meta-value"><?php echo $message_details['ip_address'] ?: 'Non enregistrée'; ?></span>
                    </div>
                </div>
                
                <div class="message-full">
                    <?php 
                    // Formater le message avec des paragraphes
                    $formatted_message = nl2br(htmlspecialchars($message_details['message']));
                    // Diviser en paragraphes
                    $paragraphs = explode("\n\n", $message_details['message']);
                    foreach ($paragraphs as $paragraph) {
                        $paragraph = trim($paragraph);
                        if (!empty($paragraph)) {
                            echo '<p>' . nl2br(htmlspecialchars($paragraph)) . '</p>';
                        }
                    }
                    ?>
                </div>
            </div>
            
            <div class="modal-footer">
                <a href="?mark_replied=<?php echo $message_details['id']; ?>" class="btn" style="background: var(--replied-color);">
                    <i class="fas fa-reply"></i> Marquer comme traité
                </a>
                <a href="contacts.php" class="btn" style="background: #6c757d;">
                    <i class="fas fa-times"></i> Fermer
                </a>
            </div>
        </div>
    </div>
    
    <script>
    function closeModal() {
        document.getElementById('detailsModal').style.display = 'none';
        window.location.href = 'contacts.php';
    }
    
    // Fermer avec la touche Echap
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeModal();
        }
    });
    
    // Fermer en cliquant en dehors
    window.onclick = function(event) {
        const modal = document.getElementById('detailsModal');
        if (event.target === modal) {
            closeModal();
        }
    };
    </script>
    <?php endif; ?>
</body>
</html>