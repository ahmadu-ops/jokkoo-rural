# Jokkoo Rural : backend (Laravel + PostgreSQL/PostGIS)

API, canaux (SMS, USSD, appel à touches) et IA de « Jokkoo Rural » (hackathon JDL 2026, thème 02, commune de Ndiédieng).
Les 116 relais villageois signalent pannes d'équipements collectifs et **pré-déclarations** de naissance/décès (jamais un acte d'état civil) ;
la mairie suit tout sur le tableau de bord. Un simulateur de téléphone remplace les opérateurs : aucun vrai SMS/USSD/appel n'est émis.

## Démarrer
Depuis la racine du projet (`jokkoo-rural/`, qui contient le `docker-compose.yml`) :
```bash
copy .env.example .env      # variables de la base pour compose (cp sous Linux/macOS)
docker compose up --build   # 1er lancement : installe Laravel, migre, crée les comptes (quelques minutes)
```
Prêt quand `http://localhost:8000/api/health` répond `{"status":"ok","villages":58,...}`.
Commandes : `make demo-reset` (recharge les 48 dossiers de démo, dates décalées) · `make test` · `make fresh` (repart de zéro) · `make logs` · `make shell`.
`migrate:fresh` est **bloqué** (il détruirait les tables fournies par `data/Jokkoo_Rural_donnees/2_base/*.sql`, qui ne doit pas être modifié).

## Comptes de démo (mot de passe `DEMO_PASSWORD`, défaut `jokkoo-demo-2026`)
admin@ · secretaire@ · technique@ · etatcivil@ · forage@ + `jokkoo.test`. Données fictives uniquement (téléphones en 22100…).

## Variables d'environnement (`jokkoo-rural-backend/.env`)
| Variable | Rôle | Défaut |
|---|---|---|
| `JOKKOO_MODE` | `demo` ou `prod` (prod : pas de comptes de démo, `demo:reset` refusé) | demo |
| `DB_*` | base PostgreSQL (doivent égaler le `.env` de la racine) | jokkoo |
| `WEBHOOK_SECRET` | secret des webhooks/simulateur (en-tête `X-Webhook-Secret`) | à changer |
| `GEMINI_API_KEY`, `GEMINI_MODEL` | IA ; sans clé le repli par mots-clés prend le relais | `gemini-2.5-flash` |
| `GEMINI_THINKING_BUDGET` | 0 = plus rapide (2.5 Flash) ; vide si le modèle le refuse | 0 |
| `AI_CONFIDENCE_MIN`, `AI_TIMEOUT` | seuil de confiance, délai d'appel (s) | 0.6, 10 |
| `VILLAGE_SIMILARITE_MIN` | seuil pg_trgm du village cité | 0.45 |
| `SMS_LANG` | `wo` (placeholders `TODO_WO`, repli français) ou `fr` | wo |
| `RAPPEL_JOURS`, `ESCALADE_JOURS` | délais de rappel / d'escalade (jours calendaires) | 2, 5 |
| `ESCALADE_ACTIVE` | active le rappel/l'escalade du planificateur | true |
| `DEMO_TIME_SCALE` | minutes que dure « 1 jour » (3 ⇒ rappel après 6 min, escalade après 15 min) ; vide = temps réel | vide |
| `DOUBLON_AUTO`, `DOUBLON_HEURES` | rattachement automatique des pannes en double, fenêtre | true, 48 |
| `CORS_ALLOWED_ORIGINS` | origines autorisées | localhost:3000, :8081 |

## Canaux (tous avec `X-Webhook-Secret`)
```bash
S='X-Webhook-Secret: change-me-demo-secret'
curl -s -H "$S" -d 'sessionId=a1&phoneNumber=22100000101&text=3*1*1' localhost:8000/api/webhooks/ussd     # END Reçu. Suivi : P-00xx
curl -s -H "$S" -H 'Content-Type: application/json' -d '{"from":"22100000101","text":"Forage en panne"}' localhost:8000/api/webhooks/sms
curl -s -H "$S" -H 'Content-Type: application/json' -d '{"callId":"c1","phoneNumber":"22100000101"}' localhost:8000/api/webhooks/voice
curl -s -H "$S" 'localhost:8000/api/simulator/outbox?phone=22100000101&since_id=0'
```
- **Menu USSD/appel** : une seule machine à états (`app/Menu`), menus lus en base. Numéro inconnu : le village est demandé puis confirmé, dossier marqué « relais non vérifié ». Clés audio de l'appel : `docs/audio_cles.md`.
- **SMS** : `SUIVI P-0001` (sans IA, statut lu en base, cloisonné par village) ; sinon classification Gemini → repli mots-clés (`config/mots_cles.php`). Confiance suffisante et intention claire ⇒ dossier créé ; sinon rien n'est créé : le message va dans « à vérifier » et le relais reçoit une demande de précision. Seul le texte du SMS part chez Gemini ; le village vient du numéro du relais ; une IA ne peut imposer ni code, ni statut. Données fictives uniquement avec le palier gratuit.
- **Évaluer l'IA** : `php artisan ai:evaluate resources/ai/evaluation_exemple.csv [--mots-cles] [--pause=6500]`.
- Textes : `lang/fr` et `lang/wo` (à faire valider/compléter par un locuteur wolof, ainsi que `resources/ai/` et `config/mots_cles.php`).

## Suivi, rappels, escalade, doublons
- Le planificateur lance `signalements:escalade` chaque minute : `RECU` depuis ≥ 2 jours → `RAPPELE` (SMS au responsable) ; `RECU/RAPPELE` depuis ≥ 5 jours → `REMONTE` (SMS au secrétaire). Idempotent, historisé (acteur `systeme`). `--dry-run` simule, `--force` ignore `ESCALADE_ACTIVE`.
- **Démo en accéléré** : `DEMO_TIME_SCALE=3`, puis `make demo-reset` (fixe le point de départ : les dossiers existants vieillissent à partir de là, rien ne s'escalade d'un coup).
- Doublons : une panne de même village, même équipement qu'un dossier ouvert depuis moins de 48 h est rattachée automatiquement (visible, annulable par un agent). Jamais pour naissance/décès.
- Un agent ne peut que passer un dossier à `REGLE` (SMS de confirmation au relais).

## API du tableau de bord
Contrat : `docs/openapi.yaml` · guide : `docs/GUIDE_FRONTEND.md` · `docs/types.ts`, `docs/exemple_client.ts` · mock : `npx @stoplight/prism-cli mock docs/openapi.yaml -p 4010`.
Rôles : admin/secrétaire/technique voient tous les dossiers ; responsable et agent d'état civil seulement les leurs ; **seul l'agent d'état civil voit le détail des naissances/décès** (accès journalisé dans `journal_acces`). Erreurs au format `{message, code, erreurs?}`.

## Tests
`make test` (base `jokkoo_test` ; le démarrage migre cette base et neutralise le SQLite de `phpunit.xml`). Ne jamais utiliser `RefreshDatabase` (il détruirait les tables fournies) : `DatabaseTransactions`.

## Limites connues
- Wolof : textes et mots-clés à valider par un locuteur ; enregistrements audio non fournis (repli : texte).
- Africa's Talking n'envoie pas d'en-tête personnalisé : en production, secret via proxy ou liste d'IP.
- Palier gratuit Gemini : quota limité, contenus réutilisables par Google ; modèle susceptible d'être retiré (vérifier `GEMINI_MODEL`).
- Jours calendaires = 24 h écoulées (à confirmer avec la mairie) ; pas de gestion des comptes via l'API (seeder) ; une même SMS reçue deux fois crée deux dossiers (sauf doublon de panne rattaché).
- Phase 6 restante : `docker-compose.prod.yml` (Caddy/HTTPS), durcissement.
