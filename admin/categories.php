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

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add':
                    $name = trim($_POST['name']);
                    $description = trim($_POST['description']);
                    
                    if (empty($name) || empty($description)) {
                        throw new Exception('Tous les champs sont requis');
                    }
                    
                    $image = 'default-category.jpg';
                    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        // Vérifier la taille du fichier (2MB max)
                        $max_size = 2 * 1024 * 1024; // 2MB en bytes
                        if ($_FILES['image']['size'] > $max_size) {
                            throw new Exception('L\'image ne doit pas dépasser 2MB');
                        }
                        
                        $upload_dir = '../assets/images/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        
                        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                        $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                        
                        if (in_array($extension, $allowed)) {
                            $image = 'cat_' . time() . '_' . uniqid() . '.' . $extension;
                            $temp_path = $_FILES['image']['tmp_name'];
                            $final_path = $upload_dir . $image;
                            
                            // Upload simple sans compression
                            move_uploaded_file($temp_path, $final_path);
                        } else {
                            throw new Exception('Format d\'image non supporté. Utilisez JPG, PNG, WEBP ou GIF');
                        }
                    }
                    
                    $stmt = $pdo->prepare("INSERT INTO categories (name, description, image) VALUES (?, ?, ?)");
                    $stmt->execute([$name, $description, $image]);
                    
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Catégorie ajoutée avec succès'];
                    break;
                    
                case 'edit':
                    $id = $_POST['id'];
                    $name = trim($_POST['name']);
                    $description = trim($_POST['description']);
                    
                    if (empty($name) || empty($description)) {
                        throw new Exception('Tous les champs sont requis');
                    }
                    
                    $sql = "UPDATE categories SET name=?, description=?";
                    $params = [$name, $description];
                    
                    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        // Vérifier la taille du fichier (2MB max)
                        $max_size = 2 * 1024 * 1024; // 2MB en bytes
                        if ($_FILES['image']['size'] > $max_size) {
                            throw new Exception('L\'image ne doit pas dépasser 2MB');
                        }
                        
                        $upload_dir = '../assets/images/';
                        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                        $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                        
                        if (in_array($extension, $allowed)) {
                            if (isset($_POST['old_image']) && $_POST['old_image'] != 'default-category.jpg') {
                                $old_image_path = $upload_dir . $_POST['old_image'];
                                if (file_exists($old_image_path)) {
                                    unlink($old_image_path);
                                }
                            }
                            
                            $image = 'cat_' . time() . '_' . uniqid() . '.' . $extension;
                            $temp_path = $_FILES['image']['tmp_name'];
                            $final_path = $upload_dir . $image;
                            
                            // Upload simple sans compression
                            move_uploaded_file($temp_path, $final_path);
                            
                            $sql .= ", image=?";
                            $params[] = $image;
                        } else {
                            throw new Exception('Format d\'image non supporté. Utilisez JPG, PNG, WEBP ou GIF');
                        }
                    } else {
                        $sql .= ", image=?";
                        $params[] = $_POST['current_image'] ?? 'default-category.jpg';
                    }
                    
                    $sql .= " WHERE id=?";
                    $params[] = $id;
                    
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Catégorie modifiée avec succès'];
                    break;
                    
                case 'delete':
                    $id = $_POST['id'];
                    
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
                    $stmt->execute([$id]);
                    $count = $stmt->fetchColumn();
                    
                    if ($count > 0) {
                        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Impossible de supprimer : cette catégorie contient des produits'];
                    } else {
                        $stmt = $pdo->prepare("SELECT image FROM categories WHERE id = ?");
                        $stmt->execute([$id]);
                        $category = $stmt->fetch();
                        
                        if ($category && $category['image'] != 'default-category.jpg') {
                            $image_path = '../assets/images/' . $category['image'];
                            if (file_exists($image_path)) {
                                unlink($image_path);
                            }
                        }
                        
                        $stmt = $pdo->prepare("DELETE FROM categories WHERE id=?");
                        $stmt->execute([$id]);
                        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Catégorie supprimée avec succès'];
                    }
                    break;
            }
        }
    } catch (Exception $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $e->getMessage()];
    }
    
    header('Location: categories.php');
    exit;
}

// Filtres
$where = [];
$params = [];

if (!empty($_GET['search'])) {
    $where[] = "(name LIKE ? OR description LIKE ?)";
    $search_term = '%' . $_GET['search'] . '%';
    $params[] = $search_term;
    $params[] = $search_term;
}

$where_clause = "";
if (!empty($where)) {
    $where_clause = " WHERE " . implode(" AND ", $where);
}

// Pagination optimisée
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Compter le total
$count_sql = "SELECT COUNT(*) FROM categories" . $where_clause;
$count_stmt = $pdo->prepare($count_sql);
if (!empty($params)) {
    foreach ($params as $index => $value) {
        $count_stmt->bindValue($index + 1, $value);
    }
}
$count_stmt->execute();
$totalCategories = $count_stmt->fetchColumn();
$totalPages = max(1, ceil($totalCategories / $limit));

// Récupérer les catégories
$sql = "SELECT * FROM categories" . $where_clause . " ORDER BY name LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);

$param_index = 1;
if (!empty($params)) {
    foreach ($params as $value) {
        $stmt->bindValue($param_index, $value);
        $param_index++;
    }
}
$stmt->bindValue($param_index, (int)$limit, PDO::PARAM_INT);
$param_index++;
$stmt->bindValue($param_index, (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$categories = $stmt->fetchAll();

// Statistiques simples (sans cache)
$totalProducts = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();

// Construction URL pour pagination
$query_params = $_GET;
unset($query_params['page']);
$base_url = '?' . http_build_query($query_params);
$base_url = $base_url ? $base_url . '&' : '?';

// Calculer les pages à afficher
$max_visible_pages = 5;
$start_page = max(1, min($page - floor($max_visible_pages / 2), $totalPages - $max_visible_pages + 1));
$end_page = min($totalPages, $start_page + $max_visible_pages - 1);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des catégories - Administration OFPEA</title>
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
        .stats-card {
            transition: transform 0.2s ease;
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: var(--shadow);
        }
        .stats-card:hover {
            transform: translateY(-3px);
        }
        .filter-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }
        .table-container {
            background: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            overflow-x: auto;
        }
        .pagination {
            display: flex;
            gap: 0.3rem;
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
            font-size: 0.9rem;
            min-width: 40px;
            text-align: center;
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
        .category-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 5px;
            background: #f5f5f5;
        }
        .action-buttons {
            display: flex;
            gap: 0.3rem;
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
        }
        .btn-edit {
            background: #ffc107;
            color: #333;
        }
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        .btn-icon:hover {
            transform: translateY(-2px);
        }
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
            max-width: 500px;
            margin: 50px auto;
            padding: 2rem;
            border-radius: 10px;
            position: relative;
        }
        .modal-close {
            position: absolute;
            top: 15px;
            right: 20px;
            font-size: 1.5rem;
            cursor: pointer;
            color: #666;
        }
        .image-preview {
            max-width: 100px;
            max-height: 100px;
            border-radius: 5px;
            margin-top: 0.5rem;
        }
        .file-info {
            font-size: 0.8rem;
            color: #666;
            margin-top: 0.3rem;
        }
        .error-message {
            color: #dc3545;
            font-size: 0.85rem;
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
            <a href="categories.php" class="active">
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

        <!-- Contenu principal - SCROLLABLE -->
        <div class="admin-content">
            <!-- En-tête -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
                <h1 style="font-size: 1.8rem;">
                    <i class="fas fa-tags" style="color: var(--primary-blue);"></i> 
                    Gestion des catégories
                </h1>
                <button class="btn" onclick="openModal('addModal')">
                    <i class="fas fa-plus"></i> Nouvelle catégorie
                </button>
            </div>
            
            <!-- Message flash -->
            <?php if ($flash): ?>
            <div style="padding: 1rem; margin-bottom: 1.5rem; border-radius: 6px; background: <?php echo $flash['type'] === 'success' ? '#d4edda' : '#f8d7da'; ?>; color: <?php echo $flash['type'] === 'success' ? '#155724' : '#721c24'; ?>;">
                <i class="fas <?php echo $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $flash['message']; ?>
            </div>
            <?php endif; ?>

            <!-- Statistiques -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                <div class="stats-card">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <i class="fas fa-tags" style="font-size: 2rem; color: var(--primary-blue);"></i>
                        <div>
                            <small style="color: #666;">Total</small>
                            <h3 style="margin: 0;"><?php echo $totalCategories; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="stats-card">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <i class="fas fa-box" style="font-size: 2rem; color: #28a745;"></i>
                        <div>
                            <small style="color: #666;">Produits</small>
                            <h3 style="margin: 0;"><?php echo $totalProducts; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="stats-card">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <i class="fas fa-file-image" style="font-size: 2rem; color: #ffc107;"></i>
                        <div>
                            <small style="color: #666;">Pages</small>
                            <h3 style="margin: 0;"><?php echo $totalPages; ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtres -->
            <div class="filter-section">
                <form method="GET" style="display: flex; gap: 1rem; flex-wrap: wrap;">
                    <div style="flex: 1;">
                        <input type="text" name="search" class="form-control" 
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                               placeholder="Rechercher...">
                    </div>
                    <button type="submit" class="btn">
                        <i class="fas fa-search"></i> Filtrer
                    </button>
                    <?php if (!empty($_GET)): ?>
                    <a href="categories.php" class="btn" style="background: #6c757d;">
                        <i class="fas fa-times"></i> Réinitialiser
                    </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Résultats -->
            <?php if (empty($categories)): ?>
                <div style="text-align: center; padding: 3rem;">
                    <i class="fas fa-tags" style="font-size: 4rem; color: #ccc;"></i>
                    <h3>Aucune catégorie</h3>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Image</th>
                                <th>Nom</th>
                                <th>Description</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $category): ?>
                            <tr>
                                <td>#<?php echo $category['id']; ?></td>
                                <td>
                                    <img src="../assets/images/<?php echo $category['image']; ?>" 
                                         alt="<?php echo htmlspecialchars($category['name']); ?>"
                                         class="category-image"
                                         loading="lazy"
                                         onerror="this.src='../assets/images/default-category.jpg'">
                                </td>
                                <td><?php echo htmlspecialchars($category['name']); ?></td>
                                <td><?php echo htmlspecialchars(substr($category['description'], 0, 50)) . '...'; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon btn-edit" onclick='editCategory(<?php echo json_encode($category, JSON_HEX_APOS); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Supprimer ?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $category['id']; ?>">
                                            <button type="submit" class="btn-icon btn-delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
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
                    <!-- Première page -->
                    <?php if ($page > 1): ?>
                        <a href="<?php echo $base_url; ?>page=1" title="Première page"><i class="fas fa-angle-double-left"></i></a>
                    <?php endif; ?>
                    
                    <!-- Page précédente -->
                    <?php if ($page > 1): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>" title="Page précédente"><i class="fas fa-angle-left"></i></a>
                    <?php endif; ?>
                    
                    <!-- Pages -->
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $i; ?>" <?php echo $i == $page ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <!-- Page suivante -->
                    <?php if ($page < $totalPages): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>" title="Page suivante"><i class="fas fa-angle-right"></i></a>
                    <?php endif; ?>
                    
                    <!-- Dernière page -->
                    <?php if ($page < $totalPages): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $totalPages; ?>" title="Dernière page"><i class="fas fa-angle-double-right"></i></a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Ajout -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('addModal')">&times;</span>
            <h2>Ajouter une catégorie</h2>
            <form method="POST" enctype="multipart/form-data" id="addForm">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label>Nom</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="3" required></textarea>
                </div>
                <div class="form-group">
                    <label>Image <small style="color: #666;">(max 2MB)</small></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" class="form-control" id="addImageInput">
                    <div class="file-info">Formats acceptés: JPG, PNG, WEBP, GIF - Taille max: 2MB</div>
                    <div id="addImagePreview"></div>
                    <div id="addImageError" class="error-message"></div>
                </div>
                <div style="display: flex; gap: 1rem; justify-content: flex-end;">
                    <button type="button" class="btn" onclick="closeModal('addModal')">Annuler</button>
                    <button type="submit" class="btn" id="addSubmitBtn">Ajouter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Modification -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('editModal')">&times;</span>
            <h2>Modifier la catégorie</h2>
            <form method="POST" enctype="multipart/form-data" id="editForm">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <input type="hidden" name="current_image" id="edit_current_image">
                <input type="hidden" name="old_image" id="edit_old_image">
                <div class="form-group">
                    <label>Nom</label>
                    <input type="text" name="name" id="edit_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="edit_description" class="form-control" rows="3" required></textarea>
                </div>
                <div class="form-group">
                    <label>Nouvelle image <small style="color: #666;">(max 2MB, optionnel)</small></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" class="form-control" id="editImageInput">
                    <div class="file-info">Formats acceptés: JPG, PNG, WEBP, GIF - Taille max: 2MB</div>
                    <div id="editImagePreview"></div>
                    <div id="editImageError" class="error-message"></div>
                </div>
                <div style="display: flex; gap: 1rem; justify-content: flex-end;">
                    <button type="button" class="btn" onclick="closeModal('editModal')">Annuler</button>
                    <button type="submit" class="btn" id="editSubmitBtn">Modifier</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function openModal(id) {
        document.getElementById(id).style.display = 'block';
        document.body.style.overflow = 'hidden';
    }
    
    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
        document.body.style.overflow = '';
    }
    
    function editCategory(category) {
        document.getElementById('edit_id').value = category.id;
        document.getElementById('edit_name').value = category.name;
        document.getElementById('edit_description').value = category.description;
        document.getElementById('edit_current_image').value = category.image;
        document.getElementById('edit_old_image').value = category.image;
        openModal('editModal');
    }
    
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
            document.body.style.overflow = '';
        }
    };
    
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal').forEach(modal => {
                if (modal.style.display === 'block') {
                    modal.style.display = 'none';
                    document.body.style.overflow = '';
                }
            });
        }
    });
    
    // Validation de la taille des images
    function validateImageSize(file, maxSizeMB = 2) {
        const maxSizeBytes = maxSizeMB * 1024 * 1024;
        return file.size <= maxSizeBytes;
    }
    
    // Preview et validation pour l'ajout
    document.getElementById('addImageInput')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        const errorDiv = document.getElementById('addImageError');
        const previewDiv = document.getElementById('addImagePreview');
        const submitBtn = document.getElementById('addSubmitBtn');
        
        if (file) {
            if (!validateImageSize(file, 2)) {
                errorDiv.textContent = 'L\'image ne doit pas dépasser 2MB';
                previewDiv.innerHTML = '';
                this.value = ''; // Effacer le fichier
                if (submitBtn) submitBtn.disabled = true;
                return;
            }
            
            errorDiv.textContent = '';
            if (submitBtn) submitBtn.disabled = false;
            
            const reader = new FileReader();
            reader.onload = function(e) {
                previewDiv.innerHTML = `<img src="${e.target.result}" class="image-preview">`;
            };
            reader.readAsDataURL(file);
        } else {
            previewDiv.innerHTML = '';
            errorDiv.textContent = '';
            if (submitBtn) submitBtn.disabled = false;
        }
    });
    
    // Preview et validation pour la modification
    document.getElementById('editImageInput')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        const errorDiv = document.getElementById('editImageError');
        const previewDiv = document.getElementById('editImagePreview');
        const submitBtn = document.getElementById('editSubmitBtn');
        
        if (file) {
            if (!validateImageSize(file, 2)) {
                errorDiv.textContent = 'L\'image ne doit pas dépasser 2MB';
                previewDiv.innerHTML = '';
                this.value = ''; // Effacer le fichier
                if (submitBtn) submitBtn.disabled = true;
                return;
            }
            
            errorDiv.textContent = '';
            if (submitBtn) submitBtn.disabled = false;
            
            const reader = new FileReader();
            reader.onload = function(e) {
                previewDiv.innerHTML = `<img src="${e.target.result}" class="image-preview">`;
            };
            reader.readAsDataURL(file);
        } else {
            previewDiv.innerHTML = '';
            errorDiv.textContent = '';
            if (submitBtn) submitBtn.disabled = false;
        }
    });
    </script>
</body>
</html>