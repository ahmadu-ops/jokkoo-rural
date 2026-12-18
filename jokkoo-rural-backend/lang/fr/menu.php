<?php

// Textes des menus USSD/APPEL et des SMS. Courts : USSD ~160 caractères.
return [
    'oui' => "Oui",
    'non' => "Non",
    'confirmer' => "Confirmer",
    'annuler' => "Annuler",
    'choix_invalide' => "Choix invalide.",
    'trop_erreurs' => "Trop d'erreurs. Rappelez plus tard.",
    'erreur_generale' => "Service indisponible. Réessayez plus tard.",

    'identification' => "Numéro non reconnu. Tapez le numéro de votre village (1 à 58) :",
    'identification_confirmation' => "Votre village : :village ?",

    'principal' => "Jokkoo Rural. Que voulez-vous signaler ?",
    'suivi' => "Suivi d'un dossier",
    'message_vocal' => "Laisser un message vocal",

    'panne_titre' => "Quelle panne ?",
    'confirmation_panne' => ":equipement en panne à :village ?",
    'confirmation_naissance' => "Pré-déclaration de naissance à :village ?",
    'confirmation_deces' => "Pré-déclaration de décès à :village ?",

    'fin_panne' => "Reçu. Suivi : :code. Un SMS vous a été envoyé.",
    'fin_etat_civil' => "Pré-déclaration reçue : :code. Venez à la mairie avec ce code. Ce n'est pas un acte d'état civil.",

    'sms_accuse_panne' => "Reçu. Votre numéro de suivi : :code",
    'sms_accuse_etat_civil' => "Pré-déclaration reçue. Numéro : :code. Présentez-vous à la mairie avec ce code. Ce n'est pas encore un acte d'état civil.",
    'sms_responsable' => "Nouveau signalement :code : :libelle à :village (:canal).:verif",
    'relais_non_verifie' => " Relais non vérifié.",

    'suivi_type' => "Type du dossier ?",
    'suivi_numero' => "Tapez les chiffres du numéro (ex. 12 pour P-0012) :",
    'suivi_statut' => "Dossier :code : :statut (:date).",
    'suivi_introuvable' => "Dossier introuvable.",

    'voix_invite' => "Parlez après le bip, puis raccrochez.",
    'voix_fin' => "Message reçu. Suivi : :code.",

    'sms_numero_inconnu' => "Numéro non reconnu. Un agent va vérifier votre message.",
    'sms_precision' => "Nous n'avons pas bien compris. Précisez : forage, lampadaire, école, poste de santé, naissance ou décès. Un agent a aussi reçu votre message.",

    'sms_reglement' => "Dossier :code réglé. Merci pour votre signalement.",

    'sms_rappel' => "Rappel : le dossier :code (:libelle à :village) n'est pas traité depuis :jours jours.",
    'sms_escalade' => "Escalade : le dossier :code (:libelle à :village) n'est pas réglé après :jours jours. Responsable : :responsable.",
    'sms_doublon' => "Doublon probable : :code rattaché à :parent (:libelle à :village). Total : :total signalements.",
];
