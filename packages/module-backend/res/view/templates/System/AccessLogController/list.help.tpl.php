<?php
/**
 * Help for the list «Anmeldeprotokoll» (ADR-048, HELP-003) — what is recorded, how to read a
 * refusal, what is not recorded; a section per search field (`data-help-field` = the column key).
 * Also the KI-Assistent's knowledge (ADR-055): «wer hat sich angemeldet», «Login fehlgeschlagen».
 */
?>
<h3>Anmeldeprotokoll</h3>
<p>Das <strong>Anmeldeprotokoll</strong> zeigt, wer sich im Backend, im Mitgliederbereich und in der App angemeldet hat, welche Anmeldungen abgewiesen wurden und wessen Zugang geändert wurde. Die neuesten Einträge stehen oben. Hier wird nichts geändert.</p>
<ul>
    <li><strong>Ergebnis</strong> (oben): «Erfolgreich» oder «Abgewiesen». Abgewiesene Einträge sind farbig markiert.</li>
    <li><strong>Bereich</strong> (oben): Backend, Mitglieder oder App.</li>
    <li>Einträge werden nach 12 Monaten gelöscht.</li>
    <li>Gibt es sehr viele Einträge, zeigt die Liste nur die neuesten und sagt es. Die Suche findet dann auch nur diese.</li>
</ul>
<h4>Abgewiesene Anmeldungen lesen</h4>
<ul>
    <li><strong>Einzelne falsche Passwörter</strong> sind normal, jeder vertippt sich.</li>
    <li><strong>Viele abgewiesene Anmeldungen</strong> in kurzer Zeit deuten auf einen Angriff. Wer dann eine E-Mail erhält, steht unter Service › E-Mail beim Eintrag <code>accessAlarm</code>.</li>
    <li><strong>Benutzername unbekannt</strong>: Was eingegeben wurde, steht absichtlich nicht hier. Oft tippt jemand sein Passwort ins falsche Feld.</li>
    <li><strong>Gerät möglicherweise kopiert</strong>: Ein gemerktes Gerät hat sich mit einer alten Kennung gemeldet. Alle Anmeldungen dieses Benutzers wurden beendet. Frage nach und lass ihn das Passwort ändern.</li>
    <li><strong>Weitere nicht protokolliert</strong>: In dieser Stunde gab es so viele abgewiesene Anmeldungen, dass nicht mehr alle aufgezeichnet wurden.</li>
</ul>
<h4>Nicht aufgezeichnet</h4>
<p>Wer welche Seite ansieht, automatische Abmeldungen nach einer Pause und abgelaufene Anmeldelinks von Mitgliedern stehen nicht im Protokoll.</p>
<h4>Spalten</h4>
<p>Mit <strong>Spalten</strong> links im Kopf der Liste wählst du selbst, welche Spalten du siehst. <strong>Zeitpunkt</strong> und <strong>Ereignis</strong> bleiben immer. Mehr dazu in der Hilfe «Listen bedienen».</p>
<section data-help-field="f_at">
<h3>Zeitpunkt</h3>
<p>Wann es geschah. Suche: Tag (<code>15.11.2026</code>), Monat (<code>11.2026</code>) oder Jahr.</p>
</section>
<section data-help-field="f_event">
<h3>Ereignis</h3>
<p>Was geschah. Suche: ein Teil des Textes, zum Beispiel <code>Passwort</code>.</p>
</section>
<section data-help-field="f_user">
<h3>Benutzer</h3>
<p>Um wen es geht. Bei Mitgliedern und in der App steht der heutige Name; ist das Konto gelöscht, steht nur noch die Nummer. Leer, wenn niemand bekannt ist. Suche: ein Teil des Namens.</p>
</section>
<section data-help-field="f_ip">
<h3>IP-Adresse</h3>
<p>Von welcher Internetadresse aus. Suche: ein Teil der Adresse.</p>
</section>
<section data-help-field="f_device">
<h3>Gerät</h3>
<p>Browser und System, wie sie das Gerät selbst angibt. Suche: ein Teil des Textes.</p>
</section>
<section data-help-field="f_detail">
<h3>Detail</h3>
<p>Wie angemeldet wurde oder warum abgewiesen, und wer eine Änderung vorgenommen hat («durch …»). Suche: ein Teil des Textes.</p>
</section>
