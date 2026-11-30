/**
 * FlotteBus - Authentification & Gestion de Session
 * Simulation Frontend basée sur SessionStorage
 */

const AUTH_CONFIG = {
    SESSION_KEY: 'flottebus_session'
};

const FlotteBusAuth = {
    // Récupérer l'utilisateur actuellement connecté
    getCurrentUser() {
        try {
            const data = sessionStorage.getItem(AUTH_CONFIG.SESSION_KEY);
            return data ? JSON.parse(data) : null;
        } catch (e) {
            return null;
        }
    },

    // Définir la session active
    setSession(user) {
        sessionStorage.setItem(AUTH_CONFIG.SESSION_KEY, JSON.stringify({
            ...user,
            dateConnexion: new Date().toISOString()
        }));
    },

    // Connexion Chauffeur
    loginChauffeur(identifiantOuMatricule, password) {
        if (!identifiantOuMatricule || !password) {
            return { success: false, message: 'Veuillez remplir tous les champs.' };
        }

        const chf = FlotteBusData.getChauffeurByMatriculeOrUsername(identifiantOuMatricule);
        if (!chf) {
            return { 
                success: false, 
                message: 'Aucun compte chauffeur ne correspond à cet identifiant ou matricule.' 
            };
        }

        if (chf.statut === 'inactif') {
            return { 
                success: false, 
                message: 'Votre compte est actuellement désactivé. Veuillez contacter la direction de FlotteBus.' 
            };
        }

        if (chf.password !== password) {
            return { 
                success: false, 
                message: 'Mot de passe incorrect.' 
            };
        }

        const sessionUser = {
            id: chf.id,
            nom: chf.nom,
            prenom: chf.prenom,
            matricule: chf.matricule,
            username: chf.username,
            telephone: chf.telephone,
            permis: chf.permis,
            villeRattachement: chf.villeRattachement,
            role: 'chauffeur'
        };

        this.setSession(sessionUser);
        return { success: true, user: sessionUser };
    },

    // Connexion Administrateur
    loginAdmin(username, password) {
        if (!username || !password) {
            return { success: false, message: 'Veuillez saisir votre identifiant et votre mot de passe.' };
        }

        const admin = FlotteBusData.getAdminByUsername(username);
        if (!admin) {
            return { 
                success: false, 
                message: 'Identifiant administrateur introuvable.' 
            };
        }

        if (admin.statut === 'inactif') {
            return { 
                success: false, 
                message: 'Ce compte administrateur est désactivé.' 
            };
        }

        if (admin.password !== password) {
            return { 
                success: false, 
                message: 'Mot de passe administrateur erroné.' 
            };
        }

        const sessionUser = {
            id: admin.id,
            nom: admin.nom,
            prenom: admin.prenom,
            username: admin.username,
            email: admin.email,
            role: 'admin'
        };

        this.setSession(sessionUser);
        return { success: true, user: sessionUser };
    },

    // Déconnexion
    logout(isSubfolder = false) {
        sessionStorage.removeItem(AUTH_CONFIG.SESSION_KEY);
        const prefix = isSubfolder ? '../' : '';
        window.location.href = prefix + 'index.html';
    },

    // Contrôle d'accès aux pages
    // roleRequired: 'chauffeur' ou 'admin'
    // isSubfolder: true si la page est dans admin/
    requireAuth(roleRequired, isSubfolder = false) {
        const user = this.getCurrentUser();
        const prefix = isSubfolder ? '../' : '';

        if (!user) {
            // Non connecté
            const targetLogin = roleRequired === 'admin' 
                ? prefix + 'login-admin.html' 
                : prefix + 'login-chauffeur.html';
            window.location.href = targetLogin;
            return null;
        }

        // Vérification de rôle
        if (roleRequired && user.role !== roleRequired) {
            if (user.role === 'chauffeur') {
                // Chauffeur tentant d'accéder à l'espace admin -> redirection immédiate
                alert("Accès refusé : L'espace d'administration est strictement réservé aux administrateurs.");
                window.location.href = prefix + 'dashboard-chauffeur.html';
                return null;
            } else if (user.role === 'admin' && roleRequired === 'chauffeur') {
                // Admin essayant d'accéder au dashboard chauffeur
                // On peut le laisser ou rediriger vers son dashboard admin
                window.location.href = prefix + 'dashboard-admin.html';
                return null;
            }
        }

        return user;
    }
};

// Utilitaire d'affichage de toast de notification
function showToast(message, type = 'success') {
    let container = document.getElementById('flottebus-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'flottebus-toast-container';
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }

    const toastId = 'toast-' + Date.now();
    let bgClass = 'bg-primary';
    let iconClass = 'bi-info-circle';

    if (type === 'success') {
        bgClass = 'bg-success';
        iconClass = 'bi-check-circle-fill';
    } else if (type === 'danger' || type === 'error') {
        bgClass = 'bg-danger';
        iconClass = 'bi-exclamation-triangle-fill';
    } else if (type === 'warning') {
        bgClass = 'bg-warning text-dark';
        iconClass = 'bi-exclamation-circle-fill';
    }

    const toastHtml = `
        <div id="${toastId}" class="toast align-items-center text-white ${bgClass} border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2">
                    <i class="bi ${iconClass} fs-5"></i>
                    <div>${message}</div>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fermer"></button>
            </div>
        </div>
    `;

    container.insertAdjacentHTML('beforeend', toastHtml);
    const toastElement = document.getElementById(toastId);
    if (window.bootstrap && window.bootstrap.Toast) {
        const bsToast = new bootstrap.Toast(toastElement, { delay: 4000 });
        bsToast.show();
        toastElement.addEventListener('hidden.bs.toast', () => {
            toastElement.remove();
        });
    }
}
