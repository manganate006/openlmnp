<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Furniture;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Loan;
use App\Models\PropertyWork;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Compteurs d'usage anonymes joints au check-in de télémétrie (clé `usage`).
 *
 * Uniquement des NOMBRES agrégés à l'échelle de l'instance et deux réglages : aucun
 * montant, aucun nom, aucune adresse, aucun e-mail, aucun identifiant d'utilisateur
 * ou de bien. Les comptes de démonstration (bacs à sable `is_demo` et compte démo
 * fixe `demo.email`, cf. User::isDemo()) et tout ce qui leur appartient sont exclus :
 * une instance qui ouvre /demo ne doit pas se compter des centaines d'« utilisateurs ».
 *
 * Chaque compteur est calculé isolément : une requête qui échoue (table ou colonne
 * absente sur une base ancienne) fait seulement disparaître ce compteur du relevé,
 * jamais le check-in. La liste exacte est documentée dans docs/INSTALLATION.md
 * (« Télémétrie ») : toute clé ajoutée ici doit l'être là-bas dans le même commit,
 * et dans la liste blanche du récepteur de la vitrine, qui ignore le reste.
 *
 * Requêtes par DB::table() et non par les modèles : les scopes globaux par
 * utilisateur (BelongsToUserScope) n'ont pas de sens hors session.
 */
class InstanceUsageService
{
    /** Fonctions d'IA comptées séparément ; toute autre valeur tombe dans `other`. */
    public const AI_FEATURES = ['documents', 'chat', 'chat_tool'];

    /** Modèles pouvant porter un justificatif (trait HasDocuments), tous rattachés à un bien. */
    private const DOCUMENTABLES = [
        Expense::class,
        Furniture::class,
        Income::class,
        Lease::class,
        Loan::class,
        PropertyWork::class,
    ];

    /**
     * @return array<string, mixed>
     */
    public function collect(): array
    {
        $since = now()->subDays(30);

        $counters = [
            'ai_enabled' => fn () => (bool) config('ai.enabled'),
            'ai_key_source' => fn () => $this->aiKeySource(),
            'ai_calls_30d' => fn () => $this->aiCalls($since),
            'ai_errors_30d' => fn () => $this->aiLogs($since)->where('status', 'error')->count(),
            'users' => fn () => $this->accounts()->where('is_linked_dossier', false)->count(),
            'linked_dossiers' => fn () => $this->accounts()->where('is_linked_dossier', true)->count(),
            'properties' => fn () => DB::table('properties')
                ->whereIn('user_id', $this->accountIds())->count(),
            'fiscal_years_with_liasse' => fn () => $this->fiscalYears()
                ->whereNotNull('tax_return_generated_at')->count(),
            'liasses_30d' => fn () => $this->fiscalYears()
                ->where('tax_return_generated_at', '>=', $since)->count(),
            'documents' => fn () => $this->documents(),
            'mcp_tokens' => fn () => $this->mcpTokens(),
        ];

        $usage = [];

        foreach ($counters as $key => $counter) {
            try {
                $usage[$key] = $counter();
            } catch (\Throwable) {
                // Table/colonne absente (base ancienne, migration en retard) : on omet.
            }
        }

        return $usage;
    }

    /**
     * D'où viendrait la clé d'IA : `instance` (AI_API_KEY renseignée), `users` (au
     * moins un compte hors démo a enregistré sa propre clé, et c'est permis) ou `none`.
     * Ne dit rien de la clé elle-même.
     */
    private function aiKeySource(): string
    {
        if (! config('ai.enabled')) {
            return 'none';
        }

        if (filled(trim((string) config('ai.api_key')))) {
            return 'instance';
        }

        if (config('ai.allow_user_keys') && $this->accounts()->whereNotNull('ai_api_key')->exists()) {
            return 'users';
        }

        return 'none';
    }

    /**
     * Appels aboutis par fonction sur 30 jours (statut `ok` du journal ai_usage_logs).
     *
     * @return array<string, int>
     */
    private function aiCalls(\DateTimeInterface $since): array
    {
        $rows = $this->aiLogs($since)
            ->where('status', 'ok')
            ->selectRaw('feature, count(*) as aggregate')
            ->groupBy('feature')
            ->pluck('aggregate', 'feature');

        $calls = array_fill_keys([...self::AI_FEATURES, 'other'], 0);

        foreach ($rows as $feature => $count) {
            $calls[in_array($feature, self::AI_FEATURES, true) ? $feature : 'other'] += (int) $count;
        }

        return $calls;
    }

    private function aiLogs(\DateTimeInterface $since): Builder
    {
        return DB::table('ai_usage_logs')
            ->where('created_at', '>=', $since)
            ->whereIn('user_id', $this->accountIds());
    }

    private function fiscalYears(): Builder
    {
        return DB::table('fiscal_years')->whereIn('user_id', $this->accountIds());
    }

    /** Justificatifs joints à une ligne d'un bien appartenant à un compte hors démo. */
    private function documents(): int
    {
        $total = 0;

        foreach (self::DOCUMENTABLES as $class) {
            $table = (new $class)->getTable();

            $total += DB::table('documents')
                ->join($table, "{$table}.id", '=', 'documents.documentable_id')
                ->join('properties', 'properties.id', '=', "{$table}.property_id")
                ->where('documents.documentable_type', $class)
                ->whereIn('properties.user_id', $this->accountIds())
                ->count();
        }

        return $total;
    }

    /** Jetons d'accès MCP non expirés, portés par un compte hors démo. */
    private function mcpTokens(): int
    {
        return DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $this->accountIds())
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();
    }

    /** Comptes hors démonstration (même définition que User::isDemo(), inversée). */
    private function accounts(): Builder
    {
        $demoEmail = config('demo.email');

        return DB::table('users')
            ->where('is_demo', false)
            ->when(filled($demoEmail), fn (Builder $q) => $q->where(
                fn (Builder $q) => $q->whereNull('email')->orWhere('email', '!=', $demoEmail)
            ));
    }

    private function accountIds(): Builder
    {
        return $this->accounts()->select('id');
    }
}
