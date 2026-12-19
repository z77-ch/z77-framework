<?php
/**
 * Help of Service › E-Mail (ADR-048; attached by `EmailSettingsController::listAction()` —
 * a list page, so the trigger stands at the right end of the toolbar slot, HELP-003). The two sections
 * «Formular-Mails» and «Beleg-Mails», the origin badges, the switch, «Übersteuern» /
 * «Anpassen», the ⋮ items and the fields of both edit dialogs (the dialogs are popups and carry
 * no help of their own). Also prompt material of the KI-Assistent (ADR-055). The fields of both
 * dialogs have a section each (`data-help-field` = the field's name without `[…]`), so «?» and F1
 * in a dialog land there; the dialogs carry labels only (backend-screen.md §5, hint sweep 2026-12-08).
 */
?>
<h3>E-Mail-Einstellungen</h3>
<p><strong>Wer die E-Mails eines Formulars bekommt</strong> (Kontaktformular, Besuchsstatistik, Alarme) und <strong>welchen Betreff und Text die Beleg-Mails haben</strong> (Rechnung, Gutschrift, Mahnung, Offerte, Auftragsbestätigung, Lieferschein) — selbst ändern.</p>
<p>Nicht hier eingestellt werden das <strong>Mail-Konto</strong>, über das alle E-Mails hinausgehen (Absenderadresse, Server — das richtet der Entwickler in <code>config/client/mail.inc.php</code> ein), und der persönliche <strong>Absender</strong> («Senden als»: Name, E-Mail, Telefon im Abschluss der Beleg-Mails) — der steht bei deinem Benutzer (Stammdaten › System › Benutzer › Bearbeiten › «Absender für E-Mails»). Was versendet wurde, zeigt Service › Postausgang.</p>

<h3>Woher ein Wert kommt</h3>
<p>Jede Zeile hat eine Vorgabe aus dem System und kann im Backend übersteuert werden. Das Kennzeichen sagt, was gilt:</p>
<ul>
    <li><strong>Config</strong> bzw. <strong>Modul</strong> — es gilt die Vorgabe des Entwicklers bzw. des Moduls.</li>
    <li><strong>Backend</strong> — es gelten die hier gespeicherten Werte.</li>
    <li><strong>Backend inaktiv</strong> — eigene Werte sind gespeichert, aber ausgeschaltet; es gilt die Vorgabe.</li>
</ul>
<p><strong>Übersteuern</strong> (Formular-Mails) bzw. <strong>Anpassen</strong> (Beleg-Mails) öffnet die Vorgabe zum Ändern; das erste <strong>Speichern</strong> legt die eigenen Werte an, eingeschaltet. Danach hat die Zeile einen <strong>Schalter</strong>: aus = die Vorgabe gilt wieder, deine Werte bleiben gespeichert. <strong>⋮ › Bearbeiten</strong> ändert sie, <strong>⋮ › Zurücksetzen</strong> löscht sie nach einer Bestätigung — dann gilt wieder die Vorgabe. Eine Zeile mit «(nicht mehr in der Config)» oder «(kein Modul sendet diese Art mehr)» ist ein Überbleibsel: sie wirkt nicht mehr und lässt sich nur zurücksetzen.</p>
<p>Ist die Übersteuerung ausgeschaltet («inaktiv» oben im Fenster), lassen sich die Werte trotzdem bearbeiten und speichern; wirksam werden sie erst, wenn du sie mit dem Schalter in der Liste einschaltest.</p>

<h3>Formular-Mails: Empfänger, Kopie, Betreff, Routen</h3>
<p>Eine Zeile pro Formular bzw. Meldung, mit den geltenden Empfängern, dem Betreff und der Anzahl Routen. Hier gepflegte Werte übersteuern die Entwickler-Vorgabe (Config), solange die Übersteuerung eingeschaltet ist. Neue Formulare und ihre Vorlagen richtet der Entwickler ein, nicht diese Seite.</p>
<section data-help-field="to">
<h4>Empfänger</h4>
<p>Eine Adresse pro Zeile; mindestens eine.</p>
<p>Steht in der Liste <strong>«kein Empfänger, wird nicht gesendet»</strong>, geht die E-Mail dieses Formulars nicht hinaus: wer das Formular abschickt, bekommt eine Fehlermeldung. Mit <strong>Übersteuern</strong> einen Empfänger erfassen. Bei <strong>«kein Empfänger, nur mit Route gesendet»</strong> gilt das für jede Anfrage ohne passende Route. Bei einer Alarm-Meldung heisst <strong>«kein Empfänger, niemand wird benachrichtigt»</strong>: der Alarm ist nicht eingerichtet — das darf so sein.</p>
</section>
<section data-help-field="cc">
<h4>CC</h4>
<p>Freiwillig, eine Adresse pro Zeile; bekommt eine Kopie.</p>
</section>
<section data-help-field="subject">
<h4>Betreff</h4>
<p>Der Betreff der E-Mail des Formulars.</p>
</section>
<section data-help-field="route_key">
<h4>Routen</h4>
<p>Freiwillig: hat das Formular eine Auswahl (z.B. «Thema»), schickt eine Route die Anfragen mit diesem <strong>Auswahl-Wert</strong> an andere Empfänger (mehrere mit Komma getrennt), wahlweise mit eigenem Betreff. Ohne passende Route gelten Empfänger und Betreff oben. Leere Zeilen werden ignoriert; eine Route löschen heisst ihren Auswahl-Wert leeren. Für mehr Routen speichern und erneut öffnen.</p>
</section>
<section data-help-field="route_to"><p><strong>Empfänger der Route</strong> — eine oder mehrere Adressen, mit Komma getrennt; siehe «Routen».</p></section>
<section data-help-field="route_subject"><p><strong>Betreff der Route</strong> — freiwillig; leer gilt der Betreff oben. Siehe «Routen».</p></section>
<p>Eine <strong>Alarm-Meldung</strong> (z.B. wenn das Backend keine 2FA-Codes annimmt oder eine Adresse das Tageslimit an App-Anmeldecodes erreicht) hat nur Empfänger; ihren Text schreibt das System selbst.</p>

<h3>Beleg-Mails: Betreff, Faktenzeile, Text</h3>
<p>Eine Zeile pro Belegart, die ein Modul per E-Mail sendet (der Abschnitt erscheint nur, wenn es solche gibt): Betreff und Text der E-Mail, mit der ein Beleg (Rechnung, Gutschrift …) an die Rechnungsadresse geht. Hier gepflegte Texte übersteuern die Vorgabe des Moduls, solange sie eingeschaltet sind.</p>
<p>Das Fenster hat einen Block pro Sprache. <strong>Deutsch</strong> ist Pflicht; die anderen Sprachen fallen darauf zurück: fehlt in einer anderen Sprache Betreff oder Text, geht eine E-Mail in dieser Sprache ganz auf Deutsch hinaus.</p>
<section data-help-field="subjects">
<h4>Betreff (Beleg-Mail)</h4>
<p>Höchstens 150 Zeichen; Platzhalter sind erlaubt.</p>
</section>
<section data-help-field="facts">
<h4>Faktenzeile</h4>
<p>Freiwillig; steht fett zuoberst in der E-Mail, z.B. Nummer, Betrag und Fälligkeit. Ein Abschnitt zwischen « · », dessen Platzhalter leer sind, fällt weg.</p>
</section>
<section data-help-field="bodies">
<h4>Text</h4>
<p>Beginnt mit <code>{briefanrede}</code> und bleibt neutral (kein «Sie», kein «du» — die Briefanrede der Adresse bestimmt den Ton); eine Leerzeile beginnt einen neuen Absatz. Gruss und Unterschrift gehören nicht hinein — den Abschluss setzt die E-Mail selbst (siehe unten).</p>
</section>
<p><strong>Platzhalter</strong> — unter den Feldern steht, welche diese Belegart kennt, z.B. <code>{nummer}</code> oder <code>{betrag}</code>; sie werden beim Senden ersetzt.</p>
<p>Den Abschluss setzt die E-Mail selbst: «Diese Nachricht wurde maschinell erstellt. Fragen beantwortet gerne:» mit Name, E-Mail und Telefon des Absenders («Senden als») und die Firmenadresse. Versendet wird über das Mail-Konto der Installation; der Beleg geht als PDF mit. Eine Änderung gilt für E-Mails, die ab jetzt gesendet werden — schon eingereihte behalten ihren Text.</p>

<h3>Noch nicht verfügbar</h3>
<p>Ein <strong>Newsletter</strong> (eine E-Mail an viele Empfänger) wird unter Newsletter › Newsletter geschrieben und versendet, sofern das Newsletter-Modul installiert ist. Er geht mit derselben Absenderadresse und über denselben Postausgang wie alle anderen E-Mails.</p>
