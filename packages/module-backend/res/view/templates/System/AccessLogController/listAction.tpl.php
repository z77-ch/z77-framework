<?php
/**
 * «Anmeldeprotokoll» — who signed in, who was refused, whose access changed (access-log.md). A
 * STANDARD LIST (listing.md) over {@see \Z77\Module\Backend\Ui\System\AccessLogListing}, read only:
 * no leading cell, no CSS and no JavaScript of its own. The order is fixed, newest first.
 *
 * ⚠️ Address, device and detail come from outside: every value goes through `e()`.
 *
 * @var list<array<string, mixed>> $rows   the lines of this page
 * @var bool $cut                          older lines exist that are not in this list
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var callable(array<string, mixed>): string $user
 * @var callable(array<string, mixed>): string $detail
 */
use Z77\Module\Backend\Ui\System\AccessLogListing;

$listUrl = '/backend/system/access-log/list';
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">Anmeldeprotokoll</h2>
            <span class="be-list__section-badge" title="Einträge"><?= $paging->total ?></span>
        </div>
        <p class="be-list__section-hint">Einträge werden nach 12 Monaten gelöscht.<?= $cut ? ' Die Liste zeigt nur die neuesten; ältere stehen im Ordner <code>logs</code> auf dem Server.' : '' ?></p>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'sortable' => false], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?php
                $event = AccessLogListing::event($row);
                $who   = $user($row);
                $info  = $detail($row);
                $ip    = (string) ($row['ip'] ?? '');
                ?>
                <div class="be-list__item">
                    <div class="be-list__row">
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_at')) ?>" data-field="at" title="<?= e(date('d.m.Y H:i:s', $row['time'])) ?>"><?= e(date('d.m.Y H:i', $row['time'])) ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_event')) ?>" data-field="event" title="<?= e($event) ?>"><?php if (AccessLogListing::isRefused($row)): ?><span class="badge badge--danger"><?= e($event) ?></span><?php else: ?><?= e($event) ?><?php endif; ?></label>
                        <?php if ($definition->shows('f_user')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_user')) ?>" data-field="user" title="<?= e($who) ?>"><?= e($who) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('area')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="realm"><?= e(AccessLogListing::realm($row)) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_ip')): ?>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_ip')) ?>" data-priority="2" data-field="ip" title="<?= e($ip) ?>"><?= e($ip) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_device')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_device')) ?>" data-priority="3" data-field="device"><?= e((string) ($row['device'] ?? '')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_detail')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_detail')) ?>" data-priority="3" data-field="detail" title="<?= e($info) ?>"><?= e($info) ?></label>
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
    </div>
</div>
