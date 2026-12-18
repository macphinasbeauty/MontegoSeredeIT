<?php

namespace App\Models;

use App\Services\FirestoreService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class MontegMeal extends Model
{
    use HasFactory;

    protected $table = 'montego_meals';

    protected $fillable = [
        'name',
        'category',
        'price',
        'delivery_price',
        'delivery_minutes',
        'restaurant',
        'description',
        'image_url',
        'cuisine_tag',
        'customization_groups',
        'topping_options',
        'available',
        'featured',
        'most_loved',
        'today_offer',
        'is_new',
        'firebase_id',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'available' => 'boolean',
        'featured' => 'boolean',
        'most_loved' => 'boolean',
        'today_offer' => 'boolean',
        'is_new' => 'boolean',
        'customization_groups' => 'array',
        'topping_options' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Expose sync state to the admin UI without an extra column: a meal is
     * "in the app" once a Firestore document id has been stored for it.
     */
    protected $appends = ['firebase_synced', 'delivery_fee'];

    public function getFirebaseSyncedAttribute(): bool
    {
        return !empty($this->firebase_id);
    }

    /**
     * delivery_price is a free-text column that historically holds values like
     * "KSh 150". Expose the number so the admin UI and cart can do arithmetic.
     */
    public function getDeliveryFeeAttribute(): float
    {
        $raw = $this->attributes['delivery_price'] ?? null;

        if ($raw === null || $raw === '') {
            return 0.0;
        }

        if (is_numeric($raw)) {
            return round((float) $raw, 2);
        }

        $digits = preg_replace('/[^0-9.\-]/', '', (string) $raw);

        return is_numeric($digits) ? round((float) $digits, 2) : 0.0;
    }

    public function scopeAvailable($query)
    {
        return $query->where('available', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('featured', true);
    }

    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Meals that never made it to the app (no Firestore document id yet).
     */
    public function scopeNotPublished($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('firebase_id')->orWhere('firebase_id', '');
        });
    }

    /**
     * "KSh 150" as the app renders it. The column holds either a number or
     * legacy free text, so both are normalised through delivery_fee.
     */
    public function deliveryPriceLabel(): string
    {
        $fee = $this->delivery_fee;

        $formatted = fmod($fee, 1.0) === 0.0
            ? number_format($fee, 0, '.', '')
            : number_format($fee, 2, '.', '');

        return 'KSh ' . $formatted;
    }

    /**
     * The camelCase document the mobile app reads from Firestore
     * (collection: montego_meals). Keep this the single source of truth:
     * the admin page and the public API both publish through it.
     */
    public function toFirestorePayload(): array
    {
        return [
            'name'                => $this->name,
            'restaurant'          => $this->restaurant,
            'imageUrl'            => $this->image_url,
            'rating'              => (float) ($this->rating ?? 0),
            'deliveryMinutes'     => (int) ($this->delivery_minutes ?? 30),
            'deliveryPrice'       => $this->deliveryPriceLabel(),
            'deliveryFee'         => $this->delivery_fee,
            'price'               => (float) $this->price,
            'description'         => $this->description,
            'category'            => $this->category,
            'cuisineTag'          => $this->cuisine_tag,
            'customizationGroups' => $this->customization_groups ?? [],
            'toppingOptions'      => $this->topping_options ?? [],
            'mostLoved'           => (bool) $this->most_loved,
            'todayOffer'          => (bool) $this->today_offer,
            'isNew'               => (bool) $this->is_new,
            'available'           => (bool) $this->available,
            'featured'            => (bool) $this->featured,
            // A real Firestore Timestamp: the app sorts the menu by this field,
            // and a document whose createdAt is another type is dropped from
            // ordered query results.
            'createdAt'           => [
                'timestampValue' => ($this->created_at ?? now())->toAtomString(),
            ],
        ];
    }

    /**
     * Push this meal to the app copy in Firestore and remember the document id.
     * Returns true only when the write is confirmed.
     */
    public function publishToApp(): bool
    {
        $firebaseId = FirestoreService::writeMeal($this->toFirestorePayload(), $this->firebase_id);

        if (!$firebaseId) {
            return false;
        }

        if ($firebaseId !== $this->firebase_id) {
            $this->forceFill(['firebase_id' => $firebaseId])->save();
        }

        return true;
    }

    /**
     * Remove this meal's document from the app copy.
     */
    public function unpublishFromApp(): bool
    {
        if (!$this->firebase_id) {
            return true;
        }

        return FirestoreService::deleteMeal($this->firebase_id);
    }
}
