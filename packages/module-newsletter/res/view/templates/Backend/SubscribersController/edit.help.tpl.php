<?php
/**
 * Help of the subscriber window (ADR-048) — a general part and a section per field. Also prompt
 * material of the KI-Assistent (ADR-055). Facts: SubscriberList::add()/change().
 */
?>
<h3>Abonnent</h3>
<p>Einen Abonnenten des Newsletters von Hand anlegen oder ändern: E-Mail, Name, Briefanrede, Sprache und die Einwilligung — wo und wann die Person zugestimmt hat.</p>
<p>Beim Anlegen sind alle Felder offen. Danach lassen sich nur noch <strong>Name</strong>, <strong>Briefanrede</strong> und <strong>Sprache</strong> ändern; E-Mail-Adresse und Einwilligung bleiben, wie sie erfasst wurden, denn sie sind der Nachweis. Hat jemand eine neue Adresse, den alten Abonnenten löschen und den neuen mit seiner eigenen Einwilligung anlegen.</p>
<p>Steht die Adresse auf der Sperrliste, sagt das Fenster es in einer Zeile oben — sie bekommt dann keinen Newsletter, auch wenn sie hier als Abonnent steht.</p>

<section data-help-field="email">
<h3>E-Mail</h3>
<p>Die Adresse, an die der Newsletter geht. Jede Adresse steht nur einmal in der Liste; Gross- und Kleinschreibung zählen nicht. Abgelehnt wird eine Adresse, die schon Abonnent ist, und eine, die auf der Sperrliste steht: Eine abgemeldete Adresse nimmt nur der Empfänger selbst wieder auf, eine unzustellbare zuerst im Reiter «Sperrliste» mit «Von der Sperrliste nehmen …» freigeben.</p>
</section>

<section data-help-field="name">
<h3>Name</h3>
<p>Wie die Person heisst — für die Liste und den Platzhalter <code>{name}</code> im Newsletter. Darf leer bleiben.</p>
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

<section data-help-field="consent_source">
<h3>Einwilligung — Quelle</h3>
<p>Wo die Person zugestimmt hat, den Newsletter zu bekommen — so genau, dass man es später findet, zum Beispiel «Anmeldeliste Markt Schwyz 2026» oder «E-Mail vom 3.4.2026 an info@…». Pflicht: ohne Quelle kein Abonnent. Nach dem Anlegen nicht mehr änderbar.</p>
</section>

<section data-help-field="consent_at">
<h3>Einwilligung — Zeit</h3>
<p>Wann die Person zugestimmt hat. Vorgeschlagen ist jetzt; liegt die Zustimmung zurück (die Anmeldeliste vom letzten Markt), hier das Datum eintragen. Sie darf nicht in der Zukunft liegen. Nach dem Anlegen nicht mehr änderbar.</p>
</section>
