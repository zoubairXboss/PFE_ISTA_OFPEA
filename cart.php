<?php
session_start();
require_once 'config/database.php';

// Générer un ID de session pour le panier si nécessaire
if (!isset($_SESSION['cart_session'])) {
    $_SESSION['cart_session'] = session_id();
}

// Récupérer les articles du panier
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("
        SELECT c.*, p.name, p.price, p.image, p.stock 
        FROM cart c 
        JOIN products p ON c.product_id = p.id 
        WHERE c.user_id = ?
        ORDER BY c.added_at DESC
    ");
    $stmt->execute([$_SESSION['user_id']]);
} else {
    $stmt = $pdo->prepare("
        SELECT c.*, p.name, p.price, p.image, p.stock 
        FROM cart c 
        JOIN products p ON c.product_id = p.id 
        WHERE c.session_id = ?
        ORDER BY c.added_at DESC
    ");
    $stmt->execute([$_SESSION['cart_session']]);
}
$cart_items = $stmt->fetchAll();

// Calculer le total
$total = 0;
foreach ($cart_items as $item) {
    $total += $item['price'] * $item['quantity'];
}
?>

<?php include 'includes/header.php'; ?>

<div class="cart-container">
    <h1 class="section-title">Votre panier</h1>

    <?php if (empty($cart_items)): ?>
        <div style="text-align: center; padding: 3rem;">
            <i class="fas fa-shopping-cart" style="font-size: 5rem; color: #ccc;"></i>
            <p style="margin: 2rem 0;">Votre panier est vide</p>
            <a href="shop.php" class="btn">Continuer vos achats</a>
        </div>
    <?php else: ?>
        <!-- Liste des articles -->
        <?php foreach ($cart_items as $item): ?>
        <div class="cart-item" id="cart-item-<?php echo $item['id']; ?>" data-price="<?php echo $item['price']; ?>">
            <!-- Image -->
            <a href="product.php?id=<?php echo $item['product_id']; ?>" style="text-decoration: none;">
                <img src="assets/images/products/<?php echo $item['image']; ?>" 
                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                     style="width: 100px; height: 100px; object-fit: cover; border-radius: 8px;"
                     onerror="this.src='assets/images/placeholder.jpg'">
            </a>
            
            <!-- Détails -->
            <div class="cart-item-details">
                <a href="product.php?id=<?php echo $item['product_id']; ?>" style="text-decoration: none; color: inherit;">
                    <h3 style="margin-bottom: 0.5rem;"><?php echo htmlspecialchars($item['name']); ?></h3>
                </a>
                <p style="font-size: 1.2rem; color: var(--primary-blue); font-weight: bold;" class="item-price">
                    <?php echo number_format($item['price'], 2); ?> MAD
                </p>
            </div>
            
            <!-- Quantité -->
            <div class="cart-item-quantity">
                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <button type="button" class="quantity-btn decrement-btn" data-id="<?php echo $item['id']; ?>">-</button>
                    <input type="number" id="qty-<?php echo $item['id']; ?>" 
                           value="<?php echo $item['quantity']; ?>" 
                           min="1" max="<?php echo $item['stock']; ?>" 
                           style="width: 60px; padding: 0.5rem; text-align: center; border: 1px solid #ddd; border-radius: 4px; background: #f9f9f9;"
                           readonly>
                    <button type="button" class="quantity-btn increment-btn" data-id="<?php echo $item['id']; ?>">+</button>
                </div>
                <?php if ($item['stock'] <= 5): ?>
                    <small style="display: block; margin-top: 0.3rem; color: #ffc107;">Plus que <?php echo $item['stock']; ?> en stock</small>
                <?php else: ?>
                    <small style="display: block; margin-top: 0.3rem; color: #666;">Stock: <?php echo $item['stock']; ?></small>
                <?php endif; ?>
            </div>
            
            <!-- Sous-total -->
            <div class="cart-item-subtotal" style="text-align: center;">
                <strong style="font-size: 1.2rem; color: var(--primary-blue);" class="subtotal-<?php echo $item['id']; ?>">
                    <?php echo number_format($item['price'] * $item['quantity'], 2); ?> MAD
                </strong>
            </div>
            
            <!-- Supprimer -->
            <div class="cart-item-remove" style="text-align: center;">
                <button type="button" class="btn-remove" data-id="<?php echo $item['id']; ?>" 
                        style="background: none; border: none; color: #dc3545; font-size: 1.2rem; cursor: pointer;">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Total -->
        <div class="cart-total" id="cart-total-container">
            <h2 style="margin: 0;">Total: <strong id="cart-total" style="color: var(--primary-blue);"><?php echo number_format($total, 2); ?> MAD</strong></h2>
        </div>

        <!-- Actions -->
        <div style="display: flex; gap: 1rem; justify-content: flex-end;">
            <a href="shop.php" class="btn" style="background: #6c757d;">Continuer les achats</a>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="checkout.php" class="btn">Passer la commande</a>
            <?php else: ?>
                <a href="login.php?redirect=checkout.php" class="btn">Se connecter pour commander</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- JavaScript CORRIGÉ pour le panier -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    console.log('Cart page loaded');
    
    // Boutons +
    document.querySelectorAll('.increment-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const cartItemId = this.dataset.id;
            const input = document.getElementById('qty-' + cartItemId);
            const currentQty = parseInt(input.value);
            const maxStock = parseInt(input.max);
            
            if (currentQty < maxStock) {
                updateQuantity(cartItemId, currentQty + 1);
            }
        });
    });
    
    // Boutons -
    document.querySelectorAll('.decrement-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const cartItemId = this.dataset.id;
            const input = document.getElementById('qty-' + cartItemId);
            const currentQty = parseInt(input.value);
            
            if (currentQty > 1) {
                updateQuantity(cartItemId, currentQty - 1);
            }
        });
    });
    
    // Boutons supprimer
    document.querySelectorAll('.btn-remove').forEach(btn => {
        btn.addEventListener('click', function() {
            const cartItemId = this.dataset.id;
            if (confirm('Supprimer cet article du panier ?')) {
                removeItem(cartItemId);
            }
        });
    });
});

// Fonction pour mettre à jour la quantité - CORRIGÉE
function updateQuantity(cartItemId, newQuantity) {
    const cartItem = document.getElementById('cart-item-' + cartItemId);
    const buttons = cartItem.querySelectorAll('.quantity-btn');
    const removeBtn = cartItem.querySelector('.btn-remove');
    const input = document.getElementById('qty-' + cartItemId);
    
    // Récupérer le prix depuis l'attribut data-price (solution fiable)
    const price = parseFloat(cartItem.dataset.price);
    
    console.log('Prix récupéré:', price); // Pour debug
    
    if (isNaN(price) || price <= 0) {
        console.error('Prix invalide');
        alert('Erreur: prix du produit invalide');
        return;
    }
    
    // Désactiver tous les boutons
    buttons.forEach(btn => btn.disabled = true);
    if (removeBtn) removeBtn.disabled = true;
    
    // Changer le style
    cartItem.style.opacity = '0.6';
    
    // Envoyer la requête
    fetch('ajax/update_cart.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'cart_item_id=' + cartItemId + '&quantity=' + newQuantity
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Mettre à jour l'affichage sans recharger
            input.value = newQuantity;
            
            // Mettre à jour le sous-total avec le prix récupéré
            const subtotalElement = cartItem.querySelector('.cart-item-subtotal strong');
            subtotalElement.textContent = (price * newQuantity).toFixed(2) + ' MAD';
            
            // Mettre à jour le total général
            updateTotal();
            
            // Réactiver les boutons
            buttons.forEach(btn => btn.disabled = false);
            if (removeBtn) removeBtn.disabled = false;
            cartItem.style.opacity = '1';
        } else {
            alert(data.message || 'Erreur de mise à jour');
            // Réactiver les boutons
            buttons.forEach(btn => btn.disabled = false);
            if (removeBtn) removeBtn.disabled = false;
            cartItem.style.opacity = '1';
        }
    })
    .catch(error => {
        console.error('Erreur:', error);
        alert('Erreur de connexion');
        // Réactiver les boutons
        buttons.forEach(btn => btn.disabled = false);
        if (removeBtn) removeBtn.disabled = false;
        cartItem.style.opacity = '1';
    });
}

// Fonction pour supprimer un article
function removeItem(cartItemId) {
    const cartItem = document.getElementById('cart-item-' + cartItemId);
    
    cartItem.style.opacity = '0.3';
    
    fetch('ajax/remove_from_cart.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'cart_item_id=' + cartItemId
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            cartItem.remove();
            updateTotal();
            updateCartCount();
            
            // Vérifier si le panier est vide
            if (document.querySelectorAll('.cart-item').length === 0) {
                location.reload();
            }
        } else {
            cartItem.style.opacity = '1';
            alert('Erreur lors de la suppression');
        }
    })
    .catch(error => {
        console.error('Erreur:', error);
        cartItem.style.opacity = '1';
        alert('Erreur de connexion');
    });
}

// Fonction pour mettre à jour le total
function updateTotal() {
    let total = 0;
    document.querySelectorAll('.cart-item-subtotal strong').forEach(el => {
        const value = parseFloat(el.textContent.replace('MAD', '').trim());
        if (!isNaN(value)) {
            total += value;
        }
    });
    document.getElementById('cart-total').textContent = total.toFixed(2) + ' MAD';
}

// Fonction pour mettre à jour le compteur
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

<style>
.cart-item {
    transition: opacity 0.3s ease;
}

.quantity-btn:disabled,
.btn-remove:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.quantity-btn:disabled:hover {
    background: var(--light-gray) !important;
    transform: none !important;
}
</style>

<?php include 'includes/footer.php'; ?>