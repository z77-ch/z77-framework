<?php
/**
 * Help for Stammdaten › Kontakte › Adresstypen (ADR-048, HELP-003) — attached by `listAction()`
 * with `toolbar: true`. The type dialog is a modal popup without help of its own — its «?» and F1
 * open this one above it (ui-patterns U2), so its field is a section here (U4). The section «code»
 * says what the code is — the dialog asks for none (K7, owner 2026-12-08). Static text.
 */
?>
<h3>Adresstypen</h3>
<p>Welche Arten von Adressen ein Kontakt haben kann — Hauptadresse, Rechnungsadresse, Lieferadresse, Newsletter …: Adresstyp anlegen, umbenennen oder deaktivieren.</p>
<p>Ein Beleg sucht sich die Adresse über ihren Typ: die Rechnung nimmt die <strong>Rechnungsadresse</strong>, sonst die <strong>Hauptadresse</strong>. Die Spalte <strong>Adressen</strong> sagt, wie viele Adressen den Typ verwenden.</p>
<ul>
    <li><strong>+ Adresstyp</strong> legt einen neuen Typ an, der <strong>Stift</strong> in einer Zeile öffnet einen bestehenden.</li>
    <li><strong>Aktiv</strong> — ein deaktivierter Typ wird für neue Adressen nicht mehr angeboten; bestehende Adressen behalten ihn. Gelöscht wird ein Typ nie.</li>
    <li><strong>Aktive ▾</strong> oben zeigt die aktiven Typen; <strong>Inaktive</strong> die deaktivierten, <strong>Alle</strong> beide. Gesucht wird in der Spalte: ein Klick in eine Bezeichnung oder die Lupe im Spaltenkopf. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf.</li>
</ul>
<p>Ein Newsletter an Kontakte geht an die Adresse vom Typ «Newsletter», sonst an die Hauptadresse. Ein neuer Typ aus einer späteren Version kommt nicht von selbst in eine bestehende Installation: fehlt «Newsletter», ihn mit <strong>+ Adresstyp</strong> und genau dieser Bezeichnung anlegen — daraus wird der Code <code>newsletter</code>.</p>
<section data-help-field="code">
<h4>Code</h4>
<p>Jeder Typ hat einen Code, mit dem die Adressen und die Programme ihn finden. Er wird beim Anlegen aus der Bezeichnung gemacht — «Lager Ost» ergibt <code>lager-ost</code>, «Büro» <code>buero</code>; ist er schon vergeben, kommt <code>-2</code>, <code>-3</code> … dazu. <strong>Nach dem Anlegen bleibt er fix</strong>, auch wenn die Bezeichnung ändert. Drei Codes haben eine feste Bedeutung: <code>main</code> (Hauptadresse), <code>invoice</code> (Rechnungsadresse) und <code>newsletter</code> (Newsletter).</p>
</section>
<section data-help-field="label">
<h4>Bezeichnung</h4>
<p>Was die Auswahl und die Kontaktliste zeigen, z.B. «Lieferadresse»; jederzeit änderbar — der Code bleibt.</p>
</section>
