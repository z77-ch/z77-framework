<?php
/**
 * Help of the backend member-accounts list — Service › Member-Konten (ADR-048, HELP-003:
 * attached by `AccountsControllerTrait::listAction()` with `toolbar: true`, beside the
 * «n Konten warten auf Freischaltung» status of module-backend's `list.hc2`). The states, the three row actions and what each
 * does to the account and its mails, a section per column (`data-help-field` = the search key). A host may narrow the list (`memberListRows()`) and rename
 * it (`memberListTitle()`); the text stays general. Also prompt material of the KI-Assistent
 * (ADR-055).
 */
?>
<h3>Member-Konten</h3>
<p>Die Konten des <strong>Mitgliederbereichs</strong> (Login der Kunden auf der Website): eine <strong>Registrierung freischalten</strong> oder ablehnen, den <strong>Zwei-Faktor-Schutz</strong> (2FA) zurücksetzen, wenn jemand sein Handy verloren hat.</p>
<p>Oben steht, wie viele Konten auf die Freischaltung warten («2 Konten warten auf Freischaltung» bzw. «Keine Freischaltung offen»); die Zahl rechts im Kopf der Liste zählt die Konten der Liste, bei einer Suche die gefundenen. Die wartenden (<strong>bestätigt, wartet</strong>) stehen zuoberst, dann die noch nicht bestätigten, dann die aktiven.</p>
<p>Ein Klick in eine Spalte öffnet die Suche dieser Spalte, ein Klick auf den Titel sortiert. Die Liste zeigt 50 Konten pro Seite. Mehr dazu in der Hilfe «Listen bedienen».</p>
<p>Was du mit einem Konto tun kannst, steht <strong>links in der Zeile</strong>: bei einem wartenden Konto das Menü <strong>⋮</strong> mit «Freischalten …» und «Ablehnen …», sonst das Symbol der einen möglichen Aktion. Ist dort nichts, gibt es nichts zu tun.</p>

<h3>Status eines Kontos</h3>
<ul>
    <li><strong>registriert</strong> (grau): hat sich angemeldet, die E-Mail-Adresse aber noch nicht über den Link in der Bestätigungs-E-Mail bestätigt.</li>
    <li><strong>bestätigt, wartet</strong> (gelb): die Adresse ist bestätigt; das Konto wartet auf deine Freischaltung. Bis dahin sieht es im Mitgliederbereich nichts.</li>
    <li><strong>aktiv</strong> (grün): freigeschaltet; die Person kann sich anmelden und arbeiten.</li>
</ul>

<h3>Freischalten</h3>
<p><strong>Freischalten …</strong> (im Menü ⋮, nur bei «bestätigt, wartet») fragt nach und nennt, ob ein neuer Mandant entsteht oder das Konto an einen bestehenden angehängt wird. Danach ist das Konto <strong>aktiv</strong>, und die Person bekommt die E-Mail «Ihr Zugang ist freigeschaltet» mit dem Link zum Mitgliederbereich, in ihrer Sprache. Scheitert dabei der Schritt des Projekts (z.B. das Anlegen des Mandanten), bleibt das Konto wartend und die Meldung sagt warum.</p>

<h3>Ablehnen</h3>
<p><strong>Ablehnen …</strong> (im Menü ⋮ oder als Papierkorb, bei jedem Konto, das noch nicht aktiv ist) <strong>löscht</strong> das Konto nach einer Bestätigung. Es geht <strong>keine</strong> E-Mail hinaus. Willst du der Person absagen, schreib ihr selbst. Ein aktives Konto lässt sich hier nicht löschen; die Person löscht es selbst in ihrem Profil.</p>

<h3>2FA zurücksetzen</h3>
<p><strong>2FA-Reset</strong> (das Handy-Symbol, nur bei einem Konto mit eingerichtetem Zwei-Faktor-Schutz) entfernt den Schutz nach einer Bestätigung. Das Konto bleibt, wie es ist; die Person meldet sich danach nur mit dem Link per E-Mail an, bis sie im Profil wieder einen Zwei-Faktor-Schutz einrichtet. Ihre laufenden Anmeldungen enden, und sie bekommt eine Mitteilung per E-Mail (ohne Link). Prüfe vorher, dass wirklich die Person selbst darum bittet.</p>

<h3>Wie man in den Mitgliederbereich kommt</h3>
<p>Angemeldet wird ohne Passwort: die Person gibt ihre E-Mail ein und bekommt einen Anmelde-Link per E-Mail. Neue Konten entstehen über die Registrierung auf der Website (danach Freischaltung hier) oder über eine Einladung.</p>

<h3>Spalten</h3>
<p>Mit <strong>Spalten</strong> links im Kopf der Liste wählst du selbst, welche Spalten du siehst. <strong>Registriert</strong>, <strong>Bestätigt</strong> und <strong>Mandant</strong> sind am Anfang ausgeblendet; setze dort das Häkchen, wenn du sie brauchst. Die <strong>E-Mail</strong> bleibt immer. Ein schmales Fenster blendet zuerst die Firma, dann den Namen aus.</p>
<section data-help-field="f_email">
<h3>E-Mail</h3>
<p>Mit dieser Adresse meldet sich die Person an. Suche: ein Teil der Adresse.</p>
</section>
<section data-help-field="f_name">
<h3>Name</h3>
<p>Vorname und Name, wie die Person sie angegeben hat. Suche: ein Teil davon.</p>
</section>
<section data-help-field="f_company">
<h3>Firma</h3>
<p>Firma oder <?= e(\Z77\Module\Member\Services\TenantNoun::fromConfig()->singular()) ?>, wie die Person sie angegeben hat. Suche: ein Teil davon.</p>
</section>
<section data-help-field="f_created">
<h3>Registriert</h3>
<p>Wann das Konto entstanden ist. Suche: Tag (<code>15.11.2026</code>), Monat (<code>11.2026</code>) oder Jahr.</p>
</section>
<section data-help-field="f_confirmed">
<h3>Bestätigt</h3>
<p>Wann die E-Mail-Adresse bestätigt wurde. Leer, solange das nicht geschehen ist. Suche: Tag, Monat oder Jahr.</p>
</section>
<section data-help-field="f_tenant">
<h3>Mandant</h3>
<p>Für wen das Konto arbeitet. Suche: ein Teil des Namens.</p>
</section>
<section data-help-field="f_activation">
<h3>Freischaltung</h3>
<p>Nur bei einem wartenden Konto: was die Freischaltung tut. «erzeugt einen neuen Mandanten» heisst, die Person hat sich selbst registriert. «hängt an «…» an» heisst, sie wurde zu einem bestehenden Mandanten eingeladen. Ist der Text abgeschnitten, zeig mit der Maus darauf. Suche: ein Teil des Textes, zum Beispiel <code>neuen</code>.</p>
</section>
<section data-help-field="f_state">
<h3>Status</h3>
<p>Siehe «Status eines Kontos». Suche: ein Teil des Wortes, zum Beispiel <code>wartet</code>.</p>
</section>
<section data-help-field="f_note">
<h3>Hinweis</h3>
<p>Ein Hinweis deines Projekts zu einem Konto. Die Spalte gibt es nur, wenn es einen Hinweis gibt. Suche: ein Teil des Textes.</p>
</section>
