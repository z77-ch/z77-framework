<?php
/**
 * The count line of the live list: who gets the mail, who does not and why — «448 Empfänger · 3
 * ausgeschlossen (2 abgemeldet, 1 manuell ausgeschlossen)». Replaced after every «Senden» checkbox
 * (`replace-html` of `[data-nl-count]`) and with the whole list after «Alle auswählen» (`exclude-all`).
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var string $key  the window's DOM key (the id, or `new-<hex>` for a new window)
 * @var int $included
 * @var array<string, int> $reasons  excluded reason => candidates
 */
$excluded = array_sum($reasons);
$why      = implode(', ', array_map(static fn(string $reason, int $n): string => $n . ' ' . $reason, array_keys($reasons), $reasons));
?>
<strong data-nl-count="<?= e((string) ($key ?? (int) $newsletter->getId())) ?>"><?= $included ?> Empfänger<?php if ($excluded > 0): ?> · <?= $excluded ?> ausgeschlossen (<?= e($why) ?>)<?php endif; ?></strong>
