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
<p>Oben die Statuskarte: ein Satz, solange versendet wird mit Balken und der ungefähren Restzeit; sie läuft ohne Neuladen mit. Darunter alle Empfänger, die Fehlgeschlagenen zuerst. Gibt es welche, steht darüber grün <strong>n fehlgeschlagene erneut senden</strong>. Das ⋮ einer fehlgeschlagenen Zeile: <strong>Erneut senden</strong>, <strong>An andere Adresse senden …</strong> (gleiche Mail, gleicher Link — die Adresse braucht einen Marketing-Datensatz, bei Werbung ein Ja), <strong>Adresse sperren</strong> (auf die Sperrliste unter Newsletter › Marketing-Datensätze, als unzustellbar — sie bekommt keinen Newsletter mehr).</p>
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
<p>Ein Klick auf einen Platzhalter kopiert ihn; im Text einfügen (Ctrl+V). In der Mail steht dafür der Wert des Empfängers. <strong>{name}</strong> gibt es immer. <strong>{briefanrede}</strong> und <strong>{vorname}</strong> kommen aus dem Marketing-Datensatz; ohne eigene Briefanrede steht dort «Guten Tag», ein fehlender Vorname bleibt leer. Eine Quelle des Projekts kann andere Platzhalter haben. In einer Adresse (URL) gibt es keine Platzhalter — dafür haben Button und Bild den <strong>Empfänger-Link</strong>. Ein unbekannter Platzhalter wird beim Speichern angenommen, sperrt aber das Senden (der Block wird genannt).</p>
</section>

<section data-help-field="blocks">
<h3>Blöcke</h3>
<p>Die Mail besteht aus Blöcken: Überschrift, Text, Bild, Bild + Text, Spalten, Button, Trennlinie — dazu die Blöcke des Projekts («aus dem Projekt»). <strong>+ Block</strong> fügt einen an, ↑ ↓ verschieben, × entfernt. Text kennt fett, kursiv und Links. Ein Bild kommt aus dem Drive und braucht eine Bildbeschreibung. <strong>Empfänger-Link</strong> (Button, Bild, Spalte): ein persönlicher Link je Empfänger auf eine Seite des Projekts (z. B. die Bestellseite) oder, mit <strong>Werbung ein- / ausschalten</strong>, auf die Seite, wo der Empfänger Werbung selbst ein- oder ausschaltet (einschalten bis 60 Tage nach dem Versand); sonst eine Adresse für alle.</p>
<p><strong>Spalten</strong>: genau zwei Spalten nebeneinander, je mit Bild (optional), Überschrift, Text und Link — ein neuer Block bekommt sie mit zweimal <strong>+ Eintrag</strong>. Der Link hängt am Bild, ohne Bild an der Überschrift. Die Spalten bleiben auch auf dem Handy nebeneinander und werden dort schmaler; kurze Texte lesen sich darum am besten.</p>
</section>

<section data-help-field="preview">
<h3>Mail anzeigen für</h3>
<p>Die echte Mail für einen Empfänger aus der Liste — seine Anrede, seine Werte. <strong>Empfänger wechseln</strong> öffnet die Liste aller Empfänger, die sie bekommen: ein Klick in die Liste öffnet die Suche der Spalte, das Häkchen links nimmt den Empfänger. Auch die Testmail nimmt die Daten dieses Empfängers. Die Vorschau zeigt die gespeicherte Fassung; nach «Speichern» ist sie neu. Solange etwas nicht gespeichert ist, lässt sich der Empfänger nicht wechseln. Steht der gewählte Empfänger nicht mehr in der Liste, zeigt die Vorschau einen anderen und sagt es.</p>
</section>

<section data-help-field="source">
<h3>Quelle</h3>
<p>Woher die Empfänger kommen. <strong>Marketing-Datensätze</strong> sind alle Adressen unter Newsletter › Marketing-Datensätze, also auch jeder aktive Kontakt mit einer E-Mail-Adresse. Das Projekt kann eigene Quellen haben, z. B. «Kunden eines Laufs» mit Lieferlauf und Route.</p>
<p>Wer davon die Mail bekommt, sagt bei jeder Quelle der Marketing-Datensatz der Adresse — siehe <strong>Art</strong>. Eine Adresse ohne Datensatz bekommt nichts.</p>
<p>Eine andere Quelle wählen: ihre Felder stehen sofort darunter, die <strong>Art</strong> springt auf die der neuen Quelle, die Liste folgt. Gespeichert ist die Wahl erst mit <strong>Speichern</strong> — es übernimmt Quelle, Art und Parameter; bis dahin steht «Nicht gespeichert» unter den Feldern.</p>
<p>Eine <strong>Vorlage</strong> hat keine Empfängerliste: Quelle und Parameter gehen in jeden Newsletter aus der Vorlage mit. Nach dem Versand sind die Empfänger eingefroren — wer was bekam, steht unter <strong>Versand</strong>. Bei älteren Newslettern steht dort noch die Quelle «Kontakte» oder «Members»; eine Kopie davon nimmt die Marketing-Datensätze.</p>
</section>

<section data-help-field="p-role">
<h3>Rolle</h3>
<p><strong>Alle</strong>, oder nur die Adressen aktiver Kontakte mit einer Rolle, z. B. «Debitor» (Kunden) oder «Kreditor» (Lieferanten) — welche Rollen es gibt, hängt von der Installation ab. Die Rolle wählt nur, wen der Newsletter erreichen soll. Eine Einwilligung ersetzt sie nicht: Auch ein Kunde bekommt Werbung nur mit einem Ja.</p>
</section>

<section data-help-field="p-group">
<h3>Gruppe</h3>
<p><strong>Alle</strong>, oder nur die Adressen aktiver Kontakte einer Kontaktgruppe (Stammdaten › Kontakte › Kontaktgruppen). Eine Gruppe steht mit ihrem Pfad im Feld, z. B. «Kunden › Schweiz», und schliesst ihre Untergruppen ein: «Kunden» erreicht auch die Kontakte in «Kunden › Schweiz». Das Feld öffnet den ganzen Baum: ein Suchfeld findet eine Gruppe auf allen Ebenen, «›» öffnet die nächste Ebene, «×» stellt wieder «Alle» ein.</p>
<p>Mit einer <strong>Rolle</strong> zusammen gilt beides: «Debitor» und «Kunden › Schweiz» erreicht nur die Debitoren dieser Gruppe.</p>
<p>Die Mitglieder zählen, wie sie beim Senden sind — bei einem geplanten Versand zum geplanten Zeitpunkt; was danach in der Gruppe ändert, betrifft einen gesendeten Newsletter nicht mehr. Wird die gewählte Gruppe gelöscht, sendet der Newsletter nicht: «Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.»</p>
</section>

<section data-help-field="basis">
<h3>Art</h3>
<p>Was der Newsletter ist. Davon hängt ab, wer ihn bekommt:</p>
<ul>
    <li><strong>Werbung mit Einwilligung</strong> geht nur an Adressen, bei denen unter Newsletter › Marketing-Datensätze «ja» steht. Auch Kunden bekommen Werbung nur mit einem Ja.</li>
    <li><strong>Mitteilung (keine Werbung)</strong> geht auch an «nein» und «nie gefragt»: eine Nachricht ohne Werbung, z. B. Betriebsferien, geänderte Bedingungen oder ein Liefertermin. Sie hat keinen Abmeldelink.</li>
</ul>
<p>Eine <strong>unzustellbare</strong> Adresse und eine <strong>ohne Marketing-Datensatz</strong> bekommen weder das eine noch das andere.</p>
<p>Wer die Mail nicht bekommt, bleibt in der Liste und steht am Ende, mit dem Grund unter «Hinweis»: «Werbung nicht eingeschaltet» (nie gefragt), «abgemeldet», «unzustellbar», «kein Marketing-Datensatz» oder «manuell ausgeschlossen».</p>
<p>Ein neuer Newsletter beginnt als Werbung, der sicheren Seite. Wer eine Mitteilung an alle schicken will, stellt die Art um. Ob ein Inhalt Werbung ist, entscheidet der Absender; das Programm kann es nicht prüfen. Im Zweifel ist es Werbung. Der Senden-Dialog nennt die Art noch einmal.</p>
<p>Es gilt immer die letzte Antwort: Meldet sich jemand ab, während der Newsletter hinausgeht, bekommt er ihn nicht mehr. «Werbung an Kunden» gibt es nicht mehr; bei älteren Newslettern steht sie noch da, eine Kopie wird zu «Werbung mit Einwilligung».</p>
</section>

<section data-help-field="live">
<h3>Empfängerliste</h3>
<p>Die Liste wird beim Öffnen gerechnet und folgt den Feldern darüber: nach jeder Änderung der Quelle oder eines Feldes zeigt sie, wen diese Werte ergeben — auch bevor gespeichert ist («Stand 10:42», <strong>Aktualisieren</strong> rechnet mit den Werten der Felder neu); beim Senden wird sie ohnehin neu gerechnet und eingefroren. Kann die Quelle die Werte nicht lesen (ein Pflichtfeld fehlt, eine Wahl passt nicht), steht ihr Grund an Stelle der Liste. Eine leere Liste ist kein Fehler, nur senden lässt sie sich nicht. Die Zahlenzeile sagt, wer die Mail bekommt und wer nicht und warum. Das Kästchen vorne in der Zeile wählt, wer die Mail bekommt: angekreuzt = bekommt sie, leer = ausgeschlossen. Ein Klick gilt sofort, ohne Speichern — gemerkt über E-Mail und Referenz, also auch nach dem Aktualisieren. <strong>Alle auswählen</strong> (das Kästchen im Kopf der Liste) kreuzt alle Empfänger der Liste an oder nimmt alle heraus — in einem Schritt. Hat die Liste mehrere Seiten, gilt es für alle Seiten, nicht nur für die sichtbare; ist eine Spalte durchsucht, nur für die gefundenen. Ein halb gefülltes Kästchen heisst: ein Teil ist ausgewählt. Solange Quelle oder Felder nicht gespeichert sind, sind die Kästchen gesperrt: zuerst <strong>Speichern</strong>. Wer die Mail nach der <strong>Art</strong> nicht bekommen darf, dessen Kästchen ist gesperrt; auch «Alle auswählen» ändert das nicht. Der Grund steht unter «Hinweis», und diese Spalte lässt sich durchsuchen: «abgemeldet» zeigt alle Abgemeldeten. Ausgeschlossene stehen am Ende. «{vorname} leer» ist ein Hinweis; die Warnung dazu kommt im Senden-Dialog.</p>
</section>

<h3>Testmail</h3>
<p>Öffnest du «Testmail …» erneut, steht unten die <strong>letzte Testmail</strong> dieses Newsletters: wann sie gesendet wurde und an wen, oder warum nicht. «Gesendet» heisst: der Mail-Server hat sie angenommen. «Nur als Datei abgelegt, nicht verschickt» steht auf einer Installation, die keine Mails verschickt (Entwicklung). Bei Testmails von früher ist das Ergebnis nicht bekannt.</p>

<section data-help-field="sender">
<h3>Senden als</h3>
<p>In wessen Namen der Newsletter geht — eine deiner Absender-Angaben (System › Benutzer, dein User › «Absender für E-Mails»); vorgewählt ist die der letzten Testmail, sonst die erste. Die Empfänger sehen den Anzeigenamen als Absender, ihre Antwort geht an die gewählte Adresse. Die Absender-Adresse selbst bleibt die des eingerichteten Mail-Kontos, damit die Mails nicht als Spam gelten. Die Testmail trägt denselben Absender.</p>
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
