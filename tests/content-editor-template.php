<?php

/**
 * Content editor template harness (CLI) — blueprint mode of the backend block
 * editor (ADR-044), rendered without DI.
 *
 * What is load-bearing here:
 *
 *   - blueprint mode renders one card per slot, in slot order, labelled with the
 *     slot label, and NO block add / move / remove controls — the client cannot
 *     restructure the page from the editor;
 *   - every card carries data-key, so editor.js writes the key back (without it
 *     the save would lose the slot binding);
 *   - list bounds reach the markup (data-min / data-max) and the allowed inline
 *     formatting is shown per field;
 *   - an orphan block is shown read-only (no remove button);
 *   - the optimistic-lock hash is in the form;
 *   - without a blueprint the free editor is unchanged (add bar present);
 *   - slot mode (the page editor, ADR-045 §4): one slot card only, no metadata
 *     fields, posts to the slot URL, cancel talks to the parent window;
 *   - the action row (ADR-049 revision 2026-10-10): ONE `.z77-form-actions` row
 *     between header and body, «Speichern» first, no `.be-modal__footer` left;
 *   - the content list is ONE CARD PER GROUP (C1–C17, owner 2026-12-10, board
 *     «Inhalte-Karten» K1–K19): `ContentCards` (columns, cards in config order, «Ohne
 *     Gruppe» last, the manual order, filter, one search over all cards, the «+», the ⋮
 *     moves, the full order over every language), the `_row` / card list / ⋮ / window
 *     «Versionen» markup, the dialog's field «Gruppe» and its save check, the move's
 *     server checks (source); the group and the place are the CONTENT's (per slug, every
 *     language — C3b, C16), not the document's;
 *   - the editor markup lives in the shared partial `Z77\Shared` `partials/blockEditor`
 *     (ADR-062): the content editor renders the same bytes as before the move, and a
 *     second block registry (a mail block schema) gets the same `data-ce-*` contract;
 *   - every block field whose empty value the server refuses carries the required mark, and a
 *     refused save stands at the field, the row or the block it names (BLOCK-FAULT-001);
 *   - field kind `date` renders `<input type="date">`, `multiselect` a group of
 *     `.be-choice` checkboxes the group's data-bf names (ADR-062 addendum 2026-12-04).
 *
 * Run: php tests/content-editor-template.php
 */

require __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

// PSR-4 for the kernel packages of THIS checkout (no composer install needed).
spl_autoload_register(static function (string $class): void {
    $map = [
        'Z77\\Shared\\'      => '/../packages/kernel/shared/src/',
        'Z77\\Persistence\\' => '/../packages/kernel/persistence/src/',
        'Z77\\Core\\'        => '/../packages/kernel/core/src/',
        // The content cards' definition and rows (`Ui\Content\ContentCards`, 2026-12-10).
        'Z77\\Module\\Backend\\' => '/../packages/module-backend/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = __DIR__ . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use Z77\Shared\Content\Blueprint;
use Z77\Shared\Entities\Content;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n"; }
}

/** Minimal stand-in for EntityValidator — the template only reads these. */
final class StubValidator
{
    public function hasFieldError(string $n): bool { return false; }
    public function getFieldError(string $n): string { return ''; }
    public function hasErrors(): bool { return false; }
    public function hasStateConflict(): bool { return false; }
    public function getErrors(): array { return []; }
}

/**
 * Minimal stand-in for TemplateRenderer: templates call $this->partial(), which here
 * resolves the kernel's shared partials and the backend module's own partials directly.
 */
final class StubRenderer
{
    public function render(string $file, array $vars): string
    {
        extract($vars);
        ob_start();
        include $file;
        return (string)ob_get_clean();
    }

    public function partial(string $path, array $context = [], ?string $nameSpace = null): string
    {
        // module-dms is not on this harness's path: its media field answers with the context it
        // was called with, so a rendering still proves WHAT the editor handed to it.
        if ($nameSpace === 'Z77\\Module\\Dms') {
            return '<dms-stub data-path="' . e($path) . '" data-context="'
                . e((string)json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"></dms-stub>';
        }
        // The CSRF field reads the session's token from DI — not on this harness's path.
        if ($path === 'partials/csrfField') {
            return '<input type="hidden" name="csrf_token" value="tok-stub">';
        }
        $base = $nameSpace === 'Z77\\Shared'
            ? '/../packages/kernel/shared/res/view/templates/'
            : '/../packages/module-backend/res/view/templates/';
        return $this->render(__DIR__ . $base . $path . '.tpl.php', $context);
    }
}

function renderEditor(array $vars): string
{
    return (new StubRenderer())->render(
        __DIR__ . '/../packages/module-backend/res/view/templates/Content/ContentController/edit.tpl.php',
        $vars
    );
}

$schemas = [
    'intro' => [
        ['key' => 'title', 'label' => 'Titel', 'kind' => 'text'],
        ['key' => 'paras', 'label' => 'Absätze', 'kind' => 'list', 'item' => 'textarea', 'min' => 1, 'max' => 3,
         'inline' => ['bold', 'link'], 'links' => ['targets' => ['page', 'action']]],
    ],
    'cta' => [['key' => 'label', 'label' => 'Text', 'kind' => 'text']],
];
$content = new Content([
    'slug' => 'faq', 'language' => 'de', 'title' => 'FAQ', 'active' => true,
    'blocks' => [
        ['type' => 'cta', 'key' => 'cta', 'label' => 'Los'],
        ['type' => 'intro', 'key' => 'intro', 'title' => 'Hallo', 'paras' => ['Eins']],
        ['type' => 'legacy', 'content' => 'orphan'],
    ],
]);
$base = [
    'content' => $content, 'isNew' => false, 'knownTypes' => ['intro', 'cta'], 'schemas' => $schemas,
    'actions' => ['contact' => ['href' => '/kontakt']], 'entityCsrf' => 'tok', 'entityHash' => 'h4sh',
    'validator' => new StubValidator(), 'rawBlocks' => '',
];

echo "blueprint mode\n";
$bp   = new Blueprint('faq', [
    ['key' => 'intro', 'type' => 'intro', 'label' => 'Einleitung'],
    ['key' => 'cta',   'type' => 'cta',   'label' => 'Aufruf'],
]);
$html = renderEditor($base + ['blueprint' => $bp]);

check('slot cards in slot order with labels',
    ($a = strpos($html, 'Einleitung')) !== false && ($b = strpos($html, 'Aufruf')) !== false && $a < $b);
check('no block add bar', !str_contains($html, 'data-ce-add>') && !str_contains($html, 'data-ce-add-type'));
check('no move buttons', !str_contains($html, 'data-ce-up') && !str_contains($html, 'data-ce-down'));
check('no block remove button', !str_contains($html, 'data-ce-remove'));
check('cards carry data-key', str_contains($html, 'data-key="intro"') && str_contains($html, 'data-key="cta"'));
check('list bounds in markup', str_contains($html, 'data-min="1" data-max="3"'));
check('paragraph rows are textareas', str_contains($html, '<textarea data-bv rows="3" spellcheck="false">Eins</textarea>'));
check('inline hint lists bold, link and the action',
    str_contains($html, 'Erlaubt: **fett** · [Text](/seite) · [Text](action:contact)'));
check('orphan shown read-only', str_contains($html, 'nicht in der Struktur'));
check('lock hash in the form', str_contains($html, 'name="entity_hash" value="h4sh"'));
check('locked marker on the editor', str_contains($html, 'class="ce ce--locked"'));
check('action row between header and body',
    ($h = strpos($html, 'be-modal__header')) !== false && ($r = strpos($html, 'class="z77-form-actions"')) !== false
    && ($b = strpos($html, 'be-modal__body')) !== false && $h < $r && $r < $b);
check('no bottom footer left', !str_contains($html, 'be-modal__footer'));
check('Speichern in the row, no «Schliessen» — the × of the popup closes (ADR-049 addendum 2026-12-08)',
    str_contains($html, '>Speichern<') && !str_contains($html, '>Schliessen<') && !str_contains($html, 'data-popup-close'));

echo "free mode\n";
$html = renderEditor($base + ['blueprint' => null]);
check('add bar present', str_contains($html, 'data-ce-add-type'));
check('move + remove present', str_contains($html, 'data-ce-up') && str_contains($html, 'data-ce-remove'));
check('keys still written to cards', str_contains($html, 'data-key="intro"'));

echo "slot mode (page editor, ADR-045 §4)\n";
$slotUrl = '/backend/content/content/slot?slug=faq&language=de&variant=&slot=cta';
$html = renderEditor($base + ['blueprint' => $bp, 'slot' => $bp->slot('cta'), 'slotUrl' => $slotUrl, 'slotTarget' => '']);
check('only the one slot card', substr_count($html, 'data-ce-block ') === 1 && str_contains($html, 'data-key="cta"'));
check('no orphan, no other slot', !str_contains($html, 'nicht in der Struktur') && !str_contains($html, 'data-key="intro"'));
check('no title / active / slug fields',
    !str_contains($html, 'name="title"') && !str_contains($html, 'name="active"') && !str_contains($html, 'name="slug"'));
check('form posts to the slot URL', str_contains($html, 'class="ce-slot" data-fetch-post="' . htmlspecialchars($slotUrl) . '"'));
check('header names the slot', str_contains($html, 'Bearbeiten: Aufruf'));
check('slot mode: no close button — the × of the editor layer closes (ADR-049 addendum 2026-12-08)', !str_contains($html, 'data-ce-slot-close') && !str_contains($html, 'data-popup-close') && !str_contains($html, '>Schliessen<'));
check('slot mode: the row sits under the header too',
    ($r = strpos($html, 'class="z77-form-actions"')) !== false && $r < strpos($html, 'be-modal__body')
    && ($s = strpos($html, '>Speichern<')) > $r && $s < strpos($html, 'be-modal__body'));
check('lock hash + entity token in the form',
    str_contains($html, 'name="entity_hash" value="h4sh"') && str_contains($html, 'name="entity_csrf" value="tok"'));
$html = renderEditor($base + ['blueprint' => $bp, 'slot' => $bp->slot('cta'), 'slotUrl' => $slotUrl, 'slotTarget' => 'herbst-a7f3k2']);
check('a save into a preview set says so', str_contains($html, 'speichert in Variante herbst-a7f3k2'));

echo "byte-identity: the editor markup moved into the shared partial (ADR-062)\n";
/** The asset store behind `document` fields; counts how often the editor asks for the picker root. */
final class StubDocuments implements \Z77\Shared\Content\DocumentReferences
{
    public int $rootCalls = 0;
    public function refusal(int $id, array $field): ?string { return null; }
    public function pickerRoot(): string { $this->rootCalls++; return '42'; }
}
// Every field kind, list shapes, bounds, inline hints, defaults, escaping, an unknown and a
// non-array block: rendered through edit.tpl.php BEFORE the markup moved into
// `Z77\Shared` `partials/blockEditor` (2026-12-04), hashed; the same input must give the same
// bytes after. A deliberate markup change of the editor updates these hashes.
$richSchemas = [
    'kitchen' => [
        ['key' => 'title', 'label' => 'Titel', 'kind' => 'text', 'default' => 'Vorgabe <b> & "x"'],
        ['key' => 'body', 'label' => 'Text', 'kind' => 'textarea', 'inline' => ['bold', 'italic', 'link', 'break']],
        ['key' => 'href', 'label' => 'Link', 'kind' => 'url'],
        ['key' => 'pos', 'label' => 'Position', 'kind' => 'select', 'options' => ['' => 'Standard', 'left' => 'Links', '0' => 'Null']],
        ['key' => 'wide', 'label' => 'Breit', 'kind' => 'bool'],
        ['key' => 'documentId', 'label' => 'Bild', 'kind' => 'document', 'accept' => 'image', 'required' => true],
        ['key' => 'pdf', 'kind' => 'document', 'accept' => '', 'public' => false],
        ['key' => 'tags', 'label' => 'Stichworte', 'kind' => 'list', 'item' => 'text', 'max' => 4],
        ['key' => 'paras', 'label' => 'Absätze', 'kind' => 'list', 'item' => 'textarea', 'min' => 1,
         'inline' => ['link'], 'links' => ['targets' => ['action']]],
        ['key' => 'items', 'label' => 'Einträge', 'kind' => 'list', 'item' => [
            ['key' => 'documentId', 'label' => 'Bild', 'kind' => 'document'],
            ['key' => 'alt', 'label' => 'Alt', 'kind' => 'text'],
            ['key' => 'mode', 'label' => 'Modus', 'kind' => 'select', 'options' => ['a' => 'A', 'b' => 'B']],
        ]],
    ],
    'cta' => [['key' => 'label', 'label' => 'Text', 'kind' => 'text']],
];
$richBlocks = [
    ['type' => 'kitchen', 'key' => 'main', 'body' => "Zeile «eins»\n**fett** <script>", 'href' => '/kontakt?a=1&b=2',
     'pos' => 'left', 'wide' => true, 'documentId' => '17', 'pdf' => 3, 'tags' => ['a"b', 'Ü'],
     'paras' => ['Eins', 'Zwei & drei'], 'items' => [['documentId' => '5', 'alt' => 'Bild <5>', 'mode' => 'b'], 'kein Objekt']],
    ['type' => 'cta', 'label' => 'Los'],
    ['type' => 'legacy', 'content' => 'Grüsse / </pre> "quoted"', 'n' => [1, 2]],
    'junk',
    ['type' => '', 'x' => 1],
];
$richContent = static fn (array $blocks): Content => new Content([
    'slug' => 'faq', 'language' => 'de', 'title' => 'FAQ', 'active' => true, 'blocks' => $blocks,
]);
$richBase = [
    'isNew' => false, 'knownTypes' => ['kitchen', 'cta'], 'schemas' => $richSchemas,
    'actions' => ['contact' => ['href' => '/kontakt'], 'shop' => ['href' => '/shop']], 'entityCsrf' => 'tok', 'entityHash' => 'h4sh',
    'validator' => new StubValidator(), 'rawBlocks' => '', 'documentScope' => 'faq',
];
$richBp = new Blueprint('faq', [
    ['key' => 'main', 'type' => 'kitchen', 'label' => 'Hauptteil'],
    ['key' => 'cta',  'type' => 'cta',     'label' => 'Aufruf «jetzt»'],
    ['key' => 'gone', 'type' => 'missing', 'label' => 'Ohne Schema'],
]);
$identity = [
    'free, with the asset store'    => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => null], 'docs' => true,
                                        'sha' => '21e9cdf58eb7bc9db711eb3e66f1bf5edcaa8d033b2cfc17b479b8ec94cf658a'],
    'free, without the asset store' => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => null], 'docs' => false,
                                        'sha' => '3e629a14b153c6a9a666aeac3da62ecf697a9f29df1f3d7d7c8e81c7542d4025'],
    'free, no blocks yet (new)'     => ['vars' => ['content' => $richContent([]), 'blueprint' => null, 'isNew' => true, 'documentScope' => ''], 'docs' => true,
                                        'sha' => '963f60b97d62dfd5560757affef6c51e64ff302d4ff78bc5b044939b7c7d15ae'],
    'blueprint, orphans'            => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp], 'docs' => true,
                                        'sha' => 'fc5f68e91e5552dad68812d832cd93d55ed15bc5c122564b4aaccd223efd18f8'],
    'slot mode'                     => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp, 'slot' => $richBp->slot('main'),
                                        'slotUrl' => '/backend/content/content/slot?slug=faq&language=de&variant=&slot=main', 'slotTarget' => ''], 'docs' => true,
                                        'sha' => '211d9f3710f10f6d2331eca599618aeeb421d2131039eb15e151aca3c02ba5bf'],
    'slot mode, a slot without schema' => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp, 'slot' => $richBp->slot('gone'),
                                        'slotUrl' => '/backend/content/content/slot?slug=faq&language=de&variant=&slot=gone', 'slotTarget' => 'herbst'], 'docs' => false,
                                        'sha' => 'e26301ec4f3c2ff8023658117e00a33277cfd895e9d8b296c2f97f932101c4db'],
];
foreach ($identity as $label => $case) {
    $docs = $case['docs'] ? new StubDocuments() : null;
    $html = renderEditor($case['vars'] + ['documents' => $docs] + $richBase);
    // Since 2026-12-30 a media field gets the area of its block (a new document: the sentence) where it
    // got the picker's root (CONTENT-AREA-FOLDER-001). With the root put back, the bytes are the old ones.
    $old  = preg_replace('/&quot;(?:area&quot;:\{[^}]*\}|locked&quot;:&quot;[^&]*&quot;)/', '&quot;root&quot;:&quot;42&quot;', $html);
    $sha  = hash('sha256', str_replace("\r\n", "\n", $old));
    check("{$label}: same bytes as before the move", $sha === $case['sha']); // hashes renewed 2026-12-22: the slot-target title and the orphan label «nicht in der Struktur, bleibt erhalten» without «—» (TEXT-DASH-001), diffed against d0b2b675, nothing else; 2026-12-08: «Schliessen» removed (ADR-049 addendum); 2026-12-09: whitespace of the «Gruppe» block (field not rendered without groups) — diffed, nothing else; 2026-12-20: the required mark on the labels — without that class the old bytes
    if ($sha !== $case['sha']) {
        echo "       got {$sha} (" . strlen($html) . " bytes)\n";
    }
    if ($docs !== null) {
        check("{$label}: the picker root is not asked, opening the form makes nothing in the store", $docs->rootCalls === 0 && !str_contains($html, '&quot;root&quot;'));
        preg_match_all('/<dms-stub [^>]*data-context="([^"]*)"/', $html, $stubs);
        $given = array_map(static fn (string $c): array => (array)json_decode(html_entity_decode($c, ENT_QUOTES), true), $stubs[1]);
        $want  = ($case['vars']['isNew'] ?? false) ? null : ['slug' => 'faq', 'slot' => $case['vars']['blueprint'] === null ? null : 'main'];
        check("{$label}: every media field, the row template's too, names the area" . ($want === null ? ': none yet, the sentence instead' : ''), $given !== []
            && array_filter($given, static fn (array $c): bool => ($c['area'] ?? null) !== $want || ($c['locked'] ?? null) !== ($want === null ? 'Nach dem ersten Speichern wählbar' : null)) === []);
    }
}
$rooted = new StubDocuments();
$html   = (new StubRenderer())->partial('partials/blockEditor', ['schemas' => $richSchemas, 'blocks' => $richBlocks, 'documents' => $rooted], 'Z77\\Shared');
check('a host that names no scope (the newsletter): the picker root, asked once, no area', $rooted->rootCalls === 1
    && substr_count($html, '&quot;root&quot;:&quot;42&quot;') === substr_count($html, '<dms-stub ') && !str_contains($html, '&quot;area&quot;') && !str_contains($html, '&quot;locked&quot;'));

echo "the shared partial for a second block registry (newsletter mail blocks, ADR-062)\n";
$mailSchemas = [
    'heading' => [
        ['key' => 'text', 'label' => 'Text', 'kind' => 'text'],
        ['key' => 'level', 'label' => 'Grösse', 'kind' => 'select', 'options' => ['2' => 'Gross', '3' => 'Mittel']],
    ],
    'button' => [
        ['key' => 'label', 'label' => 'Beschriftung', 'kind' => 'text'],
        ['key' => 'href', 'label' => 'Ziel', 'kind' => 'url'],
        ['key' => 'image', 'label' => 'Bild', 'kind' => 'document'],
    ],
];
$mail = (new StubRenderer())->partial('partials/blockEditor', [
    'schemas' => $mailSchemas,
    'types'   => ['heading' => 'Überschrift', 'button' => 'Schaltfläche'],
    'blocks'  => [['type' => 'heading', 'text' => 'Hallo {vorname}', 'level' => '3'], ['type' => 'button', 'label' => 'Ansehen', 'href' => 'https://example.ch/']],
    'name'    => 'mail_blocks',
], 'Z77\\Shared');
check('editor root, free mode', str_contains($mail, 'class="ce" data-ce-editor'));
check('the hidden input under the caller\'s name', str_contains($mail, '<input type="hidden" name="mail_blocks" data-ce-json>') && !str_contains($mail, 'name="blocks"'));
check('one card per block, headed by the type label',
    str_contains($mail, 'data-ce-block data-type="heading"><header class="ce-block__head"><span class="ce-block__type">Überschrift</span>')
    && str_contains($mail, 'data-ce-block data-type="button"><header class="ce-block__head"><span class="ce-block__type">Schaltfläche</span>'));
check('fields from the schema carry data-bf / data-bk',
    str_contains($mail, 'data-bf="text" data-bk="text" value="Hallo {vorname}"') && str_contains($mail, '<option value="3" selected>Mittel</option>')
    && str_contains($mail, 'inputmode="url" spellcheck="false" data-bf="href" data-bk="url"'));
check('without an asset store a `document` field is a plain id input', str_contains($mail, 'data-bf="image" data-bk="document"') && !str_contains($mail, '<dms-stub'));
check('the add bar offers the types by label',
    str_contains($mail, '<option value="heading">Überschrift</option>') && str_contains($mail, '<option value="button">Schaltfläche</option>'));
check('one empty template per type for «add»', str_contains($mail, '<template data-ce-tpl="heading">') && str_contains($mail, '<template data-ce-tpl="button">'));
check('nothing of a content document (slug, variant, entity token)',
    !str_contains($mail, 'slug') && !str_contains($mail, 'variant') && !str_contains($mail, 'entity_'));
check('without `descriptions` nothing of them in the markup', !str_contains($mail, 'data-ce-description') && !str_contains($mail, 'data-ce-add-hint'));
$described = static fn(array $vars): string => (new StubRenderer())->partial('partials/blockEditor', $vars + [
    'schemas' => $mailSchemas, 'types' => ['heading' => 'Überschrift', 'button' => 'Schaltfläche'],
    'blocks'  => [['type' => 'heading', 'text' => 'A'], ['type' => 'button', 'label' => 'B']],
], 'Z77\\Shared');
$desc = $described(['descriptions' => ['heading' => '  ', 'button' => 'Führt zur <Bestellung> & zurück.', 'gone' => 'Kein Typ.']]);
check('`descriptions`: the sentence under the head of the type\'s card and of its empty template, escaped; a blank one and an unknown type show nothing',
    substr_count($desc, 'data-ce-description>') === 2
    && substr_count($desc, '</header><div class="ce-block__body"><small class="ce-field__hint" data-ce-description>Führt zur &lt;Bestellung&gt; &amp; zurück.</small>') === 2
    && !str_contains($desc, 'Kein Typ.'));
check('… and under the add bar, hidden while another type is chosen (the first type is the choice at rest)',
    substr_count($desc, 'data-ce-add-hint=') === 1 && str_contains($desc, 'data-ce-add-hint="button" hidden>Führt zur &lt;Bestellung&gt;')
    && str_contains($described(['descriptions' => ['heading' => 'Ein Titel.']]), 'data-ce-add-hint="heading">Ein Titel.</small>'));
$fixed = (new StubRenderer())->partial('partials/blockEditor', [
    'schemas' => $mailSchemas,
    'rows'    => [['slot' => ['key' => 'top', 'label' => 'Kopfzeile'], 'block' => ['type' => 'heading', 'key' => 'top', 'text' => 'Hallo']]],
], 'Z77\\Shared');
check('fixed mode from plain rows: locked, slot card, default name, no add bar',
    str_contains($fixed, 'class="ce ce--locked" data-ce-editor') && str_contains($fixed, '<span class="ce-block__slot">Kopfzeile</span><span class="ce-block__type">heading</span>')
    && str_contains($fixed, 'name="blocks" data-ce-json') && !str_contains($fixed, 'data-ce-add') && !str_contains($fixed, 'data-ce-tpl'));

echo "the required mark and a refused save (BLOCK-FAULT-001, 2026-12-20)\n";
$faultSchemas = ['all' => [
    ['key' => 'title', 'label' => 'Titel', 'kind' => 'text', 'required' => true],
    ['key' => 'copy', 'label' => 'Text', 'kind' => 'textarea', 'required' => true],
    ['key' => 'href', 'label' => 'Ziel', 'kind' => 'url', 'required' => true],
    ['key' => 'pos', 'label' => 'Lage', 'kind' => 'select', 'required' => true, 'options' => ['' => '–', 'a' => 'A']],
    ['key' => 'tags', 'label' => 'Themen', 'kind' => 'multiselect', 'required' => true, 'options' => ['a' => 'A']],
    ['key' => 'day', 'label' => 'Tag', 'kind' => 'date', 'required' => true],
    ['key' => 'photo', 'label' => 'Foto', 'kind' => 'document', 'required' => true],
    ['key' => 'words', 'label' => 'Wörter', 'kind' => 'list', 'item' => 'text', 'min' => 1],
    ['key' => 'rows', 'label' => 'Zeilen', 'kind' => 'list', 'item' => [['key' => 'alt', 'label' => 'Alt', 'kind' => 'text', 'required' => true]]],
    ['key' => 'on', 'label' => 'Ein', 'kind' => 'bool', 'required' => true],
    ['key' => 'free', 'label' => 'Frei', 'kind' => 'text'],
]];
$editorOf  = static fn(array $vars): string => (new StubRenderer())->partial('partials/blockEditor', $vars + ['schemas' => $faultSchemas], 'Z77\\Shared');
$oneBlock  = [['type' => 'all', 'words' => ['eins', 'zwei'], 'rows' => [['alt' => 'x'], ['alt' => '']]]];
$marked    = static function (string $html): array {
    preg_match_all('~<span class="ce-field__label be-form__label--required">([^<]+)</span>~', $html, $m);
    return $m[1];
};
$cut       = static fn(string $html): array => explode('<div data-ce-templates hidden>', $html);
[$shown, $template] = $cut($editorOf(['blocks' => [['type' => 'all']]]));
$expected  = ['Titel', 'Text', 'Ziel', 'Lage', 'Themen', 'Tag', 'Foto', 'Wörter', 'Alt'];
check('every field whose empty value the server refuses is marked — no switch, no optional field', $marked($shown) === $expected);
check('… the same in the template «+ Block hinzufügen» clones (and in the row template inside it)', $marked($template) === $expected);
check('no `required` attribute: the browser must not block a save over a field it cannot show', !preg_match('~<(input|select|textarea)\b[^>]*\srequired~', $shown . $template));
check('nothing of a fault in an editor without one', !str_contains($shown . $template, 'aria-invalid') && !str_contains($shown . $template, 'data-z77-field'));
$at = static fn(string $field, array $more = []): array => ['field' => $field, 'message' => 'Fehler ' . $field . ($more['row'] ?? '') . '.'] + $more;
$refusedEditor = $editorOf(['id' => 'b-1', 'blocks' => ['junk', ...$oneBlock, ...$oneBlock], 'faults' => [1 => [
    $at('title'), $at('copy'), $at('href'), $at('pos'), $at('tags'), $at('day'), $at('photo'), $at('words'), $at('words', ['row' => 1]), $at('rows', ['row' => 1, 'sub' => 'alt']),
]]]);
[$shown, $template] = $cut($refusedEditor);
$cards = explode('data-ce-block data-type=', $shown);
check('the faults stand in the block of their index (a skipped entry counts), in no other block and in no template',
    count($cards) === 3 && substr_count($cards[1], 'data-z77-field-error') === 10 && !str_contains($cards[2] . $template, 'aria-invalid') && !str_contains($cards[2] . $template, 'data-z77-field'));
check('at the field: state on the control, marker on the wrapper, the message inside it',
    str_contains($cards[1], '<label class="ce-field" data-z77-field-wrapper><span class="ce-field__label be-form__label--required">Titel</span><input type="text" data-bf="title" data-bk="text" aria-invalid="true" value="" autocomplete="off"><small class="be-form__field-error" data-z77-field-error>Fehler title.</small></label>'));
foreach (['copy' => '<textarea data-bf="copy" data-bk="textarea" aria-invalid="true"', 'pos' => '<select data-bf="pos" data-bk="select" aria-invalid="true"',
          'day' => '<input type="date" data-bf="day" data-bk="date" aria-invalid="true"', 'tags' => 'data-bf="tags" data-bk="multiselect" aria-invalid="true"',
          'words' => 'data-bf="words" data-bk="list" data-litem="scalar" data-min="1" aria-invalid="true" data-z77-field-wrapper'] as $field => $markup) {
    check("… {$field}", str_contains($cards[1], $markup) && str_contains($cards[1], "Fehler {$field}."));
}
check('a row of a scalar list and a field of an object row: the second row, not the first',
    str_contains($cards[1], '<input type="text" data-bv value="eins"') && str_contains($cards[1], '<input type="text" data-bv aria-invalid="true" value="zwei"') && str_contains($cards[1], 'Fehler words1.')
    && str_contains($cards[1], 'data-bf-sub="alt" data-bk="text" value="x"') && str_contains($cards[1], 'data-bf-sub="alt" data-bk="text" aria-invalid="true" value=""') && str_contains($cards[1], 'Fehler rows1.'));
check('the editor carries the id «n Fehler» names', str_contains($refusedEditor, '<div class="ce" id="b-1" data-ce-editor>'));
$textOnly = $editorOf(['blocks' => [['type' => 'all'], ['type' => 'weg']], 'faults' => [0 => ['Nur ein <Text>.', ['field' => 'gibtsnicht', 'message' => 'Und dies.']], 1 => ['Unbekannt.']]]);
check('a validator that gives only a text (or a field the block does not have): the message at the block, escaped',
    preg_match('~data-type="all" aria-invalid="true" data-z77-field-wrapper>.*?<div class="ce-block__body"><small class="be-form__field-error" data-z77-field-error>Nur ein &lt;Text&gt;\. Und dies\.</small>~s', $textOnly) === 1
    && preg_match('~data-type="weg"[^>]* aria-invalid="true" data-z77-field-wrapper>.*?data-z77-field-error>Unbekannt\.</small><pre~s', $textOnly) === 1);
$photoFault = (new StubRenderer())->partial('partials/blockEditor', ['schemas' => $faultSchemas, 'blocks' => $oneBlock, 'documents' => new StubDocuments(), 'faults' => [0 => [$at('photo')]]], 'Z77\\Shared');
check('a photo: the message goes to THE media field', substr_count(html_entity_decode($photoFault), '"error":"Fehler photo."') === 1);

// The content form around it: the block's faults count in «n Fehler», which leads to the editor.
$refusal = new class {
    public function hasFieldError(string $n): bool { return $n === 'blocks'; }
    public function getFieldError(string $n): string { return $n === 'blocks' ? 'Alles zusammen.' : ''; }
    public function hasErrors(): bool { return true; }
    public function hasStateConflict(): bool { return false; }
    public function getErrors(): array { return []; }
};
$refusedForm = renderEditor(['validator' => $refusal, 'blockFaults' => [1 => [$at('title'), $at('paras')]], 'blueprint' => $bp] + $base);
check('the content form: «2 Fehler» → the editor, the text above the blocks stays, the fault in its slot',
    str_contains($refusedForm, '<label class="z77-form-actions__errors" for="content-blocks">2 Fehler</label>') && str_contains($refusedForm, 'id="content-blocks" data-ce-editor')
    && str_contains($refusedForm, 'Alles zusammen.') && strpos($refusedForm, 'data-key="cta" aria-invalid="true"') > strpos($refusedForm, 'data-key="intro"'));
$slotForm = renderEditor(['validator' => $refusal, 'blockFaults' => [1 => ['Nur Text.']], 'blueprint' => $bp, 'slot' => $bp->slot('cta'), 'slotUrl' => $slotUrl, 'slotTarget' => ''] + $base);
check('slot mode: the one card keeps the index of its block', substr_count($slotForm, 'Nur Text.') === 1);
$plainForm = renderEditor(['validator' => $refusal, 'blueprint' => null] + $base);
check('a project validator that only adds a text to `blocks`: the text above the blocks, «1 Fehler», no field marked',
    str_contains($plainForm, 'Alles zusammen.') && str_contains($plainForm, '>1 Fehler</label>') && !str_contains(explode('data-ce-editor', $plainForm)[1], 'data-z77-field-error'));

// What a content save hands to the editor: block index ⇒ faults, beside the one `blocks` text.
$introSchema = ['intro' => [['key' => 'title', 'label' => 'Titel', 'kind' => 'text', 'required' => true]]];
$contentOf = static fn(array $blocks): \Z77\Shared\Entities\Content => new \Z77\Shared\Entities\Content(['slug' => 'faq', 'language' => 'de', 'title' => 'FAQ', 'blocks' => $blocks]);
$refuser   = new \Z77\Shared\Validators\ContentValidator($contentOf([['type' => 'intro', 'title' => 'Gut'], ['type' => 'intro', 'title' => '']]), ['intro'], null, false, '', $introSchema);
check('ContentValidator::blockFaults(): the second block, its field; the `blocks` text as before',
    !$refuser->isValid() && array_keys($refuser->blockFaults()) === [1] && $refuser->blockFaults()[1][0]['field'] === 'title'
    && $refuser->getFieldError('blocks') === 'Block #2 (intro): «Titel» darf nicht leer sein.', json_encode([$refuser->blockFaults(), $refuser->getFieldError('blocks')], JSON_UNESCAPED_UNICODE));
$unknown = new \Z77\Shared\Validators\ContentValidator($contentOf([['type' => 'weg']]), ['intro'], null, false, '', $introSchema);
check('a type nobody knows: a plain text at the block', !$unknown->isValid() && $unknown->blockFaults() === [0 => ['Unbekannter Block-Typ.']], json_encode($unknown->blockFaults()));

echo "field kinds date and multiselect (ADR-062 addendum 2026-12-04)\n";
$kinds = (new StubRenderer())->partial('partials/blockEditor', [
    'schemas' => ['event' => [
        ['key' => 'day', 'label' => 'Datum', 'kind' => 'date'],
        ['key' => 'tags', 'label' => 'Themen «neu»', 'kind' => 'multiselect', 'options' => ['a' => 'A & B', 3 => 'Drei', 'x' => 'X']],
        ['key' => 'rows', 'label' => 'Zeilen', 'kind' => 'list', 'item' => [
            ['key' => 'when', 'label' => 'Wann', 'kind' => 'date'],
            ['key' => 'pick', 'label' => 'Wahl', 'kind' => 'multiselect', 'options' => ['p' => 'P']],
        ]],
    ]],
    'blocks'  => [['type' => 'event', 'day' => '2026-12-05', 'tags' => ['3', 'x'], 'rows' => [['when' => '"><b>', 'pick' => ['p']]]]],
], 'Z77\\Shared');
check('date → <input type="date"> with the stored value, no name',
    str_contains($kinds, '<input type="date" data-bf="day" data-bk="date" value="2026-12-05">'));
check('multiselect → a group carrying data-bf / data-bk, one .be-choice checkbox per option, ticked from the stored list',
    str_contains($kinds, '<div class="ce-field" data-bf="tags" data-bk="multiselect" role="group" aria-label="Themen «neu»">')
    && str_contains($kinds, '<label class="be-choice"><input type="checkbox" class="be-choice__input" value="a"><span class="be-choice__label">A &amp; B</span></label>')
    && str_contains($kinds, 'value="3" checked>') && str_contains($kinds, 'value="x" checked>'));
check('the checkboxes carry no name and no data-bf of their own',
    !preg_match('/<input type="checkbox" class="be-choice__input"[^>]*(name=|data-bf)/', $kinds));
check('as object-row fields: data-bf-sub, value escaped',
    str_contains($kinds, '<input type="date" data-bf-sub="when" data-bk="date" value="&quot;&gt;&lt;b&gt;">')
    && str_contains($kinds, 'data-bf-sub="pick" data-bk="multiselect" role="group"'));

echo "the content cards — one card per group (owner 2026-12-10, board «Inhalte-Karten», K1–K19)\n";
$L    = \Z77\Module\Backend\Ui\Content\ContentListing::class;
$K    = \Z77\Module\Backend\Ui\Content\ContentCards::class;
$tdir = __DIR__ . '/../packages/module-backend/res/view/templates/Content/ContentController/';
// The group is the CONTENT's, kept per slug (ContentGroup, owner 2026-12-09) — not a field of the
// document: the fixture names it per slug in $groupsBySlug, the way ContentGroupService::all() hands it.
$groupsBySlug = [];
$mk   = static function (string $slug, string $variant, string $title, string $group = '', bool $active = true, string $by = '', string $at = '', string $lang = 'de') use (&$groupsBySlug): Content {
    if ($group !== '') {
        $groupsBySlug[$slug] = $group;
    }
    $c = new Content();
    $c->setSlug($slug); $c->setLanguage($lang); $c->setVariant($variant); $c->setTitle($title);
    $c->setActive($active); $c->setChangedBy($by); $c->setChangedAt($at);
    $c->setBlocks([['type' => 'text', 'content' => $title]]);
    return $c;
};
$groups = $L::groups(['mails' => 'Mails', 'legal' => 'Rechtliches', 'pages' => 'Seiten', 'Bad Key' => 'x', 'empty' => ' ', 7 => 'Zahl']);
$docs = [
    $mk('home', '', 'Startseite', 'pages', true, 'wdv-import', '2026-12-09T18:01:00+01:00'),
    $mk('home', 'v-20261208-164000', 'Startseite', 'pages', true, 'peter', '2026-12-08T16:40:00+01:00'),
    $mk('home', 'v-20261209-170300', 'Startseite', 'pages', true, 'wdv-import', '2026-12-09T17:03:00+01:00'),
    $mk('home', 'v-20261202-091200', 'Startseite alt', 'pages'),
    $mk('home', 'herbst-a7f3k2', 'Startseite Herbst', 'pages'),
    $mk('home', '', 'Home', 'pages', true, 'anna', '2026-12-01T10:00:00+01:00', 'en'),
    $mk('agb', '', 'AGB', 'legal', true, 'wdv-import', '2026-12-09T18:01:00+01:00'),
    $mk('datenschutz', '', 'Datenschutz', 'legal', true, 'anna', '2026-12-07T08:00:00+01:00'),
    $mk('kontakt', '', 'Kontakt', 'pages', true, 'wdv-import', '2026-12-09T18:01:00+01:00'),
    $mk('bestell-mail', '', 'Shop: Bestätigungsmail', 'mails', true, 'wdv-import', '2026-12-09T18:01:00+01:00'),
    $mk('danke', '', 'Shop: Danke', '', true, 'wdv-import', '2026-12-09T18:01:00+01:00'),
    $mk('entwurf', '', 'Entwurf', 'pages', false, 'anna', '2026-12-05T08:00:00+01:00'),
    $mk('alt', 'winter-x1', 'Nur Variante', 'shop'),
    $mk('nur-en', '', 'Only English', 'pages', true, 'anna', '2026-12-01T10:00:00+01:00', 'en'),
];
$def     = $K::definition();
$entries = $L::entries($docs, 'de', $groupsBySlug);
$slugsOf = static fn(array $rows): array => array_map(static fn($e) => $e->slug, $rows);
$home    = array_values(array_filter($entries, static fn($e) => $e->slug === 'home'))[0];
$orphan  = array_values(array_filter($entries, static fn($e) => $e->slug === 'alt'))[0];

$keysOf  = static fn(array $cards): array => array_map(static fn(array $c): string => $c['key'], $cards);
$rowsOf  = static fn(array $cards): array => array_combine($keysOf($cards), array_map(static fn(array $c): array => array_map(static fn($e) => $e->slug, $c['rows']), $cards));
check('C1 the card definition (K3 as changed 2026-12-11, K8, K9): «Aktiv» · ⋮ lead; Titel (fixed, the ONLY search, at least 7.75rem) · Geändert (priority 2, 7rem — the date; four cards side by side); no «Schlüssel»; no sort a head offers but the cards\' own order; no paging; the filter `active` starts on «Aktive»; region content-cards-list',
    array_map(static fn($c) => $c->label, $def->columns()) === ['Aktiv', '', 'Titel', 'Geändert']
    && $def->sorts() === ['order'] && $def->defaultSort === 'order' && $def->pageSize >= 1000
    && $def->searchKeys() === ['f_title'] && $def->columns()[2]->fixed && $def->columns()[3]->priority === '2' && $def->columns()[3]->width === '7rem' && $def->columns()[2]->width === 'minmax(7.75rem, 2fr)'
    && $def->read([])->extra('active') === 'active' && $def->read(['active' => 'bogus'])->extra('active') === 'active'
    && $def->read(['f_slug' => 'mail'])->isActive() === false
    && $def->region() === 'content-cards-list' && $def->inputId('f_title') === 'content-cards-f_title');
check('C2 groups(): key → label from the config, a key of the stored shape and a label only; a key no longer configured shows as it is',
    $groups === ['mails' => 'Mails', 'legal' => 'Rechtliches', 'pages' => 'Seiten']
    && $L::groupLabel('legal', $groups) === 'Rechtliches' && $L::groupLabel('shop', $groups) === 'shop' && $L::groupLabel('', $groups) === '');
check('C3 entries(): one row per content in the language — the live copy, the open variants, the versions newest first; another language is not mixed in; a content without a live copy keeps a row (title from its variant, inactive)',
    count($entries) === 8 && $home->live?->getTitle() === 'Startseite' && $home->variantKeys() === ['herbst-a7f3k2']
    && array_map(static fn($v) => $v->getVariant(), $home->versions) === ['v-20261209-170300', 'v-20261208-164000', 'v-20261202-091200']
    && $home->id() === 'home.de' && $home->query() === 'slug=home&language=de&variant=' && $home->changedBy() === 'wdv-import'
    && $orphan->live === null && $orphan->title() === 'Nur Variante' && !$orphan->isActive() && $orphan->group() === 'shop');
$enHome = $L::entries($docs, 'en', $groupsBySlug)[0] ?? null;
check('C3b the group is the CONTENT\'s (owner 2026-12-09): no field of the document; every language tab reads the one per-slug value; a slug without one reads as none',
    !array_key_exists('group', (new Content())->mapToArray()) && !method_exists(Content::class, 'getGroup')
    && $enHome?->slug === 'home' && $enHome->group() === 'pages' && $home->group() === 'pages'
    && ($L::entries($docs, 'de')[0] ?? null)?->group() === '');

$rest = $K::cards($entries, $def->read([]), $groups, []);
check('C4 at rest (K12, K14): the cards in CONFIG order (Mails · Rechtliches · Seiten), «Ohne Gruppe» (~) last — a content without a group and one whose group is no longer configured; inside a card without positions by Titel ↑; only the active ones',
    $keysOf($rest) === ['mails', 'legal', 'pages', '~']
    && $rowsOf($rest) === ['mails' => ['bestell-mail'], 'legal' => ['agb', 'datenschutz'], 'pages' => ['kontakt', 'home'], '~' => ['danke']]
    && array_map(static fn(array $c): string => $c['label'], $rest) === ['Mails', 'Rechtliches', 'Seiten', 'Ohne Gruppe']
    && $rest[3]['group'] === '' && $rest[2]['group'] === 'pages');
check('C5 the positions (K13, K15): with positions a card follows them; a content without one stands first by Titel (the order before positions existed), a new one placed at the end stands last',
    $rowsOf($K::cards($entries, $def->read([]), $groups, ['home' => 1, 'kontakt' => 2]))['pages'] === ['home', 'kontakt']
    && $rowsOf($K::cards($entries, $def->read([]), $groups, ['agb' => 3, 'datenschutz' => 0]))['legal'] === ['datenschutz', 'agb']
    && $rowsOf($K::cards($entries, $def->read(['active' => 'all']), $groups, ['home' => 1, 'kontakt' => 2, 'entwurf' => 3]))['pages'] === ['home', 'kontakt', 'entwurf']);
$withEmpty = $K::cards($entries, $def->read([]), $L::groups(['blocks' => 'Bausteine', 'mails' => 'Mails', 'legal' => 'Rechtliches', 'pages' => 'Seiten']), []);
$search    = $K::cards($entries, $def->read(['f_title' => 'START']), $groups, []);
check('C6 an empty configured group is a card with «0» (K12); «Ohne Gruppe» only when it has contents after the filter; ONE search over all cards — cards without hits keep their head with «0» (K7); a slug search is no longer read (2026-12-11); «Inaktive» / «Alle»',
    $keysOf($withEmpty)[0] === 'blocks' && $withEmpty[0]['rows'] === []
    && $rowsOf($search) === ['mails' => [], 'legal' => [], 'pages' => ['home'], '~' => []]
    && $rowsOf($K::cards($entries, $def->read(['f_slug' => 'xyz']), $groups, [])) === $rowsOf($rest)
    && $rowsOf($K::cards($entries, $def->read(['active' => 'inactive']), $groups, [])) === ['mails' => [], 'legal' => [], 'pages' => ['entwurf'], '~' => ['alt']]
    && !in_array('~', $keysOf($K::cards(array_values(array_filter($entries, static fn($e) => $e->group() === 'pages')), $def->read([]), $groups, [])), true));
check('C6b the «+» of a card head (K10): the dialog with the group preset, named «Inhalt in <Gruppe> anlegen»; never in «Ohne Gruppe»',
    $rest[2]['new'] === ['href' => '/backend/content/content/add?group=pages', 'label' => 'Inhalt in Seiten anlegen', 'short' => 'Inhalt']
    && $rest[3]['new'] === null);
$pagesDe = array_values(array_filter($entries, static fn($e) => $e->group() === 'pages'));
check('C6c the ⋮ moves and the full order (K5, K13): the shown neighbours in the card, none during a search; the full order of a card spans every language (this language\'s contents by Titel, then the slugs of other languages, then the positions)',
    $K::neighbours($rest, $def->read([]), 'home') === ['kontakt', null] && $K::neighbours($rest, $def->read([]), 'kontakt') === [null, 'home']
    && $K::neighbours($rest, $def->read([]), 'agb') === [null, 'datenschutz']
    && $K::neighbours($search, $def->read(['f_title' => 'START']), 'home') === [null, null]
    && $K::fullOrder($pagesDe, ['nur-en'], []) === ['entwurf', 'kontakt', 'home', 'nur-en']
    && $K::fullOrder($pagesDe, ['nur-en'], ['home' => 1, 'kontakt' => 2]) === ['entwurf', 'nur-en', 'home', 'kontakt']);

$rowOf = static fn($entry, bool $sortable = true, string $listQuery = '') => (new StubRenderer())->partial('Content/ContentController/_row', ['entry' => $entry, 'definition' => $def, 'sortable' => $sortable, 'listQuery' => $listQuery], 'Z77\\Module\\Backend');
$homeRow = $rowOf($home);
check('C7 the card row (K3–K5, K3 as changed 2026-12-11): data-entity content:<slug>.<lang>, a move row (data-row, data-row-key); the grip ⠿ first (rendered hidden), then «Aktiv» (the live copy\'s switch), then ⋮ (id, a context menu), then the title as a button that opens «Bearbeiten» with the sign «Variante», then «Geändert» as the DATE with date and time in its title (2026-12-11) — no slug cell',
    str_contains($homeRow, '<div class="be-list__item" data-row data-row-key="home" data-entity="content:home.de">')
    && str_contains($homeRow, 'id="content-cards-grip-home" data-row-grip hidden')
    && str_contains($homeRow, 'data-fetch-toggle="/backend/content/content/toggle-active?slug=home&amp;language=de&amp;variant=" checked')
    && preg_match('/id="content-cards-menu-home"[^>]*aria-haspopup="menu" aria-expanded="false" data-menu-open="\/backend\/content\/content\/actions\?slug=home&amp;language=de&amp;variant=">⋮/', $homeRow) === 1
    && strpos($homeRow, 'data-row-grip') < strpos($homeRow, 'be-list__cell--switch') && strpos($homeRow, 'be-list__cell--switch') < strpos($homeRow, 'data-menu-open')
    && strpos($homeRow, 'data-menu-open') < strpos($homeRow, 'be-cards__open')
    && str_contains($homeRow, '<button type="button" class="be-cards__open" id="content-cards-open-home" data-fetch-get="/backend/content/content/edit?slug=home&amp;language=de&amp;variant=" title="Bearbeiten">Startseite</button>')
    && str_contains($homeRow, '<span class="badge be-cards__variant" title="Offene Variante: herbst-a7f3k2">Variante</span>')
    && !str_contains($homeRow, 'data-field="slug"') && !str_contains($homeRow, 'f_slug') && !str_contains($homeRow, '>home<')
    && str_contains($homeRow, 'data-field="changed" title="09.12.2026 18:01">09.12.2026<')
    && !str_contains($homeRow, 'data-field="group"') && !str_contains($homeRow, 'data-field="versions"') && !str_contains($homeRow, 'be-list__row--inactive'));
$orphanRow = $rowOf($orphan, false, 'active=all');
check('C8 a row during a search has no grip and no move marks (K5); the list state rides on its URLs; a content without a live copy: no switch, the title as text, the row inactive',
    !str_contains($orphanRow, 'data-row-grip') && !str_contains($orphanRow, ' data-row ') && str_contains($orphanRow, 'data-row-key="alt"')
    && !str_contains($orphanRow, 'be-switch__input') && !str_contains($orphanRow, 'be-cards__open') && str_contains($orphanRow, 'be-list__row--inactive')
    && str_contains($orphanRow, 'actions?slug=alt&amp;language=de&amp;variant=&amp;active=all"'));

$state      = $def->read([]);
$rowSpec    = ['partial' => 'Content/ContentController/_row', 'namespace' => 'Z77\\Module\\Backend', 'as' => 'entry', 'vars' => ['listQuery' => '']];
$renderList = static fn(array $cards, $st, string $moveUrl = '/backend/content/content/move') => (new StubRenderer())->render($tdir . 'listAction.tpl.php', [
    'cards' => $cards, 'total' => array_sum(array_map(static fn(array $c): int => count($c['rows']), $cards)), 'row' => $rowSpec,
    'moveUrl' => $moveUrl, 'definition' => $def, 'state' => $st, 'editLanguage' => 'de', 'editLanguages' => ['de', 'en'],
]);
$list      = $renderList($rest, $state);
$searched  = $renderList($search, $def->read(['f_title' => 'START']), '/backend/content/content/move?f_title=START');
$emptyList = $renderList($K::cards([], $state, $groups, []), $state);
check('C9 the card list (K1, K9, K11): a fetch region; above the cards the title «Inhalte» with the count, no «Spalten», no «Zurücksetzen» at rest; one card per group in a tile grid (the band, the count, the «+» but not in «Ohne Gruppe», the fold toggle stored per user); a card table orders itself (data-rows-post) and leads with the grip\'s track, without the list\'s drop stages (its own phone stage, 2026-12-11); one search pop-up per searching column, no search field',
    str_contains($list, 'data-fetch-region="content-cards-list"') && !str_contains($list, 'content-cards-columns') && !str_contains($list, 'Zurücksetzen')
    && str_contains($list, '<h2 class="be-list__section-title">Inhalte</h2>') && str_contains($list, 'title="Inhalte">6</span>')
    && str_contains($list, 'class="be-overview__tiles be-overview__tiles--cards"') && substr_count($list, '<section class="be-tile be-tile--list" data-card="content-cards:') === 4
    && str_contains($list, 'data-card="content-cards:pages" aria-label="Seiten"') && str_contains($list, '>Seiten <span class="be-tile__count">2</span></h2>')
    && str_contains($list, 'data-fetch-get="/backend/content/content/add?group=pages" title="Inhalt in Seiten anlegen"') && substr_count($list, 'class="be-tile__new"') === 3
    && str_contains($list, 'id="content-cards-fold-pages" aria-controls="content-cards-body-pages" aria-label="«Seiten» aufgeklappt" checked data-fetch-toggle="/backend/system/system/fold-card?list=content-cards&amp;card=pages"')
    && str_contains($list, 'data-fetch-toggle="/backend/system/system/fold-card?list=content-cards&amp;card=%7E"')
    && substr_count($list, 'data-rows="content-cards" data-rows-post="/backend/content/content/move"') === 4
    && str_contains($list, 'style="--be-list-cols: 1.5rem 3.25rem 1.6rem minmax(7.75rem, 2fr) 7rem; --be-list-cols-sm: 1.5rem 3.25rem 1.6rem minmax(7.75rem, 2fr) 7rem; --be-list-cols-xs: 3.25rem 1.6rem minmax(7.75rem, 2fr)"')
    && str_contains($list, 'class="be-list__table be-cards__table be-cards__table--grip"') && !str_contains($list, 'be-list__table--drop')
    && substr_count($list, 'data-entity="content:') === 6 && substr_count($list, 'type="search"') === 1 && !str_contains($list, 'f_slug') && !str_contains($list, 'Schlüssel')
    && substr_count($list, 'class="be-list__col be-list__find" for="content-cards-f_title"') === 4
    && str_contains($emptyList, 'class="be-list__empty">Kein aktiver Inhalt in dieser Sprache.<'));
check('C9b during a search (K5, K7): «Zurücksetzen», the count of hits, no ordering (no data-rows, no grip), no fold toggle stored; cards without hits are their head with «0», no table',
    str_contains($searched, 'Zurücksetzen') && str_contains($searched, 'title="Inhalte">1</span>')
    && !str_contains($searched, 'data-rows=') && !str_contains($searched, 'data-row-grip') && !str_contains($searched, 'fold-card')
    && substr_count($searched, 'be-tile__body') === 1 && str_contains($searched, '>Mails <span class="be-tile__count">0</span>')
    && str_contains($searched, 'be-list__find be-list__find--active" for="content-cards-f_title"'));

$menu      = static fn(array $vars) => (new StubRenderer())->render($tdir . 'actions.tpl.php', $vars);
$moves     = ['moves' => ['up' => 'kontakt', 'down' => null], 'moveUrl' => '/backend/content/content/move?active=all', 'listQuery' => 'active=all'];
$rowMenu   = $menu(['row' => $home, 'previews' => ['herbst-a7f3k2' => '/?preview=herbst-a7f3k2'], 'canDelete' => true] + $moves);
$rowMenuEd = $menu(['row' => $home, 'previews' => ['herbst-a7f3k2' => '/?preview=herbst-a7f3k2'], 'canDelete' => false] + $moves);
$midMenu   = $menu(['row' => $home, 'previews' => [], 'canDelete' => false, 'moves' => ['up' => 'a', 'down' => 'b'], 'moveUrl' => '/backend/content/content/move', 'listQuery' => '']);
check('C10 the row\'s ⋮ (board 5a, 5c): Bearbeiten · Versionen (3) … (a window) · Variante anlegen · the open variant\'s edit, preview and «Satz … veröffentlichen …» · Nach oben (the last row: no «Nach unten») · Löschen … — the deletes only for ADMIN; the URLs carry the list state; no header, no action row',
    str_contains($rowMenu, '<div class="be-menu" role="menu"') && !preg_match('/be-modal__header|modalActions|Schliessen/', $rowMenu)
    && strpos($rowMenu, '> Bearbeiten<') < strpos($rowMenu, 'Versionen (3) …') && strpos($rowMenu, 'Versionen (3) …') < strpos($rowMenu, 'Variante anlegen')
    && str_contains($rowMenu, 'data-fetch-get="/backend/content/content/edit?slug=home&amp;language=de&amp;variant=&amp;active=all"')
    && str_contains($rowMenu, 'data-window-open="/backend/content/content/versions?slug=home&amp;language=de" data-origin="region:content-cards-list"')
    && str_contains($rowMenu, 'data-fetch-get="/backend/content/content/edit?slug=home&amp;language=de&amp;variant=herbst-a7f3k2"')
    && str_contains($rowMenu, 'href="/?preview=herbst-a7f3k2"') && str_contains($rowMenu, 'confirm-publish?variant=herbst-a7f3k2')
    && str_contains($rowMenu, 'Variante herbst-a7f3k2 löschen …') && str_contains($rowMenu, '> Löschen …<')
    && str_contains($rowMenu, '> Nach oben</button>') && !str_contains($rowMenu, 'Nach unten')
    && strpos($rowMenu, 'Nach oben') < strpos($rowMenu, '> Löschen …<')
    && !str_contains($rowMenuEd, 'löschen') && !str_contains($rowMenuEd, 'Löschen'));
check('C10b «Nach oben» / «Nach unten» are forms posting to the move endpoint (with the list state): key, the neighbour, before / after, focus back on the ⋮; a submit with role menuitem',
    str_contains($rowMenu, '<form class="be-menu__form" role="none" data-fetch-post="/backend/content/content/move?active=all">')
    && preg_match('/name="key" value="home">\s*<input type="hidden" name="to" value="kontakt">\s*<input type="hidden" name="place" value="before">\s*<input type="hidden" name="focus" value="menu">\s*<button type="submit" class="be-menu__item" role="menuitem">/', $rowMenu) === 1
    && preg_match('/name="to" value="b">\s*<input type="hidden" name="place" value="after">/', $midMenu) === 1
    && strpos($midMenu, 'Nach oben') < strpos($midMenu, 'Nach unten'));
$versionMenu = $menu(['version' => $home->versions[0], 'previewUrl' => '/?preview=v-20261209-170300', 'canDelete' => true]);
$orphanMenu  = $menu(['row' => $orphan, 'previews' => ['winter-x1' => '/?preview=winter-x1'], 'canDelete' => true]);
check('C11 a version\'s ⋮ (the window): Vorschau öffnen · Wiederherstellen … · Löschen …, no edit; a content without a live copy offers no Bearbeiten, no «Variante anlegen», no Löschen of a live copy — its variant\'s entries stay; without moves no «Nach oben» / «Nach unten»',
    str_contains($versionMenu, 'href="/?preview=v-20261209-170300"') && str_contains($versionMenu, 'confirm-restore?slug=home&amp;language=de&amp;variant=v-20261209-170300')
    && str_contains($versionMenu, 'confirm-delete?slug=home&amp;language=de&amp;variant=v-20261209-170300') && !str_contains($versionMenu, '/edit?')
    && !str_contains($orphanMenu, '> Bearbeiten<') && !str_contains($orphanMenu, 'Variante anlegen') && !str_contains($orphanMenu, '> Löschen …<')
    && !str_contains($orphanMenu, 'Versionen (') && str_contains($orphanMenu, 'Variante winter-x1 bearbeiten')
    && !str_contains($orphanMenu, 'Nach oben') && !str_contains($orphanMenu, 'Nach unten'));

$vdef   = $L::versionsDefinition();
$vstate = $vdef->read(['slug' => 'home', 'language' => 'de']);
$vrows  = $L::applyVersions($home->versions, $vstate);
$window = (new StubRenderer())->render($tdir . 'versions.tpl.php', [
    'entry' => $home, 'versions' => $vrows, 'definition' => $vdef, 'state' => $vstate, 'paging' => $vstate->paging(count($vrows)), 'window' => true,
]);
check('C12 the window «Versionen» (board 5b): its content is named by the extras slug + language (a slug or language off the pattern is not taken); newest first, «von» ↑ / search; a version without a stamp shows its archiving time',
    $vstate->extra('slug') === 'home' && $vstate->extra('language') === 'de' && $vdef->read(['slug' => '../x', 'language' => 'd e'])->extra('slug') === ''
    && $vdef->read(['language' => 'd e'])->extra('language') === ''
    && array_map(static fn($v) => $v->getVariant(), $vrows) === ['v-20261209-170300', 'v-20261208-164000', 'v-20261202-091200']
    && array_map(static fn($v) => $v->getVariant(), $L::applyVersions($home->versions, $vdef->read(['slug' => 'home', 'language' => 'de', 'f_by' => 'peter']))) === ['v-20261208-164000']
    && array_map(static fn($v) => $v->getVariant(), $L::applyVersions($home->versions, $vdef->read(['slug' => 'home', 'language' => 'de', 'sort' => 'saved', 'dir' => 'asc'])))[0] === 'v-20261202-091200'
    && $L::versionSaved($home->versions[2]) === '02.12.2026 09:12' && $L::versionSaved($home->versions[0]) === '09.12.2026 17:03');
check('C13 the window markup: a centred window (mask content-versions, the content as its entity, the title naming content, slug and language), the state line of the live save, a fetch region, one row per version with ⋮ first (data-entity content:<slug>.<lang>.<key>), «älterer Stand» without a stamp; no switch, no action row, no «Schliessen»',
    str_contains($window, 'data-window="content-versions" data-window-entity="content:home.de" data-window-title="Versionen: Startseite (home · DE)"')
    && str_contains($window, 'Live: gespeichert 09.12.2026 18:01 von wdv-import') && str_contains($window, 'data-fetch-region="content-version-find-list"')
    && substr_count($window, 'data-entity="content:home.de.v-') === 3
    && str_contains($window, 'data-menu-open="/backend/content/content/actions?slug=home&amp;language=de&amp;variant=v-20261209-170300"')
    && str_contains($window, '<span class="be-list__cell--muted">älterer Stand</span>')
    && !preg_match('/be-switch|modalActions|z77-form-actions|Schliessen/', $window));

$withGroups = renderEditor(['content' => $richContent([]), 'blueprint' => null, 'groups' => $groups, 'documents' => null] + $richBase);
$grouped = new Content(['slug' => 'agb', 'language' => 'de', 'title' => 'AGB', 'blocks' => []]);
$withGroup = renderEditor(['content' => $grouped, 'blueprint' => null, 'groups' => $groups, 'group' => 'legal', 'documents' => null] + $richBase);
check('C14 the dialog\'s field «Gruppe» (board 5d): a select `group` with «ohne Gruppe» and the configured groups in config order, the content\'s group (handed in as `group`, per slug) selected; without configured groups (and in a variant, which gets none) no field',
    str_contains($withGroups, '<select id="content-group" name="group"') && str_contains($withGroups, '<option value="">ohne Gruppe</option>')
    && strpos($withGroups, '>Mails<') < strpos($withGroups, '>Rechtliches<') && strpos($withGroups, '>Rechtliches<') < strpos($withGroups, '>Seiten<')
    && str_contains($withGroup, '<option value="legal" selected>Rechtliches</option>')
    && !str_contains(renderEditor(['content' => $grouped, 'blueprint' => null, 'documents' => null] + $richBase), 'name="group"'));
$gv = static function (string $group, ?array $keys): bool {
    $c = new Content(['slug' => 'agb', 'language' => 'de', 'title' => 'AGB', 'blocks' => []]);
    $v = new \Z77\Shared\Validators\ContentValidator($c);
    if ($keys !== null) {
        $v->useGroups($keys, $group);
    }
    $v->isValid();
    return !$v->hasFieldError('group');
};
$ctrlSrc = (string) file_get_contents(__DIR__ . '/../packages/module-backend/src/Ui/Controllers/Content/ContentController.php');
check('C15 the save: a configured group or none passes, any other value is refused; without the list (the slot save, a variant) the group is not checked',
    $gv('legal', ['legal', 'pages']) && $gv('', ['legal']) && !$gv('shop', ['legal', 'pages']) && $gv('shop', null));
check('C16 the controller keeps group and place per slug (source): the dialog offers the group for the live copy only and presets the card\'s «+» group for a new content; AFTER the document a new content is added at the end of its card (ContentGroupService::add()), a changed group moves it (set()); a save in place answers with its row and the focus on its title (K16), a new content or a group change refreshes the cards; the cards read all() and positions(); the delete of the last document forgets it',
    str_contains($ctrlSrc, '$groups       = $content->isLive() ? $this->contentGroups() : [];')
    && str_contains($ctrlSrc, '$group        = $isNew ? $this->presetGroup($groups) : $groupService->of($origSlug);')
    && strpos($ctrlSrc, 'ContentVariantService::create()->saveLive($content, $this->username());') < strpos($ctrlSrc, '$groupService->add($content->getSlug(), $group);')
    && str_contains($ctrlSrc, '} elseif ($groups !== [] && $groupService->of($content->getSlug()) !== $group) {')
    && str_contains($ctrlSrc, "->addCommand('focus', ['target' => '[id=\"' . ContentCards::ID . '-open-' . \$entry->slug . '\"]']);")
    && str_contains($ctrlSrc, 'ContentListing::entries($this->repo()->findAll(), $language, $service->all())') && str_contains($ctrlSrc, '$service->positions()')
    && str_contains($ctrlSrc, "if (\$this->repo()->findBy(['slug' => \$content->getSlug()]) === []) {")
    && !str_contains($ctrlSrc, '->setGroup(') && !str_contains($ctrlSrc, '->getGroup()'));
$moveSrc = substr($ctrlSrc, (int) strpos($ctrlSrc, 'protected function moveAction()'), 3600);
check('C17 the move is checked on the server (source, Rule 7): a POST fetch; both slugs of the slug shape, the place before / after; refused during a search; both contents exist in the editing language and stand in the SAME card (no move into another card, K6); the full order over every language is rewritten; the answer is the card again',
    preg_match('/#\[Fetch, HttpMethod\(\'POST\'\)\]\s*protected function moveAction\(\): FetchResponse/', $ctrlSrc) === 1
    && str_contains($moveSrc, 'preg_match(ContentListing::SLUG_PATTERN, $key) !== 1 || preg_match(ContentListing::SLUG_PATTERN, $to) !== 1')
    && str_contains($moveSrc, '[ManualOrder::BEFORE, ManualOrder::AFTER]')
    && strpos($moveSrc, 'if ($state->isActive()) {') < strpos($moveSrc, '->reorder(')
    && str_contains($moveSrc, 'if (!isset($bySlug[$key], $bySlug[$to])) {')
    && str_contains($moveSrc, 'if (ContentCards::cardKey($bySlug[$to], $groups) !== $card) {')
    && str_contains($moveSrc, 'ManualOrder::move(ContentCards::fullOrder($members, $others, $service->positions()), $key, $to, $place)')
    && str_contains($moveSrc, '$service->reorder(ContentCards::groupOf($card), $order);')
    && str_contains($moveSrc, "addCommand('replace-html', ['target' => CardList::target(ContentCards::ID, \$card)"));

$aliasRow = (new StubRenderer())->partial('Content/NavigationAliasController/_row', ['row' => [
    'id' => 7, 'path' => '/home', 'navLabel' => '→ Home (/home)', 'flags' => '', 'active' => true,
]], 'Z77\\Module\\Backend');
check('alias row: data-entity + wired triggers in the insert markup',
    str_contains($aliasRow, 'data-entity="navigationAlias:7"') && str_contains($aliasRow, 'data-fetch-toggle=')
    && str_contains($aliasRow, 'data-menu-open="/backend/content/navigation-alias/actions?id=7"') && str_contains($aliasRow, 'aria-haspopup="menu" aria-expanded="false"'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
