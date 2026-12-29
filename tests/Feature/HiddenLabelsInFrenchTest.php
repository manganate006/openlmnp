<?php

use Illuminate\Support\Facades\File;

// Un composant Filament à libellé masqué (`->hiddenLabel()`) garde un libellé lu par les
// lecteurs d'écran. Sans `->label()`, Filament le tire du NOM du champ : « Startup
// questionnaire », « Welcome text », « Start choice » étaient annoncés en anglais sur
// l'assistant de configuration (recette de la bêta v3, 29/12/2026, OP 3291).
it('donne un libellé français à chaque composant dont le libellé est masqué', function () {
    $offenders = [];

    foreach (File::allFiles(app_path('Filament')) as $file) {
        $source = $file->getContents();
        $offset = 0;

        while (($pos = strpos($source, '->hiddenLabel()', $offset)) !== false) {
            $offset = $pos + 1;
            $make = strrpos(substr($source, 0, $pos), '::make(');

            if ($make === false) {
                continue;
            }

            $chain = substr($source, $make, $pos - $make);

            if (! str_contains($chain, '->label(')) {
                preg_match("/::make\\(([^)]*)\\)/", $chain, $m);
                $offenders[] = $file->getRelativePathname() . ' ' . ($m[1] ?? '?');
            }
        }
    }

    expect($offenders)->toBe([]);
});
