<?php
/**
 * Base knowledge of the KI-Assistent (ADR-055): the newsletter end to end — subscribers and the
 * Sperrliste, writing, testing, sending, planning, following a send, failed recipients, closing.
 * Not attached to a screen: the help index finds every `*.help.tpl.php` under the module's
 * templates. Static text, no context. Facts: ADR-062, newsletter-bauplan.md.
 */
?>
<h3>Newsletter: schreiben, senden, nachverfolgen</h3>
<p>Einen Newsletter an die Marketing-Datensätze oder an eine Liste des Projekts senden, testen, planen, den Versand verfolgen, fehlgeschlagene Empfänger erneut senden, Adressen sperren und Abmeldungen.</p>

<h4>1. Wo</h4>
<p>Im Bereich <strong>Newsletter</strong>: <strong>Newsletter</strong> (die Liste, jeder Newsletter in einem Fenster), <strong>Marketing-Datensätze</strong> (jede Adresse mit ihrer Antwort zu Werbung, und die Sperrliste) und <strong>Anmeldungen</strong> (wer sich auf der Website angemeldet hat und ob er es bestätigt hat). Schreiben und senden darf jede Person mit Backend-Zugang (Rolle Redaktor). Anmeldungen, Postausgang und Jobs sieht im Normalfall nur der Admin.</p>

<h4>2. Schreiben und testen</h4>
<p>Newsletter › Newsletter → <strong>+ Newsletter</strong> › <strong>Wie letzter Newsletter</strong> (oder Leer / Aus Vorlage … / Aus Newsletter …). Im Fenster Betreff, Kurztext neben dem Betreff und Blöcke schreiben, <strong>Speichern</strong>. Der neue Newsletter wird erst damit angelegt; wer vorher schliesst, hinterlässt nichts. Rechts steht die Vorschau für einen Empfänger. <strong>Testmail …</strong> schickt sofort eine Mail an eine Adresse, mit den Daten des Vorschau-Empfängers; ihre Links ändern nichts.</p>

<h4>3. Empfänger</h4>
<p>Reiter «Empfänger»: die Quelle (die Marketing-Datensätze, mit den Filtern Rolle und Gruppe, oder eine Quelle des Projekts) und die Art. <strong>Werbung mit Einwilligung</strong> bekommt nur, wer ja gesagt hat; eine <strong>Mitteilung (keine Werbung)</strong> bekommen auch «nein» und «nie gefragt». Unzustellbare Adressen und solche ohne Marketing-Datensatz bekommen nichts. Die Liste darunter zeigt, wer die Mail bekäme, und bei den andern unter «Hinweis», warum nicht; einzelne Empfänger lassen sich mit ihrem Kästchen ausschliessen, alle auf einmal mit «Alle auswählen» im Kopf der Liste.</p>

<h4>4. Senden oder planen</h4>
<p><strong>Senden …</strong> prüft alles und zeigt die Zahl, die Dauer, Warnungen und Fehler. Grün «448 E-Mails senden» sendet zur Zeit im Feld «Senden am» (vorgeschlagen: in 5 Minuten); «Sofort senden» wartet nicht. Hinaus gehen die Mails im Hintergrund, im Tempo des Postausgangs (z. B. 10 pro Minute). Auf einem Testserver gehen alle Mails an eine Testadresse («Testversand»).</p>

<h4>5. Den Versand verfolgen</h4>
<p>Reiter «Versand»: die Statuskarte (wird versendet x von n, noch etwa N Minuten) und alle Empfänger mit Stand. Fehlgeschlagene: <strong>erneut senden</strong>, <strong>an andere Adresse senden</strong> oder <strong>Adresse sperren</strong>. <strong>Versand abbrechen …</strong> hält an, <strong>Versand fortsetzen</strong> schickt den Rest später. Das Dashboard meldet Newsletter mit fehlgeschlagenen Empfängern und einen Versand, der nicht läuft.</p>

<h4>6. Abschliessen</h4>
<p>Hat der Newsletter persönliche Links (Button oder Bild mit Empfänger-Link, z. B. zur Bestellseite), führen sie bis «Links gültig bis …» oder bis <strong>Abschliessen …</strong> dorthin; danach nicht mehr. Ohne solche Links gibt es nichts abzuschliessen.</p>

<h4>7. Abmelden</h4>
<p>Jede Werbemail hat unten «Abmelden». Wer sich abmeldet, steht danach auf der Sperrliste und bekommt keinen Werbe-Newsletter mehr, bis er selbst wieder zustimmt.</p>
