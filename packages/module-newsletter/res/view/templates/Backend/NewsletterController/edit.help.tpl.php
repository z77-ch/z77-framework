<?php
/**
 * Help of the newsletter window (ADR-048) — attached by `NewsletterControllerTrait::newsletterWindow()`,
 * opened with «Hilfe» in the title bar or F1. A general part (the flow, the action row by state)
 * and a section per field (`data-help-field` = the field's `name`, or its `data-help-key` for the
 * rest — the section itself always carries `data-help-field`, core.js help looks for nothing else).
 * The window itself carries no explanations (backend-screen.md: hint text only the bare minimum).
 * Also prompt material of the KI-Assistent (ADR-055). Facts: ADR-062, newsletter-bauplan.md.
 */
?>
<h3>Newsletter-Fenster</h3>
<p>Ein Newsletter in drei Reitern: <strong>Inhalt</strong> (Betreff, Blöcke, Vorschau), <strong>Empfänger</strong> (Quelle und Liste) und <strong>Versand</strong> (Stand, wer was bekam). <strong>Speichern</strong> speichert Inhalt und Empfänger zusammen; es gilt auf allen Reitern.</p>
<p>Ein neuer Newsletter wird erst mit dem ersten <strong>Speichern</strong> angelegt — vorher gibt es ihn nicht: × schliesst ohne Spuren, «Testmail …» und «Senden …» sind noch grau («Erst nach dem ersten Speichern»), der Reiter «Versand» fehlt, und Blöcke mit Bild erscheinen in der Vorschau erst nach dem Speichern.</p>
<p>Der übliche Weg: Inhalt schreiben → Speichern → <strong>Testmail …</strong> an sich selbst → <strong>Senden …</strong>. Beide nehmen den gespeicherten Stand: solange im Fenster etwas nicht gespeichert ist, sind sie grau und warten — zuerst <strong>Speichern</strong>. «Senden …» rechnet die Empfängerliste neu, prüft alles und zeigt, an wie viele die Mail geht und wie lange es dauert; der grüne Knopf «448 E-Mails senden» sendet zur Zeit im Feld «Senden am». Was das Senden sperrt, steht dort als Fehler; Warnungen (z. B. ein leerer Platzhalter) werden nur gezeigt.</p>
<p>Ab <strong>Geplant</strong> ist der Inhalt eingefroren: kein «Speichern» mehr; rechts steht die Mail, wie sie hinausgeht, und <strong>Kopieren</strong> öffnet einen neuen Entwurf daraus (angelegt mit «Speichern»). Geplant: <strong>Planung aufheben</strong> macht wieder einen Entwurf daraus. Im Versand: <strong>Versand abbrechen …</strong> — wer noch nicht dran war, bekommt nichts; <strong>Versand fortsetzen</strong> schickt diese Empfänger später mit demselben Inhalt. Gesendet: <strong>Kopieren</strong> macht einen neuen Entwurf; <strong>Abschliessen …</strong> und <strong>Links gültig bis …</strong> gibt es nur, wenn der Newsletter persönliche Links hat (Button oder Bild mit einem Empfänger-Link) — nach dem Abschliessen führen sie nicht mehr zur Seite des Projekts. Sonst schliesst der Newsletter zur eingestellten Zeit von selbst.</p>
<h4>Versand</h4>
<p>Oben die Statuskarte: ein Satz, solange versendet wird mit Balken und der ungefähren Restzeit; sie läuft ohne Neuladen mit. Darunter alle Empfänger, die Fehlgeschlagenen zuerst. Gibt es welche, steht darüber grün <strong>n fehlgeschlagene erneut senden</strong>. Das ⋮ einer fehlgeschlagenen Zeile: <strong>Erneut senden</strong>, <strong>An andere Adresse senden …</strong> (gleiche Mail, gleicher Link), <strong>Adresse sperren</strong> (auf die Sperrliste unter Newsletter › Marketing-Datensätze, als unzustellbar — sie bekommt keinen Newsletter mehr).</p>
<p>«Der automatische Versand läuft nicht» heisst: auf diesem Server läuft der Hintergrund-Versand nicht (oder ist ausgeschaltet) — die Mails warten. Bitte die Betreuung der Installation benachrichtigen. «Testversand»: auf einem Testserver gehen alle Mails an eine Testadresse.</p>

<section data-help-field="title">
<h3>Titel</h3>
<p>Nur intern, für die Liste — die Empfänger sehen ihn nicht.</p>
</section>

<section data-help-field="subject">
<h3>Betreff</h3>
<p>Die Betreffzeile der Mail. Platzhalter wie {vorname} sind erlaubt. Ohne Betreff wird nicht gesendet.</p>
</section>

<section data-help-field="preheader">
<h3>Kurztext neben dem Betreff</h3>
<p>Der kurze graue Text, den die meisten Mailprogramme in der Liste des Posteingangs neben oder unter dem Betreff zeigen — ein zweiter Satz, der zum Öffnen einlädt, z. B. «Diese Woche: frische Kirschen und der neue Liefertag». In der Mail selbst ist er nicht zu sehen.</p>
<p>Kurz halten: etwa 40 bis 90 Zeichen; was länger ist, schneidet das Mailprogramm ab. Freiwillig — leer zeigt das Mailprogramm stattdessen den Anfang der Mail.</p>
</section>

<section data-help-field="placeholders">
<h3>Platzhalter</h3>
<p>Ein Klick auf einen Platzhalter kopiert ihn; im Text einfügen (Ctrl+V). In der Mail steht dafür der Wert des Empfängers: <strong>{name}</strong> immer, {briefanrede} bei Abonnenten und Kontakten (ohne eigene Briefanrede steht dort «Guten Tag»), {vorname} und weitere nur, wenn die gewählte Quelle sie liefert. In einer Adresse (URL) gibt es keine Platzhalter — dafür haben Button und Bild den <strong>Empfänger-Link</strong>. Ein unbekannter Platzhalter wird beim Speichern angenommen, sperrt aber das Senden (der Block wird genannt).</p>
</section>

<section data-help-field="blocks">
<h3>Blöcke</h3>
<p>Die Mail besteht aus Blöcken: Überschrift, Text, Bild, Bild + Text, Spalten, Button, Trennlinie — dazu die Blöcke des Projekts («aus dem Projekt»). <strong>+ Block</strong> fügt einen an, ↑ ↓ verschieben, × entfernt. Text kennt fett, kursiv und Links. Ein Bild kommt aus dem Drive und braucht eine Bildbeschreibung. <strong>Empfänger-Link</strong> (Button, Bild, Spalte): ein persönlicher Link je Empfänger auf eine Seite des Projekts (z. B. die Bestellseite) oder, mit <strong>Werbung ein- / ausschalten</strong>, auf die Seite, wo der Empfänger Werbung selbst ein- oder ausschaltet (einschalten bis 60 Tage nach dem Versand); sonst eine Adresse für alle.</p>
<p><strong>Spalten</strong>: genau zwei Spalten nebeneinander, je mit Bild (optional), Überschrift, Text und Link — ein neuer Block bekommt sie mit zweimal <strong>+ Eintrag</strong>. Der Link hängt am Bild, ohne Bild an der Überschrift. Die Spalten bleiben auch auf dem Handy nebeneinander und werden dort schmaler; kurze Texte lesen sich darum am besten.</p>
</section>

<section data-help-field="preview">
<h3>Mail anzeigen für</h3>
<p>Die echte Mail für einen Empfänger aus der Liste — seine Anrede, seine Werte. Die Auswahl zeigt sie für einen anderen. Die Vorschau zeigt die gespeicherte Fassung; nach «Speichern» ist sie neu. Ungespeichertes geht beim Wechsel des Empfängers verloren — vorher speichern.</p>
</section>

<section data-help-field="source">
<h3>Quelle</h3>
<p>Woher die Empfänger kommen. <strong>Abonnenten</strong> liefert das Framework: alle, die bei Newsletter › Marketing-Datensätze «ja» stehen haben; das Projekt kann eigene Quellen haben, z. B. «Kunden eines Laufs» mit Lieferlauf und Route.</p>
<p><strong>Kontakte</strong> (wenn die Installation Kontakte hat): alle aktiven Kontakte, mit <strong>Rolle</strong> nur die einer Rolle, mit <strong>Gruppe</strong> nur die einer Kontaktgruppe. Die Mail geht an die Adresse vom Typ «Newsletter», sonst an die Hauptadresse, sonst an die E-Mail des Kontakts; ohne E-Mail-Adresse bleibt der Kontakt in der Liste, ausgeschlossen mit «keine E-Mail-Adresse». Teilen sich mehrere Kontakte eine Adresse (eine Firma und ihre Kontaktperson), geht nur eine Mail dorthin. Eingewilligt hat, wer im Kontakt eine Einwilligung eingetragen hat.</p>
<p><strong>Members</strong> (wenn die Installation Member-Konten hat): alle aktiven Member-Konten, ohne weitere Felder. Ein Konto hält keine Einwilligung und keine Kundenbeziehung fest — an Members geht nur eine <strong>Mitteilung</strong>; mit einer Werbe-Art steht jeder als «keine Einwilligung» in der Liste.</p>
<p>Eine andere Quelle wählen: ihre Felder stehen sofort darunter, die <strong>Art</strong> springt auf die der neuen Quelle, die Liste folgt. Gespeichert ist die Wahl erst mit <strong>Speichern</strong> — es übernimmt Quelle, Art und Parameter; bis dahin steht «Nicht gespeichert» unter den Feldern.</p>
<p>Eine <strong>Vorlage</strong> hat keine Empfängerliste: Quelle und Parameter gehen in jeden Newsletter aus der Vorlage mit. Nach dem Versand sind die Empfänger eingefroren — wer was bekam, steht unter <strong>Versand</strong>.</p>
</section>

<section data-help-field="p-role">
<h3>Rolle</h3>
<p>Nur bei der Quelle «Kontakte»: <strong>Alle Kontakte</strong> oder nur die Kontakte mit einer Rolle, z. B. «Debitor» (Kunden) oder «Kreditor» (Lieferanten) — welche Rollen es gibt, hängt von der Installation ab. Die Rolle wählt nur, wen der Newsletter erreichen soll. Wer als Kunde gilt, hängt nicht von ihr ab: ein aktives Debitor- oder Kreditorprofil genügt, auch unter «Alle Kontakte».</p>
</section>

<section data-help-field="p-group">
<h3>Gruppe</h3>
<p>Nur bei der Quelle «Kontakte»: <strong>Alle Gruppen</strong> oder nur die Kontakte einer Kontaktgruppe (Stammdaten › Kontakte › Kontaktgruppen). Eine Gruppe steht mit ihrem Pfad in der Liste, z. B. «Kunden › Schweiz › Deutsch», und schliesst ihre Untergruppen ein: «Kunden» erreicht auch die Kontakte in «Kunden › Schweiz».</p>
<p>Mit einer <strong>Rolle</strong> zusammen gilt beides: «Debitor» und «Kunden › Schweiz» erreicht nur die Debitoren dieser Gruppe.</p>
<p>Die Mitglieder zählen, wie sie beim Senden sind — bei einem geplanten Versand zum geplanten Zeitpunkt; was danach in der Gruppe ändert, betrifft einen gesendeten Newsletter nicht mehr. Wird die gewählte Gruppe gelöscht, sendet der Newsletter nicht: «Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.»</p>
</section>

<section data-help-field="basis">
<h3>Art</h3>
<p>Was der Newsletter ist — jeder Newsletter sagt es, bei jeder Quelle:</p>
<p><strong>Werbung mit Einwilligung</strong>: Werbung an alle, die ausdrücklich eingewilligt haben (Abonnenten zum Beispiel). <strong>Werbung an Kunden</strong>: Werbung für eigene, ähnliche Angebote an bestehende Kunden — ohne Einwilligung erlaubt, weil jede Mail die Abmeldung anbietet; wer eingewilligt hat, bekommt sie auch. <strong>Mitteilung (keine Werbung)</strong>: eine Nachricht ohne Werbung (Betriebsferien, geänderte Bedingungen, ein Liefertermin) — sie geht an alle, die die Quelle liefert, ohne Abmeldelink.</p>
<p><strong>Quelle</strong> und ihre Felder (z. B. eine Rolle) sagen, <strong>wen</strong> der Newsletter erreichen soll; <strong>Art</strong> sagt, <strong>was</strong> er ist. Wer ihn nach der Art nicht bekommen darf, bleibt in der Liste, ausgeschlossen mit dem Grund «keine Einwilligung» oder «keine Kundenbeziehung». Wer eingewilligt hat oder Kunde ist, weiss die Quelle: Abonnenten haben eingewilligt; bei der Quelle «Kontakte» gilt als Kunde, wer ein aktives Debitor- oder Kreditorprofil hat — also auch ein Lieferant. Nur Kunden erreicht die Rolle «Debitor».</p>
<p>Ein neuer Newsletter beginnt mit der Art seiner Quelle, im Zweifel «Werbung mit Einwilligung» (die sichere Seite). Wer eine Mitteilung an alle schicken will, stellt die Art auf «Mitteilung» — sonst stehen fast alle als «keine Einwilligung» in der Liste, und die Zahlenzeile sagt es.</p>
<p><strong>Abmelden</strong>: wer sich abmeldet, bekommt keine Werbung mehr — weder «mit Einwilligung» noch «an Kunden»; Mitteilungen bekommt er weiter. Rückgängig machen kann das nur die Person selbst; auch eine später erfasste Einwilligung hebt die Abmeldung nicht auf (die Liste zeigt «abgemeldet»).</p>
<p>Ob ein Inhalt Werbung ist, entscheidet der Absender — das Programm kann es nicht prüfen; im Zweifel eine Werbung wählen. Der Senden-Dialog nennt die Art noch einmal.</p>
</section>

<section data-help-field="live">
<h3>Empfängerliste</h3>
<p>Die Liste wird beim Öffnen gerechnet und folgt den Feldern darüber: nach jeder Änderung der Quelle oder eines Feldes zeigt sie, wen diese Werte ergeben — auch bevor gespeichert ist («Stand 10:42», <strong>Aktualisieren</strong> rechnet mit den Werten der Felder neu); beim Senden wird sie ohnehin neu gerechnet und eingefroren. Kann die Quelle die Werte nicht lesen (ein Pflichtfeld fehlt, eine Wahl passt nicht), steht ihr Grund an Stelle der Liste. Eine leere Liste ist kein Fehler, nur senden lässt sie sich nicht. Die Zahlenzeile sagt, wer die Mail bekommt und wer nicht und warum. Das Kästchen vorne in der Zeile wählt, wer die Mail bekommt: angekreuzt = bekommt sie, leer = ausgeschlossen. Ein Klick gilt sofort, ohne Speichern — gemerkt über E-Mail und Referenz, also auch nach dem Aktualisieren. <strong>Alle auswählen</strong> (das Kästchen im Kopf der Liste) kreuzt alle Empfänger der Liste an oder nimmt alle heraus — in einem Schritt. Hat die Liste mehrere Seiten, gilt es für alle Seiten, nicht nur für die sichtbare; ist eine Spalte durchsucht, nur für die gefundenen. Ein halb gefülltes Kästchen heisst: ein Teil ist ausgewählt. Solange Quelle oder Felder nicht gespeichert sind, sind die Kästchen gesperrt: zuerst <strong>Speichern</strong>. Gesperrte Adressen bekommen nie einen Newsletter, abgemeldete keine Werbung — ihr Kästchen ist gesperrt, auch «Alle auswählen» ändert sie nicht (Grund unter «Hinweis»). Ausgeschlossene stehen am Ende. «{vorname} leer» ist ein Hinweis; die Warnung dazu kommt im Senden-Dialog.</p>
</section>

<section data-help-field="sender">
<h3>Senden als</h3>
<p>In wessen Namen der Newsletter geht — eine deiner Absender-Angaben (System › Benutzer, dein User › «Absender für E-Mails»); vorgewählt ist die erste. Die Empfänger sehen den Anzeigenamen als Absender, ihre Antwort geht an die gewählte Adresse. Die Absender-Adresse selbst bleibt die des eingerichteten Mail-Kontos, damit die Mails nicht als Spam gelten. Die Testmail trägt denselben Absender.</p>
<p>Hast du keine Absender-Angabe, steht «Erfasse zuerst eine E-Mail an deinem User.» und es gibt keinen Knopf — weder für den Newsletter noch für die Testmail. Gewählt wird beim Senden: ein kopierter Newsletter übernimmt den Absender nicht, ihn signiert, wer ihn sendet. Geplant gilt der beim Planen gewählte Absender; «Erneut senden» und «Versand fortsetzen» behalten den des Versands.</p>
</section>

<section data-help-field="at">
<h3>Senden am</h3>
<p>Wann der Newsletter hinausgeht. Vorgeschlagen ist jetzt plus 5 Minuten; Datum und Zeit anpassen, dann der grüne Knopf <strong>… E-Mails senden</strong>. <strong>Sofort senden</strong> wartet nicht auf die Zeit im Feld. Ist die Zeit beim Klick schon vorbei, steht ein neuer Vorschlag da. Danach zeigt das Fenster den Reiter «Versand», und der Newsletter steht in der Liste unter <strong>Geplant / Versand</strong>. Zur Zeit wird die Liste neu gerechnet; von Hand Ausgeschlossene bleiben draussen. Bis dahin: «Planung aufheben».</p>
</section>

<section data-help-field="links_until">
<h3>Links gültig bis</h3>
<p>Bis wann die persönlichen Links der Mail zur Seite des Projekts führen. Zu dieser Zeit schliesst der Newsletter von selbst ab. Leer: bis «Abschliessen …».</p>
</section>
