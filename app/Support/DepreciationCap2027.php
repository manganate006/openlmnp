<?php

namespace App\Support;

/**
 * Plafond de l'amortissement des logements en LMNP (loi n° 2026-1330 du 30 décembre 2026 de
 * finances pour 2027, art. 17, II-A : CGI art. 39 C, I-2 et II-3).
 *
 * ⚠️ OpenLMNP n'APPLIQUE PAS encore ce plafond : cette classe ne fait que le dire, partout où un
 * résultat au réel est affiché. Elle disparaît quand le calcul arrive.
 *
 * Date d'effet : la loi ne la fixe que pour la fin du report (exercices clos à compter du
 * 1er janvier 2027). Le plafond suit donc la règle générale de l'art. 105, 2° : 31 décembre 2026,
 * avant la clôture de l'exercice 2026 (décision n° 2026-919 DC, § 99). Le § 100 parle pourtant des
 * exercices clos à compter du 1er janvier 2027 : 2026 est annoncé comme non confirmé.
 */
final class DepreciationCap2027
{
    /** Premier exercice que le texte vise, à la lettre. */
    public const FIRST_YEAR = 2026;

    /** La source, citée à l'identique sur tous les écrans. */
    public const SOURCE_URL = 'https://www.legifrance.gouv.fr/jorf/id/JORFTEXT000055398620';

    /** @param  int  $deducted  amortissement déduit de l'exercice, en centimes */
    public static function concerns(int $year, int $deducted): bool
    {
        return $year >= self::FIRST_YEAR && $deducted > 0;
    }

    /** L'avertissement, en texte brut (écran, PDF et MCP). */
    public static function notice(int $year): string
    {
        return 'Plafond d\'amortissement non appliqué par OpenLMNP. La loi de finances pour 2027 (loi '
            . 'n° 2026-1330, article 17) limite l\'amortissement déductible des logements à 2,5 % et '
            . '10 000 € par an et par foyer fiscal, ou à 1,5 % et 5 000 € pour un meublé de tourisme. '
            . 'Certaines résidences pour étudiants, personnes âgées ou handicapées n\'y sont pas soumises. '
            . 'Au-delà de ces limites, le résultat affiché est trop bas. '
            . ($year === self::FIRST_YEAR
                ? 'À la lettre du texte, l\'exercice 2026 est concerné, mais l\'administration ne l\'a pas '
                    . 'encore confirmé : vérifiez ce point avant de clôturer et de déposer votre liasse.'
                : 'Depuis les exercices clos en 2027, l\'amortissement non déduit est en outre perdu, alors '
                    . 'qu\'OpenLMNP le reporte encore : vérifiez ces deux points avant de déposer votre liasse.');
    }

    /** Version pluriannuelle, pour la projection. */
    public static function projectionNotice(): string
    {
        return 'Cette projection n\'applique pas la loi de finances pour 2027 (loi n° 2026-1330, article 17). '
            . 'L\'amortissement déductible des logements est désormais limité à 2,5 % et 10 000 € par an et par '
            . 'foyer fiscal, ou à 1,5 % et 5 000 € pour un meublé de tourisme, et ce qui n\'est pas déduit à '
            . 'partir de 2027 est perdu. Les résultats au réel affichés peuvent donc être trop bas, et le '
            . 'micro-BIC devenir avantageux plus tôt.';
    }
}
