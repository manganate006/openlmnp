<?php

namespace App\Services;

/**
 * Notes de version lues dans le `CHANGELOG.md` livré avec l'application.
 *
 * Jusqu'ici, les notes ne venaient que des releases GitHub : une instance auto-hébergée
 * sans accès à Internet (ou avec `UPDATE_CHECK_ENABLED=false`) n'en voyait aucune, pas même
 * celles de la version qu'elle fait tourner (issue #30). Le fichier est désormais embarqué
 * partout (archive de release, mise à jour en place, image Docker) : `.gitattributes` ne
 * l'exclut plus de `git archive`.
 *
 * Chaque section renvoyée a la MÊME forme qu'une release de
 * {@see UpdateService::getChangelog()} (`version`, `name`, `published_at`, `changelog`),
 * pour que le partial `version-changelog` l'affiche sans distinction d'origine.
 *
 * Aucun appel réseau, aucune écriture : un fichier absent ou illisible donne `[]`.
 */
class LocalChangelog
{
    /**
     * Sous-sections retirées des notes « publiques » : elles s'adressent aux développeurs
     * du projet (tests, outillage, CI), pas à la personne qui utilise le logiciel.
     */
    public const PRIVATE_SECTIONS = ['Interne', 'Technique'];

    /**
     * Découpe déjà faite pendant cette requête, indexée par chemin, date de modification
     * et taille du fichier : un fichier remplacé par une mise à jour est relu.
     *
     * @var array<string, list<array{version: string, name: string, published_at: ?string, changelog: string}>>
     */
    private static array $memo = [];

    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? base_path('CHANGELOG.md');
    }

    /**
     * Toutes les versions du fichier, de la plus récente à la plus ancienne.
     *
     * `[Unreleased]` est ignorée : ce sont des notes de travail, pas une version livrée.
     *
     * @param  bool  $publicOnly  retire les sous-sections « Interne » et « Technique »
     * @return list<array{version: string, name: string, published_at: ?string, changelog: string}>
     */
    public function releases(bool $publicOnly = true): array
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            return [];
        }

        $key = $this->path.'|'.@filemtime($this->path).'|'.@filesize($this->path).'|'.($publicOnly ? 'public' : 'all');

        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }

        $content = @file_get_contents($this->path);

        if ($content === false) {
            return [];
        }

        return self::$memo[$key] = $this->parse($content, $publicOnly);
    }

    /**
     * Versions strictement postérieures à `$after` et au plus égales à `$upTo`, de la plus
     * récente à la plus ancienne. C'est ce qu'il faut montrer à qui a vu `$after` en dernier
     * et tourne aujourd'hui sur `$upTo`.
     *
     * @return list<array{version: string, name: string, published_at: ?string, changelog: string}>
     */
    public function between(string $after, string $upTo, bool $publicOnly = true): array
    {
        return array_values(array_filter(
            $this->releases($publicOnly),
            fn (array $release) => version_compare($release['version'], $after, '>')
                && version_compare($release['version'], $upTo, '<='),
        ));
    }

    /** Vide la mémoire de requête (tests). */
    public static function flush(): void
    {
        self::$memo = [];
    }

    /**
     * @return list<array{version: string, name: string, published_at: ?string, changelog: string}>
     */
    private function parse(string $content, bool $publicOnly): array
    {
        $lines = preg_split('/\R/', $content) ?: [];
        $sections = [];
        $current = null;

        foreach ($lines as $line) {
            if (preg_match('/^##\s+\[([^\]]+)\](?:\s*-\s*(\d{4}-\d{2}-\d{2}))?/', $line, $m)) {
                if ($current !== null) {
                    $sections[] = $current;
                }

                $current = [
                    'version' => ltrim(trim($m[1]), 'v'),
                    'published_at' => $m[2] ?? null,
                    'lines' => [],
                ];

                continue;
            }

            // Tout autre titre de niveau 2 (ou les définitions de liens en fin de fichier,
            // `[1.0.0]: https://…`) ferme la section en cours.
            if (preg_match('/^##\s/', $line) || preg_match('/^\[[^\]]+\]:\s/', $line)) {
                if ($current !== null) {
                    $sections[] = $current;
                }
                $current = null;

                continue;
            }

            if ($current !== null) {
                $current['lines'][] = $line;
            }
        }

        if ($current !== null) {
            $sections[] = $current;
        }

        $releases = [];

        foreach ($sections as $section) {
            // `[Unreleased]` et tout ce qui ne ressemble pas à un numéro de version.
            if (! preg_match('/^\d+\.\d+/', $section['version'])) {
                continue;
            }

            $lines = $publicOnly ? $this->withoutPrivateSections($section['lines']) : $section['lines'];

            $releases[] = [
                'version' => $section['version'],
                'name' => '',
                'published_at' => $section['published_at'] ?: null,
                'changelog' => trim(implode("\n", $lines)),
            ];
        }

        // Ordre décroissant par numéro, et non par position dans le fichier : une
        // pré-version consignée après sa version finale ne doit pas passer devant elle.
        usort($releases, fn (array $a, array $b) => version_compare($b['version'], $a['version']));

        return $releases;
    }

    /**
     * Retire chaque sous-section « Interne » ou « Technique », quel que soit son niveau
     * (`###` dans la plupart des versions, `####` dans la 2.0.0), jusqu'au titre suivant de
     * niveau égal ou supérieur.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function withoutPrivateSections(array $lines): array
    {
        $kept = [];
        $skipLevel = null;
        $inFence = false;
        $private = implode('|', array_map(fn ($s) => preg_quote($s, '/'), self::PRIVATE_SECTIONS));

        foreach ($lines as $line) {
            if (preg_match('/^\s*```/', $line)) {
                $inFence = ! $inFence;
            }

            if (! $inFence && preg_match('/^(#{3,6})\s+(.*)$/', $line, $m)) {
                $level = strlen($m[1]);

                if ($skipLevel !== null && $level <= $skipLevel) {
                    $skipLevel = null;
                }

                if ($skipLevel === null && preg_match('/^('.$private.')\b/iu', trim($m[2]))) {
                    $skipLevel = $level;

                    continue;
                }
            }

            if ($skipLevel === null) {
                $kept[] = $line;
            }
        }

        return $kept;
    }
}
