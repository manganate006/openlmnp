<?php

$translations = [

    'distinct' => [
        'must_be_selected' => 'Au moins un champ :attribute doit être sélectionné.',
        'only_one_must_be_selected' => 'Seulement un champ :attribute doit être sélectionné.',
    ],

];

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.
return array_replace_recursive($translations, [
    'tampered_file_path' => 'Le champ :attribute contient un chemin de fichier non autorisé.',
]);
