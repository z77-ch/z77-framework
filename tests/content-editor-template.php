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
 *   - the list rows carry `data-entity="content:<id>"` and the `data-field` cells the
 *     in-place answer of a delete / variant save addresses (ADR-047 addendum);
 *   - the editor markup lives in the shared partial `Z77\Shared` `partials/blockEditor`
 *     (ADR-062): the content editor renders the same bytes as before the move, and a
 *     second block registry (a mail block schema) gets the same `data-ce-*` contract;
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
    'validator' => new StubValidator(), 'rawBlocks' => '',
];
$richBp = new Blueprint('faq', [
    ['key' => 'main', 'type' => 'kitchen', 'label' => 'Hauptteil'],
    ['key' => 'cta',  'type' => 'cta',     'label' => 'Aufruf «jetzt»'],
    ['key' => 'gone', 'type' => 'missing', 'label' => 'Ohne Schema'],
]);
$identity = [
    'free, with the asset store'    => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => null], 'docs' => true,
                                        'sha' => '100ce4245e60ca4ea3a1fb67ff215b3dff8b3d9c8881fe6999b1c7848dd9db89'],
    'free, without the asset store' => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => null], 'docs' => false,
                                        'sha' => '74c38c68a7d1d062023712e9cc5144432002740880bea20c9d6d30d3406e84c7'],
    'free, no blocks yet (new)'     => ['vars' => ['content' => $richContent([]), 'blueprint' => null, 'isNew' => true], 'docs' => true,
                                        'sha' => '3412b78dd727faaba957a6cce93fc1ebad76afc9a85258321f015dd5002b9f42'],
    'blueprint, orphans'            => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp], 'docs' => true,
                                        'sha' => 'de41558e83ea6fcfaf39d010a90bb3244f554b6350433bee53f57af52bf35da2'],
    'slot mode'                     => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp, 'slot' => $richBp->slot('main'),
                                        'slotUrl' => '/backend/content/content/slot?slug=faq&language=de&variant=&slot=main', 'slotTarget' => ''], 'docs' => true,
                                        'sha' => '741b12a22341540850b10563f1200c60163aef52a1a764351481ba51eb12edba'],
    'slot mode, a slot without schema' => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp, 'slot' => $richBp->slot('gone'),
                                        'slotUrl' => '/backend/content/content/slot?slug=faq&language=de&variant=&slot=gone', 'slotTarget' => 'herbst'], 'docs' => false,
                                        'sha' => '49957f48c43c81fd5bcd7e849a7fb28e5a3184f908a39619e14f9957152cf299'],
];
foreach ($identity as $label => $case) {
    $docs = $case['docs'] ? new StubDocuments() : null;
    $html = renderEditor($case['vars'] + ['documents' => $docs] + $richBase);
    $sha  = hash('sha256', str_replace("\r\n", "\n", $html));
    check("{$label}: same bytes as before the move", $sha === $case['sha']); // hashes renewed 2026-12-08: «Schliessen» removed (ADR-049 addendum)
    if ($sha !== $case['sha']) {
        echo "       got {$sha} (" . strlen($html) . " bytes)\n";
    }
    if ($docs !== null) {
        $fields = substr_count($html, '<dms-stub ');
        check("{$label}: the picker root asked at most once", $fields === 0 ? $docs->rootCalls === 0 : $docs->rootCalls === 1);
    }
}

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
$fixed = (new StubRenderer())->partial('partials/blockEditor', [
    'schemas' => $mailSchemas,
    'rows'    => [['slot' => ['key' => 'top', 'label' => 'Kopfzeile'], 'block' => ['type' => 'heading', 'key' => 'top', 'text' => 'Hallo']]],
], 'Z77\\Shared');
check('fixed mode from plain rows: locked, slot card, default name, no add bar',
    str_contains($fixed, 'class="ce ce--locked" data-ce-editor') && str_contains($fixed, '<span class="ce-block__slot">Kopfzeile</span><span class="ce-block__type">heading</span>')
    && str_contains($fixed, 'name="blocks" data-ce-json') && !str_contains($fixed, 'data-ce-add') && !str_contains($fixed, 'data-ce-tpl'));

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

echo "list rows (in-place answers, ADR-047 addendum)\n";
$variant = new Content(['slug' => 'faq', 'language' => 'de', 'variant' => 'herbst-a7f3k2', 'title' => 'FAQ H', 'active' => false, 'blocks' => []]);
$list = (new StubRenderer())->render(
    __DIR__ . '/../packages/module-backend/res/view/templates/Content/ContentController/listAction.tpl.php',
    ['rows' => [
        ['content' => $content, 'id' => 'faq.de', 'name' => 'FAQ', 'meta' => 'de · 3 Blöcke', 'qs' => 'slug=faq&language=de&variant='],
        ['content' => $variant, 'id' => 'faq.de.herbst-a7f3k2', 'name' => 'FAQ H', 'meta' => 'Variante herbst-a7f3k2 · de', 'qs' => 'slug=faq&language=de&variant=herbst-a7f3k2'],
    ], 'editLanguage' => 'de', 'editLanguages' => ['de']]
);
check('live row carries data-entity content:<slug>.<lang>', str_contains($list, 'data-entity="content:faq.de"'));
check('variant row carries data-entity content:<slug>.<lang>.<variant>', str_contains($list, 'data-entity="content:faq.de.herbst-a7f3k2"'));
check('name + meta cells are addressable', str_contains($list, 'data-field="name">FAQ H<') && str_contains($list, 'data-field="meta">Variante herbst-a7f3k2 · de<'));
check('list container receives inserted rows', str_contains($list, 'data-entity-list="content"'));
check('rows come from the _row partial the insert answer renders',
    substr_count($list, 'data-entity="content:') === 2 && str_contains($list, 'data-menu-open="/backend/content/content/actions?'));
$empty = (new StubRenderer())->render(
    __DIR__ . '/../packages/module-backend/res/view/templates/Content/ContentController/listAction.tpl.php',
    ['rows' => [], 'editLanguage' => 'de', 'editLanguages' => ['de']]
);
check('empty notice is removable by the first insert', str_contains($empty, 'data-entity-empty="content"'));
$aliasRow = (new StubRenderer())->partial('Content/NavigationAliasController/_row', ['row' => [
    'id' => 7, 'path' => '/home', 'navLabel' => '→ Home (/home)', 'flags' => '', 'active' => true,
]], 'Z77\\Module\\Backend');
check('alias row: data-entity + wired triggers in the insert markup',
    str_contains($aliasRow, 'data-entity="navigationAlias:7"') && str_contains($aliasRow, 'data-fetch-toggle=')
    && str_contains($aliasRow, 'data-menu-open="/backend/content/navigation-alias/actions?id=7"') && str_contains($aliasRow, 'aria-haspopup="menu" aria-expanded="false"'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
