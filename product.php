<?php
session_start();
require_once 'config/database.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: shop.php');
    exit;
}

$product_id = $_GET['id'];

// Récupérer les détails du produit
$stmt = $pdo->prepare("
    SELECT p.*, c.name as category_name, c.id as category_id
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE p.id = ?
");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: shop.php');
    exit;
}

// Récupérer les produits similaires
$stmt = $pdo->prepare("
    SELECT * FROM products 
    WHERE category_id = ? AND id != ? 
    LIMIT 4
");
$stmt->execute([$product['category_id'], $product_id]);
$similar_products = $stmt->fetchAll();

// Récupérer les avis
$stmt = $pdo->prepare("
    SELECT r.*, u.username, u.full_name 
    FROM reviews r
    JOIN users u ON r.user_id = u.id
    WHERE r.product_id = ?
    ORDER BY r.created_at DESC
    LIMIT 10
");
$stmt->execute([$product_id]);
$reviews = $stmt->fetchAll();

// Statistiques des avis
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        AVG(rating) as average,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as rating_5,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as rating_4,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as rating_3,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as rating_2,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as rating_1
    FROM reviews 
    WHERE product_id = ?
");
$stmt->execute([$product_id]);
$review_stats = $stmt->fetch();

// Vérifier si l'utilisateur connecté a déjà laissé un avis
$user_review = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("
        SELECT * FROM reviews 
        WHERE product_id = ? AND user_id = ?
    ");
    $stmt->execute([$product_id, $_SESSION['user_id']]);
    $user_review = $stmt->fetch();
}
?>

<?php include 'includes/header.php'; ?>

<style>
.rating {
    display: flex;
    align-items: center;
    gap: 0.2rem;
}

.rating i {
    color: #ddd;
    font-size: 1.2rem;
}

.rating i.filled {
    color: #ffc107;
}

.rating-number {
    margin-left: 0.5rem;
    color: #666;
}

.review-card {
    background: white;
    border-radius: 10px;
    padding: 1.5rem;
    margin-bottom: 1rem;
    box-shadow: var(--shadow);
    transition: transform 0.3s ease;
    position: relative;
}

.review-card:hover {
    transform: translateY(-3px);
}

.review-card.own-review {
    border-left: 4px solid var(--primary-blue);
    background: #f8f9fa;
}

.review-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    flex-wrap: wrap;
    gap: 1rem;
}

.review-user {
    display: flex;
    align-items: center;
    gap: 1rem;
}

/* .user-avatar {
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
} */

.user-info h4 {
    margin: 0;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.user-badge {
    background: var(--primary-blue);
    color: white;
    font-size: 0.7rem;
    padding: 0.2rem 0.5rem;
    border-radius: 50px;
}

.user-info small {
    color: #666;
}

.review-rating {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.review-date {
    color: #999;
    font-size: 0.9rem;
}

.review-content {
    color: #444;
    line-height: 1.6;
    margin-top: 1rem;
}

.review-actions {
    display: flex;
    gap: 0.5rem;
    justify-content: flex-end;
    margin-top: 1rem;
}

.btn-delete-review {
    background: none;
    border: 1px solid #dc3545;
    color: #dc3545;
    padding: 0.3rem 1rem;
    border-radius: 5px;
    cursor: pointer;
    font-size: 0.85rem;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.btn-delete-review:hover {
    background: #dc3545;
    color: white;
}

.stats-container {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 2rem;
    background: #f8f9fa;
    border-radius: 15px;
    padding: 2rem;
    margin: 2rem 0;
}

.average-rating {
    text-align: center;
}

.average-rating .big-number {
    font-size: 4rem;
    font-weight: bold;
    color: var(--primary-blue);
    line-height: 1;
}

.average-rating .total-reviews {
    color: #666;
    margin-top: 0.5rem;
}

.rating-bars {
    display: flex;
    flex-direction: column;
    gap: 1rem; /* Augmenté l'espace entre les barres */
}

.rating-bar {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.rating-bar .stars {
    width: 80px;
    display: flex;
    gap: 0.2rem;
    margin-right: 0.5rem; /* Ajout d'espace à droite des étoiles */
}

.rating-bar .progress {
    flex: 1;
    height: 8px;
    background: #e0e0e0;
    border-radius: 4px;
    overflow: hidden;
    margin: 0 0.5rem; /* Ajout de marge autour de la barre */
}

.rating-bar .progress-fill {
    height: 100%;
    background: var(--primary-blue);
    border-radius: 4px;
    transition: width 0.3s ease;
}

.rating-bar .count {
    width: 40px;
    text-align: right;
    color: #666;
    margin-left: 0.5rem; /* Ajout d'espace à gauche du compteur */
}

.review-form {
    background: #f8f9fa;
    border-radius: 15px;
    padding: 2rem;
    margin: 2rem 0;
}

.star-rating {
    display: flex;
    flex-direction: row-reverse;
    justify-content: flex-end;
    gap: 0.2rem;
    margin: 1rem 0;
}

.star-rating input {
    display: none;
}

.star-rating label {
    cursor: pointer;
    font-size: 2rem;
    color: #ddd;
    transition: color 0.2s;
}

.star-rating label:hover,
.star-rating label:hover ~ label,
.star-rating input:checked ~ label {
    color: #ffc107;
}

.btn-submit-review {
    background: var(--primary-blue);
    color: white;
    border: none;
    padding: 1rem 2rem;
    border-radius: 5px;
    cursor: pointer;
    font-size: 1rem;
    font-weight: 600;
    transition: background 0.3s;
}

.btn-submit-review:hover:not(:disabled) {
    background: #003d8a;
    transform: translateY(-2px);
}

.btn-submit-review:disabled {
    background: #ccc;
    cursor: not-allowed;
}

.no-reviews {
    text-align: center;
    padding: 3rem;
    background: #f8f9fa;
    border-radius: 15px;
    color: #666;
}

.no-reviews i {
    font-size: 4rem;
    color: #ccc;
    margin-bottom: 1rem;
}

/* Notifications */
.notification {
    position: fixed;
    top: 20px;
    right: 20px;
    padding: 1rem 1.5rem;
    border-radius: 8px;
    color: white;
    font-weight: 500;
    box-shadow: 0 3px 10px rgba(0,0,0,0.2);
    z-index: 9999;
    animation: slideIn 0.3s ease, fadeOut 0.3s ease 2.7s;
    display: flex;
    align-items: center;
    gap: 0.8rem;
}

.notification.success {
    background: #28a745;
}

.notification.error {
    background: #dc3545;
}

@keyframes slideIn {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

@keyframes fadeOut {
    from {
        opacity: 1;
    }
    to {
        opacity: 0;
    }
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.fa-spinner {
    animation: spin 1s linear infinite;
}

/* Espacement supplémentaire pour les éléments du produit */
.product-detail {
    margin-bottom: 2rem;
}

.product-info > * {
    margin-bottom: 1rem;
}

/* Amélioration de l'espacement des statistiques */
.stats-container > * {
    padding: 1rem;
}
</style>

<div class="container">
    <!-- Fil d'Ariane -->
    <div style="margin-bottom: 2rem; color: #666;">
        <a href="index.php" style="color: #666; text-decoration: none;">Accueil</a> 
        <i class="fas fa-chevron-right" style="margin: 0 0.5rem; font-size: 0.8rem;"></i>
        <a href="shop.php" style="color: #666; text-decoration: none;">Boutique</a>
        <i class="fas fa-chevron-right" style="margin: 0 0.5rem; font-size: 0.8rem;"></i>
        <a href="shop.php?category=<?php echo $product['category_id']; ?>" style="color: #666; text-decoration: none;">
            <?php echo htmlspecialchars($product['category_name']); ?>
        </a>
        <i class="fas fa-chevron-right" style="margin: 0 0.5rem; font-size: 0.8rem;"></i>
        <span style="color: var(--primary-blue);"><?php echo htmlspecialchars($product['name']); ?></span>
    </div>

    <!-- Détails du produit -->
    <div class="product-detail" style="display: grid; grid-template-columns: 1fr 1fr; gap: 3rem; margin: 3rem 0;">
        <!-- Image -->
        <div>
            <img src="assets/images/products/<?php echo $product['image']; ?>" 
                 alt="<?php echo htmlspecialchars($product['name']); ?>"
                 style="width: 100%; border-radius: 10px; box-shadow: var(--shadow);"
                 onerror="this.src='assets/images/placeholder.jpg'">
        </div>

        <!-- Informations -->
        <div class="product-info">
            <div style="color: var(--primary-blue); font-size: 1rem; text-transform: uppercase;">
                <?php echo htmlspecialchars($product['category_name']); ?>
            </div>
            <h1 style="font-size: 2.5rem; margin: 1rem 0;"><?php echo htmlspecialchars($product['name']); ?></h1>
            
            <!-- Étoiles -->
            <div style="display: flex; align-items: center; gap: 1rem; margin: 1rem 0;">
                <div class="rating">
                    <?php
                    $avg = round($review_stats['average'] ?? 0, 1);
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
                <span style="font-weight: bold;"><?php echo number_format($avg, 1); ?>/5</span>
                <span style="color: #666;">(<?php echo $review_stats['total'] ?? 0; ?> avis)</span>
            </div>
            
            <!-- Prix -->
            <p style="font-size: 2.5rem; font-weight: bold; color: var(--primary-blue); margin: 1rem 0;">
                <?php echo number_format($product['price'], 2); ?> MAD
            </p>
            
            <!-- Description -->
            <div style="margin: 2rem 0;">
                <h3>Description</h3>
                <p style="color: #666; line-height: 1.8;"><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>
            </div>

            <!-- Stock -->
            <div style="margin: 1rem 0;">
                <?php if ($product['stock'] > 0): ?>
                    <span style="background: #28a745; color: white; padding: 0.5rem 1rem; border-radius: 50px;">
                        <i class="fas fa-check-circle"></i> En stock (<?php echo $product['stock']; ?> disponibles)
                    </span>
                <?php else: ?>
                    <span style="background: #dc3545; color: white; padding: 0.5rem 1rem; border-radius: 50px;">
                        <i class="fas fa-times-circle"></i> Rupture de stock
                    </span>
                <?php endif; ?>
            </div>

            <!-- Ajouter au panier -->
            <?php if ($product['stock'] > 0): ?>
                <form method="POST" action="ajax/add_to_cart.php" style="margin: 2rem 0;" id="addToCartForm">
                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                    <div style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <label for="quantity" style="font-weight: 600;">Quantité:</label>
                            <div style="display: flex; align-items: center; border: 1px solid #ddd; border-radius: 5px; overflow: hidden;">
                                <button type="button" class="quantity-btn" onclick="decrementQuantity()" style="border: none; background: #f8f9fa; padding: 0.5rem 1rem;">-</button>
                                <input type="number" name="quantity" id="quantity" value="1" min="1" max="<?php echo $product['stock']; ?>" 
                                       style="width: 60px; padding: 0.5rem; text-align: center; border: none; border-left: 1px solid #ddd; border-right: 1px solid #ddd;">
                                <button type="button" class="quantity-btn" onclick="incrementQuantity()" style="border: none; background: #f8f9fa; padding: 0.5rem 1rem;">+</button>
                            </div>
                        </div>
                        <button type="submit" class="btn" style="padding: 0.8rem 2rem; flex: 1;" id="addToCartBtn">
                            <i class="fas fa-shopping-cart"></i> Ajouter au panier
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Section des avis -->
    <div style="margin: 4rem 0;">
        <h2 class="section-title">Avis clients</h2>

        <!-- Statistiques -->
        <?php if ($review_stats['total'] > 0): ?>
        <div class="stats-container">
            <div class="average-rating">
                <div class="big-number"><?php echo number_format($review_stats['average'], 1); ?></div>
                <div class="rating" style="justify-content: center;">
                    <?php
                    $fullStars = floor($review_stats['average']);
                    $halfStar = ($review_stats['average'] - $fullStars) >= 0.5 ? 1 : 0;
                    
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
                <div class="total-reviews">Basé sur <?php echo $review_stats['total']; ?> avis</div>
            </div>
            
            <div class="rating-bars">
                <?php for ($i = 5; $i >= 1; $i--): 
                    $count = $review_stats['rating_' . $i] ?? 0;
                    $percentage = $review_stats['total'] > 0 ? ($count / $review_stats['total']) * 100 : 0;
                ?>
                <div class="rating-bar">
                    <div class="stars">
                        <?php for ($j = 1; $j <= 5; $j++): ?>
                            <i class="<?php echo $j <= $i ? 'fas fa-star' : 'far fa-star'; ?>" style="color: <?php echo $j <= $i ? '#ffc107' : '#ddd'; ?>;"></i>
                        <?php endfor; ?>
                    </div>
                    <div class="progress">
                        <div class="progress-fill" style="width: <?php echo $percentage; ?>%;"></div>
                    </div>
                    <div class="count"><?php echo $count; ?></div>
                </div>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Formulaire d'avis -->
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php if (!$user_review): ?>
            <div class="review-form">
                <h3>Donnez votre avis</h3>
                <form id="reviewForm">
                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                    
                    <div class="star-rating">
                        <input type="radio" name="rating" id="star5" value="5">
                        <label for="star5"><i class="fas fa-star"></i></label>
                        <input type="radio" name="rating" id="star4" value="4">
                        <label for="star4"><i class="fas fa-star"></i></label>
                        <input type="radio" name="rating" id="star3" value="3">
                        <label for="star3"><i class="fas fa-star"></i></label>
                        <input type="radio" name="rating" id="star2" value="2">
                        <label for="star2"><i class="fas fa-star"></i></label>
                        <input type="radio" name="rating" id="star1" value="1">
                        <label for="star1"><i class="fas fa-star"></i></label>
                    </div>
                    
                    <div class="form-group">
                        <label for="comment">Votre commentaire :</label>
                        <textarea name="comment" id="comment" class="form-control" rows="4" required></textarea>
                    </div>
                    
                    <button type="submit" class="btn-submit-review" id="submitReviewBtn">
                        <i class="fas fa-paper-plane"></i> Publier mon avis
                    </button>
                </form>
            </div>
            <?php endif; ?>
        <?php else: ?>
            <div style="background: #e9ecef; padding: 2rem; text-align: center; border-radius: 10px; margin: 2rem 0;">
                <p><a href="login.php">Connectez-vous</a> pour laisser un avis.</p>
            </div>
        <?php endif; ?>

        <!-- Liste des avis -->
        <div id="reviewsList">
            <?php if (empty($reviews)): ?>
                <div class="no-reviews">
                    <i class="fas fa-comment-dots"></i>
                    <h3>Aucun avis pour le moment</h3>
                    <p>Soyez le premier à donner votre avis sur ce produit !</p>
                </div>
            <?php else: ?>
                <?php foreach ($reviews as $review): ?>
                <div class="review-card <?php echo (isset($_SESSION['user_id']) && $review['user_id'] == $_SESSION['user_id']) ? 'own-review' : ''; ?>">
                    <div class="review-header">
                        <div class="review-user">
                            <div class="user-avatar">
                                <?php echo strtoupper(substr($review['username'], 0, 1)); ?>
                            </div>
                            <div class="user-info">
                                <h4>
                                    <?php echo htmlspecialchars($review['full_name'] ?: $review['username']); ?>
                                    <?php if (isset($_SESSION['user_id']) && $review['user_id'] == $_SESSION['user_id']): ?>
                                        <span class="user-badge">Votre avis</span>
                                    <?php endif; ?>
                                </h4>
                                <small>Membre depuis <?php echo date('d/m/Y', strtotime($review['created_at'])); ?></small>
                            </div>
                        </div>
                        <div class="review-rating">
                            <div class="rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="<?php echo $i <= $review['rating'] ? 'fas fa-star filled' : 'far fa-star'; ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <span class="review-date"><?php echo date('d/m/Y', strtotime($review['created_at'])); ?></span>
                        </div>
                    </div>
                    <div class="review-content">
                        <?php echo nl2br(htmlspecialchars($review['comment'])); ?>
                    </div>
                    
                    <!-- Bouton supprimer pour son propre avis -->
                    <?php if (isset($_SESSION['user_id']) && $review['user_id'] == $_SESSION['user_id']): ?>
                    <div class="review-actions">
                        <button class="btn-delete-review" onclick="deleteReview(<?php echo $review['id']; ?>, <?php echo $product['id']; ?>)">
                            <i class="fas fa-trash"></i> Supprimer mon avis
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Produits similaires -->
    <?php if (count($similar_products) > 0): ?>
    <div style="margin: 4rem 0;">
        <h2 class="section-title">Produits similaires</h2>
        <div class="products-grid">
            <?php foreach ($similar_products as $similar): ?>
            <div class="product-card">
                <a href="product.php?id=<?php echo $similar['id']; ?>">
                    <img src="assets/images/products/<?php echo $similar['image']; ?>" 
                         alt="<?php echo htmlspecialchars($similar['name']); ?>" 
                         class="product-image"
                         onerror="this.src='assets/images/placeholder.jpg'">
                </a>
                <div class="product-info">
                    <h3 class="product-name"><?php echo htmlspecialchars($similar['name']); ?></h3>
                    <p class="product-price"><?php echo number_format($similar['price'], 2); ?> MAD</p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Notifications -->
<div id="notification" style="display: none;"></div>

<script>
function showNotification(message, type = 'success') {
    const notification = document.getElementById('notification');
    notification.style.display = 'flex';
    notification.className = 'notification ' + type;
    
    let icon = type === 'success' ? 'check-circle' : 'exclamation-circle';
    notification.innerHTML = '<i class="fas fa-' + icon + '"></i> ' + message;
    
    setTimeout(() => {
        notification.style.display = 'none';
    }, 3000);
}

function decrementQuantity() {
    const input = document.getElementById('quantity');
    let value = parseInt(input.value);
    if (value > 1) {
        input.value = value - 1;
    }
}

function incrementQuantity() {
    const input = document.getElementById('quantity');
    let value = parseInt(input.value);
    let max = parseInt(input.max);
    if (value < max) {
        input.value = value + 1;
    }
}

// Supprimer un avis
function deleteReview(reviewId, productId) {
    if (!confirm('Êtes-vous sûr de vouloir supprimer votre avis ?')) {
        return;
    }
    
    fetch('ajax/delete_review.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'review_id=' + reviewId + '&product_id=' + productId
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('Votre avis a été supprimé', 'success');
            setTimeout(() => location.reload(), 1000);
        } else {
            showNotification(data.message || 'Erreur lors de la suppression', 'error');
        }
    })
    .catch(error => {
        showNotification('Erreur de connexion', 'error');
    });
}

// Gestion du formulaire d'avis
document.getElementById('reviewForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const submitBtn = document.getElementById('submitReviewBtn');
    const originalText = submitBtn.innerHTML;
    
    if (!formData.get('rating')) {
        showNotification('Veuillez sélectionner une note', 'error');
        return;
    }
    
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Envoi...';
    
    fetch('ajax/add_review.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification(data.message, 'success');
            document.getElementById('comment').value = '';
            document.querySelectorAll('.star-rating input').forEach(radio => radio.checked = false);
            setTimeout(() => location.reload(), 1000);
        } else {
            showNotification(data.message, 'error');
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    })
    .catch(error => {
        showNotification('Erreur de connexion', 'error');
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
});

// Gestion du formulaire d'ajout au panier
document.getElementById('addToCartForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const btn = document.getElementById('addToCartBtn');
    const originalText = btn.innerHTML;
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ajout...';
    
    fetch('ajax/add_to_cart.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('Produit ajouté au panier', 'success');
            updateCartCount();
            
            setTimeout(() => {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }, 2000);
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        showNotification(error.message || 'Erreur lors de l\'ajout', 'error');
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
});

// Mise à jour du compteur panier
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