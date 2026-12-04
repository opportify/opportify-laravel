# Changelog

All notable changes to `opportify/laravel` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

## [0.1.0] - 2026-12-04

### Added

- Package scaffolding: Composer package `opportify/laravel` with Laravel auto-discovery, CI on Laravel 12 and 13 with PHP 8.2 to 8.5, Pint, Larastan and a line coverage gate.
- `opportify.check` route middleware that checks submissions for fraud with Fraud Protection before the controller runs. Monitor mode by default; `block` rejects submissions at or above a risk level you choose. Fails open on a missing key, timeouts and API errors.
- `OpportifyFraud` (`opportify_fraud`) and `OpportifyEmail` (`opportify_email`) validation rules.
- `Opportify` facade with `fraud()`, `email()` and `ip()`. Fraud Protection calls use Laravel's HTTP client, so `Http::fake()` and Telescope see them; Email Insights and IP Insights use the Opportify PHP SDK, with results cached under hashed keys.
- Request Context: the visitor's user agent, accept language, referrer (scheme, host and path only) and Client Hints are sent as reserved `formData` keys.
- Browser script token pairing: `opportifyToken`, `opportifyFormUUID` and `origin` are sent only together.
- Messages per situation (email correction, invalid, disposable, no-reply, undeliverable, role address, connection problems, generic), translatable and configurable, with optional email guidance below the risk level (`guide_email`).
- Events: `CheckingSubmission`, `SubmissionChecked`, `SubmissionFlagged`, `SubmissionBlocked` and `CheckFailed`.
- Log lines without personal data, on a configurable channel.
- Scoped services that are safe under Laravel Octane and in queue workers.
- `<x-opportify::browser-signals />` Blade component and `@opportifyBrowserSignals` directive for Full Signal. Off by default; prints the Opportify browser script only when `OPPORTIFY_BROWSER_SIGNALS=true` and a public key is set, with submit interception disabled, the latest script URL from the CDN manifest (cached, `cdn.opportify.ai` only, pinned fallback) and an optional CSP nonce.
- In-flight email validation (`OPPORTIFY_EMAIL_VALIDATION`, off by default, needs Browser Signals).
- README with installation, configuration, middleware, rules, facade, visitor messages, Full Signal setup, Content Security Policy, privacy notice, recipes (Fortify, starter kits, custom forms), events, Octane notes and testing tips.

[0.1.0]: https://github.com/opportify/opportify-laravel/releases/tag/v0.1.0
