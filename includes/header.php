<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config/database.php';

// Récupérer le nombre d'articles dans le panier
$cart_count = 0;
$username = '';
$display_name = '';

if (isset($_SESSION['user_id'])) {
    // Récupérer le nom d'utilisateur
    $stmt = $pdo->prepare("SELECT username, full_name FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    $username = $user['full_name'] ?: $user['username'];
    
    // Créer un nom tronqué (max 10 caractères)
    $display_name = mb_strlen($username) > 10 ? mb_substr($username, 0, 8) . '...' : $username;
    
    // Récupérer le nombre d'articles
    $stmt = $pdo->prepare("SELECT SUM(quantity) as count FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $result = $stmt->fetch();
    $cart_count = $result['count'] ?? 0;
    
} elseif (isset($_SESSION['cart_session'])) {
    $stmt = $pdo->prepare("SELECT SUM(quantity) as count FROM cart WHERE session_id = ?");
    $stmt->execute([$_SESSION['cart_session']]);
    $result = $stmt->fetch();
    $cart_count = $result['count'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OFPEA Shop Maroc</title>
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Style pour l'avatar utilisateur */
        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--primary-blue);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        /* Style pour le conteneur des infos utilisateur (optionnel) */
        .user-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.3rem 0.8rem;
            background: #f8f9fa;
            border-radius: 50px;
            transition: background 0.2s;
            text-decoration: none;
            color: #333;
        }

        .user-info:hover {
            background: #e9ecef;
        }

        /* Style pour le nom d'utilisateur tronqué */
        .user-name {
            font-size: 0.9rem;
            font-weight: 500;
            color: #333;
            max-width: 100px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Tooltip pour le nom complet */
        .user-info {
            position: relative;
        }

        .user-info:hover .user-name-tooltip {
            visibility: visible;
            opacity: 1;
            transform: translateY(0);
        }

        .user-name-tooltip {
            visibility: hidden;
            opacity: 0;
            position: absolute;
            bottom: -30px;
            left: 50%;
            transform: translateX(-50%) translateY(-5px);
            background: #333;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            white-space: nowrap;
            transition: all 0.2s;
            z-index: 1000;
            pointer-events: none;
        }

        .user-name-tooltip::before {
            content: '';
            position: absolute;
            top: -5px;
            left: 50%;
            transform: translateX(-50%);
            border-left: 5px solid transparent;
            border-right: 5px solid transparent;
            border-bottom: 5px solid #333;
        }

        /* Responsive pour mobile */
        @media (max-width: 768px) {
            .user-name {
                display: none;
            }
            
            .user-info {
                padding: 0.3rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <nav>
            <!-- Logo -->
            <div class="logo">
                <a href="index.php">OFP<span>EA</span></a>
            </div>
            
            <!-- Navigation -->
            <ul class="nav-links">
                <li><a href="index.php">Accueil</a></li>
                <li><a href="shop.php">Boutique</a></li>
                <li><a href="contact.php">Contact</a></li>
            </ul>
            
            <!-- Icônes navigation -->
            <div class="nav-icons">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <!-- Lien vers le profil au clic sur le nom/avatar -->
                    <a href="profile.php" class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(mb_substr($username, 0, 1)); ?>
                        </div>
                        <span class="user-name" title="<?php echo htmlspecialchars($username); ?>">
                            <?php echo htmlspecialchars($display_name); ?>
                        </span>
                        <span class="user-name-tooltip">
                            <?php echo htmlspecialchars($username); ?>
                        </span>
                    </a>
                    
                    <a href="orders.php" title="Mes commandes">
                        <i class="fas fa-box"></i>
                    </a>
                    
                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <a href="admin/dashboard.php" title="Administration">
                            <i class="fas fa-cog"></i>
                        </a>
                    <?php endif; ?>
                    
                    <a href="logout.php" title="Déconnexion">
                        <i class="fas fa-sign-out-alt"></i>
                    </a>
                    
                <?php else: ?>
                    <!-- Utilisateur non connecté - seulement login -->
                    <a href="login.php" title="Connexion">
                        <i class="fas fa-user"></i>
                    </a>
                <?php endif; ?>
                
                <!-- Panier -->
                <a href="cart.php" class="cart-icon">
                    <i class="fas fa-shopping-cart"></i>
                    <span class="cart-count"><?php echo $cart_count; ?></span>
                </a>
            </div>
        </nav>
    </header>
    <main>