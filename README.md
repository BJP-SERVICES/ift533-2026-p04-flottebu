# FlotteBus – Plateforme de Gestion des Cars Interurbains (Cameroun)

Bienvenue sur le projet **FlotteBus**, une application web moderne, professionnelle et intuitive dédiée à la régulation et à la gestion du transport interurbain au Cameroun (Yaoundé, Douala, Ngaoundéré, Garoua, Maroua, Bafoussam, Bertoua, etc.).

---

## 🚌 Caractéristiques du Projet

- **Architecture 100% Frontend** : Aucune dépendance backend, aucun serveur, aucune API externe, aucune base de données SQL/NoSQL requise.
- **Technologies** : HTML5, CSS3 personnalisé, Bootstrap 5 (CDN), Bootstrap Icons, JavaScript Vanilla (ES6+).
- **Persistance des Données** : `LocalStorage` pour la simulation complète de la flotte, des chauffeurs, des trajets et des administrateurs.
- **Gestion des Sessions** : `SessionStorage` pour l'authentification et le contrôle d'accès basé sur les rôles (`admin` et `chauffeur`).
- **Détection des Conflits** : Algorithme intelligent empêchant d'affecter un car ou un chauffeur à deux voyages ayant le même horaire de départ.
- **Synchronisation en Temps Réel** : Toute modification effectuée par un administrateur sur un voyage ou un planning est instantanément reflétée dans l'espace du chauffeur concerné.

---

## 📂 Structure des Fichiers

```text
FlotteBus/
│
├── index.html                   # Page d'accueil moderne avec hero image et dégradé bleu foncé
├── login-chauffeur.html         # Connexion chauffeur (sans création de compte publique)
├── login-admin.html             # Connexion administrateur
├── dashboard-chauffeur.html     # Espace chauffeur (consultation planning et prochain départ)
├── dashboard-admin.html         # Tableau de bord principal administrateur (statistiques & synthèses)
├── README.md                    # Documentation complète
│
├── admin/                       # Module de gestion d'administration
│   ├── carte-gps.html           # Supervision GPS en direct de la flotte (Carte Leaflet & Signaux mobiles)
│   ├── cars.html                # Gestion du parc de véhicules (CRUD, recherche, filtres)
│   ├── chauffeurs.html          # Gestion des chauffeurs (comptes, matricules, permis)
│   ├── trajets.html             # Programmation des voyages interurbains
│   ├── plannings.html           # Emplois du temps hebdomadaires & affectations
│   └── administrateurs.html     # Gestion des accès administrateurs (protection dernier actif)
│
├── css/
│   ├── style.css                # Charte graphique, variables CSS, typographie et composants
│   ├── auth.css                 # Design des pages de connexion et cartes d'authentification
│   └── dashboard.css            # Layouts sidebar, cartes statistiques et feuille de route
│
├── js/
│   ├── data.js                  # Données initiales et gestionnaire LocalStorage (CRUD & Conflits & GPS)
│   ├── auth.js                  # Gestion des sessions, contrôle d'accès et notifications toast
│   ├── chauffeur.js             # Logique dynamique du dashboard chauffeur & Guidage GPS
│   ├── carte-gps.js             # Carte interactive de supervision de la flotte (Leaflet)
│   ├── admin.js                 # Statistiques et synthèses de la console admin
│   ├── cars.js                  # Logique de gestion des véhicules
│   ├── chauffeurs.js            # Logique de gestion des chauffeurs
│   ├── trajets.js               # Logique de programmation des voyages
│   ├── plannings.js             # Affectation hebdomadaire et vérification anti-conflit
│   └── administrateurs.js      # Gestion des comptes administrateurs
│
└── assets/
    └── images/
        └── logo.svg             # Logo vectoriel officiel FlotteBus
```

---

## 🔑 Identifiants de Démonstration

Des boutons de remplissage rapide en 1 clic sont disponibles directement sur les pages de connexion.

### Espace Administrateur (`login-admin.html`)
| Rôle | Identifiant | Mot de passe | Nom complet |
|---|---|---|---|
| Super Administrateur | `admin` | `admin123` | Armel Kamga |
| Régulatrice | `marthe` | `admin123` | Marthe Ngo Biboum |

### Espace Chauffeur (`login-chauffeur.html`)
| Matricule | Identifiant alternatif | Mot de passe | Chauffeur & Ville de base |
|---|---|---|---|
| `CH-2026-01` | `atchounkeu` | `chauf123` | Alain Tchounkeu (*Ngaoundéré*) |
| `CH-2026-02` | `dmballa` | `chauf123` | Dieudonné Mballa (*Yaoundé*) |
| `CH-2026-03` | `aoumarou` | `chauf123` | Aboubakar Oumarou (*Garoua*) |
| `CH-2026-04` | `jpfotso` | `chauf123` | Jean-Pierre Fotso (*Bafoussam*) |

---

## 🧪 Scénarios de Test et Démonstration

1. **Connexion Administrateur** :
   - Rendez-vous sur `index.html` puis cliquez sur « Connexion Administrateur ».
   - Utilisez le compte `admin` / `admin123`.
2. **Création d'un Chauffeur** :
   - Allez dans « Gestion des chauffeurs », cliquez sur « Nouveau chauffeur ».
   - Saisissez un nouveau chauffeur (ex: *Paul Biya*, Matricule `CH-2026-06`, mot de passe `chauf123`).
3. **Connexion du nouveau Chauffeur** :
   - Déconnectez-vous et rendez-vous sur `login-chauffeur.html`.
   - Connectez-vous avec `CH-2026-06` / `chauf123`. Le tableau de bord s'ouvre à son nom !
4. **Ajout d'un Car** :
   - Reconnectez-vous en admin, allez dans « Gestion des cars », ajoutez un nouveau bus (ex: `LT-777-AA`, *Toyota Coaster VIP*, 30 places).
5. **Programmation & Affectation d'un Trajet** :
   - Allez dans « Emplois du temps » ou « Gestion des trajets ».
   - Affectez un voyage à votre nouveau chauffeur avec le nouveau car.
6. **Vérification de l'anti-conflit** :
   - Tentez d'affecter le même car ou le même chauffeur à la même date et à la même heure : une alerte rouge claire empêchera l'enregistrement !
7. **Consultation Chauffeur** :
   - Connectez-vous avec le compte du chauffeur : le voyage apparaît immédiatement dans son prochain départ et sur sa grille de la semaine.
8. **Modification d'horaire** :
   - Modifiez l'heure depuis l'espace admin : elle est instantanément actualisée côté chauffeur.
