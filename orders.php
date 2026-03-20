<?php
session_start();
require_once 'config/database.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_after_login'] = 'orders.php';
    redirect('login.php');
}

// Récupérer toutes les commandes de l'utilisateur
$stmt = $pdo->prepare("
    SELECT * FROM orders 
    WHERE user_id = ? 
    ORDER BY created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll();

// Statistiques des commandes
$total_orders = count($orders);
$total_spent = 0;
$pending_orders = 0;

foreach ($orders as $order) {
    $total_spent += $order['total_amount'];
    if ($order['status'] === 'pending') {
        $pending_orders++;
    }
}
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <h1 class="section-title">Mes commandes</h1>

    <!-- Statistiques utilisateur -->
    <?php if ($total_orders > 0): ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 3rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow); text-align: center;">
            <i class="fas fa-shopping-bag" style="font-size: 2rem; color: var(--primary-blue);"></i>
            <h3 style="margin: 1rem 0;">Total commandes</h3>
            <p style="font-size: 2rem; font-weight: bold;"><?php echo $total_orders; ?></p>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow); text-align: center;">
            <i class="fas fa-clock" style="font-size: 2rem; color: #ffc107;"></i>
            <h3 style="margin: 1rem 0;">En attente</h3>
            <p style="font-size: 2rem; font-weight: bold;"><?php echo $pending_orders; ?></p>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: var(--shadow); text-align: center;">
            <i class="fas fa-chart-line" style="font-size: 2rem; color: #28a745;"></i>
            <h3 style="margin: 1rem 0;">Total dépensé</h3>
            <p style="font-size: 2rem; font-weight: bold;"><?php echo number_format($total_spent, 2); ?> MAD</p>
        </div>
    </div>
    <?php endif; ?>

    <?php if (empty($orders)): ?>
        <!-- Aucune commande -->
        <div style="text-align: center; padding: 4rem 2rem; background: white; border-radius: 10px; box-shadow: var(--shadow);">
            <i class="fas fa-box-open" style="font-size: 5rem; color: #ccc; margin-bottom: 2rem;"></i>
            <h2 style="margin-bottom: 1rem;">Aucune commande pour le moment</h2>
            <p style="color: #666; margin-bottom: 2rem;">Découvrez nos produits et passez votre première commande !</p>
            <a href="shop.php" class="btn">Découvrir nos produits</a>
        </div>
    <?php else: ?>
        <!-- Liste des commandes -->
        <div style="background: white; border-radius: 15px; box-shadow: var(--shadow); overflow: hidden;">
            <?php foreach ($orders as $index => $order): ?>
            <div style="border-bottom: <?php echo $index < count($orders) - 1 ? '1px solid #eee' : 'none'; ?>;">
                <!-- En-tête de commande -->
                <div style="padding: 1.5rem; background: #f8f9fa; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                    <div>
                        <span style="font-weight: bold; color: var(--primary-blue);">N° <?php echo $order['order_number']; ?></span>
                        <span style="color: #666; margin-left: 1rem;">
                            <i class="far fa-calendar"></i> <?php echo date('d/m/Y', strtotime($order['created_at'])); ?>
                        </span>
                    </div>
                    <div style="display: flex; gap: 1rem; align-items: center;">
                        <!-- Statut -->
                        <?php
                        $status_colors = [
                            'pending' => ['#ffc107', 'En attente'],
                            'processing' => ['#17a2b8', 'En traitement'],
                            'shipped' => ['#007bff', 'Expédiée'],
                            'delivered' => ['#28a745', 'Livrée'],
                            'cancelled' => ['#dc3545', 'Annulée']
                        ];
                        $color = $status_colors[$order['status']][0];
                        $label = $status_colors[$order['status']][1];
                        ?>
                        <span style="background: <?php echo $color; ?>; color: white; padding: 0.5rem 1rem; border-radius: 50px; font-size: 0.9rem;">
                            <?php echo $label; ?>
                        </span>
                        <span style="font-weight: bold; font-size: 1.2rem;">
                            <?php echo number_format($order['total_amount'], 2); ?> MAD
                        </span>
                    </div>
                </div>

                <!-- Détails de la commande (récupération des articles) -->
                <?php
                $stmt_items = $pdo->prepare("
                    SELECT oi.*, p.name, p.image 
                    FROM order_items oi
                    JOIN products p ON oi.product_id = p.id
                    WHERE oi.order_id = ?
                    LIMIT 3
                ");
                $stmt_items->execute([$order['id']]);
                $items = $stmt_items->fetchAll();
                
                // Compter le nombre total d'articles
                $stmt_count = $pdo->prepare("SELECT COUNT(*) as count FROM order_items WHERE order_id = ?");
                $stmt_count->execute([$order['id']]);
                $total_items = $stmt_count->fetch()['count'];
                ?>

                <!-- Aperçu des produits -->
                <div style="padding: 1.5rem;">
                    <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem;">
                        <?php foreach ($items as $item): ?>
                        <div style="display: flex; align-items: center; gap: 0.5rem; background: #f8f9fa; padding: 0.5rem; border-radius: 5px;">
                            <img src="assets/images/products/<?php echo $item['image']; ?>" 
                                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                                 style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;"
                                 onerror="this.src='https://via.placeholder.com/50x50?text=Produit'">
                            <div>
                                <div style="font-weight: 500;"><?php echo htmlspecialchars($item['name']); ?></div>
                                <small><?php echo $item['quantity']; ?> x <?php echo number_format($item['price'], 2); ?> MAD</small>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        
                        <?php if ($total_items > 3): ?>
                        <div style="display: flex; align-items: center; background: #f8f9fa; padding: 0.5rem 1rem; border-radius: 5px;">
                            <span style="color: #666;">+<?php echo $total_items - 3; ?> autre(s) article(s)</span>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Actions -->
                    <div style="display: flex; gap: 1rem; justify-content: flex-end;">
                        <a href="order_details.php?id=<?php echo $order['id']; ?>" class="btn" style="padding: 0.5rem 1.5rem;">
                            <i class="fas fa-eye"></i> Détails
                        </a>
                        <?php if ($order['status'] === 'pending'): ?>
                        <button onclick="cancelOrder(<?php echo $order['id']; ?>)" class="btn" style="padding: 0.5rem 1.5rem; background: #dc3545;">
                            <i class="fas fa-times"></i> Annuler
                        </button>
                        <?php endif; ?>
                        <?php if ($order['status'] === 'delivered'): ?>
                        <button onclick="reorder(<?php echo $order['id']; ?>)" class="btn" style="padding: 0.5rem 1.5rem; background: #28a745;">
                            <i class="fas fa-redo"></i> Commander à nouveau
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Résumé des commandes -->
        <div style="margin-top: 2rem; text-align: right;">
            <p style="color: #666;">
                <i class="fas fa-info-circle"></i> 
                Pour toute question concernant vos commandes, contactez notre service client
            </p>
        </div>
    <?php endif; ?>
</div>

<!-- Script pour les actions -->
<script>
// Annuler une commande
async function cancelOrder(orderId) {
    if (!confirm('Êtes-vous sûr de vouloir annuler cette commande ?')) return;
    
    try {
        const response = await fetch('ajax/cancel_order.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ order_id: orderId })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showNotification('Commande annulée avec succès', 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            showNotification(data.message || 'Erreur lors de l\'annulation', 'error');
        }
    } catch (error) {
        console.error('Erreur:', error);
        showNotification('Erreur de connexion', 'error');
    }
}

// Commander à nouveau (réajouter au panier)
async function reorder(orderId) {
    try {
        const response = await fetch('ajax/reorder.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ order_id: orderId })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showNotification('Produits ajoutés au panier', 'success');
            setTimeout(() => window.location.href = 'cart.php', 1500);
        } else {
            showNotification(data.message || 'Erreur lors de la commande', 'error');
        }
    } catch (error) {
        console.error('Erreur:', error);
        showNotification('Erreur de connexion', 'error');
    }
}

// Fonction de notification (copiée de script.js)
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = 'notification';
    
    switch(type) {
        case 'success':
            notification.style.background = '#28a745';
            break;
        case 'error':
            notification.style.background = '#dc3545';
            break;
        default:
            notification.style.background = '#0051ba';
    }
    
    notification.textContent = message;
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.remove();
    }, 3000);
}
</script>

<style>
/* Animation pour les notifications */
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

.notification {
    position: fixed;
    top: 20px;
    right: 20px;
    color: white;
    padding: 1rem 2rem;
    border-radius: 50px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    animation: slideIn 0.3s ease;
    z-index: 9999;
    font-weight: 600;
}

/* Responsive */
@media (max-width: 768px) {
    .notification {
        left: 20px;
        right: 20px;
        text-align: center;
    }
}
</style>

<?php include 'includes/footer.php'; ?>