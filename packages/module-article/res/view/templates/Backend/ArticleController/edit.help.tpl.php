<?php
/**
 * Help for the article window (ADR-048) — attached by the trait, opened with «Hilfe» in the
 * title bar or F1; a section per field (`data-help-field` = the field's `name`). The form
 * itself carries no explanations.
 *
 * @var bool $ledger       module-financial is there — the account is checked
 * @var bool $liableToVat  the mandator is liable to VAT — else «MWST-Code» and «Preis ist» are not in the form
 */
?>
<h3>Artikel</h3>
<p>Artikel anlegen oder ändern: Nummer, Bezeichnung, Beschreibung, Einheit, Preis mit «gültig ab» (Preisänderung, Preisverlauf), MWST-Code, Ertragskonto und Warengruppe, im Abschnitt «Lager» Bestand führen und Einstandswert; Artikel deaktivieren oder löschen.</p>
<p>Ein Artikel ist das, was eine Auftragsposition vorschlägt; jede Position mit Preis ist ein Artikel. Die Position übernimmt die Werte bei der Wahl des Artikels als Kopie — ändert der Artikel später, bleiben bestehende Aufträge und Rechnungen, wie sie sind. Text und Preis lassen sich auf der Position überschreiben; MWST-Code und Konto kommen immer vom Artikel (ein anderes Konto ist ein anderer Artikel).</p>
<p>Ein Artikel wird <strong>deaktiviert</strong> (Schalter «Aktiv» in der Liste), sobald er nicht mehr angeboten werden soll — bestehende Positionen behalten ihn. <strong>Löschen …</strong> geht nur, solange ihn keine Position verwendet; wird er verwendet, bleibt er stehen — dann mit dem Schalter «Aktiv» deaktivieren.</p>

<section data-help-field="product_group">
<h3>Warengruppe</h3>
<p>Jeder Artikel hängt in genau <strong>einer</strong> Warengruppe — in einer Hauptgruppe oder in einer Untergruppe, jede Ebene ist erlaubt. Die Warengruppen werden unter Stammdaten › Auftragswesen › Warengruppen gepflegt; angeboten werden die aktiven, eine inaktiv gestellte bleibt für den Artikel, der schon darin hängt.</p>
<p>Das Feld öffnet den ganzen Baum: ein Suchfeld findet eine Gruppe auf allen Ebenen (mit ihrem Pfad), «›» öffnet die nächste Ebene. Eine inaktive Gruppe, unter der aktive hängen, steht nur im Pfad.</p>
<p>Ein <strong>neuer</strong> Artikel übernimmt MWST-Code und Ertragskonto, die die Warengruppe vorgibt (oder die nächste Gruppe darüber, die etwas vorgibt): vorausgefüllt, wenn «+ Artikel» bei gewählter Warengruppe geöffnet wird, und beim Anlegen für ein leer gelassenes Feld. Bestehende Artikel ändern sich nie, wenn eine Vorgabe ändert. Wird eine Warengruppe verschoben, wandern ihre Artikel mit.</p>
</section>

<section data-help-field="number">
<h3>Artikelnummer</h3>
<p>Frei wählbar, ohne Leerzeichen, höchstens 32 Zeichen, eindeutig über alle Artikel. Sie wird auf Offerten, Lieferscheinen und Rechnungen gedruckt — darum nicht aus einer Gruppe abgeleitet. Eine geänderte Nummer gilt für neue Positionen; gedruckte Belege behalten die alte.</p>
</section>

<section data-help-field="name">
<h3>Bezeichnung</h3>
<p>Der Text, den eine neue Position vorschlägt (die erste Zeile, darunter die Beschreibung). Auf der Position lässt er sich ergänzen oder ersetzen (z.B. «Beratung Oktober»).</p>
</section>

<section data-help-field="description">
<h3>Beschreibung</h3>
<p>Freiwillig, mehrzeilig, höchstens 1500 Zeichen — gilt für den Artikel als Ganzes (alle Varianten). Wird der Artikel auf einer Auftragsposition gewählt, steht im Text der Position zuerst die Bezeichnung, ab der zweiten Zeile die Beschreibung. Auf der Position bleibt alles änderbar; geändert wird nur diese Position, nicht der Artikel. Auf Offerte, Auftragsbestätigung, Lieferschein und Rechnung wird die erste Zeile fett gedruckt, die Beschreibung darunter normal.</p>
</section>

<section data-help-field="unit">
<h3>Einheit</h3>
<p>«Stk», «h», «Fl.» … — leer für eine Pauschale ohne Menge. Ein Stunden- und ein Viertelstundentarif sind derselbe Artikel: die Menge darf Dezimalen haben (0.25).</p>
</section>

<section data-help-field="price">
<h3>Preis</h3>
<p>Der Preis pro Einheit, nicht negativ — eine Rücknahme ist eine Position mit negativer Menge. Eine Position schlägt den Preis vor, der am <strong>Auftragsdatum</strong> gilt.</p>
<p>Der Preis ist <strong>freiwillig</strong>: leer gelassen, wird er im Auftrag gesetzt — die Position schlägt dann keinen Preis vor und verlangt einen. Die Artikelliste zeigt «–». Hat der Artikel schon einen Preis, ändert ein geleertes Feld nichts: der bisherige Preis bleibt gültig.</p>
</section>

<section data-help-field="valid_from">
<h3>Gültig ab</h3>
<p>Ab welchem Tag der Preis gilt (vorgeschlagen: heute; ohne Preis wird das Datum nicht gebraucht). Ein geänderter Preis wird als <strong>neuer Eintrag</strong> im Preisverlauf gespeichert, der alte bleibt für Aufträge mit früherem Datum gültig. Am selben Tag nochmals geändert, ersetzt er den Eintrag dieses Tages. Unverändert gespeichert, entsteht kein Eintrag. Der <strong>Preisverlauf</strong> am Ende des Fensters zeigt alle Einträge, der neuste zuerst.</p>
</section>

<section data-help-field="price_mode">
<h3>Preis ist netto / brutto</h3>
<p>Ob der Preis die MWST schon enthält. Ein Auftrag in der anderen Art rechnet ihn beim Übernehmen in die Position um.</p>
<p>Ist die Firma nicht mehrwertsteuerpflichtig (Stammdaten › Firma › Mandant, Reiter «UID und MWST»), fehlt das Feld: netto und brutto sind dann derselbe Preis.</p>
</section>

<section data-help-field="tax_code">
<h3>MWST-Code</h3>
<p>Angeboten werden die aktiven Codes; ein Code, den der Artikel schon trägt, bleibt wählbar, auch wenn er inzwischen deaktiviert ist. Der Satz richtet sich nach dem Leistungsdatum des Belegs, nicht nach dem Artikel. Ein neuer Artikel, bei dem das Feld leer bleibt, übernimmt den Code, den seine Warengruppe vorgibt.</p>
<p>Ist die Firma <strong>nicht mehrwertsteuerpflichtig</strong> (Stammdaten › Firma › Mandant, Reiter «UID und MWST»), ist der MWST-Code freiwillig und fehlt im Formular: Belege werden dann ohne MWST gerechnet. Wird die Firma später mehrwertsteuerpflichtig, braucht jeder aktive Artikel einen Code — die Ersteinrichtung auf dem Dashboard meldet dann «Artikel ohne MWST-Code».<?php if (isset($liableToVat) && !$liableToVat): ?> <strong>Diese Firma ist zurzeit nicht mehrwertsteuerpflichtig.</strong><?php endif; ?></p>
</section>

<section data-help-field="revenue_account">
<h3>Ertragskonto</h3>
<p>Das Konto, auf das der Ertrag einer Position gebucht wird: nur ein Konto vom Typ «Ertrag», das im Kontenplan <strong>auf Belegen wählbar</strong> ist (angeboten werden genau diese). Ein Konto, das im Kontenplan nicht mehr auf Belegen wählbar ist, muss beim nächsten Speichern ersetzt werden. Ein neuer Artikel, bei dem das Feld leer bleibt, übernimmt das Konto, das seine Warengruppe vorgibt.<?php if (empty($ledger)): ?> Ohne Buchhaltungsmodul wird die Nummer nicht geprüft.<?php endif; ?></p>
</section>

<section data-help-field="stock_relevant">
<h3>Führt Bestand</h3>
<p>Ob für diesen Artikel ein Lagerbestand geführt wird (Ware) oder nicht (Dienstleistung, Gebühr). Mit «Führt Bestand» zeigt der Abschnitt «Lager» darunter den <strong>Bestand</strong> (was an Lager ist), das <strong>Reservierte</strong> (was bestätigte Aufträge noch brauchen) und das <strong>Verfügbare</strong> (Bestand minus Reserviert); die Artikelliste zeigt den Bestand in der Spalte «Bestand», und der Artikel steht unter Auftragswesen › Lager › Bestand. <strong>Bewegungen</strong> rechts in der Aktionszeile öffnet Lager › Bewegungen mit allen Buchungen dieses Artikels.</p>
<p>Ein bestätigter Auftrag reserviert die Menge, ein gelieferter bucht sie ab. Gebucht wird jede Artikelposition, auch ohne «Führt Bestand» — der Schalter entscheidet nur, ob der Bestand gezeigt wird. Wird er später eingeschaltet, stimmen die Reservierungen sofort. Der Bestand stimmt erst, wenn die Ware einmal gezählt ist.</p>
<p>Ein Bestand darf <strong>negativ</strong> werden (rot): die Ware ist geliefert, der Eingang noch nicht erfasst. Wareneingänge, Korrekturen, Schwund und Bruch erfasst man unter Auftragswesen › Lager › Bestand mit <strong>+ Wareneingang ▾</strong>. Gezählt wird unter Lager › <strong>Inventur</strong>.</p>
</section>

<section data-help-field="cost_price">
<h3>Einstandswert</h3>
<p>Was eine Einheit im Einkauf kostet — ohne MWST, wenn die Vorsteuer abgezogen wird. Freiwillig. Es gibt <strong>einen</strong> Wert, ohne Verlauf: ein neuer Wert ersetzt den bisherigen, ein geleertes Feld entfernt ihn.</p>
<p>Der Einstandswert bewertet den Bestand: unter Lager › Bestand zeigen die Spalten «Einstandswert» und «Wert» (Bestand × Einstandswert), und die Inventurliste und «Bestand per Stichtag» rechnen damit den Warenwert. Gebucht wird nichts — die Bewertung ist eine Liste für den Treuhänder.</p>
</section>
