<?php
/**
 * Help for the template window (ADR-048) — attached by the trait, opened with «Hilfe» in the title
 * bar or F1; a section per field (`data-help-field` = the field's `name`). The form itself carries
 * no explanations. Also the KI-Assistent's knowledge (ADR-055).
 */
?>
<h3>Belegvorlage</h3>
<p>Eine Belegvorlage ist eine Kachel auf dem Handy — «Tanken», «Büromaterial», «Spesen Essen». Sie legt fest, was gekauft wurde: Soll-Konto und MWST-Code. Wie bezahlt wurde (Haben), kommt aus den Zahlungsarten («Bezahlt mit»).</p>
<p>Die Zahlungsart (Kasse, Firmenkarte, privat ausgelegt) wählt das Handy neben der Vorlage; gepflegt wird sie unter Stammdaten › Finanzen › Zahlungsarten.</p>
<p>Jedes angemeldete Handy zeigt alle <strong>aktiven</strong> Vorlagen in ihrer Reihenfolge, dazu immer «Ohne Vorlage». Eine Änderung gilt für neue Belege; ein erfasster Beleg hat Soll und MWST beim Erfassen übernommen und behält sie. Eine Vorlage wird nie gelöscht, nur <strong>deaktiviert</strong> (Schalter «Aktiv» in der Liste) — die Belege, die sie tragen, behalten sie.</p>
<p>Die Zeile unten im Fenster zählt, wie viele Belege die Vorlage tragen. Wird sie nicht mehr gewünscht: in der Liste deaktivieren. «Inaktiv» heisst: die Kachel erscheint nicht mehr auf dem Handy.</p>
<section data-help-field="label">
<h3>Name</h3>
<p>So heisst die Kachel auf dem Handy, und so lautet der Text eines Belegs, wenn auf dem Handy keiner getippt wird. Kurz halten: «Tanken», «Parkieren».</p>
</section>
<section data-help-field="code">
<h3>Code</h3>
<p>Der Schlüssel, den jeder Beleg speichert: 2–16 Zeichen, Kleinbuchstaben, Ziffern und Bindestrich, mit einem Buchstaben beginnend. Nach dem Anlegen fix — für eine andere Bedeutung eine neue Vorlage anlegen.</p>
</section>
<section data-help-field="icon">
<h3>Symbol</h3>
<p>Das Bild auf der Kachel, aus einer festen Auswahl (kein Hochladen). «Standard» zeigt das allgemeine Belegsymbol.</p>
</section>
<section data-help-field="position">
<h3>Reihenfolge</h3>
<p>In welcher Folge die Kacheln auf dem Handy und in dieser Liste stehen — kleinere Zahl zuerst. Mehrere Vorlagen dürfen dieselbe Zahl haben. Tipp: in Zehnerschritten nummerieren, dann lässt sich später eine dazwischen schieben.</p>
</section>
<section data-help-field="debit_account">
<h3>Soll</h3>
<p>Das Konto, dem der Betrag belastet wird — der Aufwand, z.B. 6210 Treibstoff, 6500 Büromaterial, 6640 Reisespesen. Nur bebuchbare, aktive Konten. Im Belegjournal lässt es sich pro Beleg noch ändern.</p>
<p>Bei <strong>«nur Steuer»</strong> hat die Vorlage kein Soll: z77 setzt beim Verbuchen das Vorsteuerkonto des Codes (VM → 1170, VI → 1171) — das Feld ist gesperrt und zeigt «automatisch».</p>
</section>
<section data-help-field="tax_code">
<h3>MWST-Code</h3>
<p>Der MWST-Code der Belege dieser Vorlage, z.B. VI (Vorsteuer Investitionen und übriger Betriebsaufwand). <strong>«ohne MWST»</strong> ist eine bewusste Wahl (Porti, Bahn international) — ein Beleg mit dieser Vorlage ist damit entschieden. Hat ein Zettel zwei MWST-Sätze, wird der Beleg im Belegjournal aufgeteilt.</p>
<p><strong>«VM — nur Steuer»</strong> (oder VI) macht eine Vorlage für Quittungen, die nur Steuer enthalten — z.B. «Zoll / Einfuhrsteuer»: der Betrag eines solchen Belegs ist die Einfuhrsteuer selbst, z77 bucht ihn ganz als Vorsteuer. Das Handy zeigt die Kachel wie jede andere; der Beleg übernimmt Art und Code der Vorlage.</p>
<p>Ein <strong>Bezugsteuer-Code</strong> (BM, BI, BM2, BI2) macht eine Vorlage für Leistungen aus dem Ausland ohne Schweizer MWST — z.B. «Cloud-Abo»: der Betrag eines solchen Belegs ist die Basis (ohne Schweizer MWST), z77 bucht die Bezugsteuer als Schuld und gleich als Vorsteuer, in derselben Buchung wie den Aufwand. Soll ist der Aufwand wie bei jeder Vorlage.</p>
</section>
