<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Csv\DossierArchive;
use App\Services\Csv\DossierFiles;
use Illuminate\Console\Command;

/**
 * Exporte le dossier complet d'un utilisateur : JSON versionné + justificatifs.
 *
 * Répond à la migration auto-hébergé ↔ cloud, et à une promesse plus large : sur un
 * logiciel AGPL, pouvoir partir avec ses données n'est pas un argument commercial, c'est
 * la condition de la confiance. Encore faut-il que ce soit outillé plutôt que documenté.
 */
class ExportDossierCommand extends Command
{
    protected $signature = 'openlmnp:export-dossier
                            {email : Adresse e-mail du compte à exporter}
                            {--output= : Chemin du fichier JSON (défaut : storage/app/private/exports/)}
                            {--documents : Copie aussi les justificatifs à côté du JSON}';

    protected $description = 'Exporte le dossier complet d\'un utilisateur (JSON versionné + justificatifs)';

    public function handle(DossierArchive $archive, DossierFiles $files): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error("Aucun compte pour {$this->argument('email')}.");

            return self::FAILURE;
        }

        $payload = $archive->export($user, $files);

        // Un fichier chiffré par le coffre-fort ne se relit qu'avec la phrase de passe, que
        // l'autre installation n'aura pas : l'exporter donnerait des pièces illisibles.
        if ($this->option('documents') && $files->encrypted() !== []) {
            $this->error(count($files->encrypted()) . ' justificatif(s) chiffré(s) par le coffre-fort : désactivez-le d\'abord');
            $this->line('  (menu « Coffre-fort », puis « Désactiver »), relancez l\'export, et réactivez-le après l\'import.');

            return self::FAILURE;
        }

        $path = $this->option('output')
            ?: storage_path('app/private/exports/dossier-' . $user->id . '-' . now()->format('Ymd-His') . '/dossier.json');

        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            $this->error("Impossible de créer le dossier {$directory}.");

            return self::FAILURE;
        }

        // JSON_UNESCAPED_UNICODE : sans lui les accents partent en é et l'archive
        // devient illisible pour un humain, ce qui est la moitié de son intérêt.
        file_put_contents($path, json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));

        $counts = [];
        foreach ($payload['properties'] as $property) {
            foreach (['components', 'works', 'furniture', 'leases', 'incomes', 'expenses', 'loans'] as $key) {
                $counts[$key] = ($counts[$key] ?? 0) + count($property[$key]);
            }
        }

        $this->info("Dossier exporté : {$path}");
        $this->table(
            ['Biens', 'Composants', 'Travaux', 'Mobilier', 'Baux', 'Recettes', 'Charges', 'Emprunts', 'Exercices', 'Justificatifs'],
            [[
                count($payload['properties']),
                $counts['components'] ?? 0,
                $counts['works'] ?? 0,
                $counts['furniture'] ?? 0,
                $counts['leases'] ?? 0,
                $counts['incomes'] ?? 0,
                $counts['expenses'] ?? 0,
                $counts['loans'] ?? 0,
                count($payload['fiscal_years']),
                count($payload['documents']),
            ]],
        );

        if ($this->option('documents')) {
            if (! $this->copyFiles($files, $directory . '/documents')) {
                return self::FAILURE;
            }
        } elseif (DossierArchive::announcedFiles($payload) !== ['available' => 0, 'missing' => 0]) {
            $this->warn('Les justificatifs ne sont pas copiés : ajoutez --documents pour les emporter.');
        }

        foreach ($files->missing() as $path) {
            $this->warn("  justificatif introuvable ou hors du dossier du compte, non repris : {$path}");
        }

        $this->newLine();
        $this->line('  Ne sont PAS exportés : mot de passe, jetons, clé d\'IA, badges et accès des');
        $this->line('  autres indivisaires. Le fichier contient votre comptabilité et l\'identité des');
        $this->line('  indivisaires : ne l\'envoyez pas par e-mail.');

        return self::SUCCESS;
    }

    private function copyFiles(DossierFiles $files, string $target): bool
    {
        // Un dossier déjà rempli mélangerait les pièces de deux exports.
        if (is_dir($target) && (glob($target . '/*') ?: []) !== []) {
            $this->error("Le dossier {$target} n'est pas vide. Choisissez un autre emplacement avec --output.");

            return false;
        }

        if (! is_dir($target) && ! mkdir($target, 0775, true) && ! is_dir($target)) {
            $this->error("Impossible de créer le dossier {$target}.");

            return false;
        }

        foreach ($files->files() as $name => $source) {
            if (! @copy($source, $target . '/' . $name)) {
                $this->error("Copie impossible : {$name}");

                return false;
            }
        }

        $this->info(count($files->files()) . " fichier(s) copié(s) dans {$target}/.");

        return true;
    }
}
