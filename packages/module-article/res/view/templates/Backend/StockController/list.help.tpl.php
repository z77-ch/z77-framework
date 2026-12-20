<?php
/**
 * Help for Auftragswesen › Lager › Bestand (ADR-048, HELP-003) — attached by `listAction()` with
 * `toolbar: true`. What the list shows, the three figures, the action cell, the filters, the row menu,
 * «Bestand per Stichtag …», «Spalten», and the step «Lager in Betrieb nehmen» (P7b stage 4; its window
 * carries this help too).
 * Static text.
 */
?>
<h3>Bestand</h3>
<p>Der Lagerbestand jedes Artikels, der Bestand führt: was am Lager ist, was davon für Aufträge reserviert ist und was noch verfügbar ist. Die Liste zeigt nur Artikel mit dem Schalter <strong>Führt Bestand</strong> (im Artikel, Stammdaten › Auftragswesen › Artikel); eine Zeile pro Artikel.</p>
<ul>
    <li><strong>Bestand</strong> ist, was am Lager ist: alle Bewegungen zusammengezählt — ein Wareneingang zählt dazu, ein gelieferter Auftrag zieht ab, eine Rücknahme zählt dazu. Ein <strong>negativer</strong> Bestand ist erlaubt und steht <strong>rot</strong>: die Ware ist geliefert, aber noch nicht als Wareneingang erfasst.</li>
    <li><strong>Reserviert</strong> ist die Menge der Aufträge in «Termin» (bestätigt, noch nicht geliefert). Eine leere Zelle heisst 0. Eine Rücknahme reserviert nichts.</li>
    <li><strong>Verfügbar</strong> ist Bestand minus Reserviert. Die Zahl gilt für den Moment, in dem die Liste geladen wurde — nichts wird wegen des Bestands verweigert.</li>
</ul>
<p><strong>+ Wareneingang</strong> bucht gekommene Ware ins Lager. Das <strong>▾</strong> daneben öffnet dasselbe Fenster für eine Korrektur, Schwund, Bruch oder den Anfangsbestand.</p>
<p><strong>Gezählt</strong> wird unter Lager › Inventur: beim Abschliessen berichtigt sie den Bestand um die Differenzen.</p>
<p><strong>Lager in Betrieb nehmen:</strong> Der Balken oben erscheint, solange Aufträge in «Termin» oder «Geliefert» im Lager noch fehlen — nach dem Update sind das die Aufträge, die es schon vorher gab. Der Knopf zeigt zuerst, wie viele es sind. Dann werden Aufträge in «Termin» reserviert und Aufträge in «Geliefert» abgebucht; an den Aufträgen selbst ändert sich nichts. Bis dahin geht nur der <strong>Wareneingang</strong>; Korrektur, Schwund, Bruch, Anfangsbestand und die Inventur sind gesperrt.</p>
<ul>
    <li>Jeder Auftrag wird einzeln übernommen. Geht einer nicht — zum Beispiel, weil ihn gerade jemand bearbeitet —, steht er mit dem Grund im Fenster; die anderen sind übernommen.</li>
    <li>Bei sehr vielen Aufträgen geht es in mehreren Schritten: <strong>Weiter</strong> übernimmt den Rest. Den Schritt zu wiederholen ist nie ein Fehler: was schon im Lager steht, wird nicht doppelt gebucht.</li>
    <li>Aufträge, die vor dem Update schon abgeschlossen waren, kommen nicht dazu: ihre Ware ist längst weg.</li>
    <li>Ist alles übernommen, verschwindet der Balken. Der Bestand kann danach negativ sein. <strong>Jetzt zählen:</strong> Lager › Inventur setzt den Bestand auf die gezählten Mengen. Ein Anfangsbestand ist nur für Zahlen aus einem früheren Programm — nie beides, sonst zählt die Ware doppelt.</li>
</ul>
<p><strong>Filter</strong> in der Werkzeugzeile: <strong>Warengruppe</strong> (eine Gruppe samt Untergruppen), <strong>Bestand</strong> (Alle oder nur negative) und <strong>Status</strong> (Aktive, Alle, Inaktive — beginnt auf «Aktive»; unter «Alle» steht ein inaktiver Artikel grau und durchgestrichen).</p>
<p><strong>Bestand per Stichtag …</strong> in der Werkzeugzeile: der Bestand am Ende eines Tages als PDF oder CSV, mit Einstandswert, Wert und Total. Eine Arbeitsliste, nicht die Jahresendliste: der Einstandswert ist immer der von heute.</p>
<p><strong>⋮</strong> am Zeilenanfang: <strong>Wareneingang …</strong> und <strong>Korrektur …</strong> öffnen das Fenster mit diesem Artikel in der ersten Zeile; <strong>Bewegungen</strong> öffnet Lager › Bewegungen, gesucht nach dieser Artikelnummer; <strong>Artikel öffnen</strong> öffnet den Artikel.</p>
<p><strong>Suchen und sortieren:</strong> Nr. und Bezeichnung suchen einen Teil; ein Klick auf eine Zelle öffnet die Suche ihrer Spalte. Nr., Bezeichnung, Bestand, Reserviert und Verfügbar sortieren.</p>
<p><strong>Spalten</strong> links im Kopf der Liste: <strong>Einstandswert</strong> (aus dem Artikel) und <strong>Wert</strong> (Bestand × Einstandswert, ohne Einstandswert «–») lassen sich dazunehmen; <strong>Nr.</strong> und <strong>Bezeichnung</strong> bleiben immer. Mehr dazu in der Hilfe «Listen bedienen».</p>
