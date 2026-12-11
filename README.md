# Counsel PHP replacement

Counsel PHP is the standalone replacement application for the Lawyers website.
It uses Core PHP 8.2+, Apache, PHP sessions, PDO with MySQL prepared statements,
MySQL managed through phpMyAdmin, and server-side Groq API requests. The mail
integration uses Symfony Mailer; it does not require Laravel, Illuminate,
Eloquent, Artisan, Ollama, or Gemini.

The replacement is complete for the major original workflows and ready for
local Laragon use. It supports client, lawyer, and administrator roles with
Core PHP and MySQL. This local sign-off is not production deployment approval
or a source-data cutover; see `MIGRATION-REPORT.md` for evidence and limits.

## Requirements

- For a portable Docker setup and private data transfer, see [DOCKER.md](DOCKER.md).
- Laragon with Apache and MySQL 8.x.
- PHP 8.2 or newer with `pdo_mysql`, `mbstring`, `curl`, `dom`, and `phar`.
- Composer 2 for the standalone Symfony Mailer dependency.
- Poppler `pdftotext` available on the Apache process `PATH` for selectable
  PDF text extraction.
- A Groq API key for AI features.

## Local installation

1. Place `counsel-php` in a Laragon-accessible directory.
2. In phpMyAdmin, open **Databases**, create an empty MySQL database named
   `counsel_php` using `utf8mb4`, select it, and use **Import** to load
   `database/schema.sql`. It is a schema-only export of the replacement
   database: it contains table definitions, indexes, and foreign keys, but no
   records or auto-increment counters.
3. Configure Apache's document root to the project's `public` directory,
   enable `mod_rewrite`, and allow the project's `.htaccess` rules. Do not serve
   the project root; it contains private configuration files.
4. Configure the database through the Apache process environment:
   `COUNSEL_DB_HOST`, `COUNSEL_DB_PORT`, `COUNSEL_DB_NAME`,
   `COUNSEL_DB_USERNAME`, and `COUNSEL_DB_PASSWORD`. Defaults are intended only
   for the local `counsel_php` development database. Use a least-privilege
   database account outside local development.
5. Set `GROQ_API_KEY` in the Apache process environment or in a private,
   untracked project-root `.env` file. `GROQ_MODEL` defaults to
   `openai/gpt-oss-120b`; `GROQ_TIMEOUT` defaults to 90 seconds. The
   `.env.example` file is a template only. Never copy it over an existing
   `.env`, commit `.env` or `config.local.php`, or put a key in browser code,
   URLs, logs, or chat.
6. Run `composer install` from the project directory.
7. Restart Apache and MySQL from Laragon, then open the configured local host.
   The existing development preview on this machine is
   `http://127.0.0.1:8195/`; its virtual host points to `public`.

The local database used by this replacement is `counsel_php`; it is not
synchronized with the original application's `counsel` database. Do not import
the private `database/counsel-snapshot.sql` into the replacement or overwrite
any existing database. It contains private source records and password hashes.
Any future data transfer requires explicit authorization and a separately
reviewed, relationship-preserving migration.

For an existing replacement database, `php schema\migrate-additions.php` is an
additive, repeatable migration for review visibility, lawyer availability, and
the `users.auth_version` session-revocation column. It is restricted to the
configured `counsel_php` database. Adding the column does not reset records;
existing PHP sessions without a version must sign in again. To refresh the
schema-only export from a verified local replacement database, run
`php schema\export.php`; it is CLI-only and writes `database/schema.sql`.

## Initial administrator

The CLI-only bootstrap can create a first super-administrator in `counsel_php`:

```powershell
$securePassword = Read-Host 'Temporary administrator password (12+ characters)' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
try {
    $env:COUNSEL_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
    $env:COUNSEL_ADMIN_PASSWORD_CONFIRM = $env:COUNSEL_ADMIN_PASSWORD
    php schema\create-admin.php admin@example.invalid 'Counsel Administrator'
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    Remove-Item Env:\COUNSEL_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:\COUNSEL_ADMIN_PASSWORD_CONFIRM -ErrorAction SilentlyContinue
}
```

Supply a unique password locally; do not commit it or share it in chat. The
bootstrap refuses to run if a non-deleted super-administrator already exists,
hashes the password, and is restricted to the replacement database. Remove the
temporary environment variables even if the command fails.

## Features

The replacement includes the public home/about/how-it-works/contact and
specialization pages; account registration and login; lawyer directory search,
filters, profiles, and saved-profile comparison; client profile, dashboard,
recommendations, appointment history with pending-request editing and eligible
cancellation, messages, reviews, and legal assistant; lawyer
profile/settings, availability, appointments, client communication, reviews,
and profile/case assistants; and administrator analytics, client/lawyer/
specialization/appointment management, review moderation, contact-message
management, verification, audit logs, notifications, CSV exports, AI insights,
and the confirmation-based admin assistant.

AI features use a shared server-side Groq service. The legal-document workflow
accepts PDF and DOCX files up to 10 MB, extracts selectable text locally, and
sends only that text to Groq after explicit consent. Successful analyses are
stored under the owning client and can be displayed, translated, and deleted.
The original upload is not retained. Scanned PDFs without selectable text need
OCR, which is not implemented. Groq may process submitted text under its
applicable API terms.

Questionnaire specialization recommendations use deterministic PHP keyword
scoring and do not call an AI provider. AI-generated recommendations in the
legal assistant use the shared Groq service.

## Email (external configuration)

Email delivery is separate from local migration acceptance and was not tested
or configured in the final verification pass. If email delivery is needed
later, set `COUNSEL_MAIL_USERNAME`, `COUNSEL_MAIL_PASSWORD`, and
`COUNSEL_MAIL_TO` in the Apache process environment and use an app password.
Contact messages are managed in MySQL independently of delivery. Do not treat
email as verified until delivery is tested with a safe recipient.

## Tests

Run these from the project directory. HTTP tests use the local Laragon Apache
preview and synthetic records; they do not target the original database:

```powershell
php tests\admin-assistant-service.php
php tests\admin-assistant-service.php --contact-messages-permission
php tests\admin-insights-ai.php
php tests\authentication.php
php tests\contact-validation.php
php tests\groq-ai-service.php
php tests\profile-improvement-assistant.php
php tests\case-assistant.php
php tests\legal-document-analysis.php
$env:COUNSEL_TEST_BASE_URL = 'http://127.0.0.1:8195'
php tests\admin-crud-guards-http.php
php tests\lawyer-credential-http.php
php tests\authentication-http.php
php tests\legal-document-analysis-http.php
php tests\questionnaire-http.php
```

The final local batch ran 14 mocked/unit and synthetic Apache/MySQL commands;
all passed. After test-only fixture cleanup changes, the three affected HTTP
suites (`authentication-http.php`, `legal-document-analysis-http.php`, and
`questionnaire-http.php`) passed again, and counts across 14 tracked database
tables matched their pre-test baseline. The HTTP authentication suite exercises
77 distinct request paths. `admin-crud-guards-http.php` targets administrator
mutation CSRF and least-privilege denial. `lawyer-credential-http.php` tests
synthetic profile upload validation, private-file persistence, and cleanup.
The local suite does not claim every possible route, query, and method
permutation. Contact-message CRUD is covered separately from email delivery.
The following commands make real Groq requests and can be affected by service
capacity, quota, and rate limits; do not repeatedly retry a failed live request:

```powershell
php tests\live-groq-diagnostic.php
php tests\live-document-analysis-http.php
php tests\live-remaining-ai.php
php tests\live-remaining-ai.php --profile-writing-only
$env:COUNSEL_TEST_BASE_URL = 'http://127.0.0.1:8195'
php tests\authentication-http.php --profile-writing-live
$env:COUNSEL_TEST_LIVE_CASE_SUMMARY = '1'
php tests\authentication-http.php
Remove-Item Env:\COUNSEL_TEST_LIVE_CASE_SUMMARY -ErrorAction SilentlyContinue
```

The live document test performs the synthetic PDF upload, Groq analysis,
MySQL save/display, live translation, deletion, and database verification.
It requires the local `counsel_php` database, Apache on port 8195, and a
server-side `GROQ_API_KEY`. The remaining-AI test uses synthetic profile,
analytics, and case data; admin/case database reads use connection-local
temporary tables and no records are saved. It stops after provider
availability/rate-limit or empty-completion failures.
The final live run passed all seven synthetic workflows: profile analysis and
writing, admin insights/analytics chat/assistant, and lawyer case summary/chat.
The profile-writing empty response root cause was a 512-token cap consumed by
reasoning; the 2048-token budget now produces non-empty output. Mocked success,
empty, malformed, and HTTP-failure cases pass. The separate authenticated
profile-writing HTTP check also passed and cleans its synthetic account and
rate-limit entries.
The optional `COUNSEL_TEST_LIVE_CASE_SUMMARY=1` run exercises synthetic case
summary generation, approval/save, database persistence, and duplicate-save
rejection over authenticated HTTP; its case fixtures are cleaned up.
The case-summary workflow uses Groq strict JSON Schema with local shape
validation. Its latest targeted synthetic live run passed:

```powershell
php tests\live-remaining-ai.php --case-summary-only
```

The prior best-effort JSON request returned HTTP 400 `JSON_VALIDATE_FAILED`;
the correction uses a schema-constrained response and a larger output budget.
Do not repeatedly rerun a failed live request. `php tests\case-assistant.php`
uses a mocked transport and temporary MySQL tables to cover valid, malformed,
incomplete, and provider-failure responses without external requests.

## Current verification and limitations

Local Laragon acceptance is **COMPLETE** for the major original workflows.
Evidence includes the 14-command mocked/synthetic test batch, successful
reruns of the three HTTP suites changed for fixture cleanup, seven live
synthetic AI workflows, the 77-path role/CRUD suite, 22 admin CSRF denials,
eight least-privilege denials, and a synthetic credential upload/persistence
check. Twelve public/auth-entry browser routes passed without console errors or
failed requests; the home page had no horizontal overflow at CSS widths 320,
375, 768, 1024, 1280, and 1440. Selected authenticated client, lawyer, and
administrator routes were previously checked at those widths. The synthetic
case-summary generation/approval/save flow and legal-chat recommendation passed.
Opening a saved document analysis also preserves the translated brand and
language-switcher labels.
Database cleanup checks found 25 tables, no current-run synthetic account or
reserved test-IP limiter residue, and unchanged counts across 14 tracked tables
after the corrected regression rerun.

The original supports clients, lawyers, and administrators. Website-content
management and saved-lawyer removal are not requirements. Email delivery was
explicitly excluded and remains external configuration. Production security
and pixel-level comparison with the original site are not verified; the latter
requires a safe original-site reference. Not every possible route/query/method
permutation was exercised. See [MIGRATION-REPORT.md](MIGRATION-REPORT.md) for
the detailed checklist, historical findings/fixes, and remaining non-blocking
limitations.

# prizrencodefest2026
