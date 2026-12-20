<?php
/**
 * Help for the form log (geo guard, ADR-048, HELP-003) — attached by
 * `FormLogController::listAction()` with `toolbar: true`. Tallies, outcomes, the country
 * blocklist (Land sperren / Aufheben), the list, retention; a section per search field
 * (`data-help-field` = the column key). Static text, no context. Facts: forms.md, geoip.md,
 * FormLogController, FormLogListing.
 */
?>
<h3>Formular-Protokoll</h3>
<p>Was über die Formulare der Webseite hereinkommt: Spam aus dem Ausland erkennen, ein Land sperren, Sperre aufheben, prüfen ob eine Kontaktanfrage angekommen ist oder abgewiesen wurde.</p>
<p>Aufgezeichnet wird jede Übermittlung an ein öffentliches Formular, dessen Geo-Guard eingeschaltet ist; die Kopfzeile nennt, wie viele Tage sie aufbewahrt wird. Gibt es mehrere Formulare, wählt <strong>Formular</strong> (oben) eines davon; die Auszählung und die Liste zeigen dann nur dieses.</p>

<h4>Auszählung</h4>
<p><strong>Woher</strong> zählt die Übermittlungen pro Land, <strong>Was daraus wurde</strong> pro Ausgang: «Angenommen», «Bot abgewiesen», «Land gesperrt», «Limit erreicht», «Eingabe abgelehnt», «Token ungültig», «Versand scheiterte», «Adress-Drossel», «Herkunfts-Drossel». Gezählt sind alle Einträge, auch wenn die Liste darunter durchsucht ist.</p>

<h4>Land sperren und Sperre aufheben</h4>
<p><strong>Land sperren</strong> neben einem Land öffnet die Rückfrage mit einem <strong>Grund</strong> (Pflicht, vorgeschlagen aus der Auszählung). Danach weisen alle Formulare mit Geo-Guard jede Übermittlung aus diesem Land ab; andere Formulare sind nicht betroffen. Ein Land, das der Datenbestand nicht zuordnen kann, wird nie gesperrt — im Zweifel läuft die Übermittlung durch. Ohne Sperre («Keine Sperre gesetzt.») werden Übermittlungen aus allen Ländern angenommen; das ist der Normalfall — gesperrt wird erst, wenn die Auszählung einen Grund zeigt. <strong>Gesperrte Länder</strong> listet die Sperren mit Grund, Datum und wer; <strong>Aufheben</strong> hebt eine auf.</p>
<section data-help-field="reason">
<h4>Grund</h4>
<p>Warum das Land gesperrt wird; vorgeschlagen ist die Zahl aus der Auszählung. Der Grund steht später in der Sperrliste und in der Rückfrage zum Aufheben — so wird eine Sperre an dem gemessen, was sie begründet hat.</p>
<p>Vorsicht: ein Kunde in den Ferien, hinter einem VPN oder bei einem Anbieter, der über das Ausland routet, sieht aus wie eine Anfrage aus diesem Land. Sperre nur, was die Auszählung belegt — nicht, was plausibel klingt.</p>
</section>

<h4>Protokoll</h4>
<p>Die neuesten Übermittlungen stehen zuoberst, 50 pro Seite. Ein Klick auf einen Eintrag öffnet die Suche dieser Spalte, ein Klick auf den Titel einer Spalte sortiert. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf. Mit <strong>Spalten</strong> wählst du selbst, welche Spalten du siehst; <strong>Zeitpunkt</strong> und <strong>Ausgang</strong> bleiben immer. Mehr dazu in der Hilfe «Listen bedienen».</p>
<p>Gibt es sehr viele Einträge, zeigt die Seite nur die neuesten und sagt es oben. Auszählung und Suche umfassen dann auch nur diese.</p>

<section data-help-field="f_at">
<h4>Zeitpunkt</h4>
<p>Wann das Formular abgeschickt wurde. Suche: Tag (<code>15.11.2026</code>), Monat (<code>11.2026</code>) oder Jahr.</p>
</section>
<section data-help-field="f_form">
<h4>Formular</h4>
<p>Der technische Name des Formulars. Suche: ein Teil des Namens.</p>
</section>
<section data-help-field="f_country">
<h4>Land</h4>
<p>Das Land der Internetadresse als Kürzel, zum Beispiel <code>CH</code>; «unbekannt», wenn der Datenbestand sie nicht zuordnen kann. Suche: der Anfang des Kürzels oder <code>unbekannt</code>.</p>
</section>
<section data-help-field="f_ip">
<h4>Herkunft</h4>
<p>Die Internetadresse (IP-Adresse), von der das Formular kam. Suche: ein Teil der Adresse.</p>
</section>
<section data-help-field="f_outcome">
<h4>Ausgang</h4>
<p>Was aus der Übermittlung wurde, zum Teil mit einem Hinweis dahinter, zum Beispiel «neues Konto». Suche: ein Teil des Textes.</p>
</section>
<section data-help-field="f_identity">
<h4>Identität</h4>
<p>Wer das Formular abgeschickt hat, zum Beispiel die E-Mail-Adresse. Nur dort, wo das Formular sie aufzeichnet; sonst leer. Suche: ein Teil des Textes.</p>
</section>
<section data-help-field="f_origin">
<h4>Über</h4>
<p>Ein technischer Hinweis des Formulars, zum Beispiel woher eine Registrierung kam. Suche: ein Teil des Textes.</p>
</section>

<h4>Wenn etwas fehlt</h4>
<p>Ohne Länder-Datenbestand steht in der Spalte «Land» «unbekannt» und keine Sperre greift; den Datenbestand hält der Job <strong>GeoIP-Datenbank erneuern</strong> aktuell. Ist die Sperrliste unlesbar, steht das rot auf der Seite und die Sperre ist aus, bis die Datei repariert ist. Einträge werden nach der angezeigten Anzahl Tage (Aufbewahrung) vom Job <strong>Formular-Protokoll-Bereinigung</strong> gelöscht, sofern er eingeschaltet ist.</p>
