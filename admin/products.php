<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Traitement des actions avec messages flash
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add':
                    $name = $_POST['name'];
                    $category_id = $_POST['category_id'];
                    $description = $_POST['description'];
                    $price = $_POST['price'];
                    $stock = $_POST['stock'];
                    
                    // Gestion de l'image SIMPLE (sans compression)
                    $image = 'default-product.jpg';
                    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        $upload_dir = '../assets/images/products/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        
                        // Validation de l'image
                        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                        $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                        
                        // Vérifier la taille (2MB max)
                        $max_size = 2 * 1024 * 1024; // 2MB
                        if ($_FILES['image']['size'] > $max_size) {
                            throw new Exception('L\'image ne doit pas dépasser 2MB');
                        }
                        
                        if (in_array($extension, $allowed)) {
                            $image = 'prod_' . time() . '_' . uniqid() . '.' . $extension;
                            $temp_path = $_FILES['image']['tmp_name'];
                            $final_path = $upload_dir . $image;
                            
                            // Upload simple sans compression
                            move_uploaded_file($temp_path, $final_path);
                        } else {
                            throw new Exception('Format d\'image non supporté. Utilisez JPG, PNG, WEBP ou GIF');
                        }
                    }
                    
                    $stmt = $pdo->prepare("INSERT INTO products (name, category_id, description, price, stock, image) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $category_id, $description, $price, $stock, $image]);
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Produit ajouté avec succès'];
                    break;
                    
                case 'edit':
                    $id = $_POST['id'];
                    $name = $_POST['name'];
                    $category_id = $_POST['category_id'];
                    $description = $_POST['description'];
                    $price = $_POST['price'];
                    $stock = $_POST['stock'];
                    
                    $sql = "UPDATE products SET name=?, category_id=?, description=?, price=?, stock=?";
                    $params = [$name, $category_id, $description, $price, $stock];
                    
                    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        $upload_dir = '../assets/images/products/';
                        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                        $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                        
                        // Vérifier la taille (2MB max)
                        $max_size = 2 * 1024 * 1024; // 2MB
                        if ($_FILES['image']['size'] > $max_size) {
                            throw new Exception('L\'image ne doit pas dépasser 2MB');
                        }
                        
                        if (in_array($extension, $allowed)) {
                            // Supprimer l'ancienne image si ce n'est pas l'image par défaut
                            if (isset($_POST['old_image']) && $_POST['old_image'] != 'default-product.jpg') {
                                $old_image_path = $upload_dir . $_POST['old_image'];
                                if (file_exists($old_image_path)) {
                                    unlink($old_image_path);
                                }
                            }
                            
                            $image = 'prod_' . time() . '_' . uniqid() . '.' . $extension;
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
                        // Si pas de nouvelle image, garder l'ancienne
                        $sql .= ", image=?";
                        $params[] = $_POST['current_image'] ?? 'default-product.jpg';
                    }
                    
                    $sql .= " WHERE id=?";
                    $params[] = $id;
                    
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Produit modifié avec succès'];
                    break;
                    
                case 'delete':
                    $id = $_POST['id'];
                    
                    // Récupérer le nom de l'image avant de supprimer
                    $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
                    $stmt->execute([$id]);
                    $product = $stmt->fetch();
                    
                    if ($product && $product['image'] != 'default-product.jpg') {
                        $image_path = '../assets/images/products/' . $product['image'];
                        if (file_exists($image_path)) {
                            unlink($image_path); // Supprimer le fichier image
                        }
                    }
                    
                    $stmt = $pdo->prepare("DELETE FROM products WHERE id=?");
                    $stmt->execute([$id]);
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Produit supprimé avec succès'];
                    break;
            }
        }
    } catch (Exception $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $e->getMessage()];
    }
    
    header('Location: products.php');
    exit;
}

// Filtres de recherche
$where = [];
$params = [];

// Recherche par texte
if (!empty($_GET['search'])) {
    $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $search_term = '%' . $_GET['search'] . '%';
    $params[] = $search_term;
    $params[] = $search_term;
}

// Filtre par catégorie
if (!empty($_GET['category'])) {
    $where[] = "p.category_id = ?";
    $params[] = $_GET['category'];
}

// Filtre par stock
if (!empty($_GET['stock'])) {
    if ($_GET['stock'] == 'in') {
        $where[] = "p.stock > 0";
    } elseif ($_GET['stock'] == 'out') {
        $where[] = "p.stock = 0";
    } elseif ($_GET['stock'] == 'low') {
        $where[] = "p.stock > 0 AND p.stock < 5";
    }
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
$count_sql = "SELECT COUNT(*) FROM products p LEFT JOIN categories c ON p.category_id = c.id" . $where_clause;
$count_stmt = $pdo->prepare($count_sql);
foreach ($params as $index => $value) {
    $count_stmt->bindValue($index + 1, $value);
}
$count_stmt->execute();
$totalProducts = $count_stmt->fetchColumn();
$totalPages = ceil($totalProducts / $limit);

// Récupérer les produits avec filtres
$sql = "
    SELECT p.*, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    " . $where_clause . "
    ORDER BY p.id DESC 
    LIMIT ? OFFSET ?
";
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
$products = $stmt->fetchAll();

// Récupérer les catégories pour les filtres
$stmt = $pdo->query("SELECT * FROM categories ORDER BY name");
$categories = $stmt->fetchAll();

// Message flash
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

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
    <title>Gestion des produits - Administration</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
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
        .admin-flash {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 6px;
            animation: slideIn 0.2s ease;
        }
        
        .admin-flash.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .admin-flash.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .filter-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }
        
        .filter-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: flex-end;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        
        .filter-group label {
            font-weight: 600;
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 0.3rem;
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
            max-width: 550px;
            margin: 30px auto;
            padding: 1.5rem;
            border-radius: 10px;
            position: relative;
            animation: modalSlide 0.2s ease;
        }
        
        @keyframes modalSlide {
            from {
                opacity: 0;
                transform: translateY(-30px);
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
        }
        
        .modal-close:hover {
            color: #333;
        }
        
        .modal h2 {
            margin-bottom: 1.5rem;
            color: var(--primary-blue);
        }
        
        .pagination {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
            margin-top: 2rem;
            flex-wrap: wrap;
        }
        
        .pagination a {
            padding: 0.5rem 1rem;
            background: white;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-decoration: none;
            color: var(--dark-gray);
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
        
        .btn-sm {
            padding: 0.4rem 0.8rem !important;
            font-size: 0.85rem !important;
        }

        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid var(--primary-blue);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .image-preview {
            max-width: 100px;
            max-height: 100px;
            object-fit: cover;
            border-radius: 5px;
            margin-top: 0.5rem;
            border: 1px solid #ddd;
        }
        
        .error-message {
            color: #dc3545;
            font-size: 0.85rem;
            margin-top: 0.3rem;
        }
        
        .results-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding: 0.5rem;
            color: #666;
        }
        
        .clear-search {
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 0.9rem;
        }
        
        .clear-search:hover {
            text-decoration: underline;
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
            <a href="products.php" class="active">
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

        <!-- Contenu principal - SCROLLABLE -->
        <div class="admin-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
                <h1 style="font-size: 1.8rem; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-box" style="color: var(--primary-blue);"></i> 
                    Gestion des produits
                </h1>
                <button class="btn" onclick="openModal('addModal')">
                    <i class="fas fa-plus"></i> Nouveau produit
                </button>
            </div>
            
            <!-- Message flash -->
            <?php if ($flash): ?>
            <div class="admin-flash <?php echo $flash['type']; ?>">
                <i class="fas <?php echo $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" style="margin-right: 0.5rem;"></i>
                <?php echo $flash['message']; ?>
            </div>
            <?php endif; ?>

            <!-- Section de recherche et filtres -->
            <div class="filter-section">
                <form method="GET" class="filter-form">
                    <div class="filter-group">
                        <label for="search">
                            <i class="fas fa-search"></i> Rechercher
                        </label>
                        <input type="text" name="search" id="search" class="form-control" 
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                               placeholder="Nom ou description...">
                    </div>
                    
                    <div class="filter-group">
                        <label for="category">
                            <i class="fas fa-filter"></i> Catégorie
                        </label>
                        <select name="category" id="category" class="form-control">
                            <option value="">Toutes les catégories</option>
                            <?php foreach ($categories as $category): ?>
                            <option value="<?php echo $category['id']; ?>" 
                                    <?php echo (isset($_GET['category']) && $_GET['category'] == $category['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($category['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="stock">
                            <i class="fas fa-warehouse"></i> Stock
                        </label>
                        <select name="stock" id="stock" class="form-control">
                            <option value="">Tous les stocks</option>
                            <option value="in" <?php echo (isset($_GET['stock']) && $_GET['stock'] == 'in') ? 'selected' : ''; ?>>En stock</option>
                            <option value="low" <?php echo (isset($_GET['stock']) && $_GET['stock'] == 'low') ? 'selected' : ''; ?>>Stock faible (<5)</option>
                            <option value="out" <?php echo (isset($_GET['stock']) && $_GET['stock'] == 'out') ? 'selected' : ''; ?>>Rupture</option>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 0.5rem; align-items: flex-end;">
                        <button type="submit" class="btn">
                            <i class="fas fa-filter"></i> Filtrer
                        </button>
                        <?php if (!empty($_GET)): ?>
                        <a href="products.php" class="btn" style="background: #6c757d;">
                            <i class="fas fa-times"></i> Réinitialiser
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Informations sur les résultats -->
            <div class="results-info">
                <p>
                    <i class="fas fa-boxes"></i> <?php echo $totalProducts; ?> produit<?php echo $totalProducts > 1 ? 's' : ''; ?> trouvé<?php echo $totalProducts > 1 ? 's' : ''; ?>
                </p>
                <?php if (!empty($_GET['search'])): ?>
                <p>
                    Recherche : "<?php echo htmlspecialchars($_GET['search']); ?>" 
                    <a href="products.php" class="clear-search">
                        <i class="fas fa-times"></i> Effacer
                    </a>
                </p>
                <?php endif; ?>
                <p>
                    <i class="fas fa-eye"></i> Page <?php echo $page; ?> sur <?php echo $totalPages; ?>
                </p>
            </div>

            <!-- Statistiques rapides -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                <div style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="background: rgba(0,81,186,0.1); padding: 0.5rem; border-radius: 8px;">
                            <i class="fas fa-box" style="font-size: 1.5rem; color: var(--primary-blue);"></i>
                        </div>
                        <div>
                            <small style="color: #666;">Total produits</small>
                            <h3 style="margin: 0;"><?php echo $totalProducts; ?></h3>
                        </div>
                    </div>
                </div>
                <div style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="background: rgba(40,167,69,0.1); padding: 0.5rem; border-radius: 8px;">
                            <i class="fas fa-list" style="font-size: 1.5rem; color: #28a745;"></i>
                        </div>
                        <div>
                            <small style="color: #666;">Catégories</small>
                            <?php
                            $catCount = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
                            ?>
                            <h3 style="margin: 0;"><?php echo $catCount; ?></h3>
                        </div>
                    </div>
                </div>
                <div style="background: white; padding: 1rem; border-radius: 8px; box-shadow: var(--shadow);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="background: rgba(255,193,7,0.1); padding: 0.5rem; border-radius: 8px;">
                            <i class="fas fa-file-image" style="font-size: 1.5rem; color: #ffc107;"></i>
                        </div>
                        <div>
                            <small style="color: #666;">Avec images</small>
                            <?php
                            $imgCount = $pdo->query("SELECT COUNT(*) FROM products WHERE image != 'default-product.jpg'")->fetchColumn();
                            ?>
                            <h3 style="margin: 0;"><?php echo $imgCount; ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tableau des produits -->
            <div style="background: white; border-radius: 8px; overflow-x: auto; box-shadow: var(--shadow);">
                <table class="admin-table" style="min-width: 1000px;">
                    <thead>
                        <tr>
                            <th style="width: 50px;">ID</th>
                            <th style="width: 80px;">Image</th>
                            <th>Nom</th>
                            <th>Catégorie</th>
                            <th>Prix (MAD)</th>
                            <th>Stock</th>
                            <th style="width: 120px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 3rem; color: #666;">
                                <i class="fas fa-box-open" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                Aucun produit trouvé
                                <?php if (!empty($_GET)): ?>
                                <p>Essayez de modifier vos filtres de recherche.</p>
                                <a href="products.php" class="btn">Voir tous les produits</a>
                                <?php else: ?>
                                <div style="margin-top: 1rem;">
                                    <button class="btn" onclick="openModal('addModal')">Ajouter un produit</button>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($products as $product): ?>
                            <tr>
                                <td><strong>#<?php echo $product['id']; ?></strong></td>
                                <td>
                                    <img src="../assets/images/products/<?php echo $product['image']; ?>" 
                                         alt="<?php echo htmlspecialchars($product['name']); ?>"
                                         style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px; background: #f5f5f5;"
                                         loading="lazy"
                                         onerror="this.src='../assets/images/default-product.jpg'">
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                    <br>
                                    <small style="color: #666;"><?php echo substr(htmlspecialchars($product['description']), 0, 50); ?>...</small>
                                </td>
                                <td>
                                    <span style="background: var(--light-gray); padding: 0.3rem 0.6rem; border-radius: 20px; font-size: 0.85rem;">
                                        <i class="fas fa-tag" style="margin-right: 0.3rem;"></i>
                                        <?php echo htmlspecialchars($product['category_name'] ?? 'Non catégorisé'); ?>
                                    </span>
                                </td>
                                <td><strong style="color: var(--primary-blue);"><?php echo number_format($product['price'], 2); ?></strong> MAD</td>
                                <td>
                                    <?php if ($product['stock'] > 10): ?>
                                        <span style="color: #28a745; font-weight: 600;"><?php echo $product['stock']; ?> en stock</span>
                                    <?php elseif ($product['stock'] > 0): ?>
                                        <span style="color: #ffc107; font-weight: 600;"><?php echo $product['stock']; ?> en stock</span>
                                    <?php else: ?>
                                        <span style="color: #dc3545; font-weight: 600;">Rupture</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 0.3rem;">
                                        <button class="btn btn-sm" onclick='editProduct(<?php echo htmlspecialchars(json_encode($product), ENT_QUOTES, 'UTF-8'); ?>)' style="background: #ffc107; color: #333;" title="Modifier">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirmDelete()">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
                                            <button type="submit" class="btn btn-sm" style="background: #dc3545;" title="Supprimer">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>"><i class="fas fa-chevron-left"></i></a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i == 1 || $i == $totalPages || ($i >= $page - 2 && $i <= $page + 2)): ?>
                        <a href="<?php echo $base_url; ?>page=<?php echo $i; ?>" <?php echo $i == $page ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php elseif ($i == $page - 3 || $i == $page + 3): ?>
                        <span style="padding: 0.5rem; color: #666;">...</span>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>"><i class="fas fa-chevron-right"></i></a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Ajout -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('addModal')">&times;</span>
            <h2><i class="fas fa-plus-circle" style="margin-right: 0.5rem; color: #28a745;"></i>Ajouter un produit</h2>
            
            <form method="POST" enctype="multipart/form-data" id="addForm">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="current_image" value="default-product.jpg">
                
                <div class="form-group">
                    <label>Nom du produit <span style="color: #dc3545;">*</span></label>
                    <input type="text" name="name" class="form-control" required maxlength="200" placeholder="Ex: Canapé Klippan">
                </div>
                
                <div class="form-group">
                    <label>Catégorie <span style="color: #dc3545;">*</span></label>
                    <select name="category_id" class="form-control" required>
                        <option value="">-- Sélectionner une catégorie --</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Description du produit..."></textarea>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Prix (MAD) <span style="color: #dc3545;">*</span></label>
                        <input type="number" name="price" step="0.01" min="0" class="form-control" required placeholder="0.00">
                    </div>
                    
                    <div class="form-group">
                        <label>Stock <span style="color: #dc3545;">*</span></label>
                        <input type="number" name="stock" min="0" class="form-control" required placeholder="0">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Image <small style="color: #666;">(max 2MB)</small></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" class="form-control" id="addImageInput">
                    <small style="color: #666;">Formats: JPG, PNG, WEBP, GIF - Taille max: 2MB</small>
                    <div id="addImagePreview"></div>
                    <div id="addImageError" class="error-message"></div>
                </div>
                
                <div style="display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2rem;">
                    <button type="button" class="btn" onclick="closeModal('addModal')" style="background: #6c757d;">Annuler</button>
                    <button type="submit" class="btn" style="background: var(--primary-blue);" id="addSubmitBtn">
                        <i class="fas fa-save"></i> Ajouter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Modification -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('editModal')">&times;</span>
            <h2><i class="fas fa-edit" style="margin-right: 0.5rem; color: #ffc107;"></i>Modifier le produit</h2>
            
            <form method="POST" enctype="multipart/form-data" id="editForm">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <input type="hidden" name="current_image" id="edit_current_image">
                <input type="hidden" name="old_image" id="edit_old_image">
                
                <div class="form-group">
                    <label>Nom du produit</label>
                    <input type="text" name="name" id="edit_name" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Catégorie</label>
                    <select name="category_id" id="edit_category_id" class="form-control" required>
                        <option value="">-- Sélectionner une catégorie --</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Prix (MAD)</label>
                        <input type="number" name="price" id="edit_price" step="0.01" min="0" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Stock</label>
                        <input type="number" name="stock" id="edit_stock" min="0" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Nouvelle image <small style="color: #666;">(max 2MB, optionnel)</small></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" class="form-control" id="editImageInput">
                    <small style="color: #666;">Formats: JPG, PNG, WEBP, GIF - Taille max: 2MB</small>
                    <div id="editImagePreview"></div>
                    <div id="editImageError" class="error-message"></div>
                </div>
                
                <div style="display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2rem;">
                    <button type="button" class="btn" onclick="closeModal('editModal')" style="background: #6c757d;">Annuler</button>
                    <button type="submit" class="btn" style="background: var(--primary-blue);" id="editSubmitBtn">
                        <i class="fas fa-save"></i> Modifier
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    // Configuration
    const CONFIG = {
        debug: false
    };
    
    // Gestionnaire de modals optimisé
    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
    }
    
    function closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
    }
    
    // Fonction d'édition optimisée
    function editProduct(product) {
        try {
            const productData = typeof product === 'string' ? JSON.parse(product) : product;
            
            document.getElementById('edit_id').value = productData.id || '';
            document.getElementById('edit_name').value = productData.name || '';
            document.getElementById('edit_category_id').value = productData.category_id || '';
            document.getElementById('edit_description').value = productData.description || '';
            document.getElementById('edit_price').value = productData.price || 0;
            document.getElementById('edit_stock').value = productData.stock || 0;
            document.getElementById('edit_current_image').value = productData.image || 'default-product.jpg';
            document.getElementById('edit_old_image').value = productData.image || 'default-product.jpg';
            
            openModal('editModal');
        } catch (e) {
            if (CONFIG.debug) console.error('Erreur edit:', e);
            alert('Erreur lors du chargement du produit');
        }
    }
    
    // Confirmation de suppression
    function confirmDelete() {
        return confirm('Êtes-vous sûr de vouloir supprimer ce produit ? Cette action est irréversible.');
    }
    
    // Fermeture des modals
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
            document.body.style.overflow = '';
        }
    };
    
    // Gestionnaire d'erreur d'image
    document.addEventListener('DOMContentLoaded', function() {
        // Images par défaut
        const images = document.querySelectorAll('img');
        images.forEach(img => {
            img.addEventListener('error', function() {
                if (!this.src.includes('default-product')) {
                    this.src = '../assets/images/default-product.jpg';
                }
            });
        });
        
        // Prévention de l'envoi multiple des formulaires
        const forms = document.querySelectorAll('form');
        forms.forEach(form => {
            form.addEventListener('submit', function() {
                const submitBtn = this.querySelector('button[type="submit"]');
                if (submitBtn && !submitBtn.disabled) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="loading" style="margin-right: 0.5rem;"></span> Traitement...';
                }
            });
        });
        
        // Fermeture avec la touche Echap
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
        const addImageInput = document.getElementById('addImageInput');
        if (addImageInput) {
            addImageInput.addEventListener('change', function(e) {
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
                    }
                    reader.readAsDataURL(file);
                } else {
                    previewDiv.innerHTML = '';
                    errorDiv.textContent = '';
                    if (submitBtn) submitBtn.disabled = false;
                }
            });
        }
        
        // Preview et validation pour la modification
        const editImageInput = document.getElementById('editImageInput');
        if (editImageInput) {
            editImageInput.addEventListener('change', function(e) {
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
                    }
                    reader.readAsDataURL(file);
                } else {
                    previewDiv.innerHTML = '';
                    errorDiv.textContent = '';
                    if (submitBtn) submitBtn.disabled = false;
                }
            });
        }
    });
    </script>
</body>
</html>