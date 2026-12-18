# Jokkoo Rural

Hackathon JDL 2026, thème 02. Les 116 relais villageois (chef de village et relais santé, 2 par village, 58 villages de la
commune de Ndiédieng, Kaolack) signalent pannes d'équipements collectifs et pré-déclarations de naissance ou décès avec un téléphone
simple (SMS, USSD, appel à touches), sans Internet mobile. La mairie suit tout sur un tableau de bord web.

> Une naissance ou un décès signalé ici est une **pré-déclaration**, jamais un acte d'état civil.

## Les trois projets

| Dossier | Rôle | Port |
|---|---|---|
| `jokkoo-rural-backend/` | API Laravel, base PostgreSQL/PostGIS, canaux SMS/USSD/appel, IA | 8000 |
| `jokkoo-frontend/` | Tableau de bord de la mairie (React) | 3000 |
| `jokkoo-phone-sim/` | Simulateur de téléphone à touches : appelle les webhooks du backend comme le ferait un opérateur | 8081 |

Aucun vrai SMS, USSD ou appel n'est émis : le simulateur remplace les opérateurs.

## Démarrer

Prérequis : Docker Desktop.

```bash
copy .env.example .env         # (Linux/macOS : cp)   variables de la base pour docker compose
docker compose up --build      # ou : make up
```

Au premier lancement (internet nécessaire) le service `app` installe Laravel et ses dépendances, applique les migrations et
crée les comptes de démo : compter quelques minutes. Prêt quand <http://localhost:8000/api/health> répond `{"status":"ok","villages":58,...}`.

| Commande | Effet |
|---|---|
| `make demo-reset` | recharge les 48 signalements de démo, dates décalées à « il y a 1 heure » |
| `make test` | tests du backend |
| `make fresh` | repart de zéro (supprime la base et recharge le SQL fourni) |
| `make logs` / `make shell` | journaux / shell dans le conteneur de l'API |

Ne jamais lancer `php artisan migrate:fresh` : il supprimerait les tables fournies (il est bloqué par sécurité).

## Documentation

- API et tableau de bord : `jokkoo-rural-backend/docs/GUIDE_FRONTEND.md` et `openapi.yaml` (contrat complet), `types.ts`, `exemple_client.ts`.
- Backend (canaux, IA, rôles, variables) : `jokkoo-rural-backend/README.md`.
- Clés audio de l'appel à touches : `jokkoo-rural-backend/docs/audio_cles.md`.

## Comptes de démo

Mot de passe : `jokkoo-demo-2026` (variable `DEMO_PASSWORD` du backend). Emails : `admin@`, `secretaire@`, `technique@`, `etatcivil@`, `forage@` + `jokkoo.test`.
Données fictives uniquement (téléphones en 22100…).

## État d'avancement

Backend : phases 1 à 4 écrites (base, menu USSD/appel, SMS + IA, API du tableau de bord). À venir : rappel à 2 jours, escalade à 5 jours,
doublons automatiques, `DEMO_TIME_SCALE` (phase 5), puis durcissement et déploiement (phase 6).
