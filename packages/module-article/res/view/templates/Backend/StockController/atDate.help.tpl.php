<?php
/**
 * Help of the window «Bestand per Stichtag» (P7b stage 6; ADR-048) — what the list is and is not, a
 * section per field. Static text.
 */
?>
<h3>Bestand per Stichtag</h3>
<p>Zeigt, wie viel von jedem Artikel am Ende eines Tages am Lager war — auch rückwärts. Gezählt werden alle Bewegungen bis und mit diesem Tag; eine Inventur zählt ab ihrem Zählzeitpunkt. Es wird nichts gebucht und nichts gespeichert.</p>
<p><strong>Das ist eine Arbeitsliste, nicht die Jahresendliste.</strong> Die Liste wird bei jedem Aufruf neu gerechnet: der <strong>Einstandswert</strong> ist immer der von heute, auch für einen früheren Stichtag, und eine später erfasste Bewegung kann die Menge noch ändern. Für den Jahresabschluss gilt die abgeschlossene Inventur.</p>
<ul>
    <li><strong>PDF</strong> ist die Liste für die Ablage, <strong>CSV</strong> die Tabelle für Excel. Beide werden heruntergeladen, das Fenster bleibt offen.</li>
    <li><strong>Wert</strong> ist Bestand × Einstandswert, unten steht das Total. Ein Artikel ohne Einstandswert zeigt im PDF «–» (im CSV bleibt das Feld leer) und fehlt im Total; die Liste sagt, wie viele es sind.</li>
    <li>Aufgeführt ist jeder Artikel mit <strong>Führt Bestand</strong>, auch mit Bestand 0. Ein inaktiver Artikel steht nur da, wenn er an diesem Tag noch Bestand hatte.</li>
</ul>
<section data-help-field="date">
<h3>Stichtag</h3>
<p>Der Tag, an dessen Ende der Bestand gilt — heute oder früher. Für heute gilt der Bestand von jetzt.</p>
</section>
<section data-help-field="group">
<h3>Warengruppe</h3>
<p>Nur die Artikel dieser Gruppe samt Untergruppen; «Alle Warengruppen» nimmt jede. Vorgegeben ist die Gruppe, nach der die Liste gerade gefiltert ist.</p>
</section>
