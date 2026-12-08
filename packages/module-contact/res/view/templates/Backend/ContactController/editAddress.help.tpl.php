<?php
/**
 * Help of the address window (ADR-048; ui-patterns K3) — attached by the trait's
 * `renderAddressForm()`, so the window's «i» and F1 in its fields open it. A window has no
 * fallback to the page's help (core.js `help`), therefore this window carries its own: a short
 * general part and the shared `address_*` field sections of `_addressFieldsHelp` (the ONE text,
 * also rendered by `list.help` and module-order's window help). Static text.
 */
?>
<h3>Adresse</h3>
<p>Eine Adresse des Kontakts, so wie sie auf einen Brief oder einen Beleg kommt. Die Felder stehen in drei Gruppen: <strong>Empfänger</strong> (wer die Post bekommt), <strong>Anschrift</strong> (wohin) und <strong>Erreichbar unter</strong> (E-Mail und Telefon dieser Adresse). Eine Firma steht in <strong>Name</strong>.</p>
<p><strong>Speichern</strong> übernimmt die Adresse in die Karten des Kontakt-Dialogs; was im Dialog schon eingetippt ist, bleibt stehen. Eine geänderte Adresse gilt für neue Belege — Belege, die sie schon verwenden, behalten ihre Kopie. <strong>Entfernen …</strong> fragt zuerst nach; auch dann behalten bestehende Belege ihre Kopie.</p>
<?= raw($this->partial('Backend/ContactController/_addressFieldsHelp', [], 'Z77\\Module\\Contact')) ?>
