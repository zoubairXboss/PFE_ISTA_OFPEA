<?php
session_start();
require_once 'config/database.php';

$success = '';
$error = '';

// Traitement du formulaire de contact
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    
    if (empty($name) || empty($email) || empty($subject) || empty($message)) {
        $error = "Tous les champs sont requis";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email invalide";
    } else {
        try {
            // Récupérer l'IP du visiteur
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
            
            // Récupérer l'ID de l'utilisateur s'il est connecté
            $user_id = $_SESSION['user_id'] ?? null;
            
            // Sauvegarder dans la base de données
            $stmt = $pdo->prepare("
                INSERT INTO contacts (name, email, subject, message, ip_address, user_id) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$name, $email, $subject, $message, $ip_address, $user_id]);
            
            // Option: Envoyer un email (à configurer selon ton serveur)
            /*
            $to = "contact@ofpea.ma";
            $headers = "From: " . $email . "\r\n";
            $headers .= "Reply-To: " . $email . "\r\n";
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            
            $email_subject = "Nouveau message de contact: " . $subject;
            $email_message = "
                <html>
                <body>
                    <h2>Nouveau message de contact</h2>
                    <p><strong>Nom:</strong> {$name}</p>
                    <p><strong>Email:</strong> {$email}</p>
                    <p><strong>Sujet:</strong> {$subject}</p>
                    <p><strong>Message:</strong><br>" . nl2br($message) . "</p>
                </body>
                </html>
            ";
            
            mail($to, $email_subject, $email_message, $headers);
            */
            
            $success = "Votre message a été envoyé avec succès. Nous vous répondrons dans les plus brefs délais.";
            
            // Vider les données POST après succès
            $_POST = [];
            
        } catch (Exception $e) {
            // Log l'erreur (à implémenter selon ton système)
            error_log("Erreur contact: " . $e->getMessage());
            $error = "Une erreur technique est survenue. Veuillez réessayer plus tard.";
        }
    }
}

?>

<?php include 'includes/header.php'; ?>

<style>
.contact-hero {
    background: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), 
                url('https://images.unsplash.com/photo-1497366216548-37526070297c?ixlib=rb-1.2.1&auto=format&fit=crop&w=1950&q=80');
    background-size: cover;
    background-position: center;
    color: white;
    padding: 5rem 2rem;
    text-align: center;
    margin-bottom: 3rem;
}

.contact-hero h1 {
    font-size: 3rem;
    margin-bottom: 1rem;
    animation: fadeInUp 1s ease;
}

.contact-hero p {
    font-size: 1.2rem;
    max-width: 600px;
    margin: 0 auto;
    animation: fadeInUp 1s ease 0.2s both;
}

.contact-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 3rem;
    max-width: 1200px;
    margin: 0 auto;
    padding: 2rem;
}

.contact-info {
    background: white;
    padding: 2rem;
    border-radius: 15px;
    box-shadow: var(--shadow);
}

.contact-info h2 {
    color: var(--primary-blue);
    margin-bottom: 2rem;
    position: relative;
    padding-bottom: 1rem;
}

.contact-info h2::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 60px;
    height: 3px;
    background: var(--yellow-ikea);
}

.info-item {
    display: flex;
    gap: 1rem;
    margin-bottom: 2rem;
    padding: 1rem;
    background: var(--light-gray);
    border-radius: 10px;
    transition: transform 0.3s ease;
}

.info-item:hover {
    transform: translateX(10px);
}

.info-icon {
    width: 50px;
    height: 50px;
    background: var(--primary-blue);
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
}

.info-content h3 {
    margin-bottom: 0.5rem;
    color: var(--dark-gray);
}

.info-content p {
    color: #666;
    line-height: 1.6;
}

.map-container {
    margin-top: 2rem;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: var(--shadow);
}

.map-container iframe {
    width: 100%;
    height: 300px;
    border: 0;
}

.contact-form {
    background: white;
    padding: 2rem;
    border-radius: 15px;
    box-shadow: var(--shadow);
}

.contact-form h2 {
    color: var(--primary-blue);
    margin-bottom: 2rem;
    position: relative;
    padding-bottom: 1rem;
}

.contact-form h2::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 60px;
    height: 3px;
    background: var(--yellow-ikea);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    margin-bottom: 1rem;
}

.form-group {
    margin-bottom: 1.5rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 600;
    color: var(--dark-gray);
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 0.8rem;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 1rem;
    transition: var(--transition);
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: var(--primary-blue);
    box-shadow: 0 0 0 3px rgba(0,81,186,0.1);
}

.form-group textarea {
    resize: vertical;
    min-height: 120px;
}

.hours-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 2rem;
}

.hours-table tr {
    border-bottom: 1px solid #eee;
}

.hours-table td {
    padding: 1rem 0;
}

.hours-table td:first-child {
    font-weight: 600;
    color: var(--dark-gray);
}

.hours-table td:last-child {
    text-align: right;
    color: #666;
}

.faq-section {
    max-width: 1200px;
    margin: 4rem auto;
    padding: 2rem;
}

.faq-section h2 {
    text-align: center;
    color: var(--primary-blue);
    margin-bottom: 3rem;
    font-size: 2.5rem;
}

.faq-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 2rem;
}

.faq-item {
    background: white;
    padding: 2rem;
    border-radius: 10px;
    box-shadow: var(--shadow);
    transition: transform 0.3s ease;
}

.faq-item:hover {
    transform: translateY(-5px);
}

.faq-item h3 {
    color: var(--primary-blue);
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.faq-item h3 i {
    font-size: 1.2rem;
}

.faq-item p {
    color: #666;
    line-height: 1.6;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    padding: 1rem;
    border-radius: 8px;
    margin-bottom: 1.5rem;
    border: 1px solid #c3e6cb;
}

.alert-error {
    background: #f8d7da;
    color: #721c24;
    padding: 1rem;
    border-radius: 8px;
    margin-bottom: 1.5rem;
    border: 1px solid #f5c6cb;
}

@media (max-width: 768px) {
    .contact-grid {
        grid-template-columns: 1fr;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .contact-hero h1 {
        font-size: 2rem;
    }
}
</style>

<!-- Hero Section -->
<section class="contact-hero">
    <h1>Contactez-nous</h1>
    <p>Notre équipe est à votre écoute pour répondre à toutes vos questions</p>
</section>

<div class="contact-grid">
    <!-- Informations de contact - Mise à jour pour Marrakech -->
    <div class="contact-info">
        <h2>Informations de contact</h2>
        
        <div class="info-item">
            <div class="info-icon">
                <i class="fas fa-map-marker-alt"></i>
            </div>
            <div class="info-content">
                <h3>Adresse</h3>
                <p>ista ntic syba<br>Marrakech 40000, Maroc</p>
            </div>
        </div>
        
        <div class="info-item">
            <div class="info-icon">
                <i class="fas fa-phone"></i>
            </div>
            <div class="info-content">
                <h3>Téléphone</h3>
                <p>+212 5xx xxx xxx<br>+212 6xx xxx xxx (WhatsApp)</p>
            </div>
        </div>
        
        <div class="info-item">
            <div class="info-icon">
                <i class="fas fa-envelope"></i>
            </div>
            <div class="info-content">
                <h3>Email</h3>
                <p>contact@ofpea.ma<br>service-client@ofpea.ma</p>
            </div>
        </div>
        

        
        <!-- Carte - Mise à jour pour Marrakech -->
        <div class="map-container">
            <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d13590.986579399072!2d-7.992263!3d31.629472!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0xdafee8d9616798f%3A0x5e9f60e9a4e6f4f!2sJemaa%20el-Fna%2C%20Marrakech!5e0!3m2!1sfr!2sma!4v1620000000000!5m2!1sfr!2sma" 
                    allowfullscreen="" loading="lazy"></iframe>
        </div>
    </div>
    
    <!-- Formulaire de contact -->
    <div class="contact-form">
        <h2>Envoyez-nous un message</h2>
        
        <?php if ($success): ?>
            <div class="alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-row">
                <div class="form-group">
                    <label for="name">Nom complet *</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="subject">Sujet *</label>
                <select id="subject" name="subject" required>
                    <option value="">Sélectionnez un sujet</option>
                    <option value="info" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'info') ? 'selected' : ''; ?>>Demande d'information</option>
                    <option value="commande" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'commande') ? 'selected' : ''; ?>>Question sur une commande</option>
                    <option value="produit" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'produit') ? 'selected' : ''; ?>>Information produit</option>
                    <option value="livraison" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'livraison') ? 'selected' : ''; ?>>Livraison</option>
                    <option value="reclamation" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'reclamation') ? 'selected' : ''; ?>>Réclamation</option>
                    <option value="autre" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'autre') ? 'selected' : ''; ?>>Autre</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="message">Message *</label>
                <textarea id="message" name="message" required><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
            </div>
            
            <button type="submit" class="btn" style="width: 100%;">
                <i class="fas fa-paper-plane"></i> Envoyer le message
            </button>
        </form>
    </div>
</div>

<!-- FAQ Section -->
<section class="faq-section">
    <h2>Questions fréquentes</h2>
    <div class="faq-grid">
        <div class="faq-item">
            <h3><i class="fas fa-truck"></i> Délais de livraison</h3>
            <p>Nos délais de livraison sont généralement de 2 à 5 jours ouvrés pour Marrakech, et 3 à 7 jours pour les autres villes du Maroc.</p>
        </div>
        
        <div class="faq-item">
            <h3><i class="fas fa-undo"></i> Politique de retour</h3>
            <p>Vous disposez de 14 jours pour retourner votre article s'il ne vous convient pas. Les retours sont gratuits en magasin.</p>
        </div>
        
        <div class="faq-item">
            <h3><i class="fas fa-credit-card"></i> Moyens de paiement</h3>
            <p>Nous acceptons le paiement à la livraison.</p>
        </div>
        
        <div class="faq-item">
            <h3><i class="fas fa-wrench"></i> Service après-vente</h3>
            <p>Notre SAV est disponible du lundi au samedi de 9h à 18h. Contactez-nous pour toute question sur vos produits.</p>
        </div>
        
        <div class="faq-item">
            <h3><i class="fas fa-box"></i> Montage des meubles</h3>
            <p>Nous proposons un service de montage à domicile pour tous nos meubles. Contactez-nous pour un devis.</p>
        </div>
        
        <div class="faq-item">
            <h3><i class="fas fa-gift"></i> Programme de fidélité</h3>
            <p>Créez un compte pour bénéficier de nos offres exclusives et cumuler des points sur chaque achat.</p>
        </div>
    </div>
</section>


<?php include 'includes/footer.php'; ?>