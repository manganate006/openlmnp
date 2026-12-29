<?php

$translations = [

    'label' => 'Exporter :label',

    'modal' => [

        'heading' => 'Exporter :label',

        'form' => [

            'columns' => [

                'label' => 'Colonnes',

                'actions' => [

                    'select_all' => [
                        'label' => 'Sélectionner tout',
                    ],

                    'deselect_all' => [
                        'label' => 'Désélectionner tout',
                    ],

                ],

                'form' => [

                    'is_enabled' => [
                        'label' => ':column sélectionnée',
                    ],

                    'label' => [
                        'label' => ':column label',
                    ],

                ],

            ],

        ],

        'actions' => [

            'export' => [
                'label' => 'Exporter',
            ],

        ],

    ],

    'notifications' => [

        'completed' => [

            'title' => 'Exportation terminée',

            'actions' => [

                'download_csv' => [
                    'label' => 'Télécharger .csv',
                ],

                'download_xlsx' => [
                    'label' => 'Télécharger .xlsx',
                ],

            ],

        ],

        'max_rows' => [
            'title' => 'L\'exportation est trop volumineuse',
            'body' => 'Vous ne pouvez pas exporter plus d’une ligne à la fois.|Vous ne pouvez pas exporter plus de :count lignes à la fois',
        ],

        'started' => [
            'title' => 'L’exportation a commencé',
            'body' => 'Votre exportation a commencé et 1 ligne sera traitée en arrière-plan.|Votre exportation a commencé et :count lignes seront traitées en arrière-plan.',
        ],

    ],

    'file_name' => 'export-:export_id-:model',

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'notifications' => [
        'no_columns' => [
            'title' => 'Aucune colonne choisie',
            'body' => 'Choisissez au moins une colonne à exporter.',
        ],
    ],
]);
