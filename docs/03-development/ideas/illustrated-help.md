# Illustrated help — screenshots of the demo, one key per screen, for the in-app help and the website

**Status:** `[IDEA]` — recorded by the owner 2026-12-08 («quasi die Erweiterung der Hilfe, kann
auch für die Webseite verwendet werden, um das Backend zu erklären»). Not planned yet: the build
plan comes after the contact stages of [`ui-patterns-bauplan.md`](../ui-patterns-bauplan.md).
**Date:** 2026-12-08

---

## What the owner wants

The in-app help (ADR-048, one `*.help.tpl.php` per screen, F1) gets pictures of the screen it
explains. The same texts and pictures explain the backend on a website. *(owner)*

## The idea in three points

1. **One stable key per screen and state** — e.g. `kontakte/liste`, `kontakte/bearbeiten-debitor`,
   `kontakte/neu` — in ONE manifest that names, per key: the demo URL, the steps to reach the state
   (open a dialog, open a menu, F1 in a field), the viewport, and the help template it belongs to.
   The manifest is the index; nothing else maps a picture to a screen.
2. **Pictures are generated, never made by hand** — a script drives headless Chrome against the
   demo installation (`demo.order-concept.ch`, invented data only, so the pictures may be
   published) and writes one image per key. Re-run after every screen change; a stale picture is
   worse than none. The script of the UI audit (2026-12-07/08) is the starting point.
3. **The help references a picture by its key**, not by a file path — the in-app help and the
   website render the same key.

## Already now

The before/after shots of the contact stages (ui-patterns K1–K8) are named with these keys, so
they are usable later.

## Open (for the plan)

- Where the images live (package assets vs. a separate artefact) and how they are versioned with
  the framework release.
- Light / dark theme, the font-size slider, the phone width — one picture or several per key.
- What happens when the screen of a project override differs from the framework's.
- Data privacy: only the demo is ever photographed — never a client installation.
