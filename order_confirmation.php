<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['order_success'])) {
    redirect('index.php');
}

$order_number = $_SESSION['order_success'];
unset($_SESSION['order_success']);
?>

<?php include 'includes/header.php'; ?>

<div class="container" style="text-align: center; padding: 4rem 2rem;">
    <i class="fas fa-check-circle" style="font-size: 5rem; color: #28a745;"></i>
    
    <h1 style="margin: 2rem 0;">Merci pour votre commande !</h1>
    
    <p style="font-size: 1.2rem; margin-bottom: 2rem;">
        Votre commande numéro <strong><?php echo $order_number; ?></strong> a bien été enregistrée.
    </p>
    
    <p style="margin-bottom: 3rem;">
        Un email de confirmation vous a été envoyé avec les détails de votre commande.
    </p>
    
    <div style="display: flex; gap: 1rem; justify-content: center;">
        <a href="orders.php" class="btn">Voir mes commandes</a>
        <a href="shop.php" class="btn" style="background: #6c757d;">Continuer mes achats</a>
    </div>
</div>

<?php include 'includes/footer.php'; ?>