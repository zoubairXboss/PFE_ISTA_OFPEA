<?php
session_start();
require_once 'config/database.php';

// Récupérer toutes les catégories pour les filtres
$stmt = $pdo->query("SELECT * FROM categories ORDER BY name");
$categories = $stmt->fetchAll();

// Construction de la requête avec filtres
$where = [];
$params = [];

// Filtre par catégorie
if (!empty($_GET['category'])) {
    $where[] = "p.category_id = :category";
    $params[':category'] = $_GET['category'];
}

// Filtre par prix
if (!empty($_GET['min_price'])) {
    $where[] = "p.price >= :min_price";
    $params[':min_price'] = $_GET['min_price'];
}
if (!empty($_GET['max_price'])) {
    $where[] = "p.price <= :max_price";
    $params[':max_price'] = $_GET['max_price'];
}

// Recherche
if (!empty($_GET['search'])) {
    $where[] = "(p.name LIKE :search OR p.description LIKE :search)";
    $params[':search'] = '%' . $_GET['search'] . '%';
}

// Tri
$order = "p.created_at DESC";
if (!empty($_GET['sort'])) {
    switch ($_GET['sort']) {
        case 'price_asc':
            $order = "p.price ASC";
            break;
        case 'price_desc':
            $order = "p.price DESC";
            break;
        case 'name_asc':
            $order = "p.name ASC";
            break;
    }
}

// Requête principale
$sql = "SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY " . $order;

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$products = $stmt->fetchAll();
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <h1 class="section-title">Notre collection</h1>

    <!-- Filtres -->
    <div class="filters-section">
        <form id="filter-form" class="filters-form" method="GET">
            <div class="filter-group">
                <label for="category">Catégorie</label>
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
                <label for="min_price">Prix min (MAD)</label>
                <input type="number" name="min_price" id="min_price" class="form-control" 
                       value="<?php echo $_GET['min_price'] ?? ''; ?>" min="0">
            </div>

            <div class="filter-group">
                <label for="max_price">Prix max (MAD)</label>
                <input type="number" name="max_price" id="max_price" class="form-control" 
                       value="<?php echo $_GET['max_price'] ?? ''; ?>" min="0">
            </div>

            <div class="filter-group">
                <label for="sort">Trier par</label>
                <select name="sort" id="sort" class="form-control">
                    <option value="newest" <?php echo (!isset($_GET['sort']) || $_GET['sort'] == 'newest') ? 'selected' : ''; ?>>Nouveautés</option>
                    <option value="price_asc" <?php echo (isset($_GET['sort']) && $_GET['sort'] == 'price_asc') ? 'selected' : ''; ?>>Prix croissant</option>
                    <option value="price_desc" <?php echo (isset($_GET['sort']) && $_GET['sort'] == 'price_desc') ? 'selected' : ''; ?>>Prix décroissant</option>
                    <option value="name_asc" <?php echo (isset($_GET['sort']) && $_GET['sort'] == 'name_asc') ? 'selected' : ''; ?>>Nom A-Z</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="search">Recherche</label>
                <input type="text" name="search" id="search" class="form-control" 
                       value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                       placeholder="Rechercher un produit...">
            </div>

            <button type="submit" class="btn">Appliquer les filtres</button>
            <a href="shop.php" class="btn" style="background: #6c757d;">Réinitialiser</a>
        </form>
    </div>

    <!-- Résultats -->
    <?php if (count($products) > 0): ?>
        <div class="products-grid">
            <?php foreach ($products as $product): ?>
            <div class="product-card">
                <a href="product.php?id=<?php echo $product['id']; ?>">
                    <img src="assets/images/products/<?php echo $product['image']; ?>" 
                         alt="<?php echo htmlspecialchars($product['name']); ?>" 
                         class="product-image"
                         onerror="this.src='https://via.placeholder.com/300x250?text=Produit'">
                </a>
                <div class="product-info">
                    <div class="product-category"><?php echo htmlspecialchars($product['category_name']); ?></div>
                    <h3 class="product-name"><?php echo htmlspecialchars($product['name']); ?></h3>
                    <p class="product-price"><?php echo number_format($product['price'], 2); ?> MAD</p>
                    <?php if ($product['stock'] > 0): ?>
                        <form method="POST" action="ajax/add_to_cart.php" class="add-to-cart-form">
                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="btn-add-cart">
                                <i class="fas fa-shopping-cart"></i> Ajouter
                            </button>
                        </form>
                    <?php else: ?>
                        <button class="btn-add-cart" disabled style="background: #ccc;">Rupture</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="text-align: center; padding: 3rem;">Aucun produit trouvé.</p>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>