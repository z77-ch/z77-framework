<?php
/**
 * Help for the debtor master data «Debitoren» under Stammdaten (ADR-048, HELP-003) — attached by
 * `listAction()` with `toolbar: true`, opened with «Hilfe» at the right end of the toolbar. The
 * list, the switch, the dialog «Debitor bearbeiten» (a modal: its fields are explained here, one
 * section per field name) and the account settings above the list. Static text.
 */
?>
<h3>Debitoren — Stammdaten</h3>
<p>Die Kunden als Debitoren: welche Zahlungskonditionen, welcher Preismodus und welcher Betreffname für neue Rechnungen gelten, eine Mahnsperre setzen, einen Debitor deaktivieren — und ob die Konten der Debitorenbuchhaltung stimmen.</p>
<p>Die Liste zeigt die <strong>Debitoren</strong> mit Kundennummer (Kd-Nr.), Zahlungskonditionen und allenfalls der Mahnsperre («gesperrt»). Über den Filter «Kontakte» erscheinen auch die Kontakte ohne Debitor («kein Debitor»). <strong>Debitor wird ein Kontakt</strong> im Kontakt selbst (Kontakte › Kontakte, Kontakt bearbeiten, Abschnitt «Rollen», Schalter «Debitor») oder beim ersten Rechnungsentwurf («Debitor anlegen») — dabei bekommt er die nächste <strong>Kundennummer</strong> und die als «Standard» markierten Zahlungskonditionen. Adresse, Sprache und E-Mail stehen beim Kontakt.</p>
<ul>
    <li><strong>Schalter</strong> — aktiv: wird für neue Rechnungen und Aufträge angeboten und gemahnt. Inaktiv: bleibt an bestehenden Belegen, wird nicht gemahnt. Gelöscht wird ein Debitor mit Belegen nie; ohne Belege entfernt ihn der Kontakt (Rolle «Debitor» aus).</li>
    <li><strong>Stift</strong> — <strong>Debitor bearbeiten</strong>: Zahlungskonditionen, Preise, Betreffname, Mahnsperre. Eine Änderung gilt für neue Belege (ein Entwurf mit «wie beim Debitor» beim nächsten Speichern); fakturierte Rechnungen behalten ihre Konditionen.</li>
    <li><strong>Suchen</strong> — ein Klick in eine Spalte der Liste öffnet die Suche dieser Spalte: Name (auch ein Teil davon), Kd-Nr. (die ganze Nummer), Ort (der Ortsname ohne PLZ, in allen Adressen des Kontakts), E-Mail, Zahlungskonditionen. Mehrere Suchen grenzen zusammen ein. Ein Klick auf einen Spaltentitel sortiert; nach «Mahnsperre» sortiert stehen die gesperrten Debitoren zuoberst. «Zurücksetzen» hebt Suche und Sortierung auf.</li>
    <li><strong>Spalten</strong> — bestimmt, welche Spalten du siehst; die Wahl gilt nur für dich.</li>
</ul>
<p><strong>Filter oben</strong>: «Status» zeigt alle, nur aktive oder nur inaktive. Inaktiv heisst: der Debitor oder der Kontakt selbst ist ausgeschaltet — für neue Rechnungen wird er nicht mehr angeboten. «Kontakte» zeigt nur Debitoren (so öffnet die Liste), nur Kontakte ohne Debitor oder alle.</p>
<p><strong>Konteneinstellungen</strong> oben: die Konten, auf die Forderungen, Skonto, Verlust, Gebühren des Zahlungsverkehrs, Rundung und Mahngebühren gebucht werden, je mit «ok» oder «prüfen» und dem Grund. Geändert werden sie beim Mandanten (Stammdaten › Firma › Mandant, Reiter «Konten»), nicht hier.</p>

<section data-help-field="contact">
<h3>Kontakt</h3>
<p>Der Kontakt, zu dem der Debitor gehört; hier nicht änderbar. Die <strong>Sprache der Belege</strong> steht am Kontakt, nicht am Debitor (Kontakte › Kontakte, Kontakt bearbeiten); die Liste zeigt sie neben dem Namen.</p>
</section>

<section data-help-field="customer_number">
<h3>Kundennummer</h3>
<p>Fortlaufend aus dem Nummernkreis vergeben, wenn der Kontakt Debitor wird, und nie geändert: sie steht in der QR-Referenz jeder Rechnung.</p>
</section>

<section data-help-field="payment_terms_code">
<h3>Zahlungskonditionen</h3>
<p>Zahlungsfrist und Skonto, mit denen jede neue Rechnung dieses Kunden beginnt («wie beim Debitor»); in der Rechnung für das eine Dokument änderbar. Angeboten werden die aktiven Konditionen (Stammdaten › Auftragswesen › Zahlungskonditionen).</p>
</section>

<section data-help-field="price_mode">
<h3>Preise netto / brutto</h3>
<p>Ob die Preise in neuen Aufträgen und Rechnungen dieses Kunden ohne MWST (netto) oder mit MWST (brutto) erfasst werden — z.B. brutto für Privatkunden. Im Beleg änderbar.</p>
</section>

<section data-help-field="default_subject_label">
<h3>Betreffname</h3>
<p>Das Wort vor dem Betreff jedes neuen Belegs, z.B. «Projekt» oder «Ihre Bestellnummer» (höchstens 80 Zeichen). Leer = die Vorgabe beim Mandanten (Stammdaten › Firma › Mandant, Reiter «Belege»); sie steht grau im Feld.</p>
</section>

<section data-help-field="dunning_block">
<h3>Mahnsperre</h3>
<p>Eingeschaltet erfasst kein Mahnlauf diesen Debitor: seine Rechnungen erscheinen nie in den fälligen Mahnungen, z.B. bei einer Abmachung oder einem Streitfall. Die offenen Posten zeigen sie weiter.</p>
</section>
