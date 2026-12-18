# Montego Foods fix: deploy notes

Package covers three things: the exposed credentials on the admin foods page, meals
saved in the admin not reaching the app, and the UI on both the admin page and the
public menu.

## Files in this package

| File | Why |
|---|---|
| `config/services.php` | Firebase web config and the Montego API secret now come from `.env` |
| `app/Models/MontegMeal.php` | `topping_options` persisted, `delivery_fee` / `firebase_synced` exposed to the admin |
| `app/Services/FirestoreService.php` | Reports *why* a Firestore write failed instead of returning silently |
| `app/Http/Controllers/Admin/AdminMontegoFoodsController.php` | Accepts "KSh 150", publishes to the app, reports sync state, adds publish/retry |
| `app/Http/Controllers/Admin/AdminMontegoRiderController.php` | **New.** Server-side proxy for rider deletion |
| `app/Http/Controllers/Api/MontegMealController.php` | Meals created through the API now publish to the app too |
| `database/migrations/2026_12_18_000001_add_topping_options_to_montego_meals_table.php` | **New.** Adds the missing `topping_options` column |
| `routes/web.php` | Routes for publish, publish-all and the rider proxy |
| `resources/views/admin-montego-foods.blade.php` | New meals UI, no hardcoded keys, no browser-held secret |
| `resources/views/montego-foods.blade.php` | Rebuilt public menu |

## Before you upload

Back up these four files from the server so you can roll back:

```
resources/views/admin-montego-foods.blade.php
resources/views/montego-foods.blade.php
app/Http/Controllers/Admin/AdminMontegoFoodsController.php
routes/web.php
```

## 1. Add the environment variables

Append to `.env` on the server. The values are the Firebase web config that used to
be pasted in the Blade file, plus the Node API secret that used to be pasted in the
browser fetch call.

```dotenv
# Firebase web client (project identifiers, not service credentials)
FIREBASE_WEB_API_KEY=...
FIREBASE_AUTH_DOMAIN=montego-foods.firebaseapp.com
FIREBASE_DATABASE_URL=https://montego-foods-default-rtdb.europe-west1.firebasedatabase.app
FIREBASE_PROJECT_ID=montego-foods
FIREBASE_STORAGE_BUCKET=montego-foods.firebasestorage.app
FIREBASE_MESSAGING_SENDER_ID=1051887050655
FIREBASE_WEB_APP_ID=1:1051887050655:web:1f1016168bdd06bc76e7aa
FIREBASE_MEASUREMENT_ID=G-E86NW5RFBB

# Node API for Montego Foods (server-to-server only)
MONTEGO_API_SECRET=<the value that was in the Blade file>
MONTEGO_API_URL=https://milesmontego.com/api
```

Because `MONTEGO_API_SECRET` was in a public page, treat it as leaked: change it in
the Node app (`montego_api`) at the same time and put the new value in `.env`.

## 2. Confirm the Firestore service account exists

Meals are published to the app by writing to Firestore with a Google service account.
The file must exist at:

```
storage/firebase-service-account.json
```

or at the path in `FIREBASE_SERVICE_ACCOUNT`. If it is missing, meals still save on the
site but the admin page will now say plainly that they did not reach the app. This is
the most likely reason meals were not showing up in the app before.

## 3. Upload the files

Keep the folder structure. Over `public/` is not involved; these are all application
files. Via cPanel File Manager or SFTP, upload each file to the same path it has in
this package.

## 4. Run the migration and clear caches

```bash
php artisan migrate --force
php artisan config:clear
php artisan view:clear
php artisan route:clear
```

If you run `php artisan config:cache`, run it **after** the `.env` edit above.

## 5. Verify

0. On `/admin-montego-foods`, click **Check app connection**. It writes a throwaway
   meal to Firestore, reads it back, checks the `createdAt` field type and deletes it.
   A green result means publishing works end to end; a red one names the failing step
   (missing service account file, rejected credentials, blocked outbound HTTPS).
1. `/admin-montego-foods` loads without a Firebase sign-in prompt blocking the page.
2. Add a meal, typing the delivery fee as `150`. It saves, and the row shows
   **In the app**.
3. Any meal showing **Publish** instead: click it, or use **Publish all to app** to
   catch up the whole menu.
4. `/montego-foods` shows the meal, search and category chips work, and checkout
   sends an M-Pesa prompt.
5. View source on `/admin-montego-foods`: there is no `AIza...` key and no
   `montego_secret_...` string.

## Rollback

Restore the four backed-up files and run `php artisan view:clear`. The migration is
additive (`topping_options` is nullable), so leaving it in place is harmless.

## What changed on the public page, beyond the look

The old checkout posted to `/api/montego/orders` and then to
`/api/montego/payments/mpesa/create` with `{order_id, phone}`. That endpoint requires
`total`, `item_count` and `items`, so the second call failed validation and created a
duplicate order. The page now makes the single call the endpoint actually expects,
which creates the order and sends the STK push together.

## Why meals were invisible in the app even when the write succeeded

`createdAt` was built as `['timestampValue' => '...']` and then passed through the
generic encoder, which wrapped it again into a **map** named `timestampValue`. Firestore
therefore stored `createdAt` as a map, not a Timestamp. A query that orders the menu by
`createdAt` silently drops documents whose field is a different type, so a newly
published meal could sit in the collection and never appear in the app.

`encodeValue()` now passes an already-encoded Firestore value through untouched, so
`createdAt` is a real Timestamp. The connection check reports this field type
explicitly, so you can confirm it on the live project.

## Known limits

- Firestore security rules still allow the browser client to write orders, riders and
  notifications. That is why the Firebase web config stays in the page. Locking the
  rules down means moving those writes behind Laravel, which is a separate job.
- Fifteen debug scripts still sit in the web root (`check_amadeus.php`,
  `update_amadeus_credentials.php`, `add_test_hotels.php`, and the rest). On cPanel
  they may be reachable over HTTP. They should be deleted from the server; they are
  not part of this package.
