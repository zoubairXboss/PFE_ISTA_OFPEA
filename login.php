<?php
session_start();
require_once 'config/database.php';

if (isset($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (!empty($username) && !empty($password)) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['user_role'] = $user['role'];
            
            // Transférer le panier de la session à l'utilisateur
            if (isset($_SESSION['cart_session'])) {
                $stmt = $pdo->prepare("
                    UPDATE cart SET user_id = ?, session_id = NULL 
                    WHERE session_id = ?
                ");
                $stmt->execute([$user['id'], $_SESSION['cart_session']]);
            }
            
            // Rediriger vers la page demandée ou l'accueil
            $redirect = $_SESSION['redirect_after_login'] ?? 'index.php';
            unset($_SESSION['redirect_after_login']);
            redirect($redirect);
        } else {
            $error = "Nom d'utilisateur ou mot de passe incorrect";
        }
    } else {
        $error = "Veuillez remplir tous les champs";
    }
}
?>

<?php include 'includes/header.php'; ?>

<div class="form-container">
    <h1 class="section-title">Connexion</h1>
    
    <?php if ($error): ?>
        <div style="background: #f8d7da; color: #721c24; padding: 1rem; margin-bottom: 1rem; border-radius: 5px;">
            <?php echo $error; ?>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="">
        <div class="form-group">
            <label for="username">Nom d'utilisateur ou email</label>
            <input type="text" id="username" name="username" class="form-control" required>
        </div>
        
        <div class="form-group">
            <label for="password">Mot de passe</label>
            <input type="password" id="password" name="password" class="form-control" required>
        </div>
        
        <button type="submit" class="btn" style="width: 100%;">Se connecter</button>
    </form>
    
    <p style="text-align: center; margin-top: 1rem;">
        Pas encore de compte ? <a href="register.php">S'inscrire</a>
    </p>
</div>

<?php include 'includes/footer.php'; ?>