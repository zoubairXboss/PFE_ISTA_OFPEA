// Attendre que le DOM soit chargé
document.addEventListener('DOMContentLoaded', function() {
    initCart();
    initForms();
    initFilters();
    initAnimations();
    initNotifications();
});

// Gestion du panier
function initCart() {
    // Gestion des formulaires d'ajout au panier
    document.querySelectorAll('.add-to-cart-form').forEach(form => {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            try {
                const response = await fetch('ajax/add_to_cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    showNotification('Produit ajouté au panier !', 'success');
                    updateCartCount();
                } else {
                    showNotification(data.message || 'Erreur lors de l\'ajout', 'error');
                }
            } catch (error) {
                console.error('Erreur:', error);
                showNotification('Erreur de connexion', 'error');
            }
        });
    });

    // Gestion des quantités
    document.querySelectorAll('.quantity-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const input = this.parentElement.querySelector('.quantity-input');
            let value = parseInt(input.value);
            const max = parseInt(input.getAttribute('max'));
            
            if (this.textContent === '+') {
                if (value < max) {
                    input.value = value + 1;
                    updateCartItem(input);
                }
            } else {
                if (value > 1) {
                    input.value = value - 1;
                    updateCartItem(input);
                }
            }
        });
    });

    // Gestion des changements manuels de quantité
    document.querySelectorAll('.quantity-input').forEach(input => {
        input.addEventListener('change', function() {
            let value = parseInt(this.value);
            const min = parseInt(this.getAttribute('min') || 1);
            const max = parseInt(this.getAttribute('max'));
            
            if (value < min) this.value = min;
            if (value > max) this.value = max;
            
            updateCartItem(this);
        });
    });

    // Gestion des suppressions
    document.querySelectorAll('.remove-from-cart-form').forEach(form => {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            if (!confirm('Supprimer cet article du panier ?')) return;
            
            const formData = new FormData(this);
            
            try {
                const response = await fetch('ajax/remove_from_cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    const cartItem = this.closest('.cart-item');
                    cartItem.style.animation = 'fadeOut 0.3s ease';
                    setTimeout(() => {
                        cartItem.remove();
                        updateCartTotal();
                        updateCartCount();
                        showNotification('Article supprimé', 'success');
                        
                        // Vérifier si le panier est vide
                        if (document.querySelectorAll('.cart-item').length === 0) {
                            location.reload();
                        }
                    }, 300);
                } else {
                    showNotification('Erreur lors de la suppression', 'error');
                }
            } catch (error) {
                console.error('Erreur:', error);
                showNotification('Erreur de connexion', 'error');
            }
        });
    });
}

// Mettre à jour la quantité d'un article
async function updateCartItem(input) {
    const cartItemId = input.dataset.cartItemId;
    const quantity = input.value;
    const form = input.closest('form');
    
    if (!form) return;
    
    const formData = new FormData(form);
    
    try {
        const response = await fetch('ajax/update_cart.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            updateCartTotal();
            showNotification('Panier mis à jour', 'success');
        } else {
            showNotification('Erreur de mise à jour', 'error');
            location.reload(); // Recharger en cas d'erreur
        }
    } catch (error) {
        console.error('Erreur:', error);
    }
}

// Mettre à jour le total du panier
function updateCartTotal() {
    // Cette fonction sera appelée après chaque modification
    // On recharge simplement la page pour simplifier
    // Dans une version plus avancée, on pourrait calculer avec AJAX
    location.reload();
}

// Mettre à jour le compteur du panier
async function updateCartCount() {
    try {
        const response = await fetch('ajax/get_cart_count.php');
        const data = await response.json();
        
        document.querySelectorAll('.cart-count').forEach(el => {
            el.textContent = data.count || 0;
            if (data.count > 0) {
                el.style.display = 'inline';
            } else {
                el.style.display = 'none';
            }
        });
    } catch (error) {
        console.error('Erreur:', error);
    }
}

// Validation des formulaires
function initForms() {
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function(e) {
            let isValid = true;
            
            // Validation des emails
            const emailInputs = this.querySelectorAll('input[type="email"]');
            emailInputs.forEach(input => {
                if (input.value && !isValidEmail(input.value)) {
                    showFieldError(input, 'Email invalide');
                    isValid = false;
                }
            });
            
            // Validation des mots de passe
            const passwordInputs = this.querySelectorAll('input[type="password"]');
            passwordInputs.forEach(input => {
                if (input.value && input.value.length < 6) {
                    showFieldError(input, 'Minimum 6 caractères');
                    isValid = false;
                }
            });
            
            // Confirmation de mot de passe
            const password = this.querySelector('input[name="password"]');
            const confirmPassword = this.querySelector('input[name="confirm_password"]');
            if (password && confirmPassword && password.value !== confirmPassword.value) {
                showFieldError(confirmPassword, 'Les mots de passe ne correspondent pas');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
            }
        });
    });
}

// Validation email
function isValidEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
}

// Afficher erreur champ
function showFieldError(input, message) {
    // Supprimer les erreurs existantes
    const existingError = input.parentElement.querySelector('.error-message');
    if (existingError) existingError.remove();
    
    // Ajouter la nouvelle erreur
    const error = document.createElement('div');
    error.className = 'error-message';
    error.textContent = message;
    input.parentElement.appendChild(error);
    
    // Mettre en évidence le champ
    input.style.borderColor = '#dc3545';
    
    // Supprimer après 3 secondes
    setTimeout(() => {
        error.remove();
        input.style.borderColor = '';
    }, 3000);
}

// Gestion des filtres
function initFilters() {
    const filterForm = document.getElementById('filter-form');
    if (filterForm) {
        filterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            applyFilters(this);
        });
    }
    
    // Filtres automatiques
    document.querySelectorAll('.filter-input').forEach(input => {
        input.addEventListener('change', function() {
            const form = this.closest('form');
            if (form) applyFilters(form);
        });
    });
}

// Appliquer les filtres
function applyFilters(form) {
    const formData = new FormData(form);
    const params = new URLSearchParams(formData).toString();
    window.location.href = window.location.pathname + '?' + params;
}

// Animations
function initAnimations() {
    // Animation au scroll
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('fade-in');
            }
        });
    }, { threshold: 0.1 });
    
    document.querySelectorAll('.product-card, .section-title').forEach(el => {
        observer.observe(el);
    });
    
    // Animation des nombres
    document.querySelectorAll('.count-up').forEach(el => {
        animateNumber(el);
    });
}

// Animation des nombres
function animateNumber(element) {
    const target = parseInt(element.textContent);
    const duration = 2000;
    const step = target / (duration / 16);
    let current = 0;
    
    const timer = setInterval(() => {
        current += step;
        if (current >= target) {
            element.textContent = target;
            clearInterval(timer);
        } else {
            element.textContent = Math.floor(current);
        }
    }, 16);
}

// Notifications
function initNotifications() {
    // Vérifier les messages de session
    const urlParams = new URLSearchParams(window.location.search);
    const message = urlParams.get('message');
    const type = urlParams.get('type') || 'info';
    
    if (message) {
        showNotification(decodeURIComponent(message), type);
    }
}

function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = 'notification';
    
    // Style selon le type
    switch(type) {
        case 'success':
            notification.style.background = '#28a745';
            break;
        case 'error':
            notification.style.background = '#dc3545';
            break;
        case 'warning':
            notification.style.background = '#ffc107';
            notification.style.color = '#333';
            break;
        default:
            notification.style.background = '#0051ba';
    }
    
    notification.textContent = message;
    document.body.appendChild(notification);
    
    // Animation d'entrée
    notification.style.animation = 'slideIn 0.3s ease';
    
    // Disparition automatique
    setTimeout(() => {
        notification.style.animation = 'fadeOut 0.3s ease';
        setTimeout(() => {
            notification.remove();
        }, 300);
    }, 3000);
}

// Gestion des modals
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'none';
        document.body.style.overflow = '';
    }
}

// Fermer les modals en cliquant dehors
window.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
        document.body.style.overflow = '';
    }
});

// Recherche en direct
function initLiveSearch() {
    const searchInput = document.getElementById('live-search');
    if (!searchInput) return;
    
    let timeout;
    searchInput.addEventListener('input', function() {
        clearTimeout(timeout);
        timeout = setTimeout(() => {
            performSearch(this.value);
        }, 500);
    });
}

async function performSearch(query) {
    if (query.length < 2) return;
    
    try {
        const response = await fetch(`ajax/search.php?q=${encodeURIComponent(query)}`);
        const results = await response.json();
        displaySearchResults(results);
    } catch (error) {
        console.error('Erreur recherche:', error);
    }
}

function displaySearchResults(results) {
    const resultsContainer = document.getElementById('search-results');
    if (!resultsContainer) return;
    
    if (results.length === 0) {
        resultsContainer.innerHTML = '<p>Aucun résultat trouvé</p>';
        return;
    }
    
    let html = '';
    results.forEach(product => {
        html += `
            <a href="product.php?id=${product.id}" class="search-result-item">
                <img src="assets/images/products/${product.image}" alt="${product.name}" onerror="this.src='https://via.placeholder.com/50x50'">
                <div>
                    <h4>${product.name}</h4>
                    <p>${product.price} MAD</p>
                </div>
            </a>
        `;
    });
    
    resultsContainer.innerHTML = html;
    resultsContainer.style.display = 'block';
}

// Initialisation au chargement
document.addEventListener('DOMContentLoaded', function() {
    initLiveSearch();
    
    // Animation smooth scroll
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });
});