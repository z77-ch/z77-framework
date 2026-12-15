<?php
/**
 * Help for Service › Logs (ADR-048, HELP-003) — attached by `LogFileController::listAction()` with
 * `toolbar: true`. Static text, no context.
 */
?>
<h3>Logs</h3>
<p>Die Logdateien der Installation herunterladen: technische Fehler, Anmeldungen, Formulare, API, KI-Assistent. Die zuletzt geschriebene Datei steht oben. Hier wird nichts geändert und nichts gelöscht.</p>
<ul>
    <li><strong>Herunterladen</strong>: auf den Pfeil am Anfang der Zeile klicken. Die Datei lässt sich mit jedem Texteditor öffnen, die neuesten Einträge stehen unten.</li>
    <li><strong>Technische Fehler</strong> (<code>php-error.log</code>): hier steht der Grund, wenn eine Seite einen Fehler 500 zeigt.</li>
    <li>Anmeldungen und Formulare liest du bequemer im Backend: Stammdaten › System › <strong>Anmeldeprotokoll</strong> und Service › <strong>Formular-Protokoll</strong>.</li>
    <li>Eine Datei über 500 MB lässt sich nur per SFTP holen.</li>
    <li>Die Rohdaten der Statistik stehen nicht in der Liste: Sie werden nach 7 Tagen gelöscht.</li>
</ul>
<p>Die Dateien enthalten Personendaten wie IP-Adressen. Gib sie nicht weiter und lösche sie auf deinem Computer, wenn du sie nicht mehr brauchst. Nur Super-User sehen diese Seite.</p>
