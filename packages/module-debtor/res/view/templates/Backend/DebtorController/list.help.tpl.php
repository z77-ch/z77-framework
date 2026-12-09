<?php
/**
 * Help for the open-item list «Debitoren» (ADR-048, HELP-003) — attached by `listAction()` with
 * `toolbar: true`, opened with «Hilfe» at the right end of the toolbar. A quick help: what the
 * list shows, the views (`OPEN_ITEM_VIEWS`), the status, the row's ⋮ / lock, the columns that give
 * way on a narrow screen and «Spalten» (the user's own columns, table rule 7 — explained once in
 * `Backend/Guide/lists.help`).
 */
?>
<h3>Debitoren — offene Posten</h3>
<p>Die offenen Posten: welche Rechnungen noch nicht bezahlt sind, welche überfällig, wie viel insgesamt offen ist — und eine Zahlung von Hand erfassen.</p>
<p>Eine Zeile pro verbuchter Rechnung oder Mahngebühr («Geb.» bei der Nummer), sortiert nach Fälligkeit, die älteste zuerst. Hier wird nichts erfasst ausser Zahlungen. Die Debitoren selbst (Zahlungskonditionen, Preise, Betreffname, Mahnsperre) stehen unter Stammdaten › Auftragswesen › Debitoren; Adresse und E-Mail beim Kontakt. Fakturierte Rechnungen, die noch im Faktura-Journal stehen, erscheinen hier erst nach «Journal verbuchen».</p>
<h4>Die Reiter</h4>
<ul>
    <li><strong>Offen</strong> — alles, was noch nicht bezahlt ist.</li>
    <li><strong>Überfällig</strong> — offen und das Fälligkeitsdatum ist vorbei.</li>
    <li><strong>Bezahlt</strong> — nur die erledigten Belege: bezahlt oder durch Gutschrift ausgeglichen, die zuletzt bezahlten zuerst (nach <strong>Bezahlt am</strong>); ohne die Spalte <em>offen</em>. Offene und bezahlte stehen nie in derselben Liste.</li>
</ul>
<h4>OP-Total und Status</h4>
<p><strong>OP-Total</strong> und <strong>davon überfällig</strong> rechnen über alle offenen Belege, unabhängig von Reiter und Suche.</p>
<p><strong>Status:</strong> <em>offen</em>, <em>teilbezahlt</em> (etwas bezahlt, der Rest noch nicht fällig), <em>überfällig</em>, <em>bezahlt</em>, <em>gutgeschrieben</em> (allein durch Gutschriften ausgeglichen — storniert, nicht bezahlt), <em>abgeschrieben</em> (der Rest als Verlust ausgebucht). «M1», «M2» … daneben ist die höchste Mahnstufe des Belegs. <strong>bezahlt</strong> zählt Zahlungen, Skonto, Verlust und Gutschriften zusammen.</p>
<p><strong>Bezahlt am</strong> ist das Datum der <strong>letzten Zahlung</strong>; «(2)» dahinter heisst: der Beleg wurde in zwei Zahlungen bezahlt. <strong>Zahlziel</strong> nennt, über welches Zahlungsziel das Geld kam (z.B. <code>lukb</code>); «+1» heisst: über ein weiteres. Beide Spalten zählen nur eingegangenes Geld — bei einem Beleg, der allein durch Skonto, Verlust oder Gutschrift erledigt ist, bleiben sie leer.</p>
<h4>Zahlung von Hand erfassen</h4>
<p>In <strong>Offen</strong> und <strong>Überfällig</strong> steht am Anfang jeder Zeile <strong>⋮</strong>: <strong>Beleg öffnen</strong> zeigt den Beleg im Fenster, <strong>Zahlung erfassen …</strong> öffnet sein Zahlungsformular im Fenster (Zahlung, Skonto, Verlust); nach dem Speichern zeigt die Liste den neuen offenen Betrag — ist der Beleg damit erledigt, steht er danach unter <strong>Bezahlt</strong>. In <strong>Bezahlt</strong> steht dort das <strong>Schloss</strong> — es öffnet den Beleg. Zahlungen aus dem Bankauszug kommen über <strong>Zahlungseingänge</strong>, Mahnungen über <strong>Mahnungen</strong>.</p>
<h4>Schmaler Bildschirm</h4>
<p>Ist das Fenster zu schmal für alle Spalten, fallen zuerst <strong>bezahlt</strong>, <strong>Re-Datum</strong> und <strong>Zahlziel</strong> weg, dann <strong>KD-Nr.</strong>, <strong>fakturiert</strong> und <strong>Bezahlt am</strong>. Status, Nummer, Name, offener Betrag und Fälligkeit bleiben stehen; was fehlt, zeigt der Beleg.</p>
<p>Mit <strong>Spalten</strong> links im Kopf der Liste wählst du selbst, welche Spalten du siehst — z.B. <strong>Re-Datum</strong> dazu, <strong>bezahlt</strong> weg. Dann fällt auf dem Computer nichts mehr weg; ist die Liste zu breit, verschiebst du sie seitlich. <strong>Re-Nr.</strong> und <strong>Name</strong> bleiben immer. Mehr dazu in der Hilfe «Listen bedienen».</p>
<h4>Suchen und sortieren</h4>
<p>Ein Spaltentitel sortiert, die Lupe daneben sucht in der Spalte; ein Klick auf eine Zelle öffnet die Suche ihrer Spalte. Ein Datum lässt sich als Tag, Monat (<code>06.2026</code>) oder Jahr suchen. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf, der Reiter bleibt.</p>
