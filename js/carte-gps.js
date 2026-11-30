/**
 * FlotteBus - Carte de Supervision GPS en Direct (Admin)
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Contrôle d'accès : Réservé aux administrateurs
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

    // 2. Initialisation de la carte Leaflet du Cameroun
    const map = L.map('adminFleetMap').setView([6.5, 12.5], 6.4);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors | FlotteBus Fleet Control',
        maxZoom: 18
    }).addTo(map);

    // Stockage des marqueurs pour zoom rapide
    const busMarkers = {};
    const routePolylines = [];

    // Ajouter les marqueurs des grandes villes sur la carte
    Object.keys(COORDONNEES_VILLES).forEach(ville => {
        const coord = COORDONNEES_VILLES[ville];
        const cityIcon = L.divIcon({
            html: `<div style="background: rgba(16, 42, 67, 0.85); color: white; padding: 2px 7px; border-radius: 10px; font-size: 10px; font-weight: bold; border: 1px solid white; white-space: nowrap;"><i class="bi bi-geo-alt-fill text-info"></i> ${ville}</div>`,
            className: 'map-city-label',
            iconSize: [60, 20]
        });
        L.marker([coord.lat, coord.lng], { icon: cityIcon }).addTo(map);
    });

    // 3. Charger et positionner les véhicules
    function updateFleetOnMap() {
        // Nettoyer anciens marqueurs de cars et polylignes
        Object.keys(busMarkers).forEach(key => map.removeLayer(busMarkers[key]));
        routePolylines.forEach(p => map.removeLayer(p));
        routePolylines.length = 0;

        const trajets = FlotteBusData.getEnrichedTrajets();
        const activeTrajets = trajets.filter(t => t.statut === 'en service' || t.statut === 'programmé' || t.statut === 'en cours');
        const gpsPositions = FlotteBusData.getAllGPSPositions();

        const activeListContainer = document.getElementById('activeBusesList');
        activeListContainer.innerHTML = '';

        let realGpsCount = 0;
        let totalEnRoute = 0;

        activeTrajets.forEach((trajet, idx) => {
            totalEnRoute++;
            const coordDepart = COORDONNEES_VILLES[trajet.villeDepart] || { lat: 3.8480, lng: 11.5021 };
            const coordDest = COORDONNEES_VILLES[trajet.destination] || { lat: 4.0511, lng: 9.7679 };

            // Tracé de la ligne de parcours
            const poly = L.polyline([
                [coordDepart.lat, coordDepart.lng],
                [coordDest.lat, coordDest.lng]
            ], {
                color: '#0284C7',
                weight: 4,
                opacity: 0.6,
                dashArray: '6, 6'
            }).addTo(map);
            routePolylines.push(poly);

            // Vérifier si le chauffeur a envoyé son vrai GPS de smartphone
            const realGPS = gpsPositions[trajet.chauffeurId];
            let carLat, carLng, isRealGPS = false;

            if (realGPS && realGPS.lat && realGPS.lng) {
                carLat = realGPS.lat;
                carLng = realGPS.lng;
                isRealGPS = true;
                realGpsCount++;
            } else {
                // Simulation réaliste de positionnement sur l'axe routier (ex: 35% à 65% selon l'index)
                const ratio = 0.35 + (idx % 4) * 0.15;
                carLat = coordDepart.lat + (coordDest.lat - coordDepart.lat) * ratio;
                carLng = coordDepart.lng + (coordDest.lng - coordDepart.lng) * ratio;
            }

            // Distance totale & temps restant estimé
            const distTotale = getRoadDistance(trajet.villeDepart, trajet.destination);
            const distRestante = Math.round(haversineDistance(carLat, carLng, coordDest.lat, coordDest.lng) * 1.25);
            const tempsRestant = formatDuration(estimateTravelTimeMinutes(distRestante));

            // Marqueur Car
            const markerHtml = isRealGPS 
                ? `<div class="gps-pulse-marker" style="background:#10B981; box-shadow:0 0 12px #10B981;" title="Signal GPS Smartphone Réel"></div>`
                : `<div style="background:#1976D2; color:white; width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; border:2px solid white; box-shadow:0 3px 8px rgba(0,0,0,0.3); font-size:16px;"><i class="bi bi-bus-front-fill"></i></div>`;

            const carIcon = L.divIcon({
                html: markerHtml,
                className: 'custom-bus-marker',
                iconSize: [34, 34],
                iconAnchor: [17, 17]
            });

            const marker = L.marker([carLat, carLng], { icon: carIcon }).addTo(map);

            const popupContent = `
                <div style="min-width: 210px; font-family:'Inter', sans-serif;">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="badge ${isRealGPS ? 'bg-success' : 'bg-primary'}">${isRealGPS ? '🛰️ Signal GPS Téléphone' : 'Simulation Flotte'}</span>
                        <span class="badge bg-light text-dark border font-monospace">${trajet.carImmat}</span>
                    </div>
                    <div style="font-size:14px; font-weight:bold; color:#102A43; margin-top:4px;">
                        ${trajet.villeDepart} → <span style="color:#0284C7;">${trajet.destination}</span>
                    </div>
                    <hr style="margin: 6px 0;">
                    <div style="font-size:12px; color:#475569;">
                        <strong>Chauffeur :</strong> ${trajet.chauffeurNom} (${trajet.chauffeurMatricule})<br>
                        <strong>Car :</strong> ${trajet.carNom}<br>
                        <strong>Distance restante :</strong> ${distRestante} km<br>
                        <strong>Temps estimé :</strong> ~${tempsRestant}<br>
                        <strong>Heure de départ :</strong> ${trajet.heure}
                    </div>
                </div>
            `;

            marker.bindPopup(popupContent);
            busMarkers[trajet.id] = marker;

            // Ajout dans la liste latérale interactive
            const cardItem = document.createElement('div');
            cardItem.className = 'p-3 bg-white border rounded mb-2 shadow-sm d-flex justify-content-between align-items-center';
            cardItem.style.cursor = 'pointer';
            cardItem.innerHTML = `
                <div>
                    <div class="d-flex align-items-center gap-1 mb-1">
                        <span class="badge bg-light text-dark border font-monospace">${trajet.carImmat}</span>
                        ${isRealGPS ? '<span class="badge bg-success-subtle text-success small"><i class="bi bi-broadcast"></i> GPS Smartphone</span>' : '<span class="badge bg-secondary-subtle text-secondary small">En transit</span>'}
                    </div>
                    <div class="fw-bold text-navy small">${trajet.villeDepart} → ${trajet.destination}</div>
                    <small class="text-muted"><i class="bi bi-person me-1"></i>${trajet.chauffeurNom}</small>
                </div>
                <div class="text-end">
                    <span class="badge bg-primary-subtle text-primary fw-bold d-block">~${tempsRestant}</span>
                    <small class="text-muted">${distRestante} km restants</small>
                </div>
            `;

            cardItem.addEventListener('click', () => {
                map.setView([carLat, carLng], 10, { animate: true });
                marker.openPopup();
            });

            activeListContainer.appendChild(cardItem);
        });

        // Mettre à jour les compteurs
        document.getElementById('statEnRouteCount').textContent = totalEnRoute;
        document.getElementById('statRealGpsCount').textContent = realGpsCount;
    }

    // Bouton de rafraîchissement
    const btnRefresh = document.getElementById('btnRefreshGPS');
    if (btnRefresh) {
        btnRefresh.addEventListener('click', () => {
            updateFleetOnMap();
            showToast('Positions et signaux GPS actualisés.', 'info');
        });
    }

    // Chargement initial
    updateFleetOnMap();
});
