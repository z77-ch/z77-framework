<?php
/**
 * Help for Kontakte (ADR-048, HELP-003) — attached by `listAction()` with `toolbar: true`, so
 * «Hilfe» stands at the right end of the toolbar. The contact dialog has no help of its own; its
 * «?» and F1 open THIS help above the dialog (ui-patterns U2). The address WINDOW above the dialog
 * (ui-patterns K3) carries its own, `editAddress.help` — a window does not fall back to this one.
 * This help explains the list, the contact dialog — one `data-help-field`
 * section per field that needs a word (ui-patterns U4: the dialogs carry labels only) —, the sections
 * other modules add (`contactSections`, the section `sections`; «Marketing» is the user's word for the
 * example, no module is named in code), the addresses (the shared sections of
 * `_addressFieldsHelp`, also rendered by module-order's window help) and the roles another
 * module registers (`contactRoles`) — generically: contact knows no module (contact.md rules),
 * so no role is named here; the debtor role is explained by module-order's
 * `Backend/Guide/newCustomer.help`, the creditor role by module-creditor's
 * `Backend/Guide/creditorWorkflow.help`. The section `groups` explains the dialog's collapsed
 * «Gruppen» (ui-patterns K4); the group tree itself has its own help (`ContactGroupController/list.help`).
 * One paragraph names «Spalten» (the user's own columns, table rule 7 — list-columns-bauplan C4); the
 * chooser itself is explained once in `Backend/Guide/lists.help`. The next names the two columns
 * off by default (owner 2026-12-09): «Gruppen» and the contributed ones («Kd-Nr.» as the
 * example — the column exists only with module-debtor). The section `delete` explains «Löschen …» of
 * the dialog (owner 2026-12-09): when a contact can be deleted, why it is refused, what goes with it
 * and what stays — the document kinds named as the user's words, no module named in code. Static text.
 */
?>
<h3>Kontakte</h3>
<p>Kunden, Geschäftspartner und Personen erfassen: Kontakt anlegen, Adresse hinzufügen oder ändern, Briefanrede für E-Mails festlegen, eine Rolle festlegen, Kontakt deaktivieren, Kontakt ohne Belege löschen, Kontakt suchen.</p>
<p>Ein <strong>Kontakt</strong> ist eine Person oder eine Organisation mit beliebig vielen <strong>Adressen</strong>, jede mit einem Typ (Hauptadresse, Rechnungsadresse, Lieferadresse …). Es gibt keinen eigenen «Kunden» neben dem Kontakt: ein Beleg nimmt sich die Adresse, die er braucht, und speichert davon eine <strong>Kopie</strong> — eine spätere Änderung am Kontakt ändert keinen bestehenden Beleg.</p>

<h4>Liste</h4>
<p><strong>+ Kontakt</strong> öffnet «Kontakt anlegen». Die Liste zeigt je Kontakt <strong>Name</strong> (bei einer Organisation daneben die Kontaktperson, bei einer Person die Firma), <strong>Ort</strong> (PLZ und Ort der Hauptadresse), <strong>E-Mail</strong> und <strong>Telefon</strong> — nach Name sortiert, 50 pro Seite. Gesucht wird in der Spalte: ein Klick in eine Zelle öffnet die Suche dieser Spalte. <strong>Ort</strong> sucht in Ort und PLZ der Hauptadresse — «Basel» findet, wer in Basel wohnt. Ein Klick auf <strong>Name</strong> kehrt die Sortierung um. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf, die Filter bleiben. Neu angelegte Kontakte stehen zuerst oben, an ihrem Platz nach dem nächsten Laden.</p>
<p>Oben die Filter: <strong>Aktive ▾</strong> zeigt die aktiven Kontakte (Vorgabe), <strong>Inaktive</strong> die deaktivierten, <strong>Alle</strong> beide — unter «Alle» ist ein deaktivierter Kontakt grau und durchgestrichen. <strong>Rolle ▾</strong> zeigt nur die Kontakte mit einer Rolle (z.B. Debitor) oder <strong>ohne Rolle</strong>; welche Rollen es gibt, hängt von der Installation ab. <strong>Gruppe ▾</strong> zeigt die Kontakte einer Kontaktgruppe <strong>samt ihren Untergruppen</strong> — wählbar Ebene für Ebene oder über die Suche im Filter; den Filter gibt es, sobald unter Stammdaten › Kontakte › Kontaktgruppen eine Gruppe besteht. Die Filter wirken zusammen, auch mit einer Spaltensuche. <strong>×</strong> neben einem Filter stellt ihn zurück.</p>
<p>Der Schalter <strong>Aktiv</strong> deaktiviert einen Kontakt: er wird für neue Belege nicht mehr angeboten, bestehende Aufträge und Rechnungen behalten ihn. Unter «Aktive» bleibt die Zeile bis zum nächsten Laden stehen. Löschen lässt sich nur ein Kontakt ohne Belege (unten, «Kontakt löschen»).</p>
<p>Der <strong>Stift</strong> am Anfang der Zeile öffnet den Kontakt-Dialog — darin stehen alle Angaben des Kontakts, auch seine Adressen.</p>
<p><strong>Spalten</strong> links im Kopf der Liste: du wählst selbst, welche Spalten du siehst — z.B. <strong>Telefon</strong> weg. <strong>Name</strong> bleibt immer, ebenso Schalter und Stift am Zeilenanfang. Mehr dazu in der Hilfe «Listen bedienen».</p>
<p>Zwei Spalten sind zuerst aus und lassen sich unter «Spalten» einschalten. <strong>Gruppen</strong> zeigt die Kontaktgruppen, in denen der Kontakt direkt ist, mit ihrem Kürzel (eine Gruppe ohne Kürzel mit ihrem gekürzten Namen); fährst du darüber, erscheint der ganze Pfad. Gesucht wird darin nach dem <strong>Kürzel</strong>, bei einer Gruppe ohne Kürzel nach ihrem Namen. Andere Bereiche können eine Spalte beitragen — z.B. <strong>Kd-Nr.</strong>, die Kundennummer eines Debitors (leer bei einem Kontakt, der kein Debitor ist); welche es gibt, hängt von der Installation ab.</p>

<h4>Kontakt anlegen und bearbeiten</h4>
<p>Der Dialog zeigt links die Angaben des Kontakts und seine <strong>Adressen</strong>, rechts seine <strong>Rollen</strong>, seine <strong>Gruppen</strong> und, wenn die Installation den Newsletter hat, den Abschnitt <strong>Marketing</strong>. Alles darin, auch Rollen und Gruppen, gilt erst mit <strong>Speichern</strong>; das <strong>×</strong> oben rechts (oder Esc) schliesst den Dialog und ändert nichts. Nur die Adressen und der Marketing-Datensatz nicht: sie haben ihr eigenes Fenster und werden dort gespeichert (unten).</p>
<p><strong>Erste Adresse</strong> (nur beim Anlegen) ist freiwillig: leer lassen für einen Kontakt ohne Adresse; ist ein Feld ausgefüllt, wird die ganze Adresse geprüft. Weitere Adressen kommen nach dem Anlegen dazu, im Dialog des Kontakts.</p>
<section data-help-field="kind">
<h4>Art</h4>
<p>Person oder Organisation. Eine Organisation braucht die <strong>Firma</strong>, eine Person den <strong>Namen</strong>; das andere ist freiwillig (z.B. die Kontaktperson einer Firma).</p>
</section>
<section data-help-field="company">
<h4>Firma</h4>
<p>Pflicht bei einer Organisation. Bei einer Person freiwillig, z.B. ihr Arbeitgeber.</p>
</section>
<section data-help-field="last_name">
<h4>Name</h4>
<p>Der Nachname — Pflicht bei einer Person. Bei einer Organisation freiwillig: mit <strong>Vorname</strong> die Kontaktperson.</p>
</section>
<section data-help-field="language">
<h4>Sprache</h4>
<p>In dieser Sprache gehen Belege und E-Mails an den Kontakt.</p>
</section>
<section data-help-field="email">
<h4>E-Mail und Telefon</h4>
<p>Die des Kontakts selbst (Suche, Übersicht). Belege gehen an die E-Mail-Adresse der Rechnungsadresse, nicht an diese.</p>
</section>

<section data-help-field="sections">
<h4>Marketing</h4>
<p>Den Abschnitt gibt es, wenn die Installation den Newsletter hat, und nur bei einem gespeicherten Kontakt. Er zeigt, ob die Person Werbung will: <strong>ja</strong>, <strong>nein</strong> oder <strong>nie gefragt</strong>, darunter, wo und wann sie geantwortet hat. Steht <strong>unzustellbar</strong> daneben, bekommt die Adresse keinen Newsletter.</p>
<p>Die Antwort gehört zur E-Mail-Adresse, nicht zum Kontakt. Es gilt die Adresse vom Typ «Newsletter», sonst die Hauptadresse, sonst die E-Mail des Kontakts; welche es ist, steht oben auf der Karte. Haben mehrere Kontakte dieselbe Adresse, gilt eine Antwort für alle: «Gilt auch für: …» nennt die anderen aktiven.</p>
<p><strong>Bearbeiten</strong> öffnet den Marketing-Datensatz in einem Fenster über dem Dialog, dort wird auch eine Einwilligung erfasst. Was du dort speicherst, bleibt gespeichert, auch wenn du den Kontakt danach mit dem × schliesst; was im Dialog schon eingetippt ist, bleibt stehen.</p>
<p><strong>Neue E-Mail-Adresse:</strong> Nach dem Speichern zeigt der Abschnitt den Datensatz der neuen Adresse, meistens «nie gefragt». Ein Ja oder Nein geht nicht mit. Es bleibt bei der alten Adresse, und mit einem Ja bekommt sie weiter Werbung, bis du sie unter Newsletter › Marketing-Datensätze abmeldest oder löschst.</p>
<p>«Keine E-Mail-Adresse.» heisst: Der Kontakt bekommt keinen Newsletter. «Kein Marketing-Datensatz.» steht bei einem deaktivierten Kontakt, der nie geantwortet hat; aktivierst du ihn, ist der Datensatz wieder da. Hat ein deaktivierter Kontakt ja gesagt, bekommt er weiter Werbung, bis du ihn abmeldest.</p>
</section>

<h4>Adressen</h4>
<p>Im Kontakt-Dialog steht jede Adresse als Karte, so wie sie auf einem Brief steht, oben ihr Typ. <strong>Bearbeiten</strong> auf der Karte und <strong>+ Adresse</strong> öffnen die Adresse in einem Fenster über dem Dialog; <strong>Speichern</strong> dort ändert die Karte sofort, was im Dialog schon eingetippt ist, bleibt stehen. Das Fenster hat eine eigene Hilfe zu den Feldern.</p>
<p>Eine geänderte Adresse gilt für neue Belege; Belege, die sie schon verwenden, behalten ihre Kopie. <strong>Entfernen …</strong> im Adressfenster fragt zuerst nach und nimmt die Adresse dann vom Kontakt weg, ebenfalls ohne Folgen für bestehende Belege.</p>
<?= raw($this->partial('Backend/ContactController/_addressFieldsHelp', [], 'Z77\\Module\\Contact')) ?>

<section data-help-field="roles">
<h4>Rollen</h4>
<p>Der Abschnitt <strong>Rollen</strong> im Kontakt-Dialog zeigt, was der Kontakt für andere Bereiche ist — z.B. <strong>Debitor</strong> (ein Kunde, dem du Rechnungen stellst) oder <strong>Kreditor</strong> (wer dir etwas auf Kredit gibt — liefert, leistet oder vorschiesst — und dessen Rechnungen du bezahlst; nicht nur ein Lieferant) —, je Rolle ein Schalter; welche Rollen es gibt, hängt von der Installation ab, ohne Rolle fehlt der Abschnitt. Neben einer eingeschalteten Rolle stehen ihre wichtigsten Angaben, der Link öffnet ihre eigenen Einstellungen (er ersetzt den Dialog — vorher speichern).</p>
<p>Ein Schalter wirkt wie jedes Feld erst mit <strong>Speichern</strong>, beim Anlegen wie beim Bearbeiten. Löscht das Ausschalten etwas, fragt der Dialog beim Speichern nach und speichert noch nichts: <strong>Ja, … entfernen</strong> ankreuzen und nochmals speichern. Lehnt eine Rolle ab — z.B. weil schon Belege daran hängen —, sind die übrigen Angaben trotzdem gespeichert, und unter der Rolle steht warum.</p>
</section>
<section data-help-field="groups">
<h4>Gruppen</h4>
<p>In welchen Kontaktgruppen der Kontakt ist — keiner, einer oder mehreren. Der Abschnitt ist beim Öffnen des Dialogs zu; seine Kopfzeile nennt die Gruppen mit ihrem ganzen Pfad, z.B. «Kunden › Schweiz › Deutsch», oder «keine». Ein Klick darauf öffnet die Liste: ankreuzen oder das Kreuz entfernen, dann <strong>Speichern</strong>. Die Kopfzeile zeigt die neue Zuteilung, sobald gespeichert ist. Eine Gruppe umfasst ihre Untergruppen: wer in «Kunden › Schweiz» ist, gehört auch zu «Kunden» — ein Kreuz bei «Kunden» braucht es dafür nicht. Die Gruppen selbst werden unter Stammdaten › Kontakte › Kontaktgruppen angelegt; solange es keine gibt, fehlt der Abschnitt.</p>
</section>

<section data-help-field="delete">
<h4>Kontakt löschen</h4>
<p><strong>Löschen …</strong> oben im Kontakt-Dialog fragt zuerst nach, mit dem Namen des Kontakts; erst <strong>Löschen</strong> in dieser Frage löscht ihn endgültig. Hast du im Dialog etwas geändert, wartet der Knopf: zuerst speichern oder den Dialog mit dem × schliessen.</p>
<p>Gelöscht wird nur ein Kontakt, an dem <strong>kein Beleg</strong> hängt — keine Rechnung oder Gutschrift, kein Auftrag, keine Kreditorenrechnung, auch kein Entwurf. Hängt einer daran, sagt die Frage warum («Hat Rechnungen», «Hat Aufträge») und bietet kein Löschen an: Belege müssen ihren Kontakt behalten. Ein solcher Kontakt wird mit dem Schalter <strong>Aktiv</strong> deaktiviert.</p>
<p>Mit dem Kontakt gehen seine Adressen, seine Gruppenzugehörigkeiten und seine Rollen ohne Belege (z.B. ein Debitor ohne Rechnung; dessen Kundennummer wird nicht wieder vergeben). Ein Newsletter, der schon an ihn ging, bleibt: der Versand behält seine Kopie von E-Mail-Adresse und Name, nur die Verbindung zum Kontakt fällt weg. Hat sich die E-Mail-Adresse vom Newsletter abgemeldet oder ist sie gesperrt, bleibt sie gesperrt.</p>
</section>
