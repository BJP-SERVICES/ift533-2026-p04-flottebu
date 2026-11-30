/**
 * FlotteBus - Gestion des Emplois du Temps (Planning Hebdomadaire)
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

    // État de navigation de la semaine
    let currentWeekOffset = 0;

    // Éléments du DOM
    const filterChauffeur = document.getElementById('filterPlanningChauffeur');
    const weekRangeLabel = document.getElementById('planningWeekLabel');
    const btnPrevWeek = document.getElementById('btnPlanningPrevWeek');
    const btnNextWeek = document.getElementById('btnPlanningNextWeek');
    const btnCurrentWeek = document.getElementById('btnPlanningCurrentWeek');
    const planningTbody = document.getElementById('planningTbody');
    const planningEmpty = document.getElementById('planningEmptyMessage');

    // Modale d'affectation
    const formAffectation = document.getElementById('formAffectation');
    const modalAffectationEl = document.getElementById('modalAffectation');
    const modalAffectation = new bootstrap.Modal(modalAffectationEl);
    const selectChauffeur = document.getElementById('affectChauffeur');
    const selectCar = document.getElementById('affectCar');
    const selectDepart = document.getElementById('affectDepart');
    const selectDestination = document.getElementById('affectDestination');
    const inputDate = document.getElementById('affectDate');
    const inputHeure = document.getElementById('affectHeure');
    const inputPrix = document.getElementById('affectPrix');
    const inputObs = document.getElementById('affectObs');
    const alertConflict = document.getElementById('affectAlertConflict');
    const alertConflictMsg = document.getElementById('affectAlertConflictMsg');

    // Modal Confirmation Suppression
    const modalConfirmDeleteEl = document.getElementById('modalConfirmDelete');
    const modalConfirmDelete = new bootstrap.Modal(modalConfirmDeleteEl);
    const btnConfirmDelete = document.getElementById('btnConfirmDeletePlanning');
    let tripToDeleteId = null;

    // Helper pour calculer le lundi
    function getDisplayMonday(offset = 0) {
        const monday = getMonday(new Date());
        monday.setDate(monday.getDate() + (offset * 7));
        return monday;
    }

    // Remplir le filtre des chauffeurs
    function populateChauffeursFilter() {
        const chauffeurs = FlotteBusData.getChauffeurs();
        filterChauffeur.innerHTML = '<option value="tous">Tous les chauffeurs</option>';
        chauffeurs.forEach(c => {
            filterChauffeur.innerHTML += `<option value="${c.id}">${c.prenom} ${c.nom} (${c.matricule}) - Base : ${c.villeRattachement}</option>`;
        });
    }

    // Remplir les champs de la modale d'affectation
    function populateAffectationForm() {
        const chauffeurs = FlotteBusData.getChauffeurs().filter(c => c.statut === 'actif');
        selectChauffeur.innerHTML = '<option value="">-- Choisir un chauffeur actif --</option>';
        chauffeurs.forEach(c => {
            selectChauffeur.innerHTML += `<option value="${c.id}" data-ville="${c.villeRattachement}">${c.prenom} ${c.nom} (${c.matricule}) - Ville de base : ${c.villeRattachement}</option>`;
        });

        const cars = FlotteBusData.getCars().filter(c => c.statut !== 'en maintenance');
        selectCar.innerHTML = '<option value="">-- Choisir un véhicule disponible --</option>';
        cars.forEach(c => {
            selectCar.innerHTML += `<option value="${c.id}">${c.marque} ${c.modele} (${c.immatriculation}) - ${c.capacite} places [${c.statut}]</option>`;
        });
    }

    // Règle fondamentale : La ville de départ prend par défaut la ville de rattachement du chauffeur sélectionné !
    selectChauffeur.addEventListener('change', () => {
        const selectedOption = selectChauffeur.options[selectChauffeur.selectedIndex];
        if (selectedOption && selectedOption.dataset.ville) {
            const villeBase = selectedOption.dataset.ville;
            selectDepart.value = villeBase;

            // Si la destination était identique à la nouvelle ville de départ, on adapte la destination
            if (selectDestination.value === villeBase) {
                selectDestination.value = villeBase === 'Yaoundé' ? 'Douala' : 'Yaoundé';
            }
        }
    });

    // Rendu du tableau hebdomadaire
    function renderPlanningTable() {
        const monday = getDisplayMonday(currentWeekOffset);
        const weekDays = getWeekDays(monday);
        const sunday = weekDays[6];

        const startStr = formatDateISO(monday);
        const endStr = formatDateISO(sunday);

        const optDate = { day: 'numeric', month: 'short' };
        weekRangeLabel.textContent = `Semaine du ${monday.toLocaleDateString('fr-FR', optDate)} au ${sunday.toLocaleDateString('fr-FR', { ...optDate, year: 'numeric' })}`;
        if (currentWeekOffset === 0) {
            weekRangeLabel.innerHTML += ' <span class="badge bg-primary-subtle text-primary ms-2">Semaine en cours</span>';
        }

        const selectedChauffeurId = filterChauffeur.value;
        let allTrips = FlotteBusData.getEnrichedTrajets();

        // Filtrer par date (dans la semaine)
        allTrips = allTrips.filter(t => t.date >= startStr && t.date <= endStr);

        // Filtrer par chauffeur si sélectionné
        if (selectedChauffeurId && selectedChauffeurId !== 'tous') {
            allTrips = allTrips.filter(t => t.chauffeurId === selectedChauffeurId);
        }

        // Tri chronologique
        allTrips.sort((a, b) => (a.date + a.heure).localeCompare(b.date + b.heure));

        planningTbody.innerHTML = '';

        if (allTrips.length === 0) {
            planningEmpty.style.display = 'block';
            document.getElementById('planningTableContainer').style.display = 'none';
        } else {
            planningEmpty.style.display = 'none';
            document.getElementById('planningTableContainer').style.display = 'block';

            allTrips.forEach(t => {
                let badgeClass = 'badge-status-programme';
                if (t.statut === 'en service' || t.statut === 'en cours') badgeClass = 'badge-status-service';
                if (t.statut === 'terminé') badgeClass = 'badge-status-termine';
                if (t.statut === 'annulé') badgeClass = 'badge-status-annule';

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="fw-bold text-navy text-capitalize">
                        ${formatFrenchDate(t.date).split(' ')[0]}
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border">${formatShortDate(t.date)}</span>
                    </td>
                    <td>
                        <div class="fw-bold text-navy">${t.chauffeurNom}</div>
                        <small class="text-muted"><i class="bi bi-person-badge text-primary me-1"></i>${t.chauffeurMatricule}</small>
                    </td>
                    <td>
                        <div class="fw-semibold text-primary">
                            ${t.villeDepart} <i class="bi bi-arrow-right text-muted mx-1"></i> ${t.destination}
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-light text-navy border fw-bold px-2 py-1">
                            <i class="bi bi-clock me-1"></i>${t.heure}
                        </span>
                    </td>
                    <td>
                        <div class="fw-semibold">${t.carNom}</div>
                        <small class="badge bg-dark-subtle text-dark border font-monospace">${t.carImmat}</small>
                    </td>
                    <td>
                        <span class="badge-status ${badgeClass} text-uppercase">
                            ${t.statut}
                        </span>
                    </td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-primary me-1" onclick="window.editerAffectation('${t.id}')" title="Modifier l'affectation">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger" onclick="window.demanderSuppressionPlanning('${t.id}')" title="Supprimer du planning">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                `;
                planningTbody.appendChild(tr);
            });
        }
    }

    // Ouvrir la modale d'affectation pour ajouter
    window.ouvrirModalAffectation = function() {
        formAffectation.reset();
        document.getElementById('affectTrajetId').value = '';
        alertConflict.style.display = 'none';

        populateAffectationForm();

        // Si un chauffeur était filtré, le pré-sélectionner !
        const curChf = filterChauffeur.value;
        if (curChf && curChf !== 'tous') {
            selectChauffeur.value = curChf;
            selectChauffeur.dispatchEvent(new Event('change'));
        }

        inputDate.value = formatDateISO(new Date());
        inputHeure.value = '07:30';
        inputPrix.value = 6500;

        document.getElementById('modalAffectationLabel').innerHTML = '<i class="bi bi-calendar-plus-fill text-primary me-2"></i> Planifier un voyage pour un chauffeur';
        modalAffectation.show();
    };

    // Ouvrir la modale pour modifier une affectation existante
    window.editerAffectation = function(id) {
        const trajet = FlotteBusData.getTrajetById(id);
        if (!trajet) return;

        populateAffectationForm();
        alertConflict.style.display = 'none';

        document.getElementById('affectTrajetId').value = trajet.id;
        selectChauffeur.value = trajet.chauffeurId;
        selectCar.value = trajet.carId;
        selectDepart.value = trajet.villeDepart;
        selectDestination.value = trajet.destination;
        inputDate.value = trajet.date;
        inputHeure.value = trajet.heure;
        inputPrix.value = trajet.prix || 6000;
        document.getElementById('affectStatut').value = trajet.statut;
        inputObs.value = trajet.observations || '';

        document.getElementById('modalAffectationLabel').innerHTML = `<i class="bi bi-pencil-square text-primary me-2"></i> Modifier la planification ${trajet.id}`;
        modalAffectation.show();
    };

    // Soumission du formulaire d'affectation
    formAffectation.addEventListener('submit', (e) => {
        e.preventDefault();
        alertConflict.style.display = 'none';

        const id = document.getElementById('affectTrajetId').value;
        const chauffeurId = selectChauffeur.value;
        const carId = selectCar.value;
        const villeDepart = selectDepart.value;
        const destination = selectDestination.value;
        const date = inputDate.value;
        const heure = inputHeure.value;
        const prix = parseInt(inputPrix.value, 10) || 6000;
        const statut = document.getElementById('affectStatut').value;
        const observations = inputObs.value.trim();

        if (!chauffeurId || !carId || !date || !heure) {
            alert('Veuillez remplir toutes les informations d\'affectation obligatoires.');
            return;
        }

        if (villeDepart === destination) {
            alert('La ville de départ et la destination doivent être différentes.');
            return;
        }

        const dataTrajet = {
            chauffeurId,
            carId,
            villeDepart,
            destination,
            date,
            heure,
            prix,
            statut,
            observations
        };

        if (id) dataTrajet.id = id;

        // Sauvegarde avec détection de conflit
        const res = FlotteBusData.saveTrajet(dataTrajet);

        if (!res.success) {
            // Affichage clair et direct de l'erreur de conflit
            alertConflictMsg.textContent = res.message;
            alertConflict.style.display = 'block';
            return;
        }

        modalAffectation.hide();

        const chfObj = FlotteBusData.getChauffeurById(chauffeurId);
        showToast(
            id 
                ? `Voyage mis à jour pour ${chfObj.prenom} ${chfObj.nom}. L'horaire apparaît dans son planning.`
                : `Voyage affecté à ${chfObj.prenom} ${chfObj.nom} (${chfObj.matricule}) ! Il apparaîtra automatiquement dans son espace chauffeur.`,
            'success'
        );

        renderPlanningTable();
    });

    // Suppression
    window.demanderSuppressionPlanning = function(id) {
        tripToDeleteId = id;
        modalConfirmDelete.show();
    };

    btnConfirmDelete.addEventListener('click', () => {
        if (!tripToDeleteId) return;

        const res = FlotteBusData.deleteTrajet(tripToDeleteId);
        modalConfirmDelete.hide();

        if (res.success) {
            showToast('L\'affectation a été retirée du planning.', 'success');
            renderPlanningTable();
        } else {
            alert(res.message);
        }
        tripToDeleteId = null;
    });

    // Navigation par semaine
    btnPrevWeek.addEventListener('click', () => {
        currentWeekOffset--;
        renderPlanningTable();
    });

    btnNextWeek.addEventListener('click', () => {
        currentWeekOffset++;
        renderPlanningTable();
    });

    btnCurrentWeek.addEventListener('click', () => {
        currentWeekOffset = 0;
        renderPlanningTable();
    });

    // Changement de filtre chauffeur
    filterChauffeur.addEventListener('change', renderPlanningTable);

    // Initialisation
    populateChauffeursFilter();
    renderPlanningTable();
});
