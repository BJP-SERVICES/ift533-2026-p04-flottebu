/**
 * FlotteBus - Logique du Tableau de Bord Général Administrateur
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Contrôle d'accès : Réservé aux administrateurs
    const currentUser = FlotteBusAuth.requireAuth('admin', false);
    if (!currentUser) return;

    // Mise à jour de l'identité de l'administrateur
    const elAdminName = document.getElementById('adminCurrentName');
    const elAdminEmail = document.getElementById('adminCurrentEmail');
    const elAdminAvatar = document.getElementById('adminAvatar');
    if (elAdminName) elAdminName.textContent = `${currentUser.prenom} ${currentUser.nom}`;
    if (elAdminEmail) elAdminEmail.textContent = currentUser.email || `${currentUser.username}@flottebus.cm`;
    if (elAdminAvatar) elAdminAvatar.textContent = (currentUser.prenom[0] + currentUser.nom[0]).toUpperCase();

    // Gestion du menu mobile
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
            if (confirm('Voulez-vous vraiment vous déconnecter de la console administrative ?')) {
                FlotteBusAuth.logout(false);
            }
        });
    }

    // 2. Calcul et affichage des statistiques
    function renderStats() {
        const cars = FlotteBusData.getCars();
        const chauffeurs = FlotteBusData.getChauffeurs();
        const trajets = FlotteBusData.getTrajets();

        const totalCars = cars.length;
        const availableCars = cars.filter(c => c.statut === 'disponible').length;
        const maintenanceCars = cars.filter(c => c.statut === 'en maintenance').length;
        const inServiceCars = cars.filter(c => c.statut === 'en service').length;

        const totalChauffeurs = chauffeurs.length;
        const activeChauffeurs = chauffeurs.filter(c => c.statut === 'actif').length;

        const scheduledTrips = trajets.filter(t => t.statut === 'programmé').length;
        const ongoingTrips = trajets.filter(t => t.statut === 'en service' || t.statut === 'en cours').length;

        document.getElementById('statTotalCars').textContent = totalCars;
        document.getElementById('statAvailableCars').textContent = availableCars;
        document.getElementById('statMaintenanceCars').textContent = maintenanceCars;
        document.getElementById('statTotalChauffeurs').textContent = totalChauffeurs;
        document.getElementById('statScheduledTrips').textContent = scheduledTrips;
        document.getElementById('statOngoingTrips').textContent = ongoingTrips;

        // Taux de disponibilité
        const dispoRate = totalCars > 0 ? Math.round((availableCars / totalCars) * 100) : 0;
        const elDispoRate = document.getElementById('statDispoRate');
        if (elDispoRate) elDispoRate.textContent = `${dispoRate}% du parc disponible`;
    }

    // 3. Tableau des prochains départs
    function renderUpcomingTrips() {
        const trajets = FlotteBusData.getEnrichedTrajets();
        const tbody = document.getElementById('upcomingTripsTbody');
        if (!tbody) return;

        // Tri par date et heure
        trajets.sort((a, b) => (a.date + a.heure).localeCompare(b.date + b.heure));

        // Prendre les 6 prochains
        const nextTrips = trajets.slice(0, 6);

        tbody.innerHTML = '';
        if (nextTrips.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center py-4 text-muted">
                        <i class="bi bi-calendar-x fs-3 d-block mb-2"></i>
                        Aucun voyage programmé dans le système.
                    </td>
                </tr>
            `;
            return;
        }

        nextTrips.forEach(t => {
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
                    <div class="fw-bold text-navy">${t.villeDepart} → ${t.destination}</div>
                    <small class="text-muted">${formatShortDate(t.date)} à ${t.heure}</small>
                </td>
                <td>
                    <div class="fw-semibold">${t.carNom}</div>
                    <small class="badge bg-light text-muted border">${t.carImmat}</small>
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
                    <a href="admin/trajets.html" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-pencil-square"></i>
                    </a>
                </td>
            `;
            tbody.appendChild(tr);
        });
    }

    // Rendu initial
    renderStats();
    renderUpcomingTrips();
});
