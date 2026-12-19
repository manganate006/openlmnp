<?php

namespace App\Models;

use App\Helpers\TvaHelper;
use App\Models\Concerns\HasDocuments;
use App\Models\Scopes\BelongsToUserThroughPropertyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ScopedBy([BelongsToUserThroughPropertyScope::class])]
class Income extends Model
{
    use HasDocuments;

    public const SOURCE_AIRBNB     = 'airbnb';
    public const SOURCE_BOOKING    = 'booking';
    public const SOURCE_ABRITEL    = 'abritel';
    public const SOURCE_DIRECT     = 'direct';
    public const SOURCE_LEASE_RENT = 'lease_rent';
    public const SOURCE_OTHER      = 'other';

    /** Loyer ou assimilé (défaut) : un produit de la location, perçu d'un tiers. */
    public const NATURE_RENT = 'rent';

    /**
     * Avantage en nature (occupation personnelle, art. 38 CGI) : valeur locative réelle
     * retenue pour les périodes où le loueur a occupé lui-même le bien inscrit au bilan
     * (BOI-BIC-CHAMP-40-20 § 59 ; CE 16/04/1980 n° 10828). Ni commission de plateforme, ni
     * TVA, ni encaissement bancaire — `booted()` le garantit quelle que soit la voie de
     * saisie (formulaire, MCP, import).
     */
    public const NATURE_PRIVATE_USE = 'private_use';

    protected $fillable = [
        'property_id',
        'lease_id',
        'income_date',
        'paid_date',
        'amount',
        'charges_amount',
        'nature',
        'tva_rate',
        'amount_ht',
        'tva_collected',
        'platform_fee',
        'tourist_tax',
        'source',
        'reservation_ref',
        'guest_name',
        'checkin_date',
        'checkout_date',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (Income $income) {
            if ($income->nature === self::NATURE_PRIVATE_USE) {
                // Avantage en nature : pas de commission (aucune plateforme n'intervient) et
                // pas de TVA (exonérée) — forcés ici, seule source de vérité, pour que la
                // règle tienne quelle que soit la voie d'écriture.
                $income->platform_fee = 0;
                $income->tva_rate = 0;
                $income->source = self::SOURCE_OTHER;
            }

            $result = TvaHelper::fromTtc((int) $income->amount, (int) $income->tva_rate);
            $income->amount_ht = $result['ht'];
            $income->tva_collected = $result['tva'];
        });
    }

    protected function casts(): array
    {
        return [
            'income_date'   => 'date',
            'paid_date'     => 'date',
            'checkin_date'  => 'date',
            'checkout_date' => 'date',
        ];
    }

    public static function sourceLabels(): array
    {
        return [
            self::SOURCE_AIRBNB     => 'Airbnb',
            self::SOURCE_BOOKING    => 'Booking.com',
            self::SOURCE_ABRITEL    => 'Abritel',
            self::SOURCE_DIRECT     => 'Direct',
            self::SOURCE_LEASE_RENT => 'Loyer (location longue durée)',
            self::SOURCE_OTHER      => 'Autre',
        ];
    }

    public static function natureLabels(): array
    {
        return [
            self::NATURE_RENT        => 'Loyer',
            self::NATURE_PRIVATE_USE => 'Occupation personnelle (avantage en nature)',
        ];
    }

    public function getNetAmountAttribute(): string
    {
        return bcsub((string) $this->amount, (string) $this->platform_fee, 0);
    }

    public function getAmountEurosAttribute(): string
    {
        return bcdiv((string) $this->amount, '100', 2);
    }

    public function getAmountHtEurosAttribute(): string
    {
        return bcdiv((string) $this->amount_ht, '100', 2);
    }

    public function getTvaCollectedEurosAttribute(): string
    {
        return bcdiv((string) $this->tva_collected, '100', 2);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** Le bail dont ce loyer a été généré, ou null pour une recette saisie à la main. */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }
}
