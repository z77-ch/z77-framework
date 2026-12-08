<?php
/**
 * Help for the bank account window (ADR-048) — a general part and a section per field
 * (`data-help-field` = the name of the field, or its `data-help-key`). Everything the screen
 * does not say stands here (backend-screen.md §5). Also what the KI-Assistent knows (ADR-055).
 */
?>
<h3>Bankkonto</h3>
<p>Ein Bankkonto sagt, <strong>welche IBAN welches Konto der Buchhaltung ist</strong>. Das steht nur hier. Zahlungsarten, die über eine Bank zahlen, verweisen auf das Bankkonto und nehmen ihr Haben-Konto von ihm.</p>
<p>Ein Bankkonto wird nie gelöscht, nur <strong>deaktiviert</strong> (Schalter «Aktiv» in der Liste).</p>
<p>Steht im Fenster ein gelber Hinweis «Zahlungsziel … führt diese IBAN mit Konto …», dann nennt ein Zahlungsziel der Debitoren für dieselbe IBAN ein anderes Konto. Eines von beiden richtigstellen.</p>
<section data-help-field="label">
<h3>Bezeichnung</h3>
<p>Der Name in Listen und Auswahlen, z.B. «Geschäftskonto».</p>
</section>
<section data-help-field="code">
<h3>Kürzel</h3>
<p>Der Schlüssel, den Zahlungsarten speichern: 2–16 Zeichen, Kleinbuchstaben, Ziffern und Bindestrich, mit einem Buchstaben beginnend. Nach dem Anlegen fix.</p>
</section>
<section data-help-field="iban">
<h3>IBAN</h3>
<p>Die IBAN des Kontos bei der Bank. An ihr erkennt z77 beim Einlesen, zu welchem Bankkonto ein Kontoauszug gehört. Sobald ein Kontoauszug eingelesen ist, lässt sie sich nicht mehr ändern — eine neue IBAN ist ein neues Bankkonto.</p>
</section>
<section data-help-field="ledger_account">
<h3>Konto</h3>
<p>Das Konto der Buchhaltung, auf dem diese Bank geführt wird, z.B. 1020. Nur bebuchbare, aktive Konten.</p>
</section>
<section data-help-field="currency">
<h3>Währung</h3>
<p>Immer die Währung der Buchhaltung. Ein Konto in einer anderen Währung kann noch nicht geführt werden; die Zahlungsart dafür behält ihr eigenes Haben-Konto.</p>
</section>
<section data-help-field="statement_import">
<h3>Kontoauszug einlesen</h3>
<p><strong>Ein:</strong> Kontoauszüge dieses Kontos (Datei camt.053 aus dem E-Banking) können unter Finanzen › Bankkonto eingelesen werden. Ohne «Abgleich ab» sind die Bewegungen nur eine Auskunft: wann wurde eine Rechnung bezahlt, wie viele Franken hat die Bank belastet. Verbucht wird dabei nichts.</p>
<p><strong>Wichtig:</strong> gespeichert wird <strong>jede</strong> Bewegung des Kontos — auch private. Sie liegt auf dem Server, die Datei 10 Jahre im Archiv.</p>
<p><strong>Aus:</strong> das Bankkonto ist nur Stamm. Kein Upload, keine neuen Bewegungen. Was schon zugeordnet oder gebucht ist, bleibt; der Abgleich hört auf.</p>
</section>
<section data-help-field="mixed_use">
<h3>gemischt geführt</h3>
<p>Das Konto wird <strong>privat und geschäftlich</strong> geführt. Einschalten, wenn über dieses Konto auch <strong>Privates</strong> läuft — Haushalt, Hypothek, Rente. Nur dann gibt es in «Finanzen › Bankkonto» den Stand «privat», den Knopf «Privat …», die Ansichten «Geschäftlich» und «Privat» und die gelernten privaten Muster.</p>
<p>Ausgeschaltet ist das Konto <strong>rein geschäftlich</strong>: jede Bewegung gehört in die Buchhaltung — sie wird einer Rechnung zugeordnet oder im Fenster der Bewegung mit «Buchen» verbucht. Was noch offen ist, steht unter «Zu prüfen» und hat eine leere «Zuordnung». So können Bank und Fibu nur auseinanderlaufen, wenn etwas noch nicht gebucht ist.</p>
<p>Ausschalten geht nur, solange auf dem Konto nichts privat ist: zuerst die privaten Muster aufheben und von Hand private Bewegungen auf «zu prüfen» setzen.</p>
</section>
<section data-help-field="reconcile_from">
<h3>Abgleich ab</h3>
<p>Ab diesem Tag <strong>führt die Bank die Buchhaltung</strong> für dieses Konto — wenn «Kontoauszug einlesen» ein ist:</p>
<ul>
<li>Jede Bewegung ab diesem Tag ist <strong>geschäftlich</strong>, <strong>privat</strong> oder <strong>zu prüfen</strong>. Nichts ist von selbst privat.</li>
<li>Bei Kreditorenrechnungen, die über dieses Konto bezahlt werden, kommt «Bezahlt am» <strong>nur noch von der Bank</strong>. Von Hand eintippen geht ab diesem Tag nicht mehr.</li>
<li>Der <strong>Abgleich</strong> (Finanzen › Bankkonto, «Abgleich …») vergleicht das Konto der Buchhaltung mit den geschäftlichen Bewegungen.</li>
<li>Der Jahresabschluss und die MWST-Abrechnung sind <strong>gesperrt</strong>, solange der Kontoauszug nicht bis zum Ende eingelesen ist, Bewegungen «zu prüfen» sind oder der Abgleich nicht aufgeht.</li>
</ul>
<p><strong>Leer:</strong> kein Abgleich — alles wie bisher, «Bezahlt am» tippst du von Hand.</p>
<p>Bewegungen <strong>vor</strong> dem Datum sind nur Auskunft. Wähle den Tag, ab dem der Kontoauszug lückenlos eingelesen ist, am einfachsten den ersten Tag eines Geschäftsjahres (z.B. 01.01.2026). Liegt das Datum in der Vergangenheit, bleiben schon verbuchte Rechnungen verbucht: sie finden ihre Bewegung über «Zahlungen suchen …» im Kreditorenjournal, oder der Abgleich zeigt sie als «Buchung ohne Bewegung».</p>
<p>Nach dem Einschalten zeigt «Abgleich …» einmal «Bank … · Fibu … · Differenz …». Das bestätigst du — bei einem Konto, über das auch Privates läuft, ist die Differenz nicht null, und das ist richtig so.</p>
</section>
