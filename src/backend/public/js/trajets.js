/**
 * FlotteBus - Gestion des Trajets Interurbains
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
    const trajetsTbody = document.getElementById('trajetsTbody');
    const searchInput = document.getElementById('searchTrajetInput');
    const filterStatus = document.getElementById('filterTrajetStatus');
    const formTrajet = document.getElementById('formTrajet');
    const modalTrajetEl = document.getElementById('modalTrajet');
    const modalTrajet = new bootstrap.Modal(modalTrajetEl);
    const modalTitle = document.getElementById('modalTrajetLabel');
    const modalConfirmDeleteEl = document.getElementById('modalConfirmDelete');
    const modalConfirmDelete = new bootstrap.Modal(modalConfirmDeleteEl);
    const btnConfirmDelete = document.getElementById('btnConfirmDeleteTrajet');

    // Sélecteurs dynamiques du formulaire
    const selectCar = document.getElementById('trajetCar');
    const selectChauffeur = document.getElementById('trajetChauffeur');
    const selectDepart = document.getElementById('trajetDepart');
    const selectDestination = document.getElementById('trajetDestination');

    let trajetToDeleteId = null;

    // Peupler les listes déroulantes Cars et Chauffeurs
    function populateDropdowns() {
        // Cars
        const cars = FlotteBusData.getCars();
        selectCar.innerHTML = '<option value="">-- Sélectionner un véhicule --</option>';
        cars.forEach(c => {
            selectCar.innerHTML += `<option value="${c.id}">${c.marque} ${c.modele} (${c.immatriculation}) - ${c.capacite} places [${c.statut}]</option>`;
        });

        // Chauffeurs
        const chauffeurs = FlotteBusData.getChauffeurs();
        selectChauffeur.innerHTML = '<option value="">-- Sélectionner un chauffeur --</option>';
        chauffeurs.forEach(chf => {
            selectChauffeur.innerHTML += `<option value="${chf.id}">${chf.prenom} ${chf.nom} (${chf.matricule}) - Base: ${chf.villeRattachement} [${chf.statut}]</option>`;
        });
    }

    // Rendu du tableau des trajets
    function renderTrajetsTable() {
        const query = searchInput.value.trim().toLowerCase();
        const statusFilter = filterStatus.value;

        let list = FlotteBusData.getEnrichedTrajets();

        if (query) {
            list = list.filter(t => 
                t.villeDepart.toLowerCase().includes(query) ||
                t.destination.toLowerCase().includes(query) ||
                t.carNom.toLowerCase().includes(query) ||
                t.carImmat.toLowerCase().includes(query) ||
                t.chauffeurNom.toLowerCase().includes(query) ||
                t.id.toLowerCase().includes(query)
            );
        }

        if (statusFilter && statusFilter !== 'tous') {
            list = list.filter(t => t.statut === statusFilter);
        }

        // Tri chronologique
        list.sort((a, b) => (b.date + b.heure).localeCompare(a.date + a.heure));

        trajetsTbody.innerHTML = '';

        if (list.length === 0) {
            trajetsTbody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                        <i class="bi bi-map fs-3 d-block mb-2"></i>
                        Aucun voyage ne correspond aux critères de recherche.
                    </td>
                </tr>
            `;
            return;
        }

        list.forEach(t => {
            let badgeClass = 'badge-status-programme';
            if (t.statut === 'en service' || t.statut === 'en cours') badgeClass = 'badge-status-service';
            if (t.statut === 'terminé') badgeClass = 'badge-status-termine';
            if (t.statut === 'annulé') badgeClass = 'badge-status-annule';

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <span class="badge bg-light text-dark border fw-bold">${t.id}</span>
                </td>
                <td>
                    <div class="fw-bold text-navy">${t.villeDepart} <i class="bi bi-arrow-right text-primary mx-1"></i> ${t.destination}</div>
                    <small class="text-muted"><i class="bi bi-cash-stack me-1"></i>${t.prix ? t.prix.toLocaleString('fr-FR') + ' FCFA' : 'Tarif standard'}</small>
                </td>
                <td>
                    <div class="fw-semibold text-dark">${formatFrenchDate(t.date)}</div>
                    <span class="badge bg-light text-navy border"><i class="bi bi-clock me-1"></i>${t.heure}</span>
                </td>
                <td>
                    <div class="fw-semibold">${t.carNom}</div>
                    <small class="badge bg-dark-subtle text-dark border font-monospace">${t.carImmat}</small>
                </td>
                <td>
                    <div class="fw-semibold text-navy">${t.chauffeurNom}</div>
                    <small class="text-muted">${t.chauffeurMatricule}</small>
                </td>
                <td>
                    <span class="badge-status ${badgeClass} text-uppercase">
                        ${t.statut}
                    </span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary me-1" onclick="window.editerTrajet('${t.id}')" title="Modifier">
                        <i class="bi bi-pencil-square"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-warning me-1" onclick="window.annulerTrajet('${t.id}')" title="Annuler le voyage">
                        <i class="bi bi-x-circle"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" onclick="window.demanderSuppressionTrajet('${t.id}')" title="Supprimer">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            `;
            trajetsTbody.appendChild(tr);
        });
    }

    // Modal Ajout
    window.ouvrirModalAjoutTrajet = function() {
        formTrajet.reset();
        document.getElementById('trajetId').value = '';
        populateDropdowns();

        // Date par défaut aujourd'hui
        document.getElementById('trajetDate').value = formatDateISO(new Date());
        document.getElementById('trajetHeure').value = '07:30';
        document.getElementById('trajetStatut').value = 'programmé';

        modalTitle.innerHTML = '<i class="bi bi-plus-circle-fill text-primary me-2"></i> Programmer un nouveau voyage';
        modalTrajet.show();
    };

    // Modal Édition
    window.editerTrajet = function(id) {
        const trajet = FlotteBusData.getTrajetById(id);
        if (!trajet) return;

        populateDropdowns();

        document.getElementById('trajetId').value = trajet.id;
        document.getElementById('trajetDepart').value = trajet.villeDepart;
        document.getElementById('trajetDestination').value = trajet.destination;
        document.getElementById('trajetDate').value = trajet.date;
        document.getElementById('trajetHeure').value = trajet.heure;
        document.getElementById('trajetCar').value = trajet.carId;
        document.getElementById('trajetChauffeur').value = trajet.chauffeurId;
        document.getElementById('trajetPrix').value = trajet.prix || 6000;
        document.getElementById('trajetStatut').value = trajet.statut;
        document.getElementById('trajetObs').value = trajet.observations || '';

        modalTitle.innerHTML = `<i class="bi bi-pencil-square text-primary me-2"></i> Modifier le voyage ${trajet.id}`;
        modalTrajet.show();
    };

    // Annuler un trajet directement
    window.annulerTrajet = function(id) {
        const trajet = FlotteBusData.getTrajetById(id);
        if (!trajet) return;

        if (confirm(`Confirmez-vous l'annulation du voyage ${trajet.id} (${trajet.villeDepart} → ${trajet.destination}) ?`)) {
            trajet.statut = 'annulé';
            FlotteBusData.saveTrajet(trajet);
            showToast(`Le voyage ${trajet.id} a été marqué comme annulé.`, 'warning');
            renderTrajetsTable();
        }
    };

    // Soumission du formulaire
    formTrajet.addEventListener('submit', (e) => {
        e.preventDefault();

        const id = document.getElementById('trajetId').value;
        const villeDepart = document.getElementById('trajetDepart').value;
        const destination = document.getElementById('trajetDestination').value;
        const date = document.getElementById('trajetDate').value;
        const heure = document.getElementById('trajetHeure').value;
        const carId = document.getElementById('trajetCar').value;
        const chauffeurId = document.getElementById('trajetChauffeur').value;
        const prix = parseInt(document.getElementById('trajetPrix').value, 10) || 6000;
        const statut = document.getElementById('trajetStatut').value;
        const observations = document.getElementById('trajetObs').value.trim();

        if (villeDepart === destination) {
            alert('La ville de départ et la destination doivent être différentes.');
            return;
        }

        if (!carId || !chauffeurId || !date || !heure) {
            alert('Veuillez sélectionner un car, un chauffeur, une date et une heure de départ.');
            return;
        }

        const trajetData = {
            villeDepart,
            destination,
            date,
            heure,
            carId,
            chauffeurId,
            prix,
            statut,
            observations
        };

        if (id) trajetData.id = id;

        // Sauvegarde avec vérification des conflits dans data.js
        const res = FlotteBusData.saveTrajet(trajetData);

        if (!res.success) {
            // Affichage clair du message de conflit
            alert(res.message);
            return;
        }

        modalTrajet.hide();
        showToast(
            id 
                ? `Voyage ${trajetData.villeDepart} → ${trajetData.destination} mis à jour avec succès.`
                : `Nouveau voyage ${trajetData.villeDepart} → ${trajetData.destination} programmé et affecté !`, 
            'success'
        );
        renderTrajetsTable();
    });

    // Suppression
    window.demanderSuppressionTrajet = function(id) {
        trajetToDeleteId = id;
        modalConfirmDelete.show();
    };

    btnConfirmDelete.addEventListener('click', () => {
        if (!trajetToDeleteId) return;

        const res = FlotteBusData.deleteTrajet(trajetToDeleteId);
        modalConfirmDelete.hide();

        if (res.success) {
            showToast('Le trajet a été supprimé de la programmation.', 'success');
            renderTrajetsTable();
        } else {
            alert(res.message);
        }
        trajetToDeleteId = null;
    });

    // Filtres
    searchInput.addEventListener('input', renderTrajetsTable);
    filterStatus.addEventListener('change', renderTrajetsTable);

    // Initialisation
    populateDropdowns();
    renderTrajetsTable();
});
