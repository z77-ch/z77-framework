<?php
/** Help for the window «Inventur eröffnen» (ADR-048) — a section per field. Static text. */
?>
<h3>Inventur eröffnen</h3>
<p>Legt fest, was gezählt wird und für welchen Moment. Danach lassen sich die Zählliste drucken und die Mengen eintragen. Am Bestand ändert sich erst beim Abschliessen etwas.</p>
<p><strong>Aufträge in Termin:</strong> Ihre Ware ist reserviert, liegt aber noch im Lager — sie wird mitgezählt. Ist sie schon ausgeliefert und der Auftrag steht noch in «Termin», fehlt sie beim Zählen und erscheint als Differenz. Solche Aufträge vor dem Zählzeitpunkt auf «Geliefert» setzen. Die Liste ist ein Hinweis, sie verhindert nichts.</p>
<p>Zeigt Lager › Bestand oben den Schritt <strong>Lager in Betrieb nehmen</strong>, zuerst diesen erledigen. Vorher lässt sich keine Inventur eröffnen oder abschliessen.</p>

<section data-help-field="count_time">
<h3>Zählzeitpunkt</h3>
<p>Der Moment, für den die Zählung gilt. Verglichen wird mit dem Bestand genau zu dieser Zeit; was später geliefert wird, zählt nicht mit. Am einfachsten ist ein Zeitpunkt, an dem nichts das Lager verlässt, z.B. der Feierabend.</p>
<p>Er darf in der <strong>Vergangenheit</strong> liegen: im Januar die Inventur per 31.12. eröffnen, nur die Abweichungen eintragen und abschliessen. Er darf auch noch bevorstehen; abschliessen lässt sich die Inventur dann erst danach.</p>
<p>Er muss <strong>nach</strong> dem Schritt «Lager in Betrieb nehmen» liegen: Was bis dahin geliefert wurde, bucht der Schritt ab, und in einer früheren Zählung fehlt es schon — es würde doppelt abgezogen. Für eine Inventur per Jahresende muss der Schritt also vorher erledigt sein.</p>
</section>

<section data-help-field="group">
<h3>Umfang</h3>
<p><strong>Alle Warengruppen</strong> (jeder Lagerartikel) oder <strong>eine Warengruppe</strong> samt ihren Untergruppen. Auf der Liste stehen die aktiven Artikel, die Bestand führen, und ein inaktiver nur, wenn er zum Zählzeitpunkt noch Bestand hatte.</p>
<p>Wer eine abgeschlossene Inventur berichtigt, wählt denselben Zählzeitpunkt und mindestens denselben Umfang. Das Fenster zeigt dann, welche Inventur korrigiert wird. Ihre gezählten Mengen stehen in der neuen schon drin. Wurden Warengruppen einzeln gezählt, korrigiert eine Inventur über alle sie gemeinsam.</p>
</section>
