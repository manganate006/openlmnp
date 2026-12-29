<?php

$translations = [

    'direction' => 'ltr',

    'skip_to_content' => [
        'label' => 'Aller au contenu',
    ],

    'actions' => [

        'billing' => [
            'label' => "Gérer l'abonnement",
        ],

        'logout' => [
            'label' => 'Déconnexion',
        ],

        'open_database_notifications' => [
            'label' => 'Ouvrir les notifications',
        ],

        'open_user_menu' => [
            'label' => 'Menu utilisateur',
        ],

        'sidebar' => [

            'collapse' => [
                'label' => 'Réduire la barre latérale',
            ],

            'expand' => [
                'label' => 'Agrandir la barre latérale',
            ],

        ],

        'theme_switcher' => [

            'dark' => [
                'label' => 'Activer le mode sombre',
            ],

            'light' => [
                'label' => 'Désactiver le mode sombre',
            ],

            'system' => [
                'label' => 'Activer le thème système',
            ],

        ],

    ],

    'avatar' => [
        'alt' => 'Avatar de :name',
    ],

    'logo' => [
        'alt' => 'Logo de :name',
    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'actions' => [
        'open_database_notifications' => [
            'label_with_unread_count' => '{1} Notifications, :count non lue|[2,*] Notifications, :count non lues',
        ],
        'theme_switcher' => [
            'label' => 'Thème',
        ],
    ],
    'navigation' => [
        'label' => 'Navigation latérale',
    ],
    'topbar' => [
        'label' => 'Barre supérieure',
    ],
    'tenant_menu' => [
        'search_field' => [
            'label' => 'Rechercher un espace',
            'placeholder' => 'Rechercher',
        ],
    ],
]);
