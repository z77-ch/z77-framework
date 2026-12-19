<?php
/**
 * Help for Auftragswesen › Lager › Bestand (ADR-048, HELP-003) — attached by `listAction()` with
 * `toolbar: true`. What the list shows, the three figures, the filters, the row menu, «Spalten».
 * Static text.
 */
?>
<h3>Bestand</h3>
<p>Der Lagerbestand jedes Artikels, der Bestand führt: was am Lager ist, was davon für Aufträge reserviert ist und was noch verfügbar ist. Die Liste zeigt nur Artikel mit dem Schalter <strong>Führt Bestand</strong> (im Artikel, Stammdaten › Auftragswesen › Artikel); eine Zeile pro Artikel.</p>
<ul>
    <li><strong>Bestand</strong> ist, was am Lager ist: alle Bewegungen zusammengezählt — ein gelieferter Auftrag zieht ab, eine Rücknahme zählt dazu. Ein <strong>negativer</strong> Bestand ist erlaubt und steht <strong>rot</strong>: die Ware ist geliefert, aber noch nicht als Wareneingang erfasst.</li>
    <li><strong>Reserviert</strong> ist die Menge der Aufträge im Status «Termin» (bestätigt, noch nicht geliefert). Eine leere Zelle heisst 0. Eine Rücknahme reserviert nichts.</li>
    <li><strong>Verfügbar</strong> ist Bestand minus Reserviert. Die Zahl gilt für den Moment, in dem die Liste geladen wurde — nichts wird wegen des Bestands verweigert.</li>
</ul>
<p><strong>Was noch folgt:</strong> Wareneingang, Korrektur und Inventur. Bis dahin zählt der Bestand nur die Aufträge. Aufträge, die schon vor der Lagerbuchhaltung im Status «Termin» oder «Geliefert» standen, zählen erst nach ihrer nächsten Änderung.</p>
<p><strong>Filter</strong> in der Werkzeugzeile: <strong>Warengruppe</strong> (eine Gruppe samt Untergruppen), <strong>Bestand</strong> (Alle oder nur negative) und <strong>Status</strong> (Aktive, Alle, Inaktive — beginnt auf «Aktive»; unter «Alle» steht ein inaktiver Artikel grau und durchgestrichen).</p>
<p><strong>Bestand per Stichtag …</strong> in der Werkzeugzeile: der Bestand am Ende eines Tages als PDF oder CSV, mit Einstandswert, Wert und Total. Eine Arbeitsliste, nicht die Jahresendliste: der Einstandswert ist immer der von heute.</p>
<p><strong>⋮</strong> am Zeilenanfang: <strong>Bewegungen</strong> öffnet Lager › Bewegungen, gesucht nach dieser Artikelnummer; <strong>Artikel öffnen</strong> öffnet den Artikel.</p>
<p><strong>Suchen und sortieren:</strong> Nr. und Bezeichnung suchen einen Teil; ein Klick auf eine Zelle öffnet die Suche ihrer Spalte. Nr., Bezeichnung, Bestand, Reserviert und Verfügbar sortieren.</p>
<p><strong>Spalten</strong> links im Kopf der Liste: <strong>Einstandswert</strong> (aus dem Artikel) und <strong>Wert</strong> (Bestand × Einstandswert, ohne Einstandswert «–») lassen sich dazunehmen; <strong>Nr.</strong> und <strong>Bezeichnung</strong> bleiben immer. Mehr dazu in der Hilfe «Listen bedienen».</p>
