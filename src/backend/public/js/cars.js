/**
 * FlotteBus - Gestion des Cars (Véhicules)
 */

document.addEventListener('DOMContentLoaded', () => {
    // Contrôle d'accès : Réservé aux administrateurs (sous-dossier admin/)
    const currentUser = FlotteBusAuth.requireAuth('admin', true);
    if (!currentUser) return;

    // Mise à jour de l'identité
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

    // Éléments du DOM
    const carsTbody = document.getElementById('carsTbody');
    const searchInput = document.getElementById('searchCarInput');
    const filterStatus = document.getElementById('filterCarStatus');
    const formCar = document.getElementById('formCar');
    const modalCarEl = document.getElementById('modalCar');
    const modalCar = new bootstrap.Modal(modalCarEl);
    const modalTitle = document.getElementById('modalCarLabel');
    const modalConfirmDeleteEl = document.getElementById('modalConfirmDelete');
    const modalConfirmDelete = new bootstrap.Modal(modalConfirmDeleteEl);
    const btnConfirmDelete = document.getElementById('btnConfirmDeleteCar');

    let carToDeleteId = null;

    // Rendu du tableau des cars
    function renderCarsTable() {
        const query = searchInput.value.trim().toLowerCase();
        const statusFilter = filterStatus.value;

        let cars = FlotteBusData.getCars();

        // Filtre recherche
        if (query) {
            cars = cars.filter(c => 
                c.immatriculation.toLowerCase().includes(query) ||
                c.marque.toLowerCase().includes(query) ||
                c.modele.toLowerCase().includes(query) ||
                c.id.toLowerCase().includes(query)
            );
        }

        // Filtre statut
        if (statusFilter && statusFilter !== 'tous') {
            cars = cars.filter(c => c.statut === statusFilter);
        }

        carsTbody.innerHTML = '';

        if (cars.length === 0) {
            carsTbody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center py-4 text-muted">
                        <i class="bi bi-search fs-3 d-block mb-2"></i>
                        Aucun car ne correspond aux critères sélectionnés.
                    </td>
                </tr>
            `;
            return;
        }

        cars.forEach(car => {
            let badgeClass = 'badge-status-disponible';
            if (car.statut === 'en service') badgeClass = 'badge-status-service';
            if (car.statut === 'en maintenance') badgeClass = 'badge-status-maintenance';

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <span class="badge bg-light text-dark border fw-bold">${car.id}</span>
                </td>
                <td>
                    <span class="badge bg-dark-subtle text-dark border px-2 py-1 fw-bold font-monospace">
                        ${car.immatriculation}
                    </span>
                </td>
                <td class="fw-bold text-navy">${car.marque}</td>
                <td>${car.modele}</td>
                <td>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                        <i class="bi bi-people-fill me-1"></i>${car.capacite} places
                    </span>
                </td>
                <td>
                    <span class="badge-status ${badgeClass} text-capitalize">
                        ${car.statut}
                    </span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary me-1" onclick="window.editerCar('${car.id}')" title="Modifier">
                        <i class="bi bi-pencil-square"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" onclick="window.demanderSuppressionCar('${car.id}', '${car.immatriculation}')" title="Supprimer">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            `;
            carsTbody.appendChild(tr);
        });
    }

    // Ouvrir modal ajout
    window.ouvrirModalAjoutCar = function() {
        formCar.reset();
        document.getElementById('carId').value = '';
        modalTitle.innerHTML = '<i class="bi bi-plus-circle-fill text-primary me-2"></i> Ajouter un nouveau car';
        modalCar.show();
    };

    // Ouvrir modal édition
    window.editerCar = function(carId) {
        const car = FlotteBusData.getCarById(carId);
        if (!car) return;

        document.getElementById('carId').value = car.id;
        document.getElementById('carImmatriculation').value = car.immatriculation;
        document.getElementById('carMarque').value = car.marque;
        document.getElementById('carModele').value = car.modele;
        document.getElementById('carCapacite').value = car.capacite;
        document.getElementById('carStatut').value = car.statut;

        modalTitle.innerHTML = `<i class="bi bi-pencil-square text-primary me-2"></i> Modifier le car ${car.id}`;
        modalCar.show();
    };

    // Soumission du formulaire (Ajout ou Modification)
    formCar.addEventListener('submit', (e) => {
        e.preventDefault();

        const id = document.getElementById('carId').value;
        const immatriculation = document.getElementById('carImmatriculation').value.trim();
        const marque = document.getElementById('carMarque').value.trim();
        const modele = document.getElementById('carModele').value.trim();
        const capacite = parseInt(document.getElementById('carCapacite').value, 10);
        const statut = document.getElementById('carStatut').value;

        if (!immatriculation || !marque || !modele || isNaN(capacite) || capacite <= 0) {
            alert('Veuillez remplir correctement tous les champs obligatoires.');
            return;
        }

        const carData = {
            immatriculation,
            marque,
            modele,
            capacite,
            statut
        };

        if (id) {
            carData.id = id;
            FlotteBusData.saveCar(carData);
            showToast(`Le car ${carData.immatriculation} a été mis à jour avec succès.`, 'success');
        } else {
            FlotteBusData.saveCar(carData);
            showToast(`Nouveau car ${carData.immatriculation} ajouté à la flotte.`, 'success');
        }

        modalCar.hide();
        renderCarsTable();
    });

    // Demande de suppression avec confirmation
    window.demanderSuppressionCar = function(carId, immat) {
        carToDeleteId = carId;
        document.getElementById('deleteCarImmat').textContent = immat;
        modalConfirmDelete.show();
    };

    // Confirmation effective de suppression
    btnConfirmDelete.addEventListener('click', () => {
        if (!carToDeleteId) return;

        const res = FlotteBusData.deleteCar(carToDeleteId);
        modalConfirmDelete.hide();

        if (res.success) {
            showToast('Le véhicule a été supprimé de la flotte.', 'success');
            renderCarsTable();
        } else {
            alert(res.message);
        }
        carToDeleteId = null;
    });

    // Événements de recherche et filtre
    searchInput.addEventListener('input', renderCarsTable);
    filterStatus.addEventListener('change', renderCarsTable);

    // Initialisation
    renderCarsTable();
});
