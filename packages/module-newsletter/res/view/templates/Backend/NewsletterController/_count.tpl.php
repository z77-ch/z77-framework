<?php
/**
 * The count line of the live list: who gets the mail, who does not and why — «448 Empfänger · 3
 * ausgeschlossen (2 abgemeldet, 1 manuell ausgeschlossen)». Replaced after every «Senden» switch
 * (`replace-html` of `[data-nl-count]`).
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var int $included
 * @var array<string, int> $reasons  excluded reason => candidates
 */
$excluded = array_sum($reasons);
$why      = implode(', ', array_map(static fn(string $reason, int $n): string => $n . ' ' . $reason, array_keys($reasons), $reasons));
?>
<strong data-nl-count="<?= (int) $newsletter->getId() ?>"><?= $included ?> Empfänger<?php if ($excluded > 0): ?> · <?= $excluded ?> ausgeschlossen (<?= e($why) ?>)<?php endif; ?></strong>
