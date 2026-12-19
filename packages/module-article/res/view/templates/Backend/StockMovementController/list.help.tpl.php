<?php
/**
 * Help for Auftragswesen › Lager › Bewegungen (ADR-048, HELP-003) — attached by `listAction()` with
 * `toolbar: true`. What the journal is, the columns, the lock, the search, the filters. Static text.
 */
?>
<h3>Bewegungen</h3>
<p>Jede Änderung am Lager als eine Zeile, die neueste zuerst: was ein Auftrag reserviert, geliefert oder zurückgebucht hat, was von Hand erfasst wurde (Wareneingang, Korrektur, Schwund, Bruch, Anfangsbestand), und die Differenzen einer abgeschlossenen Inventur. Eine Bewegung wird nie geändert oder gelöscht; eine falsche wird durch eine weitere Bewegung ausgeglichen: bei einem Lagerbeleg im Fenster des Belegs mit <strong>Stornieren …</strong>, bei einem Auftrag im Auftrag, bei einer Inventur mit einer neuen Inventur zum selben Zählzeitpunkt. Gezeigt werden die Artikel mit <strong>Führt Bestand</strong>.</p>
<ul>
    <li><strong>Menge</strong> ist die Änderung des Bestands (− geht weg, + kommt dazu), <strong>Reserviert</strong> die Änderung der Reservierung, beide mit Vorzeichen; eine leere Zelle heisst 0. Ein Auftrag von «Termin» nach «Geliefert» ist <strong>eine</strong> Zeile: die Reservierung wird frei und der Bestand nimmt ab (beide −).</li>
    <li><strong>Beleg</strong> nennt, woher die Bewegung kommt (z.B. «Auftrag 1042», «Lagerbeleg 57» oder «Inventur 4»); das <strong>Schloss</strong> am Zeilenanfang öffnet ihn.</li>
    <li><strong>Grund</strong> zeigt die Notiz eines Lagerbelegs oder den Grund einer Rückbuchung («Rückbuchung: …» — wer gelieferte Ware zurückbucht, gibt einen Grund an); ohne Grund steht grau der Schritt, der buchte (z.B. «Termin → Geliefert», bei einer Inventur ihr Zählzeitpunkt).</li>
    <li><strong>Von</strong> ist, wer die Änderung gemacht hat.</li>
</ul>
<p><strong>+ Wareneingang</strong> bucht gekommene Ware ins Lager; das <strong>▾</strong> daneben öffnet dasselbe Fenster für eine Korrektur, Schwund, Bruch oder den Anfangsbestand.</p>
<p><strong>Suchen:</strong> Artikel und Zeitraum sucht man in der Spalte — ein Klick auf eine Zelle von <strong>Art.-Nr.</strong>, <strong>Bezeichnung</strong> (ein Teil) oder <strong>Zeitpunkt</strong> (ein Tag «15.12.2026», ein Monat «12.2026» oder ein Jahr «2026») öffnet ihre Suche. Aus Lager › Bestand führt <strong>⋮ › Bewegungen</strong> hierher, gesucht nach der Artikelnummer.</p>
<p><strong>Filter</strong> in der Werkzeugzeile: <strong>Art</strong> (Auftrag, Wareneingang, Korrektur, Schwund, Bruch, Anfangsbestand, Inventur) und <strong>Warengruppe</strong> (eine Gruppe samt Untergruppen).</p>
<p><strong>Spalten</strong> links im Kopf der Liste: Zeitpunkt, Art.-Nr. und Bezeichnung bleiben immer, die anderen lassen sich ausblenden.</p>
