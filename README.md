<div align="center">

# 🌍 JOKKOO RURAL
### *La mairie au bout du téléphone, même sans Internet*

[![Hackathon](https://img.shields.io/badge/Hackathon_JDL_2026-Thème_02-1E4E79?style=for-the-badge)](.)
[![Territoire](https://img.shields.io/badge/Commune-Ndiédieng_(Kaolack)-2E7D32?style=for-the-badge)](.)
[![Périmètre](https://img.shields.io/badge/58_Villages-116_Relais-0277BD?style=for-the-badge)](.)
[![Mode](https://img.shields.io/badge/Démo-Données_Fictives-E65100?style=for-the-badge)](.)

![Laravel](https://img.shields.io/badge/Backend-Laravel_%2B_PostGIS-FF2D20?style=flat-square&logo=laravel&logoColor=white)
![React](https://img.shields.io/badge/Frontend-React_18_%2B_TypeScript-61DAFB?style=flat-square&logo=react&logoColor=black)
![Node.js](https://img.shields.io/badge/Simulateur-Node.js-339933?style=flat-square&logo=nodedotjs&logoColor=white)
![Gemini](https://img.shields.io/badge/IA-Gemini_2.5_Flash_%2B_Repli-8E75B2?style=flat-square&logo=googlegemini&logoColor=white)

*Relier les 58 villages de Ndiédieng à leur mairie par SMS, USSD et appel vocal depuis un téléphone à touches, avec pilotage cartographique et assistance IA.*

[Architecture](#-architecture-du-système) •
[Règles métier](#-fonctionnalités--règles-métier) •
[Démarrage rapide](#-démarrage-rapide) •
[Configuration](#️-variables-denvironnement) •
[Démo & Tests](#-comptes--scénarios-de-démonstration) •
[Feuille de route](#-limites-connues--passage-au-réel)

</div>

---

> [!NOTE]
> **Positionnement « Sans Internet »**  
> Les **116 relais villageois** (chef de village et relais santé / *badiénou gokh*) utilisent un téléphone simple sans connexion Internet mobile (les canaux SMS, USSD et appels nécessitent uniquement une couverture réseau téléphonique). La **mairie** dispose d'un tableau de bord web connecté.

> [!IMPORTANT]
> **Cadre juridique — Pré-déclarations d'état civil**  
> Jokkoo Rural **ne délivre ni ne certifie aucun acte d'état civil** et ne remplace pas la procédure réglementaire. La plateforme permet uniquement de transmettre une **pré-déclaration** (naissance ou décès) afin que l'agent d'état civil habilité prépare le dossier avant que la famille ne se présente en mairie avec son code de suivi.

> [!WARNING]
> **Périmètre Démonstrateur**  
> Un simulateur téléphonique remplace les opérateurs télécoms : **aucun vrai SMS, code USSD ou appel réel n'est émis**. Toutes les données utilisées (numéros en `22100...`, dossiers, comptes) sont exclusivement fictives.

---

## 🧭 Architecture du système

```mermaid
flowchart LR
    SIM["📱 jokkoo-phone-sim<br/>Simulateur Téléphone<br/>Port :8081 (Node.js)"]
    API["⚙️ jokkoo-rural-backend<br/>API, USSD/IVR, Escalade<br/>Port :8000 (Laravel)"]
    DB[("🗄️ PostgreSQL<br/>+ PostGIS / pg_trgm")]
    IA["🧠 Gemini 2.5 Flash<br/>+ Repli mots-clés"]
    WEB["🗺️ Tableau de bord Mairie<br/>Carte 58 villages & Bilan<br/>Port :3000 (React / TS)"]

    SIM -- "Webhooks (X-Webhook-Secret)<br/>/api/webhooks/{sms,ussd,voice}" --> API
    API -- "Outbox<br/>/api/simulator/outbox" --> SIM
    API <--> DB
    API -. "Texte SMS seul<br/>(si confiance < seuil → À vérifier)" .-> IA
    WEB <--> |"API REST (Bearer / HTTPS)"| API
```

| Brique | Rôle principal | Stack technique | Port |
| :--- | :--- | :--- | :---: |
| **`jokkoo-rural-backend`** | API REST, machine à états USSD/IVR, suivi/escalade, IA & audit | Laravel, PostgreSQL / PostGIS | `8000` |
| **Tableau de bord** | Cartographie des 58 villages, instruction, file « À vérifier », bilan | Vite, React 18, TypeScript strict, Tailwind, TanStack Query, `react-leaflet`, `recharts`, `sonner` | `3000` |
| **`jokkoo-phone-sim`** | Simulation mobile-first d'un téléphone à touches sans opérateur | Node.js (audio MP3 / synthèse vocale `fr-FR`) | `8081` |

---

## ⚡ Fonctionnalités & Règles métier

### 📡 1. Canaux accessibles sans Internet
* **💬 SMS *(canal prioritaire pilote)* :** rédaction libre en français ou en wolof. Commande directe `SUIVI P-0001` (traitée sans IA, cloisonnée par village).
* **#️⃣ USSD *(ex. `*123#` simulé)* :** menu guidé (`1` Naissance · `2` Décès · `3` Panne) piloté par une machine à états unique en base (`app/Menu`).
* **📞 Appel vocal / IVR *(ex. `1234` simulé)* :** menu parlé et dépôt de message vocal.
* **❓ Relais inconnu :** si le numéro n'est pas reconnu en USSD/appel, le village est demandé puis confirmé et le dossier est marqué *« relais non vérifié »*.

### 🔀 2. Affectation automatique & cycle de vie
Chaque signalement reçoit un code unique : **`P-0001`** (panne), **`N-0001`** (naissance) ou **`D-0001`** (décès).

| Signalement | Destinataire affecté automatiquement |
| :--- | :--- |
| 🚰 Panne de forage | Président de l'ASUFOR |
| 💡 Lampadaire en panne | Service technique de la mairie |
| 🏫 Problème à l'école | Directeur d'école |
| 🏥 Problème au poste de santé | Infirmier chef de poste |
| 🔧 Autre panne | Agent référent de la mairie |
| 👶 Naissance ou 🕊️ Décès | Agent d'état civil habilité |
| ⏰ Non traité après 5 jours | Secrétaire municipal *(escalade)* |

```text
[ RECU ] ──( ≥ 2 jours sans traitement )──▶ [ RAPPELE ] ──( ≥ 5 jours sans traitement )──▶ [ REMONTE ] ──( Clôture agent )──▶ [ REGLE ]
                                                 │                                              │                                  │
                                        SMS au responsable                          SMS au secrétaire municipal             SMS au relais
```
*Exécution automatique chaque minute via `signalements:escalade` (idempotent, historisé sous l'acteur `systeme`, options `--dry-run` et `--force`).*

### 🧠 3. Modules IA & Garde-fous
* **Compréhension wolof / français :** classification et extraction via Gemini avec repli déterministe par mots-clés (`config/mots_cles.php`). Si la confiance est inférieure au seuil (`AI_CONFIDENCE_MIN`) ou l'intention ambiguë, aucun dossier n'est créé : le message passe dans **« À vérifier »** et le relais reçoit une demande de précision.
* **Rapprochement des doublons :** une panne sur le même village et le même équipement qu'un dossier ouvert depuis moins de **48 h** est rattachée automatiquement (jamais pour l'état civil), tout en restant annulable par un agent.
* **Source de vérité & confidentialité :** la base PostgreSQL fait foi ; l'IA ne valide aucun acte ni décision administrative. Seul le texte du SMS part vers Gemini (le village vient du numéro du relais), avec traçabilité complète des corrections humaines.

### 🛡️ 4. Tableau de bord, Cartographie & Sécurité
* **Carte hors ligne :** polygone de la commune sur fond sable + 58 villages (rouge pour pannes, orange pour état civil) ; tuiles OpenStreetMap facultatives et silencieuses hors ligne.
* **Temps réel simulé :** rafraîchissement toutes les 15–20 s et contrôle de connectivité sur `GET /health`.
* **Cloisonnement RBAC & État civil :** seul l'agent d'état civil voit le détail des naissances/décès (`detail_masque` ailleurs, jamais de détail sur la carte, accès journalisés dans `journal_acces`).

---

## 🚀 Démarrage rapide

### 1. Stack complète avec Docker *(racine `jokkoo-rural/`)*

```bash
# 1. Copier les variables d'environnement racine (cp sous Linux/macOS, copy sous Windows)
cp .env.example .env

# 2. Construire et démarrer (1er lancement : installe Laravel, migre et seed les comptes)
docker compose up --build
```

> **Vérification :** `http://localhost:8000/api/health` doit retourner `{"status":"ok","villages":58,...}`.

<details>
<summary>📱 <b>Activer le simulateur de téléphone dans docker-compose.yml</b></summary>

Décommenter le service `phone-sim` dans le `docker-compose.yml` à la racine :

```yaml
  phone-sim:
    build: ./jokkoo-phone-sim
    ports: ["8081:8081"]
    environment:
      BACKEND_URL: http://web/api
      WEBHOOK_SECRET: ${WEBHOOK_SECRET}   # même valeur que jokkoo-rural-backend/.env
    depends_on: [web]
```
</details>

**Commandes `Makefile` utiles à la racine :**
| Commande | Action |
| :--- | :--- |
| `make demo-reset` | Recharge les **48 dossiers** de démonstration avec dates recalées |
| `make test` | Exécute la suite de tests backend sur la base `jokkoo_test` |
| `make fresh` | Repart de zéro *(reconstruction propre)* |
| `make logs` / `make shell` | Affiche les journaux / ouvre un shell dans le conteneur |

> [!CAUTION]
> **`migrate:fresh` est bloqué** et l'utilisation du trait **`RefreshDatabase` est proscrite** : ils détruiraient les tables de référence chargées depuis `data/Jokkoo_Rural_donnees/2_base/*.sql` (ne pas modifier ces fichiers SQL). Utiliser `DatabaseTransactions` dans les tests.

---

### 2. Lancer le Tableau de bord *(Frontend)* séparément

```bash
npm install
cp .env.example .env     # ajuster VITE_API_URL si besoin
npm run dev              # http://localhost:3000
npm run build            # vérification TypeScript stricte + build de production
```

*Avec Docker ou mock OpenAPI sans backend :*
```bash
# Docker (VITE_API_URL est figée au build : relancer avec --build après modification)
VITE_API_URL=http://192.168.1.20:8000/api docker compose up --build

# Mock Prism (port 4010 → mettre VITE_API_URL=http://localhost:4010 dans .env)
npx @stoplight/prism-cli mock ../jokkoo-rural-backend/docs/openapi.yaml -p 4010
```

---

### 3. Lancer le Simulateur *(jokkoo-phone-sim)* séparément

```bash
npm ci
BACKEND_URL=http://localhost:8000/api WEBHOOK_SECRET=change-me-demo-secret npm start
# Interface disponible sur http://localhost:8081
```

> **Astuce Smartphone / iPhone :** ouvrir `http://<IP-de-l-ordinateur>:8081` sur le même Wi-Fi (touches 16 px sans zoom iOS). Le micro (`getUserMedia`) exigeant HTTPS hors `localhost`, utiliser **« Simuler un enregistrement »** en HTTP local.

---

## ⚙️ Variables d'environnement

<details open>
<summary><b>Backend (<code>jokkoo-rural-backend/.env</code>)</b></summary>

| Variable | Rôle | Défaut |
| :--- | :--- | :--- |
| `JOKKOO_MODE` | `demo` ou `prod` *(en `prod` : pas de comptes démo, `demo:reset` refusé)* | `demo` |
| `DB_*` | Paramètres PostgreSQL *(doivent égaler le `.env` racine)* | `jokkoo` |
| `WEBHOOK_SECRET` | Secret partagé via l'en-tête `X-Webhook-Secret` | *à changer* |
| `GEMINI_API_KEY`, `GEMINI_MODEL` | Clé et modèle IA *(sans clé : repli par mots-clés)* | `gemini-2.5-flash` |
| `GEMINI_THINKING_BUDGET` | `0` pour accélérer la réponse (2.5 Flash) ; vide si refusé | `0` |
| `AI_CONFIDENCE_MIN`, `AI_TIMEOUT` | Seuil de confiance IA et délai d'appel (s) | `0.6`, `10` |
| `VILLAGE_SIMILARITE_MIN` | Seuil `pg_trgm` pour reconnaître un village cité | `0.45` |
| `SMS_LANG` | `wo` *(placeholders `TODO_WO`, repli français)* ou `fr` | `wo` |
| `RAPPEL_JOURS`, `ESCALADE_JOURS` | Délais de rappel et d'escalade (jours calendaires) | `2`, `5` |
| `ESCALADE_ACTIVE` | Active le planificateur de rappels et d'escalades | `true` |
| `DEMO_TIME_SCALE` | Minutes pour « 1 jour » *(ex. `3` → rappel 6 min, escalade 15 min)* | *vide* |
| `DOUBLON_AUTO`, `DOUBLON_HEURES` | Rattachement auto des pannes en double et fenêtre | `true`, `48` |
| `CORS_ALLOWED_ORIGINS` | Origines autorisées | `localhost:3000, :8081` |

</details>

<details>
<summary><b>Frontend &amp; Simulateur</b></summary>

| Composant | Variable | Rôle | Défaut |
| :--- | :--- | :--- | :--- |
| **Frontend** | `VITE_API_URL` | URL de l'API Laravel *(figée au build)* | `http://localhost:8000/api` |
| **Simulateur** | `PORT` | Port HTTP du simulateur | `8081` |
| **Simulateur** | `BACKEND_URL` | URL de l'API Laravel | `http://localhost:8000/api` |
| **Simulateur** | `WEBHOOK_SECRET` | Identique au backend *(reste côté serveur)* | — |
| **Simulateur** | `USSD_CODE` / `IVR_NUMBER` / `SMS_SHORTCODE` | Raccourcis affichés | `*123#` / `1234` / `JOKKOO` |

</details>

---

## 🎭 Comptes & Scénarios de démonstration

### 👤 Comptes de démonstration
Mot de passe par défaut (`DEMO_PASSWORD`) : **`jokkoo-demo-2026`** *(en `npm run dev`, la page de login propose 5 boutons d'accès direct)* :

| Compte | Rôle | Périmètre visible |
| :--- | :--- | :--- |
| `admin@jokkoo.test` | Administrateur | Tous dossiers, comptes, relais, référentiels |
| `secretaire@jokkoo.test` | Secrétaire municipal | Tous dossiers, escalades J+5, bilans |
| `technique@jokkoo.test` | Services techniques | Pannes & suivi communal |
| `etatcivil@jokkoo.test` | Agent d'état civil habilité | Seul profil autorisé à voir le détail naissances/décès |
| `forage@jokkoo.test` | Responsable forage (ASUFOR) | Signalements relevant de son périmètre uniquement |

### ⏱️ Démo en temps accéléré
1. Définir `DEMO_TIME_SCALE=3` dans `jokkoo-rural-backend/.env` (`1 jour` = `3 min`).
2. Lancer `make demo-reset` pour fixer le point de départ sans escalader d'un coup les 48 dossiers existants.
3. Observer le passage automatique à `RAPPELE` après **6 min** puis `REMONTE` après **15 min**.

### 📱 Scénarios du simulateur & Webhooks `curl`
Le panneau latéral de `jokkoo-phone-sim` propose : forage USSD (`R-001`), naissance USSD, `SUIVI P-0001` (`R-012`), numéro inconnu, message vocal, SMS français, **3 SMS wolof** *(à valider par un locuteur)* et SMS peu clair. Pour recevoir les notifications du responsable forage : saisir le numéro **`221000099001`**.

<details>
<summary>🧪 <b>Exemples d'appels <code>curl</code> sur les webhooks et l'évaluation IA</b></summary>

```bash
S='X-Webhook-Secret: change-me-demo-secret'

# USSD
curl -s -H "$S" -d 'sessionId=a1&phoneNumber=22100000101&text=3*1*1' localhost:8000/api/webhooks/ussd

# SMS
curl -s -H "$S" -H 'Content-Type: application/json' \
  -d '{"from":"22100000101","text":"Forage en panne"}' localhost:8000/api/webhooks/sms

# Appel vocal
curl -s -H "$S" -H 'Content-Type: application/json' \
  -d '{"callId":"c1","phoneNumber":"22100000101"}' localhost:8000/api/webhooks/voice

# Outbox simulateur
curl -s -H "$S" 'localhost:8000/api/simulator/outbox?phone=22100000101&since_id=0'

# Évaluer le module IA (avec ou sans Gemini)
php artisan ai:evaluate resources/ai/evaluation_exemple.csv [--mots-cles] [--pause=6500]
```
</details>

---

## 📚 API, Tests & Structure du code

* **Contrat & Documentation Backend :** `docs/openapi.yaml`, `docs/GUIDE_FRONTEND.md`, `docs/types.ts`, `docs/exemple_client.ts`, `docs/audio_cles.md`. Format d'erreur unique : `{message, code, erreurs?}`.
* **Organisation Frontend (`src/`) :**
  * `styles/tokens.css` — Palette complète en variables CSS *(remplaçable rapidement, sans altérer les couleurs d'état cartographiques ; contour communal sur `--brand-900`)*.
  * `api/` — `types.ts`, `client.ts` *(Bearer, 401 → déconnexion, 429 → toast)*.
  * `i18n/libelles.ts` — Libellés 100 % français.
  * `pages/` — `Carte`, `Dossiers` (+ `Fiche`, route `/dossiers/:code`), `AVerifier`, `Bilan` *(imprimable)*, `Admin`, `Login`.
  * `components/` — `Layout`, `CarteVillages` (Leaflet), `ui.tsx`.
* **Tests :** `make test` (backend) et `npm test` (dans `jokkoo-phone-sim`).

---

## 🚧 Limites connues & Passage au réel

### État actuel et points de vigilance
* **Wolof & Voix :** `lang/wo` (`TODO_WO`), `resources/ai/` et `config/mots_cles.php` restent à valider/compléter par un locuteur natif. Les fichiers audio wolof ne sont pas fournis (repli texte/TTS) ; la reconnaissance vocale wolof ne doit pas être annoncée opérationnelle avant des tests dédiés.
* **Backend & IA :** un même SMS reçu deux fois crée deux dossiers *(sauf doublon de panne rattaché)* ; jours calendaires (`24 h`) à confirmer avec la mairie ; pas de création de compte via l'API *(seeder)* ; quota limité et réutilisation possible des prompts sur le palier gratuit Gemini *(données fictives uniquement)*.
* **Frontend :** compilé et vérifié au build (`≈ 900 Ko`), mais **pas encore testé contre le vrai backend ni dans un navigateur** *(dérouler le scénario complet avant présentation)*. Pas de tests automatisés, pas de lecteur audio des messages vocaux, vue mobile non prioritaire.
* **Simulateur :** SMS reçus affichés uniquement via l'outbox, relectures vides non journalisées, enregistrements stockés dans `recordings/` *(Safari produit du MP4 nommé `.webm`)*.

### Feuille de route vers le pilote (Ndiédieng)
1. **Référentiels terrain :** valider avec la mairie la liste des 58 villages, 116 relais, équipements et responsables.
2. **Opérateurs & ARTP :** intégrer une passerelle SMS réelle (Orange, Free ou Expresso), déposer les demandes USSD/numéro court auprès de l'ARTP et sécuriser les webhooks *(proxy ou liste d'IP pour Africa's Talking qui n'envoie pas d'en-tête personnalisé)*.
3. **Production (Phase 6) :** finaliser `docker-compose.prod.yml` (Caddy/HTTPS), durcissement serveur, plan de sauvegarde/restauration et validation réglementaire des durées de conservation.
4. **Déploiement progressif :** enregistrer le serveur vocal wolof avec un locuteur communal, former les 116 relais, lancer un pilote SMS ciblé avant l'extension aux 58 villages (puis réplication potentielle à d'autres collectivités territoriales).