<?php
/**
 * The help sections of the shared address block `_addressFields` — ONE text for every form that
 * renders the block (ui-patterns U4, 2026-12-07). A help template that serves such a form renders
 * this partial where it explains addresses: contact's `list.help` (contact and address dialog),
 * module-order's `edit.help` (the «anpassen» cards, `withLink` false). The keys are the block's
 * `data-help-key`s (`address_<field>`, `address_link_type` / `address_link_title`), the same
 * whatever prefix the form posts (`address_`, `bill_addr_`, `ship_addr_`).
 *
 * Deliberately NOT named `*.help.tpl.php`: the KI-Assistent's index (`HelpKnowledge`) takes every
 * such file as a help topic of its own; this is a part of other helps, indexed with them.
 *
 * @var bool $withLink  the sections of the link fields (Adresstyp, Bezeichnung) too (default true)
 */
$withLink = $withLink ?? true;
?>
<?php if ($withLink): ?>
<section data-help-field="address_link_type">
<h4>Adresstyp</h4>
<p>Wozu die Adresse dient. Ein Beleg nimmt die Rechnungsadresse, sonst die Hauptadresse; eine andere Adresse (z.B. die Lieferadresse) wählt man im Beleg. Ein Newsletter geht an die Adresse vom Typ «Newsletter», sonst an die Hauptadresse. Die Typen stehen unter Stammdaten › Kontakte › Adresstypen.</p>
</section>
<section data-help-field="address_link_title">
<h4>Bezeichnung</h4>
<p>Unterscheidet zwei Adressen gleichen Typs, z.B. zwei Lieferadressen «Lager Ost» und «Lager West». Freiwillig; die Kontaktliste zeigt sie neben dem Typ.</p>
</section>
<?php endif; ?>
<section data-help-field="address_name">
<h4>Name</h4>
<p>Der Nachname einer Person oder der Name der Firma, so wie er in der Adresse steht. Pflicht, wie <strong>Strasse</strong>, <strong>PLZ</strong>, <strong>Ort</strong> und <strong>Land</strong>.</p>
</section>
<section data-help-field="address_letter_salutation">
<h4>Briefanrede</h4>
<p>Wie ein E-Mail an diese Adresse grüsst, z.B. «Sehr geehrter Herr Meier» oder «Liebe Anna».</p>
<p>Leer: «Guten Tag» mit Anrede und Name («Guten Tag Herr Meier»), ohne Name nur «Guten Tag».</p>
</section>
<section data-help-field="address_address_row">
<h4>Adresszusatz</h4>
<p>Eine Zeile zwischen Name und Strasse, z.B. eine Abteilung oder «c/o».</p>
</section>
<section data-help-field="address_zip">
<h4>PLZ</h4>
<p>In der Schweiz vierstellig.</p>
</section>
<section data-help-field="address_country">
<h4>Land</h4>
<p>Das Land als Kürzel mit zwei Buchstaben: CH, DE, AT, FR, IT …</p>
</section>
<section data-help-field="address_email">
<h4>E-Mail und Telefon</h4>
<p>Die der Adresse, nicht die des Kontakts. An diese E-Mail-Adresse gehen die Belege (Offerte, Rechnung …), wenn die Adresse im Beleg die Rechnungsadresse ist.</p>
</section>
