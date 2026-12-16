<?php
/**
 * Newsletter › Newsletter — the list (board «Newsletter · 1», section 1). A STANDARD LIST
 * (listing.md): head and search form are the kernel's partials over
 * {@see \Z77\Module\Newsletter\Ui\NewsletterListing::definition()}, the rows are this template's;
 * no CSS and no JavaScript of its own:
 *
 *   - no section title: the active tab names the list (LIST-TAB-TITLE-001), «Zurücksetzen» and the count;
 *   - every row starts with its state icon, which opens the newsletter as a WINDOW (ADR-047,
 *     `data-window-open`; the href stays for a ctrl-click), then the ⋮ (MENU-001) — a newsletter
 *     being sent has none: nothing to copy or delete while it runs, its window shows the state;
 *   - the status in WORDS (never «Job», «Queue», «Outbox»): Entwurf · Geplant · Wird
 *     versendet 312 / 450 · Versendet 446 with «2 fehlgeschlagen» / «Testversand» · Abgeschlossen;
 *   - «Versand»: when it is due, then when it was sent — empty for a draft and a template;
 *   - «Geändert»: who and when;
 *   - the whole list is a FETCH REGION: tabs, sort, page and search reload only this part;
 *   - «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C4) at the header's
 *     left: `$definition` is the user's chosen one (`ColumnChoice::apply()`), every cell of a
 *     choosable column is wrapped in `$definition->shows('…')`; «Titel» is fixed, the state icon
 *     and ⋮ are leading cells.
 *
 * @var list<\Z77\Module\Newsletter\Entities\Newsletter> $newsletters
 * @var array<int, array<string, int>> $counts  id => recipient state => rows (not for drafts)
 * @var array<string, string> $sourceLabels
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var array<string, string> $views
 * @var \DateTimeImmutable $now
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Ui\SendStatus;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\NewsletterLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$view       = $state->extra('view');
$icons      = [
    'draft'     => ['icon-edit', ''],
    'scheduled' => ['icon-bell', ' be-list__state--generated'],
    'sending'   => ['icon-zap', ' be-list__state--generated'],
    'sent'      => ['icon-check', ' be-list__state--editable'],
    'closed'    => ['icon-check', ''],
];
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="<?= e($views[$view] ?? 'Newsletter') ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="Newsletter"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($newsletters as $newsletter): ?>
                <?php
                $id      = (int) $newsletter->getId();
                $nState  = $newsletter->getState();
                $open    = $actionBase . '/edit?id=' . $id;
                [$glyph, $tone] = $newsletter->isTemplate() ? ['icon-copy', ''] : ($icons[$nState] ?? ['icon-mail', '']);
                $count   = $counts[$id] ?? [];
                $failed  = $count['failed'] ?? 0;
                $word    = SendStatus::listWord($newsletter, $count, $now);
                $sendAt  = SendStatus::sendTime($newsletter);
                ?>
                <div class="be-list__item" data-newsletter-id="<?= $id ?>">
                    <div class="be-list__row">
                        <a class="be-list__cell be-list__state<?= $tone ?>" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" aria-label="Newsletter öffnen" title="<?= e($word) ?> — öffnen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#<?= $glyph ?>"/></svg></a>
                        <span class="be-list__cell"><?php if ($nState !== 'sending'): ?><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — <?= e($newsletter->getTitle()) ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= $id ?>">⋮</button><?php endif; ?></span>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_title')) ?>" data-field="title"><?= e($newsletter->getTitle()) ?></label>
                        <?php if ($definition->shows('f_subject')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_subject')) ?>" data-priority="3" data-field="subject"><?= e($newsletter->getSubject()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_source')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_source')) ?>" data-priority="2" data-field="source"><?= e($sourceLabels[$newsletter->getSourceKey()] ?? $newsletter->getSourceKey()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('status')): ?>
                        <span class="be-list__cell" data-field="state"><?= e($word) ?><?php if ($failed > 0 && $nState !== 'sending'): ?> <span class="badge badge--danger"><?= $failed ?> fehlgeschlagen</span><?php endif; ?><?php if ($newsletter->isTestSend() && in_array($nState, ['sending', 'sent', 'closed'], true)): ?> <span class="badge badge--muted" title="Alle Mails gingen an <?= e($newsletter->getRedirectTo()) ?>">Testversand</span><?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('send')): ?>
                        <span class="be-list__cell" data-field="send"<?php if ($sendAt !== null): ?> title="<?= e(($nState === 'scheduled' ? 'Geplant für ' : 'Versendet am ') . $sendAt->format('d.m.Y H:i')) ?>"<?php endif; ?>><?= $sendAt !== null ? e(SendStatus::timeWord($sendAt)) : '' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('updated')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="2" data-field="updated" title="<?= e($newsletter->getUpdatedBy() . ' · ' . $newsletter->getUpdatedAt()->format('d.m.Y H:i')) ?>"><?= e($newsletter->getUpdatedBy()) ?> · <?= e($newsletter->getUpdatedAt()->format('d.m. H:i')) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($newsletters === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Kein Newsletter gefunden.' : match ($view) {
            'sending'   => 'Kein Newsletter ist geplant oder wird versendet.',
            'sent'      => 'Noch kein Newsletter versendet.',
            'templates' => 'Noch keine Vorlage — im ⋮ eines Newsletters «Als Vorlage speichern».',
            default     => 'Kein Entwurf — mit «+ Wie letzter Newsletter» beginnen.',
        } ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Newsletter',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
