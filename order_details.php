<?php
session_start();
require_once 'config/database.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

// Vérifier si l'ID de commande est fourni
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    redirect('orders.php');
}

$order_id = $_GET['id'];

// Récupérer les détails de la commande
$stmt = $pdo->prepare("
    SELECT * FROM orders 
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$order_id, $_SESSION['user_id']]);
$order = $stmt->fetch();

if (!$order) {
    $_SESSION['error'] = "Commande introuvable";
    redirect('orders.php');
}

// Récupérer les articles de la commande
$stmt = $pdo->prepare("
    SELECT oi.*, p.name, p.image, p.description 
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll();

// Récupérer les informations de l'utilisateur
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <!-- En-tête -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h1 style="margin-bottom: 0.5rem;">Détails de la commande</h1>
            <p style="color: #666;">N° <?php echo $order['order_number']; ?></p>
        </div>
        <div>
            <a href="orders.php" class="btn" style="background: #6c757d;">
                <i class="fas fa-arrow-left"></i> Retour aux commandes
            </a>
        </div>
    </div>

    <!-- Statut de la commande -->
    <div style="background: white; border-radius: 15px; padding: 2rem; margin-bottom: 2rem; box-shadow: var(--shadow);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <h3 style="margin-bottom: 0.5rem;">Statut de la commande</h3>
                <?php
                $status_config = [
                    'pending' => ['label' => 'En attente de validation', 'color' => '#ffc107', 'icon' => 'fa-clock', 'progress' => 25],
                    'processing' => ['label' => 'En cours de préparation', 'color' => '#17a2b8', 'icon' => 'fa-box', 'progress' => 50],
                    'shipped' => ['label' => 'Expédiée', 'color' => '#007bff', 'icon' => 'fa-truck', 'progress' => 75],
                    'delivered' => ['label' => 'Livrée', 'color' => '#28a745', 'icon' => 'fa-check-circle', 'progress' => 100],
                    'cancelled' => ['label' => 'Annulée', 'color' => '#dc3545', 'icon' => 'fa-times-circle', 'progress' => 0]
                ];
                $status = $status_config[$order['status']];
                ?>
                <div style="display: flex; align-items: center; gap: 1rem;">
                    <span style="background: <?php echo $status['color']; ?>20; color: <?php echo $status['color']; ?>; padding: 0.5rem 1rem; border-radius: 50px; font-weight: 600;">
                        <i class="fas <?php echo $status['icon']; ?>"></i> <?php echo $status['label']; ?>
                    </span>
                    <span style="color: #666;">Mis à jour le <?php echo date('d/m/Y à H:i', strtotime($order['created_at'])); ?></span>
                </div>
            </div>
            <div style="text-align: right;">
                <div style="font-size: 0.9rem; color: #666; margin-bottom: 0.3rem;">Total de la commande</div>
                <div style="font-size: 2rem; font-weight: bold; color: var(--primary-blue);">
                    <?php echo number_format($order['total_amount'], 2); ?> MAD
                </div>
            </div>
        </div>

        <!-- Barre de progression (sauf pour annulée) -->
        <?php if ($order['status'] !== 'cancelled'): ?>
        <div style="margin-top: 2rem;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                <span style="color: #666;">Commande reçue</span>
                <span style="color: #666;">En préparation</span>
                <span style="color: #666;">Expédiée</span>
                <span style="color: #666;">Livrée</span>
            </div>
            <div style="height: 8px; background: #e0e0e0; border-radius: 4px; position: relative;">
                <div style="width: <?php echo $status['progress']; ?>%; height: 100%; background: <?php echo $status['color']; ?>; border-radius: 4px; transition: width 0.3s ease;"></div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 2rem;">
        <!-- Articles commandés -->
        <div style="background: white; border-radius: 15px; padding: 2rem; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem;">Articles commandés</h2>
            
            <?php foreach ($items as $index => $item): ?>
            <div style="display: grid; grid-template-columns: 100px 1fr auto; gap: 1.5rem; padding: 1.5rem 0; <?php echo $index < count($items) - 1 ? 'border-bottom: 1px solid #eee;' : ''; ?>">
                <!-- Image -->
                <img src="assets/images/products/<?php echo $item['image']; ?>" 
                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                     style="width: 100px; height: 100px; object-fit: cover; border-radius: 10px;"
                     onerror="this.src='https://via.placeholder.com/100x100?text=Produit'">
                
                <!-- Détails -->
                <div>
                    <h3 style="margin-bottom: 0.5rem;"><?php echo htmlspecialchars($item['name']); ?></h3>
                    <p style="color: #666; margin-bottom: 0.5rem;"><?php echo htmlspecialchars(substr($item['description'], 0, 100)) . '...'; ?></p>
                    <div style="display: flex; gap: 1rem; color: #666;">
                        <span><i class="fas fa-box"></i> Quantité: <?php echo $item['quantity']; ?></span>
                        <span><i class="fas fa-tag"></i> Prix unitaire: <?php echo number_format($item['price'], 2); ?> MAD</span>
                    </div>
                </div>
                
                <!-- Total -->
                <div style="text-align: right;">
                    <div style="font-weight: bold; color: var(--primary-blue);">
                        <?php echo number_format($item['price'] * $item['quantity'], 2); ?> MAD
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Récapitulatif des prix -->
            <div style="margin-top: 2rem; padding-top: 2rem; border-top: 2px solid #eee;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 1rem;">
                    <span>Sous-total</span>
                    <span><?php echo number_format($order['total_amount'], 2); ?> MAD</span>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 1rem;">
                    <span>Frais de livraison</span>
                    <span>0.00 MAD</span>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 1.3rem; font-weight: bold; color: var(--primary-blue); margin-top: 1rem; padding-top: 1rem; border-top: 2px solid #eee;">
                    <span>Total</span>
                    <span><?php echo number_format($order['total_amount'], 2); ?> MAD</span>
                </div>
            </div>
        </div>

        <!-- Informations de livraison et paiement -->
        <div>
            <!-- Adresse de livraison -->
            <div style="background: white; border-radius: 15px; padding: 2rem; margin-bottom: 2rem; box-shadow: var(--shadow);">
                <h3 style="margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-map-marker-alt" style="color: var(--primary-blue);"></i>
                    Adresse de livraison
                </h3>
                <div style="color: #666;">
                    <p><strong><?php echo htmlspecialchars($user['full_name']); ?></strong></p>
                    <p><?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?></p>
                    <?php if (!empty($user['phone'])): ?>
                    <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($user['phone']); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Mode de paiement -->
            <div style="background: white; border-radius: 15px; padding: 2rem; margin-bottom: 2rem; box-shadow: var(--shadow);">
                <h3 style="margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-credit-card" style="color: var(--primary-blue);"></i>
                    Mode de paiement
                </h3>
                <div style="color: #666;">
                    <?php if ($order['payment_method'] === 'cash'): ?>
                        <p><i class="fas fa-money-bill-wave"></i> Paiement à la livraison</p>
                        <p style="font-size: 0.9rem; margin-top: 0.5rem;">Vous paierez à la réception de votre commande</p>
                    <?php else: ?>
                        <p><i class="fas fa-credit-card"></i> Carte bancaire</p>
                        <p style="font-size: 0.9rem; margin-top: 0.5rem;">Paiement sécurisé en ligne</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Actions -->
            <div style="background: white; border-radius: 15px; padding: 2rem; box-shadow: var(--shadow);">
                <h3 style="margin-bottom: 1rem;">Actions</h3>
                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    <?php if ($order['status'] === 'pending'): ?>
                    <button onclick="cancelOrder(<?php echo $order['id']; ?>)" class="btn" style="background: #dc3545;">
                        <i class="fas fa-times"></i> Annuler la commande
                    </button>
                    <?php endif; ?>
                    
                    <?php if ($order['status'] === 'delivered'): ?>
                    <button onclick="reorder(<?php echo $order['id']; ?>)" class="btn" style="background: #28a745;">
                        <i class="fas fa-redo"></i> Commander à nouveau
                    </button>
                    <?php endif; ?>
                    
                    <button onclick="window.print()" class="btn" style="background: #6c757d;">
                        <i class="fas fa-print"></i> Imprimer
                    </button>
                    
                    <a href="contact.php?order=<?php echo $order['order_number']; ?>" class="btn" style="background: transparent; color: var(--primary-blue); border: 2px solid var(--primary-blue);">
                        <i class="fas fa-headset"></i> Contacter le support
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Scripts pour les actions -->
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

// Commander à nouveau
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

// Notification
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

// Impression
window.onload = function() {
    // Ajouter classe d'impression
    const style = document.createElement('style');
    style.textContent = `
        @media print {
            header, footer, .btn, .nav-icons, .admin-sidebar {
                display: none !important;
            }
            body {
                background: white;
            }
            .container {
                padding: 0;
                margin: 0;
            }
        }
    `;
    document.head.appendChild(style);
}
</script>

<style>
@media print {
    header, footer, .btn, .nav-icons {
        display: none !important;
    }
    body {
        background: white;
    }
    .container {
        padding: 0;
        margin: 0;
    }
}
</style>

<?php include 'includes/footer.php'; ?>