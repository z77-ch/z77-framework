<?php
/**
 * Help of Newsletter › Abonnenten (ADR-048, HELP-003: attached by
 * `SubscribersControllerTrait::listAction()` / `blockedAction()` with `toolbar: true`) — what the
 * list is, the two tabs, the action cell, the row menu, the status, the consent, the Sperrliste and
 * who takes what back (board `NewsletterAbonnenten`), «Spalten» (table rule 7, list-columns-bauplan
 * C4 — one choice per tab). Also prompt material of the KI-Assistent
 * (ADR-055). Facts: SubscriberList, SubscriberImport, NewsletterSuppression.
 */
?>
<h3>Abonnenten</h3>
<p>Wer den Newsletter bekommt: jede Adresse mit Name, Sprache und der <strong>Einwilligung</strong> — wo und wann die Person zugestimmt hat. Abonnenten von Hand anlegen, Adressen einfügen oder eine CSV-Datei importieren, jemanden abmelden, sperren oder löschen.</p>
<p>Die Anmeldung über ein Formular auf der Website (mit Bestätigungs-E-Mail, «Double-Opt-in») folgt später. Heute kommen Abonnenten nur über diesen Bildschirm in die Liste.</p>

<h3>Reiter: Abonnenten, Sperrliste</h3>
<ul>
    <li><strong>Abonnenten</strong> — alle, die angemeldet sind. Wer sich abgemeldet hat, verlässt diese Liste und steht nur noch auf der Sperrliste.</li>
    <li><strong>Sperrliste</strong> — wer keinen Newsletter bekommt, auch wenn die Adresse irgendwo noch als Abonnent steht oder wieder importiert wird: abgemeldete und unzustellbare Adressen.</li>
</ul>

<h3>Anlegen und importieren</h3>
<ul>
    <li><strong>+ Abonnent</strong> öffnet das Fenster für einen einzelnen Abonnenten: E-Mail, Name, Briefanrede, Sprache und die Einwilligung.</li>
    <li><strong>▾ › Adressen einfügen / CSV importieren …</strong> nimmt viele Adressen auf einmal: aus der Zwischenablage (z.B. aus Excel) oder aus einer CSV-Datei. Das Fenster zeigt zuerst, was übernommen würde, und schreibt erst beim Klick auf «… übernehmen».</li>
</ul>
<p>Eine Adresse auf der Sperrliste lässt sich weder anlegen noch importieren — sie bleibt gesperrt.</p>

<h3>Öffnen, abmelden, löschen</h3>
<ul>
    <li>Das <strong>Symbol</strong> am Anfang einer Zeile (oder <strong>⋮ › Öffnen</strong>) öffnet den Abonnenten. Ändern lassen sich Name, Briefanrede und Sprache; die E-Mail-Adresse und die Einwilligung bleiben, wie sie erfasst wurden — sie sind der Nachweis.</li>
    <li><strong>⋮ › Abmelden …</strong> — die Adresse bekommt keinen Newsletter mehr und kommt auf die Sperrliste («Von Hand abgemeldet»). Zurücknehmen kann das nur der Empfänger selbst, mit einer neuen Anmeldung.</li>
    <li><strong>⋮ › Löschen …</strong> — der Abonnent wird mit seiner Einwilligung gelöscht, zum Beispiel wenn jemand verlangt, dass seine Daten gelöscht werden. Steht die Adresse auf der Sperrliste, bleibt sie dort.</li>
</ul>

<h3>Status</h3>
<ul>
    <li><strong>aktiv</strong> — bekommt den nächsten Newsletter.</li>
    <li><strong>unzustellbar</strong> — die Adresse steht als unzustellbar auf der Sperrliste und bekommt keinen Newsletter, bis sie dort wieder herausgenommen wird.</li>
    <li><strong>abgemeldet</strong> — die Adresse hat sich abgemeldet, steht auf der Sperrliste und bekommt keinen Newsletter.</li>
</ul>

<h3>Einwilligung</h3>
<p>Wer einen Newsletter bekommt, muss zugestimmt haben. Jede Zeile zeigt deshalb <strong>Quelle</strong> und <strong>Zeit</strong> der Einwilligung — zum Beispiel «Anmeldeliste Markt Schwyz 2026 · 12.04.2026 10:15». Das ist der Nachweis, falls jemand fragt, woher seine Adresse kommt. Ohne Quelle lässt sich kein Abonnent anlegen und nichts importieren.</p>

<h3>Sperrliste</h3>
<p>Auf der Sperrliste steht jede Adresse, die keinen Newsletter bekommt. Sie gilt vor allem anderen: Beim Versand wird jede Adresse übersprungen, die dort steht.</p>
<ul>
    <li><strong>abgemeldet</strong> — über den Abmeldelink in einem Newsletter oder von Hand mit «Abmelden …». Das nimmt nur der Empfänger selbst zurück, mit einer neuen Anmeldung. Darum hat eine abgemeldete Adresse kein ⋮.</li>
    <li><strong>unzustellbar</strong> — nach einem Fehlschlag beim Versand mit «Adresse sperren» gesperrt (z.B. Adresse unbekannt, Postfach voll). <strong>⋮ › Von der Sperrliste nehmen …</strong> gibt die Adresse wieder frei, etwa wenn sie korrigiert ist oder das Postfach wieder geht. Hatte sich die Adresse früher abgemeldet, bleibt sie als abgemeldet auf der Sperrliste.</li>
</ul>
<p><strong>Seit</strong> sagt, wann die Adresse auf die Sperrliste kam, <strong>Herkunft</strong> wodurch: der Abmeldelink oder «Adresse sperren» in einem bestimmten Newsletter, ein Schritt von Hand hier, ein Import.</p>

<h3>Suchen und sortieren</h3>
<p>Ein Klick auf einen Spaltentitel sortiert, ein Klick auf eine Zelle öffnet die Suche ihrer Spalte (E-Mail, Name, Status, Einwilligung). Die Suche in der Einwilligung findet zum Beispiel alle Abonnenten einer bestimmten Anmeldeliste. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf.</p>
<p><strong>Spalten</strong> links im Kopf der Liste: du wählst selbst, welche Spalten du siehst — je Reiter eine eigene Wahl. <strong>E-Mail</strong> bleibt immer, ebenso Symbol und ⋮ am Zeilenanfang. Mehr dazu in der Hilfe «Listen bedienen».</p>
