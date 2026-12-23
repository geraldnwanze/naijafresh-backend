<?php

use App\Enums\PaymentMethod;

return [

    'currency' => env('NAIJAFRESH_CURRENCY', 'NGN'),

    // Timezone the business operates in. Accounting reports cut days, weeks and
    // months at local midnight even though timestamps are stored in UTC.
    'timezone' => env('NAIJAFRESH_TIMEZONE', 'Africa/Lagos'),

    /*
    |--------------------------------------------------------------------------
    | API documentation
    |--------------------------------------------------------------------------
    | The interactive docs (Scramble) live at /docs/api and the OpenAPI file at
    | /docs/api.json. They are always open when APP_ENV is "local". Anywhere else
    | they are closed unless this is switched on, so a production site does not
    | publish its API shape by accident. Turn it on for a development or staging
    | server; it exposes endpoint names and fields, never data.
    */
    'docs' => [
        'public' => (bool) env('NAIJAFRESH_DOCS_PUBLIC', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign-in and sign-up limits
    |--------------------------------------------------------------------------
    | login_per_account: failed sign-ins allowed per minute for one email. This is
    | the real protection against password guessing; it does not depend on the
    | visitor's address. The two per-address caps are loose, against floods only:
    | the address the app sees can be faked with a header, and visitors who come
    | through the frontend's proxy can share one.
    */
    'auth' => [
        'login_per_account' => (int) env('NAIJAFRESH_LOGIN_PER_ACCOUNT', 5),
        'login_per_address' => (int) env('NAIJAFRESH_LOGIN_PER_ADDRESS', 60),
        'register_per_address' => (int) env('NAIJAFRESH_REGISTER_PER_ADDRESS', 30),
    ],

    'store' => [
        'name' => 'NaijaFresh',
        'tagline' => 'Your Nigerian kitchen, prepared for you.',
        'default_country' => 'Nigeria',
    ],

    /*
    |--------------------------------------------------------------------------
    | Delivery
    |--------------------------------------------------------------------------
    | All money is stored and calculated in kobo (minor units). These are the
    | seed defaults; the effective values are resolved at runtime from the
    | settings table so the business can change them from the admin panel.
    */
    'delivery' => [
        'fee_kobo' => (int) env('NAIJAFRESH_DELIVERY_FEE', 200_000),
        'free_threshold_kobo' => (int) env('NAIJAFRESH_FREE_DELIVERY_THRESHOLD', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | First-run setup (php artisan naijafresh:setup)
    |--------------------------------------------------------------------------
    | Read through config (not env()) so it keeps working with a cached config.
    | Used once, to create the first super admin; ignored after one exists.
    */
    'setup' => [
        // Development/staging only: load sample products, demo logins and demo orders
        // into an EMPTY store on boot. Ignored in production.
        'seed_sample_data' => (bool) env('SEED_SAMPLE_DATA', false),

        'super_admin' => [
            'name' => env('SUPER_ADMIN_NAME', 'NaijaFresh Owner'),
            'email' => env('SUPER_ADMIN_EMAIL'),
            'password' => env('SUPER_ADMIN_PASSWORD'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | System logs (super admin area)
    |--------------------------------------------------------------------------
    | The audit trail (who changed what) is kept forever. Activity logs
    | (sign-ins, orders, payments) are pruned after the retention window. The
    | application log viewer reads the newest `max_read_bytes` of a log file.
    */
    'logs' => [
        'activity_retention_days' => (int) env('NAIJAFRESH_ACTIVITY_RETENTION_DAYS', 90),
        'directory' => storage_path('logs'),
        'max_read_bytes' => (int) env('NAIJAFRESH_LOG_READ_BYTES', 5 * 1024 * 1024),
    ],

    /*
    | Returns: how long after delivery a customer can report bad, damaged,
    | missing or wrong items. The storefront's policy page states the same.
    */
    'issues' => [
        'window_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Inventory
    |--------------------------------------------------------------------------
    | A product is "low" at or below these levels and admins are alerted when a
    | sale takes it there. Unit products count items; weight-sold products
    | count grams (stock is stored in grams).
    */
    'inventory' => [
        'low_stock_units' => (int) env('NAIJAFRESH_LOW_STOCK_UNITS', 5),
        'low_stock_grams' => (int) env('NAIJAFRESH_LOW_STOCK_GRAMS', 5_000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    | provider: "paystack" uses the live gateway, "mock" runs a fully testable
    | in-app payment simulation. If PAYMENT_PROVIDER is unset it is inferred:
    | paystack when a secret key is present, otherwise mock.
    */
    'payments' => [
        'provider' => env('PAYMENT_PROVIDER') ?: (env('PAYSTACK_SECRET_KEY') ? 'paystack' : 'mock'),

        // The mock gateway marks orders paid without any money moving. It is
        // refused in production unless this is deliberately switched on.
        'allow_mock_in_production' => (bool) env('NAIJAFRESH_ALLOW_MOCK_PAYMENTS', false),

        'methods' => [
            PaymentMethod::Paystack->value => true,
            PaymentMethod::BankTransfer->value => (bool) env('NAIJAFRESH_ENABLE_BANK_TRANSFER', true),
            PaymentMethod::CashOnDelivery->value => (bool) env('NAIJAFRESH_ENABLE_CASH_ON_DELIVERY', true),
        ],

        'paystack' => [
            'secret_key' => env('PAYSTACK_SECRET_KEY'),
            'public_key' => env('PAYSTACK_PUBLIC_KEY'),
            'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        ],

        // payments:reconcile asks Paystack about card payments still waiting, so a payment the
        // customer never returned from (and no webhook reported) is confirmed anyway.
        'reconcile' => [
            'lookback_hours' => 48,
            'minimum_age_minutes' => 2,
            'batch_size' => 50,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Outgoing email
    |--------------------------------------------------------------------------
    | Providers refuse bursts (Mailtrap's sandbox answers "too many emails per
    | second"), and one order can queue several emails at once. Queued emails
    | leave at no more than `limit` per `per_seconds` seconds; a limit of 0
    | turns this off. A real provider usually allows several a second; Mailtrap's
    | free sandbox needs about one every ten seconds (limit 1, per_seconds 10).
    */
    'mail' => [
        'limit' => (int) env('NAIJAFRESH_MAIL_LIMIT', 1),
        'per_seconds' => (int) env('NAIJAFRESH_MAIL_LIMIT_SECONDS', 1),
    ],

];
