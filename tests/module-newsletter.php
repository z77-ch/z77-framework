<?php

/**
 * module-newsletter harness (CLI) — stage 1 of the newsletter (ADR-062,
 * docs/03-development/newsletter-bauplan.md): the package skeleton, the seams as
 * code, the recipient tokens, the built-in source `subscribers` and the five
 * tables, against a REAL MariaDB (throwaway schema per run) created by the
 * module's own MIGRATION through the `z77-db` application.
 *
 * What is load-bearing here:
 *
 *   - (S) the contract classes have the shape sent to the consuming project
 *     (contract v1): namespaces, constants, readonly properties in order,
 *     method names and parameters; the later stages' bodies say which stage;
 *   - (V) the value objects refuse what the contract rules out (reference over
 *     128, placeholder names outside [a-z0-9_-]+, an unknown state / kind /
 *     event, a recipient of another newsletter) and accept a bad e-mail;
 *   - (R) the four registries: the module config key AND the extension file
 *     `App/Config/<key>Config.inc.php`, merged over every module; a bad entry
 *     fails at registration naming its origin, a key / type / link name
 *     declared twice differently fails fast; the listeners never throw;
 *   - (T) the tokens: stable, purpose-separated, per recipient, another
 *     secret or a changed character refused, URL-safe, 256-bit;
 *   - (A) `migrate` creates the five tables (unicode_ci / InnoDB, the unique
 *     keys and indexes), a second migrate is a no-op, `diff` reports NO change;
 *   - (E) the entities round-trip, the unique keys hold case-insensitively;
 *   - (F) the source `subscribers` yields the active rows, suppression is
 *     NOT its job (decision 13: applied at the freeze).
 *
 * The marketing record, stage 1 (marketing-record-bauplan.md, 2026-12-17): the column
 * `refused_source` with its back-fill (A16), the third state and the origin of a «no» (E14, E15),
 * `MarketingRecords::answer()` / `refuse()` (E16, E17), the origin after the link (W6a).
 * Stage 2, the project's fields: the three lists `marketingInterests`, `marketingDateLabels`,
 * `marketingPeriodicities` (R20–R23), the column `periodicity` and the two child tables (A17),
 * `MarketingRecords::fields()` / `setFields()` (E18–E24).
 * Stage 3, every contact has a record — (MR), the last section, with module-contact registered: the
 * registry `marketingAddresses` (R24, MR1, MR2), the column `first_name` (A18), the reconciliation
 * before every recipient list: who gets a record and with what, invisible everywhere, nothing written
 * when nothing changed, a changed address, the «no» of the suppression list, a provider that throws
 * or is missing, addresses equal for the database only, writes in between and real concurrent
 * processes, the caller's unit of work, the cost with 2000 and 10 000 contacts (printed `measured:`).
 * Stage 4, the person's page `/mail-einstellungen/<token>` — the purpose `advertising` (T12), the reserved link name
 * (R17a), its texts and a project's own (R25–R27, AD19, AD20), the target of button and image (B13, B13a),
 * and (AD), before MR: the yes and the no in both
 * stores, the 60 days, a blocked address, the page on the real stack (a GET changes nothing, what it
 * tells and what not); yes, no and «Adresse sperren» at once in real processes (MR16b).
 *
 * Stage 2 (rendering, preview, test mail — 2026-12-05):
 *
 *   - (B) the seven built-in blocks: both halves, escaping, the target as a
 *     SELECT of the declared recipient links (never typed text), a placeholder
 *     in an address refused, the URL parity of every block (`URI_COUNT_ODD`),
 *     linkUrl / text / image / brand of the filled MailRenderContext; the
 *     block «Spalten» (`columns`, 2026-12-06, newsletter-sources-bauplan
 *     stage 5): two fixed 258 px cells, an optional photo, the link on the
 *     photo else on the heading, never a third column, its schema limits;
 *   - (P) the pipeline blocks → layout → placeholders: the 600 px layout with
 *     the logo slot and the foot (company, unsubscribe / service line), one
 *     placeholder pass escaped in HTML, the text half, parity of the whole
 *     mail, List-Unsubscribe, a throwing block = «nicht versendbar» naming the
 *     block, test tokens, the transient preview recipient, override-first;
 *   - (C) the content check: unknown placeholder / placeholder in an address /
 *     schema / block problems / image refusals blocking, the empty-value
 *     warnings counted over the included candidates; normalized parameters;
 *     the transient preview recipient; the logo as a data: URI;
 *   - (G) preview = queued body byte for byte; the test mail at once through
 *     the Mailer (a spy transport), «[Test] », test tokens of a TEST ROW that
 *     is never counted, reused per address, beside the frozen row;
 *   - (I) a content photo derived once per newsletter into the module's public
 *     DMS partition (a file-based DMS in the temp installation): 1200 px max,
 *     ?v=, refused when protected / no image, through the pipeline.
 *
 * Stage 3 (sending and the job — 2026-12-05), on the real outbox of module-mailing
 * (its migration runs into the same throwaway schema):
 *
 *   - (N) the freeze: dedupe by e-mail + reference, manual exclusions, the
 *     suppression rule (undeliverable every kind, unsubscribed marketing
 *     only), the source's excluded reason kept, test rows never frozen or
 *     counted; `recipients-frozen` listeners after the commit and BEFORE
 *     `sending`, a throwing listener logged; the live list applies the same;
 *   - (J) the job `newsletter`: chunks into the outbox with source
 *     `newsletter:<id>/<recipientId>`, chunk pacing (never more than
 *     `batchSize` of its mails waiting), one invalid address of n (n−1
 *     queued, the refused one with its reason), a throwing block refuses that
 *     recipient only, idempotent after a crash between chunk and row update,
 *     the suppression re-checked at render, List-Unsubscribe on marketing only,
 *     two newsletters sending at once, the outbox job kept queued, `queued` /
 *     `sent` events (sent once), the real outbox job end to end;
 *   - (K) close (cancels waiting rows, idempotent, one `closed` event, at
 *     `links_until` by the job), «Versand abbrechen» / «fortsetzen», re-send
 *     to a corrected address (same token), «Adresse sperren», statuses;
 *   - (L) the redirect stamped at the click on a non-production door = a test
 *     send; refused there without `redirectAllTo`;
 *   - (M) the pre-send check (mail setup, door, heartbeat, the job switched
 *     off, `ChecksParameters` with normalized parameters, a throwing source,
 *     counts, pace), the scheduled send (due time, «Planung aufheben», refused
 *     at due time stays scheduled), the test mail's mail check before its row,
 *     `Newsletters::draft()` (parameters validated, from a template / the last
 *     newsletter / empty);
 *   - (DD) `Newsletters::deleteDraft()` (2026-12-20): what goes, what is refused, joined with the
 *     project's own record, the row's lock against a send of another window (two connections).
 *
 * The Art per newsletter (newsletter-sources-bauplan.md stage 1, 2026-12-06): contract v1.1 in
 * S / V (RecipientCandidate::$basis, NewsletterView::$basis, draft()'s $basis — all last and
 * optional), the foot line of both advertising Arten (P), the migration filling every row from its
 * kind (A15), the stored Art with the derived kind and the '' / older-release fallback (E5b–E5d),
 * draft()'s precedence (M5b), the select «Art» in the follow region, the save, the copy, the send
 * dialog's fact line (Y14h–k).
 *
 * The gate and the one list (ADR-063, marketing-record-bauplan.md stage 6, 2026-12-17):
 *
 *   - (Q) THE GATE: {no record, never asked, yes, no, undeliverable} × {advertising, notice} — for the
 *     built-in list and for a project's own source whatever basis it claims; a stored «Werbung an
 *     Kunden» needs the yes; the stop between freeze and render, end to end through the outbox;
 *     a re-send to a corrected address (K4a), the retry veto (UC5a);
 *   - (O) with module-contact and its migrations added to the installation and three project roles
 *     (two that list their holders, one that does not): `OptionalSource` (a fake source), the filters
 *     Rolle and Gruppe alone and together, path labels, sub-groups, a deleted group, the gate behind
 *     the filters, the query count, the send dialog's words; what is left of the removed sources
 *     `contacts` / `members` (a sent row, a scheduled one, a copy), the help;
 *   - (A19–A19b) the migration: drafts and templates moved, sent and scheduled rows untouched, twice;
 *   - (MR) who has a record: the providers, `reconcile()`, the «no» of the suppression list, the yes
 *     carried over from a contact (MR18–MR20), concurrency, the cost.
 *
 * What became of a test mail (NEWSLETTER-TEST-RESULT-001, 2026-12-19): the two columns and the rows from
 * before them (A20), «not known» while it goes out, sent / only a file / failed with its reason, the log
 * line without an address (G13–G17), the dialog's line (Y28b), gone with the retention (D3a).
 *
 * Retention (ADR-062 decision 15, NEWSLETTER-RETENTION-001, 2026-12-07) — (D), the last section: the
 * job `newsletter-retention` (no schedule) anonymises every recipient row — test rows included — of
 * a newsletter `sent` / `closed` whose send ended (`sent_at`, else `closed_at`) more than 12 months
 * ago: e-mail filler, name / reference / values / reason / test_to emptied, state and excluded reason
 * kept, so the counts stay; a young send, a send `sending` (a re-send in flight) and a `pending` row
 * untouched; the suppression list, the subscribers and the outbox untouched; no time left → `again()`
 * with nothing written; idempotent; the unsubscribe and link tokens of an anonymised row resolve to
 * nothing (`invalid`, nothing written); a re-send of an anonymised row refused.
 *
 * The source «Members» (newsletter-sources-bauplan.md stage 4, 2026-12-07) — (Z), at the end, with
 * module-member registered and a file fixture `framework/member/accounts.json`: R3 skips `members`
 * while module-member is installed but not registered; only ACTIVE accounts, the language, the
 * values (`{briefanrede}` the greeting alone), the basis `none` (an advertising Art excludes
 * everyone), the default Art «Mitteilung», the help.
 *
 * «Senden als» (NEWSLETTER-SENDER-001, owner 2026-12-07) — in the sections it changes: the send
 * dialog's picker (Y16a), no identity → no button and the POST refused (Y16b), a forged index
 * refused (Y16c), the click's identity stored with the schedule / the freeze and on every outbox
 * row (Y17, Y18a, Y24a, N3, M10), a copy carries none (Y24a, M3, M4b, M11b), the test mail signed
 * by the identity handed in, the From address the account's (G3, Y28a); the test mail's identity is
 * remembered on the draft and proposed by both dialogs (Y28d).
 *
 * Stage 4 (public pages and the token API — 2026-12-05):
 *
 *   - (U) `resolveToken()`: a link token resolves (open, mayChange); an
 *     unsubscribe token at a link and a link token at the unsubscribe page,
 *     a tampered / foreign / unknown / malformed token and the preview token
 *     are null; a test token and a send under a redirect resolve with isTest;
 *     isOpen before / after `links_until` and `close()`; an anonymised row is
 *     null; `find()`, `recipients()` (frozen rows only, never a test row);
 *   - (W) the unsubscribe service: suppression `unsubscribed` + subscriber
 *     state, the `unsubscribed` event once, idempotent, a test link writes
 *     nothing, a closed newsletter's link still works, an undeliverable
 *     address keeps its reason; the next freeze skips the address «abgemeldet»
 *     (criterion 6); the reserved routes = the paths the mail carries; the
 *     page is #[Stateless] without #[HttpMethod], the POST is #[CapabilityPost]
 *     (no #[Stateless], #[Csrf], #[HttpMethod]);
 *   - (H) the REAL stack (PHP's server on the same database): a GET on every
 *     link of a queued mail sets no cookie, starts no session, changes nothing
 *     (criterion 8); POST on the GET 405, GET on the POST 303; the one-click
 *     POST without a session → 303, suppressed, the event once; idempotent;
 *     a test link 409; unknown 404 — and on the POST URL NO answer (303, 400,
 *     404, 409, 415, 405) carries Set-Cookie or leaves a session file; a POST
 *     sent WITH a session and a device cookie answers the same and leaves that
 *     session untouched, the action sees no cookie (a probe action); the
 *     one-click body is required (400 without it, nothing written); a fetch-
 *     mode (no-cors) one-click unsubscribes; 303 / HTML no-store; the
 *     Referrer-Policy header no-referrer;
 *   - (X) the REFERENCE capability page a project builds for its own link
 *     (`/bestellung/<token>`, written into the temp site by this harness):
 *     stateless GET + #[CapabilityPost] POST with 303 / 422 / 409 / 404 / 405.
 *
 * Run: php tests/module-newsletter.php   (or php tests/run.php module-newsletter)
 * The offline sections (S, V, R, T) run without a database; the DB sections
 * need a reachable MariaDB with credentials in `%USERPROFILE%\.z77\mariadb.txt`
 * or Z77_TEST_DB_*, else they print SKIPPED. Nothing is written into the
 * repository; the schema `z77test_<random>` and the temp installation are
 * removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-newsletter: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';
require_once __DIR__ . '/support/TestPng.php';
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

// Until the monorepo's `composer update z77/module-newsletter` has linked the
// package into vendor/, load it from packages/ (the member harnesses' pattern).
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Newsletter\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-newsletter/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
// module-member is not in the monorepo's vendor/ — the source «Members» (section Z) reads it from packages/.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Member\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-member/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Block\AbstractMailBlock;
use Z77\Module\Newsletter\Block\Builtin\ButtonBlock;
use Z77\Module\Newsletter\Block\Builtin\ColumnsBlock;
use Z77\Module\Newsletter\Block\Builtin\DividerBlock;
use Z77\Module\Newsletter\Block\Builtin\HeadingBlock;
use Z77\Module\Newsletter\Block\Builtin\ImageBlock;
use Z77\Module\Newsletter\Block\Builtin\ImageTextBlock;
use Z77\Module\Newsletter\Block\Builtin\TextBlock;
use Z77\Module\Newsletter\Mail\ContentCheck;
use Z77\Module\Newsletter\Mail\DmsImages;
use Z77\Module\Newsletter\Mail\DraftMails;
use Z77\Module\Newsletter\Mail\ImageSource;
use Z77\Module\Newsletter\Mail\LiveList;
use Z77\Module\Newsletter\Mail\MailEnvironment;
use Z77\Module\Newsletter\Mail\NewsletterRenderer;
use Z77\Module\Newsletter\Mail\RecipientNotSendable;
use Z77\Module\Newsletter\Marketing\AddressProvider;
use Z77\Module\Newsletter\Marketing\AdvertisingAnswers;
use Z77\Module\Newsletter\Marketing\AdvertisingTexts;
use Z77\Module\Newsletter\Marketing\ContactAddresses;
use Z77\Module\Newsletter\Marketing\MarketingAddress;
use Z77\Module\Newsletter\Marketing\MarketingLists;
use Z77\Module\Newsletter\Marketing\MarketingProviders;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Shared\Mail\FileTransport;
use Z77\Shared\Mail\HtmlToText;
use Z77\Shared\Mail\InlineImage;
use Z77\Shared\Mail\InlineImages;
use Z77\Shared\Mail\InlineImageSource;
use Z77\Shared\Mail\MailCompany;
use Z77\Shared\Mail\MailCompanySource;
use Z77\Shared\Mail\Mailer;
use Z77\Shared\Mail\SenderIdentities;
use Z77\Shared\Mail\SenderIdentity;
use Z77\Shared\Mail\MailTransport;
use Z77\Module\Newsletter\Block\MailBlock;
use Z77\Module\Newsletter\Block\DescribesBlock;
use Z77\Module\Newsletter\Block\MailBlocks;
use Z77\Module\Newsletter\Block\MailImage;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberDate;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberInterest;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterLinks;
use Z77\Module\Newsletter\NewsletterListener;
use Z77\Module\Newsletter\NewsletterListeners;
use Z77\Module\Newsletter\Newsletters;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\RecipientAccess;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Source\OptionalSource;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Module\Newsletter\Source\SubscriberSource;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Module\Newsletter\Ui\Controllers\Main\AdvertisingController;
use Z77\Module\Newsletter\Ui\Controllers\Main\UnsubscribeController;
use Z77\Module\Newsletter\Unsubscribe\QueuedMails;
use Z77\Module\Newsletter\Unsubscribe\Unsubscriptions;
use Z77\Core\Controller\ControllerHandler;
use Z77\Core\Services\CapabilityPostAction;
use Z77\Core\Services\StatelessAction;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Attributes\Csrf;
use Z77\Shared\Attributes\HttpMethod;
use Z77\Shared\Attributes\Stateless;
use Z77\Shared\Services\AuthService;
use Z77\Core\Config\AuthRole;
use Z77\Module\Mailing\Attachments\AttachmentProviders;
use Z77\Module\Mailing\Jobs\MailOutboxJob;
use Z77\Module\Mailing\Outbox\OutboxSender;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Mailing\Outbox\OutboxSettings;
use Z77\Module\Newsletter\Jobs\NewsletterJob;
use Z77\Module\Newsletter\Jobs\NewsletterRetentionJob;
use Z77\Module\Newsletter\Mail\Exclusions;
use Z77\Module\Newsletter\Mail\MailSetup;
use Z77\Module\Newsletter\Sending\NewsletterSending;
use Z77\Module\Newsletter\Sending\SendCheck;
use Z77\Module\Newsletter\Sending\SendRefused;
use Z77\Module\Newsletter\Source\ChecksParameters;
use Z77\Shared\Auth\AuthUser;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobQueue;
use Z77\Shared\Mail\MailDoor;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — got: {$got}" : '') . "\n"; }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

// ── doubles: what a project registers ────────────────────────────────────

final class HarnessDeliverySource implements RecipientSource
{
    public function label(): string { return 'Lieferabo'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return ['vorname' => 'Vorname', 'briefanrede' => 'Briefanrede']; }
    public function recipients(array $parameters): iterable { yield new RecipientCandidate('a@example.ch', 'Anna', reference: 'abo:1', values: ['vorname' => 'Anna']); }
}

final class HarnessOtherSource implements RecipientSource
{
    public function label(): string { return 'Andere'; }
    public function kind(): string { return 'promo'; }   // neither marketing nor service
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

final class HarnessNeedsArgs implements RecipientSource
{
    public function __construct(public string $x) {}
    public function label(): string { return ''; }
    public function kind(): string { return self::MARKETING; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

final class HarnessNotASource {}

final class HarnessDeliveryBlock extends AbstractMailBlock
{
    public function type(): string { return 'delivery'; }
    public function label(): string { return 'Lieferung'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

/** A project block on the contract itself (no base class), as contract v1 allows — and one that says what it does. */
class HarnessDirectBlock implements MailBlock
{
    public function type(): string { return 'direct'; }
    public function label(): string { return 'Direkt'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
    public function renderText(array $data, MailRenderContext $context): ?string { return null; }
    public function problems(array $data, \Z77\Module\Newsletter\NewsletterView $newsletter): array { return []; }
}

final class HarnessDescribedBlock extends AbstractMailBlock implements DescribesBlock
{
    public function type(): string { return 'described'; }
    public function label(): string { return 'Lieferdaten'; }
    public function description(): string { return ' Zeigt die nächste <Lieferung>. '; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

/** A second class claiming the same type. */
final class HarnessDeliveryBlockTwin extends AbstractMailBlock
{
    public function type(): string { return 'delivery'; }
    public function label(): string { return 'Lieferung'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

final class HarnessBadTypeBlock extends AbstractMailBlock
{
    public function type(): string { return 'Bad_Type'; }
    public function label(): string { return ''; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

final class HarnessListener implements NewsletterListener
{
    /** @var list<string> */
    public static array $heard = [];
    public function handle(NewsletterEvent $event): void { self::$heard[] = self::class . ':' . $event->name; }
}

final class HarnessThrowingListener implements NewsletterListener
{
    public function handle(NewsletterEvent $event): void { throw new \RuntimeException('listener broke'); }
}

final class HarnessSecondListener implements NewsletterListener
{
    public function handle(NewsletterEvent $event): void { HarnessListener::$heard[] = self::class . ':' . $event->name; }
}

// ── doubles of stage 2 (rendering, preview, test mail) ───────────────────

/** A source with placeholders and a parameter — what the warnings and the normalized parameters are checked on. */
final class HarnessListSource implements RecipientSource
{
    /** @var list<array> the parameters recipients() received */
    public static array $received = [];
    public function label(): string { return 'Liste'; }
    public function kind(): string { return self::MARKETING; }
    public function parameters(): array
    {
        return [
            ['key' => 'gruppe', 'kind' => 'select', 'label' => 'Gruppe', 'options' => ['alle' => 'Alle', 'vip' => 'VIP'], 'default' => 'alle'],
            ['key' => 'nur_aktive', 'kind' => 'bool', 'label' => 'Nur aktive'],
        ];
    }
    public function placeholders(): array { return ['vorname' => 'Vorname', 'briefanrede' => 'Briefanrede']; }
    public function recipients(array $parameters): iterable
    {
        self::$received[] = $parameters;
        yield new RecipientCandidate('dora@example.ch', 'Dora', reference: 'k:4', excludedReason: 'pausiert');
        yield new RecipientCandidate('anna@example.ch', 'Anna <Muster>', 'de', 'k:1', ['vorname' => 'Anna & Co', 'briefanrede' => 'Liebe Anna']);
        yield new RecipientCandidate('bert@example.ch', '', '', 'k:2', ['vorname' => '']);
        yield new RecipientCandidate('carla@example.ch', 'Carla', '', 'k:3', ['briefanrede' => 'Guten Tag']);
    }
}

final class HarnessEmptySource implements RecipientSource
{
    public function label(): string { return 'Leer'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

final class HarnessFailingSource implements RecipientSource
{
    public function label(): string { return 'Kaputt'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { throw new \RuntimeException('Datenbank weg'); }
}

/** The content photos without a DMS: document 7 is a 1200 × 600 photo, 8 is no image. */
final class HarnessImages implements ImageSource
{
    public function image(int $newsletterId, int $documentId): ?MailImage
    {
        return $documentId === 7 ? new MailImage("https://newsletter.example/media/newsletter/newsletter-{$newsletterId}/bild-7.jpg?v=abcd1234", 1200, 600) : null;
    }
    public function refusal(int $documentId): ?string { return $documentId === 7 ? null : "Nr. {$documentId} ist kein Bild."; }
}

final class HarnessBrokenBlock extends AbstractMailBlock
{
    public function type(): string { return 'broken'; }
    public function label(): string { return 'Lieferung'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { throw new \RuntimeException('Lieferdaten fehlen'); }
}

/** A project block that uses the recipient link of its own and a placeholder in its text. */
final class HarnessOrderBlock extends AbstractMailBlock
{
    public function type(): string { return 'order'; }
    public function label(): string { return 'Bestellung'; }
    public function schema(): array { return [['key' => 'hint', 'kind' => 'text', 'label' => 'Hinweis']]; }
    public function render(array $data, MailRenderContext $context): string
    {
        return '<p>' . htmlspecialchars((string) ($data['hint'] ?? '')) . ' <a href="' . htmlspecialchars($context->linkUrl('order')) . '">Bestellung ändern</a></p>';
    }
}

final class HarnessCompany implements MailCompanySource
{
    public function company(): ?MailCompany { return new MailCompany('Muster AG', 'Bahnhofstrasse 12 · 8001 Zürich', '044 123 45 67 · info@muster.ch'); }
}

final class HarnessLogo implements InlineImageSource
{
    public static string $path = '';
    public function image(): ?InlineImage { return InlineImage::fromFile(self::$path, 'Muster AG'); }
}

/** The transport of the test mail: keeps what it was handed; `$before` runs first (a probe, or a refusal it throws). */
final class HarnessTransport implements MailTransport
{
    /** @var list<array{sender: string, recipients: list<string>, data: string}> */
    public array $sent = [];
    public ?\Closure $before = null;
    public function send(string $sender, array $recipients, string $data): void
    {
        if ($this->before !== null) { ($this->before)(); }
        $this->sent[] = compact('sender', 'recipients', 'data');
    }
}

// ── doubles of stage 3 (sending and the job) ─────────────────────────────

/** A marketing source whose list the harness sets before each freeze. */
final class HarnessSendSource implements RecipientSource
{
    /** @var list<RecipientCandidate> */
    public static array $candidates = [];
    public function label(): string { return 'Versandliste'; }
    public function kind(): string { return self::MARKETING; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return ['vorname' => 'Vorname']; }
    public function recipients(array $parameters): iterable { yield from self::$candidates; }
}

/** The same as a SERVICE source — unsubscribed addresses still receive it, undeliverable ones not. */
final class HarnessServiceSource implements RecipientSource
{
    /** @var list<RecipientCandidate> */
    public static array $candidates = [];
    public function label(): string { return 'Lieferabo'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { yield from self::$candidates; }
}

/** A source with a parameter schema AND its own check (ChecksParameters, addendum 2). */
final class HarnessParamSource implements RecipientSource, ChecksParameters
{
    /** @var list<array> what problems() received */
    public static array $checked = [];
    /** @var list<?int> the newsletter id problems() received (F-15) */
    public static array $checkedIds = [];
    public static bool $throw = false;
    public function label(): string { return 'Runde'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array
    {
        return [
            ['key' => 'gruppe', 'kind' => 'select', 'label' => 'Gruppe', 'options' => ['a' => 'A', 'b' => 'B', 'gesperrt' => 'Gesperrt'], 'default' => 'a'],
            ['key' => 'tage', 'kind' => 'multiselect', 'label' => 'Tage', 'options' => ['mo' => 'Mo', 'di' => 'Di']],
            ['key' => 'ab', 'kind' => 'date', 'label' => 'Ab'],
        ];
    }
    public function placeholders(): array { return []; }
    public function problems(array $parameters, ?int $newsletterId): array
    {
        self::$checked[] = $parameters;
        self::$checkedIds[] = $newsletterId;
        if (self::$throw) {
            throw new \RuntimeException('Runde unbekannt');
        }
        return $parameters['gruppe'] === 'gesperrt' ? ['Die Gruppe «Gesperrt» bekommt keine Post.'] : [];
    }
    public function recipients(array $parameters): iterable { yield new RecipientCandidate('runde@example.ch', 'Runde'); }
}

/** A block that refuses ONE recipient: «a throw in a block fails that recipient, not the newsletter». */
final class HarnessPickyBlock extends AbstractMailBlock
{
    public function type(): string { return 'picky'; }
    public function label(): string { return 'Lieferdaten'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string
    {
        if (str_starts_with($context->recipient->email, 'kaputt')) {
            throw new \RuntimeException('Lieferdaten fehlen');
        }
        return '<p>Ihre Lieferdaten.</p>';
    }
}

/** Records "event:newsletterId" — and, at the freeze, what the database and the newsletter look like then. */
final class HarnessEventLog implements NewsletterListener
{
    /** @var list<string> */
    public static array $events = [];
    /** @var list<array{state: string, started: bool, rows: int}> */
    public static array $atFreeze = [];
    /** @var (\Closure(int): int)|null rows of a newsletter as ANOTHER connection sees them (= committed) */
    public static ?\Closure $committedRows = null;
    /** @var list<string> "email|recipientId" of every `unsubscribed` event (stage 4) */
    public static array $unsubscribed = [];
    public function handle(NewsletterEvent $event): void
    {
        self::$events[] = $event->name . ':' . $event->newsletter?->id;
        if ($event->name === NewsletterEvent::UNSUBSCRIBED) {
            self::$unsubscribed[] = $event->email . '|' . $event->recipient?->id;
        }
        if ($event->name === NewsletterEvent::RECIPIENTS_FROZEN) {
            self::$atFreeze[] = ['state' => $event->newsletter->state, 'started' => $event->newsletter->sendStartedAt !== null,
                'rows' => self::$committedRows !== null ? (self::$committedRows)($event->newsletter->id) : -1];
        }
    }
    /** @return list<string> the events of one newsletter, in order */
    public static function of(int $id): array
    {
        return array_values(array_map(fn(string $e) => strstr($e, ':', true), array_filter(self::$events, fn(string $e) => str_ends_with($e, ':' . $id))));
    }
}

// ── throwaway installation (no database needed for S, V, R, T) ───────────

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-newsletter-' . getmypid();
define('ABS_BASE_PATH', $base);
define('DEBUG', false);

$write = function (string $rel, string $content) use ($base): void {
    $path = $base . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
};
$rm = function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
$cleanup = ['db' => null];
register_shutdown_function(static function () use (&$cleanup, $rm, $base): void {
    if ($cleanup['db'] !== null) {
        [$admin, $dbName] = $cleanup['db'];
        try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    }
    $rm($base);
});

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$package  = $root . '/packages/module-newsletter';
$override = $base . '/override/module/newsletter';
$shop     = $base . '/project/shop';   // a project module of its own, next to the framework's

$writeFileFinder = function () use ($write, $override, $package, $shop, $root): void {
    $write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
        'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
        'namespaces'  => [
            'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$override, $package]],
            'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$shop]],
            'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
        ],
    ], true) . ';');
};
$writeFileFinder();
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => []],
], true) . ';');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
// The project module's own config: declares nothing for the newsletter at first.
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");

/** The DI wiring Bootstrap does, reduced to what the module reads. Calling it again is the «fresh request». */
$wireDi = static function () use ($base): UnifiedEntityManager {
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return DI::getUnifiedEntityManager();
};
$em = $wireDi();

$newsletterView = fn(int $id = 5, string $state = 'sent', array $over = []): NewsletterView => new NewsletterView(...($over + [
    'id' => $id, 'title' => 'Woche 49', 'subject' => 'Ihre Lieferung', 'state' => $state, 'sourceKey' => 'subscribers',
    'sourceParameters' => [], 'kind' => RecipientSource::MARKETING, 'isTestSend' => false,
    'linksUntil' => null, 'sendStartedAt' => null, 'closedAt' => null,
]));
$recipientView = fn(int $newsletterId = 5, array $over = []): RecipientView => new RecipientView(...($over + [
    'id' => 11, 'newsletterId' => $newsletterId, 'email' => 'a@example.ch', 'name' => 'Anna', 'language' => '',
    'reference' => 'abo:1', 'values' => ['vorname' => 'Anna'], 'excludedReason' => null, 'state' => 'sent',
]));

// ── S. contract shape ────────────────────────────────────────────────────

echo "S. Contract shape (contract v1 as sent to the consuming project)\n";

/** @return list<string> "name:type" of the public readonly properties, in declaration order */
$props = static function (string $class): array {
    $out = [];
    foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
        $out[] = ($p->isReadOnly() ? '' : '!rw ') . $p->getName() . ':' . $p->getType();
    }
    return $out;
};
/** @return string "name(type $a, type $b): ret" of a public method */
$sig = static function (string $class, string $method): string {
    $m = new \ReflectionMethod($class, $method);
    $ps = array_map(fn(\ReflectionParameter $p) => $p->getType() . ' $' . $p->getName(), $m->getParameters());
    return ($m->isStatic() ? 'static ' : '') . $method . '(' . implode(', ', $ps) . '): ' . $m->getReturnType();
};

check('S1 RecipientSource: interface, MARKETING/SERVICE, the five methods',
    interface_exists(RecipientSource::class) && RecipientSource::MARKETING === 'marketing' && RecipientSource::SERVICE === 'service'
    && $sig(RecipientSource::class, 'label') === 'label(): string' && $sig(RecipientSource::class, 'kind') === 'kind(): string'
    && $sig(RecipientSource::class, 'parameters') === 'parameters(): array' && $sig(RecipientSource::class, 'placeholders') === 'placeholders(): array'
    && $sig(RecipientSource::class, 'recipients') === 'recipients(array $parameters): iterable');
check('S2 RecipientCandidate: final, readonly email, name, language, reference, values, excludedReason with the contract defaults — v1.1: basis LAST, default null',
    (new \ReflectionClass(RecipientCandidate::class))->isFinal()
    && $props(RecipientCandidate::class) === ['email:string', 'name:string', 'language:string', 'reference:string', 'values:array', 'excludedReason:?string', 'basis:?string']
    && (fn(RecipientCandidate $c) => $c->name === '' && $c->language === '' && $c->reference === '' && $c->values === [] && $c->excludedReason === null && $c->basis === null)(new RecipientCandidate('x@example.ch')),
    json_encode($props(RecipientCandidate::class)));
check('S3 MailBlock: type, label, schema, render, renderText, problems; AbstractMailBlock: renderText null, problems []',
    $sig(MailBlock::class, 'render') === 'render(array $data, Z77\Module\Newsletter\Block\MailRenderContext $context): string'
    && $sig(MailBlock::class, 'renderText') === 'renderText(array $data, Z77\Module\Newsletter\Block\MailRenderContext $context): ?string'
    && $sig(MailBlock::class, 'problems') === 'problems(array $data, Z77\Module\Newsletter\NewsletterView $newsletter): array'
    && $sig(MailBlock::class, 'type') === 'type(): string' && $sig(MailBlock::class, 'schema') === 'schema(): array'
    && (new \ReflectionClass(AbstractMailBlock::class))->isAbstract()
    && (new HarnessDeliveryBlock())->problems([], $newsletterView()) === []);
check('S4 MailRenderContext: final, readonly recipient + newsletter, linkUrl / text / image / brand',
    (new \ReflectionClass(MailRenderContext::class))->isFinal()
    && $props(MailRenderContext::class) === ['recipient:Z77\Module\Newsletter\RecipientView', 'newsletter:Z77\Module\Newsletter\NewsletterView']
    && $sig(MailRenderContext::class, 'linkUrl') === 'linkUrl(string $name): string' && $sig(MailRenderContext::class, 'text') === 'text(string $markdown): string'
    && $sig(MailRenderContext::class, 'image') === 'image(int $documentId): ?Z77\Module\Newsletter\Block\MailImage' && $sig(MailRenderContext::class, 'brand') === 'brand(string $key): string',
    json_encode($props(MailRenderContext::class)));
check('S5 MailImage: url, width, height', $props(MailImage::class) === ['url:string', 'width:int', 'height:int']);
check('S6 Newsletters: final, static create(), resolveToken / find / recipients / close with the contract signatures',
    (new \ReflectionClass(Newsletters::class))->isFinal()
    && in_array($sig(Newsletters::class, 'create'), ['static create(): self', 'static create(): ' . Newsletters::class], true)   // PHP 8.5 reflects `self` resolved
    && $sig(Newsletters::class, 'resolveToken') === 'resolveToken(string $token): ?Z77\Module\Newsletter\RecipientAccess'
    && $sig(Newsletters::class, 'find') === 'find(int $newsletterId): ?Z77\Module\Newsletter\NewsletterView'
    && $sig(Newsletters::class, 'recipients') === 'recipients(int $newsletterId): iterable'
    && $sig(Newsletters::class, 'close') === 'close(int $newsletterId, string $actor): void');
check('S7 RecipientAccess: readonly recipient, newsletter, isOpen, isTest; mayChange(): bool',
    $props(RecipientAccess::class) === ['recipient:Z77\Module\Newsletter\RecipientView', 'newsletter:Z77\Module\Newsletter\NewsletterView', 'isOpen:bool', 'isTest:bool']
    && $sig(RecipientAccess::class, 'mayChange') === 'mayChange(): bool');
check('S8 NewsletterView: the eleven readonly properties in contract order — v1.1: basis twelfth (last)',
    $props(NewsletterView::class) === ['id:int', 'title:string', 'subject:string', 'state:string', 'sourceKey:string', 'sourceParameters:array', 'kind:string',
        'isTestSend:bool', 'linksUntil:?DateTimeImmutable', 'sendStartedAt:?DateTimeImmutable', 'closedAt:?DateTimeImmutable', 'basis:string'],
    json_encode($props(NewsletterView::class)));
check('S9 RecipientView: the nine readonly properties in contract order',
    $props(RecipientView::class) === ['id:int', 'newsletterId:int', 'email:string', 'name:string', 'language:string', 'reference:string', 'values:array', 'excludedReason:?string', 'state:string'],
    json_encode($props(RecipientView::class)));
check('S10 NewsletterListener::handle(NewsletterEvent): void; NewsletterEvent: the five names, readonly name, newsletter, recipient, email',
    $sig(NewsletterListener::class, 'handle') === 'handle(Z77\Module\Newsletter\NewsletterEvent $event): void'
    && NewsletterEvent::RECIPIENTS_FROZEN === 'recipients-frozen' && NewsletterEvent::QUEUED === 'queued' && NewsletterEvent::SENT === 'sent'
    && NewsletterEvent::CLOSED === 'closed' && NewsletterEvent::UNSUBSCRIBED === 'unsubscribed'
    && $props(NewsletterEvent::class) === ['name:string', 'newsletter:?Z77\Module\Newsletter\NewsletterView', 'recipient:?Z77\Module\Newsletter\RecipientView', 'email:string']);
$ctx = new MailRenderContext($recipientView(), $newsletterView());
$stage = static fn(callable $fn): string => (string) caught($fn, \LogicException::class)?->getMessage();
check('S11 a context without the render environment throws LogicException (stage 2 builds it); stage 4: resolveToken() answers a malformed token and the preview\'s inert token with null before any database read',
    str_contains($stage(fn() => $ctx->linkUrl('order')), 'render environment') && str_contains($stage(fn() => $ctx->text('**x**')), 'render environment')
    && str_contains($stage(fn() => $ctx->image(1)), 'render environment') && str_contains($stage(fn() => $ctx->brand('primary')), 'render environment')
    && Newsletters::create()->resolveToken('1.x') === null && Newsletters::create()->resolveToken(RecipientTokens::PREVIEW_TOKEN) === null
    && Newsletters::create()->resolveToken('') === null);
check('S12 stage 3 is ADDITIVE: ChecksParameters::problems(array $parameters, ?int $newsletterId): array (an optional second source interface; the id since F-15, 2026-12-05); Newsletters::draft(string $sourceKey, array $parameters, string $actor, ?int $copyOf, string $title, ?string $basis): NewsletterView (basis LAST, v1.1); close() keeps its v1 signature',
    interface_exists(ChecksParameters::class) && !is_subclass_of(ChecksParameters::class, RecipientSource::class)
    && $sig(ChecksParameters::class, 'problems') === 'problems(array $parameters, ?int $newsletterId): array'
    && $sig(Newsletters::class, 'draft') === 'draft(string $sourceKey, array $parameters, string $actor, ?int $copyOf, string $title, ?string $basis): Z77\Module\Newsletter\NewsletterView'
    && (new \ReflectionMethod(Newsletters::class, 'draft'))->getParameters()[5]->getDefaultValue() === null
    && $sig(Newsletters::class, 'close') === 'close(int $newsletterId, string $actor): void');
$v1View = new NewsletterView(5, 'Woche 49', 'S', 'draft', 'abo', [], RecipientSource::SERVICE, false, null, null, null);   // positional, eleven arguments: a v1 caller
check('S13 contract v1.1 / v1.2: what a stored newsletter may hold is opt_in | customer | service on NewsletterView, what can be CHOSEN is opt_in | service, and every write turns customer into opt_in (writableBasis(), ADR-063 decision 11); the three candidate bases stay on RecipientCandidate; RecipientSource unchanged (kind() stays, no OffersBases / ChecksBasis); a NewsletterView built WITHOUT basis derives it from kind (marketing → opt_in, service → service)',
    NewsletterView::BASES === ['opt_in', 'customer', 'service'] && RecipientCandidate::BASES === ['opt_in', 'customer', 'none']
    && NewsletterView::SELECTABLE_BASES === ['opt_in', 'service'] && array_map(NewsletterView::writableBasis(...), NewsletterView::BASES) === ['opt_in', 'opt_in', 'service']
    && count((new \ReflectionClass(RecipientSource::class))->getMethods()) === 5
    && !interface_exists('Z77\Module\Newsletter\Source\OffersBases') && !interface_exists('Z77\Module\Newsletter\Source\ChecksBasis')
    && $v1View->basis === 'service' && $newsletterView()->basis === 'opt_in'
    && $newsletterView(5, 'draft', ['kind' => 'marketing', 'basis' => 'customer'])->basis === 'customer');

// ── V. value objects ─────────────────────────────────────────────────────

echo "V. Value objects (the contract's invariants in the constructor)\n";
check('V1 a reference of 128 characters (multibyte counted as characters) is accepted, 129 refused',
    (new RecipientCandidate('a@example.ch', reference: str_repeat('ä', 128)))->reference === str_repeat('ä', 128)
    && caught(fn() => new RecipientCandidate('a@example.ch', reference: str_repeat('x', 129)), \InvalidArgumentException::class) !== null);
check('V2 placeholder names [a-z0-9_-]+ accepted; upper case, a space, braces, a numeric key refused',
    (new RecipientCandidate('a@example.ch', values: ['vorname' => 'Anna', 'brief_anrede-2' => 'Liebe Anna']))->values['vorname'] === 'Anna'
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['Vorname' => 'x']), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['vor name' => 'x']), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['{vorname}' => 'x']), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['x']), \InvalidArgumentException::class) !== null);
check('V3 a placeholder value must be a string (an int or null is refused)',
    caught(fn() => new RecipientCandidate('a@example.ch', values: ['nr' => 5]), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['nr' => null]), \InvalidArgumentException::class) !== null);
check('V4 an invalid e-mail address is NOT refused by the candidate (refused per recipient at queueing — criterion 4)',
    (new RecipientCandidate('kein-at-zeichen'))->email === 'kein-at-zeichen');
check('V5 the dedupe key is the lower-cased e-mail + reference',
    (new RecipientCandidate(' Anna@Example.CH ', reference: 'abo:1'))->dedupeKey() === (new RecipientCandidate('anna@example.ch', reference: 'abo:1'))->dedupeKey()
    && (new RecipientCandidate('anna@example.ch', reference: 'abo:1'))->dedupeKey() !== (new RecipientCandidate('anna@example.ch', reference: 'abo:2'))->dedupeKey());
check('V6 NewsletterView refuses an unknown state and an unknown kind — v1.1: an unknown basis and a basis that does not fit the kind (service ≠ marketing, customer ≠ service)',
    caught(fn() => $newsletterView(5, 'archived'), \InvalidArgumentException::class) !== null
    && caught(fn() => $newsletterView(5, 'sent', ['kind' => 'promo']), \InvalidArgumentException::class) !== null
    && caught(fn() => $newsletterView(5, 'sent', ['basis' => 'none']), \InvalidArgumentException::class) !== null
    && caught(fn() => $newsletterView(5, 'sent', ['basis' => 'service']), \InvalidArgumentException::class) !== null
    && caught(fn() => $newsletterView(5, 'sent', ['kind' => 'service', 'basis' => 'customer']), \InvalidArgumentException::class) !== null
    && $newsletterView(5, 'draft')->state === 'draft');
check('V6b RecipientCandidate::$basis (v1.1, deprecated since v1.2 — nothing reads it): opt_in, customer, none or null accepted, another string refused; basisOfKind(): marketing → opt_in, service → none',
    (new RecipientCandidate('a@example.ch', basis: 'customer'))->basis === 'customer' && (new RecipientCandidate('a@example.ch', basis: 'none'))->basis === 'none'
    && caught(fn() => new RecipientCandidate('a@example.ch', basis: 'service'), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', basis: 'OPT_IN'), \InvalidArgumentException::class) !== null
    && RecipientCandidate::basisOfKind('marketing') === 'opt_in' && RecipientCandidate::basisOfKind('service') === 'none');
check('V7 RecipientView refuses an unknown state, a reference over 128 and a bad placeholder name',
    caught(fn() => $recipientView(5, ['state' => 'bounced']), \InvalidArgumentException::class) !== null
    && caught(fn() => $recipientView(5, ['reference' => str_repeat('x', 129)]), \InvalidArgumentException::class) !== null
    && caught(fn() => $recipientView(5, ['values' => ['Bad' => 'x']]), \InvalidArgumentException::class) !== null);
$open = new RecipientAccess($recipientView(), $newsletterView(), isOpen: true, isTest: false);
check('V8 RecipientAccess::mayChange() = isOpen && !isTest',
    $open->mayChange() && !(new RecipientAccess($recipientView(), $newsletterView(), true, true))->mayChange()
    && !(new RecipientAccess($recipientView(), $newsletterView(), false, false))->mayChange());
check('V9 a recipient of another newsletter is refused by RecipientAccess and MailRenderContext',
    caught(fn() => new RecipientAccess($recipientView(6), $newsletterView(5), true, false), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailRenderContext($recipientView(6), $newsletterView(5)), \InvalidArgumentException::class) !== null);
check('V10 NewsletterEvent: a known name with its newsletter; unsubscribed with an e-mail, also without a newsletter',
    (new NewsletterEvent(NewsletterEvent::SENT, $newsletterView()))->email === ''
    && (new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, null, null, 'a@example.ch'))->newsletter === null
    && (new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $newsletterView(), $recipientView(), 'a@example.ch'))->recipient?->id === 11);
check('V11 NewsletterEvent refuses: an unknown name, `sent` without a newsletter, `queued` with an e-mail, `unsubscribed` without one, a foreign recipient',
    caught(fn() => new NewsletterEvent('opened', $newsletterView()), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::SENT, null), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::QUEUED, $newsletterView(), null, 'a@example.ch'), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $newsletterView(), $recipientView()), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $newsletterView(5), $recipientView(6), 'a@example.ch'), \InvalidArgumentException::class) !== null);
check('V12 MailImage: an absolute http(s) URL and a size of at least 1 px; a relative URL, a quote, a zero size refused',
    (new MailImage('https://example.ch/media/newsletter/5/foto.jpg?v=abc', 1200, 800))->width === 1200
    && caught(fn() => new MailImage('/media/foto.jpg', 10, 10), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailImage('https://example.ch/a".jpg', 10, 10), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailImage('https://example.ch/a.jpg', 0, 10), \InvalidArgumentException::class) !== null);

// ── R. registries ────────────────────────────────────────────────────────

echo "R. The four registries (module config key + extension file, merged over all modules)\n";
$modules = DI::getModuleManager();
$config  = $modules->getModuleConfig('newsletter');
check('R1 newsletterConfig.inc.php declares the four keys; ONE built-in source, `subscribers` (ADR-063 decision 13), the seven built-in blocks (stage 2 + `columns`), no links / listeners; brand = no deviation',
    $config?->get('newsletterSources') === ['subscribers' => SubscriberSource::class]
    && $config->get('newsletterBlocks') === [HeadingBlock::class, TextBlock::class, ImageBlock::class, ImageTextBlock::class, ColumnsBlock::class, ButtonBlock::class, DividerBlock::class]
    && $config->get('newsletterLinks') === [] && $config->get('newsletterListeners') === [] && $config->get('brand') === []);
check('R2 module role EDITOR (decision 9), no view area, the nine entities announced (the two child tables of the marketing record since stage 2; the sign-up\'s request and mail since ADR-064 stage 1)',
    $config->get('moduleRole') === 'editor' && $config->get('viewArea') === false
    && $config->get('doctrineEntities') === [Newsletter::class, NewsletterRecipient::class, NewsletterExclusion::class, NewsletterSubscriber::class, NewsletterSuppression::class,
        NewsletterSubscriberDate::class, NewsletterSubscriberInterest::class, \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest::class, \Z77\Module\Newsletter\SignUp\Entities\SignUpMail::class]);
$sources = RecipientSources::fromModules($modules);
check('R3 sources from the modules: the one list `subscribers` = «Marketing-Datensätze», marketing, `{vorname}` and `{briefanrede}`; no filter while module-contact is installed but not registered (ContactAddresses::available() false, no error). The former sources `contacts` / `members` are gone — a newsletter that still names one reads «gibt es nicht (mehr)»',
    $sources->keys() === ['subscribers'] && !$sources->has('contacts') && !$sources->has('members')
    && \Z77\Module\Newsletter\Marketing\ContactAddresses::available() === false
    && $sources->get('subscribers')->label() === 'Marketing-Datensätze'
    && $sources->get('subscribers')->kind() === RecipientSource::MARKETING && $sources->get('subscribers')->parameters() === []
    && array_keys($sources->get('subscribers')->placeholders()) === ['vorname', 'briefanrede']
    && RecipientSources::REMOVED === ['contacts' => 'Kontakte', 'members' => 'Members']
    && caught(fn() => $sources->get('contacts'), \OutOfBoundsException::class) !== null
    && RecipientSources::unknown('contacts') === 'Die Empfängerquelle «contacts» gibt es nicht (mehr).',
    json_encode([$sources->keys(), RecipientSources::unknown('contacts')], JSON_UNESCAPED_UNICODE));
check('R4 from the modules: the seven built-in block types in order; no links, no listeners of our own',
    MailBlocks::fromModules($modules)->types() === ['heading', 'text', 'image', 'image-text', 'columns', 'button', 'divider'] &&NewsletterLinks::fromModules($modules)->names() === []
    && NewsletterListeners::fromModules($modules)->classes() === []);

// A project registers in the extension files of its OWN module, and in its module config.
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false, 'newsletterLinks' => ['order' => ['path' => '/bestellung/{token}', 'label' => 'Bestellseite']]];");
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['abo-delivery' => \\HarnessDeliverySource::class];");
$write('project/shop/src/App/Config/newsletterBlocksConfig.inc.php', "<?php return [\\HarnessDeliveryBlock::class];");
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessListener::class, \\HarnessThrowingListener::class];");
// … and a project may also add to the newsletter module itself through its override path.
$write('override/module/newsletter/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessSecondListener::class, \\HarnessListener::class];");
$em = $wireDi();
$modules = DI::getModuleManager();
$sources = RecipientSources::fromModules($modules);
check('R5 a project source in its extension file joins the built-in one, in module order; kind() from the class',
    $sources->keys() === ['subscribers', 'abo-delivery'] && $sources->get('abo-delivery')->kind() === RecipientSource::SERVICE,
    json_encode($sources->keys()));
check('R6 a project block in its extension file is registered by its type(), after the built-in ones', MailBlocks::fromModules($modules)->types() === ['heading', 'text', 'image', 'image-text', 'columns', 'button', 'divider', 'delivery']
    && MailBlocks::fromModules($modules)->get('delivery') instanceof HarnessDeliveryBlock);
$described = new MailBlocks([HarnessDirectBlock::class, HarnessDeliveryBlock::class, HarnessDescribedBlock::class]);
$builtinTexts = [];
foreach (MailBlocks::fromModules($modules)->types() as $type) {
    $builtinTexts[$type] = MailBlocks::fromModules($modules)->description($type);
}
check('R6a description(): the sentence of a block with `DescribesBlock`, trimmed; \'\' for a block without it, one that implements the contract directly included; of the built-in ones only «Spalten» has one; an unknown type throws',
    $described->description('direct') === '' && $described->description('delivery') === '' && $described->description('described') === 'Zeigt die nächste <Lieferung>.'
    && array_keys(array_filter($builtinTexts)) === ['columns'] && caught(fn() => $described->description('nope'), \OutOfBoundsException::class) !== null,
    json_encode($builtinTexts, JSON_UNESCAPED_UNICODE));
$links = NewsletterLinks::fromModules($modules);
check('R7 a link in a project module\'s config: path, label, url() with the token in place of {token}',
    $links->names() === ['order'] && $links->path('order') === '/bestellung/{token}' && $links->label('order') === 'Bestellseite'
    && $links->url('order', 'https://example.ch/', '12.abc_-') === 'https://example.ch/bestellung/12.abc_-');
$listeners = NewsletterListeners::fromModules($modules);
check('R8 listeners merged over the override of module newsletter and the project module, each class once, module order',
    $listeners->classes() === [HarnessSecondListener::class, HarnessListener::class, HarnessThrowingListener::class], json_encode($listeners->classes()));
$logFile = $base . '/php-error.log';
$oldLog  = ini_set('error_log', $logFile);
HarnessListener::$heard = [];
$listeners->announce(new NewsletterEvent(NewsletterEvent::CLOSED, $newsletterView()));
ini_set('error_log', (string) $oldLog);
check('R9 announce(): every listener hears the event once; a throwing one is logged and the others still run',
    HarnessListener::$heard === [HarnessSecondListener::class . ':closed', HarnessListener::class . ':closed']
    && str_contains((string) @file_get_contents($logFile), 'HarnessThrowingListener failed on \'closed\' — listener broke'),
    json_encode(HarnessListener::$heard));

// Duplicates and bad entries fail fast, naming the origin.
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['subscribers' => \\HarnessDeliverySource::class];");
$em = $wireDi();
$e = caught(fn() => RecipientSources::fromModules(DI::getModuleManager()), \RuntimeException::class);
check('R10 a source key declared by a second class fails at registration naming both origins',
    str_contains((string) $e?->getMessage(), "'subscribers' is already provided by " . SubscriberSource::class)
    && str_contains((string) $e?->getMessage(), 'newsletterSourcesConfig.inc.php'), (string) $e?->getMessage());
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['subscribers' => \\" . SubscriberSource::class . "::class];");
$em = $wireDi();
check('R11 the same class under the same key twice is no conflict', RecipientSources::fromModules(DI::getModuleManager())->keys() === ['subscribers']);
@unlink($shop . '/src/App/Config/newsletterSourcesConfig.inc.php');
$write('project/shop/src/App/Config/newsletterBlocksConfig.inc.php', "<?php return [\\HarnessDeliveryBlock::class, \\HarnessDeliveryBlockTwin::class];");
$em = $wireDi();
$e = caught(fn() => MailBlocks::fromModules(DI::getModuleManager()), \RuntimeException::class);
check('R12 a block type declared by two classes fails at registration', str_contains((string) $e?->getMessage(), "block type 'delivery' is already provided by HarnessDeliveryBlock"), (string) $e?->getMessage());
$write('override/module/newsletter/src/App/Config/newsletterLinksConfig.inc.php', "<?php return ['order' => ['path' => '/order/{token}', 'label' => 'Bestellseite']];");
$em = $wireDi();
$e = caught(fn() => NewsletterLinks::fromModules(DI::getModuleManager()), \RuntimeException::class);
check('R13 a link name declared twice differently fails at registration', str_contains((string) $e?->getMessage(), "link 'order' is already declared differently"), (string) $e?->getMessage());
@unlink($override . '/src/App/Config/newsletterLinksConfig.inc.php');
@unlink($override . '/src/App/Config/newsletterListenersConfig.inc.php');
@unlink($shop . '/src/App/Config/newsletterBlocksConfig.inc.php');
@unlink($shop . '/src/App/Config/newsletterListenersConfig.inc.php');
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");
$em = $wireDi();

$msg = static fn(callable $fn): string => (string) caught($fn, \RuntimeException::class)?->getMessage();
check('R14 sources: a list, a bad key, a missing class, not a source, a constructor with arguments — each refused naming the problem',
    str_contains($msg(fn() => new RecipientSources([HarnessDeliverySource::class])), 'key =>')
    && str_contains($msg(fn() => new RecipientSources(['Abo_1' => HarnessDeliverySource::class])), 'kebab')
    && str_contains($msg(fn() => new RecipientSources(['abo' => 'Nope\\Missing'])), 'non-existent')
    && str_contains($msg(fn() => new RecipientSources(['abo' => HarnessNotASource::class])), 'does not implement')
    && str_contains($msg(fn() => new RecipientSources(['abo' => HarnessNeedsArgs::class])), 'without arguments'));
check('R15 a source whose kind() is neither marketing nor service is refused at its first use; an unknown key too',
    caught(fn() => (new RecipientSources(['other' => HarnessOtherSource::class]))->get('other'), \UnexpectedValueException::class) !== null
    && caught(fn() => (new RecipientSources())->get('nope'), \OutOfBoundsException::class) !== null);
check('R16 blocks: a map instead of a list, not a block, a non-kebab type() — refused; an unknown type throws',
    str_contains($msg(fn() => new MailBlocks(['delivery' => HarnessDeliveryBlock::class])), 'list of')
    && str_contains($msg(fn() => new MailBlocks([HarnessNotASource::class])), 'does not implement')
    && str_contains($msg(fn() => new MailBlocks([HarnessBadTypeBlock::class])), 'kebab')
    && caught(fn() => (new MailBlocks())->get('nope'), \OutOfBoundsException::class) !== null);
check('R17 links: the own site only — no {token}, two {token}, another brace, no leading /, // (protocol-relative), a scheme, whitespace, a backslash, an empty label — refused',
    str_contains($msg(fn() => new NewsletterLinks(['order' => ['path' => '/bestellung', 'label' => 'x']])), "needs a 'path'")
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b/{token}/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b/{token}/{id}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => 'b/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '//evil.example/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => 'https://evil.example/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b /{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b\\{token}', 'label' => 'x']])) !== ''
    && str_contains($msg(fn() => new NewsletterLinks(['order' => ['path' => '/b/{token}', 'label' => ' ']])), "'label'")
    && str_contains($msg(fn() => new NewsletterLinks(['Order' => ['path' => '/b/{token}', 'label' => 'x']])), 'kebab')
    && (new NewsletterLinks(['order' => ['path' => '/b/{token}?x=1', 'label' => 'x']]))->has('order')
    && caught(fn() => (new NewsletterLinks())->path('nope'), \OutOfBoundsException::class) !== null);
check('R17a the link name `mail-einstellungen` is the framework\'s own target — a project that declares it is refused with that reason',
    str_contains($msg(fn() => new NewsletterLinks(['mail-einstellungen' => ['path' => '/b/{token}', 'label' => 'x']])), "the link name 'mail-einstellungen' is the framework's own"));
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return ['a' => \\HarnessSecondListener::class];");
$write('override/module/newsletter/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessNotASource::class, \\HarnessListener::class];");
$em = $wireDi();
$oldLog = ini_set('error_log', $logFile);
$broken = NewsletterListeners::fromModules(DI::getModuleManager());
HarnessListener::$heard = [];
$broken->announce(new NewsletterEvent(NewsletterEvent::SENT, $newsletterView()));
ini_set('error_log', (string) $oldLog);
check('R18 listeners never throw: a declaration that is no list is logged and skipped, a class that is no listener is logged at announce, the others still run',
    HarnessListener::$heard === [HarnessListener::class . ':sent'] && str_contains((string) file_get_contents($logFile), 'must be a list of')
    && str_contains((string) file_get_contents($logFile), 'HarnessNotASource failed'), json_encode(HarnessListener::$heard));
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return 'not an array';");
$em = $wireDi();
$oldLog = ini_set('error_log', $logFile);
HarnessListener::$heard = [];
NewsletterListeners::fromModules(DI::getModuleManager())->announce(new NewsletterEvent(NewsletterEvent::SENT, $newsletterView()));
ini_set('error_log', (string) $oldLog);
check('R19 an extension file that cannot be read skips THAT module (logged); the other modules\' listeners still run',
    HarnessListener::$heard === [HarnessListener::class . ':sent'] && str_contains((string) file_get_contents($logFile), "declarations of module 'shop' could not be read"),
    json_encode(HarnessListener::$heard));
@unlink($override . '/src/App/Config/newsletterListenersConfig.inc.php');
@unlink($shop . '/src/App/Config/newsletterListenersConfig.inc.php');
$em = $wireDi();

// The project's lists for the marketing record (ADR-063 decision 4, Q8): three registries of one shape.
$lists = MarketingLists::fromModules(DI::getModuleManager());
check('R20 the three lists of the marketing record are declared and shipped EMPTY',
    DI::getModuleManager()->getModuleConfig('newsletter')?->get('marketingInterests') === [] && DI::getModuleManager()->getModuleConfig('newsletter')->get('marketingDateLabels') === []
    && DI::getModuleManager()->getModuleConfig('newsletter')->get('marketingPeriodicities') === []
    && $lists->interests() === [] && $lists->dateLabels() === [] && $lists->periodicities() === []);
$write('project/shop/src/App/Config/marketingInterestsConfig.inc.php', "<?php return ['recipes' => ' Rezepte ', 'events' => 'Anlässe'];");
$write('project/shop/src/App/Config/marketingDateLabelsConfig.inc.php', "<?php return ['birthday' => 'Geburtstag'];");
$write('project/shop/src/App/Config/marketingPeriodicitiesConfig.inc.php', "<?php return ['monthly' => 'Monatlich', 'every-2-weeks' => 'Alle 2 Wochen'];");
$write('override/module/newsletter/src/App/Config/marketingInterestsConfig.inc.php', "<?php return ['news' => 'Neuheiten', 'recipes' => 'Rezepte'];");
$em = $wireDi();
$lists = MarketingLists::fromModules(DI::getModuleManager());
check('R21 each list from its own extension file, key => trimmed label, merged over the modules in module order; the same key with the same label twice is no conflict',
    $lists->interests() === ['news' => 'Neuheiten', 'recipes' => 'Rezepte', 'events' => 'Anlässe'] && $lists->dateLabels() === ['birthday' => 'Geburtstag']
    && $lists->periodicities() === ['monthly' => 'Monatlich', 'every-2-weeks' => 'Alle 2 Wochen'],
    json_encode([$lists->interests(), $lists->dateLabels(), $lists->periodicities()], JSON_UNESCAPED_UNICODE));
$listFaults = [];
foreach (['marketingInterests' => 'interests', 'marketingDateLabels' => 'dateLabels', 'marketingPeriodicities' => 'periodicities'] as $listKey => $listMethod) {
    @unlink($override . '/src/App/Config/marketingInterestsConfig.inc.php');
    $write("override/module/newsletter/src/App/Config/{$listKey}Config.inc.php", "<?php return ['a-key' => 'Eins'];");
    $write("project/shop/src/App/Config/{$listKey}Config.inc.php", "<?php return ['a-key' => 'Zwei'];");
    $em = $wireDi();
    $listFaults["{$listKey} twice"] = $msg(fn() => MarketingLists::fromModules(DI::getModuleManager()));
    $write("project/shop/src/App/Config/{$listKey}Config.inc.php", "<?php return ['Bad_Key' => 'x'];");
    $em = $wireDi();
    $listFaults["{$listKey} bad key"] = $msg(fn() => MarketingLists::fromModules(DI::getModuleManager()));
    @unlink($override . "/src/App/Config/{$listKey}Config.inc.php");
    @unlink($shop . "/src/App/Config/{$listKey}Config.inc.php");
}
$em = $wireDi();
check('R22 in each of the three: a key declared twice with another label, and a bad key, fail at registration naming the file',
    count($listFaults) === 6 && array_filter($listFaults, static fn(string $m, string $case): bool => str_contains($m, strtok($case, ' ') . 'Config.inc.php')
        && str_contains($m, str_ends_with($case, 'twice') ? "'a-key' is already declared with another label" : "'Bad_Key' must be lower-case kebab"), ARRAY_FILTER_USE_BOTH) === $listFaults,
    json_encode($listFaults, JSON_UNESCAPED_UNICODE));
check('R23 a list instead of key => label, a key over 32 characters (32 pass), a number, a line break after the key, an empty label, a label that is no string — refused',
    str_contains($msg(fn() => new MarketingLists(['Rezepte'])), "key => 'label'")
    && str_contains($msg(fn() => new MarketingLists([str_repeat('a', 33) => 'x'])), 'at most 32') && (new MarketingLists([str_repeat('a', 32) => 'x']))->interests() !== []
    && str_contains($msg(fn() => new MarketingLists([], [7 => 'x'])), 'kebab') && str_contains($msg(fn() => new MarketingLists([], ["birthday\n" => 'x'])), 'kebab')
    && str_contains($msg(fn() => new MarketingLists([], [], ['monthly' => ' '])), 'non-empty label') && str_contains($msg(fn() => new MarketingLists([], [], ['monthly' => ['x']])), 'non-empty label'));

check('R24 the registry of address providers (stage 3): `marketingAddresses` declares `contacts` → ContactAddresses, skipped while module-contact is installed but not registered; without a provider the reconciliation has nobody to ask',
    DI::getModuleManager()->getModuleConfig('newsletter')?->get('marketingAddresses') === ['contacts' => ContactAddresses::class]
    && ContactAddresses::available() === false && MarketingProviders::fromModules(DI::getModuleManager())->all() === []);

// The texts of the person's page (ADR-063 decision 17): defaults in code, a project declares the ones that differ.
$pageInline = '';
foreach (token_get_all((string) file_get_contents(__DIR__ . '/../packages/module-newsletter/res/view/templates/Main/AdvertisingController/_page.tpl.php')) as $pageToken) {
    $pageInline .= is_array($pageToken) && $pageToken[0] === T_INLINE_HTML ? $pageToken[1] : ' ';
}
$controllerCode = (string) file_get_contents(__DIR__ . '/../packages/module-newsletter/src/Ui/Controllers/Main/AdvertisingController.php');
check('R25 the advertising page: `advertisingTexts` shipped EMPTY, the defaults in ONE place — the template holds no word of its own between its tags, the controller no browser-tab title',
    DI::getModuleManager()->getModuleConfig('newsletter')?->get('advertisingTexts') === [] && AdvertisingTexts::fromModules(DI::getModuleManager())->all() === AdvertisingTexts::DEFAULTS
    && preg_match('/\pL/u', strip_tags($pageInline)) === 0 && array_filter(['title', 'testHeading', 'expiredHeading', 'invalidHeading'], static fn(string $k): bool => str_contains($controllerCode, "'" . AdvertisingTexts::DEFAULTS[$k] . "'")) === [],
    trim(strip_tags($pageInline)));
$write('project/shop/src/App/Config/advertisingTextsConfig.inc.php', "<?php return ['yesHeading' => ' Produktinformationen sind eingeschaltet ', 'question' => 'Dürfen wir {adresse} anschreiben?'];");
$write('override/module/newsletter/src/App/Config/advertisingTextsConfig.inc.php', "<?php return ['noButton' => 'Nein danke', 'yesHeading' => 'Produktinformationen sind eingeschaltet'];");
$em = $wireDi();
$ownTexts = AdvertisingTexts::fromModules(DI::getModuleManager())->all();
check('R26 a project\'s text REPLACES the default, trimmed, from the extension file of any module (here two); every other text stays the default; the same text declared twice is no conflict',
    $ownTexts === array_replace(AdvertisingTexts::DEFAULTS, ['yesHeading' => 'Produktinformationen sind eingeschaltet', 'question' => 'Dürfen wir {adresse} anschreiben?', 'noButton' => 'Nein danke']),
    json_encode(array_diff_assoc($ownTexts, AdvertisingTexts::DEFAULTS), JSON_UNESCAPED_UNICODE));
$write('override/module/newsletter/src/App/Config/advertisingTextsConfig.inc.php', "<?php return ['yesHeading' => 'Werbung läuft'];");
$em = $wireDi();
$textTwice = $msg(fn() => AdvertisingTexts::fromModules(DI::getModuleManager()));
@unlink($override . '/src/App/Config/advertisingTextsConfig.inc.php');
$write('project/shop/src/App/Config/advertisingTextsConfig.inc.php', "<?php return ['yesHeding' => 'Tippfehler'];");
$em = $wireDi();
$textTypo   = $msg(fn() => AdvertisingTexts::fromModules(DI::getModuleManager()));
$typoTarget = (new ButtonBlock())->problems(['label' => 'x', 'link' => 'mail-einstellungen'], $newsletterView());
$typoOther  = (new ButtonBlock())->problems(['label' => 'x', 'url' => 'https://a.example'], $newsletterView());
@unlink($shop . '/src/App/Config/advertisingTextsConfig.inc.php');
$em = $wireDi();
$textOf = static fn(mixed $texts): string => $msg(fn() => new AdvertisingTexts(['prüfung' => $texts]));
check('R27 a wrong text fails naming the file: an unknown key (with the known ones), two modules with two wordings; an empty text, no string, no UTF-8, a list, {adresse} where the page must not tell the address, another placeholder — and the content check reports it before a send, only for a block that leads to the page',
    str_contains($textTypo, "unknown text 'yesHeding'") && str_contains($textTypo, 'yesHeading|') && str_contains($textTypo, 'advertisingTextsConfig.inc.php')
    && str_contains($textTwice, "'yesHeading' is already declared with another text") && str_contains($textTwice, 'advertisingTextsConfig.inc.php')
    && str_contains($textOf(['yesText' => '  ']), "'yesText' needs a non-empty text") && str_contains($textOf(['yesText' => null]), 'non-empty') && str_contains($textOf(['yesText' => "\xFC"]), 'UTF-8')
    && str_contains($textOf(['Ja']), "unknown text '0'") && str_contains($textOf('Ja'), "key => 'text'")
    && array_filter(array_diff(array_keys(AdvertisingTexts::DEFAULTS), AdvertisingTexts::WITH_ADDRESS), static fn(string $k): bool => !str_contains($textOf([$k => 'An {adresse}']), "'{$k}' holds {adresse}")) === []
    && array_intersect(['expiredHeading', 'expiredText', 'expiredNoText', 'testText', 'invalidText', 'yesButton', 'noButton'], AdvertisingTexts::WITH_ADDRESS) === []
    && str_contains($textOf(['yesText' => 'Hallo {name}']), '{name}')
    && count($typoTarget) === 1 && str_contains($typoTarget[0], "unknown text 'yesHeding'") && $typoOther === [],
    json_encode([$textTypo, $textTwice, $typoTarget, $typoOther], JSON_UNESCAPED_UNICODE));

// ── T. tokens ────────────────────────────────────────────────────────────

echo "T. Recipient tokens (HMAC-SHA256(secret, purpose | recipientId), derived, never stored)\n";
$secret = RecipientTokens::newSecret();
$tokens = new RecipientTokens($secret);
$link   = $tokens->token(42, RecipientTokens::PURPOSE_LINK);
check('T1 a new secret is 64 hex characters, two secrets differ', preg_match('/^[0-9a-f]{64}$/', $secret) === 1 && $secret !== RecipientTokens::newSecret());
check('T2 the token is `{recipientId}.{43 base64url}` — URL-safe, 256 bits, rawurlencode leaves it unchanged',
    preg_match('/^42\.[A-Za-z0-9_-]{43}$/', $link) === 1 && rawurlencode($link) === $link, $link);
check('T3 stable: the same secret, recipient and purpose derive the same token (byte-identical preview, a re-send carries the same link)',
    (new RecipientTokens($secret))->token(42, RecipientTokens::PURPOSE_LINK) === $link);
check('T4 the signature is HMAC-SHA256 over "purpose|recipientId" with the secret',
    substr($link, 3) === rtrim(strtr(base64_encode(hash_hmac('sha256', 'link|42', $secret, true)), '+/', '-_'), '='));
check('T5 purpose-separated: link, unsubscribe and test derive three different tokens; each matches only its own purpose',
    count(array_unique([$link, $tokens->token(42, 'unsubscribe'), $tokens->token(42, 'test')])) === 3
    && $tokens->matches($link, 'link') && !$tokens->matches($link, 'unsubscribe') && !$tokens->matches($link, 'test')
    && $tokens->matches($tokens->token(42, 'unsubscribe'), 'unsubscribe') && !$tokens->matches($tokens->token(42, 'unsubscribe'), 'link'));
check('T6 per recipient: recipient 43 has another token; 42\'s signature with 43\'s id is refused',
    $tokens->token(43, 'link') !== $link && !$tokens->matches('43.' . substr($link, 3), 'link'));
check('T7 another newsletter\'s secret refuses the token', !(new RecipientTokens(RecipientTokens::newSecret()))->matches($link, 'link'));
$flipped = substr($link, 0, -1) . (substr($link, -1) === 'A' ? 'B' : 'A');
check('T8 tampering refused: a changed character, a cut token, a trailing character, a leading zero, an empty string, padding',
    !$tokens->matches($flipped, 'link') && !$tokens->matches(substr($link, 0, -1), 'link') && !$tokens->matches($link . 'A', 'link')
    && !$tokens->matches('042.' . substr($link, 3), 'link') && !$tokens->matches('', 'link') && !$tokens->matches($link . '=', 'link')
    && !$tokens->matches(str_replace('.', '-', $link), 'link'));
check('T9 recipientId(): the row a well-formed token names, null for a malformed one',
    RecipientTokens::recipientId($link) === 42 && RecipientTokens::recipientId('abc') === null && RecipientTokens::recipientId('0.' . substr($link, 3)) === null);
check('T10 refused: a secret under 32 characters, an unknown purpose, a recipient id below 1',
    caught(fn() => new RecipientTokens('short'), \InvalidArgumentException::class) !== null
    && caught(fn() => $tokens->token(42, 'login'), \InvalidArgumentException::class) !== null
    && caught(fn() => $tokens->matches($link, 'login'), \InvalidArgumentException::class) !== null
    && caught(fn() => $tokens->token(0, 'link'), \InvalidArgumentException::class) !== null);
check('T11 the comparison is constant-time (hash_equals) and the secret is a #[SensitiveParameter]',
    str_contains((string) file_get_contents($package . '/src/Tokens/RecipientTokens.php'), 'hash_equals(')
    && (new \ReflectionParameter([RecipientTokens::class, '__construct'], 'secret'))->getAttributes(\SensitiveParameter::class) !== []);

$ad42 = $tokens->token(42, RecipientTokens::PURPOSE_ADVERTISING);
check('T12 the purpose `advertising` (ADR-063 decision 17) derives a token of its own: none of the other three matches it, and it matches none of them',
    $tokens->matches($ad42, 'advertising') && !$tokens->matches($ad42, 'link') && !$tokens->matches($ad42, 'unsubscribe') && !$tokens->matches($ad42, 'test')
    && !$tokens->matches($link, 'advertising') && !$tokens->matches($tokens->token(42, 'unsubscribe'), 'advertising') && !$tokens->matches($tokens->token(42, 'test'), 'advertising'));

// ── stage 2: the set-up of the render sections ───────────────────────────

define('CANONICAL_BASE_URL', 'https://newsletter.example');
$baseUrl = 'https://newsletter.example';
// The project module declares a recipient link, the mail company and the logo; its extension files a
// source with placeholders, a failing and an empty source, a throwing and a link-using block.
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false,"
    . " 'newsletterLinks' => ['order' => ['path' => '/bestellung/{token}', 'label' => 'Bestellseite']],"
    . " 'mailCompany' => \\HarnessCompany::class, 'mailInlineImages' => ['logo' => \\HarnessLogo::class]];");
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['liste' => \\HarnessListSource::class, 'kaputt' => \\HarnessFailingSource::class, 'leer' => \\HarnessEmptySource::class];");
$write('project/shop/src/App/Config/newsletterBlocksConfig.inc.php', "<?php return [\\HarnessBrokenBlock::class, \\HarnessOrderBlock::class];");
@unlink($shop . '/src/App/Config/newsletterListenersConfig.inc.php');
HarnessLogo::$path = $base . '/logo.png';
TestPng::write(HarnessLogo::$path, 120, 40);
$em = $wireDi();

$env      = MailEnvironment::fromModules(DI::getModuleManager(), $baseUrl, new HarnessImages());
$renderer = new NewsletterRenderer($env);
$now      = new DateTimeImmutable('2026-12-05 09:00:00');
$setId    = static function (object $entity, int $id): void { (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id); };
$secret5 = RecipientTokens::newSecret();
/** A newsletter that is no row (id 5 and one secret, set by reflection) with the given content. */
$offline = static function (array $blocks, string $subject = 'Hallo {vorname}', string $source = 'liste', string $basis = 'opt_in', string $preheader = 'Neu für {name}') use ($setId, $now, $secret5): Newsletter {
    $n = new Newsletter('Woche 50', $source, $basis, 'max.muster', $now);
    $setId($n, 5);
    (new \ReflectionProperty($n, 'secret'))->setValue($n, $secret5);
    $n->setContent($subject, $preheader, $blocks, 'max.muster', $now);
    return $n;
};
$anna = $recipientView(5, ['id' => 11, 'email' => 'anna@example.ch', 'name' => 'Anna <Muster>', 'language' => 'de', 'reference' => 'k:1',
    'values' => ['vorname' => 'Anna & Co', 'briefanrede' => 'Liebe Anna'], 'state' => 'pending']);
$ctxFor = static fn(Newsletter $n, RecipientView $r, string $purpose = MailRenderContext::PURPOSE_SEND, ?MailEnvironment $e = null): MailRenderContext
    => new MailRenderContext($r, $n->view(), $e ?? $env, $n->tokens(), $purpose);
/** The URL parity of mail.md (`URI_COUNT_ODD`): the links of the HTML half, the addresses of the text half. */
$hrefs = static fn(string $html): int => (int) preg_match_all('~<a\b[^>]*\bhref="(?:https?:|mailto:)~i', $html);
$urls  = static fn(string $text): int => (int) preg_match_all('~(?:https?://|mailto:)[^\s)]+~i', $text);
$nl5   = $offline([]);
$ctx   = $ctxFor($nl5, $anna);
$linkToken = $nl5->tokens()->token(11, RecipientTokens::PURPOSE_LINK);

// ── B. the built-in blocks ───────────────────────────────────────────────

echo "B. The seven built-in blocks (render, renderText, URL parity, targets)\n";
$blocks = MailBlocks::fromModules(DI::getModuleManager());
check('B1 the seven built-in types with German labels; stateless final classes with a no-arg constructor',
    array_slice($blocks->types(), 0, 7) === ['heading', 'text', 'image', 'image-text', 'columns', 'button', 'divider']
    && array_map(fn($t) => $blocks->get($t)->label(), array_slice($blocks->types(), 0, 7)) === ['Überschrift', 'Text', 'Bild', 'Bild und Text', 'Spalten', 'Button', 'Trennlinie']
    && array_reduce([HeadingBlock::class, TextBlock::class, ImageBlock::class, ImageTextBlock::class, ColumnsBlock::class, ButtonBlock::class, DividerBlock::class],
        fn(bool $ok, string $c) => $ok && (new \ReflectionClass($c))->isFinal() && ((new \ReflectionClass($c))->getConstructor()?->getNumberOfRequiredParameters() ?? 0) === 0, true));
$heading = new HeadingBlock();
check('B2 heading: h2 by default, the text escaped, the tag from a fixed set (level «script» → h2); the text half is the text',
    str_starts_with($heading->render(['text' => 'Neu <b>& gut</b>'], $ctx), '<h2 ') && str_contains($heading->render(['text' => 'Neu <b>& gut</b>'], $ctx), 'Neu &lt;b&gt;&amp; gut&lt;/b&gt;</h2>')
    && str_starts_with($heading->render(['text' => 'x', 'level' => 'h1'], $ctx), '<h1 ') && str_starts_with($heading->render(['text' => 'x', 'level' => 'script'], $ctx), '<h2 ')
    && $heading->renderText(['text' => 'Neu <b>& gut</b>'], $ctx) === 'Neu <b>& gut</b>');
$text  = new TextBlock();
$tdata = ['text' => "Hallo **{vorname}**, *neu*: [Bestellen](https://shop.example/a?b=1&c=2) und [Kontakt](/kontakt).\nZweite Zeile <script>x</script>\n\nAbsatz 2 [Mail](mailto:info@muster.ch) [böse](javascript:alert(1)) [anker](#top)"];
$thtml = $text->render($tdata, $ctx);
$ttext = (string) $text->renderText($tdata, $ctx);
check('B3 text: paragraphs, <strong> / <em> / <br>, a link escaped with the brand colour, a site path made absolute, mailto kept; author HTML inert; javascript: and #anchor stay literal text',
    substr_count($thtml, '<p ') === 2 && str_contains($thtml, '<strong>{vorname}</strong>') && str_contains($thtml, '<em>neu</em>') && str_contains($thtml, '<br>')
    && str_contains($thtml, '<a href="https://shop.example/a?b=1&amp;c=2" style="color:#1a5fb4;') && str_contains($thtml, 'href="https://newsletter.example/kontakt"')
    && str_contains($thtml, 'href="mailto:info@muster.ch"') && str_contains($thtml, '&lt;script&gt;') && !str_contains($thtml, '<script')
    && str_contains($thtml, '[böse](javascript:alert(1))') && str_contains($thtml, '[anker](#top)'), $thtml);
check('B4 text half: markers dropped, «label (address)», paragraphs a blank line apart — and exactly as many addresses as the HTML half has links',
    str_contains($ttext, 'Hallo {vorname}, neu: Bestellen (https://shop.example/a?b=1&c=2) und Kontakt (https://newsletter.example/kontakt).')
    && str_contains($ttext, "\n\nAbsatz 2 Mail (mailto:info@muster.ch)") && $hrefs($thtml) === 3 && $urls($ttext) === 3, $ttext);
check('B5 a placeholder in a link target is refused at render (ADR-062: no placeholder in a URL)',
    caught(fn() => $text->render(['text' => '[Ihr Konto](https://shop.example/{vorname})'], $ctx), \InvalidArgumentException::class) !== null
    && caught(fn() => $text->renderText(['text' => '[Ihr Konto](https://shop.example/{vorname})'], $ctx), \InvalidArgumentException::class) !== null);
$image = new ImageBlock();
$ihtml = $image->render(['document' => '7', 'alt' => 'Sommerfest "2026"', 'link' => 'order'], $ctx);
check('B6 image: the derived photo at the column width (536 × 268 of 1200 × 600), alt escaped, linked to the recipient link with ITS token',
    str_contains($ihtml, 'src="https://newsletter.example/media/newsletter/newsletter-5/bild-7.jpg?v=abcd1234"') && str_contains($ihtml, 'width="536" height="268"')
    && str_contains($ihtml, 'alt="Sommerfest &quot;2026&quot;"') && str_contains($ihtml, '<a href="https://newsletter.example/bestellung/' . $linkToken . '"'), $ihtml);
check('B7 image text half: «alt (address)» when linked, nothing when not; a document that is no mail image fails the render',
    $image->renderText(['document' => 7, 'alt' => 'Fest', 'link' => 'order'], $ctx) === 'Fest (https://newsletter.example/bestellung/' . $linkToken . ')'
    && $image->renderText(['document' => 7, 'alt' => 'Fest'], $ctx) === '' && !str_contains($image->render(['document' => 7, 'alt' => 'Fest'], $ctx), '<a ')
    && caught(fn() => $image->render(['document' => 8, 'alt' => 'x'], $ctx), \RuntimeException::class) !== null);
$imageText = new ImageTextBlock();
$ithtml = $imageText->render(['document' => 7, 'alt' => 'Fest', 'heading' => 'Neu', 'text' => '**Jetzt** da', 'position' => 'right', 'url' => 'https://shop.example/neu'], $ctx);
check('B8 image-text: a 200 px photo cell (200 × 100) beside heading + text, «right» puts the text first; the text half has heading, text and the link',
    str_contains($ithtml, 'width="200" height="100"') && strpos($ithtml, 'Neu') < strpos($ithtml, '<img') && str_contains($ithtml, '<strong>Jetzt</strong>')
    && $imageText->renderText(['document' => 7, 'alt' => 'Fest', 'heading' => 'Neu', 'text' => '**Jetzt** da', 'url' => 'https://shop.example/neu'], $ctx) === "Neu\n\nJetzt da\n\nFest (https://shop.example/neu)", $ithtml);
$button = new ButtonBlock();
$bhtml  = $button->render(['label' => 'Bestellung <ändern>', 'link' => 'order', 'align' => 'center'], $ctx);
check('B9 button: a padded link in a table cell of the brand colour, the recipient link with its token, the label escaped; text half «Label: address»',
    str_contains($bhtml, 'background-color:#1a5fb4') && str_contains($bhtml, 'href="https://newsletter.example/bestellung/' . $linkToken . '"')
    && str_contains($bhtml, 'Bestellung &lt;ändern&gt;</a>') && str_contains($bhtml, 'align="center"')
    && $button->renderText(['label' => 'Bestellen', 'url' => '/shop'], $ctx) === 'Bestellen: https://newsletter.example/shop', $bhtml);
check('B10 button targets: no target, an address with a placeholder, an undeclared link — each fails the render',
    caught(fn() => $button->render(['label' => 'x'], $ctx), \InvalidArgumentException::class) !== null
    && caught(fn() => $button->render(['label' => 'x', 'url' => 'https://shop.example/?u={vorname}'], $ctx), \InvalidArgumentException::class) !== null
    && caught(fn() => $button->render(['label' => 'x', 'link' => 'gone'], $ctx), \OutOfBoundsException::class) !== null
    && caught(fn() => $button->render(['label' => 'x', 'url' => 'javascript:alert(1)'], $ctx), \InvalidArgumentException::class) !== null);
check('B11 button problems(): both targets, none, an undeclared link, an address a mail cannot open — a German sentence each; a good one has none',
    count($button->problems(['label' => 'x', 'link' => 'order', 'url' => 'https://a.example'], $nl5->view())) === 1
    && str_contains($button->problems(['label' => 'x'], $nl5->view())[0] ?? '', 'Ziel fehlt')
    && str_contains($button->problems(['label' => 'x', 'link' => 'gone'], $nl5->view())[0] ?? '', '«gone»')
    && str_contains($button->problems(['label' => 'x', 'url' => '#top'], $nl5->view())[0] ?? '', 'nicht öffnen')
    && $button->problems(['label' => 'x', 'link' => 'order'], $nl5->view()) === [] && $image->problems(['document' => 7, 'alt' => 'x'], $nl5->view()) === []);
$divider = new DividerBlock();
check('B12 divider: one thin line, no field, no link; a dash line in the text half',
    str_contains($divider->render([], $ctx), 'border-top:1px solid #e0e0e0') && $divider->schema() === [] && $divider->renderText([], $ctx) === '----------');
$linkField = fn(MailBlock $b) => array_values(array_filter($b->schema(), fn($f) => ($f['key'] ?? '') === 'link'))[0] ?? [];
check('B13 the target of button, image and image-text is a SELECT of the declared recipient links (never typed text), next to an optional address',
    ($linkField($button)['kind'] ?? '') === 'select' && ($linkField($button)['options'] ?? []) === ['' => 'kein Empfänger-Link', 'order' => 'Bestellseite', 'mail-einstellungen' => 'Werbung ein- / ausschalten']
    && ($linkField($image)['options'] ?? []) === ($linkField($button)['options'] ?? null) && ($linkField($imageText)['kind'] ?? '') === 'select'
    && in_array('url', array_column($button->schema(), 'kind'), true));
$adUrl  = 'https://newsletter.example/mail-einstellungen/';
$adMail = $renderer->render($offline([['type' => 'button', 'label' => 'Ihre Antwort', 'link' => 'mail-einstellungen']]), $anna);
check('B13a the target `mail-einstellungen` of button and image (ADR-063 decision 17): the page with a token of the purpose `advertising` in both halves; no problem in the content; a test mail gives the `test` token, the preview the inert one; never in List-Unsubscribe; linkUrl() does not know it',
    str_contains($button->render(['label' => 'x', 'link' => 'mail-einstellungen'], $ctx), 'href="' . $adUrl . $nl5->tokens()->token(11, 'advertising') . '"')
    && $button->renderText(['label' => 'x', 'link' => 'mail-einstellungen'], $ctx) === 'x: ' . $adUrl . $nl5->tokens()->token(11, 'advertising')
    && $image->renderText(['document' => 7, 'alt' => 'Fest', 'link' => 'mail-einstellungen'], $ctx) === 'Fest (' . $adUrl . $nl5->tokens()->token(11, 'advertising') . ')'
    && $button->problems(['label' => 'x', 'link' => 'mail-einstellungen'], $nl5->view()) === [] && $image->problems(['document' => 7, 'alt' => 'x', 'link' => 'mail-einstellungen'], $nl5->view()) === []
    && str_contains($button->problems(['label' => 'x', 'link' => 'mail-einstellungen', 'url' => 'https://a.example'], $nl5->view())[0] ?? '', 'nicht beides')
    && $ctxFor($nl5, $anna, MailRenderContext::PURPOSE_TEST)->advertisingUrl() === $adUrl . $nl5->tokens()->token(11, 'test')
    && $ctxFor($nl5, $recipientView(5, ['id' => 0]))->advertisingUrl() === $adUrl . RecipientTokens::PREVIEW_TOKEN
    && substr_count($adMail->html, $adUrl) === 1 && substr_count($adMail->text, $adUrl) === 1
    && str_starts_with($adMail->listUnsubscribe, 'https://newsletter.example/abmelden/bestaetigen/') && !str_contains($adMail->listUnsubscribe, 'mail-einstellungen')
    && caught(fn() => $ctx->linkUrl('mail-einstellungen'), \OutOfBoundsException::class) !== null, $adMail->text);
$parity = true;
$parityDetail = '';
$cases = [
    [$heading, ['text' => 'Titel']], [$text, $tdata], [$image, ['document' => 7, 'alt' => 'a', 'link' => 'order']], [$image, ['document' => 7, 'alt' => 'a']],
    [$imageText, ['document' => 7, 'alt' => 'a', 'text' => 'x [y](https://y.example)', 'link' => 'order']], [$button, ['label' => 'b', 'url' => 'mailto:x@example.ch']], [$divider, []],
];
foreach ($cases as [$b, $d]) {
    $h = $b->render($d, $ctx);
    $t = $b->renderText($d, $ctx) ?? (new HtmlToText())->convert($h);
    if ($hrefs($h) !== $urls($t)) { $parity = false; $parityDetail .= $b->type() . ' ' . $hrefs($h) . '/' . $urls($t) . '; '; }
}
check('B14 URL parity of every built-in block: the text half carries exactly as many addresses as the HTML half has links (URI_COUNT_ODD)', $parity, $parityDetail);
check('B15 linkUrl(): the declared path on CANONICAL_BASE_URL with the recipient\'s `link` token; an undeclared name throws; a test mail\'s context gives the `test` token; the transient preview recipient (id 0) the inert preview token',
    $ctx->linkUrl('order') === 'https://newsletter.example/bestellung/' . $linkToken && $nl5->tokens()->matches(substr($ctx->linkUrl('order'), strlen('https://newsletter.example/bestellung/')), 'link')
    && caught(fn() => $ctx->linkUrl('gone'), \OutOfBoundsException::class) !== null
    && $ctxFor($nl5, $anna, MailRenderContext::PURPOSE_TEST)->linkUrl('order') === 'https://newsletter.example/bestellung/' . $nl5->tokens()->token(11, 'test')
    && $ctxFor($nl5, $recipientView(5, ['id' => 0]))->linkUrl('order') === 'https://newsletter.example/bestellung/' . RecipientTokens::PREVIEW_TOKEN
    && RecipientTokens::recipientId(RecipientTokens::PREVIEW_TOKEN) === null);
$ownBrand = new MailEnvironment($env->blocks, $env->links, $env->sources, $env->images, $baseUrl, ['primary' => '#0B5394']);
check('B16 brand(): the defaults, a config deviation wins only where it is given; a bad colour or an unknown key fails loud; an unknown brand() key throws',
    $ctx->brand('primary') === '#1a5fb4' && $ctx->brand('text') === '#222222' && $ctx->brand('background') === '#f4f4f4'
    && $ownBrand->brand === ['primary' => '#0B5394', 'text' => '#222222', 'background' => '#f4f4f4']
    && caught(fn() => new MailEnvironment($env->blocks, $env->links, $env->sources, $env->images, $baseUrl, ['primary' => 'red;x:y']), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailEnvironment($env->blocks, $env->links, $env->sources, $env->images, $baseUrl, ['accent' => '#fff']), \InvalidArgumentException::class) !== null
    && caught(fn() => $ctx->brand('accent'), \InvalidArgumentException::class) !== null);
check('B17 text(): the bold / italic pass never touches a link address (a «*» in the URL stays), a bold span around a link holds it',
    str_contains($ctx->text('**a [b](https://x.example/*y*) c**'), '<strong>a <a href="https://x.example/*y*"') && str_contains($ctx->text('**a [b](https://x.example/*y*) c**'), '</a> c</strong>'));

// «Spalten» (newsletter-sources-bauplan stage 5): two fixed cells, never stacked, never a third.
$columns     = new ColumnsBlock();
$colSchema   = $columns->schema();
$colItem     = $colSchema[0]['item'] ?? [];
$colItemKeys = array_column($colItem, 'kind', 'key');
check('B18 columns: ONE list field `columns`, min = max = 2, each row document (optional, accept image) / alt / heading / text (inline like the Text block) / link (the recipient-link select) / url — existing field kinds only',
    count($colSchema) === 1 && ($colSchema[0]['key'] ?? '') === 'columns' && ($colSchema[0]['kind'] ?? '') === 'list'
    && ($colSchema[0]['min'] ?? 0) === 2 && ($colSchema[0]['max'] ?? 0) === 2
    && $colItemKeys === ['document' => 'document', 'alt' => 'text', 'heading' => 'text', 'text' => 'textarea', 'link' => 'select', 'url' => 'url']
    && empty($colItem[0]['required']) && ($colItem[0]['accept'] ?? '') === 'image' && ($colItem[3]['inline'] ?? []) === ['bold', 'italic', 'link', 'break']
    && ($colItem[4]['options'] ?? []) === ($linkField($button)['options'] ?? null), json_encode($colSchema, JSON_UNESCAPED_UNICODE));
$cdata = ['columns' => [
    ['document' => '7', 'alt' => 'Fest <1>', 'heading' => 'Links', 'text' => '**Neu** im Shop', 'link' => 'order'],
    ['heading' => 'Rechts & mehr', 'text' => 'Mehr [dazu](https://shop.example/b)', 'url' => '/kontakt'],
    ['heading' => 'Dritte', 'text' => 'nie gezeigt'],
]];
$chtml = $columns->render($cdata, $ctx);
$ctext = (string) $columns->renderText($cdata, $ctx);
check('B19 columns HTML: one table row, two 258 px cells valign top around a 20 px gap, the photo 258 × 129 at width:100% linked with the recipient token, inline styles only (no <style>), a third row never drawn',
    substr_count($chtml, '<tr>') === 1 && substr_count($chtml, '<td ') === 3 && substr_count($chtml, '<td width="258" valign="top" style="width:258px;') === 2
    && str_contains($chtml, '<td width="20" style="width:20px;') && str_contains($chtml, 'width="258" height="129"') && str_contains($chtml, 'width:100%;max-width:258px;')
    && str_contains($chtml, '<a href="https://newsletter.example/bestellung/' . $linkToken . '" style="text-decoration:none;"><img ')
    && str_contains($chtml, 'alt="Fest &lt;1&gt;"') && str_contains($chtml, '<strong>Neu</strong>') && strpos($chtml, 'Links') < strpos($chtml, 'Rechts')
    && !str_contains($chtml, '<style') && !str_contains($chtml, 'class=') && !str_contains($chtml, 'Dritte'), $chtml);
check('B20 columns, the optional photo empty: no <img> in that cell, its target links the HEADING (brand colour, escaped) — one link per column',
    substr_count($chtml, '<img ') === 1
    && str_contains($chtml, '<a href="https://newsletter.example/kontakt" style="color:#1a5fb4;text-decoration:none;">Rechts &amp; mehr</a>')
    && $columns->render(['columns' => [['text' => 'a'], ['text' => 'b']]], $ctx) !== '' && !str_contains($columns->render(['columns' => [['text' => 'a'], ['text' => 'b']]], $ctx), '<img ')
    && !str_contains($columns->render(['columns' => [['text' => 'a'], ['text' => 'b']]], $ctx), '<a '), $chtml);
check('B21 columns text half: the columns one after another (heading, text, link) — the photo link as «alt (address)», the heading link as «heading (address)»; URL parity with the HTML half',
    $ctext === "Links\n\nNeu im Shop\n\nFest <1> (https://newsletter.example/bestellung/{$linkToken})\n\nRechts & mehr (https://newsletter.example/kontakt)\n\nMehr dazu (https://shop.example/b)"
    && $hrefs($chtml) === 3 && $urls($ctext) === 3
    && $columns->renderText(['columns' => [['text' => 'a'], ['heading' => 'B', 'text' => 'b']]], $ctx) === "a\n\nB\n\nb", $ctext);
check('B22 columns render failures: a picked document that is no mail image, a placeholder in a column address, an undeclared link',
    caught(fn() => $columns->render(['columns' => [['document' => 8, 'alt' => 'x'], ['text' => 'b']]], $ctx), \RuntimeException::class) !== null
    && caught(fn() => $columns->render(['columns' => [['text' => 'a', 'url' => 'https://shop.example/{vorname}', 'heading' => 'A'], ['text' => 'b']]], $ctx), \InvalidArgumentException::class) !== null
    && caught(fn() => $columns->renderText(['columns' => [['text' => 'a', 'link' => 'gone', 'heading' => 'A'], ['text' => 'b']]], $ctx), \OutOfBoundsException::class) !== null);
$colProblems = $columns->problems(['columns' => [
    ['document' => 7, 'heading' => 'A'],
    ['heading' => 'B', 'link' => 'order', 'url' => 'https://a.example'],
]], $nl5->view());
check('B23 columns problems(): a photo without alt text, link AND address, a target with neither photo nor heading — each naming the column; a good pair has none',
    $colProblems === ['Spalte 1: Das Bild braucht eine Bildbeschreibung (Alternativtext).', 'Spalte 2: Entweder ein Empfänger-Link oder eine Adresse, nicht beides.']
    && $columns->problems(['columns' => [['text' => 'a', 'url' => '/x'], ['text' => 'b']]], $nl5->view()) === ['Spalte 1: Ein Link braucht ein Bild oder eine Überschrift.']
    && $columns->problems($cdata, $nl5->view()) === [] && $columns->problems(['columns' => [['text' => 'a'], ['text' => 'b']]], $nl5->view()) === [],
    json_encode($colProblems, JSON_UNESCAPED_UNICODE));
$colValidator = new \Z77\Shared\Content\BlockSchemaValidator();
check('B24 columns schema limits (BlockSchemaValidator, the save\'s and the send check\'s gate): one column and three columns refused, two accepted — the photo and its alt text optional there',
    $colValidator->errors(['columns' => [['text' => 'a']]], $colSchema, 'Block 1 (Spalten)') === ['Block 1 (Spalten): «Spalten» braucht mindestens 2 Einträge.']
    && $colValidator->errors($cdata, $colSchema, 'Block 1 (Spalten)') === ['Block 1 (Spalten): «Spalten» erlaubt höchstens 2 Einträge.']
    && $colValidator->errors(['columns' => [['text' => 'a'], ['heading' => 'b']]], $colSchema, 'Block 1 (Spalten)') === []
    && $colValidator->errors([], $colSchema, 'Block 1 (Spalten)') === ['Block 1 (Spalten): «Spalten» braucht mindestens 2 Einträge.']);

// ── P. the render pipeline ───────────────────────────────────────────────

echo "P. The render pipeline (blocks → layout → placeholders → HTML + text)\n";
$content = [
    ['type' => 'heading', 'key' => 'h', 'text' => 'Woche 50 für {vorname}'],
    ['type' => 'text', 'text' => "{briefanrede}\n\nIhre Lieferung, {name}: [Shop](https://shop.example) {unbekannt}"],
    ['type' => 'order', 'hint' => 'Noch bis Freitag'],
    ['type' => 'button', 'label' => 'Bestellen', 'link' => 'order'],
    ['type' => 'image', 'document' => 7, 'alt' => 'Fest', 'link' => 'order'],
    ['type' => 'divider'],
];
$mail = $renderer->render($offline($content), $anna);
$unsubscribeToken = $nl5->tokens()->token(11, RecipientTokens::PURPOSE_UNSUBSCRIBE);
check('P1 the layout: a 600 px table, the empty logo slot, the brand background, every block in order, the hidden preheader',
    str_contains($mail->html, 'width="600"') && str_contains($mail->html, '<p data-z77-inline="logo" style="margin:0 0 24px;"></p>')
    && str_contains($mail->html, 'background-color:#f4f4f4') && strpos($mail->html, 'Woche 50') < strpos($mail->html, 'Liebe Anna')
    && strpos($mail->html, 'Liebe Anna') < strpos($mail->html, 'Noch bis Freitag') && strpos($mail->html, 'Noch bis Freitag') < strpos($mail->html, 'Bestellen</a>')
    && strpos($mail->html, 'Bestellen</a>') < strpos($mail->html, '<img ') && str_contains($mail->html, 'display:none;') && str_contains($mail->html, 'Neu für Anna &lt;Muster&gt;'));
check('P2 the foot: the company (MailCompany) and the unsubscribe line of a marketing newsletter with the recipient\'s unsubscribe token — one sentence for both advertising Arten (owner 2026-12-06)',
    str_contains($mail->html, '<strong style="color:#444444;">Muster AG</strong>') && str_contains($mail->html, 'Bahnhofstrasse 12 · 8001 Zürich')
    && str_contains($mail->html, 'Keine weiteren Nachrichten dieser Art erhalten: <a href="https://newsletter.example/abmelden/' . $unsubscribeToken . '"')
    && str_contains($mail->html, '>Abmelden</a>') && !str_contains($mail->html, 'abonniert haben'));
check('P3 placeholders after render, ONE pass, known names only: values HTML-escaped in the HTML half, `{unbekannt}` stays as written, the subject flattened and unescaped',
    str_contains($mail->html, 'Woche 50 für Anna &amp; Co') && str_contains($mail->html, 'Ihre Lieferung, Anna &lt;Muster&gt;') && str_contains($mail->html, '{unbekannt}')
    && !str_contains($mail->html, '{vorname}') && $mail->subject === 'Hallo Anna & Co' && str_contains($mail->html, '<title>Hallo Anna &amp; Co</title>'));
check('P4 the text half: every block\'s text, a project block derived from its HTML, the company and the unsubscribe link — no markup, no preheader, values unescaped',
    str_contains($mail->text, "Woche 50 für Anna & Co\n\nLiebe Anna\n\nIhre Lieferung, Anna <Muster>: Shop (https://shop.example)")
    && str_contains($mail->text, 'Noch bis Freitag Bestellung ändern (https://newsletter.example/bestellung/' . $linkToken . ')')
    && str_contains($mail->text, 'Bestellen: https://newsletter.example/bestellung/' . $linkToken) && str_contains($mail->text, "----------")
    && str_contains($mail->text, 'Muster AG') && str_contains($mail->text, 'Keine weiteren Nachrichten dieser Art erhalten: Abmelden (https://newsletter.example/abmelden/' . $unsubscribeToken . ')')
    && preg_match('~</?(p|a|td|table|strong|img)\b~', $mail->text) !== 1 && !str_contains($mail->text, 'Neu für') && !str_contains($mail->text, 'Z77NEWSLETTERBLOCKS'), $mail->text);
check('P5 URL parity of the whole mail: the text half carries as many addresses as the HTML half has links', $hrefs($mail->html) === $urls($mail->text) && $hrefs($mail->html) === 5,
    $hrefs($mail->html) . '/' . $urls($mail->text));
check('P6 List-Unsubscribe of a marketing mail: the one-click POST address with the unsubscribe token (https, canonical host)',
    $mail->listUnsubscribe === 'https://newsletter.example/abmelden/bestaetigen/' . $unsubscribeToken);
$service = $renderer->render($offline([['type' => 'text', 'text' => 'Ihre Lieferung']], 'Lieferung', 'abo-delivery', 'service'), $anna);
check('P7 a SERVICE mail: no foot line at all (owner 2026-12-08: the service sentence removed — in neither half), no unsubscribe link, no List-Unsubscribe',
    !str_contains($service->html, 'bezogenen Dienst') && !str_contains($service->text, 'bezogenen Dienst') && !str_contains($service->html, 'Keine weiteren Nachrichten')
    && !str_contains($service->html, '/abmelden/') && $service->listUnsubscribe === '' && $hrefs($service->html) === 0,
    $service->text);
$storedCustomer = static function (array $blocks) use ($offline): Newsletter {   // a row written before ADR-063: nothing writes «customer» any more
    $n = $offline($blocks, 'Angebot');
    (new \ReflectionProperty(Newsletter::class, 'basis'))->setValue($n, 'customer');
    return $n;
};
$customerMail = $renderer->render($storedCustomer([['type' => 'text', 'text' => 'Unser Angebot']]), $anna);
$serviceOfList = $renderer->render($offline([['type' => 'text', 'text' => 'Betriebsferien']], 'Ferien', 'liste', 'service'), $anna);
check('P7b Q5 (newsletter-sources-bauplan stage 1): a STORED «Werbung an Kunden» is advertising — the derived kind marketing, List-Unsubscribe and the foot link like opt_in; a «Mitteilung» on a marketing source neither (the newsletter\'s Art decides, not the source)',
    $storedCustomer([])->getKind() === 'marketing' && $storedCustomer([])->view()->basis === 'customer' && $offline([], 'x', 'liste', 'customer')->getBasis() === 'opt_in'
    && $customerMail->listUnsubscribe === 'https://newsletter.example/abmelden/bestaetigen/' . $unsubscribeToken
    && str_contains($customerMail->html, 'Keine weiteren Nachrichten dieser Art erhalten: <a href="https://newsletter.example/abmelden/' . $unsubscribeToken . '"')
    && $serviceOfList->listUnsubscribe === '' && !str_contains($serviceOfList->html, '/abmelden/') && !str_contains($serviceOfList->html, 'Keine weiteren Nachrichten')
    && $offline([], 'x', 'liste', 'service')->getKind() === 'service');
check('P8 a throw in a block fails THAT recipient: RecipientNotSendable «nicht versendbar: Block 2 (Lieferung): Lieferdaten fehlen»',
    caught(fn() => $renderer->render($offline([['type' => 'heading', 'text' => 'x'], ['type' => 'broken']]), $anna), RecipientNotSendable::class)?->getMessage()
        === 'nicht versendbar: Block 2 (Lieferung): Lieferdaten fehlen');
check('P9 … an undeclared link, a document that is no image, an unknown block type: each «nicht versendbar», naming the block',
    str_contains((string) caught(fn() => $renderer->render($offline([['type' => 'button', 'label' => 'x', 'link' => 'gone']]), $anna), RecipientNotSendable::class)?->getMessage(), 'Block 1 (Button): Der Link «gone» ist nicht deklariert')
    && str_contains((string) caught(fn() => $renderer->render($offline([['type' => 'image', 'document' => 8, 'alt' => 'x']]), $anna), RecipientNotSendable::class)?->getMessage(), 'Block 1 (Bild)')
    && str_contains((string) caught(fn() => $renderer->render($offline([['type' => 'gone']]), $anna), RecipientNotSendable::class)?->getMessage(), "Block 1: No module provides the newsletter block 'gone'"));
$noBase = new NewsletterRenderer(new MailEnvironment($env->blocks, $env->links, $env->sources, $env->images, ''));
check('P10 without CANONICAL_BASE_URL a link points nowhere: the recipient is «nicht versendbar» (a block link, and the unsubscribe link of a marketing mail)',
    str_contains((string) caught(fn() => $noBase->render($offline([['type' => 'button', 'label' => 'x', 'link' => 'order']]), $anna), RecipientNotSendable::class)?->getMessage(), 'CANONICAL_BASE_URL ist leer')
    && str_contains((string) caught(fn() => $noBase->render($offline([['type' => 'heading', 'text' => 'x']]), $anna), RecipientNotSendable::class)?->getMessage(), 'Abmeldelink: CANONICAL_BASE_URL ist leer'));
$test = $renderer->render($offline($content), $anna, MailRenderContext::PURPOSE_TEST);
$testToken = $nl5->tokens()->token(11, RecipientTokens::PURPOSE_TEST);
check('P11 a TEST render: every token of the mail is the `test` token (recipient links, unsubscribe, List-Unsubscribe) — no `link` or `unsubscribe` token in it',
    substr_count($test->html, $testToken) === 4 && !str_contains($test->html, $linkToken) && !str_contains($test->html, $unsubscribeToken)
    && $test->listUnsubscribe === 'https://newsletter.example/abmelden/bestaetigen/' . $testToken && str_contains($test->text, $testToken), (string) substr_count($test->html, $testToken));
$transient = $renderer->render($offline($content), $recipientView(5, ['id' => 0, 'name' => 'Anna <Muster>', 'values' => ['vorname' => 'Anna & Co', 'briefanrede' => 'Liebe Anna']]));
check('P12 the transient preview recipient (id 0): its links carry the inert preview token, everything else as for a row',
    substr_count($transient->html, '/' . RecipientTokens::PREVIEW_TOKEN . '"') === 4 && str_contains($transient->html, 'Woche 50 für Anna &amp; Co') && !preg_match('~/\d+\.[A-Za-z0-9_-]{43}~', $transient->html));
check('P13 deterministic: the same newsletter and recipient render byte-identically (the preview = the queued body, a re-send carries the same links)',
    $renderer->render($offline($content), $anna) == $mail && (new NewsletterRenderer($env))->render($offline($content), $anna) == $mail);
$write('override/module/newsletter/res/view/templates/emails/newsletter.tpl.php', '<html><body>OVERRIDE-LAYOUT<?php foreach ($blocks as $b) { echo $b; } ?><a href="<?= e($unsubscribeUrl) ?>">ab</a></body></html>');
$rm($base . '/var/cache');
$em = $wireDi();
$overridden = (new NewsletterRenderer(MailEnvironment::fromModules(DI::getModuleManager(), $baseUrl, new HarnessImages())))->render($offline([['type' => 'heading', 'text' => 'Hallo {vorname}']]), $anna);
@unlink($override . '/res/view/templates/emails/newsletter.tpl.php');
$rm($base . '/var/cache');
$em = $wireDi();
check('P14 the layout is override-first (override/z77/module/newsletter/res/view/templates/emails/newsletter.tpl.php wins), placeholders still filled after it',
    str_contains($overridden->html, 'OVERRIDE-LAYOUT') && str_contains($overridden->html, 'Hallo Anna &amp; Co') && str_contains($overridden->text, 'OVERRIDE-LAYOUT'), $overridden->html);
check('P15 the pipeline asks no session, request or current user (the cron process renders the same way)',
    !preg_match('/getRequest|getAuthService|getCurrentUser|\$_SESSION|\$_SERVER/', implode('', array_map('file_get_contents', array_merge(glob($package . '/src/Mail/*.php'), glob($package . '/src/Block/Builtin/*.php'), [$package . '/src/Block/MailRenderContext.php'])))));

// ── C. the content check ─────────────────────────────────────────────────

echo "C. Content check: blocking problems and warnings (the send dialog's input, criterion 9)\n";
$draft  = new DraftMails($renderer, $em);
HarnessListSource::$received = [];
$clean  = $offline([['type' => 'heading', 'text' => 'Hallo {vorname}'], ['type' => 'text', 'text' => '{name}, [Shop](https://shop.example)'], ['type' => 'button', 'label' => 'Los', 'link' => 'order']]);
$result = $draft->check($clean);
check('C1 a clean newsletter: no blocking problem; the warnings count the INCLUDED candidates with an empty value (the excluded one does not count)',
    $result->problems === [] && !$result->blocks()
    && $result->warnings === ['Platzhalter {vorname} ist bei 2 Empfängern leer.', 'Platzhalter {name} ist bei 1 Empfänger leer.'], json_encode([$result->problems, $result->warnings], JSON_UNESCAPED_UNICODE));
$bad = $draft->check($offline([
    ['type' => 'heading', 'text' => 'Hallo'],
    ['type' => 'text', 'text' => 'Liebe {vornam}, {Vorname} [Konto](https://shop.example/{vorname})'],
    ['type' => 'button', 'label' => 'Los', 'url' => 'https://shop.example/?u={name}'],
], 'Hallo {kunde}', preheader: '{vorname}'));
check('C2 an UNKNOWN placeholder blocks, naming the block and the field (case counts: {Vorname} is not {vorname}); in the subject too',
    in_array('Block 2 (Text): «Text»: unbekannter Platzhalter {vornam}.', $bad->problems, true) && in_array('Block 2 (Text): «Text»: unbekannter Platzhalter {Vorname}.', $bad->problems, true)
    && in_array('Betreff: unbekannter Platzhalter {kunde}.', $bad->problems, true) && $bad->blocks(), json_encode($bad->problems, JSON_UNESCAPED_UNICODE));
check('C3 a placeholder in an ADDRESS is refused — a url field and a link target in a text; the target is not reported a second time as an unknown placeholder',
    in_array('Block 3 (Button): «oder Adresse»: eine Adresse darf keinen Platzhalter enthalten («https://shop.example/?u={name}»).', $bad->problems, true)
    && in_array('Block 2 (Text): «Text», Link: eine Adresse darf keinen Platzhalter enthalten («https://shop.example/{vorname}»).', $bad->problems, true)
    && count(array_filter($bad->problems, fn($p) => str_contains($p, '{vorname}') && str_contains($p, 'unbekannt'))) === 0, json_encode($bad->problems, JSON_UNESCAPED_UNICODE));
$worse = $draft->check($offline([
    ['type' => 'image', 'document' => 8],
    ['type' => 'button', 'label' => 'Los'],
    ['type' => 'gone'],
    ['type' => 'button', 'label' => 'Los', 'link' => 'gone'],
], ''));
check('C4 the block\'s schema, its own problems(), a picked document that is no mail image, an unknown block type, an empty subject — each blocking, each naming the block',
    in_array('Block 1 (Bild): «Bildbeschreibung (Alternativtext)» darf nicht leer sein.', $worse->problems, true)
    && in_array('Block 1 (Bild): Nr. 8 ist kein Bild.', $worse->problems, true)
    && in_array('Block 2 (Button): Ein Ziel fehlt: ein Empfänger-Link oder eine Adresse.', $worse->problems, true)
    && in_array('Block 3: unbekannter Blocktyp «gone».', $worse->problems, true)
    && in_array('Block 4 (Button): Der Empfänger-Link «gone» ist nicht (mehr) deklariert.', $worse->problems, true)
    && in_array('Der Betreff fehlt.', $worse->problems, true), json_encode($worse->problems, JSON_UNESCAPED_UNICODE));
$colCheck = $draft->check($offline([
    ['type' => 'columns', 'columns' => [
        ['heading' => 'Für {vorname}', 'text' => 'Hallo {name}', 'url' => 'https://shop.example/{vorname}'],
        ['document' => 8, 'alt' => 'x', 'text' => 'Liebe {vornam} [Konto](https://shop.example/?k={name})'],
    ]],
    ['type' => 'columns', 'columns' => [['text' => 'nur eine']]],
], 'Hallo', preheader: ''));
check('C10 the block «Spalten» needs no change of the check: it walks the list rows — an unknown placeholder in a column text, a placeholder in a column address and in a link target, a picked document that is no image; one column refused by the schema; a known placeholder in a column counts for the warnings',
    in_array('Block 1 (Spalten): «Spalten» Eintrag 2: «Text»: unbekannter Platzhalter {vornam}.', $colCheck->problems, true)
    && in_array('Block 1 (Spalten): «Spalten» Eintrag 1: «oder Adresse»: eine Adresse darf keinen Platzhalter enthalten («https://shop.example/{vorname}»).', $colCheck->problems, true)
    && in_array('Block 1 (Spalten): «Spalten» Eintrag 2: «Text», Link: eine Adresse darf keinen Platzhalter enthalten («https://shop.example/?k={name}»).', $colCheck->problems, true)
    && in_array('Block 1 (Spalten): «Spalten» Eintrag 2: Nr. 8 ist kein Bild.', $colCheck->problems, true)
    && in_array('Block 2 (Spalten): «Spalten» braucht mindestens 2 Einträge.', $colCheck->problems, true)
    && count(array_filter($colCheck->problems, fn($p) => str_contains($p, 'unbekannter Platzhalter {vorname}') || str_contains($p, 'unbekannter Platzhalter {name}'))) === 0
    && in_array('Platzhalter {vorname} ist bei 2 Empfängern leer.', $colCheck->warnings, true), json_encode([$colCheck->problems, $colCheck->warnings], JSON_UNESCAPED_UNICODE));
$empty = (new DraftMails($noBase, $em))->check($offline([], 'Hallo', 'gone-source'));
check('C5 no block, no CANONICAL_BASE_URL, an unknown source: blocking',
    in_array('Der Newsletter hat noch keinen Inhalt.', $empty->problems, true) && in_array('Die Empfängerquelle «gone-source» gibt es nicht (mehr).', $empty->problems, true)
    && in_array('CANONICAL_BASE_URL ist leer. Links und Bilder im Newsletter würden ins Leere zeigen.', $empty->problems, true), json_encode($empty->problems, JSON_UNESCAPED_UNICODE));
check('C6 a source that throws blocks («Empfängerliste konnte nicht berechnet werden: …»), an empty list blocks («Die Empfängerliste ist leer.»)',
    in_array('Empfängerliste konnte nicht berechnet werden: Datenbank weg', $draft->check($offline([['type' => 'divider']], 'x', 'kaputt', 'service'))->problems, true)
    && in_array('Die Empfängerliste ist leer.', $draft->check($offline([['type' => 'divider']], 'x', 'leer', 'service'))->problems, true));
HarnessListSource::$received = [];
$params = $offline([]);
(new LiveList($env->sources))->candidates($params);
$params->setSourceParameters(['gruppe' => 'vip', 'nur_aktive' => '1', 'fremd' => 'x'], 'max.muster', $now);
(new LiveList($env->sources))->candidates($params);
check('C7 the live list hands the source its parameters NORMALIZED (addendum 4): a missing key its default, a bool a bool, an unknown key dropped',
    HarnessListSource::$received === [['gruppe' => 'alle', 'nur_aktive' => false], ['gruppe' => 'vip', 'nur_aktive' => true]], json_encode(HarnessListSource::$received));
$pr      = $draft->previewRecipient($clean);
$bertKey = LiveList::keyOf(new RecipientCandidate('bert@example.ch', reference: 'k:2'));
check('C8 the preview recipient (addendum 8): TRANSIENT — id 0, the draft\'s id, the first INCLUDED candidate\'s e-mail, name, language, reference, values; «Mail anzeigen für» another one by its KEY (e-mail + reference, no address in it), somebody who is not in the list is refused',
    $pr instanceof RecipientView && $pr->id === 0 && $pr->newsletterId === 5 && $pr->email === 'anna@example.ch' && $pr->name === 'Anna <Muster>' && $pr->language === 'de'
    && $pr->reference === 'k:1' && $pr->values === ['vorname' => 'Anna & Co', 'briefanrede' => 'Liebe Anna']
    && $draft->previewRecipient($clean, $bertKey)?->email === 'bert@example.ch' && caught(fn() => $draft->previewRecipient($clean, LiveList::keyOf(new RecipientCandidate('bert@example.ch', reference: 'k:9'))), \OutOfRangeException::class)?->getMessage() === DraftMails::RECIPIENT_GONE
    && preg_match('/^[0-9a-f]{24}$/', $bertKey) === 1 && $bertKey === LiveList::keyOf(new RecipientCandidate('bert@example.ch', 'Anders', 'fr', 'k:2'))
    && $draft->previewRecipient($offline([], 'x', 'leer', 'service')) === null);
$preview = $draft->preview($clean, $pr);
check('C9 the preview fills the logo slot as a data: URI (the kernel\'s InlineImages answers it) — the rest is the rendered body',
    str_contains($preview->html, '<p style="margin:0 0 24px;"><img src="data:image/png;base64,') && !str_contains($preview->html, 'data-z77-inline')
    && preg_replace('~<p style="margin:0 0 24px;"><img src="data:[^"]+"[^>]*></p>~', '<p data-z77-inline="logo" style="margin:0 0 24px;"></p>', $preview->html) === $renderer->render($clean, $pr)->html);

// ── the database sections ────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (str_starts_with($line, $credentials['user'] . '=')) {
            $credentials['password'] = substr($line, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '') {
    echo "A. Database — SKIPPED (no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD)\n";
    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
// Deliberately NOT in our collation: the migration must state its own.
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$cleanup['db'] = [$admin, $dbName];
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
$em = $wireDi();

$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$tables = fn() => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$ours   = ['newsletter', 'newsletter_exclusion', 'newsletter_recipient', 'newsletter_subscriber', 'newsletter_subscriber_date', 'newsletter_subscriber_interest', 'newsletter_suppression'];

/** Runs one z77-db command in-process on a fresh application; returns [exit code, output]. */
$run = static function (array $input): array {
    $app = MigrationsApplication::create(
        DoctrineBootstrap::buildEntityManager(),
        MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
        DI::getCacheManager()->generatedPhp(),
        MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new BufferedOutput();
    $code = $app->run(new ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration (z77-db migrate on an empty database)\n";
$dirs = MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder());
check('A1 the module\'s res/migrations is collected under Z77\\Module\\Newsletter\\Migrations', ($dirs['Z77\\Module\\Newsletter\\Migrations'] ?? '') === $package . '/res/migrations', json_encode($dirs));
check('A2 the database is empty', $tables() === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A3 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
$executed = $db->fetchFirstColumn('SELECT version FROM schema_migration');
check('A4 Version20261204162334 and Version20261205100000 (stage 2, the test rows) ran', in_array('Z77\\Module\\Newsletter\\Migrations\\Version20261204162334', $executed, true)
    && in_array('Z77\\Module\\Newsletter\\Migrations\\Version20261205100000', $executed, true), implode(', ', $executed));
check('A5 the seven tables exist', array_values(array_intersect($ours, $tables())) === $ours, implode(', ', $tables()));
$info = $db->fetchAllKeyValue("SELECT TABLE_NAME, CONCAT(ENGINE, '/', TABLE_COLLATION) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'newsletter%'", [$dbName]);
check('A6 every table is InnoDB / utf8mb4_unicode_ci although the database default is general_ci',
    count($info) === 7 && array_unique(array_values($info)) === ['InnoDB/utf8mb4_unicode_ci'], json_encode($info));
$indexes = fn(string $table) => $db->fetchAllKeyValue(
    "SELECT INDEX_NAME, CONCAT(IF(NON_UNIQUE = 0, 'U:', ''), GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME, NON_UNIQUE ORDER BY INDEX_NAME",
    [$dbName, $table]);
check('A7 newsletter_recipient: unique (newsletter_id, email, reference, test_to) — widened by stage 2 —, (newsletter_id, state), (email)',
    $indexes('newsletter_recipient') === ['idx_newsletter_recipient_email' => 'email', 'idx_newsletter_recipient_state' => 'newsletter_id,state', 'PRIMARY' => 'U:id', 'uniq_newsletter_recipient' => 'U:newsletter_id,email,reference,test_to'],
    json_encode($indexes('newsletter_recipient')));
check('A8 unique e-mail on subscriber and suppression; unique (newsletter_id, email, reference) on exclusion; newsletter (state, scheduled_at)',
    ($indexes('newsletter_subscriber')['uniq_newsletter_subscriber_email'] ?? '') === 'U:email'
    && ($indexes('newsletter_suppression')['uniq_newsletter_suppression_email'] ?? '') === 'U:email'
    && ($indexes('newsletter_exclusion')['uniq_newsletter_exclusion'] ?? '') === 'U:newsletter_id,email,reference'
    && ($indexes('newsletter')['idx_newsletter_state'] ?? '') === 'state,scheduled_at');
$types = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'newsletter']);
check('A9 newsletter: blocks MEDIUMTEXT, secret VARCHAR(64), the state times, redirect_to, is_template, links_until, kind and basis (2026-12-06)',
    ($types['blocks'] ?? '') === 'mediumtext' && ($types['secret'] ?? '') === 'varchar(64)' && ($types['redirect_to'] ?? '') === 'varchar(254)'
    && isset($types['links_until'], $types['scheduled_at'], $types['send_started_at'], $types['sent_at'], $types['closed_at'], $types['is_template'], $types['kind'], $types['basis'], $types['source_key'], $types['source_parameters'], $types['preheader']),
    json_encode($types));
$rtypes = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'newsletter_recipient']);
check('A10 newsletter_recipient: reference VARCHAR(128), placeholder_values TEXT, outbox_source VARCHAR(128), anonymized_at (decision 15), test_to VARCHAR(254) default \'\' (stage 2)',
    ($rtypes['reference'] ?? '') === 'varchar(128)' && ($rtypes['placeholder_values'] ?? '') === 'text' && ($rtypes['outbox_source'] ?? '') === 'varchar(128)' && isset($rtypes['anonymized_at'])
    && ($rtypes['test_to'] ?? '') === 'varchar(254)'
    && $db->fetchOne("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_recipient' AND COLUMN_NAME = 'test_to'", [$dbName]) === "''",
    json_encode($rtypes));
$letterColumn = $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_subscriber' AND COLUMN_NAME = 'letter_salutation'", [$dbName]);
check('A10a newsletter_subscriber.letter_salutation (Version20261216120000): VARCHAR(120) NOT NULL DEFAULT \'\' — the running release inserts without it',
    $letterColumn !== false && $letterColumn['COLUMN_TYPE'] === 'varchar(120)' && $letterColumn['IS_NULLABLE'] === 'NO' && in_array($letterColumn['COLUMN_DEFAULT'], ["''", ''], true), json_encode($letterColumn));
$fks = $db->fetchFirstColumn("SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'newsletter%' AND REFERENCED_TABLE_NAME IS NOT NULL", [$dbName]);
check('A11 no foreign key (newsletter_id is a plain column)', $fks === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A12 a second migrate is a no-op', $code === 0 && str_contains($out, 'Already at the latest version'), trim($out));
$before = glob($package . '/res/migrations/Version*.php');
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Newsletter\\Migrations']);
$after = glob($package . '/res/migrations/Version*.php');
foreach (array_diff($after, $before) as $stray) { @unlink($stray); }   // never leave a generated file behind
check('A13 diff after migrate reports NO change — mapping and migration agree', $code !== 0 && str_contains($out, 'No changes detected') && $after === $before, trim($out));
check('A14 the migrations are expand-only: no DROP of a table or a column outside down() (stage 2 REPLACES the unique key by a wider one: DROP INDEX + CREATE UNIQUE INDEX)', (function () use ($package): bool {
    foreach (glob($package . '/res/migrations/Version*.php') as $file) {
        $s  = (string) file_get_contents($file);
        $up = substr($s, 0, (int) strpos($s, 'function down'));
        if (preg_match('/DROP\s+(TABLE|COLUMN)|ALTER\s+TABLE\s+\w+\s+DROP\s+(?!INDEX)/i', $up) === 1) { return false; }
    }
    return true;
})());
// The Art per newsletter (newsletter-sources-bauplan stage 1, Version20261206120000): down BY NAME,
// rows written while the column is gone stand for the rows of the running release, up() fills them.
$basisColumn = static fn(): array|false => $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter' AND COLUMN_NAME = 'basis'", [$dbName]);
$basisUp = $basisColumn();
[$bCodeTo]   = $run(['command' => 'migrate', 'version' => 'Z77\Module\Newsletter\Migrations\Version20261206120000']);
[$bCodeDown] = $run(['command' => 'migrate', 'version' => 'prev']);
$basisDown = $basisColumn();
$oldRow = static function (string $title, string $kind, string $state, int $template = 0) use ($db): int {
    $db->insert('newsletter', ['title' => $title, 'subject' => '', 'preheader' => '', 'blocks' => '[]', 'sender_name' => '', 'sender_email' => '', 'source_key' => 'subscribers',
        'source_parameters' => '{}', 'kind' => $kind, 'state' => $state, 'secret' => str_repeat('a', 64), 'closed_by' => '', 'redirect_to' => '', 'is_template' => $template,
        'created_at' => '2026-12-05 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-05 10:00:00', 'updated_by' => 'x']);
    return (int) $db->lastInsertId();
};
$oldIds = [$oldRow('Entwurf', 'marketing', 'draft'), $oldRow('Vorlage', 'service', 'draft', 1), $oldRow('Geplant', 'marketing', 'scheduled'), $oldRow('Im Versand', 'service', 'sending'), $oldRow('Gesendet', 'marketing', 'sent')];
[$bCodeUp, $bOutUp] = $run(['command' => 'migrate']);
$filled = $db->fetchAllKeyValue('SELECT title, CONCAT(kind, \'→\', basis) FROM newsletter WHERE id IN (' . implode(',', $oldIds) . ') ORDER BY id');
$db->executeStatement('DELETE FROM newsletter WHERE id IN (' . implode(',', $oldIds) . ')');
[$bCodeDiff, $bOutDiff] = $run(['command' => 'diff', '--namespace' => 'Z77\Module\Newsletter\Migrations']);
foreach (array_diff(glob($package . '/res/migrations/Version*.php'), $before) as $stray) { @unlink($stray); }
check('A15 the Art (Version20261206120000, expand only): newsletter.basis VARCHAR(12) NOT NULL DEFAULT \'\'; down() drops it, up() brings it back and fills EVERY row from its kind — drafts, templates, scheduled, sending, sent: marketing → opt_in, service → service; kind untouched; diff «No changes» afterwards',
    $basisUp !== false && $basisUp['COLUMN_TYPE'] === 'varchar(12)' && $basisUp['IS_NULLABLE'] === 'NO' && in_array($basisUp['COLUMN_DEFAULT'], ["''", ''], true)
    && $bCodeTo === 0 && $bCodeDown === 0 && $basisDown === false && $bCodeUp === 0 && $basisColumn() == $basisUp
    && $filled === ['Entwurf' => 'marketing→opt_in', 'Vorlage' => 'service→service', 'Geplant' => 'marketing→opt_in', 'Im Versand' => 'service→service', 'Gesendet' => 'marketing→opt_in']
    && $bCodeDiff !== 0 && str_contains($bOutDiff, 'No changes detected'),
    trim($bOutUp . $bOutDiff) . json_encode([$basisUp, $basisDown, $filled], JSON_UNESCAPED_UNICODE));

// The origin of a «no» (marketing-record-bauplan stage 1, Version20261217120000): back to the migration
// before it, rows written while the column is gone stand for the rows of the running release, up() fills them.
$refusedColumn = static fn(): array|false => $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_subscriber' AND COLUMN_NAME = 'refused_source'", [$dbName]);
$refusedUp = $refusedColumn();
[$rCodeDown]  = $run(['command' => 'migrate', 'version' => 'Z77\Module\Newsletter\Migrations\Version20261216120000']);
$refusedDown  = $refusedColumn();
$oldSubscriber = static fn(string $email, string $state) => $db->insert('newsletter_subscriber', ['email' => $email, 'name' => '', 'language' => '', 'state' => $state, 'consent_source' => 'Messe',
    'created_at' => '2026-12-05 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-05 10:00:00']);
$oldBlock = static fn(string $email, string $reason, string $origin, int $flag) => $db->insert('newsletter_suppression', ['email' => $email, 'reason' => $reason, 'origin' => $origin,
    'created_at' => '2026-12-05 10:00:00', 'unsubscribed' => $flag]);
$oldSubscriber('abgemeldet@alt.example', 'unsubscribed');
$oldBlock('abgemeldet@alt.example', 'unsubscribed', 'newsletter:7', 1);
$oldSubscriber('gesperrt@alt.example', 'unsubscribed');
$oldBlock('gesperrt@alt.example', 'undeliverable', 'newsletter:8', 1);
$oldSubscriber('ohne@alt.example', 'unsubscribed');
$oldSubscriber('aktiv@alt.example', 'active');
$oldBlock('aktiv@alt.example', 'unsubscribed', 'backend', 1);
[$rCodeUp, $rOutUp] = $run(['command' => 'migrate']);
$refusedFilled = $db->fetchAllKeyValue("SELECT email, refused_source FROM newsletter_subscriber WHERE email LIKE '%@alt.example' ORDER BY email");
$refusedStates = $db->fetchAllKeyValue("SELECT email, CONCAT(state, '|', updated_at) FROM newsletter_subscriber WHERE email LIKE '%@alt.example' ORDER BY email");
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@alt.example'");
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email LIKE '%@alt.example'");
check('A16 the origin of a «no» (Version20261217120000, expand only): newsletter_subscriber.refused_source VARCHAR(128) NOT NULL DEFAULT \'\'; down() drops it, up() brings it back and fills an `unsubscribed` row from its suppression row — not from an `undeliverable` one (its origin is the blocking\'s), not without one, never an `active` row; nothing else of the rows changes',
    $refusedUp !== false && $refusedUp['COLUMN_TYPE'] === 'varchar(128)' && $refusedUp['IS_NULLABLE'] === 'NO' && in_array($refusedUp['COLUMN_DEFAULT'], ["''", ''], true)
    && $rCodeDown === 0 && $refusedDown === false && $rCodeUp === 0 && $refusedColumn() == $refusedUp
    && $refusedFilled === ['abgemeldet@alt.example' => 'newsletter:7', 'aktiv@alt.example' => '', 'gesperrt@alt.example' => '', 'ohne@alt.example' => '']
    && $refusedStates === ['abgemeldet@alt.example' => 'unsubscribed|2026-12-05 10:00:00', 'aktiv@alt.example' => 'active|2026-12-05 10:00:00',
        'gesperrt@alt.example' => 'unsubscribed|2026-12-05 10:00:00', 'ohne@alt.example' => 'unsubscribed|2026-12-05 10:00:00'],
    trim($rOutUp) . json_encode([$refusedUp, $refusedDown, $refusedFilled, $refusedStates], JSON_UNESCAPED_UNICODE));

// The project's fields (marketing-record-bauplan stage 2, Version20261217150000).
$fieldShape = static fn(): array => [
    $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_subscriber' AND COLUMN_NAME = 'periodicity'", [$dbName]),
    $db->fetchAllKeyValue("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME), CONCAT(REPLACE(COLUMN_TYPE, '(11)', ''), '/', IS_NULLABLE) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('newsletter_subscriber_date', 'newsletter_subscriber_interest') ORDER BY TABLE_NAME, ORDINAL_POSITION", [$dbName]),
    $indexes('newsletter_subscriber_date'), $indexes('newsletter_subscriber_interest'),
];
$fieldsUp = $fieldShape();
$oldSubscriber('vorher@alt.example', 'active');
[$fCodeDown]  = $run(['command' => 'migrate', 'version' => 'Z77\Module\Newsletter\Migrations\Version20261217120000']);
$fieldsDown   = $fieldShape();
$oldSubscriber('waehrend@alt.example', 'active');
[$fCodeUp, $fOutUp] = $run(['command' => 'migrate']);
$oldSubscriber('danach@alt.example', 'active');   // the running release inserts without the column
$fieldRows    = $db->fetchAllKeyValue("SELECT email, CONCAT(state, '|', periodicity, '|', updated_at) FROM newsletter_subscriber WHERE email LIKE '%@alt.example' ORDER BY email");
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@alt.example'");
check('A17 the project\'s fields (Version20261217150000, expand only): newsletter_subscriber.periodicity VARCHAR(32) NOT NULL DEFAULT \'\'; newsletter_subscriber_date and _interest with their unique keys and the index by key; down() removes them, up() brings them back; existing rows and an insert without the column get \'\', nothing else changes',
    $fieldsUp[0] !== false && $fieldsUp[0]['COLUMN_TYPE'] === 'varchar(32)' && $fieldsUp[0]['IS_NULLABLE'] === 'NO' && in_array($fieldsUp[0]['COLUMN_DEFAULT'], ["''", ''], true)
    && $fieldsUp[1] === ['newsletter_subscriber_date.id' => 'int/NO', 'newsletter_subscriber_date.subscriber_id' => 'int/NO', 'newsletter_subscriber_date.label_key' => 'varchar(32)/NO', 'newsletter_subscriber_date.date_value' => 'date/NO',
        'newsletter_subscriber_interest.id' => 'int/NO', 'newsletter_subscriber_interest.subscriber_id' => 'int/NO', 'newsletter_subscriber_interest.interest_key' => 'varchar(32)/NO']
    && $fieldsUp[2] === ['idx_newsletter_subscriber_date_key' => 'label_key,date_value', 'PRIMARY' => 'U:id', 'uniq_newsletter_subscriber_date' => 'U:subscriber_id,label_key']
    && $fieldsUp[3] === ['idx_newsletter_subscriber_interest_key' => 'interest_key', 'PRIMARY' => 'U:id', 'uniq_newsletter_subscriber_interest' => 'U:subscriber_id,interest_key']
    && $fCodeDown === 0 && $fieldsDown === [false, [], [], []] && $fCodeUp === 0 && $fieldShape() == $fieldsUp
    && $fieldRows === ['danach@alt.example' => 'active||2026-12-05 10:00:00', 'vorher@alt.example' => 'active||2026-12-05 10:00:00', 'waehrend@alt.example' => 'active||2026-12-05 10:00:00'],
    trim($fOutUp) . json_encode([$fieldsUp, $fieldsDown, $fieldRows], JSON_UNESCAPED_UNICODE));

// The first name (marketing-record-bauplan stage 3, Version20261217180000).
$firstColumn = static fn(): array|false => $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_subscriber' AND COLUMN_NAME = 'first_name'", [$dbName]);
$firstUp = $firstColumn();
[$nCodeDown] = $run(['command' => 'migrate', 'version' => 'Z77\Module\Newsletter\Migrations\Version20261217150000']);
$firstDown   = $firstColumn();
$oldSubscriber('vorher@alt.example', 'active');
[$nCodeUp, $nOutUp] = $run(['command' => 'migrate']);
$oldSubscriber('danach@alt.example', 'active');   // the running release inserts without the column
[$nCodeDiff, $nOutDiff] = $run(['command' => 'diff', '--namespace' => 'Z77\Module\Newsletter\Migrations']);
$firstRows = $db->fetchAllKeyValue("SELECT email, CONCAT(state, '|', first_name, '|', updated_at) FROM newsletter_subscriber WHERE email LIKE '%@alt.example' ORDER BY email");
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@alt.example'");
check('A18 the first name (Version20261217180000, expand only): newsletter_subscriber.first_name VARCHAR(190) NOT NULL DEFAULT \'\'; down() drops it, up() brings it back; an existing row and an insert without the column get \'\', nothing else changes; `diff` after it reports no change',
    $firstUp !== false && $firstUp['COLUMN_TYPE'] === 'varchar(190)' && $firstUp['IS_NULLABLE'] === 'NO' && in_array($firstUp['COLUMN_DEFAULT'], ["''", ''], true)
    && $nCodeDown === 0 && $firstDown === false && $nCodeUp === 0 && $firstColumn() == $firstUp && stripos($nOutDiff, 'No changes detected') !== false
    && $firstRows === ['danach@alt.example' => 'active||2026-12-05 10:00:00', 'vorher@alt.example' => 'active||2026-12-05 10:00:00'],
    trim($nOutUp . $nOutDiff) . json_encode([$firstUp, $firstDown, $firstRows], JSON_UNESCAPED_UNICODE));

// Two Arten, one list (marketing-record-bauplan stage 6, Version20261217210000): data only. The rows of the
// release before, the migration, its empty down(), what that release writes while both run — and up() AGAIN.
$oldNl = static function (string $title, string $source, string $basis, string $state, int $template = 0, string $parameters = '{}') use ($db): int {
    $db->insert('newsletter', ['title' => $title, 'subject' => '', 'preheader' => '', 'blocks' => '[]', 'sender_name' => '', 'sender_email' => '', 'source_key' => $source,
        'source_parameters' => $parameters, 'kind' => $basis === 'service' ? 'service' : 'marketing', 'basis' => $basis, 'state' => $state, 'secret' => str_repeat('c', 64), 'closed_by' => '', 'redirect_to' => '',
        'is_template' => $template, 'created_at' => '2026-12-05 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-05 10:00:00', 'updated_by' => 'x']);
    return (int) $db->lastInsertId();
};
$oldExclusion = static fn(int $id, string $email, string $reference) => $db->insert('newsletter_exclusion', ['newsletter_id' => $id, 'email' => $email, 'reference' => $reference, 'created_at' => '2026-12-05 10:00:00', 'created_by' => 'x']);
$prevRelease  = 'Z77\Module\Newsletter\Migrations\Version20261217180000';
[$sCodeDown]  = $run(['command' => 'migrate', 'version' => $prevRelease]);
$filter = '{"role":"debitor","group":"7"}';
$sid = [
    'Entwurf Kontakte'         => $oldNl('Entwurf Kontakte', 'contacts', 'customer', 'draft', 0, $filter),
    'Entwurf Mitteilung'       => $oldNl('Entwurf Mitteilung', 'contacts', 'service', 'draft'),
    'Vorlage Kontakte'         => $oldNl('Vorlage Kontakte', 'contacts', 'opt_in', 'draft', 1),
    'Vorlage Abonnenten'       => $oldNl('Vorlage Abonnenten', 'subscribers', 'customer', 'draft', 1),
    'Entwurf Projekt'          => $oldNl('Entwurf Projekt', 'abo-lieferung', 'service', 'draft', 0, '{"tag":"mo"}'),
    'Entwurf Projekt Kunden'   => $oldNl('Entwurf Projekt Kunden', 'abo-lieferung', 'customer', 'draft'),
    'Entwurf Members'          => $oldNl('Entwurf Members', 'members', 'service', 'draft'),
    'Geplant Kontakte'         => $oldNl('Geplant Kontakte', 'contacts', 'customer', 'scheduled', 0, $filter),
    'Im Versand Kontakte'      => $oldNl('Im Versand Kontakte', 'contacts', 'customer', 'sending'),
    'Gesendet Kunden'          => $oldNl('Gesendet Kunden', 'contacts', 'customer', 'sent', 0, $filter),
    'Abgeschlossen Members'    => $oldNl('Abgeschlossen Members', 'members', 'service', 'closed'),
];
// Excluded by hand: one person, two contacts with ONE address, one that was excluded without a reference too — and a project's draft.
$oldExclusion($sid['Entwurf Kontakte'], 'eine@alt.example', 'contact:3');
$oldExclusion($sid['Entwurf Kontakte'], 'zwei@alt.example', 'contact:4');
$oldExclusion($sid['Entwurf Kontakte'], 'zwei@alt.example', 'contact:5');
$oldExclusion($sid['Entwurf Kontakte'], 'drei@alt.example', '');
$oldExclusion($sid['Entwurf Kontakte'], 'drei@alt.example', 'contact:6');
$oldExclusion($sid['Entwurf Projekt'], 'eine@alt.example', 'contact:3');
$oldExclusion($sid['Geplant Kontakte'], 'eine@alt.example', 'contact:3');
$sIn     = implode(',', $sid);
$sNow    = static fn(): array => $db->fetchAllKeyValue("SELECT title, CONCAT_WS('|', source_key, basis, kind, state, source_parameters, updated_at) FROM newsletter WHERE id IN ({$sIn}) ORDER BY id");
$sExcl   = static fn(): array => $db->fetchFirstColumn("SELECT CONCAT_WS('|', n.title, e.email, e.reference) FROM newsletter_exclusion e JOIN newsletter n ON n.id = e.newsletter_id WHERE n.id IN ({$sIn}) ORDER BY n.id, e.email, e.reference");
$sBefore = $sNow();
[$sCode1, $sOut1] = $run(['command' => 'migrate']);
$sFirst  = [$sNow(), $sExcl()];
$sWant   = array_replace($sBefore, [
    'Entwurf Kontakte'       => "subscribers|opt_in|marketing|draft|{$filter}|2026-12-05 10:00:00",
    'Entwurf Mitteilung'     => 'subscribers|service|service|draft|{}|2026-12-05 10:00:00',
    'Vorlage Kontakte'       => 'subscribers|opt_in|marketing|draft|{}|2026-12-05 10:00:00',
    'Vorlage Abonnenten'     => 'subscribers|opt_in|marketing|draft|{}|2026-12-05 10:00:00',
    'Entwurf Projekt Kunden' => 'abo-lieferung|opt_in|marketing|draft|{}|2026-12-05 10:00:00',
]);
check('A19 two Arten, one list (Version20261217210000, data only): DRAFTS and TEMPLATES — «Werbung an Kunden» → opt_in, also a project source\'s; the source «Kontakte» → the marketing records, its Rolle and Gruppe and its Art kept. Planned, going out, sent, closed and a draft of «Members» exactly as before',
    $sCodeDown === 0 && $sCode1 === 0 && $sFirst[0] === $sWant, trim($sOut1) . json_encode(array_diff_assoc($sFirst[0], $sWant), JSON_UNESCAPED_UNICODE));
check('A19a … whom the operator had excluded by hand stays excluded: the reference contact:<id> goes (the one list has none), two contacts with one address become one row; the exclusions of a project\'s draft and of a planned newsletter untouched',
    $sFirst[1] === ['Entwurf Kontakte|drei@alt.example|', 'Entwurf Kontakte|eine@alt.example|', 'Entwurf Kontakte|zwei@alt.example|', 'Entwurf Projekt|eine@alt.example|contact:3', 'Geplant Kontakte|eine@alt.example|contact:3'],
    json_encode($sFirst[1], JSON_UNESCAPED_UNICODE));
[$sCodeBack] = $run(['command' => 'migrate', 'version' => $prevRelease]);
$sBack = [$sNow(), $sExcl()];
[$sCode2] = $run(['command' => 'migrate']);
$sTwice = [$sNow(), $sExcl()];
// What the release before still writes while `next` and `current` share the database.
$run(['command' => 'migrate', 'version' => $prevRelease]);
$sLate = $oldNl('Entwurf danach', 'contacts', 'customer', 'draft', 0, $filter);
$oldExclusion($sLate, 'eine@alt.example', 'contact:3');
[$sCode3] = $run(['command' => 'migrate']);
$sLateRow = $db->fetchOne("SELECT CONCAT_WS('|', source_key, basis, kind) FROM newsletter WHERE id = ?", [$sLate]) . '|' . json_encode($db->fetchFirstColumn('SELECT reference FROM newsletter_exclusion WHERE newsletter_id = ?', [$sLate]));
check('A19b … down() changes nothing, and the migration RUN TWICE changes nothing more; a draft the release before writes in between is taken by the next run; `diff` still reports no change (A18 ran it)',
    $sCodeBack === 0 && $sBack === $sFirst && $sCode2 === 0 && $sTwice === $sFirst && $sCode3 === 0 && $sNow() === $sFirst[0] && $sLateRow === 'subscribers|opt_in|marketing|[""]',
    json_encode([$sTwice === $sFirst, $sLateRow], JSON_UNESCAPED_UNICODE));
$db->executeStatement("DELETE FROM newsletter_exclusion WHERE newsletter_id IN ({$sIn}, {$sLate})");
$db->executeStatement("DELETE FROM newsletter WHERE id IN ({$sIn}, {$sLate})");

// What became of a test mail (NEWSLETTER-TEST-RESULT-001, Version20261219150000).
$testColumns = static fn(): array => $db->fetchAllKeyValue("SELECT COLUMN_NAME, CONCAT_WS('|', COLUMN_TYPE, IS_NULLABLE, REPLACE(COALESCE(COLUMN_DEFAULT, 'NULL'), '''', '')) FROM information_schema.COLUMNS"
    . " WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_recipient' AND COLUMN_NAME IN ('tested_at', 'test_result') ORDER BY ORDINAL_POSITION", [$dbName]);
$oldTestRow  = static fn(string $to) => $db->insert('newsletter_recipient', ['newsletter_id' => 990001, 'email' => 'a@alt.example', 'name' => '', 'language' => '', 'reference' => '',
    'placeholder_values' => '{}', 'excluded_reason' => null, 'state' => 'test', 'reason' => '', 'outbox_source' => '', 'test_to' => $to, 'created_at' => '2026-12-05 10:00:00', 'anonymized_at' => null]);
$tColsUp     = $testColumns();
[$tCodeDown] = $run(['command' => 'migrate', 'version' => 'Z77\Module\Newsletter\Migrations\Version20261219100000']);
$tColsDown   = $testColumns();
$oldTestRow('vorher@alt.example');
[$tCodeUp, $tOutUp] = $run(['command' => 'migrate']);
$oldTestRow('danach@alt.example');   // the running release inserts without the columns
[$tCodeDiff, $tOutDiff] = $run(['command' => 'diff', '--namespace' => 'Z77\Module\Newsletter\Migrations']);
$tOldRows = $db->fetchAllKeyValue("SELECT test_to, CONCAT_WS('|', test_result, COALESCE(tested_at, 'NULL')) FROM newsletter_recipient WHERE newsletter_id = 990001 ORDER BY test_to");
$db->executeStatement('DELETE FROM newsletter_recipient WHERE newsletter_id = 990001');
check('A20 the result of a test mail (Version20261219150000, expand only): tested_at DATETIME NULL, test_result VARCHAR(8) NOT NULL DEFAULT \'\'; down() drops them, up() brings them back; a test row from before and one the running release writes read «not known», never sent; `diff` after it reports no change',
    $tColsUp === ['tested_at' => 'datetime|YES|NULL', 'test_result' => 'varchar(8)|NO|'] && $tCodeDown === 0 && $tColsDown === [] && $tCodeUp === 0 && $testColumns() === $tColsUp
    && $tOldRows === ['danach@alt.example' => '|NULL', 'vorher@alt.example' => '|NULL'] && stripos($tOutDiff, 'No changes detected') !== false,
    trim($tOutUp . $tOutDiff) . json_encode([$tColsUp, $tColsDown, $tOldRows]));

// ── E. entities ──────────────────────────────────────────────────────────

echo "E. Entities (round trip, views, unique keys)\n";
$now = new DateTimeImmutable('2026-12-04 10:00:00');
$nl  = new Newsletter('  Woche 49  ', SubscriberSource::KEY, NewsletterView::BASIS_OPT_IN, 'max.muster', $now);
$em->persist($nl);
$em->flush();
$nlId = (int) $nl->getId();
$em = $wireDi();
/** @var Newsletter $loaded */
$loaded = $em->getRepository(Newsletter::class)->find($nlId);
check('E1 a new newsletter is a draft with its own 64-hex secret, empty blocks and parameters, trimmed title',
    $loaded instanceof Newsletter && $loaded->getState() === 'draft' && $loaded->getTitle() === 'Woche 49' && $loaded->getBlocks() === []
    && $loaded->getSourceParameters() === [] && $loaded->getKind() === 'marketing' && !$loaded->isTemplate() && !$loaded->isTestSend()
    && preg_match('/^[0-9a-f]{64}$/', (string) $db->fetchOne('SELECT secret FROM newsletter WHERE id = ?', [$nlId])) === 1);
$view = $loaded->view();
check('E2 view(): the NewsletterView of the row, no secret in it',
    $view->id === $nlId && $view->state === 'draft' && $view->sourceKey === 'subscribers' && $view->kind === 'marketing' && $view->basis === 'opt_in' && !$view->isTestSend
    && !str_contains(serialize($view), (string) $db->fetchOne('SELECT secret FROM newsletter WHERE id = ?', [$nlId])));
check('E3 tokens() derives from the stored secret: a token minted before the reload matches after it',
    $loaded->tokens()->matches($nl->tokens()->token(7, 'link'), 'link'));
check('E4 a second newsletter gets another secret', (new Newsletter('x', 'subscribers', 'opt_in', 'x', $now))->tokens()->token(7, 'link') !== $loaded->tokens()->token(7, 'link'));
check('E5 a newsletter of an unknown basis is refused — a kind is no basis any more (the entity takes the Art, 2026-12-06)',
    caught(fn() => new Newsletter('x', 'subscribers', 'promo', 'x', $now), \InvalidArgumentException::class) !== null
    && caught(fn() => new Newsletter('x', 'subscribers', 'marketing', 'x', $now), \InvalidArgumentException::class) !== null);
$basisOf = static fn(int $id): string => (string) $db->fetchOne('SELECT CONCAT(kind, \'/\', basis) FROM newsletter WHERE id = ?', [$id]);
check('E5b the Art is STORED and kind DERIVED on every write (R1): opt_in → marketing, service → service; the row carries both; «customer» is written as opt_in (ADR-063 decision 11)',
    $basisOf($nlId) === 'marketing/opt_in' && $loaded->getBasis() === 'opt_in'
    && (new Newsletter('x', 'subscribers', 'customer', 'x', $now))->getKind() === 'marketing' && (new Newsletter('x', 'subscribers', 'customer', 'x', $now))->getBasis() === 'opt_in' && (new Newsletter('x', 'subscribers', 'service', 'x', $now))->getKind() === 'service');
// What an OLDER release writes while `next` and `current` share the database: a row without basis, a kind changed alone.
$insertOld = static function (string $kind) use ($db): int {
    $db->insert('newsletter', ['title' => 'Alt', 'subject' => '', 'preheader' => '', 'blocks' => '[]', 'sender_name' => '', 'sender_email' => '', 'source_key' => 'subscribers',
        'source_parameters' => '{}', 'kind' => $kind, 'state' => 'draft', 'secret' => str_repeat('b', 64), 'closed_by' => '', 'redirect_to' => '', 'is_template' => 0,
        'created_at' => '2026-12-06 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-06 10:00:00', 'updated_by' => 'x']);   // no basis: the column default ''
    return (int) $db->lastInsertId();
};
$oldId = $insertOld('service');
$oldMk = $insertOld('marketing');
$customerNl = new Newsletter('Kunden', 'subscribers', 'customer', 'x', $now);
$em->persist($customerNl);
$em->flush();
$db->executeStatement("UPDATE newsletter SET basis = 'customer' WHERE id = ?", [$customerNl->getId()]);   // written before ADR-063
$customerOld = $em->getRepository(Newsletter::class)->fresh((int) $customerNl->getId());
$customerOld = [$customerOld->getBasis(), $customerOld->getKind(), $customerOld->view()->basis];
$db->executeStatement("UPDATE newsletter SET kind = 'service' WHERE id = ?", [$customerNl->getId()]);   // the older release's changeSource() to a service source
$em = $wireDi();
$repo = $em->getRepository(Newsletter::class);
check('E5c a row WITHOUT basis (\'\' — inserted by an older release after the migration) reads as the mapping of kind (service → service, marketing → opt_in); a row whose kind an older release changed alone reads as the mapping of the NEW kind — kind and basis always agree, the view never throws',
    $db->fetchOne('SELECT basis FROM newsletter WHERE id = ?', [$oldId]) === ''
    && $repo->find($oldId)->getBasis() === 'service' && $repo->find($oldId)->view()->basis === 'service'
    && $repo->find($oldMk)->getBasis() === 'opt_in' && $repo->find($oldMk)->view()->kind === 'marketing'
    && $repo->find((int) $customerNl->getId())->getBasis() === 'service' && $repo->find((int) $customerNl->getId())->view()->basis === 'service');
check('E5c2 a row STORED as «Werbung an Kunden» before ADR-063 still loads and says so — basis customer, kind marketing (advertising)',
    $customerOld === ['customer', 'marketing', 'customer'], json_encode($customerOld));
$artNl = $repo->find($oldId);
$artNl->setBasis('opt_in', 'redaktor', new DateTimeImmutable('2026-12-06 11:00:00'));
$em->flush();
$artSet = $basisOf($oldId) . '|' . $db->fetchOne('SELECT updated_by FROM newsletter WHERE id = ?', [$oldId]);
$artNl->setBasis('customer', 'zweiter', new DateTimeImmutable('2026-12-06 12:00:00'));   // = opt_in
$em->flush();
$db->executeStatement("UPDATE newsletter SET state = 'sent' WHERE id = ?", [$oldId]);
$em = $wireDi();
check('E5d setBasis() of a draft writes basis AND kind (opt_in → marketing/opt_in) and touches; the same Art again — also as «customer» — changes nothing; refused once no longer a draft (part of what `scheduled` freezes) and for an unknown Art',
    $artSet === 'marketing/opt_in|redaktor' && $basisOf($oldId) === 'marketing/opt_in' && $db->fetchOne('SELECT updated_by FROM newsletter WHERE id = ?', [$oldId]) === 'redaktor'
    && caught(fn() => $em->getRepository(Newsletter::class)->find($oldId)->setBasis('service', 'x', $now), \LogicException::class) !== null
    && caught(fn() => (new Newsletter('x', 'subscribers', 'opt_in', 'x', $now))->setBasis('none', 'x', $now), \InvalidArgumentException::class) !== null,
    $artSet);
$db->executeStatement('DELETE FROM newsletter WHERE id IN (?, ?, ?)', [$oldId, $oldMk, (int) $customerNl->getId()]);

$r1 = new NewsletterRecipient($nlId, new RecipientCandidate('Anna@Example.ch', 'Anna Muster', 'de', 'abo:1', ['vorname' => 'Anna', 'briefanrede' => 'Liebe Anna']), $now);
$r2 = new NewsletterRecipient($nlId, new RecipientCandidate('anna@example.ch', 'Anna Muster', 'de', 'abo:2'), $now);
$r3 = new NewsletterRecipient($nlId, new RecipientCandidate('bert@example.ch', excludedReason: 'Lieferung pausiert'), $now);
$em->persist($r1); $em->persist($r2); $em->persist($r3);
$em->flush();
$em = $wireDi();
/** @var NewsletterRecipient $l1 */
$l1 = $em->getRepository(NewsletterRecipient::class)->find((int) $r1->getId());
$v1 = $l1->view();
check('E6 a recipient row keeps the snapshot: e-mail, name, language, reference, values; pending without an excluded reason',
    $v1->newsletterId === $nlId && $v1->email === 'Anna@Example.ch' && $v1->name === 'Anna Muster' && $v1->language === 'de'
    && $v1->reference === 'abo:1' && $v1->values === ['vorname' => 'Anna', 'briefanrede' => 'Liebe Anna'] && $v1->state === 'pending' && $v1->excludedReason === null);
$v3 = $em->getRepository(NewsletterRecipient::class)->find((int) $r3->getId())->view();
check('E7 a candidate with an excluded reason is frozen as excluded with it; empty values stored as an object', $v3->state === 'excluded' && $v3->excludedReason === 'Lieferung pausiert'
    && $v3->values === [] && $db->fetchOne('SELECT placeholder_values FROM newsletter_recipient WHERE id = ?', [$r3->getId()]) === '{}');
check('E8 one address with two references is two rows (two subscriptions, two mails)', (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND email = ?', [$nlId, 'anna@example.ch']) === 2);
$insertDup = fn(string $table, array $row) => caught(fn() => $db->insert($table, $row), \Doctrine\DBAL\Exception\UniqueConstraintViolationException::class) !== null;
check('E9 the dedupe key holds in the database case-insensitively: (newsletter, ANNA@EXAMPLE.CH, abo:1) is refused',
    $insertDup('newsletter_recipient', ['newsletter_id' => $nlId, 'email' => 'ANNA@EXAMPLE.CH', 'name' => '', 'language' => '', 'reference' => 'abo:1',
        'placeholder_values' => '{}', 'state' => 'pending', 'reason' => '', 'outbox_source' => '', 'created_at' => '2026-12-04 10:00:00']));

$em->persist(new NewsletterExclusion($nlId, 'Bert@Example.ch', '', 'max.muster', $now));
$em->persist(new NewsletterSubscriber('Anna@Example.ch', 'Anna Muster', 'de', 'CSV-Import Kundenliste', $now, 'max.muster', $now, ' Liebe Anna '));
$em->persist(new NewsletterSubscriber('carla@example.ch', 'Carla', '', 'Anmeldeformular', null, 'max.muster', $now));
$gone = new NewsletterSubscriber('dora@example.ch', 'Dora', '', 'Anmeldeformular', null, 'max.muster', $now);
$gone->unsubscribe($now);
$em->persist($gone);
$em->persist(new NewsletterSubscriber('emil@example.ch', 'Emil', 'fr', 'Messe', null, 'max.muster', $now));
$em->persist(new NewsletterSuppression('Carla@Example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'newsletter:' . $nlId, $now));
$em->flush();
$em = $wireDi();
check('E10 exclusion and subscriber store the e-mail lower-cased; the subscriber keeps consent source and time',
    $db->fetchOne('SELECT email FROM newsletter_exclusion') === 'bert@example.ch'
    && $db->fetchAssociative("SELECT email, consent_source, consent_at, state FROM newsletter_subscriber WHERE email = 'anna@example.ch'")
        === ['email' => 'anna@example.ch', 'consent_source' => 'CSV-Import Kundenliste', 'consent_at' => '2026-12-04 10:00:00', 'state' => 'active']);
check('E11 unsubscribe(): state unsubscribed with its time, idempotent (the first time stays)',
    $gone->getState() === 'unsubscribed' && $gone->getUnsubscribedAt() == $now
    && (function () use ($gone): bool { $gone->unsubscribe(new DateTimeImmutable('2027-01-01')); return $gone->getUnsubscribedAt()->format('Y') === '2026'; })());
check('E12 one subscriber and one suppression row per address, case-insensitively',
    $insertDup('newsletter_subscriber', ['email' => 'CARLA@example.ch', 'name' => '', 'language' => '', 'state' => 'active', 'consent_source' => '', 'created_at' => '2026-12-04 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-04 10:00:00'])
    && $insertDup('newsletter_suppression', ['email' => 'CARLA@EXAMPLE.CH', 'reason' => 'unsubscribed', 'origin' => 'x', 'created_at' => '2026-12-04 10:00:00'])
    && $insertDup('newsletter_exclusion', ['newsletter_id' => $nlId, 'email' => 'BERT@example.ch', 'reference' => '', 'created_at' => '2026-12-04 10:00:00', 'created_by' => 'x']));
$undeliverable = new NewsletterSuppression('x@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'backend', $now);
$unsubscribed  = new NewsletterSuppression('y@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1', $now);
check('E13 suppression rule (decision 13): undeliverable suppresses every kind, unsubscribed marketing only; an unknown reason refused',
    $undeliverable->suppresses('marketing') && $undeliverable->suppresses('service') && $unsubscribed->suppresses('marketing') && !$unsubscribed->suppresses('service')
    && caught(fn() => new NewsletterSuppression('z@example.ch', 'bounced', 'x', $now), \InvalidArgumentException::class) !== null);

// The marketing record (ADR-063, marketing-record-bauplan stage 1): the third state, the origin of a «no», the one answer.
$withOrigin = new NewsletterSubscriber('origin@marke.example', '', '', 'Messe', null, 'x', $now);
$originNew  = $withOrigin->getRefusedSource();
$withOrigin->unsubscribe($now, 'newsletter:3');
$withOrigin->unsubscribe(new DateTimeImmutable('2027-01-01'), 'backend');
$longOrigin = new NewsletterSubscriber('lang@marke.example', '', '', 'Messe', null, 'x', $now);
$longOrigin->unsubscribe($now, str_repeat('ä', 200));
check('E14 the entity\'s unsubscribe() stores the origin of the FIRST «no» (a second one keeps origin and time), cut to 128 characters; none given = \'\'',
    $originNew === '' && $withOrigin->getRefusedSource() === 'newsletter:3' && $withOrigin->getUnsubscribedAt() == $now
    && $longOrigin->getRefusedSource() === str_repeat('ä', NewsletterSubscriber::REFUSED_LENGTH) && $gone->getRefusedSource() === '');
$mrRecord = static fn(string $email, string $state) => $db->insert('newsletter_subscriber', ['email' => $email, 'name' => '', 'language' => '', 'state' => $state, 'consent_source' => '',
    'created_at' => '2026-12-04 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-04 10:00:00']);
$mrBlock  = static fn(string $email, string $reason, int $flag) => $db->insert('newsletter_suppression', ['email' => $email, 'reason' => $reason, 'origin' => 'newsletter:1',
    'created_at' => '2026-12-04 10:00:00', 'unsubscribed' => $flag]);
$mrRow    = static fn(string $email): array|false => $db->fetchAssociative('SELECT state, unsubscribed_at, refused_source, updated_at FROM newsletter_subscriber WHERE email = ?', [$email]);
$mrRecord('nie@marke.example', NewsletterSubscriber::STATE_NEVER_ASKED);
$mrRepo   = $em->getRepository(NewsletterSubscriber::class);
$mrLoaded = $mrRepo->findOneBy(['email' => 'nie@marke.example']);
check('E15 the third state `never_asked`: stored whole, loads, not active, no origin; statesOf() names it, isActive() is false; allRows() (what the one list reads) has every record whatever it answered',
    NewsletterSubscriber::STATES === ['active', 'unsubscribed', 'never_asked'] && $mrLoaded instanceof NewsletterSubscriber && $mrLoaded->getState() === 'never_asked' && !$mrLoaded->isActive()
    && $mrLoaded->getRefusedSource() === '' && $mrRepo->statesOf(['NIE@marke.example', 'anna@example.ch', 'dora@example.ch']) == ['nie@marke.example' => 'never_asked', 'anna@example.ch' => 'active', 'dora@example.ch' => 'unsubscribed']
    && !$mrRepo->isActive('nie@marke.example') && array_column($mrRepo->allRows(), 'email') === ['anna@example.ch', 'carla@example.ch', 'dora@example.ch', 'emil@example.ch', 'nie@marke.example'],
    json_encode($mrRepo->allRows(), JSON_UNESCAPED_UNICODE));
$records = MarketingRecords::create();
$answers = [];
foreach ([
    'ja'            => ['active', null, 0],
    'nein'          => ['unsubscribed', null, 0],
    'liste'         => ['active', 'unsubscribed', 1],
    'liste-alt'     => ['active', 'unsubscribed', 0],     // the flag is not asked when the reason says it
    'flag'          => ['active', 'undeliverable', 1],
    'unzustellbar'  => ['active', 'undeliverable', 0],
    'gefragt-nicht' => ['never_asked', null, 0],
    'gefragt-nein'  => ['never_asked', 'unsubscribed', 1],
    'ohne-record'   => [null, 'unsubscribed', 1],
    'unbekannt'     => [null, null, 0],
] as $who => [$state, $reason, $flag]) {
    if ($state !== null) { $mrRecord("{$who}@marke.example", $state); }
    if ($reason !== null) { $mrBlock("{$who}@marke.example", $reason, $flag); }
    $answers[$who] = $records->answer(' ' . strtoupper($who) . '@Marke.example');
}
check('E16 answer(): a «no» in EITHER store is «no» (ADR-063 decision 15) — record unsubscribed; record active + suppression `unsubscribed`; record active + `undeliverable` with the flag; `undeliverable` WITHOUT the flag keeps the yes; never asked; no record = null, whatever the suppression list says; any case',
    $answers === ['ja' => MarketingRecords::YES, 'nein' => MarketingRecords::NO, 'liste' => MarketingRecords::NO, 'liste-alt' => MarketingRecords::NO, 'flag' => MarketingRecords::NO,
        'unzustellbar' => MarketingRecords::YES, 'gefragt-nicht' => MarketingRecords::NEVER_ASKED, 'gefragt-nein' => MarketingRecords::NO, 'ohne-record' => null, 'unbekannt' => null],
    json_encode($answers));
$refuse1  = $records->refuse('Nie@Marke.example', 'newsletter:' . str_repeat('9', 200), $now);
$refused  = $mrRow('nie@marke.example');
$refuse2  = $records->refuse('nie@marke.example', 'backend', new DateTimeImmutable('2027-01-01'));
$refusedS = $db->fetchAssociative("SELECT reason, unsubscribed FROM newsletter_suppression WHERE email = 'nie@marke.example'");
$refuse3  = [$records->refuse('fremd@marke.example', 'backend', $now), $records->refuse('fremd@marke.example', 'backend', $now)];
$refuse4  = $records->refuse('unzustellbar@marke.example', 'newsletter:4', $now);
$blockedS = $db->fetchAssociative("SELECT reason, unsubscribed FROM newsletter_suppression WHERE email = 'unzustellbar@marke.example'");
check('E17 refuse(): a `never_asked` record too becomes `unsubscribed` with time and origin (cut to 128), its suppression row written; a second «no» changes nothing and answers false; an address without a record gets the suppression row only, once; an `undeliverable` row keeps its reason, gets the flag, and the record the origin of the «no»',
    $refuse1 && $refused === ['state' => 'unsubscribed', 'unsubscribed_at' => '2026-12-04 10:00:00', 'refused_source' => 'newsletter:' . str_repeat('9', 117), 'updated_at' => '2026-12-04 10:00:00']
    && !$refuse2 && $mrRow('nie@marke.example') === $refused && $refusedS !== false && $refusedS['reason'] === 'unsubscribed' && (int) $refusedS['unsubscribed'] === 1
    && $records->answer('nie@marke.example') === MarketingRecords::NO
    && $refuse3 === [true, false] && $mrRow('fremd@marke.example') === false && $records->answer('fremd@marke.example') === null
    && $refuse4 && $mrRow('unzustellbar@marke.example')['refused_source'] === 'newsletter:4' && $blockedS !== false && $blockedS['reason'] === 'undeliverable' && (int) $blockedS['unsubscribed'] === 1
    && $records->answer('unzustellbar@marke.example') === MarketingRecords::NO,
    json_encode([$refuse1, $refused, $refuse2, $refusedS, $refuse3, $refuse4, $blockedS]));

// The project's fields of a record (stage 2): what a project may write, what stays when its list shrinks.
$write('project/shop/src/App/Config/marketingInterestsConfig.inc.php', "<?php return ['recipes' => 'Rezepte', 'events' => 'Anlässe', 'news' => 'Neuheiten'];");
$write('project/shop/src/App/Config/marketingDateLabelsConfig.inc.php', "<?php return ['birthday' => 'Geburtstag', 'customer-since' => 'Kunde seit'];");
$write('project/shop/src/App/Config/marketingPeriodicitiesConfig.inc.php', "<?php return ['monthly' => 'Monatlich', 'yearly' => 'Jährlich'];");
$em = $wireDi();
$mrRecord('felder@marke.example', NewsletterSubscriber::STATE_NEVER_ASKED);
$mrRecord('nachbar@marke.example', NewsletterSubscriber::STATE_ACTIVE);
$idOf     = static fn(string $email): int => (int) $db->fetchOne('SELECT id FROM newsletter_subscriber WHERE email = ?', [$email]);
$fieldsId = $idOf('felder@marke.example');
$nextId   = $idOf('nachbar@marke.example');
$day      = static fn(string $d): DateTimeImmutable => new DateTimeImmutable($d);
$plain    = static function (MarketingRecords $r, int $id): array {
    $f = $r->fields($id);
    return [$f['periodicity'], array_map(static fn(DateTimeImmutable $d): string => $d->format('Y-m-d H:i:s'), $f['dates']), $f['interests']];
};
$rowsOf   = static fn(int $id): array => [$db->fetchAllKeyValue('SELECT label_key, id FROM newsletter_subscriber_date WHERE subscriber_id = ? ORDER BY label_key', [$id]),
    $db->fetchAllKeyValue('SELECT interest_key, id FROM newsletter_subscriber_interest WHERE subscriber_id = ? ORDER BY interest_key', [$id]),
    $db->fetchAssociative('SELECT state, periodicity, updated_at FROM newsletter_subscriber WHERE id = ?', [$id])];
$records  = MarketingRecords::create();
$emptyF   = $records->fields($fieldsId);
$records->setFields($nextId, 'yearly', ['birthday' => $day('1990-01-02')], ['events'], $now);
$nextRows = $rowsOf($nextId);
$records->setFields($fieldsId, 'monthly', ['customer-since' => $day('2020-05-06 23:59:59'), 'birthday' => $day('1980-02-29')], ['recipes', 'events', 'recipes'], $day('2026-12-05 08:00:00'));
$firstF   = $plain($records, $fieldsId);
$firstR   = $rowsOf($fieldsId);
$dateRow  = $em->getRepository(NewsletterSubscriberDate::class)->findOneBy(['subscriberId' => $fieldsId, 'labelKey' => 'birthday']);
$interestRow = $em->getRepository(NewsletterSubscriberInterest::class)->findOneBy(['subscriberId' => $fieldsId, 'interestKey' => 'recipes']);
check('E18 a new record has no fields; setFields() → fields(): periodicity, one day per label (the time of day dropped), each interest once although passed twice; `updated_at` moves, the answer does not; the entities read the rows',
    $emptyF === ['periodicity' => '', 'dates' => [], 'interests' => []]
    && $firstF === ['monthly', ['birthday' => '1980-02-29 00:00:00', 'customer-since' => '2020-05-06 00:00:00'], ['events', 'recipes']]
    && $firstR[2] === ['state' => 'never_asked', 'periodicity' => 'monthly', 'updated_at' => '2026-12-05 08:00:00']
    && $em->getRepository(NewsletterSubscriber::class)->find($fieldsId)->getPeriodicity() === 'monthly'
    && $dateRow instanceof NewsletterSubscriberDate && $dateRow->getDate() == $day('1980-02-29') && $dateRow->getLabelKey() === 'birthday' && $dateRow->getSubscriberId() === $fieldsId
    && $interestRow instanceof NewsletterSubscriberInterest && $interestRow->getInterestKey() === 'recipes' && $interestRow->getSubscriberId() === $fieldsId,
    json_encode([$firstF, $firstR]));
$records->setFields($fieldsId, 'monthly', ['birthday' => $day('1980-02-29'), 'customer-since' => $day('2020-05-06')], ['events', 'recipes'], $day('2026-12-06 08:00:00'));
$sameR    = $rowsOf($fieldsId);
$records->setFields($fieldsId, '', ['birthday' => $day('1981-03-01')], ['recipes', 'news'], $day('2026-12-07 08:00:00'));
$secondF  = $plain($records, $fieldsId);
$secondR  = $rowsOf($fieldsId);
check('E19 the same fields again write nothing (`updated_at` stays); other ones REPLACE: a label and an interest left out go, a changed day keeps its row, periodicity \'\' is always allowed; the neighbour record is untouched',
    $sameR === $firstR && $secondF === ['', ['birthday' => '1981-03-01 00:00:00'], ['news', 'recipes']]
    && $secondR[0] === ['birthday' => $firstR[0]['birthday']] && $secondR[1]['recipes'] === $firstR[1]['recipes'] && $secondR[2]['updated_at'] === '2026-12-07 08:00:00'
    && $rowsOf($nextId) === $nextRows, json_encode([$sameR, $secondF, $secondR]));
$refused = [];
foreach ([
    'periodicity' => ['daily', [], []],
    'date label'  => ['monthly', ['wedding' => $day('2000-01-01')], []],
    'interest'    => ['monthly', ['birthday' => $day('2000-01-01')], ['recipes', 'cars']],
    'case'        => ['Monthly', [], []],
    'string date' => ['', ['birthday' => '2000-01-01'], []],
    'number key'  => ['', [$day('2000-01-01')], []],
    'year'        => ['', ['birthday' => $day('2000-01-01')->setDate(12026, 1, 1)], []],
    'no list'     => ['', [], ['recipes' => 'on']],
    'no string'   => ['', [], [['recipes']]],
    'empty key'   => ['', [], ['']],
] as $case => [$p, $d, $i]) {
    $refused[$case] = caught(fn() => $records->setFields($fieldsId, $p, $d, $i, $now), \InvalidArgumentException::class) !== null && $rowsOf($fieldsId) === $secondR;
}
$ghost = caught(fn() => $records->setFields(999999, '', [], [], $now), \OutOfBoundsException::class) !== null && caught(fn() => $records->fields(999999), \OutOfBoundsException::class) !== null
    && caught(fn() => $records->setFields(999999, '', ['birthday' => $day('2000-01-01')], ['recipes'], $now), \OutOfBoundsException::class) !== null && $rowsOf(999999) === [[], [], false];
check('E20 refused with NOTHING written: a periodicity, a date label, an interest that is not in its list (another case too), a date that is a string or has no label or a year over 9999, interests that are no list of strings; a record that does not exist — no orphan row',
    array_filter($refused) === $refused && count($refused) === 10 && $ghost, json_encode([$refused, $ghost]));
// The project takes keys off its lists: what is stored stays readable and may be passed again as it is.
$records->setFields($fieldsId, 'monthly', ['birthday' => $day('1981-03-01'), 'customer-since' => $day('2020-05-06')], ['recipes', 'news'], $now);
$shrunk = new MarketingRecords($em, QueuedMails::create(), new MarketingLists(['events' => 'Anlässe'], ['customer-since' => 'Kunde seit'], ['yearly' => 'Jährlich']));
$shrunkF = $plain($shrunk, $fieldsId);
$shrunk->setFields($fieldsId, 'monthly', ['birthday' => $day('1981-03-01'), 'customer-since' => $day('2021-01-01')], ['recipes', 'news', 'events'], $now);
$keptF   = $plain($shrunk, $fieldsId);
$keptR   = $rowsOf($fieldsId);
$leftMoved = caught(fn() => $shrunk->setFields($fieldsId, 'monthly', ['birthday' => $day('1981-03-02')], [], $now), \InvalidArgumentException::class) !== null && $rowsOf($fieldsId) === $keptR;
$shrunk->setFields($fieldsId, 'yearly', [], ['news'], $now);
$leftGone  = $plain($shrunk, $fieldsId);
$leftBack  = [caught(fn() => $shrunk->setFields($fieldsId, 'monthly', [], [], $now), \InvalidArgumentException::class) !== null,
    caught(fn() => $shrunk->setFields($fieldsId, '', ['birthday' => $day('1981-03-01')], [], $now), \InvalidArgumentException::class) !== null,
    caught(fn() => $shrunk->setFields($fieldsId, '', [], ['recipes'], $now), \InvalidArgumentException::class) !== null];
check('E21 a stored key that left its list: fields() still names it; passed again unchanged it stays, beside new keys of the list; its day cannot be changed; left out it goes, and cannot be set again — periodicity, date and interest alike',
    $shrunkF === ['monthly', ['birthday' => '1981-03-01 00:00:00', 'customer-since' => '2020-05-06 00:00:00'], ['news', 'recipes']]
    && $keptF === ['monthly', ['birthday' => '1981-03-01 00:00:00', 'customer-since' => '2021-01-01 00:00:00'], ['events', 'news', 'recipes']]
    && $leftMoved && $leftGone === ['yearly', [], ['news']] && $leftBack === [true, true, true],
    json_encode([$shrunkF, $keptF, $leftMoved, $leftGone, $leftBack]));
// One unit of work: a statement that fails takes the ones before it back; and the record's row is held until the end.
$beforeFail = $rowsOf($fieldsId);
$db->executeStatement("ALTER TABLE newsletter_subscriber_interest ADD CONSTRAINT harness_refuse CHECK (interest_key <> 'events' OR subscriber_id <> {$fieldsId})");
$failed = caught(fn() => $records->setFields($fieldsId, 'monthly', ['birthday' => $day('1999-09-09')], ['news', 'events'], $now), \Doctrine\DBAL\Exception::class) !== null;
$db->executeStatement('ALTER TABLE newsletter_subscriber_interest DROP CONSTRAINT harness_refuse');
check('E22 one unit of work: the dates are written, the interests fail — the dates are taken back, periodicity and `updated_at` stay',
    $failed && $rowsOf($fieldsId) === $beforeFail, json_encode([$failed, $beforeFail, $rowsOf($fieldsId)]));
$db->executeStatement('SET innodb_lock_wait_timeout = 1');
$heldOwn = $heldNext = null;
$em->getTransaction(NewsletterSubscriber::class)->run(function () use ($records, $fieldsId, $nextId, $now, $db, &$heldOwn, &$heldNext): void {
    $records->setFields($fieldsId, 'yearly', [], ['news'], $now);   // unchanged: only the lock
    $heldOwn  = caught(fn() => $db->executeStatement("UPDATE newsletter_subscriber SET periodicity = 'x' WHERE id = ?", [$fieldsId]), \Doctrine\DBAL\Exception\LockWaitTimeoutException::class) !== null;
    $heldNext = caught(fn() => $db->executeStatement("UPDATE newsletter_subscriber SET periodicity = 'yearly' WHERE id = ?", [$nextId]), \Throwable::class) === null;
});
$db->executeStatement('SET innodb_lock_wait_timeout = DEFAULT');
check('E23 setFields() holds the record\'s row until its unit of work ends — a second writer of the same record waits, one of another record does not',
    $heldOwn === true && $heldNext === true, json_encode([$heldOwn, $heldNext]));
$write('project/shop/src/App/Config/marketingInterestsConfig.inc.php', "<?php return ['Bad_Key' => 'x'];");
$em = $wireDi();
check('E24 a broken list of the project stops setFields() only: fields(), answer() and a «no» still work',
    caught(fn() => MarketingRecords::create()->setFields($fieldsId, '', [], [], $now), \RuntimeException::class) !== null
    && MarketingRecords::create()->fields($fieldsId)['periodicity'] === 'yearly' && MarketingRecords::create()->refuse('felder@marke.example', 'backend', $now)
    && MarketingRecords::create()->answer('felder@marke.example') === MarketingRecords::NO && $rowsOf($fieldsId)[1] !== []);
foreach (['Interests', 'DateLabels', 'Periodicities'] as $listFile) { @unlink($shop . "/src/App/Config/marketing{$listFile}Config.inc.php"); }
$db->executeStatement('DELETE FROM newsletter_subscriber_date');
$db->executeStatement('DELETE FROM newsletter_subscriber_interest');
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@marke.example'");
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email LIKE '%@marke.example'");
$em = $wireDi();

// ── F. the built-in source ───────────────────────────────────────────────

echo "F. The one list `subscribers` = «Marketing-Datensätze» (through the registry, as the freeze will call it)\n";
$db->executeStatement("UPDATE newsletter_subscriber SET first_name = 'Anna' WHERE email = 'anna@example.ch'");
$candidates = iterator_to_array(RecipientSources::fromModules(DI::getModuleManager())->get('subscribers')->recipients([]), false);
check('F1 EVERY record in id order, whatever it answered — the unsubscribed dora too: the gate leaves her out of advertising with the reason, a notice reaches her',
    array_map(fn(RecipientCandidate $c) => $c->email, $candidates) === ['anna@example.ch', 'carla@example.ch', 'dora@example.ch', 'emil@example.ch'],
    json_encode(array_map(fn(RecipientCandidate $c) => $c->email, $candidates)));
check('F2 a candidate carries name and language, reference \'\', no excluded reason, no basis; `{vorname}` = the record\'s first name (may be empty); `{briefanrede}` = the record\'s own, else the greeting of his language (none: the installation\'s) — never empty',
    $candidates[0]->name === 'Anna Muster' && $candidates[0]->language === 'de' && $candidates[3]->language === 'fr' && $candidates[0]->basis === null
    && $candidates[0]->reference === '' && $candidates[0]->excludedReason === null
    && array_map(fn(RecipientCandidate $c) => $c->values, $candidates) === [['vorname' => 'Anna', 'briefanrede' => 'Liebe Anna'], ['vorname' => '', 'briefanrede' => 'Guten Tag'], ['vorname' => '', 'briefanrede' => 'Guten Tag'], ['vorname' => '', 'briefanrede' => 'Bonjour']],
    json_encode(array_map(fn(RecipientCandidate $c) => $c->values, $candidates), JSON_UNESCAPED_UNICODE));
check('F3 the suppressed address (carla, undeliverable) is still yielded — suppression is applied at the freeze, for every source alike (decision 13)',
    ($candidates[1]->email ?? '') === 'carla@example.ch' && $candidates[1]->excludedReason === null);
check('F4 recipients() is lazy (a generator) and asks no session or request', RecipientSources::fromModules(DI::getModuleManager())->get('subscribers')->recipients([]) instanceof \Generator
    && !preg_match('/getRequest|getAuthService|\$_SESSION|\$_SERVER/', (string) file_get_contents($package . '/src/Source/SubscriberSource.php')));

// ── G. preview and test mail ─────────────────────────────────────────────

echo "G. Preview = queued body; the test mail and its test row (stage 2)\n";
$gNow = new DateTimeImmutable('2026-12-05 10:00:00');
$gl   = new Newsletter('Woche 50', 'liste', NewsletterView::BASIS_OPT_IN, 'max.muster', $gNow);
$gl->setContent('Hallo {vorname}', 'Neu für {name}', $content, 'max.muster', $gNow);
$gl->setSender(3, 'Max Muster', 'max.muster@muster.ch', 'max.muster', $gNow);
$em->persist($gl);
$em->flush();
$glId   = (int) $gl->getId();
$frozen = new NewsletterRecipient($glId, new RecipientCandidate('anna@example.ch', 'Anna <Muster>', 'de', 'k:1', ['vorname' => 'Anna & Co', 'briefanrede' => 'Liebe Anna']), $gNow);
$em->persist($frozen);
$em->flush();
$queued  = $renderer->render($gl, $frozen->view());
$preview = (new DraftMails($renderer, $em))->preview($gl, $frozen->view());
$unfill  = static fn(string $html): string => (string) preg_replace('~<p style="margin:0 0 24px;"><img src="data:[^"]+"[^>]*></p>~', '<p data-z77-inline="logo" style="margin:0 0 24px;"></p>', $html);
check('G1 PREVIEW = QUEUED BODY (criterion 3): for a frozen row the preview\'s HTML is the queued HTML byte for byte once the logo slot is emptied again; text, subject and List-Unsubscribe identical',
    $unfill($preview->html) === $queued->html && $preview->html !== $queued->html && $preview->text === $queued->text
    && $preview->subject === $queued->subject && $preview->listUnsubscribe === $queued->listUnsubscribe);
check('G2 … and it carries the row\'s REAL link token (a re-send carries the same link)',
    str_contains($queued->html, '/bestellung/' . $gl->tokens()->token((int) $frozen->getId(), 'link') . '"'));

$spy    = new HarnessTransport();
$mailer = new Mailer($spy, 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class]));
$drafts = new DraftMails($renderer, $em, $mailer);
$row    = $drafts->sendTest($gl, '  test@muster.ch ', null, $gNow, new SenderIdentity('Eva Test', 'eva.test@muster.ch'));
$data   = $spy->sent[0]['data'] ?? '';
$head   = (string) substr($data, 0, (int) strpos($data, "\r\n\r\n"));
$headers = iconv_mime_decode_headers($head, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: [];
$body   = quoted_printable_decode(str_replace("=\r\n", '', $data));
$tTok   = $gl->tokens()->token($row->id, RecipientTokens::PURPOSE_TEST);
check('G3 the test mail goes out AT ONCE through the Mailer (not the outbox) to the edited address, the subject prefixed «[Test] », signed by the identity handed in («Senden als» of the one who tests, NEWSLETTER-SENDER-001) — not the newsletter\'s stored one; the From ADDRESS stays the account\'s',
    count($spy->sent) === 1 && $spy->sent[0]['recipients'] === ['test@muster.ch'] && ($headers['Subject'] ?? '') === '[Test] Hallo Anna & Co'
    && str_contains((string) ($headers['From'] ?? ''), 'Eva Test') && str_contains((string) ($headers['From'] ?? ''), 'no-reply@newsletter.example')
    && str_contains((string) ($headers['Reply-To'] ?? ''), 'eva.test@muster.ch') && !str_contains($head, 'Max Muster') && !str_contains($head, 'max.muster@muster.ch')
    && preg_match('/^use .*Outbox/m', (string) file_get_contents($package . '/src/Mail/DraftMails.php')) !== 1,
    json_encode($headers, JSON_UNESCAPED_UNICODE));
check('G4 its links carry `test` tokens of the TEST ROW (the recipient link, the unsubscribe link, List-Unsubscribe) — no `link` / `unsubscribe` token of it; the logo embedded by the Mailer',
    substr_count($body, $tTok) >= 4 && !str_contains($body, $gl->tokens()->token($row->id, 'link')) && !str_contains($body, $gl->tokens()->token($row->id, 'unsubscribe'))
    && str_contains((string) ($headers['List-Unsubscribe'] ?? ''), '/abmelden/bestaetigen/' . $tTok) && str_contains($data, 'multipart/related') && str_contains($body, 'src="cid:logo.'),
    (string) substr_count($body, $tTok));
$testRow = $db->fetchAssociative('SELECT * FROM newsletter_recipient WHERE id = ?', [$row->id]);
check('G5 the test row: state `test`, the CANDIDATE\'s e-mail, name, language, reference and values (the first included one), the test address only as `test_to`',
    $row->state === 'test' && $row->id > 0 && $row->newsletterId === $glId && ($testRow['state'] ?? '') === 'test' && ($testRow['email'] ?? '') === 'anna@example.ch'
    && ($testRow['reference'] ?? '') === 'k:1' && ($testRow['name'] ?? '') === 'Anna <Muster>' && ($testRow['language'] ?? '') === 'de'
    && json_decode((string) ($testRow['placeholder_values'] ?? ''), true) === ['vorname' => 'Anna & Co', 'briefanrede' => 'Liebe Anna']
    && ($testRow['test_to'] ?? '') === 'test@muster.ch' && ($testRow['outbox_source'] ?? 'x') === '', json_encode($testRow, JSON_UNESCAPED_UNICODE));
check('G6 its token resolves like any other row\'s (stage 4): the id in the token is the test row, the MAC matches purpose `test` only',
    RecipientTokens::recipientId($tTok) === $row->id && $gl->tokens()->matches($tTok, 'test') && !$gl->tokens()->matches($tTok, 'link'));
/** @var NewsletterRecipientRepository $recipientRows */
$recipientRows = $em->getRepository(NewsletterRecipient::class);
check('G7 the test row is never counted and never listed: countOf() / ofNewsletter() see the frozen row only — and the frozen row of the SAME candidate stands beside it (no unique-key collision at the freeze)',
    $recipientRows->countOf($glId) === 1 && array_map(fn(NewsletterRecipient $r) => $r->getId(), $recipientRows->ofNewsletter($glId)) === [$frozen->getId()]
    && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND email = 'anna@example.ch' AND reference = 'k:1'", [$glId]) === 2);
$again = $drafts->sendTest($gl, 'test@muster.ch', null, $gNow);
$other = $drafts->sendTest($gl, 'chef@muster.ch', $bertKey, $gNow);
check('G8 a second test mail to the same address REUSES its row (same id, same link); another address gets its own row; «Mail anzeigen für» another candidate (bert, by his key)',
    $again->id === $row->id && $other->id !== $row->id && $other->email === 'bert@example.ch' && $other->reference === 'k:2'
    && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND state = 'test'", [$glId]) === 2 && count($spy->sent) === 3
    && str_contains(quoted_printable_decode(str_replace("=\r\n", '', $spy->sent[1]['data'])), $tTok));
$gOldLog    = ini_set('error_log', $base . '/test-mail-refused.log');   // a failed test mail logs (G15)
$sentBefore = count($spy->sent);
$rowsBefore = (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient');
$noBaseDrafts = new DraftMails($noBase, $em, $mailer);
check('G9 refused before anything is sent: a bad address (no row written); a mail that cannot be rendered («nicht versendbar», nothing sent)',
    caught(fn() => $drafts->sendTest($gl, 'kein-mail', null, $gNow), \InvalidArgumentException::class) !== null
    && (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient') === $rowsBefore
    && caught(fn() => $noBaseDrafts->sendTest($gl, 'test@muster.ch', null, $gNow), RecipientNotSendable::class) !== null
    && count($spy->sent) === $sentBefore);
$bareNl = new Newsletter('Ohne Inhalt', 'leer', NewsletterView::BASIS_SERVICE, 'max.muster', $gNow);
$em->persist($bareNl);
$em->flush();
$bareRows = (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient');
$bareE    = caught(fn() => $drafts->sendTest($bareNl, 'test@muster.ch', null, $gNow), \InvalidArgumentException::class);
check('G9b the STORED state goes out (owner 2026-12-08, the server net behind the locked «Testmail …»): no subject and no block refused with the send check\'s sentences — no row written, nothing sent',
    $bareE?->getMessage() === ContentCheck::NO_SUBJECT . ' ' . ContentCheck::NO_CONTENT
    && (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient') === $bareRows && count($spy->sent) === $sentBefore,
    (string) $bareE?->getMessage());
$emptyNl = new Newsletter('Leer', 'leer', NewsletterView::BASIS_SERVICE, 'max.muster', $gNow);
$emptyNl->setContent('Lieferung', '', [['type' => 'heading', 'text' => 'Hallo {name}']], 'max.muster', $gNow);
$em->persist($emptyNl);
$em->flush();
$self = $drafts->sendTest($emptyNl, 'test@muster.ch', null, $gNow);
check('G10 an empty live list: the test address itself is the candidate (a test mail is always possible); a newsletter not stored yet is refused',
    $self->email === 'test@muster.ch' && $self->state === 'test' && $self->reference === ''
    && caught(fn() => $drafts->sendTest(new Newsletter('x', 'leer', 'service', 'x', $gNow), 'test@muster.ch'), \InvalidArgumentException::class) !== null);
check('G11 a frozen row is never changed by a test mail: refreshTest() on it throws; forTest() needs a test address',
    caught(fn() => $frozen->refreshTest(new RecipientCandidate('anna@example.ch')), \LogicException::class) !== null
    && caught(fn() => NewsletterRecipient::forTest($glId, new RecipientCandidate('a@example.ch'), ' ', $gNow), \InvalidArgumentException::class) !== null);
// What became of it (NEWSLETTER-TEST-RESULT-001).
$testLog   = $base . '/test-mail.log';
ini_set('error_log', $testLog);
$gAt       = static fn(int $hour): DateTimeImmutable => new DateTimeImmutable(sprintf('2026-12-06 %02d:15:00', $hour));
$lastOf    = static function (int $id) use ($recipientRows): array {
    $t = $recipientRows->lastTest($id);
    return $t === null ? [] : [$t['to'], $t['result'], $t['reason'], $t['testedAt']?->format('Y-m-d H:i')];
};
$whileSending = null;
$spy->before  = static function () use (&$whileSending, $db, $row): void {
    $whileSending = $db->fetchAssociative('SELECT test_result, reason, tested_at FROM newsletter_recipient WHERE id = ?', [$row->id]);
};
$drafts->sendTest($gl, 'test@muster.ch', null, $gAt(8));
$spy->before = null;
check('G13 a test mail that went out: its row says `sent` with the time; WHILE it goes out the stored row says «not known» (a request that dies there never reads as sent), although it was used before',
    $whileSending === ['test_result' => '', 'reason' => '', 'tested_at' => '2026-12-06 08:15:00'] && $lastOf($glId) === ['test@muster.ch', 'sent', '', '2026-12-06 08:15'], json_encode([$whileSending, $lastOf($glId)]));
check('G13a … and nothing is logged for it', !is_file($testLog) || trim((string) file_get_contents($testLog)) === '', (string) @file_get_contents($testLog));
$sentSoFar   = count($spy->sent);
$spy->before = static function (): void { throw new \RuntimeException("SMTP: 550 <test@muster.ch>: unbekannt\r\nkontakt@host.example \xE4"); };
$refusedE    = caught(fn() => $drafts->sendTest($gl, 'test@muster.ch', null, $gAt(9)), \RuntimeException::class);
$spy->before = null;
$refusedLog  = (string) @file_get_contents($testLog);
check('G14 the mail server refuses: the exception reaches the dialog as before; the SAME row says `failed` with the reason (bytes that are no UTF-8 do not stop it), never sent',
    $refusedE !== null && count($spy->sent) === $sentSoFar && $lastOf($glId)[1] === 'failed' && str_contains($lastOf($glId)[2], 'SMTP: 550') && $lastOf($glId)[3] === '2026-12-06 09:15'
    && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE id = ? AND test_result = 'failed' AND state = 'test'", [$row->id]) === 1, json_encode($lastOf($glId)));
check('G15 … and ONE log line names the newsletter and the reason — no e-mail address in it',
    substr_count($refusedLog, 'DraftMails: the test mail of newsletter ' . $glId . ' was not sent') === 1 && str_contains($refusedLog, 'SMTP: 550') && !str_contains($refusedLog, '@'), $refusedLog);
$unrendered = caught(fn() => $noBaseDrafts->sendTest($gl, 'test@muster.ch', null, $gAt(10)), RecipientNotSendable::class);
check('G15a a mail that cannot be rendered is kept the same way: `failed` with «nicht versendbar: …»',
    $unrendered !== null && array_slice($lastOf($glId), 0, 3) === ['test@muster.ch', 'failed', $unrendered->getMessage()], json_encode($lastOf($glId), JSON_UNESCAPED_UNICODE));
$diskDir    = $base . '/outbox-test';
$diskDrafts = new DraftMails($renderer, $em, new Mailer(new FileTransport($diskDir), 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class])));
$diskDrafts->sendTest($gl, 'chef@muster.ch', null, $gAt(11));
check('G16 transport `file`: nothing left the machine, so the row says `file`, not `sent`; the Mailer itself answers it (writesToDisk()), the last test mail is the newest of all addresses',
    $diskDrafts->writesToDisk() && !$drafts->writesToDisk() && count(glob($diskDir . '/*.eml') ?: []) === 1 && $lastOf($glId) === ['chef@muster.ch', 'file', '', '2026-12-06 11:15'], json_encode($lastOf($glId)));
ini_set('error_log', (string) $gOldLog);
$legacyNl = new Newsletter('Vor dem Ergebnis', 'leer', NewsletterView::BASIS_SERVICE, 'max.muster', $gNow);
$em->persist($legacyNl);
$em->flush();
$noTestYet = $recipientRows->lastTest((int) $legacyNl->getId());
$em->persist(NewsletterRecipient::forTest((int) $legacyNl->getId(), new RecipientCandidate('a@example.ch'), 'alt@muster.ch', $gNow));
$em->flush();
check('G17 no test mail yet → null; a test row from before the columns → its address, no time, result «not known»; a frozen row never takes a result',
    $noTestYet === null && $lastOf((int) $legacyNl->getId()) === ['alt@muster.ch', '', '', null]
    && caught(fn() => $frozen->startTest($gNow), \LogicException::class) !== null && caught(fn() => $frozen->endTest('sent'), \LogicException::class) !== null, json_encode($lastOf((int) $legacyNl->getId())));
check('G12 content is frozen from `scheduled` on: setContent() / setSourceParameters() on a newsletter that is no draft throw',
    (function () use ($gl, $gNow): bool {
        $state = new \ReflectionProperty($gl, 'state');
        $state->setValue($gl, 'scheduled');
        $ok = caught(fn() => $gl->setContent('x', '', [], 'x', $gNow), \LogicException::class) !== null
            && caught(fn() => $gl->setSourceParameters([], 'x', $gNow), \LogicException::class) !== null;
        $state->setValue($gl, 'draft');
        return $ok;
    })());

// ── I. image derivation ──────────────────────────────────────────────────

echo "I. Content photos: derived once per newsletter into the module's public DMS partition (ADR-062 decision 11)\n";
// The DMS on the throwaway installation: the drive root, a public folder «Fotos» and a protected «Intern».
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => [], 'dms' => []],
], true) . ';');
$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$override, $package]],
        'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$shop]],
        'Z77\\Module\\Dms\\'        => ['sourcePaths' => [$root . '/packages/module-dms']],
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$folder = static fn(int $id, ?int $parent, string $name, ?string $mode = null, array $extra = []): array
    => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => $mode, 'sort_key' => $id, 'parent_id' => $parent];
$write('data/documents/folders.json', (string) json_encode([
    $folder(1, null, 'Drive', null, ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'Fotos', 'public'),
    $folder(3, 1, 'Intern'),
], JSON_PRETTY_PRINT));
$rm($base . '/var/cache');
$em = $wireDi();
$dms   = \Z77\Module\Dms\Services\DocumentService::create();
$save  = static fn(string $bytes, string $name, string $mime, int $folderId) => (int) $dms->saveGenerated($bytes, new \Z77\Module\Dms\Services\SaveRequest(
    originalName: $name, mimeType: $mime, folderId: $folderId, showOriginal: true))->getId();
$wide  = $save(TestPng::bytes(1600, 400), 'Sommerfest.png', 'image/png', 2);
$small = $save(TestPng::bytes(300, 200), 'Klein.png', 'image/png', 2);
$secret = $save(TestPng::bytes(800, 600), 'Intern.png', 'image/png', 3);
$pdfId = $save("%PDF-1.4\n" . str_repeat('x', 50), 'Bericht.pdf', 'application/pdf', 2);
$images = new DmsImages($baseUrl);
$photo  = $images->image($glId, $wide);
check('I1 a picked public photo becomes a REMOTE mail image on CANONICAL_BASE_URL: /media of the partition «newsletter», with the ?v= token, at most 1200 px wide (1600 × 400 → 1200 × 300)',
    $photo instanceof MailImage && str_starts_with($photo->url, 'https://newsletter.example/media/newsletter/') && preg_match('~\?v=[0-9a-f]{8}$~', $photo->url) === 1
    && $photo->width === 1200 && $photo->height === 300, $photo?->url ?? 'null');
$drive   = $dms->findModule(DmsImages::KEY);
$derived = $drive !== null ? $dms->listByFolder((int) $drive->folder('Newsletter ' . $glId)->getId()) : [];
$derivedBytes = $derived !== [] ? $drive->read((int) $derived[0]->getId()) : null;
check('I2 the derived file: ONE document in the newsletter\'s folder of the module partition, named by the picked id (no recipient in the name or URL), re-encoded at 1200 × 300',
    count($derived) === 1 && $derived[0]->getOriginalName() === 'bild-' . $wide . '.png' && is_string($derivedBytes)
    && (getimagesizefromstring($derivedBytes) ?: [0, 0])[0] === 1200 && (getimagesizefromstring($derivedBytes) ?: [0, 0])[1] === 300
    && !str_contains($photo->url, 'anna') && !str_contains((string) strtok($photo->url, '?'), (string) $row->id),
    json_encode(['count' => count($derived), 'name' => ($derived[0] ?? null)?->getOriginalName(), 'size' => is_string($derivedBytes) ? array_slice(getimagesizefromstring($derivedBytes) ?: [], 0, 2) : null, 'url' => $photo->url, 'row' => $row->id]));
check('I3 the partition was made public when it was created (ensurePublic once) — the derived file is publicly delivered',
    $drive !== null && $dms->effectiveFolderDeliveryMode($drive->root()) === 'public' && $dms->isPubliclyDelivered($derived[0]));
$again = (new DmsImages($baseUrl))->image($glId, $wide);
check('I4 derived ONCE per newsletter: a new process (a new DmsImages) finds the file again — the same URL, still one document',
    $again instanceof MailImage && $again->url === $photo->url && count($dms->listByFolder((int) $drive->folder('Newsletter ' . $glId)->getId())) === 1);
$original = $dms->get($wide);
$original->setDeliveryMode('protected');
DI::getUnifiedEntityManager()->persist($original);
DI::getUnifiedEntityManager()->flush();
$afterProtect = (new DmsImages($baseUrl))->image($glId, $wide);
$original->setDeliveryMode(null);
DI::getUnifiedEntityManager()->persist($original);
DI::getUnifiedEntityManager()->flush();
check('I4b … whatever became of the original since: protected after the derivation, the newsletter keeps its derived photo (every recipient sees the same one)',
    $afterProtect instanceof MailImage && $afterProtect->url === $photo->url);
$otherPhoto = $images->image((int) $emptyNl->getId(), $wide);
check('I5 another newsletter derives its own copy (its own folder)', $otherPhoto instanceof MailImage && $otherPhoto->url !== $photo->url
    && str_contains($otherPhoto->url, '/newsletter-' . $emptyNl->getId() . '/'), $otherPhoto?->url ?? 'null');
$smallPhoto = $images->image($glId, $small);
check('I6 a photo narrower than 1200 px keeps its size (300 × 200) — never upscaled', $smallPhoto instanceof MailImage && $smallPhoto->width === 300 && $smallPhoto->height === 200);
check('I7 refused — no copy into the public partition: a protected photo, a PDF, an unknown id; each with a German reason for the send dialog',
    $images->image($glId, $secret) === null && str_contains((string) $images->refusal($secret), 'nicht öffentlich ausgeliefert')
    && $images->image($glId, $pdfId) === null && str_contains((string) $images->refusal($pdfId), 'ist kein Bild')
    && $images->image($glId, 999999) === null && str_contains((string) $images->refusal(999999), 'gibt es nicht')
    && $images->refusal($wide) === null && count($dms->listByFolder((int) $drive->folder('Newsletter ' . $glId)->getId())) === 2);
$dmsRenderer = new NewsletterRenderer(MailEnvironment::fromModules(DI::getModuleManager(), $baseUrl));
$gl->setContent('Bild', '', [['type' => 'image', 'document' => $wide, 'alt' => 'Sommerfest']], 'max.muster', $gNow);
$withPhoto = $dmsRenderer->render($gl, $frozen->view());
check('I8 through the pipeline with the installation\'s image source: the image block shows the derived file at the column width (536 × 134), alt and size set',
    str_contains($withPhoto->html, '<img src="' . htmlspecialchars($photo->url) . '" width="536" height="134" alt="Sommerfest"'), $withPhoto->html);

// ── stage 3: the set-up of the sending sections ──────────────────────────

// The installation gains module-mailing (the outbox and its migration into the same schema); the
// project module registers the stage-3 sources, a block that refuses one recipient, two listeners.
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => [], 'dms' => [], 'mailing' => []],
], true) . ';');
$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$override, $package]],
        'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$shop]],
        'Z77\\Module\\Dms\\'        => ['sourcePaths' => [$root . '/packages/module-dms']],
        'Z77\\Module\\Mailing\\'    => ['sourcePaths' => [$root . '/packages/module-mailing']],
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['liste' => \\HarnessListSource::class, 'kaputt' => \\HarnessFailingSource::class, 'leer' => \\HarnessEmptySource::class,"
    . " 'send' => \\HarnessSendSource::class, 'dienst' => \\HarnessServiceSource::class, 'param' => \\HarnessParamSource::class];");
$write('project/shop/src/App/Config/newsletterBlocksConfig.inc.php', "<?php return [\\HarnessBrokenBlock::class, \\HarnessOrderBlock::class, \\HarnessPickyBlock::class];");
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessThrowingListener::class, \\HarnessEventLog::class];");
$rm($base . '/var/cache');
$em = $wireDi();
[$code, $out] = $run(['command' => 'migrate']);
$errorLog = $base . '/php-error.log';
ini_set('log_errors', '1');
ini_set('error_log', $errorLog);
HarnessEventLog::$committedRows = static fn(int $id): int => (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND state <> 'test'", [$id]);

$prod      = new MailDoor('https://newsletter.example', null, false);   // the CLI: the cron process
$okSetup   = new MailSetup(true, 'no-reply@newsletter.example');
$batch3    = new OutboxSettings(batchSize: 3);
$heartbeat = static fn(): ?array => ['at' => date(DATE_ATOM)];
/** The sending service the harness drives — doubles where the installation would read its files. */
$mk = static function (array $o = []) use ($prod, $okSetup, $batch3, $heartbeat, $baseUrl): NewsletterSending {
    $em       = DI::getUnifiedEntityManager();
    $setup    = $o['setup'] ?? $okSetup;
    $settings = $o['settings'] ?? $batch3;
    $drafts   = new DraftMails(new NewsletterRenderer(MailEnvironment::fromModules(DI::getModuleManager(), $baseUrl, new HarnessImages())), $em, $o['mailer'] ?? null, null, new Exclusions($em), $setup, $o['records'] ?? null);
    $check    = new SendCheck($drafts, $setup, $o['door'] ?? $prod, $settings, $o['lastPass'] ?? $heartbeat, $o['jobOn'] ?? static fn(): bool => true, $o['clock'] ?? null);

    return new NewsletterSending($em, $check, new OutboxService($em, null, null, new JobQueue($em), $prod), $settings, NewsletterListeners::fromModules(DI::getModuleManager()), new Exclusions($em));
};
$mkNl = static function (string $title, string $source, string $basis, ?array $blocks = null): Newsletter {
    $em  = DI::getUnifiedEntityManager();
    $now = new DateTimeImmutable();
    $n   = new Newsletter($title, $source, $basis, 'max.muster', $now);
    $n->setContent('Woche 51 für {name}', '', $blocks ?? [['type' => 'heading', 'text' => 'Hallo {name}'], ['type' => 'picky']], 'max.muster', $now);
    $em->persist($n);
    $em->flush();
    return $n;
};
$cand    = static fn(string $email, string $name = '', string $ref = '', ?string $excluded = null): RecipientCandidate => new RecipientCandidate($email, $name, 'de', $ref, [], $excluded);
/** A marketing record as it stands in the table (ADR-063: without one no newsletter mail goes out); an address that has one keeps it. */
$record  = static fn(string $email, string $state = NewsletterSubscriber::STATE_ACTIVE): int => (int) $db->executeStatement(
    "INSERT IGNORE INTO newsletter_subscriber (email, name, language, state, consent_source, created_at, created_by, updated_at) VALUES (?, '', '', ?, 'Harness', NOW(), 'harness', NOW())", [mb_strtolower(trim($email)), $state]);
/** The candidates of a source, each address with a recorded yes — the sections that are not about the gate. */
$withYes = static function (array $candidates) use ($record): array {
    foreach ($candidates as $c) { $record($c->email); }
    return $candidates;
};
$withYes([$cand('runde@example.ch'), $cand('anna@example.ch'), $cand('bert@example.ch'), $cand('carla@example.ch')]);   // the fixed lists of «param» and «liste»
$rowsOf  = static fn(int $id): array => $db->fetchAllAssociative("SELECT * FROM newsletter_recipient WHERE newsletter_id = ? AND state <> 'test' ORDER BY id", [$id]);
$rowOf   = static fn(int $id, string $email, string $ref = ''): array => $db->fetchAssociative("SELECT * FROM newsletter_recipient WHERE newsletter_id = ? AND email = ? AND reference = ? AND test_to = ''", [$id, $email, $ref]) ?: [];
$outbox  = static fn(int $id): array => $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE source LIKE ? ORDER BY id', ["newsletter:{$id}/%"]);
$waiting = static fn(int $id): int => (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE source LIKE ? AND state IN ('queued', 'sending')", ["newsletter:{$id}/%"]);
/** What the outbox job would do — its own harness proves how; here only the outcome: every waiting mail of the newsletter sent. */
// sent_at a day back: the real MailOutboxJob throttles over a SLIDING window of sent_at (batchSize per
// pauseSeconds, module-mailing 2026-12-05) — mails «sent» by the harness must not fill the window
// of a later real outbox run (L3).
$deliver = static fn(int $id): int => (int) $db->executeStatement("UPDATE mail_outbox SET state = 'sent', sent_at = NOW() - INTERVAL 1 DAY, next_attempt_at = NULL WHERE source LIKE ? AND state = 'queued'", ["newsletter:{$id}/%"]);
$nlRow   = static fn(int $id): array => $db->fetchAssociative('SELECT * FROM newsletter WHERE id = ?', [$id]) ?: [];
$cron    = new AuthUser(['id' => 0, 'user_name' => 'cron', 'roles' => [AuthRole::CRON_JOB], 'realm' => AuthUser::REALM_CRON]);
/** One pass of the job `newsletter`, as the runner calls it (optionally at another time). */
$runJob  = static fn(NewsletterSending $s, ?DateTimeImmutable $at = null) => (new NewsletterJob($s, $at !== null ? static fn(): DateTimeImmutable => $at : null))
    ->run(new JobContext('newsletter', [], null, 1, time() + 120, $cron));
$entity  = static function (int $id): Newsletter {
    /** @var Newsletter $n */
    $n = DI::getUnifiedEntityManager()->getRepository(Newsletter::class)->fresh($id);
    return $n;
};

// ── N. the freeze ────────────────────────────────────────────────────────

echo "N. The freeze (stage 3): the list as the send takes it, frozen rows, recipients-frozen before sending\n";
check('N0 module-mailing\'s migration ran into the same schema (mail_outbox)', $code === 0 && in_array('mail_outbox', $tables(), true), trim($out));

// The suppression list: carla is undeliverable (section E); emil unsubscribed, now.
$em->persist(new NewsletterSuppression('emil@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1', new DateTimeImmutable()));
$em->flush();
$nA = $mkNl('Woche 51', 'send', NewsletterView::BASIS_OPT_IN);
$aId = (int) $nA->getId();
$em->persist(new NewsletterExclusion($aId, 'Fritz@Example.ch', '', 'max.muster', new DateTimeImmutable()));
$em->persist(NewsletterRecipient::forTest($aId, $cand('anna@example.ch', 'Anna'), 'test@muster.ch', new DateTimeImmutable()));
$em->flush();
HarnessSendSource::$candidates = $withYes([
    $cand('anna@example.ch', 'Anna'), $cand('ANNA@Example.ch', 'Anna doppelt'), $cand('anna@example.ch', 'Anna', 'abo:2'),
    $cand('nicht-gueltig', 'Ohne At'), $cand('kaputt@example.ch', 'Kaputt'), $cand('bert@example.ch', 'Bert'),
    $cand('dora@example.ch', 'Dora', '', 'pausiert'), $cand('carla@example.ch', 'Carla'), $cand('emil@example.ch', 'Emil'),
    $cand('fritz@example.ch', 'Fritz'), $cand('gerda@example.ch', 'Gerda'), $cand('hans@example.ch', 'Hans'),
]);
$sA   = $mk();
$live = array_map(fn(RecipientCandidate $c) => $c->email . '|' . $c->reference . '=' . ($c->excludedReason ?? ''), $sA->check()->drafts()->candidates($nA));
check('N1 the LIVE list is the send\'s: deduplicated by lower-cased e-mail + reference (ANNA@… dropped, anna with abo:2 kept), the manual exclusion, the suppression list (undeliverable; unsubscribed on marketing), the source\'s own reason kept',
    $live === ['anna@example.ch|=', 'anna@example.ch|abo:2=', 'nicht-gueltig|=', 'kaputt@example.ch|=', 'bert@example.ch|=', 'dora@example.ch|=pausiert',
        'carla@example.ch|=unzustellbar', 'emil@example.ch|=abgemeldet', 'fritz@example.ch|=manuell ausgeschlossen', 'gerda@example.ch|=', 'hans@example.ch|='],
    json_encode($live, JSON_UNESCAPED_UNICODE));
$pre = $sA->check()->check($nA);
check('N2 the pre-send check of a clean draft: nothing blocks; the counts of that list (7 included, 4 excluded), the pace «3 pro Minute» (read from OutboxSettings), no redirect on production',
    $pre->problems === [] && $pre->recipients === 7 && $pre->excluded === 4 && $pre->rate === '3 pro Minute' && $pre->redirectTo === '',
    json_encode([$pre->problems, $pre->warnings, $pre->recipients, $pre->excluded, $pre->rate], JSON_UNESCAPED_UNICODE));
HarnessEventLog::$events = [];
HarnessEventLog::$atFreeze = [];
@unlink($errorLog);
$aSender = $nlRow($aId);
$frozen = $sA->send($nA, 'max.muster', null, null, new SenderIdentity('Max Muster', 'max.muster@muster.ch'), 3);
$aRows  = $rowsOf($aId);
check('N3 «Senden» now: 11 rows frozen (one per dedupe key), the newsletter `sending` with its send_started_at, no redirect stamp on production; «Senden als» of the click stored with the claim (the draft had none)',
    $frozen === 11 && count($aRows) === 11 && $nlRow($aId)['state'] === 'sending' && $nlRow($aId)['send_started_at'] !== null && $nlRow($aId)['redirect_to'] === ''
    && $aSender['sender_name'] === '' && $nlRow($aId)['sender_name'] === 'Max Muster' && $nlRow($aId)['sender_email'] === 'max.muster@muster.ch' && (int) $nlRow($aId)['sender_user_id'] === 3);
$aStates = array_map(fn(array $r) => $r['email'] . '|' . $r['reference'] . '=' . $r['state'] . ($r['excluded_reason'] !== null ? ':' . $r['excluded_reason'] : ''), $aRows);
check('N4 the excluded candidates are frozen as `excluded` with their reason, the others `pending` — the source order kept',
    $aStates === ['anna@example.ch|=pending', 'anna@example.ch|abo:2=pending', 'nicht-gueltig|=pending', 'kaputt@example.ch|=pending', 'bert@example.ch|=pending',
        'dora@example.ch|=excluded:pausiert', 'carla@example.ch|=excluded:unzustellbar', 'emil@example.ch|=excluded:abgemeldet',
        'fritz@example.ch|=excluded:manuell ausgeschlossen', 'gerda@example.ch|=pending', 'hans@example.ch|=pending'], json_encode($aStates, JSON_UNESCAPED_UNICODE));
check('N5 TEST rows are never frozen nor counted: the test row of anna stands untouched beside her frozen row; countOf() = 11',
    $db->fetchFirstColumn("SELECT state FROM newsletter_recipient WHERE newsletter_id = ? AND test_to <> ''", [$aId]) === ['test']
    && $em->getRepository(NewsletterRecipient::class)->countOf($aId) === 11);
check('N6 `recipients-frozen` (addendum 1) is told AFTER the commit (another connection already sees the 11 rows) and BEFORE `sending` (the newsletter still a draft, its freeze begun)',
    HarnessEventLog::$atFreeze === [['state' => 'draft', 'started' => true, 'rows' => 11]] && HarnessEventLog::of($aId) === ['recipients-frozen'],
    json_encode(HarnessEventLog::$atFreeze));
check('N7 a throwing listener is LOGGED and stops nothing — the other listener was told, the send is on',
    str_contains((string) @file_get_contents($errorLog), "HarnessThrowingListener failed on 'recipients-frozen' — listener broke") && $nlRow($aId)['state'] === 'sending');
$again = caught(fn() => $sA->send($nA, 'max.muster', null, null, new SenderIdentity('Fremd', 'fremd@muster.ch'), 9), SendRefused::class);
check('N8 a second «Senden» is refused (no longer a draft) and freezes nothing — nor does it touch the stored «Senden als»', $again !== null && str_contains($again->getMessage(), 'kein Entwurf') && count($rowsOf($aId)) === 11
    && $nlRow($aId)['sender_name'] === 'Max Muster' && (int) $nlRow($aId)['sender_user_id'] === 3);
$nS = $mkNl('Lieferung', 'dienst', NewsletterView::BASIS_SERVICE);
$sId = (int) $nS->getId();
HarnessServiceSource::$candidates = $withYes([$cand('emil@example.ch', 'Emil'), $cand('carla@example.ch', 'Carla'), $cand('ida@example.ch', 'Ida')]);
$sA->send($nS, 'max.muster');
check('N9 the suppression rule (decision 13) on a SERVICE newsletter: unsubscribed emil still receives it, undeliverable carla does not',
    ($rowOf($sId, 'emil@example.ch')['state'] ?? '') === 'pending' && ($rowOf($sId, 'ida@example.ch')['state'] ?? '') === 'pending'
    && ($rowOf($sId, 'carla@example.ch')['excluded_reason'] ?? '') === 'unzustellbar');

// ── J. the job ───────────────────────────────────────────────────────────

echo "J. The job `newsletter`: chunks, pacing, refusals, idempotence, events — two newsletters at once\n";
$jobDef = DI::getModuleManager()->getModuleConfig('newsletter')?->get('jobs')['newsletter'] ?? [];
check('J0 the job `newsletter` is declared: NewsletterJob, every:1m (it deletes nothing), runAs CRON_JOB',
    ($jobDef['class'] ?? '') === NewsletterJob::class && ($jobDef['defaultSchedule'] ?? '') === 'every:1m' && ($jobDef['runAs'] ?? null) === AuthRole::CRON_JOB);
$r1 = $runJob($sA);
$aOut = $outbox($aId);
$annaId = (int) ($rowOf($aId, 'anna@example.ch')['id'] ?? 0);
check('J1 pass 1: the first chunk of `batchSize` (3) rows — anna and anna/abo:2 queued with source newsletter:<id>/<recipientId>, the rows `queued` with it; the pass is `done` (the schedule brings the next)',
    $r1->isDone() && count($aOut) === 2 && $aOut[0]['source'] === "newsletter:{$aId}/{$annaId}" && $aOut[0]['recipient_email'] === 'anna@example.ch'
    && ($rowOf($aId, 'anna@example.ch')['state'] ?? '') === 'queued' && ($rowOf($aId, 'anna@example.ch')['outbox_source'] ?? '') === "newsletter:{$aId}/{$annaId}",
    json_encode([$r1->getNote(), array_column($aOut, 'source')]));
$bad = $rowOf($aId, 'nicht-gueltig');
check('J2 ONE INVALID ADDRESS of n (criterion 4): refused by the pre-check with its reason, NOT in the outbox — the rest of the chunk went in (queueBatch() never saw it)',
    ($bad['state'] ?? '') === 'failed' && ($bad['reason'] ?? '') === 'nicht versendbar: Ungültige Empfängeradresse «nicht-gueltig».'
    && !in_array('nicht-gueltig', array_column($aOut, 'recipient_email'), true), json_encode($bad, JSON_UNESCAPED_UNICODE));
$sOut = $outbox($sId);
check('J3 TWO NEWSLETTERS sending at once: the same pass queued the service newsletter\'s two recipients too',
    count($sOut) === 2 && array_column($sOut, 'recipient_email') === ['emil@example.ch', 'ida@example.ch']);
check('J4 List-Unsubscribe (the one-click POST of the recipient\'s own unsubscribe token) on MARKETING mails only; the newsletter\'s sender identity and the recipient\'s language on the row',
    $aOut[0]['list_unsubscribe'] === $baseUrl . '/abmelden/bestaetigen/' . $nA->tokens()->token($annaId, RecipientTokens::PURPOSE_UNSUBSCRIBE)
    && $sOut[0]['list_unsubscribe'] === '' && $aOut[0]['sender_name'] === 'Max Muster' && $aOut[0]['sender_email'] === 'max.muster@muster.ch' && $aOut[0]['language'] === 'de');
check('J5 the outbox job is queued by the queueing', (new JobQueue(DI::getUnifiedEntityManager()))->hasOpenEntry(OutboxService::JOB_KEY));
$runJob($sA);
check('J6 a block that throws for ONE recipient refuses that recipient only («nicht versendbar: Block 2 (Lieferdaten): …») — the send goes on',
    ($rowOf($aId, 'kaputt@example.ch')['reason'] ?? '') === 'nicht versendbar: Block 2 (Lieferdaten): Lieferdaten fehlen' && count($outbox($aId)) === 2 && $nlRow($aId)['state'] === 'sending',
    (string) ($rowOf($aId, 'kaputt@example.ch')['reason'] ?? ''));
$runJob($sA);   // bert: 3 of its mails wait now = batchSize
$q = new JobQueue(DI::getUnifiedEntityManager());
foreach ($q->all() as $entry) { $q->delete($entry); }   // an entry removed by hand
$runJob($sA);
check('J7 CHUNK PACING: no next chunk while `batchSize` (3) of its mails wait — gerda and hans stay pending; and the outbox job is queued again although its entry was removed (decision 7)',
    count($outbox($aId)) === 3 && $waiting($aId) === 3 && ($rowOf($aId, 'gerda@example.ch')['state'] ?? '') === 'pending'
    && ($rowOf($aId, 'hans@example.ch')['state'] ?? '') === 'pending' && $q->hasOpenEntry(OutboxService::JOB_KEY));
// The outbox sends what waits; then a crash is simulated: gerda's mail reached the outbox, her row was never marked.
$deliver($aId);
$deliver($sId);
$gerdaId = (int) ($rowOf($aId, 'gerda@example.ch')['id'] ?? 0);
(new OutboxService(DI::getUnifiedEntityManager(), null, null, new JobQueue(DI::getUnifiedEntityManager()), $prod))
    ->queue(\Z77\Module\Mailing\Outbox\OutboxDraft::html('gerda@example.ch', 'Woche 51', '<p>vor dem Absturz</p>')->withSource("newsletter:{$aId}/{$gerdaId}"), 'max.muster');
// hans unsubscribed since the freeze.
$em = DI::getUnifiedEntityManager();
$em->persist(new NewsletterSuppression('hans@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, "newsletter:{$aId}", new DateTimeImmutable()));
$em->flush();
$runJob($sA);
check('J8 IDEMPOTENT after a crash between chunk and row update: gerda\'s source is known to the outbox — her row is marked `queued`, NO second outbox row',
    (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox WHERE source = ?', ["newsletter:{$aId}/{$gerdaId}"]) === 1
    && ($rowOf($aId, 'gerda@example.ch')['state'] ?? '') === 'queued' && ($rowOf($aId, 'gerda@example.ch')['outbox_source'] ?? '') === "newsletter:{$aId}/{$gerdaId}");
check('J9 the gate is asked again at render (decision 4; every reason: Q8): hans, unsubscribed after the freeze, is `excluded` «abgemeldet» and never queued; the delivered rows settled `sent`',
    ($rowOf($aId, 'hans@example.ch')['state'] ?? '') === 'excluded' && ($rowOf($aId, 'hans@example.ch')['excluded_reason'] ?? '') === 'abgemeldet'
    && !in_array('hans@example.ch', array_column($outbox($aId), 'recipient_email'), true)
    && ($rowOf($aId, 'anna@example.ch')['state'] ?? '') === 'sent' && ($rowOf($aId, 'bert@example.ch')['state'] ?? '') === 'sent');
check('J10 the service newsletter is `sent` once all its mails went out: events recipients-frozen, queued, sent',
    $nlRow($sId)['state'] === 'sent' && $nlRow($sId)['sent_at'] !== null && HarnessEventLog::of($sId) === ['recipients-frozen', 'queued', 'sent'], json_encode(HarnessEventLog::of($sId)));
$deliver($aId);
$runJob($sA);
$runJob($sA);
check('J11 the marketing newsletter: `queued` when every included recipient was queued or refused, `sent` when every outbox row is terminal — ONCE (a further pass tells nothing)',
    $nlRow($aId)['state'] === 'sent' && HarnessEventLog::of($aId) === ['recipients-frozen', 'queued', 'sent'], json_encode(HarnessEventLog::of($aId)));
$idle = $runJob($sA);
check('J12 an idle pass is `done` and quiet (no event, nothing queued)', $idle->isDone() && $idle->getNote() === '0 started, 0 queued, 0 closed' && count(HarnessEventLog::$events) === 6, $idle->getNote());

// ── Q. the gate ──────────────────────────────────────────────────────────

echo "Q. THE GATE (ADR-063 decisions 10–12): no marketing record — no mail; advertising only with the yes; a notice to every record but an undeliverable address — for every source\n";
/** who => [state of the record (null = none), reason on the suppression list (null = not listed), advertising, notice] */
$gate = [
    'ja'               => ['active', null, '', ''],
    'nie-gefragt'      => ['never_asked', null, 'Werbung nicht eingeschaltet', ''],
    'nein'             => ['unsubscribed', null, 'abgemeldet', ''],
    'ohne'             => [null, null, 'kein Marketing-Datensatz', 'kein Marketing-Datensatz'],
    'unzustellbar'     => ['active', 'undeliverable', 'unzustellbar', 'unzustellbar'],
    // a «no» in EITHER store is a no (decision 15); undeliverable wins whatever the record says
    'nein-liste'       => ['active', 'unsubscribed', 'abgemeldet', ''],
    'nie-nein-liste'   => ['never_asked', 'unsubscribed', 'abgemeldet', ''],
    'nein-unzust'      => ['unsubscribed', 'undeliverable', 'unzustellbar', 'unzustellbar'],
    'ohne-nein-liste'  => [null, 'unsubscribed', 'abgemeldet', 'kein Marketing-Datensatz'],
    'ohne-unzust'      => [null, 'undeliverable', 'unzustellbar', 'unzustellbar'],
];
$gateFixture = static function () use ($db, $gate, $record): void {
    $db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@tor.example'");
    $db->executeStatement("DELETE FROM newsletter_suppression WHERE email LIKE '%@tor.example'");
    foreach ($gate as $who => [$state, $reason]) {
        if ($state !== null) { $record("{$who}@tor.example", $state); }
        if ($reason !== null) { $db->insert('newsletter_suppression', ['email' => "{$who}@tor.example", 'reason' => $reason, 'origin' => 'backend', 'created_at' => '2026-12-05 10:00:00']); }
    }
};
$gateFixture();
$artCand  = static fn(string $who, ?string $basis = null, string $ref = '', ?string $excluded = null): RecipientCandidate => new RecipientCandidate("{$who}@tor.example", '', 'de', $ref, [], $excluded, $basis);
/** The live list of a newsletter as «who|reference» => reason ('' = gets it) — what the freeze takes. */
$artLive  = static function (Newsletter $n) use ($sA): array {
    $out = [];
    foreach ($sA->check()->drafts()->candidates($n) as $c) {
        if (str_ends_with($c->email, '@tor.example')) { $out[strstr($c->email, '@', true) . ($c->reference !== '' ? '|' . $c->reference : '')] = $c->excludedReason ?? ''; }
    }
    return $out;
};
$artOf = static function (string $source, string $basis) use ($mkNl, $db, $entity): Newsletter {
    $n = $mkNl("Tor {$source} {$basis}", $source, $basis === 'customer' ? 'opt_in' : $basis);
    if ($basis === 'customer') { $db->update('newsletter', ['basis' => 'customer'], ['id' => $n->getId()]); }   // a row written before ADR-063
    return $entity((int) $n->getId());
};
$gateIds  = [];
$wanted   = ['opt_in' => array_map(static fn(array $g): string => $g[2], $gate), 'customer' => array_map(static fn(array $g): string => $g[2], $gate), 'service' => array_map(static fn(array $g): string => $g[3], $gate)];
$seen     = [];
// A PROJECT source, marketing and service; what it claims for its candidates (basis) changes nothing.
foreach (['send' => [null, 'opt_in', 'customer', 'none'], 'dienst' => [null, 'none', 'opt_in']] as $key => $claims) {
    foreach ($claims as $claim) {
        HarnessSendSource::$candidates = HarnessServiceSource::$candidates = array_map(static fn(string $who): RecipientCandidate => $artCand($who, $claim), array_keys($gate));
        foreach (NewsletterView::BASES as $art) {
            $n = $artOf($key, $art);
            $gateIds[] = (int) $n->getId();
            $seen[$art][] = $artLive($n);
        }
    }
}
foreach (['opt_in' => 'ADVERTISING («Werbung mit Einwilligung»)', 'service' => 'a NOTICE («Mitteilung»)'] as $art => $name) {
    foreach (['ohne' => 'no marketing record', 'nie-gefragt' => 'never asked', 'ja' => 'yes', 'nein' => 'no', 'unzustellbar' => 'undeliverable'] as $who => $state) {
        $want = $wanted[$art][$who];
        check("Q1 gate: {$name} × {$state} → " . ($want === '' ? 'GETS IT' : "nothing, «{$want}»") . ' — from a project source, marketing and service, whatever it claims',
            count($seen[$art]) === 7 && array_unique(array_column($seen[$art], $who)) === [$want], json_encode($seen[$art], JSON_UNESCAPED_UNICODE));
    }
}
$gateHolds = static fn(string $art): bool => array_filter($seen[$art], static fn(array $l): bool => $l !== $wanted[$art]) === [];
check('Q2 … and both stores together: a «no» on the suppression list alone counts for advertising, also over an `active` record; undeliverable beats everything; a notice needs the record even for an address that said no; the whole lists in the source\'s order',
    $gateHolds('opt_in') && $gateHolds('service'), json_encode($seen, JSON_UNESCAPED_UNICODE));
check('Q3 a STORED «Werbung an Kunden» needs the yes like any advertising — the same lists as «Werbung mit Einwilligung», also for candidates the source calls customers',
    $gateHolds('customer') && $seen['customer'] === $seen['opt_in'], json_encode($seen['customer'], JSON_UNESCAPED_UNICODE));
$own = [];
foreach (NewsletterView::BASES as $art) {
    $n = $artOf('subscribers', $art);
    $gateIds[] = (int) $n->getId();
    $own[$art] = $artLive($n);
}
$withRecord = static fn(array $list): array => array_filter($list, static fn(string $who): bool => $gate[$who][0] !== null, ARRAY_FILTER_USE_KEY);
check('Q4 the built-in list: the same gate — it holds the records only, so an address without one is not in it at all',
    $own['opt_in'] == $withRecord($wanted['opt_in']) && $own['customer'] == $withRecord($wanted['customer']) && $own['service'] == $withRecord($wanted['service']), json_encode($own, JSON_UNESCAPED_UNICODE));
// One address twice (two subscriptions), the source's own reason and the operator's, each before the gate.
HarnessSendSource::$candidates = [$artCand('ja', null, 'abo:1'), $artCand('ja', null, 'abo:2'), $artCand('ohne', null, 'abo:3'), $artCand('ohne', null, 'abo:4'),
    $artCand('nein', 'opt_in', '', 'pausiert'), $artCand('nie-gefragt', 'opt_in'), $artCand('ja', 'none', 'abo:5')];
$nMix = $artOf('send', 'opt_in');
$gateIds[] = (int) $nMix->getId();
$em = DI::getUnifiedEntityManager();
$em->persist(new NewsletterExclusion((int) $nMix->getId(), 'nie-gefragt@tor.example', '', 'max.muster', new DateTimeImmutable()));
$em->persist(new NewsletterExclusion((int) $nMix->getId(), 'ja@tor.example', 'abo:5', 'max.muster', new DateTimeImmutable()));
$em->flush();
$mix = $artLive($nMix);
check('Q5 a project source that delivers one address for TWO subscriptions keeps both rows, in or out together; ONE reason per row, in this order: the source\'s own → the operator\'s → the gate\'s',
    $mix === ['ja|abo:1' => '', 'ja|abo:2' => '', 'ohne|abo:3' => 'kein Marketing-Datensatz', 'ohne|abo:4' => 'kein Marketing-Datensatz', 'nein' => 'pausiert', 'nie-gefragt' => 'manuell ausgeschlossen', 'ja|abo:5' => 'manuell ausgeschlossen'],
    json_encode($mix, JSON_UNESCAPED_UNICODE));
HarnessSendSource::$candidates = [$artCand('ohne'), $artCand('nie-gefragt'), $artCand('nein')];
$nNone = $artOf('send', 'opt_in');
$gateIds[] = (int) $nNone->getId();
$noneCheck = $sA->check()->check($nNone);
check('Q6 nobody passes: the send is refused with «Die Empfängerliste ist leer.», nothing frozen',
    $noneCheck->recipients === 0 && $noneCheck->excluded === 3 && in_array('Die Empfängerliste ist leer.', $noneCheck->problems, true)
    && caught(fn() => $sA->send($nNone, 'max.muster'), SendRefused::class) !== null && $rowsOf((int) $nNone->getId()) === [], json_encode($noneCheck->problems, JSON_UNESCAPED_UNICODE));
// The whole way: freeze, job, outbox — WHO gets a mail, for both Arten at once.
$sBig = $mk(['settings' => new OutboxSettings(batchSize: 50)]);
HarnessSendSource::$candidates = HarnessServiceSource::$candidates = array_map(static fn(string $who): RecipientCandidate => $artCand($who), array_keys($gate));
[$nAd, $nNotice] = [$artOf('send', 'opt_in'), $artOf('dienst', 'service')];
array_push($gateIds, (int) $nAd->getId(), (int) $nNotice->getId());
$sBig->send($nAd, 'max.muster');
$sBig->send($nNotice, 'max.muster');
$runJob($sBig);
$mailedTo = static fn(Newsletter $n): array => array_map(static fn(array $r): string => (string) strstr($r['recipient_email'], '@', true), $outbox((int) $n->getId()));
$rowsWhy  = static function (Newsletter $n) use ($rowsOf): array {
    $out = [];
    foreach ($rowsOf((int) $n->getId()) as $r) { $out[(string) strstr($r['email'], '@', true)] = $r['state'] === 'excluded' ? (string) $r['excluded_reason'] : ''; }
    return $out;
};
check('Q7 END TO END, freeze → job → outbox: the advertising mail goes to the ONE address with a yes; the notice to the yes, the never asked and every «no» with a record — to nobody else; every other row stands `excluded` with its reason',
    $mailedTo($nAd) === ['ja'] && $rowsWhy($nAd) === $wanted['opt_in']
    && $mailedTo($nNotice) === ['ja', 'nie-gefragt', 'nein', 'nein-liste', 'nie-nein-liste'] && $rowsWhy($nNotice) === $wanted['service'],
    json_encode([$mailedTo($nAd), $mailedTo($nNotice), $rowsWhy($nAd)], JSON_UNESCAPED_UNICODE));
// Between the freeze and the render: the answers change while the rows are `pending`.
$gateFixture();
$late = ['bleibt', 'abgemeldet', 'gesperrt', 'geloescht', 'neu-ungefragt'];
foreach ($late as $who) { $record("{$who}@tor.example"); }
HarnessSendSource::$candidates = HarnessServiceSource::$candidates = array_map(static fn(string $who): RecipientCandidate => $artCand($who), $late);
[$nAd2, $nNotice2] = [$artOf('send', 'opt_in'), $artOf('dienst', 'service')];
array_push($gateIds, (int) $nAd2->getId(), (int) $nNotice2->getId());
$sBig->send($nAd2, 'max.muster');
$sBig->send($nNotice2, 'max.muster');
$frozenLate = [array_count_values(array_column($rowsOf((int) $nAd2->getId()), 'state')), array_count_values(array_column($rowsOf((int) $nNotice2->getId()), 'state'))];
MarketingRecords::create()->refuse('abgemeldet@tor.example', 'backend');
$sBig->blockAddress('gesperrt@tor.example');
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email = 'geloescht@tor.example'");
$db->executeStatement("UPDATE newsletter_subscriber SET state = 'never_asked' WHERE email = 'neu-ungefragt@tor.example'");   // deleted and taken up again
$runJob($sBig);
check('Q8 THE STOP between freeze and render: five addresses frozen `pending`, then one says no, one is blocked, one loses its record, one is never asked again — the job asks the gate again: the advertising mail reaches the one that kept its yes only, the others turn `excluded` with the reason',
    $frozenLate === [['pending' => 5], ['pending' => 5]] && $mailedTo($nAd2) === ['bleibt']
    && $rowsWhy($nAd2) === ['bleibt' => '', 'abgemeldet' => 'abgemeldet', 'gesperrt' => 'unzustellbar', 'geloescht' => 'kein Marketing-Datensatz', 'neu-ungefragt' => 'Werbung nicht eingeschaltet'],
    json_encode([$frozenLate, $mailedTo($nAd2), $rowsWhy($nAd2)], JSON_UNESCAPED_UNICODE));
check('Q9 … the notice frozen at the same time still reaches the «no» and the never asked, not the blocked address and not the one without a record',
    $mailedTo($nNotice2) === ['bleibt', 'abgemeldet', 'neu-ungefragt']
    && $rowsWhy($nNotice2) === ['bleibt' => '', 'abgemeldet' => '', 'gesperrt' => 'unzustellbar', 'geloescht' => 'kein Marketing-Datensatz', 'neu-ungefragt' => ''],
    json_encode([$mailedTo($nNotice2), $rowsWhy($nNotice2)], JSON_UNESCAPED_UNICODE));
$gateIn = implode(',', $gateIds);
foreach ($gateIds as $id) { $db->executeStatement('DELETE FROM mail_outbox WHERE source LIKE ?', ["newsletter:{$id}/%"]); }
$db->executeStatement("DELETE FROM newsletter_recipient WHERE newsletter_id IN ({$gateIn})");
$db->executeStatement("DELETE FROM newsletter_exclusion WHERE newsletter_id IN ({$gateIn})");
$db->executeStatement("DELETE FROM newsletter WHERE id IN ({$gateIn})");
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@tor.example'");
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email LIKE '%@tor.example'");

// ── K. close, abort, resume, re-send, block ──────────────────────────────

echo "K. Close, «Versand abbrechen» / «fortsetzen», re-send to a corrected address, «Adresse sperren»\n";
HarnessSendSource::$candidates = $withYes(array_map(fn(int $i) => $cand("c{$i}@example.org", "C{$i}"), range(1, 5)));
$nC = $mkNl('Abbruch', 'send', NewsletterView::BASIS_OPT_IN);
$cId = (int) $nC->getId();
$sA->send($nC, 'max.muster');
$runJob($sA);
$stopped = $sA->abort($entity($cId), 'max.muster');
$cRows = $rowsOf($cId);
check('K1 «Versand abbrechen»: the 3 waiting mails cancelled in the outbox, the 2 not yet queued never queued — all 5 recipients `failed` «Versand abgebrochen»; the send ends `sent` (every row settled)',
    $stopped === 5 && array_count_values(array_column($outbox($cId), 'state')) === ['cancelled' => 3]
    && array_unique(array_column($cRows, 'state')) === ['failed'] && array_unique(array_column($cRows, 'reason')) === [NewsletterSending::ABORTED]
    && $nlRow($cId)['state'] === 'sent' && HarnessEventLog::of($cId) === ['recipients-frozen', 'sent'], json_encode([$stopped, array_column($outbox($cId), 'state'), HarnessEventLog::of($cId)]));
$firstSentAt = $nlRow($cId)['sent_at'];
$q = new JobQueue(DI::getUnifiedEntityManager());
foreach ($q->all() as $entry) { $q->delete($entry); }
$resumed = $sA->resume($entity($cId), 'max.muster');
check('K2 «Versand fortsetzen»: the 5 stopped recipients `pending` again with the source of a NEW attempt (…/<recipientId>/2), the newsletter `sending`, the job queued at once',
    $resumed === 5 && array_unique(array_column($rowsOf($cId), 'state')) === ['pending']
    && count(array_filter(array_column($rowsOf($cId), 'outbox_source'), fn(string $s) => preg_match('~^newsletter:' . $cId . '/\d+/2$~', $s) === 1)) === 5
    && $nlRow($cId)['state'] === 'sending' && $q->hasOpenEntry(NewsletterJob::KEY));
$runJob($sA);
$deliver($cId);
$runJob($sA);
$deliver($cId);
$runJob($sA);
$runJob($sA);
$cStates = array_count_values(array_column($outbox($cId), 'state'));
check('K3 … the SAME content goes out as new outbox rows (the cancelled ones stay history); the send ends `sent` again — sent_at kept, NO second `sent` event',
    $cStates === ['cancelled' => 3, 'sent' => 5] && array_unique(array_column($rowsOf($cId), 'state')) === ['sent'] && $nlRow($cId)['state'] === 'sent'
    && $nlRow($cId)['sent_at'] === $firstSentAt && HarnessEventLog::of($cId) === ['recipients-frozen', 'sent', 'queued'], json_encode([$cStates, HarnessEventLog::of($cId)]));
$badId = (int) ($rowOf($aId, 'nicht-gueltig')['id'] ?? 0);
$db->executeStatement("INSERT INTO newsletter_suppression (email, reason, origin, created_at) VALUES ('neu-gesperrt@example.ch', 'undeliverable', 'backend', NOW())");
$record('neu-gesperrt@example.ch');
$record('neu-nie@example.ch', NewsletterSubscriber::STATE_NEVER_ASKED);
$record('neu-nein@example.ch', NewsletterSubscriber::STATE_UNSUBSCRIBED);
$noGate = [];
foreach (['neu-ohne', 'neu-nie', 'neu-nein', 'neu-gesperrt'] as $who) {
    $noGate[$who] = caught(fn() => $sA->resend($entity($aId), $badId, 'max.muster', "{$who}@example.ch"), SendRefused::class)?->getMessage();
}
$badNow = $rowOf($aId, 'nicht-gueltig');
check('K4a a CORRECTED address goes through the gate at the click: without a marketing record, never asked, a «no», undeliverable → refused with the reason, the row as it was (failed, the old address), nothing queued',
    $noGate === ['neu-ohne' => '«neu-ohne@example.ch» bekommt diesen Newsletter nicht: kein Marketing-Datensatz.', 'neu-nie' => '«neu-nie@example.ch» bekommt diesen Newsletter nicht: Werbung nicht eingeschaltet.',
        'neu-nein' => '«neu-nein@example.ch» bekommt diesen Newsletter nicht: abgemeldet.', 'neu-gesperrt' => '«neu-gesperrt@example.ch» bekommt diesen Newsletter nicht: unzustellbar.']
    && ($badNow['state'] ?? '') === 'failed' && (int) ($badNow['id'] ?? 0) === $badId && $nlRow($aId)['state'] === 'sent', json_encode([$noGate, $badNow['state'] ?? null], JSON_UNESCAPED_UNICODE));
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email = 'neu-gesperrt@example.ch'");
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE 'neu-%@example.ch'");
$record('neu@example.ch');
$again = $sA->resend($entity($aId), $badId, 'max.muster', 'neu@example.ch');
$runJob($sA);
$resent = $db->fetchAssociative('SELECT * FROM mail_outbox WHERE source = ?', ["newsletter:{$aId}/{$badId}/2"]) ?: [];
check('K4 RE-SEND a failed recipient to a CORRECTED address: the row\'s e-mail replaced, a new outbox row (…/2) to the new address — the SAME recipient id, so the same unsubscribe token',
    $again->id === $badId && $again->email === 'neu@example.ch' && ($resent['recipient_email'] ?? '') === 'neu@example.ch'
    && str_contains((string) ($resent['html_body'] ?? ''), $nA->tokens()->token($badId, RecipientTokens::PURPOSE_UNSUBSCRIBE))
    && ($rowOf($aId, 'neu@example.ch')['state'] ?? '') === 'queued', json_encode(array_keys($resent)));
$deliver($aId);
$runJob($sA);
check('K5 … the newsletter `sent` again after it — no second `sent` event', $nlRow($aId)['state'] === 'sent' && HarnessEventLog::of($aId) === ['recipients-frozen', 'queued', 'sent', 'queued'], json_encode(HarnessEventLog::of($aId)));
$kaputtId = (int) ($rowOf($aId, 'kaputt@example.ch')['id'] ?? 0);
check('K6 re-send refused: a recipient that is not failed; a corrected address that is already a recipient of it; not an address',
    caught(fn() => $sA->resend($entity($aId), $annaId, 'max.muster'), SendRefused::class) !== null
    && str_contains((string) caught(fn() => $sA->resend($entity($aId), $kaputtId, 'max.muster', 'Bert@Example.ch'), SendRefused::class)?->getMessage(), 'schon Empfänger')
    && caught(fn() => $sA->resend($entity($aId), $kaputtId, 'max.muster', 'kein mail'), \InvalidArgumentException::class) !== null
    && ($rowOf($aId, 'kaputt@example.ch')['state'] ?? '') === 'failed');
$statuses = [];
foreach ($sA->statuses($entity($aId)) as $status) { $statuses[$status->recipient->email . '|' . $status->recipient->reference] = $status; }
check('K7 per-recipient status from the outbox (deliveriesOf): sent with its time, excluded with the reason, failed with the reason (re-send offered)',
    str_starts_with($statuses['anna@example.ch|']->label(), 'gesendet ') && $statuses['anna@example.ch|']->delivery === 'sent' && $statuses['anna@example.ch|']->outboxId > 0
    && $statuses['dora@example.ch|']->label() === 'ausgeschlossen: pausiert' && $statuses['hans@example.ch|']->label() === 'ausgeschlossen: abgemeldet'
    && $statuses['kaputt@example.ch|']->label() === 'fehlgeschlagen: nicht versendbar: Block 2 (Lieferdaten): Lieferdaten fehlen' && $statuses['kaputt@example.ch|']->canResend()
    && $statuses['kaputt@example.ch|']->delivery === null && count($statuses) === 11, json_encode(array_map(fn($s) => $s->label(), $statuses), JSON_UNESCAPED_UNICODE));
$sA->blockAddress('Emil@Example.ch');
$sA->blockAddress('kaputt@example.ch', "newsletter:{$aId}");
check('K8 «Adresse sperren» (S3): a new address → `undeliverable` with its origin; an unsubscribed one is WIDENED to undeliverable (one row per address); not an address refused',
    $db->fetchAssociative("SELECT reason, origin FROM newsletter_suppression WHERE email = 'kaputt@example.ch'") === ['reason' => 'undeliverable', 'origin' => "newsletter:{$aId}"]
    && $db->fetchAssociative("SELECT reason, origin FROM newsletter_suppression WHERE email = 'emil@example.ch'") === ['reason' => 'undeliverable', 'origin' => 'backend']
    && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_suppression WHERE email = 'emil@example.ch'") === 1
    && caught(fn() => $sA->blockAddress('kein mail'), \InvalidArgumentException::class) !== null);

HarnessSendSource::$candidates = $withYes(array_map(fn(int $i) => $cand("d{$i}@example.org", "D{$i}"), range(1, 4)));
$nD = $mkNl('Abschluss', 'send', NewsletterView::BASIS_OPT_IN);
$dId = (int) $nD->getId();
$sA->send($nD, 'max.muster');
$runJob($sA);
$api = Newsletters::create();
$api->close($dId, 'max.muster');
$dRows = $rowsOf($dId);
check('K9 close(): `closed` (closed_at, closed_by), the 3 waiting mails CANCELLED in the outbox, the 4th never queued — each recipient failed «Newsletter abgeschlossen», the cancelled mails too, never «Versand abgebrochen» (F-16); the `closed` event',
    $nlRow($dId)['state'] === 'closed' && $nlRow($dId)['closed_at'] !== null && $nlRow($dId)['closed_by'] === 'max.muster'
    && array_count_values(array_column($outbox($dId), 'state')) === ['cancelled' => 3]
    && array_count_values(array_column($dRows, 'reason')) === [NewsletterSending::CLOSED => 4]
    && HarnessEventLog::of($dId) === ['recipients-frozen', 'closed'], json_encode([array_column($dRows, 'reason'), HarnessEventLog::of($dId)], JSON_UNESCAPED_UNICODE));
$api->close($dId, 'someone.else');
$runJob($sA);
check('K10 close() is IDEMPOTENT: a second close changes nothing and tells nothing (one `closed` event); the job leaves a closed newsletter alone; a draft cannot be closed, an unknown id is refused',
    $nlRow($dId)['closed_by'] === 'max.muster' && HarnessEventLog::of($dId) === ['recipients-frozen', 'closed'] && count($outbox($dId)) === 3
    && caught(fn() => $api->close((int) $mkNl('Entwurf', 'send', 'opt_in')->getId(), 'x'), \LogicException::class) !== null
    && caught(fn() => $api->close(999999, 'x'), \OutOfBoundsException::class) !== null);
HarnessServiceSource::$candidates = $withYes([$cand('e1@example.org', 'E1')]);
$nE = $mkNl('Runde', 'dienst', NewsletterView::BASIS_SERVICE);
$eId = (int) $nE->getId();
$sA->send($nE, 'max.muster');
$sA->setLinksUntil($entity($eId), new DateTimeImmutable('+1 hour'), 'max.muster');
$runJob($sA);
$open = $nlRow($eId)['state'];
$runJob($sA, new DateTimeImmutable('+2 hours'));
check('K11 the job CLOSES at `links_until`: open before it, `closed` by «system» after it — its waiting mail cancelled with «Newsletter abgeschlossen» (F-16), the `closed` event',
    $open === 'sending' && $nlRow($eId)['state'] === 'closed' && $nlRow($eId)['closed_by'] === NewsletterSending::SYSTEM
    && array_column($outbox($eId), 'state') === ['cancelled'] && in_array('closed', HarnessEventLog::of($eId), true)
    && array_column($rowsOf($eId), 'reason') === [NewsletterSending::CLOSED], json_encode([$open, $nlRow($eId)['state'], HarnessEventLog::of($eId), array_column($rowsOf($eId), 'reason')], JSON_UNESCAPED_UNICODE));

// ── L. the redirect ──────────────────────────────────────────────────────

echo "L. The redirect: decided at the click on a non-production door, stamped, a test send (decision 12)\n";
// a day back: outside the outbox job's sliding throttle window, so L3's real run may send (see $deliver)
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', sent_at = NOW() - INTERVAL 1 DAY, next_attempt_at = NULL WHERE state = 'queued'");
$staging = new MailDoor('https://newsletter.example', 'next.newsletter.example', false, 'test-inbox@muster.ch');
$sStage  = $mk(['door' => $staging]);
HarnessSendSource::$candidates = $withYes([$cand('lena@example.ch', 'Lena'), $cand('moritz@example.ch', 'Moritz')]);
$nR  = $mkNl('Test-Tür', 'send', NewsletterView::BASIS_OPT_IN);
$rId = (int) $nR->getId();
$preR = $sStage->check()->check($nR);
$sStage->send($nR, 'max.muster');
check('L1 the click on the staging door: the check names the test inbox; the newsletter is STAMPED (redirect_to) — a TEST SEND (isTestSend)',
    $preR->problems === [] && $preR->redirectTo === 'test-inbox@muster.ch' && $nlRow($rId)['redirect_to'] === 'test-inbox@muster.ch' && $entity($rId)->view()->isTestSend);
$runJob($sA);   // the job: the cron process — the production door; it passes the stamp on, never asks the door
$rOut = $outbox($rId);
check('L2 the job queues every mail to the test inbox, the intended recipient kept (Postausgang «für …»), the subject marked «[Test → …]»',
    array_unique(array_column($rOut, 'recipient_email')) === ['test-inbox@muster.ch'] && array_column($rOut, 'intended_recipient') === ['lena@example.ch', 'moritz@example.ch']
    && str_starts_with($rOut[0]['subject'], '[Test → lena@example.ch] Woche 51 für Lena'), json_encode(array_column($rOut, 'subject'), JSON_UNESCAPED_UNICODE));
$outboxMails = DI::getUnifiedEntityManager()->getRepository(\Z77\Module\Mailing\Entities\OutboxMail::class);
$spyR   = new HarnessTransport();
$mailerR = new Mailer($spyR, 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class]));
$outJob = (new MailOutboxJob(new OutboxSender($outboxMails, AttachmentProviders::fromModules(DI::getModuleManager()), $mailerR, $batch3), $outboxMails, $batch3))
    ->run(new JobContext('mail-outbox', [], null, 1, time() + 120, $cron));
check('L3 END TO END through the real outbox job: only the test inbox receives (criterion 10), each mail with its List-Unsubscribe',
    count($spyR->sent) === 2 && array_merge(...array_column($spyR->sent, 'recipients')) === ['test-inbox@muster.ch', 'test-inbox@muster.ch']
    && str_contains($spyR->sent[0]['data'], 'List-Unsubscribe: <' . $baseUrl . '/abmelden/bestaetigen/'), $outJob->getNote());
$runJob($sA);
check('L4 … and the newsletter is `sent` after the outbox job sent them', $nlRow($rId)['state'] === 'sent' && array_unique(array_column($rowsOf($rId), 'state')) === ['sent']);
$nR2  = $mkNl('Tür ohne Umleitung', 'send', NewsletterView::BASIS_OPT_IN);
$noRe = caught(fn() => $mk(['door' => new MailDoor('https://newsletter.example', 'next.newsletter.example', false, '')])->send($nR2, 'max.muster'), SendRefused::class);
check('L5 a non-production door WITHOUT redirectAllTo refuses the send (fail-closed) — nothing frozen',
    $noRe !== null && in_array('Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo ist nicht gesetzt.', $noRe->problems, true)
    && $nlRow((int) $nR2->getId())['state'] === 'draft' && $rowsOf((int) $nR2->getId()) === []);

// ── M. pre-send check, ChecksParameters, schedule, draft() ───────────────

echo "M. The pre-send check, ChecksParameters, the scheduled send, Newsletters::draft()\n";
$countNl = static fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter');
$before  = $countNl();
$e1 = caught(fn() => $api->draft('param', ['gruppe' => 'c', 'tage' => ['mo', 'fr'], 'ab' => '2026-02-30'], 'projekt-job'), \InvalidArgumentException::class);
check('M1 draft(): the parameters are VALIDATED against the source\'s schema where they are saved (BlockSchemaValidator) — a select / multiselect value outside its options, an impossible date: refused, nothing stored',
    $e1 !== null && str_contains($e1->getMessage(), '«Gruppe» ist keine gültige Auswahl') && str_contains($e1->getMessage(), '«Tage»') && str_contains($e1->getMessage(), '«Ab»')
    && $countNl() === $before, (string) $e1?->getMessage());
$v1 = $api->draft('param', ['gruppe' => 'b', 'tage' => ['di'], 'fremd' => 'x'], 'projekt-job', null, 'Runde 1');
check('M2 draft(): a DRAFT from project code — its title, the actor as created_by, the source\'s kind, the parameters stored NORMALIZED (unknown key dropped, the date its empty default); no newsletter of the source yet = empty content',
    $v1->state === 'draft' && $v1->title === 'Runde 1' && $v1->kind === 'service' && $v1->sourceParameters === ['gruppe' => 'b', 'tage' => ['di'], 'ab' => '']
    && $nlRow($v1->id)['created_by'] === 'projekt-job' && $nlRow($v1->id)['blocks'] === '[]', json_encode($v1->sourceParameters));
$tpl = $mkNl('Vorlage Runde', 'param', NewsletterView::BASIS_SERVICE, [['type' => 'heading', 'text' => 'Ihre Runde'], ['type' => 'divider']]);
$tpl->setSender(4, 'Eva Vorlage', 'eva@muster.ch', 'max.muster', new DateTimeImmutable());
DI::getUnifiedEntityManager()->persist($tpl);
DI::getUnifiedEntityManager()->flush();
$db->update('newsletter', ['is_template' => 1], ['id' => $tpl->getId()]);   // «Als Vorlage speichern» is stage 5's
$v2 = $api->draft('param', [], 'projekt-job', (int) $tpl->getId());
check('M3 draft() from a TEMPLATE ($copyOf): subject and blocks copied — «Senden als» NOT (NEWSLETTER-SENDER-001: whoever sends the draft signs it) —, its own secret, no template itself; the title «<source label> <date>» when none is given',
    $nlRow($v2->id)['blocks'] === $nlRow((int) $tpl->getId())['blocks'] && $nlRow($v2->id)['subject'] === 'Woche 51 für {name}' && $nlRow($v2->id)['sender_name'] === '' && $nlRow($v2->id)['sender_email'] === '' && $nlRow($v2->id)['sender_user_id'] === null
    && (int) $nlRow($v2->id)['is_template'] === 0 && $nlRow($v2->id)['secret'] !== $nlRow((int) $tpl->getId())['secret'] && $v2->title === 'Runde ' . date('d.m.Y'));
$noneYet = $api->lastOfSource('param');
$vEmpty  = $api->draft('param', ['gruppe' => 'b'], 'projekt-job');
check('M4 F-24: draft() without $copyOf copies the newest newsletter of the source whose send has STARTED — drafts never (Runde 1 and the draft from the template are drafts), templates never: lastOfSource() null, the draft starts empty',
    $noneYet === null && $nlRow($vEmpty->id)['blocks'] === '[]' && $nlRow($vEmpty->id)['sender_name'] === '' && $vEmpty->id > $v2->id, json_encode([$noneYet?->id, $nlRow($vEmpty->id)['blocks']]));
$db->delete('newsletter', ['id' => $vEmpty->id]);
$v3 = $api->draft('param', ['gruppe' => 'a'], 'projekt-job', $v2->id);
check('M4b draft() with $copyOf = a draft copies that one',
    $nlRow($v3->id)['blocks'] === $nlRow($v2->id)['blocks'] && $nlRow($v3->id)['sender_name'] === '' && $v3->id > $v2->id);
check('M5 draft() refuses an unknown source and a $copyOf that names no newsletter',
    caught(fn() => $api->draft('gibts-nicht', [], 'x'), \InvalidArgumentException::class) !== null && caught(fn() => $api->draft('param', [], 'x', 999999), \OutOfBoundsException::class) !== null);
// The Art of a draft from project code (v1.1, the LAST argument): explicit > the copied newsletter's > the source's default.
$custTpl = $mkNl('Vorlage Kunden', 'send', NewsletterView::BASIS_OPT_IN);
$db->update('newsletter', ['is_template' => 1, 'basis' => 'customer'], ['id' => $custTpl->getId()]);   // written before ADR-063
$optTpl  = $mkNl('Vorlage Werbung', 'send', NewsletterView::BASIS_OPT_IN);
$db->update('newsletter', ['is_template' => 1], ['id' => $optTpl->getId()]);
$bCount    = $countNl();
$bBad      = caught(fn() => $api->draft('param', [], 'projekt-job', null, '', 'werbung'), \InvalidArgumentException::class);
$bBadCount = $countNl();
$bExplicit = $api->draft('param', [], 'projekt-job', null, '', 'customer');
$bCopied   = $api->draft('param', [], 'projekt-job', (int) $custTpl->getId());
$bOpt      = $api->draft('param', [], 'projekt-job', (int) $optTpl->getId());
$bBoth     = $api->draft('param', [], 'projekt-job', (int) $optTpl->getId(), '', 'service');
check('M5b draft() and the Art (v1.1): the source\'s default without a copy (param is service → «Mitteilung»); an explicit $basis; the copied newsletter\'s Art beats the source\'s default (an advertising template onto a service source); an explicit $basis beats the copy; kind derived; an unknown Art refused, nothing stored. v1.2: «customer» — asked for or copied from a stored row — is written as opt_in',
    $v1->basis === 'service' && $bExplicit->basis === 'opt_in' && $bExplicit->kind === 'marketing' && $nlRow($bExplicit->id)['basis'] === 'opt_in'
    && $bCopied->basis === 'opt_in' && $nlRow($bCopied->id)['basis'] === 'opt_in' && $bOpt->basis === 'opt_in' && $bBoth->basis === 'service' && $nlRow($bBoth->id)['kind'] === 'service'
    && $bBad !== null && $bBad->getMessage() === 'Die Art «werbung» gibt es nicht.' && $bBadCount === $bCount,
    json_encode([$v1->basis, $bExplicit->basis, $bCopied->basis, $bBoth->basis, $bBad?->getMessage()], JSON_UNESCAPED_UNICODE));
$db->executeStatement('DELETE FROM newsletter WHERE id IN (?, ?, ?, ?, ?, ?)', [$bExplicit->id, $bCopied->id, $bOpt->id, $bBoth->id, (int) $custTpl->getId(), (int) $optTpl->getId()]);
$pNl = $entity($v3->id);
HarnessParamSource::$checked = [];
HarnessParamSource::$checkedIds = [];
$okP = $mk()->check()->check($pNl);
check('M6 ChecksParameters (addendum 2) is asked with the NORMALIZED parameters AND the newsletter id (F-15); fine parameters block nothing (1 recipient)',
    $okP->problems === [] && $okP->recipients === 1 && HarnessParamSource::$checked === [['gruppe' => 'a', 'tage' => [], 'ab' => '']]
    && HarnessParamSource::$checkedIds === [$v3->id], json_encode([$okP->problems, HarnessParamSource::$checked, HarnessParamSource::$checkedIds], JSON_UNESCAPED_UNICODE));
HarnessParamSource::$checkedIds = [];
(new LiveList(RecipientSources::fromModules(DI::getModuleManager())))->problems(new Newsletter('Noch keine Zeile', 'param', NewsletterView::BASIS_SERVICE, 'max.muster', new DateTimeImmutable()));
check('M6b … a newsletter that is no row yet (a check before the draft exists) hands the id null (F-15)',
    HarnessParamSource::$checkedIds === [null], json_encode(HarnessParamSource::$checkedIds));
$pNl->setSourceParameters(['gruppe' => 'gesperrt'], 'max.muster', new DateTimeImmutable());
DI::getUnifiedEntityManager()->persist($pNl);
DI::getUnifiedEntityManager()->flush();
$blockedP = $mk()->check()->check($pNl);
$refusedP = caught(fn() => $mk()->send($pNl, 'max.muster'), SendRefused::class);
HarnessParamSource::$throw = true;
$throwP = $mk()->check()->check($pNl);
HarnessParamSource::$throw = false;
check('M7 the source\'s problems are BLOCKING (not «Liste leer» on top); «Senden» refuses them and freezes nothing; a throwing check reads «Empfängerliste konnte nicht berechnet werden: …»',
    in_array('Die Gruppe «Gesperrt» bekommt keine Post.', $blockedP->problems, true) && !in_array('Die Empfängerliste ist leer.', $blockedP->problems, true)
    && $refusedP !== null && in_array('Die Gruppe «Gesperrt» bekommt keine Post.', $refusedP->problems, true) && $rowsOf($v3->id) === [] && $nlRow($v3->id)['state'] === 'draft'
    && in_array('Empfängerliste konnte nicht berechnet werden: Runde unbekannt', $throwP->problems, true), json_encode([$blockedP->problems, $throwP->problems], JSON_UNESCAPED_UNICODE));
$pNl->setSourceParameters(['gruppe' => 'a'], 'max.muster', new DateTimeImmutable());
DI::getUnifiedEntityManager()->persist($pNl);
DI::getUnifiedEntityManager()->flush();
$probs = static fn(array $o) => $mk($o)->check()->check($pNl)->problems;
check('M8 the installation part of the pre-send check (decision 5), each blocking: mail not configured, an empty fromAddress, the automatic sending never ran / not for a while / switched off; a source that throws',
    $probs(['setup' => new MailSetup(false, 'x@example.ch')]) === [MailSetup::NOT_CONFIGURED]
    && $probs(['setup' => new MailSetup(true, '')]) === [MailSetup::NO_FROM]
    && str_contains(implode(' ', $probs(['lastPass' => static fn(): ?array => null])), 'noch nie gelaufen')
    && str_contains(implode(' ', $probs(['lastPass' => static fn(): ?array => ['at' => date(DATE_ATOM, time() - 600)]])), 'läuft nicht (letzter Durchgang')
    && $probs(['lastPass' => static fn(): ?array => ['at' => date(DATE_ATOM, time() - 60)]]) === []
    && str_contains(implode(' ', $probs(['jobOn' => static fn(): bool => false])), 'ausgeschaltet')
    && in_array('Empfängerliste konnte nicht berechnet werden: Datenbank weg', $mk()->check()->check($mkNl('Kaputt', 'kaputt', 'service'))->problems, true));

$sM  = $mk();
$at  = new DateTimeImmutable('+1 hour');
$sM->send($pNl, 'eva.planer', $at);
$scheduledRow = $nlRow($v3->id);
$sM->unschedule($entity($v3->id), 'eva.planer');
$draftAgain = $nlRow($v3->id);
$sM->send($entity($v3->id), 'eva.planer', $at, null, new SenderIdentity('Eva Planer', 'eva.planer@muster.ch'), 7);
$plannedSender = $nlRow($v3->id);
$runJob($sA);
$notYet = $nlRow($v3->id)['state'];
HarnessParamSource::$throw = true;
$dueRefused = $runJob($sA, $at->modify('+1 minute'));
$stillScheduled = $nlRow($v3->id)['state'];
HarnessParamSource::$throw = false;
$runJob($sA, $at->modify('+2 minutes'));
check('M9 «Senden am …» (S1): `scheduled` with its time, nothing frozen; «Planung aufheben» → draft again',
    $scheduledRow['state'] === 'scheduled' && $scheduledRow['scheduled_at'] === $at->format('Y-m-d H:i:s') && $draftAgain['state'] === 'draft' && $draftAgain['scheduled_at'] === null);
check('M10 the job freezes it at its DUE TIME only: not before; at due time a source that refuses leaves it `scheduled` (the pass is `done`, nothing frozen) and the next pass starts it — the frozen rows, `recipients-frozen` before `sending`, the scheduler\'s name kept; «Senden als» chosen at «planen» stored with the schedule, kept by the due freeze and on the outbox row',
    $notYet === 'scheduled' && $dueRefused->isDone() && $stillScheduled === 'scheduled' && $nlRow($v3->id)['state'] === 'sending'
    && count($rowsOf($v3->id)) === 1 && HarnessEventLog::of($v3->id) === ['recipients-frozen', 'queued'] && $nlRow($v3->id)['updated_by'] === 'eva.planer'
    && $plannedSender['sender_name'] === 'Eva Planer' && (int) $plannedSender['sender_user_id'] === 7
    && $nlRow($v3->id)['sender_name'] === 'Eva Planer' && $nlRow($v3->id)['sender_email'] === 'eva.planer@muster.ch' && (int) $nlRow($v3->id)['sender_user_id'] === 7
    && ($outbox($v3->id)[0]['sender_name'] ?? '') === 'Eva Planer' && ($outbox($v3->id)[0]['sender_email'] ?? '') === 'eva.planer@muster.ch',
    json_encode([$notYet, $stillScheduled, $nlRow($v3->id)['state'], HarnessEventLog::of($v3->id)]));
check('M11 «Planung aufheben» is refused once the send has begun', caught(fn() => $sM->unschedule($entity($v3->id), 'x'), SendRefused::class) !== null);
// F-24 — «wie letzter Newsletter» once a send of the source has STARTED; the lookups a project calls.
$lastP  = $api->lastOfSource('param');
$likeP  = $api->draft('param', ['gruppe' => 'b'], 'projekt-job');
$lastP2 = $api->lastOfSource('param');
$tplIds = array_map(static fn(NewsletterView $v): int => $v->id, $api->templates());
$tplDb  = array_map('intval', $db->fetchFirstColumn('SELECT id FROM newsletter WHERE is_template = 1 ORDER BY id DESC'));
check('M11b F-24: lastOfSource() = the newest newsletter of the source whose send has started (v3, sending) — exactly what draft() copies without $copyOf; the new draft (newer, a draft) does not replace it; lastOfSource() of a source without one: null',
    $lastP?->id === $v3->id && $lastP->sendStartedAt !== null && $nlRow($likeP->id)['blocks'] === $nlRow($v3->id)['blocks']
    && $nlRow($v3->id)['sender_name'] === 'Eva Planer' && $nlRow($likeP->id)['sender_name'] === '' && $nlRow($likeP->id)['sender_user_id'] === null
    && $lastP2?->id === $v3->id && $api->lastOfSource('gibts-nicht') === null, json_encode([$lastP?->id, $lastP2?->id, $v3->id]));
check('M11c F-24: templates() — every template as a NewsletterView, the newest first (a project finds one by its title and hands its id to draft())',
    $tplIds === $tplDb && in_array((int) $tpl->getId(), $tplIds, true) && array_values(array_filter($api->templates(), static fn(NewsletterView $v): bool => $v->title === 'Vorlage Runde'))[0]->id === (int) $tpl->getId(),
    json_encode([$tplIds, $tplDb]));
$db->delete('newsletter', ['id' => $likeP->id]);
$testRowsBefore = (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE state = 'test'");
$noMail = new DraftMails(new NewsletterRenderer(MailEnvironment::fromModules(DI::getModuleManager(), $baseUrl, new HarnessImages())), DI::getUnifiedEntityManager(), null, null, null, new MailSetup(false, ''));
$noMailE = caught(fn() => $noMail->sendTest($entity($v2->id), 'test@muster.ch'), \RuntimeException::class);
check('M12 the test mail checks «mail configured» BEFORE it writes its test row (bauplan stage 3): refused with the reason, no row left behind',
    $noMailE !== null && $noMailE->getMessage() === MailSetup::NOT_CONFIGURED && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE state = 'test'") === $testRowsBefore
    && $noMail->mailProblems() === [MailSetup::NOT_CONFIGURED]);

// ── DD. deleteDraft() ────────────────────────────────────────────────────

echo "DD. Newsletters::deleteDraft() (2026-12-20): one unit of work with the project's own record, judged under the row's lock\n";
// Two windows = two EntityManagers with a connection each, so a wait is seen as «lock wait timeout» after
// 1 s. The harness's own EntityManager stays out of it: a rollback would detach what other sections hold.
$ddEm = static function (): UnifiedEntityManager {
    $own = new UnifiedEntityManager(DI::getDataSourceResolver());
    (fn() => $this->connection()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1'))->call($own->getRepository(Newsletter::class));

    return $own;
};
/** Runs $fn with $as as the request's EntityManager. */
$ddAs = static function (UnifiedEntityManager $as, callable $fn): mixed {
    DI::getUnifiedEntityManager();
    $swap = static fn(UnifiedEntityManager $to): UnifiedEntityManager => (function () use ($to): UnifiedEntityManager {
        $was = $this->container['UnifiedEntityManager']->instance;
        $this->container['UnifiedEntityManager']->instance = $to;

        return $was;
    })->call(DI::getInstance());
    $was = $swap($as);
    try { return $fn(); } finally { $swap($was); }
};
$ddOne = $ddEm();
$ddTwo = $ddEm();
$ddIds = [];
/** A draft with one manual exclusion and one test row. */
$ddDraft = static function (string $title) use ($ddAs, $ddEm, $mkNl, $cand, &$ddIds): int {
    $own = $ddEm();   // no window has the new draft loaded
    $id  = (int) $ddAs($own, static fn(): Newsletter => $mkNl($title, 'send', NewsletterView::BASIS_OPT_IN))->getId();
    $own->persist(new NewsletterExclusion($id, 'fritz@example.ch', '', 'projekt', new DateTimeImmutable()));
    $own->persist(NewsletterRecipient::forTest($id, $cand('anna@example.ch', 'Anna'), 'test@muster.ch', new DateTimeImmutable()));
    $own->flush();

    return $ddIds[] = $id;
};
/** What is left of it: newsletter rows / exclusions / recipient rows. */
$ddLeft = static fn(int $id): string => implode('/', [
    $db->fetchOne('SELECT COUNT(*) FROM newsletter WHERE id = ?', [$id]),
    $db->fetchOne('SELECT COUNT(*) FROM newsletter_exclusion WHERE newsletter_id = ?', [$id]),
    $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ?', [$id]),
]);
$ddDelete = static fn(UnifiedEntityManager $as, int $id): mixed => $ddAs($as, static fn() => Newsletters::create()->deleteDraft($id));
$ddWaited = static function (callable $fn): bool {
    for ($e = caught($fn, \Throwable::class); $e !== null; $e = $e->getPrevious()) {
        if ($e instanceof \Doctrine\DBAL\Exception\LockWaitTimeoutException) { return true; }
    }
    return false;
};
$ddSource = HarnessSendSource::$candidates;
HarnessSendSource::$candidates = $withYes([$cand('anna@example.ch', 'Anna')]);

$ddGone = $ddDraft('Weg');
$ddStay = $ddDraft('Bleibt');
$ddDelete($ddOne, $ddGone);
check('DD1 a draft goes with its exclusion and its test row, another draft keeps its own; the same id again and an id that never was: no error, nothing touched',
    $ddLeft($ddGone) === '0/0/0' && $ddLeft($ddStay) === '1/1/1' && caught(fn() => $ddDelete($ddOne, $ddGone), \Throwable::class) === null
    && caught(fn() => $ddDelete($ddOne, 999999), \Throwable::class) === null && $ddLeft($ddStay) === '1/1/1', $ddLeft($ddGone) . ' ' . $ddLeft($ddStay));

$ddSaid = [];
foreach ([['state' => 'scheduled'], ['state' => 'sending'], ['state' => 'sent'], ['state' => 'closed'], ['state' => 'draft', 'send_started_at' => date('Y-m-d H:i:s')], ['state' => 'draft', 'send_started_at' => null, 'is_template' => 1]] as $ddRow) {
    $db->update('newsletter', $ddRow, ['id' => $ddStay]);
    $ddSaid[] = caught(fn() => $ddDelete($ddOne, $ddStay), \LogicException::class)?->getMessage() . ' ' . $ddLeft($ddStay);
}
check('DD2 refused, nothing deleted: scheduled, sending, sent, closed, a draft whose freeze has begun, a template',
    $ddSaid === array_fill(0, 6, 'Nur ein Entwurf kann gelöscht werden. 1/1/1'), json_encode($ddSaid, JSON_UNESCAPED_UNICODE));
$ddAs($ddOne, static fn() => \Z77\Module\Newsletter\Editing\NewsletterDrafts::create()->delete($ddStay));
check('DD3 … the screens\' «Löschen …» — the same rule — takes the template, with what it owns', $ddLeft($ddStay) === '0/0/0', $ddLeft($ddStay));

// The project's own record: any Doctrine entity of the installation stands in for it.
$ddRecord = static function (string $email) use ($ddOne): NewsletterSuppression {
    $row = new NewsletterSuppression($email, NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1', new DateTimeImmutable());
    $ddOne->persist($row);
    $ddOne->flush();

    return $row;
};
$ddHas   = static fn(string $email): bool => (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_suppression WHERE email = ?', [$email]) === 1;
$ddBoth  = $ddDraft('Mit Auftrag');
$ddJob   = $ddRecord('auftrag1@dd.example');
$ddSeen  = '';
$ddOne->getTransaction(NewsletterSuppression::class)->run(function () use ($ddOne, $ddJob, $ddBoth, $ddDelete, $ddLeft, &$ddSeen): void {
    $ddDelete($ddOne, $ddBoth);
    $ddSeen = $ddLeft($ddBoth);   // another connection: not committed yet
    $ddOne->remove($ddJob);
});
$ddGoneBoth = $ddLeft($ddBoth) . (int) $ddHas('auftrag1@dd.example');
$ddKept  = $ddDraft('Bleibt mit Auftrag');
$ddJob   = $ddRecord('auftrag2@dd.example');
$ddBroke = caught(fn() => $ddOne->getTransaction(NewsletterSuppression::class)->run(function () use ($ddOne, $ddJob, $ddKept, $ddDelete): void {
    $ddDelete($ddOne, $ddKept);
    $ddOne->remove($ddJob);
    $ddOne->flush();
    throw new \DomainException('der Auftrag geht doch nicht');
}), \DomainException::class);
$ddKeptBoth = $ddLeft($ddKept) . (int) $ddHas('auftrag2@dd.example');
check('DD4 inside the project\'s unit of work: both go at its commit (another connection sees the draft until then); an exception after the deletion brings BOTH back, with the exclusion and the test row',
    $ddSeen === '1/1/1' && $ddGoneBoth === '0/0/00' && $ddBroke !== null && $ddKeptBoth === '1/1/11', json_encode([$ddSeen, $ddGoneBoth, $ddKeptBoth]));
$db->update('newsletter', ['state' => 'scheduled'], ['id' => $ddKept]);
$ddJob     = $ddOne->getRepository(NewsletterSuppression::class)->findOneBy(['email' => 'auftrag2@dd.example']);
$ddSwallow = caught(fn() => $ddOne->getTransaction(NewsletterSuppression::class)->run(function () use ($ddOne, $ddJob, $ddKept, $ddDelete): void {
    $ddOne->remove($ddJob);
    $ddOne->flush();
    caught(fn() => $ddDelete($ddOne, $ddKept), \LogicException::class);   // refused, and the project goes on
}), \Z77\Persistence\Exception\TransactionRolledBackException::class);
check('DD5 a refusal inside it, caught and ignored: the project\'s record is not deleted alone — the unit of work ends in TransactionRolledBackException',
    $ddSwallow !== null && $ddHas('auftrag2@dd.example') && $ddLeft($ddKept) === '1/1/1', $ddLeft($ddKept));

// Window 1 deletes, window 2 sends.
$ddRace  = $ddDraft('Wettlauf');
$ddSend  = static fn(?DateTimeImmutable $at = null): int => $ddAs($ddTwo, static fn(): int => $mk()->send($ddTwo->getRepository(Newsletter::class)->fresh($ddRace) ?? throw new \OutOfBoundsException('gone'), 'max.muster', $at));
$ddHeld  = [];
$ddTwo->getRepository(Newsletter::class)->fresh($ddRace);   // window 2 has it open as a draft
$ddOne->getTransaction(Newsletter::class)->run(function () use ($ddOne, $ddRace, $ddDelete, $ddSend, $ddWaited, &$ddHeld): void {
    $ddDelete($ddOne, $ddRace);
    $ddHeld = [$ddWaited(fn() => $ddSend(new DateTimeImmutable('+1 hour'))), $ddWaited(fn() => $ddSend())];
});
$ddLate = $ddTwo->getRepository(Newsletter::class);
check('DD6 THE LOCK, the deletion first: «Senden am …» and «Senden» of another window wait for it (1 s here, then given up); after its commit neither transition finds a draft — nothing scheduled, nothing frozen',
    $ddHeld === [true, true] && !$ddLate->schedule($ddRace, new DateTimeImmutable('+1 hour'), '', 'max.muster', new DateTimeImmutable())
    && !$ddLate->claimFreeze($ddRace, 'draft', '', 'max.muster', new DateTimeImmutable()) && $ddLeft($ddRace) === '0/0/0', json_encode([$ddHeld, $ddLeft($ddRace)]));

// Window 2 sends first.
$ddRace2   = $ddDraft('Wettlauf 2');
$ddBlocked = false;
$ddTwo->getTransaction(Newsletter::class)->run(function () use ($ddOne, $ddTwo, $ddRace2, $ddDelete, $ddWaited, $cand, &$ddBlocked): void {
    $ddTwo->getRepository(Newsletter::class)->claimFreeze($ddRace2, 'draft', '', 'max.muster', new DateTimeImmutable());
    $ddTwo->persist(new NewsletterRecipient($ddRace2, $cand('anna@example.ch', 'Anna'), new DateTimeImmutable()));
    $ddTwo->flush();
    $ddBlocked = $ddWaited(fn() => $ddDelete($ddOne, $ddRace2));
});
$ddAfter = caught(fn() => $ddDelete($ddOne, $ddRace2), \LogicException::class);
$ddStale = $ddDraft('Alte Sicht');
$ddOld   = '';
$ddLook  = function () use ($ddOne, $ddTwo, $ddStale, $ddDelete, &$ddOld): void {
    $ddOld = $ddOne->getRepository(Newsletter::class)->fresh($ddStale)->getState();   // the unit of work has read «draft» …
    $ddTwo->getRepository(Newsletter::class)->schedule($ddStale, new DateTimeImmutable('+1 hour'), '', 'max.muster', new DateTimeImmutable());
    $ddDelete($ddOne, $ddStale);
};
$ddNow   = caught(fn() => $ddOne->getTransaction(Newsletter::class)->run($ddLook), \LogicException::class);
check('DD7 THE LOCK, the send first: the deletion waits for a freeze that is not committed yet and is refused after it, the frozen row stays; a send scheduled after the unit of work had READ the draft is seen all the same — refused',
    $ddBlocked && $ddAfter !== null && $ddLeft($ddRace2) === '1/1/2' && $ddOld === 'draft' && $ddNow?->getMessage() === 'Nur ein Entwurf kann gelöscht werden.' && $nlRow($ddStale)['state'] === 'scheduled',
    json_encode([$ddBlocked, $ddAfter?->getMessage(), $ddLeft($ddRace2), $ddOld, $ddNow?->getMessage(), $nlRow($ddStale)['state'] ?? null], JSON_UNESCAPED_UNICODE));
foreach (['newsletter' => 'id', 'newsletter_exclusion' => 'newsletter_id', 'newsletter_recipient' => 'newsletter_id'] as $ddTable => $ddColumn) {
    $db->executeStatement("DELETE FROM {$ddTable} WHERE {$ddColumn} IN (" . implode(',', $ddIds) . ')');
}
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email LIKE '%@dd.example'");
HarnessSendSource::$candidates = $ddSource;

// ── U. the token API ─────────────────────────────────────────────────────

echo "U. The token API (stage 4): resolveToken(), find(), recipients()\n";
$api     = Newsletters::create();
$unsubs  = Unsubscriptions::create();
$tokA    = $entity($aId)->tokens();
$bertId  = (int) ($rowOf($aId, 'bert@example.ch')['id'] ?? 0);
$annaTestId = (int) $db->fetchOne("SELECT id FROM newsletter_recipient WHERE newsletter_id = ? AND state = 'test'", [$aId]);
$acc = $api->resolveToken($tokA->token($bertId, RecipientTokens::PURPOSE_LINK));
check('U1 a LINK token resolves: the recipient and the newsletter as views, open (sent, not closed), no test — mayChange()',
    $acc instanceof RecipientAccess && $acc->recipient->id === $bertId && $acc->recipient->email === 'bert@example.ch' && $acc->newsletter->id === $aId
    && $acc->newsletter->state === 'sent' && $acc->isOpen && !$acc->isTest && $acc->mayChange());
$bertLink  = $tokA->token($bertId, RecipientTokens::PURPOSE_LINK);
$bertUnsub = $tokA->token($bertId, RecipientTokens::PURPOSE_UNSUBSCRIBE);
$tampered  = substr($bertLink, 0, -1) . (str_ends_with($bertLink, 'A') ? 'B' : 'A');
$foreign   = (new RecipientTokens(RecipientTokens::newSecret()))->token($bertId, RecipientTokens::PURPOSE_LINK);
check('U2 null for: an UNSUBSCRIBE token at a recipient link and a link token at the unsubscribe page (purposes separated), a TAMPERED token, the signature of another secret, an unknown row, the PREVIEW token, malformed',
    $api->resolveToken($bertUnsub) === null && $unsubs->resolve($bertLink) === null && $unsubs->resolve($bertUnsub) !== null
    && $api->resolveToken($tampered) === null && $api->resolveToken($foreign) === null
    && $api->resolveToken($tokA->token(999999, RecipientTokens::PURPOSE_LINK)) === null
    && $api->resolveToken(RecipientTokens::PREVIEW_TOKEN) === null && $unsubs->resolve(RecipientTokens::PREVIEW_TOKEN) === null
    && $api->resolveToken($bertId . '.') === null && $api->resolveToken($bertLink . 'x') === null);
$testAcc  = $api->resolveToken($tokA->token($annaTestId, RecipientTokens::PURPOSE_TEST));
$testUns  = $unsubs->resolve($tokA->token($annaTestId, RecipientTokens::PURPOSE_TEST));
check('U3 a TEST token (the test mail\'s row) resolves at both routes with isTest — open, but mayChange() false; the test row is that row (state `test`)',
    $testAcc !== null && $testAcc->isTest && $testAcc->isOpen && !$testAcc->mayChange() && $testAcc->recipient->id === $annaTestId
    && $testAcc->recipient->state === 'test' && $testUns !== null && $testUns->isTest && $annaTestId > 0);
$c1Id   = (int) ($rowOf($cId, 'c1@example.org')['id'] ?? 0);
$c1Link = $entity($cId)->tokens()->token($c1Id, RecipientTokens::PURPOSE_LINK);
$openBefore = $api->resolveToken($c1Link)?->isOpen;
$db->update('newsletter', ['links_until' => (new DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s')], ['id' => $cId]);
$openUntil = $api->resolveToken($c1Link)?->isOpen;
$db->update('newsletter', ['links_until' => (new DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s')], ['id' => $cId]);
$afterUntil = $api->resolveToken($c1Link);
$db->update('newsletter', ['links_until' => null], ['id' => $cId]);
$api->close($cId, 'max.muster');
$afterClose = $api->resolveToken($c1Link);
check('U4 isOpen: before close() true, before links_until true, PAST links_until false (even before the job closes it), after close() false — the link still resolves, mayChange() false',
    $openBefore === true && $openUntil === true && $afterUntil !== null && !$afterUntil->isOpen && !$afterUntil->mayChange()
    && $afterClose !== null && !$afterClose->isOpen && !$afterClose->isTest && !$afterClose->mayChange() && $afterClose->newsletter->state === 'closed');
$lenaId = (int) ($rowOf($rId, 'lena@example.ch')['id'] ?? 0);
$lena   = $api->resolveToken($entity($rId)->tokens()->token($lenaId, RecipientTokens::PURPOSE_LINK));
check('U5 a link of a send under a REDIRECT (a test send, decision 12) resolves with isTest — nothing may change',
    $lena !== null && $lena->isTest && $lena->newsletter->isTestSend && !$lena->mayChange());
$found = $api->find($aId);
$unsentId = (int) $mkNl('Ohne Versand', 'send', 'opt_in')->getId();
$list  = $api->recipients($aId);
$ids   = array_map(fn(RecipientView $r) => $r->id, is_array($list) ? $list : iterator_to_array($list, false));
check('U6 find(): the view as the database has it (unknown → null); recipients(): the 11 FROZEN rows in id order, included and excluded — never the test row; nothing before the freeze, nothing for an unknown id',
    $found !== null && $found->id === $aId && $found->state === 'sent' && $api->find(999999) === null
    && count($ids) === 11 && $ids === array_map('intval', array_column($rowsOf($aId), 'id')) && !in_array($annaTestId, $ids, true)
    && iterator_to_array((function () use ($api, $unsentId) { yield from $api->recipients($unsentId); })(), false) === []
    && iterator_to_array((function () use ($api) { yield from $api->recipients(999999); })(), false) === [],
    json_encode([$found?->state, count($ids)]));
$d4Id = (int) ($rowOf($dId, 'd4@example.org')['id'] ?? 0);
$d4Unsub = $entity($dId)->tokens()->token($d4Id, RecipientTokens::PURPOSE_UNSUBSCRIBE);
$beforeAnon = $unsubs->resolve($d4Unsub) !== null;
$db->executeStatement("UPDATE newsletter_recipient SET anonymized_at = NOW(), email = CONCAT('anonymized-', id, '@invalid') WHERE id = ?", [$d4Id]);
check('U7 an ANONYMISED row (decision 15) resolves to null — nobody is left to open a link for',
    $beforeAnon && $unsubs->resolve($d4Unsub) === null && $api->resolveToken($entity($dId)->tokens()->token($d4Id, RecipientTokens::PURPOSE_LINK)) === null);

// ── W. the unsubscribe link (service) ────────────────────────────────────

echo "W. The unsubscribe link: suppression + subscriber state, the event once, test links write nothing (criterion 6)\n";
$em = DI::getUnifiedEntityManager();
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email IN ('bert@example.ch', 'kaputt@example.ch')");   // this section records them itself
$em->persist(new NewsletterSubscriber('Bert@Example.ch', 'Bert', 'de', 'Messe 2026', new DateTimeImmutable('-1 year'), 'import', new DateTimeImmutable('-1 year')));
$em->flush();
$suppCount = static fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_suppression');
HarnessEventLog::$unsubscribed = [];
HarnessEventLog::$events = [];
check('W0 before: the page would show the button (bert is no unsubscribed address)', !$unsubs->isUnsubscribed('bert@example.ch'));
$w1 = $unsubs->unsubscribe($bertUnsub);
$bertSupp = $db->fetchAssociative("SELECT reason, origin FROM newsletter_suppression WHERE email = 'bert@example.ch'");
$bertSub  = $db->fetchAssociative("SELECT state, unsubscribed_at FROM newsletter_subscriber WHERE email = 'bert@example.ch'");
check('W1 unsubscribe(): `done` — the suppression row `unsubscribed` with origin newsletter:<id>, the subscriber row `unsubscribed` with its time, the `unsubscribed` event ONCE with the address and the recipient',
    $w1 === Unsubscriptions::DONE && $bertSupp === ['reason' => 'unsubscribed', 'origin' => "newsletter:{$aId}"]
    && ($bertSub['state'] ?? '') === 'unsubscribed' && ($bertSub['unsubscribed_at'] ?? null) !== null
    && HarnessEventLog::$unsubscribed === ["bert@example.ch|{$bertId}"] && HarnessEventLog::$events === ["unsubscribed:{$aId}"] && $unsubs->isUnsubscribed('bert@example.ch'),
    json_encode([$w1, $bertSupp, $bertSub, HarnessEventLog::$unsubscribed]));
$countBefore = $suppCount();
$w2 = $unsubs->unsubscribe($bertUnsub);
check('W2 IDEMPOTENT: a second POST is `already` — no row, no event, the first time kept',
    $w2 === Unsubscriptions::ALREADY && $suppCount() === $countBefore && count(HarnessEventLog::$unsubscribed) === 1
    && $db->fetchOne("SELECT unsubscribed_at FROM newsletter_subscriber WHERE email = 'bert@example.ch'") === $bertSub['unsubscribed_at']);
$w3 = $unsubs->unsubscribe($tokA->token($annaTestId, RecipientTokens::PURPOSE_TEST));
$w3b = $unsubs->unsubscribe($entity($rId)->tokens()->token($lenaId, RecipientTokens::PURPOSE_UNSUBSCRIBE));
check('W3 a TEST link writes nothing — the test mail\'s token and a send under a redirect: `test`, no row, no event',
    $w3 === Unsubscriptions::TEST && $w3b === Unsubscriptions::TEST && $suppCount() === $countBefore && count(HarnessEventLog::$unsubscribed) === 1
    && !$unsubs->isUnsubscribed('anna@example.ch') && !$unsubs->isUnsubscribed('lena@example.ch'));
check('W4 an unknown link is `invalid` and writes nothing (tampered, preview, another purpose)',
    $unsubs->unsubscribe($tampered) === Unsubscriptions::INVALID && $unsubs->unsubscribe(RecipientTokens::PREVIEW_TOKEN) === Unsubscriptions::INVALID
    && $unsubs->unsubscribe($bertLink) === Unsubscriptions::INVALID && $suppCount() === $countBefore);
$d1Id = (int) ($rowOf($dId, 'd1@example.org')['id'] ?? 0);
$w5 = $unsubs->unsubscribe($entity($dId)->tokens()->token($d1Id, RecipientTokens::PURPOSE_UNSUBSCRIBE));
check('W5 the unsubscribe link lives as long as the recipient row: a CLOSED newsletter\'s link still unsubscribes',
    $w5 === Unsubscriptions::DONE && $db->fetchOne("SELECT reason FROM newsletter_suppression WHERE email = 'd1@example.org'") === 'unsubscribed');
$em->persist(new NewsletterSubscriber('kaputt@example.ch', 'Kaputt', 'de', 'Messe 2026', null, 'import', new DateTimeImmutable()));
$em->flush();
$kaputtUnsub = $tokA->token($kaputtId, RecipientTokens::PURPOSE_UNSUBSCRIBE);
$w6 = $unsubs->unsubscribe($kaputtUnsub);
check('W6 an address already BLOCKED (undeliverable) keeps the wider reason; its active subscriber row is unsubscribed — that is a change: `done`, one event',
    $w6 === Unsubscriptions::DONE && $db->fetchOne("SELECT reason FROM newsletter_suppression WHERE email = 'kaputt@example.ch'") === 'undeliverable'
    && $db->fetchOne("SELECT state FROM newsletter_subscriber WHERE email = 'kaputt@example.ch'") === 'unsubscribed' && $unsubs->unsubscribe($kaputtUnsub) === Unsubscriptions::ALREADY);
check('W6a the record keeps where the «no» came from: `refused_source` newsletter:<id> for bert (the second POST changed nothing) and for the blocked address',
    $db->fetchOne("SELECT refused_source FROM newsletter_subscriber WHERE email = 'bert@example.ch'") === "newsletter:{$aId}"
    && $db->fetchOne("SELECT refused_source FROM newsletter_subscriber WHERE email = 'kaputt@example.ch'") === "newsletter:{$aId}");
HarnessSendSource::$candidates = $withYes([$cand('bert@example.ch', 'Bert'), $cand('xaver@example.ch', 'Xaver')]);
$nU = $mkNl('Nach der Abmeldung', 'send', NewsletterView::BASIS_OPT_IN);
$uId = (int) $nU->getId();
$sA->send($nU, 'max.muster');
check('W7 CRITERION 6: the next newsletter skips the unsubscribed address with its reason — bert frozen `excluded` «abgemeldet», xaver pending',
    ($rowOf($uId, 'bert@example.ch')['state'] ?? '') === 'excluded' && ($rowOf($uId, 'bert@example.ch')['excluded_reason'] ?? '') === Exclusions::UNSUBSCRIBED
    && ($rowOf($uId, 'xaver@example.ch')['state'] ?? '') === 'pending');
$reserved = DI::getModuleManager()->getReservedRoutes();
check('W8 the routes are the ones the mail carries: reserved `/abmelden` → page, `/abmelden/bestaetigen` → confirm (module newsletter, group main, controller unsubscribe) = NewsletterRenderer::UNSUBSCRIBE_PAGE / _POST without `/{token}`',
    NewsletterRenderer::UNSUBSCRIBE_PAGE === '/abmelden/{token}' && NewsletterRenderer::UNSUBSCRIBE_POST === '/abmelden/bestaetigen/{token}'
    && ($reserved['/abmelden']['action'] ?? '') === 'page' && ($reserved['/abmelden/bestaetigen']['action'] ?? '') === 'confirm'
    && ($reserved['/abmelden']['module'] ?? '') === 'newsletter' && ($reserved['/abmelden']['controller'] ?? '') === 'unsubscribe' && ($reserved['/abmelden']['group'] ?? '') === 'main'
    && !($reserved['/abmelden']['stateless'] ?? true), json_encode($reserved));
$handler = static function (string $action): ControllerHandler {
    $h = new ControllerHandler(DI::getModuleManager());
    $h->hasController('newsletter', 'main', 'unsubscribe');
    $h->hasAction($action);
    $h->lock();
    return $h;
};
$pageRef    = new \ReflectionMethod(UnsubscribeController::class, 'pageAction');
$confirmRef = new \ReflectionMethod(UnsubscribeController::class, 'confirmAction');
check('W9 the page is #[Stateless] WITHOUT #[HttpMethod] (addendum 7) and boots stateless (guest by the module\'s `controllers`); the POST is #[CapabilityPost] (session-free, cookies dropped by the kernel) and carries neither #[Stateless] nor #[Csrf] nor #[HttpMethod] (its GET → 303)',
    StatelessAction::applies($handler('page'), DI::getModuleManager()) && !StatelessAction::applies($handler('confirm'), DI::getModuleManager())
    && !CapabilityPostAction::applies($handler('page'), DI::getModuleManager()) && CapabilityPostAction::applies($handler('confirm'), DI::getModuleManager())
    && $pageRef->getAttributes(Stateless::class) !== [] && $pageRef->getAttributes(HttpMethod::class) === []
    && $confirmRef->getAttributes(CapabilityPost::class) !== []
    && $confirmRef->getAttributes(Stateless::class) === [] && $confirmRef->getAttributes(Csrf::class) === [] && $confirmRef->getAttributes(HttpMethod::class) === []
    && AuthService::requiredRole(AuthRole::EDITOR, DI::getModuleManager()->getModuleConfig('newsletter')?->get('controllers') ?? [], 'main', 'UnsubscribeController', 'confirmAction') === AuthRole::GUEST);

// ── H. the public pages on the real stack ────────────────────────────────

echo "H. The public pages on the REAL stack (PHP's server, the module's reserved routes, the same database)\n";
$site = $base . '/site';
realFlowSite($site, $root, []);
mkdir($site . '/config/client', 0777, true);
file_put_contents($site . '/config/client/database.inc.php', '<?php return ' . var_export(['host' => $credentials['host'], 'port' => null, 'name' => $dbName, 'user' => $credentials['user'], 'password' => $credentials['password']], true) . ';');
// The newsletter module (with an override path for the site's listener) and a project module `shop`
// that holds the REFERENCE capability page (below).
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n"
    . "        'Z77\\\\Module\\\\Newsletter\\\\' => ['sourcePaths' => [" . var_export($site . '/override-newsletter', true) . ", \$packages . 'module-newsletter']],\n"
    . "        'Z77\\\\Module\\\\Shop\\\\' => ['sourcePaths' => [" . var_export($site . '/project/shop', true) . "]],",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'newsletter' => array (),\n    'shop' => array (),", $modules));
$siteWrite = static function (string $rel, string $content) use ($site): void {
    @mkdir(dirname($site . '/' . $rel), 0777, true);
    file_put_contents($site . '/' . $rel, $content);
};
// The site's listener writes every event to a file — the harness reads what the server process told.
$siteWrite('harness-site.php', <<<'PHP'
<?php
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Z77\\Module\\Shop\\')) {
        $file = __DIR__ . '/project/shop/src/' . str_replace('\\', '/', substr($class, strlen('Z77\\Module\\Shop\\'))) . '.php';
        if (is_file($file)) { require $file; }
    }
});
final class SiteEventLog implements \Z77\Module\Newsletter\NewsletterListener
{
    public function handle(\Z77\Module\Newsletter\NewsletterEvent $event): void
    {
        file_put_contents(ABS_BASE_PATH . '/var/events.log', $event->name . '|' . $event->email . '|' . $event->recipient?->id . "\n", FILE_APPEND);
    }
}
PHP);
$stub = (string) file_get_contents($site . '/vendor/autoload.php');
file_put_contents($site . '/vendor/autoload.php', "<?php\n\$loader = " . substr(preg_replace('/^<\?php\s*/', '', $stub), strlen('return ')) . "require_once " . var_export($site . '/harness-site.php', true) . ";\nreturn \$loader;\n");
$siteWrite('override-newsletter/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\SiteEventLog::class];");

// ── the REFERENCE capability page (bauplan stage 4) — what a project builds for its own link ──
// A project declares a recipient link `order` → /bestellung/{token} (seam 3) and serves it as TWO
// actions: the #[Stateless] GET shows and changes nothing; the separate POST resolves the token
// AGAIN and writes only when mayChange(). Answers per ADR-062 addendum 7: 303 → the GET page
// (a display-only flag), 422 a validation error (re-rendered), 409 a refusal (test link, closed),
// 404 unknown. No #[Csrf] (the token is the authority), no session, no flash: the POST carries
// #[CapabilityPost] (security.md, rule «capability POST»).
$siteWrite('project/shop/src/App/Config/shopConfig.inc.php', <<<'PHP'
<?php
use Z77\Core\Config\AuthRole;

return [
    'viewArea' => false,
    'groupDefaults' => ['main' => 'order'],   // the router admits a reserved route only into a declared group
    // seam 3: the recipient link a block reaches through MailRenderContext::linkUrl('order')
    'newsletterLinks' => ['order' => ['path' => '/bestellung/{token}', 'label' => 'Bestellseite']],
    // the GET page and its POST — two reserved routes, the token is the one content slug
    'reservedRoutes' => [
        '/bestellung'           => ['module' => 'shop', 'group' => 'main', 'controller' => 'order', 'action' => 'page'],
        '/bestellung/speichern' => ['module' => 'shop', 'group' => 'main', 'controller' => 'order', 'action' => 'save'],
        // harness only: what a #[CapabilityPost] action sees of the request's cookies and session
        '/probe'                => ['module' => 'shop', 'group' => 'main', 'controller' => 'probe', 'action' => 'check'],
    ],
    // guest: the recipient has no login — the token is checked inside the action
    'controllers' => ['main' => ['OrderController' => ['controllerRole' => AuthRole::GUEST], 'ProbeController' => ['controllerRole' => AuthRole::GUEST]]],
    // never page-cached: a page cached under one token would be served for another
    'cache' => ['enabled' => false],
];
PHP);
$siteWrite('project/shop/src/Ui/Config/layoutConfig.inc.php', <<<'PHP'
<?php
// The newsletter module's public skeleton — a project may use its own website layout instead.
return [
    'documentTpl'   => ['name' => 'html-public-skeleton', 'nameSpace' => 'Z77\\Module\\Newsletter'],
    'styleSheets'   => [],
    'levelElements' => ['head' => [], 'body' => []],
    'javascripts'   => [],
];
PHP);
$siteWrite('project/shop/src/Ui/Controllers/Main/OrderController.php', <<<'PHP'
<?php
namespace Z77\Module\Shop\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\ResponseInterface;
use Z77\Module\Newsletter\Newsletters;
use Z77\Module\Newsletter\RecipientAccess;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Attributes\Stateless;

/** The reference capability page (see the harness comment above it). */
class OrderController extends AbstractBaseController
{
    private const CHOICES = ['normal' => 'Wie immer liefern', 'pause' => 'Diese Woche aussetzen'];

    /** GET /bestellung/<token> — #[Stateless] WITHOUT #[HttpMethod]: a POST here is 405. */
    #[Stateless]
    protected function pageAction(): HtmlResponse
    {
        $token  = $this->token();
        $access = Newsletters::create()->resolveToken($token);
        if ($access === null) {
            return $this->page(404, null, $token);
        }

        return $this->page(200, $access, $token, saved: DI::getRequest()->getGetParameter('gespeichert') === '1');
    }

    /**
     * POST /bestellung/speichern/<token> — the capability POST: #[CapabilityPost] (no session, the
     * kernel drops every cookie, GET / HEAD / POST, one token slug, a form body); its GET → 303.
     */
    #[CapabilityPost]
    protected function saveAction(): ResponseInterface
    {
        $token = $this->token();
        if (!DI::getRequest()->isPost()) {
            return $this->redirect('/bestellung/' . rawurlencode($token), 303);
        }
        $access = Newsletters::create()->resolveToken($token);   // AGAIN — the GET proved nothing
        if ($access === null) {
            return $this->page(404, null, $token);
        }
        if (!$access->mayChange()) {
            return $this->page(409, $access, $token, refusal: $access->isTest ? 'Testlink — hier wird nichts geändert.' : 'Die Bestellrunde ist abgeschlossen.');
        }
        $choice = (string) DI::getRequest()->getPostParameter('lieferung');
        if (!isset(self::CHOICES[$choice])) {
            return $this->page(422, $access, $token, error: 'Bitte wählen Sie eine Lieferung.');
        }
        self::store($access->recipient->id, $choice);   // the project's own service in real life

        return $this->redirect('/bestellung/' . rawurlencode($token) . '?gespeichert=1', 303);
    }

    private function page(int $status, ?RecipientAccess $access, string $token, bool $saved = false, string $error = '', string $refusal = ''): HtmlResponse
    {
        http_response_code($status);

        return $this->html([
            'pageTitle' => 'Bestellung',
            'known'     => $access !== null,
            'name'      => $access?->recipient->name ?? '',
            'choices'   => self::CHOICES,
            'current'   => $access === null ? '' : (self::stored()[$access->recipient->id] ?? 'normal'),
            'saved'     => $saved,
            'error'     => $error,
            'refusal'   => $refusal !== '' ? $refusal : ($access !== null && !$access->mayChange() ? ($access->isTest ? 'Testlink — hier wird nichts geändert.' : 'Die Bestellrunde ist abgeschlossen.') : ''),
            'postUrl'   => '/bestellung/speichern/' . rawurlencode($token),
        ]);
    }

    private function token(): string
    {
        $slugs = DI::getRequest()->getSlugs();

        return count($slugs) === 1 ? (string) $slugs[0] : '';
    }

    /** @return array<int, string> */
    private static function stored(): array
    {
        return json_decode((string) @file_get_contents(ABS_BASE_PATH . '/var/orders.json'), true) ?: [];
    }

    private static function store(int $recipientId, string $choice): void
    {
        file_put_contents(ABS_BASE_PATH . '/var/orders.json', json_encode([$recipientId => $choice] + self::stored()));
    }
}
PHP);
$orderTpl = <<<'PHP'
<?php /** The reference capability page — GET and the POST's re-render. */ ?>
<?php if (!$known): ?>
    <h1>Link ungültig</h1>
<?php else: ?>
    <h1>Bestellung für <?= e($name) ?></h1>
    <?php if ($saved): ?><p class="nl-note">Gespeichert.</p><?php endif; ?>
    <?php if ($refusal !== ''): ?><p class="nl-note"><?= e($refusal) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="nl-note" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form method="post" action="<?= e($postUrl) ?>">
        <?php foreach ($choices as $key => $label): ?>
        <label><input type="radio" name="lieferung" value="<?= e($key) ?>"<?= $key === $current ? ' checked' : '' ?>> <?= e($label) ?></label><br>
        <?php endforeach; ?>
        <button type="submit">Speichern</button>
    </form>
<?php endif; ?>
PHP;
$siteWrite('project/shop/res/view/templates/Main/OrderController/pageAction.tpl.php', $orderTpl);
$siteWrite('project/shop/res/view/templates/Main/OrderController/saveAction.tpl.php', $orderTpl);
// Harness only — NOT part of the reference: a #[CapabilityPost] action that reports what it can see
// of the request's cookies and of a session (it reads superglobals on purpose, that is the check).
$siteWrite('project/shop/src/Ui/Controllers/Main/ProbeController.php', <<<'PHP'
<?php
namespace Z77\Module\Shop\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Http\Response\JsonResponse;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Auth\DeviceCookie;

class ProbeController extends AbstractBaseController
{
    #[CapabilityPost]
    protected function checkAction(): JsonResponse
    {
        return $this->json([
            'cookies'       => $_COOKIE,
            'cookieHeader'  => $_SERVER['HTTP_COOKIE'] ?? null,
            'requestKeys'   => array_keys($_REQUEST),
            'getCookie'     => DI::getRequest()->getCookie('PHPSESSID'),
            'device'        => (new DeviceCookie('z77_backend_device'))->read(),
            'sessionStatus' => session_status(),
            'sessionDi'     => DI::getInstance()->has('SessionManager'),
            'post'          => DI::getRequest()->getPostParameters(),
        ]);
    }
}
PHP);

$port     = realFlowServer($site, $base . '/sessions', $base . '/server.log');
// realFlowServer() stops the server in a shutdown function registered AFTER the clean-up above, so
// the first removal meets its open files: remove the tree again once the server is gone.
register_shutdown_function(static function () use ($rm, $base): void {
    for ($i = 0; $i < 20 && is_dir($base); $i++) {
        usleep(100000);
        $rm($base);
    }
});
$sessions = static fn(): int => count(glob($site . '/var/lib/sessions/sess_*') ?: []) + count(glob($base . '/sessions/sess_*') ?: []);
$events   = static fn(): array => array_values(array_filter(explode("\n", (string) @file_get_contents($site . '/var/events.log'))));
$state    = static fn(): string => json_encode([
    (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_suppression'),
    $db->fetchAllKeyValue('SELECT email, state FROM newsletter_subscriber ORDER BY email'),
    (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient'),
    $db->fetchOne('SELECT MAX(updated_at) FROM newsletter'),
]);
$scanner = static fn(): RealFlowBrowser => new RealFlowBrowser($port);   // a fresh client: no cookie

// The queued mail of a real recipient: «neu@example.ch» (section K's re-send, a full body).
$neuId   = $badId;
$neuMail = $db->fetchAssociative('SELECT html_body, text_body, list_unsubscribe FROM mail_outbox WHERE source = ?', ["newsletter:{$aId}/{$neuId}/2"]) ?: [];
preg_match_all('~https?://[^\s"<>()]+~', ($neuMail['html_body'] ?? '') . ' ' . ($neuMail['text_body'] ?? ''), $m);
$links = array_values(array_unique(array_map(fn(string $u) => html_entity_decode($u), array_filter($m[0], fn(string $u) => str_starts_with($u, $baseUrl . '/')))));
$neuToken = $tokA->token($neuId, RecipientTokens::PURPOSE_UNSUBSCRIBE);
check('H0 the queued mail carries the unsubscribe page link (both halves) and List-Unsubscribe the POST URL — the paths this module serves',
    in_array($baseUrl . '/abmelden/' . $neuToken, $links, true) && ($neuMail['list_unsubscribe'] ?? '') === $baseUrl . '/abmelden/bestaetigen/' . $neuToken,
    json_encode($links));

$before  = $state();
$sBefore = $sessions();
$gets    = [];
foreach ($links as $url) {
    $r = $scanner()->go(substr($url, strlen($baseUrl)));
    $gets[] = [$url, $r[0], isset($r[1]['set-cookie'])];
}
$page = $scanner()->go('/abmelden/' . $neuToken);
check('H1 CRITERION 8: a GET on EVERY link of the queued mail (a link scanner) answers 200, sets NO cookie, starts no session, changes nothing',
    $links !== [] && array_filter($gets, fn(array $g) => $g[1] !== 200 || $g[2]) === [] && $sessions() === $sBefore && $state() === $before,
    json_encode($gets));
check('H2 the page: «Newsletter abbestellen» with the address and the button posting to /abmelden/bestaetigen/<token> (the hidden one-click field in the form); no-store, noindex, no-referrer as meta AND header; no executable script (only the kernel JSON data block)',
    $page[0] === 200 && str_contains($page[2], 'Newsletter abbestellen') && str_contains($page[2], 'neu@example.ch')
    && str_contains($page[2], 'action="/abmelden/bestaetigen/' . $neuToken . '"') && str_contains($page[2], '<input type="hidden" name="List-Unsubscribe" value="One-Click">')
    && ($page[1]['cache-control'] ?? '') === 'no-store'
    && ($page[1]['x-robots-tag'] ?? '') === 'noindex, nofollow' && str_contains($page[2], '<meta name="referrer" content="no-referrer">')
    && ($page[1]['referrer-policy'] ?? '') === 'no-referrer'
    && preg_match('~<script(?![^>]*type="application/json")~', $page[2]) !== 1, json_encode([$page[0], $page[1]['cache-control'] ?? '', $page[1]['x-robots-tag'] ?? '', str_contains($page[2], 'neu@example.ch')]));
$post405 = $scanner()->go('/abmelden/' . $neuToken, ['List-Unsubscribe' => 'One-Click']);
check('H3 a POST on the stateless GET → 405 (Allow: GET, HEAD) — nothing changed, no cookie, no session file',
    $post405[0] === 405 && str_contains($post405[1]['allow'] ?? '', 'GET') && !isset($post405[1]['set-cookie']) && $state() === $before && $sessions() === $sBefore,
    $post405[0] . ' ' . json_encode($post405[1]));
$getPost = $scanner()->go('/abmelden/bestaetigen/' . $neuToken);
check('H4 a GET on the POST URL (List-Unsubscribe followed by a scanner) → 303 to the page — it never unsubscribes; #[CapabilityPost]: no Set-Cookie, no session file, the redirect no-store, Referrer-Policy no-referrer',
    $getPost[0] === 303 && ($getPost[1]['location'] ?? '') === '/abmelden/' . $neuToken && $state() === $before
    && !isset($getPost[1]['set-cookie']) && $sessions() === $sBefore && ($getPost[1]['cache-control'] ?? '') === 'no-store' && ($getPost[1]['referrer-policy'] ?? '') === 'no-referrer',
    $getPost[0] . ' ' . json_encode($getPost[1]));
$noBody  = $scanner()->go('/abmelden/bestaetigen/' . $neuToken, ['abmelden' => '1']);
$short   = $scanner()->go('/abmelden/bestaetigen/' . substr($neuToken, 0, 20), ['List-Unsubscribe' => 'One-Click']);
$twoSegs = $scanner()->go('/abmelden/bestaetigen/' . $neuToken . '/mehr', ['List-Unsubscribe' => 'One-Click']);
$noSlug  = $scanner()->go('/abmelden/bestaetigen', ['List-Unsubscribe' => 'One-Click']);
$json    = $scanner()->go('/abmelden/bestaetigen/' . $neuToken, (string) json_encode(['List-Unsubscribe' => 'One-Click']));
$refused = [$noBody, $short, $twoSegs, $noSlug, $json];
check('H4b the POST WITHOUT the RFC 8058 body field → 400 and the page again (the button) — nothing written; the kernel (CapabilityPostGuard, before the action): a short token, a second segment, no segment → 404, a JSON body → 415; none of them sets a cookie or leaves a session file',
    $noBody[0] === 400 && str_contains($noBody[2], 'Newsletter abbestellen') && str_contains($noBody[2], '<form') && ($noBody[1]['cache-control'] ?? '') === 'no-store'
    && $short[0] === 404 && $twoSegs[0] === 404 && $noSlug[0] === 404 && $json[0] === 415 && str_contains($json[2], 'content_type')
    && array_filter($refused, fn(array $r) => isset($r[1]['set-cookie'])) === [] && $sessions() === $sBefore && $state() === $before && $events() === [],
    json_encode(array_map(fn(array $r) => [$r[0], substr($r[2], 0, 60)], $refused), JSON_UNESCAPED_UNICODE));
// A browser that HAS a session here (a signed-in visitor clicking the link) and device cookies.
$fixSession = 'harnessfixture0123456789abcdefghij';
$fixFile    = $site . '/var/lib/sessions/sess_' . $fixSession;
@mkdir(dirname($fixFile), 0777, true);
file_put_contents($fixFile, 'harness|s:5:"fixed";');
touch($fixFile, time() - 120);   // an older time: a rewrite by the request would show
clearstatcache();
$fixState  = static fn(): string => (string) @file_get_contents($fixFile) . '|' . (string) @filemtime($fixFile);
$fixBefore = $fixState();
$sBefore   = $sessions();
$withJar   = static function () use ($scanner, $fixSession): RealFlowBrowser {
    $browser = $scanner();
    $browser->cookies = ['PHPSESSID' => $fixSession, 'z77_backend_device' => 'selector.validator', 'z77_member_device' => 'selector.validator'];
    return $browser;
};
$probe = $withJar()->go('/probe/' . str_repeat('p', 40) . '?q=1', ['feld' => 'wert', 'PHPSESSID' => 'aus-dem-body']);
$seen  = json_decode($probe[2], true) ?: [];
check('H4c INSIDE a #[CapabilityPost] action (a probe) a request with a session cookie and device cookies shows NO cookie: $_COOKIE empty, no Cookie header, $_REQUEST only GET + POST, getCookie() null, DeviceCookie::read() null, no session (none started, no SessionManager); no Set-Cookie, the session file untouched',
    $probe[0] === 200 && ($seen['cookies'] ?? null) === [] && array_key_exists('cookieHeader', $seen) && $seen['cookieHeader'] === null
    && ($seen['requestKeys'] ?? null) === ['q', 'feld', 'PHPSESSID'] && ($seen['post']['PHPSESSID'] ?? '') === 'aus-dem-body'
    && array_key_exists('getCookie', $seen) && $seen['getCookie'] === null && array_key_exists('device', $seen) && $seen['device'] === null
    && ($seen['sessionStatus'] ?? 0) === PHP_SESSION_NONE && ($seen['sessionDi'] ?? true) === false
    && !isset($probe[1]['set-cookie']) && $fixState() === $fixBefore && $sessions() === $sBefore,
    $probe[0] . ' ' . substr($probe[2], 0, 400));
$oneClick = $scanner()->go('/abmelden/bestaetigen/' . $neuToken, ['List-Unsubscribe' => 'One-Click']);
$neuSupp  = $db->fetchAssociative("SELECT reason, origin FROM newsletter_suppression WHERE email = 'neu@example.ch'");
check('H5 the RFC 8058 ONE-CLICK POST (a mail client: no cookie, no session, the body List-Unsubscribe=One-Click) → 303 to the page with the display flag (no-store, no-referrer, no Set-Cookie, no session file); the address suppressed `unsubscribed`; `unsubscribed` told once by the server',
    $oneClick[0] === 303 && ($oneClick[1]['location'] ?? '') === '/abmelden/' . $neuToken . '?erledigt=1'
    && !isset($oneClick[1]['set-cookie']) && $sessions() === $sBefore && ($oneClick[1]['cache-control'] ?? '') === 'no-store' && ($oneClick[1]['referrer-policy'] ?? '') === 'no-referrer'
    && $neuSupp === ['reason' => 'unsubscribed', 'origin' => "newsletter:{$aId}"] && $events() === ["unsubscribed|neu@example.ch|{$neuId}"],
    $oneClick[0] . ' ' . json_encode([$oneClick[1]['location'] ?? '', $neuSupp, $events()]));
$after = $state();
$again = $scanner()->go('/abmelden/bestaetigen/' . $neuToken, ['List-Unsubscribe' => 'One-Click']);
check('H6 IDEMPOTENT: the button after the one-click → 303 again, no second row, no second event',
    $again[0] === 303 && $state() === $after && count($events()) === 1, $again[0] . ' ' . json_encode($events()));
$againC = $withJar()->go('/abmelden/bestaetigen/' . $neuToken, ['List-Unsubscribe' => 'One-Click']);
check('H6b the same POST sent WITH a session cookie and device cookies answers the same (303, same Location) — no Set-Cookie, the session file untouched (content and time), no new session, no event',
    $againC[0] === $again[0] && ($againC[1]['location'] ?? '') === ($again[1]['location'] ?? '-') && !isset($againC[1]['set-cookie'])
    && $fixState() === $fixBefore && $sessions() === $sBefore && $state() === $after && count($events()) === 1,
    $againC[0] . ' ' . json_encode($againC[1]));
$done    = $scanner()->go('/abmelden/' . $neuToken . '?erledigt=1');
$already = $scanner()->go('/abmelden/' . $neuToken);
check('H7 the page after it reads the state from the database: «Sie wurden abgemeldet» with the flag, «bereits abgemeldet» without; no button, no cookie',
    $done[0] === 200 && str_contains($done[2], 'Sie wurden abgemeldet') && $already[0] === 200 && str_contains($already[2], 'bereits abgemeldet')
    && !str_contains($already[2], '<form') && !isset($done[1]['set-cookie']) && !isset($already[1]['set-cookie']));
$annaTest = $tokA->token($annaTestId, RecipientTokens::PURPOSE_TEST);
$beforeT  = $state();
$tGet     = $scanner()->go('/abmelden/' . $annaTest);
$tPost    = $scanner()->go('/abmelden/bestaetigen/' . $annaTest, ['List-Unsubscribe' => 'One-Click']);
check('H8 a TEST link: the page says «Testlink — hier wird nichts geändert»; its POST answers 409 with the same notice (HTML no-store, no-referrer, no Set-Cookie, no session file) — nothing written, no event',
    $tGet[0] === 200 && str_contains($tGet[2], 'Testmail. Hier wird nichts geändert') && $tPost[0] === 409 && str_contains($tPost[2], 'Testlink')
    && ($tPost[1]['cache-control'] ?? '') === 'no-store' && ($tPost[1]['referrer-policy'] ?? '') === 'no-referrer' && !isset($tPost[1]['set-cookie']) && $sessions() === $sBefore
    && $state() === $beforeT && count($events()) === 1, $tGet[0] . '/' . $tPost[0]);
$bad1 = $scanner()->go('/abmelden/' . $tampered);
$bad2 = $scanner()->go('/abmelden/' . RecipientTokens::PREVIEW_TOKEN);
$bad3 = $scanner()->go('/abmelden/bestaetigen/' . substr($neuToken, 0, -2) . 'xx', ['List-Unsubscribe' => 'One-Click']);
$bad4 = $scanner()->go('/abmelden/' . $neuToken . '/mehr');
check('H9 «Link ungültig» 404: a tampered token, the preview\'s token (a click in the preview), a second segment; a tampered POST 404 «Link ungültig» (the action\'s page) and writes nothing — no Set-Cookie, no session file',
    $bad1[0] === 404 && str_contains($bad1[2], 'Link ungültig') && $bad2[0] === 404 && $bad4[0] === 404 && $bad3[0] === 404 && str_contains($bad3[2], 'Link ungültig')
    && $state() === $beforeT && !isset($bad1[1]['set-cookie']) && !isset($bad3[1]['set-cookie']) && $sessions() === $sBefore,
    implode('/', [$bad1[0], $bad2[0], $bad3[0], $bad4[0]]));
$annaUnsub = $tokA->token($annaId, RecipientTokens::PURPOSE_UNSUBSCRIBE);
$beforeF   = $state();
$fetchMode = $scanner()->go('/abmelden/bestaetigen/' . $annaUnsub, ['List-Unsubscribe' => 'One-Click'], ['Sec-Fetch-Mode: no-cors', 'Origin: https://mail.example']);
check('H9b a FETCH-mode one-click POST (Sec-Fetch-Mode: no-cors — a webmail\'s script) is no CSRF case here: 303, anna suppressed `unsubscribed`, the event once; no Set-Cookie, no session file',
    $fetchMode[0] === 303 && ($fetchMode[1]['location'] ?? '') === '/abmelden/' . $annaUnsub . '?erledigt=1' && $state() !== $beforeF
    && $db->fetchOne("SELECT reason FROM newsletter_suppression WHERE email = 'anna@example.ch'") === 'unsubscribed'
    && $events() === ["unsubscribed|neu@example.ch|{$neuId}", "unsubscribed|anna@example.ch|{$annaId}"]
    && !isset($fetchMode[1]['set-cookie']) && $sessions() === $sBefore, $fetchMode[0] . ' ' . substr($fetchMode[2], 0, 200) . ' ' . json_encode($events()));

echo "X. The reference capability page (a project's own link, stateless GET + capability POST)\n";
$annaRow  = (int) ($rowOf($aId, 'anna@example.ch', 'abo:2')['id'] ?? 0);
$orderTok = $tokA->token($annaRow, RecipientTokens::PURPOSE_LINK);
$orders   = static fn(): array => json_decode((string) @file_get_contents($site . '/var/orders.json'), true) ?: [];
$sBefore  = $sessions();
$o1 = $scanner()->go('/bestellung/' . $orderTok);
check('X1 GET /bestellung/<token>: 200, the form for the recipient, no cookie, no session',
    $o1[0] === 200 && str_contains($o1[2], 'Bestellung für Anna') && str_contains($o1[2], 'action="/bestellung/speichern/' . $orderTok . '"')
    && !isset($o1[1]['set-cookie']) && $sessions() === $sBefore, $o1[0] . ' ' . substr(strip_tags($o1[2]), 0, 200));
$o2 = $scanner()->go('/bestellung/speichern/' . $orderTok, ['lieferung' => 'unsinn']);
check('X2 a validation error → 422, the form again with the error — nothing stored', $o2[0] === 422 && str_contains($o2[2], 'Bitte wählen Sie eine Lieferung') && $orders() === [], (string) $o2[0]);
$o3 = $scanner()->go('/bestellung/speichern/' . $orderTok, ['lieferung' => 'pause']);
$o4 = $scanner()->go('/bestellung/' . $orderTok . '?gespeichert=1');
check('X3 a valid POST → 303 to the GET page (display flag); stored; the page shows it from the store',
    $o3[0] === 303 && ($o3[1]['location'] ?? '') === '/bestellung/' . $orderTok . '?gespeichert=1' && $orders() === [(string) $annaRow => 'pause']
    && str_contains($o4[2], 'Gespeichert.') && str_contains($o4[2], 'value="pause" checked'), $o3[0] . ' ' . json_encode($orders()));
$o5 = $scanner()->go('/bestellung/speichern/' . $tokA->token($annaTestId, RecipientTokens::PURPOSE_TEST), ['lieferung' => 'normal']);
$o6 = $scanner()->go('/bestellung/speichern/' . $c1Link, ['lieferung' => 'normal']);
check('X4 refusals → 409 with the reason, nothing stored: a test link; a closed newsletter («abgeschlossen»)',
    $o5[0] === 409 && str_contains($o5[2], 'Testlink') && $o6[0] === 409 && str_contains($o6[2], 'abgeschlossen') && count($orders()) === 1, $o5[0] . '/' . $o6[0]);
$o7 = $scanner()->go('/bestellung/' . $orderTok, ['lieferung' => 'normal']);
$o8 = $scanner()->go('/bestellung/speichern/' . $orderTok);
$o9 = $scanner()->go('/bestellung/' . $tokA->token($annaRow, RecipientTokens::PURPOSE_UNSUBSCRIBE));
check('X5 a POST on the stateless GET → 405; a GET on the POST → 303 to the page; an unsubscribe token opens no recipient link (404)',
    $o7[0] === 405 && $o8[0] === 303 && ($o8[1]['location'] ?? '') === '/bestellung/' . $orderTok && $o9[0] === 404 && $orders() === [(string) $annaRow => 'pause'],
    implode('/', [$o7[0], $o8[0], $o9[0]]));

$log = (string) @file_get_contents($site . '/logs/php-error.log') . (string) @file_get_contents($base . '/server.log');
check('H10 no PHP fatal / warning in the server\'s logs', !preg_match('/PHP (Fatal|Warning)/', $log), (string) (preg_match('/.*PHP (Fatal|Warning).*/', $log, $m) ? $m[0] : ''));


// ── Y. the screens (stage 5) ─────────────────────────────────────────────

echo "Y. The newsletter screens (stage 5): mount, list, window, dialogs, F-17, dashboard — through a host double\n";
$em = $wireDi();
// The list source's four addresses start clean: earlier sections unsubscribed and blocked some of them.
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email IN ('anna@example.ch', 'bert@example.ch', 'carla@example.ch', 'dora@example.ch')");

// The mount: host + layout config + the backend's group and ACL + the menu seed.
$hostFile   = (string) file_get_contents($root . '/packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterController.php');
$hostConfig = (string) file_get_contents($root . '/packages/module-backend/src/Ui/Config/Newsletter/newsletterControllerConfig.inc.php');
$backendCfg = require $root . '/packages/module-backend/src/App/Config/backendConfig.inc.php';
$seed       = json_decode((string) file_get_contents($package . '/data/framework/routing/navigation.d/module-newsletter.json'), true);
$seedByKey  = array_column($seed, null, 'key');
check('Y1 the mount (ADR-018): a thin host guarded by trait_exists, its layout config one line, group `newsletter` in the backend with BOTH screens EDITOR (ADR-062 decision 9); the menu area «Newsletter» after «Kontakte» with «Newsletter» and «Marketing-Datensätze»',
    str_contains($hostFile, 'if (trait_exists(NewsletterControllerTrait::class))') && str_contains($hostFile, 'use NewsletterControllerTrait;') && str_contains($hostFile, 'extends BackendAbstractController')
    && str_contains($hostConfig, 'NewsletterLayout::config()')
    && ($backendCfg['groupDefaults']['newsletter'] ?? '') === 'newsletter'
    && ($backendCfg['controllers']['newsletter']['NewsletterController']['controllerRole'] ?? '') === AuthRole::EDITOR
    && ($backendCfg['controllers']['newsletter']['NewsletterSubscribersController']['controllerRole'] ?? '') === AuthRole::EDITOR
    && ($seedByKey['newsletter']['slot'] ?? '') === 'backend-main' && ($seedByKey['newsletter']['sort_key'] ?? null) === 3
    && ($seedByKey['newsletter-liste']['controller'] ?? '') === 'newsletter' && ($seedByKey['newsletter-liste']['parent_key'] ?? '') === 'newsletter'
    && ($seedByKey['newsletter-subscribers']['name'] ?? '') === 'Marketing-Datensätze' && ($seedByKey['newsletter-subscribers']['controller'] ?? '') === 'newsletter-subscribers' && ($seedByKey['newsletter-subscribers']['group'] ?? '') === 'newsletter'
    && \Z77\Module\Newsletter\Ui\NewsletterLayout::config()['levelElements']['body']['main'][0]['path'] === 'Backend/NewsletterController');

// F-17 — additive to contract v1.
$fApi  = Newsletters::create();
$fIds  = static fn(array $views): array => array_map(static fn(NewsletterView $v): int => $v->id, $views);
check('Y2 F-17: Newsletters::windowUrl() is the window\'s address; findBySource() finds by a STORED (normalized) parameter — a scalar by equality, a list by containment —, newest first, templates never; [] for an unknown source',
    Newsletters::windowUrl(7) === '/backend/newsletter/newsletter/edit?id=7'
    && in_array($v3->id, $fIds($fApi->findBySource('param', 'gruppe', 'a')), true) && !in_array($v1->id, $fIds($fApi->findBySource('param', 'gruppe', 'a')), true)
    && in_array($v1->id, $fIds($fApi->findBySource('param', 'tage', 'di')), true) && !in_array((int) $tpl->getId(), $fIds($fApi->findBySource('param', 'gruppe', 'a')), true)
    && $fApi->findBySource('gibts-nicht', 'x', 'y') === [], json_encode($fIds($fApi->findBySource('param', 'gruppe', 'a'))));
$byGroupA = $fIds($fApi->findBySource('param', 'gruppe', 'a'));
$sortedA  = $byGroupA;
rsort($sortedA);
check('Y2b … the newest first', $byGroupA === $sortedA && count($byGroupA) >= 1, json_encode($byGroupA));

// The host double over the trait — the creditor harness's pattern.
$useRequest = static function (array $get, ?array $post = null, bool $fetch = true, array $json = []): void {
    // DI::set() never replaces a registered service: the previous request double goes first.
    (function (): void { unset($this->container['Request']); })->call(DI::getInstance());
    DI::getInstance()->set('Request', fn() => new class($get, $post, $fetch, $json) {
        public function __construct(private array $get, private ?array $post, private bool $fetch, private array $json) {}
        public function getGetParameter(string $p): mixed { return $this->get[$p] ?? null; }
        public function isPost(): bool { return $this->post !== null; }
        public function getPostParameters(): array { return $this->post ?? []; }
        public function getMode(): \Z77\Core\Http\RequestMode { return $this->fetch ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
        public function getJsonBody(): array { return $this->json; }
    }, true);
};
$nlHost = static fn(array $o = []) => new class($mk($o['sending'] ?? []), $o) {
    use \Z77\Module\Newsletter\Ui\NewsletterControllerTrait {
        listAction as public; actionsAction as public; addAction as public; createAction as public; chooseAction as public; copyAction as public; templateAction as public;
        editAction as public; recipientsAction as public; deliveryAction as public; statusAction as public; excludeAction as public; excludeAllAction as public;
        previewForAction as public; testAction as public; sendAction as public; confirmAction as public; resendToAction as public; linksUntilAction as public;
        unscheduleAction as public; resumeAction as public; resendAction as public; blockAction as public; recipientActionsAction as public;
    }
    public array $context = [];
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public ?string $redirectedTo = null;
    /** The logged-in backend user «Senden als» reads: two identities, id 42 (`o['user']` replaces him; null = no user). */
    public ?\Z77\Shared\Entities\BackendUser $mailUser = null;
    public function __construct(private NewsletterSending $sendingDouble, private array $o)
    {
        if (array_key_exists('user', $o)) {
            $this->mailUser = $o['user'];
        } else {
            $this->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'redaktor', 'sender_identities' => [
                ['name' => 'Rita Redaktor', 'email' => 'rita@muster.ch'],
                ['name' => 'Newsletter-Team', 'email' => 'team@muster.ch'],
            ]]);
            (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($this->mailUser, 42);
        }
        $this->help          = new \Z77\Core\Services\HelpService();
        $this->layoutManager = new class {
            public array $sections = [];
            public array $css = [];
            public function removeSection(string $s): void { unset($this->sections[$s]); }
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            public function addCss(string $name, string $ns): void { $this->css[] = $ns . ':' . $name; }
            public function resolveJsPath(string $name, string $ns): string { return '/js/' . $name . '.js'; }
        };
        $this->messageService = new class {
            public array $flashes = [];
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
        };
    }
    protected function newsletterSending(): NewsletterSending { return $this->sendingDouble; }
    protected function newsletterDocuments(): ?\Z77\Shared\Content\DocumentReferences { return null; }
    protected function newsletterOutbox(): OutboxSettings { return new OutboxSettings(batchSize: 3, pauseSeconds: 60); }
    protected function newsletterActor(): string { return 'redaktor'; }
    protected function newsletterTestAddress(): string { return 'ich@muster.ch'; }
    protected function newsletterSenders(): SenderIdentities { return new SenderIdentities($this->mailUser); }
    protected function newsletterAdminLinks(): array { return $this->o['admin'] ?? []; }
    protected function newsletterNow(): DateTimeImmutable { return $this->o['now'] ?? new DateTimeImmutable(); }
    protected function em() { return DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function noContent(): \Z77\Core\Http\Response\NoContentResponse { return new \Z77\Core\Http\Response\NoContentResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->messageService->pushFlash('error', $text); return $this->fetch()->setStatus('error'); }
};
$render   = static fn(string $name, array $context): string => (new \Z77\Core\Services\TemplateRenderer('Z77\\Module\\Newsletter'))->partial('Backend/NewsletterController/' . $name, $context + ['csrfToken' => 'tok-session', 'actionBase' => '/backend/newsletter/newsletter']);
$envelope = static fn(\Z77\Core\Http\Response\FetchResponse $r): array => (fn() => $this->build())->call($r);
$cmds     = static fn(object $r): array => $r instanceof \Z77\Core\Http\Response\FetchResponse ? ($envelope($r)['commands'] ?? []) : (fn() => $this->commands)->call($r);
$acts     = static fn(object $r): array => array_column($cmds($r), 'action');
$cmd      = static fn(object $r, string $action): array => array_values(array_filter($cmds($r), static fn(array $c): bool => $c['action'] === $action))[0] ?? [];
$newId    = static fn(object $r): int => (int) (preg_match('/edit\?id=(\d+)/', (string) ($cmd($r, 'open-window')['url'] ?? ''), $m) ? $m[1] : 0);
$nlCount  = static fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter');
// A NEW newsletter is written only on its first «Speichern» (owner 2026-12-08, «Weg 1»): `add` GET
// opens the unsaved window, the POST of its form writes it. $addSave posts the window's form as it
// stands (the fields' values, the build in `_from` / `_copy` / `_fresh`), `$change` replaces fields.
$addOpen  = static function (array $get) use ($useRequest, $nlHost): array {
    $useRequest($get);
    $host = $nlHost();
    $res  = $host->addAction();
    return [$res, $host->context, $host];
};
$addSave  = static function (array $ctx, array $change = []) use ($useRequest, $nlHost): array {
    $values = array_map(static fn($v) => is_bool($v) ? ($v ? '1' : '0') : $v, $ctx['recipients']['values']);
    $post   = array_replace([
        '_from' => $ctx['newQuery']['from'] ?? 'empty', '_copy' => $ctx['newQuery']['copy'] ?? '', '_fresh' => $ctx['newQuery']['fresh'] ?? '',
        'title' => $ctx['form']['title'], 'subject' => $ctx['form']['subject'], 'preheader' => $ctx['form']['preheader'], 'blocks' => json_encode($ctx['form']['blocks']),
        'source' => $ctx['recipients']['sourceKey'], '_psource' => $ctx['recipients']['sourceKey'], 'basis' => $ctx['recipients']['basis'], 'p' => $values,
        '_tab' => '1', '_origin' => 'region:newsletter-find-list',
    ], $change);
    $useRequest([], $post);
    $host = $nlHost();
    $res  = $host->addAction();
    return [$res, $host->context, $host];
};
/** Opens a new window from $get and saves it untouched — the id written. */
$newVia   = static function (array $get, array $change = []) use ($addOpen, $addSave, $newId): int {
    [, $ctx] = $addOpen($get);
    [$res]   = $addSave($ctx, $change);
    return $newId($res);
};

// The people of the two fixed lists «liste» and «param» as these screens need them, whatever the sections
// before made of them: anna, bert and carla said yes, the recipient of «Runde» was never asked.
$listAnswers = static function () use ($db, $record): void {
    $db->executeStatement("DELETE FROM newsletter_suppression WHERE email IN ('anna@example.ch', 'bert@example.ch', 'carla@example.ch', 'dora@example.ch', 'runde@example.ch')");
    $db->executeStatement("DELETE FROM newsletter_subscriber WHERE email IN ('anna@example.ch', 'bert@example.ch', 'carla@example.ch', 'dora@example.ch', 'runde@example.ch')");
    foreach (['anna', 'bert', 'carla'] as $who) { $record("{$who}@example.ch"); }
    $record('runde@example.ch', NewsletterSubscriber::STATE_NEVER_ASKED);
};
$listAnswers();

// ── new drafts («Weg 1») ──
$nlBefore = $nlCount();
[$blankOpen, $blankCtx] = $addOpen(['from' => 'empty', '_origin' => 'region:newsletter-find-list']);
$blankHtml  = $render('edit', $blankCtx);
$blankKey   = (string) $blankCtx['key'];
$nlAfterGet = $nlCount();
[$created, , $createdHost] = $addSave($blankCtx);
$blankId = $newId($created);
$blank   = $entity($blankId);
check('Y3 «Leer» (action cell), «Weg 1» (owner 2026-12-08): the GET opens the UNSAVED window — nothing written, no id; no record mark but its own key `new-<hex>`, the form posts to `add` with its build (no stamp), «Speichern» without data-dirty-submit, Testmail / Senden disabled «Erst nach dem ersten Speichern», no tab «Versand», the region and the editor\'s script keyed on the key; the untouched «Speichern» writes ONE draft of «Marketing-Datensätze», «Marketing-Datensätze <date>», «… angelegt», the saved window replaces the new one, the list reloads',
    $nlAfterGet === $nlBefore && $blankCtx['isNew'] === true && $blankCtx['newsletter']->getId() === null && preg_match('/^new-[0-9a-f]{8}$/', $blankKey) === 1
    && str_contains($blankHtml, 'data-window="newsletter-edit" data-nl-window="' . $blankKey . '"') && !str_contains($blankHtml, 'data-window-entity')
    && str_contains($blankHtml, 'action="/backend/newsletter/newsletter/add" id="nl-form-' . $blankKey . '"') && str_contains($blankHtml, 'name="_from" value="empty"') && !str_contains($blankHtml, 'name="stamp"')
    && preg_match('/<button[^>]*form="nl-form-' . $blankKey . '"[^>]*>\s*Speichern/', $blankHtml) === 1 && !str_contains($blankHtml, 'data-dirty-submit') && str_contains($blankHtml, 'data-dirty="clean"')
    && substr_count($blankHtml, '<span title="Erst nach dem ersten Speichern"') === 2 && str_contains($blankHtml, 'disabled>Testmail …</button>') && str_contains($blankHtml, 'disabled>Senden …</button>')
    && !str_contains($blankHtml, '/test?id=') && !str_contains($blankHtml, '/send?id=')
    && substr_count($blankHtml, 'name="_tab"') === 2 && !str_contains($blankHtml, 'aria-label="Versand"')
    && str_contains($blankHtml, 'data-fetch-region-src="/backend/newsletter/newsletter/recipients?new=' . $blankKey . '&amp;from=empty"') && str_contains($blankHtml, 'id="nl-' . $blankKey . '-title"')
    && ($cmd($blankOpen, 'load-script')['scope'] ?? '') === '[data-nl-window="' . $blankKey . '"]'
    && $nlCount() === $nlBefore + 1
    && $blank->getState() === 'draft' && $blank->getSourceKey() === 'subscribers' && $blank->getTitle() === 'Marketing-Datensätze ' . date('d.m.Y') && $blank->getBasis() === 'opt_in'
    && $acts($created) === ['open-window', 'refresh-region'] && ($cmd($created, 'open-window')['replace'] ?? false) === true && ($cmd($created, 'refresh-region')['name'] ?? '') === 'newsletter-find-list'
    && in_array(['success', 'Newsletter «Marketing-Datensätze ' . date('d.m.Y') . '» angelegt', 'in-place'], $createdHost->messageService->flashes, true),
    json_encode([$nlBefore, $nlAfterGet, $nlCount(), $blankKey, $cmds($created), $createdHost->messageService->flashes], JSON_UNESCAPED_UNICODE));
[, $twoA] = $addOpen(['from' => 'empty']);
[, $twoB] = $addOpen(['from' => 'empty']);
$twoAHtml = $render('edit', $twoA);
check('Y3a two new windows never collide: each render has its own key — the form, the field ids, the tab count, the region — and none is written',
    $twoA['key'] !== $twoB['key'] && $nlCount() === $nlBefore + 1
    && str_contains($twoAHtml, 'id="nl-form-' . $twoA['key'] . '"') && !str_contains($twoAHtml, $twoB['key'])
    && str_contains($twoAHtml, 'data-nl-tabcount="' . $twoA['key'] . '"') && str_contains($twoAHtml, 'id="nl-' . $twoA['key'] . '-source"'),
    json_encode([$twoA['key'], $twoB['key']]));
check('Y3f the editor shows a block\'s one sentence (`DescribesBlock`): «Spalten» in its empty card and, not chosen yet, hidden under «+ Block hinzufügen»; the other blocks show none',
    ($twoA['descriptions'] ?? null) === ['columns' => 'Zwei Spalten nebeneinander, je mit Bild, Überschrift und Text.']
    && substr_count($twoAHtml, 'data-ce-description>') === 1 && preg_match('~<template data-ce-tpl="columns">.{0,900}?data-ce-description>Zwei Spalten nebeneinander~s', $twoAHtml) === 1
    && substr_count($twoAHtml, 'data-ce-add-hint=') === 1 && str_contains($twoAHtml, 'data-ce-add-hint="columns" hidden>Zwei Spalten nebeneinander'),
    json_encode($twoA['descriptions'] ?? null, JSON_UNESCAPED_UNICODE));
// A refused first «Speichern» writes nothing — the content (an unknown block, no title) as the recipients (a parameter the source refuses, an unknown Art).
$refusedRuns = [
    'content'    => $addSave($blankCtx, ['blocks' => json_encode([['type' => 'gibts-nicht']]), 'title' => '']),
    'recipients' => $addSave($blankCtx, ['source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'nix']]),
    'basis'      => $addSave($blankCtx, ['basis' => 'werbung']),
];
$refusedOk = true;
foreach ($refusedRuns as [$res, $ctx]) {
    $refusedOk = $refusedOk && $res instanceof \Z77\Core\Http\Response\HtmlResponse && $ctx['isNew'] === true && $ctx['errors'] !== [] && $ctx['newsletter']->getId() === null;
}
$refusedHtml = $render('edit', $refusedRuns['recipients'][1]);
check('Y3b a refused first «Speichern» writes NOTHING — a content error, a recipients error (the source\'s parameter), an unknown Art: the new window again (unsaved, its build kept) with «Nicht gespeichert:» and what was typed',
    $refusedOk && $nlCount() === $nlBefore + 1
    && in_array('Block 1: unbekannter Blocktyp «gibts-nicht».', $refusedRuns['content'][1]['errors'], true) && in_array('Der Titel fehlt.', $refusedRuns['content'][1]['errors'], true)
    && str_contains($refusedHtml, 'Nicht gespeichert:') && str_contains($refusedHtml, '«Gruppe» ist keine gültige Auswahl') && str_contains($refusedHtml, 'name="_from" value="empty"')
    && $refusedRuns['recipients'][1]['recipients']['sourceKey'] === 'param' && in_array('Die Art «werbung» gibt es nicht.', $refusedRuns['basis'][1]['errors'], true),
    json_encode([$nlCount(), array_map(static fn(array $r): array => $r[1]['errors'] ?? [], $refusedRuns)], JSON_UNESCAPED_UNICODE));
// The newest newsletter whose send STARTED (F-24) — then a newer DRAFT, which «wie letzter» skips.
$sentNl = $mkNl('Wochenangebot KW 50', 'liste', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Letzte Woche, {vorname}']]);
$db->update('newsletter', ['state' => 'sent', 'send_started_at' => date('Y-m-d H:i:s'), 'sent_at' => date('Y-m-d H:i:s')], ['id' => $sentNl->getId()]);
$listNl = $mkNl('Wochenangebot KW 51', 'liste', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Hallo {vorname}'], ['type' => 'button', 'label' => 'Bestellen', 'url' => 'https://muster.example/b']]);
$nlBefore = $nlCount();
[, $likeCtx] = $addOpen(['from' => 'last']);
$likeKey = (string) $likeCtx['key'];
$useRequest(['new' => $likeKey] + $likeCtx['newQuery']);
$likeTab     = $nlHost();
$likeTabRes  = $likeTab->recipientsAction();
$likeTabHtml = $render('_recipients', $likeTab->context);
$likeTabCmd  = $cmd($likeTabRes, 'replace-html');
$nlAfterGet  = $nlCount();
[$likeRes] = $addSave($likeCtx);
$likeId = $newId($likeRes);
$like   = $entity($likeId);
check('Y4 «+ Wie letzter Newsletter»: the GET resolves «last» to the newest newsletter whose send STARTED (the newer draft skipped, F-24) and opens its copy UNSAVED (`from=copy&copy=<id>&fresh=1` carried); its tab «Empfänger» loads by the window\'s key (`recipients?new=`) — the tab count targets that key, every «Senden» switch waits «Erst nach dem ersten Speichern» —, nothing written; «Speichern» writes content, source and parameters copied, the title new, no exclusion copied',
    $likeCtx['newQuery'] === ['from' => 'copy', 'copy' => (string) $sentNl->getId(), 'fresh' => '1'] && $nlAfterGet === $nlBefore
    && ($likeTabCmd['target'] ?? '') === '[data-nl-tabcount="' . $likeKey . '"]' && str_contains((string) ($likeTabCmd['html'] ?? ''), 'data-nl-tabcount="' . $likeKey . '"')
    && str_contains($likeTabHtml, 'recipients?new=' . $likeKey . '&amp;from=copy&amp;copy=' . $sentNl->getId() . '&amp;fresh=1') && str_contains($likeTabHtml, 'title="Erst nach dem ersten Speichern"')
    && !str_contains($likeTabHtml, 'data-fetch-toggle') && str_contains($likeTabHtml, 'id="nl-' . $likeKey . '-source"')
    && $nlCount() === $nlBefore + 1
    && $like->getSourceKey() === 'liste' && $like->getBlocks() === $sentNl->getBlocks() && $like->getBlocks() !== $listNl->getBlocks() && $like->getSubject() === $sentNl->getSubject() && $like->getTitle() === 'Liste ' . date('d.m.Y'),
    json_encode([$likeCtx['newQuery'], $nlAfterGet, $nlBefore, $likeTabCmd, $like->getSourceKey(), $like->getTitle(), $like->getBlocks(), $like->getSubject()], JSON_UNESCAPED_UNICODE));
// The small POSTs are `data-fetch-post` forms: core.js sends their fields as a JSON body, `$_POST` stays empty (NEWSLETTER-FETCHPOST-001).
$useRequest([], [], true, ['id' => (string) $listNl->getId()]);
$tplAnswer = $nlHost()->templateAction();
$tplId     = (int) $db->fetchOne('SELECT MAX(id) FROM newsletter WHERE is_template = 1');
$fromTpl   = $entity($newVia(['from' => 'copy', 'copy' => (string) $tplId, 'fresh' => '1']));
$copy      = $entity($newVia(['from' => 'copy', 'copy' => (string) $listNl->getId()]));
check('Y5 «Als Vorlage speichern» (a template copied, the newsletter unchanged), «Neuer Newsletter aus Vorlage» (a draft, title new), «Kopieren» («… (Kopie)») — both through the unsaved window',
    $acts($tplAnswer) === ['refresh-region'] && $entity($tplId)->isTemplate() && $entity($tplId)->getTitle() === 'Wochenangebot KW 51' && !$entity((int) $listNl->getId())->isTemplate()
    && !$fromTpl->isTemplate() && $fromTpl->getTitle() === 'Liste ' . date('d.m.Y') && $fromTpl->getBlocks() === $listNl->getBlocks()
    && $copy->getTitle() === 'Wochenangebot KW 51 (Kopie)');
$nlBefore = $nlCount();
$useRequest([], ['_origin' => 'window:3'], true, ['from' => 'copy', 'copy' => (string) $tplId]);
$staleCreate = $nlHost()->createAction();
$useRequest([], [], true, ['id' => (string) $listNl->getId(), 'fresh' => '1']);
$staleCopy = $nlHost()->copyAction();
$useRequest(['from' => 'copy', 'copy' => '999999']);
$goneRes = $nlHost()->addAction();
check('Y5a the former POSTs `create` / `copy` (a page loaded before the update) write nothing — they open the unsaved window; a copy of a newsletter that does not exist is refused',
    $nlCount() === $nlBefore
    && $acts($staleCreate) === ['close-window', 'open-window'] && ($cmd($staleCreate, 'open-window')['url'] ?? '') === '/backend/newsletter/newsletter/add?from=copy&copy=' . $tplId . '&fresh=1'
    && $acts($staleCopy) === ['open-window'] && ($cmd($staleCopy, 'open-window')['url'] ?? '') === '/backend/newsletter/newsletter/add?from=copy&copy=' . $listNl->getId() . '&fresh=1'
    && $goneRes instanceof \Z77\Core\Http\Response\FetchResponse && ($envelope($goneRes)['status'] ?? '') === 'error',
    json_encode([$cmds($staleCreate), $cmds($staleCopy), $nlCount(), $nlBefore]));
// The documents a copy already references are NOT checked again on its first save — the store
// (module-dms) would refuse a photo the user may not pick any more; a NEW pick is checked.
$refuseAll = new class implements \Z77\Shared\Content\DocumentReferences {
    public function refusal(int $id, array $field): ?string { return 'Nr. ' . $id . ' darf nicht gewählt werden.'; }
    public function pickerRoot(): string { return ''; }
};
$docDrafts = \Z77\Module\Newsletter\Editing\NewsletterDrafts::create($refuseAll);
$withPhoto = $mkNl('Mit Bild', 'liste', NewsletterView::BASIS_OPT_IN, [['type' => 'image', 'document' => 77, 'alt' => 'Foto'], ['type' => 'heading', 'text' => 'Hallo']]);
$nlBefore  = $nlCount();
$photoCopy = $docDrafts->buildCopy((int) $withPhoto->getId(), 'redaktor');
$newPick   = $docDrafts->createFrom($docDrafts->buildCopy((int) $withPhoto->getId(), 'redaktor'), 'Mit Bild (Kopie)', '', '', [['type' => 'image', 'document' => 78, 'alt' => 'Neu']], 'liste', $withPhoto->getSourceParameters(), 'redaktor', null, 'liste');
$badRcpt   = $docDrafts->createFrom($docDrafts->buildCopy((int) $withPhoto->getId(), 'redaktor'), 'Mit Bild (Kopie)', '', '', $withPhoto->getBlocks(), 'param', ['gruppe' => 'nix'], 'redaktor', null, 'param');
$nlMid     = $nlCount();
$photoOk   = $docDrafts->createFrom($photoCopy, 'Mit Bild (Kopie)', '', '', $photoCopy->getBlocks(), 'liste', $withPhoto->getSourceParameters(), 'redaktor', null, 'liste');
check('Y5b NewsletterDrafts::createFrom(): the copied photo (document 77) is not refused — written ONCE; a NEW pick (78) is refused and nothing written; refused recipients with a valid content write nothing either; buildCopy() alone writes nothing',
    $nlMid === $nlBefore && $photoOk === [] && $photoCopy->getId() !== null && $nlCount() === $nlBefore + 1 && $entity((int) $photoCopy->getId())->getBlocks() === $withPhoto->getBlocks()
    && $newPick !== [] && str_contains(implode(' ', $newPick), 'Nr. 78 darf nicht gewählt werden.') && $badRcpt !== [],
    json_encode([$nlBefore, $nlMid, $nlCount(), $photoOk, $newPick, $badRcpt], JSON_UNESCAPED_UNICODE));
[, $photoWin] = $addOpen(['from' => 'copy', 'copy' => (string) $withPhoto->getId()]);
$photoHtml = $render('edit', $photoWin);
check('Y5c the preview of an unsaved copy leaves out the blocks with a picture (an unsaved newsletter has no DMS folder) and says so; nothing written',
    $nlCount() === $nlBefore + 1 && $photoWin['previewNote'] === 'Blöcke mit Bild erscheinen in der Vorschau erst nach dem Speichern.' && str_contains($photoHtml, 'data-nl-preview-note')
    && !str_contains($photoWin['previewError'], 'Mailbild'),
    json_encode([$photoWin['previewNote'], $photoWin['previewError']], JSON_UNESCAPED_UNICODE));
$db->executeStatement('DELETE FROM newsletter WHERE id IN (?, ?)', [(int) $withPhoto->getId(), (int) $photoCopy->getId()]);

// ── the list ──
// The list's «Spalten» form carries the session token (partials/csrfField, list-columns C4): a double
// (DI::set() never replaces; $wireDi() resets the container — so here, right before the list renders).
DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-session'; } }, true);
$useRequest([], null, false);
$host = $nlHost();
$host->listAction();
$listHtml = $render('listAction', $host->context);
$actHtml  = $render('act', $host->context);
$barHtml  = $render('toolbar', $host->context);
check('Y6 the list (page, tab «Entwürfe»): drafts only, newest first; the picker «+ Newsletter ▾» in the action cell (ACTION-PICKER-001), the four tabs in the toolbar, the help there; rendered — a fetch region, the state icon opens the window, ⋮, the status in words, who changed it',
    in_array((int) $listNl->getId(), array_map(static fn(Newsletter $n): int => (int) $n->getId(), $host->context['newsletters']), true)
    && !in_array($tplId, array_map(static fn(Newsletter $n): int => (int) $n->getId(), $host->context['newsletters']), true)
    && ($host->layoutManager->sections['hc1'] ?? []) === ['Backend/NewsletterController/act'] && ($host->layoutManager->sections['hc2'] ?? []) === ['Backend/NewsletterController/toolbar'] && $host->help->has()
    && str_contains($listHtml, 'data-fetch-region="newsletter-find-list"') && str_contains($listHtml, 'data-window-open="/backend/newsletter/newsletter/edit?id=' . $listNl->getId() . '"')
    && str_contains($listHtml, 'data-menu-open="/backend/newsletter/newsletter/actions?id=' . $listNl->getId() . '"') && str_contains($listHtml, '>Entwurf<') && str_contains($listHtml, 'max.muster · ')
    && str_contains($actHtml, 'class="be-shell-add" data-panel-root') && !str_contains($actHtml, 'be-shell-add--split') && str_contains($actHtml, 'data-panel-trigger') && str_contains($actHtml, '<span class="be-btn__label">Newsletter</span>') && str_contains($actHtml, '>Wie letzter Newsletter</a>') && !str_contains($actHtml, 'Standard') && str_contains($actHtml, 'choose?kind=template') && str_contains($actHtml, 'choose?kind=newsletter')
    // «Weg 1»: the action cell OPENS the unsaved window (no POST that writes), the origin is the list region
    && str_contains($actHtml, 'href="/backend/newsletter/newsletter/add?from=last" data-window-open="/backend/newsletter/newsletter/add?from=last" data-origin="region:newsletter-find-list"')
    && str_contains($actHtml, 'data-window-open="/backend/newsletter/newsletter/add?from=empty"') && !str_contains($actHtml, 'data-fetch-post') && !str_contains($actHtml, '/create')
    && substr_count($barHtml, 'be-viewtabs__tab') === 4 && str_contains($barHtml, 'Geplant / Versand'),
    mb_substr(strip_tags($listHtml), 0, 300));
$useRequest(['view' => 'templates', 'f_source' => 'list'], null, true);
$host = $nlHost();
$host->listAction();
check('Y7 tab «Vorlagen» and the magnifier on «Empfänger» (the source\'s LABEL searched): the template only; a region fetch carries no toolbar and no help',
    array_map(static fn(Newsletter $n): int => (int) $n->getId(), $host->context['newsletters']) === [$tplId] && !isset($host->layoutManager->sections['hc2']) && !$host->help->has());
// The column chooser «Spalten» (list-columns-bauplan C4, 2026-12-09): on the newsletter list only — the
// two lists IN THE WINDOW offer none (a page load would close the window, a new one unsaved). The chosen
// definition as ColumnChoice::apply() hands it (withHidden(): the stored hidden ids).
$nlL        = \Z77\Module\Newsletter\Ui\NewsletterListing::class;
$nlDeclared = $nlL::definition()->declared();
$nlChoosable = static fn($def): array => array_values(array_map(static fn($c) => $c->id, array_filter($def->declared(), static fn($c) => $c->isChoosable())));
check('Y7b «Spalten» on the newsletter list: «Titel» fixed, the state icon and ⋮ slots; Betreff, Empfänger, Status (`status`), Versand (`send`), Geändert (`updated`) choosable. The window\'s live list and the recipients of a send: NOTHING choosable (Name / E-Mail / Status fixed, the others without an id) — a hand-made POST cannot hide a cell their rows always render',
    $nlChoosable($nlL::definition()) === ['f_subject', 'f_source', 'status', 'send', 'updated']
    && array_values(array_map(static fn($c) => $c->label, array_filter($nlDeclared, static fn($c) => $c->fixed))) === ['Titel'] && $nlDeclared[0]->isSlot() && $nlDeclared[1]->isSlot()
    && $nlChoosable($nlL::liveDefinition(['briefanrede' => 'Briefanrede'])) === [] && $nlChoosable($nlL::sentDefinition()) === []
    && count($nlL::liveDefinition(['briefanrede' => 'Briefanrede'])->withHidden(['f_name', 'f_email'])->columns()) === 6
    && count($nlL::sentDefinition()->withHidden(['f_name', 'f_email', 'f_state'])->columns()) === 5);
$useRequest([], null, false);
$host = $nlHost();
$host->listAction();
$nlRows  = count($host->context['newsletters']);
$nlDef   = $nlL::definition()->withHidden(['f_subject', 'updated', 'f_title']);
$nlState = $nlDef->read(['f_subject' => 'Lieferung', 'f_title' => 'Woche']);
$nlHtml  = $render('listAction', ['definition' => $nlDef, 'state' => $nlState, 'paging' => $nlState->paging($nlRows)] + $host->context);
check('Y7c a hidden set (Betreff, Geändert; the fixed «Titel» ignored): head and every row carry the same six cells (icon · ⋮ · Titel · Empfänger · Status · Versand); the search of the hidden «Betreff» ends, the title search stays; «Spalten (4 von 6)» at the header\'s left, «Titel» ticked and disabled',
    $nlRows >= 1 && $nlDef->isChosen() && count($nlDef->columns()) === 6
    && preg_match_all('/class="be-list__col[ "]/', $nlHtml) === 6 && preg_match_all('/class="be-list__cell[ "]/', $nlHtml) === 6 * $nlRows
    && !str_contains($nlHtml, 'data-field="subject"') && !str_contains($nlHtml, 'data-field="updated"') && str_contains($nlHtml, 'data-field="state"')
    && $nlState->value('f_subject') === '' && $nlState->parsed('f_title') === 'Woche'
    && str_contains($nlHtml, '>Spalten (4 von 6) <span') && substr_count($nlHtml, ' checked disabled>') === 1 && str_contains($nlHtml, 'name="list" value="newsletter-find"')
    && str_contains($nlHtml, 'name="return" value="/backend/newsletter/newsletter/list?f_title=Woche"')
    && strpos($nlHtml, 'popovertarget="newsletter-find-columns"') < strpos($nlHtml, '>Zurücksetzen</a>'),
    mb_substr(strip_tags($nlHtml), 0, 200));
$nlTpl   = $root . '/packages/module-newsletter/res/view/templates/Backend/NewsletterController/';
$nlTrait = (string) file_get_contents($root . '/packages/module-newsletter/src/Ui/NewsletterControllerTrait.php');
check('Y7d without a choice all eight columns and the plain «Spalten» (Y6\'s render); the trait builds all three definitions through `ColumnChoice::apply()`; `_live` and `_delivery` render no «Spalten»; the help names it and the window\'s exception',
    preg_match_all('/class="be-list__col[ "]/', $listHtml) === 8 && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $listHtml) === 1
    && str_contains($nlTrait, '$definition = ColumnChoice::apply(NewsletterListing::definition());') && str_contains($nlTrait, '$definition = ColumnChoice::apply(NewsletterListing::liveDefinition($placeholders, $ref[\'key\']));')
    && str_contains($nlTrait, '$definition = ColumnChoice::apply(NewsletterListing::sentDefinition());')
    && !str_contains((string) file_get_contents($nlTpl . '_live.tpl.php'), 'partials/listColumns') && !str_contains((string) file_get_contents($nlTpl . '_delivery.tpl.php'), 'partials/listColumns')
    && str_contains((string) file_get_contents($nlTpl . 'list.help.tpl.php'), '<strong>Titel</strong> bleibt immer') && str_contains((string) file_get_contents($nlTpl . 'list.help.tpl.php'), 'Die Listen im Fenster (Empfänger, Versand) haben keine eigene Wahl'));
$useRequest(['id' => (string) $listNl->getId()]);
$host = $nlHost();
$host->actionsAction();
$menuDraft = $render('actions', $host->context);
$useRequest(['id' => (string) $tplId]);
$host = $nlHost();
$host->actionsAction();
$menuTpl = $render('actions', $host->context);
check('Y8 the row\'s ⋮: a draft — Öffnen, Kopieren, Als Vorlage speichern, Löschen …; a template — Neuer Newsletter aus Vorlage, Löschen …; Kopieren / aus Vorlage open the copy UNSAVED (`add`, «Weg 1»)',
    str_contains($menuDraft, 'Öffnen') && str_contains($menuDraft, 'Kopieren')
    && str_contains($menuDraft, 'data-window-open="/backend/newsletter/newsletter/add?from=copy&amp;copy=' . $listNl->getId() . '"')
    && str_contains($menuTpl, 'data-window-open="/backend/newsletter/newsletter/add?from=copy&amp;copy=' . $tplId . '&amp;fresh=1"') && !str_contains($menuDraft . $menuTpl, '/copy"') && str_contains($menuDraft, 'Als Vorlage speichern') && str_contains($menuDraft, 'confirm?op=delete&amp;id=' . $listNl->getId())
    && str_contains($menuTpl, 'Neuer Newsletter aus Vorlage') && !str_contains($menuTpl, 'Als Vorlage speichern') && str_contains($menuTpl, 'Löschen …'));
// The selection window (listing.md «The picker», owner 2026-12-19): a standard list, the icon a LINK.
$chooseOf = static function (array $query, bool $fetch = true) use ($useRequest, $nlHost, $render): array {
    $useRequest($query, null, $fetch);
    $host = $nlHost();
    $host->chooseAction();
    return [$host->context['picker'], $render('choose', $host->context)];
};
$pickIds  = static fn(object $picker): array => array_map(static fn(Newsletter $n): int => (int) $n->getId(), $picker->rows);
$nlBefore = $nlCount();
[$choose, $chooseHtml] = $chooseOf(['kind' => 'template']);
check('Y9 «Aus Vorlage …»: the shared selection window with the templates; the ONE icon «Übernehmen» of a row loads the UNSAVED copy (title new) into the chooser window (`data-window-link`, «Weg 1»), title, subject and recipients search their column, the date does nothing; a click outside closes it; nothing is posted, no wide button',
    in_array($tplId, $pickIds($choose), true) && str_contains($chooseHtml, 'data-window="newsletter-choose" data-window-title="Neuer Newsletter aus Vorlage"') && str_contains($chooseHtml, ' data-window-dismiss>')
    && str_contains($chooseHtml, '<a href="/backend/newsletter/newsletter/add?from=copy&amp;copy=' . $tplId . '&amp;fresh=1" data-window-link class="be-icon-btn" title="Übernehmen" aria-label="«' . $entity($tplId)->getTitle() . '» übernehmen">')
    && preg_match('#copy=' . $tplId . '&amp;.*?</div>#s', $chooseHtml, $chooseRow) === 1 && preg_match_all('/<label class="be-list__cell[^>]* for="newsletter-choose-find-f_(title|subject|source)"/', $chooseRow[0]) === 3
    && substr_count($chooseRow[0], '<a ') === 0 && !str_contains($chooseHtml, 'method="post"') && !str_contains($chooseHtml, 'data-fetch-post') && !str_contains($chooseHtml, 'be-btn--sm'),
    json_encode($pickIds($choose)) . ' ' . $tplId . ' ' . mb_substr($chooseHtml, 0, 600));
[$choose, $chooseHtml] = $chooseOf(['kind' => 'newsletter']);
$chooseAll = array_map('intval', $db->fetchFirstColumn("SELECT id FROM newsletter WHERE is_template = 0 AND state IN ('sent', 'closed', 'draft') ORDER BY updated_at DESC, id DESC"));
check('Y9a «Aus Newsletter …»: EVERY sent, closed and draft newsletter, the newest change first, never a template or one being sent; the count counts them all; every link and the search form keep the kind',
    $choose->paging->total === count($chooseAll) && $pickIds($choose) === array_slice($chooseAll, 0, 25) && in_array((int) $sentNl->getId(), $chooseAll, true) && in_array((int) $listNl->getId(), $chooseAll, true) && !in_array($tplId, $chooseAll, true)
    && str_contains($chooseHtml, 'data-window-title="Neuer Newsletter aus Newsletter"') && str_contains($chooseHtml, 'href="/backend/newsletter/newsletter/choose?kind=newsletter&amp;sort=title"') && str_contains($chooseHtml, '<input type="hidden" name="kind" value="newsletter">'),
    json_encode([$choose->paging->total, $pickIds($choose), $chooseAll]));
[$chooseHit]    = $chooseOf(['kind' => 'newsletter', 'f_title' => 'KW 50', 'f_source' => 'list']);
[$chooseNone, $chooseNoneHtml] = $chooseOf(['kind' => 'newsletter', 'f_title' => 'gibt es nicht']);
$chooseMany = array_map(static fn(int $n): int => $oldRow(sprintf('Blättern %02d', $n), 'marketing', 'draft', 1), range(1, 27));
[$chooseLast]   = $chooseOf(['f_title' => 'Blättern', 'page' => '2']);
[$chooseSorted] = $chooseOf(['f_title' => 'Blättern', 'sort' => 'title']);
$db->executeStatement('DELETE FROM newsletter WHERE id IN (' . implode(',', $chooseMany) . ')');
[, $choosePage] = $chooseOf(['kind' => 'template'], false);
check('Y9b … searched by title and by the source\'s LABEL, in the database; nothing found says so with «Zurücksetzen»; 27 templates: the oldest two are on page 2 (until 2026-12-20 the window ended at 50), sorted by title the first leads; without the script a page with «Zurück» and a plain link; choosing wrote nothing',
    in_array((int) $sentNl->getId(), $pickIds($chooseHit), true) && !in_array((int) $listNl->getId(), $pickIds($chooseHit), true) && $chooseNone->rows === [] && str_contains($chooseNoneHtml, 'Kein Newsletter gefunden.') && str_contains($chooseNoneHtml, '>Zurücksetzen</a>')
    && $chooseLast->paging->total === 27 && $pickIds($chooseLast) === [$chooseMany[1], $chooseMany[0]] && $pickIds($chooseSorted)[0] === $chooseMany[0]
    && !str_contains($choosePage, 'data-window=') && str_contains($choosePage, 'href="/backend/newsletter/newsletter/list"') && str_contains($choosePage, 'copy=' . $tplId . '&amp;fresh=1" class="be-icon-btn"')
    && $nlCount() === $nlBefore,
    json_encode([$pickIds($chooseHit), $pickIds($chooseLast), $chooseMany, $nlCount(), $nlBefore]));
// «Status» (owner 2026-12-20): the newsletter list's own words, only where a draft stands beside a sent one.
$chooseIds = static fn(string $where, string $order = 'n.updated_at DESC, n.id DESC'): array => array_map('intval', $db->fetchFirstColumn("SELECT n.id FROM newsletter n WHERE n.is_template = 0 AND {$where} ORDER BY {$order} LIMIT 25"));
$chooseClosed = $oldRow('Abgeschlossen KW 1', 'marketing', 'closed');
[$chooseDrafts, $chooseDraftsHtml] = $chooseOf(['kind' => 'newsletter', 'f_status' => 'entw']);
[$chooseSent, $chooseSentHtml]     = $chooseOf(['kind' => 'newsletter', 'f_status' => 'Versendet']);
[$chooseDone, $chooseDoneHtml]     = $chooseOf(['kind' => 'newsletter', 'f_status' => 'abgeschl']);
[$chooseRun]   = $chooseOf(['kind' => 'newsletter', 'f_status' => 'Geplant']);
[$chooseState] = $chooseOf(['kind' => 'newsletter', 'sort' => 'state']);
[$chooseTpl, $chooseTplHtml]       = $chooseOf(['kind' => 'template', 'f_status' => 'Versendet', 'sort' => 'state']);
$chooseWant = [$chooseIds("n.state = 'draft'"), $chooseIds("n.state = 'sent'"), $chooseIds("n.state = 'closed'"), $chooseIds("n.state IN ('sent', 'closed', 'draft')", 'n.state, n.updated_at DESC, n.id DESC')];
$db->executeStatement('DELETE FROM newsletter WHERE id = ?', [$chooseClosed]);
check('Y9c … «Aus Newsletter …» has the column «Status»: Entwurf, Versendet, Abgeschlossen as in the newsletter list (without the count); a click on it searches the word, it sorts — both in the database; a state the window does not offer finds nothing; on a narrow window it goes before the title; «Aus Vorlage …» has no such column and ignores its address',
    $pickIds($chooseDrafts) === $chooseWant[0] && $pickIds($chooseSent) === $chooseWant[1] && $pickIds($chooseDone) === $chooseWant[2] && in_array($chooseClosed, $chooseWant[2], true) && $chooseRun->paging->total === 0 && $pickIds($chooseState) === $chooseWant[3]
    && str_contains($chooseDraftsHtml, '<label class="be-list__cell" for="newsletter-choose-find-f_status" data-priority="2">Entwurf</label>') && str_contains($chooseSentHtml, 'data-priority="2">Versendet</label>') && str_contains($chooseDoneHtml, 'data-priority="2">Abgeschlossen</label>')
    && !str_contains($chooseTplHtml, 'f_status') && !str_contains($chooseTplHtml, '>Status<') && $chooseTpl->paging->total > 0 && !$chooseTpl->isChanged(),
    json_encode([$pickIds($chooseDrafts), $pickIds($chooseSent), $pickIds($chooseDone), $chooseRun->paging->total, $pickIds($chooseState), $chooseWant, $chooseTpl->paging->total]));

// ── the window ──
$lid = (int) $listNl->getId();
$useRequest(['id' => (string) $lid, '_origin' => 'region:newsletter-find-list']);
$host   = $nlHost();
$winRes = $host->editAction();
$win    = $host->context;
$winHtml = $render('edit', $win);
check('Y10 the window (GET, fetched): tab «Inhalt», the live list (3 of 4 — «pausiert» excluded, at the end), the preview for the first included recipient, the help; rendered — the window marks, ONE save form (the action row\'s Speichern joins it by form=, so do the radios `_tab` and the source), the block editor, the placeholder chips of the source, Testmail … / Senden …, a sandboxed preview; the block editor\'s script loaded into THIS window',
    $win['tab'] === 1 && $win['live']['included'] === 3 && count($win['live']['candidates']) === 4 && $win['previewTo'] === 'Anna <Muster> <anna@example.ch>' && $host->help->has()
    && str_contains($winHtml, 'data-window="newsletter-edit" data-window-entity="newsletter:' . $lid . '"') && str_contains($winHtml, 'id="nl-form-' . $lid . '"')
    && preg_match('/<button[^>]*form="nl-form-' . $lid . '"[^>]*>\s*Speichern/', $winHtml) === 1
    && substr_count($winHtml, 'name="_tab"') === 3 && str_contains($winHtml, 'name="source" form="nl-form-' . $lid . '"') && str_contains($winHtml, 'data-ce-editor')
    && str_contains($winHtml, '{vorname}') && str_contains($winHtml, '{briefanrede}') && str_contains($winHtml, '{name}')
    && str_contains($winHtml, 'test?id=' . $lid) && str_contains($winHtml, 'send?id=' . $lid) && str_contains($winHtml, 'sandbox=""') && str_contains($winHtml, 'srcdoc="')
    && str_contains($winHtml, 'data-fetch-region="newsletter-live-list"') && str_contains($winHtml, 'pausiert') && str_contains($winHtml, '3 Empfänger · 1 ausgeschlossen')
    && $acts($winRes) === ['load-script'] && ($cmd($winRes, 'load-script')['scope'] ?? '') === '[data-window-entity="newsletter:' . $lid . '"]',
    mb_substr(strip_tags($winHtml), 0, 300));
$livePos = [strpos($winHtml, 'anna@example.ch'), strpos($winHtml, 'dora@example.ch')];
check('Y10b the excluded stand last; an empty placeholder («{vorname}, {briefanrede} leer») a quiet hint; the gesperrte checkbox is disabled, an included one toggles',
    $livePos[0] !== false && $livePos[1] !== false && $livePos[0] < $livePos[1] && str_contains($winHtml, '{vorname}, {briefanrede} leer') && str_contains($winHtml, '{vorname} leer') && preg_match('/<input[^>]*aria-label="Senden an dora@example.ch"[^>]* disabled/', $winHtml) === 1
    && str_contains($winHtml, 'data-fetch-toggle="/backend/newsletter/newsletter/exclude?id=' . $lid . '&amp;e=anna%40example.ch&amp;r=k%3A1"'),
    json_encode($livePos) . ' ' . mb_substr(strip_tags((string) preg_replace('/^.*?data-fetch-region="newsletter-live-list"/s', '', $winHtml)), 0, 900));

// ── «Mail anzeigen für»: the selection window «Empfänger wählen» (listing.md «The picker») ──
$keyOf    = static fn(string $email, string $ref): string => LiveList::keyOf(new RecipientCandidate($email, reference: $ref));
$whoOf    = static fn(object $picker): array => array_map(static fn(array $row): string => $row['candidate']->email, $picker->rows);
$pickOf   = static function (array $query, bool $fetch = true) use ($useRequest, $nlHost, $render): array {
    $useRequest($query, null, $fetch);
    $host = $nlHost();
    $res  = $host->previewForAction();
    return [$host->context['picker'] ?? null, $host->context === [] ? '' : $render('previewFor', $host->context), $res, $host];
};
$pickPost = static function (array $post, bool $fetch = true) use ($useRequest, $nlHost): array {
    $useRequest([], $post, $fetch);
    $host = $nlHost();
    return [$host->previewForAction(), $host];
};
$windowOf = static function (array $query, string $action = 'editAction') use ($useRequest, $nlHost, $render): array {
    $useRequest($query);
    $host = $nlHost();
    $host->{$action}();
    return [$host->context, $render('edit', $host->context)];
};
$bertPv   = $keyOf('bert@example.ch', 'k:2');
$pvField  = preg_match('~<form method="get"[^>]*data-window-form="change"[^>]*>.*?</form>~s', $winHtml, $m) ? $m[0] : '';
check('Y10c «Mail anzeigen für»: no select — the person\'s name as text, «Empfänger wechseln» opens the selection window, the hidden `pv` holds the key (no address, no place in the list); field and link wait while the form holds unsaved changes; «Testmail …» carries the same key',
    str_contains($pvField, '<input type="hidden" id="nl-' . $lid . '-pv" name="pv" value="' . $keyOf('anna@example.ch', 'k:1') . '" autocomplete="off" data-dirty-locks="nl-form-' . $lid . '">')
    && str_contains($pvField, '<strong class="be-customer__name">Anna &lt;Muster&gt; &lt;anna@example.ch&gt;</strong>') && str_contains($pvField, 'name="id" value="' . $lid . '"') && str_contains($pvField, 'name="tab" value="1"')
    && str_contains($pvField, 'data-window-open="/backend/newsletter/newsletter/preview-for?id=' . $lid . '" data-dirty-locks="nl-form-' . $lid . '" data-dirty-locks-title="Erst speichern') && str_contains($pvField, '>Empfänger wechseln</a>') && !str_contains($pvField, '<select')
    && str_contains($winHtml, '/test?id=' . $lid . '&amp;pv=' . $keyOf('anna@example.ch', 'k:1') . '"'), $pvField);
[$pickList, $pickHtml] = $pickOf(['id' => (string) $lid, '_origin' => 'window:3']);
check('Y10d «Empfänger wählen»: the shared selection window over the live list — only who gets the mail (dora «pausiert» is missing), by name (who has none by the address), name and e-mail search their column, ONE icon «Übernehmen» per row posts the key; a click outside closes it; newsletter and origin are kept',
    $whoOf($pickList) === ['anna@example.ch', 'bert@example.ch', 'carla@example.ch'] && $pickList->paging->total === 3 && !str_contains($pickHtml, 'dora@example.ch')
    && str_contains($pickHtml, 'data-window="newsletter-preview" data-window-title="Empfänger wählen"') && str_contains($pickHtml, ' data-window-dismiss>')
    && str_contains($pickHtml, 'name="pv" value="' . $bertPv . '" class="be-icon-btn" title="Übernehmen" aria-label="«bert@example.ch» übernehmen"') && substr_count($pickHtml, 'title="Übernehmen"') === 3
    && substr_count($pickHtml, 'for="newsletter-preview-find-f_name"') >= 3 && substr_count($pickHtml, 'for="newsletter-preview-find-f_email"') >= 3 && str_contains($pickHtml, 'Anna &lt;Muster&gt;')
    && str_contains($pickHtml, '<input type="hidden" name="id" value="' . $lid . '">') && str_contains($pickHtml, '<input type="hidden" name="_origin" value="window:3">') && str_contains($pickHtml, 'action="/backend/newsletter/newsletter/preview-for"'),
    json_encode($pickList === null ? null : $whoOf($pickList)) . ' ' . mb_substr($pickHtml, 0, 900));
$manyBefore = HarnessSendSource::$candidates;
HarnessSendSource::$candidates = $withYes(array_map(static fn(int $n): RecipientCandidate => $cand(sprintf('p%03d@viele.example', $n), sprintf('Person %03d', $n), "v:{$n}"), range(1, 230)));
$manyNl  = $mkNl('Vorschau viele', 'send', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Hallo {name}']]);
$manyId  = (int) $manyNl->getId();
[$manyLast] = $pickOf(['id' => (string) $manyId, 'page' => '10']);
[$manyHit]  = $pickOf(['id' => (string) $manyId, 'f_name' => 'son 229']);
[$manyMail] = $pickOf(['id' => (string) $manyId, 'f_email' => 'P230@']);
[$manyDown] = $pickOf(['id' => (string) $manyId, 'sort' => 'email', 'dir' => 'desc']);
[$manyNone, $manyNoneHtml] = $pickOf(['id' => (string) $manyId, 'f_name' => 'gibt es nicht']);
$p230    = $keyOf('p230@viele.example', 'v:230');
[$manyWin] = $windowOf(['id' => (string) $manyId, 'tab' => '1', 'pv' => $p230]);
array_unshift(HarnessSendSource::$candidates, ...$withYes([$cand('neu@viele.example', 'Aaa Neu', 'v:0')]));
[$manyMoved] = $windowOf(['id' => (string) $manyId, 'tab' => '1', 'pv' => $p230]);
HarnessSendSource::$candidates = array_values(array_filter(HarnessSendSource::$candidates, static fn(RecipientCandidate $c): bool => $c->reference !== 'v:230'));
[$manyGone, $manyGoneHtml] = $windowOf(['id' => (string) $manyId, 'tab' => '1', 'pv' => $p230]);
[$manyPostGone, $goneHost] = $pickPost(['id' => (string) $manyId, 'pv' => $p230, '_origin' => 'window:3']);
$useRequest(['id' => (string) $manyId], ['to' => 'ich@muster.ch', 'sender' => '0', 'pv' => $p230, '_origin' => 'window:4']);
$goneSpy  = new HarnessTransport();
$testHost = $nlHost(['sending' => ['mailer' => new Mailer($goneSpy, 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class]))]]);
$testHost->testAction();
$testGone = (string) ($testHost->context['error'] ?? '');
$useRequest(['id' => (string) $manyId], ['to' => 'ich@muster.ch', 'sender' => '0', 'pv' => $keyOf('p229@viele.example', 'v:229'), '_origin' => 'window:4']);
$testHost = $nlHost(['sending' => ['mailer' => new Mailer($goneSpy, 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class]))]]);
$testHost->testAction();
$testMail = quoted_printable_decode(str_replace("=\r\n", '', (string) ($goneSpy->sent[0]['data'] ?? '')));
check('Y10e 230 recipients (the select ended at 200): the last ones are on page 10, found by name and by e-mail, the list sorts; nothing found says so with «Zurücksetzen»',
    $manyLast->paging->total === 230 && $whoOf($manyLast) === array_map(static fn(int $n): string => sprintf('p%03d@viele.example', $n), range(226, 230)) && $whoOf($manyHit) === ['p229@viele.example'] && $whoOf($manyMail) === ['p230@viele.example']
    && $whoOf($manyDown)[0] === 'p230@viele.example' && $manyNone->rows === [] && str_contains($manyNoneHtml, 'Kein Empfänger gefunden.') && str_contains($manyNoneHtml, '>Zurücksetzen</a>'),
    json_encode([$manyLast->paging->total, $whoOf($manyLast), $whoOf($manyHit), $whoOf($manyMail), $whoOf($manyDown)[0] ?? null]));
check('Y10f the preview shows THAT person — also when somebody new stands before him in the list computed again; gone from the list, the window shows another one and SAYS so',
    $manyWin['previewTo'] === 'Person 230 <p230@viele.example>' && str_contains($manyWin['preview']->html, 'Hallo Person 230') && $manyWin['pv'] === $p230 && $manyWin['previewNote'] === ''
    && $manyMoved['previewTo'] === 'Person 230 <p230@viele.example>' && $manyMoved['pv'] === $p230
    && $manyGone['previewTo'] !== 'Person 230 <p230@viele.example>' && $manyGone['preview'] !== null && str_contains($manyGoneHtml, 'Der gewählte Empfänger steht nicht mehr in der Liste. Gezeigt wird die Mail für einen anderen.'),
    json_encode([$manyWin['previewTo'], $manyMoved['previewTo'], $manyGone['previewTo'], $manyGone['previewNote']], JSON_UNESCAPED_UNICODE));
check('Y10g the test mail is rendered for the chosen person; gone from the list it is REFUSED with the reason — nothing sent, never somebody else\'s data',
    str_contains($testGone, DraftMails::RECIPIENT_GONE) && count($goneSpy->sent) === 1 && str_contains($testMail, 'Hallo Person 229')
    && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND state = 'test'", [$manyId]) === 1,
    json_encode([$testGone, count($goneSpy->sent)], JSON_UNESCAPED_UNICODE));
[$taken]        = $pickPost(['id' => (string) $lid, 'pv' => $bertPv, '_origin' => 'window:3']);
[$takenPage]    = $pickPost(['id' => (string) $lid, 'pv' => $bertPv]);
[, $plainHost]  = $pickPost(['id' => (string) $lid, 'pv' => $bertPv], false);
[$notIn, $notInHost] = $pickPost(['id' => (string) $lid, 'pv' => $keyOf('dora@example.ch', 'k:4'), '_origin' => 'window:3']);
[$asIndex]      = $pickPost(['id' => (string) $lid, 'pv' => '2', '_origin' => 'window:3']);
[, $lostHost]   = $pickPost(['id' => (string) $lid, 'pv' => 'nix'], false);
check('Y10h the choice writes nothing: in a window it puts the key into the field `pv` of the window below and closes itself; with the newsletter as a page (or without the script) it leads there with `pv`; an excluded person, somebody gone or a forged value is refused in words',
    $acts($taken) === ['set-value', 'close-modal'] && $cmd($taken, 'set-value') === ['action' => 'set-value', 'target' => '#nl-' . $lid . '-pv', 'value' => $bertPv, 'origin' => 'window:3']
    && str_contains(json_encode($envelope($takenPage), JSON_UNESCAPED_SLASHES), '/backend/newsletter/newsletter/edit?id=' . $lid . '&tab=1&pv=' . $bertPv)
    && $plainHost->redirectedTo === '/backend/newsletter/newsletter/edit?id=' . $lid . '&tab=1&pv=' . $bertPv
    && ($envelope($notIn)['status'] ?? '') === 'error' && $notInHost->messageService->flashes[0][1] === 'Dieser Empfänger bekommt die Mail nicht mehr. Bitte einen anderen wählen.'
    && ($envelope($asIndex)['status'] ?? '') === 'error' && ($envelope($manyPostGone)['status'] ?? '') === 'error' && $goneHost->messageService->flashes !== []
    && $lostHost->redirectedTo === '/backend/newsletter/newsletter/edit?id=' . $lid . '&tab=1',
    json_encode([$cmds($taken), $envelope($takenPage), $plainHost->redirectedTo, $notInHost->messageService->flashes, $lostHost->redirectedTo], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
[, $pickPage]  = $pickOf(['id' => (string) $lid], false);
[$newWin, $newWinHtml] = $windowOf(['from' => 'copy', 'copy' => (string) $lid], 'addAction');
$newUrl = preg_match('~data-window-open="(/backend/newsletter/newsletter/preview-for\?[^"]+)"~', $newWinHtml, $m) ? html_entity_decode($m[1]) : '';
parse_str((string) parse_url($newUrl, PHP_URL_QUERY), $newQuery);
$nlCountNow = $nlCount();
[$newList, $newListHtml] = $pickOf($newQuery + ['_origin' => 'window:3']);
[$newTaken]    = $pickPost($newQuery + ['pv' => $bertPv, '_origin' => 'window:3']);
[$newAgain]    = $windowOf(['from' => 'copy', 'copy' => (string) $lid, 'tab' => '1', 'pv' => $bertPv], 'addAction');
[$pickNone, , $pickNoneRes] = $pickOf(['id' => '99999999']);
check('Y10i without the script a page with «Zurück» to the newsletter; a NEW window («Weg 1») chooses as well — its build rides along, nothing is written; an unknown newsletter is refused',
    !str_contains($pickPage, 'data-window=') && str_contains($pickPage, 'href="/backend/newsletter/newsletter/edit?id=' . $lid . '&amp;tab=1"')
    && ($newQuery['new'] ?? '') === $newWin['key'] && ($newQuery['copy'] ?? '') === (string) $lid && $whoOf($newList) === ['anna@example.ch', 'bert@example.ch', 'carla@example.ch'] && str_contains($newListHtml, 'name="new" value="' . $newWin['key'] . '"')
    && ($cmd($newTaken, 'set-value')['target'] ?? '') === '#nl-' . $newWin['key'] . '-pv' && $newAgain['previewTo'] === 'bert@example.ch' && $nlCount() === $nlCountNow
    && $pickNone === null && $pickNoneRes instanceof \Z77\Core\Http\Response\FetchResponse && ($envelope($pickNoneRes)['status'] ?? '') === 'error',
    json_encode([$newUrl, $newWin['key'], $cmds($newTaken), $newAgain['previewTo'] ?? null], JSON_UNESCAPED_UNICODE));
$db->executeStatement('DELETE FROM newsletter_recipient WHERE newsletter_id = ?', [$manyId]);
$db->executeStatement('DELETE FROM newsletter WHERE id = ?', [$manyId]);
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@viele.example'");
HarnessSendSource::$candidates = $manyBefore;

// ── save ──
$stamp = $win['stamp'];
$good  = ['csrf_token' => 'tok-session', '_origin' => 'region:newsletter-find-list', '_tab' => '2', 'stamp' => $stamp, 'title' => 'KW 51 neu', 'subject' => 'Frisch für {vorname}', 'preheader' => 'Gruyère',
    'blocks' => json_encode([['type' => 'heading', 'text' => 'Hallo {vorname}'], ['type' => 'text', 'text' => 'Diese Woche.']]), 'source' => 'liste', 'p' => ['gruppe' => 'vip', 'nur_aktive' => '1']];
$useRequest(['id' => (string) $lid], ['stamp' => 'alt'] + $good);
$stale = $nlHost()->editAction();
$useRequest(['id' => (string) $lid], ['blocks' => json_encode([['type' => 'gibts-nicht']]), '_dirty_base' => '0a1b2c3d'] + $good);
$host    = $nlHost();
$refused = $host->editAction();
$refusedHtml = $render('edit', $host->context);
// «still dirty» = the posted `_dirty_base` (the hash of the state LOADED) comes back — core.js «dirty
// forms» compares the typed values with it (owner 2026-12-08: no sticky 'dirty' start any more).
check('Y11 a save from an older window (stamp) is refused; a block the registry does not know: nothing stored, the window again with the error and what was typed, still dirty',
    $stale instanceof \Z77\Core\Http\Response\FetchResponse && ($envelope($stale)['status'] ?? '') === 'error'
    && $refused instanceof \Z77\Core\Http\Response\HtmlResponse && str_contains($refusedHtml, 'unbekannter Blocktyp') && str_contains($refusedHtml, 'value="KW 51 neu"')
    && str_contains($refusedHtml, 'data-dirty="clean"') && str_contains($refusedHtml, 'name="_dirty_base" value="0a1b2c3d"')
    && $entity($lid)->getTitle() === 'Wochenangebot KW 51');
// BLOCK-FAULT-001: the refusal at its field — a button without its label and an empty title, saved from the tab «Empfänger».
$useRequest(['id' => (string) $lid], ['title' => ' ', 'blocks' => json_encode([['type' => 'heading', 'text' => 'Hallo'], ['type' => 'text', 'text' => 'Diese Woche.'], ['type' => 'button', 'label' => '', 'url' => 'https://example.ch/']])] + $good);
$host = $nlHost();
$host->editAction();
$faultHtml = $render('edit', $host->context);
check('Y11a a refused block field: the summary as before, the message at the field of the third block, the empty title marked, «2 Fehler» leads to the title, the tab «Inhalt» is open',
    str_contains($faultHtml, 'Block 3 (Button): «Beschriftung» darf nicht leer sein.') && ($host->context['tab'] ?? 0) === 1
    && array_keys($host->context['blockFaults'] ?? []) === [2] && preg_match('~data-bf="label" data-bk="text" aria-invalid="true"[^>]*><small class="be-form__field-error" data-z77-field-error>Darf nicht leer sein\.</small>~', $faultHtml) === 1
    && preg_match('~name="title"[^>]* aria-invalid="true">~', $faultHtml) === 1 && preg_match('~<label class="z77-form-actions__errors" for="nl-' . $lid . '-title">2 Fehler</label>~', $faultHtml) === 1);
$useRequest(['id' => (string) $lid], $good);
$saved = $nlHost()->editAction();
$after = $entity($lid);
check('Y12 Speichern: content AND recipients in one click — title, subject, preheader, blocks, the parameters checked and stored normalized; the window again on the SAME tab (replace), the list reloads',
    $after->getTitle() === 'KW 51 neu' && $after->getSubject() === 'Frisch für {vorname}' && count($after->getBlocks()) === 2 && $after->getSourceParameters() === ['gruppe' => 'vip', 'nur_aktive' => true]
    && $acts($saved) === ['open-window', 'refresh-region'] && ($cmd($saved, 'open-window')['url'] ?? '') === '/backend/newsletter/newsletter/edit?id=' . $lid . '&tab=2' && ($cmd($saved, 'open-window')['replace'] ?? false) === true,
    json_encode([$after->getSourceParameters(), $cmds($saved)]));
$useRequest(['id' => (string) $lid]);
$host = $nlHost();
$host->editAction();
$useRequest(['id' => (string) $lid], ['stamp' => $host->context['stamp'], 'p' => ['gruppe' => 'nix']] + $good);
$badParam = $nlHost()->editAction();
check('Y13 a parameter the source\'s schema refuses (select outside its options): nothing stored, the error in the window',
    $badParam instanceof \Z77\Core\Http\Response\HtmlResponse && $entity($lid)->getSourceParameters()['gruppe'] === 'vip');

// ── exclude ──
$useRequest(['id' => (string) $lid, 'e' => 'anna@example.ch', 'r' => 'k:1'], [], true, ['value' => false]);
$off = $nlHost()->excludeAction();
$exRows = (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_exclusion WHERE newsletter_id = ?', [$lid]);
$useRequest(['id' => (string) $lid]);
$host = $nlHost();
$host->editAction();
$liveAfter = $host->context['live'];
$useRequest(['id' => (string) $lid, 'e' => 'anna@example.ch', 'r' => 'k:1'], [], true, ['value' => true]);
$on = $nlHost()->excludeAction();
check('Y14 the «Senden» checkbox: unticked = excluded by hand (kept by e-mail + reference, the count line and the tab count replaced), ticked again = back',
    ($envelope($off)['status'] ?? '') === 'success' && $exRows === 1 && $liveAfter['included'] === 2 && str_contains(json_encode($cmds($off), JSON_UNESCAPED_UNICODE), '2 Empfänger · 2 ausgeschlossen')
    && in_array('[data-nl-tabcount="' . $lid . '"]', array_column($cmds($off), 'target'), true)
    && (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_exclusion WHERE newsletter_id = ?', [$lid]) === 0 && ($envelope($on)['status'] ?? '') === 'success',
    json_encode($cmds($off), JSON_UNESCAPED_UNICODE));

// ── «Alle auswählen» (owner 2026-12-09): the selection checkbox and ONE request for the whole list ──
// The list of $lid: dora (the source's own «pausiert» — final), anna, bert, carla; no exclusion yet.
// carla is put on the Sperrliste (unsubscribed — the Art is advertising): locked as well.
$em->persist(new NewsletterSuppression('carla@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'backend', new DateTimeImmutable()));
$em->flush();
$exclOf  = static fn(int $id): array => $db->fetchFirstColumn('SELECT email FROM newsletter_exclusion WHERE newsletter_id = ? ORDER BY email', [$id]);
$bulk    = static function (array $get, bool $value, array $o = []) use ($useRequest, $nlHost): object {
    $useRequest($get, [], true, ['value' => $value]);
    return $nlHost($o)->excludeAllAction();
};
$liveHtml = static function (array $get) use ($useRequest, $nlHost, $render): string {
    $useRequest($get);
    $host = $nlHost();
    $host->recipientsAction();
    return $render('_live', $host->context['live']);
};
$selForm = 'newsletter-live-select-' . $lid;
$selHtml = $liveHtml(['id' => (string) $lid]);
check('Y14l the «Senden» cell is the shared SELECTION checkbox (table rule 5a, as the invoice list), no switch: the first leading cell, `be-choice` joined to the window\'s own empty form by `form=` (no name — the region\'s «follow» ignores it); a locked row (the source\'s «pausiert», the Sperrliste) disabled with its reason as title; an included one saves itself (`data-fetch-toggle` → exclude)',
    !str_contains($selHtml, 'be-switch') && str_contains($selHtml, '<form id="' . $selForm . '" hidden></form>')
    && substr_count($selHtml, 'class="be-choice__input" form="' . $selForm . '"') === 4
    && preg_match('/<label class="be-choice" title="pausiert"><input[^>]*aria-label="Senden an dora@example.ch"[^>]* disabled>/', $selHtml) === 1
    && preg_match('/<label class="be-choice" title="abgemeldet"><input[^>]*aria-label="Senden an carla@example.ch"[^>]* disabled>/', $selHtml) === 1
    && preg_match('/<input[^>]*aria-label="Senden an anna@example.ch" checked data-fetch-toggle="\/backend\/newsletter\/newsletter\/exclude\?id=' . $lid . '&amp;e=anna%40example.ch&amp;r=k%3A1">/', $selHtml) === 1
    && preg_match('/<div class="be-list__row">\s*<span class="be-list__cell"><label class="be-choice"/', $selHtml) === 1
    && !preg_match('/<input[^>]*class="be-choice__input" form="' . $selForm . '"[^>]* name=/', $selHtml),
    mb_substr((string) preg_replace('/^.*?be-list__head/s', '', $selHtml), 0, 900));
check('Y14m the head is «Alle auswählen» (`partials/listHead`, `Column::checkAll()`): `data-check-all` on the window\'s form, a SAVING head — `data-check-all-post` to `exclude-all?id=` (the list\'s search, sort and page ride along), `data-check-all-more` the selectable rows of the other pages (none here: one page); the definition\'s first column is the selection slot',
    preg_match('/<label class="be-choice" title="Alle auswählen \(alle Seiten\)" hidden><input type="checkbox" class="be-choice__input" data-check-all="' . $selForm . '" data-check-all-post="\/backend\/newsletter\/newsletter\/exclude-all\?id=' . $lid . '" data-check-all-more="0 0" aria-label="Alle auswählen">/', $selHtml) === 1
    && \Z77\Module\Newsletter\Ui\NewsletterListing::liveDefinition([], (string) $lid)->columns()[0]->checkForm === $selForm
    && str_contains($liveHtml(['id' => (string) $lid, 'f_name' => 'a', 'sort' => 'email']), 'data-check-all-post="/backend/newsletter/newsletter/exclude-all?id=' . $lid . '&amp;f_name=a&amp;sort=email"'),
    (string) (preg_match('/<span class="be-list__col"><label class="be-choice"[^>]*>.*?<\/label>/', $selHtml, $hm) ? $hm[0] : ''));
$pvSel = $render('_live', $pv0 = (function () use ($useRequest, $nlHost, $lid): array {
    $useRequest(['id' => (string) $lid, 'source' => 'liste', '_psource' => 'liste', 'p' => ['gruppe' => 'alle', 'nur_aktive' => '1']]);
    $host = $nlHost();
    $host->recipientsAction();
    return $host->context['live'];
})());
check('Y14n fields NOT saved (a preview): «Alle auswählen» disabled «Erst nach «Speichern»», no post url; every row disabled, none saves',
    $pv0['changed'] === true && preg_match('/<label class="be-choice" title="Erst nach «Speichern»" hidden><input type="checkbox" class="be-choice__input" data-check-all="' . $selForm . '" aria-label="Alle auswählen" disabled>/', $pvSel) === 1
    && !str_contains($pvSel, 'data-check-all-post') && !str_contains($pvSel, 'data-fetch-toggle'),
    mb_substr(strip_tags($pvSel), 0, 200));

// The bulk endpoint: the SEARCHED list (f_name=a: anna, carla, dora — not bert), the locked never change.
$b1 = $bulk(['id' => (string) $lid, 'f_name' => 'a'], false);
$b1Live = $cmd($b1, 'replace-html');
$b1Tab  = array_values(array_filter($cmds($b1), static fn(array $c): bool => ($c['target'] ?? '') === '[data-nl-tabcount="' . $lid . '"]'));
check('Y14o exclude-all {value:false} with the list\'s search f_name=a: ONE write for the searched list — anna excluded by hand; bert (not found) untouched; dora (the source\'s reason) and carla (Sperrliste) never get a row; the answer replaces the whole list (count line, rows, the head — its post url keeps the search) and the tab count',
    ($envelope($b1)['status'] ?? '') === 'success' && $exclOf($lid) === ['anna@example.ch']
    && ($b1Live['target'] ?? '') === '[data-nl-live="' . $lid . '"]' && str_contains((string) ($b1Live['html'] ?? ''), '1 Empfänger · 3 ausgeschlossen')
    && str_contains((string) ($b1Live['html'] ?? ''), 'data-check-all-post="/backend/newsletter/newsletter/exclude-all?id=' . $lid . '&amp;f_name=a"')
    && preg_match('/aria-label="Senden an anna@example.ch" data-fetch-toggle=/', (string) ($b1Live['html'] ?? '')) === 1
    && count($b1Tab) === 1 && str_contains($b1Tab[0]['html'], 'data-nl-tabcount="' . $lid . '">1<'),
    json_encode([$exclOf($lid), $cmds($b1)], JSON_UNESCAPED_UNICODE));
$b2 = $bulk(['id' => (string) $lid], false);
$b2Rows = $exclOf($lid);
$b3 = $bulk(['id' => (string) $lid], false);
$b4 = $bulk(['id' => (string) $lid], true);
check('Y14p … without a search: every selectable candidate of the list (anna, bert) excluded — the locked dora and carla never; again: nothing changes (idempotent); {value:true}: all taken back, no exclusion left',
    ($envelope($b2)['status'] ?? '') === 'success' && $b2Rows === ['anna@example.ch', 'bert@example.ch'] && ($envelope($b3)['status'] ?? '') === 'success'
    && ($envelope($b4)['status'] ?? '') === 'success' && $exclOf($lid) === [] && str_contains((string) ($cmd($b4, 'replace-html')['html'] ?? ''), '2 Empfänger · 2 ausgeschlossen'),
    json_encode([$b2Rows, $exclOf($lid)]));
// The single checkbox is unchanged (Y14) — and it never needs the bulk: anna off by hand, «alle» on brings her back.
$useRequest(['id' => (string) $lid, 'e' => 'anna@example.ch', 'r' => 'k:1'], [], true, ['value' => false]);
$single = $nlHost()->excludeAction();
$singleRows = $exclOf($lid);
$bulk(['id' => (string) $lid], true);
// Refused: not a draft (scheduled / sending / sent — the recipients are frozen), a template, an unknown id.
$frozen = $mkNl('Bulk eingefroren', 'liste', NewsletterView::BASIS_OPT_IN);
$db->executeStatement("UPDATE newsletter SET state = 'sending' WHERE id = ?", [(int) $frozen->getId()]);
$bSending = $bulk(['id' => (string) $frozen->getId()], false);
$bTpl     = $bulk(['id' => (string) $tplId], false);
$bNone    = $bulk(['id' => '999999'], false);
$bSent    = $bulk(['id' => (string) $sentNl->getId()], false);
$refused  = static fn(object $r): bool => $r instanceof \Z77\Core\Http\Response\FetchResponse && ($envelope($r)['status'] ?? '') === 'error' && !in_array('replace-html', $acts($r), true);
check('Y14q the single checkbox works as before (anna off → one row); «Alle auswählen» refused — nothing written — for a newsletter being sent, a sent one, a template and an unknown id',
    ($envelope($single)['status'] ?? '') === 'success' && $singleRows === ['anna@example.ch'] && $exclOf($lid) === []
    && $refused($bSending) && $refused($bSent) && $refused($bTpl) && $refused($bNone)
    && $exclOf((int) $frozen->getId()) === [] && $exclOf((int) $sentNl->getId()) === [] && $exclOf((int) $tplId) === [],
    json_encode([$envelope($bSending), $envelope($bTpl), $envelope($bNone), $envelope($bSent)], JSON_UNESCAPED_UNICODE));
$attrs = static fn(string $m): array => array_map(static fn(\ReflectionAttribute $a): string => $a->getName() . json_encode($a->getArguments()), (new \ReflectionMethod(\Z77\Module\Newsletter\Ui\NewsletterControllerTrait::class, $m))->getAttributes());
check('Y14r exclude-all carries the same marks as the row\'s exclude: a FETCH POST (#[Fetch, HttpMethod(\'POST\')] — the kernel checks the X-CSRF-Token of every fetch POST, AccessGuard), the same EDITOR host; the head\'s post url names no address (the server computes the set)',
    $attrs('excludeAllAction') === $attrs('excludeAction') && in_array(\Z77\Shared\Attributes\Fetch::class . '[]', $attrs('excludeAllAction'), true)
    && in_array(\Z77\Shared\Attributes\HttpMethod::class . '["POST"]', $attrs('excludeAllAction'), true)
    && !preg_match('/data-check-all-post="[^"]*(?:%40|@|&amp;e=)/', $selHtml),
    json_encode($attrs('excludeAllAction')));
$listAnswers();   // carla's «no» had reached her record as well

// «Hinweis» is searchable (owner 2026-12-17): the reason of an excluded row or the empty placeholders of an included one — and «Alle auswählen» then means the rows found.
$noteRows = static fn(string $html): array => preg_match_all('/aria-label="Senden an ([^"]+)"/', $html, $nm) ? $nm[1] : [];
$db->executeStatement("UPDATE newsletter_subscriber SET state = 'never_asked' WHERE email = 'carla@example.ch'");
$noteHtml  = array_map(static fn(string $q): string => $liveHtml(['id' => (string) $lid, 'f_note' => $q]), ['nicht EINGESCHALTET', 'pausiert', '{briefanrede}', 'gibt es nicht']);
$noteFound = array_map($noteRows, $noteHtml);
$noteBulk  = $bulk(['id' => (string) $lid, 'f_note' => 'leer'], false);
$noteExcl  = $exclOf($lid);
$bulk(['id' => (string) $lid], true);
check('Y14s the column «Hinweis» is SEARCHABLE (owner 2026-12-17, board B3): a reason in any case («Werbung nicht eingeschaltet» → carla, «pausiert» → dora) and the empty placeholders of an included recipient ({briefanrede} → bert); nothing found = no row; the count line stays the whole list\'s; «Zurücksetzen» appears, «Alle auswählen» carries the search and changes the rows found only',
    $noteFound === [['carla@example.ch'], ['dora@example.ch'], ['bert@example.ch'], []]
    && str_contains($noteHtml[0], 'name="f_note"') && str_contains($noteHtml[0], 'Zurücksetzen') && str_contains($noteHtml[0], '2 Empfänger · 2 ausgeschlossen (1 ')
    && str_contains($noteHtml[0], 'exclude-all?id=' . $lid . '&amp;f_note=nicht')
    && ($envelope($noteBulk)['status'] ?? '') === 'success' && $noteExcl === ['bert@example.ch'] && $exclOf($lid) === [],
    json_encode([$noteFound, $noteExcl], JSON_UNESCAPED_UNICODE) . ' ' . mb_substr(strip_tags($noteHtml[0]), 0, 300));
$listAnswers();
$db->executeStatement('DELETE FROM newsletter WHERE id = ?', [(int) $frozen->getId()]);   // later sections count the newsletters

// ── F-22: the tab «Empfänger» follows the form — the preview of values NOT saved ──
$nlState  = static fn(int $id): array => $db->fetchAssociative('SELECT source_key, source_parameters, kind, basis, updated_at, updated_by FROM newsletter WHERE id = ?', [$id]);
$exclRows = static fn(int $id): int => (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_exclusion WHERE newsletter_id = ?', [$id]);
$preview  = static function (array $get) use ($nlHost, $useRequest, $render): array {
    $useRequest($get);
    $host = $nlHost();
    $host->recipientsAction();
    return [$host->context, $render('_recipients', $host->context), $host->layoutManager->sections['main'] ?? []];
};
$useRequest(['id' => (string) $lid, 'e' => 'bert@example.ch', 'r' => 'k:2'], [], true, ['value' => false]);
$nlHost()->excludeAction();   // a manual exclusion stays applied in a preview
$stateBefore = $nlState($lid);
$exclBefore  = $exclRows($lid);
HarnessParamSource::$checkedIds = [];
[$pv1, $pv1Html, $pv1Main] = $preview(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'b', 'tage' => ['', 'di'], 'ab' => '']]);
check('Y14b F-22 recipients?source=…&p[…] (GET): the tab for the FORM\'s values — the fields of the chosen source with what was typed, its count and list (1, the source asked with the newsletter id), «Nicht gespeichert», every switch disabled until «Speichern», the list\'s links carry the values; ONE region that follows its fields',
    $pv1Main === ['Backend/NewsletterController/_recipients'] && $pv1['sourceKey'] === 'param' && $pv1['changed'] === true && $pv1['live']['included'] === 1 && $pv1['live']['problems'] === []
    && HarnessParamSource::$checkedIds === [$lid]
    && str_contains($pv1Html, 'data-fetch-region="newsletter-live-list" data-fetch-region-src="/backend/newsletter/newsletter/recipients?id=' . $lid . '" data-fetch-region-follow')
    && preg_match('/<select id="nl-' . $lid . '-p-gruppe" name="p\[gruppe\]"[^>]*form="nl-form-' . $lid . '"[^>]*>.*?<option value="b" selected>/s', $pv1Html) === 1
    && str_contains($pv1Html, 'name="_psource" value="param" form="nl-form-' . $lid . '"') && str_contains($pv1Html, '<option value="param" selected>Runde</option>')
    && str_contains($pv1Html, 'data-nl-unsaved') && str_contains($pv1Html, '1 Empfänger') && str_contains($pv1Html, 'runde@example.ch')
    && str_contains($pv1Html, 'Erst nach «Speichern»') && !str_contains($pv1Html, 'data-fetch-toggle') && preg_match('/aria-label="Senden an runde@example.ch"[^>]* disabled/', $pv1Html) === 1
    && str_contains($pv1Html, 'source=param&amp;_psource=param&amp;p%5Bgruppe%5D=b&amp;p%5Btage%5D%5B0%5D=di&amp;p%5Bab%5D=')
    && str_contains($pv1Html, 'name="p[tage][0]" value="di"'),
    json_encode([$pv1Main, $pv1['sourceKey'], $pv1['changed'], $pv1['live']['included'] ?? null, $pv1['live']['problems'] ?? null, HarnessParamSource::$checkedIds]) . ' ' . mb_substr(strip_tags($pv1Html), 0, 400));
[$pv2, $pv2Html] = $preview(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'gesperrt']]);
[$pv3, $pv3Html] = $preview(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'nix']]);
[$pv4, $pv4Html] = $preview(['id' => (string) $lid, 'source' => 'gibts-nicht', '_psource' => 'liste', 'p' => ['gruppe' => 'vip']]);
check('Y14c … a combination the source cannot read: its refusal IN PLACE of the list (no count line, no rows), quiet — not the error tone: the source\'s own ChecksParameters problem; the schema\'s error (a choice outside the options — the source not asked for recipients); an unknown source',
    $pv2['live']['problems'] === ['Die Gruppe «Gesperrt» bekommt keine Post.'] && $pv2['live']['candidates'] === [] && str_contains($pv2Html, 'data-nl-list-problems') && str_contains($pv2Html, 'Die Gruppe «Gesperrt» bekommt keine Post.')
    && !str_contains($pv2Html, 'be-modal__alert--error') && !str_contains($pv2Html, 'data-nl-count=') && !str_contains($pv2Html, 'be-list__table')
    && str_contains(implode(' ', $pv3['live']['problems']), '«Gruppe» ist keine gültige Auswahl') && $pv3['live']['candidates'] === []
    && $pv4['live']['problems'] === ['Die Empfängerquelle «gibts-nicht» gibt es nicht (mehr).'] && str_contains($pv4Html, '«gibts-nicht» (unbekannt)') && !str_contains($pv4Html, 'name="p['),
    json_encode([$pv2['live']['problems'], $pv3['live']['problems'], $pv4['live']['problems']], JSON_UNESCAPED_UNICODE));
[$pv5, $pv5Html] = $preview(['id' => (string) $lid, 'source' => 'leer', '_psource' => 'leer']);
[$pv6, $pv6Html] = $preview(['id' => (string) $lid, 'source' => 'param', '_psource' => 'liste', 'p' => ['gruppe' => 'vip', 'nur_aktive' => '1']]);
check('Y14d … an EMPTY list of a readable source is no refusal: «0 Empfänger», «Die Quelle liefert keine Empfänger.», never «Die Empfängerliste ist leer.»; fields rendered for ANOTHER source (`_psource`) give the chosen one its defaults',
    $pv5['live']['problems'] === [] && $pv5['live']['included'] === 0 && str_contains($pv5Html, '0 Empfänger') && str_contains($pv5Html, 'Die Quelle liefert keine Empfänger.') && !str_contains($pv5Html, 'Empfängerliste ist leer') && !str_contains($pv5Html, 'data-nl-list-problems')
    && $pv6['values'] === [] && preg_match('/name="p\[gruppe\]".*?<option value="a" selected>/s', $pv6Html) === 1 && $pv6['live']['included'] === 1,
    json_encode([$pv5['live']['problems'], $pv5['live']['included'], $pv6['values']], JSON_UNESCAPED_UNICODE));
[$pv7, $pv7Html] = $preview(['id' => (string) $lid, 'source' => 'liste', '_psource' => 'liste', 'p' => ['gruppe' => 'vip', 'nur_aktive' => '1']]);
[$pv8, $pv8Html] = $preview(['id' => (string) $lid, 'source' => 'liste', '_psource' => 'liste', 'p' => ['gruppe' => 'alle', 'nur_aktive' => '0']]);
check('Y14e … the STORED values again: not «changed» — the switches work (the manual exclusion applied: 2 of 4); a changed parameter of the same source: changed, the switches wait; «Aktualisieren» carries the values',
    $pv7['changed'] === false && !str_contains($pv7Html, 'data-nl-unsaved') && str_contains($pv7Html, 'data-fetch-toggle=') && $pv7['live']['included'] === 2 && str_contains($pv7Html, '2 Empfänger · 2 ausgeschlossen')
    && $pv8['changed'] === true && str_contains($pv8Html, 'data-nl-unsaved') && !str_contains($pv8Html, 'data-fetch-toggle=') && $pv8['live']['included'] === 2
    && preg_match('/<a data-fetch-region-link href="[^"]*recipients\?id=' . $lid . '&amp;source=liste&amp;_psource=liste&amp;p%5Bgruppe%5D=alle&amp;p%5Bnur_aktive%5D=0&amp;basis=opt_in(&amp;)?"[^>]*>Aktualisieren/', $pv8Html) === 1,
    json_encode([$pv7['changed'], $pv7['live']['included'], $pv8['changed'], preg_match('/href="([^"]*)"[^>]*>Aktualisieren/', $pv8Html, $mm) ? $mm[1] : '']));
// The select «Art» (newsletter-sources-bauplan stage 1): part of the region that follows its fields.
$stored = ['gruppe' => 'vip', 'nur_aktive' => '1'];
[$pa1, $pa1Html] = $preview(['id' => (string) $lid, 'source' => 'liste', '_psource' => 'liste', 'basis' => 'service', 'p' => $stored]);
[$pa2, $pa2Html] = $preview(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'basis' => 'opt_in', 'p' => ['gruppe' => 'b']]);
[$pa3, $pa3Html] = $preview(['id' => (string) $lid, 'source' => 'param', '_psource' => 'liste', 'basis' => 'opt_in', 'p' => $stored]);
[$pa4, $pa4Html] = $preview(['id' => (string) $lid, 'source' => 'liste', '_psource' => 'liste', 'basis' => 'werbung', 'p' => $stored]);
[$pa5]           = $preview(['id' => (string) $lid, 'source' => 'liste', '_psource' => 'liste', 'basis' => 'opt_in', 'p' => $stored]);
check('Y14h the select «Art» BELOW «Quelle» on the tab, always the same TWO options (ADR-063 decision 11 — no «Werbung an Kunden»), part of the follow region: the stored Art shown («Werbung mit Einwilligung» for a marketing source); another Art of the same source = «changed», computed on the detached copy (the list\'s links carry it)',
    $pa5['basis'] === 'opt_in' && $pa5['changed'] === false
    && preg_match('/name="source".*?<select id="nl-' . $lid . '-basis" name="basis" form="nl-form-' . $lid . '">\s*<option value="opt_in">Werbung mit Einwilligung<\/option>\s*<option value="service" selected>Mitteilung \(keine Werbung\)<\/option>\s*<\/select>/s', $pa1Html) === 1
    && strpos($pa1Html, 'name="basis"') < strpos($pa1Html, 'name="p[gruppe]"')
    && $pa1['basis'] === 'service' && $pa1['changed'] === true && str_contains($pa1Html, '<p class="be-form__hint" data-nl-unsaved>Nicht gespeichert.</p>')
    && str_contains($pa1Html, '&amp;basis=service'),
    json_encode([$pa5['basis'], $pa5['changed'], $pa1['basis'], $pa1['changed']]) . ' ' . mb_substr(strip_tags($pa1Html), 0, 200));
check('Y14i … the probe GET applies the Art: «Werbung mit Einwilligung» on a service source whose recipient was never asked → «Werbung nicht eingeschaltet», 0 included; a source change with the OLD source\'s fields (`_psource`) resets the Art to the new source\'s default (param → «Mitteilung»); an unknown Art: its refusal in place of the list',
    $pa2['basis'] === 'opt_in' && $pa2['live']['included'] === 0 && str_contains($pa2Html, 'Werbung nicht eingeschaltet')
    && $pa3['basis'] === 'service' && $pa3['live']['included'] === 1
    && in_array('Die Art «werbung» gibt es nicht.', $pa4['live']['problems'], true) && $pa4['live']['candidates'] === [] && str_contains($pa4Html, 'Die Art «werbung» gibt es nicht.')
    && $pa4['basis'] === 'opt_in',
    json_encode([$pa2['basis'], $pa2['live']['included'], $pa3['basis'], $pa4['live']['problems'], $pa4['basis']], JSON_UNESCAPED_UNICODE));
check('Y14f … NOTHING written by any preview: the newsletter\'s source, parameters, kind, basis, updated_at / _by and its exclusions as before',
    $nlState($lid) === $stateBefore && $exclRows($lid) === $exclBefore && $entity($lid)->getSourceKey() === 'liste',
    json_encode([$stateBefore, $nlState($lid)], JSON_UNESCAPED_UNICODE));
// The tab count follows the region (owner 2026-12-08, NEWSLETTER-TABCOUNT-001): a fetched region
// answer replaces it with the count line's number; a refused list → no number (hidden), not «0».
$tabTarget = '[data-nl-tabcount="' . $lid . '"]';
$tabCmds   = static function (array $get, bool $fetch = true) use ($useRequest, $nlHost, $cmds, $tabTarget): array {
    $useRequest($get, null, $fetch);
    return array_values(array_filter($cmds($nlHost()->recipientsAction()), static fn(array $c): bool => ($c['target'] ?? '') === $tabTarget));
};
$tc1 = $tabCmds(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'b', 'tage' => ['', 'di'], 'ab' => '']]);
$tc2 = $tabCmds(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'gesperrt']]);
$tc3 = $tabCmds(['id' => (string) $lid, 'source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'b']], false);
$tcEx = array_values(array_filter($cmds($off), static fn(array $c): bool => ($c['target'] ?? '') === $tabTarget));
check('Y14j the tab count says what the list says: a FETCHED region answer carries `replace-html` of the tab count (1 = the count line of the unsaved values); a refused combination → the span hidden and empty (no «0»); a page load none; the switch\'s answer the same `be-viewtabs__count` span',
    count($tc1) === 1 && $tc1[0]['action'] === 'replace-html' && $tc1[0]['html'] === '<span class="be-viewtabs__count" data-nl-tabcount="' . $lid . '">1</span>'
    && count($tc2) === 1 && $tc2[0]['html'] === '<span class="be-viewtabs__count" data-nl-tabcount="' . $lid . '" hidden></span>'
    && $tc3 === [] && count($tcEx) === 1 && str_contains($tcEx[0]['html'], 'class="be-viewtabs__count" data-nl-tabcount="' . $lid . '">'),
    json_encode([$tc1, $tc2, $tc3, $tcEx], JSON_UNESCAPED_UNICODE));
$useRequest(['id' => (string) $lid, 'e' => 'bert@example.ch', 'r' => 'k:2'], [], true, ['value' => true]);
$nlHost()->excludeAction();
// The save follows the fields (`_psource`): parameters rendered FOR the new source are stored with it.
$f22 = $mkNl('F-22', 'liste', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Hallo']]);
$f22Post = static function (int $fid, array $post) use ($useRequest, $nlHost): array {
    $useRequest(['id' => (string) $fid]);
    $host = $nlHost();
    $host->editAction();
    $useRequest(['id' => (string) $fid], $post + ['csrf_token' => 'tok-session', '_tab' => '2', 'stamp' => $host->context['stamp'], 'title' => 'F-22', 'subject' => 'S', 'preheader' => '',
        'blocks' => json_encode([['type' => 'heading', 'text' => 'Hallo']])]);
    $host = $nlHost();
    return [$host->editAction(), $host->context];
};
[$f22Bad, $f22BadCtx] = $f22Post((int) $f22->getId(), ['source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'nix']]);
$f22BadHtml = $f22Bad instanceof \Z77\Core\Http\Response\HtmlResponse ? $render('edit', $f22BadCtx) : '';
$badState   = $nlState((int) $f22->getId());
[$f22Ok] = $f22Post((int) $f22->getId(), ['source' => 'param', '_psource' => 'param', 'p' => ['gruppe' => 'b', 'tage' => ['', 'di'], 'ab' => '']]);
$okEntity = $entity((int) $f22->getId());
$f23 = $mkNl('F-22 ohne Skript', 'liste', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Hallo']]);
$fid = (int) $f23->getId();
[$f23Res] = $f22Post($fid, ['source' => 'param', 'p' => ['gruppe' => 'vip', 'nur_aktive' => '1']]);
check('Y14g Speichern after the fields followed the source: parameters rendered FOR the new source are checked first — refused: nothing stored (source unchanged), the window again with the error and the typed values; valid: source and parameters stored together. Without the script (no `_psource`, the old source\'s fields): the new source starts with its defaults, as before',
    $f22Bad instanceof \Z77\Core\Http\Response\HtmlResponse && $badState['source_key'] === 'liste' && str_contains($f22BadHtml, 'Nicht gespeichert:') && str_contains($f22BadHtml, '«Gruppe» ist keine gültige Auswahl')
    && $f22BadCtx['recipients']['sourceKey'] === 'param' && ($f22BadCtx['recipients']['values']['gruppe'] ?? '') === 'nix'
    && $okEntity->getSourceKey() === 'param' && $okEntity->getKind() === 'service' && $okEntity->getSourceParameters() === ['gruppe' => 'b', 'tage' => ['di'], 'ab' => ''] && $acts($f22Ok) === ['open-window']
    && $entity($fid)->getSourceKey() === 'param' && $entity($fid)->getSourceParameters()['gruppe'] === 'a' && $acts($f23Res) === ['open-window'],
    json_encode([$badState, $okEntity->getSourceKey(), $okEntity->getSourceParameters(), $entity($fid)->getSourceParameters(), $cmds($f22Ok)], JSON_UNESCAPED_UNICODE));
$db->executeStatement('DELETE FROM newsletter WHERE id IN (?, ?)', [(int) $f22->getId(), (int) $f23->getId()]);
// The Art through «Speichern» (stage 1): the posted Art counts when the fields were rendered for the chosen source.
$artW  = $mkNl('Art im Fenster', 'liste', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Hallo']]);
$awId  = (int) $artW->getId();
[$aw1] = $f22Post($awId, ['source' => 'liste', '_psource' => 'liste', 'basis' => 'service', 'p' => ['gruppe' => 'alle', 'nur_aktive' => '0']]);
$aw1State = $nlState($awId);
$useRequest(['id' => (string) $awId]);
$awCopy = $entity($newVia(['from' => 'copy', 'copy' => (string) $awId]));
[$aw1b] = $f22Post($awId, ['source' => 'liste', '_psource' => 'liste', 'basis' => 'customer', 'p' => ['gruppe' => 'alle', 'nur_aktive' => '0']]);   // a window opened before the update
$aw1bState = $nlState($awId);
[$aw2] = $f22Post($awId, ['source' => 'param', '_psource' => 'liste', 'basis' => 'opt_in', 'p' => ['gruppe' => 'alle']]);
$aw2State = $nlState($awId);
[$aw3, $aw3Ctx] = $f22Post($awId, ['source' => 'param', '_psource' => 'param', 'basis' => 'werbung', 'p' => ['gruppe' => 'b']]);
$aw3Html  = $aw3 instanceof \Z77\Core\Http\Response\HtmlResponse ? $render('edit', $aw3Ctx) : '';
$aw3State = $nlState($awId);
$artKeys  = ['source_key' => 1, 'source_parameters' => 1, 'kind' => 1, 'basis' => 1];   // the content of that click is saved first (as before)
[$aw4] = $f22Post($awId, ['source' => 'param', '_psource' => 'param', 'basis' => 'opt_in', 'p' => ['gruppe' => 'b']]);
check('Y14j «Speichern» stores the Art (basis + the derived kind): the posted Art of the same source; «Kopieren» keeps the original\'s Art; a source change without fitting fields sets the new source\'s default (param → service); an unknown Art is refused — nothing stored, the error in the window; a fitting Art on the stored source again; «customer» posted by a window opened before the update is stored as opt_in',
    $acts($aw1) === ['open-window'] && $aw1State['basis'] === 'service' && $aw1State['kind'] === 'service'
    && $awCopy->getBasis() === 'service' && $awCopy->getKind() === 'service'
    && $acts($aw1b) === ['open-window'] && $aw1bState['basis'] === 'opt_in' && $aw1bState['kind'] === 'marketing'
    && $acts($aw2) === ['open-window'] && $aw2State['source_key'] === 'param' && $aw2State['basis'] === 'service' && $aw2State['kind'] === 'service'
    && $aw3 instanceof \Z77\Core\Http\Response\HtmlResponse && array_intersect_key($aw3State, $artKeys) === array_intersect_key($aw2State, $artKeys) && str_contains($aw3Html, 'Die Art «werbung» gibt es nicht.')
    && $acts($aw4) === ['open-window'] && $entity($awId)->getBasis() === 'opt_in' && $entity($awId)->getKind() === 'marketing'
    && $entity($blankId)->getBasis() === 'opt_in',
    json_encode([$aw1State, $awCopy->getBasis(), $aw2State, $aw3State, $entity($awId)->getBasis()], JSON_UNESCAPED_UNICODE));
$db->executeStatement('DELETE FROM newsletter WHERE id IN (?, ?)', [$awId, (int) $awCopy->getId()]);
$editHelp = (string) file_get_contents($package . '/res/view/templates/Backend/NewsletterController/edit.help.tpl.php');
$artHelp  = preg_match('~<section data-help-field="basis">(.*?)</section>~s', $editHelp, $hm) === 1 ? $hm[1] : '';
check('Y14k the explanation is the HELP\'s (one field section «Art», backend-screen.md — no hint text on the screen): the two Arten and whom each reaches, who gets neither, every reason under «Hinweis», the safe-side start, that an answer during the send counts, the operator\'s judgement (R4), what became of «Werbung an Kunden»',
    $artHelp !== '' && substr_count($artHelp, '<li>') === 2 && str_contains($artHelp, '<li><strong>Werbung mit Einwilligung</strong>') && str_contains($artHelp, '<li><strong>Mitteilung (keine Werbung)</strong>')
    && array_filter([Exclusions::NOT_ASKED, Exclusions::UNSUBSCRIBED, Exclusions::UNDELIVERABLE, Exclusions::NO_RECORD, Exclusions::MANUAL], static fn(string $r): bool => !str_contains($artHelp, "«{$r}»")) === []
    && str_contains($artHelp, 'Auch Kunden bekommen Werbung nur mit einem Ja') && str_contains($artHelp, 'sicheren Seite') && str_contains($artHelp, 'während der Newsletter hinausgeht') && str_contains($artHelp, 'entscheidet der Absender')
    && str_contains($artHelp, '«Werbung an Kunden» gibt es nicht mehr')
    && !str_contains($pa1Html, 'Einwilligung</p>') && !preg_match('/be-form__hint[^>]*>[^<]*(Werbung|Einwilligung)/', $pa1Html));

// ── the send dialog ──
$useRequest(['id' => (string) $lid, '_origin' => 'window:4']);
$host = $nlHost(['sending' => ['setup' => new MailSetup(false, 'x@example.ch')]]);
$host->sendAction();
$blockedHtml = $render('send', $host->context);
check('Y15 «Senden …» with a blocking error (mail not configured): «Senden nicht möglich (n)», no send button, no «Sofort senden»',
    $host->context['check']->blocks() && str_contains($blockedHtml, 'Senden nicht möglich') && !str_contains($blockedHtml, 'E-Mails senden') && !str_contains($blockedHtml, 'Sofort senden'));
$useRequest(['id' => (string) $lid, '_origin' => 'window:4']);
$host = $nlHost();
$host->sendAction();
$sendHtml = $render('send', $host->context);
check('Y16 «Senden …» ready: the button names the count (green), the duration from the outbox pace, Betreff, Empfänger with the parameters in words, the fact line «Art: …» (no tick, Q8), warnings shown only, «Senden am» filled with now + 5 minutes; the green button sends at THAT time (`when=at`) and is the form\'s FIRST submit button — Enter never sends at once; «Sofort senden» is its own button',
    !$host->context['check']->blocks() && str_contains($sendHtml, '3 E-Mails senden') && str_contains($sendHtml, 'be-btn--confirm') && str_contains($sendHtml, 'Dauer etwa 1 Minute')
    && str_contains($sendHtml, 'Frisch für {vorname}') && str_contains($sendHtml, 'Gruppe: VIP') && preg_match('/name="when" value="now"[^>]*>Sofort senden</', $sendHtml) === 1 && substr_count($sendHtml, 'name="when"') === 2
    && abs((new DateTimeImmutable($host->context['at']))->getTimestamp() - time() - 300) <= 90 && str_contains($sendHtml, 'name="at" value="' . $host->context['at'] . '"')
    && preg_match('/<button type="submit"[^>]*>/', $sendHtml, $firstSubmit) === 1 && str_contains($firstSubmit[0], 'value="at"') && str_contains($firstSubmit[0], 'be-btn--confirm') && !str_contains($firstSubmit[0], ' hidden ')
    && preg_match('/data-nl-basis><span class="be-list__cell--muted">Art:<\/span> Werbung mit Einwilligung</', $sendHtml) === 1 && !str_contains($sendHtml, 'type="checkbox"'),
    mb_substr(strip_tags($sendHtml), 0, 400));
check('Y16a «Senden als» in the send dialog (NEWSLETTER-SENDER-001 — the debtor documents\' shared picker): the user\'s identities «Name <email>» by index, the FIRST preselected, inside the one form (both buttons post it); the explanation is the help\'s field section, not a hint on the screen',
    str_contains($sendHtml, 'data-sender-identity') && str_contains($sendHtml, '<select id="sender-identity" name="sender">')
    && str_contains($sendHtml, '<option value="0" selected>Rita Redaktor &lt;rita@muster.ch&gt;</option>') && str_contains($sendHtml, '<option value="1">Newsletter-Team &lt;team@muster.ch&gt;</option>')
    && strpos($sendHtml, 'data-sender-identity') < (int) strpos($sendHtml, '</form>') && preg_match('~<section data-help-field="sender">.*?Senden als.*?Anzeigenamen.*?Mail-Kontos.*?Testmail.*?</section>~s', (string) file_get_contents($package . '/res/view/templates/Backend/NewsletterController/edit.help.tpl.php')) === 1,
    mb_substr($sendHtml, (int) strpos($sendHtml, 'data-sender-identity') - 40, 400));
// A user WITHOUT an identity: the hint, no button (neither the green one nor «Sofort senden»); his POST is refused — nothing frozen, nothing planned.
$useRequest(['id' => (string) $lid, '_origin' => 'window:4']);
$host = $nlHost(['user' => new \Z77\Shared\Entities\BackendUser(['username' => 'ohne'])]);
$host->sendAction();
$noIdHtml = $render('send', $host->context);
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'now']);
$host = $nlHost(['user' => new \Z77\Shared\Entities\BackendUser(['username' => 'ohne'])]);
$noIdPost = $host->sendAction();
$noIdErrors = $host->context['errors'] ?? [];
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'at', 'at' => (new DateTimeImmutable('+2 days'))->format('Y-m-d\TH:i')]);
$host = $nlHost(['user' => null]);
$noUserPlan = $host->sendAction();
check('Y16b a user WITHOUT a sender identity (or none logged in): the dialog shows «Erfasse zuerst eine E-Mail an deinem User.», no «E-Mails senden», no «Sofort senden»; the POST of either button is refused on the server — the newsletter stays a draft, no recipient frozen, no sender stored',
    str_contains($noIdHtml, 'data-sender-missing') && str_contains($noIdHtml, SenderIdentities::MISSING) && !str_contains($noIdHtml, 'E-Mails senden') && !str_contains($noIdHtml, 'Sofort senden')
    && $noIdPost instanceof \Z77\Core\Http\Response\HtmlResponse && in_array(SenderIdentities::MISSING, $noIdErrors, true)
    && $noUserPlan instanceof \Z77\Core\Http\Response\HtmlResponse && in_array(SenderIdentities::MISSING, $host->context['errors'] ?? [], true)
    && $nlRow($lid)['state'] === 'draft' && $rowsOf($lid) === [] && $nlRow($lid)['sender_name'] === '',
    json_encode([$noIdErrors, $host->context['errors'] ?? null, $nlRow($lid)['state']], JSON_UNESCAPED_UNICODE));
// A FORGED index (not one of THIS user's identities, or no number at all) is refused — never another user's identity, never a fallback.
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'now', 'sender' => '5']);
$host = $nlHost();
$forged = $host->sendAction();
$forgedErrors = $host->context['errors'] ?? [];
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'now', 'sender' => 'rita@muster.ch']);
$host = $nlHost();
$host->sendAction();
$forgedHtml = $render('send', $host->context);
check('Y16c a forged «Senden als» index (5 of two, an address instead of an index) is refused in the dialog («gehört nicht zu deinem User») — nothing sent, nothing stored',
    $forged instanceof \Z77\Core\Http\Response\HtmlResponse && in_array('Der gewählte Absender gehört nicht zu deinem User.', $forgedErrors, true)
    && in_array('Der gewählte Absender gehört nicht zu deinem User.', $host->context['errors'] ?? [], true)
    && $nlRow($lid)['state'] === 'draft' && $rowsOf($lid) === [] && $nlRow($lid)['sender_name'] === '',
    json_encode([$forgedErrors, $host->context['errors'] ?? null], JSON_UNESCAPED_UNICODE));
// A refused send draws the dialog again: the posted «Senden als» stays chosen (NEWSLETTER-SENDER-002).
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'at', 'at' => '', 'sender' => '1']);
$host = $nlHost();
$host->sendAction();
$keptHtml = $render('send', $host->context);
check('Y16e a refused send (no time) comes back with the POSTED identity selected, not the first; a forged index comes back with the first',
    str_contains($keptHtml, '<option value="1" selected>Newsletter-Team') && !str_contains($keptHtml, '<option value="0" selected>')
    && str_contains($forgedHtml, '<option value="0" selected>Rita Redaktor') && !str_contains($forgedHtml, '<option value="1" selected>')
    && ($host->context['errors'] ?? []) === ['Datum und Zeit für die Planung fehlen.'] && $nlRow($lid)['state'] === 'draft',
    mb_substr($keptHtml, (int) strpos($keptHtml, 'data-sender-identity') - 40, 400));
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'at', 'at' => '2020-01-01T08:00']);
$host = $nlHost();
$past = $host->sendAction();
$pastErrors = $host->context['errors'];
$pastAt     = $host->context['at'];
// An empty (or half-filled — the browser posts '') time, and a POST that names no button: refused, never a send at once.
$emptyAt = [];
foreach ([['when' => 'at', 'at' => ''], ['at' => '']] as $emptyPost) {
    $useRequest(['id' => (string) $lid], $emptyPost + ['_origin' => 'window:4', 'sender' => '0']);
    $host = $nlHost();
    $host->sendAction();
    $emptyAt[] = [$host->context['errors'] ?? [], $nlRow($lid)['state'], count($rowsOf($lid))];
}
check('Y16d an empty time, and a POST without a button, are refused («Datum und Zeit für die Planung fehlen.») — never read as «now»: still a draft, nobody frozen',
    $emptyAt === array_fill(0, 2, [['Datum und Zeit für die Planung fehlen.'], 'draft', 0]), json_encode($emptyAt, JSON_UNESCAPED_UNICODE));
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'at', 'at' => (new DateTimeImmutable('+2 days'))->format('Y-m-d\TH:i'), 'sender' => '1']);
$planHost = $nlHost();
$planned  = $planHost->sendAction();
$plannedState = $entity($lid)->getState();
$plannedRow   = $nlRow($lid);
$plannedFlash = json_encode($planHost->messageService->flashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
// The window's address still names the draft's tab (`tab=2`): planned, it opens on «Versand» all the same.
$useRequest(['id' => (string) $lid, 'tab' => '2']);
$host = $nlHost();
$host->editAction();
$planCtx  = $host->context;
$planHtml = $render('edit', $planCtx);
$useRequest(['view' => 'sending', 'sort' => 'send', 'dir' => 'desc'], null, true);
$host = $nlHost();
$host->listAction();
$planList = $render('listAction', $host->context);
$useRequest([], [], true, ['id' => (string) $lid]);
$unsch = $nlHost()->unscheduleAction();
check('Y17a planned: the window opens on «Versand» whatever tab its address names, the card says when and to how many («Geplant für …, an 3 Empfänger»), the tab count too; «Empfänger» says the list is computed again and points to «Versand»; the flash names the list\'s tab; the list shows «Geplant» and the time in «Versand»',
    $planCtx['tab'] === 3 && preg_match('/^Geplant für (So|Mo|Di|Mi|Do|Fr|Sa) \d\d\.\d\d\. \d\d:\d\d, an 3 Empfänger$/u', $planCtx['status']->sentence) === 1 && $planCtx['status']->total === 3
    && str_contains($planHtml, 'Die Liste wird zur geplanten Zeit neu gerechnet') && str_contains($planHtml, '<label for="nl-' . $lid . '-tab-3" style=')
    && str_contains($plannedFlash, 'zu finden im Reiter «Geplant / Versand»')
    && str_contains($planList, 'data-field="state">Geplant</span>') && preg_match('/data-field="send" title="Geplant für [0-9. :]+">(So|Mo|Di|Mi|Do|Fr|Sa) \d\d\.\d\d\. \d\d:\d\d</u', $planList) === 1,
    json_encode([$planCtx['tab'], $planCtx['status']->sentence, $plannedFlash, $planCtx['status']->total, strip_tags($planList)], JSON_UNESCAPED_UNICODE));
check('Y17 «Am …» in the past is refused in the dialog with a new proposal in the field; a future time PLANS (close the dialog, the newsletter window and the list reload); «Planung aufheben» takes it back into the draft',
    $past instanceof \Z77\Core\Http\Response\HtmlResponse && in_array('Die geplante Zeit ist schon vorbei. Unten steht ein neuer Vorschlag.', $pastErrors, true) && new DateTimeImmutable($pastAt) > new DateTimeImmutable()
    && $plannedState === 'scheduled' && $acts($planned) === ['close-window', 'refresh-window', 'refresh-region'] && ($cmd($planned, 'refresh-window')['window'] ?? '') === '4'
    && $entity($lid)->getState() === 'draft' && $acts($unsch) === ['refresh-window', 'refresh-region']
    && $plannedRow['sender_name'] === 'Newsletter-Team' && $plannedRow['sender_email'] === 'team@muster.ch' && (int) $plannedRow['sender_user_id'] === 42,
    json_encode([$plannedState, $cmds($planned), $plannedRow['sender_name'] ?? null]));
$useRequest(['id' => (string) $lid], ['_origin' => 'window:4', 'when' => 'now', 'sender' => '0']);
$host    = $nlHost();
$sentNow = $host->sendAction();
$sending = $entity($lid);
check('Y18 «Sofort senden»: checked again on the server, frozen and sending at once; the dialog closes, the window and the list follow',
    $sending->getState() === 'sending' && count($rowsOf($lid)) === 4 && $acts($sentNow) === ['close-window', 'refresh-window', 'refresh-region']
    && str_contains(json_encode($host->messageService->flashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'versendet, 3 Empfänger, zu finden im Reiter «Geplant / Versand»'), json_encode([$cmds($sentNow), $host->messageService->flashes], JSON_UNESCAPED_UNICODE));
check('Y18a «Senden als» of THIS click stored with the freeze (the identity chosen at the earlier «planen» replaced): name, address, the user id',
    $nlRow($lid)['sender_name'] === 'Rita Redaktor' && $nlRow($lid)['sender_email'] === 'rita@muster.ch' && (int) $nlRow($lid)['sender_user_id'] === 42,
    json_encode(array_intersect_key($nlRow($lid), ['sender_name' => 1, 'sender_email' => 1, 'sender_user_id' => 1])));

// ── the tab «Versand» while sending ──
$useRequest(['id' => (string) $lid]);
$host = $nlHost();
$host->editAction();
$sw   = $host->context;
$swHtml = $render('edit', $sw);
check('Y19 the window of a send: tab «Versand» first, read-only content (no editor, no Speichern), «Versand abbrechen …»; the status card «Wird versendet: x von n · noch etwa N Minuten» with a bar, live while it runs',
    $sw['tab'] === 3 && !$sw['editable'] && $sw['status']->state === 'sending' && $sw['status']->live
    && str_contains($swHtml, 'Wer die Mail bekam, steht unter <label for="nl-' . $lid . '-tab-3"')
    && str_contains($swHtml, 'Wird versendet: 0 von 3') && str_contains($swHtml, '<progress') && str_contains($swHtml, 'data-fetch-live="/backend/newsletter/newsletter/status?id=' . $lid . '&amp;stamp=')
    && !str_contains($swHtml, 'data-ce-editor') && !str_contains($swHtml, '>Speichern<') && str_contains($swHtml, 'confirm?op=abort&amp;id=' . $lid) && !str_contains($swHtml, 'send?id='),
    mb_substr(strip_tags($swHtml), 0, 300));
$useRequest(['id' => (string) $lid, 'stamp' => $sw['status']->stamp()]);
$same = $nlHost()->statusAction();
$useRequest(['id' => (string) $lid, 'stamp' => 'alt']);
$moved = $nlHost()->statusAction();
check('Y20 the live listener: nothing new → 204; changed while sending → the card replaced',
    $same instanceof \Z77\Core\Http\Response\NoContentResponse && $acts($moved) === ['replace-html'] && str_contains((string) ($cmd($moved, 'replace-html')['html'] ?? ''), 'data-nl-status="' . $lid . '"'));
$useRequest(['id' => (string) $lid, 'op' => 'abort', '_origin' => 'window:4']);
$host = $nlHost();
$host->confirmAction();
$abortHtml = $render('confirm', $host->context);
$useRequest(['id' => (string) $lid], ['op' => 'abort', '_origin' => 'window:4']);
$aborted = $nlHost()->confirmAction();
$useRequest(['id' => (string) $lid]);
$host = $nlHost();
$host->editAction();
$ab = $host->context;
$abHtml = $render('edit', $ab);
check('Y21 «Versand abbrechen?» — a question, the buttons at the end; confirmed: stopped, the dialog closes; the card «Versand abgebrochen — x von n versendet» with green «Versand fortsetzen»',
    str_contains($abortHtml, 'Versand abbrechen?') && str_contains($abortHtml, 'z77-form-actions--end') && str_contains($abortHtml, '0 von 3 sind versendet')
    && $acts($aborted) === ['close-window', 'refresh-window', 'refresh-region'] && $ab['status']->state === 'aborted' && str_contains($abHtml, 'Versand abgebrochen, 0 von 3 versendet')
    && str_contains($abHtml, 'Versand fortsetzen'), json_encode([$ab['status']->state, $ab['status']->sentence], JSON_UNESCAPED_UNICODE));
$abortedRow = $db->fetchOne("SELECT id FROM newsletter_recipient WHERE newsletter_id = ? AND state = 'failed' ORDER BY id LIMIT 1", [$lid]);
$useRequest(['id' => (string) $lid, 'r' => (string) $abortedRow]);
$host = $nlHost();
$host->recipientActionsAction();
$rMenu = $render('recipientActions', $host->context);
$useRequest(['id' => (string) $lid, 'r' => (string) $abortedRow, '_origin' => 'window:4']);
$host = $nlHost();
$host->resendToAction();
$resendForm = $render('resendTo', $host->context);
$useRequest(['id' => (string) $lid], ['r' => (string) $abortedRow, 'to' => 'anna.privat@example.org', '_origin' => 'window:4']);
$host = $nlHost();
$noRecordTo   = $host->resendToAction();
$noRecordHtml = $render('resendTo', $host->context);
$noRecordRow  = $db->fetchOne('SELECT state FROM newsletter_recipient WHERE id = ?', [$abortedRow]);
$record('anna.privat@example.org');
$useRequest(['id' => (string) $lid], ['r' => (string) $abortedRow, 'to' => 'anna.privat@example.org', '_origin' => 'window:4']);
$resent = $nlHost()->resendToAction();
check('Y22a … an address without a marketing record: the window again, what was typed kept, the reason in it; the row stays failed',
    $noRecordTo instanceof \Z77\Core\Http\Response\HtmlResponse && str_contains($noRecordHtml, '«anna.privat@example.org» bekommt diesen Newsletter nicht: kein Marketing-Datensatz.')
    && str_contains($noRecordHtml, 'value="anna.privat@example.org"') && $noRecordRow === 'failed', mb_substr(strip_tags($noRecordHtml), 0, 300));
check('Y22 the ⋮ of a failed recipient (Erneut senden, An andere Adresse senden …, Adresse sperren); «An andere Adresse senden …»: the field «an» prefilled — sent: the row\'s address replaced, pending again',
    str_contains($rMenu, 'Erneut senden') && str_contains($rMenu, 'resend-to?id=' . $lid . '&amp;r=' . $abortedRow) && str_contains($rMenu, 'Adresse sperren')
    && str_contains($resendForm, 'name="to" value="') && $acts($resent) === ['close-window', 'refresh-window', 'refresh-region']
    && $db->fetchAssociative('SELECT email, state FROM newsletter_recipient WHERE id = ?', [$abortedRow]) === ['email' => 'anna.privat@example.org', 'state' => 'pending'],
    json_encode($db->fetchAssociative('SELECT email, state FROM newsletter_recipient WHERE id = ?', [$abortedRow])));
$useRequest([], [], true, ['id' => (string) $lid]);
$resumed = $nlHost()->resumeAction();
check('Y23 «Versand fortsetzen»: the stopped recipients queued again, the window reloads', $acts($resumed) === ['refresh-window', 'refresh-region'] && $entity($lid)->getState() === 'sending'
    && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND state = 'failed'", [$lid]) === 0);
$runJob($mk());
$deliver($lid);
$runJob($mk());
$useRequest(['id' => (string) $lid, 'stamp' => 'alt']);
$doneLive = $nlHost()->statusAction();
$useRequest(['id' => (string) $lid]);
$host = $nlHost();
$host->editAction();
$sentCtx = $host->context;
$sentHtml = $render('edit', $sentCtx);
check('Y24 delivered: the live listener reloads the window once the send is over; «Versendet am … — 3 zugestellt»; Kopieren; no «Abschliessen …» without recipient links',
    $entity($lid)->getState() === 'sent' && $acts($doneLive) === ['refresh-window'] && str_contains($sentHtml, 'Versendet am ') && str_contains($sentHtml, '3 zugestellt')
    && str_contains($sentHtml, 'data-window-open="/backend/newsletter/newsletter/add?from=copy&amp;copy=' . $lid . '"') && !str_contains($sentHtml, 'Abschliessen') && str_contains($sentHtml, 'data-fetch-region="newsletter-sent-list"'),
    json_encode([$entity($lid)->getState(), $sentCtx['status']->sentence, $db->fetchAllAssociative('SELECT email, state, reason FROM newsletter_recipient WHERE newsletter_id = ?', [$lid])], JSON_UNESCAPED_UNICODE));
$lidOut = $outbox($lid);
$lidCopy = $entity($newVia(['from' => 'copy', 'copy' => (string) $lid]));
$useRequest(['id' => (string) $lidCopy->getId(), '_origin' => 'window:4']);
$host = $nlHost(['user' => (static function () {
    $u = new \Z77\Shared\Entities\BackendUser(['username' => 'zweite', 'sender_identities' => [['name' => 'Zora Zweite', 'email' => 'zora@muster.ch'], ['name' => 'Rita Redaktor', 'email' => 'rita@muster.ch']]]);
    (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($u, 43);
    return $u;
})()]);
$host->sendAction();
$copySenders = $host->context['senders'] ?? [];
check('Y24a every outbox mail of the send carries «Senden als» of the click (the job signs with it: From display name + Reply-To; the From address stays the account\'s, mailing.md); «Kopieren» does NOT carry it — another user sending the copy gets HIS identities, his first preselected',
    $lidOut !== [] && array_unique(array_column($lidOut, 'sender_name')) === ['Rita Redaktor'] && array_unique(array_column($lidOut, 'sender_email')) === ['rita@muster.ch']
    && array_unique(array_map('intval', array_column($lidOut, 'sender_user_id'))) === [42]
    && $lidCopy->getSenderName() === '' && $lidCopy->getSenderEmail() === '' && $lidCopy->getSenderUserId() === null
    && ($copySenders['identities'] ?? []) === [0 => 'Zora Zweite <zora@muster.ch>', 1 => 'Rita Redaktor <rita@muster.ch>'] && ($copySenders['selected'] ?? -1) === 0,
    json_encode([array_column($lidOut, 'sender_name'), $lidCopy->getSenderName(), $copySenders], JSON_UNESCAPED_UNICODE));
$db->delete('newsletter', ['id' => $lidCopy->getId()]);
$failRow = (int) $db->fetchOne("SELECT id FROM newsletter_recipient WHERE newsletter_id = ? AND email = 'carla@example.ch'", [$lid]);
$db->update('newsletter_recipient', ['state' => 'failed', 'reason' => 'Postfach voll'], ['id' => $failRow]);
$useRequest(['id' => (string) $lid]);
$host = $nlHost();
$host->editAction();
$failHtml = $render('edit', $host->context);
$useRequest([], [], true, ['id' => (string) $lid, 'r' => (string) $failRow]);
$blocked = $nlHost()->blockAction();
$useRequest([], [], true, ['id' => (string) $lid, 'r' => 'failed']);
$again = $nlHost()->resendAction();
check('Y25 a failed recipient: listed FIRST with its reason, the green «1 fehlgeschlagene erneut senden»; «Adresse sperren» → the Sperrliste (unzustellbar); «erneut senden» queues it again',
    strpos($failHtml, 'carla@example.ch') < (int) strpos($failHtml, 'bert@example.ch') && str_contains($failHtml, 'Postfach voll') && str_contains($failHtml, '1 fehlgeschlagene erneut senden')
    && $acts($blocked) === ['refresh-window', 'refresh-region'] && $db->fetchOne('SELECT reason FROM newsletter_suppression WHERE email = ?', ['carla@example.ch']) === 'undeliverable'
    && ($envelope($again)['status'] ?? '') === 'success' && $db->fetchOne('SELECT state FROM newsletter_recipient WHERE id = ?', [$failRow]) === 'pending',
    json_encode([strpos($failHtml, 'carla@example.ch'), strpos($failHtml, 'bert@example.ch'), str_contains($failHtml, 'Postfach voll'), str_contains($failHtml, '1 fehlgeschlagene erneut senden'), $acts($blocked), $db->fetchOne('SELECT reason FROM newsletter_suppression WHERE email = ?', ['carla@example.ch']), $db->fetchOne('SELECT state FROM newsletter_recipient WHERE id = ?', [$failRow])], JSON_UNESCAPED_UNICODE));

// ── recipient links, links_until, close ──
$linkNl = $mkNl('Mit Link', 'send', NewsletterView::BASIS_OPT_IN, [['type' => 'button', 'label' => 'Bestellen', 'link' => 'order']]);
$linkStatus = \Z77\Module\Newsletter\Ui\SendStatus::of($linkNl, [], 3, 60, [], [], 'Bestellseite', new DateTimeImmutable());
$db->update('newsletter', ['state' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'send_started_at' => date('Y-m-d H:i:s')], ['id' => $linkNl->getId()]);
$useRequest(['id' => (string) $linkNl->getId()]);
$host = $nlHost();
$host->editAction();
$linkHtml = $render('edit', $host->context);
$useRequest(['id' => (string) $linkNl->getId()], ['until' => '2020-01-01T08:00', '_origin' => 'window:4']);
$host = $nlHost();
$pastLinks = $host->linksUntilAction();
$pastErr   = $host->context['error'] ?? '';
$useRequest(['id' => (string) $linkNl->getId()], ['until' => (new DateTimeImmutable('+5 days'))->format('Y-m-d\T') . '12:00', '_origin' => 'window:4']);
$setLinks = $nlHost()->linksUntilAction();
$useRequest(['id' => (string) $linkNl->getId()], ['op' => 'close', '_origin' => 'window:4']);
$closedAns = $nlHost()->confirmAction();
check('Y26 a newsletter WITH recipient links (block field `link`): «Abschliessen …» and «Links gültig bis …» in the action row, the card names the link; links_until in the past refused, a future one stored; «Abschliessen» closes',
    $host->context !== [] && str_contains($linkHtml, 'Abschliessen …') && str_contains($linkHtml, 'links-until?id=' . $linkNl->getId()) && str_contains($linkHtml, 'Links zur ')
    && str_contains($pastErr, 'Vergangenheit') && $acts($setLinks) === ['close-window', 'refresh-window', 'refresh-region'] && $entity((int) $linkNl->getId())->getLinksUntil()?->format('H:i') === '12:00'
    && $acts($closedAns) === ['close-window', 'refresh-window', 'refresh-region'] && $entity((int) $linkNl->getId())->getClosedAt() !== null,
    json_encode([str_contains($linkHtml, 'Abschliessen …'), str_contains($linkHtml, 'links-until?id=' . $linkNl->getId()), str_contains($linkHtml, 'Links zur '), $entity((int) $linkNl->getId())->getLinksUntil()?->format('Y-m-d H:i'), $entity((int) $linkNl->getId())->getClosedAt(), $cmds($setLinks)], JSON_UNESCAPED_UNICODE));

// ── delete ──
$useRequest(['id' => (string) $blankId], ['op' => 'delete', '_origin' => 'region:newsletter-find-list']);
$deleted = $nlHost()->confirmAction();
$useRequest(['id' => (string) $lid], ['op' => 'delete']);
$host = $nlHost();
$noDelete = $host->confirmAction();
check('Y27 «Löschen …» a draft: gone (window closes, list reloads); a sent newsletter is never deleted (the refusal in the dialog)',
    $acts($deleted) === ['close-window', 'refresh-region'] && $db->fetchOne('SELECT COUNT(*) FROM newsletter WHERE id = ?', [$blankId]) == 0
    && $noDelete instanceof \Z77\Core\Http\Response\HtmlResponse && str_contains($host->context['error'], 'Nur ein Entwurf') && $nlRow($lid) !== [],
    json_encode([$acts($deleted), $db->fetchOne('SELECT COUNT(*) FROM newsletter WHERE id = ?', [$blankId]), get_class($noDelete), $host->context['error'] ?? null], JSON_UNESCAPED_UNICODE));

// ── the test mail dialog ──
$useRequest(['id' => (string) $likeId]);
$host = $nlHost(['sending' => ['setup' => new MailSetup(false, 'x@example.ch')]]);
$host->testAction();
$testOff = $render('test', $host->context);
$useRequest(['id' => (string) $likeId]);
$host = $nlHost();
$host->testAction();
$testHtml = $render('test', $host->context);
check('Y28 «Testmail …»: the address prefilled with the user\'s own; mail not configured → the reason, no send button',
    str_contains($testHtml, 'value="ich@muster.ch"') && str_contains($testHtml, 'Testmail senden') && str_contains($testOff, MailSetup::NOT_CONFIGURED) && !str_contains($testOff, 'type="submit"'));
$tSpy    = new HarnessTransport();
$tMailer = new Mailer($tSpy, 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class]));
$useRequest(['id' => (string) $likeId], ['to' => 'ich@muster.ch', 'sender' => '1', '_origin' => 'window:4']);
$host = $nlHost(['sending' => ['mailer' => $tMailer]]);
$host->testAction();
$tSent  = $host->context['sent'] ?? '';
$tKept  = $render('test', $host->context);
$tData  = $tSpy->sent[0]['data'] ?? '';
$tHead  = iconv_mime_decode_headers((string) substr($tData, 0, (int) strpos($tData, "\r\n\r\n")), ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: [];
$useRequest(['id' => (string) $likeId], ['to' => 'ich@muster.ch', 'sender' => '7', '_origin' => 'window:4']);
$host = $nlHost(['sending' => ['mailer' => $tMailer]]);
$host->testAction();
$tForged = $host->context['error'] ?? '';
$useRequest(['id' => (string) $likeId, '_origin' => 'window:4']);
$host = $nlHost(['user' => new \Z77\Shared\Entities\BackendUser(['username' => 'ohne']), 'sending' => ['mailer' => $tMailer]]);
$host->testAction();
$tNoIdHtml = $render('test', $host->context);
$useRequest(['id' => (string) $likeId], ['to' => 'ich@muster.ch', '_origin' => 'window:4']);
$host = $nlHost(['user' => new \Z77\Shared\Entities\BackendUser(['username' => 'ohne']), 'sending' => ['mailer' => $tMailer]]);
$host->testAction();
$tNoId = $host->context['error'] ?? '';
check('Y28a the test mail is signed like the send: the picker «Senden als» in the dialog (first preselected); the chosen identity is From display name + Reply-To, the From address the account\'s; a forged index and a user without an identity are refused before anything goes out (no button for the latter)',
    str_contains($testHtml, '<select id="sender-identity" name="sender">') && str_contains($testHtml, '<option value="0" selected>Rita Redaktor')
    && str_contains($tSent, 'Testmail gesendet an ich@muster.ch') && count($tSpy->sent) === 1
    && str_contains((string) ($tHead['From'] ?? ''), 'Newsletter-Team') && str_contains((string) ($tHead['From'] ?? ''), 'no-reply@newsletter.example') && str_contains((string) ($tHead['Reply-To'] ?? ''), 'team@muster.ch')
    && $tForged === 'Nicht gesendet: Der gewählte Absender gehört nicht zu deinem User.'
    && $tNoId === 'Nicht gesendet: ' . SenderIdentities::MISSING && str_contains($tNoIdHtml, 'data-sender-missing') && !str_contains($tNoIdHtml, 'type="submit"'),
    json_encode([$tSent, $tHead['From'] ?? null, $tHead['Reply-To'] ?? null, $tForged, $tNoId, count($tSpy->sent)], JSON_UNESCAPED_UNICODE));
check('Y28c after the test mail the dialog keeps the POSTED identity selected — a second test mail goes out in the same name (NEWSLETTER-SENDER-002)',
    str_contains($tKept, 'data-nl-test-sent') && str_contains($tKept, '<option value="1" selected>Newsletter-Team') && !str_contains($tKept, '<option value="0" selected>'),
    mb_substr($tKept, (int) strpos($tKept, 'data-sender-identity') - 40, 400));

// The test mail's identity is proposed by both dialogs (NEWSLETTER-SENDER-003, owner 2026-12-20).
$proposed = static function (string $action, ?\Z77\Shared\Entities\BackendUser $user = null) use ($useRequest, $nlHost, $likeId, $em): mixed {
    $em->getRepository(Newsletter::class)->fresh($likeId);
    $useRequest(['id' => (string) $likeId]);
    $host = $nlHost($user === null ? [] : ['user' => $user]);
    $host->{$action}();
    return $host->context['senders']['selected'] ?? null;
};
$stampOf   = static fn(): mixed => $nlRow($likeId)['updated_at'];
$stampSeen = $stampOf();
$keptRow   = $nlRow($likeId);
$bySend    = $proposed('sendAction');
$byTest    = $proposed('testAction');
$byOther   = $proposed('sendAction', new \Z77\Shared\Entities\BackendUser(['username' => 'andere', 'sender_identities' => [['name' => 'Andere', 'email' => 'andere@muster.ch'], ['name' => 'Zweite', 'email' => 'zweite@muster.ch']]]));
$useRequest(['id' => (string) $likeId], ['to' => 'ich@muster.ch', 'sender' => '0', '_origin' => 'window:4']);
$host = $nlHost(['sending' => ['mailer' => $tMailer]]);
$host->testAction();
$afterFirst = $proposed('sendAction');
$sentBefore = [$nlRow($lid)['sender_name'], $nlRow($lid)['sender_email']];
$em->getRepository(Newsletter::class)->rememberSender($lid, new SenderIdentity('Fremd', 'fremd@muster.ch'), 9);
check('Y28d the identity of the last test mail is remembered on the draft: «Senden …» and «Testmail …» opened anew preselect it, and the first again after a test with the first; a user who does not have it gets his own first; a sent newsletter keeps what it was sent with; the draft counts as unchanged (an open window stays current)',
    $keptRow['sender_email'] === 'team@muster.ch' && $bySend === 1 && $byTest === 1 && $byOther === 0 && $afterFirst === 0
    && [$nlRow($lid)['sender_name'], $nlRow($lid)['sender_email']] === $sentBefore && $stampOf() === $stampSeen,
    json_encode([$keptRow['sender_email'], $bySend, $byTest, $byOther, $afterFirst, $sentBefore, $stampSeen, $stampOf()]));
$tSpy->sent = [];

// The last test mail in the dialog (NEWSLETTER-TEST-RESULT-001).
$lastLine = static fn(string $html): string => preg_match('~data-nl-test-last>(.*?)</p>~s', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '';
$testGet  = static function () use ($useRequest, $nlHost, $render, $likeId, $lastLine): string {
    $useRequest(['id' => (string) $likeId]);
    $host = $nlHost();
    $host->testAction();
    return $lastLine($render('test', $host->context));
};
$testPost = static function (Mailer $mailer, string $now) use ($useRequest, $nlHost, $render, $likeId): string {
    $useRequest(['id' => (string) $likeId], ['to' => 'ich@muster.ch', 'sender' => '0', '_origin' => 'window:4']);
    $host = $nlHost(['now' => new DateTimeImmutable($now), 'sending' => ['mailer' => $mailer]]);
    $host->testAction();
    return $render('test', $host->context);
};
$lineBefore = $lastLine($testHtml);
$postSent   = $testPost($tMailer, '2032-01-05 10:44:00');
$lineSent   = $testGet();
$tSpy->before = static function (): void { throw new \RuntimeException('Postfach <voll>'); };
$postFailed = $testPost($tMailer, '2032-01-05 10:45:00');
$lineFailed = $testGet();
$postDisk   = $testPost(new Mailer(new FileTransport($base . '/outbox-test'), 'no-reply@newsletter.example', 'Newsletter', new InlineImages(['logo' => HarnessLogo::class])), '2032-01-05 10:46:00');
$lineDisk   = $testGet();
$db->executeStatement("UPDATE newsletter_recipient SET test_result = '', tested_at = NULL WHERE newsletter_id = ? AND state = 'test'", [$likeId]);
$lineOld    = $testGet();
check('Y28b opened anew the dialog names the last test mail: nothing before the first one; «gesendet an …»; «nicht gesendet: <reason>» (escaped); with the transport `file` never «gesendet»; a row from before → «nicht bekannt»; the answer of the click itself stands alone',
    $lineBefore === '' && $lineSent === 'Letzte Testmail: 05.01.2032 10:44, gesendet an ich@muster.ch'
    && $lineFailed === 'Letzte Testmail: 05.01.2032 10:45, nicht gesendet: Postfach <voll>'
    && $lineDisk === 'Letzte Testmail: 05.01.2032 10:46, an ich@muster.ch nur als Datei abgelegt, nicht verschickt'
    && $lineOld === 'Letzte Testmail an ich@muster.ch. Ob sie gesendet wurde, ist nicht bekannt'
    && str_contains($postSent, 'Testmail gesendet an ich@muster.ch · 10:44') && str_contains($postFailed, 'Nicht gesendet: Postfach &lt;voll&gt;')
    && str_contains($postDisk, 'Testmail an ich@muster.ch nur als Datei abgelegt, nicht verschickt · 10:46')
    && !str_contains($postSent . $postFailed . $postDisk, 'data-nl-test-last'),
    json_encode([$lineBefore, $lineSent, $lineFailed, $lineDisk, $lineOld], JSON_UNESCAPED_UNICODE));

// ── the status card in its other states (pure) ──
$sNl = new Newsletter('S', 'send', NewsletterView::BASIS_OPT_IN, 'x', new DateTimeImmutable());
(fn() => [$this->state = 'scheduled', $this->scheduledAt = new DateTimeImmutable('2026-12-10 08:00')])->call($sNl);
$soon = \Z77\Module\Newsletter\Ui\SendStatus::of($sNl, [], 10, 60, [], [], '', new DateTimeImmutable('2026-12-09 08:00'));
$soonOne = \Z77\Module\Newsletter\Ui\SendStatus::of($sNl, [], 10, 60, [], [], '', new DateTimeImmutable('2026-12-09 08:00'), [], 1);
$late = \Z77\Module\Newsletter\Ui\SendStatus::of($sNl, [], 10, 60, ['Der automatische Versand läuft nicht.'], [], '', new DateTimeImmutable('2026-12-11 08:00'));
(fn() => [$this->state = 'sent', $this->sentAt = new DateTimeImmutable('2026-12-04 09:12'), $this->redirectTo = 'test@muster.example'])->call($sNl);
$rv = static fn(int $id, string $state): \Z77\Module\Newsletter\Sending\RecipientStatus => new \Z77\Module\Newsletter\Sending\RecipientStatus(
    new RecipientView($id, 1, "r{$id}@example.ch", '', '', '', [], null, $state), '', $state === 'sent' ? 'sent' : null, null, null);
$testSend = \Z77\Module\Newsletter\Ui\SendStatus::of($sNl, [$rv(1, 'sent'), $rv(2, 'sent')], 10, 60, [], [], '', new DateTimeImmutable());
check('Y29 the status card in words: «Geplant für Do 10.12. 08:00»; overdue with the reason; a test send «Testversand — alle 2 Mails gingen an …»; never «Job», «Queue», «Outbox»',
    $soon->sentence === 'Geplant für Do 10.12. 08:00' && $late->tone === 'warn' && $late->problems === ['Der automatische Versand läuft nicht.'] && str_contains($late->sentence, 'Überfällig')
    && $soonOne->sentence === 'Geplant für Do 10.12. 08:00, an 1 Empfänger' && $soonOne->total === 1
    && $testSend->sentence === 'Testversand: alle 2 Mails gingen an test@muster.example' && $testSend->label === 'Testversand'
    && preg_match('/Job|Queue|Outbox/i', $soon->sentence . $late->sentence . $testSend->sentence . implode('', $testSend->lines)) === 0
    && str_contains(implode(' ', $linkStatus->lines) . $linkStatus->sentence, 'Noch nicht gesendet'),
    json_encode([$soon->sentence, $late->sentence, $testSend->sentence], JSON_UNESCAPED_UNICODE));

// ── the dashboard ──
$dash  = static fn(array $problems): array => [...(new \Z77\Module\Newsletter\Dashboard\NewsletterDashboard(static fn(): array => $problems))->entries($cron)];
$db->executeStatement("UPDATE newsletter SET state = 'sending' WHERE id = ?", [$copy->getId()]);
$withProblem = $dash(['läuft nicht']);
$noProblem   = $dash([]);
$db->executeStatement("UPDATE newsletter SET state = 'draft' WHERE id = ?", [$copy->getId()]);
$labels = static fn(array $entries): array => array_map(static fn($e): string => $e->label, $entries);
check('Y30 the dashboard (ADR-052): «Newsletter-Versand läuft nicht» (urgent) only while a send should move and the runner has problems; «Newsletter mit fehlgeschlagenen Empfängern» (todo) for a recent send with a real failure',
    in_array('Newsletter-Versand läuft nicht', $labels($withProblem), true) && !in_array('Newsletter-Versand läuft nicht', $labels($noProblem), true)
    && in_array('Newsletter mit fehlgeschlagenen Empfängern', $labels($withProblem), true) === ((int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_recipient r JOIN newsletter n ON n.id = r.newsletter_id WHERE r.state = 'failed' AND n.state = 'sent' AND n.closed_at IS NULL AND r.reason NOT IN (?, ?)", [NewsletterSending::ABORTED, NewsletterSending::CLOSED]) > 0),
    json_encode($labels($withProblem), JSON_UNESCAPED_UNICODE));

// ── O. the one list and its filters ──────────────────────────────────────

/** A role a project registers that can list its holders — one query on the EM's connection (a harness table). */
abstract class HarnessListedRole implements \Z77\Module\Contact\Roles\ContactRoleInterface, \Z77\Module\Contact\Roles\ListsContacts
{
    abstract protected function code(): string;
    public function contactIds(): array
    {
        $repository = DI::getUnifiedEntityManager()->getRepository(\Z77\Module\Contact\Entities\Contact::class);
        $connection = (fn() => $this->connection())->call($repository);
        return array_map('intval', $connection->fetchFirstColumn('SELECT contact_id FROM harness_role_holder WHERE role = ? ORDER BY contact_id', [$this->code()]));
    }
    public function state(\Z77\Module\Contact\Entities\Contact $contact): \Z77\Module\Contact\Roles\ContactRoleState { throw new \LogicException('not asked by the newsletter'); }
    public function stateForNew(): \Z77\Module\Contact\Roles\ContactRoleState { throw new \LogicException('not asked by the newsletter'); }
    public function switchOn(\Z77\Module\Contact\Entities\Contact $contact): void { throw new \LogicException('not asked by the newsletter'); }
    public function switchOff(\Z77\Module\Contact\Entities\Contact $contact): void { throw new \LogicException('not asked by the newsletter'); }
}

/** Holding it is a customer relationship (like «Debitor», «Kreditor») — nothing in the newsletter asks that any more. */
final class HarnessCustomerRole extends HarnessListedRole
{
    protected function code(): string { return 'kunde'; }
    public function label(): string { return 'Kunde'; }
    public function provesCustomer(): bool { return true; }
}

/** A prospect: listable, proves nothing. */
final class HarnessProspectRole extends HarnessListedRole
{
    protected function code(): string { return 'interessent'; }
    public function label(): string { return 'Interessent'; }
    public function provesCustomer(): bool { return false; }
}

/** A role that cannot list its holders — never offered as «Rolle». */
final class HarnessPlainRole implements \Z77\Module\Contact\Roles\ContactRoleInterface
{
    public function label(): string { return 'Notiz'; }
    public function state(\Z77\Module\Contact\Entities\Contact $contact): \Z77\Module\Contact\Roles\ContactRoleState { throw new \LogicException('not asked'); }
    public function stateForNew(): \Z77\Module\Contact\Roles\ContactRoleState { throw new \LogicException('not asked'); }
    public function switchOn(\Z77\Module\Contact\Entities\Contact $contact): void { throw new \LogicException('not asked'); }
    public function switchOff(\Z77\Module\Contact\Entities\Contact $contact): void { throw new \LogicException('not asked'); }
}

/** An optional source whose other package comes and goes. */
final class HarnessOptionalSource implements RecipientSource, OptionalSource
{
    public static bool $available = false;
    public static function available(): bool { return self::$available; }
    public function label(): string { return 'Optional'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

/** Unavailable AND not instantiable without arguments: skipped before the instantiation check, so no error. */
final class HarnessUnavailableNeedsArgs implements RecipientSource, OptionalSource
{
    public function __construct(public string $x) {}
    public static function available(): bool { return false; }
    public function label(): string { return ''; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

echo "\nO. The one list «Marketing-Datensätze» with module-contact: the filters Rolle and Gruppe, the record's values, the gate behind them, the cost; what became of the sources «Kontakte» and «Members»\n";
HarnessOptionalSource::$available = false;
$skipped = new RecipientSources(['optional' => HarnessOptionalSource::class, 'broken' => HarnessUnavailableNeedsArgs::class]);
HarnessOptionalSource::$available = true;
$taken = new RecipientSources(['optional' => HarnessOptionalSource::class]);
check('O1 OptionalSource: an unavailable source is skipped BEFORE the entry is checked (no key, no error even for a class needing arguments); available, it is registered',
    $skipped->keys() === [] && !$skipped->has('optional') && $taken->keys() === ['optional']);

// The installation gains module-contact (its migrations into the same schema); the project module
// registers three roles: two that list their holders (a customer role, a prospect role), one that does not.
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => [], 'dms' => [], 'mailing' => [], 'contact' => []],
], true) . ';');
$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$override, $package]],
        'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$shop]],
        'Z77\\Module\\Dms\\'        => ['sourcePaths' => [$root . '/packages/module-dms']],
        'Z77\\Module\\Mailing\\'    => ['sourcePaths' => [$root . '/packages/module-mailing']],
        'Z77\\Module\\Contact\\'    => ['sourcePaths' => [$root . '/packages/module-contact']],
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('project/shop/src/App/Config/contactRolesConfig.inc.php', "<?php return ['kunde' => \\HarnessCustomerRole::class, 'interessent' => \\HarnessProspectRole::class, 'notiz' => \\HarnessPlainRole::class];");
$rm($base . '/var/cache');
$em = $wireDi();
DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-session'; } }, true);
[$oCode, $oOut] = $run(['command' => 'migrate']);
$db->executeStatement('CREATE TABLE harness_role_holder (contact_id INT NOT NULL, role VARCHAR(16) NOT NULL)');

/** One contact row (every column, the defaults of a new contact), its id. */
$oContact = static function (array $values) use ($db): int {
    $db->insert('contact', $values + ['kind' => 'person', 'company' => '', 'first_name' => '', 'last_name' => '', 'language' => 'de', 'email' => '', 'phone' => '',
        'active' => 1, 'newsletter_consent_source' => '', 'newsletter_consent_at' => null]);
    return (int) $db->lastInsertId();
};
/** One address linked to $contactId with type $type. */
$oLink = static function (int $contactId, string $type, array $address) use ($db): void {
    $db->insert('address', $address + ['salutation' => '', 'title' => '', 'first_name' => '', 'name' => '', 'address_row' => '', 'street' => '', 'house_no' => '',
        'zip' => '', 'city' => '', 'country' => 'CH', 'email' => '', 'phone' => '', 'letter_salutation' => '']);
    $db->insert('contact_address', ['type_code' => $type, 'title' => '', 'contact_id' => $contactId, 'address_id' => (int) $db->lastInsertId()]);
};
$oHold = static fn(int $contactId, string $role) => $db->insert('harness_role_holder', ['contact_id' => $contactId, 'role' => $role]);

$o = [];
// Anna: consent; a main link FIRST, then two «Newsletter» links — the type wins over the link order, the first Newsletter link with an e-mail.
$o['anna'] = $oContact(['first_name' => 'Anna', 'last_name' => 'Aebi', 'email' => 'anna-kontakt@kontakt.example', 'newsletter_consent_source' => 'Messe Bern', 'newsletter_consent_at' => '2026-12-01 10:00:00']);
$oLink($o['anna'], 'main', ['salutation' => 'Frau', 'first_name' => 'Anna', 'name' => 'Aebi', 'email' => 'anna@kontakt.example']);
$oLink($o['anna'], 'newsletter', ['salutation' => 'Frau', 'first_name' => 'Anna', 'name' => 'Aebi', 'email' => 'anna-news@kontakt.example', 'letter_salutation' => 'Liebe Anna']);
$oLink($o['anna'], 'newsletter', ['first_name' => 'Zweit', 'name' => 'Adresse', 'email' => 'anna-news2@kontakt.example']);
// Beta AG (fr): a «Newsletter» link WITHOUT e-mail → the main address; a customer.
$o['beta'] = $oContact(['kind' => 'organisation', 'company' => 'Beta AG', 'language' => 'fr', 'email' => 'kontakt@beta.example']);
$oLink($o['beta'], 'newsletter', ['first_name' => 'Nina', 'name' => 'Ohne']);
$oLink($o['beta'], 'main', ['salutation' => 'Herr', 'first_name' => 'Bruno', 'name' => 'Berger', 'email' => 'info@beta.example']);
$oHold($o['beta'], 'kunde');
// Carl: no address → contact.email; a prospect only.
$o['carl'] = $oContact(['first_name' => 'Carl', 'last_name' => 'Christen', 'email' => 'carl@kontakt.example']);
$oHold($o['carl'], 'interessent');
// Dora: a main address without e-mail → contact.email, greeted with the main address's fields; customer AND prospect.
$o['dora'] = $oContact(['first_name' => 'Dora', 'last_name' => 'Dubach', 'email' => 'dora@kontakt.example']);
$oLink($o['dora'], 'main', ['salutation' => 'Frau', 'title' => 'Dr.', 'first_name' => 'Doris', 'name' => 'Dubach']);
$oHold($o['dora'], 'kunde');
$oHold($o['dora'], 'interessent');
// Emil: no e-mail anywhere.
$o['emil'] = $oContact(['first_name' => 'Emil', 'last_name' => 'Egli']);
// Fritz: INACTIVE — never, though with consent and a customer.
$o['fritz'] = $oContact(['first_name' => 'Fritz', 'last_name' => 'Frei', 'email' => 'fritz@kontakt.example', 'active' => 0, 'newsletter_consent_source' => 'Telefon', 'newsletter_consent_at' => '2026-12-01 10:00:00']);
$oHold($o['fritz'], 'kunde');
// One address, three contacts: Gamma GmbH (customer), Hans (a consent recorded on the contact), Ida (none).
$o['gamma'] = $oContact(['kind' => 'organisation', 'company' => 'Gamma GmbH', 'email' => 'team@gamma.example']);
$oHold($o['gamma'], 'kunde');
$o['hans'] = $oContact(['first_name' => 'Hans', 'last_name' => 'Huber', 'email' => 'Team@Gamma.example', 'newsletter_consent_source' => 'Telefon', 'newsletter_consent_at' => '2026-12-01 10:00:00']);
$o['ida']  = $oContact(['first_name' => 'Ida', 'last_name' => 'Imhof', 'email' => 'team@gamma.example']);
// One address, two contacts.
$o['jo']  = $oContact(['first_name' => 'Jo', 'last_name' => 'Jost', 'email' => 'same@kontakt.example']);
$o['kim'] = $oContact(['first_name' => 'Kim', 'last_name' => 'Keller', 'email' => 'same@kontakt.example']);
// Lutz AG: no person name, no address → the company is the name.
$o['lutz'] = $oContact(['kind' => 'organisation', 'company' => 'Lutz AG', 'email' => 'info@lutz.example']);

// Every active contact has its record (section MR proves how): the list is computed from the records alone.
MarketingRecords::create()->reconcile();
// Fritz said yes before he became inactive; somebody who never was a contact is there too (the harness's own people).
$record('fritz@kontakt.example');
// In record order: the reconciliation writes its new records by e-mail, Fritz came after it.
$oMail = ['anna' => 'anna-news@kontakt.example', 'carl' => 'carl@kontakt.example', 'dora' => 'dora@kontakt.example', 'beta' => 'info@beta.example', 'lutz' => 'info@lutz.example',
    'jo' => 'same@kontakt.example', 'gamma' => 'team@gamma.example', 'fritz' => 'fritz@kontakt.example'];
/** The addresses of $who, in record order. */
$oMails = static fn(string ...$who): array => array_values(array_intersect_key($oMail, array_flip($who)));

$oSources = RecipientSources::fromModules(DI::getModuleManager());
$oSource  = $oSources->get('subscribers');
$oParams  = $oSource->parameters();
check('O2 with module-contact registered the ONE built-in list has two filters (owner Q1), both required selects at rest on «Alle»: «Rolle» with every role that lists its holders («Notiz» cannot — not offered), then «Gruppe», present with an EMPTY tree; no source «Kontakte» beside it' . ($oCode !== 0 ? " — migrate exit {$oCode}: " . trim($oOut) : ''),
    $oCode === 0 && ContactAddresses::available() && $oSource instanceof SubscriberSource && !$oSources->has('contacts') && !$oSources->has('members')
    && $oSource->label() === 'Marketing-Datensätze' && $oSource->kind() === RecipientSource::MARKETING && array_keys($oSource->placeholders()) === ['vorname', 'briefanrede']
    && count($oParams) === 2 && $oParams[0]['key'] === ContactAddresses::ROLE && $oParams[0]['kind'] === 'select' && $oParams[0]['label'] === 'Rolle' && !empty($oParams[0]['required'])
    && $oParams[0]['default'] === 'all' && $oParams[0]['options'] === ['all' => 'Alle', 'kunde' => 'Kunde', 'interessent' => 'Interessent']
    && $oParams[1]['key'] === ContactAddresses::GROUP && $oParams[1]['kind'] === 'select' && $oParams[1]['label'] === 'Gruppe' && !empty($oParams[1]['required'])
    && $oParams[1]['default'] === 'all' && $oParams[1]['options'] === ['all' => 'Alle'],
    json_encode([$oCode, $oSources->keys(), $oParams], JSON_UNESCAPED_UNICODE));

$oConn     = (fn() => $this->connection())->call(DI::getUnifiedEntityManager()->getRepository(\Z77\Module\Contact\Entities\Contact::class));
$oQuestion = static fn(): int => (int) $oConn->fetchNumeric("SHOW SESSION STATUS LIKE 'Questions'")[1];
/** The list as a new request computes it (role and tree are read once per instance), and the statements the source sent (the second SHOW counts itself once). */
$oList = static function (string $role = 'all', string $group = 'all') use ($oQuestion): array {
    $source = RecipientSources::fromModules(DI::getModuleManager())->get('subscribers');
    $start  = $oQuestion();
    $list   = iterator_to_array($source->recipients([ContactAddresses::ROLE => $role, ContactAddresses::GROUP => $group]), false);
    return [$list, $oQuestion() - $start - 1];
};
$oTo   = static fn(array $list): array => array_map(static fn(RecipientCandidate $c): string => $c->email, $list);
$oShow = static fn(array $list): string => json_encode(array_map(static fn(RecipientCandidate $c): array => [$c->email, $c->name, $c->language, $c->values], $list), JSON_UNESCAPED_UNICODE);
[$oAll, $oAllQ] = $oList();
$oBy = array_column(array_map(static fn(RecipientCandidate $c): array => ['to' => $c->email, 'c' => $c], $oAll), 'c', 'to');
check('O3 «Alle»: EVERY marketing record once, in record order — also those no contact has (a yes outlives its contact, owner Q6): the people of the sections before, the inactive Fritz; one per address (Gamma / Hans / Ida, Jo / Kim); Emil without an address has no record',
    $oTo($oAll) === $db->fetchFirstColumn('SELECT email FROM newsletter_subscriber ORDER BY id') && isset($oBy['anna@example.ch'], $oBy['fritz@kontakt.example'])
    && array_values(array_intersect($oTo($oAll), $oMail)) === $oMails('anna', 'beta', 'carl', 'dora', 'gamma', 'jo', 'lutz', 'fritz'), $oShow($oAll));
$oIs = static fn(string $who, string $name, string $language, array $values): bool => isset($oBy[$oMail[$who]]) && $oBy[$oMail[$who]]->name === $name && $oBy[$oMail[$who]]->language === $language
    && $oBy[$oMail[$who]]->values === $values && $oBy[$oMail[$who]]->reference === '' && $oBy[$oMail[$who]]->excludedReason === null && $oBy[$oMail[$who]]->basis === null;
check('O4 name, language and values are the RECORD\'s: {vorname} its first name (empty for a company), {briefanrede} its own, else the greeting of its language (fr: «Bonjour») — never empty; reference \'\'; the source claims nothing about a consent',
    $oIs('anna', 'Anna Aebi', 'de', ['vorname' => 'Anna', 'briefanrede' => 'Liebe Anna']) && $oIs('beta', 'Bruno Berger', 'fr', ['vorname' => 'Bruno', 'briefanrede' => 'Bonjour'])
    && $oIs('dora', 'Dora Dubach', 'de', ['vorname' => 'Dora', 'briefanrede' => 'Guten Tag Frau Dr. Dubach']) && $oIs('lutz', 'Lutz AG', 'de', ['vorname' => '', 'briefanrede' => 'Guten Tag']), $oShow($oAll));
[$oKunde, $oKundeQ]       = $oList('kunde');
[$oProspect, $oProspectQ] = $oList('interessent');
check('O5 the filter «Rolle»: the records whose address is the MARKETING address of an active holder — «Kunde» = Beta (its main address), Dora and the shared address of Gamma, not the inactive Fritz although he said yes; «Interessent» = Carl and Dora; nobody without a contact',
    $oTo($oKunde) === $oMails('beta', 'dora', 'gamma') && $oTo($oProspect) === $oMails('carl', 'dora'), $oShow($oKunde) . ' / ' . $oShow($oProspect));
check('O6 the cost: ONE query without a filter; with a role 4 (its holders, the contacts, their addresses, the records) — never per contact',
    $oAllQ === 1 && $oKundeQ === 4 && $oProspectQ === 4, json_encode([$oAllQ, $oKundeQ, $oProspectQ]));
$oGone = caught(fn() => $oList('weg'), \RuntimeException::class);
check('O7 a stored role that is not registered (any more) is refused with its name — never widened to «Alle»; problems() says the same',
    $oGone !== null && str_contains($oGone->getMessage(), '«weg»') && $oSource->problems([ContactAddresses::ROLE => 'weg'], null) === [$oGone->getMessage()], (string) $oGone?->getMessage());

// «Gruppe» (contact-groups-bauplan §7). The tree, through module-contact's one write path:
// Kunden › Schweiz › Deutsch, and Lieferanten; the memberships as rows of the link table.
$oGroups = new \Z77\Module\Contact\Services\ContactGroupService(DI::getUnifiedEntityManager());
$oG = [];
$oG['kunden']      = (int) $oGroups->create(new \Z77\Module\Contact\Services\ContactGroupDraft('Kunden'))->getId();
$oG['lieferanten'] = (int) $oGroups->create(new \Z77\Module\Contact\Services\ContactGroupDraft('Lieferanten'))->getId();
$oG['schweiz']     = (int) $oGroups->create(new \Z77\Module\Contact\Services\ContactGroupDraft('Schweiz', $oG['kunden']))->getId();
$oG['deutsch']     = (int) $oGroups->create(new \Z77\Module\Contact\Services\ContactGroupDraft('Deutsch', $oG['schweiz']))->getId();
$oMember = static fn(string $who, string $group) => $db->insert('contact_group_member', ['contact_id' => $o[$who], 'contact_group_id' => $oG[$group]]);
$oMember('anna', 'kunden');                 // Anna in Kunden AND in Kunden › Schweiz › Deutsch — once
$oMember('beta', 'kunden');
$oMember('dora', 'schweiz');
$oMember('gamma', 'schweiz');               // Gamma's address is Ida's and Hans's too
$oMember('carl', 'deutsch');
$oMember('anna', 'deutsch');
$oMember('lutz', 'lieferanten');
$oMember('ida', 'lieferanten');             // the shared address again, another contact
$oMember('fritz', 'lieferanten');           // inactive — never
$oGroupParams = RecipientSources::fromModules(DI::getModuleManager())->get('subscribers')->parameters();
check('O12 «Gruppe» lists every group by its PATH in tree order (roots by sort key, each followed by its subtree), «Alle» first and the default; the keys are the group ids',
    ($oGroupParams[1]['options'] ?? null) === ['all' => 'Alle', $oG['kunden'] => 'Kunden', $oG['schweiz'] => 'Kunden › Schweiz',
        $oG['deutsch'] => 'Kunden › Schweiz › Deutsch', $oG['lieferanten'] => 'Lieferanten'] && ($oGroupParams[1]['default'] ?? null) === 'all',
    json_encode($oGroupParams[1] ?? null, JSON_UNESCAPED_UNICODE));
$oField = static fn(string $value, bool $disabled = false, ?array $field = null): string => $render('_params', ['fields' => [$field ?? $oGroupParams[1]], 'values' => ['group' => $value], 'formId' => 'nl-form-7', 'prefix' => 'nl-7-p-', 'disabled' => $disabled]);
$oTree  = $oField((string) $oG['schweiz']);
check('O12b «Gruppe» is drawn as the shared tree picker (2026-12-20): the field carries the groups as `nodes`; its select still posts `p[group]` into the save form (`form=`, F1 key `p-group`), «Alle» = `all` first, the options as before, the chosen one selected',
    ($oGroupParams[1]['nodes'] ?? null) === [['id' => $oG['kunden'], 'parent' => null, 'name' => 'Kunden'], ['id' => $oG['schweiz'], 'parent' => $oG['kunden'], 'name' => 'Schweiz'],
        ['id' => $oG['deutsch'], 'parent' => $oG['schweiz'], 'name' => 'Deutsch'], ['id' => $oG['lieferanten'], 'parent' => null, 'name' => 'Lieferanten']]
    && str_contains($oTree, '<select class="be-tree-picker__select" name="p[group]" id="nl-7-p-group" aria-label="Gruppe" form="nl-form-7" data-help-key="p-group" data-tree-picker-select>')
    && str_contains($oTree, '<label for="nl-7-p-group">Gruppe</label>') && str_contains($oTree, '<option value="all">Alle</option>')
    && str_contains($oTree, '<option value="' . $oG['schweiz'] . '" selected>Kunden › Schweiz</option>') && substr_count($oTree, '<option ') === 5 && str_contains($oField('all'), '<option value="all" selected>Alle</option>'), $oTree);
check('O12c … a stored group that was deleted stays chosen as «— nicht mehr vorhanden —» (never silently «Alle»); a locked tab and an installation without a group show the plain select',
    str_contains($oField('99999'), '<option value="99999" selected>(nicht mehr vorhanden)</option>') && !str_contains($oField('99999'), '<option value="all" selected>')
    && !str_contains($oField((string) $oG['kunden'], true), 'data-tree-picker') && str_contains($oField((string) $oG['kunden'], true), ' disabled')
    && !str_contains($oField('all', false, $oParams[1]), 'data-tree-picker') && str_contains($oField('all', false, $oParams[1]), '<option value="all" selected>Alle</option>'));
[$oKunden, $oKundenQ] = $oList('all', (string) $oG['kunden']);
[$oSchweiz]           = $oList('all', (string) $oG['schweiz']);
[$oDeutsch]           = $oList('all', (string) $oG['deutsch']);
[$oLief]              = $oList('all', (string) $oG['lieferanten']);
check('O13 a group includes its sub-groups, a contact in two of them once: Kunden = Anna, Beta, Carl, Dora, Gamma; Schweiz = Anna (via Deutsch), Carl, Dora, Gamma; Deutsch = Anna, Carl; Lieferanten = the shared address (through Ida) and Lutz, not the inactive Fritz',
    $oTo($oKunden) === $oMails('anna', 'beta', 'carl', 'dora', 'gamma') && $oTo($oSchweiz) === $oMails('anna', 'carl', 'dora', 'gamma')
    && $oTo($oDeutsch) === $oMails('anna', 'carl') && $oTo($oLief) === $oMails('gamma', 'lutz'),
    $oShow($oKunden) . ' / ' . $oShow($oSchweiz) . ' / ' . $oShow($oDeutsch) . ' / ' . $oShow($oLief));
[$oKundeKunden]     = $oList('kunde', (string) $oG['kunden']);
[$oKundeDeutsch]    = $oList('kunde', (string) $oG['deutsch']);
[$oKundeLief]       = $oList('kunde', (string) $oG['lieferanten']);
[$oProspectSchweiz] = $oList('interessent', (string) $oG['schweiz']);
check('O14 group AND role, on ONE contact: «Kunde» + Kunden = Beta, Dora, Gamma; «Kunde» + Deutsch = nobody; «Kunde» + Lieferanten = nobody — the shared address holds the role through Gamma and the group through Ida; «Interessent» + Schweiz = Carl, Dora',
    $oTo($oKundeKunden) === $oMails('beta', 'dora', 'gamma') && $oTo($oKundeDeutsch) === [] && $oTo($oKundeLief) === [] && $oTo($oProspectSchweiz) === $oMails('carl', 'dora'),
    $oShow($oKundeKunden) . ' / ' . $oShow($oKundeDeutsch) . ' / ' . $oShow($oKundeLief) . ' / ' . $oShow($oProspectSchweiz));
check('O15 the cost of a group: 5 (the tree, its members, the contacts, their addresses, the records)', $oKundenQ === 5, json_encode($oKundenQ));

// A role is no consent. Dora says yes, Carl no; Beta was never asked; Hans's consent on the contact was carried over (MR18).
MarketingRecords::create()->recordConsent($oMail['dora'], '', '', 'Messe', new DateTimeImmutable(), 'max.muster', new DateTimeImmutable());
MarketingRecords::create()->refuse($oMail['carl'], 'backend');
$oLiveOf = static function (string $basis, array $parameters) : array {
    $n = new Newsletter('Filter', 'subscribers', $basis, 'max.muster', new DateTimeImmutable());
    $n->setSourceParameters($parameters, 'max.muster', new DateTimeImmutable());
    return array_column(array_map(static fn(RecipientCandidate $c): array => [$c->email, $c->excludedReason], DraftMails::create()->candidates($n)), 1, 0);
};
$oAdKunde = $oLiveOf('opt_in', ['role' => 'kunde']);
$oNtKunde = $oLiveOf('service', ['role' => 'kunde']);
$oAdProsp = $oLiveOf('opt_in', ['role' => 'interessent']);
$oNtProsp = $oLiveOf('service', ['role' => 'interessent', 'group' => (string) $oG['deutsch']]);
check('O16 the filters choose, the gate decides: advertising to the role «Kunde» reaches the two with a yes, Beta reads «Werbung nicht eingeschaltet» — being a customer is no consent (ADR-063 decision 11); the notice to the same role reaches all three; Carl\'s «no» keeps advertising away, not a notice',
    $oAdKunde === [$oMail['dora'] => null, $oMail['beta'] => Exclusions::NOT_ASKED, $oMail['gamma'] => null] && $oNtKunde === [$oMail['dora'] => null, $oMail['beta'] => null, $oMail['gamma'] => null]
    && $oAdProsp === [$oMail['carl'] => Exclusions::UNSUBSCRIBED, $oMail['dora'] => null] && $oNtProsp === [$oMail['carl'] => null],
    json_encode([$oAdKunde, $oNtKunde, $oAdProsp, $oNtProsp], JSON_UNESCAPED_UNICODE));
$oSend = $mk(['settings' => new OutboxSettings(batchSize: 50), 'records' => MarketingRecords::create()]);
$oNl   = $mkNl('An Kunden', 'subscribers', NewsletterView::BASIS_OPT_IN, [['type' => 'heading', 'text' => 'Hallo {vorname}'], ['type' => 'text', 'text' => '{briefanrede}']]);
$oNl->setSourceParameters(['role' => 'kunde', 'group' => (string) $oG['kunden']], 'max.muster', new DateTimeImmutable());
DI::getUnifiedEntityManager()->persist($oNl);
DI::getUnifiedEntityManager()->flush();
$useRequest(['id' => (string) $oNl->getId(), '_origin' => 'window:4']);
$oDialog = $nlHost();
$oDialog->sendAction();
$oFacts  = (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($render('send', $oDialog->context))));
$oSend->send($oNl, 'max.muster');
$runJob($oSend);
$oOut = $outbox((int) $oNl->getId());
check('O17 END TO END: the send dialog names the list, both filters and the Art in words; the mail reaches exactly Dora and the shared address, {vorname} and {briefanrede} from the record',
    str_contains($oFacts, 'Marketing-Datensätze · Rolle: Kunde · Gruppe: Kunden') && str_contains($oFacts, 'Art: Werbung mit Einwilligung') && str_contains($oFacts, '2 E-Mails senden')
    && array_column($oOut, 'recipient_email') === $oMails('dora', 'gamma') && str_contains((string) $oOut[0]['html_body'], 'Hallo Dora') && str_contains((string) $oOut[0]['html_body'], 'Guten Tag Frau Dr. Dubach'),
    json_encode([array_column($oOut, 'recipient_email'), mb_substr($oFacts, 0, 400)], JSON_UNESCAPED_UNICODE));
$oNl2 = $mkNl('An alle', 'subscribers', NewsletterView::BASIS_SERVICE);
$useRequest(['id' => (string) $oNl2->getId(), '_origin' => 'window:4']);
$oDialog = $nlHost();
$oDialog->sendAction();
$oFacts2 = (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($render('send', $oDialog->context))));
check('O17a … filters at rest are not named: «Empfänger: Marketing-Datensätze», the Art «Mitteilung (keine Werbung)»',
    str_contains($oFacts2, 'Marketing-Datensätze') && !str_contains($oFacts2, 'Rolle:') && !str_contains($oFacts2, 'Gruppe:') && str_contains($oFacts2, 'Art: Mitteilung (keine Werbung)'), mb_substr($oFacts2, 0, 400));

// What was saved before: without `group`, with a deleted group, with a source that is gone.
$oOld = new Newsletter('Alt', 'subscribers', NewsletterView::BASIS_OPT_IN, 'max.muster', new DateTimeImmutable());
$oOld->setSourceParameters(['role' => 'kunde'], 'max.muster', new DateTimeImmutable());   // a draft of the former source «Kontakte» saved before K8, as the migration hands it over
$oOldSources = RecipientSources::fromModules(DI::getModuleManager());
check('O18 a draft saved before the field «Gruppe» reads «Alle» — its list is unchanged, no problem',
    LiveList::parameters($oOldSources->get('subscribers'), $oOld) === ['role' => 'kunde', ContactAddresses::GROUP => 'all']
    && $oTo((new LiveList($oOldSources))->candidates($oOld)) === $oMails('beta', 'dora', 'gamma') && (new LiveList($oOldSources))->problems($oOld) === []);
$oGoneNl = new Newsletter('Weg', 'subscribers', NewsletterView::BASIS_OPT_IN, 'max.muster', new DateTimeImmutable());
$oGoneNl->setSourceParameters(['role' => 'all', ContactAddresses::GROUP => (string) $oG['deutsch']], 'max.muster', new DateTimeImmutable());
$oBeforeGone = (new LiveList(RecipientSources::fromModules(DI::getModuleManager())))->problems($oGoneNl);
(new \Z77\Module\Contact\Services\ContactGroupService(DI::getUnifiedEntityManager()))->delete($oG['deutsch']);
$oGoneSources = RecipientSources::fromModules(DI::getModuleManager());
$oGoneOne     = $oGoneSources->get('subscribers');
$oGoneProblems = (new LiveList($oGoneSources))->problems($oGoneNl);
$oGoneThrow    = caught(fn() => iterator_to_array($oGoneOne->recipients(['role' => 'all', ContactAddresses::GROUP => (string) $oG['deutsch']]), false), \RuntimeException::class);
$oGoneSave     = LiveList::saveParameters($oGoneNl, $oGoneOne, ['role' => 'all', ContactAddresses::GROUP => (string) $oG['deutsch']], 'max.muster', new DateTimeImmutable());
check('O19 a chosen group deleted in the meantime: the source\'s own problem (ChecksParameters — blocking in the recipient card, the send dialog, a scheduled send) «Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.»; recipients() throws the same sentence; it is never widened to everybody; a save with it is refused; a value that is no id is refused too',
    $oBeforeGone === [] && $oGoneProblems === [ContactAddresses::GROUP_GONE] && ContactAddresses::GROUP_GONE === 'Die gewählte Gruppe gibt es nicht mehr. Bitte eine andere wählen.'
    && $oGoneThrow !== null && $oGoneThrow->getMessage() === ContactAddresses::GROUP_GONE && $oGoneSave !== []
    && ($oGoneNl->getSourceParameters()[ContactAddresses::GROUP] ?? null) === (string) $oG['deutsch']
    && $oGoneOne->problems(['role' => 'all', ContactAddresses::GROUP => 'abc'], null) === [ContactAddresses::GROUP_GONE]
    && $oGoneOne->problems(['role' => 'all', ContactAddresses::GROUP => (string) $oG['kunden']], null) === [],
    json_encode([$oBeforeGone, $oGoneProblems, $oGoneThrow?->getMessage(), $oGoneSave], JSON_UNESCAPED_UNICODE));

// Newsletters of the removed sources: planned ones, sent ones, their copies.
$oFilter  = json_encode(['role' => 'kunde', 'group' => (string) $oG['kunden']]);
$oContent = ['subject' => 'Hallo', 'blocks' => json_encode([['type' => 'heading', 'text' => 'Hallo']])];
$oPlanned = [$oldNl('Geplant Kontakte', 'contacts', 'customer', 'scheduled', 0, $oFilter), $oldNl('Geplant Members', 'members', 'service', 'scheduled')];
foreach ($oPlanned as $oId) { $db->update('newsletter', $oContent + ['scheduled_at' => (new DateTimeImmutable('-1 hour'))->format('Y-m-d H:i:s')], ['id' => $oId]); }
$oPass    = $runJob($oSend);
$oAfter   = array_map(static fn(int $id): array => [$nlRow($id)['state'], count($rowsOf($id)), count($outbox($id))], $oPlanned);
$oSend->unschedule($entity($oPlanned[0]), 'max.muster');
$oTaken   = $oSend->check()->check($entity($oPlanned[0]));
check('O20 a newsletter PLANNED with a removed source does not start at its time: nothing frozen, nothing sent, it stays `scheduled` (shown as overdue) and never becomes an empty «sent» one; taken back to a draft the source itself is the problem — «Die Empfängerquelle «contacts» gibt es nicht (mehr).»',
    $oPass->isDone() && $oAfter === [['scheduled', 0, 0], ['scheduled', 0, 0]] && $nlRow($oPlanned[0])['state'] === 'draft' && in_array(RecipientSources::unknown('contacts'), $oTaken->problems, true),
    json_encode([$oAfter, $oTaken->problems], JSON_UNESCAPED_UNICODE));
$oSent = [$oldNl('Herbstaktion', 'contacts', 'customer', 'sent', 0, $oFilter), $oldNl('Info an Members', 'members', 'service', 'sent', 0, '{"alt":"x"}')];
foreach ($oSent as $oId) { $db->update('newsletter', $oContent + ['send_started_at' => '2026-12-05 10:00:00', 'sent_at' => '2026-12-05 10:05:00'], ['id' => $oId]); }
$oWindow = static function (int $id) use ($useRequest, $nlHost, $render): string {
    $useRequest(['id' => (string) $id]);
    $host = $nlHost();
    $host->editAction();
    return $render('edit', $host->context);
};
$oOldHtml = $oWindow($oSent[0]);
$oOldTab  = [preg_match('/<select[^>]*name="source"[^>]*>.*?<\/select>/s', $oOldHtml, $om) === 1 ? $om[0] : '', preg_match('/<select[^>]*name="basis"[^>]*>.*?<\/select>/s', $oOldHtml, $om) === 1 ? $om[0] : ''];
$oMemHtml = $oWindow($oSent[1]);
$useRequest(['view' => 'sent'], null, true);
$oSentList = $nlHost();
$oSentList->listAction();
$oSentHtml = $render('listAction', $oSentList->context);
check('O21 HISTORY stays readable: a sent «Werbung an Kunden» of the source «Kontakte» opens with both names, its selects disabled, no filter fields, «Die Empfänger stehen seit dem Versand fest»; one of «Members» too; the list of sent newsletters names both sources',
    str_contains($oOldTab[0], ' disabled') && str_contains($oOldTab[0], '<option value="contacts" selected>Kontakte</option>') && str_contains($oOldTab[1], ' disabled') && str_contains($oOldTab[1], '<option value="customer" selected>Werbung an Kunden</option>')
    && !str_contains($oOldHtml, 'name="p[') && str_contains($oOldHtml, 'Die Empfänger stehen seit dem Versand fest') && str_contains($oMemHtml, '<option value="members" selected>Members</option>')
    && str_contains($oSentHtml, 'Kontakte') && str_contains($oSentHtml, 'Members') && !str_contains($oSentHtml, 'unbekannt'), json_encode($oOldTab, JSON_UNESCAPED_UNICODE));
$oCopies = array_map(static fn(int $id): Newsletter => $entity($newVia(['from' => 'copy', 'copy' => (string) $id])), $oSent);
$oCopy1  = [$oCopies[0]->getSourceKey(), $oCopies[0]->getBasis(), $oCopies[0]->getSourceParameters()];
$oCopy2  = [$oCopies[1]->getSourceKey(), $oCopies[1]->getBasis(), array_filter($oCopies[1]->getSourceParameters(), static fn(mixed $v): bool => $v !== 'all')];
check('O22 «Kopieren» takes the one list: from «Kontakte» with its Rolle and Gruppe, «Werbung an Kunden» as «Werbung mit Einwilligung»; from «Members» without a filter and as ADVERTISING — a notice to the members must not become one to everybody. draft() of project code refuses the removed keys',
    $oCopy1 === ['subscribers', 'opt_in', ['role' => 'kunde', 'group' => (string) $oG['kunden']]] && $oCopy2 === ['subscribers', 'opt_in', []]
    && caught(fn() => Newsletters::create()->draft('contacts', [], 'projekt-job'), \InvalidArgumentException::class) !== null && caught(fn() => Newsletters::create()->draft('members', [], 'projekt-job'), \InvalidArgumentException::class) !== null,
    json_encode([$oCopy1, $oCopy2], JSON_UNESCAPED_UNICODE));

$oHelp      = (string) file_get_contents($package . '/res/view/templates/Backend/NewsletterController/edit.help.tpl.php');
$oSection   = static fn(string $field): string => preg_match('~<section data-help-field="' . $field . '">(.*?)</section>~s', $oHelp, $m) === 1 ? $m[1] : '';
$oContactHelp = (string) file_get_contents($root . '/packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php')
    . (string) file_get_contents($root . '/packages/module-contact/res/view/templates/Backend/AddressTypeController/list.help.tpl.php');
check('O23 the help: «Quelle» names the one list and that an address without a record gets nothing; «Rolle» says that a role replaces no consent; «Gruppe» the path, the sub-groups, AND with the role, the deleted group\'s sentence; module-contact\'s helps name the address chain and the marketing record',
    str_contains($oSection('source'), '<strong>Marketing-Datensätze</strong>') && str_contains($oSection('source'), 'Eine Adresse ohne Datensatz bekommt nichts') && !str_contains($oSection('source'), '<strong>Kontakte</strong>')
    && str_contains($oSection('p-role'), '<strong>Alle</strong>') && str_contains($oSection('p-role'), 'Eine Einwilligung ersetzt sie nicht')
    && str_contains($oSection('p-group'), '<strong>Alle</strong>') && str_contains($oSection('p-group'), 'Untergruppen') && str_contains($oSection('p-group'), 'Rolle') && str_contains($oSection('p-group'), ContactAddresses::GROUP_GONE)
    && str_contains($oContactHelp, 'sonst an die Hauptadresse') && str_contains($oContactHelp, 'Marketing-Datensatz'));
$oIds = implode(',', array_map(intval(...), [(int) $oNl->getId(), (int) $oNl2->getId(), ...$oPlanned, ...$oSent, (int) $oCopies[0]->getId(), (int) $oCopies[1]->getId()]));
$db->executeStatement("DELETE FROM newsletter_recipient WHERE newsletter_id IN ({$oIds})");
$db->executeStatement("DELETE FROM newsletter WHERE id IN ({$oIds})");
$db->executeStatement('DELETE FROM mail_outbox WHERE source LIKE ?', ["newsletter:{$oNl->getId()}/%"]);

// ── D. retention (decision 15) ───────────────────────────────────────────

echo "\nD. Retention (ADR-062 decision 15): the job `newsletter-retention` anonymises the recipient rows 12 months after the send — the counts stay, the people go\n";
$em      = DI::getUnifiedEntityManager();
$sR      = $mk();
$apiR    = Newsletters::create();
$unsR    = Unsubscriptions::create();
$recR    = $em->getRepository(NewsletterRecipient::class);
/** One pass of the job `newsletter-retention` as the runner calls it; $deadline time() = no time left. */
$retain  = static fn(?int $deadline = null) => (new NewsletterRetentionJob(DI::getUnifiedEntityManager()))
    ->run(new JobContext(NewsletterRetentionJob::KEY, [], null, 1, $deadline ?? time() + 120, $cron));
$snap    = static fn(int $id): array => array_column($db->fetchAllAssociative('SELECT * FROM newsletter_recipient WHERE newsletter_id = ? ORDER BY id', [$id]), null, 'id');
$whole   = static fn(): array => $db->fetchAllAssociative('SELECT * FROM newsletter_recipient ORDER BY id');
$others  = static fn(): array => [
    $db->fetchAllAssociative('SELECT * FROM newsletter_suppression ORDER BY id'),
    $db->fetchAllAssociative('SELECT * FROM newsletter_subscriber ORDER BY id'),
    $db->fetchAllAssociative('SELECT id, state, recipient_email, source FROM mail_outbox ORDER BY id'),
];
$ago     = static fn(string $modify): string => (new DateTimeImmutable($modify))->format('Y-m-d H:i:s');
$rCand   = static fn(string $email, string $name, string $ref = '', ?string $excluded = null): RecipientCandidate => new RecipientCandidate($email, $name, 'de', $ref, ['vorname' => $name], $excluded);
$rBlocks = [['type' => 'heading', 'text' => 'Hallo {vorname}']];
/** Freeze, job passes, the outbox «sends» — until the newsletter is `sent`. */
$sendThrough = static function (Newsletter $nl) use ($sR, $runJob, $deliver): int {
    $sR->send($nl, 'max.muster');
    for ($i = 0; $i < 4; $i++) {
        $runJob($sR);
        $deliver((int) $nl->getId());
    }
    $runJob($sR);
    return (int) $nl->getId();
};
$idOf = static fn(array $rows, string $email): int => (int) (array_values(array_filter($rows, static fn(array $r): bool => $r['email'] === $email && $r['test_to'] === ''))[0]['id'] ?? 0);

$retDef = DI::getModuleManager()->getModuleConfig('newsletter')?->get('jobs')[NewsletterRetentionJob::KEY] ?? [];
check('D0 the job `newsletter-retention` is declared: NewsletterRetentionJob, runAs CRON_JOB, NO defaultSchedule (it removes data — the operator switches it on, decision 15 / jobs.md); 12 months; known to the runner\'s registry',
    ($retDef['class'] ?? '') === NewsletterRetentionJob::class && !array_key_exists('defaultSchedule', $retDef) && ($retDef['runAs'] ?? null) === AuthRole::CRON_JOB
    && NewsletterRetentionJob::KEY === 'newsletter-retention' && NewsletterRetentionJob::RETENTION_MONTHS === 12
    && array_key_exists(NewsletterRetentionJob::KEY, DI::getModuleManager()->getJobs()), json_encode($retDef));

// R1 «old»: sent 13 months ago — a sent, an excluded, a refused recipient (its reason quotes the address) and a test row.
HarnessSendSource::$candidates = $withYes([$rCand('rita@example.org', 'Rita', 'abo:7'), $rCand('rolf@example.org', 'Rolf'), $rCand('ohne-at', 'Ohne'), $rCand('ruth@example.org', 'Ruth', '', 'pausiert')]);
$nR1 = $mkNl('Retention alt', 'send', NewsletterView::BASIS_OPT_IN, $rBlocks);
$r1  = (int) $nR1->getId();
$rTest = NewsletterRecipient::forTest($r1, $rCand('rita@example.org', 'Rita', 'abo:7'), 'test@muster.ch', new DateTimeImmutable());
$rTest->startTest(new DateTimeImmutable());
$rTest->endTest(NewsletterRecipient::TEST_FAILED, 'SMTP: 550 <test@muster.ch>');
$em->persist($rTest);
$em->flush();
$sendThrough($nR1);
// R2 «young»: sent 11 months ago.
HarnessSendSource::$candidates = $withYes([$rCand('jana@example.org', 'Jana')]);
$r2 = $sendThrough($mkNl('Retention jung', 'send', NewsletterView::BASIS_OPT_IN, $rBlocks));
// R3 «running»: sent 13 months ago, a re-send in flight (`sending`, its row `pending`).
HarnessSendSource::$candidates = $withYes([$rCand('lars@example.org', 'Lars'), $rCand('lars-ohne-at', 'Lars')]);
$record('lars2@example.org');   // the corrected address of the re-send below
$r3 = $sendThrough($mkNl('Retention laeuft', 'send', NewsletterView::BASIS_OPT_IN, $rBlocks));
$db->update('newsletter', ['sent_at' => $ago('-13 months')], ['id' => $r1]);
$db->update('newsletter', ['sent_at' => $ago('-11 months')], ['id' => $r2]);
$db->update('newsletter', ['sent_at' => $ago('-13 months')], ['id' => $r3]);
$sR->resend($entity($r3), $idOf($snap($r3), 'lars-ohne-at'), 'max.muster', 'lars2@example.org');
// R4 «closed before it was ever sent»: frozen, closed at once (no sent_at), closed 13 months ago.
HarnessSendSource::$candidates = $withYes([$rCand('kurt@example.org', 'Kurt'), $rCand('kara@example.org', 'Kara')]);
$nR4 = $mkNl('Retention abgeschlossen', 'send', NewsletterView::BASIS_OPT_IN, $rBlocks);
$r4  = (int) $nR4->getId();
$sR->send($nR4, 'max.muster');
$apiR->close($r4, 'max.muster');
$db->update('newsletter', ['closed_at' => $ago('-13 months')], ['id' => $r4]);
// The guard against a re-send racing the job: a row put back to `pending` while its newsletter is still `sent`.
$rolfId = $idOf($snap($r1), 'rolf@example.org');
$db->update('newsletter_recipient', ['state' => 'pending'], ['id' => $rolfId]);

$before1 = $snap($r1);
$ritaId  = $idOf($before1, 'rita@example.org');
$ohneId  = $idOf($before1, 'ohne-at');
$testId  = (int) (array_values(array_filter($before1, static fn(array $r): bool => $r['state'] === 'test'))[0]['id'] ?? 0);
$counts1 = $recR->countByState($r1);
$nlBefore = [$nlRow($r1), $nlRow($r2), $nlRow($r3), $nlRow($r4)];
$snaps   = [$snap($r2), $snap($r3)];
$othersBefore = $others();
$ritaUnsub = $entity($r1)->tokens()->token($ritaId, RecipientTokens::PURPOSE_UNSUBSCRIBE);
$ritaLink  = $entity($r1)->tokens()->token($ritaId, RecipientTokens::PURPOSE_LINK);
$janaId    = $idOf($snap($r2), 'jana@example.org');
$janaUnsub = $entity($r2)->tokens()->token($janaId, RecipientTokens::PURPOSE_UNSUBSCRIBE);
check('D1 the set-up: R1 `sent` with rita sent (values, reference), ruth excluded «pausiert», «ohne-at» refused (its reason quotes the address), a test row with its test_to; R2 `sent`; R3 `sending` (its re-sent row pending); R4 `closed`, never `sent`; the unsubscribe link of rita resolves',
    $nlRow($r1)['state'] === 'sent' && $nlRow($r2)['state'] === 'sent' && $nlRow($r3)['state'] === 'sending' && $nlRow($r4)['state'] === 'closed' && $nlRow($r4)['sent_at'] === null
    && ($before1[$ritaId]['state'] ?? '') === 'sent' && ($before1[$ritaId]['reference'] ?? '') === 'abo:7' && str_contains((string) ($before1[$ritaId]['placeholder_values'] ?? ''), 'Rita')
    && str_contains((string) ($before1[$ohneId]['reason'] ?? ''), 'ohne-at') && ($before1[$testId]['test_to'] ?? '') === 'test@muster.ch'
    && $unsR->resolve($ritaUnsub) !== null && $apiR->resolveToken($ritaLink) !== null && count($before1) === 5,
    json_encode([$nlRow($r1)['state'], $nlRow($r3)['state'], $nlRow($r4)['state'], array_column($before1, 'state')]));

$lastTest1   = $recR->lastTest($r1);
$wholeBefore = $whole();
$tight = $retain(time());
check('D2 no time left: the pass returns `again()` (the next pass goes on) and writes nothing',
    $tight->wantsMore() && $whole() === $wholeBefore, $tight->getNote());

$res     = $retain();
$after1  = $snap($r1);
$anonBad = [];
foreach ($before1 as $id => $b) {
    if ((int) $id === $rolfId) {
        continue;
    }
    $a = $after1[$id] ?? [];
    if (($a['email'] ?? '') !== "anonymized-{$id}@invalid" || $a['name'] !== '' || $a['reference'] !== '' || $a['placeholder_values'] !== '{}' || $a['reason'] !== ''
        || $a['test_to'] !== '' || $a['anonymized_at'] === null || $a['state'] !== $b['state'] || $a['excluded_reason'] !== $b['excluded_reason']
        || $a['language'] !== $b['language'] || $a['outbox_source'] !== $b['outbox_source'] || $a['created_at'] !== $b['created_at']) {
        $anonBad[] = $id;
    }
}
check('D3 the old send R1: every row but the pending one ANONYMISED — e-mail anonymized-<id>@invalid, name / reference / values / reason / test_to emptied, anonymized_at set; state, excluded reason («pausiert»), language, outbox source, created_at kept; the test row too',
    $res->isDone() && $anonBad === [] && ($after1[$idOf($before1, 'ruth@example.org')]['excluded_reason'] ?? '') === 'pausiert'
    && ($after1[$testId]['state'] ?? '') === 'test', json_encode([$res->getNote(), $anonBad]));
check('D3a the failed test mail goes with it: its reason quoted the address — emptied (D3); the dialog has no last test mail of R1 any more, instead of one without a reason',
    ($lastTest1['reason'] ?? '') === 'SMTP: 550 <test@muster.ch>' && ($after1[$testId]['reason'] ?? 'x') === '' && $recR->lastTest($r1) === null, json_encode($lastTest1));
check('D4 the COUNTS stay: countByState / countOf of R1 as before, the newsletter rows R1–R4 untouched (state, sent_at, closed_at)',
    $recR->countByState($r1) === $counts1 && $recR->countOf($r1) === 4 && [$nlRow($r1), $nlRow($r2), $nlRow($r3), $nlRow($r4)] === $nlBefore,
    json_encode([$recR->countByState($r1), $counts1]));
check('D5 a PENDING row is never touched (a re-send puts its row back before the newsletter reopens — the condition sits in the UPDATE)',
    ($after1[$rolfId] ?? []) === ($before1[$rolfId] ?? null));
check('D6 untouched: the YOUNG send R2 (11 months) and the RUNNING send R3 (`sending` — a re-send in flight, although its sent_at is 13 months old)',
    [$snap($r2), $snap($r3)] === $snaps);
$after4 = $snap($r4);
check('D7 R4, closed before it was ever `sent`: its end is closed_at — both rows anonymised, state `failed` kept',
    // array_values: $after4 is keyed by recipient id, array_unique keeps the first key.
    count($after4) === 2 && array_values(array_unique(array_map(static fn(array $r): bool => $r['anonymized_at'] !== null && str_ends_with($r['email'], '@invalid') && $r['state'] === 'failed', $after4))) === [true],
    json_encode(array_map(static fn(array $r): array => [$r['state'], $r['email'], $r['anonymized_at'] !== null], array_values($after4))));
check('D8 the job note names what it did (6 rows of 2 newsletters: R1 without its pending row, R4); the suppression list, the subscribers and the outbox are NOT touched (their own lifecycles)',
    str_starts_with($res->getNote(), '6 recipient row(s) of 2 newsletter(s) anonymised') && $others() === $othersBefore, $res->getNote());
$suppBefore = (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_suppression');
$unsAnswer  = $unsR->unsubscribe($ritaUnsub);
check('D9 the UNSUBSCRIBE link of an anonymised row resolves to nothing — the page answers «Link ungültig» (`invalid`), nothing written; its recipient link too; the young send\'s link still works',
    $unsR->resolve($ritaUnsub) === null && $unsAnswer === Unsubscriptions::INVALID && $apiR->resolveToken($ritaLink) === null
    && (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_suppression') === $suppBefore && $unsR->resolve($janaUnsub) !== null, (string) $unsAnswer);
$resendRefused = caught(fn() => $sR->resend($entity($r1), $ohneId, 'max.muster', 'ohne@example.org'), SendRefused::class);
check('D10 a RE-SEND of an anonymised failed row is refused naming it; requeue() refuses it in the UPDATE itself; the row stays anonymised and failed',
    $resendRefused instanceof SendRefused && in_array(NewsletterSending::ANONYMIZED, $resendRefused->problems, true)
    && $recR->requeue($ohneId, "newsletter:{$r1}/{$ohneId}/9") === false
    && ($snap($r1)[$ohneId]['state'] ?? '') === 'failed' && ($snap($r1)[$ohneId]['email'] ?? '') === "anonymized-{$ohneId}@invalid");
$db->update('newsletter_recipient', ['state' => 'sent'], ['id' => $rolfId]);
$res2 = $retain();
$wholeAfter2 = $whole();
$res3 = $retain();
check('D11 IDEMPOTENT: once rolf\'s row is settled the next pass anonymises exactly it (1 row of 1 newsletter); a further pass changes nothing (0 of 0, the table as it was)',
    str_starts_with($res2->getNote(), '1 recipient row(s) of 1 newsletter(s)') && ($snap($r1)[$rolfId]['email'] ?? '') === "anonymized-{$rolfId}@invalid"
    && $res3->isDone() && str_starts_with($res3->getNote(), '0 recipient row(s) of 0 newsletter(s)') && $whole() === $wholeAfter2,
    json_encode([$res2->getNote(), $res3->getNote()]));

echo "\nCU. Deleting a contact (module-contact's contactUsage, owner 2026-12-09): a send never blocks — the rows lose the link and keep their copy, the exclusions go, the suppression stays\n";
// Newsletter\Usage\NewsletterContactUsage on the installation of section O (module-contact registered). The rows are
// those of a send from before ADR-063, when the source «Kontakte» wrote the reference contact:<id>. Two contacts
// with the SAME e-mail in the young send R2 (the unique key holds e-mail + reference), an exclusion of A, a
// suppression of the shared address, and a subscriber row of the same address (reference '').
$cuA     = $oContact(['kind' => 'organisation', 'company' => 'CU Alpha AG', 'email' => 'doppelt@example.org']);
$cuB     = $oContact(['kind' => 'organisation', 'company' => 'CU Beta AG', 'email' => 'doppelt@example.org']);
$cuRefA  = 'contact:' . $cuA;
$cuRefB  = 'contact:' . $cuB;
$cuRow   = static function (string $reference, string $name) use ($db, $r2): int {
    $db->insert('newsletter_recipient', ['newsletter_id' => $r2, 'email' => 'doppelt@example.org', 'name' => $name, 'language' => 'de', 'reference' => $reference,
        'placeholder_values' => '{}', 'excluded_reason' => null, 'state' => 'sent', 'reason' => '', 'outbox_source' => '', 'test_to' => '', 'created_at' => date('Y-m-d H:i:s'), 'anonymized_at' => null]);
    return (int) $db->lastInsertId();
};
$cuRowA  = $cuRow($cuRefA, 'Alpha');
$cuRowB  = $cuRow($cuRefB, 'Beta');
$cuRowS  = $cuRow('', 'Abo');
$db->insert('newsletter_exclusion', ['newsletter_id' => $r2, 'email' => 'doppelt@example.org', 'reference' => $cuRefA, 'created_at' => date('Y-m-d H:i:s'), 'created_by' => 'max.muster']);
$db->insert('newsletter_exclusion', ['newsletter_id' => $r2, 'email' => 'doppelt@example.org', 'reference' => '', 'created_at' => date('Y-m-d H:i:s'), 'created_by' => 'max.muster']);
$db->insert('newsletter_suppression', ['email' => 'doppelt@example.org', 'reason' => 'unsubscribed', 'origin' => 'harness', 'created_at' => date('Y-m-d H:i:s'), 'unsubscribed' => 1]);
$cuRecip = static fn(int $id): array => (array) $db->fetchAssociative('SELECT email, name, reference, state FROM newsletter_recipient WHERE id = ?', [$id]);
$cuExcl  = static fn(): array => $db->fetchFirstColumn("SELECT reference FROM newsletter_exclusion WHERE email = 'doppelt@example.org' ORDER BY id");
$cuSupp  = static fn(): array => $db->fetchAllAssociative("SELECT * FROM newsletter_suppression WHERE email = 'doppelt@example.org'");
$cuSuppBefore = $cuSupp();
$cuUsages = \Z77\Module\Contact\Usage\ContactUsages::fromModules(DI::getModuleManager());
$cuEm     = DI::getUnifiedEntityManager();
$cuBlocks = $cuUsages->blockers($cuEm, $cuA);
(new \Z77\Module\Contact\Services\ContactService($cuEm))->delete($cuEm->getRepository(\Z77\Module\Contact\Entities\Contact::class)->find($cuA), $cuUsages);
check('CU1 newsletterConfig registers contactUsage → NewsletterContactUsage; a contact in a SENT newsletter has no blocker and is deleted: its row keeps e-mail, name and state, the reference becomes «deleted:<row id>»; its exclusion goes; B\'s row, the subscriber row, the subscriber exclusion and the SUPPRESSION stay',
    (DI::getModuleManager()->getModuleConfig('newsletter')?->get('contactUsage') ?? []) === [\Z77\Module\Newsletter\Usage\NewsletterContactUsage::class]
    && $cuBlocks === [] && (int) $db->fetchOne('SELECT COUNT(*) FROM contact WHERE id = ?', [$cuA]) === 0
    && $cuRecip($cuRowA) === ['email' => 'doppelt@example.org', 'name' => 'Alpha', 'reference' => \Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository::UNLINKED_PREFIX . $cuRowA, 'state' => 'sent']
    && $cuRecip($cuRowB)['reference'] === $cuRefB && $cuRecip($cuRowS)['reference'] === ''
    && $cuExcl() === [''] && $cuSupp() === $cuSuppBefore && $cuSuppBefore !== [],
    json_encode([$cuBlocks, $cuRecip($cuRowA), $cuRecip($cuRowB), $cuExcl()]));

$cuEm = DI::getUnifiedEntityManager();
(new \Z77\Module\Contact\Services\ContactService($cuEm))->delete($cuEm->getRepository(\Z77\Module\Contact\Entities\Contact::class)->find($cuB), $cuUsages);
$cuRecRepo = $cuEm->getRepository(NewsletterRecipient::class);
$cuEmpty   = [caught(fn() => $cuRecRepo->unlinkReference(''), \InvalidArgumentException::class),
    caught(fn() => $cuEm->getRepository(\Z77\Module\Newsletter\Entities\NewsletterExclusion::class)->removeByReference(''), \InvalidArgumentException::class)];
check('CU2 the second contact with the SAME e-mail in the same send: deleted too, no unique-key collision — two unlinked rows side by side (each its own «deleted:<row id>»); unlinkReference(\'\') / removeByReference(\'\') refused (they would touch every subscriber row); the suppression still there',
    (int) $db->fetchOne('SELECT COUNT(*) FROM contact WHERE id = ?', [$cuB]) === 0
    && $cuRecip($cuRowB)['reference'] === \Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository::UNLINKED_PREFIX . $cuRowB && $cuRecip($cuRowB)['name'] === 'Beta'
    && $cuRecip($cuRowA)['reference'] !== $cuRecip($cuRowB)['reference'] && $cuRecip($cuRowS)['reference'] === ''
    && $cuEmpty[0] !== null && $cuEmpty[1] !== null && $cuExcl() === [''] && $cuSupp() === $cuSuppBefore,
    json_encode([$cuRecip($cuRowA), $cuRecip($cuRowB), $cuEmpty[0] === null, $cuEmpty[1] === null]));

echo "\nUC. An unsubscribe withdraws the address's mails already waiting in the outbox; «Erneut senden» asks the gate again (NEWSLETTER-UNSUB-CANCEL-001, ADR-062 decision 4 addendum 2026-12-12; ADR-063)\n";
$sU = $mk();
HarnessSendSource::$candidates = $withYes([$rCand('quirin@example.org', 'Quirin'), $rCand('rosa@example.org', 'Rosa')]);
$ucM = (int) ($nUM = $mkNl('Werbung wartet', 'send', NewsletterView::BASIS_OPT_IN, $rBlocks))->getId();
$sU->send($nUM, 'max.muster');
$runJob($sU);
HarnessServiceSource::$candidates = $withYes([$rCand('quirin@example.org', 'Quirin')]);
// The service source declares no placeholder — its blocks carry none ({vorname} would be refused).
$ucS = (int) ($nUS = $mkNl('Mitteilung wartet', 'dienst', NewsletterView::BASIS_SERVICE, [['type' => 'heading', 'text' => 'Lieferung unterwegs']]))->getId();
$sU->send($nUS, 'max.muster');
$runJob($sU);
$ucQM     = $rowOf($ucM, 'quirin@example.org');
$ucQS     = $rowOf($ucS, 'quirin@example.org');
$ucR      = $rowOf($ucM, 'rosa@example.org');
$ucMail   = static fn(string $source): array => (array) $db->fetchAssociative('SELECT id, state FROM mail_outbox WHERE source = ? ORDER BY id DESC LIMIT 1', [$source]);
check('UC0 before: quirin is queued in an advertising AND a service newsletter, both outbox rows waiting; rosa queued too',
    ($ucQM['state'] ?? '') === 'queued' && ($ucQS['state'] ?? '') === 'queued' && ($ucR['state'] ?? '') === 'queued'
    && ($ucMail((string) ($ucQM['outbox_source'] ?? ''))['state'] ?? '') === 'queued' && ($ucMail((string) ($ucQS['outbox_source'] ?? ''))['state'] ?? '') === 'queued',
    json_encode([$ucQM['state'] ?? null, $ucQS['state'] ?? null, $ucR['state'] ?? null]));
$ucAnswer = Unsubscriptions::create()->unsubscribe($entity($ucM)->tokens()->token((int) ($ucQM['id'] ?? 0), RecipientTokens::PURPOSE_UNSUBSCRIBE));
check('UC1 unsubscribe by token: `done`; the advertising newsletter\'s waiting outbox row CANCELLED, its recipient settled `failed` «Abgemeldet — nicht gesendet.» (not «Versand abgebrochen»)',
    $ucAnswer === Unsubscriptions::DONE && ($ucMail((string) $ucQM['outbox_source'])['state'] ?? '') === 'cancelled'
    && ($rowOf($ucM, 'quirin@example.org')['state'] ?? '') === 'failed'
    && ($rowOf($ucM, 'quirin@example.org')['reason'] ?? '') === \Z77\Module\Newsletter\Unsubscribe\QueuedMails::UNSUBSCRIBED,
    json_encode([$ucAnswer, $ucMail((string) $ucQM['outbox_source']), $rowOf($ucM, 'quirin@example.org')['reason'] ?? null], JSON_UNESCAPED_UNICODE));
check('UC2 … the SERVICE newsletter\'s row of the same address untouched (queued, its outbox row waiting — `unsubscribed` keeps service mail); rosa untouched',
    ($rowOf($ucS, 'quirin@example.org')['state'] ?? '') === 'queued' && ($ucMail((string) $ucQS['outbox_source'])['state'] ?? '') === 'queued'
    && ($rowOf($ucM, 'rosa@example.org')['state'] ?? '') === 'queued' && ($ucMail((string) $ucR['outbox_source'])['state'] ?? '') === 'queued');
$runJob($sU);
check('UC3 the next job pass keeps the reason; «Versand fortsetzen» does not take the withdrawn recipient up (it is no «Versand abgebrochen»)',
    ($rowOf($ucM, 'quirin@example.org')['reason'] ?? '') === \Z77\Module\Newsletter\Unsubscribe\QueuedMails::UNSUBSCRIBED
    && $sU->resume($entity($ucM), 'max.muster') === 0 && ($rowOf($ucM, 'quirin@example.org')['state'] ?? '') === 'failed');
// «Erneut senden» on Service › Postausgang: three failed mails — quirin (advertising, now unsubscribed), rosa, quirin (service).
$db->executeStatement("UPDATE mail_outbox SET state = 'failed', next_attempt_at = NULL WHERE source IN (?, ?, ?)",
    [(string) $ucQM['outbox_source'], (string) $ucR['outbox_source'], (string) $ucQS['outbox_source']]);
$ucOutbox = new OutboxService(DI::getUnifiedEntityManager(), null, null, new JobQueue(DI::getUnifiedEntityManager()), $prod);
$ucRefused = caught(fn() => $ucOutbox->retry((int) $ucMail((string) $ucQM['outbox_source'])['id'], 'max.muster'), \Z77\Module\Mailing\Outbox\OutboxStateException::class);
check('UC4 «Erneut senden» of the failed advertising mail to the unsubscribed address is REFUSED with a clear reason (newsletterConfig registers the veto for the source prefix `newsletter`); the row stays failed',
    (DI::getModuleManager()->getModuleConfig('newsletter')?->get('outboxRetryVetoes')['newsletter'] ?? null) === \Z77\Module\Newsletter\Unsubscribe\SuppressionRetryVeto::class
    && $ucRefused?->getMessage() === 'Nicht erneut gesendet: «quirin@example.org» bekommt diesen Newsletter nicht (abgemeldet).'
    && ($ucMail((string) $ucQM['outbox_source'])['state'] ?? '') === 'failed', (string) $ucRefused?->getMessage());
check('UC5 … rosa\'s failed mail is retried, and so is quirin\'s SERVICE mail (an unsubscribe keeps service mail)',
    $ucOutbox->retry((int) $ucMail((string) $ucR['outbox_source'])['id'], 'max.muster')->getState() === 'queued'
    && $ucOutbox->retry((int) $ucMail((string) $ucQS['outbox_source'])['id'], 'max.muster')->getState() === 'queued');
$ucGone = [];
foreach (['never_asked' => "UPDATE newsletter_subscriber SET state = 'never_asked' WHERE email = 'rosa@example.org'", 'none' => "DELETE FROM newsletter_subscriber WHERE email = 'rosa@example.org'"] as $ucHow => $ucSql) {
    $db->executeStatement($ucSql);
    $db->executeStatement("UPDATE mail_outbox SET state = 'failed', next_attempt_at = NULL WHERE source = ?", [(string) $ucR['outbox_source']]);
    $ucGone[$ucHow] = caught(fn() => $ucOutbox->retry((int) $ucMail((string) $ucR['outbox_source'])['id'], 'max.muster'), \Z77\Module\Mailing\Outbox\OutboxStateException::class)?->getMessage();
}
check('UC5a … the whole gate, not the suppression list alone: rosa\'s failed advertising mail is refused once she has no yes any more, and without a marketing record',
    $ucGone === ['never_asked' => 'Nicht erneut gesendet: «rosa@example.org» bekommt diesen Newsletter nicht (Werbung nicht eingeschaltet).', 'none' => 'Nicht erneut gesendet: «rosa@example.org» bekommt diesen Newsletter nicht (kein Marketing-Datensatz).'],
    json_encode($ucGone, JSON_UNESCAPED_UNICODE));
$sU->blockAddress('Quirin@Example.org');
check('UC6 «Adresse sperren» withdraws the waiting mails of EVERY kind (`undeliverable` keeps every mail away): the service row cancelled, its recipient `failed` «Adresse gesperrt — nicht gesendet.»',
    ($ucMail((string) $ucQS['outbox_source'])['state'] ?? '') === 'cancelled'
    && ($rowOf($ucS, 'quirin@example.org')['state'] ?? '') === 'failed'
    && ($rowOf($ucS, 'quirin@example.org')['reason'] ?? '') === \Z77\Module\Newsletter\Unsubscribe\QueuedMails::BLOCKED,
    json_encode([$ucMail((string) $ucQS['outbox_source']), $rowOf($ucS, 'quirin@example.org')['reason'] ?? null], JSON_UNESCAPED_UNICODE));

// ── AD. the person's page ────────────────────────────────────────────────

echo "\nAD. The page «Werbung ein- / ausschalten» (ADR-063 decision 17, marketing-record-bauplan stage 4): the answer in both stores, then the page on the REAL stack of section H\n";
$sAd = $mk(['settings' => new OutboxSettings(batchSize: 50)]);
HarnessSendSource::$candidates = $withYes(array_map(static fn(string $n): RecipientCandidate => $rCand("{$n}@ad.example", ucfirst($n)),
    ['neu', 'nein', 'kontakt', 'ja', 'gesperrt', 'flag', 'schief', 'alt', 'zu', 'ende', 'web', 'weg']));
$adId = (int) ($nAd = $mkNl('Werbung fragen', 'send', NewsletterView::BASIS_OPT_IN, [['type' => 'button', 'label' => 'Ihre Antwort', 'link' => 'mail-einstellungen']]))->getId();
$sAd->send($nAd, 'max.muster');
// Frozen with a yes each (no advertising goes out without one); what the person finds behind the link LATER is set below — here no record at all.
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email LIKE '%@ad.example'");
$adInsert = static fn(string $name, string $state, string $source = '') => $db->insert('newsletter_subscriber', ['email' => "{$name}@ad.example", 'name' => 'Alter Name', 'language' => 'fr', 'state' => $state,
    'consent_source' => $source, 'consent_at' => $source !== '' ? '2025-01-01 08:00:00' : null, 'created_at' => '2025-01-01 08:00:00', 'created_by' => 'max.muster', 'updated_at' => '2025-01-01 08:00:00', 'letter_salutation' => 'Liebe Alte']);
$adTokens  = $entity($adId)->tokens();
$adRowId   = static fn(string $name): int => (int) ($rowOf($adId, "{$name}@ad.example")['id'] ?? 0);
$adTok     = static fn(string $name): string => $adTokens->token($adRowId($name), RecipientTokens::PURPOSE_ADVERTISING);
$adAnswers = AdvertisingAnswers::create();
$adRecord  = static fn(string $name): array => $db->fetchAssociative('SELECT state, consent_source, consent_at, refused_source, unsubscribed_at, name, language, letter_salutation FROM newsletter_subscriber WHERE email = ?', ["{$name}@ad.example"]) ?: [];
$adSupp    = static fn(string $name): array => array_map(strval(...), array_values($db->fetchAssociative('SELECT reason, origin, unsubscribed FROM newsletter_suppression WHERE email = ?', ["{$name}@ad.example"]) ?: []));
$adBlock   = static fn(string $name, string $reason, int $flag) => $db->insert('newsletter_suppression', ['email' => "{$name}@ad.example", 'reason' => $reason, 'origin' => 'newsletter:1', 'created_at' => '2026-12-01 08:00:00', 'unsubscribed' => $flag]);
/** Every row an answer could touch — «nothing was written» is the comparison of two of these. */
$adAll     = static fn(): string => (string) json_encode(array_map(static fn(string $t): array => $db->fetchAllAssociative("SELECT * FROM {$t} ORDER BY id"), ['newsletter', 'newsletter_recipient', 'newsletter_subscriber', 'newsletter_suppression', 'mail_outbox']));
$adOrigin  = "newsletter:{$adId}";
$adNow     = new DateTimeImmutable('2026-12-17 15:00:00');
HarnessEventLog::$unsubscribed = [];

$adRoutes = DI::getModuleManager()->getReservedRoutes();
$adPageOf = new \ReflectionMethod(AdvertisingController::class, 'pageAction');
$adPostOf = new \ReflectionMethod(AdvertisingController::class, 'confirmAction');
check('AD1 the routes are the ones the mail carries, GUEST; the page #[Stateless] without #[HttpMethod], the POST #[CapabilityPost] without #[Csrf]',
    NewsletterRenderer::ADVERTISING_PAGE === '/mail-einstellungen/{token}' && NewsletterRenderer::ADVERTISING_POST === '/mail-einstellungen/bestaetigen/{token}'
    && [$adRoutes['/mail-einstellungen']['module'] ?? '', $adRoutes['/mail-einstellungen']['group'] ?? '', $adRoutes['/mail-einstellungen']['controller'] ?? '', $adRoutes['/mail-einstellungen']['action'] ?? ''] === ['newsletter', 'main', 'advertising', 'page']
    && [$adRoutes['/mail-einstellungen/bestaetigen']['controller'] ?? '', $adRoutes['/mail-einstellungen/bestaetigen']['action'] ?? ''] === ['advertising', 'confirm']
    && $adPageOf->getAttributes(Stateless::class) !== [] && $adPageOf->getAttributes(HttpMethod::class) === []
    && $adPostOf->getAttributes(CapabilityPost::class) !== [] && $adPostOf->getAttributes(Csrf::class) === [] && $adPostOf->getAttributes(Stateless::class) === []
    && AuthService::requiredRole(AuthRole::EDITOR, DI::getModuleManager()->getModuleConfig('newsletter')?->get('controllers') ?? [], 'main', 'AdvertisingController', 'confirmAction') === AuthRole::GUEST);

$adBad = [
    $adTokens->token($adRowId('neu'), RecipientTokens::PURPOSE_UNSUBSCRIBE), $adTokens->token($adRowId('neu'), RecipientTokens::PURPOSE_LINK),
    (new RecipientTokens(RecipientTokens::newSecret()))->token($adRowId('neu'), RecipientTokens::PURPOSE_ADVERTISING),
    $adTokens->token(999999, RecipientTokens::PURPOSE_ADVERTISING), RecipientTokens::PREVIEW_TOKEN, '',
];
$adBefore = $adAll();
$adBadSaid = [];
foreach ($adBad as $adToken) {
    array_push($adBadSaid, $adAnswers->answer($adToken, MarketingRecords::YES), $adAnswers->answer($adToken, MarketingRecords::NO));
}
check('AD2 only its own purpose opens it: an UNSUBSCRIBE token, a project\'s LINK token, another secret, an unknown row, the preview token, nothing — `invalid` for yes and for no, nothing written; and an advertising token neither unsubscribes nor opens a project\'s link; another answer throws',
    array_unique($adBadSaid) === [AdvertisingAnswers::INVALID]
    && Unsubscriptions::create()->unsubscribe($adTok('neu')) === Unsubscriptions::INVALID && Newsletters::create()->resolveToken($adTok('neu')) === null
    && $adAnswers->resolve($adTok('neu')) !== null && caught(static fn() => $adAnswers->answer($adTok('neu'), 'never_asked'), \InvalidArgumentException::class) !== null && $adAll() === $adBefore,
    json_encode($adBadSaid));

// The yes, from every answer before.
$adInsert('kontakt', 'never_asked');
$adInsert('ja', 'active', 'Messe 2025');
$adInsert('nein', 'active', 'Messe 2025');
$adInsert('schief', 'active', 'Messe 2025');
$adBlock('schief', 'unsubscribed', 1);
$adRefused  = MarketingRecords::create()->refuse('nein@ad.example', 'newsletter:1', new DateTimeImmutable('2026-12-02 09:00:00'));
$adNoBefore = [$adAnswers->current('nein@ad.example'), $adSupp('nein')];
$adYes = [];
foreach (['neu', 'kontakt', 'ja', 'nein', 'schief'] as $adName) {
    $adYes[$adName] = $adAnswers->answer($adTok($adName), MarketingRecords::YES, $adNow);
}
$adConsent = ['state' => 'active', 'consent_source' => $adOrigin, 'consent_at' => '2026-12-17 15:00:00'];
check('AD3 the YES: an address without a record gets one (the name and language of the mail); «never asked» becomes a yes and keeps ITS name, language and Briefanrede; a yes given before keeps its origin and time (`already`)',
    $adYes['neu'] === 'done' && $adRecord('neu') === $adConsent + ['refused_source' => '', 'unsubscribed_at' => null, 'name' => 'Neu', 'language' => 'de', 'letter_salutation' => '']
    && $adYes['kontakt'] === 'done' && $adRecord('kontakt') === $adConsent + ['refused_source' => '', 'unsubscribed_at' => null, 'name' => 'Alter Name', 'language' => 'fr', 'letter_salutation' => 'Liebe Alte']
    && $adYes['ja'] === 'already' && $adRecord('ja')['consent_source'] === 'Messe 2025' && $adRecord('ja')['consent_at'] === '2025-01-01 08:00:00',
    json_encode([$adYes, $adRecord('neu'), $adRecord('kontakt')], JSON_UNESCAPED_UNICODE));
check('AD4 a YES after a NO is right in BOTH stores (owner Q5): the suppression row gone, the record `active` with the new origin and time, the last «no» still readable in it; also where the two stores disagreed (an `active` record beside a «no» on the list)',
    $adRefused && $adNoBefore === [MarketingRecords::NO, ['unsubscribed', 'newsletter:1', '1']]
    && $adYes['nein'] === 'done' && $adSupp('nein') === [] && array_slice($adRecord('nein'), 0, 5) === $adConsent + ['refused_source' => 'newsletter:1', 'unsubscribed_at' => '2026-12-02 09:00:00']
    && $adYes['schief'] === 'done' && $adSupp('schief') === [] && array_slice($adRecord('schief'), 0, 3) === $adConsent
    && $adAnswers->current('nein@ad.example') === MarketingRecords::YES && !Unsubscriptions::create()->isUnsubscribed('nein@ad.example')
    && (new Exclusions(DI::getUnifiedEntityManager()))->refusals(['nein@ad.example', 'schief@ad.example'], RecipientSource::MARKETING) === [],
    json_encode([$adYes, $adNoBefore, $adSupp('nein'), $adRecord('nein'), $adRecord('schief')]));
MarketingRecords::create()->reconcile();
check('AD4a … and it stays so: the next reconciliation finds no «no» to take over',
    $adRecord('nein')['state'] === 'active' && $adRecord('schief')['state'] === 'active' && $adRecord('neu')['state'] === 'active');

$adBlock('gesperrt', 'undeliverable', 0);
$adBlock('flag', 'undeliverable', 1);
$adInsert('flag', 'unsubscribed');
$adBefore      = $adAll();
$adBlocked     = [$adAnswers->answer($adTok('gesperrt'), 'yes', $adNow), $adAnswers->answer($adTok('flag'), 'yes', $adNow)];
$adBlockedSame = $adAll() === $adBefore;
$adBlockedNo   = $adAnswers->answer($adTok('gesperrt'), 'no', $adNow);
check('AD5 an UNDELIVERABLE address stays blocked: a yes is `blocked` and writes nothing, also where the person had unsubscribed (the flag); its no is taken (the flag set, the wider reason kept)',
    $adBlocked === ['blocked', 'blocked'] && $adBlockedSame && $adSupp('gesperrt') === ['undeliverable', 'newsletter:1', '1']
    && $adAnswers->current('gesperrt@ad.example') === MarketingRecords::NO, json_encode([$adBlocked, $adBlockedSame, $adBlockedNo, $adSupp('gesperrt')]));

// 60 days, «Links gültig bis», closed; test links.
$adInsert('alt', 'active', 'Messe 2025');
$adLate    = (new DateTimeImmutable((string) $nlRow($adId)['send_started_at']))->modify('+60 days');
$adAccess  = $adAnswers->resolve($adTok('alt'));
$adTimes   = [$adAnswers->mayConsent($adAccess, $adLate), $adAnswers->mayConsent($adAccess, $adLate->modify('+1 second'))];
$adBefore  = $adAll();
$adLateYes = $adAnswers->answer($adTok('alt'), 'yes', $adLate->modify('+1 second'));
$adLateSame = $adAll() === $adBefore;
HarnessEventLog::$unsubscribed = [];
$adLateNo  = [$adAnswers->answer($adTok('alt'), 'no', $adLate->modify('+200 days')), $adAnswers->answer($adTok('alt'), 'no', $adLate->modify('+201 days'))];
check('AD6 a yes until 60 days after the send STARTED, to the second — then `expired`, nothing written; a NO long after that: done, the `unsubscribed` event once, the second `already`',
    $adTimes === [true, false] && $adLateYes === AdvertisingAnswers::EXPIRED && $adLateSame
    && $adLateNo === ['done', 'already'] && $adRecord('alt')['state'] === 'unsubscribed' && $adRecord('alt')['refused_source'] === $adOrigin && $adSupp('alt') === ['unsubscribed', $adOrigin, '1']
    && HarnessEventLog::$unsubscribed === ["alt@ad.example|{$adRowId('alt')}"], json_encode([$adTimes, $adLateYes, $adLateSame, $adLateNo, HarnessEventLog::$unsubscribed]));
$db->update('newsletter', ['links_until' => (new DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s')], ['id' => $adId]);
$adEnded = [$adAnswers->answer($adTok('ende'), 'yes'), $adAnswers->answer($adTok('ende'), 'no')];
$db->update('newsletter', ['links_until' => null, 'closed_at' => date('Y-m-d H:i:s')], ['id' => $adId]);
$adClosed = [$adAnswers->answer($adTok('zu'), 'yes'), $adAnswers->answer($adTok('zu'), 'no')];
$db->update('newsletter', ['closed_at' => null], ['id' => $adId]);
$adEm   = DI::getUnifiedEntityManager();
$adTest = NewsletterRecipient::forTest($adId, $rCand('weg@ad.example', 'Weg'), 'test@ad.example', new DateTimeImmutable());
$adEm->persist($adTest);
$adEm->flush();
$adTestTok  = $adTokens->token((int) $adTest->getId(), RecipientTokens::PURPOSE_TEST);
$adBefore   = $adAll();
$adTested   = [$adAnswers->answer($adTestTok, 'yes'), $adAnswers->answer($adTestTok, 'no')];
$adTestSame = $adAll() === $adBefore;
$db->update('newsletter', ['redirect_to' => 'alle@ad.example'], ['id' => $adId]);
$adBefore   = $adAll();
array_push($adTested, $adAnswers->answer($adTok('weg'), 'yes'), $adAnswers->answer($adTok('weg'), 'no'));
$adTestSame = $adTestSame && $adAll() === $adBefore;
$db->update('newsletter', ['redirect_to' => ''], ['id' => $adId]);
check('AD7 past «Links gültig bis» and on a CLOSED newsletter a yes is `expired`, a no is taken; a TEST link (the test mail\'s, a send under a redirect) writes neither',
    $adEnded === ['expired', 'done'] && $adClosed === ['expired', 'done'] && $adTested === ['test', 'test', 'test', 'test'] && $adTestSame, json_encode([$adEnded, $adClosed, $adTested, $adTestSame]));
check('AD8 the mask: the first character and the domain, the length of the name hidden',
    array_map(AdvertisingAnswers::masked(...), ['karin@example.ch', 'k@example.ch', 'änne@example.ch', '@example.ch', 'kein-at']) === ['k…@example.ch', 'k…@example.ch', 'ä…@example.ch', '…', '…']);

// The queued mail, and what a no withdraws.
$adInsert('weg', 'active', 'Messe 2025');
$adInsert('web', 'active', 'Messe 2025');
$runJob($sAd);
$adWeg   = $rowOf($adId, 'weg@ad.example');
$adMailRow = $db->fetchAssociative('SELECT html_body, text_body, list_unsubscribe FROM mail_outbox WHERE source = ?', [(string) ($adWeg['outbox_source'] ?? '')]) ?: [];
$adWegNo = $adAnswers->answer($adTok('weg'), 'no');
check('AD9 the queued mail carries the page in both halves and the unsubscribe POST alone in List-Unsubscribe; a no withdraws the address\'s waiting advertising mail, as the unsubscribe link does',
    ($adWeg['state'] ?? '') === 'queued' && str_contains((string) ($adMailRow['html_body'] ?? ''), 'href="' . $baseUrl . '/mail-einstellungen/' . $adTok('weg') . '"') && str_contains((string) ($adMailRow['text_body'] ?? ''), $baseUrl . '/mail-einstellungen/' . $adTok('weg'))
    && str_contains((string) ($adMailRow['list_unsubscribe'] ?? ''), '/abmelden/bestaetigen/') && !str_contains((string) ($adMailRow['list_unsubscribe'] ?? ''), 'mail-einstellungen')
    && $adWegNo === 'done' && ($ucMail((string) $adWeg['outbox_source'])['state'] ?? '') === 'cancelled' && ($rowOf($adId, 'weg@ad.example')['reason'] ?? '') === QueuedMails::UNSUBSCRIBED,
    json_encode([$adWeg['state'] ?? null, $adMailRow['list_unsubscribe'] ?? null, $adWegNo]));

// The page on the real stack — the mail has arrived (the site of section H has no module-mailing, so
// it could not withdraw a waiting one; AD9 is that proof).
$deliver($adId);
$runJob($sAd);
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email = 'web@ad.example'");   // since then the record was deleted: never asked
$adPath   = '/mail-einstellungen/' . $adTok('web');
$adPost   = '/mail-einstellungen/bestaetigen/' . $adTok('web');
$sBefore  = $sessions();
$adEvents = count($events());
$adBefore = $adAll();
$adGets   = [$scanner()->go($adPath), $scanner()->go($adPath), $scanner()->go($adPost), $scanner()->go($adPath . '?erledigt=1'), $scanner()->go($adPath . '?answer=yes'), $scanner()->go($adPost . '?answer=yes')];
check('AD10 a GET changes NOTHING (a mail scanner follows every link, twice, also the POST\'s address and with ?answer=yes): 200 the page, 303 from the POST\'s address to it; no cookie, no session; no-store, noindex, no-referrer; no script',
    array_column($adGets, 0) === [200, 200, 303, 200, 200, 303] && ($adGets[2][1]['location'] ?? '') === $adPath && $adAll() === $adBefore && $sessions() === $sBefore && count($events()) === $adEvents
    && array_filter($adGets, static fn(array $r): bool => isset($r[1]['set-cookie']) || ($r[1]['referrer-policy'] ?? '') !== 'no-referrer' || ($r[1]['cache-control'] ?? '') !== 'no-store') === []
    && ($adGets[0][1]['x-robots-tag'] ?? '') === 'noindex, nofollow' && preg_match('~<script(?![^>]*type="application/json")~', $adGets[0][2]) !== 1, json_encode(array_column($adGets, 0)));
check('AD11 the page of an address never asked: the MASKED address, never the whole one; two buttons `answer` = yes | no posting to the confirm path; the display flag says nothing that is not stored',
    str_contains($adGets[0][2], 'Dürfen wir Ihnen Werbung an <strong class="nl-address">w…@ad.example</strong> senden?') && !str_contains($adGets[0][2], 'web@ad.example')
    && str_contains($adGets[0][2], 'action="' . $adPost . '"') && str_contains($adGets[0][2], 'name="answer" value="yes">') && str_contains($adGets[0][2], 'name="answer" value="no">')
    && !str_contains($adGets[3][2], 'Gespeichert'), substr(strip_tags($adGets[0][2]), 0, 400));
$adNone = [
    $scanner()->go($adPost, ['x' => '1']), $scanner()->go($adPost, ['answer' => 'ja']), $scanner()->go($adPost, ['answer' => ['yes']]), $scanner()->go($adPost, ['List-Unsubscribe' => 'One-Click']),
    $scanner()->go($adPath, ['answer' => 'yes']),
    $scanner()->go('/mail-einstellungen/bestaetigen/' . $adTokens->token($adRowId('web'), RecipientTokens::PURPOSE_UNSUBSCRIBE), ['answer' => 'yes']),
    $scanner()->go('/mail-einstellungen/bestaetigen/' . $adTokens->token($adRowId('web'), RecipientTokens::PURPOSE_LINK), ['answer' => 'yes']),
    $scanner()->go('/mail-einstellungen/bestaetigen/' . $adTestTok, ['answer' => 'yes']),
    $scanner()->go('/abmelden/bestaetigen/' . $adTok('web'), ['List-Unsubscribe' => 'One-Click']),
];
check('AD12 a POST that is no answer writes nothing: no field, another word, a list, the RFC 8058 body → 400 and the page; a POST on the page → 405; an unsubscribe token, a link token → 404; a test link → 409 with its notice; the advertising token unsubscribes nobody (404)',
    array_column($adNone, 0) === [400, 400, 400, 400, 405, 404, 404, 409, 404] && str_contains($adNone[0][2], 'Werbung per E-Mail') && str_contains($adNone[7][2], 'Hier wird nichts geändert')
    && !str_contains($adNone[7][2], 'ad.example') && $adAll() === $adBefore && count($events()) === $adEvents, json_encode(array_column($adNone, 0)));
$adOn      = $scanner()->go($adPost, ['answer' => 'yes']);
$adOnRec   = $adRecord('web');
$adOnAgain = $withJar()->go($adPost, ['answer' => 'yes']);
$adOnPage  = [$scanner()->go($adPath . '?erledigt=1'), $scanner()->go($adPath)];
check('AD13 the button «Ja»: 303 to the page (no cookie, no session file), the record `active` with origin newsletter:<id>; pressed again nothing changes; the page says it from the database, «Gespeichert» only with the flag; the button of the answer given is disabled',
    $adOn[0] === 303 && ($adOn[1]['location'] ?? '') === $adPath . '?erledigt=1' && !isset($adOn[1]['set-cookie']) && $sessions() === $sBefore && $adOnRec['state'] === 'active' && $adOnRec['consent_source'] === $adOrigin
    && $adOnAgain[0] === 303 && $adRecord('web') === $adOnRec && count($events()) === $adEvents
    && str_contains($adOnPage[0][2], 'Werbung ist eingeschaltet') && str_contains($adOnPage[0][2], 'Gespeichert. ') && !str_contains($adOnPage[1][2], 'Gespeichert') && str_contains($adOnPage[1][2], 'value="yes" disabled>') && str_contains($adOnPage[1][2], 'value="no">'),
    json_encode([$adOn[0], $adOnRec, $adOnAgain[0]]));
$adOff     = $scanner()->go($adPost, ['answer' => 'no']);
$adOffPage = $scanner()->go($adPath . '?erledigt=1');
$adOffAll  = [$adRecord('web')['state'], $adRecord('web')['refused_source'], $adSupp('web')];
$adBack    = $scanner()->go($adPost, ['answer' => 'yes']);
check('AD14 «Nein»: 303, the record `unsubscribed` and the suppression row with origin newsletter:<id>, the event once from the server; the page «Werbung ist ausgeschaltet»; then «Ja» again: both stores say yes',
    $adOff[0] === 303 && $adOffAll === ['unsubscribed', $adOrigin, ['unsubscribed', $adOrigin, '1']] && array_slice($events(), $adEvents) === ["unsubscribed|web@ad.example|{$adRowId('web')}"]
    && str_contains($adOffPage[2], 'Werbung ist ausgeschaltet') && str_contains($adOffPage[2], 'value="no" disabled>')
    && $adBack[0] === 303 && $adRecord('web')['state'] === 'active' && $adSupp('web') === [], json_encode([$adOff[0], $adOffAll, array_slice($events(), $adEvents), $adBack[0]]));
$adGone    = $scanner()->go('/mail-einstellungen/' . $adTok('gesperrt'));
$adGoneYes = $scanner()->go('/mail-einstellungen/bestaetigen/' . $adTok('gesperrt'), ['answer' => 'yes']);
check('AD15 a blocked address: the page says that no mail goes there and takes no yes (the button disabled, a POST 409, nothing written)',
    $adGone[0] === 200 && str_contains($adGone[2], 'können wir zurzeit keine E-Mails senden') && str_contains($adGone[2], 'value="yes" disabled>') && $adGoneYes[0] === 409 && $adSupp('gesperrt')[0] === 'undeliverable' && $adRecord('gesperrt') === []);
$db->update('newsletter', ['send_started_at' => (new DateTimeImmutable('-61 days'))->format('Y-m-d H:i:s')], ['id' => $adId]);
$adBefore  = $adAll();
$adOld     = [$scanner()->go($adPath), $scanner()->go($adPath . '?erledigt=1'), $scanner()->go('/mail-einstellungen/' . $adTok('alt')), $scanner()->go($adPost, ['answer' => 'yes'])];
$adOldSame = $adAll() === $adBefore;
$adOldNo   = $scanner()->go($adPost, ['answer' => 'no']);
/** A page without the token in its form — to compare two pages. */
$adPlain   = static fn(array $r): string => (string) preg_replace('~/mail-einstellungen/[^"]*~', '', $r[2]);
check('AD16 an EXPIRED link tells neither the address nor the answer: the same page for a yes and for a no, also with the flag; a yes → 409, nothing written; a no is taken and its result shown at once, without the address',
    array_column($adOld, 0) === [200, 200, 200, 409] && count(array_unique(array_map($adPlain, $adOld))) === 1 && str_contains($adOld[0][2], 'Link abgelaufen') && !str_contains($adOld[0][2], 'ad.example')
    && str_contains($adOld[0][2], 'value="yes" disabled>') && str_contains($adOld[0][2], 'value="no">') && $adOldSame
    && $adOldNo[0] === 200 && str_contains($adOldNo[2], 'Gespeichert. Wir senden keine Werbung an Ihre Adresse.') && !str_contains($adOldNo[2], 'ad.example') && $adRecord('web')['state'] === 'unsubscribed' && $adSupp('web') === ['unsubscribed', $adOrigin, '1'],
    json_encode([array_column($adOld, 0), $adOldSame, $adOldNo[0], strip_tags($adOldNo[2])], JSON_UNESCAPED_UNICODE));
$adAnonId = $adRowId('neu');
$db->executeStatement("UPDATE newsletter_recipient SET anonymized_at = NOW(), email = CONCAT('anonymized-', id, '@invalid') WHERE id = ?", [$adAnonId]);
$adTamper  = substr($adTok('web'), 0, -2) . (str_ends_with(substr($adTok('web'), 0, -1), 'A') ? 'B' : 'A') . substr($adTok('web'), -1);
$adStrange = array_map(static fn(string $t): array => $scanner()->go('/mail-einstellungen/' . $t), [$adTamper, $adTokens->token(999999, 'advertising'), $adTokens->token($adAnonId, 'advertising'), $adTokens->token($adRowId('web'), 'unsubscribe'), RecipientTokens::PREVIEW_TOKEN, $adTok('web') . '/mehr']);
check('AD17 a WRONG link tells nothing, not even what is wrong: tampered, unknown, anonymised, an unsubscribe token, the preview\'s, a second segment → 404 and the same page «Link ungültig»',
    array_column($adStrange, 0) === [404, 404, 404, 404, 404, 404] && count(array_unique(array_map($adPlain, $adStrange))) === 1 && str_contains($adStrange[0][2], 'Dieser Link ist ungültig') && !str_contains($adStrange[0][2], 'ad.example') && !str_contains($adStrange[0][2], '<form'),
    json_encode(array_column($adStrange, 0)));
$adBefore  = $adAll();
$adFormer  = [$scanner()->go('/werbung/' . $adTok('web')), $scanner()->go('/werbung/bestaetigen/' . $adTok('web'), ['answer' => 'yes'])];
check('AD18 the address is /mail-einstellungen/… alone: the one it was planned with, /werbung/…, is no route — neither shows the page nor takes an answer',
    !isset($adRoutes['/werbung']) && !isset($adRoutes['/werbung/bestaetigen']) && min(array_column($adFormer, 0)) >= 400 && !str_contains($adFormer[0][2] . $adFormer[1][2], 'name="answer"') && $adAll() === $adBefore,
    json_encode(array_column($adFormer, 0)));

// A project's own texts, on the real stack: the link of the mail is still expired.
$siteWrite('project/shop/src/App/Config/advertisingTextsConfig.inc.php', <<<'PHP'
<?php return [
    'title'       => 'Produktinformationen & Angebote',
    'noHeading'   => 'Produktinformationen sind <b>ausgeschaltet</b>',
    'noText'      => '<script>x</script> Nichts mehr an {adresse}, "{adresse}".',
    'expiredText' => 'Einschalten geht <i>nicht</i> mehr.',
];
PHP);
$adOwnOld  = [$scanner()->go($adPath), $scanner()->go('/mail-einstellungen/' . $adTok('gesperrt')), $scanner()->go($adPath . '?erledigt=1')];
check('AD19 an EXPIRED link with a project\'s own text still tells nothing: the same page for a no and for a blocked address, no address, no placeholder; the project\'s sentence escaped, the rest the default',
    array_column($adOwnOld, 0) === [200, 200, 200] && count(array_unique(array_map($adPlain, $adOwnOld))) === 1 && !str_contains($adOwnOld[0][2], 'ad.example') && !str_contains($adOwnOld[0][2], '{adresse}') && !str_contains($adOwnOld[0][2], 'nl-address">')
    && str_contains($adOwnOld[0][2], 'Einschalten geht &lt;i&gt;nicht&lt;/i&gt; mehr.') && str_contains($adOwnOld[0][2], '<h1>Link abgelaufen</h1>') && str_contains($adOwnOld[0][2], '<title>Link abgelaufen</title>') && !str_contains($adOwnOld[0][2], 'Mit diesem Link'),
    substr(strip_tags($adOwnOld[0][2]), 0, 400));
$db->update('newsletter', ['send_started_at' => date('Y-m-d H:i:s')], ['id' => $adId]);
$adOwn = $scanner()->go($adPath);
@unlink($site . '/project/shop/src/App/Config/advertisingTextsConfig.inc.php');
$adOwnGone = $scanner()->go($adPath);
check('AD20 a project\'s texts on the page: heading, sentence and browser tab its own, HTML in them escaped, {adresse} the masked address in its <strong>; the texts it does not word are the default; without its file all are',
    $adOwn[0] === 200 && str_contains($adOwn[2], '<title>Produktinformationen &amp; Angebote</title>') && str_contains($adOwn[2], '<h1>Produktinformationen sind &lt;b&gt;ausgeschaltet&lt;/b&gt;</h1>')
    && str_contains($adOwn[2], '&lt;script&gt;x&lt;/script&gt; Nichts mehr an <strong class="nl-address">w…@ad.example</strong>,') && !str_contains($adOwn[2], '<script>x') && !str_contains($adOwn[2], 'web@ad.example') && !str_contains($adOwn[2], '{adresse}')
    && str_contains($adOwn[2], '>Ja, Werbung einschalten</button>')
    && str_contains($adOwnGone[2], '<h1>Werbung ist ausgeschaltet</h1>') && str_contains($adOwnGone[2], 'Wir senden keine Werbung an <strong class="nl-address">w…@ad.example</strong>. Mitteilungen ohne Werbung können Sie weiterhin erhalten.') && str_contains($adOwnGone[2], '<title>Werbung per E-Mail</title>'),
    substr(strip_tags($adOwn[2], '<h1><title>'), 0, 500));
$adLog = (string) @file_get_contents($site . '/logs/php-error.log') . (string) @file_get_contents($base . '/server.log');
check('AD21 no PHP fatal / warning in the server\'s logs', !preg_match('/PHP (Fatal|Warning)/', $adLog), (string) (preg_match('/.*PHP (Fatal|Warning).*/', $adLog, $m) ? $m[0] : ''));

// ── MR. every contact has a record ───────────────────────────────────────

/** A project's address provider: $give returns (or yields) the addresses, may throw, may write in between. */
final class HarnessAddresses implements AddressProvider
{
    /** @var (\Closure(): iterable<mixed>)|null */
    public static ?\Closure $give = null;
    public function addresses(): iterable { return self::$give !== null ? (self::$give)() : []; }
}
final class HarnessOtherAddresses implements AddressProvider
{
    /** @var (\Closure(): iterable<mixed>)|null */
    public static ?\Closure $give = null;
    public function addresses(): iterable { return self::$give !== null ? (self::$give)() : []; }
}
/** A provider of a package that is missing: skipped before its constructor is looked at. */
final class HarnessAbsentAddresses implements AddressProvider, OptionalSource
{
    public function __construct(private string $needed) {}
    public static function available(): bool { return false; }
    public function addresses(): iterable { return [$this->needed]; }
}

echo "\nMR. Every contact has a marketing record (ADR-063 decisions 5–8 and 15, marketing-record-bauplan stage 3): the providers, the reconciliation before every recipient list\n";
$mrAddress = static fn(string $email, string $name = ''): MarketingAddress => new MarketingAddress($email, $name);
/** The records with the given providers, as a new request builds them. */
$mrWith = static fn(array $providers): MarketingRecords => new MarketingRecords(DI::getUnifiedEntityManager(), QueuedMails::create(), null, new MarketingProviders($providers));
$mrMessage = static fn(callable $fn): string => (string) caught($fn, \RuntimeException::class)?->getMessage();

$mrShipped = MarketingProviders::fromModules(DI::getModuleManager());
$write('project/shop/src/App/Config/marketingAddressesConfig.inc.php', "<?php return ['abo' => \\HarnessAddresses::class, 'fehlt' => \\HarnessAbsentAddresses::class];");
$wireDi();
$mrMerged = MarketingProviders::fromModules(DI::getModuleManager());
$write('project/shop/src/App/Config/marketingAddressesConfig.inc.php', "<?php return ['contacts' => \\HarnessAddresses::class];");
$wireDi();
$mrTwice = $mrMessage(static fn() => MarketingProviders::fromModules(DI::getModuleManager()));
// A broken registry of the project: the list fails, the unsubscribe does not.
$mrStillNo = caught(static fn() => MarketingRecords::create()->refuse('trotzdem@mr.example', 'backend'), \Throwable::class);
@unlink($shop . '/src/App/Config/marketingAddressesConfig.inc.php');
$wireDi();
check('MR1 the registry `marketingAddresses`: built in `contacts` → ContactAddresses (skipped without module-contact: R24); a project adds its provider in its extension file, the one of a missing package is skipped before it is checked; a key of two classes is refused naming both — an unsubscribe works in spite of it',
    array_map(get_class(...), $mrShipped->all()) === [ContactAddresses::KEY => ContactAddresses::class]
    && array_map(get_class(...), $mrMerged->all()) === ['contacts' => ContactAddresses::class, 'abo' => HarnessAddresses::class]
    && str_contains($mrTwice, "address provider 'contacts' is already provided by " . ContactAddresses::class) && str_contains($mrTwice, 'marketingAddressesConfig.inc.php') && $mrStillNo === null,
    json_encode([array_keys($mrMerged->all()), $mrTwice, $mrStillNo?->getMessage()], JSON_UNESCAPED_UNICODE));
check('MR2 a list, a bad key, a missing class, not a provider — each refused naming the problem',
    str_contains($mrMessage(static fn() => new MarketingProviders([HarnessAddresses::class])), 'key =>') && str_contains($mrMessage(static fn() => new MarketingProviders(['Abo_1' => HarnessAddresses::class])), 'kebab')
    && str_contains($mrMessage(static fn() => new MarketingProviders(['abo' => 'Nope\\Missing'])), 'non-existent') && str_contains($mrMessage(static fn() => new MarketingProviders(['abo' => HarnessNotASource::class])), 'does not implement'));

// The contacts of section O that are active, and nothing else: no records, no suppression list.
$mrReset = static function () use ($db): void {
    foreach (['newsletter_subscriber', 'newsletter_subscriber_date', 'newsletter_subscriber_interest', 'newsletter_suppression'] as $table) {
        $db->executeStatement("DELETE FROM {$table}");
    }
};
$mrContacts = static fn(array $ids) => $db->executeStatement('UPDATE contact SET active = (id IN (?))', [array_values($ids) ?: [0]], [\Doctrine\DBAL\ArrayParameterType::INTEGER]);
/** Every row of the four tables — «nothing was written» is the comparison of two of these. */
$mrAll = static fn(): array => array_map(static fn(string $t): array => $db->fetchAllAssociative("SELECT * FROM {$t} ORDER BY id"), ['newsletter_subscriber', 'newsletter_subscriber_date', 'newsletter_subscriber_interest', 'newsletter_suppression']);
$mrRows   = static fn(): array => array_map(array_values(...), $db->fetchAllAssociative('SELECT email, name, first_name, language, letter_salutation, state, created_by FROM newsletter_subscriber ORDER BY email'));
$mrStates = static fn(): array => $db->fetchAllKeyValue('SELECT email, state FROM newsletter_subscriber ORDER BY email');
$mrBlock  = static fn(string $email, string $reason, string $origin, int $flag) => $db->insert('newsletter_suppression', ['email' => $email, 'reason' => $reason, 'origin' => $origin, 'created_at' => '2026-12-01 08:00:00', 'unsubscribed' => $flag]);
$mrNo     = static fn(string $email): array => array_values($db->fetchAssociative('SELECT state, refused_source, unsubscribed_at FROM newsletter_subscriber WHERE email = ?', [$email]) ?: []);
$mrConn   = static fn() => (fn() => $this->connection())->call(DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class));
/** Runs $fn: [statements sent, writing statements among them, milliseconds] on the connection of the records. */
$mrCost = static function (callable $fn) use ($mrConn): array {
    $conn   = $mrConn();
    $count  = static fn(): array => $conn->fetchAllKeyValue("SHOW SESSION STATUS WHERE Variable_name IN ('Questions', 'Com_insert', 'Com_insert_select', 'Com_update', 'Com_update_multi', 'Com_delete', 'Com_delete_multi', 'Com_replace')");
    $before = $count();
    $start  = hrtime(true);
    $fn();
    $ms     = (hrtime(true) - $start) / 1e6;
    $after  = $count();
    $diff   = static fn(string $name): int => (int) $after[$name] - (int) $before[$name];
    return [$diff('Questions') - 1, array_sum(array_map($diff, array_diff(array_keys($after), ['Questions']))), $ms];
};
$mrDay = new DateTimeImmutable('2026-12-17 12:00:00');

$mrReset();
$o['lang'] = $oContact(['first_name' => 'Lara', 'last_name' => 'Lang', 'email' => 'lang@kontakt.example']);
$oLink($o['lang'], 'main', ['salutation' => 'Frau', 'title' => str_repeat('T', 40), 'first_name' => 'Lara', 'name' => str_repeat('N', 70)]);
$o['ungueltig'] = $oContact(['first_name' => 'Ugo', 'last_name' => 'Ungültig', 'email' => 'kein-at-zeichen']);
$mrContacts(array_diff_key($o, ['fritz' => 1]));
$mrDraft = static fn(string $source, string $basis = NewsletterView::BASIS_SERVICE): Newsletter => new Newsletter('MR', $source, $basis, 'max.muster', new DateTimeImmutable());
$mrPlain = (new LiveList(RecipientSources::fromModules(DI::getModuleManager()), new Exclusions(DI::getUnifiedEntityManager())))->candidates($mrDraft('subscribers'));
$mrEmpty = $mrRows();
$mrNotice = DraftMails::create()->candidates($mrDraft('subscribers'));
$mrFirst = $mrRows();
check('MR3 the first recipient list (DraftMails::create(), any source) gives EVERY active contact its record, created by `marketing:contacts`: one per address (of several contacts the lowest id names it), name, first name, language and Briefanrede as the contact has them — a bare greeting and one over 120 characters stay empty; `never_asked`, and `active` where the contact holds a recorded yes (Anna, Hans — with its origin and time: MR18); none for the inactive Fritz, for Emil without an address, for an invalid address',
    $mrEmpty === [] && $mrFirst === [
        ['anna-news@kontakt.example', 'Anna Aebi', 'Anna', 'de', 'Liebe Anna', 'active', 'marketing:contacts'],
        ['carl@kontakt.example', 'Carl Christen', 'Carl', 'de', '', 'never_asked', 'marketing:contacts'],
        ['dora@kontakt.example', 'Dora Dubach', 'Dora', 'de', 'Guten Tag Frau Dr. Dubach', 'never_asked', 'marketing:contacts'],
        ['info@beta.example', 'Bruno Berger', 'Bruno', 'fr', '', 'never_asked', 'marketing:contacts'],
        ['info@lutz.example', 'Lutz AG', '', 'de', '', 'never_asked', 'marketing:contacts'],
        ['lang@kontakt.example', 'Lara Lang', 'Lara', 'de', '', 'never_asked', 'marketing:contacts'],
        ['same@kontakt.example', 'Jo Jost', 'Jo', 'de', '', 'never_asked', 'marketing:contacts'],
        ['team@gamma.example', 'Gamma GmbH', '', 'de', '', 'active', 'marketing:contacts'],
    ], json_encode($mrFirst, JSON_UNESCAPED_UNICODE));
$mrRepo = DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class);
$mrAdvert = DraftMails::create()->candidates($mrDraft('subscribers', NewsletterView::BASIS_OPT_IN));
$mrReach  = static fn(array $list): array => array_values(array_map(static fn(RecipientCandidate $c): string => $c->email, array_filter($list, static fn(RecipientCandidate $c): bool => $c->excludedReason === null)));
check('MR4 a record alone gets no advertising: without records the list is empty; with them an advertising newsletter reaches only the two with a yes, the others read «Werbung nicht eingeschaltet», a notice reaches all eight; Newsletter › Marketing-Datensätze shows them all; answer() says the same',
    $mrPlain === [] && count($mrNotice) === 8 && count($mrReach($mrNotice)) === 8
    && $mrReach($mrAdvert) === ['anna-news@kontakt.example', 'team@gamma.example'] && count(array_filter($mrAdvert, static fn(RecipientCandidate $c): bool => $c->excludedReason === Exclusions::NOT_ASKED)) === 6
    && $mrRepo->countSearch(new \Z77\Module\Newsletter\Repositories\SubscriberSearch()) === count($mrFirst)
    && $mrRepo->countSearch(new \Z77\Module\Newsletter\Repositories\SubscriberSearch(answer: 'never_asked')) === 6
    && MarketingRecords::create()->answer('carl@kontakt.example') === MarketingRecords::NEVER_ASKED && MarketingRecords::create()->answer('anna-news@kontakt.example') === MarketingRecords::YES,
    json_encode([count($mrPlain), $mrReach($mrNotice), $mrReach($mrAdvert)]));

$mrBefore = $mrAll();
[$mrQ, $mrW] = $mrCost(static fn() => MarketingRecords::create()->reconcile(new DateTimeImmutable('+1 day')));
check('MR5 IDEMPOTENT: the next list writes nothing — no row, no time, no writing statement; 4 reads (the records, the contacts and their addresses, the suppression list)',
    $mrAll() === $mrBefore && $mrW === 0 && $mrQ === 4, json_encode([$mrQ, $mrW]));

// A contact that comes in after the send was scheduled.
$mrJob = $mk(['records' => MarketingRecords::create()]);
$mrNl  = $mkNl('Geplant an alle', 'subscribers', NewsletterView::BASIS_SERVICE, [['type' => 'heading', 'text' => 'Hallo {name}']]);
$mrAt  = new DateTimeImmutable('+1 hour');
$mrJob->send($mrNl, 'max.muster', $mrAt);
$o['neu'] = $oContact(['first_name' => 'Nico', 'last_name' => 'Neu', 'email' => 'Nico@Kontakt.example']);
$mrNone = $mrStates()['nico@kontakt.example'] ?? null;
$runJob($mrJob, $mrAt->modify('+1 minute'));
$mrFrozen = array_column($rowsOf((int) $mrNl->getId()), 'state', 'email')['nico@kontakt.example'] ?? null;
check('MR6 a contact created AFTER the newsletter was scheduled: the freeze at its due time computes the list anew — he is a recipient and has his record, stored lower-cased',
    $mrNone === null && ($mrStates()['nico@kontakt.example'] ?? null) === 'never_asked' && in_array($mrFrozen, ['pending', 'queued'], true)
    && $nlRow((int) $mrNl->getId())['state'] === 'sending', json_encode([$mrNone, $mrFrozen, $mrStates(), $nlRow((int) $mrNl->getId())['state']]));

// Changed addresses, a contact set inactive, two deleted; records with dates and interests; one that has answered.
$mrId = static fn(string $email): int => (int) $db->fetchOne('SELECT id FROM newsletter_subscriber WHERE email = ?', [$email]);
foreach (['same@kontakt.example', 'info@lutz.example', 'info@beta.example'] as $mrEmail) {
    $db->insert('newsletter_subscriber_date', ['subscriber_id' => $mrId($mrEmail), 'label_key' => 'birthday', 'date_value' => '2000-01-01']);
    $db->insert('newsletter_subscriber_interest', ['subscriber_id' => $mrId($mrEmail), 'interest_key' => 'recipes']);
}
$mrKept = $mrId('info@beta.example');
$mrYes  = MarketingRecords::create()->recordConsent('carl@kontakt.example', 'Carl Christen', 'de', 'Messe', $mrDay, 'max.muster', $mrDay);
$db->update('contact', ['email' => 'carl-neu@kontakt.example', 'last_name' => 'Christen-Neu'], ['id' => $o['carl']]);
$db->update('contact', ['email' => 'lutz-neu@lutz.example'], ['id' => $o['lutz']]);
$db->update('contact', ['last_name' => 'Anders'], ['id' => $o['neu']]);
$db->update('contact', ['active' => 0], ['id' => $o['dora']]);
$db->delete('contact', ['id' => $o['jo']]);
$db->delete('contact', ['id' => $o['kim']]);
MarketingRecords::create()->reconcile();
$mrNow = $mrStates();
check('MR7 the address changed, the contact inactive or deleted: the unanswered record of the old address goes with its dates and interests (a kept one keeps them), the new address has one; a record with an answer stays; a contact\'s changed name changes no record',
    $mrYes && ($mrNow['carl@kontakt.example'] ?? null) === 'active' && ($mrNow['carl-neu@kontakt.example'] ?? null) === 'never_asked'
    && array_intersect_key($mrNow, array_flip(['info@lutz.example', 'dora@kontakt.example', 'same@kontakt.example'])) === [] && ($mrNow['lutz-neu@lutz.example'] ?? null) === 'never_asked'
    && array_map(intval(...), $db->fetchFirstColumn('SELECT subscriber_id FROM newsletter_subscriber_date')) === [$mrKept] && array_map(intval(...), $db->fetchFirstColumn('SELECT subscriber_id FROM newsletter_subscriber_interest')) === [$mrKept]
    && $db->fetchOne("SELECT name FROM newsletter_subscriber WHERE email = 'nico@kontakt.example'") === 'Nico Neu', json_encode($mrNow));

// The «no» on the suppression list wins (decision 15).
$mrReset();
HarnessAddresses::$give = static fn(): array => array_map($mrAddress, ['neu-nein@mr.example', 'neu-gesperrt@mr.example', 'neu-unzustellbar@mr.example', 'offen@mr.example', 'ja@mr.example', 'frueher@mr.example']);
$mrAbo = $mrWith(['abo' => HarnessAddresses::class]);
$mrAbo->recordConsent('ja@mr.example', 'Ja', 'de', 'Messe', $mrDay, 'max.muster', $mrDay);
$mrAbo->recordConsent('frueher@mr.example', 'Früher', 'de', 'Messe', $mrDay, 'max.muster', $mrDay);
$mrAbo->refuse('frueher@mr.example', 'newsletter:7', $mrDay);
$db->insert('newsletter_subscriber', ['email' => 'weg@mr.example', 'name' => '', 'language' => '', 'state' => 'never_asked', 'consent_source' => '', 'created_at' => '2026-12-01 08:00:00', 'created_by' => 'marketing:abo', 'updated_at' => '2026-12-01 08:00:00']);
$mrBlock('neu-nein@mr.example', 'unsubscribed', 'newsletter:9', 1);
$mrBlock('neu-gesperrt@mr.example', 'undeliverable', 'newsletter:8', 1);
$mrBlock('neu-unzustellbar@mr.example', 'undeliverable', 'newsletter:8', 0);
$mrBlock('ja@mr.example', 'unsubscribed', 'backend', 1);
$mrBlock('weg@mr.example', 'unsubscribed', 'newsletter:3', 1);
$mrAbo->reconcile($mrDay);
$mrBefore = $mrAll();
[, $mrW] = $mrCost(static fn() => $mrAbo->reconcile($mrDay->modify('+1 hour')));
check('MR8 a «no» on the suppression list is the record\'s answer: `unsubscribed` with the list\'s time — new records and an active one alike; the origin only from a row with the reason `unsubscribed`, \'\' from an `undeliverable` one with the flag; an undeliverable address without a «no» was never asked; an address nobody lists any more with a «no» is answered and stays; an earlier «no» keeps its own origin and time; the next call writes nothing',
    $mrNo('neu-nein@mr.example') === ['unsubscribed', 'newsletter:9', '2026-12-01 08:00:00'] && $mrNo('neu-gesperrt@mr.example') === ['unsubscribed', '', '2026-12-01 08:00:00']
    && $mrNo('neu-unzustellbar@mr.example') === ['never_asked', '', null] && $mrNo('offen@mr.example') === ['never_asked', '', null]
    && $mrNo('ja@mr.example') === ['unsubscribed', 'backend', '2026-12-01 08:00:00'] && $mrNo('weg@mr.example') === ['unsubscribed', 'newsletter:3', '2026-12-01 08:00:00']
    && $mrNo('frueher@mr.example') === ['unsubscribed', 'newsletter:7', '2026-12-17 12:00:00'] && $mrAll() === $mrBefore && $mrW === 0, json_encode($mrAll()[0]));

// A provider that fails: nothing at all is written.
$mrReset();
HarnessAddresses::$give      = static fn(): array => array_map($mrAddress, ['a@mr.example', 'b@mr.example']);
HarnessOtherAddresses::$give = static fn(): array => [$mrAddress('c@mr.example')];
$mrBoth = ['abo' => HarnessAddresses::class, 'other' => HarnessOtherAddresses::class];
$mrWith($mrBoth)->reconcile($mrDay);
$mrBlock('a@mr.example', 'unsubscribed', 'backend', 1);   // the third step would have something to write
$mrBefore = $mrAll();
HarnessAddresses::$give      = static fn(): array => [$mrAddress('neu@mr.example')];
HarnessOtherAddresses::$give = static function () use ($mrAddress): \Generator { yield $mrAddress('d@mr.example'); throw new \RuntimeException('Die Abos sind nicht erreichbar.'); };
$mrThrown = caught(static fn() => $mrWith($mrBoth)->reconcile($mrDay), \RuntimeException::class);
$mrListed = (new DraftMails(new NewsletterRenderer(MailEnvironment::fromModules(DI::getModuleManager(), $baseUrl, new HarnessImages())), DI::getUnifiedEntityManager(), exclusions: new Exclusions(DI::getUnifiedEntityManager()), records: $mrWith($mrBoth)))
    ->listCheck($mrDraft('subscribers', NewsletterView::BASIS_OPT_IN));
HarnessOtherAddresses::$give = static fn(): array => ['e@mr.example'];
$mrShape = caught(static fn() => $mrWith($mrBoth)->reconcile($mrDay), \UnexpectedValueException::class);
check('MR9 a provider that throws, also in the middle of its list, or yields something else aborts the call with NOTHING written (nothing added, no «no» taken over, nothing removed); the recipient list fails with «Empfängerliste konnte nicht berechnet werden: …» — blocking for a send',
    $mrThrown?->getMessage() === 'Die Abos sind nicht erreichbar.' && $mrListed === [[], ['Empfängerliste konnte nicht berechnet werden: Die Abos sind nicht erreichbar.']]
    && str_contains((string) $mrShape?->getMessage(), 'HarnessOtherAddresses yielded string') && $mrAll() === $mrBefore, json_encode([$mrThrown?->getMessage(), $mrListed, $mrStates()], JSON_UNESCAPED_UNICODE));

// A provider that is missing: its records stay.
$mrWith([])->reconcile($mrDay);
$mrNoProvider = $mrStates();
$mrWith(['abo' => HarnessAbsentAddresses::class])->reconcile($mrDay);
$mrAbsent = $mrStates();
HarnessAddresses::$give = static fn(): array => [];
$mrWith(['abo' => HarnessAddresses::class, 'other' => HarnessAbsentAddresses::class])->reconcile($mrDay);
check('MR10 no provider available (none declared, or the package is missing): nothing is removed, the «no» of the suppression list is still taken over; with one of two missing only the records of the one asked can go — the other\'s stay',
    $mrNoProvider === ['a@mr.example' => 'unsubscribed', 'b@mr.example' => 'never_asked', 'c@mr.example' => 'never_asked'] && $mrAbsent === $mrNoProvider
    && $mrStates() === ['a@mr.example' => 'unsubscribed', 'c@mr.example' => 'never_asked'], json_encode([$mrNoProvider, $mrAbsent, $mrStates()]));

// Addresses equal for the database and different for PHP.
$mrReset();
$mrAbo = $mrWith(['abo' => HarnessAddresses::class]);
HarnessAddresses::$give = static fn(): array => array_map($mrAddress, ['jose@mr.example', 'josé@mr.example', ' JOSE@MR.example ', 'müller@mr.example', 'straße@mr.example', 'strasse@mr.example'], ['Erster', 'Zweiter', 'Dritter', '', '', '']);
$mrAbo->reconcile($mrDay);
$mrTwins  = $db->fetchAllKeyValue('SELECT email, name FROM newsletter_subscriber ORDER BY id');
$mrBefore = $mrAll();
[, $mrW]  = $mrCost(static fn() => $mrAbo->reconcile($mrDay->modify('+1 hour')));
HarnessAddresses::$give = static fn(): array => array_map($mrAddress, ['José@mr.example', 'muller@mr.example', 'strasse@mr.example']);
[, $mrW2] = $mrCost(static fn() => $mrAbo->reconcile($mrDay->modify('+2 hours')));
$mrSame   = $mrAll() === $mrBefore;
$mrBlock('josè@mr.example', 'unsubscribed', 'backend', 1);
$mrAbo->reconcile($mrDay);
check('MR11 addresses that differ only by case, an accent or ß / ss are ONE address for the database: one record named by the first one listed, no error; the next call writes nothing; an address that gains an accent keeps its record (not removed, not made again); a «no» reaches it under either spelling',
    count($mrTwins) === 3 && ($mrTwins['jose@mr.example'] ?? null) === 'Erster' && isset($mrTwins['müller@mr.example']) && $mrW === 0 && $mrW2 === 0 && $mrSame && $mrNo('jose@mr.example')[0] === 'unsubscribed',
    json_encode([$mrTwins, $mrW, $mrW2, $mrSame, $mrStates()], JSON_UNESCAPED_UNICODE));

// Someone writes between the reading and the writing.
$mrReset();
HarnessAddresses::$give = static fn(): array => array_map($mrAddress, ['bleibt@mr.example', 'geht@mr.example', 'sagt-ja@mr.example', 'sagt-nein@mr.example']);
$mrAbo->reconcile($mrDay);
$mrInsert = static fn(string $email, string $name, string $state, string $actor) => $db->insert('newsletter_subscriber', ['email' => $email, 'name' => $name, 'language' => 'de', 'state' => $state,
    'consent_source' => '', 'created_at' => '2026-12-17 12:00:00', 'created_by' => $actor, 'updated_at' => '2026-12-17 12:00:00']);
HarnessAddresses::$give = static function () use ($mrAddress, $db, $mrBlock, $mrInsert): \Generator {
    yield $mrAddress('bleibt@mr.example');
    $mrInsert('eben@mr.example', 'Eben Angemeldet', 'active', 'max.muster');
    $mrInsert('fremd@mr.example', '', 'never_asked', 'marketing:abo');
    $db->executeStatement("UPDATE newsletter_subscriber SET state = 'active' WHERE email = 'sagt-ja@mr.example'");
    $db->executeStatement("UPDATE newsletter_subscriber SET state = 'unsubscribed', refused_source = 'newsletter:5' WHERE email = 'sagt-nein@mr.example'");
    $mrBlock('eben-nein@mr.example', 'unsubscribed', 'newsletter:6', 1);
    yield $mrAddress('eben@mr.example', 'Aus dem Kontakt');
    yield $mrAddress('eben-nein@mr.example');
};
$mrAbo->reconcile($mrDay);
check('MR12 written by someone else between the reading and the writing: a yes given meanwhile on a listed address stays as it is (no duplicate, no error); an answer given meanwhile keeps the record that would have gone; a «no» that arrived meanwhile is taken over in the same call; a record another call created meanwhile is not taken for one nobody lists',
    $mrStates() === ['bleibt@mr.example' => 'never_asked', 'eben-nein@mr.example' => 'unsubscribed', 'eben@mr.example' => 'active', 'fremd@mr.example' => 'never_asked', 'sagt-ja@mr.example' => 'active', 'sagt-nein@mr.example' => 'unsubscribed']
    && $db->fetchOne("SELECT name FROM newsletter_subscriber WHERE email = 'eben@mr.example'") === 'Eben Angemeldet' && $mrNo('sagt-nein@mr.example')[1] === 'newsletter:5', json_encode($mrStates()));

// Inside a unit of work of the caller, and with a changed entity around.
$mrReset();
HarnessAddresses::$give = static fn(): array => [$mrAddress('x@mr.example')];
$mrNew = static fn(): MarketingRecords => $mrWith(['abo' => HarnessAddresses::class]);
$mrRun = static fn(callable $work) => DI::getUnifiedEntityManager()->getTransaction(NewsletterSubscriber::class)->run($work);
$mrRolled = caught(static fn() => $mrRun(static function () use ($mrNew, $mrDay): void {
    $mrNew()->reconcile($mrDay);
    throw new \DomainException('abgebrochen');
}), \DomainException::class);
$mrAfterRollback = $mrStates();
$mrRefused = caught(static fn() => $mrRun(static function () use ($mrNew, $mrRun, $mrDay): void {
    try { $mrRun(static fn() => throw new \DomainException('innen')); } catch (\DomainException) {}
    $mrNew()->reconcile($mrDay);
}), \LogicException::class);
$mrAfterRefusal = $mrStates();
$mrRun(static function () use ($mrNew, $mrDay): void { $mrNew()->reconcile($mrDay); $mrNew()->reconcile($mrDay); });
$mrDirty = $mkNl('Unverändert', 'subscribers', NewsletterView::BASIS_OPT_IN, []);
$mrDirty->setContent('Noch nicht gespeichert', '', [], 'max.muster', $mrDay);
HarnessAddresses::$give = static fn(): array => array_map($mrAddress, ['x@mr.example', 'y@mr.example']);
$mrNew()->reconcile($mrDay);
check('MR13 inside the caller\'s unit of work the writes belong to it: rolled back with it, committed with it (two calls in one = one record); in one already marked rollback-only it refuses with nothing written; a list never saves an entity that was changed and not saved',
    $mrRolled !== null && $mrAfterRollback === [] && str_contains((string) $mrRefused?->getMessage(), 'rollback-only') && $mrAfterRefusal === []
    && $mrStates() === ['x@mr.example' => 'never_asked', 'y@mr.example' => 'never_asked'] && $nlRow((int) $mrDirty->getId())['subject'] === 'Woche 51 für {name}',
    json_encode([$mrAfterRollback, $mrRefused?->getMessage(), $mrAfterRefusal, $mrStates(), $nlRow((int) $mrDirty->getId())['subject']], JSON_UNESCAPED_UNICODE));
$wireDi();

$mrReset();
HarnessAddresses::$give = static fn(): array => [$mrAddress(''), $mrAddress('   '), $mrAddress(str_repeat('a', 250) . '@mr.example'),
    new MarketingAddress('lang@mr.example', str_repeat('ä', 300), str_repeat('V', 300), 'de-CH-x', str_repeat('B', 300))];
$mrNew()->reconcile($mrDay);
check('MR14 what a project\'s provider gets wrong: an empty address and one over 254 characters are left out, values longer than their column are cut',
    $mrRows() === [['lang@mr.example', str_repeat('ä', 190), str_repeat('V', 190), 'de-CH', str_repeat('B', 120), 'never_asked', 'marketing:abo']], json_encode($mrRows(), JSON_UNESCAPED_UNICODE));

// Real concurrent processes, each with its own connection.
$write('marketing-worker.php', <<<'PHP'
<?php
// argv: installation, repository, start time, what (reconcile | refuse | person | block | consent), how often
[, $base, $root, $start, $what, $n] = $argv;
define('ABS_BASE_PATH', $base);
define('DEBUG', false);
require $root . '/vendor/autoload.php';
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Z77\\Module\\Newsletter\\';
    if (str_starts_with($class, $prefix) && is_file($file = $root . '/packages/module-newsletter/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php')) { require $file; }
});
use Z77\Core\DI;
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn() => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true);
DI::getCacheManager()->setCacheDir($base . '/var/cache-worker-' . getmypid());
try {
    $records = \Z77\Module\Newsletter\Marketing\MarketingRecords::create();
    $records->answer('warm@mr.example');
    if (microtime(true) > (float) $start) { echo 'late '; }
    while (microtime(true) < (float) $start) { usleep(500); }
    $now = new DateTimeImmutable('2026-12-17 13:00:00');
    // «Adresse sperren» needs these two only; create() would ask for the harness's own blocks and sources.
    $sending = static function (): \Z77\Module\Newsletter\Sending\NewsletterSending {
        $service = (new ReflectionClass(\Z77\Module\Newsletter\Sending\NewsletterSending::class))->newInstanceWithoutConstructor();
        $em      = DI::getUnifiedEntityManager();
        (function () use ($em): void { $this->em = $em; $this->outbox = new \Z77\Module\Mailing\Outbox\OutboxService($em); })->call($service);
        return $service;
    };
    for ($i = 0; $i < (int) $n; $i++) {
        match ($what) {
            'reconcile' => $records->reconcile($now),
            'refuse'    => $records->refuse("k{$i}@mr.example", 'newsletter:1', $now),
            'person'    => $records->consentByPerson("k{$i}@mr.example", 'newsletter:2', '', '', $now),
            'block'     => $sending()->blockAddress("k{$i}@mr.example"),
            'consent'   => $records->recordConsent('k' . (100 + $i) . '@mr.example', 'Ja', 'de', 'Messe', $now, 'max.muster', $now),
        };
    }
    echo 'ok';
} catch (\Throwable $e) {
    echo $what . ': ' . $e->getMessage();
}
PHP);
/** Starts every [what, how often] at the same moment, $during runs meanwhile; what each one said. */
$mrRace = static function (array $jobs, ?callable $during = null) use ($base, $root): array {
    $start = microtime(true) + 4.0;
    $procs = $pipes = [];
    foreach ($jobs as $i => [$what, $n]) {
        $procs[$i] = proc_open([PHP_BINARY, $base . '/marketing-worker.php', $base, $root, (string) $start, $what, (string) $n], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i]);
    }
    if ($during !== null) {
        while (microtime(true) < $start) { usleep(1000); }
        $during();
    }
    $said = [];
    foreach ($procs as $i => $proc) {
        $said[] = trim((string) stream_get_contents($pipes[$i][1]));
        proc_close($proc);
    }
    return $said;
};
/** The workers without an error; `late` = one started after the common moment (a slow machine), no fault of the code. */
$mrCalm = static fn(array $said): bool => array_filter($said, static fn(string $s): bool => !in_array($s, ['ok', 'late ok'], true)) === [];
$mrBulk = static function (int $count, string $prefix) use ($db): void {
    foreach (array_chunk(range(0, $count - 1), 500) as $chunk) {
        $db->executeStatement('INSERT INTO contact (kind, company, first_name, last_name, language, email, phone, active, newsletter_consent_source) VALUES '
            . implode(', ', array_map(static fn(int $i): string => "('person', '', 'Vorname{$i}', 'Name{$i}', 'de', '{$prefix}{$i}@mr.example', '', 1, '')", $chunk)));
    }
};
$mrReset();
$mrContacts([]);
$mrBulk(300, 'k');
$mrSaid  = $mrRace(array_fill(0, 6, ['reconcile', 1]));
$mrRaced = $db->fetchAssociative("SELECT COUNT(*) AS n, SUM(state = 'never_asked') AS open FROM newsletter_subscriber");
check('MR15 six processes reconcile the same 300 new contacts at the same moment: every one ends without an error, 300 records, none twice',
    $mrCalm($mrSaid) && array_map(intval(...), $mrRaced) === ['n' => 300, 'open' => 300], json_encode([$mrSaid, $mrRaced]));
$mrRounds = [];
for ($mrRound = 0; $mrRound < 3; $mrRound++) {
    $mrReset();
    $mrSaid = $mrRace([['reconcile', 25], ['reconcile', 25], ['reconcile', 25], ['refuse', 100], ['consent', 100]], static function () use ($db): void {
        // Contacts leave and come back while the lists are computed.
        for ($r = 0; $r < 10; $r++) {
            $db->executeStatement("UPDATE contact SET active = 0 WHERE email LIKE 'k2__@mr.example'");
            usleep(20000);
            $db->executeStatement("UPDATE contact SET active = 1 WHERE email LIKE 'k2__@mr.example'");
            usleep(20000);
        }
    });
    MarketingRecords::create()->reconcile();
    $mrWrong = $db->fetchAllKeyValue("SELECT email, state FROM newsletter_subscriber WHERE state <> CASE WHEN CAST(SUBSTRING(email, 2) AS UNSIGNED) < 100 THEN 'unsubscribed' WHEN CAST(SUBSTRING(email, 2) AS UNSIGNED) < 200 THEN 'active' ELSE 'never_asked' END");
    $mrRounds[] = $mrCalm($mrSaid) && $mrWrong === [] && (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber') === 300
        && (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_subscriber WHERE refused_source = 'newsletter:1'") === 100 ? 'ok' : [$mrSaid, array_slice($mrWrong, 0, 5)];
}
check('MR16 three processes computing lists while one takes 100 unsubscribes, one records 100 consents and 100 contacts go inactive and come back, three rounds: no deadlock (one writer at a time: MarketingRecords::exclusively()), no error; afterwards every address has its record once and every answer is the person\'s',
    $mrRounds === ['ok', 'ok', 'ok'], json_encode($mrRounds));

$mrMixed = [];
for ($mrRound = 0; $mrRound < 3; $mrRound++) {
    $mrReset();
    $mrSaid  = $mrRace([['person', 100], ['refuse', 100], ['reconcile', 25], ['person', 100], ['refuse', 100]]);
    // One answer per address: a yes without a «no» on the list, or a no with one.
    $mrAsked = (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber WHERE CAST(SUBSTRING(email, 2) AS UNSIGNED) < 100');
    $mrSplit = (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_subscriber s LEFT JOIN newsletter_suppression p ON p.email = s.email WHERE CAST(SUBSTRING(s.email, 2) AS UNSIGNED) < 100"
        . " AND NOT ((s.state = 'active' AND p.id IS NULL) OR (s.state = 'unsubscribed' AND p.id IS NOT NULL))");
    $mrBlocked = $mrRace([['person', 100], ['block', 100], ['refuse', 100]]);
    $mrBlocks  = (int) $db->fetchOne("SELECT COUNT(*) FROM newsletter_suppression WHERE reason = 'undeliverable'");
    $mrMixed[] = $mrCalm($mrSaid) && $mrCalm($mrBlocked) && $mrAsked === 100 && $mrSplit === 0 && $mrBlocks === 100 ? 'ok' : [$mrSaid, $mrBlocked, $mrAsked, $mrSplit, $mrBlocks];
}
check('MR16b the person\'s yes and no for the SAME 100 addresses from four processes at once beside a reconciliation, three rounds: no error, both stores say the same for every address; «Adresse sperren» beside a yes and a no: all 100 blocks stand (none went to a row the yes had removed)',
    $mrMixed === ['ok', 'ok', 'ok'], json_encode($mrMixed));

$mrName = "CONCAT('z77-newsletter-records-', MD5(DATABASE()))";
$mrFree = (int) $db->fetchOne("SELECT IS_FREE_LOCK({$mrName})");
$db->fetchOne("SELECT GET_LOCK({$mrName}, 0)");
$mrFrom = microtime(true);
$mrDone = MarketingRecords::create()->refuse('k250@mr.example', 'newsletter:2');
$mrTook = microtime(true) - $mrFrom;
$db->fetchOne("SELECT RELEASE_LOCK({$mrName})");
check('MR16a the writers\' lock is free after the work; held by someone for longer than 10 seconds it stops nobody — an unsubscribe waits that long and is then written',
    $mrFree === 1 && $mrDone && $mrTook >= 9.5 && $mrTook < 20 && $mrNo('k250@mr.example')[0] === 'unsubscribed', json_encode([$mrFree, $mrDone, $mrTook]));

// A yes recorded on the contact (decision 19): carried over once, with its origin and time, never over a «no».
$mrReset();
$mrGiven = static fn(string $email, string $source, ?string $at): MarketingAddress => new MarketingAddress($email, consentSource: $source, consentAt: $at !== null ? new DateTimeImmutable($at) : null);
$mrGives = [
    $mrGiven('frisch@mr.example', ' Messe Bern ', '2026-11-03 09:15:00'),
    $mrGiven('offen@mr.example', 'Telefon', '2026-11-04 10:00:00'),
    $mrGiven('nein-liste@mr.example', 'Telefon', '2026-11-05 10:00:00'),
    $mrGiven('nein-beides@mr.example', 'Telefon', '2026-11-05 11:00:00'),
    $mrGiven('nein-satz@mr.example', 'Telefon', '2026-11-05 12:00:00'),
    $mrGiven('ja@mr.example', 'Telefon', '2026-11-06 10:00:00'),
    $mrGiven('ohne-zeit@mr.example', 'Telefon', null),
    $mrGiven('ohne-woher@mr.example', '  ', '2026-11-07 10:00:00'),
    $mrGiven('tot@mr.example', 'Telefon', '2026-11-08 10:00:00'),
    $mrGiven('liste-1@mr.example', 'Altbestand', '2026-01-01 00:00:00'),
    $mrGiven('liste-2@mr.example', 'Altbestand', '2026-01-01 00:00:00'),
    $mrAddress('zwei@mr.example', 'Ohne Einwilligung'),
    $mrGiven('Zwei@mr.example', 'Telefon', '2026-11-09 10:00:00'),
];
HarnessAddresses::$give = static fn(): array => [$mrAddress('offen@mr.example')];
$mrCarry = static fn(): MarketingRecords => $mrWith(['abo' => HarnessAddresses::class]);
$mrCarry()->reconcile($mrDay);
$mrCarry()->recordConsent('ja@mr.example', 'Ja', 'de', 'Formular', new DateTimeImmutable('2026-10-01 08:00:00'), 'max.muster', $mrDay);
$mrCarry()->refuse('nein-beides@mr.example', 'newsletter:4', $mrDay);
$mrInsert('nein-satz@mr.example', '', 'unsubscribed', 'max.muster');
$mrBlock('nein-liste@mr.example', 'unsubscribed', 'newsletter:9', 1);
$mrBlock('tot@mr.example', 'undeliverable', 'newsletter:8', 0);
HarnessAddresses::$give = static fn(): array => $mrGives;
$mrCarry()->reconcile($mrDay);
$mrYeses = static fn(): array => $db->fetchAllKeyValue("SELECT email, CONCAT(consent_source, ' ', consent_at) FROM newsletter_subscriber WHERE state = 'active' ORDER BY email");
$mrGot   = [$mrYeses(), $mrStates()];
$mrGate  = (new Exclusions(DI::getUnifiedEntityManager()))->refusals(array_keys($mrStates()), \Z77\Module\Newsletter\Source\RecipientSource::MARKETING);
$mrBefore = $mrAll();
[, $mrW]  = $mrCost(static fn() => $mrCarry()->reconcile($mrDay->modify('+1 hour')));
check('MR18 a yes recorded on the contact becomes the yes of its record with ITS origin and time — a new record and one never asked before, all of a shared origin and time, the second contact of an address; never over a «no» (on the list, in the record, in both), never in place of an answer given since; without a time or an origin it is none; the undeliverable address has its yes and still gets nothing; the next call writes nothing',
    $mrGot[0] === ['frisch@mr.example' => 'Messe Bern 2026-11-03 09:15:00', 'ja@mr.example' => 'Formular 2026-10-01 08:00:00', 'liste-1@mr.example' => 'Altbestand 2026-01-01 00:00:00', 'liste-2@mr.example' => 'Altbestand 2026-01-01 00:00:00',
        'offen@mr.example' => 'Telefon 2026-11-04 10:00:00', 'tot@mr.example' => 'Telefon 2026-11-08 10:00:00', 'zwei@mr.example' => 'Telefon 2026-11-09 10:00:00']
    && array_keys($mrGot[1], 'unsubscribed', true) === ['nein-beides@mr.example', 'nein-liste@mr.example', 'nein-satz@mr.example'] && array_keys($mrGot[1], 'never_asked', true) === ['ohne-woher@mr.example', 'ohne-zeit@mr.example']
    && $mrGate === ['nein-beides@mr.example' => Exclusions::UNSUBSCRIBED, 'nein-liste@mr.example' => Exclusions::UNSUBSCRIBED, 'nein-satz@mr.example' => Exclusions::UNSUBSCRIBED,
        'ohne-woher@mr.example' => Exclusions::NOT_ASKED, 'ohne-zeit@mr.example' => Exclusions::NOT_ASKED, 'tot@mr.example' => Exclusions::UNDELIVERABLE]
    && $mrAll() === $mrBefore && $mrW === 0, json_encode([$mrGot, $mrGate, $mrW], JSON_UNESCAPED_UNICODE));

// What «Löschen» announces is what happens: the prediction beside the outcome, one address after the other.
$mrSaidOf = [];
$mrCameOf = [];
foreach (['frisch@mr.example', 'liste-1@mr.example', 'nein-liste@mr.example', 'ohne-zeit@mr.example', 'fremd@mr.example'] as $mrEmail) {
    $mrSaidOf[$mrEmail] = $mrCarry()->answerAfterDelete(' ' . strtoupper($mrEmail));
    $db->delete('newsletter_subscriber', ['email' => $mrEmail]);
    $mrCarry()->reconcile($mrDay);
    $mrCameOf[$mrEmail] = $mrCarry()->answer($mrEmail);
}
check('MR19 answerAfterDelete() says what a deleted record comes back as, and it does: the yes of the contact again; never asked where another record holds the same origin and time; the «no» of the list; null for an address nobody lists',
    $mrSaidOf === ['frisch@mr.example' => MarketingRecords::YES, 'liste-1@mr.example' => MarketingRecords::NEVER_ASKED, 'nein-liste@mr.example' => MarketingRecords::NO, 'ohne-zeit@mr.example' => MarketingRecords::NEVER_ASKED, 'fremd@mr.example' => null]
    && $mrCameOf === $mrSaidOf, json_encode([$mrSaidOf, $mrCameOf]));

// The contact gets another address (owner Q7: a yes is for the address it was given for) — on the dialog's way and past it.
$mrReset();
$o['umzug'] = $oContact(['first_name' => 'Uma', 'last_name' => 'Umzug', 'email' => 'uma@kontakt-mr.ch', 'newsletter_consent_source' => 'Telefon', 'newsletter_consent_at' => '2026-11-10 10:00:00']);
$o['roh']   = $oContact(['first_name' => 'Rolf', 'last_name' => 'Roh', 'email' => 'rolf@kontakt-mr.ch', 'newsletter_consent_source' => 'Formular', 'newsletter_consent_at' => '2026-11-11 10:00:00']);
$mrContacts([$o['umzug'], $o['roh']]);
$wireDi();
MarketingRecords::create()->reconcile($mrDay);
$mrThen = $mrStates();
$mrEm   = DI::getUnifiedEntityManager();
(new \Z77\Module\Contact\Services\ContactService($mrEm))->update($mrEm->getRepository(\Z77\Module\Contact\Entities\Contact::class)->find($o['umzug']), ['email' => 'uma-neu@kontakt-mr.ch']);
$db->update('contact', ['email' => 'rolf-neu@kontakt-mr.ch'], ['id' => $o['roh']]);
$wireDi();
MarketingRecords::create()->reconcile($mrDay);
check('MR20 a contact\'s new address was never asked: the carried yes stays with the old address and does not follow — neither when the contact is saved by its service nor when a project writes the column itself',
    $mrThen === ['rolf@kontakt-mr.ch' => 'active', 'uma@kontakt-mr.ch' => 'active']
    && $mrStates() === ['rolf-neu@kontakt-mr.ch' => 'never_asked', 'rolf@kontakt-mr.ch' => 'active', 'uma-neu@kontakt-mr.ch' => 'never_asked', 'uma@kontakt-mr.ch' => 'active'], json_encode([$mrThen, $mrStates()]));
$mrContacts([]);

// ── CS. the section «Marketing» of the contact dialog ────────────────────

echo "\nCS. The section «Marketing» of the contact dialog (module-contact's contactSections, ADR-063 decision 20, marketing-record-bauplan stage 7)\n";
$csAuth = new class { public array $closed = []; public array $asked = []; public function getCurrentUser(): object { return new class { public function getUserName(): string { return 'max.muster'; } }; }
    public function canReach(mixed $user, string $area, string $module, string $controller, string $action): bool { $this->asked[$controller] = [$area, $module, $action]; return !in_array($controller, $this->closed, true); } };
/** A new request with the signed-in user and, for the window's actions, its GET and POST. */
$csRequest = static function (array $get = [], ?array $post = null) use ($wireDi, $csAuth): void {
    $wireDi();
    DI::getInstance()->set('AuthService', fn() => $csAuth, true);
    DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok'; } public function generateEntityToken(string $t, int $id): string { return "{$t}:{$id}"; } public function validateEntityToken(string $x, string $t, int $id): bool { return $x === "{$t}:{$id}"; } }, true);
    DI::getInstance()->set('Request', fn() => new class($get, $post) {
        public function __construct(private array $get, private ?array $post) {}
        public function getGetParameter(string $p): mixed { return $this->get[$p] ?? null; }
        public function isPost(): bool { return $this->post !== null; }
        public function getPostParameters(): array { return $this->post ?? []; }
        public function getMode(): \Z77\Core\Http\RequestMode { return \Z77\Core\Http\RequestMode::Fetch; }
    }, true);
};
$csEntity = static fn(int $id): \Z77\Module\Contact\Entities\Contact => DI::getUnifiedEntityManager()->getRepository(\Z77\Module\Contact\Entities\Contact::class)->find($id);
/** What the dialog of contact $id shows, as a new request: the state of the ONE registered section. */
$csShows  = static function (int $id) use ($csRequest, $csEntity): \Z77\Module\Contact\Sections\ContactSectionState {
    $csRequest();
    return \Z77\Module\Contact\Sections\ContactSections::fromModules(DI::getModuleManager())->of($csEntity($id))[0]['state'];
};
$csFacts  = static fn(\Z77\Module\Contact\Sections\ContactSectionState $s): array => [$s->title, $s->badges, $s->rows];
$csRecId  = static fn(string $email): int => (int) $db->fetchOne('SELECT id FROM newsletter_subscriber WHERE email = ?', [$email]);

$mrReset();
$cs = [
    'ja'      => $oContact(['first_name' => 'Jana', 'last_name' => 'Ja', 'email' => 'Jana@cs.example']),
    'nie'     => $oContact(['first_name' => 'Nils', 'last_name' => 'Nie', 'email' => 'nils@cs.example']),
    'nein'    => $oContact(['first_name' => 'Nora', 'last_name' => 'Nein', 'email' => 'nora@cs.example']),
    'tot'     => $oContact(['first_name' => 'Toni', 'last_name' => 'Tot', 'email' => 'toni@cs.example']),
    'ohne'    => $oContact(['first_name' => 'Olga', 'last_name' => 'Ohne']),
    'ruht'    => $oContact(['first_name' => 'Rita', 'last_name' => 'Ruht', 'email' => 'rita@cs.example', 'active' => 0]),
    'ruht-ja' => $oContact(['first_name' => 'Rolf', 'last_name' => 'Ruht', 'email' => 'rolf@cs.example', 'active' => 0]),
    'eins'    => $oContact(['first_name' => 'Eva', 'last_name' => 'Eins', 'email' => 'haus@cs.example']),
    'zwei'    => $oContact(['first_name' => 'Zoe', 'last_name' => 'Zwei', 'email' => 'zoe@cs.example']),
];
$oLink($cs['zwei'], 'main', ['name' => 'Zwei', 'email' => 'zoe-haupt@cs.example']);
$oLink($cs['zwei'], 'newsletter', ['name' => 'Zwei', 'email' => 'Haus@cs.example']);
$csActive = array_diff_key($cs, ['ruht' => 1, 'ruht-ja' => 1]);
$mrContacts($csActive);
foreach (['jana@cs.example' => '2026-12-12 11:42:00', 'toni@cs.example' => '2026-10-03 14:05:00', 'rolf@cs.example' => '2026-12-10 08:31:00', 'haus@cs.example' => '2026-12-04 10:20:00'] as $csMail => $csAt) {
    $wireDi();
    MarketingRecords::create()->recordConsent($csMail, '', 'de', 'Formular Website', new DateTimeImmutable($csAt), 'max.muster', $mrDay);
}
MarketingRecords::create()->refuse('nora@cs.example', 'backend', new DateTimeImmutable('2026-12-14 21:40:00'));
$mrBlock('toni@cs.example', 'undeliverable', 'newsletter:8', 0);

$csRequest();
$csLabels = array_column(\Z77\Module\Contact\Sections\ContactSections::fromModules(DI::getModuleManager())->of($csEntity($cs['ohne'])), 'label');
$csJa     = $csShows($cs['ja']);
check('CS1 newsletterConfig registers the section under `contactSections`; a yes: the address as the title, «ja», its origin and time, «Bearbeiten» into the window of the record with the contact in the address',
    (DI::getModuleManager()->getModuleConfig('newsletter')?->get('contactSections') ?? []) === [\Z77\Module\Newsletter\Marketing\ContactMarketingSection::class] && $csLabels === ['Marketing']
    && $csFacts($csJa) === ['jana@cs.example', ['ja' => 'success'], ['Formular Website · 12.12.2026 11:42']]
    && $csJa->windowUrl === '/backend/newsletter/newsletter-subscribers/edit?id=' . $csRecId('jana@cs.example') . '&contact=' . $cs['ja'] && str_contains($csJa->windowLabel, 'jana@cs.example'),
    json_encode([$csLabels, $csFacts($csJa), $csJa->windowUrl], JSON_UNESCAPED_UNICODE));
$csNie = $csShows($cs['nie']);
check('CS2 never asked: the record is there because the section reconciled first — the badge alone, no line',
    $csFacts($csNie) === ['nils@cs.example', ['nie gefragt' => substr(\Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing::ANSWER_BADGES['never_asked'], 7)], []] && $csNie->windowUrl !== '', json_encode($csFacts($csNie), JSON_UNESCAPED_UNICODE));
$csNein = $csShows($cs['nein']);
$csTot  = $csShows($cs['tot']);
check('CS3 a «no» with its origin and time; an undeliverable address keeps its answer and carries the second badge',
    $csNein->title === 'nora@cs.example' && array_keys($csNein->badges) === ['nein'] && $csNein->rows === ['Von Hand abgemeldet · 14.12.2026 21:40']
    && $csFacts($csTot) === ['toni@cs.example', ['ja' => 'success', 'unzustellbar' => 'danger'], ['Formular Website · 03.10.2026 14:05']], json_encode([$csFacts($csNein), $csFacts($csTot)], JSON_UNESCAPED_UNICODE));
check('CS4 one sentence, no card, no window: a contact without an e-mail; a deactivated contact that never answered. A deactivated contact with a yes still shows it — the yes is still sent to',
    $csFacts($csShows($cs['ohne'])) === ['', [], ['Keine E-Mail-Adresse.']] && $csShows($cs['ohne'])->windowUrl === ''
    && $csFacts($csShows($cs['ruht'])) === ['', [], ['Kein Marketing-Datensatz.']] && $csFacts($csShows($cs['ruht-ja'])) === ['rolf@cs.example', ['ja' => 'success'], ['Formular Website · 10.12.2026 08:31']]);
$csEins = $csShows($cs['eins']);
$csZwei = $csShows($cs['zwei']);
$mrContacts(array_diff_key($csActive, ['zwei' => 1]));
$csAlone = $csShows($cs['eins']);
$mrContacts($csActive);
check('CS5 two contacts, one address (the second one\'s of the type «Newsletter» before its main address): ONE record, the same answer, each names the other; a deactivated one is not named',
    $csEins->title === 'haus@cs.example' && $csZwei->title === 'haus@cs.example' && $csEins->badges === $csZwei->badges
    && $csEins->rows === ['Formular Website · 04.12.2026 10:20', 'Gilt auch für: Zwei Zoe'] && $csZwei->rows === ['Formular Website · 04.12.2026 10:20', 'Gilt auch für: Eins Eva']
    && $csAlone->rows === ['Formular Website · 04.12.2026 10:20'], json_encode([$csFacts($csEins), $csFacts($csZwei), $csAlone->rows], JSON_UNESCAPED_UNICODE));

$wireDi();
$csEm = DI::getUnifiedEntityManager();
(new \Z77\Module\Contact\Services\ContactService($csEm))->update($csEntity($cs['ja']), ['email' => 'jana-neu@cs-neu.ch']);
$csNeu = $csShows($cs['ja']);
check('CS6 the contact has a new address (Q7, B4): its section shows the new record, never asked, and says nothing of the yes — which stays with the old address',
    $csFacts($csNeu)[0] === 'jana-neu@cs-neu.ch' && array_keys($csNeu->badges) === ['nie gefragt'] && $csNeu->rows === [] && $mrStates()['jana@cs.example'] === 'active', json_encode($csFacts($csNeu), JSON_UNESCAPED_UNICODE));

$csAuth->closed = ['newsletter-subscribers'];
$csNoRole = $csShows($cs['nein']);
$csAuth->closed = [];
check('CS7 «Bearbeiten» only for a user who reaches the window (asked: the route of the window\'s action); the answer is shown to every user of the dialog',
    $csNoRole->windowUrl === '' && $csNoRole->title === 'nora@cs.example' && $csNoRole->rows === $csNein->rows && $csAuth->asked['newsletter-subscribers'] === ['backend', 'newsletter', 'edit'], json_encode($csAuth->asked));

// A provider of the project that throws, then the whole module unreadable.
$csLog = ini_set('error_log', $base . '/cs.log');
$write('project/shop/src/App/Config/marketingAddressesConfig.inc.php', "<?php return ['abo' => \\HarnessAddresses::class];");
HarnessAddresses::$give = static fn() => throw new \RuntimeException('Adressliste nicht erreichbar');
$csNeuId  = $oContact(['first_name' => 'Nina', 'last_name' => 'Neu', 'email' => 'nina@cs.example']);
$csStale  = $csShows($cs['nein']);
$csUnread = $csShows($csNeuId);
@unlink($shop . '/src/App/Config/marketingAddressesConfig.inc.php');
$db->executeStatement('RENAME TABLE newsletter_subscriber TO newsletter_subscriber_weg');
$csGone = $csShows($cs['nein']);
$db->executeStatement('RENAME TABLE newsletter_subscriber_weg TO newsletter_subscriber');
ini_set('error_log', (string) $csLog);
$csWhy = (string) file_get_contents($base . '/cs.log');
check('CS8 the contact opens whatever fails: a provider that throws leaves the last state with a sentence (a contact without a record: the sentence alone); the table gone, the section says so and nothing else; the reason is in the error log',
    $csStale->title === 'nora@cs.example' && $csStale->rows === ['Von Hand abgemeldet · 14.12.2026 21:40', 'Abgleich mit den Kontakten fehlgeschlagen, letzter Stand.']
    && $csFacts($csUnread) === ['', [], ['Abgleich mit den Kontakten fehlgeschlagen.']] && $csFacts($csGone) === ['', [], [\Z77\Module\Contact\Sections\ContactSections::FAILED]]
    && str_contains($csWhy, 'Adressliste nicht erreichbar') && str_contains($csWhy, 'ContactMarketingSection failed'), json_encode([$csFacts($csStale), $csFacts($csUnread), $csFacts($csGone)], JSON_UNESCAPED_UNICODE));

// The window of the record over the contact dialog: what its steps answer.
$csHost = static fn() => new class {
    use \Z77\Module\Newsletter\Ui\Subscribers\SubscribersControllerTrait { editAction as public; consentAction as public; confirmUnsubscribeAction as public; confirmDeleteAction as public; }
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public function __construct()
    {
        $this->help           = new \Z77\Core\Services\HelpService();
        $this->layoutManager  = new class { public function removeSection(string $s): void {} public function addPartials(string $n, string $p, string $ns, string $s = 'main'): void {} };
        $this->messageService = new class { public function pushFlash(string $t, string $m): void {} };
    }
    protected function em() { return DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { return $this->fetch()->setStatus('error'); }
};
/** POSTs an action of the window: its commands. */
$csPost = static function (string $action, int $record, mixed $contact, array $post = []) use ($csRequest, $csHost): array {
    $csRequest(['id' => $record] + ($contact === null ? [] : ['contact' => $contact]), $post + ['entity_csrf' => 'newsletterSubscriber:' . $record, '_origin' => 'window:3']);
    return (fn() => $this->build())->call($csHost()->{$action . 'Action'}())['commands'] ?? [];
};
$csNames = static fn(array $commands): array => array_column($commands, 'action');
$csSaid  = static fn(array $commands): string => (string) ($commands[0]['html'] ?? '');
$csNils  = $csRecId('nils@cs.example');
$csSave  = $csPost('edit', $csNils, (string) $cs['nie'], ['first_name' => 'Nils', 'name' => 'Nie', 'letter_salutation' => '', 'language' => 'de']);
$csYes   = $csPost('consent', $csNils, (string) $cs['nie'], ['consent_source' => 'Telefon', 'consent_at' => '2026-12-15T10:00']);
$csOff   = $csPost('confirmUnsubscribe', $csNils, (string) $cs['nie']);
$csDel   = $csPost('confirmDelete', $csRecId('haus@cs.example'), (string) $cs['eins']);
check('CS9 saved, consent, «Abmelden …», «Löschen …» in the window over the contact dialog: the FIRST command replaces the section with the new state, then the window closes — no reload, so what is typed in the contact stays; a deleted record comes back as never asked',
    array_map(static fn(array $c): string => $csNames($c)[0] ?? '', [$csSave, $csYes, $csOff, $csDel]) === array_fill(0, 4, 'replace-html') && array_map(static fn(array $c): string => $csNames($c)[1] ?? '', [$csSave, $csYes, $csOff, $csDel]) === array_fill(0, 4, 'close-window')
    && !in_array('reload', [...$csNames($csSave), ...$csNames($csYes), ...$csNames($csOff), ...$csNames($csDel)], true)
    && $csSave[0]['target'] === \Z77\Core\Http\Response\FetchResponse::rowTarget('contactSections', $cs['nie']) && str_contains($csSaid($csSave), '>nie gefragt<')
    && str_contains($csSaid($csYes), '>ja<') && str_contains($csSaid($csYes), 'Telefon · 15.12.2026 10:00') && str_contains($csSaid($csOff), '>nein<') && str_contains($csSaid($csDel), '>nie gefragt<'),
    json_encode([$csNames($csSave), $csNames($csYes), $csNames($csOff), $csNames($csDel)]));
$csAuth->closed = ['contact'];
$csLower = $csPost('edit', $csNils, (string) $cs['nie'], ['first_name' => 'Nils', 'name' => 'Nie', 'letter_salutation' => '', 'language' => 'de']);
$csAuth->closed = [];
$csOdd   = array_map(static fn(mixed $c): string => $csNames($csPost('edit', $csNils, $c, ['first_name' => 'Nils', 'name' => 'Nie', 'letter_salutation' => '', 'language' => 'de']))[0] ?? '', [null, '0', '-1', 'x', ['1'], '99999999999', '999999999']);
check('CS10 … nothing of a contact for a user who may not open the contact dialog (the window\'s role is the lower one), without a contact in the address, or with one that is none or not there: the window just closes',
    $csNames($csLower)[0] === 'close-window' && $csOdd === array_fill(0, 7, 'close-window'), json_encode([$csNames($csLower), $csOdd]));
$mrReset();
$db->executeStatement("DELETE ca FROM contact_address ca JOIN contact c ON c.id = ca.contact_id WHERE c.email LIKE '%@cs.example'");
$db->executeStatement("DELETE FROM address WHERE email LIKE '%@cs.example'");
$db->executeStatement('DELETE FROM contact WHERE id IN (' . implode(',', [...array_values($cs), $csNeuId]) . ')');
$mrContacts([]);
$wireDi();

// The cost (the plan's measurement): 2000 contacts, half of them with a main address; then 10 000.
$mrCosts = [];
foreach ([2000, 10000] as $mrCount) {
    $mrReset();
    $db->executeStatement("DELETE ca FROM contact_address ca JOIN contact c ON c.id = ca.contact_id WHERE c.email LIKE '%@mr.example'");
    $db->executeStatement("DELETE FROM address WHERE email LIKE '%@mr.example'");
    $db->executeStatement("DELETE FROM contact WHERE email LIKE '%@mr.example'");
    $mrBulk($mrCount, 'm');
    $db->executeStatement("INSERT INTO address (salutation, title, first_name, name, address_row, street, house_no, zip, city, country, email, phone, letter_salutation)"
        . " SELECT 'Frau', '', first_name, last_name, '', '', '', '', '', 'CH', email, '', '' FROM contact WHERE email LIKE 'm%@mr.example' AND id % 2 = 0");
    $db->executeStatement("INSERT INTO contact_address (type_code, title, contact_id, address_id) SELECT 'main', '', c.id, a.id FROM contact c CROSS JOIN address a WHERE c.id % 2 = 0 AND c.email LIKE 'm%@mr.example' AND a.email LIKE 'm%@mr.example' AND a.email = c.email");
    $wireDi();
    $mrRecords = MarketingRecords::create();
    $mrRecords->answer('warm@mr.example');
    $mrCall  = static fn(): array => $mrCost(static fn() => $mrRecords->reconcile());
    $mrCosts[$mrCount] = ['the first call' => $mrCall(), 'nothing changed' => min([$mrCall(), $mrCall(), $mrCall()]), 'records' => (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber')];
    $db->executeStatement("UPDATE contact SET email = 'anders@mr.example' WHERE email = 'm1@mr.example'");
    $db->executeStatement("UPDATE address SET email = 'anders@mr.example' WHERE email = 'm1@mr.example'");
    $mrCosts[$mrCount]['one address changed'] = $mrCall();
    foreach (['the first call', 'nothing changed', 'one address changed'] as $mrWhat) {
        printf("       measured: %d contacts, %s — %d statements (%d writing), %.1f ms\n", $mrCount, $mrWhat, ...$mrCosts[$mrCount][$mrWhat]);
    }
}
$mrSent = static fn(int $count, string $what): array => array_slice($mrCosts[$count][$what], 0, 2);
check('MR17 the cost with 2000 contacts: 4 statements when nothing changed (10 000: 4), 14 for the first call (4 comparisons and 4 INSERTs of 500 rows), 9 when one address changed — never one per contact',
    $mrCosts[2000]['records'] === 2000 && $mrSent(2000, 'the first call') === [14, 4] && $mrSent(2000, 'nothing changed') === [4, 0] && $mrSent(2000, 'one address changed') === [9, 2]
    && $mrCosts[10000]['records'] === 10000 && $mrSent(10000, 'nothing changed') === [4, 0], json_encode($mrCosts));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
