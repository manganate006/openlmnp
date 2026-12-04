<?php

// Affichage mobile du panel : gardes statiques (OP #1251 à #1256, décembre 2026).
//
// L'audit de septembre 2026 (`_admin/todo/TODO-MOBILE-PWA-CLAUDE.md`, § 2) avait compté
// 19 tableaux sur 28 qui débordaient ou étaient rognés, 73 colonnes Filament visibles sur
// un téléphone, des grilles à colonnes figées, 153 polices sous 13 px et des graphiques
// Chart.js sans conteneur dimensionné. Rien ne l'avait vu venir : chaque écran avait été
// conçu sur un bureau, et le défaut ne se voit qu'à 375 px.
//
// Ce que ce fichier verrouille, en lisant les vues (le rendu réel, lui, a été mesuré au
// navigateur : captures et script de mesure dans `_admin/captures/2026-12-04-mobile/`) :
//   1. tout `<table>` a pour parent direct un conteneur qui défile horizontalement ;
//   2. aucune police sous 12 px, hors quatre micro-libellés de grilles très denses ;
//   3. aucune grille à colonnes fixes sans `@media` qui la replie, aucun `minmax(Npx, …)`
//      sans `min(Npx, 100%)` ;
//   4. une table Filament n'affiche pas plus de quatre colonnes sous 640 px ;
//   5. tout canvas Chart.js est dans un conteneur `.olmnp-chart`.

/** @return list<string> */
function mobilePanelViews(): array
{
    $files = [];

    foreach (['filament', 'livewire', 'components', 'help'] as $dir) {
        $path = resource_path("views/{$dir}");

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);

    return $files;
}

/** Contenu d'une vue, commentaires Blade blanchis (les numéros de ligne sont conservés). */
function mobileViewSource(string $file): string
{
    return preg_replace_callback(
        '/\{\{--.*?--\}\}/s',
        fn (array $m) => preg_replace('/[^\n]/', ' ', $m[0]),
        file_get_contents($file),
    );
}

function mobileRelative(string $file): string
{
    return str_replace(resource_path('views').'/', '', $file);
}

/** @return list<string> contenu des blocs `<style>` d'une vue */
function mobileStyleBlocks(string $source): array
{
    preg_match_all('/<style[^>]*>(.*?)<\/style>/s', $source, $blocks);

    return $blocks[1];
}

it('gives every panel table a horizontally scrolling parent', function () {
    $files = mobilePanelViews();

    // Classes dont une règle CSS fait défiler (pool global : `.olmnp-scroll-x` vit dans
    // filament/partials/responsive.blade.php).
    $scrolling = [];
    foreach ($files as $file) {
        foreach (mobileStyleBlocks(file_get_contents($file)) as $css) {
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
            foreach ($rules as [, $selector, $body]) {
                if (preg_match('/overflow(-x|-y)?\s*:\s*(auto|scroll)/', $body)) {
                    preg_match_all('/\.([a-zA-Z][\w-]*)\s*$/m', str_replace(',', "\n", $selector), $classes);
                    foreach ($classes[1] as $class) {
                        $scrolling[$class] = true;
                    }
                }
            }
        }
    }

    expect($scrolling)->toHaveKey('olmnp-scroll-x');

    $offenders = [];
    $tables = 0;

    foreach ($files as $file) {
        $source = mobileViewSource($file);
        preg_match_all('/<table\b/', $source, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [, $offset]) {
            $tables++;
            preg_match_all('/<div\b[^>]*>|<\/div>/', substr($source, 0, $offset), $tags);

            $stack = [];
            foreach ($tags[0] as $tag) {
                $tag === '</div>' ? array_pop($stack) : $stack[] = $tag;
            }
            $parent = end($stack) ?: '';

            $ok = (bool) preg_match('/overflow(-x|-y)?\s*:\s*(auto|scroll)/', $parent);
            if (! $ok && preg_match('/class="([^"]*)"/', $parent, $class)) {
                foreach (preg_split('/\s+/', $class[1]) as $token) {
                    $ok = $ok || isset($scrolling[$token]);
                }
            }

            if (! $ok) {
                $offenders[] = mobileRelative($file).':'.(substr_count($source, "\n", 0, $offset) + 1);
            }
        }
    }

    expect($tables)->toBeGreaterThan(30)
        ->and($offenders)->toBe([], "Tableau sans parent qui défile (l'envelopper dans <div class=\"olmnp-scroll-x\">) :\n".implode("\n", $offenders));
});

it('never sets a panel font below 12 px, except four dense micro-labels', function () {
    // Micro-libellés tolérés : ils vivent dans des cellules de 21 à 36 px de large, et
    // 12 px y casseraient la grille. Plancher absolu : 9 px.
    $allowed = [
        'filament/widgets/expense-completion-grid.blade.php' => ['.cg-label'], // masqué sous 768 px
        'filament/widgets/badges-widget.blade.php' => ['.bw-hdot', '.bw-hmonth'], // 12 mois sur une ligne
        'filament/pages/teledeclaration.blade.php' => ['.td-section summary::before'], // glyphe ▶
    ];

    $offenders = [];

    foreach (mobilePanelViews() as $file) {
        $relative = mobileRelative($file);
        $source = mobileViewSource($file);

        preg_match_all('/font-size:\s*([\d.]+)(px|rem)/', $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($matches as $match) {
            $px = (float) $match[1][0] * ($match[2][0] === 'rem' ? 16 : 1);
            if ($px >= 12) {
                continue;
            }

            $offset = $match[0][1];
            $selector = trim(substr($source, strrpos(substr($source, 0, $offset), "\n") + 1, 80));
            $tolerated = false;
            foreach ($allowed[$relative] ?? [] as $prefix) {
                $tolerated = $tolerated || str_starts_with($selector, $prefix.' {');
            }

            if (! $tolerated || $px < 9) {
                $offenders[] = "{$relative}:".(substr_count($source, "\n", 0, $offset) + 1)." ({$px} px)";
            }
        }
    }

    expect($offenders)->toBe([], "Police trop petite pour un téléphone :\n".implode("\n", $offenders));
});

it('never fixes grid columns without a mobile fallback', function () {
    $offenders = [];

    foreach (mobilePanelViews() as $file) {
        $relative = mobileRelative($file);

        foreach (mobileStyleBlocks(mobileViewSource($file)) as $css) {
            // Règles de premier niveau (hors @media), et blocs @media à part.
            preg_match_all('/@media[^{]*\{((?:[^{}]*\{[^{}]*\})*[^{}]*)\}/', $css, $medias);
            $topLevel = str_replace($medias[0], '', $css);

            preg_match_all('/([^{}]+)\{([^{}]*grid-template-columns\s*:\s*([^;}]+)[^{}]*)\}/', $topLevel, $rules, PREG_SET_ORDER);

            foreach ($rules as [, $selector, , $columns]) {
                $selector = trim(preg_replace('/\/\*.*?\*\//s', '', $selector));
                $columns = trim($columns);

                // minmax(260px, 1fr) déborde dès que le conteneur passe sous 260 px.
                if (preg_match('/minmax\(\s*\d+px/', $columns)) {
                    $offenders[] = "{$relative} {$selector} : minmax sans min(…, 100%)";

                    continue;
                }

                if (str_contains($columns, 'auto-fit') || str_contains($columns, 'auto-fill')) {
                    continue;
                }

                // Nombre de colonnes figées : repeat(N, …) ou pistes énumérées.
                $repeat = [];
                $count = preg_match('/^repeat\(\s*(\d+)/', $columns, $repeat)
                    ? (int) $repeat[1]
                    : count(preg_split('/\s+(?![^(]*\))/', $columns));

                if ($count < 2) {
                    continue;
                }

                // Repli exigé : une règle @media du même fichier redéfinit les colonnes de
                // ce sélecteur (ou d'un de ses membres s'il en groupe plusieurs).
                $covered = false;
                foreach ($medias[0] as $media) {
                    foreach (array_map('trim', explode(',', $selector)) as $member) {
                        $covered = $covered || (str_contains($media, $member) && str_contains($media, 'grid-template-columns'));
                    }
                }

                // Pistes dont l'une est une icône ou une étiquette de taille fixe (28px 1fr) :
                // une seule colonne fluide, rien à replier.
                $fluid = $repeat !== []
                    ? (str_contains($columns, 'fr') ? $count : 0)
                    : preg_match_all('/(?<![\w.])(\d*\.?\d*fr|auto)\b/', $columns);
                if (! $covered && $fluid >= 2) {
                    $offenders[] = "{$relative} {$selector} : {$columns} sans @media";
                }
            }
        }
    }

    expect($offenders)->toBe([], "Grille figée sans repli mobile :\n".implode("\n", $offenders));
});

it('shows at most four Filament table columns on a phone', function () {
    $files = array_merge(
        glob(app_path('Filament/Resources/*/Tables/*Table.php')),
        glob(app_path('Filament/Resources/*/RelationManagers/*.php')),
    );

    $offenders = [];
    $checked = 0;

    foreach ($files as $file) {
        $source = file_get_contents($file);
        $chunks = preg_split('/(?=\b\w+Column::make\()/', $source);
        array_shift($chunks);

        if ($chunks === []) {
            continue;
        }

        $checked++;
        $onPhone = [];

        foreach ($chunks as $chunk) {
            // Le maillon s'arrête à la colonne suivante ; la dernière va jusqu'à la fin
            // du tableau `columns([...])`.
            $chunk = explode('])', $chunk)[0];
            preg_match('/make\(\'([^\']+)\'\)/', $chunk, $name);

            $hidden = preg_match("/->visibleFrom\('(sm|md|lg|xl|2xl)'\)/", $chunk)
                || str_contains($chunk, 'isToggledHiddenByDefault: true');

            if (! $hidden) {
                $onPhone[] = $name[1] ?? '?';
            }
        }

        if (count($onPhone) > 4) {
            $offenders[] = basename($file).' : '.implode(', ', $onPhone);
        }
    }

    expect($checked)->toBeGreaterThanOrEqual(10)
        ->and($offenders)->toBe([], "Trop de colonnes sur un téléphone (->visibleFrom('md') sur les secondaires) :\n".implode("\n", $offenders));
});

it('puts every Chart.js canvas in a sized responsive container', function () {
    $offenders = [];

    foreach (mobilePanelViews() as $file) {
        $source = mobileViewSource($file);
        preg_match_all('/<canvas\b/', $source, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [, $offset]) {
            $before = substr($source, max(0, $offset - 200), min(200, $offset));
            if (! preg_match('/<div class="olmnp-chart"[^>]*>\s*$/', $before)) {
                $offenders[] = mobileRelative($file).':'.(substr_count($source, "\n", 0, $offset) + 1);
            }
        }
    }

    expect($offenders)->toBe([], "Canvas hors de <div class=\"olmnp-chart\"> :\n".implode("\n", $offenders));
});

it('keeps every Chart.js internal font size readable on a phone', function () {
    // Les couleurs de séries Chart.js restent en JS (un canvas ne résout pas les
    // `var()`), mais rien n'empêche leurs TAILLES de police de suivre la même règle
    // que le CSS du panel : lisible sur un téléphone. `loan-detail.blade.php` les
    // avait à 9-10 px (OP #3040, suite de #1251-1256) — portées à 11-12 px.
    $offenders = [];

    foreach (mobilePanelViews() as $file) {
        $relative = mobileRelative($file);
        $source = mobileViewSource($file);

        preg_match_all('/font:\s*\{\s*size:\s*(\d+)/', $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($matches as $match) {
            $px = (int) $match[1][0];

            if ($px < 11) {
                $offset = $match[0][1];
                $offenders[] = "{$relative}:".(substr_count($source, "\n", 0, $offset) + 1)." ({$px} px)";
            }
        }
    }

    expect($offenders)->toBe([], "Police Chart.js trop petite pour un téléphone :\n".implode("\n", $offenders));
});

it('serves the shared mobile rules on every panel page', function () {
    $this->actingAs(\App\Models\User::factory()->create());

    $html = $this->get('/profile')->assertOk()->getContent();

    expect($html)->toContain('.olmnp-scroll-x { overflow-x: auto;')
        ->and($html)->toContain('.olmnp-chart { --olmnp-chart-h: 300px;')
        ->and($html)->toContain('@supports (-webkit-touch-callout: none)');
});
