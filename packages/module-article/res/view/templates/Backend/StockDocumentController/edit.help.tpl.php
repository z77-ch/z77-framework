<?php
/**
 * Help for the window «Lagerbewegung» (ADR-048) — attached by the trait; a general part and a section
 * per field (`data-help-field` = the field's `name`, a row field by its `data-help-key`).
 *
 * @var string $kind  passed by the trait, not read: one text for all five kinds
 */
?>
<h3>Lagerbewegung</h3>
<p>Ware ins Lager buchen oder den Bestand berichtigen. Die Art steht im Titel des Fensters; sie kommt aus dem Knopf, mit dem es geöffnet wurde.</p>
<ul>
    <li><strong>Wareneingang</strong> — Ware ist gekommen: die Menge kommt zum Bestand dazu.</li>
    <li><strong>Korrektur</strong> — der Bestand stimmt nicht: die Menge mit Vorzeichen, «3» dazu, «-3» weg.</li>
    <li><strong>Schwund</strong> und <strong>Bruch</strong> — Ware ist verdorben, fehlt oder ist zerbrochen: die Menge wird abgezogen.</li>
    <li><strong>Anfangsbestand</strong> — was beim Start der Lagerbuchhaltung am Lager ist: die Menge kommt zum Bestand dazu. Sie ersetzt ihn nicht. Wer stattdessen zuerst eine Inventur macht, braucht keinen Anfangsbestand: die Inventur setzt den Bestand selbst, und er käme noch einmal dazu.</li>
</ul>
<p>Zeigt Lager › Bestand oben noch den Schritt <strong>Lager in Betrieb nehmen</strong>, geht nur der Wareneingang. Die anderen Arten sind so lange gesperrt: In einer vorher gezählten Menge fehlt die schon gelieferte Ware bereits, und der Schritt würde sie nochmals abziehen.</p>
<p><strong>Buchen</strong> schreibt einen Lagerbeleg mit einer eigenen Nummer und ändert den Bestand sofort; Datum und Uhrzeit sind der Moment des Buchens. Ein Lagerbeleg wird <strong>nie geändert oder gelöscht</strong>. War er falsch: Lager › Bewegungen, das Schloss der Zeile, <strong>Stornieren …</strong> — das bucht einen Gegenbeleg mit umgekehrten Mengen; danach neu erfassen.</p>
<p>Ein Wareneingang schreibt nur Mengen. Der Einstandswert steht im Artikel, und in der Buchhaltung wird nichts gebucht.</p>

<section data-help-field="note">
<h3>Notiz</h3>
<p>Pflicht, höchstens 255 Zeichen: beim Wareneingang, woher die Ware kommt (z. B. der Lieferschein), sonst der Grund. Sie steht in Lager › Bewegungen in der Spalte «Grund».</p>
</section>

<section data-help-field="article">
<h3>Art.-Nr.</h3>
<p>Die Nummer eintippen oder mit der Lupe suchen; <strong>+ Artikel</strong> öffnet die Suche und hängt jede Wahl als neue Zeile an. Übernommen wird mit Enter oder mit dem Häkchen <strong>Übernehmen</strong> ganz links in der Zeile. Nur Artikel mit dem Schalter <strong>Führt Bestand</strong>; ein inaktiver Artikel steht nicht in der Suche, seine Nummer lässt sich aber eintippen. Eine ganz leere Zeile wird nicht gebucht.</p>
<p><strong>Bestand</strong> ist der Bestand beim Öffnen der Zeile, <strong>Neu</strong> der Bestand nach dem Buchen; rot heisst negativ — das ist erlaubt.</p>
</section>

<section data-help-field="quantity">
<h3>Menge</h3>
<p>In der Einheit des Artikels, mit höchstens drei Dezimalen (z. B. 0.75) und nicht 0. Nur die Korrektur nimmt ein Minuszeichen; Schwund und Bruch ziehen von selbst ab.</p>
</section>
