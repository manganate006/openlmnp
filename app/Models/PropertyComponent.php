<?php

namespace App\Models;

use App\Models\Scopes\BelongsToUserThroughPropertyScope;
use App\Services\DepreciationService;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Composant d'amortissement par ventilation d'un bien immobilier.
 *
 * Conforme à la doctrine fiscale LMNP régime réel :
 * le bien est décomposé en plusieurs composants, chacun amorti
 * sur une durée propre.
 *
 * Composants standards recommandés :
 *   - Gros œuvre       : 50 %, 50 ans
 *   - Toiture          : 10 %, 25 ans
 *   - Électricité      : 10 %, 25 ans
 *   - Étanchéité       : 5 %,  15 ans
 *   - Agencements      : 15 %, 15 ans
 *   - Plomberie        : 10 %, 15 ans
 *
 * ⚠️ Depuis le 2026-09-03, c'est `base_amount` qui fait foi, plus `percentage`.
 * Un pourcentage ne peut pas représenter une base au centime près (il y faudrait
 * neuf décimales), ce qui rendait impossible de reproduire un plan d'amortissement
 * déjà pratiqué par un comptable — c'est l'objet de l'issue #8. `percentage` est
 * désormais DÉRIVÉ de la base, et n'entre plus jamais dans un calcul de montant.
 *
 * `base_source` dit qui pilote la base :
 *   - `percentage` : ventilée depuis la base amortissable du bien. Les curseurs la
 *     pilotent, `openlmnp:repair-components` la resynchronise.
 *   - `manual`     : fixée à la main. Plus rien ne la recalcule.
 *
 * ⚠️ `cerfa_category` remplace le rattachement PAR LE NOM qui vivait dans
 * `TaxReturnService::compute2033C()`. Un composant renommé (« Toiture ardoise ») ou créé
 * à la main tombait en « autres » : sa base et sa dotation changeaient de ligne Cerfa à
 * l'insu de l'utilisateur. La catégorie est désormais une donnée, dérivée du nom
 * seulement quand personne ne l'a fixée.
 *
 * ⚠️ `opening_accumulated_depreciation` ne s'ajoute qu'aux CUMULS AFFICHÉS (2033-A case
 * 030, colonne « amortissements » du 2033-C). Il n'entre jamais dans la dotation d'un
 * exercice — sinon la charge de l'année serait comptée deux fois.
 *
 * @property int         $id
 * @property int         $property_id
 * @property string      $name
 * @property float       $percentage          % de la base amortissable (DÉRIVÉ)
 * @property int         $duration_years      durée d'amortissement
 * @property int         $base_amount         centimes — source de vérité
 * @property int         $annual_depreciation centimes
 * @property string      $base_source         percentage|manual
 * @property \Carbon\Carbon|null $depreciation_start_date  défaut : rental_start_date du bien
 * @property string|null $cerfa_category      constructions|installations|agencements|autres
 * @property int         $opening_accumulated_depreciation centimes, cumuls affichés UNIQUEMENT
 * @property int         $sort_order
 */
#[ScopedBy([BelongsToUserThroughPropertyScope::class])]
class PropertyComponent extends Model
{
    public const BASE_SOURCE_PERCENTAGE = 'percentage';
    public const BASE_SOURCE_MANUAL = 'manual';

    public const CERFA_CATEGORY_CONSTRUCTIONS = 'constructions';
    public const CERFA_CATEGORY_INSTALLATIONS = 'installations';
    public const CERFA_CATEGORY_FITTINGS      = 'agencements';
    public const CERFA_CATEGORY_OTHER         = 'autres';

    /**
     * La ligne 410/500 du 2033-C — cases 014/016 du bilan.
     *
     * Pour un composant que la liasse reprise range en incorporelles (un usufruit temporaire,
     * par exemple). ⚠️ Les frais d'acquisition n'y vont PAS : depuis le 2026-09-08 ils sont
     * corporels (un frais capitalisé fait partie du coût de l'immobilisation qu'il a servi à
     * acquérir, PCG art. 213-8, issue #11).
     *
     * Proposée pour les composants seulement, pas pour les travaux ni le mobilier : voir
     * `tangibleCategoryLabels()`.
     */
    public const CERFA_CATEGORY_INTANGIBLE = 'incorporelles';

    /**
     * La ligne 420/510 du 2033-C — SENTINELLE, jamais une catégorie stockée.
     *
     * ⚠️ Un terrain ne s'amortit JAMAIS (aucune doctrine, aucune exception) : il ne peut
     * matériellement pas devenir un `PropertyComponent`, qui porte toujours une durée et une
     * dotation. Cette constante sert uniquement à ce que `RepriseDossier::applyLiasse()`
     * REFUSE la ligne « Terrains » d'un 2033-C lu par l'IA — jamais à l'afficher : elle est
     * volontairement absente de `cerfaCategoryLabels()`. Sans ce refus, la ligne tombait dans « autres
     * immobilisations » (470/560) faute de durée imprimée par la liasse, l'assistant lui
     * complétait une durée par défaut de 10 ans, et le terrain se mettait à « s'amortir » —
     * constaté lors d'un test de reprise (ligne « Terrains », case 420 du 2033-C).
     *
     * La base amortissable EXCLUT déjà le terrain, séparément, via `land_percentage` sur le
     * bien (`Property::getDepreciableBaseAttribute()`) — c'est la SEULE mécanique
     * d'exclusion du terrain, et `TaxReturnService::compute2033A()` / `ReprisesCheckService`
     * s'appuient dessus, pas sur les composants. Une ligne « Terrains » important malgré tout
     * dans les composants s'ajouterait à cette exclusion déjà faite, sans jamais s'en
     * soustraire nulle part.
     */
    public const CERFA_CATEGORY_LAND = 'terrain';

    /**
     * Rattachement d'un composant du catalogue à sa ligne du 2033-C.
     *
     * ⚠️ Recopié à l'identique de la table qui vivait dans `TaxReturnService::compute2033C()`,
     * et qui décidait par le NOM. Ne rien y changer sans mesurer l'effet sur des liasses
     * déjà déposées : un montant qui change de ligne Cerfa d'un exercice à l'autre est
     * une incohérence visible par l'administration.
     */
    public const LEGACY_NAME_TO_CATEGORY = [
        'Gros œuvre'                => self::CERFA_CATEGORY_CONSTRUCTIONS,
        'Toiture'                   => self::CERFA_CATEGORY_CONSTRUCTIONS,
        'Installations électriques' => self::CERFA_CATEGORY_INSTALLATIONS,
        'Plomberie / sanitaire'     => self::CERFA_CATEGORY_INSTALLATIONS,
        'Étanchéité'                => self::CERFA_CATEGORY_FITTINGS,
        'Agencements intérieurs'    => self::CERFA_CATEGORY_FITTINGS,
    ];

    protected $fillable = [
        'property_id',
        'name',
        'percentage',
        'duration_years',
        'base_amount',
        'annual_depreciation',
        'base_source',
        'depreciation_start_date',
        'cerfa_category',
        'opening_accumulated_depreciation',
        'opening_accumulated_year',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            // `percentage` est un decimal(7,4) en base : sans ce cast, Eloquent rendrait
            // la chaîne "50.0000" et polluerait les sorties JSON du serveur MCP.
            'percentage' => 'float',
            'depreciation_start_date' => 'date',
            'opening_accumulated_year' => 'integer',
        ];
    }

    /** @return array<string, string> Libellés français des lignes du 2033-C. */
    public static function cerfaCategoryLabels(): array
    {
        return [
            self::CERFA_CATEGORY_CONSTRUCTIONS => 'Constructions (lignes 430 / 520)',
            self::CERFA_CATEGORY_INSTALLATIONS => 'Installations techniques (440 / 530)',
            self::CERFA_CATEGORY_FITTINGS      => 'Agencements et aménagements (450 / 540)',
            self::CERFA_CATEGORY_OTHER         => 'Autres immobilisations (470 / 560)',
            self::CERFA_CATEGORY_INTANGIBLE    => 'Immobilisations incorporelles (410 / 500)',
        ];
    }

    /** @return array<string, string> Les mêmes, sans les incorporelles : travaux et mobilier. */
    public static function tangibleCategoryLabels(): array
    {
        return array_diff_key(self::cerfaCategoryLabels(), [self::CERFA_CATEGORY_INTANGIBLE => true]);
    }

    /** L'intitulé d'une ligne de liasse nomme-t-il explicitement des frais d'acquisition ? */
    public static function namesAcquisitionFees(?string $label): bool
    {
        return (bool) preg_match('/frais|notaire|honoraire/iu', (string) $label);
    }

    /** Un usufruit, et non les frais payés pour l'acquérir. */
    public static function namesUsufruct(?string $label): bool
    {
        return preg_match('/usufruit/iu', (string) $label) === 1 && ! self::namesAcquisitionFees($label);
    }

    /** Ligne Cerfa qu'un nom de composant impliquait avant que la colonne n'existe. */
    public static function cerfaCategoryForName(?string $name): string
    {
        return self::LEGACY_NAME_TO_CATEGORY[$name] ?? self::CERFA_CATEGORY_OTHER;
    }

    /**
     * Rubrique d'une ligne du 2033-C lue sur une liasse, d'après son INTITULÉ Cerfa.
     *
     * ⚠️ `cerfaCategoryForName()` ne connaît que les noms de NOTRE catalogue (« Gros œuvre »,
     * « Toiture »…). Une liasse porte les intitulés du formulaire : « Constructions »,
     * « Installations techniques », « Installations générales, agencements »… Passés par le
     * catalogue, ils tombaient tous dans « Autres immobilisations (470 / 560) » ; constaté le
     * 2026-10-15 sur la ligne Constructions d'un dossier de test.
     *
     * L'ordre compte : « installations techniques » avant « installations générales », et
     * le catalogue en dernier recours pour une liasse qui reprendrait nos propres noms.
     */
    public static function cerfaCategoryForLiasseLabel(?string $label): string
    {
        $label = trim((string) $label);
        $lower = mb_strtolower($label);

        return match (true) {
            (bool) preg_match('/construction|gros\s*(œ|oe)uvre|b[âa]timent/u', $lower) => self::CERFA_CATEGORY_CONSTRUCTIONS,
            (bool) preg_match('/installations?\s+techniques?|mat[ée]riel\s+et\s+outillage/u', $lower) => self::CERFA_CATEGORY_INSTALLATIONS,
            (bool) preg_match('/installations?\s+g[ée]n[ée]rales?|agencements?|am[ée]nagements?/u', $lower) => self::CERFA_CATEGORY_FITTINGS,
            self::namesUsufruct($label) => self::CERFA_CATEGORY_INTANGIBLE,
            default => self::cerfaCategoryForName($label),
        };
    }

    /** Ligne Cerfa effective : la catégorie posée, à défaut celle que le nom impliquait. */
    public function cerfaCategory(): string
    {
        return array_key_exists((string) $this->cerfa_category, self::cerfaCategoryLabels())
            ? (string) $this->cerfa_category
            : self::cerfaCategoryForName($this->name);
    }

    protected static function booted(): void
    {
        static::saving(function (PropertyComponent $component) {
            // Une catégorie absente reprend celle que le nom impliquait : la ligne Cerfa
            // d'un composant du catalogue ne bouge pas parce que la colonne est nouvelle.
            if (! array_key_exists((string) $component->cerfa_category, self::cerfaCategoryLabels())) {
                $component->cerfa_category = self::cerfaCategoryForName($component->name);
            }

            // Même contrat que PropertyWork et Furniture : la dotation est dérivée du
            // montant et de la durée. Seule exception, le mode manuel — un utilisateur
            // qui reprend une comptabilité existante fixe sa dotation au centime près,
            // et l'arrondi de son cabinet n'est pas forcément le nôtre.
            if ($component->base_source === self::BASE_SOURCE_MANUAL && $component->annual_depreciation) {
                return;
            }

            if ($component->base_amount > 0 && $component->duration_years > 0) {
                $component->annual_depreciation = (int) DepreciationService::annualFromBase(
                    (string) $component->base_amount,
                    (int) $component->duration_years,
                );
            }
        });
    }

    // -------------------------------------------------------------------------
    // Accesseurs euros
    // -------------------------------------------------------------------------

    public function getBaseAmountEurosAttribute(): string
    {
        return bcdiv((string) $this->base_amount, '100', 2);
    }

    public function getAnnualDepreciationEurosAttribute(): string
    {
        return bcdiv((string) $this->annual_depreciation, '100', 2);
    }

    // -------------------------------------------------------------------------
    // Méthodes de calcul
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
