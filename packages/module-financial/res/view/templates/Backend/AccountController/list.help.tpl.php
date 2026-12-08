<?php
/**
 * Help for the list «Kontenplan» (ADR-048, HELP-003: «Hilfe» at the right end of the toolbar) —
 * what the chart is for, its row anatomy and the rules of the add / edit dialog. The dialog has no
 * help of its own and carries labels only (backend-screen.md §5); its «?» and F1 open THIS help
 * above it (ui-patterns U2), at the field's section (`data-help-field` = the field's `name`).
 * Also the KI-Assistent's knowledge (ADR-055).
 */
?>
<h3>Kontenplan</h3>
<p>Der <strong>Kontenplan</strong>: alle Konten der Buchhaltung, nach Nummer geordnet und nach Gruppen eingerückt. Hier legst du ein Konto an, benennst es um, ordnest es einer Gruppe zu oder deaktivierst es.</p>
<p>Jede Buchung im Journal, jede Rechnung und jeder Beleg bucht auf Konten dieses Plans.</p>
<ul>
    <li><strong>+ Konto</strong> legt ein Konto oder eine Gruppe an; das <strong>⋮</strong> neben dem Schalter öffnet ein Konto zum Bearbeiten.</li>
    <li>Der <strong>Schalter</strong> am Zeilenanfang ist «aktiv»: ein inaktives Konto (Badge «inaktiv») wird für neue Buchungen nicht mehr angeboten, bestehende Buchungen behalten es. Gelöscht wird ein Konto nie.</li>
    <li><strong>Gruppe</strong> (fett, Badge «Gruppe») sammelt Konten und trägt selbst keine Buchungen, z.B. «10 Umlaufvermögen».</li>
    <li><strong>nur Modul</strong> — ein Sammelkonto, auf das nur ein Modul bucht (z.B. 1100 Debitoren); eine Buchung von Hand wird darauf abgelehnt.</li>
    <li><strong>nur MWST</strong> — ein MWST-Konto des Mandanten (geschuldete MWST, die beiden Vorsteuerkonten), solange z77 die MWST abrechnet («Abrechnung ab» bis «Abrechnung bis»): darauf stehen nur die Steuerzeilen, die z77 aus den MWST-Codes rechnet — jede andere Zeile wird abgelehnt, von Hand wie aus einem Modul. Welche Konten das sind, legt der Mandant fest (Reiter «Konten»), nicht der Kontenplan; im Dialog steht darum statt des Schalters «Nur durch Module bebuchbar» eine feste Zeile. Das Kennzeichen erscheint, sobald «Abrechnung ab» gesetzt ist — auch wenn der Tag noch kommt; bis dahin sind Buchungen ohne Code noch erlaubt. Das Abrechnungskonto MWST bleibt frei.</li>
    <li><strong>nicht auf Belegen</strong> — ein Ertragskonto, das in Rechnungen und Gutschriften nicht als Konto einer Position angeboten wird (z.B. Erlösminderungen).</li>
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
</section>
<section data-help-field="selectable_on_documents">
<h4>Auf Belegen wählbar</h4>
<p>Nur bei der Kontoart Ertrag: ob das Konto in Rechnungen und Gutschriften als Konto einer Position angeboten wird. Ausschalten für Erlösminderungen, Verluste und Rundung.</p>
</section>
<section data-help-field="module_posting_only">
<h4>Nur durch Module bebuchbar</h4>
<p>Für das Sammelkonto eines Moduls, z.B. 1100 Debitoren: manuelle Buchungen im Journal werden darauf abgelehnt, nur das Modul bucht darauf — Korrekturen laufen über das Modul. Der Jahresabschluss gleicht das Konto mit dem Modul ab.</p>
<p>Bei einem MWST-Konto des Mandanten steht statt des Schalters eine feste Zeile «nur MWST» (siehe oben).</p>
</section>

<p>Wohin Debitoren, MWST und die Eröffnung buchen, steht nicht im Kontenplan, sondern im <strong>Mandanten</strong> (Stammdaten › Firma › Mandant, Reiter «Konten»).</p>
