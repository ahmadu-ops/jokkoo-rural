# Jokkoo Rural : guide de démarrage pour le tableau de bord (React)

Le contrat d'API complet est dans **`docs/openapi.yaml`** (version 1, figée : on ajoute, on ne renomme jamais).
Tu peux commencer **sans backend** en mockant à partir de ce fichier.

## 1. Démarrer tout de suite avec un mock

Ouvre `openapi.yaml` dans un outil qui sert des réponses d'exemple (les exemples sont réalistes, tirés des 48 dossiers de démo) :

```bash
npx @stoplight/prism-cli mock docs/openapi.yaml -p 4010
# puis dans le front : VITE_API_URL=http://localhost:4010   (ou REACT_APP_API_URL pour CRA)
```

Quand le vrai backend est prêt : `VITE_API_URL=http://localhost:8000/api`. **Rien d'autre ne change.**
Le CORS du backend autorise déjà `http://localhost:3000` (et 8081 pour le simulateur).

## 2. Authentification

1. `POST /auth/login` avec `{email, password}` → `{token, utilisateur}`.
2. Envoyer `Authorization: Bearer <token>` sur toutes les autres routes.
3. `GET /me` renvoie aussi `droits` (booléens) : sers-t'en pour afficher/masquer boutons et menus.
   Le backend refuse de toute façon une action interdite (403), n'en fais pas ta seule protection.
4. Sur `401` : effacer le token et revenir à la page de connexion.

Comptes de démo (mot de passe : `jokkoo-demo-2026`) :

| Rôle | Email | Ce qu'il voit |
|---|---|---|
| admin | admin@jokkoo.test | tout + gestion comptes/relais/responsables |
| secretaire | secretaire@jokkoo.test | tous les dossiers, dont ceux remontés |
| agent_etat_civil | etatcivil@jokkoo.test | **seul** à voir le détail des naissances/décès |
| responsable | forage@jokkoo.test | uniquement ses dossiers (RESP-01 = forages) |
| agent_technique | technique@jokkoo.test | toutes les pannes ; change les statuts, réaffecte |

## 3. Règles d'affichage à respecter

- **État civil** : si `detail_masque === true`, afficher seulement village, date et statut. Ne pas essayer d'afficher texte/relais (ils seront `null`).
  Ne jamais mettre de détail de naissance/décès dans une infobulle de carte.
- **Clés = textes** (`NDG-06`, `P-0001`, `RESP-05`) : jamais `parseInt`.
- **Dates** en ISO 8601 ; afficher en heure locale (Dakar = UTC+0).
- **Statuts** : `RECU` (Reçu) → `RAPPELE` (après 2 jours) → `REMONTE` (après 5 jours) → `REGLE`.
  Un agent ne peut passer qu'à `REGLE` (bouton « Marquer comme réglé »). Un dossier réglé ne se rouvre pas.
- **Doublons** : `nb_signalements > 1` → badge « ×N ». Les liens sont dans le détail (`liens`). Rattachement annulable (`/delier`).
- **`lu_par`** : `menu`, `IA`, `MOTS_CLES` (repli), `AGENT`. Afficher une petite étiquette « analysé par l'IA » quand c'est `IA`.
- **`message_vocal: true`** : afficher « message vocal à écouter » (pas de transcription).
- **Page « À vérifier »** : messages que le système n'a pas osé classer seul ; l'agent choisit type/équipement, ou rejette.
- **Erreurs** : toujours `{message, code, erreurs?}`. `422` + `erreurs` = afficher sous chaque champ. `429` = réessayer dans une minute.

## 4. Carte (Leaflet)

`GET /map/villages` (58 points) et `GET /map/commune` (polygone). Coordonnées GeoJSON = **[longitude, latitude]**.
Charte (de `data/.../4_cartes/charte_carte.txt`, déjà utilisée par le simulateur) :

| `couleur` | Hex | Rayon | Sens |
|---|---|---|---|
| gris | #9AA3AB | 5 px | rien à signaler |
| rouge | #D9412B | 8 px, pulse | panne en cours (prioritaire) |
| orange | #E8920C | 8 px | naissance/décès à traiter |
| vert | #2A9D5C | 8 px | réglé depuis moins de 24 h **(à venir : la valeur `vert` arrive en phase 4)** |

Contour blanc 1,5 px autour de chaque point. Commune : remplissage #EFE7D8, contour #123A5A 1,5 px.
Mairie : cercle #123A5A sans remplissage, rayon 14 px, sur Ndiedieng (`NDG-36`), étiquette « Mairie » en gras.
Prévois que `couleur` puisse valoir `vert` dès maintenant (traite-le comme un point actif), même s'il n'apparaît pas encore.

## 5. Écrans et routes

| Écran | Routes |
|---|---|
| Connexion | `POST /auth/login`, `GET /me` |
| Carte + compteurs | `GET /map/villages`, `GET /map/commune` |
| Liste des dossiers (filtres, tri, recherche, pagination) | `GET /signalements` + `GET /types` (listes déroulantes), `GET /villages`, `GET /responsables` |
| Fiche dossier | `GET /signalements/{code}` ; actions : `PATCH .../statut`, `POST .../affecter`, `.../lier`, `.../delier` |
| À vérifier | `GET /a-verifier`, `POST /a-verifier/{id}/valider`, `POST /a-verifier/{id}/rejeter` |
| Bilan mensuel | `GET /stats/mensuel?mois=2026-11` |
| Admin | `GET/POST/PATCH/DELETE /relais`, `/responsables` (rôle admin) |

## 6. Ce qui est encore provisoire

- Le backend sert les routes au fil des phases ; le **contrat**, lui, est complet dès maintenant.
- Valeur `vert` de `couleur`, `droits` détaillés dans `/me` : arrivent avec les rôles (phase 4), en **ajout** de champs.
- Les noms des responsables sont « à compléter » dans les données fournies ; l'affichage doit tolérer ce texte.
- Données fictives uniquement (téléphones en 22100...). Les dates de démo se rafraîchissent avec `make demo-reset` : après cette commande,
  le dernier événement date d'« il y a 1 heure ».
