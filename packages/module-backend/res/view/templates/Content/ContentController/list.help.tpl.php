<?php
/**
 * Help for the content list «Webseiten › Inhalte» (ADR-048, HELP-003) — attached by
 * `ContentController::listAction()` with `toolbar: true` (page request only), opened with «Hilfe»
 * at the right end of the toolbar; the window «Versionen» attaches it too. What the screen is for,
 * the cards (owner 2026-12-10, board «Inhalte-Karten»), moving, searching, folding, the filter,
 * live / variant / version (ADR-044 addendum, ADR-045), the ⋮ menu and the window «Versionen». The
 * edit window has its own help (`edit.help`, with the field «Gruppe»), «Variante anlegen» too
 * (`createVariant.help`); the whole workflow is the unattached base knowledge
 * `Backend/Guide/website.help`. Static text, no context.
 */
?>
<h3>Inhalte der Webseite</h3>
<p>Hier änderst du die Texte der Webseite: Seite bearbeiten, Text oder Bild ändern, Inhalt ein- oder ausschalten, die Reihenfolge festlegen, eine Variante mit Vorschau vorbereiten, Satz veröffentlichen, eine frühere Version wiederherstellen.</p>
<p>Jede Zeile ist ein <strong>Inhalt</strong> (Titel und Blöcke, z.B. die Startseite «home» oder die Fusszeile «footer») in der <strong>Bearbeitungssprache</strong>. Bei mehreren Sprachen wählst du sie in der Werkzeugleiste (DE, EN …); neue Inhalte entstehen in dieser Sprache.</p>
<ul>
    <li><strong>+ Inhalt</strong> legt einen neuen Inhalt an. Auf der Webseite erscheint er erst, wenn eine Seite ihn unter seinem Slug lädt — das ist heute eine Programmänderung.</li>
    <li><strong>Status</strong> in der Werkzeugleiste: zuerst sind nur die <strong>Aktiven</strong> zu sehen; «Inaktive» zeigt die ausgeschalteten, «Alle» beide — ein ausgeschalteter Inhalt ist dann grau und durchgestrichen.</li>
    <li><strong>Schalter</strong> am Zeilenanfang: aktiv oder aus. Ein ausgeschalteter Inhalt wird auf der Webseite nicht gezeigt; eine Seite, die ihn braucht, ist dann nicht erreichbar.</li>
    <li><strong>Titel</strong> anklicken öffnet den Inhalt zum Bearbeiten.</li>
    <li><strong>⋮</strong> öffnet die Aktionen der Zeile: <strong>Bearbeiten</strong>, <strong>Versionen (n) …</strong>, <strong>Variante anlegen</strong>, <strong>Nach oben</strong> / <strong>Nach unten</strong>; hat der Inhalt eine offene Variante (das Zeichen <strong>Variante</strong> hinter dem Titel), auch <strong>Variante … bearbeiten</strong>, <strong>Vorschau der Variante öffnen</strong> und <strong>Satz … veröffentlichen …</strong>. <strong>Löschen …</strong> und <strong>Variante … löschen …</strong> sehen nur Administratoren.</li>
</ul>

<h4>Die Karten</h4>
<p>Je <strong>Gruppe</strong> eine Karte (z.B. Seiten, Rechtliches, Bausteine, Mails) — in der Folge, die die Einrichtung der Webseite festlegt. Inhalte ohne Gruppe stehen in der Karte <strong>Ohne Gruppe</strong> zuletzt; sie erscheint nur, wenn es solche gibt. Die Zahl im Kartenkopf sagt, wie viele Inhalte die Karte zeigt. Je Zeile: <strong>Titel</strong> (ein langer Titel bricht auf eine zweite Zeile um) und <strong>Geändert</strong> (an welchem Tag die Live-Fassung zuletzt gespeichert wurde; mit der Maus darüber auch die Uhrzeit). Den Kurznamen, unter dem die Webseite den Inhalt lädt (z.B. «home»), zeigt das Fenster «Bearbeiten» als <strong>Slug</strong>. Auf einem breiten Bildschirm stehen bis zu vier Karten nebeneinander, auf dem Handy eine untereinander; dort bleibt je Zeile nur der Titel.</p>
<p>Das <strong>+</strong> im Kartenkopf legt einen neuen Inhalt in dieser Gruppe an. Die Gruppe eines Inhalts änderst du beim Bearbeiten; sie gilt für alle Sprachen gleich.</p>

<h4>Verschieben</h4>
<p>In jeder Karte bestimmst du die Reihenfolge selbst, z.B. die Startseite zuerst und die AGB zuletzt. Sie gilt für die Webseite als Ganzes, in allen Sprachen.</p>
<ul>
    <li>Am Griff <strong>⠿</strong> vorne in der Zeile ziehen und loslassen — gespeichert wird sofort. Esc bricht ab; losgelassen ausserhalb der Karte springt die Zeile zurück.</li>
    <li>Mit der Tastatur: auf dem Griff <strong>Alt+↑</strong> / <strong>Alt+↓</strong>.</li>
    <li>Ohne Maus oder auf dem Handy: ⋮ › <strong>Nach oben</strong> / <strong>Nach unten</strong>.</li>
</ul>
<p>Verschoben wird nur innerhalb einer Karte; in eine andere Gruppe kommt ein Inhalt beim Bearbeiten. Ein neuer Inhalt und einer mit neuer Gruppe stehen am Ende ihrer Karte. Während einer Suche wird nicht verschoben.</p>

<h4>Suchen</h4>
<p>Ein Klick auf <strong>Titel</strong> im Kopf einer Karte öffnet die Suche. Sie gilt für alle Karten: Karten mit Treffern zeigen nur diese, die anderen stehen mit «0». <strong>Zurücksetzen</strong> über den Karten hebt die Suche auf.</p>

<h4>Einklappen</h4>
<p>Der Pfeil rechts im Kartenkopf klappt die Karte auf ihren Kopf zu oder wieder auf. Das bleibt für dich gespeichert, auch am nächsten Computer. Eine Suche öffnet eingeklappte Karten mit Treffern, solange sie läuft.</p>

<h4>Live, Version, Variante</h4>
<p><strong>Live</strong> ist, was Besucher sehen. Jedes Speichern und jedes Umschalten sichert den bisherigen Stand als <strong>Version</strong>. Eine Version lässt sich nicht bearbeiten: <strong>Wiederherstellen</strong> macht sie wieder live, der Stand davor wird selbst zur Version.</p>
<p>Eine <strong>Variante</strong> ist eine Kopie, die du änderst, ohne dass Besucher etwas sehen. Varianten mit demselben Namen bilden einen <strong>Satz</strong> (z.B. alle Texte für die Herbstaktion). <strong>Vorschau der Variante öffnen</strong> zeigt die Webseite mit dem Satz; <strong>Satz … veröffentlichen</strong> macht alle Inhalte des Satzes in allen Sprachen auf einmal live — die bisherigen Fassungen bleiben als Versionen.</p>
<p>Einen Abschnitt direkt auf der Seite ändern: auf der Webseite in der Werkzeugleiste am Rand den Schalter <strong>Seite bearbeiten</strong> einschalten und den Stift beim Abschnitt anklicken.</p>

<h4>Das Fenster «Versionen»</h4>
<p>⋮ › <strong>Versionen (n) …</strong> öffnet die gesicherten Stände eines Inhalts in der Bearbeitungssprache, der neueste zuoberst. Oben steht, wann die Live-Fassung zuletzt gespeichert wurde. Je Version: <strong>Gespeichert</strong> (wann dieser Stand geschrieben wurde), <strong>von</strong> (wer; «älterer Stand» bei Ständen ohne Angabe) und <strong>Blöcke</strong>. Das ⋮ einer Version bietet <strong>Vorschau öffnen</strong>, <strong>Wiederherstellen …</strong> und — nur für Administratoren — <strong>Löschen …</strong>. Das <strong>×</strong> oben rechts (oder Esc) schliesst das Fenster.</p>
