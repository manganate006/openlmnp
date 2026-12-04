<?php

namespace App\Filament\Actions;

use App\Models\FiscalYear;
use App\Models\Loan;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Délégation d'assurance emprunteur EN COURS DE PRÊT (OP 3010, issue GitHub #27).
 *
 * `loans.insurance_monthly`/`insurance_type`/`insurance_rate` restent l'assurance INITIALE,
 * saisie à la création de l'emprunt — cette action n'y touche pas. Elle gère uniquement les
 * CHANGEMENTS (`loan_insurance_periods`), chacun avec sa date d'effet : l'échéancier théorique
 * est entièrement régénéré pour en tenir compte (`LoanService::generateSchedule()`).
 *
 * ⚠️ N'a de sens que sur un tableau THÉORIQUE : un tableau IMPORTÉ depuis la banque porte déjà
 * le réel (différé, assurance dégressive) et `generateSchedule()` refuse de l'écraser sans
 * confirmation explicite (action séparée « Recalculer le tableau théorique ») — masquée ici
 * plutôt que proposée pour rien.
 */
class ManageInsurancePeriodsAction
{
    public const NAME = 'manage_insurance_periods';

    /**
     * @param  Closure(): ?Loan  $resolver  l'emprunt affiché, rappelé à chaque évaluation
     *                                      (comme `RecordTransmissionAction::forYear()`)
     */
    public static function forLoan(Closure $resolver): Action
    {
        return Action::make(self::NAME)
            ->label('Changements d\'assurance')
            ->icon('heroicon-o-shield-check')
            ->color('gray')
            // Un tableau importé porte déjà le réel : régénérer à partir de périodes
            // théoriques l'écraserait silencieusement si l'action restait proposée.
            ->visible(fn () => ($loan = $resolver()) !== null && ! $loan->hasImportedSchedule())
            ->modalHeading('Délégation d\'assurance en cours de prêt')
            ->modalDescription(
                'L\'assurance initiale de l\'emprunt (saisie à sa création) reste inchangée. '
                . 'Ajoutez ici chaque changement — nouvel assureur, nouveau taux — avec sa date '
                . 'd\'effet : l\'échéancier théorique est recalculé en conséquence à partir de '
                . 'cette date, et les exercices non clôturés sont mis à jour.'
            )
            ->modalSubmitActionLabel('Enregistrer')
            ->schema([
                Placeholder::make('initial_insurance')
                    ->label('Assurance initiale (inchangée)')
                    ->content(function () use ($resolver) {
                        $loan = $resolver();
                        if ($loan === null) {
                            return '—';
                        }

                        return $loan->insurance_type === Loan::INSURANCE_VARIABLE
                            ? $loan->insurance_rate . ' %/an sur le capital restant dû'
                            : $loan->insurance_monthly_euros . ' €/mois';
                    }),
                Repeater::make('periods')
                    ->label('Changements d\'assurance')
                    ->schema([
                        DatePicker::make('effective_date')
                            ->label('Date d\'effet')
                            ->required()
                            ->displayFormat('d/m/Y')
                            // Un changement, pas une redéfinition du jour 1 : toujours
                            // strictement après la mise en place de l'emprunt.
                            ->minDate(fn () => $resolver()?->start_date?->copy()->addDay())
                            ->helperText('La date à laquelle la nouvelle assurance prend effet (ex : date de résiliation de l\'ancien contrat).'),
                        Select::make('insurance_type')
                            ->label('Type d\'assurance')
                            ->options(Loan::insuranceTypeLabels())
                            ->default(Loan::INSURANCE_FIXED)
                            ->required()
                            ->live(),
                        TextInput::make('insurance_monthly')
                            ->label('Montant mensuel')
                            ->suffix('€/mois')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->default(0)
                            ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : '0')
                            ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                            ->visible(fn ($get) => ($get('insurance_type') ?? Loan::INSURANCE_FIXED) === Loan::INSURANCE_FIXED),
                        TextInput::make('insurance_rate')
                            ->label('Taux annuel')
                            ->suffix('%')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.001)
                            ->default(0)
                            ->visible(fn ($get) => ($get('insurance_type') ?? Loan::INSURANCE_FIXED) === Loan::INSURANCE_VARIABLE),
                    ])
                    ->addActionLabel('Ajouter un changement')
                    ->defaultItems(0)
                    ->reorderable(false)
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => self::itemLabel($state))
                    // Deux changements à la même date sont ambigus : lequel s'applique ?
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        $dates = [];
                        foreach ((array) $value as $row) {
                            $date = $row['effective_date'] ?? null;
                            if (blank($date)) {
                                continue;
                            }
                            if (in_array($date, $dates, true)) {
                                $fail('Deux changements ne peuvent pas porter la même date d\'effet.');

                                return;
                            }
                            $dates[] = $date;
                        }
                    }),
            ])
            ->fillForm(fn () => ['periods' => self::formState($resolver())])
            ->action(fn (array $data) => self::save($resolver(), $data));
    }

    private static function itemLabel(array $state): ?string
    {
        $date = filled($state['effective_date'] ?? null)
            ? Carbon::parse($state['effective_date'])->format('d/m/Y')
            : '—';

        if (($state['insurance_type'] ?? Loan::INSURANCE_FIXED) === Loan::INSURANCE_VARIABLE) {
            return $date . ' — ' . ($state['insurance_rate'] ?? '0') . ' %/an';
        }

        $monthly = (float) ($state['insurance_monthly'] ?? 0);

        return $date . ' — ' . number_format($monthly, 2, ',', ' ') . ' €/mois';
    }

    /** @return list<array<string, mixed>> */
    private static function formState(?Loan $loan): array
    {
        if ($loan === null) {
            return [];
        }

        return $loan->insurancePeriods->map(fn ($period) => [
            'effective_date' => $period->effective_date->toDateString(),
            'insurance_type' => $period->insurance_type,
            'insurance_monthly' => $period->insurance_monthly,
            'insurance_rate' => (string) $period->insurance_rate,
        ])->all();
    }

    private static function save(?Loan $loan, array $data): void
    {
        if ($loan === null || $loan->hasImportedSchedule()) {
            return;
        }

        $loan->insurancePeriods()->delete();

        foreach ($data['periods'] ?? [] as $row) {
            $loan->insurancePeriods()->create([
                'effective_date' => $row['effective_date'],
                'insurance_type' => $row['insurance_type'] ?? Loan::INSURANCE_FIXED,
                'insurance_monthly' => (int) ($row['insurance_monthly'] ?? 0),
                'insurance_rate' => $row['insurance_rate'] ?? '0',
            ]);
        }

        app(LoanService::class)->generateSchedule($loan->refresh());

        // Les exercices figent leurs totaux (données dérivées stockées) : sans ce recalcul,
        // l'utilisateur continuerait de voir les anciens montants d'assurance déduits.
        $userId = $loan->property?->user_id;
        $recalculated = $userId !== null ? app(FiscalYearService::class)->recalculateDrafts($userId) : 0;
        $hasClosedYears = $userId !== null && FiscalYear::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('status', FiscalYear::STATUS_CLOSED)
            ->exists();

        $body = count($data['periods'] ?? []) > 0
            ? 'Échéancier recalculé avec ' . count($data['periods']) . ' changement(s) d\'assurance.'
            : 'Échéancier recalculé avec l\'assurance initiale seule (tous les changements ont été retirés).';

        if ($recalculated > 0) {
            $body .= ' ' . $recalculated . ' exercice(s) en cours mis à jour.';
        }

        if ($hasClosedYears) {
            $body .= ' Les exercices clôturés ne sont jamais recalculés automatiquement.';
        }

        Notification::make()
            ->title('Assurance emprunteur mise à jour')
            ->body($body)
            ->success()
            ->send();
    }
}
