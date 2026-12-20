<?php
/**
 * Help for the list «Kontenplan» (ADR-048, HELP-003: «Hilfe» at the right end of the toolbar) —
 * what the chart is for, the tabs, the search per field, the filter, the row anatomy and the rules of
 * the account window. The window carries labels only (backend-screen.md §5) and shows THIS help
 * behind «Hilfe» in its title bar; F1 in a field opens its section (`data-help-field` = the field's
 * `name`; the search fields `f_number` / `f_name`).
 * Also the KI-Assistent's knowledge (ADR-055).
 */
?>
<h3>Kontenplan</h3>
<p>Der <strong>Kontenplan</strong>: alle Konten der Buchhaltung, nach Klassen, Gruppen und Nummern geordnet. Hier legst du ein Konto an, benennst es um, ordnest es einer Gruppe zu oder schaltest es aus.</p>
<p>Jede Buchung im Journal, jede Rechnung und jeder Beleg bucht auf Konten dieses Plans.</p>
<h4>Reiter</h4>
<p><strong>Alle</strong> zeigt alle Klassen untereinander, jede mit ihrem Kopf (Nummer, Name, Anzahl Konten und Stift). Die Reiter <strong>1 Aktiven</strong> bis <strong>9 Abschluss</strong> zeigen je eine Klasse; ihr voller Name steht im Tooltip des Reiters.</p>
<p>Innerhalb einer Klasse gliedern Gruppen den Plan: eine Gruppe, die nur Gruppen enthält, ist eine Überschrift und immer offen; eine Gruppe mit Konten klappt auf und zu (Pfeil oder Klick auf Nummer und Name der Gruppe). <strong>Alle öffnen</strong> und <strong>Alle schliessen</strong> in der Werkzeugzeile klappen alle Gruppen auf einmal.</p>
<h4>Suchen pro Feld</h4>
<p>Ein Suchfeld gibt es nicht — gesucht wird pro Feld wie in jeder Liste: ein Klick auf die Nummer oder den Namen eines Kontos öffnet die Suche dieses Felds. Gesucht wird im offenen Reiter — in «Alle» im ganzen Kontenplan. Die Treffer stehen mit ihrem Pfad (Klasse, Gruppe); die Gruppen darüber sind offen, die Zahl oben rechts nennt die Treffer. Findet die Suche eine Gruppe, zeigt sie deren Konten mit. <strong>Zurücksetzen</strong> hebt die Suche auf.</p>
<section data-help-field="f_number">
<h4>Nr. suchen</h4>
<p>Von vorne: «220» findet die Gruppe 220 und die Konten 2200, 2201 … — nur Ziffern.</p>
</section>
<section data-help-field="f_name">
<h4>Bezeichnung suchen</h4>
<p>Nach Wortteilen, gross oder klein egal: «ford lief» findet «Forderungen aus Lieferungen und Leistungen». Mit «Nr.» zusammen muss beides passen.</p>
</section>
<h4>Filter Aktive / Alle / Inaktive</h4>
<p>Der Filter in der Werkzeugzeile beginnt auf <strong>Aktive</strong>. Unter <strong>Alle</strong> ist ein ausgeschaltetes Konto grau und durchgestrichen, unter <strong>Inaktive</strong> stehen nur die ausgeschalteten.</p>
<ul>
    <li><strong>+ Konto</strong> legt ein Konto oder eine Gruppe an; der <strong>Stift</strong> vorne auf der Zeile öffnet das Konto (oder die Gruppe, die Klasse) im Fenster zum Bearbeiten. Gelöscht wird ein Konto nie — Buchungen verweisen darauf; ausschalten genügt.</li>
    <li>Der <strong>Schalter</strong> vorne auf der Zeile ist «Aktiv» und wirkt sofort: ein ausgeschaltetes Konto wird für neue Buchungen nicht mehr angeboten, bestehende Buchungen behalten es.</li>
    <li><strong>Nur Modul</strong> — ein Sammelkonto, auf das nur ein Modul bucht (z.B. 1100 Debitoren); eine Buchung von Hand wird darauf abgelehnt.</li>
    <li><strong>Nur MWST</strong> — ein MWST-Konto des Mandanten (geschuldete MWST, die beiden Vorsteuerkonten), solange z77 die MWST abrechnet («Abrechnung ab» bis «Abrechnung bis»): darauf stehen nur die Steuerzeilen, die z77 aus den MWST-Codes rechnet — jede andere Zeile wird abgelehnt, von Hand wie aus einem Modul. Welche Konten das sind, legt der Mandant fest (Reiter «Konten»), nicht der Kontenplan; im Fenster steht darum statt des Schalters «Nur durch Module bebuchbar» eine feste Zeile. Das Kennzeichen erscheint, sobald «Abrechnung ab» gesetzt ist — auch wenn der Tag noch kommt; bis dahin sind Buchungen ohne Code noch erlaubt. Das Abrechnungskonto MWST bleibt frei.</li>
    <li><strong>Nicht auf Belegen</strong> — ein Ertragskonto, das in Rechnungen und Gutschriften nicht als Konto einer Position angeboten wird (z.B. Erlösminderungen).</li>
    <li>Eine <strong>Kontoart</strong> hinter dem Namen (z.B. «Ertrag» bei 6950 Finanzertrag) — das Konto hat eine andere Art als seine Gruppe. Das ist erlaubt, der KMU-Kontenplan mischt die Arten.</li>
</ul>

<h3>Leerer Kontenplan: KMU-Kontenrahmen übernehmen</h3>
<p>Solange der Kontenplan leer ist, bietet die Liste <strong>«KMU-Kontenrahmen übernehmen …»</strong> an: der Schweizer KMU-Kontenrahmen mit den Klassen 1–9, ihren Haupt- und Untergruppen und den gebräuchlichen Konten als Ausgangslage. Oder du legst die Konten einzeln an (<strong>+ Konto</strong>). Danach ergänzt, benennst und deaktivierst du Konten nach Bedarf. Sobald ein Konto existiert, verschwindet das Angebot.</p>
<p>Eine Installation, die ihren bisherigen Kontenplan übernimmt, braucht diesen Schritt nicht.</p>

<h3>Konto anlegen und bearbeiten</h3>
<section data-help-field="number">
<h4>Kontonummer</h4>
<p>Nur Ziffern, höchstens 10, z.B. 1020. Nach dem Anlegen fix: Einstellungen, Belege und Buchungen nennen das Konto mit seiner Nummer.</p>
</section>
<section data-help-field="name">
<h4>Bezeichnung</h4>
<p>Der Name, z.B. «Bankguthaben». Jederzeit änderbar.</p>
</section>
<section data-help-field="type">
<h4>Kontoart</h4>
<p>Aktiven, Fremdkapital, Eigenkapital (Bilanz) oder Aufwand, Ertrag (Erfolgsrechnung). Sie entscheidet, wo das Konto in Bilanz und Erfolgsrechnung steht. Gesperrt, sobald das Konto eine Buchung in einem abgeschlossenen Geschäftsjahr hat — dann ein neues Konto mit der richtigen Art anlegen und den Saldo umbuchen.</p>
</section>
<section data-help-field="postable">
<h4>Bebuchbar</h4>
<p>«Ja — Konto» oder «Nein — Gruppe». Eine Gruppe sammelt Konten und trägt selbst keine Buchungen. Ein Konto mit Buchungen kann keine Gruppe mehr werden.</p>
</section>
<section data-help-field="parent_id">
<h4>Gruppe</h4>
<p>Die übergeordnete Gruppe, unter der das Konto eingerückt steht. «keine (oberste Ebene)» für eine Klasse wie «1 Aktiven».</p>
<p>Das Feld öffnet die Gruppen des Kontenplans: ein Suchfeld findet eine Gruppe nach Nummer oder Bezeichnung auf allen Ebenen, «›» öffnet die nächste Ebene, «×» stellt das Konto auf die oberste Ebene. Eine Gruppe kann nicht unter sich selbst oder einer ihrer Untergruppen stehen; darum fehlen diese in der Auswahl.</p>
</section>
<section data-help-field="active">
<h4>Aktiv</h4>
<p>Ein ausgeschaltetes Konto wird für neue Buchungen, Rechnungen und Belege nicht mehr angeboten; bestehende Buchungen behalten es. Wieder einschalten geht jederzeit. Der Schalter vorne auf der Zeile wirkt sofort, der im Fenster mit «Speichern».</p>
<p>Ein Konto, das ein Modul fest braucht, lässt sich nicht ausschalten: der Schalter ist an und gesperrt, daneben steht, wer es braucht — z.B. «Debitoren» (das Sammelkonto 1100), «Bankkonten» (das Konto eines eingeschalteten Bankkontos), «MWST» (die MWST-Konten des Mandanten), «Belege» (das Konto einer Zahlungsart). Erst wenn das Modul ein anderes Konto nennt, ist der Schalter wieder frei.</p>
</section>
<section data-help-field="selectable_on_documents">
<h4>Auf Belegen wählbar</h4>
<p>Nur bei der Kontoart Ertrag: ob das Konto in Rechnungen und Gutschriften als Konto einer Position angeboten wird. Ausschalten für Erlösminderungen, Verluste und Rundung.</p>
</section>
<section data-help-field="module_posting_only">
<h4>Nur durch Module bebuchbar</h4>
<p>Für das Sammelkonto eines Moduls, z.B. 1100 Debitoren: manuelle Buchungen im Journal werden darauf abgelehnt, nur das Modul bucht darauf — Korrekturen laufen über das Modul. Der Jahresabschluss gleicht das Konto mit dem Modul ab.</p>
<p>Bei einem MWST-Konto des Mandanten steht statt des Schalters eine feste Zeile «Nur MWST» (siehe oben).</p>
</section>

<p>Wohin Debitoren, MWST und die Eröffnung buchen, steht nicht im Kontenplan, sondern im <strong>Mandanten</strong> (Stammdaten › Firma › Mandant, Reiter «Konten»).</p>
