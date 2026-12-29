<?php

$translations = [

    'notifications' => [

        'verified' => [
            'title' => 'Email address changed',
            'body' => 'Your email address has been successfully changed to :email.',
        ],

    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'notifications' => [
        'unavailable' => [
            'title' => 'Cette adresse e-mail n\'est plus disponible.',
            'body' => 'Un autre compte l\'a prise pendant que votre lien de vérification était en attente.',
        ],
    ],
]);
