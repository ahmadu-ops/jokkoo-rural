# Jokkoo Rural : backend (Laravel 13)

Hackathon JDL 2026, thème 02. **État : phase 4** (phase 1 : Docker, base, modèles ; phase 2 : menu USSD/APPEL ; phase 3 : SMS, IA, mots-clés ; phase 4 : API du tableau de bord, rôles, documentation).
Le README complet (variables, scénario de démo, limites) viendra en phase 6.

## Lancer

```bash
docker compose up --build        # ou : make up
```

Au premier lancement (internet nécessaire) le service `app` installe Laravel 13 + Sanctum
(`scripts/bootstrap-laravel.sh`), puis migre et crée les comptes de démo. Compter quelques minutes.
Quand c'est prêt : <http://localhost:8000/api/health> → `{"status":"ok","villages":58,...}`.

## Comptes de démo (mot de passe : `DEMO_PASSWORD` du `.env`, `jokkoo-demo-2026` par défaut)

| Rôle | Email |
|---|---|
| admin | admin@jokkoo.test |
| secretaire (RESP-07) | secretaire@jokkoo.test |
| agent_etat_civil (RESP-06) | etatcivil@jokkoo.test |
| responsable (RESP-01, forage) | forage@jokkoo.test |
| agent_technique | technique@jokkoo.test |

## Commandes utiles

| Commande | Effet |
|---|---|
| `make demo-reset` | recharge les 48 signalements de démo, dates décalées à aujourd'hui |
| `make test` | migre `jokkoo_test` puis lance les tests |
| `make fresh` | repart de zéro (supprime le volume de la base, recharge le SQL fourni) |
| `make logs` / `make shell` | journaux / shell dans le conteneur |

## À ne pas faire

`php artisan migrate:fresh` (et `wipe`, `refresh`, `reset`) sont **bloqués** : les tables métier viennent du SQL fourni
(`data/Jokkoo_Rural_donnees/2_base/`), pas des migrations. Utiliser `make fresh`.
Le dossier `data/Jokkoo_Rural_donnees/` ne doit pas être modifié.

## Canaux (phase 2)

Tous les appels portent l'en-tête `X-Webhook-Secret` (valeur `WEBHOOK_SECRET` du `.env`).

```bash
S='X-Webhook-Secret: change-me-demo-secret'
# USSD : le texte accumule les choix (format Africa's Talking). R-001 = chef de village de Arwal
curl -s -H "$S" -d 'sessionId=a1&phoneNumber=22100000101&text='        localhost:8000/api/webhooks/ussd   # CON menu principal
curl -s -H "$S" -d 'sessionId=a1&phoneNumber=22100000101&text=3*1*1'   localhost:8000/api/webhooks/ussd   # END Reçu. Suivi : P-00xx ...
# APPEL : actions JSON (play/say/collect/record/hangup)
curl -s -H "$S" -H 'Content-Type: application/json' -d '{"callId":"c1","phoneNumber":"22100000101"}' localhost:8000/api/webhooks/voice
# Simulateur : SMS reçus par un numéro, et liste des relais
curl -s -H "$S" 'localhost:8000/api/simulator/outbox?phone=22100000101&since_id=0'
curl -s -H "$S" localhost:8000/api/simulator/relais
```

- Numéro inconnu : le menu demande le numéro du village (1-58) puis son nom pour confirmation ; le dossier est marqué `relais_verifie = false`.
- Les SMS sortants (responsable + accusé au relais) sont écrits dans `messages` ; aucun vrai SMS n'est envoyé. Le numéro d'un responsable (ex. `221000099001`) peut aussi être lu par `/api/simulator/outbox`.
- Textes : `lang/fr/menu.php` (français) et `lang/wo/menu.php` (placeholders `TODO_WO`, repli français). Clés audio de l'appel : `docs/audio_cles.md`.
- Une migration ajoute deux colonnes à `signalements` : `relais_verifie` et `message_vocal_ref`.

## SMS et IA (phase 3)

```bash
S='X-Webhook-Secret: change-me-demo-secret'
curl -s -H "$S" -H 'Content-Type: application/json' -d '{"from":"22100000101","text":"Forage bi yàqu na, ndox amul."}' localhost:8000/api/webhooks/sms
curl -s -H "$S" -H 'Content-Type: application/json' -d '{"from":"22100000602","text":"SUIVI P-0001"}' localhost:8000/api/webhooks/sms
```

- **Clé Gemini** : `GEMINI_API_KEY` dans `.env` (jamais ailleurs). Modèle : `GEMINI_MODEL` (défaut `gemini-2.5-flash`). Sans clé, ou si l'API échoue, le **repli par mots-clés** prend le relais (`lu_par = MOTS_CLES`).
- Seul le **texte du SMS** est envoyé à Gemini (ni numéro, ni nom du relais). Palier gratuit : Google peut réutiliser les contenus envoyés ⇒ **données fictives uniquement** en démo.
- Le village du dossier vient **toujours du numéro du relais**. Une IA ne peut imposer ni code, ni statut, ni responsable (seules les 6 clés attendues sont lues, et validées).
- Pas assez sûr (`AI_CONFIDENCE_MIN`, 0,6 par défaut) ou ambigu ⇒ **aucun dossier**, le message va dans `messages_a_verifier` (raisons : `CONFIANCE_FAIBLE`, `INTENTION_AMBIGUE`, `NUMERO_INCONNU`, `VILLAGE_DOUBTEUX`, `ERREUR_IA`) et le relais reçoit une demande de précision.
- Chaque appel est tracé dans `analyses_ia` (modèle, version du prompt, confiance, durée, erreur). L'appel IA raté et le repli sont deux lignes.
- Dictionnaire du repli : `config/mots_cles.php`. Prompt, vocabulaire et exemples : `resources/ai/` (les exemples wolof et leurs sens sont marqués `a_valider` : **à faire valider par un locuteur wolof**).

### Évaluer la classification

```bash
docker compose exec app php artisan ai:evaluate resources/ai/evaluation_exemple.csv --mots-cles   # hors ligne
docker compose exec app php artisan ai:evaluate resources/ai/evaluation_exemple.csv --pause=6500  # avec Gemini (quota gratuit)
```

CSV : `message;intention_attendue;equipement_attendu`. Le rapport donne la précision, la matrice de confusion, les erreurs, le % de repli et de cas incertains. Pour une vraie mesure, il faut un fichier de messages annotés par un locuteur wolof, **différents des exemples du prompt**.

## API du tableau de bord (phase 4)

- **Documentation pour le développeur frontend** : `docs/GUIDE_FRONTEND.md` (démarrage, rôles, erreurs, carte, écrans), `docs/openapi.yaml` (contrat complet, importable dans Postman/Insomnia/Swagger UI), `docs/types.ts` (types TypeScript) et `docs/exemple_client.ts` (client `fetch`).
- Mock sans backend : `npx @stoplight/prism-cli mock docs/openapi.yaml -p 4010`.
- Authentification Sanctum (token de 12 h). Erreurs toujours au format `{message, code, erreurs?}`.
- Rôles : `admin`, `secretaire`, `agent_technique` voient tous les dossiers ; `responsable` et `agent_etat_civil` seulement les leurs ; **seul l'agent d'état civil voit le détail des naissances/décès**, et ses consultations sont écrites dans `journal_acces`. Un dossier hors périmètre répond 404.
- Un agent ne peut passer un dossier qu'à `REGLE` ; `RAPPELE` et `REMONTE` seront posés par le planificateur (phase 5).
- Couleur de carte `vert` : aucun dossier ouvert dans le village et un dossier réglé depuis moins de 24 h.

```bash
curl -s -X POST localhost:8000/api/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"secretaire@jokkoo.test","password":"jokkoo-demo-2026"}'
curl -s localhost:8000/api/signalements?par_page=5 -H 'Authorization: Bearer <token>'
```
