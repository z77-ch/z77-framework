<?php
/**
 * Help for Stammdaten › Kontakte › Kontaktgruppen (ADR-048, HELP-003; contact-groups-bauplan.md
 * §6.2) — attached by `listAction()` with `toolbar: true`; also the KI-Assistent's text. The group
 * dialog and the delete question are modal popups without help of their own — their «?» and F1
 * open this one above them (ui-patterns U2), so the dialog's fields are sections here. Static text.
 */
?>
<h3>Kontaktgruppen</h3>
<p>Kontakte frei einteilen — zum Beispiel <em>Kunden › Schweiz › Deutsch</em> oder <em>Partner</em>. Eine Gruppe kann Untergruppen haben, so tief wie nötig. Ein Kontakt kann in keiner, einer oder mehreren Gruppen sein; zugeteilt wird er im Kontakt selbst, im Abschnitt <strong>Gruppen</strong>.</p>
<p><strong>Eine Gruppe umfasst immer ihre Untergruppen</strong>, wo immer sie gewählt wird: der Filter <strong>Gruppe ▾</strong> in der Kontaktliste zeigt die Kontakte der Gruppe und aller Gruppen darunter. Die Zahl in einer Zeile zählt dasselbe, jeden Kontakt einmal, und führt mit einem Klick zur Kontaktliste dieser Gruppe.</p>
<ul>
    <li><strong>+ Kontaktgruppe</strong> legt eine Gruppe auf der obersten Ebene an.</li>
    <li><strong>⋮</strong> in einer Zeile: <strong>Bearbeiten</strong> (umbenennen oder unter eine andere Gruppe hängen), <strong>Untergruppe anlegen</strong>, <strong>Löschen …</strong>.</li>
    <li>Eine neue oder verschobene Gruppe kommt ans Ende ihrer Ebene; die Reihenfolge lässt sich nicht ändern.</li>
    <li><strong>Löschen</strong>: eine Gruppe mit Untergruppen wird nicht gelöscht — zuerst die Untergruppen verschieben oder löschen. Hat die Gruppe Kontakte, nennt die Frage ihre Zahl; die Kontakte bleiben bestehen, sie verlieren nur diese Gruppe.</li>
</ul>
<section data-help-field="name">
<h4>Name</h4>
<p>Wie die Gruppe heisst, z.B. «Kunden». Auf derselben Ebene darf ein Name nur einmal vorkommen (gross/klein egal); unter einer anderen Gruppe darf er wieder vorkommen — «Kunden › Schweiz › Deutsch» und «Kunden › Deutschland › Deutsch». Wo eine Gruppe allein steht, zeigt das Programm ihren ganzen Pfad.</p>
</section>
<section data-help-field="code">
<h4>Kürzel</h4>
<p>Freiwillig, höchstens 8 Zeichen, z.B. «VIP» oder «CH-DE». Die Kontaktliste zeigt in der Spalte <strong>Gruppen</strong> die Gruppen eines Kontakts mit ihrem Kürzel («VIP · CH-DE») und sucht darin; eine Gruppe ohne Kürzel steht dort mit ihrem gekürzten Namen. Ein Kürzel gehört genau einer Gruppe (gross/klein egal). Leer lassen heisst: kein Kürzel.</p>
</section>
<section data-help-field="parent_id">
<h4>Übergeordnete Gruppe</h4>
<p>Unter welcher Gruppe sie hängt; «— keine» stellt sie auf die oberste Ebene. Eine andere Wahl verschiebt die Gruppe mit ihren Untergruppen und ihren Kontakten. Unter sich selbst oder eine ihrer Untergruppen lässt sie sich nicht hängen.</p>
</section>
