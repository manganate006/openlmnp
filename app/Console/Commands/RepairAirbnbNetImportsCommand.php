<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AirbnbNetImportRepairService;
use Illuminate\Console\Command;

/**
 * Recettes Airbnb importées au montant net de la commission (versions antérieures à 2.7.1).
 *
 * L'export Airbnb « Historique des transactions » donne dans « Montant » ce qu'Airbnb verse,
 * commission déjà retirée. Jusqu'à la 2.7.0, l'import le prenait pour la recette brute et
 * enregistrait aussi la commission : elle était déduite deux fois. Détection et marge : voir
 * `AirbnbNetImportRepairService`.
 *
 * Convention maison : rapport par défaut, `--fix` pour écrire. Un exercice CLÔTURÉ n'est
 * jamais réécrit, même avec `--fix` : il porte une déclaration déposée, c'est au loueur de le
 * rouvrir s'il le juge utile. Le loueur peut aussi corriger lui-même ses brouillons depuis
 * l'encart affiché sur son tableau de bord et sur l'écran des recettes.
 */
class RepairAirbnbNetImportsCommand extends Command
{
    protected $signature = 'openlmnp:repair-airbnb-net-imports
                            {--fix : Corrige les recettes des exercices non clôturés (sinon simple rapport)}
                            {--user= : Limite le traitement à un utilisateur (id ou email)}';

    protected $description = 'Corrige les recettes Airbnb importées au montant net de la commission (avant 2.7.1)';

    public function handle(AirbnbNetImportRepairService $repair): int
    {
        $users = $this->targetUsers();

        if ($users->isEmpty()) {
            $this->error('Aucun utilisateur correspondant.');

            return self::FAILURE;
        }

        $fix = (bool) $this->option('fix');
        $affectedUsers = 0;
        $toFix = 0;
        $closedLeft = 0;
        $corrected = 0;

        foreach ($users as $user) {
            $summary = $repair->summary($user->id);

            if ($summary === []) {
                continue;
            }

            $affectedUsers++;
            $this->line("Utilisateur #{$user->id} ({$user->email})");

            foreach ($summary as $line) {
                $state = $line['closed'] ? 'clôturé, non modifié' : ($fix ? 'corrigé' : 'à corriger');
                $this->line(sprintf(
                    '      %d : %d recette(s), %s € → %s € (commissions %s €) — %s',
                    $line['year'],
                    $line['count'],
                    $this->euros($line['before']),
                    $this->euros($line['after']),
                    $this->euros($line['fees']),
                    $state,
                ));

                if ($line['closed']) {
                    $closedLeft += $line['count'];
                } else {
                    $toFix += $line['count'];
                }
            }

            if ($fix) {
                $corrected += $repair->repair($user->id)['corrected'];
            }
        }

        if ($affectedUsers === 0) {
            $this->info('Aucune recette Airbnb au montant net détectée.');

            return self::SUCCESS;
        }

        $this->newLine();

        if (! $fix) {
            $this->warn("{$toFix} recette(s) à corriger sur {$affectedUsers} compte(s). Relancer avec --fix pour écrire.");
        } else {
            $this->info("{$corrected} recette(s) corrigée(s) ; exercices en brouillon recalculés.");
        }

        if ($closedLeft > 0) {
            $this->line("{$closedLeft} recette(s) sur des exercices clôturés, jamais modifiées ici : le loueur voit un encart qui lui explique quoi faire.");
        }

        return self::SUCCESS;
    }

    private function euros(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ');
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function targetUsers()
    {
        $query = User::query();

        if ($target = $this->option('user')) {
            $query->when(
                is_numeric($target),
                fn ($q) => $q->whereKey($target),
                fn ($q) => $q->where('email', $target),
            );
        }

        return $query->orderBy('id')->get();
    }
}
