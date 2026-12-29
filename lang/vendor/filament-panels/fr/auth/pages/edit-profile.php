<?php

$translations = [

    'label' => 'Profil',

    'form' => [

        'email' => [
            'label' => 'Adresse Email',
        ],

        'name' => [
            'label' => 'Nom',
        ],

        'password' => [
            'label' => 'Nouveau mot de passe',
            'validation_attribute' => 'mot de passe',
        ],

        'password_confirmation' => [
            'label' => 'Confirmer le nouveau mot de passe',
            'validation_attribute' => 'confirmation du nouveau mot de passe',
        ],

        'current_password' => [
            'label' => 'Mot de passe actuel',
            'below_content' => 'Pour des raisons de sécurité, veuillez confirmer votre mot de passe pour continuer.',
            'validation_attribute' => 'mot de passe actuel',
        ],

        'actions' => [

            'save' => [
                'label' => 'Sauvegarder les modifications',
            ],

        ],

    ],

    'multi_factor_authentication' => [
        'label' => 'Authentification à deux facteurs (2FA)',
    ],

    'notifications' => [

        'email_change_verification_sent' => [
            'title' => 'Demande de modification de l\'adresse email envoyée',
            'body' => 'Une demande de modification de votre adresse email a été envoyée à :email. Veuillez vérifier votre email pour vérifier la modification.',
        ],

        'saved' => [
            'title' => 'Sauvegardé',
        ],

    ],

    'actions' => [

        'cancel' => [
            'label' => 'Annuler',
        ],

    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'notifications' => [
        'throttled' => [
            'title' => 'Trop de demandes. Réessayez dans :seconds secondes.',
            'body' => 'Réessayez dans :seconds secondes.',
        ],
    ],
]);
