<?php

namespace App\Filament\Actions;

use App\Models\FiscalYear;
use App\Support\SocialContributions;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;

/**
 * Forcer, pour un exercice, l'affiliation aux cotisations sociales des indépendants (OP 2941).
 *
 * Par défaut l'application la déduit des recettes de courte durée (`SocialContributions`).
 * Le réglage sert quand la déduction ne peut pas savoir : un bien mixte dont la part courte
 * durée n'est pas isolable, un seuil apprécié sur un autre périmètre que ce compte, ou une
 * affiliation déjà constatée par l'Urssaf. `fiscal_years.social_contributions_override` :
 * `null` = automatique, `true` / `false` = forcé.
 */
class SocialContributionsAction
{
    public const NAME = 'social_contributions';

    private const AUTO = 'auto';
    private const YES = 'yes';
    private const NO = 'no';

    /** @param  Closure(): ?FiscalYear  $resolver  l'exercice affiché, réévalué à chaque appel */
    public static function forYear(Closure $resolver): Action
    {
        return Action::make(self::NAME)
            ->label('Cotisations sociales')
            ->icon('heroicon-o-scale')
            ->color(fn () => ($resolver()?->social_contributions_override) === null ? 'gray' : 'warning')
            ->visible(fn () => $resolver() !== null)
            ->modalHeading('Êtes-vous affilié aux cotisations sociales des indépendants ?')
            ->modalDescription(function () use ($resolver) {
                $fy = $resolver();
                if ($fy === null) {
                    return null;
                }
                $receipts = SocialContributions::shortTermReceipts((int) $fy->user_id, (int) $fy->year);

                return 'Un loueur en meublé de courte durée dont les recettes dépassent 23 000 € sur l\'année '
                    . 'est affilié à la sécurité sociale des indépendants : ses revenus supportent des '
                    . 'cotisations sociales, pas les prélèvements sociaux de 18,6 %, et se déclarent en '
                    . '5NM ou 5WE. Recettes de courte durée saisies pour ' . $fy->year . ' : '
                    . number_format($receipts / 100, 0, ',', ' ') . ' €.';
            })
            ->modalSubmitActionLabel('Enregistrer')
            ->fillForm(fn () => ['mode' => self::toMode($resolver()?->social_contributions_override)])
            ->schema([
                Radio::make('mode')
                    ->label('Réglage pour cet exercice')
                    ->options([
                        self::AUTO => 'Automatique : d\'après mes recettes de courte durée (recommandé)',
                        self::YES => 'Oui, je suis affilié : mes revenus supportent des cotisations sociales',
                        self::NO => 'Non, je ne suis pas affilié',
                    ])
                    ->required(),
            ])
            ->action(function (array $data) use ($resolver) {
                $fy = $resolver();
                if ($fy === null) {
                    return;
                }
                $fy->update(['social_contributions_override' => self::fromMode($data['mode'] ?? self::AUTO)]);

                $subject = SocialContributions::isSubject((int) $fy->user_id, (int) $fy->year, $fy->fresh());
                Notification::make()
                    ->title('Réglage enregistré — exercice ' . $fy->year)
                    ->body($subject
                        ? 'Résultat à déclarer en 5NM (bénéfice) ou 5WE (déficit), sans prélèvements sociaux.'
                        : 'Résultat à déclarer en 5NA (bénéfice) ou 5NY (déficit), soumis aux prélèvements sociaux.')
                    ->success()
                    ->send();
            });
    }

    private static function toMode(?bool $override): string
    {
        return match ($override) {
            null => self::AUTO,
            true => self::YES,
            false => self::NO,
        };
    }

    private static function fromMode(string $mode): ?bool
    {
        return match ($mode) {
            self::YES => true,
            self::NO => false,
            default => null,
        };
    }
}
