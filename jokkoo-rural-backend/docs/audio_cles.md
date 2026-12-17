# Clés audio de l'appel à touches (APPEL)

Le webhook `/api/webhooks/voice` répond avec des actions `{play: "<clé>", texte: "<repli>"}`.
Chaque clé ci-dessous correspond à **un enregistrement wolof à fournir** (fichier `<clé>.wav` ou `.mp3`).
Tant qu'un enregistrement n'existe pas, le simulateur peut lire/afficher le champ `texte` (français).
Les numéros (codes de dossier) sont lus par synthèse vocale via `{say: "P-0049"}`.

| Clé | Quand | Contenu à enregistrer (français) |
|---|---|---|
| `saisie_village` | numéro inconnu | « Numéro non reconnu. Tapez le numéro de votre village, de 1 à 58. » |
| `confirmation_village` | après saisie du village | « Votre village est … ? Tapez 1 pour oui, 2 pour non. » (nom du village : voir note) |
| `menu_principal` | menu principal | « Pour une naissance, tapez 1. Pour un décès, tapez 2. Pour une panne, tapez 3. Pour suivre un dossier, tapez 4. Pour laisser un message, tapez 5. » |
| `menu_panne` | choix de la panne | « Forage, tapez 1. Lampadaire, tapez 2. École, tapez 3. Poste de santé, tapez 4. Autre panne, tapez 5. » |
| `confirmation` | avant création | « Confirmez-vous ? Tapez 1 pour confirmer, 2 pour annuler. » (le détail est dans `texte`) |
| `suivi_type` | suivi d'un dossier | « Type du dossier : naissance 1, décès 2, panne 3. » |
| `suivi_numero` | suivi d'un dossier | « Tapez les chiffres du numéro du dossier. » |
| `invite_message_vocal` | option 5 | « Parlez après le bip, puis raccrochez. » |
| `fin_panne` | panne enregistrée | « Reçu. Votre numéro de suivi est : » (suivi du code lu par `say`) puis « Un SMS vous a été envoyé. » |
| `fin_etat_civil` | naissance/décès | « Pré-déclaration reçue. Numéro : » (code) « Venez à la mairie avec ce code. Ce n'est pas un acte d'état civil. » |
| `voix_fin` | message vocal reçu | « Message reçu. Votre numéro de suivi est : » (code) |
| `choix_invalide` | mauvaise touche | « Choix invalide. » |
| `trop_erreurs` | 3 erreurs de suite | « Trop d'erreurs. Rappelez plus tard. » |
| `erreur_generale` | panne du service | « Service indisponible. Réessayez plus tard. » |

Note : les noms de villages et d'équipements du menu viennent de la base (français). Leur version wolof
sera une décision à prendre avec le locuteur (enregistrements séparés ou colonnes de libellés wolof).
Les textes écrits (USSD/SMS) sont dans `lang/fr/menu.php` et `lang/wo/menu.php` (placeholders `TODO_WO`).
