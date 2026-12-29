<?php

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.

return [
    'filter' => [
        'label' => 'Filtrer les données du graphique',
    ],
    'filters' => [
        'actions' => [
            'apply' => [
                'label' => 'Appliquer',
            ],
            'reset' => [
                'label' => 'Réinitialiser',
            ],
        ],
    ],
    'empty' => [
        'heading' => 'Aucune donnée à afficher',
    ],
];
