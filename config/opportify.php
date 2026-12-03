<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API key
    |--------------------------------------------------------------------------
    |
    | Your secret Opportify API key, sent only in the `x-opportify-token`
    | header. Keep it in your .env file, never in code. When it is empty, the
    | package skips checking and lets every submission through.
    |
    */

    'api_key' => env('OPPORTIFY_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | Seconds to wait for the Opportify API. When a call takes longer, it is
    | treated as an error and the submission continues (fail open).
    |
    */

    'timeout' => (float) env('OPPORTIFY_TIMEOUT', 3),

    /*
    |--------------------------------------------------------------------------
    | Fraud Protection
    |--------------------------------------------------------------------------
    |
    | mode: "monitor" scores and logs every checked submission and never
    | rejects one. "block" rejects a submission whose risk level is at or
    | above `risk_level`. Results are advisory risk signals: you decide what
    | to do with them.
    |
    | risk_level: lowest, low, medium, high or highest.
    |
    | request_context: send the visitor's user agent, accept language,
    | referrer (scheme, host and path only) and Client Hints as reserved
    | `formData` keys.
    |
    | email_field: the input that gets email messages, such as "Did you mean
    | jane@gmail.com?". form_error_key: the key that gets form-level messages
    | (connection problems and the generic message); null uses email_field.
    | Set it to a key your form shows, such as "form", with @error('form').
    |
    | guide_email: also show a message for a fixable email problem (a typo
    | with a suggested correction, an invalid, disposable, no-reply or
    | undeliverable address) when the submission scored below risk_level,
    | so a real visitor can correct it. Off by default. guide_role_address
    | adds shared inboxes such as info@ to that list.
    |
    | blocked_message: replaces the generic message. Prefer the `messages`
    | settings below or the translation file.
    |
    | fields: request input names read for each API field. The first
    | non-empty input wins. Add your own names, or remove a field to stop
    | sending it.
    |
    */

    'fraud' => [
        'mode' => env('OPPORTIFY_FRAUD_MODE', 'monitor'),
        'risk_level' => env('OPPORTIFY_FRAUD_RISK_LEVEL', 'highest'),
        'request_context' => (bool) env('OPPORTIFY_REQUEST_CONTEXT', true),
        'email_field' => 'email',
        'form_error_key' => null,
        'guide_email' => (bool) env('OPPORTIFY_GUIDE_EMAIL', false),
        'guide_role_address' => false,
        'blocked_message' => null,
        'fields' => [
            'email' => ['email', 'email_address'],
            'firstName' => ['first_name', 'firstName', 'firstname'],
            'lastName' => ['last_name', 'lastName', 'lastname'],
            'fullName' => ['name', 'full_name', 'fullName'],
            'username' => ['username'],
            'phone' => ['phone', 'phone_number', 'mobile'],
            'companyName' => ['company', 'company_name', 'companyName', 'organization'],
            'website' => ['website', 'url'],
            'subject' => ['subject'],
            'message' => ['message', 'comments', 'body'],
            'address1' => ['address', 'address1', 'address_line_1'],
            'address2' => ['address2', 'address_line_2'],
            'city' => ['city'],
            'region' => ['state', 'region', 'province'],
            'country' => ['country'],
            'postalCode' => ['zip', 'postal_code', 'postcode', 'postalCode'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Insights validation rule
    |--------------------------------------------------------------------------
    |
    | The email situations the `opportify_email` rule rejects, each with its
    | own message. risk_level: also reject addresses whose Email Insights
    | risk level is at or above this level (generic message); null to turn
    | it off. Any other result, and any API error, passes the rule.
    |
    */

    'email' => [
        'reject' => [
            'email_correction' => true,
            'email_invalid' => true,
            'email_disposable' => true,
            'email_noreply' => true,
            'email_undeliverable' => true,
            'email_role' => false,
        ],
        'risk_level' => env('OPPORTIFY_EMAIL_RISK_LEVEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Visitor messages
    |--------------------------------------------------------------------------
    |
    | The texts come from the package translations (lang/en/opportify.php;
    | publish them with --tag=opportify-lang to translate). Set a value here
    | to override one message. `{suggestion}` or `:suggestion` is replaced
    | with the suggested email address. Never show the score, the level or
    | factor codes to visitors.
    |
    */

    'messages' => [
        'email_correction' => null,
        'email_invalid' => null,
        'email_disposable' => null,
        'email_noreply' => null,
        'email_undeliverable' => null,
        'email_role' => null,
        'network_high_risk' => null,
        'network_blocklisted' => null,
        'network_unverified' => null,
        'generic' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Result cache
    |--------------------------------------------------------------------------
    |
    | Email Insights and IP Insights results are cached for a short time, so
    | the same address is not analyzed twice in a row. Cache keys are hashes:
    | no email or IP address is stored in a key. Set ttl to 0 to turn the
    | cache off. Fraud Protection results are never cached.
    |
    */

    'cache' => [
        'store' => env('OPPORTIFY_CACHE_STORE'),
        'ttl' => (int) env('OPPORTIFY_CACHE_TTL', 600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | One line per checked submission: outcome, risk level, score and factor
    | codes. Personal data and the API key are never logged. Set channel to
    | a channel from config/logging.php, or null for the default channel.
    |
    */

    'log' => [
        'enabled' => (bool) env('OPPORTIFY_LOG', true),
        'channel' => env('OPPORTIFY_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Browser Signals (Full Signal)
    |--------------------------------------------------------------------------
    |
    | Off by default. When enabled and a public key (pk_...) is set,
    | <x-opportify::browser-signals /> prints the Opportify browser script.
    | The script adds the hidden `opportifyToken` and `opportifyFormUUID`
    | inputs that the middleware and the rule forward to the API, so one
    | risk score uses behavioral signals too. Update your privacy notice
    | before you turn it on.
    |
    | script_version: used when the latest version cannot be looked up.
    |
    | email_validation: in-flight email validation. The script checks email
    | fields as the visitor types and suggests fixes before the form is
    | submitted. Works only while Browser Signals is on. Each check uses
    | Email Insights credits, and the typed address is sent to Opportify
    | before the form is submitted: mention this in your privacy notice.
    |
    */

    'browser_signals' => [
        'enabled' => (bool) env('OPPORTIFY_BROWSER_SIGNALS', false),
        'public_key' => env('OPPORTIFY_PUBLIC_KEY'),
        'script_version' => env('OPPORTIFY_SCRIPT_VERSION', '1.6.0'),
        'email_validation' => (bool) env('OPPORTIFY_EMAIL_VALIDATION', false),
    ],

];
