<?php
/**
 * Help for the window of one stocktake (ADR-048) — the count window while it is open, the closed list
 * afterwards.
 *
 * @var bool $open
 */
?>
<h3>Inventur</h3>
<?php if ($open): ?>
<p>Bei jedem gezählten Artikel die Menge eintragen und <strong>speichern</strong>, so oft wie nötig. Der Bestand ändert sich erst mit <strong>Inventur abschliessen …</strong>.</p>
<?php else: ?>
<p>Diese Inventur ist abgeschlossen oder verworfen und ändert sich nicht mehr — auch nicht, wenn ein Artikel später umbenannt wird oder einen anderen Einstandswert bekommt. Wird sie korrigiert, kommt nur der Vermerk «ersetzt durch Inventur …» dazu.</p>
<?php endif; ?>
<ul>
    <li><strong>Soll</strong>: der Bestand zum Zählzeitpunkt. Was danach geliefert wurde oder hereinkam, ist nicht dabei. Ein negatives Soll steht rot: es wurde mehr geliefert, als erfasst war.</li>
    <li><strong>Differenz</strong>: Gezählt minus Soll.</li>
    <li><strong>Wert</strong>: gezählte Menge × Einstandswert<?= $open ? ' aus dem Artikel, bei einer Korrektur aus der alten Inventur' : ' von damals' ?>. Ein nicht gezählter Artikel rechnet mit dem Soll<?= $open ? ' und steht grau' : '' ?>.</li>
    <li><strong>Total Warenwert</strong>: über alle Artikel der Inventur, auch wenn nur eine Seite oder ein Suchergebnis zu sehen ist. Artikel ohne Einstandswert zählen nicht mit.</li>
</ul>
<?php if ($open): ?>
<section data-help-field="counted">
<h3>Gezählt</h3>
<p>Die gezählte Menge, bis drei Nachkommastellen («14.25»). <strong>Leer heisst: nicht gezählt</strong> — der Artikel bleibt, wie er ist, und steht mit dem Soll in der Inventurliste, dort als «nicht gezählt» markiert. Ist nichts mehr da, <strong>0</strong> eintragen.</p>
<p>Über hundert Artikel stehen auf mehreren Seiten. Erst speichern, dann blättern oder suchen. Ein Klick auf eine Art.-Nr. oder Bezeichnung öffnet die Suche der Spalte.</p>
<p>Wurde ein Artikel in einer <strong>späteren</strong> Inventur schon gezählt, nimmt er hier keine Differenz mehr an: sie würde den Bestand ein zweites Mal ändern. Eine übernommene Menge darf stehen bleiben; für sie wird dann nichts gebucht.</p>
<p>Steht oben <strong>Korrektur von</strong>, sind die dort gezählten Mengen schon eingetragen. Nur ändern, was falsch ist: eine unveränderte Menge ergibt keine neue Differenz, weil das Soll die alten Differenzen schon enthält. Was dort nicht gezählt war, steht leer da.</p>
<p>Auch die <strong>Einstandswerte</strong> kommen aus der alten Inventur, nicht aus dem Artikel; nur wo dort keiner stand, gilt der heutige aus dem Artikel. Ein Einstandswert, der damals falsch war, lässt sich so nicht berichtigen.</p>
</section>
<p><strong>Aufträge in Termin:</strong> Ihre Ware liegt noch im Lager und wird mitgezählt. Ist sie schon ausgeliefert, der Auftrag aber noch in «Termin», die Menge trotzdem mitzählen — sonst zieht sie zuerst die Inventur und dann der Auftrag ab.</p>
<p><strong>Korrekturen von Hand</strong> am Bestand, die schon beheben, was hier gezählt wird, nicht noch einmal eintragen — sonst wirkt die Differenz doppelt. Umgekehrt: War ein Wareneingang falsch getippt und berichtigt ihn diese Inventur, den Lagerbeleg danach <strong>nicht</strong> mehr stornieren.</p>
<p><strong>Verwerfen …</strong> beendet die Inventur, ohne den Bestand zu ändern. Sie bleibt unter «Abgeschlossen» als «verworfen» sichtbar. Liegt ihr Zählzeitpunkt vor dem Schritt «Lager in Betrieb nehmen» oder vor einem gebuchten «Anfangsbestand», lässt sie sich nicht abschliessen: verwerfen und mit einem späteren Zeitpunkt neu eröffnen, oder den Anfangsbestand stornieren.</p>
<?php endif; ?>
<p><strong>Drucken ▾:</strong> <?= $open ? 'die <strong>Zählliste</strong> zum Mitnehmen (ohne Soll) und ' : '' ?>die <strong>Inventurliste</strong> mit Menge, Einstandswert, Wert und Total für den Abschluss.</p>
