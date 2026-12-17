<?php

/**
 * Dictionnaire du repli par mots-clés (utilisé quand l'IA est en erreur ou indisponible).
 * MODIFIABLE : on peut ajouter des mots sans toucher au code. Accents et majuscules sans importance.
 * Un "*" final = n'importe quelle fin de mot (panne* trouve panne, pannes, panné...).
 *
 * WOLOF : seuls figurent les mots présents dans les 3 exemples fournis par l'équipe
 * (yàqu, ndox, amul, juddu, faatu...). À COMPLÉTER ET À FAIRE VALIDER par un locuteur wolof :
 * je ne rajoute pas de wolof de mon propre chef.
 */
return [
    'naissance' => [
        'naissance*', 'accouche*', 'bebe*', 'nouveau ne', 'nouveau nee', 'est ne', 'est nee', 'sont nes',
        'juddu*',                                   // wolof (exemple fourni) : à valider
    ],
    'deces' => [
        'deces', 'decede*', 'mort', 'morte', 'morts', 'enterrement', 'inhumation',
        'faatu*',                                   // wolof (exemple fourni) : à valider
    ],
    // Mots qui disent qu'"il y a un problème" avec un équipement
    'panne' => [
        'panne*', 'ne marche', 'ne fonctionne', 'hors service', 'casse*', 'eteint*', 'coupure*', 'coupe*',
        'effondre*', 'fuite*', 'bloque*', 'sans', 'plus de', 'plus d', 'pas de', 'pas d',
        'yaqu*', 'amul',                            // wolof (exemple fourni) : à valider
    ],
    // forts = désigne l'équipement ; faibles = seulement un indice (ignorés si un mot fort existe)
    'equipements' => [
        'forage' => ['forts' => ['forage*', 'pompe*', 'chateau d eau', 'asufor'], 'faibles' => ['eau', 'ndox']],
        'lampadaire' => ['forts' => ['lampadaire*', 'eclairage', 'ampoule*', 'lampe*'], 'faibles' => ['lumiere*', 'courant dans la rue']],
        'ecole' => ['forts' => ['ecole*', 'cem', 'lycee', 'maternelle'], 'faibles' => ['classe*', 'eleve*', 'instituteur*']],
        'poste_sante' => ['forts' => ['poste de sante', 'poste sante', 'case de sante', 'dispensaire', 'infirmerie'], 'faibles' => ['sante', 'infirmier*']],
    ],
    // Pour deviner la langue (information seulement)
    'marqueurs_wolof' => ['yaqu', 'ndox', 'amul', 'juddu', 'faatu', 'doom', 'boroom', 'ker', 'sunu', 'bi', 'gi', 'na', 'tay'],
    'marqueurs_francais' => ['le', 'la', 'les', 'un', 'une', 'est', 'en', 'de', 'du', 'des', 'pas', 'plus', 'sans', 'au', 'a', 'il', 'y'],
];
