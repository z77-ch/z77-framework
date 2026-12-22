<?php
/**
 * Newsletter › Anmeldungen — tab «Offen» (board `AnmeldungListe` 1, owner 2026-12-18). A STANDARD LIST
 * (listing.md): head and search form are the kernel's partials over
 * {@see \Z77\Module\Newsletter\SignUp\Ui\SignUpListing::openDefinition()}, the rows are this template's; no CSS
 * and no JavaScript of its own:
 *
 *   - every row starts with the ⋮ that opens the row's CONTEXT MENU (`data-menu-open`, MENU-001);
 *   - «E-Mail» is a `<label for>` of its search field and fixed; «Anmeldung für» exists only where more than one
 *     thing can be signed up for; every cell of a choosable column stands in `$definition->shows('…')`;
 *   - no section title: the active tab names the list (LIST-TAB-TITLE-001); the card is a region;
 *   - the whole list is a FETCH REGION: sort, page, search and a step in a window reload only it.
 *
 * @var list<array{request: \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest, mails: int, status: string}> $rows
 * @var array<string, string> $titles  hand-over key => title
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Newsletter\SignUp\Ui\SignUpWords;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="Offene Anmeldungen">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="Offene Anmeldungen"><?= e(number_format($paging->total, 0, '.', "'")) ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?php
                $signUp = $row['request'];
                $id     = (string) $signUp->getId();
                $result = SignUpWords::result($signUp, $row['status']);
                $mail   = SignUpWords::mail($signUp, $row['mails']);
                $subject = $titles[$signUp->getHandOverKey()] ?? $signUp->getHandOverKey();
                ?>
                <div class="be-list__item" data-entity="signUpRequest:<?= e($id) ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen: «<?= e($signUp->getEmail()) ?>»" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= e($id) ?>">⋮</button></span>
                        <?php if ($definition->shows('created')): ?>
                        <span class="be-list__cell" data-field="created"><?= e($signUp->getCreatedAt()->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-field="email" title="<?= e($signUp->getEmail()) ?>"><?= e($signUp->getEmail()) ?></label>
                        <?php if (count($titles) > 1 && $definition->shows('subject')): ?>
                        <span class="be-list__cell" data-field="subject" title="<?= e($subject) ?>"><?= e($subject) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('status_word')): ?>
                        <span class="be-list__cell" data-field="status"><span class="<?= e(trim('badge ' . SignUpWords::badge($row['status'], $signUp))) ?>"><?= e(SignUpWords::STATUS[$row['status']]) ?></span></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('mail')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="mail"<?= $mail !== '' ? ' title="' . e($mail) . '"' : '' ?>><?= e($mail) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('confirmed')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="confirmed"><?= e((string) $signUp->getConfirmedAt()?->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('result')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="result"<?= $result !== '' ? ' title="' . e($result) . '"' : '' ?>><?= e($result) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || array_filter($state->extras(), static fn(string $v): bool => $v !== '') !== [] ? 'Keine Anmeldung gefunden.' : 'Keine offenen Anmeldungen.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Anmeldungen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
