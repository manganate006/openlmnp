<?php

namespace App\Services;

use App\Models\Income;
use App\Models\Property;
use App\Services\Csv\CsvValues;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Import des revenus depuis un fichier CSV Airbnb.
 *
 * Supporte deux formats d'export Airbnb :
 * 1. "Historique des transactions" : Date, Type, Confirmation code, Amount, Host fee, Paid out...
 * 2. "Réservations" : Code de confirmation, Statut, Nom du voyageur, Date de début, Revenus...
 */
class AirbnbImportService
{
    /**
     * Taille maximale acceptée pour un fichier CSV Airbnb : 10 Mo.
     * Alignée sur la limite d'upload des justificatifs (maxSize Filament 10240 Ko,
     * MAX_FILE_SIZE_BYTES de App\Mcp\Tools\AttachDocument) pour éviter qu'un fichier
     * énorme sature la mémoire au file_get_contents().
     */
    private const MAX_IMPORT_BYTES = 10 * 1024 * 1024;

    /**
     * Mapping des en-têtes CSV Airbnb vers nos champs.
     * Supporte plusieurs variantes (FR / EN, formats Transactions et Réservations).
     */
    private const COLUMN_MAP = [
        'date'             => ['Date', 'date', 'Date du paiement', 'Payout date'],
        'type'             => ['Type', 'type'],
        'status'           => ['Statut', 'Status'],
        'confirmation'     => ['Confirmation code', 'confirmation_code', 'Code de confirmation', 'Confirmation'],
        'start_date'       => ['Start date', 'start_date', 'Date de début', 'Début du séjour', 'Check-in'],
        'end_date'         => ['End date', 'Date de fin', 'Fin du séjour', 'Check-out'],
        'nights'           => ['Nights', 'nights', 'Nuits', 'Nombre de nuits', '# des nuits'],
        'guest'            => ['Guest', 'guest', 'Voyageur', 'Nom du voyageur'],
        'listing'          => ['Listing', 'listing', 'Annonce', 'Nom de l\'annonce', 'Logement'],
        'amount'           => ['Amount', 'amount', 'Montant', 'Montant brut', 'Gross earnings', 'Revenus'],
        // ⚠️ « Frais de service » (SANS « hôte ») est le libellé réel de l'export
        // « Historique des transactions » en français (vérifié sur un export réel,
        // voir `_admin/data/airbnb-csv/`) — absent de cette liste, il faisait
        // conclure à tort au format « Réservations » (sans commission) sur un
        // fichier qui l'a pourtant, et la commission ne se retrouvait donc dans
        // aucune écriture.
        'host_fee'         => ['Host fee', 'host_fee', 'Frais de service hôte', 'Frais de service', 'Service fee', 'Host Fee Amount'],
        'paid_out'         => ['Paid out', 'paid_out', 'Versé', 'Montant versé', 'Host Payout'],
        'currency'         => ['Currency', 'currency', 'Devise'],
        'booked_date'      => ['Réservée', 'Booked', 'Date de réservation'],
        // « Taxes reversées par Airbnb » est le libellé réel de la colonne sur l'export
        // « Historique des transactions » (vérifié sur un export réel, voir
        // `_admin/data/airbnb-csv/airbnb_transactions_2023-2026.csv` : présente sur
        // toutes les lignes `Réservation`, jamais sur les `Payout`). « Taxe de séjour »
        // et « Taxes de séjour » reprennent le libellé déjà utilisé ailleurs dans
        // l'application (IncomeForm, CsvProfile) à titre de repli, mais ne sont PAS
        // confirmés sur un export Airbnb réel — contrairement au premier. Aucun
        // équivalent anglais n'a été trouvé dans les exports, fixtures ou docs du
        // dépôt : ne pas en inventer un (ex. « Occupancy Taxes ») sans échantillon réel.
        'tourist_tax'      => ['Taxes reversées par Airbnb', 'Taxe de séjour', 'Taxes de séjour'],
        // Recette brute d'une ligne de l'historique des transactions : « Montant » + « Frais
        // de service ». Vérifié sur un export réel (recette de la bêta v3, 29/12/2026) : le
        // virement `Payout` égale exactement le « Montant » des réservations qu'il règle,
        // et « Revenus bruts » = « Montant » + « Frais de service ». « Montant » est donc
        // NET de la commission, voir `transactionGross()`.
        'gross'            => ['Revenus bruts', 'Gross earnings'],
    ];

    /**
     * Valeurs de la colonne `Type` de l'export « Historique des transactions ».
     *
     * ⚠️ Ce ne sont PAS des doublons les uns des autres : `Réservation` détaille
     * le fait générateur d'une recette LMNP (montant brut + commission, séjour
     * par séjour) ; `Payout` n'est que le VIREMENT bancaire qui en résulte —
     * souvent un virement agrège plusieurs réservations, parfois à cheval sur
     * deux exercices. Importer les deux compte la même recette deux fois. La
     * ventilation est le fait générateur ; le virement n'en est que le règlement.
     */
    private const TYPE_RESERVATION = 'Réservation';

    private const TYPE_PAYOUT = 'Payout';

    /**
     * Ligne `Régularisation` de l'historique des transactions : un remboursement partiel au
     * voyageur, rattaché par son code de confirmation et ses dates de séjour à une
     * `Réservation` déjà présente dans l'export. « Montant » y est négatif (ce qu'Airbnb
     * reprend sur le versement) et « Frais de service » porte, en valeur positive, la part de
     * commission qu'Airbnb rend avec. La recette brute diminue donc de « Montant » moins
     * « Frais de service » : vérifié sur un export réel (`_admin/data/airbnb-csv/`, données
     * gitignorées), où la taxe de séjour reprise sur la même ligne est dans le même rapport à
     * celle de la réservation que ce brut-là, et non que « Montant » + « Frais de service ».
     *
     * Ce n'est pas une charge (le fait générateur est une réduction du prix de la réservation,
     * pas une dépense) et l'application n'enregistre pas de recette négative : la ligne n'est
     * pas importée, elle est AFFICHÉE dans l'aperçu avec ce qu'il faut retirer à la main de la
     * recette d'origine.
     */
    private const TYPE_ADJUSTMENT = 'Régularisation';

    /**
     * Parse le CSV et retourne un aperçu des lignes sans les importer.
     *
     * @return array{rows: array, skipped: int, errors: array}
     */
    public function preview(UploadedFile $file, Property $property): array
    {
        try {
            $parsed = $this->parseFile($file);
        } catch (\RuntimeException $e) {
            return ['rows' => [], 'skipped' => 0, 'errors' => [$e->getMessage()], 'warnings' => []];
        }

        if ($parsed === null) {
            return ['rows' => [], 'skipped' => 0, 'errors' => [], 'warnings' => []];
        }

        [$lines, $columnIndexes] = $parsed;
        $isNetFormat = ! isset($columnIndexes['host_fee']);
        $preferMonthFirst = $this->detectPreferMonthFirst($lines, $columnIndexes);
        $rows = [];
        $skipped = 0;
        $errors = [];
        $warnings = [];

        if ($isNetFormat) {
            $warnings[] = 'Format « Réservations » détecté : la date utilisée est la date de début du séjour. Pour une comptabilité plus précise (date d\'encaissement, commission détaillée), préférez l\'export « Historique des transactions » depuis Airbnb.';
            if (! $property->airbnb_commission_rate) {
                $warnings[] = 'Ce CSV ne contient pas la commission Airbnb. Renseignez le taux de commission dans les paramètres du bien pour reconstituer le montant brut : 3,6 % pour les frais partagés, 18,6 % pour les frais hôte uniquement (TVA comprise).';
            } else {
                // Airbnb généralise les « frais hôte uniquement » en France le 13/10/2026 (15,5 % HT,
                // 18,6 % TTC), contre 3 % HT / 3,6 % TTC en frais partagés. Le modèle applicable dépend
                // de la date de CONFIRMATION de la réservation, que cet export ne contient pas : un taux
                // unique est donc faux pour une partie des lignes pendant toute la période de cohabitation.
                $warnings[] = sprintf(
                    'Le brut est reconstitué avec un taux unique de %s %%. Depuis la bascule d\'Airbnb vers '
                    .'les frais hôte uniquement (France, 13/10/2026), le taux dépend de la date de confirmation '
                    .'de chaque réservation, que cet export ne contient pas. Si vos réservations relèvent des '
                    .'deux modèles, seul l\'export « Historique des transactions » donne la commission réelle.',
                    number_format((float) $property->airbnb_commission_rate, 2, ',', ' ')
                );
            }
        }

        foreach ($lines as $lineNum => $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            $row = str_getcsv($line);

            try {
                $data = $this->extractRowData($row, $columnIndexes, $property, $preferMonthFirst);
                if ($data) {
                    $rows[] = $data;
                } else {
                    $skipped++;
                }
            } catch (\Exception $e) {
                $errors[] = "Ligne " . ($lineNum + 2) . " : " . $e->getMessage();
                $skipped++;
            }
        }

        $adjustments = count(array_filter($rows, fn (array $r) => $r['adjustment'] ?? false));
        if ($adjustments > 0) {
            $warnings[] = $adjustments === 1
                ? '1 ligne « Régularisation » diminue la recette d\'une réservation (remboursement partiel au voyageur). '
                    .'Elle n\'est pas importée : retirez le montant brut et la commission indiqués dans les lignes ignorées '
                    .'de la recette de cette réservation, sur l\'écran Recettes.'
                : "{$adjustments} lignes « Régularisation » diminuent la recette de réservations (remboursements partiels au voyageur). "
                    .'Elles ne sont pas importées : retirez le montant brut et la commission indiqués dans les lignes ignorées '
                    .'de la recette de chaque réservation concernée, sur l\'écran Recettes.';
        }

        return ['rows' => $rows, 'skipped' => $skipped, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Importe un fichier CSV Airbnb pour un bien donné.
     *
     * @return array{imported: int, skipped: int, errors: array}
     */
    public function import(UploadedFile $file, Property $property): array
    {
        try {
            $parsed = $this->parseFile($file);
        } catch (\RuntimeException $e) {
            return ['imported' => 0, 'skipped' => 0, 'errors' => [$e->getMessage()]];
        }

        if ($parsed === null) {
            return ['imported' => 0, 'skipped' => 0, 'errors' => ['Fichier vide ou invalide']];
        }

        [$lines, $columnIndexes] = $parsed;
        $preferMonthFirst = $this->detectPreferMonthFirst($lines, $columnIndexes);
        $imported = 0;
        $skipped = 0;
        $errors = [];

        foreach ($lines as $lineNum => $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            $row = str_getcsv($line);

            try {
                $result = $this->processRow($row, $columnIndexes, $property, $preferMonthFirst);
                if ($result) {
                    $imported++;
                } else {
                    $skipped++;
                }
            } catch (\Exception $e) {
                $errors[] = "Ligne " . ($lineNum + 2) . " : " . $e->getMessage();
                $skipped++;
            }
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * Parse le fichier CSV et retourne les lignes + index de colonnes.
     *
     * @throws \RuntimeException Si le fichier dépasse MAX_IMPORT_BYTES
     */
    private function parseFile(UploadedFile $file): ?array
    {
        // On mesure via getSize() (taille réelle du fichier temporaire uploadé,
        // non contrôlable par le client) plutôt que filesize() : même valeur en
        // production, mais respecte aussi la taille simulée par UploadedFile::fake().
        $size = $file->getSize();
        if ($size !== false && $size > self::MAX_IMPORT_BYTES) {
            $maxMo = self::MAX_IMPORT_BYTES / (1024 * 1024);
            throw new \RuntimeException("Le fichier dépasse la taille maximum autorisée ({$maxMo} Mo).");
        }

        $content = file_get_contents($file->getRealPath());

        // Supprimer le BOM UTF-8
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        // Normaliser les caractères Unicode spéciaux (espaces insécables, etc.)
        $content = $this->normalizeUnicode($content);

        $lines = explode("\n", $content);

        if (count($lines) < 2) {
            return null;
        }

        $header = str_getcsv(array_shift($lines));
        $columnIndexes = $this->mapColumns($header);

        return [$lines, $columnIndexes];
    }

    /**
     * Un fichier doit-il être lu en `m/d/Y` plutôt qu'en `d/m/Y` ?
     *
     * Décision au niveau du FICHIER ENTIER, prise une fois avant la boucle de
     * lignes : un cabinet exporte dans un seul format, jamais un mélange des deux
     * dans le même CSV. Balaie les trois colonnes de date (paiement, début et fin
     * de séjour) — une seule date hors des douze premiers jours du mois suffit à
     * lever l'ambiguïté pour tout le fichier. Voir `CsvValues::detectPreferMonthFirst()`.
     */
    private function detectPreferMonthFirst(array $lines, array $indexes): bool
    {
        $rawDates = (function () use ($lines, $indexes): \Generator {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                $row = str_getcsv($line);

                foreach (['date', 'start_date', 'end_date'] as $field) {
                    if ($raw = $this->getField($row, $indexes, $field)) {
                        yield $raw;
                    }
                }
            }
        })();

        return CsvValues::detectPreferMonthFirst($rawDates);
    }

    /**
     * Normalise les caractères Unicode problématiques dans le contenu CSV.
     *
     * Délégué à `CsvValues`/`CsvReader` depuis le 2026-09-04 : la règle est la même pour
     * tous les imports, et l'écrire deux fois la ferait diverger.
     */
    private function normalizeUnicode(string $content): string
    {
        return \App\Services\Csv\CsvReader::normalizeUnicode($content);
    }

    /**
     * Extrait les données d'une ligne CSV sans créer d'enregistrement.
     *
     * @return array|null Données de la ligne ou null si ignorée
     */
    private function extractRowData(array $row, array $indexes, Property $property, bool $preferMonthFirst = false): ?array
    {
        $type = $this->getField($row, $indexes, 'type');

        // Format « Historique des transactions » seulement (colonne Type présente) :
        // `Payout` est le virement qui RÈGLE une ou plusieurs lignes `Réservation`
        // déjà comptées avec leur détail brut/commission — le compter en plus
        // doublerait la recette. Visible dans l'aperçu, pas juste compté en creux :
        // sinon l'écart entre lignes du fichier et lignes importées reste opaque.
        if (isset($indexes['type']) && $type === self::TYPE_PAYOUT) {
            $paidOutRaw = $this->getField($row, $indexes, 'paid_out');
            $dateRaw = $this->getField($row, $indexes, 'date');

            return [
                'date' => $dateRaw ? $this->parseDate($dateRaw, $preferMonthFirst) : null,
                'guest' => null,
                'confirmation' => null,
                'amount' => $paidOutRaw ? $this->parseMoney($paidOutRaw) : 0,
                'host_fee' => 0,
                'tourist_tax' => 0,
                'checkin' => null,
                'duplicate' => false,
                'skipped' => true,
                'skip_reason' => 'Virement (Payout) : règle une ou plusieurs lignes « Réservation » '
                    . 'déjà comptées ci-dessus, avec leur détail brut/commission.',
            ];
        }

        $amountRaw = $this->getField($row, $indexes, 'amount')
            ?? $this->getField($row, $indexes, 'paid_out');

        // Une ligne ignorée est montrée avec sa raison, jamais seulement comptée : sinon
        // l'écart entre les lignes du fichier et celles de l'aperçu reste inexplicable.
        if (! $amountRaw) {
            return $this->ignoredRow($row, $indexes, $preferMonthFirst, $type
                ? "{$type} : aucun montant, rien à importer"
                : 'Aucun montant, rien à importer');
        }

        $amount = $this->parseMoney($amountRaw);

        // Date : priorité à 'date', sinon 'start_date' (format Réservations)
        $dateRaw = $this->getField($row, $indexes, 'date')
            ?? $this->getField($row, $indexes, 'start_date');
        if (! $dateRaw) {
            return $this->ignoredRow($row, $indexes, $preferMonthFirst, 'Aucune date, la recette ne peut pas être datée', $amount);
        }
        $date = $this->parseDate($dateRaw, $preferMonthFirst);

        $confirmation = $this->getField($row, $indexes, 'confirmation');
        $guest = $this->getField($row, $indexes, 'guest');
        $startDate = $this->getField($row, $indexes, 'start_date');
        $endDate = $this->getField($row, $indexes, 'end_date');
        $status = $this->getField($row, $indexes, 'status');
        $checkin = $startDate ? $this->parseDate($startDate, $preferMonthFirst) : null;
        $checkout = $endDate ? $this->parseDate($endDate, $preferMonthFirst) : null;

        $this->assertStayOrder($checkin, $checkout);

        // Régularisation négative : réduction de la recette d'une réservation, voir
        // TYPE_ADJUSTMENT. Affichée avec le brut et la commission à retirer.
        if ($amount < 0 && $this->isTransactionAdjustment($indexes, $type)) {
            $refundedFee = abs($this->parseMoney($this->getField($row, $indexes, 'host_fee') ?? '0'));
            $grossReduction = $amount - $refundedFee;

            return [
                'date' => $date,
                'guest' => $guest,
                'confirmation' => $confirmation,
                'amount' => $grossReduction,
                'host_fee' => -$refundedFee,
                'tourist_tax' => 0,
                'checkin' => $checkin,
                'duplicate' => false,
                'skipped' => true,
                'adjustment' => true,
                'skip_reason' => sprintf(
                    'Régularisation : réduit de %s la recette brute de la réservation %s '
                    .'et de %s sa commission. Ce n\'est pas une charge : corrigez cette recette à la main.',
                    $this->euros(-$grossReduction),
                    $confirmation ?? 'd\'origine',
                    $this->euros($refundedFee),
                ),
            ];
        }

        // Lignes ignorées (annulations, montant 0) : on les retourne quand même pour l'aperçu
        if ($amount <= 0) {
            return [
                'date' => $date,
                'guest' => $guest,
                'confirmation' => $confirmation,
                'amount' => $amount,
                'host_fee' => 0,
                'tourist_tax' => 0,
                'checkin' => $checkin,
                'duplicate' => false,
                'skipped' => true,
                'skip_reason' => $status ?? ($type ? "{$type} (montant nul ou négatif)" : 'Montant nul ou négatif'),
            ];
        }

        $hostFeeRaw = $this->getField($row, $indexes, 'host_fee');
        $hostFee = $hostFeeRaw ? abs($this->parseMoney($hostFeeRaw)) : 0;

        // Format Réservations (pas de colonne Host fee) : recalculer brut/commission
        if (! $hostFeeRaw && ! isset($indexes['host_fee']) && $property->airbnb_commission_rate) {
            [$amount, $hostFee] = $this->recalculateGross($amount, (float) $property->airbnb_commission_rate);
        }

        // Historique des transactions : « Montant » est net de la commission.
        $legacyAmount = $amount;
        $amount = $this->transactionGross($row, $indexes, $amount, $hostFee);

        // Taxe de séjour collectée et reversée par Airbnb pour le compte de la commune :
        // une colonne à part, indépendante du calcul brut/commission ci-dessus — jamais
        // mêlée à `amount` (la recette imposable), voir le commentaire de `tourist_tax`
        // dans COLUMN_MAP et dans `processRow()`.
        $touristTax = $this->extractTouristTax($row, $indexes);

        $duplicate = $confirmation
            ? $this->matchingIncomeExists($property, $confirmation, $this->duplicateCandidates($amount, $legacyAmount, $hostFee), $date)
            : false;

        return [
            'date' => $date,
            'guest' => $guest,
            'confirmation' => $confirmation,
            'amount' => $amount,
            'host_fee' => $hostFee,
            'tourist_tax' => $touristTax,
            'checkin' => $checkin,
            'duplicate' => $duplicate,
            'skipped' => false,
            'skip_reason' => null,
        ];
    }

    /**
     * Ligne négative de l'historique des transactions qui ajuste une réservation : le type
     * `Régularisation` (seul vérifié sur un export réel), à condition que l'export porte la
     * commission, sans quoi le brut retiré ne peut pas être reconstitué.
     */
    private function isTransactionAdjustment(array $indexes, ?string $type): bool
    {
        return isset($indexes['type'], $indexes['host_fee']) && $type === self::TYPE_ADJUSTMENT;
    }

    /**
     * Ligne ignorée faute de montant ou de date, rendue à l'aperçu avec sa raison. La date,
     * quand elle se lit, est reprise pour situer la ligne ; illisible, elle reste vide.
     */
    private function ignoredRow(array $row, array $indexes, bool $preferMonthFirst, string $reason, int $amount = 0): array
    {
        $date = null;
        if ($dateRaw = $this->getField($row, $indexes, 'date') ?? $this->getField($row, $indexes, 'start_date')) {
            try {
                $date = $this->parseDate($dateRaw, $preferMonthFirst);
            } catch (\Exception) {
                $date = null;
            }
        }

        return [
            'date' => $date,
            'guest' => $this->getField($row, $indexes, 'guest'),
            'confirmation' => $this->getField($row, $indexes, 'confirmation'),
            'amount' => $amount,
            'host_fee' => 0,
            'tourist_tax' => 0,
            'checkin' => null,
            'duplicate' => false,
            'skipped' => true,
            'skip_reason' => $reason,
        ];
    }

    /** Montant en centimes affiché à la française : 1 234,56 €. */
    private function euros(int $cents): string
    {
        return number_format($cents / 100, 2, ',', "\u{202F}") . "\u{00A0}€";
    }

    /**
     * Map les colonnes du CSV vers nos identifiants.
     */
    private function mapColumns(array $header): array
    {
        $indexes = [];
        $header = array_map('trim', $header);

        foreach (self::COLUMN_MAP as $field => $variants) {
            foreach ($variants as $variant) {
                $index = array_search($variant, $header);
                if ($index !== false) {
                    $indexes[$field] = $index;
                    break;
                }
            }
        }

        return $indexes;
    }

    /**
     * Traite une ligne du CSV.
     */
    private function processRow(array $row, array $indexes, Property $property, bool $preferMonthFirst = false): ?Income
    {
        // Format « Historique des transactions » seulement : `Payout` règle une ou
        // plusieurs lignes `Réservation` déjà importées avec leur détail brut/
        // commission — voir le commentaire de TYPE_PAYOUT et `extractRowData()`.
        if (isset($indexes['type']) && $this->getField($row, $indexes, 'type') === self::TYPE_PAYOUT) {
            return null;
        }

        // Récupérer le montant (brut ou versé)
        $amountRaw = $this->getField($row, $indexes, 'amount')
            ?? $this->getField($row, $indexes, 'paid_out');

        if (! $amountRaw) {
            return null;
        }

        // Convertir le montant en centimes
        $amount = $this->parseMoney($amountRaw);
        if ($amount <= 0) {
            return null; // Ignorer les remboursements et ajustements négatifs
        }

        // Date : priorité à 'date', sinon 'start_date' (format Réservations)
        $dateRaw = $this->getField($row, $indexes, 'date')
            ?? $this->getField($row, $indexes, 'start_date');
        if (! $dateRaw) {
            return null;
        }
        $date = $this->parseDate($dateRaw, $preferMonthFirst);

        // Commission host
        $hostFeeRaw = $this->getField($row, $indexes, 'host_fee');
        $hostFee = $hostFeeRaw ? abs($this->parseMoney($hostFeeRaw)) : 0;

        // Format Réservations (pas de colonne Host fee) : recalculer brut/commission
        if (! $hostFeeRaw && ! isset($indexes['host_fee']) && $property->airbnb_commission_rate) {
            [$amount, $hostFee] = $this->recalculateGross($amount, (float) $property->airbnb_commission_rate);
        }

        // Historique des transactions : « Montant » est net de la commission.
        $legacyAmount = $amount;
        $amount = $this->transactionGross($row, $indexes, $amount, $hostFee);

        // Taxe de séjour collectée et reversée par Airbnb : voir le commentaire de
        // `extractRowData()` — n'entre jamais dans le calcul de `$amount` ci-dessus.
        $touristTax = $this->extractTouristTax($row, $indexes);

        // Vérifier si déjà importé (par code de confirmation, montant ET date : voir
        // le commentaire de matchingIncomeExists() — un même code de confirmation
        // porte parfois plusieurs lignes « Réservation » légitimement distinctes,
        // ex. acompte puis solde, ou un versement de résolution AirCover)
        $confirmation = $this->getField($row, $indexes, 'confirmation');
        if ($confirmation && $this->matchingIncomeExists($property, $confirmation, $this->duplicateCandidates($amount, $legacyAmount, $hostFee), $date)) {
            return null; // Déjà importé
        }

        // Dates de séjour
        $startDate = $this->getField($row, $indexes, 'start_date');
        $endDate = $this->getField($row, $indexes, 'end_date');
        $checkin = $startDate ? $this->parseDate($startDate, $preferMonthFirst) : null;
        $checkout = $endDate ? $this->parseDate($endDate, $preferMonthFirst) : null;

        $this->assertStayOrder($checkin, $checkout);

        return Income::create([
            'property_id'     => $property->id,
            'income_date'     => $date,
            'amount'          => $amount,
            'tva_rate'        => $property->isTvaLiable() ? 1000 : 0,
            'platform_fee'    => $hostFee,
            'tourist_tax'     => $touristTax,
            'source'          => 'airbnb',
            'reservation_ref' => $confirmation,
            'guest_name'      => $this->getField($row, $indexes, 'guest'),
            'checkin_date'    => $checkin,
            'checkout_date'   => $checkout,
        ]);
    }

    /**
     * Recette brute d'une ligne de l'historique des transactions, en centimes.
     *
     * Dans cet export, « Montant » est ce qu'Airbnb VERSE pour la réservation, commission
     * déjà retirée : le virement `Payout` en est la somme, et « Revenus bruts » vaut
     * « Montant » + « Frais de service » (vérifié sur un export réel, `_admin/data/airbnb-csv/`,
     * données gitignorées). Jusqu'à la recette de la bêta v3, « Montant » était pris pour le
     * brut : la commission, déjà absente du montant, était retirée une seconde fois du
     * résultat (`SUM(amount) - SUM(platform_fee)`) et la ligne des recettes de la liasse
     * était minorée d'autant.
     *
     * La colonne « Revenus bruts » fait foi quand elle est remplie ; à défaut, le brut est
     * reconstitué par « Montant » + « Frais de service ». Un fichier sans colonne « Type » ou
     * sans colonne de commission, ou dont le montant lu EST la colonne brute, n'est pas touché.
     */
    private function transactionGross(array $row, array $indexes, int $amount, int $hostFee): int
    {
        // Vérifié sur l'historique des transactions seulement (colonne « Type ») : un autre
        // tableau portant une commission n'est pas touché, faute d'échantillon réel.
        if (! isset($indexes['host_fee'], $indexes['type'])) {
            return $amount;
        }

        if (isset($indexes['gross'])) {
            if (isset($indexes['amount']) && $indexes['amount'] === $indexes['gross']) {
                return $amount;
            }

            $grossRaw = $this->getField($row, $indexes, 'gross');
            $gross = $grossRaw ? $this->parseMoney($grossRaw) : 0;

            if ($gross > 0) {
                return $gross;
            }
        }

        return $amount + $hostFee;
    }

    /**
     * Montants sous lesquels une recette déjà importée est reconnue : le montant lu, et
     * l'ancien montant net des imports faits avant la correction de `transactionGross()`
     * (version 2.7.1), sans quoi réimporter le même fichier doublerait chaque recette.
     *
     * Troisième candidat : l'ancien net augmenté de la commission, tel que l'écrit
     * `AirbnbNetImportRepairService::repair()`. ⚠️ Airbnb arrondit : « Revenus bruts » s'en
     * écarte de quelques centimes sur une partie des lignes, et une recette réparée serait
     * sinon doublée au réimport du même fichier.
     *
     * @return list<int>
     */
    private function duplicateCandidates(int $amount, int $legacyAmount, int $hostFee): array
    {
        return array_values(array_unique([$amount, $legacyAmount, $legacyAmount + $hostFee]));
    }

    /**
     * Recalcule le montant brut et la commission à partir du net et du taux.
     * net = brut × (1 - taux/100)  →  brut = net / (1 - taux/100)
     *
     * @param int $netCents Montant net en centimes
     * @param float $ratePercent Taux de commission en % (ex: 3.6)
     * @return array{0: int, 1: int} [grossCents, feeCents]
     */
    private function recalculateGross(int $netCents, float $ratePercent): array
    {
        $rate = bcdiv((string) $ratePercent, '100', 6);
        $divisor = bcsub('1', $rate, 6);
        $grossCents = (int) bcdiv((string) $netCents, $divisor, 0);
        $feeCents = $grossCents - $netCents;

        return [$grossCents, $feeCents];
    }

    /**
     * Taxe de séjour collectée et reversée par Airbnb pour le compte de la commune.
     *
     * Non imposable (voir `incomes.tourist_tax`, non lu par `AccountingEntryService`,
     * `FiscalYearService` ni `TaxReturnService`) : une colonne lue en plus de `amount`,
     * jamais à sa place ni en complément. Un libellé absent de l'export (ancien CSV,
     * ou export « Réservations » qui n'a jamais cette colonne) vaut 0 — même
     * comportement qu'avant ce champ, voir COLUMN_MAP.
     */
    private function extractTouristTax(array $row, array $indexes): int
    {
        $raw = $this->getField($row, $indexes, 'tourist_tax');

        return $raw ? abs($this->parseMoney($raw)) : 0;
    }

    private function getField(array $row, array $indexes, string $field): ?string
    {
        if (! isset($indexes[$field])) {
            return null;
        }

        $value = $row[$indexes[$field]] ?? null;

        return $value !== null && $value !== '' ? trim($value) : null;
    }

    /**
     * Un revenu correspondant à cette ligne existe-t-il déjà ?
     *
     * ⚠️ Le code de confirmation SEUL ne suffit pas : sur l'export « Historique des
     * transactions », le même code peut porter PLUSIEURS lignes `Réservation`
     * légitimement distinctes — un acompte puis un solde, ou un « Versement de
     * résolution » AirCover réglé sous le code de la réservation d'origine.
     * Vérifié sur un export réel : un même code de confirmation porte deux
     * lignes `Réservation` de montants différents (à quelques semaines
     * d'intervalle). Dédoublonner sur le seul code aurait perdu la seconde.
     *
     * Le montant ET la date entrent donc dans la clé — jamais SEULS (voir le
     * commentaire sur le filtrage par `Type` : deux versements identiques le
     * même jour, pour des biens ou réservations différents, restent distincts
     * dès que leur code de confirmation diffère).
     *
     * @param  list<int>  $amounts  montants acceptés, voir `duplicateCandidates()`
     */
    private function matchingIncomeExists(Property $property, string $confirmation, array $amounts, string $date): bool
    {
        // ⚠️ `income_date` porte le cast `date` : Laravel la PERSISTE en
        // `Y-m-d H:i:s` (minuit), jamais en date nue. Un `where('income_date',
        // $date)` sur une chaîne « Y-m-d » ne trouve donc JAMAIS rien — même
        // scénario que `expense_date` ailleurs dans l'application — et aurait
        // rendu ce garde-fou anti-doublon totalement inopérant : un second
        // import du même fichier aurait recréé toutes les lignes. `whereDate()`
        // compare la date seule, quel que soit le format de stockage.
        return Income::where('property_id', $property->id)
            ->where('reservation_ref', $confirmation)
            ->whereIn('amount', $amounts)
            ->whereDate('income_date', $date)
            ->exists();
    }

    /**
     * Parse un montant monétaire vers des centimes.
     *
     * ⚠️ La règle vit dans `CsvValues::money()`, partagée avec l'import générique.
     * Seule différence conservée ici : un montant illisible vaut 0 plutôt qu'une
     * exception — l'import Airbnb ignore silencieusement ces lignes depuis toujours,
     * et les faire échouer changerait le comportement d'un import déjà en production.
     */
    private function parseMoney(string $raw): int
    {
        try {
            return CsvValues::money($raw);
        } catch (\RuntimeException) {
            return 0;
        }
    }

    /**
     * Parse une date depuis divers formats.
     *
     * ⚠️ La règle vit dans `CsvValues::date()`, partagée avec l'import générique
     * (`d/m/Y` avant `m/d/Y` : les exports français sont majoritaires, sauf
     * `$preferMonthFirst` — établi une fois pour tout le fichier par
     * `detectPreferMonthFirst()`, jamais ligne à ligne).
     */
    private function parseDate(string $raw, bool $preferMonthFirst = false): string
    {
        return CsvValues::date($raw, $preferMonthFirst);
    }

    /**
     * Refuse un séjour dont la date de fin précède la date de début.
     *
     * Rien ne le faisait avant ce correctif : une inversion de format sur une
     * seule des deux dates (le prix d'une ambiguïté que ni l'aller-retour ni la
     * détection de fichier ne peuvent lever pour un jour isolé dans les douze
     * premiers du mois) produisait silencieusement un séjour qui se termine avant
     * de commencer, sans qu'aucun contrôle ne le remonte.
     *
     * @throws \RuntimeException
     */
    private function assertStayOrder(?string $checkinIso, ?string $checkoutIso): void
    {
        if ($checkinIso === null || $checkoutIso === null) {
            return;
        }

        if ($checkoutIso < $checkinIso) {
            throw new \RuntimeException(
                "Date de fin de séjour ({$checkoutIso}) antérieure à la date de début ({$checkinIso})."
            );
        }
    }
}
