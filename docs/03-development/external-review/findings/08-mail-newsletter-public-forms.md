# Findings — 08 mail-newsletter-public-forms

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Static source review. No mail, chatbot request or harness was run.

## Findings

### EXT-PUBLIC-01 — An unsubscribe does not stop marketing mail already queued

- **Severity:** medium
- **Location:** `packages/module-newsletter/src/Sending/NewsletterSending.php:552`; `packages/module-newsletter/src/Unsubscribe/Unsubscriptions.php:74`; `packages/module-mailing/src/Outbox/OutboxSender.php:61`, `:83`.
- **What is wrong:** Newsletter suppression is refreshed before rendering and enqueueing. The unsubscribe changes the subscriber and suppression state, but it neither cancels queued marketing rows nor supplies a live suppression check to final delivery.
- **Attack / failure scenario:** A recipient unsubscribes while a marketing message is waiting in the outbox or scheduled for retry. The already-addressed row can still be sent after the unsubscribe commits. This is a delivery-policy finding, with no legal conclusion.
- **Suggested fix:** Preserve marketing classification and original recipient identity on the outbox row. Recheck suppression immediately before a send or retry and give suppressed rows a terminal state.
- **Confidence:** certain for the missing check

### EXT-PUBLIC-02 — Public form and beacon resource costs start outside the delivery quotas

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/Forms/PublicFormHandler.php:254`, `:374`, `:398`; `packages/module-frontend/src/Ui/Controllers/Main/StatsController.php:47`; `packages/kernel/shared/src/Stats/StatsRecorder.php:167`, `:196`.
- **What is wrong:** FORM-IP-001 limits valid submissions dispatched to mail. Geo-enabled forms still record rejected attempts, including invalid and rate-limited attempts. The stateful statistics beacon reaches the session-backed guard before its own brake, including for invocations that ultimately write no event.
- **Attack / failure scenario:** Repeated anonymous form traffic can drive form-log writes when mail is already throttled. Cookie-free beacon traffic can create session-store entries independently of the event quota. Both cost installation resources without requiring a successful send or event.
- **Suggested fix:** Bound rejected-attempt logging separately, retaining aggregate counts. Perform beacon admission before opening a new guest session, and retain editor exclusion only where an existing identity needs checking.
- **Confidence:** certain for ordering, conditional on enabled features and the configured session handler

### EXT-PUBLIC-03 — The GeoIP reader has no recursive decoding budget

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/GeoIp/MmdbReader.php:207`, `:235`, `:245`, `:281`, `:347`; `packages/kernel/shared/src/GeoIp/CountryLookup.php:44`.
- **What is wrong:** File reads are bounded, but nested containers and pointer resolution recursively re-enter decode without a depth limit, visited-offset check or cumulative work limit.
- **Attack / failure scenario:** An installed corrupt or hostile MMDB with a pointer cycle or excessive nesting can exhaust the worker before the lookup can return its normal fail-open result. The relevant prerequisite is control over, or corruption of, the local database file.
- **Suggested fix:** Bound recursion depth, track active pointer offsets and cap cumulative decoder work. Reject a malformed database before activation.
- **Confidence:** certain

## Challenges to decisions

- **ADR-053 and ORDER-MAIL-001, attachment timing.** The recipient and body are queued from the order at send confirmation. The order provider resolves the PDF from current order data later and verifies existence and deletion state, not continuity of recipient or ownership. If the destination address or customer changes before send, the old recipient can receive the newly rendered document. This is a consequence of the documented live-render choice. Prefer an immutable revision or recheck recipient and document identity at dispatch. Invoice references carry an archived revision on the inspected path.
- **MailDoor production identification.** The request Host determines the production/test door for web-triggered queues, while canonicalBaseUrl builds outgoing links. If a nonproduction listener accepts the canonical authority, the production classification can suppress redirection to the test inbox. Keep deployment classification explicit or enforce trusted host routing. The known direct-form exception is separate.
- **Public delivery budgets.** Form mail now has per-address and per-form limits. It has no installation-wide mail budget on this path. KiBot has a shared global daily question cap, including the backend assistant, and per-address hourly/daily limits grouped by IPv6 /64. A question still occupies a worker across one or more bounded upstream calls after a disconnect, and public traffic can consume the common budget. Consider a concurrency bound or reserved staff capacity if operational isolation is required.

## Checked and fine

- **Form mail and headers:** Resetting cookies alone does not bypass the fixed address cap. Stock public-form routing and subjects come from the form definition and mail configuration, with the visitor address used for Reply-To. The sampled message path validates the address and rejects literal CR/LF in header values. Array-valued fields are normalized by field type. No path from an ordinary visitor field to envelope recipients or additional header lines was established.
- **Mail links and secrets:** The reviewed newsletter, statistics and login-related absolute link helpers use the canonical base. Separately, MailDoor uses Host for door classification. MailConfig uses its nonpersistent read path. The KiBot key path is configuration-owned and reads a local file. It is protected by the normal public document root, rather than a KeyStore containment check. The standalone bot belongs outside the framework's public document root unless explicitly deployed.
- **Newsletter tokens:** Purpose-bound HMACs are compared with hash_equals. Test capabilities cannot unsubscribe real recipients. The unsubscribe capability intentionally survives closing the newsletter while the recipient row remains, and repeated delivery of the same unsubscribe is idempotent in the normal path. There is no public subscriber lookup route in the sampled configuration. Suppression keys use normalized addresses. Dispatch timing remains EXT-PUBLIC-01.
- **Attachments:** The sampled application call sites derive references from loaded invoice, notice or order identity and an allowed kind. Revision-bound invoice attachments read archived bytes. Order live rendering is covered above. Missing/deleted source documents refuse rather than resolving by document display number.
- **Stats integrity:** The beacon accepts declared event names and bounded but caller-supplied path labels. The inspected report outputs escape those labels. The daily salt is random and stored under runtime state, outside the documented web root. Report tokens validate signature and expiry. Path labels are telemetry and do not verify an actual visit.
- **Chatbot output:** The adapter encodes answer text in JSON SSE events. The browser constructs answer text and links using DOM APIs, with HTTP(S) link filtering. The configured message count and length cap input history, while maxChars bounds retrieved source text. The question cap counts admissions, while upstream HTTP timeouts and maximum tool rounds bound work per question.
- **Form log:** The sampled logger records the configured identity field plus request/flow metadata, and the backend templates escape those values. The GeoIP decoder issue is separate from the documented fail-open policy.
