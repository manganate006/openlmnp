<?php

$translations = [

    'management_schema' => [

        'actions' => [

            'label' => 'Codes de vérification par email',

            'below_content' => 'Recevez un code temporaire à votre adresse email pour vérifier votre identité lors de la connexion.',

            'messages' => [
                'enabled' => 'Activé',
                'disabled' => 'Désactivé',
            ],

        ],

    ],

    'login_form' => [

        'label' => 'Envoyer un code à votre email',

        'code' => [

            'label' => 'Entrez le code à 6 chiffres que nous vous avons envoyé par email',

            'validation_attribute' => 'code',

            'actions' => [

                'resend' => [

                    'label' => 'Envoyer un nouveau code par email',

                    'notifications' => [

                        'resent' => [
                            'title' => 'Nous vous avons envoyé un nouveau code par email',
                        ],

                    ],

                ],

            ],

            'messages' => [

                'invalid' => 'Le code que vous avez entré est invalide.',

            ],

        ],

    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'login_form' => [
        'code' => [
            'actions' => [
                'resend' => [
                    'notifications' => [
                        'throttled' => [
                            'title' => 'Trop de demandes de renvoi. Patientez avant de demander un autre code.',
                        ],
                    ],
                ],
            ],
        ],
    ],
]);
