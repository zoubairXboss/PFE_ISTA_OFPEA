<?php
session_start();
require_once 'config/database.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$utilisateur_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Récupérer les informations de l'utilisateur
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$utilisateur_id]);
$utilisateur = $stmt->fetch();

if (!$utilisateur) {
    header('Location: logout.php');
    exit;
}

// Traitement du formulaire de modification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    // Validation email
    if (empty($email)) {
        $errors[] = "L'email est requis";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Email invalide";
    } else {
        // Vérifier si l'email existe déjà (sauf pour l'utilisateur actuel)
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $utilisateur_id]);
        if ($stmt->fetch()) {
            $errors[] = "Cet email est déjà utilisé";
        }
    }
    
    // Validation téléphone
    if (empty($phone)) {
        $errors[] = "Le téléphone est requis";
    }
    
    // Validation mot de passe (si modification)
    if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
        if (empty($current_password)) {
            $errors[] = "Le mot de passe actuel est requis";
        } elseif (!password_verify($current_password, $utilisateur['password'])) {
            $errors[] = "Mot de passe actuel incorrect";
        }
        
        if (empty($new_password)) {
            $errors[] = "Le nouveau mot de passe est requis";
        } elseif (strlen($new_password) < 6) {
            $errors[] = "Le nouveau mot de passe doit contenir au moins 6 caractères";
        }
        
        if ($new_password !== $confirm_password) {
            $errors[] = "Les mots de passe ne correspondent pas";
        }
    }
    
    if (empty($errors)) {
        try {
            // Mise à jour des informations
            if (!empty($new_password)) {
                // Mise à jour avec nouveau mot de passe
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET full_name = ?, email = ?, phone = ?, address = ?, password = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$full_name, $email, $phone, $address, $hashed_password, $utilisateur_id]);
                $success = "Vos informations ont été mises à jour avec succès (mot de passe modifié)";
            } else {
                // Mise à jour sans mot de passe
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET full_name = ?, email = ?, phone = ?, address = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$full_name, $email, $phone, $address, $utilisateur_id]);
                $success = "Vos informations ont été mises à jour avec succès";
            }
            
            // Mettre à jour la session
            $_SESSION['username'] = $utilisateur['username'];
            
            // Recharger les informations
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$utilisateur_id]);
            $utilisateur = $stmt->fetch();
            
        } catch (Exception $e) {
            $error = "Une erreur est survenue lors de la mise à jour";
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Récupérer les statistiques de l'utilisateur
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_orders,
        COALESCE(SUM(total_amount), 0) as total_spent,
        MAX(created_at) as last_order_date
    FROM orders 
    WHERE user_id = ?
");
$stmt->execute([$utilisateur_id]);
$stats = $stmt->fetch();

// Récupérer les dernières commandes
$stmt = $pdo->prepare("
    SELECT * FROM orders 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmt->execute([$utilisateur_id]);
$recent_orders = $stmt->fetchAll();

// Récupérer les avis récents
$stmt = $pdo->prepare("
    SELECT r.*, p.name as product_name, p.image as product_image 
    FROM reviews r
    JOIN products p ON r.product_id = p.id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
    LIMIT 5
");
$stmt->execute([$utilisateur_id]);
$recent_reviews = $stmt->fetchAll();
?>

<?php include 'includes/header.php'; ?>

<style>
.profile-container {
    max-width: 1200px;
    margin: 2rem auto;
    padding: 0 1rem;
}

.profile-header {
    background: white;
    border-radius: 15px;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    gap: 2rem;
    flex-wrap: wrap;
}

.profile-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--primary-blue), #003d8a);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 3rem;
    font-weight: bold;
    box-shadow: 0 5px 15px rgba(0,81,186,0.3);
}

.profile-info {
    flex: 1;
}

.profile-info h1 {
    margin: 0 0 0.5rem 0;
    font-size: 2rem;
}

.profile-info .username {
    color: #666;
    font-size: 1.1rem;
    margin-bottom: 0.5rem;
}

.profile-info .member-since {
    color: #999;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 0.3rem;
}

.profile-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.stat-card {
    background: white;
    padding: 1.5rem;
    border-radius: 10px;
    box-shadow: var(--shadow);
    text-align: center;
    transition: transform 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-icon {
    font-size: 2rem;
    color: var(--primary-blue);
    margin-bottom: 0.5rem;
}

.stat-value {
    font-size: 2rem;
    font-weight: bold;
    color: var(--primary-blue);
}

.stat-label {
    color: #666;
    font-size: 0.9rem;
}

.profile-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 2rem;
    margin-bottom: 2rem;
}

.profile-section {
    background: white;
    padding: 2rem;
    border-radius: 10px;
    box-shadow: var(--shadow);
}

.profile-section h2 {
    color: var(--primary-blue);
    margin-bottom: 1.5rem;
    font-size: 1.3rem;
    border-bottom: 2px solid #f0f0f0;
    padding-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-group {
    margin-bottom: 1.5rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 600;
    color: #333;
}

.form-group label i {
    color: var(--primary-blue);
    margin-right: 0.3rem;
}

.form-control {
    width: 100%;
    padding: 0.8rem;
    border: 1px solid #ddd;
    border-radius: 5px;
    font-size: 1rem;
    transition: border-color 0.3s;
}

.form-control:focus {
    outline: none;
    border-color: var(--primary-blue);
    box-shadow: 0 0 0 3px rgba(0,81,186,0.1);
}

.form-control:read-only {
    background: #f8f9fa;
    cursor: not-allowed;
}

.btn-save {
    background: var(--primary-blue);
    color: white;
    border: none;
    padding: 1rem 2rem;
    border-radius: 5px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.3s;
    width: 100%;
    margin-top: 1rem;
}

.btn-save:hover {
    background: #003d8a;
}

.btn-cancel {
    background: #6c757d;
    color: white;
    border: none;
    padding: 1rem 2rem;
    border-radius: 5px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.3s;
    width: 100%;
    margin-top: 0.5rem;
}

.btn-cancel:hover {
    background: #5a6268;
}

.password-section {
    margin-top: 2rem;
    padding-top: 2rem;
    border-top: 1px solid #eee;
}

.password-section h3 {
    color: var(--primary-blue);
    margin-bottom: 1.5rem;
    font-size: 1.1rem;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    padding: 1rem;
    border-radius: 5px;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    border: 1px solid #c3e6cb;
}

.alert-error {
    background: #f8d7da;
    color: #721c24;
    padding: 1rem;
    border-radius: 5px;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    border: 1px solid #f5c6cb;
}

.order-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem 0;
    border-bottom: 1px solid #eee;
}

.order-item:last-child {
    border-bottom: none;
}

.order-number {
    font-weight: 600;
    color: var(--primary-blue);
    text-decoration: none;
}

.order-number:hover {
    text-decoration: underline;
}

.order-date {
    color: #666;
    font-size: 0.9rem;
}

.order-total {
    font-weight: 600;
    color: #28a745;
}

.order-status {
    display: inline-block;
    padding: 0.2rem 0.8rem;
    border-radius: 50px;
    font-size: 0.8rem;
    font-weight: 500;
}

.status-pending {
    background: #fff3cd;
    color: #856404;
}

.status-processing {
    background: #d1ecf1;
    color: #0c5460;
}

.status-shipped {
    background: #cce5ff;
    color: #004085;
}

.status-delivered {
    background: #d4edda;
    color: #155724;
}

.status-cancelled {
    background: #f8d7da;
    color: #721c24;
}

.review-item {
    display: flex;
    gap: 1rem;
    padding: 1rem 0;
    border-bottom: 1px solid #eee;
}

.review-item:last-child {
    border-bottom: none;
}

.review-product-img {
    width: 60px;
    height: 60px;
    object-fit: cover;
    border-radius: 5px;
}

.review-content {
    flex: 1;
}

.review-product-name {
    font-weight: 600;
    margin-bottom: 0.3rem;
}

.review-rating {
    color: #ffc107;
    margin-bottom: 0.3rem;
}

.review-rating i {
    margin-right: 0.2rem;
}

.review-comment {
    color: #666;
    font-size: 0.9rem;
}

.review-date {
    color: #999;
    font-size: 0.8rem;
    margin-top: 0.3rem;
}

.view-all-link {
    display: block;
    text-align: center;
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #eee;
    color: var(--primary-blue);
    text-decoration: none;
    font-weight: 600;
}

.view-all-link:hover {
    text-decoration: underline;
}

@media (max-width: 768px) {
    .profile-grid {
        grid-template-columns: 1fr;
    }
    
    .profile-header {
        flex-direction: column;
        text-align: center;
    }
    
    .profile-info {
        text-align: center;
    }
}
</style>

<div class="profile-container">
    <!-- En-tête du profil -->
    <div class="profile-header">
        <div class="profile-avatar">
            <?php echo strtoupper(substr($utilisateur['username'], 0, 1)); ?>
        </div>
        <div class="profile-info">
            <h1><?php echo htmlspecialchars($utilisateur['full_name'] ?: $utilisateur['username']); ?></h1>
            <div class="username">
                <i class="fas fa-user"></i> @<?php echo htmlspecialchars($utilisateur['username']); ?>
                <?php if ($utilisateur['role'] === 'admin'): ?>
                    <span style="background: #dc3545; color: white; padding: 0.2rem 0.5rem; border-radius: 50px; font-size: 0.7rem; margin-left: 0.5rem;">
                        Administrateur
                    </span>
                <?php endif; ?>
            </div>
            <div class="member-since">
                <i class="far fa-calendar-alt"></i>
                Membre depuis le <?php echo date('d/m/Y', strtotime($utilisateur['created_at'])); ?>
            </div>
        </div>
    </div>

    <!-- Messages flash -->
    <?php if ($success): ?>
        <div class="alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo $success; ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert-error">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <!-- Statistiques -->
    <div class="profile-stats">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-shopping-bag"></i>
            </div>
            <div class="stat-value"><?php echo $stats['total_orders']; ?></div>
            <div class="stat-label">Commandes totales</div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-coins"></i>
            </div>
            <div class="stat-value"><?php echo number_format($stats['total_spent'], 2); ?></div>
            <div class="stat-label">MAD dépensés</div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-star"></i>
            </div>
            <div class="stat-value"><?php echo count($recent_reviews); ?></div>
            <div class="stat-label">Avis donnés</div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-value"><?php echo $stats['last_order_date'] ? date('d/m', strtotime($stats['last_order_date'])) : '-'; ?></div>
            <div class="stat-label">Dernière commande</div>
        </div>
    </div>

    <!-- Grille principale -->
    <div class="profile-grid">
        <!-- Formulaire de modification -->
        <div class="profile-section">
            <h2><i class="fas fa-edit"></i> Modifier mes informations</h2>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Nom d'utilisateur</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($utilisateur['username']); ?>" readonly>
                    <small style="color: #666;">Le nom d'utilisateur ne peut pas être modifié</small>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-id-card"></i> Nom complet</label>
                    <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($utilisateur['full_name'] ?? ''); ?>" placeholder="Votre nom complet">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email *</label>
                    <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($utilisateur['email']); ?>" required>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Téléphone *</label>
                    <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($utilisateur['phone'] ?? ''); ?>" required placeholder="06 12 34 56 78">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-map-marker-alt"></i> Adresse</label>
                    <textarea name="address" class="form-control" rows="3" placeholder="Votre adresse"><?php echo htmlspecialchars($utilisateur['address'] ?? ''); ?></textarea>
                </div>
                
                <div class="password-section">
                    <h3><i class="fas fa-lock"></i> Modifier le mot de passe (optionnel)</h3>
                    
                    <div class="form-group">
                        <label>Mot de passe actuel</label>
                        <input type="password" name="current_password" class="form-control" placeholder="Laisser vide si inchangé">
                    </div>
                    
                    <div class="form-group">
                        <label>Nouveau mot de passe</label>
                        <input type="password" name="new_password" class="form-control" placeholder="Minimum 6 caractères">
                    </div>
                    
                    <div class="form-group">
                        <label>Confirmer le mot de passe</label>
                        <input type="password" name="confirm_password" class="form-control" placeholder="Confirmer le nouveau mot de passe">
                    </div>
                </div>
                
                <button type="submit" class="btn-save">
                    <i class="fas fa-save"></i> Enregistrer les modifications
                </button>
            </form>
        </div>
        
        <!-- Activité récente -->
        <div class="profile-section">
            <h2><i class="fas fa-history"></i> Activité récente</h2>
            
            <?php if (!empty($recent_orders)): ?>
                <h3 style="font-size: 1rem; margin: 1rem 0 0.5rem; color: #666;">
                    <i class="fas fa-shopping-cart"></i> Dernières commandes
                </h3>
                <?php foreach ($recent_orders as $order): ?>
                    <div class="order-item">
                        <div>
                            <a href="order_details.php?id=<?php echo $order['id']; ?>" class="order-number">
                                #<?php echo $order['order_number']; ?>
                            </a>
                            <div class="order-date">
                                <?php echo date('d/m/Y', strtotime($order['created_at'])); ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <div class="order-total"><?php echo number_format($order['total_amount'], 2); ?> MAD</div>
                            <div>
                                <?php
                                $status_class = '';
                                switch($order['status']) {
                                    case 'pending': $status_class = 'status-pending'; break;
                                    case 'processing': $status_class = 'status-processing'; break;
                                    case 'shipped': $status_class = 'status-shipped'; break;
                                    case 'delivered': $status_class = 'status-delivered'; break;
                                    case 'cancelled': $status_class = 'status-cancelled'; break;
                                }
                                ?>
                                <span class="order-status <?php echo $status_class; ?>">
                                    <?php 
                                    $labels = ['pending'=>'En attente', 'processing'=>'En traitement', 
                                              'shipped'=>'Expédiée', 'delivered'=>'Livrée', 'cancelled'=>'Annulée'];
                                    echo $labels[$order['status']];
                                    ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <?php if ($stats['total_orders'] > 5): ?>
                    <a href="orders.php" class="view-all-link">
                        Voir toutes mes commandes <i class="fas fa-arrow-right"></i>
                    </a>
                <?php endif; ?>
                
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 1rem;">
                    <i class="fas fa-box-open"></i> Aucune commande pour le moment
                </p>
            <?php endif; ?>
            
            <?php if (!empty($recent_reviews)): ?>
                <h3 style="font-size: 1rem; margin: 2rem 0 0.5rem; color: #666;">
                    <i class="fas fa-star"></i> Derniers avis
                </h3>
                <?php foreach ($recent_reviews as $review): ?>
                    <div class="review-item">
                        <img src="assets/images/products/<?php echo $review['product_image']; ?>" 
                             alt="<?php echo htmlspecialchars($review['product_name']); ?>"
                             class="review-product-img"
                             onerror="this.src='assets/images/placeholder.jpg'">
                        <div class="review-content">
                            <div class="review-product-name">
                                <a href="product.php?id=<?php echo $review['product_id']; ?>" style="color: var(--primary-blue); text-decoration: none;">
                                    <?php echo htmlspecialchars($review['product_name']); ?>
                                </a>
                            </div>
                            <div class="review-rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="<?php echo $i <= $review['rating'] ? 'fas fa-star' : 'far fa-star'; ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <div class="review-comment">
                                "<?php echo htmlspecialchars(substr($review['comment'], 0, 50)) . (strlen($review['comment']) > 50 ? '...' : ''); ?>"
                            </div>
                            <div class="review-date">
                                <?php echo date('d/m/Y', strtotime($review['created_at'])); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Confirmation avant modification
document.querySelector('form')?.addEventListener('submit', function(e) {
    const newPass = document.querySelector('input[name="new_password"]').value;
    const confirmPass = document.querySelector('input[name="confirm_password"]').value;
    
    if (newPass || confirmPass) {
        if (newPass !== confirmPass) {
            e.preventDefault();
            alert('Les mots de passe ne correspondent pas');
        }
    }
});
</script>

<?php include 'includes/footer.php'; ?>