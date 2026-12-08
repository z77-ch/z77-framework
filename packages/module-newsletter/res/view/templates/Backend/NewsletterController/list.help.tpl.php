<?php
/**
 * Help of Newsletter › Newsletter (ADR-048, HELP-003: attached by
 * `NewsletterControllerTrait::listAction()` with `toolbar: true`) — the tabs, the action cell, the
 * row menu, the status words. Also prompt material of the KI-Assistent (ADR-055). Facts: ADR-062,
 * newsletter-bauplan.md stage 5.
 */
?>
<h3>Newsletter</h3>
<p>Newsletter schreiben, an eine Empfängerliste senden, den Versand verfolgen und fehlgeschlagene Empfänger erneut senden. Jeder Newsletter öffnet sich in einem Fenster mit den Reitern «Inhalt», «Empfänger» und «Versand».</p>

<h4>Neuer Newsletter</h4>
<p><strong>+ Wie letzter Newsletter</strong> ist der Alltag: Inhalt, Empfängerquelle und ihre Parameter des neusten Newsletters werden kopiert, Titel und Datum sind neu. Im Menü <strong>▾</strong> daneben: <strong>Leer</strong> (ein leerer Entwurf an die Abonnenten), <strong>Aus Vorlage …</strong> und <strong>Aus Newsletter …</strong> (eine Liste zum Auswählen, «Übernehmen» macht einen neuen Entwurf daraus).</p>
<p>Ein neuer Newsletter öffnet sich im Fenster, ist aber noch nicht angelegt: er wird erst mit <strong>Speichern</strong> angelegt und erscheint dann in der Liste. Wer das Fenster vorher mit × schliesst, hinterlässt nichts.</p>

<h4>Reiter</h4>
<ul>
    <li><strong>Entwürfe</strong> — noch nicht gesendet; hier wird geschrieben und getestet.</li>
    <li><strong>Geplant / Versand</strong> — für eine Zeit geplant oder gerade im Versand.</li>
    <li><strong>Gesendet</strong> — versendet oder abgeschlossen.</li>
    <li><strong>Vorlagen</strong> — Inhalte zum Wiederverwenden; eine Vorlage wird nie gesendet.</li>
</ul>

<h4>Status</h4>
<p>Entwurf · Geplant (mit Zeit; «überfällig», wenn der Versand zur Zeit nicht beginnen konnte) · Wird versendet (gesendet / alle) · Versendet (Anzahl), dazu «n fehlgeschlagen» und «Testversand» (alle Mails gingen auf dem Testserver an eine Testadresse) · Abgeschlossen (die persönlichen Links führen nicht mehr zur Seite des Projekts).</p>

<h4>Das Menü ⋮ einer Zeile</h4>
<p><strong>Öffnen</strong>, <strong>Kopieren</strong> (ein neuer Entwurf «… (Kopie)», angelegt erst mit «Speichern»), <strong>Als Vorlage speichern</strong> (der Newsletter bleibt, wie er ist; die Vorlage steht unter «Vorlagen»), <strong>Löschen …</strong> nur bei einem Entwurf oder einer Vorlage. Eine Vorlage bietet <strong>Neuer Newsletter aus Vorlage</strong>. Ein Newsletter im Versand hat kein ⋮ — sein Fenster zeigt den Stand.</p>
