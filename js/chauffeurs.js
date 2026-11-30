/**
 * FlotteBus - Gestion des Chauffeurs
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
    const chauffeursTbody = document.getElementById('chauffeursTbody');
    const searchInput = document.getElementById('searchChauffeurInput');
    const filterStatus = document.getElementById('filterChauffeurStatus');
    const formChauffeur = document.getElementById('formChauffeur');
    const modalChauffeurEl = document.getElementById('modalChauffeur');
    const modalChauffeur = new bootstrap.Modal(modalChauffeurEl);
    const modalTitle = document.getElementById('modalChauffeurLabel');
    const modalConfirmDeleteEl = document.getElementById('modalConfirmDelete');
    const modalConfirmDelete = new bootstrap.Modal(modalConfirmDeleteEl);
    const btnConfirmDelete = document.getElementById('btnConfirmDeleteChauffeur');

    let chauffeurToDeleteId = null;

    // Rendu de la liste
    function renderChauffeursTable() {
        const query = searchInput.value.trim().toLowerCase();
        const statusFilter = filterStatus.value;

        let list = FlotteBusData.getChauffeurs();

        if (query) {
            list = list.filter(c => 
                c.nom.toLowerCase().includes(query) ||
                c.prenom.toLowerCase().includes(query) ||
                c.matricule.toLowerCase().includes(query) ||
                (c.username && c.username.toLowerCase().includes(query)) ||
                (c.villeRattachement && c.villeRattachement.toLowerCase().includes(query))
            );
        }

        if (statusFilter && statusFilter !== 'tous') {
            list = list.filter(c => c.statut === statusFilter);
        }

        chauffeursTbody.innerHTML = '';

        if (list.length === 0) {
            chauffeursTbody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                        <i class="bi bi-person-x fs-3 d-block mb-2"></i>
                        Aucun chauffeur trouvé selon ces filtres.
                    </td>
                </tr>
            `;
            return;
        }

        list.forEach(chf => {
            const isActif = chf.statut === 'actif';
            const badgeClass = isActif ? 'badge-status-disponible' : 'badge-status-inactif';

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <span class="badge bg-light text-dark border fw-bold">${chf.matricule}</span>
                </td>
                <td>
                    <div class="fw-bold text-navy">${chf.prenom} ${chf.nom}</div>
                    <small class="text-muted"><i class="bi bi-person-fill text-primary"></i> Identifiant: <code>${chf.username}</code></small>
                </td>
                <td>
                    <i class="bi bi-geo-alt-fill text-danger me-1"></i>${chf.villeRattachement || 'N/A'}
                </td>
                <td>
                    <div>${chf.telephone || 'Non renseigné'}</div>
                    <small class="text-muted"><i class="bi bi-card-checklist me-1"></i>Permis: ${chf.permis || 'N/A'}</small>
                </td>
                <td>
                    <span class="badge bg-light text-muted border font-monospace">
                        ${chf.password}
                    </span>
                </td>
                <td>
                    <span class="badge-status ${badgeClass} text-capitalize">
                        ${chf.statut}
                    </span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm ${isActif ? 'btn-outline-warning' : 'btn-outline-success'} me-1" onclick="window.basculerStatutChauffeur('${chf.id}')" title="${isActif ? 'Désactiver le compte' : 'Activer le compte'}">
                        <i class="bi ${isActif ? 'bi-pause-circle' : 'bi-play-circle'}"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-primary me-1" onclick="window.editerChauffeur('${chf.id}')" title="Modifier la fiche">
                        <i class="bi bi-pencil-square"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" onclick="window.demanderSuppressionChauffeur('${chf.id}', '${chf.prenom} ${chf.nom}')" title="Supprimer">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            `;
            chauffeursTbody.appendChild(tr);
        });
    }

    // Modal Ajout
    window.ouvrirModalAjoutChauffeur = function() {
        formChauffeur.reset();
        document.getElementById('chauffeurId').value = '';

        // Générer un matricule suggéré
        const total = FlotteBusData.getChauffeurs().length + 1;
        document.getElementById('chauffeurMatricule').value = `CH-2026-${String(total).padStart(2, '0')}`;
        document.getElementById('chauffeurPassword').value = 'chauf123';
        document.getElementById('chauffeurStatut').value = 'actif';

        modalTitle.innerHTML = '<i class="bi bi-person-plus-fill text-primary me-2"></i> Créer un compte chauffeur';
        modalChauffeur.show();
    };

    // Modal Édition
    window.editerChauffeur = function(id) {
        const chf = FlotteBusData.getChauffeurById(id);
        if (!chf) return;

        document.getElementById('chauffeurId').value = chf.id;
        document.getElementById('chauffeurNom').value = chf.nom;
        document.getElementById('chauffeurPrenom').value = chf.prenom;
        document.getElementById('chauffeurMatricule').value = chf.matricule;
        document.getElementById('chauffeurTelephone').value = chf.telephone || '';
        document.getElementById('chauffeurPermis').value = chf.permis || '';
        document.getElementById('chauffeurVille').value = chf.villeRattachement || 'Yaoundé';
        document.getElementById('chauffeurUsername').value = chf.username;
        document.getElementById('chauffeurPassword').value = chf.password;
        document.getElementById('chauffeurStatut').value = chf.statut;

        modalTitle.innerHTML = `<i class="bi bi-pencil-square text-primary me-2"></i> Modifier le chauffeur ${chf.matricule}`;
        modalChauffeur.show();
    };

    // Activer / Désactiver compte
    window.basculerStatutChauffeur = function(id) {
        const chf = FlotteBusData.getChauffeurById(id);
        if (!chf) return;

        const nouveauStatut = chf.statut === 'actif' ? 'inactif' : 'actif';
        chf.statut = nouveauStatut;

        FlotteBusData.saveChauffeur(chf);
        showToast(`Statut du chauffeur ${chf.prenom} ${chf.nom} mis à jour : "${nouveauStatut}".`, 'info');
        renderChauffeursTable();
    };

    // Soumission du formulaire
    formChauffeur.addEventListener('submit', (e) => {
        e.preventDefault();

        const id = document.getElementById('chauffeurId').value;
        const nom = document.getElementById('chauffeurNom').value.trim();
        const prenom = document.getElementById('chauffeurPrenom').value.trim();
        const matricule = document.getElementById('chauffeurMatricule').value.trim().toUpperCase();
        const telephone = document.getElementById('chauffeurTelephone').value.trim();
        const permis = document.getElementById('chauffeurPermis').value.trim();
        const villeRattachement = document.getElementById('chauffeurVille').value;
        const username = document.getElementById('chauffeurUsername').value.trim().toLowerCase();
        const password = document.getElementById('chauffeurPassword').value.trim();
        const statut = document.getElementById('chauffeurStatut').value;

        if (!nom || !prenom || !matricule || !username || !password) {
            alert('Veuillez renseigner les champs obligatoires.');
            return;
        }

        const chfData = {
            nom,
            prenom,
            matricule,
            telephone,
            permis,
            villeRattachement,
            username,
            password,
            statut
        };

        if (id) chfData.id = id;

        const res = FlotteBusData.saveChauffeur(chfData);
        if (!res.success) {
            alert(res.message);
            return;
        }

        modalChauffeur.hide();
        showToast(
            id 
                ? `Fiche du chauffeur ${prenom} ${nom} mise à jour avec succès.` 
                : `Nouveau chauffeur ${prenom} ${nom} enregistré ! Il peut désormais se connecter avec le matricule ${matricule}.`, 
            'success'
        );
        renderChauffeursTable();
    });

    // Suppression
    window.demanderSuppressionChauffeur = function(id, nomComplet) {
        chauffeurToDeleteId = id;
        document.getElementById('deleteChauffeurNom').textContent = nomComplet;
        modalConfirmDelete.show();
    };

    btnConfirmDelete.addEventListener('click', () => {
        if (!chauffeurToDeleteId) return;

        const res = FlotteBusData.deleteChauffeur(chauffeurToDeleteId);
        modalConfirmDelete.hide();

        if (res.success) {
            showToast('Le compte chauffeur a été supprimé.', 'success');
            renderChauffeursTable();
        } else {
            alert(res.message);
        }
        chauffeurToDeleteId = null;
    });

    // Filtres
    searchInput.addEventListener('input', renderChauffeursTable);
    filterStatus.addEventListener('change', renderChauffeursTable);

    // Initialisation
    renderChauffeursTable();
});
