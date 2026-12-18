# Jokkoo Rural — Tableau de bord (Ndiédieng)

Tableau de bord web de la mairie de Ndiédieng : carte des 58 villages, dossiers (pannes et pré-déclarations de naissance/décès), traitement, messages « à vérifier », bilan mensuel. Interface 100 % en français, données fictives.

Stack : Vite · React 18 · TypeScript strict · React Router · TanStack Query · Tailwind (couleurs en variables CSS) · react-leaflet · recharts · sonner · lucide-react.

## Installation

```bash
npm install
cp .env.example .env     # puis ajuster VITE_API_URL si besoin
npm run dev              # http://localhost:3000
npm run build            # vérification des types + build de production
```

### Avec Docker

```bash
docker compose up --build                      # http://localhost:3000
VITE_API_URL=http://192.168.1.20:8000/api docker compose up --build   # autre adresse d'API
```

`VITE_API_URL` est **figée au build** et appelée depuis le navigateur : après l'avoir changée, relancer avec `--build`. Le port 3000 doit rester celui exposé (CORS du backend). Image : build Node 22 puis nginx (repli vers `index.html` pour les routes React).

| Variable | Défaut | Rôle |
|---|---|---|
| `VITE_API_URL` | `http://localhost:8000/api` | URL de l'API Laravel |

Sans backend, un mock est possible :

```bash
npx @stoplight/prism-cli mock ../jokkoo-rural-backend/docs/openapi.yaml -p 4010
# puis VITE_API_URL=http://localhost:4010 dans .env
```

## Comptes de démo (mot de passe `jokkoo-demo-2026`)

`admin@`, `secretaire@`, `technique@`, `etatcivil@`, `forage@` + `jokkoo.test`.
En développement (`npm run dev`), la page de connexion propose 5 boutons « se connecter comme… ».

## Organisation du code

- `src/styles/tokens.css` : **toute la palette** (remplaçable en 2 minutes). Les couleurs d'état de la carte ne doivent pas changer.
- `src/api/` : `types.ts` (contrat de l'API), `client.ts` (token Bearer, erreurs `{message, code, erreurs}`, 401 → déconnexion, 429 → toast).
- `src/i18n/libelles.ts` : tous les libellés français.
- `src/pages/` : Carte, Dossiers (+ `Fiche` en panneau latéral, route `/dossiers/:code`), AVerifier, Bilan, Admin, Login.
- `src/components/` : cadre (`Layout`), carte Leaflet (`CarteVillages`), éléments communs (`ui.tsx`).

## Comportements importants

- **Temps réel simulé** : carte, derniers dossiers, liste et compteur « À vérifier » se rafraîchissent toutes les 15-20 s. Un nouveau code dans « Derniers dossiers » déclenche un toast (sans détail pour naissance/décès).
- **Carte hors ligne** : fond sable + polygone de la commune ; les tuiles OpenStreetMap sont facultatives et n'affichent aucune erreur si elles échouent.
- **Naissance/décès** : si `detail_masque`, seuls village, date et statut sont montrés (libellé « Pré-déclaration — détail réservé à l'agent d'état civil »). Jamais de détail dans les popups de carte.
- **Droits** : menus et boutons suivent `GET /me` → `droits` ; le backend reste l'autorité (403/404).
- Les filtres de la liste vivent dans l'URL (`/dossiers?statut=RECU&village=NDG-06`).
- Impression du bilan : bouton « Imprimer » ; menus masqués par la feuille de style d'impression.

## Hypothèses

- « Responsable » dans les filtres est affiché par sa fonction (les noms valent « à compléter » dans les données).
- Le filtre village est un champ de saisie avec suggestions (`datalist`) ; il renvoie le code `NDG-xx`.
- Un dossier réglé n'a plus de bouton d'action (« Déjà réglé »).
- Un message « à vérifier » analysé comme panne/naissance/décès pré-remplit le type (et l'équipement) dans la fenêtre de validation ; l'agent peut les corriger.
- La détection de panne réseau s'appuie sur `GET /health` (toutes les 15 s).
- La désactivation d'un relais passe par `PATCH { actif: false }` ; si la suppression est refusée (422), la fenêtre propose de le désactiver.
- Pour un dossier masqué, l'historique, les messages et les doublons sont cachés ; seule l'action « Marquer comme réglé » reste disponible (autorisée pour tous les rôles par l'API).
- Le contour de la commune suit la consigne du prompt (`--brand-900`), pas celui du guide API (`#123A5A`).

## Reste à faire / non vérifié

- Le code a été compilé (types stricts + build) mais **pas testé contre le vrai backend ni dans un navigateur** : dérouler le scénario de démo complet avant la présentation.
- Pas de tests automatisés ; pas de lecteur audio des messages vocaux ; mobile non prioritaire.
- Éventuel découpage du bundle (≈ 900 Ko) avec des imports dynamiques.
- Récupérer la palette exacte de Ndiédieng Connect si disponible (`tokens.css`).
