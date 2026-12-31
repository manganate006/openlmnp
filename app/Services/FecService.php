<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\FiscalYear;

/**
 * Génération du Fichier des Écritures Comptables (FEC).
 *
 * Format normé par l'article A.47 A-1 du LPF.
 * 18 colonnes obligatoires, séparateur TAB, encodage UTF-8.
 *
 * Nom fichier : {SIREN}FEC{AAAAMMJJ}.txt
 * Sanctions non-conformité : 5 000 € minimum (art. 1729 D du CGI).
 */
class FecService
{
    /**
     * Les 18 colonnes obligatoires du FEC.
     * Noms exacts de l'article A.47 A-1 du LPF.
     */
    private const COLUMNS = [
        'JournalCode',
        'JournalLib',
        'EcritureNum',
        'EcritureDate',
        'CompteNum',
        'CompteLib',
        'CompAuxNum',
        'CompAuxLib',
        'PieceRef',
        'PieceDate',
        'EcritureLib',
        'Debit',
        'Credit',
        'EcritureLet',
        'DateLet',
        'ValidDate',
        'Montantdevise',
        'Idevise',
    ];

    /**
     * Labels des journaux comptables.
     */
    private const JOURNAL_LABELS = [
        'OD' => 'Opérations diverses',
        'HA' => 'Achats',
        'VE' => 'Ventes',
        'BQ' => 'Banque',
        'AN' => 'À-nouveaux',
    ];

    /**
     * Labels des comptes comptables LMNP (Plan Comptable Général).
     */
    private const ACCOUNT_LABELS = [
        '108'  => 'Compte de l\'exploitant',
        '164'  => 'Emprunts auprès des établissements de crédit',
        '211'  => 'Terrains',
        '481'  => 'Frais d\'émission des emprunts',
        '2131' => 'Constructions - Bâtiments',
        '2135' => 'Agencements des constructions',
        '2151' => 'Installations techniques',
        '2181' => 'Installations générales, agencements divers',
        '2184' => 'Mobilier',
        '2188' => 'Autres immobilisations corporelles',
        '2808' => 'Amortissements autres immobilisations incorporelles',
        '2813' => 'Amortissements constructions',
        '2815' => 'Amortissements installations techniques',
        '28181' => 'Amortissements installations générales',
        '28184' => 'Amortissements mobilier',
        '28188' => 'Amortissements autres immobilisations corporelles',
        '44566' => 'TVA déductible sur biens et services',
        '44567' => 'Crédit de TVA',
        '44571' => 'TVA collectée',
        '512'  => 'Banque',
        '606'  => 'Achats non stockés',
        '6061' => 'Fournitures non stockables (eau, énergie)',
        '615'  => 'Entretien et réparations',
        '616'  => 'Primes d\'assurances',
        '622'  => 'Rémunérations d\'intermédiaires et honoraires',
        '6226' => 'Honoraires expert-comptable',
        '6272' => 'Commissions et frais sur émission d\'emprunts',
        '625'  => 'Déplacements, missions',
        '626'  => 'Frais postaux et de télécommunication',
        '627'  => 'Services bancaires',
        '6351' => 'Taxe foncière',
        '6358' => 'CFE',
        '661'  => 'Charges d\'intérêts',
        '6611' => 'Intérêts des emprunts',
        '6862' => 'Dotations aux amortissements des frais d\'émission des emprunts',
        '681'  => 'Dotations aux amortissements',
        '68111' => 'Dotations amort. immobilisations incorporelles',
        '68112' => 'Dotations amort. immobilisations corporelles',
        '706'  => 'Prestations de services (loyers)',
        '7061' => 'Loyers location meublée',
        '708'  => 'Produits des activités annexes',
    ];

    /**
     * Nom réglementaire du fichier : {SIREN}FEC{AAAAMMJJ}.txt (art. A.47 A-1 du LPF).
     */
    /** Une valeur de colonne : tabulations et sauts de ligne remplacés par une espace. */
    public static function field(mixed $value): string
    {
        return trim(preg_replace('/[\t\r\n]+/', ' ', (string) $value));
    }

    public function filename(FiscalYear $fiscalYear): string
    {
        $siren = $fiscalYear->user->siren ?? '000000000';

        return "{$siren}FEC{$fiscalYear->year}1231.txt";
    }

    /**
     * Produit le FEC de l'exercice et rend son contenu. **Rien n'est écrit sur le disque.**
     *
     * Le FEC était auparavant déposé en clair dans `storage/app/private/fec/` : c'est le
     * document le plus complet que l'application sache produire — toutes les écritures, tous
     * les montants, le SIREN — et il vivait sur le même volume que les justificatifs que le
     * coffre-fort chiffre.
     *
     * Il se reconstruit intégralement depuis `accounting_entries`, et se reconstruisait déjà à
     * chaque téléchargement : le fichier posé sur le disque était réécrit puis relu dans la
     * même requête, jamais servi ensuite. Seule la date de génération est conservée.
     */
    public function render(FiscalYear $fiscalYear): string
    {
        $entries = AccountingEntry::where('fiscal_year_id', $fiscalYear->id)
            ->orderBy('entry_date')
            ->orderBy('piece_ref')
            ->orderBy('id')
            ->get();

        $lines = [];

        // En-tête obligatoire
        $lines[] = implode("\t", self::COLUMNS);

        // Écritures — même EcritureNum pour les lignes d'une écriture équilibrée
        foreach ($entries as $entry) {
            // field() : une tabulation ou un saut de ligne dans un libellé saisi décalait
            // les colonnes du fichier (GHSA-j4gm-g8m8-93x2, point 21).
            $lines[] = implode("\t", array_map(self::field(...), [
                $entry->journal,                                          // JournalCode
                self::JOURNAL_LABELS[$entry->journal] ?? $entry->journal, // JournalLib
                str_pad((string) $entry->piece_ref, 6, '0', STR_PAD_LEFT), // EcritureNum
                $entry->entry_date->format('Ymd'),                        // EcritureDate
                $entry->account_code,                                     // CompteNum
                self::ACCOUNT_LABELS[$entry->account_code] ?? $entry->label, // CompteLib
                '',                                                       // CompAuxNum
                '',                                                       // CompAuxLib
                $entry->piece_ref ?? '',                                  // PieceRef
                $entry->entry_date->format('Ymd'),                        // PieceDate
                $entry->label,                                            // EcritureLib
                $this->formatAmount($entry->debit),                       // Debit
                $this->formatAmount($entry->credit),                      // Credit
                '',                                                       // EcritureLet
                '',                                                       // DateLet
                $entry->entry_date->format('Ymd'),                        // ValidDate
                '',                                                       // Montantdevise (vide pour EUR)
                '',                                                       // Idevise (vide pour EUR)
            ]));
        }

        $content = implode("\r\n", $lines) . "\r\n";

        $fiscalYear->update(['fec_generated_at' => now()]);

        return $content;
    }

    /**
     * Formate un montant en centimes vers le format FEC (virgule décimale, pas de séparateur milliers).
     */
    private function formatAmount(int $cents): string
    {
        if ($cents === 0) {
            return '0,00';
        }

        return number_format($cents / 100, 2, ',', '');
    }
}
