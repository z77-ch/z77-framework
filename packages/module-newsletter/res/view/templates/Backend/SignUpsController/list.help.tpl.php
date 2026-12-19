<?php
/**
 * Help of Newsletter › Anmeldungen (ADR-048, HELP-003: attached by `SignUpsControllerTrait::signUpsPage()` with
 * `toolbar: true`) — what a sign-up is, the four words of «Status» and what to do with each, the mail, the two
 * tabs, the ⋮, who may do what (the roles are the backend config's, plan S11), how long a sign-up is kept. Also
 * prompt material of the KI-Assistent (ADR-055). Facts: SignUpStatus, SignUpRequests, SignUpWords, NewsletterSignUp.
 */
?>
<h3>Anmeldungen</h3>
<p>Wer sich auf der Website anmeldet, bekommt eine E-Mail mit einem Link. Erst mit dem Klick darauf ist die Anmeldung bestätigt und wird angelegt, beim Newsletter als «ja» im Marketing-Datensatz. Hier steht jede Anmeldung mit dem, was daraus geworden ist. Von Hand entsteht hier nichts: eine Einwilligung am Telefon erfasst du bei den Marketing-Datensätzen.</p>

<h3>Status: muss ich etwas tun?</h3>
<ul>
    <li><strong>wartet</strong> — die Person hat den Link noch nicht angeklickt, er ist noch gültig. Nichts zu tun.</li>
    <li><strong>nicht bestätigt</strong> — der Link ist abgelaufen, ohne Klick. Du kannst die Anmeldung freigeben, wenn dir die Person auf einem anderen Weg zugestimmt hat, oder sie stehen lassen.</li>
    <li><strong>Fehler</strong> — die Anmeldung ist bestätigt, konnte aber nicht angelegt werden. Dafür ist <strong>⋮ › Nochmals versuchen …</strong> da. Der Grund steht in der Anmeldung (Öffnen). Jeder Fehler steht auch auf dem Dashboard, bis er erledigt ist.</li>
    <li><strong>erledigt</strong> — angemeldet, oder bewusst abgelehnt; der Grund steht unter «Ergebnis». Diese Anmeldungen stehen im Reiter «Erledigt».</li>
</ul>

<h3>Mail: hat die Person eine Mail bekommen?</h3>
<ul>
    <li><strong>gesendet</strong>, <strong>2× gesendet</strong> — so viele Bestätigungsmails gingen in den Postausgang. Ob eine angekommen ist, zeigt Service › Postausgang.</li>
    <li><strong>keine · unzustellbar</strong> — die Adresse ist gesperrt, weil Mails nicht ankommen (Marketing-Datensätze › Sperrliste). Der Besucher erfährt auf der Website nichts davon; du siehst es nur hier. Geht die Adresse wieder, nimm sie zuerst von der Sperrliste und sende die Mail dann erneut.</li>
    <li><strong>keine · Obergrenze</strong> — an diese Adresse gingen vor Kurzem schon so viele Bestätigungsmails, wie erlaubt sind. Das schützt fremde Postfächer.</li>
    <li><strong>keine · Testbetrieb</strong> — auf einer Testinstallation ist keine Umleitungsadresse eingestellt.</li>
    <li><strong>keine · Postausgang</strong> — der Postausgang hat die Mail nicht angenommen; der Grund steht im Fehlerprotokoll.</li>
</ul>

<h3>Wenn sich jemand nochmals anmeldet</h3>
<p>Gibt die Person dasselbe nochmals ein, solange ihr Link gültig ist, entsteht keine zweite Anmeldung. Sie bekommt die Mail mit demselben Link nochmals, und er gilt ab dann neu. Das geschieht frühestens 24 Stunden nach der letzten Mail, nie über die Obergrenze hinaus und nie an eine unzustellbare Adresse. Die Website sagt in jedem Fall dasselbe.</p>

<h3>Was das ⋮ anbietet</h3>
<ul>
    <li><strong>Öffnen</strong> — die Anmeldung mit dem, was eingegeben wurde, und ihrem Verlauf. Nur lesen.</li>
    <li><strong>Freigeben …</strong> (bei «wartet» und «nicht bestätigt») — du bestätigst anstelle der Person und gibst an, woher ihre Zustimmung kommt. Nicht jede Art von Anmeldung lässt das zu; fehlt der Punkt, kann nur die Person selbst bestätigen.</li>
    <li><strong>Mail erneut senden …</strong> (bei «wartet») — derselbe Link noch einmal. Er wird dadurch nicht länger gültig, und die Mail zählt zur Obergrenze wie jede andere.</li>
    <li><strong>Nochmals versuchen …</strong> (bei «Fehler») — die Anmeldung wird nochmals angelegt. Wer sie wann bestätigt hat, bleibt. Hat die Person nach der Bestätigung nein gesagt, gilt das Nein: die Anmeldung ist dann als «Abgelehnt» erledigt.</li>
    <li><strong>Verwerfen …</strong> (bei «Fehler») — die Anmeldung wird gelöscht. Ist sie von der Person bestätigt, weiss sie davon nichts: zuerst mit ihr klären.</li>
</ul>

<h3>Wer darf was?</h3>
<p>Dieser Menüpunkt und alle Schritte gehören im Normalfall dem Administrator. Wer ihn sonst noch öffnen, freigeben, erneut senden oder verwerfen darf, ist in der Konfiguration des Projekts eingestellt. Ein Schritt, den deine Rolle nicht erlaubt, steht nicht im ⋮.</p>

<h3>Wie lange bleibt eine Anmeldung?</h3>
<p>Eine nicht bestätigte wird 30 Tage nach dem Eingang gelöscht, aber nicht, solange ihr Link gültig ist. Eine erledigte bleibt ab der Bestätigung 12 Monate als Nachweis und wird dann gelöscht. Das geschieht von selbst bei jeder neuen Anmeldung; ist der Job «Anmeldungen aufräumen» unter Service › Jobs eingeplant, auch ohne eine neue. Ein «Fehler» bleibt, bis er behoben oder verworfen ist. Der Marketing-Datensatz bleibt davon unberührt.</p>

<h3>Reiter, Filter, Spalten</h3>
<p><strong>Offen</strong> zeigt die neusten Anmeldungen zuerst, <strong>Erledigt</strong> die neusten Bestätigungen; das Schloss öffnet eine erledigte Anmeldung. Der Filter <strong>Status</strong> zeigt nur einen Status. Gibt es auf der Website mehr als eine Art von Anmeldung, kommen die Spalte und der Filter <strong>Anmeldung für</strong> dazu.</p>
<p>Ein Klick auf einen Spaltentitel sortiert, ein Klick auf eine E-Mail öffnet die Suche. <strong>Zurücksetzen</strong> hebt Suche und Sortierung auf. Unter <strong>Spalten</strong> wählst du, welche Spalten du siehst, je Reiter eine eigene Wahl; <strong>E-Mail</strong> bleibt immer. Mehr dazu in der Hilfe «Listen bedienen».</p>
