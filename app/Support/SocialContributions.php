<?php

namespace App\Support;

use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;

/**
 * Loueur en meublé de courte durée affilié à la sécurité sociale des indépendants (OP 2941).
 *
 * Règle (vérifiée le 2026-11-27) :
 * - CSS art. L. 611-1, 6° : relève de la protection sociale des indépendants la personne qui
 *   loue des locaux d'habitation meublés « à une clientèle y effectuant un séjour à la journée,
 *   à la semaine ou au mois et n'y élisant pas domicile », dont les recettes sont SUPÉRIEURES au
 *   seuil du 2° du 2 du IV de l'art. 155 du CGI (23 000 €). Vaut pour le meublé de tourisme
 *   classé comme non classé et pour la chambre d'hôtes (Urssaf, page « Économie collaborative ») ;
 *   l'option pour le régime général simplifié (CSS art. L. 311-3, 35°) laisse ces revenus soumis
 *   aux cotisations, prélevées par un autre organisme.
 * - 2042-C-PRO revenus 2025 (brochure pratique IR 2026, page 5) : ces revenus ont leurs propres
 *   cases — micro-BIC 5NJ (classé, chambres d'hôtes) / 5NK (non classé) / 5NL (autres), réel
 *   5NM (bénéfice) et 5WE (déficit) — et sont EXCLUS des prélèvements sociaux que la DGFiP
 *   applique aux autres revenus LMNP (18,6 %) : CSG et CRDS sont dues sur les cotisations.
 *
 * La location de longue durée n'entre pas dans ce calcul : elle n'affilie qu'au-delà de 23 000 €
 * ET des autres revenus d'activité du foyer, c'est-à-dire dans les conditions du statut LMP
 * (art. 155 IV du CGI), hors du champ d'OpenLMNP.
 *
 * Recettes retenues : celles des biens loués en saisonnier ou en mixte, hors loyers générés par
 * un bail (un locataire titulaire d'un bail y élit domicile). Montants bruts (`amount`), comme
 * pour le plafond du micro-BIC : le seuil se compte avant commissions. Tous les biens du compte.
 *
 * L'utilisateur peut forcer le résultat par exercice (`fiscal_years.social_contributions_override`) :
 * un bien mixte dont la part courte durée n'est pas isolable, un seuil apprécié autrement
 * (indivision, foyer réparti sur plusieurs comptes), ou une affiliation constatée par l'Urssaf.
 */
final class SocialContributions
{
    /** Seuil de recettes annuelles (CGI art. 155 IV 2-2°, auquel renvoie CSS art. L. 611-1, 6°). */
    public const THRESHOLD_CENTS = 2_300_000;

    public const SOURCE_AUTO = 'auto';
    public const SOURCE_FORCED = 'forced';

    /** Recettes brutes de courte durée de l'année, en centimes, tous biens du compte. */
    public static function shortTermReceipts(int $userId, int $year): int
    {
        $propertyIds = Property::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->whereIn('rental_type', [Property::RENTAL_SEASONAL, Property::RENTAL_MIXED])
            ->pluck('id');

        if ($propertyIds->isEmpty()) {
            return 0;
        }

        return (int) Income::withoutGlobalScopes()
            ->whereIn('property_id', $propertyIds)
            ->whereNull('lease_id')
            // L'avantage en nature (occupation personnelle, art. 38 CGI) n'est pas un loyer
            // ACQUIS d'un client (BOI-BIC-CHAMP-40-10 § 110) : il ne compte pas dans les
            // recettes qui déclenchent l'affiliation à la sécurité sociale des indépendants
            // (OP 3221).
            ->where('nature', '!=', Income::NATURE_PRIVATE_USE)
            ->whereYear('income_date', $year)
            ->sum('amount');
    }

    /** Le seuil est-il franchi d'après les recettes saisies ? (strictement supérieur). */
    public static function detected(int $userId, int $year): bool
    {
        return self::shortTermReceipts($userId, $year) > self::THRESHOLD_CENTS;
    }

    /**
     * État retenu pour l'exercice : le réglage forcé s'il existe, sinon la détection.
     *
     * @return array{subject: bool, source: string, detected: bool, receipts: int}
     */
    public static function status(int $userId, int $year, ?FiscalYear $fiscalYear = null): array
    {
        $fiscalYear ??= FiscalYear::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('year', $year)
            ->first();

        $override = $fiscalYear?->social_contributions_override;
        $receipts = self::shortTermReceipts($userId, $year);
        $detected = $receipts > self::THRESHOLD_CENTS;

        return [
            'subject' => $override ?? $detected,
            'source' => $override === null ? self::SOURCE_AUTO : self::SOURCE_FORCED,
            'detected' => $detected,
            'receipts' => $receipts,
        ];
    }

    public static function isSubject(int $userId, int $year, ?FiscalYear $fiscalYear = null): bool
    {
        return self::status($userId, $year, $fiscalYear)['subject'];
    }

    /** Message affiché quand l'économie de prélèvements sociaux est retirée d'une simulation. */
    public static function noSocialLeviesNotice(): string
    {
        return 'Vos recettes de courte durée dépassent 23 000 € : vous êtes affilié à la sécurité '
            . 'sociale des indépendants. Vos revenus de location supportent des cotisations sociales '
            . 'et non les prélèvements sociaux de 18,6 % : la simulation ne compte donc aucune '
            . 'économie de prélèvements sociaux.';
    }
}
