<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MontegMeal;
use App\Models\MontegoOrder;
use App\Services\FirestoreService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AdminMontegoFoodsController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'admin']);
    }

    /**
     * Display the Montego Foods admin dashboard
     */
    public function index()
    {
        return view('admin-montego-foods');
    }

    /**
     * Get statistics for the dashboard
     */
    public function getStats()
    {
        $totalMeals = MontegMeal::count();
        $availableMeals = MontegMeal::available()->count();
        $featuredMeals = MontegMeal::featured()->count();
        $todaysOrders = MontegoOrder::today()->count();
        $totalRevenue = MontegoOrder::completed()->sum('total');

        return response()->json([
            'total_meals' => $totalMeals,
            'available_meals' => $availableMeals,
            'featured_meals' => $featuredMeals,
            'todays_orders' => $todaysOrders,
            'total_revenue' => $totalRevenue,
            'not_published' => MontegMeal::notPublished()->count(),
            'firestore_configured' => FirestoreService::isConfigured(),
        ]);
    }

    /**
     * JSON list of meals for the admin table (replaces the old Firestore listener).
     */
    public function mealsIndex()
    {
        $meals = MontegMeal::orderBy('name')->get();

        return response()->json([
            'data' => $meals,
            'count' => $meals->count(),
            'not_published' => $meals->where('firebase_synced', false)->count(),
            'firestore_configured' => FirestoreService::isConfigured(),
        ]);
    }

    /**
     * Create a new meal.
     */
    public function mealsStore(Request $request)
    {
        $validated = $this->validateMeal($request);

        $meal = MontegMeal::create($validated);

        $synced = $this->publishToApp($meal);

        return response()->json([
            'data' => $meal->fresh(),
            'firebase_synced' => $synced,
            'message' => $synced
                ? 'Meal saved and published to the app.'
                : 'Meal saved here, but it did not reach the app. ' . (FirestoreService::lastError() ?? ''),
        ], 201);
    }

    /**
     * Update an existing meal.
     */
    public function mealsUpdate(Request $request, MontegMeal $meal)
    {
        $validated = $this->validateMeal($request);

        $meal->update($validated);

        $synced = $this->publishToApp($meal->fresh());

        return response()->json([
            'data' => $meal->fresh(),
            'firebase_synced' => $synced,
            'message' => $synced
                ? 'Meal updated and published to the app.'
                : 'Meal updated here, but the app copy did not update. ' . (FirestoreService::lastError() ?? ''),
        ]);
    }

    /**
     * Delete a meal.
     */
    public function mealsDestroy(MontegMeal $meal)
    {
        if ($meal->firebase_id) {
            FirestoreService::deleteMeal($meal->firebase_id);
        }

        $meal->delete();

        return response()->json(['message' => 'Meal deleted']);
    }

    /**
     * Re-publish one meal to the app. Used by the per-row "Publish" action
     * when a meal was saved while Firestore was unreachable.
     */
    public function mealsPublish(MontegMeal $meal)
    {
        $synced = $this->publishToApp($meal);

        return response()->json([
            'data' => $meal->fresh(),
            'firebase_synced' => $synced,
            'message' => $synced
                ? 'Published to the app.'
                : 'Could not publish. ' . (FirestoreService::lastError() ?? ''),
        ]);
    }

    /**
     * Prove whether this server can actually reach Firestore. Writes, reads
     * and deletes a throwaway document so the answer is evidence, not a guess.
     */
    public function firestoreCheck()
    {
        $result = FirestoreService::probe();

        // The decisive question: is the meal that was just saved one of the
        // documents the app's menu query returns?
        $newest = MontegMeal::latest('id')->first();

        if ($newest) {
            $stream = $result['visible_meal_ids'] ?? [];
            $inStream = $newest->firebase_id && in_array($newest->firebase_id, $stream, true);

            if (!$newest->available) {
                $detail = 'It is marked unavailable, so the app hides it on purpose. Toggle it available to show it.';
                $okStep = true;
            } elseif ($inStream) {
                $detail = 'Its app copy (' . $newest->firebase_id . ') is in the newest-first stream the app listens to. If the phone still does not show it, the app is filtering on a field this check cannot see, or holding a cached menu: pull to refresh or reopen it.';
                $okStep = true;
            } elseif ($newest->firebase_id) {
                $detail = 'Its app copy exists (' . $newest->firebase_id . ') but it is not among the newest meals ordered by createdAt, so the app sorts past it. Check that the document carries a Timestamp createdAt, and whether an older meal was republished after it.';
                $okStep = false;
            } else {
                $detail = 'It was never written to Firestore. Use "Publish all to app".';
                $okStep = false;
            }

            $result['steps'][] = [
                'step' => 'Newest saved meal: ' . $newest->name,
                'ok' => $okStep,
                'detail' => $detail,
            ];

            if (!$okStep) {
                $result['ok'] = false;
                $result['summary'] = 'The newest meal is saved here but the app cannot see it. The last step says why.';
            }
        }

        return response()->json($result);
    }

    /**
     * Publish every meal that has no Firestore document yet, and refresh the
     * ones that do. This is the catch-up action for menus that drifted while
     * the service account was missing.
     */
    public function mealsPublishAll()
    {
        $meals = MontegMeal::orderBy('id')->get();

        $published = 0;
        $failed = 0;
        $firstError = null;

        foreach ($meals as $meal) {
            if ($this->publishToApp($meal)) {
                $published++;
            } else {
                $failed++;
                $firstError = $firstError ?: FirestoreService::lastError();
            }
        }

        return response()->json([
            'published' => $published,
            'failed' => $failed,
            'total' => $meals->count(),
            'firestore_configured' => FirestoreService::isConfigured(),
            'message' => $failed === 0
                ? "All {$published} meals are live in the app."
                : "{$published} published, {$failed} failed. " . ($firstError ?? ''),
        ]);
    }

    /**
     * Push one meal to Firestore and remember the document id.
     * Returns true only when the app copy is confirmed written.
     */
    private function publishToApp(MontegMeal $meal): bool
    {
        try {
            return $meal->publishToApp();
        } catch (\Throwable $e) {
            Log::error('Meal publish threw', ['meal_id' => $meal->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Accept "KSh 150", "KES 150", "150.00" or 150 and return 150.00 (or null).
     * The admin form is free text because operators type the currency, but the
     * column is numeric, so normalise before validating.
     */
    private function normaliseDeliveryFee($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        $digits = preg_replace('/[^0-9.\-]/', '', (string) $value);

        if ($digits === '' || $digits === '.' || $digits === '-') {
            return null;
        }

        return round((float) $digits, 2);
    }

    private function validateMeal(Request $request): array
    {
        // Normalise before validating so "KSh 150" is not a validation failure.
        $request->merge([
            'delivery_price' => $this->normaliseDeliveryFee($request->input('delivery_price')),
            'delivery_minutes' => $request->filled('delivery_minutes')
                ? (int) $request->input('delivery_minutes')
                : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0',
            'delivery_price' => 'nullable|numeric|min:0',
            'delivery_minutes' => 'nullable|integer|min:0',
            'restaurant' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'image_url' => 'nullable|string|max:2048',
            'cuisine_tag' => 'nullable|string|max:100',
            'customization_groups' => 'nullable|array',
            'topping_options' => 'nullable|array',
            'available' => 'boolean',
            'featured' => 'boolean',
            'most_loved' => 'boolean',
            'today_offer' => 'boolean',
            'is_new' => 'boolean',
        ]);

        foreach (['available', 'featured', 'most_loved', 'today_offer', 'is_new'] as $flag) {
            if ($request->has($flag)) {
                $validated[$flag] = $request->boolean($flag);
            }
        }

        return $validated;
    }
}
