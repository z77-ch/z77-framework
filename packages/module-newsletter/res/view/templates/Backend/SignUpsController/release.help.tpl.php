<?php
/**
 * Help of «Freigeben …» (ADR-048) — a general part and the section of its field. Also prompt material of the
 * KI-Assistent (ADR-055). Facts: SignUpRequests::release(), NewsletterSignUp::byOperator().
 */
?>
<h3>Anmeldung freigeben</h3>
<p>Die Person hat sich angemeldet, aber den Link in der Mail nicht angeklickt, zum Beispiel weil sie die Mail nicht findet. Hat sie dir auf einem anderen Weg gesagt, dass sie die Anmeldung will, bestätigst du sie hier für sie. Das geht auch, wenn der Link abgelaufen ist. Die Anmeldung wird sofort angelegt und steht danach unter «Erledigt».</p>
<p>Freigeben darfst du nur, was die Person wirklich will. Die Adresse allein ist kein Beweis: ein Formular kann jeder mit einer fremden Adresse ausfüllen.</p>

<h3>Wenn die Freigabe abgelehnt wird</h3>
<p>Hat die Person früher nein gesagt, gilt das weiter: ein Nein nimmt nur sie selbst zurück. Auch eine unzustellbare Adresse lässt sich nicht freigeben. Der Grund steht dann oben im Fenster, und die Anmeldung ist als «Abgelehnt» erledigt. Ihr Link gilt nicht mehr: will die Person sich doch anmelden, füllt sie das Formular nochmals aus und klickt auf den Link in der neuen Mail. Damit hebt sie ihr Nein selbst auf.</p>
<p>Beim Newsletter geht die neue Mail frühestens 24 Stunden nach der letzten Bestätigungsmail hinaus. Meldet sich die Person früher an, steht ihre Anmeldung mit «keine · Obergrenze» in der Liste. Sie bekommt die Mail dann, wenn sie sich nach Ablauf der 24 Stunden nochmals anmeldet oder wenn du «Mail erneut senden …» wählst.</p>

<section data-help-field="release_origin">
<h3>Herkunft</h3>
<p>Wie und wann die Person zugestimmt hat — so genau, dass man es später findet, zum Beispiel «Telefon vom 18.12.» oder «Brief vom 16.12.». Pflicht und danach nicht mehr änderbar: Das ist der Nachweis. Er steht beim Newsletter auch im Marketing-Datensatz.</p>
</section>
