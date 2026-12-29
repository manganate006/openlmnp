<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FiscalYears\FiscalYearResource;
use App\Services\AirbnbNetImportRepairService;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/**
 * Signale au loueur ses recettes Airbnb importées au montant net de la commission (défaut
 * des versions antérieures à 2.7.1, voir `AirbnbNetImportRepairService`), exercice par
 * exercice, avec un bouton « Corriger » qu'il valide lui-même.
 *
 * Affiché sur le tableau de bord (découverte automatique des widgets) et en tête de l'écran
 * des recettes (`ListIncomes::getHeaderWidgets()`). Rien ne s'affiche sur un compte sans
 * recette touchée, c'est-à-dire sur presque tous.
 *
 * Exercice clôturé : aucun bouton, rien n'est réécrit. L'encart explique qu'il faut rouvrir
 * l'exercice pour corriger, et qu'une déclaration déjà déposée peut appeler une déclaration
 * rectificative ; il ne dit pas si c'est le cas, ce qui dépend de la situation de chacun.
 */
class AirbnbNetImportNotice extends Widget
{
    use Concerns\HiddenForMemberPrincipal {
        canView as visibleForAccount;
    }

    protected static ?int $sort = -1;

    // Un avertissement s'affiche avec la page, pas après le chargement paresseux des widgets.
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.airbnb-net-import-notice';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return static::visibleForAccount() && Auth::check() && static::summary() !== [];
    }

    /**
     * @return list<array{year: int, count: int, before: int, after: int, fees: int, closed: bool}>
     */
    public static function summary(): array
    {
        $userId = Auth::id();

        // Une seule détection par requête, partagée entre `canView()` et la vue.
        return once(fn () => $userId ? app(AirbnbNetImportRepairService::class)->summary($userId) : []);
    }

    public function correct(int $year): void
    {
        $result = app(AirbnbNetImportRepairService::class)->repair((int) Auth::id(), $year);

        if ($result['corrected'] === 0) {
            Notification::make()
                ->title('Aucune recette à corriger pour ' . $year)
                ->body($result['skipped_closed'] !== [] ? 'Cet exercice est clôturé : rouvrez-le d\'abord.' : null)
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title($result['corrected'] . ' recette(s) corrigée(s) pour ' . $year)
            ->body('Chaque recette porte maintenant son montant brut. Les exercices en brouillon ont été recalculés.')
            ->success()
            ->send();

        // Le tableau des recettes et les totaux du tableau de bord sont d'autres composants :
        // on recharge la page pour qu'ils relisent les montants corrigés.
        $this->js('window.location.reload()');
    }

    public function fiscalYearsUrl(): string
    {
        return FiscalYearResource::getUrl('index');
    }
}
