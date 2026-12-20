<?php
/**
 * Help for Stammdaten › Auftragswesen › Artikel (ADR-048, HELP-003) — attached by `listAction()`
 * with `toolbar: true`, «Hilfe» at the right end of the toolbar beside the product-group filter.
 * A quick help: the list, the filter, the columns, «Spalten» (the user's own columns, table rule 7 —
 * explained once in `Backend/Guide/lists.help`); the article window has its own help
 * (`edit.help`). Static text.
 */
?>
<h3>Artikel</h3>
<p>Alle Artikel mit Nummer, Bezeichnung, Warengruppe, Einheit, heutigem Preis, MWST-Code und Ertragskonto: Artikel suchen, nach Warengruppe filtern, Artikel anlegen, öffnen oder deaktivieren.</p>
<ul>
    <li><strong>+ Artikel</strong> öffnet einen neuen Artikel. Ist die Liste nach einer Warengruppe gefiltert, beginnt er in dieser Gruppe, mit deren Vorgaben für MWST-Code und Ertragskonto.</li>
    <li><strong>Warengruppe</strong> (links in der Werkzeugzeile) filtert die Liste nach einer Gruppe <strong>samt Untergruppen</strong>; das Suchfeld darin sucht auf allen Ebenen, «›» öffnet die Untergruppen, «×» hebt den Filter auf. Die Gruppen selbst: Stammdaten › Auftragswesen › Warengruppen.</li>
    <li><strong>Status</strong> daneben: zuerst siehst du nur die <strong>Aktiven</strong>. «Inaktive» zeigt die ausgeschalteten, «Alle» beide — ein inaktiver Artikel ist dann grau und durchgestrichen. Die Zahlen im Filter Warengruppe zählen, was der Status zeigt.</li>
    <li>Am Zeilenanfang steht der Schalter <strong>Aktiv</strong>, gleich daneben das Stift-Symbol. Der Schalter deaktiviert den Artikel: er wird für neue Positionen nicht mehr angeboten, bestehende behalten ihn. Unter «Aktive» bleibt die Zeile bis zum nächsten Laden stehen. Der Stift öffnet ihn.</li>
    <li><strong>Preis</strong> ist der Preis, der heute gilt («brutto», wenn er die MWST enthält; «ab …», wenn er erst später beginnt). Frühere und spätere Preise zeigt der Preisverlauf im Artikel.</li>
    <li><strong>Bestand</strong> ist die Menge an Lager, negativ in Rot; ein graues «–» heisst: der Artikel führt keinen Bestand. Unter <strong>Spalten</strong> lassen sich <strong>Reserviert</strong> (was bestätigte Aufträge noch brauchen), <strong>Verfügbar</strong> (Bestand minus Reserviert) und <strong>Einstandswert</strong> dazunehmen. Suchen und sortieren nach Bestand: Auftragswesen › Lager › Bestand.</li>
</ul>
<p><strong>Suchen und sortieren:</strong> Nr. und Bezeichnung suchen einen Teil und sortieren, MWST und Konto suchen genau; ein Klick auf eine Zelle öffnet die Suche ihrer Spalte.</p>
<p><strong>Spalten</strong> links im Kopf der Liste: du wählst selbst, welche Spalten du siehst — z.B. <strong>Konto</strong> weg. <strong>Nr.</strong> und <strong>Bezeichnung</strong> bleiben immer, ebenso Schalter und Stift am Zeilenanfang. Mehr dazu in der Hilfe «Listen bedienen».</p>
