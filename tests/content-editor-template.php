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
 *   - the content list is a standard list (C1–C16, owner 2026-12-09, board «Inhalte»
 *     variant B without «Sprachen»): `ContentListing` (columns, groups, one row per
 *     content, sort with the group-less last, filter, searches), the `_row` / list /
 *     ⋮ / window «Versionen» markup, the dialog's field «Gruppe» and its save check;
 *     the group is the CONTENT's (per slug, every language — C3b, C16), not the document's;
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
        // The content list's definition and rows (`Ui\Content\ContentListing`, 2026-12-09).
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
    'validator' => new StubValidator(), 'rawBlocks' => '',
];
$richBp = new Blueprint('faq', [
    ['key' => 'main', 'type' => 'kitchen', 'label' => 'Hauptteil'],
    ['key' => 'cta',  'type' => 'cta',     'label' => 'Aufruf «jetzt»'],
    ['key' => 'gone', 'type' => 'missing', 'label' => 'Ohne Schema'],
]);
$identity = [
    'free, with the asset store'    => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => null], 'docs' => true,
                                        'sha' => 'b666b361e058675cbe44c30f4d3bb6ba480faa65dd67fb53b032374cb9001b97'],
    'free, without the asset store' => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => null], 'docs' => false,
                                        'sha' => 'ed5c3484d1f6d6ddf2a62c2b4df48c9df719f775bdd0bdc6c908b9e28d8d9990'],
    'free, no blocks yet (new)'     => ['vars' => ['content' => $richContent([]), 'blueprint' => null, 'isNew' => true], 'docs' => true,
                                        'sha' => 'c34ff934cab72af1021c343a59163a1f0a0ea88aa8802aa9336487cd1189b5df'],
    'blueprint, orphans'            => ['vars' => ['content' => $richContent($richBlocks), 'blueprint' => $richBp], 'docs' => true,
                                        'sha' => '3a0115cc61d9a9076edf96ee80cb3dbe87bd73160dc3d990afa44f2ef73278e9'],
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
    check("{$label}: same bytes as before the move", $sha === $case['sha']); // hashes renewed 2026-12-08: «Schliessen» removed (ADR-049 addendum); 2026-12-09: whitespace of the «Gruppe» block (field not rendered without groups) — diffed, nothing else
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

echo "the content list — a standard list (owner 2026-12-09, board «Inhalte» variant B without «Sprachen»)\n";
$L    = \Z77\Module\Backend\Ui\Content\ContentListing::class;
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
];
$def     = $L::definition();
$entries = $L::entries($docs, 'de', $groupsBySlug);
$slugsOf = static fn(array $rows): array => array_map(static fn($e) => $e->slug, $rows);
$home    = array_values(array_filter($entries, static fn($e) => $e->slug === 'home'))[0];
$orphan  = array_values(array_filter($entries, static fn($e) => $e->slug === 'alt'))[0];

check('C1 the columns of variant B without «Sprachen»: «Aktiv» · ⋮ lead; Titel (fixed) · Gruppe · Schlüssel · Versionen · Variante · Geändert · von by default, «Blöcke» off by default; sorted by Gruppe ↑; the filter `active` starts on «Aktive»',
    array_map(static fn($c) => $c->label, $def->declared()) === ['Aktiv', '', 'Titel', 'Gruppe', 'Schlüssel', 'Versionen', 'Variante', 'Blöcke', 'Geändert', 'von']
    && array_map(static fn($c) => $c->label, $def->columns()) === ['Aktiv', '', 'Titel', 'Gruppe', 'Schlüssel', 'Versionen', 'Variante', 'Geändert', 'von']
    && !$def->shows('blocks') && $def->defaultSort === 'group' && !$def->read([])->descending
    && $def->read([])->extra('active') === 'active' && $def->read(['active' => 'bogus'])->extra('active') === 'active'
    && $def->declared()[2]->fixed && !$def->declared()[0]->isChoosable() && $def->region() === 'content-find-list');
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
$rest = $L::apply($entries, $def->read([]), $groups);
check('C4 at rest: the active ones, by Gruppe ↑ (the label), within a group by Titel ↑, a content without a group LAST',
    $slugsOf($rest) === ['bestell-mail', 'agb', 'datenschutz', 'kontakt', 'home', 'danke']);
check('C5 Gruppe ↓ keeps the content without a group last; Titel ↑ / ↓; Versionen ↓ (the most first); Geändert ↓ (the newest first)',
    $slugsOf($L::apply($entries, $def->read(['sort' => 'group', 'dir' => 'desc']), $groups)) === ['kontakt', 'home', 'agb', 'datenschutz', 'bestell-mail', 'danke']
    && $slugsOf($L::apply($entries, $def->read(['sort' => 'title']), $groups)) === ['agb', 'datenschutz', 'kontakt', 'bestell-mail', 'danke', 'home']
    && $slugsOf($L::apply($entries, $def->read(['sort' => 'title', 'dir' => 'desc']), $groups)) === ['home', 'danke', 'bestell-mail', 'kontakt', 'datenschutz', 'agb']
    && $slugsOf($L::apply($entries, $def->read(['sort' => 'versions']), $groups))[0] === 'home'
    && $slugsOf($L::apply($entries, $def->read(['sort' => 'changed']), $groups))[5] === 'datenschutz');
check('C6 the filter «Status»: «Inaktive» the switched-off ones and the contents without a live copy, «Alle» every row; the column searches narrow by a part of the text (Gruppe over the label)',
    $slugsOf($L::apply($entries, $def->read(['active' => 'inactive']), $groups)) === ['entwurf', 'alt']
    && count($L::apply($entries, $def->read(['active' => 'all']), $groups)) === 8
    && $slugsOf($L::apply($entries, $def->read(['f_group' => 'RECHT']), $groups)) === ['agb', 'datenschutz']
    && $slugsOf($L::apply($entries, $def->read(['f_title' => 'shop']), $groups)) === ['bestell-mail', 'danke']
    && $slugsOf($L::apply($entries, $def->read(['f_slug' => 'mail']), $groups)) === ['bestell-mail']
    && $slugsOf($L::apply($entries, $def->read(['f_by' => 'anna']), $groups)) === ['datenschutz']);

$rowOf = static fn($entry, $definition) => (new StubRenderer())->partial('Content/ContentController/_row', ['entry' => $entry, 'groups' => $groups, 'definition' => $definition], 'Z77\\Module\\Backend');
$homeRow = $rowOf($home, $def);
check('C7 the row: data-entity content:<slug>.<lang>; «Aktiv» the live copy\'s switch, then ⋮ (a context menu of the content), then the cells — the searching ones `<label for>` of their column search; «Versionen» a link that opens the window; «Variante» the open key; no «Blöcke» cell by default',
    str_contains($homeRow, 'data-entity="content:home.de"')
    && str_contains($homeRow, 'data-fetch-toggle="/backend/content/content/toggle-active?slug=home&amp;language=de&amp;variant=" checked')
    && preg_match('/aria-haspopup="menu" aria-expanded="false" data-menu-open="\/backend\/content\/content\/actions\?slug=home&amp;language=de&amp;variant=">⋮/', $homeRow) === 1
    && strpos($homeRow, 'be-list__cell--switch') < strpos($homeRow, 'data-menu-open') && strpos($homeRow, 'data-menu-open') < strpos($homeRow, 'be-list__cell--name')
    && str_contains($homeRow, 'for="content-find-f_title" data-field="name">Startseite<')
    && str_contains($homeRow, 'for="content-find-f_group" data-field="group">Seiten<')
    && str_contains($homeRow, 'data-window-open="/backend/content/content/versions?slug=home&amp;language=de"') && str_contains($homeRow, '>3</a>')
    && str_contains($homeRow, 'data-field="variant">herbst-a7f3k2<') && str_contains($homeRow, 'data-field="changed">09.12.2026 18:01<')
    && !str_contains($homeRow, 'data-field="blocks"') && !str_contains($homeRow, 'be-list__row--inactive'));
$orphanRow = $rowOf($orphan, $def);
$dankeRow  = $rowOf(array_values(array_filter($entries, static fn($e) => $e->slug === 'danke'))[0], $def->withHidden(['f_group', 'versions'], ['blocks']));
check('C8 a content without a live copy: no switch, the row inactive, no versions link («0»); a choice hiding Gruppe and Versionen and showing Blöcke renders exactly that; a missing group reads «—»',
    !str_contains($orphanRow, 'be-switch__input') && str_contains($orphanRow, 'be-list__row--inactive') && str_contains($orphanRow, 'data-field="versions">0<')
    && str_contains($orphanRow, 'data-field="group">shop<')
    && !str_contains($dankeRow, 'data-field="group"') && !str_contains($dankeRow, 'data-field="versions"') && str_contains($dankeRow, 'data-field="blocks">1<')
    && str_contains($rowOf(array_values(array_filter($entries, static fn($e) => $e->slug === 'danke'))[0], $def), 'data-field="group"><span class="be-list__cell--muted">—</span>'));

$state = $def->read([]);
$list  = (new StubRenderer())->render($tdir . 'listAction.tpl.php', [
    'entries' => $rest, 'groups' => $groups, 'definition' => $def, 'state' => $state,
    'paging' => $state->paging(count($rest)), 'editLanguage' => 'de', 'editLanguages' => ['de', 'en'],
]);
$emptyList = (new StubRenderer())->render($tdir . 'listAction.tpl.php', [
    'entries' => [], 'groups' => $groups, 'definition' => $def, 'state' => $state,
    'paging' => $state->paging(0), 'editLanguage' => 'de', 'editLanguages' => ['de'],
]);
check('C9 the list: a fetch region, «Spalten» before «Zurücksetzen» in the header, the title «Inhalte» with the count (language tabs are no view tabs), the table states its filter, the head, one `_row` per content; no search field; empty → a notice',
    str_contains($list, 'data-fetch-region="content-find-list"') && str_contains($list, 'popovertarget="content-find-columns"')
    && strpos($list, 'popovertarget="content-find-columns"') < strpos($list, 'be-list__section-title')
    && str_contains($list, '<h2 class="be-list__section-title">Inhalte</h2>') && str_contains($list, 'title="Inhalte">6</span>')
    && str_contains($list, 'data-entity-list="content" data-active-filter="active"') && substr_count($list, 'data-entity="content:') === 6
    && !str_contains($list, 'Sprachen') && substr_count($list, 'type="search"') === 4
    && str_contains($emptyList, 'class="be-list__empty">Kein aktiver Inhalt in dieser Sprache.<'));

$menu = static fn(array $vars) => (new StubRenderer())->render($tdir . 'actions.tpl.php', $vars);
$rowMenu   = $menu(['row' => $home, 'previews' => ['herbst-a7f3k2' => '/?preview=herbst-a7f3k2'], 'canDelete' => true]);
$rowMenuEd = $menu(['row' => $home, 'previews' => ['herbst-a7f3k2' => '/?preview=herbst-a7f3k2'], 'canDelete' => false]);
check('C10 the row\'s ⋮ (board 5a): Bearbeiten · Versionen (3) … (a window) · Variante anlegen · the open variant\'s edit, preview and «Satz … veröffentlichen …» · Löschen … — the deletes only for ADMIN; no header, no action row',
    str_contains($rowMenu, '<div class="be-menu" role="menu"') && !preg_match('/be-modal__header|modalActions|Schliessen/', $rowMenu)
    && strpos($rowMenu, '> Bearbeiten<') < strpos($rowMenu, 'Versionen (3) …') && strpos($rowMenu, 'Versionen (3) …') < strpos($rowMenu, 'Variante anlegen')
    && str_contains($rowMenu, 'data-window-open="/backend/content/content/versions?slug=home&amp;language=de"')
    && str_contains($rowMenu, 'data-fetch-get="/backend/content/content/edit?slug=home&amp;language=de&amp;variant=herbst-a7f3k2"')
    && str_contains($rowMenu, 'href="/?preview=herbst-a7f3k2"') && str_contains($rowMenu, 'confirm-publish?variant=herbst-a7f3k2')
    && str_contains($rowMenu, 'Variante herbst-a7f3k2 löschen …') && str_contains($rowMenu, '> Löschen …<')
    && !str_contains($rowMenuEd, 'löschen') && !str_contains($rowMenuEd, 'Löschen'));
$versionMenu = $menu(['version' => $home->versions[0], 'previewUrl' => '/?preview=v-20261209-170300', 'canDelete' => true]);
$orphanMenu  = $menu(['row' => $orphan, 'previews' => ['winter-x1' => '/?preview=winter-x1'], 'canDelete' => true]);
check('C11 a version\'s ⋮ (the window): Vorschau öffnen · Wiederherstellen … · Löschen …, no edit; a content without a live copy offers no Bearbeiten, no «Variante anlegen», no Löschen of a live copy — its variant\'s entries stay',
    str_contains($versionMenu, 'href="/?preview=v-20261209-170300"') && str_contains($versionMenu, 'confirm-restore?slug=home&amp;language=de&amp;variant=v-20261209-170300')
    && str_contains($versionMenu, 'confirm-delete?slug=home&amp;language=de&amp;variant=v-20261209-170300') && !str_contains($versionMenu, '/edit?')
    && !str_contains($orphanMenu, '> Bearbeiten<') && !str_contains($orphanMenu, 'Variante anlegen') && !str_contains($orphanMenu, '> Löschen …<')
    && !str_contains($orphanMenu, 'Versionen (') && str_contains($orphanMenu, 'Variante winter-x1 bearbeiten'));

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
    str_contains($window, 'data-window="content-versions" data-window-entity="content:home.de" data-window-title="Versionen — Startseite (home · DE)"')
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
check('C16 the controller keeps the group per slug (source): the dialog offers it for the live copy only, writes it through ContentGroupService::set() AFTER the document (a new language\'s «ohne Gruppe» leaves the content\'s group), the list reads ContentGroupService::all(), the delete of the last document forgets it',
    str_contains($ctrlSrc, '$groups       = $content->isLive() ? $this->contentGroups() : [];')
    && strpos($ctrlSrc, 'ContentVariantService::create()->saveLive($content, $this->username());') < strpos($ctrlSrc, '$groupService->set($content->getSlug(), $group);')
    && str_contains($ctrlSrc, 'if ($groups !== [] && (!$isNew || $group !== \'\')) {')
    && str_contains($ctrlSrc, 'ContentGroupService::create()->all()')
    && str_contains($ctrlSrc, "if (\$this->repo()->findBy(['slug' => \$content->getSlug()]) === []) {")
    && !str_contains($ctrlSrc, 'setGroup(') && !str_contains($ctrlSrc, '->getGroup()'));

$aliasRow = (new StubRenderer())->partial('Content/NavigationAliasController/_row', ['row' => [
    'id' => 7, 'path' => '/home', 'navLabel' => '→ Home (/home)', 'flags' => '', 'active' => true,
]], 'Z77\\Module\\Backend');
check('alias row: data-entity + wired triggers in the insert markup',
    str_contains($aliasRow, 'data-entity="navigationAlias:7"') && str_contains($aliasRow, 'data-fetch-toggle=')
    && str_contains($aliasRow, 'data-menu-open="/backend/content/navigation-alias/actions?id=7"') && str_contains($aliasRow, 'aria-haspopup="menu" aria-expanded="false"'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
