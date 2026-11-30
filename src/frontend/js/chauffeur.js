/**
 * FlotteBus - Logique du Tableau de Bord Chauffeur
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Contrôle d'accès : Réservé aux chauffeurs connectés
    const currentUser = FlotteBusAuth.requireAuth('chauffeur', false);
    if (!currentUser) return;

    // État local de navigation des semaines (offset par rapport au lundi de la semaine en cours)
    let currentWeekOffset = 0; // 0 = cette semaine, -1 = semaine précédente, +1 = semaine suivante

    // Éléments du DOM
    const elDriverName = document.getElementById('driverName');
    const elDriverMatricule = document.getElementById('driverMatricule');
    const elDriverCity = document.getElementById('driverCity');
    const elCurrentDate = document.getElementById('currentDateText');
    const elNextTripContainer = document.getElementById('nextTripContainer');
    const elScheduleTbody = document.getElementById('scheduleTableBody');
    const elScheduleEmpty = document.getElementById('scheduleEmptyMessage');
    const elWeekRangeLabel = document.getElementById('weekRangeLabel');
    const btnPrevWeek = document.getElementById('btnPrevWeek');
    const btnNextWeek = document.getElementById('btnNextWeek');
    const btnCurrentWeek = document.getElementById('btnCurrentWeek');
    const btnLogout = document.getElementById('btnLogout');

    // 2. Initialiser l'en-tête
    elDriverName.textContent = `${currentUser.prenom} ${currentUser.nom}`;
    elDriverMatricule.textContent = currentUser.matricule;
    if (elDriverCity) elDriverCity.textContent = currentUser.villeRattachement || 'Non définie';

    // Date du jour en français
    const now = new Date();
    elCurrentDate.textContent = now.toLocaleDateString('fr-FR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    });

    // Déconnexion
    btnLogout.addEventListener('click', (e) => {
        e.preventDefault();
        if (confirm('Voulez-vous vraiment vous déconnecter de votre espace chauffeur ?')) {
            FlotteBusAuth.logout(false);
        }
    });

    // Helper pour calculer le lundi de la semaine affichée
    function getDisplayMonday(offsetWeeks = 0) {
        const monday = getMonday(new Date());
        monday.setDate(monday.getDate() + (offsetWeeks * 7));
        return monday;
    }

    // 3. Charger et afficher le Résumé du Prochain Voyage
    function renderNextTrip() {
        const allTrips = FlotteBusData.getTrajetsByChauffeur(currentUser.id);
        const todayStr = formatDateISO(new Date());

        // Filtrer les trajets futurs ou du jour, non annulés, triés par date et heure
        const upcomingTrips = allTrips
            .filter(t => t.date >= todayStr && t.statut !== 'annulé' && t.statut !== 'terminé')
            .sort((a, b) => (a.date + a.heure).localeCompare(b.date + b.heure));

        // Si aucun prochain voyage strict aujourd'hui ou après, prendre le dernier voyage programmé disponible
        const nextTrip = upcomingTrips.length > 0 
            ? upcomingTrips[0] 
            : allTrips.find(t => t.statut === 'programmé') || allTrips[0];

        if (!nextTrip) {
            elNextTripContainer.innerHTML = `
                <div class="card-fb p-4 text-center">
                    <div class="empty-state">
                        <i class="bi bi-calendar-x empty-state-icon"></i>
                        <h5 class="fw-bold text-navy">Aucun voyage assigné pour le moment</h5>
                        <p class="text-muted mb-0">La régulation n'a pas encore programmé de nouveau départ pour votre matricule.</p>
                    </div>
                </div>
            `;
            return;
        }

        const enriched = FlotteBusData.enrichTrajet(nextTrip);

        let badgeClass = 'badge-status-programme';
        if (enriched.statut === 'en service') badgeClass = 'badge-status-service';
        if (enriched.statut === 'terminé') badgeClass = 'badge-status-termine';
        if (enriched.statut === 'annulé') badgeClass = 'badge-status-annule';

        elNextTripContainer.innerHTML = `
            <div class="next-trip-card animate-fade-in">
                <div class="next-trip-header">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-clock-history fs-5 text-primary"></i>
                        <span class="fw-bold text-navy">Prochain voyage prévu</span>
                    </div>
                    <span class="badge-status ${badgeClass} text-uppercase">
                        ${enriched.statut}
                    </span>
                </div>
                <div class="next-trip-body">
                    <div class="next-trip-route">
                        <div>
                            <span class="small text-muted text-uppercase fw-bold d-block">Départ</span>
                            <span class="next-trip-city text-primary">${enriched.villeDepart}</span>
                        </div>
                        <div class="next-trip-arrow">
                            <i class="bi bi-arrow-right"></i>
                        </div>
                        <div>
                            <span class="small text-muted text-uppercase fw-bold d-block">Destination</span>
                            <span class="next-trip-city">${enriched.destination}</span>
                        </div>
                    </div>

                    <div class="next-trip-details-grid">
                        <div class="trip-detail-item">
                            <span class="trip-detail-label"><i class="bi bi-calendar3 me-1"></i> Date du voyage</span>
                            <span class="trip-detail-value">${formatFrenchDate(enriched.date)}</span>
                        </div>
                        <div class="trip-detail-item">
                            <span class="trip-detail-label"><i class="bi bi-alarm me-1"></i> Heure de départ</span>
                            <span class="trip-detail-value text-primary fs-5">${enriched.heure}</span>
                        </div>
                        <div class="trip-detail-item">
                            <span class="trip-detail-label"><i class="bi bi-bus-front me-1"></i> Car attribué</span>
                            <span class="trip-detail-value">${enriched.carNom}</span>
                        </div>
                        <div class="trip-detail-item">
                            <span class="trip-detail-label"><i class="bi bi-card-heading me-1"></i> Immatriculation</span>
                            <span class="trip-detail-value"><span class="badge bg-light text-dark border">${enriched.carImmat}</span></span>
                        </div>
                    </div>

                    <div class="mt-3 pt-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="small text-muted">
                            <i class="bi bi-info-circle me-1"></i> Présentez-vous à la gare routière 45 minutes avant l'heure de départ.
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button class="btn btn-sm btn-success" onclick="window.ouvrirGPSModal('${enriched.id}')">
                                <i class="bi bi-broadcast me-1"></i> Suivi GPS & Itinéraire
                            </button>
                            <button class="btn btn-sm btn-fb-primary" onclick="window.ouvrirDetailsModal('${enriched.id}')">
                                <i class="bi bi-eye"></i> Voir détails
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    // 4. Charger et afficher l'Emploi du temps de la semaine
    function renderWeeklySchedule() {
        const monday = getDisplayMonday(currentWeekOffset);
        const weekDays = getWeekDays(monday);
        const sunday = weekDays[6];

        const startStr = formatDateISO(monday);
        const endStr = formatDateISO(sunday);

        // Mettre à jour le libellé de la semaine
        const optDate = { day: 'numeric', month: 'short' };
        elWeekRangeLabel.textContent = `Semaine du ${monday.toLocaleDateString('fr-FR', optDate)} au ${sunday.toLocaleDateString('fr-FR', { ...optDate, year: 'numeric' })}`;
        if (currentWeekOffset === 0) {
            elWeekRangeLabel.innerHTML += ' <span class="badge bg-primary-subtle text-primary ms-2">Semaine en cours</span>';
        }

        // Récupérer les trajets du chauffeur
        const allTrips = FlotteBusData.getTrajetsByChauffeur(currentUser.id);

        // Filtrer les trajets appartenant aux 7 jours de la semaine affichée
        const weekTrips = allTrips.filter(t => t.date >= startStr && t.date <= endStr);
        weekTrips.sort((a, b) => (a.date + a.heure).localeCompare(b.date + b.heure));

        elScheduleTbody.innerHTML = '';

        if (weekTrips.length === 0) {
            elScheduleEmpty.style.display = 'block';
            document.getElementById('scheduleTable').style.display = 'none';
        } else {
            elScheduleEmpty.style.display = 'none';
            document.getElementById('scheduleTable').style.display = 'table';

            weekTrips.forEach(trip => {
                const enriched = FlotteBusData.enrichTrajet(trip);

                let badgeClass = 'badge-status-programme';
                if (enriched.statut === 'en service') badgeClass = 'badge-status-service';
                if (enriched.statut === 'terminé') badgeClass = 'badge-status-termine';
                if (enriched.statut === 'annulé') badgeClass = 'badge-status-annule';

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="fw-bold text-navy">
                        ${formatFrenchDate(enriched.date).split(' ')[0]}
                    </td>
                    <td>
                        ${formatShortDate(enriched.date)}
                    </td>
                    <td class="fw-semibold text-primary">
                        <i class="bi bi-geo-alt-fill text-danger small me-1"></i>${enriched.villeDepart}
                    </td>
                    <td class="fw-semibold text-dark">
                        <i class="bi bi-geo-alt small me-1"></i>${enriched.destination}
                    </td>
                    <td>
                        <span class="badge bg-light text-navy border fw-bold px-2 py-1">
                            <i class="bi bi-clock me-1"></i>${enriched.heure}
                        </span>
                    </td>
                    <td>
                        <div><strong>${enriched.carNom}</strong></div>
                        <small class="text-muted">${enriched.carImmat}</small>
                    </td>
                    <td>
                        <span class="badge-status ${badgeClass} text-uppercase">
                            ${enriched.statut}
                        </span>
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-primary" onclick="window.ouvrirDetailsModal('${enriched.id}')" title="Consulter la fiche complète">
                            <i class="bi bi-info-circle me-1"></i> Détails
                        </button>
                    </td>
                `;
                elScheduleTbody.appendChild(tr);
            });
        }
    }

    // Gestion de la navigation hebdomadaire
    btnPrevWeek.addEventListener('click', () => {
        currentWeekOffset--;
        renderWeeklySchedule();
    });

    btnNextWeek.addEventListener('click', () => {
        currentWeekOffset++;
        renderWeeklySchedule();
    });

    btnCurrentWeek.addEventListener('click', () => {
        currentWeekOffset = 0;
        renderWeeklySchedule();
    });

    // 5. Fenêtre Modale « Voir les détails d'un voyage »
    window.ouvrirDetailsModal = function(trajetId) {
        const trajet = FlotteBusData.getTrajetById(trajetId);
        if (!trajet) return;
        const enriched = FlotteBusData.enrichTrajet(trajet);

        document.getElementById('modalTrajetId').textContent = enriched.id;
        document.getElementById('modalTrajetDepart').textContent = enriched.villeDepart;
        document.getElementById('modalTrajetDestination').textContent = enriched.destination;
        document.getElementById('modalTrajetDate').textContent = formatFrenchDate(enriched.date);
        document.getElementById('modalTrajetHeure').textContent = enriched.heure;
        document.getElementById('modalTrajetCar').textContent = `${enriched.carNom} (${enriched.car ? enriched.car.capacite : 0} places)`;
        document.getElementById('modalTrajetImmat').textContent = enriched.carImmat;
        document.getElementById('modalTrajetPrix').textContent = enriched.prix ? `${enriched.prix.toLocaleString('fr-FR')} FCFA` : 'Non renseigné';
        document.getElementById('modalTrajetStatut').textContent = enriched.statut;
        document.getElementById('modalTrajetObs').textContent = enriched.observations || 'Aucune consigne particulière.';

        const modalEl = document.getElementById('modalDetailsVoyage');
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
    };

    // 6. Navigation GPS & Géolocalisation réelle du smartphone
    let mapChauffeur = null;
    let markerChauffeur = null;
    let routePolyline = null;
    let gpsWatchId = null;
    let activeTrajetForGPS = null;

    window.ouvrirGPSModal = function(trajetId) {
        const trajet = FlotteBusData.getTrajetById(trajetId);
        if (!trajet) return;
        activeTrajetForGPS = FlotteBusData.enrichTrajet(trajet);

        const modalEl = document.getElementById('modalGPSChauffeur');
        const modal = new bootstrap.Modal(modalEl);

        document.getElementById('gpsModalDestination').textContent = activeTrajetForGPS.destination;
        
        // Calcul distance et temps de route standard
        const distKm = getRoadDistance(activeTrajetForGPS.villeDepart, activeTrajetForGPS.destination);
        const dureeMin = estimateTravelTimeMinutes(distKm);

        document.getElementById('gpsModalDistance').textContent = `${distKm} km`;
        document.getElementById('gpsModalTemps').textContent = `~${formatDuration(dureeMin)}`;

        // Lien direct Google Maps avec guidage
        const googleMapsUrl = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(activeTrajetForGPS.destination + ', Cameroun')}&travelmode=driving`;
        document.getElementById('btnOuvrirGoogleMaps').href = googleMapsUrl;

        modal.show();

        // Initialiser ou redimensionner la carte Leaflet après affichage de la modale
        modalEl.addEventListener('shown.bs.modal', function onModalShown() {
            modalEl.removeEventListener('shown.bs.modal', onModalShown);
            initChauffeurMap(activeTrajetForGPS);
        });
    };

    function initChauffeurMap(trajet) {
        const coordDepart = COORDONNEES_VILLES[trajet.villeDepart] || { lat: 3.8480, lng: 11.5021 };
        const coordDest = COORDONNEES_VILLES[trajet.destination] || { lat: 4.0511, lng: 9.7679 };

        const mapContainer = document.getElementById('mapChauffeurGPS');

        if (!mapChauffeur) {
            mapChauffeur = L.map(mapContainer).setView([coordDepart.lat, coordDepart.lng], 7);

            // Fond de carte OpenStreetMap gratuit et rapide
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors | FlotteBus GPS',
                maxZoom: 18
            }).addTo(mapChauffeur);
        } else {
            mapChauffeur.invalidateSize();
            // Nettoyer les couches précédentes
            mapChauffeur.eachLayer(layer => {
                if (layer instanceof L.Marker || layer instanceof L.Polyline) {
                    mapChauffeur.removeLayer(layer);
                }
            });
        }

        // Marqueur Ville de départ
        const startIcon = L.divIcon({
            html: '<div style="background:#102A43; color:white; padding:4px 8px; border-radius:12px; font-size:11px; font-weight:bold; white-space:nowrap; border:2px solid white; box-shadow:0 2px 6px rgba(0,0,0,0.3);"><i class="bi bi-geo-alt-fill text-info"></i> ' + trajet.villeDepart + '</div>',
            className: 'custom-city-marker',
            iconSize: [80, 30]
        });
        L.marker([coordDepart.lat, coordDepart.lng], { icon: startIcon }).addTo(mapChauffeur);

        // Marqueur Ville d'arrivée
        const destIcon = L.divIcon({
            html: '<div style="background:#10B981; color:white; padding:4px 8px; border-radius:12px; font-size:11px; font-weight:bold; white-space:nowrap; border:2px solid white; box-shadow:0 2px 6px rgba(0,0,0,0.3);"><i class="bi bi-flag-fill"></i> ' + trajet.destination + '</div>',
            className: 'custom-city-marker',
            iconSize: [80, 30]
        });
        L.marker([coordDest.lat, coordDest.lng], { icon: destIcon }).addTo(mapChauffeur);

        // Tracé de l'itinéraire recommandé
        const latlngs = [
            [coordDepart.lat, coordDepart.lng],
            [coordDest.lat, coordDest.lng]
        ];
        routePolyline = L.polyline(latlngs, {
            color: '#1976D2',
            weight: 5,
            opacity: 0.8,
            dashArray: '8, 8'
        }).addTo(mapChauffeur);

        // Ajuster la vue pour voir tout le trajet
        mapChauffeur.fitBounds(L.latLngBounds(latlngs), { padding: [50, 50] });

        // Vérifier si une position GPS est déjà enregistrée pour ce chauffeur
        const savedGPS = FlotteBusData.getChauffeurGPS(currentUser.id);
        if (savedGPS && savedGPS.lat && savedGPS.lng) {
            updateDriverGPSMarker(savedGPS.lat, savedGPS.lng, savedGPS.accuracy);
        }
    }

    // Gestion du clic sur « Activer mon vrai GPS »
    const btnActiverGPS = document.getElementById('btnActiverGPS');
    if (btnActiverGPS) {
        btnActiverGPS.addEventListener('click', () => {
            if (!('geolocation' in navigator)) {
                alert("Votre navigateur ou appareil ne supporte pas la géolocalisation GPS.");
                return;
            }

            const statusTitle = document.getElementById('gpsStatusTitle');
            const statusDetails = document.getElementById('gpsStatusDetails');
            const pulse = document.getElementById('gpsPulseIndicator');
            const staticIcon = document.getElementById('gpsStaticIcon');

            pulse.style.display = 'inline-block';
            staticIcon.style.display = 'none';
            statusTitle.textContent = "Recherche des satellites GPS du smartphone...";
            statusDetails.textContent = "Veuillez autoriser l'accès si votre navigateur le demande.";

            // Demande de position GPS haute précision
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    const accuracy = Math.round(position.coords.accuracy);

                    statusTitle.innerHTML = `<span class="text-success"><i class="bi bi-check-circle-fill"></i> Position GPS réelle verrouillée</span>`;
                    statusDetails.textContent = `Latitude: ${lat.toFixed(4)}, Longitude: ${lng.toFixed(4)} (Précision: ±${accuracy}m)`;
                    btnActiverGPS.innerHTML = `<i class="bi bi-arrow-repeat"></i> Actualiser GPS`;
                    btnActiverGPS.className = 'btn btn-sm btn-outline-success';

                    // Sauvegarder dans LocalStorage pour l'administrateur
                    if (activeTrajetForGPS) {
                        FlotteBusData.saveChauffeurGPS(currentUser.id, {
                            lat,
                            lng,
                            accuracy,
                            trajetId: activeTrajetForGPS.id,
                            carId: activeTrajetForGPS.carId,
                            destination: activeTrajetForGPS.destination,
                            heure: activeTrajetForGPS.heure
                        });

                        // Recalculer distance réelle restante entre la position actuelle et la destination
                        const coordDest = COORDONNEES_VILLES[activeTrajetForGPS.destination];
                        if (coordDest) {
                            const distRestante = Math.round(haversineDistance(lat, lng, coordDest.lat, coordDest.lng) * 1.25);
                            const tpsRestant = estimateTravelTimeMinutes(distRestante);
                            document.getElementById('gpsModalDistance').innerHTML = `${distRestante} km <small class="text-success">(GPS réel)</small>`;
                            document.getElementById('gpsModalTemps').innerHTML = `~${formatDuration(tpsRestant)} restant`;
                        }
                    }

                    updateDriverGPSMarker(lat, lng, accuracy);
                    showToast('Position GPS de votre téléphone mise à jour avec succès.', 'success');
                },
                (error) => {
                    pulse.style.display = 'none';
                    staticIcon.style.display = 'inline-block';
                    let errMsg = "Erreur de géolocalisation.";
                    if (error.code === 1) errMsg = "Accès GPS refusé par l'utilisateur.";
                    if (error.code === 2) errMsg = "Position indisponible (signal GPS faible).";
                    if (error.code === 3) errMsg = "Délai de recherche GPS dépassé.";
                    statusTitle.innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle-fill"></i> Signal GPS non détecté</span>`;
                    statusDetails.textContent = errMsg + " Réessayez ou vérifiez que la localisation est activée sur votre téléphone.";
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0
                }
            );
        });
    }

    function updateDriverGPSMarker(lat, lng, accuracy) {
        if (!mapChauffeur) return;

        if (markerChauffeur) {
            mapChauffeur.removeLayer(markerChauffeur);
        }

        // Marqueur radar bleu personnalisé pour le téléphone du chauffeur
        const carIcon = L.divIcon({
            html: '<div class="gps-pulse-marker" title="Votre position GPS réelle"></div>',
            className: 'custom-driver-pulse',
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });

        markerChauffeur = L.marker([lat, lng], { icon: carIcon }).addTo(mapChauffeur);
        markerChauffeur.bindPopup(`<strong>Votre Smartphone</strong><br>Précision : ±${accuracy}m<br>Signal actif`).openPopup();

        // Centrer la carte sur le chauffeur
        mapChauffeur.setView([lat, lng], 10);
    }

    // Chargement initial
    renderNextTrip();
    renderWeeklySchedule();
});
