<?php
/** Help for the window «Inventur eröffnen» (ADR-048) — a section per field. Static text. */
?>
<h3>Inventur eröffnen</h3>
<p>Legt fest, was gezählt wird und für welchen Moment. Danach lassen sich die Zählliste drucken und die Mengen eintragen. Am Bestand ändert sich erst beim Abschliessen etwas.</p>
<p><strong>Aufträge in Termin:</strong> Ihre Ware ist reserviert, liegt aber noch im Lager — sie wird mitgezählt. Ist sie schon ausgeliefert und der Auftrag steht noch in «Termin», fehlt sie beim Zählen und erscheint als Differenz. Solche Aufträge vor dem Zählzeitpunkt auf «Geliefert» setzen. Die Liste ist ein Hinweis, sie verhindert nichts.</p>
<p>Zeigt Lager › Bestand oben den Schritt <strong>Lager in Betrieb nehmen</strong>, zuerst diesen erledigen. Vorher lässt sich keine Inventur eröffnen oder abschliessen.</p>

<section data-help-field="count_time">
<h3>Zählzeitpunkt</h3>
<p>Der Moment, für den die Zählung gilt. Verglichen wird mit dem Bestand genau zu dieser Zeit; was später geliefert wird, zählt nicht mit. Am einfachsten ist ein Zeitpunkt, an dem nichts das Lager verlässt, z.B. der Feierabend. Vorgeschlagen ist die nächste volle Minute; so zählt alles mit, was bis jetzt gebucht ist.</p>
<p>Er darf in der <strong>Vergangenheit</strong> liegen: im Januar die Inventur per 31.12. eröffnen, nur die Abweichungen eintragen und abschliessen. Er darf auch noch bevorstehen; abschliessen lässt sich die Inventur dann erst danach.</p>
<p>Er muss <strong>nach</strong> dem Schritt «Lager in Betrieb nehmen» liegen: Was bis dahin geliefert wurde, bucht der Schritt ab, und in einer früheren Zählung fehlt es schon — es würde doppelt abgezogen. Für eine Inventur per Jahresende muss der Schritt also vorher erledigt sein.</p>
<p>Er muss auch <strong>nach</strong> einem gebuchten «Anfangsbestand» liegen: Diese Ware ist schon mitgezählt und käme noch einmal dazu. <strong>Wer zuerst zählt, braucht keinen Anfangsbestand</strong> — die Inventur setzt den Bestand selbst. Ist schon einer gebucht: unter Lager › Bewegungen das Schloss der Zeile öffnen und stornieren.</p>
<p>Ein Artikel, den eine spätere Inventur schon gezählt hat, steht einem früheren Zeitpunkt nicht im Weg. Er nimmt hier keine Differenz mehr an.</p>
</section>

<section data-help-field="group">
<h3>Umfang</h3>
<p><strong>Alle Warengruppen</strong> (jeder Lagerartikel) oder <strong>eine Warengruppe</strong> samt ihren Untergruppen. Auf der Liste stehen die aktiven Artikel, die Bestand führen, und ein inaktiver nur, wenn er zum Zählzeitpunkt noch Bestand hatte.</p>
<p>Wer eine abgeschlossene Inventur berichtigt, wählt denselben Zählzeitpunkt und mindestens denselben Umfang. Das Fenster zeigt dann, welche Inventur korrigiert wird. Ihre gezählten Mengen stehen in der neuen schon drin, und jeder Artikel der alten Liste bleibt dabei, auch wenn er heute keinen Bestand mehr führt oder in einer anderen Warengruppe steht. Wurden Warengruppen einzeln gezählt, korrigiert eine Inventur über alle sie gemeinsam.</p>
<p>Auch die <strong>Einstandswerte</strong> kommen aus der alten Inventur, nicht aus dem Artikel; nur wo dort keiner stand, gilt der heutige aus dem Artikel. Ein Einstandswert, der damals falsch war, lässt sich so nicht berichtigen.</p>
</section>
