/**
 * FlotteBus - Gestion des Administrateurs
 */

document.addEventListener('DOMContentLoaded', () => {
    // Contrôle d'accès : Réservé aux administrateurs
    const currentUser = FlotteBusAuth.requireAuth('admin', true);
    if (!currentUser) return;

    // Identité admin
    const elAdminName = document.getElementById('adminCurrentName');
    const elAdminAvatar = document.getElementById('adminAvatar');
    if (elAdminName) elAdminName.textContent = `${currentUser.prenom} ${currentUser.nom}`;
    if (elAdminAvatar) elAdminAvatar.textContent = (currentUser.prenom[0] + currentUser.nom[0]).toUpperCase();

    // Menu mobile
    const btnToggleSidebar = document.getElementById('btnToggleSidebar');
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (btnToggleSidebar && sidebar && backdrop) {
        btnToggleSidebar.addEventListener('click', () => {
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('show');
        });
        backdrop.addEventListener('click', () => {
            sidebar.classList.remove('show');
            backdrop.classList.remove('show');
        });
    }

    // Déconnexion
    const btnLogout = document.getElementById('btnLogout');
    if (btnLogout) {
        btnLogout.addEventListener('click', (e) => {
            e.preventDefault();
            if (confirm('Voulez-vous vraiment vous déconnecter ?')) {
                FlotteBusAuth.logout(true);
            }
        });
    }

    // DOM Elements
    const adminsTbody = document.getElementById('adminsTbody');
    const searchInput = document.getElementById('searchAdminInput');
    const formAdmin = document.getElementById('formAdmin');
    const modalAdminEl = document.getElementById('modalAdmin');
    const modalAdmin = new bootstrap.Modal(modalAdminEl);
    const modalTitle = document.getElementById('modalAdminLabel');
    const modalConfirmDeleteEl = document.getElementById('modalConfirmDelete');
    const modalConfirmDelete = new bootstrap.Modal(modalConfirmDeleteEl);
    const btnConfirmDelete = document.getElementById('btnConfirmDeleteAdmin');

    let adminToDeleteId = null;

    // Rendu de la liste des administrateurs
    function renderAdminsTable() {
        const query = searchInput.value.trim().toLowerCase();
        let list = FlotteBusData.getAdmins();

        if (query) {
            list = list.filter(a => 
                a.nom.toLowerCase().includes(query) ||
                a.prenom.toLowerCase().includes(query) ||
                a.username.toLowerCase().includes(query) ||
                (a.email && a.email.toLowerCase().includes(query))
            );
        }

        adminsTbody.innerHTML = '';

        if (list.length === 0) {
            adminsTbody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center py-4 text-muted">
                        <i class="bi bi-shield-x fs-3 d-block mb-2"></i>
                        Aucun administrateur trouvé.
                    </td>
                </tr>
            `;
            return;
        }

        list.forEach(a => {
            const isActif = a.statut === 'actif';
            const badgeClass = isActif ? 'badge-status-disponible' : 'badge-status-inactif';
            const isSelf = currentUser.id === a.id;

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <span class="badge bg-light text-dark border fw-bold">${a.id}</span>
                </td>
                <td>
                    <div class="fw-bold text-navy">
                        ${a.prenom} ${a.nom}
                        ${isSelf ? '<span class="badge bg-primary text-white ms-1 small">Vous</span>' : ''}
                    </div>
                    <small class="text-muted">${a.email || (a.username + '@flottebus.cm')}</small>
                </td>
                <td>
                    <span class="badge bg-dark-subtle text-dark border font-monospace px-2 py-1">
                        <i class="bi bi-person-fill text-primary me-1"></i>${a.username}
                    </span>
                </td>
                <td>
                    <span class="badge bg-light text-muted border font-monospace">
                        ${a.password}
                    </span>
                </td>
                <td>
                    <span class="badge-status ${badgeClass} text-capitalize">
                        ${a.statut}
                    </span>
                </td>
                <td>
                    <small class="text-muted">${a.creeLe || '2026-01-01'}</small>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm ${isActif ? 'btn-outline-warning' : 'btn-outline-success'} me-1" onclick="window.basculerStatutAdmin('${a.id}')" title="${isActif ? 'Désactiver' : 'Activer'}">
                        <i class="bi ${isActif ? 'bi-slash-circle' : 'bi-check-circle'}"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-primary me-1" onclick="window.editerAdmin('${a.id}')" title="Modifier">
                        <i class="bi bi-pencil-square"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" onclick="window.demanderSuppressionAdmin('${a.id}', '${a.prenom} ${a.nom}')" title="Supprimer">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            `;
            adminsTbody.appendChild(tr);
        });
    }

    // Modal Ajout
    window.ouvrirModalAjoutAdmin = function() {
        formAdmin.reset();
        document.getElementById('adminId').value = '';
        document.getElementById('adminPassword').value = 'admin123';
        document.getElementById('adminStatut').value = 'actif';

        modalTitle.innerHTML = '<i class="bi bi-shield-plus text-primary me-2"></i> Ajouter un administrateur';
        modalAdmin.show();
    };

    // Modal Édition
    window.editerAdmin = function(id) {
        const admin = FlotteBusData.getAdminById(id);
        if (!admin) return;

        document.getElementById('adminId').value = admin.id;
        document.getElementById('adminNom').value = admin.nom;
        document.getElementById('adminPrenom').value = admin.prenom;
        document.getElementById('adminUsername').value = admin.username;
        document.getElementById('adminPassword').value = admin.password;
        document.getElementById('adminEmail').value = admin.email || '';
        document.getElementById('adminStatut').value = admin.statut;

        modalTitle.innerHTML = `<i class="bi bi-pencil-square text-primary me-2"></i> Modifier l'administrateur ${admin.username}`;
        modalAdmin.show();
    };

    // Activer / Désactiver un compte admin avec protection du dernier actif
    window.basculerStatutAdmin = function(id) {
        const admin = FlotteBusData.getAdminById(id);
        if (!admin) return;

        const nouveauStatut = admin.statut === 'actif' ? 'inactif' : 'actif';
        
        // Règle : Empêcher la désactivation du dernier administrateur actif
        if (nouveauStatut === 'inactif') {
            const activeAdmins = FlotteBusData.getAdmins().filter(a => a.id !== id && a.statut === 'actif');
            if (activeAdmins.length === 0) {
                alert('Action impossible : Vous ne pouvez pas désactiver le dernier compte administrateur actif.');
                return;
            }
        }

        admin.statut = nouveauStatut;
        FlotteBusData.saveAdmin(admin);
        showToast(`Statut de ${admin.prenom} ${admin.nom} mis à jour : "${nouveauStatut}".`, 'info');
        renderAdminsTable();
    };

    // Soumission du formulaire
    formAdmin.addEventListener('submit', (e) => {
        e.preventDefault();

        const id = document.getElementById('adminId').value;
        const nom = document.getElementById('adminNom').value.trim();
        const prenom = document.getElementById('adminPrenom').value.trim();
        const username = document.getElementById('adminUsername').value.trim().toLowerCase();
        const password = document.getElementById('adminPassword').value.trim();
        const email = document.getElementById('adminEmail').value.trim();
        const statut = document.getElementById('adminStatut').value;

        if (!nom || !prenom || !username || !password) {
            alert('Veuillez renseigner tous les champs obligatoires.');
            return;
        }

        const adminData = {
            nom,
            prenom,
            username,
            password,
            email: email || `${username}@flottebus.cm`,
            statut
        };

        if (id) adminData.id = id;

        const res = FlotteBusData.saveAdmin(adminData);
        if (!res.success) {
            alert(res.message);
            return;
        }

        modalAdmin.hide();
        showToast(
            id 
                ? `Profil de l'administrateur ${username} mis à jour avec succès.`
                : `Nouveau compte administrateur "${username}" créé ! Il peut se connecter immédiatement.`,
            'success'
        );
        renderAdminsTable();
    });

    // Suppression
    window.demanderSuppressionAdmin = function(id, nomComplet) {
        adminToDeleteId = id;
        document.getElementById('deleteAdminNom').textContent = nomComplet;
        modalConfirmDelete.show();
    };

    btnConfirmDelete.addEventListener('click', () => {
        if (!adminToDeleteId) return;

        const res = FlotteBusData.deleteAdmin(adminToDeleteId);
        modalConfirmDelete.hide();

        if (res.success) {
            showToast('Le compte administrateur a été supprimé.', 'success');
            renderAdminsTable();
        } else {
            alert(res.message);
        }
        adminToDeleteId = null;
    });

    // Filtre recherche
    searchInput.addEventListener('input', renderAdminsTable);

    // Initialisation
    renderAdminsTable();
});
