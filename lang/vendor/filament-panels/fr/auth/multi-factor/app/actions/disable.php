<?php

$translations = [

    'label' => 'Désactiver',

    'modal' => [

        'heading' => 'Désactiver l\'application d\'authentification',

        'description' => 'Êtes-vous sûr de vouloir arrêter d\'utiliser l\'application d\'authentification ? Désactiver cela supprimera une couche de sécurité supplémentaire de votre compte.',

        'form' => [

            'code' => [

                'label' => 'Entrez le code à 6 chiffres de l\'application d\'authentification',

                'validation_attribute' => 'code',

                'actions' => [

                    'use_recovery_code' => [
                        'label' => 'Utiliser un code de récupération à la place',
                    ],

                ],

                'messages' => [

                    'invalid' => 'Le code que vous avez entré est invalide.',

                ],

            ],

            'recovery_code' => [

                'label' => 'Ou, entrez un code de récupération',

                'validation_attribute' => 'code de récupération',

                'messages' => [

                    'invalid' => 'Le code de récupération que vous avez entré est invalide.',

                ],

            ],

        ],

        'actions' => [

            'submit' => [
                'label' => 'Désactiver l\'application d\'authentification',
            ],

        ],

    ],

    'notifications' => [

        'disabled' => [
            'title' => 'L\'application d\'authentification a été désactivée',
        ],

    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'modal' => [
        'form' => [
            'code' => [
                'messages' => [
                    'rate_limited' => 'Trop de tentatives. Réessayez plus tard.',
                ],
            ],
            'recovery_code' => [
                'messages' => [
                    'rate_limited' => 'Trop de tentatives. Réessayez plus tard.',
                ],
            ],
        ],
    ],
]);
