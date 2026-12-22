<?php
/**
 * Help of Newsletter › Newsletter (ADR-048, HELP-003: attached by
 * `NewsletterControllerTrait::listAction()` with `toolbar: true`) — the tabs, the action cell,
 * «Spalten» (table rule 7, list-columns-bauplan C4 — the window's lists have none), the row menu,
 * the status words. Also prompt material of the KI-Assistent (ADR-055). Facts: ADR-062,
 * newsletter-bauplan.md stage 5.
 */
?>
<h3>Newsletter</h3>
<p>Newsletter schreiben, an eine Empfängerliste senden, den Versand verfolgen und fehlgeschlagene Empfänger erneut senden. Jeder Newsletter öffnet sich in einem Fenster mit den Reitern «Inhalt», «Empfänger» und «Versand».</p>

<h4>Neuer Newsletter</h4>
<p><strong>+ Newsletter</strong> öffnet die Auswahl. <strong>Wie letzter Newsletter</strong> ist der Alltag: Inhalt, Empfängerquelle und ihre Parameter des neusten Newsletters werden kopiert, Titel und Datum sind neu. Weiter: <strong>Leer</strong> (ein leerer Entwurf an die Marketing-Datensätze), <strong>Aus Vorlage …</strong> und <strong>Aus Newsletter …</strong> (eine Liste zum Auswählen).</p>
<p>In der Liste zum Auswählen sucht ein Klick auf eine Zeile in dieser Spalte. Übernommen wird nur mit dem Häkchen <strong>Übernehmen</strong> links: im gleichen Fenster öffnet sich der neue Newsletter mit dem Inhalt und den Empfängern der Vorlage oder des gewählten Newsletters. <strong>Aus Newsletter …</strong> zeigt versendete Newsletter und Entwürfe zusammen, der zuletzt geänderte steht oben; die Spalte <strong>Status</strong> sagt, was ein Entwurf ist.</p>
<p>Ein neuer Newsletter öffnet sich im Fenster, ist aber noch nicht angelegt: er wird erst mit <strong>Speichern</strong> angelegt und erscheint dann in der Liste. Wer das Fenster vorher mit × schliesst, hinterlässt nichts.</p>

<h4>Reiter</h4>
<ul>
    <li><strong>Entwürfe</strong>: noch nicht gesendet; hier wird geschrieben und getestet.</li>
    <li><strong>Geplant / Versand</strong>: für eine Zeit geplant oder gerade im Versand.</li>
    <li><strong>Gesendet</strong>: versendet oder abgeschlossen.</li>
    <li><strong>Vorlagen</strong>: Inhalte zum Wiederverwenden; eine Vorlage wird nie gesendet.</li>
</ul>

<h4>Spalten</h4>
<p>Mit <strong>Spalten</strong> links im Kopf der Liste wählst du selbst, welche Spalten du siehst; die Wahl gilt für alle Reiter. <strong>Titel</strong> bleibt immer, ebenso Symbol und ⋮ am Zeilenanfang. Die Listen im Fenster (Empfänger, Versand) haben keine eigene Wahl. Mehr dazu in der Hilfe «Listen bedienen».</p>

<h4>Status</h4>
<p>Entwurf · Geplant («überfällig», wenn der Versand zur Zeit nicht beginnen konnte) · Wird versendet (gesendet / alle) · Versendet (Anzahl), dazu «n fehlgeschlagen» und «Testversand» (alle Mails gingen auf dem Testserver an eine Testadresse) · Abgeschlossen (die persönlichen Links führen nicht mehr zur Seite des Projekts).</p>
<p>Die Spalte <strong>Versand</strong> zeigt bei einem geplanten Newsletter, wann er hinausgeht, danach, wann er versendet wurde. Ist er versendet, steht er unter <strong>Gesendet</strong>.</p>

<h4>Das Menü ⋮ einer Zeile</h4>
<p><strong>Öffnen</strong>, <strong>Kopieren</strong> (ein neuer Entwurf «… (Kopie)», angelegt erst mit «Speichern»), <strong>Als Vorlage speichern</strong> (der Newsletter bleibt, wie er ist; die Vorlage steht unter «Vorlagen»), <strong>Löschen …</strong> nur bei einem Entwurf oder einer Vorlage. Eine Vorlage bietet <strong>Neuer Newsletter aus Vorlage</strong>. Ein Newsletter im Versand hat kein ⋮. Sein Fenster zeigt den Stand.</p>
