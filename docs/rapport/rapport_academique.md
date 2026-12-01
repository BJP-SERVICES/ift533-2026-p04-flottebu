# RAPPORT ACADÉMIQUE DE PROJET — UE IFT533 (NoSQL)
**SUJET P04 : FLOTTEBUS — SYSTÈME DISTRIBUÉ DE GESTION ET SUIVI GÉOSPATIAL DES CARS INTERURBAINS AU CAMEROUN**

*Université de Ngaoundéré — Institut Universitaire de Technologie (IUT)*  
*Département de Génie Informatique — Licence 3 Génie Logiciel — Année Académique 2025/2026*  
*Enseignant Responsable de l'UE : Équipe Pédagogique IFT533*  
*Binôme P04 : BIYOGMAM JAMES PHILIPPE (`24GLO16IU`) & DAYA KPAO PRISCILLE URSUELLA (`24GLO18IU`)*  
*Dépôt GitHub : `https://github.com/BJP-SERVICES/ift533-2026-p04-flottebu`*

---

## RÉSUMÉ EXÉCUTIF

Le présent projet porte sur la conception, l'implémentation et l'évaluation des performances de **FlotteBus**, une plateforme distribuée de régulation, de géolocalisation en temps réel et de billetterie pour le transport interurbain au Cameroun (Yaoundé, Douala, Ngaoundéré, Garoua, Maroua, Bafoussam, Bertoua).

Face aux limitations intrinsèques des systèmes de gestion de bases de données relationnelles traditionnelles (SGBDR) soumises à des volumes massifs de séries temporelles géographiques et à de fortes concurrences d'écriture, notre solution s'appuie sur une architecture hybride NoSQL :
1. **Apache Cassandra 5.0** configuré en cluster distribué de trois nœuds avec facteur de réplication $RF = 3$ pour le stockage partitionné de l'historique GPS (5 000 000 de positions sur 200 véhicules), la grille des départs, et la réservation atomique de sièges par transactions légères (LWT Paxos `IF NOT EXISTS`).
2. **Redis 7.4** comme magasin de données en mémoire haute performance pour le cache de sessions, l'état temps réel de la flotte et la recherche géospatiale par indexation géohash (`GEOSEARCH` dans un rayon de 20 km autour des gares).
3. **Backend PHP 8.2 natif** en architecture MVC modulaire exposant une API RESTful normalisée.
4. **Simulateur GPS temps réel** de 200 cars circulant sur les corridors camerounais avec mise à jour toutes les 10 secondes.

---

## TABLE DES MATIÈRES DÉTAILLÉE

1. **Page de Garde & Mentions Officielles**
2. **Résumé & Abstract**
3. **Table des Matières**
4. **Déclaration d'Utilisation de l'Intelligence Artificielle**
5. **Introduction Générale**
   - 5.1 Contexte du transport interurbain au Cameroun
   - 5.2 Problématique de la régulation et de la dispersion géographique
   - 5.3 Objectifs du sujet académique P04
6. **Analyse des Besoins et Spécifications Fonctionnelles**
   - 6.1 Profils utilisateurs (Administrateur, Chauffeur, Voyageur)
   - 6.2 Besoins fonctionnels majeurs (F1 à F5)
   - 6.3 Matrice des 8 requêtes métier fondamentales (Q1 à Q8)
7. **Justification du Choix des Technologies NoSQL**
   - 7.1 Pourquoi Apache Cassandra 5.0 ?
   - 7.2 Pourquoi Redis 7.4 ?
   - 7.3 Comparaison approfondie avec une solution purement relationnelle (PostgreSQL / MySQL)
8. **Modélisation NoSQL Orientée Requêtes (Query-Driven Modeling)**
   - 8.1 Principes fondamentaux du modèle NoSQL à larges colonnes
   - 8.2 Conception de la table `positions_par_car_jour` (Clé de partition composite & clustering)
   - 8.3 Schéma relationnel vs Schéma Cassandra dénormalisé
   - 8.4 Structures géospatiales sous Redis (`GEOADD`, `GEOPOS`, `GEOSEARCH`)
9. **Architecture Technique et Déploiement Distribué**
   - 9.1 Topologie du cluster Cassandra 3 nœuds (`NetworkTopologyStrategy`, $RF=3$)
   - 9.2 Architecture Docker Compose et isolation réseau
   - 9.3 Client PHP natif et protocole binaire CQL v4
10. **Implémentation du Système et Modules Clés**
    - 10.1 Module de géolocalisation smartphone et passerelle WebSocket/REST
    - 10.2 Simulateur autonome de 200 véhicules sur les axes camerounais
    - 10.3 Algorithme d'estimation de l'heure d'arrivée (ETA)
11. **Distribution, Tolérance aux Pannes et Cohérence**
    - 11.1 Analyse sous le prisme du Théorème CAP (Choix AP)
    - 11.2 Analyse sous le prisme du Théorème PACELC (PC/EC)
    - 11.3 Protocole Hinted Handoff et réparation par lecture
12. **Expérience Pratique de Panne et Mesures de Résilience**
    - 12.1 Protocole expérimental avec arrêt d'un nœud (`scripts/panne.sh`)
    - 12.2 Comparaison des niveaux de cohérence ONE, QUORUM et ALL
    - 12.3 Résultats expérimentaux et tableaux comparatifs
13. **Expérience de Concurrence et Réservation Atomique (LWT)**
    - 13.1 Démonstration de l'anomalie de double réservation naïve
    - 13.2 Résolution par transactions légères Cassandra (Paxos `IF NOT EXISTS`)
    - 13.3 Résultats des tests de charge concurrente (Gestion du code HTTP 409)
14. **Traitements Analytiques et Métriques Métier**
    - 14.1 Analyse 1 : Vitesse moyenne par tronçon
    - 14.2 Analyse 2 : Retard moyen par ligne et par jour
    - 14.3 Analyse 3 : Taux de remplissage des départs
    - 14.4 Analyse 4 : Taux de voyages terminés
15. **Benchmark et Indexation Avancée (SAI)**
    - 15.1 Protocole de test de charge (`scripts/bench.sh`)
    - 15.2 Analyse des requêtes avant indexation (`ALLOW FILTERING`)
    - 15.3 Analyse après application des index Storage Attached Indexing (SAI)
    - 15.4 Mesures de latence médiane, P95, P99 et tracing
16. **Génération Massive de 5 Millions de Positions GPS**
    - 16.1 Architecture du générateur (`data/generate.php`)
    - 16.2 Reproductibilité par graine fixe (Seed 42)
    - 16.3 Rapport d'exécution volumétrique
17. **Extension Facultative : Rétention TTL 30 Jours et Agrégats Horaires**
    - 17.1 Table `agregats_horaires_car`
    - 17.2 Politique d'expiration automatique des données brutes
18. **Guide de Déploiement et Reproductibilité en 5 Commandes**
19. **Limites Rencontrées, Perspectives et Conclusion Générale**
20. **Bibliographie (Normes APA)**

---

## 4. DÉCLARATION D'UTILISATION DE L'INTELLIGENCE ARTIFICIELLE

Oui, l'intelligence artificielle a été utilisée uniquement comme outil d'assistance pour le développement du frontend (structuration initiale HTML5/Bootstrap 5 et feuilles de style CSS3).

---

## EXTRAIT DES RÉSULTATS EXPÉRIMENTAUX RÉELS (01/12/2026)

### 1. Expérience de Panne (Cassandra 5.0, RF=3, 15 opérations/niveau) :
| Niveau de Cohérence | Nominal (3 Nœuds `UN`) | Dégradé (2 Nœuds `UN`, `cassandra-3` arrêté) | Statut & Interprétation |
|---|---|---|---|
| **ONE** | 12,564 ms (15/15 OK) | 4,411 ms (15/15 OK) | Succès (1 réplique disponible sur 2 vivantes) |
| **QUORUM** | 24,259 ms (15/15 OK) | 9,981 ms (15/15 OK) | Succès ($\lfloor 3/2 \rfloor + 1 = 2$ répliques disponibles) |
| **ALL** | 14,122 ms (15/15 OK) | **0/15 — ÉCHEC (`0x1000 UnavailableException`)** | Conforme : 3 répliques exigées, seules 2 présentes ; reprise validée par Hinted Handoff (31 lignes visibles) |

### 2. Benchmark Indexation SAI (Storage Attached Indexing, 500 lignes, 200 itérations) :
| Requête Testée | Sans Index (`ALLOW FILTERING`) | Avec Index SAI | Coût Écriture / Trace |
|---|---|---|---|
| R1 : Recherche par marque (`Toyota`, 100/500) | 30,076 ms (P95: 67,74 ms) | 49,593 ms (P95: 113,004 ms) | +2,3 % en écriture ; rejet `0x2200` prouvé sans `ALLOW FILTERING` |
| R2 : Recherche par destination (`Garoua`, 71/500) | 20,067 ms (P95: 43,384 ms) | 41,969 ms (P95: 82,072 ms) | Lecture distribuée 2 phases SAI documentée (faible sélectivité en Memtable) |

> *Le rapport complet mis en page (23 pages avec graphiques et schémas) se trouve dans [`rapport.pdf`](rapport.pdf) et sa source HTML modifiable dans [`rapport_source.html`](rapport_source.html).*
