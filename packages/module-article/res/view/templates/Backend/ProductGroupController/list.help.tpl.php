<?php
/**
 * Help for Stammdaten › Auftragswesen › Warengruppen (ADR-048, HELP-003) — attached by
 * `listAction()` with `toolbar: true`. A quick help for the tree — with the filter and the column
 * search «Name» (owner 2026-12-09, hierarchies search like a list); the group window has its own
 * help with the fields (`edit.help`). Static text.
 */
?>
<h3>Warengruppen</h3>
<p>Der Baum der Warengruppen, in die jeder Artikel eingeordnet ist: Warengruppe anlegen, Untergruppe anlegen, Gruppe verschieben oder deaktivieren, Artikel einer Gruppe anzeigen.</p>
<ul>
    <li><strong>+ Warengruppe</strong> legt eine Gruppe auf der obersten Ebene an (jeder Artikel hängt in genau einer).</li>
    <li><strong>⋮</strong> vorne in einer Zeile: <strong>Bearbeiten</strong> öffnet die Gruppe im Fenster, <strong>Untergruppe anlegen</strong> legt darunter eine Gruppe an. Im Fenster: Name, übergeordnete Gruppe (eine andere Wahl verschiebt sie samt Untergruppen und Artikeln), Vorgaben für MWST-Code und Ertragskonto neuer Artikel, <strong>Löschen …</strong> einer leeren Gruppe.</li>
    <li>Der Schalter <strong>Aktiv</strong> nimmt eine Gruppe aus der Auswahl für Artikel; Artikel, die darin hängen, bleiben. Der Filter <strong>Aktive / Alle / Inaktive</strong> in der Werkzeugzeile beginnt auf «Aktive»; unter «Alle» ist eine ausgeschaltete Gruppe grau und durchgestrichen.</li>
    <li><strong>Vorgabe</strong> in einer Zeile nennt MWST-Code und Ertragskonto, die neue Artikel dieser Gruppe übernehmen.</li>
    <li><strong>Artikel</strong> zählt die Artikel der Gruppe samt Untergruppen; ein Klick zeigt sie in der Artikelliste.</li>
</ul>
<h4>Suchen pro Feld</h4>
<p>Ein Suchfeld gibt es nicht — gesucht wird pro Feld wie in jeder Liste: ein Klick auf den Namen einer Gruppe (oder auf die Lupe im Kopf «Name») öffnet die Suche. Gesucht wird nach Wortteilen im Namen, gross oder klein egal: «dienst» findet «Dienstleistungen» mit ihren Untergruppen, «ber» die Gruppe «Beratung» darunter. Die Treffer stehen mit ihrem Pfad (die Gruppen darüber); findet die Suche eine Gruppe, zeigt sie deren Untergruppen mit. Die Zahl oben nennt die Treffer, <strong>Zurücksetzen</strong> hebt die Suche auf.</p>
<p>Eine neue oder verschobene Gruppe steht am Ende ihrer Ebene; die Gruppen einer Ebene lassen sich noch nicht umsortieren.</p>
