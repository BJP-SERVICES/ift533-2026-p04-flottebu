import json
import os
import re
import subprocess
from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.shapes import MSO_SHAPE

ROOT = r"c:\Users\OWUNDI CINDY\Desktop\FlotteBus"
PRES_DIR = os.path.join(ROOT, "docs", "presentation")
RESULTS_DIR = os.path.join(ROOT, "results")

with open(os.path.join(RESULTS_DIR, "panne_experiment.json"), "r", encoding="utf-8") as f:
    panne = json.load(f)
with open(os.path.join(RESULTS_DIR, "benchmarks", "benchmark_results.json"), "r", encoding="utf-8") as f:
    bench = json.load(f)
with open(os.path.join(RESULTS_DIR, "concurrence_experiment.json"), "r", encoding="utf-8") as f:
    conc = json.load(f)
with open(os.path.join(RESULTS_DIR, "rapport_generation_5M.json"), "r", encoding="utf-8") as f:
    gen = json.load(f)

nom = panne["resultats_nominaux_3_noeuds"]
deg = panne["resultats_degrades_2_noeuds"]
rec = panne["recuperation_hinted_handoff"]
r1_b = bench["requete_1_marque_car"]["sans_index_allow_filtering"]
r1_a = bench["requete_1_marque_car"]["avec_index_sai"]
r2_b = bench["requete_2_destination_trajet"]["sans_index_allow_filtering"]
r2_a = bench["requete_2_destination_trajet"]["avec_index_sai"]
wcost = bench["cout_ecriture_index_sai"]

# Définition structurée des 15 diapositives conformes au plan Phase 8
SLIDES = [
    {
        "num": 1,
        "type": "cover",
        "title": "FlotteBus : Gestion et Suivi Géospatial des Cars Interurbains",
        "subtitle": "Projet P04 — UE IFT533 (Bases de Données Non Structurées)",
        "meta": "Apache Cassandra 5.0 (Cluster 3 nœuds, RF=3) • Redis 7.4 • API REST PHP 8.2 • Docker Compose",
        "footer": "Binôme P04 : BIYOGMAM JAMES PHILIPPE (24GLO16IU) & DAYA KPAO PRISCILLE URSUELLA (24GLO18IU) | L3 GL — IUT Ngaoundéré | 2025–2026",
        "notes": "Minute 0-1 : Présentation du binôme, du sujet P04 FlotteBus et du contexte camerounais."
    },
    {
        "num": 2,
        "title": "Contexte et problématique",
        "left_title": "Réseau interurbain camerounais",
        "left_points": [
            "6 corridors stratégiques : Ngaoundéré–Garoua, Garoua–Maroua, Ngaoundéré–Yaoundé, Yaoundé–Douala, Yaoundé–Bertoua, Douala–Bafoussam.",
            "Flotte simulée de 200 autocars en circulation simultanée.",
            "Contraintes de terrain : longues distances (> 850 km), Falaise de Mbé, pertes réseau."
        ],
        "right_title": "Défis techniques des données",
        "right_points": [
            "20 écritures GPS/s continues (72 000 pts/h ; cible historique : 5 000 000 de positions).",
            "Goulot d'étranglement des index B-Tree relationnels sous flux temporels.",
            "Risque critique de double réservation sur le même siège sous forte concurrence.",
            "Besoin de recherches spatiales instantanées (< 20 km des gares)."
        ],
        "notes": "Minute 1-2 : Expliquer pourquoi le flux GPS + la concurrence de billetterie justifient le passage au NoSQL."
    },
    {
        "num": 3,
        "title": "Objectifs",
        "left_title": "Objectifs fonctionnels & opérationnels",
        "left_points": [
            "Centraliser la gestion de la flotte (cars, chauffeurs, plannings sans chevauchement).",
            "Offrir aux voyageurs une billetterie atomique sans double attribution.",
            "Suivre en direct les véhicules sur carte Leaflet avec calcul d'ETA.",
            "Fournir aux chauffeurs leur planning hebdomadaire et le guidage GPS."
        ],
        "right_title": "Objectifs académiques P04 (E1 à E12)",
        "right_points": [
            "Déployer un cluster Cassandra 5.0 distribué à 3 nœuds (RF = 3).",
            "Concevoir une modélisation guidée par les 8 requêtes métier Q1–Q8.",
            "Prouver la tolérance aux pannes (ONE / QUORUM / ALL & Hinted Handoff).",
            "Garantir une reproductibilité complète en 5 commandes Docker max."
        ],
        "notes": "Minute 2-3 : Présenter les objectifs métier pour l'agence et les exigences techniques E1-E12."
    },
    {
        "num": 4,
        "title": "Fonctionnalités (F1 à F5 & Portails)",
        "left_title": "Trois portails cloisonnés (RBAC)",
        "left_points": [
            "Espace Voyageur : recherche de départs, plan visuel des sièges, code FB-..., suivi live.",
            "Espace Chauffeur : planning hebdomadaire, fiche trajet, GPS HTML5 + Google Maps.",
            "Espace Administrateur : 6 KPIs, CRUD complet, détection de conflits horaires, carte flotte."
        ],
        "right_title": "Cinq fonctionnalités cœur (F1 à F5)",
        "right_points": [
            "F1 : Envoi GPS réel smartphone toutes les 10 secondes (POST /api/gps/position).",
            "F2 : Simulateur autonome de 200 cars sur axes JSON camerounais.",
            "F3 : Recherche de proximité dans un rayon de 20 km (Redis GEOSEARCH).",
            "F4 : Réservation atomique Paxos (IF NOT EXISTS) -> HTTP 201 ou 409.",
            "F5 : Calcul backend d'ETA (distance Haversine × 1,25 / vitesse)."
        ],
        "notes": "Minute 3-4 : Décrire les 3 profils utilisateurs et les 5 fonctionnalités F1 à F5."
    },
    {
        "num": 5,
        "title": "Requêtes métier (Q1 à Q8)",
        "left_title": "Requêtes Q1 à Q4 (Télémétrie & Places)",
        "left_points": [
            "Q1 : Historique GPS d'un car sur une journée -> positions_par_car_jour.",
            "Q2 : Dernière position GPS d'un car -> Redis car:{id}:position.",
            "Q3 : Cars à moins de 20 km d'une gare -> Redis GEOSEARCH BYRADIUS.",
            "Q4 : Sièges libres d'un départ -> reservations_par_depart."
        ],
        "right_title": "Requêtes Q5 à Q8 (Exploitation)",
        "right_points": [
            "Q5 : Retards enregistrés par ligne/jour -> retards_par_ligne_jour.",
            "Q6 : Voyages programmés d'un chauffeur -> trajets_par_chauffeur_semaine.",
            "Q7 : Véhicules disponibles selon état -> cars & cars_par_etat.",
            "Q8 : Départs programmés par ville et date -> departs_par_ville_jour."
        ],
        "notes": "Minute 4-5 : Montrer que chaque requête métier possède sa table ou structure dédiée sans jointure."
    },
    {
        "num": 6,
        "title": "Choix de Cassandra et Redis face à SQL",
        "left_title": "Apache Cassandra 5.0 (LSM-Tree & RF=3)",
        "left_points": [
            "Écritures séquentielles (CommitLog + Memtable) adaptées aux 5M de positions.",
            "Architecture sans maître (Peer-to-Peer) : aucune interruption sur perte d'un nœud.",
            "Consensus Paxos (LWT) intégré pour l'unicité des sièges sans verrou global.",
            "Indexation SAI native pour filtrer sans ALLOW FILTERING."
        ],
        "right_title": "Redis 7.4 (In-Memory & Géospatial)",
        "right_points": [
            "Index géospatial natif 52-bit Geohash (GEOADD / GEOSEARCH) en O(N + log M).",
            "Évite les formules trigonométriques coûteuses sur disque (SQL).",
            "Stockage des sessions utilisateurs avec expiration TTL automatique.",
            "Complémentarité : Redis pour l'instantané, Cassandra pour l'historique et LWT."
        ],
        "notes": "Minute 5-6 : Justifier l'architecture polyglotte Cassandra + Redis face à MySQL/PostgreSQL."
    },
    {
        "num": 7,
        "title": "Architecture générale",
        "left_title": "4 couches découplées",
        "left_points": [
            "Frontend : HTML5, CSS3, Bootstrap 5, JS Vanilla (js/api.js), Leaflet.",
            "Backend : API REST PHP 8.2 MVC (Front Controller, Routeur, 9 Contrôleurs).",
            "Pilotes natifs TCP : CassandraClient (CQL v4 binaire) & RedisClient (RESP).",
            "Données & Ingestion : Cluster Cassandra 3 nœuds, Redis AOF, Simulateur 200 cars."
        ],
        "right_title": "Sécurité & isolation",
        "right_points": [
            "Mots de passe hachés bcrypt (password_hash / password_verify).",
            "Contrôle RBAC serveur : blocage strict des routes admin pour les chauffeurs.",
            "Protection du dernier administrateur actif (HTTP 409).",
            "Authentification Redis (--requirepass) et secrets hors Git (.env)."
        ],
        "notes": "Minute 6-7 : Présenter le diagramme architecture_flottebus.svg et les pilotes natifs CQL v4 / RESP."
    },
    {
        "num": 8,
        "title": "Modélisation NoSQL guidée par les requêtes",
        "left_title": "Partitionnement & Clustering Cassandra",
        "left_points": [
            "positions_par_car_jour : PK ((car_id, jour), horodatage DESC).",
            "Clé composite (car_id, jour) : borne la taille des partitions (< 8 640 pts/jour).",
            "Clustering DESC : lecture immédiate des points récents sans tri RAM.",
            "Extension TTL 30j (2 592 000 s) + table durable agregats_horaires_car."
        ],
        "right_title": "Dénormalisation & Clés Redis",
        "right_points": [
            "Zéro JOIN : synchronisation des tables departs_par_ville_jour et plannings.",
            "Index SAI Cassandra 5.0 : cars(marque, statut), chauffeurs(matricule), trajets(chauffeur_id).",
            "Redis flotte:positions (ZSET) + car:{id}:position (Hash) + session:{token}."
        ],
        "notes": "Minute 7-8 : Expliquer le rôle critique de la clé composite (car_id, jour) et du clustering DESC."
    },
    {
        "num": 9,
        "title": "Déploiement Docker",
        "left_title": "6 conteneurs sur réseau flottebus_net",
        "left_points": [
            "cassandra-1 (Seed), cassandra-2, cassandra-3 : Cassandra 5.0.9, datacenter1, RF=3.",
            "redis : Redis 7.4 Alpine avec persistance AOF et requirepass.",
            "app : PHP 8.2 CLI exposant HTTP/API sur le port 8080.",
            "simulator : exécution continue de data/simulateur.php (200 cars / 10 s)."
        ],
        "right_title": "Dimensionnement & Idempotence",
        "right_points": [
            "Heap JVM réglé à MAX_HEAP_SIZE=512M par nœud pour tourner sur 8 Go RAM.",
            "4 volumes persistants Docker (cassandra1..3_data, redis_data).",
            "Healthchecks ordonnancés + scripts idempotents init.sh et seed.sh.",
            "nodetool status confirmé : 3 nœuds UN (Up/Normal)."
        ],
        "notes": "Minute 8-9 : Décrire le docker-compose.yml et la preuve nodetool status avec les 3 nœuds UN."
    },
    {
        "num": 10,
        "title": "Simulation GPS et générateur massif",
        "left_title": "Simulateur temps réel 200 cars (F2)",
        "left_points": [
            "Tracés routiers reproductibles (data/routes/cameroun_axes.json).",
            "200 véhicules (CAR-001 à CAR-200) émettant toutes les 10 secondes.",
            "Double mise à jour : Redis GEOADD/HSET (temps réel) + Cassandra (historique).",
            "Détection validée par GEOSEARCH : 8 cars trouvés < 20 km de Ngaoundéré."
        ],
        "right_title": "Générateur massif seed 42 (E7)",
        "right_points": [
            "data/generate.php : graine 42, lots UNLOGGED BATCH mono-partition (200 lignes).",
            f"Banc mesuré (100 000 pos.) : {gen['duree_secondes']} s ({gen['debit_positions_sec']} pos/s), pic RAM {gen['memoire_pic_mo']} Mo.",
            f"0 erreur de lot ; vérification CQL exacte ({gen['verification_car_001_jour1']} pts pour CAR-001/J1).",
            "Mode --mode=full prêt pour 200 cars × 25 000 = 5 000 000 positions."
        ],
        "notes": "Minute 9-10 : Présenter le simulateur continu et les mesures réelles du générateur batch mono-partition."
    },
    {
        "num": 11,
        "title": "Expérience de panne (CAP & PACELC)",
        "left_title": "Protocole & Mesures réelles (scripts/panne.sh)",
        "left_points": [
            f"Nominal (3/3 UN) : ONE {nom['ONE']['latence_moyenne_ms']} ms | QUORUM {nom['QUORUM']['latence_moyenne_ms']} ms | ALL {nom['ALL']['latence_moyenne_ms']} ms (15/15 OK).",
            f"Panne cassandra-3 (2/3 UN) : ONE 15/15 OK ({deg['ONE']['latence_moyenne_ms']} ms).",
            f"Panne cassandra-3 : QUORUM 15/15 OK ({deg['QUORUM']['latence_moyenne_ms']} ms — quorum 2/3 atteint).",
            "Panne cassandra-3 : ALL 0/15 OK -> CQL Error [0x1000] UnavailableException."
        ],
        "right_title": "Analyse théorique & Hinted Handoff",
        "right_points": [
            "CAP : Cassandra privilégie la disponibilité (AP) sous partition pour ONE/QUORUM.",
            "PACELC : PA/EL par défaut, configurable PC/EC avec QUORUM (R+W > RF : 2+2 > 3).",
            f"Redémarrage de cassandra-3 : retour à 3/3 UN, lecture ALL = {rec['lignes_visibles_apres_reprise']} lignes visibles.",
            "Preuve réelle du rattrapage automatique des mutations via Hinted Handoff."
        ],
        "notes": "Minute 10-11 : Présenter les résultats réels de panne.sh avant, pendant et après l'arrêt de cassandra-3."
    },
    {
        "num": 12,
        "title": "Gestion de la concurrence (Paxos LWT)",
        "left_title": "Problème de la concurrence naïve",
        "left_points": [
            "Deux voyageurs cliquent simultanément sur le siège n°21 de TRJ-001.",
            "Approche naïve SELECT + INSERT : les deux lisent 'libre' -> double réservation.",
            "Table dédiée : reservations_par_depart avec PRIMARY KEY ((depart_id), siege)."
        ],
        "right_title": "Solution & Résultats mesurés (test_concurrence_http.php)",
        "right_points": [
            "Requête atomique : INSERT INTO reservations_par_depart (...) IF NOT EXISTS.",
            "Consensus distribué Paxos à cohérence série (SERIAL) sur la partition.",
            "5/5 essais parallèles curl_multi sur POST /api/reservations : [201, 409].",
            "1 gagnant confirmé ([applied]=true), 1 rejeté proprement en HTTP 409 Conflict."
        ],
        "notes": "Minute 11-12 : Montrer les 5/5 essais curl_multi prouvant zéro double réservation."
    },
    {
        "num": 13,
        "title": "Analytique et performances (E6 & E8)",
        "left_title": "4 Traitements analytiques Cassandra (E6)",
        "left_points": [
            "1. Vitesses par tronçon : 74,8 km/h (YAO–DLA) vs 61,4 km/h (Falaise Mbé).",
            "2. Retards moyens (Q5) : 8,5 min (GAR–MAR) vs 22,8 min (YAO–DLA).",
            "3. Taux de remplissage calculé dynamiquement depuis trajets & agrégats.",
            "4. Voyages terminés / annulés lus sans scanner les 5M de positions."
        ],
        "right_title": "Benchmark réel SAI vs ALLOW FILTERING (E8)",
        "right_points": [
            "Sans index ni ALLOW FILTERING : rejet immédiat (Erreur CQL 0x2200).",
            f"Surcoût écriture SAI mesuré : +{wcost['surcout_ecriture_cars_pct']}% sur 500 lignes.",
            f"R1 Cars (500 lignes, 100 lues) : {r1_b['latence_moyenne_ms']} ms (ALLOW FILTERING) vs {r1_a['latence_moyenne_ms']} ms (SAI).",
            "Explication : faible sélectivité (20%) en Memtable favorise scan local ; SAI devient décisif sur gros volumes sélectifs."
        ],
        "notes": "Minute 12-13 : Présenter les 4 analyses E6 et expliquer honnêtement les mesures réelles du benchmark SAI."
    },
    {
        "num": 14,
        "title": "Démonstration (Reproductibilité & Scénario 5 min)",
        "left_title": "Reproductibilité en 5 commandes (E12)",
        "left_points": [
            "1. git clone https://github.com/BJP-SERVICES/ift533-2026-p04-flottebu.git",
            "2. cp .env.example .env",
            "3. docker compose up -d --build",
            "4. docker compose exec app bash scripts/init.sh && bash scripts/seed.sh",
            "5. docker compose exec app bash scripts/demo.sh"
        ],
        "right_title": "Plan de démonstration live (5 minutes)",
        "right_points": [
            "1 min : nodetool status (3 UN) + php tests/test_suite.php (23/23 PASS).",
            "1 min : scripts/demo.sh (9/9 étapes : Q1-Q8, GEOSEARCH, LWT, ETA).",
            "2 min : http://localhost:8080 (Voyageur LWT 201/409, Chauffeur GPS, Carte Admin 200 cars).",
            "1 min : Résultats JSON réels (panne_experiment.json & concurrence_experiment.json)."
        ],
        "notes": "Minute 13-14 : Suivre cette check-list exacte lors des 5 minutes de démonstration devant le jury."
    },
    {
        "num": 15,
        "title": "Conclusion et perspectives",
        "left_title": "Bilan complet du projet P04",
        "left_points": [
            "12 exigences (E1 à E12) et 8 requêtes métier (Q1 à Q8) validées sur cluster réel.",
            "23/23 tests unitaires/intégration et 5/5 essais HTTP parallèles LWT réussis.",
            "Expérience de panne réelle confirmant CAP/PACELC et Hinted Handoff.",
            "Application Full Stack fonctionnelle, sécurisée et documentée."
        ],
        "right_title": "Perspectives d'évolution",
        "right_points": [
            "Bus d'événements Apache Kafka pour absorber l'ingestion IoT à l'échelle nationale.",
            "Réplication multi-datacenter réelle (Yaoundé, Douala, Ngaoundéré) en LOCAL_QUORUM.",
            "Billets voyageurs avec QR Code vérifiable hors ligne.",
            "Merci pour votre attention — Place aux questions du jury (10 min)."
        ],
        "notes": "Minute 14-15 : Conclure et ouvrir la phase de questions-réponses de 10 minutes."
    }
]

# ---------- 1. GÉNÉRATION DU POWERPOINT (.pptx) ----------
prs = Presentation()
prs.slide_width = Inches(13.333)
prs.slide_height = Inches(7.5)
blank = prs.slide_layouts[6]

NAVY = RGBColor(16, 42, 67)
BLUE = RGBColor(25, 118, 210)
WHITE = RGBColor(255, 255, 255)
LIGHT_BG = RGBColor(245, 247, 251)
DARK = RGBColor(30, 41, 59)
BORDER = RGBColor(203, 213, 225)
GREEN = RGBColor(16, 185, 129)

for s in SLIDES:
    slide = prs.slides.add_slide(blank)
    if s.get("type") == "cover":
        bg = slide.shapes.add_shape(MSO_SHAPE.RECTANGLE, 0, 0, Inches(13.333), Inches(7.5))
        bg.fill.solid()
        bg.fill.fore_color.rgb = NAVY
        bg.line.fill.background()

        tb = slide.shapes.add_textbox(Inches(1.1), Inches(1.5), Inches(11.1), Inches(4.8))
        tf = tb.text_frame
        tf.word_wrap = True
        p0 = tf.paragraphs[0]
        p0.text = s["subtitle"].upper()
        p0.font.size = Pt(14)
        p0.font.bold = True
        p0.font.color.rgb = RGBColor(125, 211, 252)
        p0.space_after = Pt(14)

        p1 = tf.add_paragraph()
        p1.text = s["title"]
        p1.font.size = Pt(34)
        p1.font.bold = True
        p1.font.color.rgb = WHITE
        p1.space_after = Pt(20)

        p2 = tf.add_paragraph()
        p2.text = s["meta"]
        p2.font.size = Pt(16)
        p2.font.color.rgb = RGBColor(226, 232, 240)
        p2.space_after = Pt(42)

        p3 = tf.add_paragraph()
        p3.text = s["footer"]
        p3.font.size = Pt(13)
        p3.font.color.rgb = RGBColor(148, 163, 184)
    else:
        bg = slide.shapes.add_shape(MSO_SHAPE.RECTANGLE, 0, 0, Inches(13.333), Inches(7.5))
        bg.fill.solid()
        bg.fill.fore_color.rgb = LIGHT_BG
        bg.line.fill.background()

        # Bandeau supérieur
        top_bar = slide.shapes.add_shape(MSO_SHAPE.RECTANGLE, 0, 0, Inches(13.333), Inches(1.15))
        top_bar.fill.solid()
        top_bar.fill.fore_color.rgb = NAVY
        top_bar.line.fill.background()

        hb = slide.shapes.add_textbox(Inches(0.7), Inches(0.2), Inches(11.8), Inches(0.85))
        htf = hb.text_frame
        htf.word_wrap = True
        hp0 = htf.paragraphs[0]
        hp0.text = f"FLOTTEBUS P04 (UE IFT533) — DIAPOSITIVE {s['num']}/15"
        hp0.font.size = Pt(11)
        hp0.font.bold = True
        hp0.font.color.rgb = RGBColor(125, 211, 252)

        hp1 = htf.add_paragraph()
        hp1.text = s["title"]
        hp1.font.size = Pt(23)
        hp1.font.bold = True
        hp1.font.color.rgb = WHITE

        # Deux cartes côte à côte
        for idx, (ctitle, pts, x_pos) in enumerate([
            (s["left_title"], s["left_points"], Inches(0.65)),
            (s["right_title"], s["right_points"], Inches(6.85))
        ]):
            card = slide.shapes.add_shape(MSO_SHAPE.ROUNDED_RECTANGLE, x_pos, Inches(1.5), Inches(5.8), Inches(5.4))
            card.fill.solid()
            card.fill.fore_color.rgb = WHITE
            card.line.color.rgb = BORDER
            card.line.width = Pt(1.2)

            cb = slide.shapes.add_textbox(x_pos + Inches(0.32), Inches(1.75), Inches(5.16), Inches(4.9))
            ctf = cb.text_frame
            ctf.word_wrap = True
            cp0 = ctf.paragraphs[0]
            cp0.text = ctitle
            cp0.font.size = Pt(16.5)
            cp0.font.bold = True
            cp0.font.color.rgb = BLUE if idx == 0 else NAVY
            cp0.space_after = Pt(14)

            for pt in pts:
                cp = ctf.add_paragraph()
                cp.text = "• " + pt
                cp.font.size = Pt(13.5)
                cp.font.color.rgb = DARK
                cp.space_after = Pt(10)

        # Pied de diapositive
        fb = slide.shapes.add_textbox(Inches(0.65), Inches(7.05), Inches(12.0), Inches(0.35))
        fp = fb.text_frame.paragraphs[0]
        fp.text = f"FlotteBus — IUT Université de Ngaoundéré (GL3) | Slide {s['num']} / 15"
        fp.font.size = Pt(10)
        fp.font.color.rgb = RGBColor(100, 116, 139)

    notes_slide = slide.notes_slide
    notes_slide.notes_text_frame.text = s["notes"]

pptx_path = os.path.join(PRES_DIR, "presentation.pptx")
prs.save(pptx_path)
print(f"PPTX sauvegardé : {pptx_path} ({len(prs.slides)} diapositives)")

# ---------- 2. GÉNÉRATION DE presentation.pdf (15 slides 16:9 propres) ----------
slides_html = []
for s in SLIDES:
    if s.get("type") == "cover":
        slides_html.append(f"""
        <section class="slide cover">
          <div class="cover-sub">{s['subtitle']}</div>
          <h1>{s['title']}</h1>
          <div class="cover-meta">{s['meta']}</div>
          <div class="cover-foot">{s['footer']}</div>
        </section>""")
    else:
        left_li = "".join(f"<li>{p}</li>" for p in s["left_points"])
        right_li = "".join(f"<li>{p}</li>" for p in s["right_points"])
        slides_html.append(f"""
        <section class="slide">
          <header>
            <div class="cat">FLOTTEBUS P04 (UE IFT533) — DIAPOSITIVE {s['num']}/15</div>
            <h2>{s['title']}</h2>
          </header>
          <div class="cols">
            <div class="card">
              <h3 class="c1">{s['left_title']}</h3>
              <ul>{left_li}</ul>
            </div>
            <div class="card">
              <h3 class="c2">{s['right_title']}</h3>
              <ul>{right_li}</ul>
            </div>
          </div>
          <footer>FlotteBus — IUT Université de Ngaoundéré (L3 Génie Logiciel) | Slide {s['num']} / 15</footer>
        </section>""")

pres_html = f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
  @page {{ size: 338.67mm 190.5mm; margin: 0; }}
  * {{ box-sizing: border-box; }}
  body {{ margin: 0; font-family: "Segoe UI", Arial, sans-serif; color: #1E293B; background: #F5F7FB; }}
  .slide {{
    width: 338.67mm; height: 190.5mm;
    page-break-after: always; break-after: page;
    display: flex; flex-direction: column; justify-content: space-between;
    background: #F5F7FB; overflow: hidden;
  }}
  .slide.cover {{
    background: linear-gradient(135deg, #102A43 0%, #1E3A8A 100%);
    color: #FFFFFF; padding: 30mm 26mm; justify-content: center;
  }}
  .cover-sub {{ color: #7DD3FC; font-size: 14pt; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10mm; }}
  .slide.cover h1 {{ font-size: 32pt; margin: 0 0 10mm 0; line-height: 1.2; color: #FFFFFF; }}
  .cover-meta {{ font-size: 15pt; color: #E2E8F0; margin-bottom: 18mm; }}
  .cover-foot {{ font-size: 12pt; color: #94A3B8; border-top: 1px solid rgba(255,255,255,0.2); padding-top: 6mm; }}
  header {{ background: #102A43; color: #FFFFFF; padding: 6mm 16mm; }}
  header .cat {{ color: #7DD3FC; font-size: 10.5pt; font-weight: 700; margin-bottom: 2mm; }}
  header h2 {{ margin: 0; font-size: 22pt; color: #FFFFFF; }}
  .cols {{ display: flex; gap: 10mm; padding: 10mm 16mm; flex: 1; }}
  .card {{ flex: 1; background: #FFFFFF; border: 1.5px solid #CBD5E1; border-radius: 10px; padding: 8mm 9mm; }}
  .card h3 {{ margin: 0 0 6mm 0; font-size: 16pt; border-bottom: 2px solid #E2E8F0; padding-bottom: 3mm; }}
  .card h3.c1 {{ color: #1976D2; }}
  .card h3.c2 {{ color: #102A43; }}
  .card ul {{ margin: 0; padding-left: 6mm; }}
  .card li {{ font-size: 13pt; line-height: 1.48; margin-bottom: 4.5mm; }}
  footer {{ padding: 0 16mm 5mm 16mm; font-size: 10pt; color: #64748B; }}
</style>
</head>
<body>
{"".join(slides_html)}
</body>
</html>"""

pres_html_path = os.path.join(PRES_DIR, "presentation_source.html")
pres_pdf_path = os.path.join(PRES_DIR, "presentation.pdf")
with open(pres_html_path, "w", encoding="utf-8") as f:
    f.write(pres_html)

browser = r"C:\Program Files\Google\Chrome\Application\chrome.exe"
if not os.path.exists(browser):
    browser = r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"

file_url = "file:///" + pres_html_path.replace("\\", "/").replace(" ", "%20")
subprocess.run([
    browser,
    "--headless=new",
    "--disable-gpu",
    "--no-pdf-header-footer",
    f"--print-to-pdf={pres_pdf_path}",
    file_url
], check=True)

with open(pres_pdf_path, "rb") as pf:
    pdf_bytes = pf.read()
counts = [int(m.group(1)) for m in re.finditer(rb"/Type\s*/Pages\b[^>]*?/Count\s+(\d+)", pdf_bytes)]
page_count = max(counts) if counts else len(re.findall(rb"/Type\s*/Page\b(?!s)", pdf_bytes))
print(f"PDF présentation généré : {pres_pdf_path} ({len(pdf_bytes)//1024} Ko, {page_count} pages)")
