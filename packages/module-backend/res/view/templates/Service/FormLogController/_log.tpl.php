<?php
/**
 * «Protokoll» — the lines of the form log as a STANDARD LIST (listing.md) over
 * {@see \Z77\Module\Backend\Ui\Service\FormLogListing}, read only: no leading cell, no CSS and no
 * JavaScript of its own. The fetch region of the page; the counts and the blocklist above it stay.
 *
 * ⚠️ Address, identity, form and origin come from outside: every value goes through `e()`.
 *
 * @var list<array<string,mixed>> $rows
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Backend\Ui\Service\FormLogListing;

$listUrl = $actionBase . '/list';
?>
<section class="be-list__section" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section-header">
        <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
        <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
        <h2 class="be-list__section-title">Protokoll</h2>
        <span class="be-list__section-badge" title="Einträge"><?= $paging->total ?></span>
    </div>

    <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

    <div class="be-list__frame">
        <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
            <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?php foreach ($rows as $row): ?>
            <?php
            $country       = FormLogListing::country($row);
            $detail        = FormLogListing::detail($row);
            [$word, $tone] = FormLogListing::outcome(FormLogListing::effective($row));
            $form          = FormLogListing::text($row, 'form');
            $ip            = FormLogListing::text($row, 'ip');
            $identity      = FormLogListing::text($row, 'identity');
            $origin        = FormLogListing::text($row, 'origin');
            ?>
            <div class="be-list__item">
                <div class="be-list__row">
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_at')) ?>" data-field="at"><?= e(date('d.m.Y, H:i:s', $row['time'])) ?></label>
                    <?php if ($definition->shows('f_form')): ?>
                    <label class="be-list__cell be-list__cell--muted" for="<?= e($definition->inputId('f_form')) ?>" data-priority="2" data-field="form" title="<?= e($form) ?>"><?= e($form) ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_country')): ?>
                    <label class="be-list__cell<?= $country === null ? ' be-list__cell--muted' : '' ?>" for="<?= e($definition->inputId('f_country')) ?>" data-field="country"><?= $country === null ? e(FormLogListing::UNKNOWN_COUNTRY) : '<strong>' . e($country) . '</strong>' ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_ip')): ?>
                    <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_ip')) ?>" data-priority="3" data-field="ip" title="<?= e($ip) ?>"><?= e($ip) ?></label>
                    <?php endif; ?>
                    <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_outcome')) ?>" data-field="outcome" title="<?= e(FormLogListing::shown($row, 'outcome')) ?>"><span class="badge badge--<?= e($tone) ?>"><?= e($word) ?></span><?php if ($detail !== ''): ?> <span class="be-list__cell--muted"><?= e($detail) ?></span><?php endif; ?></label>
                    <?php if ($definition->shows('f_identity')): ?>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_identity')) ?>" data-priority="2" data-field="identity" title="<?= e($identity) ?>"><?= e($identity) ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_origin')): ?>
                    <label class="be-list__cell be-list__cell--muted" for="<?= e($definition->inputId('f_origin')) ?>" data-priority="3" data-field="origin" title="<?= e($origin) ?>"><?= e($origin) ?></label>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($rows === []): ?>
    <p class="be-list__empty"><?= $state->query() !== '' ? 'Kein Eintrag gefunden.' : 'Noch keine Einträge.' ?></p>
    <?php endif; ?>
    <?= $this->partial('partials/pager', [
        'paging'      => $paging,
        'pageLink'    => static fn(int $p): string => $listUrl . '?' . $state->query(['page' => $p]),
        'unit'        => 'Einträge',
        'regionLinks' => true,
    ], 'Z77\\Shared') ?>
</section>
