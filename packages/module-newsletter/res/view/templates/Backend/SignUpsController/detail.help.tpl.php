<?php
/**
 * Help of the sign-up window (ADR-048) — its parts in the order shown. Also prompt material of the KI-Assistent
 * (ADR-055). Facts: SignUpsControllerTrait::detailAction(), SignUpWords, SignUpRequests.
 */
?>
<h3>Anmeldung</h3>
<p>Eine Anmeldung, wie sie von der Website kam. Das Fenster ist nur zum Lesen: die Angaben hat der Besucher gemacht, niemand ändert sie. Die Knöpfe oben sind die Schritte, die jetzt möglich sind, dieselben wie im ⋮ der Liste.</p>

<h3>Fehler</h3>
<p>Steht oben eine rote Zeile, ist die Anmeldung bestätigt, konnte aber nicht angelegt werden. Die Zeile nennt den Grund und wie oft es versucht wurde. <strong>Nochmals versuchen …</strong> genügt, wenn der Grund vorbei ist (z. B. die Datenbank war kurz nicht erreichbar). Kommt derselbe Grund wieder, braucht es jemanden, der die Website betreut.</p>

<h3>Link gültig bis</h3>
<p>Bis dann kann die Person die Anmeldung mit dem Link aus der Mail bestätigen. Sendest du die Mail erneut, ändert das daran nichts. Meldet sich die Person selbst nochmals gleich an und bekommt die Mail wieder, gilt der Link ab dann neu. Nach dem Ablauf geht es nur noch mit «Freigeben …», oder die Person meldet sich nochmals an.</p>

<h3>Eingabe</h3>
<p>Was das Formular gespeichert hat. Beim Newsletter ist das nur die E-Mail. Ist die Anmeldung erledigt, sind diese Angaben gelöscht: was es braucht, steht dann im angelegten Datensatz.</p>

<h3>Verlauf</h3>
<p>Was wann geschah und durch wen: «Besucher» hat das Formular gesendet, «Person» den Link angeklickt, «System» sind die automatischen Schritte, ein Benutzername steht für einen Schritt hier im Backend. Bei einer Freigabe steht die Herkunft dabei.</p>
