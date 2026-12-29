<?php

namespace App\Services;

use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recettes Airbnb importées au montant NET de la commission (défaut des versions
 * antérieures à 2.7.1), et leur correction.
 *
 * Le défaut : dans l'export Airbnb « Historique des transactions », la colonne « Montant »
 * est ce qu'Airbnb verse, commission déjà retirée. Jusqu'à la 2.7.0, l'import l'enregistrait
 * comme recette brute ET enregistrait la commission à part (`platform_fee`) : la commission
 * était déduite deux fois du résultat (`SUM(amount) - SUM(platform_fee)`). La correction
 * d'une recette touchée est exacte : recette = montant + commission, soit la colonne
 * « Revenus bruts » de l'export (à quelques centimes d'arrondi Airbnb près).
 *
 * Rien en base ne dit quel import a produit une recette : la détection lit le rapport entre
 * la commission et le montant. Airbnb prélève un pourcentage du BRUT (`self::RATES_PERMILLE`).
 * Une recette importée correctement porte donc commission ≈ taux × montant ; une recette au
 * montant net porte commission ≈ taux × (montant + commission), soit un rapport
 * commission / montant de 3,73 % au lieu de 3,6 %, ou de 22,85 % au lieu de 18,6 %.
 *
 * Marge (`self::TOLERANCE_CENTS`) : sur l'export réel qui a révélé le défaut (59 réservations,
 * 2023 à 2026), la commission s'écarte au plus de 1,8 centime de 3,6 % du brut. Une marge de
 * 3 centimes couvre cet arrondi. Une recette n'est retenue que si elle colle au montant net
 * ET pas au montant brut : l'écart entre les deux hypothèses vaut taux × commission, il
 * dépasse à coup sûr la double marge dès 1,67 € de commission à 3,6 %. En dessous (séjours
 * de quelques dizaines d'euros), une recette peut coller aux deux : elle n'est alors PAS
 * retenue, on préfère laisser quelques centimes de côté plutôt que corriger une recette juste.
 *
 * Pour limiter encore les faux positifs, seules les recettes qui ressemblent à une ligne
 * importée sont examinées : source Airbnb, loyer (pas un avantage en nature), commission
 * renseignée et code de réservation présent (une saisie manuelle n'en porte en général pas,
 * le jeu de démonstration non plus).
 *
 * Un exercice CLÔTURÉ n'est jamais réécrit : il porte une déclaration déposée. Ses recettes
 * sont signalées, et c'est au loueur de rouvrir l'exercice s'il le juge utile.
 */
class AirbnbNetImportRepairService
{
    /**
     * Commissions Airbnb connues, en pour mille du brut, TVA comprise : 3 % (frais partagés)
     * et 15,5 % (frais hôte seul), avec la TVA de 20 % qu'Airbnb facture sur sa commission.
     * Ce sont les deux taux relevés sur les comptes touchés. N'en ajouter un qu'avec un
     * échantillon réel : chaque taux élargit le champ des faux positifs possibles.
     */
    private const RATES_PERMILLE = [36, 186];

    /** Arrondi toléré sur la commission, en centimes (voir le commentaire de classe). */
    private const TOLERANCE_CENTS = 3;

    public function __construct(private readonly FiscalYearService $fiscalYears)
    {
    }

    /**
     * La recette porte-t-elle le montant net, commission déjà retirée ?
     */
    public static function isNetAmount(int $amount, int $fee): bool
    {
        if ($amount <= 0 || $fee <= 0) {
            return false;
        }

        $matchesNet = false;
        $matchesGross = false;

        foreach (self::RATES_PERMILLE as $rate) {
            // Calcul entier en millièmes de centime : |1000 × commission − taux × base| ≤ marge.
            $matchesNet = $matchesNet || abs(1000 * $fee - $rate * ($amount + $fee)) <= 1000 * self::TOLERANCE_CENTS;
            $matchesGross = $matchesGross || abs(1000 * $fee - $rate * $amount) <= 1000 * self::TOLERANCE_CENTS;
        }

        return $matchesNet && ! $matchesGross;
    }

    /**
     * Recettes touchées d'un compte, toutes années confondues.
     *
     * @return Collection<int, Income>
     */
    public function affectedIncomes(int $userId): Collection
    {
        $propertyIds = Property::withoutGlobalScopes()->where('user_id', $userId)->pluck('id');

        if ($propertyIds->isEmpty()) {
            return collect();
        }

        return Income::withoutGlobalScopes()
            ->whereIn('property_id', $propertyIds)
            ->where('source', Income::SOURCE_AIRBNB)
            ->where('nature', '!=', Income::NATURE_PRIVATE_USE)
            ->where('platform_fee', '>', 0)
            ->where('amount', '>', 0)
            ->whereNotNull('reservation_ref')
            ->where('reservation_ref', '!=', '')
            ->orderBy('income_date')
            ->get()
            ->filter(fn (Income $income) => self::isNetAmount((int) $income->amount, (int) $income->platform_fee))
            ->values();
    }

    /**
     * Synthèse par exercice : nombre de recettes, total avant et après correction, et si
     * l'exercice est clôturé (auquel cas il n'est jamais corrigé ici).
     *
     * @return list<array{year: int, count: int, before: int, after: int, fees: int, closed: bool}>
     */
    public function summary(int $userId): array
    {
        $closedYears = $this->closedYears($userId);

        return $this->affectedIncomes($userId)
            ->groupBy(fn (Income $income) => (int) $income->income_date->format('Y'))
            ->map(fn (Collection $incomes, int $year) => [
                'year'   => $year,
                'count'  => $incomes->count(),
                'before' => (int) $incomes->sum('amount'),
                'after'  => (int) $incomes->sum(fn (Income $i) => (int) $i->amount + (int) $i->platform_fee),
                'fees'   => (int) $incomes->sum('platform_fee'),
                'closed' => in_array($year, $closedYears, true),
            ])
            ->sortKeys()
            ->values()
            ->all();
    }

    /**
     * Corrige les recettes touchées des exercices NON clôturés (recette = montant +
     * commission), puis recalcule les exercices en brouillon du compte.
     *
     * @param  int|null  $year  limite la correction à un exercice
     * @return array{corrected: int, years: list<int>, skipped_closed: list<int>}
     */
    public function repair(int $userId, ?int $year = null): array
    {
        $closedYears = $this->closedYears($userId);
        $corrected = 0;
        $years = [];
        $skippedClosed = [];

        DB::transaction(function () use ($userId, $year, $closedYears, &$corrected, &$years, &$skippedClosed) {
            foreach ($this->affectedIncomes($userId) as $income) {
                $incomeYear = (int) $income->income_date->format('Y');

                if ($year !== null && $incomeYear !== $year) {
                    continue;
                }

                if (in_array($incomeYear, $closedYears, true)) {
                    $skippedClosed[$incomeYear] = $incomeYear;

                    continue;
                }

                // `save()` et non une requête de masse : le hook `saving` du modèle recalcule
                // le hors-taxe et la TVA collectée à partir du nouveau montant.
                $income->amount = (int) $income->amount + (int) $income->platform_fee;
                $income->save();

                $corrected++;
                $years[$incomeYear] = $incomeYear;
            }

            if ($corrected > 0) {
                $this->fiscalYears->recalculateDrafts($userId);
            }
        });

        sort($years);
        sort($skippedClosed);

        return ['corrected' => $corrected, 'years' => array_values($years), 'skipped_closed' => array_values($skippedClosed)];
    }

    /** @return list<int> */
    private function closedYears(int $userId): array
    {
        return FiscalYear::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('status', FiscalYear::STATUS_CLOSED)
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->all();
    }
}
