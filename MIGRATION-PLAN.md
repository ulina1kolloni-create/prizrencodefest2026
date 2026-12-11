# Migration plan

The replacement is **complete for local Laragon use**. Production cutover,
original-data transfer, SMTP delivery, and visual comparison are separate
activities and are not local acceptance blockers. See `MIGRATION-REPORT.md`
for verified evidence and limitations.

## Inventory and dependencies

- The original has 89 application routes in
  [`routes/web.php`](../projekti/routes/web.php), 14 models, 33 view templates,
  12 schema migrations, and 19 services. The route file is the authoritative
  checklist, including HTTP methods, parameters, middleware and throttles.
- Public flows: home, specialization browsing, about, contact, locale switching,
  role selection, sign-in, registration and the legal chat widget.
- Client flows: search and profiles, saved lawyers and comparison, consultation
  requests, messaging, reviews, questionnaire, dashboard and document analysis.
- Lawyer flows: dashboard, profile and account settings, appointments, clients,
  messages, reviews, case summaries, tasks, case chat and profile assistant.
- Administration: role and permission checks, lawyer verification, private
  credential downloads, clients, appointments, specializations, staff,
  notifications, audit history, reports, analytics and confirmation-gated AI
  management actions.
- The original Laravel database has 23 tables. User and lawyer records link to
  consultations, messages, reviews, saved profiles, documents and analyses.
  Case-assistant records link to consultations and lawyers. Audit records and
  notifications link to users. Preserve every column, index, foreign key,
  delete rule and record, including soft-deleted records.
- Integrations include Groq API, PDF and DOCX parsing, selectable PDF text
  extraction through local Poppler, and local Python/Argos report translation.
  OCR for scanned PDFs is not implemented. Email delivery is external
  configuration and excluded from local acceptance. Preserve consent,
  processing restrictions, timeouts, redaction, failure reporting and
  ownership checks. Do not send private test data to external services.
- Uploaded public profile images and private lawyer credentials are stored
  separately from MySQL. Copy and verify those files and their access controls.

## Migration order

1. Establish isolated MySQL and file-storage test fixtures; retain the
   original database and stored files unchanged. Capture page, role, route,
   integration and visual baselines in both supported languages.
2. Implement native routing, configuration, secure sessions, CSRF, localized
   validation, PDO access, role and permission checks, rate limits, file storage
   and error handling. Use framework-independent libraries only where needed.
3. Port the views and backend together: public pages and contact; authentication;
   client directory, consultation and messaging flows; lawyer workspace;
   administration and reporting; then each AI, document, OCR and translation
   integration. Keep existing CSS, scripts and asset paths and reproduce all
   authorization and ownership rules.
4. Port the existing automated feature tests to the replacement, adding cases
   where the framework previously supplied security behavior. Run them using
   synthetic isolated data. Verify major workflows for each role, CRUD and
   representative authorization/CSRF/ownership failures. Check responsive
   layouts; do not treat untested route/query permutations or unavailable
   original-site visual comparison as local acceptance blockers.
5. Separate future production/source-data cutover: stop writes, export the
   latest MySQL data and files, import into
   a clean target, verify every table, record, constraint and stored file, and
   run end-to-end checks on Laragon. Keep the original Laravel project and
   private database snapshot untouched; migration or cutover work does not
   authorize their modification or removal. Retain protected backups.

## Current status

- [x] Continue in the existing Core PHP replacement; keep the original Laravel
  source and private database snapshot read-only and separate.
- [x] Implement the public site, PHP-session authentication, PDO/MySQL data
  access, client and lawyer workspaces, administrator tools, and shared
  server-side Groq integration. See `MIGRATION-REPORT.md` for evidence and
  feature-specific verification limits.
- [x] Implement client appointment history, editing of owned pending requests,
  availability/date validation, and eligible cancellation. The expanded
  `tests\authentication-http.php` suite passed, including ownership and
  persistence checks.
- [x] Check selected public routes and authenticated client (9), lawyer (9),
  and administrator (11) routes at target CSS widths 320, 375, 768, 1024,
  1280, and 1440. All checked routes returned HTTP 200 without horizontal
  overflow. Device-pixel scaling rendered the 375px target as approximately
  376px. The lawyer navigation and administrator sidebar opened at 320px.
- [x] Keep `database/schema.sql` as a schema-only replacement export and retain
  the additive, repeatable migration; it now includes `users.auth_version`.
  Prior report records 25 tables and repeatable migration runs.
- [x] Fix the confirmed admin-assistant permission gap and add a focused
  regression test requiring `contact_messages` permission.
- [x] Fix the HTTP test cleanup leak for admin-created synthetic clients,
  remove the 42 accumulated synthetic rows after relationship checks, rerun the
  suite, and verify no `@example.invalid` test users remain.
- [x] Fix password-change session revocation for client and lawyer accounts
  using additive `users.auth_version`; synthetic HTTP tests confirm other
  authenticated sessions are rejected while the initiating session remains
  active.
- [x] Contact-message persistence and administrator CRUD have synthetic
  coverage. Email delivery is explicitly excluded from this local completion;
  no mail was sent in the final verification pass.
- [x] Audit the live schema against `database/schema.sql`: 25 live tables,
  zero table-name mismatches, 23 FK columns, zero orphan groups, 60 indexes
  (35 unique), and zero orphan references in the unbound `sessions.user_id`
  column. The three audit/notification `subject_id` columns are polymorphic;
  this continuation added only the non-destructive `users.auth_version` column
  needed to revoke sessions after password changes.
- [x] Verify local Apache deployment configuration and private-path responses:
  document root is `public`, host is loopback-only, `Require local` is set,
  directory indexing is disabled, and tested private paths return 404.
  Production configuration remains unverified.
- [x] Diagnose and fix Groq profile writing with synthetic data. At 512
  completion tokens, the provider used 510 reasoning tokens and stopped with
  `finish_reason=length` before producing text. The same prompt at 2048 tokens
  completed normally; the writer now uses that budget. Mocked success, empty,
  malformed, and provider-failure cases pass, as does the targeted live
  HTTP profile-writing check. The final live synthetic AI batch passed all
  seven workflows, including profile writing. The questionnaire ranking is
  deterministic PHP scoring, not a Groq feature.
- [x] Fix lawyer case-summary generation by using strict Groq JSON Schema on
  the configured `openai/gpt-oss-120b` model, increasing the output budget,
  and rejecting malformed or incomplete responses before they can enter the
  session/save flow. Mocked valid/malformed/incomplete/provider-failure tests
  passed; a targeted live synthetic case-summary request passed.
- [x] Complete a focused read-only security review and fix the confirmed
  remember-me token issue: client and lawyer password changes now clear the
  existing token. The synthetic Apache regression confirmed old cookies fail
  after each role changes its password. The earlier admin-assistant permission
  gap also remains fixed with its regression test. A subsequent read-only pass
  confirmed no new vulnerabilities.
- [x] Fix the lawyer-creation verification permission bypass: a lawyer-only
  administrator may create pending profiles but cannot approve/reject/request
  documents without `verifications`; the synthetic HTTP regression passed.
- [x] Fix chatbot focus/hidden-state handling and verify open, close, early
  close, focus return, and absence of `aria-hidden` warnings in Playwright.
- [x] Earlier focused fast local-ready regression batch: all 12 mocked/unit
  and synthetic Apache/MySQL HTTP commands passed; post-test database check
  confirmed 25 tables and no remaining `@example.invalid` users.
- [x] Rerun the local mocked/synthetic suite: 14 invocations passed, followed
  by successful reruns of three HTTP suites after tightening synthetic-fixture
  cleanup. Seven live synthetic AI workflows and a 12-path public browser
  smoke check passed; no browser console errors or failed requests occurred.
  The opt-in live case-summary HTTP flow passed generation, approval/save,
  persistence/ownership checks, duplicate-save rejection, and cleanup.
  A saved-document-page regression also confirms site-wide brand and language
  translations remain intact.
- [x] Inventory the create/read/update/delete or state-transition operations
  exposed by client, lawyer, and administrator routes. The matrix in
  `MIGRATION-REPORT.md` records passed operations and explicitly marks actions
  with no endpoint rather than treating them as tested.
- [x] Preserve the prior 77-path synthetic HTTP CRUD/ownership/validation/
  persistence evidence without rerunning that passing suite. Add and run
  `tests\admin-crud-guards-http.php`: 22 administrator mutation routes rejected
  invalid CSRF, eight direct actions were denied to a lawyers-only admin, and
  cleanup verified no synthetic users or rate-limit rows remained.
- [x] Add and run `tests\lawyer-credential-http.php` for the previously
  unverified lawyer self-upload path. Invalid CSRF and invalid PDF input were
  rejected; valid private-file bytes and MySQL metadata persisted and read back.
  The synthetic account, profile, document, file, and rate-limit row were
  removed by cleanup assertions.
- [x] Apply the user's original-scope clarification: the application supports
  clients, lawyers, and administrators; website-content management was not an
  original feature, and saved-lawyer removal was not required. Do not add these
  features or count them as migration blockers.
- [x] Complete local Laragon acceptance for the major original workflows.
  The test evidence and limits are recorded in `MIGRATION-REPORT.md`; the
  77-path suite plus focused direct-request checks do not claim every possible
  route/query/method permutation.
- [ ] Optional future work, not local acceptance blockers: verify production
  deployment security, compare against a safe original-site visual reference,
  and perform a separately approved data/file cutover. SMTP/email delivery
  remains external configuration and was not part of this task.

The replacement is declared complete for local Laragon use. Do not treat this
status as production deployment approval or authorization to change the
original Laravel application or import real source data.
