<?php

// Notes de version lues dans le CHANGELOG.md livré avec l'application (issue #30) : c'est ce
// qui permet à une instance sans accès à Internet d'afficher les nouveautés de sa version.

use App\Services\LocalChangelog;
use App\Services\UpdateService;

beforeEach(fn () => LocalChangelog::flush());

function changelogFixture(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'changelog');
    file_put_contents($path, $content);

    return $path;
}

function sampleChangelog(): string
{
    return <<<'MD'
# Changelog

Introduction.

## [Unreleased]

- Pas encore livré

## [1.10.0] - 2026-03-01

### Ajouté

- **Une nouveauté** visible

### Interne

- Une note de développeur

### Corrigé

- Un correctif visible

## [1.2.0-beta.1] - 2026-01-15

### Ajouté

- Pré-version

## [1.2.0] - 2026-02-01

### Grand chantier

#### Nouveautés

- Nouveauté imbriquée

#### Interne

- Outillage imbriqué

#### Corrections

- Correction imbriquée

### Technique

- Laravel et compagnie

## [1.1.0] - 2026-01-01

- Version sans sous-section

[1.1.0]: https://example.com/compare
MD;
}

it('splits the changelog into releases shaped like the github ones, newest first', function () {
    $releases = (new LocalChangelog(changelogFixture(sampleChangelog())))->releases();

    // Tri par numéro, pas par position : la pré-version consignée après la 1.2.0 passe
    // derrière elle, et la 1.10.0 devant la 1.2.0 (comparaison de versions, pas de chaînes).
    expect(array_column($releases, 'version'))->toBe(['1.10.0', '1.2.0', '1.2.0-beta.1', '1.1.0'])
        ->and(array_keys($releases[0]))->toBe(['version', 'name', 'published_at', 'changelog'])
        ->and($releases[0]['published_at'])->toBe('2026-03-01')
        ->and($releases[0]['name'])->toBe('')
        ->and($releases[3]['changelog'])->toBe('- Version sans sous-section');
});

it('ignores the unreleased section', function () {
    $releases = (new LocalChangelog(changelogFixture(sampleChangelog())))->releases(publicOnly: false);

    expect(array_column($releases, 'version'))->not->toContain('Unreleased')
        ->and(implode("\n", array_column($releases, 'changelog')))->not->toContain('Pas encore livré');
});

it('drops the internal and technical subsections from the public notes, at any level', function () {
    $releases = (new LocalChangelog(changelogFixture(sampleChangelog())))->releases();
    $byVersion = array_column($releases, 'changelog', 'version');

    expect($byVersion['1.10.0'])->toContain('Une nouveauté')
        ->and($byVersion['1.10.0'])->toContain('Un correctif visible')
        ->and($byVersion['1.10.0'])->not->toContain('Interne')
        ->and($byVersion['1.10.0'])->not->toContain('Une note de développeur')
        // `####` dans un `###` : seule la sous-section interne part, la suite reste.
        ->and($byVersion['1.2.0'])->toContain('Nouveauté imbriquée')
        ->and($byVersion['1.2.0'])->toContain('Correction imbriquée')
        ->and($byVersion['1.2.0'])->not->toContain('Outillage imbriqué')
        ->and($byVersion['1.2.0'])->not->toContain('Laravel et compagnie');
});

it('keeps everything when asked for the full notes', function () {
    $releases = (new LocalChangelog(changelogFixture(sampleChangelog())))->releases(publicOnly: false);
    $byVersion = array_column($releases, 'changelog', 'version');

    expect($byVersion['1.10.0'])->toContain('Une note de développeur')
        ->and($byVersion['1.2.0'])->toContain('Laravel et compagnie');
});

it('does not swallow the link definitions at the end of the file', function () {
    $releases = (new LocalChangelog(changelogFixture(sampleChangelog())))->releases();

    expect(implode("\n", array_column($releases, 'changelog')))->not->toContain('example.com/compare');
});

it('selects the versions between the last one seen and the installed one', function () {
    $changelog = new LocalChangelog(changelogFixture(sampleChangelog()));

    expect(array_column($changelog->between('1.1.0', '1.2.0'), 'version'))->toBe(['1.2.0', '1.2.0-beta.1'])
        ->and(array_column($changelog->between('1.2.0', '1.10.0'), 'version'))->toBe(['1.10.0'])
        ->and($changelog->between('1.10.0', '1.10.0'))->toBe([]);
});

it('returns nothing when the file is missing', function () {
    expect((new LocalChangelog('/nonexistent/CHANGELOG.md'))->releases())->toBe([])
        ->and((new LocalChangelog('/nonexistent/CHANGELOG.md'))->between('0.0.0', '9.9.9'))->toBe([]);
});

it('reads the file again once it has been replaced', function () {
    $path = changelogFixture("## [1.0.0] - 2026-01-01\n\n- Première\n");
    expect(array_column((new LocalChangelog($path))->releases(), 'version'))->toBe(['1.0.0']);

    file_put_contents($path, "## [1.1.0] - 2026-02-01\n\n- Seconde, plus longue\n\n## [1.0.0] - 2026-01-01\n\n- Première\n");
    touch($path, time() + 5);
    clearstatcache();

    expect(array_column((new LocalChangelog($path))->releases(), 'version'))->toBe(['1.1.0', '1.0.0']);
});

// -----------------------------------------------------------------------------------------
// Le vrai fichier
// -----------------------------------------------------------------------------------------

it('parses the real changelog, installed version included', function () {
    $releases = (new LocalChangelog())->releases();
    $versions = array_column($releases, 'version');

    expect(count($releases))->toBeGreaterThan(10)
        ->and($versions)->toContain((new UpdateService())->getCurrentVersion())
        ->and($versions)->not->toContain('Unreleased');

    foreach ($releases as $release) {
        expect($release['version'])->toMatch('/^\d+\.\d+\.\d+/')
            ->and($release['published_at'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
            ->and($release['changelog'])->not->toMatch('/^#{3,4}\s+(Interne|Technique)\s*$/m');
    }
});

it('ships the changelog in the release archive', function () {
    // `export-ignore` retirait CHANGELOG.md de `git archive`, donc de l'archive de release,
    // du tarball de mise à jour en place et de l'installation community-scripts : les notes
    // locales n'auraient existé que dans l'image Docker.
    $attributes = file_get_contents(base_path('.gitattributes'));

    expect($attributes)->not->toMatch('/^\/?CHANGELOG\.md\s+.*export-ignore/m');
});
