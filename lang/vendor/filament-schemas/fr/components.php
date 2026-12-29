<?php

// La traduction française livrée par Filament n'a pas ces deux libellés : les étapes d'un
// assistant étaient annoncées « Completed » / « Not completed » aux lecteurs d'écran.
// Laravel fusionne ce fichier avec celui du paquet, clé par clé.
$translations = [

    'wizard' => [

        'header' => [

            'step' => [

                'statuses' => [
                    'completed' => 'Terminée',
                    'upcoming' => 'À venir',
                ],

            ],

        ],

    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'callout' => [
        'statuses' => [
            'danger' => 'Erreur :',
            'info' => 'À noter :',
            'success' => 'Réussite :',
            'warning' => 'Attention :',
        ],
    ],
    'section' => [
        'actions' => [
            'collapse' => [
                'label' => 'Replier la section',
            ],
            'expand' => [
                'label' => 'Déplier la section',
            ],
        ],
    ],
]);
