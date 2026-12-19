<?php
/**
 * Help for Auftragswesen › Lager › Inventur (ADR-048, HELP-003) — attached by `listAction()` with
 * `toolbar: true`. What a stocktake is, its steps, the columns, corrections. Static text.
 */
?>
<h3>Inventur</h3>
<p>Eine Inventur vergleicht, was gezählt wurde, mit dem, was das Lager zum <strong>Zählzeitpunkt</strong> haben müsste, und berichtigt den Bestand um die Differenz. Dazu gibt es die bewertete Inventurliste für den Abschluss.</p>
<ol>
    <li><strong>+ Inventur</strong>: Zählzeitpunkt und Umfang wählen, eröffnen.</li>
    <li>Im Fenster unter <strong>Drucken ▾</strong> die <strong>Zählliste</strong> drucken und zählen. Sie zeigt absichtlich keine Soll-Menge.</li>
    <li>Die gezählten Mengen eintragen und speichern, so oft wie nötig — auch über mehrere Tage.</li>
    <li><strong>Inventur abschliessen …</strong>: der Bestand wird um die Differenzen berichtigt.</li>
</ol>
<p>Steht unter Lager › Bestand oben noch der Schritt <strong>Lager in Betrieb nehmen</strong>, zuerst diesen erledigen. So lange lässt sich keine Inventur eröffnen oder abschliessen, und ihr Zählzeitpunkt muss danach liegen.</p>
<p>Es ist immer nur <strong>eine</strong> Inventur offen. Solange gezählt wird, darf normal weitergearbeitet werden: was nach dem Zählzeitpunkt geliefert wird oder hereinkommt, stört das Ergebnis nicht.</p>
<p><strong>Reiter:</strong> «Offen» zeigt die laufende Inventur, «Abgeschlossen» alle früheren mit Wert und Status. Der <strong>Stift</strong> öffnet die offene Inventur zum Zählen, das <strong>Schloss</strong> eine abgeschlossene zum Lesen und Drucken.</p>
<ul>
    <li><strong>Gezählt</strong>: wie viele Artikel gezählt sind, «6 von 8».</li>
    <li><strong>Differenzen</strong>: bei wie vielen die gezählte Menge vom Soll abweicht.</li>
    <li><strong>Wert</strong>: Menge × Einstandswert über alle Artikel der Liste, auch die nicht gezählten. «–» heisst: kein Artikel hat einen Einstandswert, oder die Inventur ist verworfen.</li>
    <li><strong>Von</strong>: wer sie abgeschlossen oder verworfen hat; solange sie offen ist, wer sie eröffnet hat.</li>
</ul>
<p><strong>Etwas stimmt nicht?</strong> Eine abgeschlossene Inventur ändert sich nie mehr. Zum Berichtigen eine neue mit <strong>demselben Zählzeitpunkt</strong> und mindestens demselben Umfang eröffnen. Ihr Soll enthält die Differenzen der ersten schon. Die gezählten Mengen der alten sind schon eingetragen: nur ändern, was falsch ist, speichern und abschliessen. Was damals nicht gezählt wurde, ist leer. Gerechnet wird mit den Einstandswerten der alten Inventur. Die alte zeigt danach «ersetzt durch Inventur …».</p>
<p>In die Buchhaltung wird nichts gebucht. Den Warenwert aus der Liste verbucht der Treuhänder.</p>
