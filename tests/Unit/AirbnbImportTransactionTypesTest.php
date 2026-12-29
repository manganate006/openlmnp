<?php

use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Services\AirbnbImportService;
use Illuminate\Http\UploadedFile;

/**
 * L'export « Historique des transactions » d'Airbnb porte une colonne `Type` à quatre
 * valeurs (`Payout`, `Réservation`, `Régularisation`, `Versement de résolution`) : ce ne
 * sont PAS des doublons, elles se complètent. `Payout` est le virement bancaire qui
 * RÈGLE une ou plusieurs lignes `Réservation` déjà détaillées (montant brut + commission) :
 * importer les deux compte la même recette deux fois. Vérifié sur un export réel
 * (`_admin/data/airbnb-csv/`, données gitignorées) : 60 lignes `Payout`, 59 `Réservation`,
 * les données ci-dessous sont INVENTÉES pour ce test.
 *
 * ⚠️ « Montant » est NET de la commission (« Revenus bruts » = « Montant » + « Frais de
 * service », et un `Payout` égale la somme des « Montant » qu'il règle) : les montants
 * des lignes ci-dessous sont écrits nets, et la recette attendue est le brut. Jusqu'au
 * 29/12/2026, ces données inventées écrivaient le brut dans « Montant », ce qui masquait
 * une commission retirée deux fois du résultat (recette de la bêta v3).
 *
 * Le même export révèle aussi deux pièges adjacents, corrigés dans le même commit :
 *   - le libellé réel de la colonne commission est « Frais de service », SANS « hôte » —
 *     absent, il faisait conclure à tort au format « Réservations » (sans commission) ;
 *   - un même code de confirmation porte parfois PLUSIEURS lignes `Réservation`
 *     légitimement distinctes (acompte puis solde) : dédoublonner sur le seul code en
 *     perdrait une.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->service = new AirbnbImportService();

    $this->property = Property::forceCreate([
        'user_id' => $this->user->id,
        'name' => 'Villa Test',
        'address' => '1 rue Test',
        'city' => 'Nice',
        'postal_code' => '06000',
        'type' => 'house',
        'total_area' => 100,
        'rented_area' => 100,
        'acquisition_date' => '2020-01-01',
        'acquisition_price' => 50000000,
        'notary_fees' => 0,
        'land_percentage' => 15,
        'rental_start_date' => '2023-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
});

/** @param array<int, array<string, string>> $rows */
function transactionsCsv(array $rows): string
{
    $header = [
        'Date', 'Arrivée au plus tard le', 'Type', 'Code de confirmation',
        'Date de réservation', 'Date de début', 'Date de fin', 'Nuits', 'Voyageur',
        'Logement', 'Détails', 'Code de référence', 'Devise', 'Montant', 'Versé',
        'Frais de service', 'Frais de Versement sur carte bancaire', 'Frais de ménage',
        'Revenus bruts', 'Taxes reversées par Airbnb', 'Année des revenus',
    ];

    $lines = [implode(',', $header)];

    foreach ($rows as $row) {
        $line = [];
        foreach ($header as $column) {
            $value = $row[$column] ?? '';
            $line[] = str_contains($value, ',') ? '"' . $value . '"' : $value;
        }
        $lines[] = implode(',', $line);
    }

    return implode("\n", $lines) . "\n";
}

it('does not count a Payout row on top of the Réservation rows it settles', function () {
    $csv = transactionsCsv([
        // Un virement qui règle les deux réservations ci-dessous — informatif
        // seulement, ne doit produire AUCUN revenu.
        ['Date' => '2026-02-05', 'Type' => 'Payout', 'Devise' => 'EUR', 'Versé' => '283.55', 'Année des revenus' => '2026'],
        ['Date' => '2026-02-01', 'Type' => 'Réservation', 'Code de confirmation' => 'SYN001', 'Devise' => 'EUR', 'Montant' => '144.45', 'Frais de service' => '5.55', 'Année des revenus' => '2026'],
        ['Date' => '2026-02-03', 'Type' => 'Réservation', 'Code de confirmation' => 'SYN002', 'Devise' => 'EUR', 'Montant' => '139.10', 'Frais de service' => '5.35', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $result = $this->service->import($file, $this->property);

    expect($result['imported'])->toBe(2)
        ->and($result['errors'])->toBe([]);

    // Recette totale = les deux `Réservation`, jamais + le `Payout` qui les règle.
    expect((int) Income::where('property_id', $this->property->id)->sum('amount'))->toBe(15000 + 14445);
});

it('reports a skipped Payout row explicitly in the preview instead of silently dropping it', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-02-05', 'Type' => 'Payout', 'Devise' => 'EUR', 'Versé' => '288.90', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $result = $this->service->preview($file, $this->property);

    expect($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['skipped'])->toBeTrue()
        ->and($result['rows'][0]['skip_reason'])->toContain('Payout');
});

it('maps the real "Frais de service" commission column, without "hôte", and reports the transactions format', function () {
    $this->property->update(['airbnb_commission_rate' => 3.6]);

    $csv = transactionsCsv([
        ['Date' => '2026-03-01', 'Type' => 'Réservation', 'Code de confirmation' => 'FEE001', 'Devise' => 'EUR', 'Montant' => '192.80', 'Frais de service' => '7.20', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $preview = $this->service->preview($file, $this->property);

    // Format « Historique des transactions » correctement reconnu : aucun avertissement
    // n'invite à changer d'export puisque c'est déjà le bon.
    expect(implode(' ', $preview['warnings']))->not->toContain('Format « Réservations » détecté');

    $this->service->import($file, $this->property);

    $income = Income::where('reservation_ref', 'FEE001')->firstOrFail();
    expect($income->amount)->toBe(20000)
        ->and($income->platform_fee)->toBe(720);
});

/**
 * Même export réel (`_admin/data/airbnb-csv/airbnb_transactions_2023-2026.csv`) : la
 * colonne « Taxes reversées par Airbnb » porte une valeur non nulle sur chaque ligne
 * `Réservation`, jamais sur les `Payout`. Décision de Jérémie du 06/11 : elle doit être
 * captée dans `incomes.tourist_tax` sans jamais entrer dans le calcul de `amount` (loyer
 * brut, ligne 218 du 2033-B) ni de `platform_fee` (commission, ligne 242) — c'est un
 * pass-through pour la commune, pas une recette du loueur.
 */
it('captures the real "Taxes reversées par Airbnb" column on the transactions export, without inflating the rent amount', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-09-01', 'Type' => 'Réservation', 'Code de confirmation' => 'TAXTX01', 'Devise' => 'EUR', 'Montant' => '192.80', 'Frais de service' => '7.20', 'Taxes reversées par Airbnb' => '3.30', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $result = $this->service->import($file, $this->property);

    expect($result['imported'])->toBe(1);

    $income = Income::where('reservation_ref', 'TAXTX01')->firstOrFail();
    expect($income->amount)->toBe(20000)
        ->and($income->platform_fee)->toBe(720)
        ->and($income->tourist_tax)->toBe(330);
});

it('keeps two Réservation lines sharing the same confirmation code when their amounts differ (deposit then balance)', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-04-01', 'Type' => 'Réservation', 'Code de confirmation' => 'SPLIT01', 'Devise' => 'EUR', 'Montant' => '48.15', 'Frais de service' => '1.85', 'Année des revenus' => '2026'],
        ['Date' => '2026-04-20', 'Type' => 'Réservation', 'Code de confirmation' => 'SPLIT01', 'Devise' => 'EUR', 'Montant' => '433.35', 'Frais de service' => '16.65', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $result = $this->service->import($file, $this->property);

    expect($result['imported'])->toBe(2)
        ->and(Income::where('reservation_ref', 'SPLIT01')->count())->toBe(2)
        ->and((int) Income::where('reservation_ref', 'SPLIT01')->sum('amount'))->toBe(5000 + 45000);
});

it('does not recreate duplicates when the exact same file is imported twice', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-05-01', 'Type' => 'Réservation', 'Code de confirmation' => 'DUP001', 'Devise' => 'EUR', 'Montant' => '86.67', 'Frais de service' => '3.33', 'Année des revenus' => '2026'],
    ]);

    $first = UploadedFile::fake()->createWithContent('transactions1.csv', $csv);
    $this->service->import($first, $this->property);

    $second = UploadedFile::fake()->createWithContent('transactions2.csv', $csv);
    $result = $this->service->import($second, $this->property);

    expect($result['imported'])->toBe(0)
        ->and(Income::where('reservation_ref', 'DUP001')->count())->toBe(1);
});

it('imports a resolution payout sharing its confirmation code with an earlier reservation, instead of dropping it as a duplicate', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-06-01', 'Type' => 'Réservation', 'Code de confirmation' => 'RES001', 'Devise' => 'EUR', 'Montant' => '288.90', 'Frais de service' => '11.10', 'Année des revenus' => '2026'],
        // Même code de confirmation, mais un versement DISTINCT (remboursement AirCover),
        // à une autre date et pour un autre montant.
        ['Date' => '2026-07-15', 'Type' => 'Versement de résolution', 'Code de confirmation' => 'RES001', 'Devise' => 'EUR', 'Montant' => '42.00', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $result = $this->service->import($file, $this->property);

    expect($result['imported'])->toBe(2)
        ->and(Income::where('reservation_ref', 'RES001')->count())->toBe(2)
        ->and((int) Income::where('reservation_ref', 'RES001')->sum('amount'))->toBe(30000 + 4200);
});

it('skips a negative Régularisation row and names its type in the reason, rather than a generic message', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-08-01', 'Type' => 'Régularisation', 'Code de confirmation' => 'REG001', 'Devise' => 'EUR', 'Montant' => '-48.20', 'Frais de service' => '1.80', 'Année des revenus' => '2026'],
    ]);

    $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);
    $preview = $this->service->preview($file, $this->property);

    expect($preview['rows'])->toHaveCount(1)
        ->and($preview['rows'][0]['skipped'])->toBeTrue()
        ->and($preview['rows'][0]['skip_reason'])->toContain('Régularisation');

    $result = $this->service->import($file, $this->property);
    expect($result['imported'])->toBe(0)
        ->and(Income::where('reservation_ref', 'REG001')->exists())->toBeFalse();
});

// === Régularisation d'une réservation (2.7.1) ===
//
// Forme d'une ligne réelle, montants et code INVENTÉS : une `Régularisation` porte le code
// et les dates de séjour de sa `Réservation`, un « Montant » négatif, la commission rendue en
// « Frais de service » POSITIF, « Revenus bruts » vide et la taxe de séjour reprise en
// négatif. La recette brute diminue de « Montant » − « Frais de service ».

/** @return list<array<string, string>> */
function reservationEtRegularisation(): array
{
    $stay = ['Code de confirmation' => 'HMTEST0001', 'Date de réservation' => '03/02/2026', 'Date de début' => '03/05/2026', 'Date de fin' => '03/09/2026', 'Nuits' => '4', 'Voyageur' => 'Voyageur Test', 'Logement' => 'Studio test', 'Devise' => 'EUR', 'Année des revenus' => '2026'];

    return [
        ['Date' => '03/06/2026', 'Type' => 'Réservation', 'Montant' => '289.20', 'Frais de service' => '10.80', 'Frais de ménage' => '40.00', 'Revenus bruts' => '300.00', 'Taxes reversées par Airbnb' => '12.00'] + $stay,
        ['Date' => '03/20/2026', 'Type' => 'Régularisation', 'Montant' => '-48.20', 'Frais de service' => '1.80', 'Frais de ménage' => '0.00', 'Taxes reversées par Airbnb' => '-2.00'] + $stay,
        ['Date' => '03/20/2026', 'Type' => 'Payout', 'Devise' => 'EUR', 'Versé' => '241.00', 'Détails' => 'Transfert vers Titulaire Test, IBAN 0000 (EUR)'],
    ];
}

it('montre la régularisation dans l\'aperçu avec le brut et la commission à retirer de la réservation', function () {
    $preview = $this->service->preview(
        UploadedFile::fake()->createWithContent('transactions.csv', transactionsCsv(reservationEtRegularisation())),
        $this->property,
    );

    $adjustment = collect($preview['rows'])->firstWhere('adjustment', true);

    expect($preview['rows'])->toHaveCount(3)
        ->and($adjustment)->not->toBeNull()
        ->and($adjustment['skipped'])->toBeTrue()
        ->and($adjustment['date'])->toBe('2026-03-20')
        // −48,20 € versés en moins, dont 1,80 € de commission rendue : 50,00 € de recette brute.
        ->and($adjustment['amount'])->toBe(-5000)
        ->and($adjustment['host_fee'])->toBe(-180)
        ->and($adjustment['skip_reason'])->toContain('HMTEST0001')
        ->and($adjustment['skip_reason'])->toContain("50,00\u{00A0}€")
        ->and($adjustment['skip_reason'])->toContain("1,80\u{00A0}€")
        ->and($adjustment['skip_reason'])->toContain('pas une charge')
        ->and(collect($preview['warnings'])->filter(fn ($w) => str_contains($w, 'Régularisation')))->toHaveCount(1);
});

it('n\'importe la régularisation ni comme charge ni comme recette négative', function () {
    $result = $this->service->import(
        UploadedFile::fake()->createWithContent('transactions.csv', transactionsCsv(reservationEtRegularisation())),
        $this->property,
    );

    $incomes = Income::where('reservation_ref', 'HMTEST0001')->get();

    expect($result['imported'])->toBe(1)
        ->and($incomes)->toHaveCount(1)
        ->and((int) $incomes->first()->amount)->toBe(30000)
        ->and((int) $incomes->first()->platform_fee)->toBe(1080)
        ->and(Income::where('amount', '<', 0)->exists())->toBeFalse()
        ->and(\App\Models\Expense::count())->toBe(0);
});

it('liste aussi, avec sa raison, une ligne sans montant au lieu de la compter en creux', function () {
    $preview = $this->service->preview(
        UploadedFile::fake()->createWithContent('transactions.csv', transactionsCsv([
            ['Date' => '2026-03-06', 'Type' => 'Réservation', 'Code de confirmation' => 'HMTEST0002', 'Devise' => 'EUR', 'Année des revenus' => '2026'],
        ])),
        $this->property,
    );

    expect($preview['skipped'])->toBe(0)
        ->and($preview['rows'])->toHaveCount(1)
        ->and($preview['rows'][0]['skipped'])->toBeTrue()
        ->and($preview['rows'][0]['confirmation'])->toBe('HMTEST0002')
        ->and($preview['rows'][0]['skip_reason'])->toContain('aucun montant');
});

// === Montant net, recette brute (recette de la bêta v3, 29/12/2026) ===

it('prend la colonne « Revenus bruts » pour la recette quand elle est remplie', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-04-30', 'Type' => 'Réservation', 'Code de confirmation' => 'GRS001', 'Devise' => 'EUR', 'Montant' => '289.20', 'Frais de service' => '10.80', 'Frais de ménage' => '50.00', 'Revenus bruts' => '300.00', 'Année des revenus' => '2026'],
        ['Date' => '2026-05-02', 'Type' => 'Payout', 'Devise' => 'EUR', 'Versé' => '289.20', 'Année des revenus' => '2026'],
    ]);

    $this->service->import(UploadedFile::fake()->createWithContent('transactions.csv', $csv), $this->property);

    $income = Income::where('reservation_ref', 'GRS001')->firstOrFail();
    // Recette brute 300,00 €, commission 10,80 €, et le net retombe sur le virement.
    expect((int) $income->amount)->toBe(30000)
        ->and((int) $income->platform_fee)->toBe(1080)
        ->and((int) $income->amount - (int) $income->platform_fee)->toBe(28920);
});

it('reconstitue le brut par Montant + Frais de service sans colonne « Revenus bruts »', function () {
    $csv = transactionsCsv([
        ['Date' => '2026-04-30', 'Type' => 'Réservation', 'Code de confirmation' => 'GRS002', 'Devise' => 'EUR', 'Montant' => '289.20', 'Frais de service' => '10.80', 'Année des revenus' => '2026'],
    ]);

    $preview = $this->service->preview(UploadedFile::fake()->createWithContent('transactions.csv', $csv), $this->property);

    expect($preview['rows'][0]['amount'])->toBe(30000)
        ->and($preview['rows'][0]['host_fee'])->toBe(1080);
});

it('reconnaît une recette importée avant la correction, enregistrée au montant net', function () {
    Income::create([
        'property_id' => $this->property->id, 'income_date' => '2026-04-30', 'amount' => 28920,
        'platform_fee' => 1080, 'source' => 'airbnb', 'reservation_ref' => 'LEG001',
    ]);

    $csv = transactionsCsv([
        ['Date' => '2026-04-30', 'Type' => 'Réservation', 'Code de confirmation' => 'LEG001', 'Devise' => 'EUR', 'Montant' => '289.20', 'Frais de service' => '10.80', 'Revenus bruts' => '300.00', 'Année des revenus' => '2026'],
    ]);

    $result = $this->service->import(UploadedFile::fake()->createWithContent('transactions.csv', $csv), $this->property);

    expect($result['imported'])->toBe(0)
        ->and(Income::where('reservation_ref', 'LEG001')->count())->toBe(1);
});
