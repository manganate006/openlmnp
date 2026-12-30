<?php

use App\Filament\Widgets\BadgesWidget;
use App\Models\User;
use Symfony\Component\Finder\Finder;

/**
 * Accents des textes affichés (OP #3291, étape 28). « Completude », « Fev » et « Aou » étaient
 * restés sur le tableau de bord, et une vingtaine de libellés sur les statistiques et la TVA.
 *
 * La liste ne contient que des formes qui n'existent PAS en français sans accent : elle ne
 * peut donc pas signaler un mot juste. « Dec » et « Aout » ne sont cherchés que dans les
 * chaînes PHP, jamais dans des identifiants.
 */
const UNACCENTED_MONTHS = ['Fev', 'Fevrier', 'fevrier', 'Aou', 'Aout', 'aout', 'Dec', 'Decembre', 'decembre'];

const UNACCENTED_WORDS = [
    'completude', 'derniere', 'premiere', 'categorie', 'categories', 'repartition', 'ecritures', 'cumules', 'differes',
    'annees', 'annee', 'periode', 'echeance', 'collectee', 'collectees', 'encaisses', 'enregistres', 'generes',
    'numero', 'duree', 'libelle', 'societe', 'francais', 'interets', 'cloture', 'clotures', 'benefice', 'deja', 'etape',
    'credit', 'proprietaire', 'propriete', 'resultat', 'depenses', 'specifique', 'evaluation', 'fevrier', 'aout', 'decembre',
];

/** Texte visible d'une vue : sans commentaire, style, script, directive, expression ni balise. */
function visibleBladeText(string $source): string
{
    $source = preg_replace('#\{\{--.*?--\}\}|<!--.*?-->|/\*.*?\*/#s', ' ', $source);
    $source = preg_replace('#<(style|script)\b.*?</\1>|@php\b.*?@endphp|\{\{.*?\}\}|\{!!.*?!!\}#s', ' ', $source);
    $source = preg_replace('/^\s*@.*$/m', ' ', $source);

    return html_entity_decode(preg_replace('/<[^>]*>/s', ' ', $source));
}

it('n\'écrit aucun mois sans accent dans une chaîne de l\'application', function () {
    $pattern = '/([\'"])(' . implode('|', UNACCENTED_MONTHS) . ')\1/';
    $found = [];

    foreach (Finder::create()->files()->in([app_path(), resource_path('views'), config_path()])->name('*.php')->notName('welcome.blade.php') as $file) {
        if (preg_match_all($pattern, $file->getContents(), $matches)) {
            $found[] = $file->getRelativePathname() . ' : ' . implode(', ', $matches[2]);
        }
    }

    expect($found)->toBe([]);
});

it('n\'affiche aucun libellé sans accent dans une vue', function () {
    $pattern = '/(?<![\p{L}\d_\-\/.])(' . implode('|', UNACCENTED_WORDS) . ')(?![\p{L}\d_\-\/(=])/iu';
    $found = [];

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php')->notName('welcome.blade.php') as $file) {
        if (preg_match_all($pattern, visibleBladeText($file->getContents()), $matches)) {
            $found[] = $file->getRelativePathname() . ' : ' . implode(', ', $matches[1]);
        }
    }

    expect($found)->toBe([]);
});

it('nomme les douze mois du tableau de bord avec leurs accents', function () {
    $this->actingAs(User::factory()->create());

    expect((new BadgesWidget)->getData()['months'])
        ->toBe(['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc']);
});
