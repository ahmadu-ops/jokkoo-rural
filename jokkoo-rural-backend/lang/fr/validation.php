<?php

// Messages de validation en français (renvoyés dans `erreurs` des réponses 422).
return [
    'required' => 'Le champ :attribute est obligatoire.',
    'required_if' => 'Le champ :attribute est obligatoire lorsque :other vaut :value.',
    'string' => 'Le champ :attribute doit être un texte.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'email' => 'Le champ :attribute doit être une adresse email valide.',
    'in' => 'La valeur choisie pour :attribute est invalide.',
    'exists' => 'La valeur choisie pour :attribute est invalide.',
    'unique' => 'La valeur de :attribute est déjà utilisée.',
    'regex' => 'Le format du champ :attribute est invalide.',
    'date_format' => 'Le champ :attribute doit respecter le format :format.',
    'after_or_equal' => 'Le champ :attribute doit être une date postérieure ou égale à :date.',
    'max' => [
        'numeric' => 'Le champ :attribute ne peut pas dépasser :max.',
        'string' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
        'array' => 'Le champ :attribute ne peut pas contenir plus de :max éléments.',
        'file' => 'Le fichier :attribute ne peut pas dépasser :max kilo-octets.',
    ],
    'min' => [
        'numeric' => 'Le champ :attribute doit être au moins :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
        'array' => 'Le champ :attribute doit contenir au moins :min éléments.',
        'file' => 'Le fichier :attribute doit faire au moins :min kilo-octets.',
    ],
    'attributes' => [
        'par_page' => 'par page',
        'page' => 'page',
        'statut' => 'statut',
        'code_parent' => 'code du dossier parent',
        'code_village' => 'village',
        'id_responsable' => 'responsable',
        'nom_relais' => 'nom du relais',
        'telephone' => 'téléphone',
        'password' => 'mot de passe',
        'mois' => 'mois',
    ],
];
