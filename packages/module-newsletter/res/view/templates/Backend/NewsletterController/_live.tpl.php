<?php
/**
 * The LIVE LIST of a draft (tab «Empfänger», board «Newsletter · 1» section 3) — a standard list in
 * the window, inside the tab's fetch region (`_recipients`; search, sort, page and «Aktualisieren»
 * reload the region from `recipients?id=` — with the form's values in `$keep` when they are not
 * saved, F-22). Computed when the window opens and whenever the fields change: the source asked
 * now, the Sperrliste and the manual exclusions applied — no «Empfänger berechnen»; the send
 * computes again and freezes.
 *
 *   - the COUNT LINE first (`_count`): who gets the mail, who does not and why, «Stand 10:42 ·
 *     Aktualisieren»; an empty list says so quietly (the send dialog blocks it);
 *   - a REFUSAL in place of the list: the schema's errors, an unknown source or the source's own
 *     `ChecksParameters` problems — the combination cannot be read, nothing to list;
 *   - «Senden» per row: the shared SELECTION checkbox in the first leading cell (table rule 5a —
 *     owner 2026-12-09: who receives is a selection for the send, not an on/off property; a switch
 *     until then), saved at once by its click (`data-fetch-toggle` → `exclude`): unticked = excluded
 *     by hand, kept by e-mail + reference, so it stays after every refresh. The rows join the
 *     window's own empty selection form by `form=` (no name — the region's «follow» ignores them);
 *     a locked candidate (unsubscribed, blocked, the source's own reason, the Art —
 *     `NewsletterListing::isSelectable()`) is disabled, the reason its title and in «Hinweis»;
 *   - «Alle auswählen» in the head (`Column::checkAll()`, `partials/listHead` with `checkAll`):
 *     ONE POST to `exclude-all` with the list's search, sort and page — the server ticks / unticks
 *     every selectable candidate of the searched list, all pages, and answers with this list again.
 *     It says all / none / some for the whole list (`more`: the selectable rows of the other pages).
 *     While the fields above are NOT saved (`$changed`) every checkbox and «Alle auswählen» are
 *     disabled: the list is a preview, «Speichern» first; so are they all in a NEW window (`$isNew` —
 *     no newsletter to keep an exclusion yet, «Erst nach dem ersten Speichern»);
 *   - one column per placeholder the source provides; an empty one is a quiet hint here (the
 *     warning comes in the send dialog);
 *   - the excluded stand at the end.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var list<\Z77\Module\Newsletter\Source\RecipientCandidate> $candidates
 * @var list<string> $problems
 * @var int $included
 * @var array<string, int> $reasons
 * @var list<string> $placeholders
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var list<array{index: int, candidate: \Z77\Module\Newsletter\Source\RecipientCandidate}> $rows
 * @var array{0: int, 1: int} $more  the selectable candidates on the OTHER pages: [ticked, not ticked]
 * @var bool   $changed  the list is for unsaved fields — the checkboxes wait for «Speichern»
 * @var array<string, string> $keep  the form's values the list's links carry (flat query keys)
 * @var string $key    the window's DOM key (the id, or `new-<hex>`)
 * @var array<string, string> $query the newsletter as the list's links name it (`id=`, or a new window's key and build)
 * @var bool   $isNew  not written yet — no checkbox can write
 * @var \DateTimeImmutable $at
 * @var string $actionBase
 */
$id      = (int) $newsletter->getId();
$key     = (string) ($key ?? $id);
$isNew   = !empty($isNew);
$listUrl = $actionBase . '/recipients';
$keep    = ($query ?? ['id' => (string) $id]) + ($keep ?? []);
$changed = !empty($changed);
$link    = static fn(array $changes = []): string => $listUrl . '?' . ltrim(http_build_query($keep) . '&' . $state->query($changes), '&');
$waits   = $isNew ? 'Erst nach dem ersten Speichern' : ($changed ? 'Erst nach «Speichern»' : null);
$select  = \Z77\Module\Newsletter\Ui\NewsletterListing::selectionForm($key);
// «Alle auswählen»: ONE POST over the searched list (all pages) — the list's search, sort and page ride along.
$checkAll = $waits !== null ? ['disabled' => true, 'title' => $waits] : [
    'post'  => rtrim($actionBase . '/exclude-all?' . http_build_query(['id' => $id]) . '&' . $state->query(['page' => $state->page]), '&'),
    'more'  => $more ?? [0, 0],
    'title' => 'Alle auswählen (alle Seiten)',
];
?>
<div class="be-list__section" data-nl-live="<?= e($key) ?>">
    <?php if ($problems !== []): ?>
    <div class="be-list__section-header">
        <small class="be-list__cell--muted">Stand <?= e($at->format('H:i')) ?> · <a data-fetch-region-link href="<?= e($link()) ?>">Aktualisieren</a></small>
    </div>
    <div class="be-modal__alert" role="status" data-nl-list-problems>
        <?php foreach ($problems as $problem): ?><div><?= e($problem) ?></div><?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="be-list__section-header">
        <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>
        <?= $this->partial(\Z77\Module\Newsletter\Ui\NewsletterLayout::TPL . '/_count', [
            'newsletter' => $newsletter,
            'key'        => $key,
            'included'   => $included,
            'reasons'    => $reasons,
        ], \Z77\Module\Newsletter\Ui\NewsletterLayout::NS) ?>
        <small class="be-list__cell--muted">Stand <?= e($at->format('H:i')) ?> · <a data-fetch-region-link href="<?= e($link()) ?>">Aktualisieren</a></small>
    </div>

    <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>
    <form id="<?= e($select) ?>" hidden></form>

    <div class="be-list__frame">
        <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
            <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'keep' => $keep, 'checkAll' => $checkAll], 'Z77\\Shared') ?>
            <?php foreach ($rows as $row): $c = $row['candidate']; ?>
            <?php
            $final  = !\Z77\Module\Newsletter\Ui\NewsletterListing::isSelectable($c);
            $locked = $waits !== null || $final;
            $toggle = $actionBase . '/exclude?' . http_build_query(['id' => $id, 'e' => $c->email, 'r' => $c->reference]);
            $why    = $waits ?? ($final ? (string) $c->excludedReason : ($c->excludedReason === null ? 'Bekommt die Mail — abwählen schliesst aus' : 'Ausgeschlossen — auswählen nimmt wieder auf'));
            ?>
            <div class="be-list__item" data-nl-candidate="<?= (int) $row['index'] ?>">
                <div class="be-list__row">
                    <span class="be-list__cell"><label class="be-choice" title="<?= e($why) ?>"><input type="checkbox" class="be-choice__input" form="<?= e($select) ?>" data-help-key="live" aria-label="Senden an <?= e($c->email) ?>"<?= $c->excludedReason === null ? ' checked' : '' ?><?= $locked ? ' disabled' : ' data-fetch-toggle="' . e($toggle) . '"' ?>></label></span>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>"><?= e($c->name) ?></label>
                    <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_email')) ?>"><?= e($c->email) ?></label>
                    <span class="be-list__cell" data-priority="3"><?= e($c->language) ?></span>
                    <?php foreach ($placeholders as $name): ?>
                    <span class="be-list__cell" data-priority="3"><?= e((string) ($c->values[$name] ?? '')) ?></span>
                    <?php endforeach; ?>
                    <span class="be-list__cell be-list__cell--muted" data-priority="2"><?php
                        $empty = array_values(array_filter($placeholders, static fn(string $n): bool => trim((string) ($c->values[$n] ?? '')) === ''));
                        echo e($c->excludedReason ?? ($empty !== [] ? '{' . implode('}, {', $empty) . '} leer' : ''));
                    ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($rows === []): ?>
    <p class="be-list__empty"><?= $state->isActive() ? 'Kein Empfänger gefunden.' : 'Die Quelle liefert keine Empfänger.' ?></p>
    <?php endif; ?>
    <?= $this->partial('partials/pager', [
        'paging'      => $paging,
        'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
        'unit'        => 'Empfänger',
        'regionLinks' => true,
    ], 'Z77\\Shared') ?>
    <?php endif; ?>
</div>
