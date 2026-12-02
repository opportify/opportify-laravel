# Agent Instructions: Opportify for Laravel

> Single source of truth for every AI-assisted contribution in this repository. Tool-specific files (`.github/copilot-instructions.md`, `.cursor/rules/`, `.kiro/steering/`) are pointers only. Read this file in full before writing or suggesting any code.

## Mandatory Startup Procedure

1. Read this file in full.
2. Read `README.md` for setup, usage and verification.
3. Only then begin work.

**This is a public repository.** Everything committed here, including commit messages, PR titles, PR descriptions, review comments and branch names, is public. Never mention internal or private repositories, internal documents, decision records, customers, partners, people, infrastructure, or business strategy. Link only to public resources (opportify.ai, the public API docs at https://www.opportify.ai/docs, Laravel docs, public Opportify repositories). Use `example.com` and `jane@example.com` style sample data.

## 1. Project Overview

This repository contains **`opportify/laravel`**, the official Laravel package for [Opportify Fraud Protection](https://www.opportify.ai), with Email Insights and IP Insights clients included. It is distributed through Packagist and installed by third-party Laravel applications. Every line that ships is part of Opportify's public developer ecosystem.

Fraud Protection leads: the package checks sign-ups, registrations and other submissions. Email Insights and IP Insights are extras. Keep that order in the README, the Packagist description and the keywords.

**Tech stack:** PHP 8.2+ · Laravel 11, 12 and 13 (`illuminate/*`) · Laravel HTTP client (Fraud Protection) · `opportify/opportify-sdk-php` (Email Insights and IP Insights) · PHPUnit with Orchestra Testbench · Larastan · Laravel Pint

**Key directories:**

```
src/           Package source (PSR-4 root, namespace Opportify\Laravel\)
config/        Published config file (config/opportify.php)
lang/          Visitor messages (publishable translations)
tests/Unit     Tests that need no Laravel application
tests/Feature  Tests that run inside Orchestra Testbench
.github/       Workflows, PR template, pointer instructions
```

## 2. Core Priorities (in order)

### 2.1 Security and privacy

- Never hardcode API keys, tokens or credentials in source, tests, fixtures or docs. Use obvious placeholders such as `OPPORTIFY_API_KEY=your-api-key`.
- The Opportify API key travels only in the `x-opportify-token` header. Never put keys or personal data in query parameters.
- Never log request bodies, personal data (emails, IPs, names, messages) or the API key. Log only scores, levels, factor codes, submission types, HTTP status codes and API error codes.
- Never send unmapped form fields (passwords above all). Only fields listed in `opportify.fraud.fields` are sent.
- Cache keys must never contain an email or IP address: hash them.
- Only load the browser script from `https://cdn.opportify.ai`.

### 2.2 Developer control and safe defaults

- Results are **advisory risk signals**. The default mode (`monitor`) only scores and logs; blocking is opt-in at a risk level the developer chooses.
- If the API key is missing, the API cannot be reached or it returns an error, the submission is allowed (fail open). A fraud check must never take an application's forms down.
- The browser script (Browser Signals, needed for Full Signal) is off by default.
- Never show visitors the score, the level, factor codes or the word "fraud".
- Never write that the package or Opportify guarantees an outcome. Avoid "ensures", "always", "100%", "complete protection". This follows the [Opportify Terms and Conditions](https://www.opportify.ai/legal/terms-conditions).
- Describe what the package does in plain words: it **checks** each sign-up or form submission **for fraud**, gives it a **risk score**, and **you decide** what happens next. Never use "screen", "screens" or "screening" in user-facing text or in new code identifiers; use "check" (for example the `opportify.check` middleware).
- Use **"Fraud Protection"**, **"Email Insights"** and **"IP Insights"** for product names in user-facing text. "Full Signal" means the API and the browser script used together; it is not a separate product or plan. Never describe the package as a CAPTCHA replacement or alternative.

### 2.3 Compatibility

- Support Laravel 11, 12 and 13 and PHP 8.2+ (Laravel 13 needs PHP 8.3). Depend on `illuminate/*` components, not on `laravel/framework`.
- Services hold no request state and read the configuration when called; they are bound as `scoped` so Laravel Octane and queue workers get fresh instances.
- Do not rename public classes, config keys, the middleware alias, rule names or event classes without a major version.

### 2.4 Reliability and maintainability

- Keep pure logic (payload building, decisions, messages, error mapping) free of the container so it is unit-testable.
- Map API errors to clear messages; never swallow errors silently (log a warning without personal data).
- Fraud Protection calls go through Laravel's HTTP client, so `Http::fake()` and Telescope see them.

## 3. Git Workflow: Worktree, Branch, PR

> No exceptions for any contributor, human or AI.

- `main` is protected. Every change goes through a pull request that is reviewed and approved before merge.
- Work in a dedicated worktree:

```bash
git fetch origin main
git worktree add ../opportify-laravel.worktrees/<short-name> -b <type>/<short-description> origin/main
```

- Branch prefixes: `feat/`, `fix/`, `chore/`, `docs/`, `refactor/`, `ci/`. Lowercase, hyphen-separated, one concern per branch.
- Conventional commits **without scope**: `feat:`, `fix:`, `chore:`, `docs:`, `refactor:`, `ci:`.
- Commits must be signed (organization rule). AI-created commits carry a `Co-Authored-By` trailer for the agent in use.
- PRs target `main` only, use `.github/PULL_REQUEST_TEMPLATE.md` in full, and are squash-merged.
- GitHub Actions may only use `opportify/*`, `actions/*` and `github/*` actions, with `actions/*` and `github/*` pinned to a full commit SHA. Give every workflow and job least-privilege `permissions`. Never pass `secrets: inherit` to reusable workflows.

## 4. Build, Test and Verification

Always check `composer.json` before running a command. Do not invent commands.

| Purpose | Command |
|---|---|
| Install | `composer install` |
| Tests | `composer test` |
| Tests with coverage (needs PCOV or Xdebug) | `composer test:coverage` |
| Static analysis | `composer phpstan` |
| Code style check | `composer lint` |
| Code style fix | `composer fix` |
| Validate composer.json | `composer validate --strict` |

CI runs the tests on every supported Laravel and PHP pair and fails when line coverage of `src/` drops below 85%. Add tests with every change.

Before opening a PR: tests, PHPStan and the style check pass, and no secrets are staged:

```bash
git diff --cached | grep -iE "(api_key|secret|password|token)" && echo "STOP - check for secrets" || echo "OK"
```

## 5. Versioning and Releases

- Semantic Versioning: breaking change → major, new feature or setting → minor, fix → patch.
- `CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Add entries under `## Unreleased` in the same PR as the change.
- Release: move the `Unreleased` entries under a version heading in a `chore/` PR, merge, then publish the GitHub Release drafted by the release drafter. Its tag is the version with a `v` prefix (for example `v1.0.0`). `.github/workflows/packagist.yml` then notifies Packagist.
- Do not add a `version` field to `composer.json`; the tag is the version.

## 6. What NOT to Do

- Do not commit or push directly to `main`.
- Do not commit `vendor/` or `composer.lock`.
- Do not bypass or ignore failing CI checks.
- Do not add runtime dependencies beyond `illuminate/*`, Guzzle and the Opportify PHP SDK without a clear need.
