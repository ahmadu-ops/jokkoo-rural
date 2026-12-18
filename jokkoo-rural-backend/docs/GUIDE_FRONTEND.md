# Jokkoo Rural : guide pour le tableau de bord (React)

Le contrat complet est dans **`docs/openapi.yaml`** (v1.1.0 : on ajoute, on ne renomme jamais).
Tout ce qui y est décrit est servi par le backend. Fichiers utiles :

| Fichier | À quoi ça sert |
|---|---|
| `docs/openapi.yaml` | Contrat de toutes les routes (importable dans Postman, Insomnia, Swagger UI, Prism) |
| `docs/types.ts` | Types TypeScript de toutes les réponses (à copier dans le projet) |
| `docs/exemple_client.ts` | Client `fetch` prêt à l'emploi : token, erreurs uniformes, déconnexion sur 401 |
| `docs/audio_cles.md` | Clés audio de l'appel à touches (pas pour le tableau de bord) |

## 1. Démarrer tout de suite, avec ou sans backend

**Avec un mock** (réponses d'exemple réalistes tirées des 48 dossiers de démo) :

```bash
npx @stoplight/prism-cli mock docs/openapi.yaml -p 4010
# front : VITE_API_URL=http://localhost:4010     (REACT_APP_API_URL pour CRA)
```

**Avec le vrai backend** (`docker compose up --build` à la racine du projet backend) :

```
VITE_API_URL=http://localhost:8000/api
```

Rien d'autre ne change. Le CORS autorise déjà `http://localhost:3000` (variable `CORS_ALLOWED_ORIGINS` du backend pour en ajouter).
Vérifier que l'API répond : `GET /api/health` → `{"status":"ok","villages":58,...}`.

Pour avoir des données fraîches (dernier événement « il y a 1 heure ») : `make demo-reset` côté backend.

## 2. Authentification

1. `POST /auth/login` `{email, password}` → `{token, token_type: "Bearer", utilisateur}`.
2. Envoyer `Authorization: Bearer <token>` sur toutes les autres routes.
3. `GET /me` renvoie `droits` (booléens) : sers-t'en pour afficher ou masquer boutons et menus.
   Le backend refuse de toute façon les actions interdites (403) : ce n'est pas ta seule protection.
4. Le token dure **12 h**. Sur `401` : effacer le token et revenir à la connexion (le client d'exemple le fait).
5. `POST /auth/logout` → `204`. Connexion limitée à **10 essais par minute** (puis `429`).

Comptes de démo (mot de passe : `jokkoo-demo-2026`, ou la valeur de `DEMO_PASSWORD`) :

| Rôle | Email | Ce qu'il voit |
|---|---|---|
| admin | admin@jokkoo.test | tous les dossiers (détail d'état civil masqué) + administration |
| secretaire | secretaire@jokkoo.test | tous les dossiers, dont ceux remontés |
| agent_technique | technique@jokkoo.test | tous les dossiers ; réaffecte, change les statuts |
| agent_etat_civil | etatcivil@jokkoo.test | **seulement** naissances et décès, **avec** le détail |
| responsable | forage@jokkoo.test | **seulement** ses dossiers (RESP-01 = forages) |

### Qui peut faire quoi

| Action | admin | secretaire | agent_technique | agent_etat_civil | responsable |
|---|:-:|:-:|:-:|:-:|:-:|
| Voir la carte, les stats, les référentiels | oui | oui | oui | oui | oui |
| Voir les dossiers | tous | tous | tous | ses NAI/DEC | les siens |
| Voir le détail d'une naissance/décès | non | non | non | **oui** | n/a |
| Marquer « réglé » | oui | oui | oui | oui | oui |
| Rattacher / détacher un doublon | oui | oui | oui | oui | oui |
| Réaffecter un dossier | oui | oui | oui | non | non |
| Page « À vérifier » | oui | oui | oui | oui | **non (403)** |
| Gérer relais et responsables | **oui** | non | non | non | non |

Un dossier hors de ton périmètre répond **404** (comme s'il n'existait pas) ; une action interdite sur un dossier visible répond **403**.
Les statistiques ne comptent que les dossiers que l'utilisateur voit.

## 3. Règles d'affichage à respecter

- **Naissance/décès** : si `detail_masque === true`, afficher seulement village, date et statut. `texte` et `relais` seront `null`,
  `messages` vide. Ne jamais mettre de détail dans une infobulle de carte.
- **Clés = textes** (`NDG-06`, `P-0001`, `RESP-05`) : jamais `parseInt`.
- **Dates** : ISO 8601 (`2026-11-01T13:28:00+00:00`). Dakar = UTC+0.
- **Statuts** : `RECU` → `RAPPELE` (après 2 jours) → `REMONTE` (après 5 jours) → `REGLE`.
  Un agent ne peut passer qu'à `REGLE` (bouton « Marquer comme réglé »). Un dossier réglé ne se rouvre pas. `RAPPELE` et `REMONTE` sont posés automatiquement par le système (acteur `systeme` dans l'historique).
  Envoyer un autre statut répond `422` avec `code: "TRANSITION_INVALIDE"` : afficher `message`.
- **Doublons** : `nb_signalements > 1` → badge « ×N ». Les pannes en double (même village et équipement, dossier ouvert depuis moins de 48 h) sont rattachées AUTOMATIQUEMENT : `liens.parent.methode = "regle"`, `confirme_par = null` ; un agent peut détacher. Liens dans le détail (`liens.parent`, `liens.enfants`).
  `POST /signalements/{code}/lier` `{code_parent}` : refus `422` (champ `code_parent`) si types, équipements ou villages diffèrent, ou si un dossier est réglé.
- **`lu_par`** : `menu`, `IA`, `MOTS_CLES` (repli sans IA), `AGENT` (validé à la main). Étiquette « analysé par l'IA » pour `IA`.
- **`message_vocal: true`** : afficher « message vocal à écouter ». La référence du fichier est dans le détail (`message_vocal_ref`) ; il n'y a pas de transcription.
- **`relais_verifie: false`** (détail) : le numéro était inconnu, le village a été déclaré par l'expéditeur. Afficher un avertissement.
- **Numéros de téléphone et noms** : fictifs. Les noms des responsables valent « à compléter » dans les données : tolérer ce texte.

## 4. Erreurs : un seul format

```json
{ "message": "Les données fournies sont invalides", "code": "VALIDATION", "erreurs": { "par_page": ["Le champ par page ne peut pas dépasser 100."] } }
```

| HTTP | `code` | Quoi faire |
|---|---|---|
| 401 | `NON_AUTHENTIFIE` | effacer le token, page de connexion |
| 403 | `INTERDIT` | message « action non autorisée » (cacher le bouton grâce à `droits`) |
| 404 | `INTROUVABLE` | « dossier introuvable » (ou hors de ton périmètre) |
| 422 | `VALIDATION` | afficher `erreurs[champ]` sous chaque champ |
| 422 | `TRANSITION_INVALIDE` | afficher `message` |
| 429 | `TROP_DE_REQUETES` | « réessayez dans une minute » |
| 5xx | `ERREUR_SERVEUR` | message générique |

Listes paginées : `?page=1&par_page=25` (max 100) → `{data: [...], meta: {page, par_page, total, derniere_page}}`.

## 5. Carte (Leaflet)

`GET /map/villages` (58 points) et `GET /map/commune` (polygone). Coordonnées GeoJSON = **[longitude, latitude]** (Leaflet veut l'inverse pour `L.marker` : `[lat, lon]`).
Rafraîchir toutes les **15 à 30 s** (pas de temps réel push) : un simple `setInterval`.

| `couleur` | Hex | Rayon | Sens |
|---|---|---|---|
| gris | #9AA3AB | 5 px | rien à signaler |
| rouge | #D9412B | 8 px, pulse | panne en cours (prioritaire) |
| orange | #E8920C | 8 px | naissance/décès à traiter |
| vert | #2A9D5C | 8 px | rien d'ouvert, un dossier réglé depuis moins de 24 h |

Contour blanc 1,5 px autour de chaque point. Commune : remplissage #EFE7D8, contour #123A5A 1,5 px.
Mairie : cercle #123A5A sans remplissage, rayon 14 px, sur Ndiedieng (`NDG-36`), étiquette « Mairie » en gras.
Priorité des couleurs : rouge > orange > vert > gris. La carte est la même pour tous les rôles (comptes seulement, jamais de détail).

## 6. Écrans et routes

| Écran | Routes |
|---|---|
| Connexion | `POST /auth/login`, `GET /me` |
| Carte + compteurs | `GET /map/villages`, `GET /map/commune` |
| Liste des dossiers | `GET /signalements` (filtres `village, type, statut, canal, responsable, du, au, q`, tri `tri` + `ordre`) + `GET /types`, `/villages`, `/responsables` pour les listes déroulantes |
| Fiche dossier | `GET /signalements/{code}` ; actions `PATCH .../statut`, `POST .../affecter`, `.../lier`, `.../delier` |
| À vérifier | `GET /a-verifier`, `POST /a-verifier/{id}/valider`, `POST /a-verifier/{id}/rejeter` |
| Bilan mensuel | `GET /stats/mensuel?mois=2026-11` |
| Administration (admin) | `GET/POST/PATCH/DELETE /relais`, `/responsables` |

Détails utiles :

- **Recherche `q`** : code, village ou équipement (jamais le texte des messages).
- **« À vérifier »** : `raison` ∈ `CONFIANCE_FAIBLE`, `INTENTION_AMBIGUE`, `NUMERO_INCONNU`, `VILLAGE_DOUBTEUX`, `ERREUR_IA`. `analyse` peut être `null` (numéro inconnu).
  Pour valider : `type` obligatoire, `equipement` obligatoire si `PAN`, `code_village` obligatoire si `code_village` est `null` dans l'item. Succès : `201` + le détail du dossier créé.
- **Supprimer un relais** déjà utilisé répond `422` : proposer de le désactiver (`PATCH` avec `actif: false`).
- **Bilan mensuel** : dossiers *reçus* pendant le mois ; `delai_moyen_jours` vaut `null` tant qu'aucun dossier du groupe n'est réglé.

## 7. Journal des changements du contrat

- **1.1.0** : `couleur: "vert"` servie ; `droits.voir_a_verifier` et `droits.gerer_doublons` ; `message_vocal_ref` dans le détail ; schémas précis pour `/types`.
