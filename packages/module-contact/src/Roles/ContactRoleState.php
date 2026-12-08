<?php

namespace Z77\Module\Contact\Roles;

/**
 * What a {@see ContactRoleInterface} answers about one contact — the contact
 * editor renders it as it is and adds nothing of its own.
 *
 * The role switches are fields of the contact dialog, taken with «Speichern» (ui-patterns K2,
 * owner 2026-12-08 Q1) — the switch is never locked:
 *
 *   - `on`         the contact has the role;
 *   - `summary`    one line of state («Kundennummer 1000 · 30 Tage netto»), '' = none; the
 *                  dialog shows it ONLY while the role is on (its facts, no «what you will
 *                  get» sentence — what `stateForNew()` / an off state answer is not shown);
 *   - `switchable` whether the role may be switched OFF now — never rendered as a lock; until
 *                  ui-patterns K6 the save refuses an «off» of a non-switchable state with
 *                  `reason`, without asking (K6 removes both and turns that «off» into a
 *                  deactivation);
 *   - `reason`     why not, in German, when `switchable` is false;
 *   - `linkUrl`    a dialog of the role's module for the further settings
 *                  (opened with `data-fetch-get`), '' = none; `linkLabel` its button text;
 *   - `offConfirm` the question asked BEFORE switching the role off, in German — what
 *                  switching off destroys («Das Debitorenprofil … wird gelöscht»); '' = off
 *                  at the save (a role whose off loses nothing). With a sentence the
 *                  dialog asks at the save and switches off only with the tick «Ja, <Rolle>
 *                  entfernen» (owner 2026-10-13, review M5 — fetch.md: a destructive step
 *                  is confirmed).
 */
final readonly class ContactRoleState
{
    public function __construct(
        public bool $on,
        public string $summary = '',
        public bool $switchable = true,
        public string $reason = '',
        public string $linkUrl = '',
        public string $linkLabel = '',
        public string $offConfirm = '',
    ) {}
}
