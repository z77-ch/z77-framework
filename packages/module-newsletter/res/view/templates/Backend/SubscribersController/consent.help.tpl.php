<?php
/**
 * Help of «Einwilligung erfassen …» (ADR-048) — a general part and a section per field. Also prompt
 * material of the KI-Assistent (ADR-055). Facts: SubscriberList::consent().
 */
?>
<h3>Einwilligung erfassen</h3>
<p>Die Person wurde nie gefragt und hat jetzt zugestimmt, Werbung zu bekommen: am Telefon, auf einer Liste, in einem Gespräch. Aus «nie gefragt» wird «ja». Name, Sprache, Briefanrede und alles andere im Datensatz bleiben.</p>
<p>Eingetragen werden darf nur eine Zustimmung, die es wirklich gibt. Will die Person keine Werbung, ist «Abmelden …» der richtige Schritt.</p>

<section data-help-field="consent_source">
<h3>Herkunft</h3>
<p>Wo die Person zugestimmt hat — so genau, dass man es später findet, zum Beispiel «Telefon vom 3.4.2026» oder «Anmeldeliste Markt 2026». Pflicht, und danach nicht mehr änderbar: Das ist der Nachweis.</p>
</section>

<section data-help-field="consent_at">
<h3>Zeitpunkt</h3>
<p>Wann die Person zugestimmt hat. Vorgeschlagen ist jetzt; liegt die Zustimmung zurück, hier das Datum eintragen. Er darf nicht in der Zukunft liegen.</p>
</section>
