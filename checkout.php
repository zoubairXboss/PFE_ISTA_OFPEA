<?php
session_start();
require 'config/database.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'checkout.php';
    header('Location: login.php');
    exit;
}

// Récupérer les informations de l'utilisateur
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$USER = $stmt->fetch(PDO::FETCH_ASSOC);

// Vérifier si l'utilisateur existe
if (!$USER) {
    header('Location: login.php');
    exit;
}

// Récupérer les articles du panier
$stmt = $pdo->prepare("
    SELECT c.*, p.name, p.price, p.stock 
    FROM cart c 
    JOIN products p ON c.product_id = p.id 
    WHERE c.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$cart_items = $stmt->fetchAll();

if (empty($cart_items)) {
    header('Location: cart.php');
    exit;
}

// Calculer le total
$total = 0;
foreach ($cart_items as $item) {
    $total += $item['price'] * $item['quantity'];
}

// Initialiser les variables du formulaire
$phone = $_POST['phone'] ?? $USER['phone'] ?? '';
$address = $_POST['address'] ?? $USER['address'] ?? '';
$city = $_POST['city'] ?? '';
$zip = $_POST['zip'] ?? '';
$error = '';
$success = '';

// Traitement de la commande
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Valider les champs requis
    $errors = [];
    
    if (empty($_POST['phone'])) {
        $errors[] = "Le téléphone est requis";
    }
    if (empty($_POST['address'])) {
        $errors[] = "L'adresse est requise";
    }
    if (empty($_POST['city'])) {
        $errors[] = "La ville est requise";
    }
    if (empty($_POST['zip'])) {
        $errors[] = "Le code postal est requis";
    }
    
    if (empty($errors)) {
        $shipping_address = $_POST['address'] . ', ' . $_POST['city'] . ', ' . $_POST['zip'];
        $payment_method = 'cash'; // Forcé à cash
        
        // Générer un numéro de commande unique
        $order_number = 'ORD-' . date('Ymd') . '-' . strtoupper(uniqid());
        
        try {
            $pdo->beginTransaction();
            
            // 1. D'abord, mettre à jour les informations de l'utilisateur
            $stmt = $pdo->prepare("
                UPDATE users 
                SET phone = ?, address = ? 
                WHERE id = ?
            ");
            $stmt->execute([$_POST['phone'], $_POST['address'], $_SESSION['user_id']]);
            
            // 2. Créer la commande
            $stmt = $pdo->prepare("
                INSERT INTO orders (user_id, order_number, total_amount, shipping_address, payment_method) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$_SESSION['user_id'], $order_number, $total, $shipping_address, $payment_method]);
            $order_id = $pdo->lastInsertId();
            
            // 3. Ajouter les articles à la commande et mettre à jour le stock
            foreach ($cart_items as $item) {
                // Vérifier le stock
                if ($item['quantity'] > $item['stock']) {
                    throw new Exception("Stock insuffisant pour " . $item['name']);
                }
                
                // Ajouter l'article à la commande
                $stmt = $pdo->prepare("
                    INSERT INTO order_items (order_id, product_id, quantity, price) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$order_id, $item['product_id'], $item['quantity'], $item['price']]);
                
                // Mettre à jour le stock (diminution)
                $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
            
            // 4. Vider le panier
            $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            
            $pdo->commit();
            
            // Message de succès optionnel
            $success = "Commande confirmée et profil mis à jour !";
            
            // Rediriger vers la page de confirmation
            $_SESSION['order_success'] = $order_number;
            header('Location: order_confirmation.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Une erreur est survenue lors de la commande : " . $e->getMessage();
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Annulation de la commande (retour au panier)
if (isset($_GET['cancel'])) {
    header('Location: cart.php');
    exit;
}
?>

<?php include 'includes/header.php'; ?>

<style>
.checkout-container {
    max-width: 1200px;
    margin: 2rem auto;
    padding: 0 1rem;
}

.checkout-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 2rem;
}

.checkout-form {
    background: white;
    padding: 2rem;
    border-radius: 10px;
    box-shadow: var(--shadow);
}

.checkout-form h2 {
    color: var(--primary-blue);
    margin-bottom: 1.5rem;
    font-size: 1.3rem;
    border-bottom: 2px solid #f0f0f0;
    padding-bottom: 0.5rem;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
}

.readonly-field {
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
    padding: 0.8rem;
    border-radius: 5px;
    color: #666;
    width: 100%;
}

.error-message {
    background: #f8d7da;
    color: #721c24;
    padding: 1rem;
    margin-bottom: 1.5rem;
    border-radius: 5px;
    border: 1px solid #f5c6cb;
}

.success-message {
    background: #d4edda;
    color: #155724;
    padding: 1rem;
    margin-bottom: 1.5rem;
    border-radius: 5px;
    border: 1px solid #c3e6cb;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.payment-info {
    background: #f8f9fa;
    padding: 1rem;
    border-radius: 5px;
    margin: 1rem 0;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: #28a745;
    font-weight: 500;
}

.payment-info i {
    font-size: 1.2rem;
}

.summary-card {
    background: white;
    padding: 2rem;
    border-radius: 10px;
    box-shadow: var(--shadow);
    position: sticky;
    top: 100px;
}

.summary-card h2 {
    color: var(--primary-blue);
    margin-bottom: 1.5rem;
    font-size: 1.3rem;
    border-bottom: 2px solid #f0f0f0;
    padding-bottom: 0.5rem;
}

.summary-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.8rem 0;
    border-bottom: 1px solid #eee;
}

.summary-item .product-name {
    font-weight: 600;
}

.summary-item .product-quantity {
    color: #666;
    font-size: 0.9rem;
}

.summary-item .product-price {
    color: var(--primary-blue);
    font-weight: 600;
}

.summary-total {
    margin-top: 2rem;
    padding-top: 1rem;
    border-top: 2px solid #ddd;
    font-size: 1.3rem;
    font-weight: bold;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.summary-total .total-price {
    color: var(--primary-blue);
}

.btn-submit {
    width: 100%;
    padding: 1rem;
    background: var(--primary-blue);
    color: white;
    border: none;
    border-radius: 5px;
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.3s;
    margin-top: 2rem;
}

.btn-submit:hover {
    background: #003d8a;
}

.btn-cancel {
    width: 100%;
    padding: 1rem;
    background: #6c757d;
    color: white;
    border: none;
    border-radius: 5px;
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.3s;
    margin-top: 1rem;
    text-decoration: none;
    display: inline-block;
    text-align: center;
}

.btn-cancel:hover {
    background: #5a6268;
}

.required-star {
    color: #dc3545;
    margin-left: 0.2rem;
}

.info-hint {
    font-size: 0.85rem;
    color: #666;
    margin-top: 0.3rem;
    display: flex;
    align-items: center;
    gap: 0.3rem;
}

.info-hint i {
    color: var(--primary-blue);
}

.profile-update-note {
    background: #e7f3ff;
    border-left: 4px solid var(--primary-blue);
    padding: 0.8rem;
    margin: 1rem 0;
    border-radius: 5px;
    font-size: 0.9rem;
    color: #004085;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

@media (max-width: 768px) {
    .checkout-grid {
        grid-template-columns: 1fr;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .summary-card {
        position: static;
    }
}
</style>

<div class="checkout-container">
    <h1 class="section-title">Finaliser la commande</h1>

    <?php if ($error): ?>
        <div class="error-message">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success-message">
            <i class="fas fa-check-circle"></i>
            <?php echo $success; ?>
        </div>
    <?php endif; ?>

    <div class="checkout-grid">
        <!-- Formulaire de livraison -->
        <div class="checkout-form">
            <h2><i class="fas fa-truck"></i> Adresse de livraison</h2>
            
            <div class="profile-update-note">
                <i class="fas fa-info-circle"></i>
                Vos informations seront automatiquement mises à jour dans votre profil.
            </div>
            
            <form method="POST" action="" id="checkoutForm">
                <div class="form-group">
                    <label for="full_name">Nom complet</label>
                    <div class="readonly-field">
                        <i class="fas fa-user" style="margin-right: 0.5rem; color: #666;"></i>
                        <?php echo htmlspecialchars($USER['full_name'] ?? $USER['username'] ?? ''); ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <div class="readonly-field">
                        <i class="fas fa-envelope" style="margin-right: 0.5rem; color: #666;"></i>
                        <?php echo htmlspecialchars($USER['email'] ?? ''); ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="phone">
                        Téléphone <span class="required-star">*</span>
                    </label>
                    <input type="tel" id="phone" name="phone" class="form-control" 
                           value="<?php echo htmlspecialchars($phone); ?>" 
                           placeholder="Ex: 06 12 34 56 78" required>
                    <div class="info-hint">
                        <i class="fas fa-info-circle"></i>
                        Ce numéro sera sauvegardé dans votre profil
                    </div>
                </div>

                <div class="form-group">
                    <label for="address">
                        Adresse <span class="required-star">*</span>
                    </label>
                    <textarea id="address" name="address" class="form-control" rows="3" 
                              placeholder="Numéro et nom de rue" required><?php echo htmlspecialchars($address); ?></textarea>
                    <div class="info-hint">
                        <i class="fas fa-info-circle"></i>
                        Cette adresse sera sauvegardée dans votre profil
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="city">
                            Ville <span class="required-star">*</span>
                        </label>
                        <input type="text" id="city" name="city" class="form-control" 
                               value="<?php echo htmlspecialchars($city); ?>" 
                               placeholder="Ex: Casablanca" required>
                    </div>

                    <div class="form-group">
                        <label for="zip">
                            Code postal <span class="required-star">*</span>
                        </label>
                        <input type="text" id="zip" name="zip" class="form-control" 
                               value="<?php echo htmlspecialchars($zip); ?>" 
                               placeholder="Ex: 20000" required>
                    </div>
                </div>

                <h2 style="margin-top: 2rem;"><i class="fas fa-credit-card"></i> Mode de paiement</h2>

                <div class="payment-info">
                    <i class="fas fa-money-bill-wave"></i>
                    Paiement à la livraison (Cash on Delivery)
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fas fa-check-circle"></i>
                    Confirmer la commande
                </button>
            </form>
        </div>

        <!-- Récapitulatif de la commande -->
        <div class="summary-card">
            <h2><i class="fas fa-shopping-bag"></i> Votre commande</h2>
            
            <?php foreach ($cart_items as $item): ?>
            <div class="summary-item">
                <div>
                    <span class="product-name"><?php echo htmlspecialchars($item['name']); ?></span>
                    <br>
                    <span class="product-quantity">x<?php echo $item['quantity']; ?></span>
                </div>
                <span class="product-price">
                    <?php echo number_format($item['price'] * $item['quantity'], 2); ?> MAD
                </span>
            </div>
            <?php endforeach; ?>

            <div class="summary-total">
                <span>Total</span>
                <span class="total-price"><?php echo number_format($total, 2); ?> MAD</span>
            </div>

            <!-- Bouton d'annulation -->
            <a href="?cancel=1" class="btn-cancel" onclick="return confirm('Êtes-vous sûr de vouloir annuler votre commande ? Vos articles resteront dans le panier.')">
                <i class="fas fa-times-circle"></i>
                Annuler la commande
            </a>

            <div style="margin-top: 1rem; padding: 1rem; background: #f8f9fa; border-radius: 5px; font-size: 0.9rem; color: #666;">
                <i class="fas fa-info-circle" style="color: var(--primary-blue);"></i>
                En validant votre commande, vous acceptez nos conditions générales de vente.
            </div>
        </div>
    </div>
</div>

<script>
// Validation côté client - SANS REGEX
document.getElementById('checkoutForm')?.addEventListener('submit', function(e) {
    const phone = document.getElementById('phone').value.trim();
    const address = document.getElementById('address').value.trim();
    const city = document.getElementById('city').value.trim();
    const zip = document.getElementById('zip').value.trim();
    
    let errors = [];
    
    if (!phone) errors.push('Le téléphone est requis');
    if (!address) errors.push('L\'adresse est requise');
    if (!city) errors.push('La ville est requise');
    if (!zip) errors.push('Le code postal est requis');
    
    // PLUS DE VALIDATION DU FORMAT DU TÉLÉPHONE
    
    if (errors.length > 0) {
        e.preventDefault();
        alert('Veuillez remplir tous les champs requis:\n' + errors.join('\n'));
        return false;
    }
});

// Désactiver le bouton de confirmation après clic pour éviter les doubles envois
document.getElementById('checkoutForm')?.addEventListener('submit', function() {
    const submitBtn = this.querySelector('.btn-submit');
    if (submitBtn && !submitBtn.disabled) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Traitement...';
    }
});
</script>

<?php include 'includes/footer.php'; ?>