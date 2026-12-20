<?php
/**
 * Help for the Faktura-Journal (ADR-048, HELP-003: «Hilfe» at the right end of the toolbar; in the
 * window «Journal verbuchen» its title bar — the window has no field of its own) — a general part,
 * then one section per search field of the list (`data-help-field` = the field's key): F1 in a
 * search field jumps to its section. «Spalten» (the user's own columns, table rule 7) in one
 * paragraph, explained once in `Backend/Guide/lists.help`.
 */
?>
<h3>Faktura-Journal</h3>
<p>Fakturierte Rechnungen und Gutschriften prüfen und in die Buchhaltung verbuchen — alle zusammen mit «Journal verbuchen». Bis dahin stehen sie hier: mit Nummer und abgelegtem PDF, aber noch nicht in der Buchhaltung.</p>
<h4>Die Reiter</h4>
<ul>
    <li><strong>Im Journal</strong> — die fakturierten, noch nicht verbuchten Dokumente, nach Nummer. Oben steht, wie viele es sind und was sie zusammen ausmachen; unten die Summen je MWST-Code und das Total (Gutschriften zählen negativ). Das Schloss am Zeilenanfang öffnet das Dokument im Fenster.</li>
    <li><strong>Verbuchte Journale</strong> — jedes «Journal verbuchen» mit Datum, wer, wie viele Dokumente, Nummern und Total; das Drucksymbol öffnet seine Journalliste. Jede Spalte lässt sich suchen und sortieren: ein Klick auf eine Zelle öffnet die Suche ihrer Spalte — <strong>Verbucht</strong> als Tag, Monat oder Jahr, <strong>Von</strong> ein Teil des Namens, <strong>Dokumente</strong> und <strong>Total</strong> genau; <strong>Nummern</strong> findet das Journal, in dessen Bereich die Nummer liegt.</li>
</ul>
<h4>Spalten</h4>
<p>Mit <strong>Spalten</strong> links im Kopf der Liste wählst du selbst, welche Spalten du siehst; jeder Reiter hat seine eigene Auswahl. <strong>Nr.</strong>, <strong>Kunde</strong> und <strong>Hinweis</strong> (dort steht «Neu fakturieren nötig») bleiben immer, bei den verbuchten Journalen <strong>Verbucht</strong>. Mehr dazu in der Hilfe «Listen bedienen».</p>
<h4>Journal drucken und prüfen</h4>
<p><strong>Journal drucken</strong> öffnet die Journalliste als PDF: alle Dokumente mit Netto, MWST, Total und ID, die Summen je MWST-Code und die Buchungen, die das Verbuchen erzeugt (summiert je Konto).</p>
<h4>Journal verbuchen</h4>
<p><strong>Journal verbuchen …</strong> öffnet ein Fenster: kurz, was verbucht wird (Anzahl, Total, MWST je Code), und <strong>«Jetzt buchen»</strong> — erst das verbucht, immer das <strong>ganze</strong> Journal, alles oder nichts; danach schliesst sich das Fenster und die Liste lädt neu. Kann das Journal nicht verbucht werden, zeigt das Fenster <strong>nur die Fehler</strong>, jedes Dokument mit einem Link, der es öffnet. Kam seit dem Öffnen ein Dokument dazu oder wurde eines geändert, wird nichts verbucht — das Fenster zeigt den neuen Stand. Gebucht wird jedes Dokument mit seinem Rechnungsdatum. Danach ist es <strong>verbucht</strong> (unveränderlich, Korrektur = Gutschrift), und Zahlungen lassen sich zuordnen. Vorher nimmt eine fakturierte Rechnung keine Zahlung an: ein Zahlungseingang dafür bleibt in den Zahlungseingängen offen («Rechnung noch nicht verbucht») — nach dem Verbuchen dort von Hand zuordnen.</p>
<h4>Verbuchen gesperrt — neu fakturieren</h4>
<p><strong>Gesperrt</strong> ist das Verbuchen, solange ein Dokument mit <strong>«Neu fakturieren nötig»</strong> markiert ist — seine Quelle (der Auftrag) passt nicht mehr dazu; erst neu fakturieren, dann verbuchen. Der Jahresabschluss bleibt gesperrt, solange Rechnungen des Jahres hier stehen.</p>
<p>Lehnt die Buchhaltung ein Dokument ab — kein Geschäftsjahr für sein Datum, ein abgeschlossenes Jahr oder eine MWST-Periode, deren Abrechnung schon gebucht ist —, wird nichts verbucht, und die Meldung nennt das Dokument. Bei einer abgerechneten MWST-Periode im Dokument das Rechnungsdatum in die laufende Periode legen (das ersetzt es durch eine Rechnung mit neuer Nummer, wenn der Monat wechselt).</p>
<section data-help-field="f_nr">
<h3>Nr.</h3>
<p>Die Belegnummer (JJMMnnnn), beim Fakturieren vergeben. «GS» markiert eine Gutschrift. Suche: die ganze Nummer.</p>
</section>
<section data-help-field="f_date">
<h3>Datum</h3>
<p>Das Rechnungsdatum — an diesem Datum wird das Dokument verbucht. Suche: Tag (<code>15.11.2026</code>), Monat (<code>11.2026</code>) oder Jahr.</p>
</section>
<section data-help-field="f_name">
<h3>Kunde</h3>
<p>Die Rechnungsadresse, wie sie fakturiert wurde. Suche: ein Teil des Namens.</p>
</section>
<section data-help-field="f_amount">
<h3>Total</h3>
<p>Der Rechnungsbetrag inkl. MWST, Gutschriften negativ. Suche: der genaue Betrag. Die <strong>ID</strong> daneben ist die eindeutige Kennung dieser Fassung des Dokuments — sie steht klein neben der Nummer auf dem PDF.</p>
</section>
