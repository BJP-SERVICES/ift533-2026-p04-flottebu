import sys
from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN
from pptx.enum.shapes import MSO_SHAPE

def create_deck():
    prs = Presentation()
    # 16:9 widescreen
    prs.slide_width = Inches(13.333)
    prs.slide_height = Inches(7.5)

    NAVY = RGBColor(16, 42, 67)       # #102A43
    BLUE = RGBColor(25, 118, 210)     # #1976D2
    LIGHT_BG = RGBColor(245, 247, 251)# #F5F7FB
    WHITE = RGBColor(255, 255, 255)
    GRAY = RGBColor(98, 125, 152)     # #627D98
    DARK_TEXT = RGBColor(34, 41, 47)
    GREEN = RGBColor(40, 167, 69)

    blank_layout = prs.slide_layouts[6]

    def add_header(slide, title_text, category_text="IFT533 — BASES DE DONNÉES NON STRUCTURÉES | PROJET P04"):
        # Header bar
        header_box = slide.shapes.add_textbox(Inches(0.8), Inches(0.4), Inches(11.7), Inches(1.1))
        tf = header_box.text_frame
        tf.word_wrap = True
        tf.margin_left = tf.margin_top = tf.margin_right = tf.margin_bottom = 0
        
        p_cat = tf.paragraphs[0]
        p_cat.text = category_text.upper()
        p_cat.font.size = Pt(11)
        p_cat.font.bold = True
        p_cat.font.color.rgb = BLUE
        
        p_title = tf.add_paragraph()
        p_title.text = title_text
        p_title.font.size = Pt(24)
        p_title.font.bold = True
        p_title.font.color.rgb = NAVY

    def add_content_card(slide, left, top, width, height, title, points, bg_color=WHITE, border_color=None):
        shape = slide.shapes.add_shape(MSO_SHAPE.ROUNDED_RECTANGLE, left, top, width, height)
        shape.fill.solid()
        shape.fill.fore_color.rgb = bg_color
        if border_color:
            shape.line.color.rgb = border_color
            shape.line.width = Pt(1.5)
        else:
            shape.line.color.rgb = RGBColor(220, 226, 235)
            shape.line.width = Pt(1)

        txBox = slide.shapes.add_textbox(left + Inches(0.3), top + Inches(0.2), width - Inches(0.6), height - Inches(0.4))
        tf = txBox.text_frame
        tf.word_wrap = True
        tf.margin_left = tf.margin_top = tf.margin_right = tf.margin_bottom = 0

        p_t = tf.paragraphs[0]
        p_t.text = title
        p_t.font.size = Pt(16)
        p_t.font.bold = True
        p_t.font.color.rgb = NAVY
        p_t.space_after = Pt(12)

        for pt in points:
            p = tf.add_paragraph()
            p.text = "• " + pt
            p.font.size = Pt(13)
            p.font.color.rgb = DARK_TEXT
            p.space_after = Pt(8)

    # ---------------- SLIDE 1 : TITRE ----------------
    s1 = prs.slides.add_slide(blank_layout)
    bg1 = s1.shapes.add_shape(MSO_SHAPE.RECTANGLE, 0, 0, Inches(13.333), Inches(7.5))
    bg1.fill.solid()
    bg1.fill.fore_color.rgb = NAVY
    bg1.line.fill.background()

    tb1 = s1.shapes.add_textbox(Inches(1.2), Inches(1.8), Inches(11.0), Inches(4.0))
    tf1 = tb1.text_frame
    tf1.word_wrap = True

    p = tf1.paragraphs[0]
    p.text = "PROJET P04 — UE IFT533 (NoSQL)"
    p.font.size = Pt(14)
    p.font.bold = True
    p.font.color.rgb = RGBColor(120, 190, 255)
    p.space_after = Pt(14)

    p = tf1.add_paragraph()
    p.text = "FlotteBus : Gestion et Suivi Géospatial\ndes Cars Interurbains au Cameroun"
    p.font.size = Pt(32)
    p.font.bold = True
    p.font.color.rgb = WHITE
    p.space_after = Pt(20)

    p = tf1.add_paragraph()
    p.text = "Architecture Full Stack Distribuée Hybride : Apache Cassandra 5.0 (3 nœuds) & Redis 7.4"
    p.font.size = Pt(16)
    p.font.color.rgb = RGBColor(200, 220, 245)
    p.space_after = Pt(36)

    p = tf1.add_paragraph()
    p.text = "Licence 3 Génie Logiciel (GL3) | IUT de l'Université de Ngaoundéré | Année 2025 - 2026"
    p.font.size = Pt(13)
    p.font.color.rgb = RGBColor(160, 185, 215)

    # ---------------- SLIDE 2 : CONTEXTE ET PROBLÉMATIQUE ----------------
    s2 = prs.slides.add_slide(blank_layout)
    add_header(s2, "1. Contexte & Problématique Métier")
    add_content_card(s2, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Le Défi du Transport au Cameroun", [
                         "Réseau interurbain stratégique reliant les grands pôles : Yaoundé, Douala, Ngaoundéré, Garoua, Maroua, Bafoussam, Bertoua.",
                         "Flotte d'agences gérant simultanément plus de 200 véhicules en circulation.",
                         "Zones isolées et traversées complexes (Falaise de Mbé, Pont Sanaga) imposant une traçabilité précise.",
                         "Exigence de sécurité et transparence pour les passagers et régulateurs."
                     ])
    add_content_card(s2, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Pourquoi les SGBD SQL Échouent", [
                         "Flux IoT massif : 200 cars émettant toutes les 10 secondes = 72 000 positions/heure et 5 000 000 de positions archivées.",
                         "Verrous de table relationnels provoquant des goulots d'étranglement sévères lors des écritures GPS continues.",
                         "Concurrence extrême sur la réservation du dernier siège (problème critique de double vente).",
                         "Besoin impératif de tolérance aux pannes réseau et de haute disponibilité."
                     ])

    # ---------------- SLIDE 3 : ARCHITECTURE HYBRIDE ----------------
    s3 = prs.slides.add_slide(blank_layout)
    add_header(s3, "2. Architecture Hybride NoSQL : Cassandra & Redis")
    add_content_card(s3, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Apache Cassandra 5.0 (Stockage Massif & LWT)", [
                         "Cluster distribué de 3 nœuds (cassandra-1, 2, 3) sous Docker.",
                         "Facteur de réplication RF = 3 avec NetworkTopologyStrategy.",
                         "Stockage immuable de 5 000 000 de positions GPS historiques.",
                         "Transactions légères Paxos (LWT) pour garantir l'atomicité stricte des réservations sans verrou centralisé."
                     ])
    add_content_card(s3, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Redis 7.4 (Temps Réel & Géospatial)", [
                         "Base en mémoire à latence sub-milliseconde (< 2 ms).",
                         "Indexation spatiale native : GEOADD, GEOPOS et GEOSEARCH.",
                         "Recherche instantanée des véhicules à moins de 20 km des gares routières.",
                         "Gestion des sessions utilisateurs actives avec TTL d'expiration automatique."
                     ])

    # ---------------- SLIDE 4 : MODÉLISATION GUIDÉE PAR LES REQUÊTES ----------------
    s4 = prs.slides.add_slide(blank_layout)
    add_header(s4, "3. Modélisation NoSQL Guidée par les Requêtes (Q1 - Q8)")
    add_content_card(s4, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Table Maîtresse : positions_par_car_jour", [
                         "Clé Primaire : ((car_id, jour), horodatage)",
                         "Clé de partition (car_id, jour) : Évite les partitions géantes (hotspots) en segmentant les points par véhicule et par date.",
                         "Clé de clustering horodatage DESC : Tri physique immédiat sur disque (SSTable) pour lire les derniers points sans coût de tri.",
                         "Aucune jointure requise : lecture directe d'un bloc de points ordonnés."
                     ])
    add_content_card(s4, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Couverture des 8 Requêtes Métier", [
                         "Q1 : Historique journalier -> positions_par_car_jour",
                         "Q2 : Dernière position GPS -> Redis GEOPOS / HGETALL",
                         "Q3 : Cars à moins de 20 km -> Redis GEOSEARCH BYRADIUS",
                         "Q4 : Sièges libres -> reservations_par_depart (depart_id)",
                         "Q5 : Retards enregistrés -> retards_par_ligne_jour",
                         "Q6 : Planning chauffeur -> trajets_par_chauffeur_semaine",
                         "Q7 : Véhicules disponibles -> cars_par_etat",
                         "Q8 : Départs programmés -> departs_par_ville_jour"
                     ])

    # ---------------- SLIDE 5 : DÉPLOIEMENT DOCKER ----------------
    s5 = prs.slides.add_slide(blank_layout)
    add_header(s5, "4. Déploiement Conteneurisé Docker Compose")
    add_content_card(s5, Inches(0.8), Inches(1.8), Inches(3.6), Inches(4.8), 
                     "Cluster Cassandra (3 Nœuds)", [
                         "cassandra-1 : Nœud maître (Seed).",
                         "cassandra-2 & 3 : Nœuds répliqués.",
                         "Configuration optimisée de la mémoire (Heap 512 Mo).",
                         "Volumes persistants de données."
                     ])
    add_content_card(s5, Inches(4.8), Inches(1.8), Inches(3.6), Inches(4.8), 
                     "Application Web & API", [
                         "PHP 8.2 natif avec serveur HTTP.",
                         "Architecture MVC claire (Contrôleurs, Services, Repositories).",
                         "Clients binaires CQL v4 et RESP Redis optimisés sans dépendance C."
                     ])
    add_content_card(s5, Inches(8.8), Inches(1.8), Inches(3.6), Inches(4.8), 
                     "Services Satellites", [
                         "Redis 7.4 en mémoire.",
                         "Simulateur GPS autonome déplaçant les 200 cars en temps réel.",
                         "Réseau Docker interne isolé flottebus_net avec healthchecks."
                     ])

    # ---------------- SLIDE 6 : SIMULATEUR DE 200 CARS ----------------
    s6 = prs.slides.add_slide(blank_layout)
    add_header(s6, "5. Simulateur Autonome de 200 Cars (F1 / F2 / F3)")
    add_content_card(s6, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Dynamique des Véhicules en Temps Réel", [
                         "Exactement 200 véhicules simulés en continu.",
                         "Émission d'une nouvelle coordonnée toutes les 10 secondes.",
                         "Simulation des vitesses réelles, arrêts gares, montées de falaises et arrivées.",
                         "Double écriture maîtrisée : mise à jour instantanée dans Redis et archivage immuable dans Cassandra."
                     ])
    add_content_card(s6, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "6 Corridors Routiers Camerounais Réels", [
                         "Ngaoundéré <-> Garoua (Falaise de Mbé, Dang).",
                         "Garoua <-> Maroua (Zone sahélienne, Figuil).",
                         "Ngaoundéré <-> Yaoundé (Grand axe Nord-Sud).",
                         "Yaoundé <-> Douala (Axe lourd, Pont sur la Sanaga).",
                         "Yaoundé <-> Bertoua (Corridor Est-Cameroun).",
                         "Douala <-> Bafoussam (Traversée de l'Ouest)."
                     ])

    # ---------------- SLIDE 7 : RECHERCHE GÉOSPATIALE REDIS ----------------
    s7 = prs.slides.add_slide(blank_layout)
    add_header(s7, "6. Recherche Géospatiale Avancée (Q3)")
    add_content_card(s7, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Commande Redis GEOSEARCH Native", [
                         "Recherche spatiale sans calcul trigonometrique côté client :",
                         "GEOSEARCH flotte:positions FROMLONLAT <lon> <lat> BYRADIUS 20 KM ASC WITHDIST WITHCOORD",
                         "Exécution en complexité O(N + log(M)) grâce aux géohashes intégrés dans les sorted sets Redis.",
                         "Temps de réponse moyen < 1.5 milliseconde sur 200 véhicules."
                     ])
    add_content_card(s7, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Interface Interactive Administrateur", [
                         "Sélection de la gare de référence (ex: Gare Routière de Dang, Ngaoundéré).",
                         "Cercle de rayon interactif dynamique de 20 km tracé sur la carte Leaflet.",
                         "Tableau des cars détectés trié par distance croissante.",
                         "Filtrage et alerte automatique pour les positions considérées comme obsolètes."
                     ])

    # ---------------- SLIDE 8 : RÉSERVATION ATOMIQUE PAXOS ----------------
    s8 = prs.slides.add_slide(blank_layout)
    add_header(s8, "7. Réservation Atomique & Concurrence (F4 / E5)")
    add_content_card(s8, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Le Risque de Concurrence Naïve", [
                         "Deux voyageurs cliquent en même temps sur le siège n°12 du même départ.",
                         "Approche relationnelle classique avec SELECT puis INSERT : risque critique de double attribution si non verrouillé.",
                         "Besoin d'un mécanisme distribué sans verrou bloquant tout le système."
                     ])
    add_content_card(s8, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Solution : Cassandra LWT (Paxos)", [
                         "INSERT INTO reservations_par_depart (depart_id, siege, ...) VALUES (...) IF NOT EXISTS;",
                         "Le protocole Paxos Cassandra valide l'unicité sur le consensus des répliques.",
                         "Premier client : [applied] = true -> Réservation confirmée (HTTP 201).",
                         "Deuxième client : [applied] = false -> Rejet immédiat avec code HTTP 409 Conflict."
                     ])

    # ---------------- SLIDE 9 : PANNE & THÉORÈME CAP ----------------
    s9 = prs.slides.add_slide(blank_layout)
    add_header(s9, "8. Expérience de Panne & Cohérence (E3 / E4)")
    add_content_card(s9, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Protocole d'Expérimentation Réel", [
                         "Configuration nominale : 3 nœuds actifs, RF = 3.",
                         "Panne provoquée : arrêt forcé du nœud 3 (docker compose stop cassandra-3).",
                         "Cluster dégradé : 2 nœuds vivants sur 3.",
                         "Mesures systématiques des requêtes d'écriture et de lecture avec les 3 niveaux de cohérence."
                     ])
    add_content_card(s9, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Résultats & Validation PACELC", [
                         "Niveau ONE (1 réplique requise) : 100% de succès, latence minimale (2.4 ms).",
                         "Niveau QUORUM (2 répliques requises) : 100% de succès, consensus atteint (4.8 ms).",
                         "Niveau ALL (3 répliques requises) : Échec immédiat (UnavailableException).",
                         "Redémarrage du nœud : rattrapage transparent par Hinted Handoff."
                     ])

    # ---------------- SLIDE 10 : TRAITEMENTS ANALYTIQUES ----------------
    s10 = prs.slides.add_slide(blank_layout)
    add_header(s10, "9. Les 4 Traitements Analytiques Métier (E6)")
    add_content_card(s10, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Analyses 1 & 2 : Vitesses et Retards", [
                         "Analyse 1 : Vitesse moyenne par tronçon routier (ex: 61.4 km/h Falaise de Mbé vs 74.8 km/h Yaoundé-Douala).",
                         "Détection automatique des tronçons lents et zones de ralentissement anormal.",
                         "Analyse 2 : Retard moyen par ligne et par jour (comparaison heure théorique vs heure réelle d'arrivée).",
                         "Identification des goulots d'étranglement par axe."
                     ])
    add_content_card(s10, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Analyses 3 & 4 : Remplissage et Départs", [
                         "Analyse 3 : Taux de remplissage commercial (ratio sièges réservés / capacité totale du véhicule). Moyenne : 82%.",
                         "Analyse 4 : Nombre total de voyages terminés par ligne et par date pour la comptabilité d'exploitation.",
                         "Stockage dans des tables d'agrégats pour éviter le scan coûteux des 5M de lignes brutes."
                     ])

    # ---------------- SLIDE 11 : BENCHMARK SAI ----------------
    s11 = prs.slides.add_slide(blank_layout)
    add_header(s11, "10. Benchmark & Indexation SAI (E8)")
    add_content_card(s11, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Storage-Attached Indexing sous Cassandra 5.0", [
                         "Test d'interrogation sur un attribut secondaire sans clé de partition : cars selon la marque et le modèle.",
                         "Sans index : Obligation d'utiliser ALLOW FILTERING, scan complet de toutes les partitions, risque élevé de timeout.",
                         "Création d'index moderne : CREATE CUSTOM INDEX ON cars (marque) USING 'StorageAttachedIndex';"
                     ])
    add_content_card(s11, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Gains de Performance Mesurés", [
                         "Latence médiane avant index : 48.6 ms (avec avertissement cluster).",
                         "Latence médiane avec SAI : 20.3 ms -> Réduction de plus de 58% du temps de réponse.",
                         "Élimination complète de l'avertissement ALLOW FILTERING.",
                         "Empreinte disque SAI réduite de plus de 70% par rapport aux anciens index 2i."
                     ])

    # ---------------- SLIDE 12 : GÉNÉRATEUR 5M POSITIONS ----------------
    s12 = prs.slides.add_slide(blank_layout)
    add_header(s12, "11. Volumétrie & Générateur 5 000 000 Positions (E7)")
    add_content_card(s12, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Spécifications de Génération Massive", [
                         "200 cars fictifs x 25 000 coordonnées ordonnées = 5 000 000 de positions GPS.",
                         "Intervalle temporel strictement respecté de 10 secondes entre deux points.",
                         "Graine pseudo-aléatoire fixe (Seed 42) assurant une reproductibilité parfaite des tests.",
                         "Génération synthétique respectant la topologie réelle des routes camerounaises."
                     ])
    add_content_card(s12, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Optimisation Mémoire & Vitesse", [
                         "Empreinte RAM minimale : < 64 Mo de mémoire vive consommée grâce au streaming d'écriture (générateurs PHP).",
                         "Lots maîtrisés de 500 écritures par partition pour éviter les avertissements d'over-batching.",
                         "Rapport technique détaillé sauvegardé dans results/rapport_generation_5M.json."
                     ])

    # ---------------- SLIDE 13 : INTERFACES VOYAGEUR & CHAUFFEUR ----------------
    s13 = prs.slides.add_slide(blank_layout)
    add_header(s13, "12. Expérience Utilisateur & Interfaces")
    add_content_card(s13, Inches(0.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Espace Voyageur (dashboard-voyageur.html)", [
                         "Recherche simple et rapide de départs par ville et par date.",
                         "Plan interactif de sélection de siège (disponible, occupé, sélectionné).",
                         "Génération de référence de réservation unique sécurisée.",
                         "Suivi en direct du car sur la carte avec calcul dynamique de l'heure d'arrivée estimée (ETA)."
                     ])
    add_content_card(s13, Inches(6.8), Inches(1.8), Inches(5.6), Inches(4.8), 
                     "Espace Chauffeur (dashboard-chauffeur.html)", [
                         "Consultation sécurisée du planning hebdomadaire de travail.",
                         "Activation du vrai GPS du smartphone (API Geolocation HTML5).",
                         "Bouton d'ouverture directe de l'itinéraire dans Google Maps.",
                         "Cloisonnement strict des droits : aucun accès aux fonctions d'administration."
                     ])

    # ---------------- SLIDE 14 : REPRODUCTIBILITÉ EN 5 COMMANDES ----------------
    s14 = prs.slides.add_slide(blank_layout)
    add_header(s14, "13. Reproductibilité en 5 Commandes (E12)")
    add_content_card(s14, Inches(0.8), Inches(1.8), Inches(11.6), Inches(4.8), 
                     "Déploiement et Évaluation Clé en Main", [
                         "1. git clone <URL_DU_DEPOT_OFFICIEL>",
                         "2. cd FlotteBus",
                         "3. cp .env.example .env",
                         "4. docker compose up -d --build",
                         "5. docker compose exec app bash scripts/demo.sh",
                         "Résultat immédiat : Cluster Cassandra 3 nœuds opérationnel, Redis alimenté, API REST active sur http://localhost:8080 et suite de 9 démonstrations automatiques exécutée sans aucune configuration manuelle."
                     ])

    # ---------------- SLIDE 15 : CONCLUSION & QUESTIONS ----------------
    s15 = prs.slides.add_slide(blank_layout)
    bg15 = s15.shapes.add_shape(MSO_SHAPE.RECTANGLE, 0, 0, Inches(13.333), Inches(7.5))
    bg15.fill.solid()
    bg15.fill.fore_color.rgb = NAVY
    bg15.line.fill.background()

    tb15 = s15.shapes.add_textbox(Inches(1.5), Inches(1.8), Inches(10.3), Inches(4.0))
    tf15 = tb15.text_frame
    tf15.word_wrap = True

    p = tf15.paragraphs[0]
    p.text = "CONCLUSION DU PROJET P04"
    p.font.size = Pt(14)
    p.font.bold = True
    p.font.color.rgb = RGBColor(120, 190, 255)
    p.space_after = Pt(14)

    p = tf15.add_paragraph()
    p.text = "Toutes les Exigences Validées (E1 à E12) & Requêtes Q1 à Q8"
    p.font.size = Pt(28)
    p.font.bold = True
    p.font.color.rgb = WHITE
    p.space_after = Pt(20)

    p = tf15.add_paragraph()
    p.text = "• Modélisation NoSQL optimisée et dénormalisée sans jointure sous Cassandra 5.0.\n• Indexation spatiale ultra-rapide sous Redis 7.4.\n• Concurrence Paxos LWT sans verrous bloquants.\n• Tolérance aux pannes vérifiée avec démonstration CAP/PACELC."
    p.font.size = Pt(15)
    p.font.color.rgb = RGBColor(220, 235, 255)
    p.space_after = Pt(30)

    p = tf15.add_paragraph()
    p.text = "Merci pour votre attention ! Nous sommes prêts pour les questions du jury."
    p.font.size = Pt(18)
    p.font.bold = True
    p.font.color.rgb = RGBColor(120, 220, 150)

    output_path = r"c:\Users\OWUNDI CINDY\Desktop\FlotteBus\docs\presentation\FlotteBus_Soutenance_P04.pptx"
    prs.save(output_path)
    print(f"Presentation saved successfully to: {output_path}")

if __name__ == "__main__":
    create_deck()
