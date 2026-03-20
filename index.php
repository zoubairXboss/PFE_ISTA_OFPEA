<?php
session_start();
require_once 'config/database.php';

// Récupérer les produits en vedette avec leurs notes
$stmt = $pdo->query("
    SELECT p.*, c.name as category_name,
           COALESCE(AVG(r.rating), 0) as avg_rating,
           COUNT(r.id) as review_count
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    LEFT JOIN reviews r ON p.id = r.product_id
    WHERE p.stock > 0
    GROUP BY p.id
    ORDER BY p.created_at DESC 
    LIMIT 8
");
$featured_products = $stmt->fetchAll();

// Récupérer les catégories
$stmt = $pdo->query("SELECT * FROM categories LIMIT 4");
$categories = $stmt->fetchAll();

// Récupérer les derniers avis
$stmt = $pdo->query("
    SELECT r.*, p.name as product_name, p.image as product_image, u.username, u.full_name
    FROM reviews r
    JOIN products p ON r.product_id = p.id
    JOIN users u ON r.user_id = u.id
    ORDER BY r.created_at DESC
    LIMIT 6
");
$recent_reviews = $stmt->fetchAll();
?>

<?php include 'includes/header.php'; ?>

<style>
.product-rating {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin: 0.5rem 0;
}

.rating {
    display: flex;
    align-items: center;
    gap: 0.2rem;
}

.rating i {
    font-size: 1rem;
}

.rating i.filled {
    color: #ffc107;
}

.rating-count {
    color: #666;
    font-size: 0.9rem;
}

.stock-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: bold;
    z-index: 10;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
}

.stock-out {
    background: #dc3545;
    color: white;
}

.stock-low {
    background: #ffc107;
    color: #333;
}

.product-link {
    position: relative;
    display: block;
    overflow: hidden;
}

.review-card {
    background: white;
    border-radius: 10px;
    padding: 1.5rem;
    box-shadow: var(--shadow);
    transition: transform 0.3s ease;
}

.review-card:hover {
    transform: translateY(-5px);
}

.review-card .user-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: var(--primary-blue);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    font-weight: bold;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.fa-spinner {
    animation: spin 1s linear infinite;
}
</style>

<!-- Hero Section -->
<section class="hero">
    <div class="hero-content">
        <h1>Créez le foyer de vos rêves</h1>
        <p>Découvrez notre collection de meubles design à prix accessibles</p>
        <a href="shop.php" class="btn btn-yellow">Découvrir</a>
    </div>
</section>

<!-- Featured Products -->
<div class="container">
    <h2 class="section-title">Produits populaires</h2>
    <div class="products-grid">
        <?php foreach ($featured_products as $product): ?>
        <div class="product-card">
            <a href="product.php?id=<?php echo $product['id']; ?>" class="product-link">
                <img src="assets/images/products/<?php echo $product['image']; ?>" 
                     alt="<?php echo htmlspecialchars($product['name']); ?>" 
                     class="product-image"
                     loading="lazy"
                     onerror="this.src='assets/images/placeholder.jpg'">
                <?php if ($product['stock'] == 0): ?>
                    <div class="stock-badge stock-out">Rupture</div>
                <?php elseif ($product['stock'] < 5): ?>
                    <div class="stock-badge stock-low">Plus que <?php echo $product['stock']; ?></div>
                <?php endif; ?>
            </a>
            
            <div class="product-info">
                <a href="product.php?id=<?php echo $product['id']; ?>" class="product-name-link">
                    <div class="product-category"><?php echo htmlspecialchars($product['category_name']); ?></div>
                    <h3 class="product-name"><?php echo htmlspecialchars($product['name']); ?></h3>
                </a>
                
                <div class="product-rating">
                    <div class="rating">
                        <?php
                        $avg = round($product['avg_rating'], 1);
                        $fullStars = floor($avg);
                        $halfStar = ($avg - $fullStars) >= 0.5 ? 1 : 0;
                        
                        for ($i = 1; $i <= 5; $i++) {
                            if ($i <= $fullStars) {
                                echo '<i class="fas fa-star filled"></i>';
                            } elseif ($i == $fullStars + 1 && $halfStar) {
                                echo '<i class="fas fa-star-half-alt filled"></i>';
                            } else {
                                echo '<i class="far fa-star"></i>';
                            }
                        }
                        ?>
                    </div>
                    <span class="rating-count">(<?php echo $product['review_count']; ?> avis)</span>
                </div>
                
                <div class="product-price"><?php echo number_format($product['price'], 2); ?> MAD</div>
                
                <?php if ($product['stock'] > 0): ?>
                    <button type="button" class="btn-add-cart" onclick="addToCart(<?php echo $product['id']; ?>, 1, this)">
                        <i class="fas fa-shopping-cart"></i> Ajouter
                    </button>
                <?php else: ?>
                    <button class="btn-add-cart" disabled>Rupture</button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Categories Section -->
<div class="container">
    <h2 class="section-title">Nos catégories</h2>
    <div class="products-grid">
        <?php foreach ($categories as $category): ?>
        <div class="product-card">
            <a href="shop.php?category=<?php echo $category['id']; ?>" class="product-link">
                <img src="assets/images/<?php echo $category['image']; ?>" 
                     alt="<?php echo htmlspecialchars($category['name']); ?>" 
                     class="product-image"
                     loading="lazy"
                     onerror="this.src='assets/images/placeholder-category.jpg'">
            </a>
            <div class="product-info">
                <a href="shop.php?category=<?php echo $category['id']; ?>" class="product-name-link">
                    <h3 class="product-name"><?php echo htmlspecialchars($category['name']); ?></h3>
                </a>
                <p class="category-description"><?php echo htmlspecialchars($category['description']); ?></p>
                <a href="shop.php?category=<?php echo $category['id']; ?>" class="btn-small">Voir la collection</a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Derniers avis -->
<?php if (!empty($recent_reviews)): ?>
<div class="container">
    <h2 class="section-title">Derniers avis clients</h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem;">
        <?php foreach ($recent_reviews as $review): ?>
        <div class="review-card">
            <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 1rem;">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($review['username'], 0, 1)); ?>
                </div>
                <div>
                    <h4 style="margin: 0;"><?php echo htmlspecialchars($review['full_name'] ?: $review['username']); ?></h4>
                    <small style="color: #666;">sur 
                        <a href="product.php?id=<?php echo $review['product_id']; ?>" style="color: var(--primary-blue);">
                            <?php echo htmlspecialchars($review['product_name']); ?>
                        </a>
                    </small>
                </div>
            </div>
            
            <div class="rating" style="margin-bottom: 0.5rem;">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <i class="<?php echo $i <= $review['rating'] ? 'fas fa-star filled' : 'far fa-star'; ?>"></i>
                <?php endfor; ?>
            </div>
            
            <p style="color: #666; line-height: 1.6;">
                "<?php echo htmlspecialchars(substr($review['comment'], 0, 100)) . (strlen($review['comment']) > 100 ? '...' : ''); ?>"
            </p>
            
            <small style="color: #999;"><?php echo date('d/m/Y', strtotime($review['created_at'])); ?></small>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<script>
function addToCart(productId, quantity, button) {
    const originalText = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    
    fetch('ajax/add_to_cart.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'product_id=' + productId + '&quantity=' + quantity
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            button.innerHTML = '<i class="fas fa-check"></i>';
            button.style.background = '#28a745';
            updateCartCount();
            
            setTimeout(() => {
                button.innerHTML = originalText;
                button.style.background = '';
                button.disabled = false;
            }, 1500);
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        button.innerHTML = '<i class="fas fa-exclamation"></i>';
        button.style.background = '#dc3545';
        
        setTimeout(() => {
            button.innerHTML = originalText;
            button.style.background = '';
            button.disabled = false;
        }, 1500);
    });
}

function updateCartCount() {
    fetch('ajax/get_cart_count.php')
        .then(response => response.json())
        .then(data => {
            document.querySelectorAll('.cart-count').forEach(el => {
                el.textContent = data.count || 0;
            });
        });
}
</script>

<?php include 'includes/footer.php'; ?>