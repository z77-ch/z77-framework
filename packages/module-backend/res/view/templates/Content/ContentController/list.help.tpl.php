<?php
/**
 * Help for the content list «Webseiten › Inhalte» (ADR-048, HELP-003) — attached by
 * `ContentController::listAction()` with `toolbar: true` (page request only), opened with «Hilfe»
 * at the right end of the toolbar; the window «Versionen» attaches it too. What the list is for,
 * its columns (owner 2026-12-09, board «Inhalte» variant B), the filter, «Gruppe», live / variant /
 * version (ADR-044 addendum, ADR-045), the ⋮ menu and the window «Versionen». The edit window has
 * its own help (`edit.help`, with the field «Gruppe»), «Variante anlegen» too (`createVariant.help`);
 * the whole workflow is the unattached base knowledge `Backend/Guide/website.help`. Static text,
 * no context.
 */
?>
<h3>Inhalte der Webseite</h3>
<p>Hier änderst du die Texte der Webseite: Seite bearbeiten, Text oder Bild ändern, Inhalt ein- oder ausschalten, eine Variante mit Vorschau vorbereiten, Satz veröffentlichen, eine frühere Version wiederherstellen.</p>
<p>Jede Zeile ist ein <strong>Inhalt</strong> (Titel und Blöcke, z.B. die Startseite «home» oder die Fusszeile «footer») in der <strong>Bearbeitungssprache</strong>. Bei mehreren Sprachen wählst du sie in der Werkzeugleiste (DE, EN …); neue Inhalte entstehen in dieser Sprache.</p>
<ul>
    <li><strong>+ Inhalt</strong> legt einen neuen Inhalt an. Auf der Webseite erscheint er erst, wenn eine Seite ihn unter seinem Schlüssel lädt — das ist heute eine Programmänderung.</li>
    <li><strong>Status</strong> in der Werkzeugleiste: zuerst sind nur die <strong>Aktiven</strong> zu sehen; «Inaktive» zeigt die ausgeschalteten, «Alle» beide — ein ausgeschalteter Inhalt ist dann grau und durchgestrichen.</li>
    <li><strong>Schalter</strong> am Zeilenanfang: aktiv oder aus. Ein ausgeschalteter Inhalt wird auf der Webseite nicht gezeigt; eine Seite, die ihn braucht, ist dann nicht erreichbar.</li>
    <li><strong>⋮</strong> öffnet die Aktionen der Zeile: <strong>Bearbeiten</strong>, <strong>Versionen (n) …</strong>, <strong>Variante anlegen</strong>; hat der Inhalt eine offene Variante, auch <strong>Variante … bearbeiten</strong>, <strong>Vorschau der Variante öffnen</strong> und <strong>Satz … veröffentlichen …</strong>. <strong>Löschen …</strong> und <strong>Variante … löschen …</strong> sehen nur Administratoren.</li>
</ul>

<h4>Die Spalten</h4>
<ul>
    <li><strong>Titel</strong> — der Name des Inhalts; bleibt immer sichtbar.</li>
    <li><strong>Gruppe</strong> — ordnet die Inhalte nach Art (z.B. Seiten, Rechtliches, Bausteine, Mails). Die Liste ist zuerst nach Gruppe sortiert, innerhalb der Gruppe nach Titel; Inhalte ohne Gruppe («—») stehen am Schluss. Gesetzt wird die Gruppe beim Bearbeiten des Inhalts; sie gilt für alle Sprachen gleich. Welche Gruppen es gibt, legt die Einrichtung der Webseite fest.</li>
    <li><strong>Schlüssel</strong> — der Kurzname, unter dem die Webseite den Inhalt lädt (z.B. «home»).</li>
    <li><strong>Versionen</strong> — wie viele frühere Stände gesichert sind; ein Klick auf die Zahl öffnet das Fenster «Versionen».</li>
    <li><strong>Variante</strong> — der Name einer offenen Variante (noch nicht veröffentlicht), sonst «—».</li>
    <li><strong>Geändert</strong> und <strong>von</strong> — wann und von wem die Live-Fassung zuletzt gespeichert wurde.</li>
    <li><strong>Blöcke</strong> — wie viele Blöcke der Inhalt hat; nur sichtbar, wenn du sie unter «Spalten» einschaltest.</li>
</ul>
<p>Suchen: ein Klick in eine Zelle von Titel, Gruppe, Schlüssel oder «von» öffnet die Suche dieser Spalte; ein Klick auf einen Spaltenkopf sortiert. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf. <strong>Spalten</strong> wählt, welche Spalten du siehst.</p>

<h4>Live, Version, Variante</h4>
<p><strong>Live</strong> ist, was Besucher sehen. Jedes Speichern und jedes Umschalten sichert den bisherigen Stand als <strong>Version</strong>. Eine Version lässt sich nicht bearbeiten: <strong>Wiederherstellen</strong> macht sie wieder live, der Stand davor wird selbst zur Version.</p>
<p>Eine <strong>Variante</strong> ist eine Kopie, die du änderst, ohne dass Besucher etwas sehen. Varianten mit demselben Namen bilden einen <strong>Satz</strong> (z.B. alle Texte für die Herbstaktion). <strong>Vorschau der Variante öffnen</strong> zeigt die Webseite mit dem Satz; <strong>Satz … veröffentlichen</strong> macht alle Inhalte des Satzes in allen Sprachen auf einmal live — die bisherigen Fassungen bleiben als Versionen.</p>
<p>Einen Abschnitt direkt auf der Seite ändern: auf der Webseite in der Werkzeugleiste am Rand den Schalter <strong>Seite bearbeiten</strong> einschalten und den Stift beim Abschnitt anklicken.</p>

<h4>Das Fenster «Versionen»</h4>
<p>⋮ › <strong>Versionen (n) …</strong> öffnet die gesicherten Stände eines Inhalts in der Bearbeitungssprache, der neueste zuoberst. Oben steht, wann die Live-Fassung zuletzt gespeichert wurde. Je Version: <strong>Gespeichert</strong> (wann dieser Stand geschrieben wurde), <strong>von</strong> (wer; «älterer Stand» bei Ständen ohne Angabe) und <strong>Blöcke</strong>. Das ⋮ einer Version bietet <strong>Vorschau öffnen</strong>, <strong>Wiederherstellen …</strong> und — nur für Administratoren — <strong>Löschen …</strong>. Das <strong>×</strong> oben rechts (oder Esc) schliesst das Fenster.</p>
