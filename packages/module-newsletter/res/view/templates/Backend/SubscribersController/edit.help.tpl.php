<?php
/**
 * Help of the record window of a marketing record (ADR-048) — a general part and a section per field. Also
 * prompt material of the KI-Assistent (ADR-055). Facts: SubscriberList::add()/change(), MarketingRecords,
 * MarketingLists.
 */
?>
<h3>Marketing-Datensatz</h3>
<p>Pro E-Mail-Adresse gibt es einen Datensatz. Er sagt, ob die Person Werbung will, und hält fest, wie sie heisst und was sie mag. Die E-Mail-Adresse ist der Schlüssel des Datensatzes und bleibt; hat jemand eine neue Adresse, bekommt diese einen eigenen Datensatz mit eigener Einwilligung.</p>
<p>Das Fenster öffnet sich aus der Liste «Marketing-Datensätze» und aus einem Kontakt, dort mit «Bearbeiten» im Abschnitt «Marketing». Es ist derselbe Datensatz, und was du hier speicherst, gilt sofort.</p>

<h3>Werbung: die Antwort</h3>
<ul>
    <li><strong>ja</strong> — die Person will Werbung. <strong>Herkunft</strong> und <strong>Zeitpunkt</strong> sind der Nachweis. «Anmeldung» heisst: auf der Website angemeldet und mit dem Link aus der Mail bestätigt.</li>
    <li><strong>nein</strong> — die Person will keine Werbung. Herkunft und Zeitpunkt sagen, wie und wann sie es gesagt hat.</li>
    <li><strong>nie gefragt</strong> — es gibt keine Antwort, zum Beispiel bei einem Kontakt, dessen Adresse hier von selbst steht. Sie bekommt Mitteilungen, aber keine Werbung.</li>
</ul>
<p>Die Antwort lässt sich hier nicht umschreiben. Gespeichert sind das letzte Ja und das letzte Nein; hat es beide gegeben, steht das ältere darunter. Einen weiteren Verlauf gibt es nicht. Steht <strong>unzustellbar</strong> daneben, ist die Adresse für jeden Newsletter gesperrt, bis sie im Reiter «Sperrliste» freigegeben wird.</p>
<ul>
    <li><strong>Einwilligung erfassen …</strong> (bei «nie gefragt») — die Person hat am Telefon oder auf Papier zugestimmt: Herkunft und Zeitpunkt eintragen, aus «nie gefragt» wird «ja».</li>
    <li><strong>Abmelden …</strong> (bei «ja» und «nie gefragt») — die Person will keine Werbung. Aus der Antwort wird «nein», die Adresse kommt auf die Sperrliste. Zurücknehmen kann das nur die Person selbst, über die Seite «Werbung» aus einer Mail oder mit einer neuen Anmeldung auf der Website.</li>
    <li><strong>Löschen …</strong> (bei «ja» und «nein») — der Datensatz geht mit allem, was in diesem Fenster steht. Ein Nein bleibt auf der Sperrliste. Hat ein Kontakt die Adresse, kommt der Datensatz wieder: als «nein», wenn die Person nein gesagt hat, als «ja», wenn beim Kontakt früher eine Einwilligung stand, sonst als «nie gefragt».</li>
</ul>
<p>Solange im Fenster etwas nicht gespeichert ist, warten diese drei Knöpfe.</p>

<h3>Neuer Marketing-Datensatz</h3>
<p><strong>+ Datensatz</strong> erfasst immer ein <strong>Ja</strong>, darum sind Herkunft und Zeitpunkt die ersten Felder. Gibt es die Adresse schon als «nie gefragt», wird dieser Datensatz zum Ja; was hier leer bleibt, behält er. Abgelehnt wird eine Adresse, die schon ja oder nein gesagt hat, und eine, die als unzustellbar auf der Sperrliste steht.</p>

<section data-help-field="consent_source">
<h3>Herkunft</h3>
<p>Wo die Person zugestimmt hat — so genau, dass man es später findet, zum Beispiel «Anmeldeliste Markt 2026» oder «E-Mail vom 3.4.2026». Pflicht: ohne Herkunft kein Ja. Danach nicht mehr änderbar.</p>
</section>

<section data-help-field="consent_at">
<h3>Zeitpunkt</h3>
<p>Wann die Person zugestimmt hat. Vorgeschlagen ist jetzt; liegt die Zustimmung zurück (die Anmeldeliste vom letzten Markt), hier das Datum eintragen. Er darf nicht in der Zukunft liegen. Danach nicht mehr änderbar.</p>
</section>

<section data-help-field="email">
<h3>E-Mail</h3>
<p>Die Adresse, um die es geht. Jede Adresse steht nur einmal in der Liste; Gross- und Kleinschreibung zählen nicht.</p>
</section>

<section data-help-field="first_name">
<h3>Vorname</h3>
<p>Der Vorname allein; im Newsletter der Platzhalter <code>{vorname}</code>. Darf leer bleiben.</p>
</section>

<section data-help-field="name">
<h3>Name</h3>
<p>Der Nachname, oder bei einer Firma ihr Name. Vorname und Name zusammen stehen in der Liste und im Newsletter beim Platzhalter <code>{name}</code>. Darf leer bleiben.</p>
<p>Bei einer Adresse aus den Kontakten sind Vorname und Name von dort übernommen, als der Datensatz entstand. Wird der Kontakt später umbenannt, ändert sich der Datensatz nicht mit.</p>
</section>

<section data-help-field="letter_salutation">
<h3>Briefanrede</h3>
<p>Wie der Newsletter diese Person begrüsst, so geschrieben, wie es in der Mail stehen soll: «Liebe Anna», «Sehr geehrter Herr Meier». Das Komma gehört in den Text der Mail, nicht hierher.</p>
<p>Im Newsletter steht sie dort, wo der Platzhalter <code>{briefanrede}</code> ist. Leer: die Person wird in ihrer Sprache mit «Guten Tag» begrüsst.</p>
</section>

<section data-help-field="language">
<h3>Sprache</h3>
<p>In welcher Sprache die Person den Newsletter bekommt. Zur Auswahl stehen die Sprachen der Website; vorgeschlagen ist die Standardsprache.</p>
</section>

<section data-help-field="periodicity">
<h3>Periodizität</h3>
<p>Wie oft die Person Post möchte. Die Auswahl bestimmt das Projekt; «—» heisst: nicht festgelegt. Hier wird die Angabe nur gespeichert. Ob ein Versand sie beachtet, bestimmt das Projekt.</p>
<p>«— nicht mehr vorhanden —» steht für eine Angabe, die das Projekt nicht mehr führt. Sie bleibt gespeichert, bis etwas anderes gewählt wird.</p>
</section>

<section data-help-field="dates">
<h3>Daten</h3>
<p>Für jede Art von Datum, die das Projekt führt (zum Beispiel Geburtstag), ein Feld. Leer heisst: nicht bekannt. Ein Datum «— nicht mehr vorhanden —» führt das Projekt nicht mehr: Es lässt sich leeren, aber nicht ändern.</p>
</section>

<section data-help-field="interests">
<h3>Interessen</h3>
<p>Was die Person interessiert. Die Auswahl bestimmt das Projekt, mehrere sind möglich. «— nicht mehr vorhanden —» steht für ein Interesse, das das Projekt nicht mehr führt; ohne Haken fällt es beim Speichern weg.</p>
</section>
