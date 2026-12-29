<?php

// Filament 5.7 ne traduit pas toutes ses clés en français. Avec APP_FALLBACK_LOCALE=fr (la
// bêta et la production), une clé absente s'affiche brute : « filament-tables::table.result_count »
// sous la liste des exercices, « filament-panels::layout.skip_to_content.label » en tête de
// chaque page (recette de la bêta v3, 29/12/2026). Les compléments vivent dans
// lang/vendor/<paquet>/fr/ ; ce test compare chaque fichier anglais de Filament à ce que le
// français donne une fois la surcharge fusionnée, et cite les clés qui manquent après une
// mise à jour de Filament.
it('traduit en français chaque clé que Filament livre en anglais', function () {
    $packages = [
        'filament-panels' => 'filament/filament', 'filament-tables' => 'filament/tables',
        'filament-forms' => 'filament/forms', 'filament-actions' => 'filament/actions',
        'filament-schemas' => 'filament/schemas', 'filament-notifications' => 'filament/notifications',
        'filament-infolists' => 'filament/infolists', 'filament' => 'filament/support',
        'filament-query-builder' => 'filament/query-builder', 'filament-widgets' => 'filament/widgets',
    ];

    $flatten = function (array $lines, string $prefix = '') use (&$flatten): array {
        $out = [];
        foreach ($lines as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            $out += is_array($value) ? $flatten($value, $path) : [$path => true];
        }

        return $out;
    };

    $missing = [];
    foreach ($packages as $namespace => $package) {
        $english = base_path("vendor/{$package}/resources/lang/en");
        if (! is_dir($english)) {
            continue;
        }

        foreach (\Illuminate\Support\Facades\File::allFiles($english) as $file) {
            $group = substr($file->getRelativePathname(), 0, -4);
            $vendorFr = base_path("vendor/{$package}/resources/lang/fr/{$group}.php");
            $override = lang_path("vendor/{$namespace}/fr/{$group}.php");
            $french = array_replace_recursive(
                is_file($vendorFr) ? require $vendorFr : [],
                is_file($override) ? require $override : [],
            );

            foreach (array_keys(array_diff_key($flatten(require $file->getPathname()), $flatten($french))) as $key) {
                $missing[] = "{$namespace}::{$group}.{$key}";
            }
        }
    }

    expect($missing)->toBe([]);
});

it('compte les résultats d\'une liste en français, même sans repli sur l\'anglais', function () {
    app('translator')->setFallback('fr');

    expect(trans_choice('filament-tables::table.result_count', 1, ['count' => 1]))->toBe('1 résultat')
        ->and(trans_choice('filament-tables::table.result_count', 3, ['count' => 3]))->toBe('3 résultats')
        ->and(__('filament-panels::layout.skip_to_content.label'))->toBe('Aller au contenu');
});
