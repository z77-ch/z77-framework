<?php
/**
 * Help for a stock document and its «Stornieren …» (ADR-048) — attached by the trait. Static text.
 */
?>
<h3>Lagerbeleg</h3>
<p>Ein von Hand gebuchter Beleg: Wareneingang, Korrektur, Schwund, Bruch oder Anfangsbestand, mit seiner Notiz und jeder Zeile. <strong>+</strong> kam ins Lager, <strong>−</strong> ging weg.</p>
<p>Ein Lagerbeleg wird nie geändert oder gelöscht. War er falsch, bucht <strong>Stornieren …</strong> einen <strong>Gegenbeleg</strong>: eine Korrektur mit allen Zeilen in umgekehrter Menge und dem Grund in der Notiz. Beide stehen danach in Lager › Bewegungen. Ein Beleg lässt sich einmal stornieren; war das Storno falsch, lässt sich der Gegenbeleg stornieren.</p>
<p><strong>Seit dem Beleg schon gezählt?</strong> War die Menge falsch getippt und hat eine Inventur den Bestand seither berichtigt, nicht mehr stornieren: das Storno würde ihn ein zweites Mal ändern.</p>
<p>War nur eine Zeile falsch, genügt eine <strong>Korrektur</strong> für diesen Artikel.</p>
