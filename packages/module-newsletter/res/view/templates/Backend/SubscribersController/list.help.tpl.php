<?php
/**
 * Help of Newsletter › Marketing-Datensätze (ADR-048, HELP-003: attached by
 * `SubscribersControllerTrait::listAction()` / `blockedAction()` with `toolbar: true`) — what a record is
 * and where it comes from, the two tabs, the answer, origin and time, the action cell, the row menu, the
 * Sperrliste and who takes what back (board `MarketingDatensaetze`), the filter, «Spalten» (table rule 7 —
 * one choice per tab). Also prompt material of the KI-Assistent (ADR-055). Facts: MarketingRecords,
 * SubscriberList, SubscriberImport, NewsletterSuppression.
 */
?>
<h3>Marketing-Datensätze</h3>
<p>Jede E-Mail-Adresse, die wir kennen, mit der Antwort der Person auf die Frage: <strong>Will sie Werbung?</strong> Pro Adresse gibt es einen Datensatz.</p>
<p>Die Adressen der aktiven Kontakte stehen von selbst hier, zuerst als «nie gefragt»; es gilt die Newsletter-Adresse des Kontakts, sonst die Hauptadresse, sonst die E-Mail des Kontakts. Im Kontakt steht derselbe Datensatz im Abschnitt «Marketing». Hat kein Kontakt die Adresse mehr, verschwindet ein «nie gefragt» wieder; ein Ja oder ein Nein bleibt. Stand bei einem Kontakt früher eine Einwilligung, hat sein Datensatz sie übernommen, mit Herkunft und Zeitpunkt. Eine Adresse ohne Datensatz bekommt keinen Newsletter. Weitere Adressen kommen von Hand, durch einen Import oder von der Person selbst: über die Anmeldung auf der Website oder über die Seite «Werbung» aus einer Mail.</p>

<h3>Werbung: ja, nein, nie gefragt</h3>
<ul>
    <li><strong>ja</strong> — die Person will Werbung.</li>
    <li><strong>nein</strong> — die Person will keine Werbung. Das ändert nur sie selbst, über die Seite «Werbung» aus einer Mail oder mit einer neuen Anmeldung auf der Website. Eine «Mitteilung (keine Werbung)» bekommt sie weiter.</li>
    <li><strong>nie gefragt</strong> — es gibt keine Antwort. Sie bekommt Mitteilungen, aber keine Werbung.</li>
    <li><strong>unzustellbar</strong> steht neben der Antwort: Die Adresse ist gesperrt, weil Mails nicht ankommen. Sie bekommt keinen Newsletter, bis sie im Reiter «Sperrliste» freigegeben wird.</li>
</ul>
<p><strong>Herkunft</strong> und <strong>Zeitpunkt</strong> gehören zur Antwort, beim Ja und beim Nein: wo und wann die Person geantwortet hat. Das ist der Nachweis, falls jemand fragt. «Anmeldung» heisst: Die Person hat sich auf der Website angemeldet und den Link in der Bestätigungsmail angeklickt. Welche Anmeldung es war, zeigt Newsletter › Anmeldungen im Reiter «Erledigt», 12 Monate lang. «Seite «Werbung»» heisst: Die Person hat Werbung selbst eingeschaltet, über einen Link in einer Mail. «Newsletter «…»» heisst: Sie hat sich in diesem Newsletter abgemeldet oder über seinen Link Werbung ausgeschaltet. «Von Hand abgemeldet» war ein Schritt hier im Backend.</p>

<h3>Reiter: Marketing-Datensätze, Sperrliste</h3>
<ul>
    <li><strong>Marketing-Datensätze</strong> — alle Adressen mit ihrer Antwort. Der Filter <strong>Werbung</strong> zeigt nur ja, nein oder nie gefragt.</li>
    <li><strong>Sperrliste</strong> — wer keinen Newsletter bekommt: abgemeldete und unzustellbare Adressen. Sie gilt auch, wenn der Datensatz gelöscht ist oder die Adresse wieder importiert wird.</li>
</ul>

<h3>Ein Ja erfassen</h3>
<ul>
    <li><strong>+ Datensatz</strong> — eine einzelne Adresse mit ihrer Einwilligung.</li>
    <li><strong>⋮ › Einwilligung erfassen …</strong> — die Person steht schon als «nie gefragt» in der Liste und hat jetzt zugestimmt: nur Herkunft und Zeitpunkt eintragen.</li>
    <li><strong>▾ › Adressen einfügen / CSV importieren …</strong> nimmt viele Adressen auf einmal: aus der Zwischenablage (z. B. aus Excel) oder aus einer CSV-Datei. Das Fenster zeigt zuerst, was übernommen würde, und schreibt erst beim Klick auf «… übernehmen».</li>
</ul>
<p>Ohne Herkunft geht keiner dieser Wege, und keiner macht aus einem Nein ein Ja.</p>

<h3>Öffnen, abmelden, löschen</h3>
<ul>
    <li><strong>⋮ › Öffnen</strong> — das Fenster des Datensatzes: die Antwort, der Name, die Briefanrede, die Sprache und, wenn das Projekt sie führt, die Vorlieben.</li>
    <li><strong>⋮ › Abmelden …</strong> (bei «ja» und «nie gefragt») — aus der Antwort wird «nein», die Adresse kommt auf die Sperrliste. Zurücknehmen kann das nur die Person selbst.</li>
    <li><strong>⋮ › Löschen …</strong> (bei «ja» und «nein») — der Datensatz geht mit seiner Einwilligung, zum Beispiel wenn jemand verlangt, dass seine Daten gelöscht werden. Ein Nein bleibt auf der Sperrliste. Hat ein Kontakt die Adresse, kommt der Datensatz wieder: als «nein», wenn die Person nein gesagt hat, als «ja», wenn beim Kontakt eine Einwilligung stand, sonst als «nie gefragt». Sollen die Daten ganz weg, zuerst den Kontakt löschen.</li>
</ul>
<p>Ein «nie gefragt» lässt sich nicht löschen: Es steht nur hier, weil ein Kontakt die Adresse hat.</p>

<h3>Sperrliste</h3>
<p>Beim Versand wird jede Adresse übersprungen, die für ihn gesperrt ist: eine unzustellbare bei jedem Newsletter, eine abgemeldete bei Werbung.</p>
<ul>
    <li><strong>abgemeldet</strong> — über den Link in einem Newsletter oder von Hand mit «Abmelden …». Das nimmt nur die Person selbst zurück. Darum hat eine abgemeldete Adresse hier kein ⋮.</li>
    <li><strong>unzustellbar</strong> — nach einem Fehlschlag beim Versand mit «Adresse sperren» gesperrt (z. B. Adresse unbekannt, Postfach voll). <strong>⋮ › Von der Sperrliste nehmen …</strong> gibt die Adresse wieder frei, etwa wenn sie korrigiert ist oder das Postfach wieder geht. Hatte die Person früher nein gesagt, bleibt sie als abgemeldet auf der Sperrliste.</li>
</ul>
<p><strong>Seit</strong> sagt, wann die Adresse auf die Sperrliste kam, <strong>Herkunft</strong> wodurch.</p>

<h3>Suchen und sortieren</h3>
<p>Ein Klick auf einen Spaltentitel sortiert, ein Klick auf eine Zelle öffnet die Suche ihrer Spalte (E-Mail, Name, Herkunft). Die Suche in der Herkunft findet, was in der Spalte steht: alle Adressen einer Anmeldeliste, oder alle, die sich in einem bestimmten Newsletter abgemeldet haben. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf.</p>
<p><strong>Spalten</strong> links im Kopf der Liste: du wählst selbst, welche Spalten du siehst — je Reiter eine eigene Wahl. Am Anfang aus sind Briefanrede und, wenn das Projekt sie führt, Periodizität und Interessen. <strong>E-Mail</strong> bleibt immer, ebenso ⋮ am Zeilenanfang. Mehr dazu in der Hilfe «Listen bedienen».</p>
