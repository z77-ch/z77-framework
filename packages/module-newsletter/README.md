# z77/module-newsletter

The **newsletter** of z77 (step 4 of the mail plan, [ADR-062](https://github.com/z77-ch/z77-framework/blob/main/docs/02-decisions/adr-062-newsletter-module.md)):
newsletters built from blocks in one layout, templates by copy, a recipient list from a source,
sent through the outbox of `z77/module-mailing` by one job, an unsubscribe page, a subscriber list
and a suppression list. No open or click tracking.

Developed in the [z77-ch/z77-framework](https://github.com/z77-ch/z77-framework) monorepo
(`packages/module-newsletter`).

## Status

Built in stages (`docs/03-development/newsletter-bauplan.md`). **Stage 1:** the package, the five
tables with their migration, the four registries and the seam classes a project compiles
against. **Stage 2:** rendering (layout `emails/newsletter`, the six built-in blocks,
`Block\MailRenderContext`), the content check, the preview and the test mail. **Stage 3:** sending —
the freeze at the send click (or a scheduled send's due time), the job `newsletter` (`every:1m`)
that queues each send into the outbox in paced chunks, the pre-send check, close / abort / resume /
re-send / «Adresse sperren», `Newsletters::close()` and `Newsletters::draft()`, the optional source
interface `Source\ChecksParameters`. The public pages and the backend screens follow; until then
`Newsletters::resolveToken()` / `find()` / `recipients()` throw
`LogicException('not built yet: stage 4')`.

Rendering uses the template helpers (`e()`, `raw()`): a CLI script that renders a newsletter
outside `vendor/bin/z77-run` calls `Bootstrap::loadTemplateHelpers()` after `pullUpServices()`
first, like any template mail from the command line.

## The four seams

Each is a key of the module config plus the extension file `App/Config/<key>Config.inc.php` of
any module, merged over all modules — a project registers under its own override path without
copying a framework file.

| Key | Holds | Contract |
|---|---|---|
| `newsletterSources` | key ⇒ class | `Source\RecipientSource` → `iterable<Source\RecipientCandidate>`; built-in `subscribers` |
| `newsletterBlocks` | list of classes | `Block\MailBlock` / `Block\AbstractMailBlock`, `type()` unique |
| `newsletterLinks` | name ⇒ `['path' => '/…/{token}', 'label' => …]` | `Block\MailRenderContext::linkUrl($name)` |
| `newsletterListeners` | list of classes | `NewsletterListener::handle(NewsletterEvent)` |

The service a project calls: `Newsletters::create()` → `resolveToken()`, `find()`, `recipients()`,
`close()`, `draft()` (a new draft from project code, copied from a template or the last newsletter
of the source); a token resolves to a `RecipientAccess` (`mayChange()` = open and not a test). A
source may also implement `Source\ChecksParameters` — its problems block the send.

## Requirements

- PHP ≥ 8.4, `z77/kernel`, `z77/persistence-doctrine`, `z77/module-mailing`, `z77/module-dms`,
  `z77/module-mandator` (all ^2.0) with a database.

## Enabling it in a project

`composer require z77/module-newsletter`, register
`"Z77\\Module\\Newsletter\\": ["override/z77/module/newsletter/src/"]` in the project's
`autoload.psr-4`, `composer install`, then `php vendor/bin/z77-db migrate`.

## Documentation

- Decision: ADR-062; build plan: `docs/03-development/newsletter-bauplan.md`
- Harness: `tests/module-newsletter.php`

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
