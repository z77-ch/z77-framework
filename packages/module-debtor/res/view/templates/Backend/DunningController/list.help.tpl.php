<?php
/**
 * Help for «Mahnungen» (ADR-048, HELP-003) — attached by `listAction()` with `toolbar: true`, opened
 * with «?» at the right end of the toolbar. Since the screen's three tabs (owner 2026-12-09, F1–F11)
 * one section per tab, the two selection actions and the filters; the explanations that stood on the
 * screen live here (D7). One field section for «Stichtag» (`as_of`), the field of the toolbar.
 */
?>
<h3>Mahnungen</h3>
<p>Mahnen: welche Rechnungen sind überfällig und reif für eine Zahlungserinnerung oder Mahnung, einen Mahnlauf starten, die Mahnungen drucken oder per E-Mail senden — und sehen, welche gemahnten Rechnungen noch offen und welche erledigt sind. Drei Reiter: <strong>Fällig</strong> · <strong>Gemahnt</strong> · <strong>Erledigt</strong>. Die Zahl im Reiter nennt, wie viele Rechnungen dort stehen.</p>

<h4>Fällig</h4>
<p>Die fälligen Mahnungen auf den <strong>Stichtag</strong>: jede verbuchte Rechnung mit offenem Betrag, für die die nächste Mahnstufe fällig ist — mit dem Fälligkeitsdatum, dem offenen Betrag, der bisherigen und der nächsten Stufe, seit wann sie fällig ist und der Gebühr der nächsten Stufe. Debitoren mit Mahnsperre oder inaktive Debitoren erscheinen nicht, ebenso eine Rechnung, die die letzte Stufe schon erreicht hat. Die Stufen, ihre Fristen und Gebühren stehen unter Stammdaten › Auftragswesen › Mahnstufen. Das Schloss am Zeilenanfang öffnet die Rechnung (verbucht, nur lesen). Die Spaltentitel sortieren; gesucht wird in diesem Reiter nicht — die Liste ist kurz und wird auf den Stichtag gerechnet.</p>

<h4>Mahnlauf starten</h4>
<p><strong>Mahnlauf starten</strong> erstellt für jede angekreuzte Rechnung eine Mahnung auf der nächsten Stufe, datiert auf den Stichtag; alle Fälligen sind vorab angekreuzt. Trägt die Stufe eine Gebühr, wird dazu ein Gebühren-Beleg erstellt und verbucht (mit der MWST der gemahnten Rechnung, wenn die Firma MWST-pflichtig ist); die Mahnung trägt einen QR-Zahlteil über offenen Betrag und Gebühr. Danach zeigt der Reiter <strong>Gemahnt</strong> die Rechnungen dieses Laufs (Filter «Mahnlauf»). Hat sich seit dem Anzeigen etwas geändert, wird der ganze Lauf abgewiesen und nichts erstellt. Eine Gebühr mit MWST geht nicht in eine MWST-Periode, deren Abrechnung schon gebucht ist — dann den Stichtag in die laufende Periode legen. Eine Mahnung lässt sich nicht zurücknehmen — eine falsche Gebühr wird mit einer Gutschrift auf den Gebühren-Beleg korrigiert.</p>

<h4>Gemahnt</h4>
<p>Jede gemahnte Rechnung, auf der noch etwas offen ist, in einer Zeile mit ihrer <strong>letzten</strong> Mahnung: die Stufe, <strong>Gemahnt am</strong> (das Datum des Mahnlaufs; wer ihn gestartet hat, zeigt die Spalte «Mahnlauf» und der Tooltip auf dem Datum), <strong>Offen</strong> — der offene Betrag der Rechnung HEUTE (den Betrag zur Zeit der Mahnung nennt ihr PDF) —, <strong>Gebühr offen</strong>, <strong>Versand</strong> (gesendet, im Postausgang, fehlgeschlagen, nicht gesendet; die ganze Zeile im Tooltip) und die E-Mail-Adresse der Rechnung. Eine bezahlte Rechnung, deren Gebühr noch offen ist, bleibt hier, bis auch die Gebühr bezahlt ist. Frühere Stufen und ihre PDF stehen in der Rechnung unter «Mahnungen».</p>
<p><strong>Nächste Stufe</strong> sagt, warum eine Rechnung (noch nicht) im Reiter «Fällig» steht: «… fällig», «… ab» einem Tag, <strong>letzte Stufe</strong> (die höchste Mahnstufe ist erreicht — z77 mahnt danach nicht weiter, das Weitere geschieht von Hand), «Mahnsperre», «Debitor inaktiv» oder «Gebühr offen».</p>
<p>Das <strong>⋮</strong> einer Zeile: <strong>Rechnung öffnen</strong>, <strong>Mahnung als PDF öffnen</strong> (in einem neuen Tab), <strong>Per E-Mail senden …</strong> — die Mahnung als PDF an die E-Mail-Adresse der Rechnungsadresse, mit «Senden als»; nochmals senden heisst dort <strong>Erneut senden …</strong> — und, wenn die Stufe eine Gebühr trägt, den <strong>Gebühren-Beleg</strong> öffnen. Fehlt die Adresse, sagt es die Bestätigung. Betreff und Text: Service › E-Mail › Beleg-Mails, «Mahnung».</p>
<p>Die Filter in der Werkzeugzeile: <strong>Mahnlauf</strong> (ein Lauf, der neueste zuerst), <strong>Versand</strong> («gesendet» heisst: eine E-Mail ging hinaus oder wartet im Postausgang) und <strong>Stufe</strong>. In den Spalten Re-Nr., Kunde, Gemahnt am und Offen wird gesucht: ein Klick in die Spalte öffnet ihre Suche.</p>

<h4>Per E-Mail senden …</h4>
<p>Für die angekreuzten Mahnungen in «Gemahnt» (das Kästchen im Kopf kreuzt alle an): die Bestätigung nennt, wie viele E-Mails gehen, welche übersprungen werden (keine E-Mail-Adresse) und welche schon versendet sind oder im Postausgang warten — die gehen nicht nochmals; eine einzelne Mahnung nochmals senden: «Erneut senden …» im ⋮. Alle Mahnungen eines Laufs auf einmal: Filter «Mahnlauf» und «Versand: nicht gesendet», alle ankreuzen, <strong>Per E-Mail senden …</strong>. Jede Mahnung geht als eigene E-Mail mit ihrem PDF, erstellt beim Versand; der Versand läuft im Hintergrund (Service › Postausgang). Absender ist das eingerichtete Mail-Konto mit deinem Anzeigenamen («Senden als»), Antworten gehen an die dort gewählte Adresse.</p>

<h4>Erledigt</h4>
<p>Gemahnte Rechnungen, auf denen nichts mehr offen ist — weder auf der Rechnung noch auf ihrer Gebühr. <strong>Wie</strong> sagt, wie sie erledigt wurde: <strong>bezahlt</strong>, <strong>gutgeschrieben</strong> (eine Gutschrift deckt sie) oder <strong>abgeschrieben</strong> (als Verlust ausgebucht); <strong>Erledigt am</strong> ist der Tag der letzten Zahlung oder Gutschrift. Nur lesen: das Schloss öffnet die Rechnung. Der Filter <strong>Zeitraum</strong> beginnt auf «letzte 90 Tage» (auch «dieses Jahr», «alle»), der Filter <strong>Wie</strong> zeigt eine Art der Erledigung.</p>

<section data-help-field="as_of">
<h3>Stichtag</h3>
<p>Der Tag, auf den der Reiter «Fällig» rechnet und auf den der Mahnlauf datiert wird; leer heisst heute. <strong>Anzeigen</strong> liest die Liste für den gewählten Tag neu. Der Stichtag darf nicht in der Zukunft liegen und nicht vor dem letzten Mahnlauf.</p>
</section>
