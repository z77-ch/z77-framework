<?php
/**
 * Help of the import window «Adressen einfügen / CSV importieren» (ADR-048) — a general part and a
 * section per field. Also prompt material of the KI-Assistent (ADR-055). Facts: SubscriberImport
 * (MAX_ROWS, MAX_BYTES, readPaste/readCsv, check/apply), ImportPreview.
 */
?>
<h3>Adressen einfügen / CSV importieren</h3>
<p>Von vielen Personen auf einmal ein <strong>Ja</strong> zu Werbung erfassen: Adressen aus der Zwischenablage einfügen (Reiter <strong>Einfügen</strong>) oder eine CSV-Datei hochladen (Reiter <strong>CSV-Datei</strong>). Alle Adressen eines Imports bekommen dieselbe Herkunft.</p>
<p>So geht es:</p>
<ol>
    <li>Adressen einfügen oder Datei wählen, die Herkunft der Einwilligung angeben.</li>
    <li><strong>Prüfen</strong> — liest die Adressen und zeigt, was geschähe. Geschrieben wird noch nichts.</li>
    <li><strong>«n Adressen übernehmen»</strong> — erfasst genau die gezeigten Adressen: die neuen und die bisher nie gefragten. Die Zahl auf dem Knopf ist die Zahl, die wirklich übernommen wird.</li>
</ol>
<p>Hat sich inzwischen etwas geändert (jemand hat sich abgemeldet, ein Kollege hat dieselben Adressen schon importiert), wird nichts geschrieben: Das Fenster zeigt die neue Vorschau, und ein zweiter Klick übernimmt sie. Denselben Import zweimal auszuführen schadet nicht — beim zweiten Mal ist alles «schon ja».</p>

<h3>Die Vorschau</h3>
<ul>
    <li><strong>neu</strong> — die Adresse gibt es hier noch nicht; sie bekommt einen Datensatz mit «ja».</li>
    <li><strong>bisher nie gefragt</strong> — die Adresse steht schon hier, meistens wegen eines Kontakts, und hat nie geantwortet. Ihr Datensatz wird zum Ja. Name, Vorname, Sprache und Briefanrede aus dem Import ersetzen die bisherigen; was im Import fehlt, bleibt.</li>
    <li><strong>schon ja</strong> — hat schon ja gesagt; bleibt unverändert, auch Name, Sprache und Briefanrede.</li>
    <li><strong>auf der Sperrliste (bleiben gesperrt)</strong> — hat nein gesagt oder ist unzustellbar. Ein Import macht daraus nie ein Ja: Ein Nein nimmt nur die Person selbst zurück, eine unzustellbare Adresse wird im Reiter «Sperrliste» freigegeben.</li>
    <li><strong>ungültig</strong> — keine E-Mail-Adresse.</li>
    <li><strong>doppelt</strong> — dieselbe Adresse kommt im Import mehrmals vor; übernommen wird die erste.</li>
</ul>
<p>Unter den Zahlen steht pro übersprungene Zeile, warum («Zeile 12: … steht auf der Sperrliste (abgemeldet) — bleibt gesperrt»).</p>

<section data-help-field="text">
<h3>Adressen</h3>
<p>Eine Adresse pro Zeile, der Name nach einem Komma, Strichpunkt oder Tab: <code>anna.muster@example.ch, Anna Muster</code>. Spalten aus Excel lassen sich direkt einfügen (E-Mail, Name, Sprache). Auch <code>Anna Muster &lt;anna.muster@example.ch&gt;</code> aus einem Mailprogramm geht. Eine Kopfzeile wird übersprungen. Höchstens 10'000 Zeilen auf einmal.</p>
</section>

<section data-help-field="file">
<h3>CSV-Datei</h3>
<p>Eine Datei aus Excel («CSV» speichern) oder einem anderen Programm, getrennt mit Strichpunkt, Komma oder Tab, höchstens 2 MB und 10'000 Zeilen. Die <strong>erste Zeile</strong> muss die Spalten benennen: <strong>E-Mail</strong> (Pflicht), <strong>Vorname</strong> und <strong>Name</strong> (oder Nachname; der Vorname steht im Newsletter beim Platzhalter <code>{vorname}</code>), <strong>Sprache</strong>, <strong>Briefanrede</strong> («Liebe Anna»). Eine Spalte «Anrede» (Herr, Frau) ist nicht die Briefanrede und wird nicht gelesen. Weitere Spalten werden nicht beachtet. Umlaute aus älteren Excel-Dateien werden richtig gelesen.</p>
<p>Nach dem Prüfen ist die Datei gelesen («Gelesen: …»); zum Übernehmen muss sie nicht nochmals gewählt werden.</p>
</section>

<section data-help-field="consent_source">
<h3>Herkunft</h3>
<p>Wo die Personen zugestimmt haben, Werbung zu bekommen — zum Beispiel «Anmeldeliste Markt 2026». Pflicht: ohne Herkunft wird nichts übernommen. Der Zeitpunkt der Einwilligung ist der Klick auf «Übernehmen»; liegt die Zustimmung zurück, kann das Datum in die Herkunft («… vom 12.4.2026»).</p>
</section>

<section data-help-field="language">
<h3>Sprache</h3>
<p>Nur beim Einfügen: die Sprache der Zeilen, die keine eigene nennen. Eine Zeile nennt ihre eigene als letzte Spalte (<code>anna@example.ch, Anna Muster, fr</code>). Eine CSV-Datei bringt die Sprache in ihrer Spalte «Sprache»; fehlt sie oder nennt eine Zeile eine Sprache, die die Website nicht hat, gilt die Standardsprache — die Vorschau sagt es.</p>
</section>
