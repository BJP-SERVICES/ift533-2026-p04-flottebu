/**
 * FlotteBus - Gestion des cars interurbains
 * Module de gestion des données (LocalStorage)
 */

const STORAGE_KEYS = {
    CARS: 'flottebus_cars',
    CHAUFFEURS: 'flottebus_chauffeurs',
    TRAJETS: 'flottebus_trajets',
    ADMINS: 'flottebus_admins',
    GPS_POSITIONS: 'flottebus_gps_positions',
    INITIALIZED: 'flottebus_initialized_v1'
};

// Villes camerounaises de référence et coordonnées GPS réelles
const VILLES_CAMEROUN = [
    'Yaoundé',
    'Douala',
    'Ngaoundéré',
    'Garoua',
    'Maroua',
    'Bafoussam',
    'Bertoua',
    'Bamenda',
    'Kribi',
    'Limbe'
];

const COORDONNEES_VILLES = {
    'Yaoundé': { lat: 3.8480, lng: 11.5021 },
    'Douala': { lat: 4.0511, lng: 9.7679 },
    'Ngaoundéré': { lat: 7.3167, lng: 13.5833 },
    'Garoua': { lat: 9.3000, lng: 13.4000 },
    'Maroua': { lat: 10.5956, lng: 14.3247 },
    'Bafoussam': { lat: 5.4778, lng: 10.4176 },
    'Bertoua': { lat: 4.5773, lng: 13.6847 },
    'Bamenda': { lat: 5.9631, lng: 10.1591 },
    'Kribi': { lat: 2.9372, lng: 9.9077 },
    'Limbe': { lat: 4.0244, lng: 9.2149 }
};

// Distances routières approximatives en km entre les villes (interurbain Cameroun)
const DISTANCES_ROUTIERES = {
    'Yaoundé-Douala': 240,
    'Douala-Yaoundé': 240,
    'Yaoundé-Bafoussam': 295,
    'Bafoussam-Yaoundé': 295,
    'Douala-Bafoussam': 215,
    'Bafoussam-Douala': 215,
    'Ngaoundéré-Garoua': 280,
    'Garoua-Ngaoundéré': 280,
    'Garoua-Maroua': 208,
    'Maroua-Garoua': 208,
    'Yaoundé-Ngaoundéré': 850,
    'Ngaoundéré-Yaoundé': 850,
    'Yaoundé-Bertoua': 345,
    'Bertoua-Yaoundé': 345,
    'Ngaoundéré-Bertoua': 460,
    'Bertoua-Ngaoundéré': 460,
    'Douala-Kribi': 170,
    'Kribi-Douala': 170,
    'Yaoundé-Kribi': 290,
    'Kribi-Yaoundé': 290,
    'Douala-Limbe': 75,
    'Limbe-Douala': 75,
    'Bafoussam-Bamenda': 80,
    'Bamenda-Bafoussam': 80
};

// Formule de Haversine pour calculer la distance à vol d'oiseau si non répertoriée
function haversineDistance(lat1, lon1, lat2, lon2) {
    const R = 6371; // Rayon de la Terre en km
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a = 
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * 
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return Math.round(R * c);
}

// Obtenir la distance routière estimée
function getRoadDistance(villeA, villeB) {
    const key = `${villeA}-${villeB}`;
    if (DISTANCES_ROUTIERES[key]) {
        return DISTANCES_ROUTIERES[key];
    }
    const coordA = COORDONNEES_VILLES[villeA];
    const coordB = COORDONNEES_VILLES[villeB];
    if (coordA && coordB) {
        // Facteur de sinuosité des routes de ~1.28
        return Math.round(haversineDistance(coordA.lat, coordA.lng, coordB.lat, coordB.lng) * 1.28);
    }
    return 250; // Valeur par défaut
}

// Calculer le temps estimé de voyage (vitesse moyenne car ~65 km/h)
function estimateTravelTimeMinutes(distanceKm, avgSpeedKmH = 65) {
    return Math.round((distanceKm / avgSpeedKmH) * 60);
}

// Formater la durée en heures et minutes (ex: 3h 45min)
function formatDuration(minutes) {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    if (h === 0) return `${m} min`;
    return `${h}h ${m < 10 ? '0' : ''}${m}min`;
}

// Helper pour formater une date en YYYY-MM-DD
function formatDateISO(date) {
    const d = new Date(date);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// Obtenir le lundi de la semaine d'une date donnée
function getMonday(d) {
    const date = new Date(d);
    const day = date.getDay();
    const diff = date.getDate() - day + (day === 0 ? -6 : 1); // ajuster si dimanche
    const monday = new Date(date.setDate(diff));
    monday.setHours(0, 0, 0, 0);
    return monday;
}

// Obtenir les 7 jours d'une semaine à partir d'un lundi
function getWeekDays(monday) {
    const days = [];
    for (let i = 0; i < 7; i++) {
        const d = new Date(monday);
        d.setDate(monday.getDate() + i);
        days.push(d);
    }
    return days;
}

// Formatage convivial français de la date (ex: Lundi 16 novembre 2026)
function formatFrenchDate(dateStr) {
    if (!dateStr) return '';
    const parts = dateStr.split('-');
    if (parts.length === 3) {
        const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
        return d.toLocaleDateString('fr-FR', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
    }
    return dateStr;
}

// Formatage court (ex: Lun 16/11)
function formatShortDate(dateStr) {
    if (!dateStr) return '';
    const parts = dateStr.split('-');
    if (parts.length === 3) {
        const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
        return d.toLocaleDateString('fr-FR', {
            weekday: 'short',
            day: '2-digit',
            month: '2-digit'
        });
    }
    return dateStr;
}

const FlotteBusData = {
    // Initialisation des données de démonstration
    init() {
        if (!localStorage.getItem(STORAGE_KEYS.INITIALIZED)) {
            this.resetToDefaults();
        }
    },

    resetToDefaults() {
        // 1. Administrateurs initiaux (2)
        const admins = [
            {
                id: 'ADM-001',
                nom: 'Kamga',
                prenom: 'Armel',
                username: 'admin',
                password: 'admin123',
                role: 'admin',
                statut: 'actif',
                email: 'armel.kamga@flottebus.cm',
                creeLe: '2026-01-10'
            },
            {
                id: 'ADM-002',
                nom: 'Ngo Biboum',
                prenom: 'Marthe',
                username: 'marthe',
                password: 'admin123',
                role: 'admin',
                statut: 'actif',
                email: 'marthe.ngo@flottebus.cm',
                creeLe: '2026-02-15'
            }
        ];

        // 2. Chauffeurs initiaux (5)
        const chauffeurs = [
            {
                id: 'CHF-001',
                matricule: 'CH-2026-01',
                nom: 'Tchounkeu',
                prenom: 'Alain',
                telephone: '+237 677 12 34 56',
                permis: 'PC-YAO-9942',
                villeRattachement: 'Ngaoundéré',
                username: 'atchounkeu',
                password: 'chauf123',
                statut: 'actif',
                dateEmbauche: '2024-03-01'
            },
            {
                id: 'CHF-002',
                matricule: 'CH-2026-02',
                nom: 'Mballa',
                prenom: 'Dieudonné',
                telephone: '+237 699 87 65 43',
                permis: 'PC-DLA-8721',
                villeRattachement: 'Yaoundé',
                username: 'dmballa',
                password: 'chauf123',
                statut: 'actif',
                dateEmbauche: '2023-08-15'
            },
            {
                id: 'CHF-003',
                matricule: 'CH-2026-03',
                nom: 'Oumarou',
                prenom: 'Aboubakar',
                telephone: '+237 675 33 44 55',
                permis: 'PC-GAR-5412',
                villeRattachement: 'Garoua',
                username: 'aoumarou',
                password: 'chauf123',
                statut: 'actif',
                dateEmbauche: '2024-01-10'
            },
            {
                id: 'CHF-004',
                matricule: 'CH-2026-04',
                nom: 'Fotso',
                prenom: 'Jean-Pierre',
                telephone: '+237 694 22 11 00',
                permis: 'PC-BAF-3389',
                villeRattachement: 'Bafoussam',
                username: 'jpfotso',
                password: 'chauf123',
                statut: 'actif',
                dateEmbauche: '2025-05-20'
            },
            {
                id: 'CHF-005',
                matricule: 'CH-2026-05',
                nom: 'Ebanda',
                prenom: 'Samuel',
                telephone: '+237 671 90 80 70',
                permis: 'PC-DLA-4411',
                villeRattachement: 'Douala',
                username: 'sebanda',
                password: 'chauf123',
                statut: 'inactif',
                dateEmbauche: '2024-11-12'
            }
        ];

        // 3. Cars initiaux (8)
        const cars = [
            {
                id: 'CAR-001',
                immatriculation: 'LT-512-AB',
                marque: 'Toyota',
                modele: 'Coaster Executive',
                capacite: 32,
                statut: 'disponible',
                annee: 2024,
                climatisation: true
            },
            {
                id: 'CAR-002',
                immatriculation: 'CE-452-AB',
                marque: 'Toyota',
                modele: 'Coaster VIP',
                capacite: 30,
                statut: 'en service',
                annee: 2025,
                climatisation: true
            },
            {
                id: 'CAR-003',
                immatriculation: 'AD-198-XY',
                marque: 'Mercedes-Benz',
                modele: 'Tourismo 15 RHD',
                capacite: 54,
                statut: 'en service',
                annee: 2023,
                climatisation: true
            },
            {
                id: 'CAR-004',
                immatriculation: 'OU-774-BB',
                marque: 'Yutong',
                modele: 'ZK6122HD Grand Confort',
                capacite: 60,
                statut: 'disponible',
                annee: 2024,
                climatisation: true
            },
            {
                id: 'CAR-005',
                immatriculation: 'NO-331-CC',
                marque: 'Scania',
                modele: 'Marcopolo Paradiso 1200',
                capacite: 50,
                statut: 'en service',
                annee: 2023,
                climatisation: true
            },
            {
                id: 'CAR-006',
                immatriculation: 'EN-882-MK',
                marque: 'Toyota',
                modele: 'HiAce Prestige',
                capacite: 18,
                statut: 'disponible',
                annee: 2025,
                climatisation: true
            },
            {
                id: 'CAR-007',
                immatriculation: 'CE-664-TT',
                marque: 'Yutong',
                modele: 'ZK6129H Premium',
                capacite: 52,
                statut: 'en maintenance',
                annee: 2022,
                climatisation: false
            },
            {
                id: 'CAR-008',
                immatriculation: 'LT-909-ZZ',
                marque: 'Mercedes-Benz',
                modele: 'Sprinter VIP',
                capacite: 22,
                statut: 'en maintenance',
                annee: 2021,
                climatisation: true
            }
        ];

        // 4. Trajets programmés
        // On génère des trajets pour la semaine actuelle et pour la date de référence (Novembre 2026)
        const today = new Date();
        const curMonday = getMonday(today);
        const days = getWeekDays(curMonday);

        const dMon = formatDateISO(days[0]);
        const dTue = formatDateISO(days[1]);
        const dWed = formatDateISO(days[2]);
        const dThu = formatDateISO(days[3]);
        const dFri = formatDateISO(days[4]);
        const dSat = formatDateISO(days[5]);
        const dSun = formatDateISO(days[6]);

        const trajets = [
            {
                id: 'TRJ-001',
                villeDepart: 'Ngaoundéré',
                destination: 'Garoua',
                date: dMon,
                heure: '07:30',
                carId: 'CAR-002',
                chauffeurId: 'CHF-001',
                statut: 'programmé',
                prix: 6500,
                observations: 'Départ à l\'heure de la gare principale. Vérifier la pression des pneus.'
            },
            {
                id: 'TRJ-002',
                villeDepart: 'Garoua',
                destination: 'Maroua',
                date: dTue,
                heure: '09:00',
                carId: 'CAR-002',
                chauffeurId: 'CHF-001',
                statut: 'programmé',
                prix: 5000,
                observations: 'Trajet grand nord en direct.'
            },
            {
                id: 'TRJ-003',
                villeDepart: 'Yaoundé',
                destination: 'Douala',
                date: dMon,
                heure: '06:00',
                carId: 'CAR-003',
                chauffeurId: 'CHF-002',
                statut: 'en service',
                prix: 7000,
                observations: 'Ligne VIP express Yaoundé - Douala.'
            },
            {
                id: 'TRJ-004',
                villeDepart: 'Douala',
                destination: 'Yaoundé',
                date: dWed,
                heure: '14:00',
                carId: 'CAR-003',
                chauffeurId: 'CHF-002',
                statut: 'programmé',
                prix: 7000,
                observations: 'Retour après-midi.'
            },
            {
                id: 'TRJ-005',
                villeDepart: 'Garoua',
                destination: 'Ngaoundéré',
                date: dWed,
                heure: '08:00',
                carId: 'CAR-005',
                chauffeurId: 'CHF-003',
                statut: 'programmé',
                prix: 6500,
                observations: 'Descente Falaise.'
            },
            {
                id: 'TRJ-006',
                villeDepart: 'Ngaoundéré',
                destination: 'Bertoua',
                date: dFri,
                heure: '06:30',
                carId: 'CAR-001',
                chauffeurId: 'CHF-001',
                statut: 'programmé',
                prix: 9000,
                observations: 'Axe Est - Adamaoua.'
            },
            {
                id: 'TRJ-007',
                villeDepart: 'Bafoussam',
                destination: 'Douala',
                date: dThu,
                heure: '07:00',
                carId: 'CAR-004',
                chauffeurId: 'CHF-004',
                statut: 'programmé',
                prix: 5500,
                observations: 'Passage par Loum et Nkongsamba.'
            },
            {
                id: 'TRJ-008',
                villeDepart: 'Yaoundé',
                destination: 'Bafoussam',
                date: dSat,
                heure: '10:30',
                carId: 'CAR-006',
                chauffeurId: 'CHF-002',
                statut: 'programmé',
                prix: 5000,
                observations: 'Weekend Ouest Cameroun.'
            }
        ];

        // Stocker dans le LocalStorage
        localStorage.setItem(STORAGE_KEYS.ADMINS, JSON.stringify(admins));
        localStorage.setItem(STORAGE_KEYS.CHAUFFEURS, JSON.stringify(chauffeurs));
        localStorage.setItem(STORAGE_KEYS.CARS, JSON.stringify(cars));
        localStorage.setItem(STORAGE_KEYS.TRAJETS, JSON.stringify(trajets));
        localStorage.setItem(STORAGE_KEYS.INITIALIZED, 'true');

        console.log('Données FlotteBus initialisées avec succès.');
    },

    // --- CARS ---
    getCars() {
        this.init();
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEYS.CARS)) || [];
        } catch (e) {
            return [];
        }
    },

    getCarById(id) {
        return this.getCars().find(c => c.id === id) || null;
    },

    saveCar(carData) {
        const cars = this.getCars();
        if (carData.id) {
            // Modification
            const index = cars.findIndex(c => c.id === carData.id);
            if (index !== -1) {
                cars[index] = { ...cars[index], ...carData };
            }
        } else {
            // Création
            const newId = 'CAR-' + String(cars.length + 1).padStart(3, '0');
            carData.id = newId;
            cars.push(carData);
        }
        localStorage.setItem(STORAGE_KEYS.CARS, JSON.stringify(cars));
        return carData;
    },

    deleteCar(id) {
        let cars = this.getCars();
        // Vérifier si le car est utilisé dans des trajets programmés
        const trajets = this.getTrajets().filter(t => t.carId === id && t.statut === 'programmé');
        if (trajets.length > 0) {
            return { success: false, message: `Impossible de supprimer ce car : il est affecté à ${trajets.length} trajet(s) programmé(s).` };
        }
        cars = cars.filter(c => c.id !== id);
        localStorage.setItem(STORAGE_KEYS.CARS, JSON.stringify(cars));
        return { success: true };
    },

    // --- CHAUFFEURS ---
    getChauffeurs() {
        this.init();
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEYS.CHAUFFEURS)) || [];
        } catch (e) {
            return [];
        }
    },

    getChauffeurById(id) {
        return this.getChauffeurs().find(chf => chf.id === id) || null;
    },

    getChauffeurByMatriculeOrUsername(query) {
        if (!query) return null;
        const q = query.trim().toLowerCase();
        return this.getChauffeurs().find(chf => 
            chf.matricule.toLowerCase() === q || 
            (chf.username && chf.username.toLowerCase() === q)
        ) || null;
    },

    saveChauffeur(chfData) {
        const chauffeurs = this.getChauffeurs();
        // Vérification de l'unicité du matricule
        const matriculeConflict = chauffeurs.find(c => 
            c.matricule.toLowerCase() === chfData.matricule.toLowerCase() && c.id !== chfData.id
        );
        if (matriculeConflict) {
            return { success: false, message: `Le matricule "${chfData.matricule}" est déjà attribué à un autre chauffeur.` };
        }

        // Vérification de l'unicité de l'identifiant (username)
        const usernameConflict = chauffeurs.find(c => 
            c.username.toLowerCase() === chfData.username.toLowerCase() && c.id !== chfData.id
        );
        if (usernameConflict) {
            return { success: false, message: `L'identifiant de connexion "${chfData.username}" est déjà utilisé.` };
        }

        if (chfData.id) {
            // Modification
            const index = chauffeurs.findIndex(c => c.id === chfData.id);
            if (index !== -1) {
                chauffeurs[index] = { ...chauffeurs[index], ...chfData };
            }
        } else {
            // Création
            const newId = 'CHF-' + String(chauffeurs.length + 1).padStart(3, '0');
            chfData.id = newId;
            chauffeurs.push(chfData);
        }
        localStorage.setItem(STORAGE_KEYS.CHAUFFEURS, JSON.stringify(chauffeurs));
        return { success: true, chauffeur: chfData };
    },

    deleteChauffeur(id) {
        let chauffeurs = this.getChauffeurs();
        // Vérifier si le chauffeur a des trajets en cours ou programmés
        const trajets = this.getTrajets().filter(t => t.chauffeurId === id && t.statut === 'programmé');
        if (trajets.length > 0) {
            return { success: false, message: `Impossible de supprimer ce chauffeur : il a ${trajets.length} voyage(s) programmé(s). Réaffectez ces voyages au préalable.` };
        }
        chauffeurs = chauffeurs.filter(c => c.id !== id);
        localStorage.setItem(STORAGE_KEYS.CHAUFFEURS, JSON.stringify(chauffeurs));
        return { success: true };
    },

    // --- TRAJETS ---
    getTrajets() {
        this.init();
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEYS.TRAJETS)) || [];
        } catch (e) {
            return [];
        }
    },

    getTrajetById(id) {
        return this.getTrajets().find(t => t.id === id) || null;
    },

    getTrajetsByChauffeur(chauffeurId) {
        return this.getTrajets().filter(t => t.chauffeurId === chauffeurId);
    },

    // Vérification de conflits d'horaires
    // "Empêcher qu'un car ou un chauffeur soit affecté à deux voyages ayant exactement le même horaire de départ."
    checkConflict(trajetData, excludeId = null) {
        const trajets = this.getTrajets().filter(t => 
            t.id !== excludeId && 
            t.date === trajetData.date && 
            t.heure === trajetData.heure &&
            t.statut !== 'annulé'
        );

        for (const t of trajets) {
            if (t.carId === trajetData.carId) {
                const car = this.getCarById(trajetData.carId);
                const carName = car ? `${car.marque} ${car.modele} (${car.immatriculation})` : trajetData.carId;
                return {
                    hasConflict: true,
                    type: 'car',
                    message: `Conflit détecté : Le car ${carName} est déjà affecté au trajet "${t.villeDepart} → ${t.destination}" à la même date (${formatFrenchDate(t.date)}) et heure (${t.heure}).`
                };
            }
            if (t.chauffeurId === trajetData.chauffeurId) {
                const chf = this.getChauffeurById(trajetData.chauffeurId);
                const chfName = chf ? `${chf.prenom} ${chf.nom}` : trajetData.chauffeurId;
                return {
                    hasConflict: true,
                    type: 'chauffeur',
                    message: `Conflit détecté : Le chauffeur ${chfName} est déjà affecté au trajet "${t.villeDepart} → ${t.destination}" à la même date (${formatFrenchDate(t.date)}) et heure (${t.heure}).`
                };
            }
        }

        return { hasConflict: false };
    },

    saveTrajet(trajetData) {
        // Validation des conflits
        const conflict = this.checkConflict(trajetData, trajetData.id);
        if (conflict.hasConflict) {
            return { success: false, message: conflict.message };
        }

        const trajets = this.getTrajets();
        if (trajetData.id) {
            // Modification
            const index = trajets.findIndex(t => t.id === trajetData.id);
            if (index !== -1) {
                trajets[index] = { ...trajets[index], ...trajetData };
            }
        } else {
            // Création
            const newId = 'TRJ-' + String(trajets.length + 1).padStart(3, '0');
            trajetData.id = newId;
            trajets.push(trajetData);
        }
        localStorage.setItem(STORAGE_KEYS.TRAJETS, JSON.stringify(trajets));
        return { success: true, trajet: trajetData };
    },

    deleteTrajet(id) {
        let trajets = this.getTrajets();
        trajets = trajets.filter(t => t.id !== id);
        localStorage.setItem(STORAGE_KEYS.TRAJETS, JSON.stringify(trajets));
        return { success: true };
    },

    // --- ADMINS ---
    getAdmins() {
        this.init();
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEYS.ADMINS)) || [];
        } catch (e) {
            return [];
        }
    },

    getAdminById(id) {
        return this.getAdmins().find(a => a.id === id) || null;
    },

    getAdminByUsername(username) {
        if (!username) return null;
        const u = username.trim().toLowerCase();
        return this.getAdmins().find(a => a.username.toLowerCase() === u) || null;
    },

    saveAdmin(adminData) {
        const admins = this.getAdmins();
        // Vérification de l'unicité de l'identifiant
        const conflict = admins.find(a => 
            a.username.toLowerCase() === adminData.username.toLowerCase() && a.id !== adminData.id
        );
        if (conflict) {
            return { success: false, message: `L'identifiant "${adminData.username}" est déjà utilisé par un autre administrateur.` };
        }

        if (adminData.id) {
            // Règle : Empêcher la désactivation du dernier administrateur actif
            if (adminData.statut === 'inactif') {
                const activeAdmins = admins.filter(a => a.id !== adminData.id && a.statut === 'actif');
                if (activeAdmins.length === 0) {
                    return { success: false, message: 'Action impossible : Vous ne pouvez pas désactiver le dernier administrateur actif du système.' };
                }
            }

            const index = admins.findIndex(a => a.id === adminData.id);
            if (index !== -1) {
                admins[index] = { ...admins[index], ...adminData };
            }
        } else {
            const newId = 'ADM-' + String(admins.length + 1).padStart(3, '0');
            adminData.id = newId;
            adminData.creeLe = formatDateISO(new Date());
            adminData.role = 'admin';
            admins.push(adminData);
        }
        localStorage.setItem(STORAGE_KEYS.ADMINS, JSON.stringify(admins));
        return { success: true, admin: adminData };
    },

    deleteAdmin(id) {
        const admins = this.getAdmins();
        const activeAdmins = admins.filter(a => a.statut === 'actif');
        const targetAdmin = admins.find(a => a.id === id);

        // Empêcher la suppression du dernier compte actif
        if (targetAdmin && targetAdmin.statut === 'actif' && activeAdmins.length <= 1) {
            return { success: false, message: 'Action impossible : Vous ne pouvez pas supprimer le seul administrateur actif.' };
        }

        const filtered = admins.filter(a => a.id !== id);
        localStorage.setItem(STORAGE_KEYS.ADMINS, JSON.stringify(filtered));
        return { success: true };
    },

    // --- GPS & GÉOLOCALISATION ---
    saveChauffeurGPS(chauffeurId, gpsData) {
        let positions = {};
        try {
            positions = JSON.parse(localStorage.getItem(STORAGE_KEYS.GPS_POSITIONS)) || {};
        } catch (e) {
            positions = {};
        }
        positions[chauffeurId] = {
            ...gpsData,
            chauffeurId,
            updatedAt: new Date().toISOString()
        };
        localStorage.setItem(STORAGE_KEYS.GPS_POSITIONS, JSON.stringify(positions));
    },

    getChauffeurGPS(chauffeurId) {
        try {
            const positions = JSON.parse(localStorage.getItem(STORAGE_KEYS.GPS_POSITIONS)) || {};
            return positions[chauffeurId] || null;
        } catch (e) {
            return null;
        }
    },

    getAllGPSPositions() {
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEYS.GPS_POSITIONS)) || {};
        } catch (e) {
            return {};
        }
    },

    // --- ENRICHISSEMENT DES TRAJETS ---
    // Ajoute les objets Chauffeur et Car associés pour affichage aisé
    enrichTrajet(trajet) {
        if (!trajet) return null;
        const car = this.getCarById(trajet.carId);
        const chauffeur = this.getChauffeurById(trajet.chauffeurId);
        return {
            ...trajet,
            car,
            chauffeur,
            carNom: car ? `${car.marque} ${car.modele}` : 'Car non assigné',
            carImmat: car ? car.immatriculation : 'N/A',
            chauffeurNom: chauffeur ? `${chauffeur.prenom} ${chauffeur.nom}` : 'Chauffeur non assigné',
            chauffeurMatricule: chauffeur ? chauffeur.matricule : 'N/A'
        };
    },

    getEnrichedTrajets() {
        return this.getTrajets().map(t => this.enrichTrajet(t));
    }
};

// Initialiser automatiquement au chargement du script
FlotteBusData.init();
