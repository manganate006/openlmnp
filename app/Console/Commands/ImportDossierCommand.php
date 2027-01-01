<?php

namespace App\Console\Commands;

use App\Models\FiscalYear;
use App\Models\User;
use App\Services\Csv\DossierArchive;
use Illuminate\Console\Command;

/**
 * Relit une archive produite par `openlmnp:export-dossier`.
 *
 * Deux garde-fous, et ils ne sont pas décoratifs :
 *   - `schema_version` : une archive produite par une version plus récente est REFUSÉE,
 *     jamais relue « au mieux » ;
 *   - contrôle d'appartenance : l'archive porte l'e-mail de son propriétaire, et importer
 *     dans un autre compte demande un `--force` explicite.
 *
 * L'import est ADDITIF : il ne remplace rien. Rejouer deux fois la même archive crée deux
 * fois les biens — un dédoublonnage silencieux serait pire, il déciderait à la place de
 * l'utilisateur de ce qui est « le même » bien. Depuis le format 11, une archive qui porte
 * des exercices est refusée si le compte en a déjà un de la même année.
 */
class ImportDossierCommand extends Command
{
    protected $signature = 'openlmnp:import-dossier
                            {email : Compte de destination}
                            {file : Fichier JSON produit par openlmnp:export-dossier}
                            {--documents= : Dossier « documents » produit par l\'export}
                            {--sans-documents : Importer sans les justificatifs que l\'archive annonce}
                            {--force : Importer même si l\'archive appartient à un autre compte}
                            {--dry-run : Contrôler l\'archive sans rien écrire}';

    protected $description = 'Importe un dossier complet depuis une archive JSON versionnée';

    public function handle(DossierArchive $archive): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error("Aucun compte pour {$this->argument('email')}.");

            return self::FAILURE;
        }

        $file = $this->argument('file');

        if (! is_file($file)) {
            $this->error("Fichier introuvable : {$file}");

            return self::FAILURE;
        }

        $payload = json_decode((string) file_get_contents($file), true);

        if (! is_array($payload)) {
            $this->error('Archive illisible : le fichier n\'est pas du JSON valide.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            return $this->report($archive, $payload, $user);
        }

        try {
            $counts = $archive->import($user, $payload, (bool) $this->option('force'),
                $this->option('documents') ?: null, (bool) $this->option('sans-documents'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Dossier importé dans le compte {$user->email}.");
        $this->table(
            ['Biens', 'Composants', 'Travaux', 'Mobilier', 'Baux', 'Recettes', 'Charges', 'Emprunts', 'Exercices', 'Justificatifs'],
            [array_values($counts)],
        );

        $files = DossierArchive::announcedFiles($payload);

        if ($this->option('sans-documents') && $files['available'] > 0) {
            $this->warn("{$files['available']} fichier(s) annoncé(s) par l'archive, non importé(s) à votre demande.");
        }

        if ($files['missing'] > 0) {
            $this->warn("{$files['missing']} fichier(s) manquai(en)t déjà à l'export, non repris.");
        }

        $this->newLine();
        $this->reportFiscalYears($archive, $user->refresh(), $payload);

        return self::SUCCESS;
    }

    /** Les exercices arrivent tels quels : dire si un recalcul donnerait autre chose ici. */
    private function reportFiscalYears(DossierArchive $archive, User $user, array $payload): void
    {
        if (! isset($payload['fiscal_years'])) {
            $this->line('  Cette archive vient d\'une version antérieure à la 2.7.2 : elle ne contient ni les');
            $this->line('  exercices, ni les indivisaires, ni les justificatifs. Recréez les exercices depuis');
            $this->line('  l\'application, ou refaites l\'export avec une version à jour.');

            return;
        }

        $differences = $archive->differences($user, $payload);

        if ($differences === []) {
            $this->info('Contrôle : le recalcul des exercices donne ici le même résultat que sur l\'installation d\'origine.');

            return;
        }

        $this->warn('Contrôle : un recalcul donne ici un autre résultat que sur l\'installation d\'origine. Rien n\'a été modifié.');
        $this->table(['Exercice', 'Montant', 'À l\'origine', 'Ici'], array_map(fn (array $row) => [
            $row['year'],
            $row['column'],
            is_array($row['source']) ? json_encode($row['source']) : $row['source'],
            is_array($row['here']) ? json_encode($row['here']) : $row['here'],
        ], $differences));
    }

    /** Contrôle sans écriture : version, propriétaire, volumétrie. */
    private function report(DossierArchive $archive, array $payload, User $user): int
    {
        $version = $payload['schema_version'] ?? null;
        $owner = $payload['owner']['email'] ?? '(non renseigné)';

        $this->table(['Champ', 'Valeur'], [
            ['Version du format', $version ?? '(absente)'],
            ['Version lisible ici', DossierArchive::SCHEMA_VERSION],
            ['Propriétaire de l\'archive', $owner],
            ['Compte de destination', $user->email],
            ['Exportée le', $payload['exported_at'] ?? '(inconnu)'],
            ['Biens', count($payload['properties'] ?? [])],
            ['Exercices', implode(', ', array_map(
                fn (array $row) => $row['year'] . ($row['status'] === FiscalYear::STATUS_CLOSED ? ' (clôturé)' : ' (brouillon)'),
                $payload['fiscal_years'] ?? [],
            )) ?: 'aucun'],
            ['Indivisaires', count($payload['profile']['co_owners'] ?? [])],
            ['Justificatifs et photos', DossierArchive::announcedFiles($payload)['available']],
        ]);

        if (! is_int($version) || $version > DossierArchive::SCHEMA_VERSION) {
            $this->error('Cette archive ne peut pas être relue par cette version d\'OpenLMNP.');

            return self::FAILURE;
        }

        if ($owner !== $user->email) {
            $this->warn('L\'archive appartient à un autre compte : --force sera exigé.');
        }

        try {
            $archive->assertCompatible($user, $payload);
            $this->option('documents') && $archive->assertFiles($payload, $this->option('documents'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Archive lisible. Relancez sans --dry-run pour importer.');

        return self::SUCCESS;
    }
}
