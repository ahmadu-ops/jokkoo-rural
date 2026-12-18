# jokkoo-phone-sim — simulateur de téléphone (port 8081)
Remplace les opérateurs pendant la démo : appelle les webhooks Laravel (`/api/webhooks/{sms,ussd,voice}`). **Aucun vrai SMS/USSD/appel.**
Le secret `X-Webhook-Secret` reste côté serveur du simulateur (jamais dans le navigateur, les réponses ou le journal).

## Lancer
```
npm ci
BACKEND_URL=http://localhost:8000/api WEBHOOK_SECRET=xxx npm start   # http://localhost:8081
npm test
```
Variables : `PORT=8081`, `BACKEND_URL` (défaut `http://localhost:8000/api`), `WEBHOOK_SECRET` (identique au backend), `USSD_CODE=*123#`, `IVR_NUMBER=1234`, `SMS_SHORTCODE=JOKKOO`.

## Sur smartphone / iPhone
Ouvrir `http://<IP-de-l'ordinateur>:8081` (même Wi-Fi). Interface mobile-first, touches tactiles, clavier 16 px (pas de zoom iOS).
Le micro (`getUserMedia`) exige HTTPS hors `localhost` : sinon utiliser « Simuler un enregistrement ». Sur iOS la voix de synthèse démarre après un appui (c'est le cas : on touche « Appeler »).

## docker-compose (à décommenter à la racine `jokkoo-rural/`)
```yaml
  phone-sim:
    build: ./jokkoo-phone-sim
    ports: ["8081:8081"]
    environment:
      BACKEND_URL: http://web/api
      WEBHOOK_SECRET: ${WEBHOOK_SECRET}   # même valeur que jokkoo-rural-backend/.env
    depends_on: [web]
```

## Scénarios
Panneau latéral : forage USSD (R-001), SMS français, 3 SMS wolof (**à valider** par un locuteur), SMS peu clair, naissance USSD, SUIVI P-0001 (R-012), numéro inconnu, message vocal. Responsable forage : « Saisir un numéro » `221000099001`.

## Hypothèses
- Les SMS reçus s'affichent uniquement via l'outbox (la `reply` du webhook n'est pas dupliquée).
- Le journal n'enregistre pas les relectures d'outbox vides (sinon il serait noyé).
- Enregistrements réels stockés dans `recordings/` (le format dépend du navigateur ; Safari produit du MP4 nommé `.webm`).
- Audio : tout `public/audio/<cle>.mp3` est joué, sinon synthèse vocale `fr-FR`.
- Un seul commit livré (pas un par jalon).
