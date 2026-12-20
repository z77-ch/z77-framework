<?php

/**
 * Content blueprints harness (CLI) — ADR-044.
 *
 * What is load-bearing here:
 *
 *   - the LEGACY path is unchanged: InlineMarkdown without a profile and a
 *     BlockView without schema format bold, italic and links as before — every
 *     existing site renders through it;
 *   - a schema-aware field WITHOUT `inline` is plain text: markdown stays literal;
 *   - link targets are gated per field; `//host` is never a link (it was, in
 *     legacy — the content rule already forbade it); nor are `/\host` and
 *     `/<TAB>/host` — every path goes through LocalPath, in the formatter, the
 *     validator and the image renderer (CONTENT-LOCALPATH-001);
 *   - links sit behind placeholders while bold / italic / break run: an href is
 *     never rewritten, a label is formatted on its own (INLINE-LINK-001);
 *   - `localize` runs page links (only) through the localiser; media, external
 *     and anchors are untouched;
 *   - `action:<name>` renders the declared fallback + attributes; an unknown
 *     action stays literal text;
 *   - Blueprint::enforce() saves exactly one block per slot in slot order, takes
 *     type/key from the slot, and takes orphans from the STORED blocks only — a
 *     crafted body can neither add nor remove a block; enforceSlot() takes only
 *     the ONE edited slot from the post (the page editor, ADR-045 §4);
 *   - BlockSchemaValidator checks a `select` and every `multiselect` value against
 *     the field's options and a `date` as a real calendar day; normalize() returns
 *     the stored types a newsletter source receives (ADR-062 addendum 2026-12-04).
 *
 * Run: php tests/content-blueprints.php
 * No DI, no composer install: the classes are pure and required directly.
 */

$src = __DIR__ . '/../packages/kernel/shared/src/Content/';
require __DIR__ . '/../packages/kernel/shared/src/Security/LocalPath.php';
foreach (['InlineProfile', 'InlineMarkdown', 'BlockView', 'BlockSchemaValidator', 'Blueprint', 'BlockRenderer', 'Renderer/ImageRenderer'] as $class) {
    require $src . $class . '.php';
}

use Z77\Shared\Content\BlockSchemaValidator;
use Z77\Shared\Content\BlockView;
use Z77\Shared\Content\Blueprint;
use Z77\Shared\Content\InlineMarkdown;
use Z77\Shared\Content\InlineProfile;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

$md = new InlineMarkdown();
$fr = static fn(string $path): string => '/fr' . ($path === '/kontakt' ? '/contact' : $path);
$actions = ['contact' => ['href' => '/kontakt', 'attributes' => ['data-apply-open' => '', 'data-x' => 'a"b', 'on click' => 'x']]];

echo "InlineMarkdown — legacy (no profile)\n";
$out = $md->toHtml('**fett** *kursiv* [Seite](/wohnen) <b>x</b>');
check('bold, italic, link, escaped html', $out === '<strong>fett</strong> <em>kursiv</em> <a href="/wohnen">Seite</a> &lt;b&gt;x&lt;/b&gt;', $out);
$out = $md->toHtml('[böse](javascript:alert(1)) [pr](//evil.example)');
check('javascript: and //host stay literal', !str_contains($out, '<a'), $out);
// CONTENT-LOCALPATH-001 (owner 2026-12-12): a browser reads `/\host` and `/<TAB>/host` as `//host`.
foreach (['/\\evil.example', "/\t/evil.example", '/\\/evil.example'] as $bad) {
    $out = $md->toHtml('[x](' . $bad . ')');
    check('legacy: ' . json_encode($bad) . ' is no link', !str_contains($out, '<a'), $out);
}
$out = $md->toHtml('[x](/&#92;evil)');
check('legacy: a typed entity stays text inside a local path (href="/&amp;#92;evil")', $out === '<a href="/&amp;#92;evil">x</a>', $out);
$out = $md->toHtml("Zeile 1\nZeile 2");
check('legacy has no <br>', !str_contains($out, '<br>'), $out);

echo "InlineMarkdown — profiles\n";
$out = $md->toHtml('**fett** [Seite](/wohnen)', InlineProfile::plain());
check('plain profile: all literal', $out === '**fett** [Seite](/wohnen)', $out);
$out = $md->toHtml("**fett** *k*\nneu", new InlineProfile(['bold', 'break']));
check('bold + break only, break is exactly <br>', $out === "<strong>fett</strong> *k*<br>neu", $out);
$tabs = new InlineProfile(['link'], ['external', 'tel', 'mailto'], false, [], null, true);
$out = $md->toHtml('[W](https://x.ch) [T](tel:+41445212191) [M](mailto:a@b.ch)', $tabs);
check('newTab only on external; tel links work',
    $out === '<a href="https://x.ch" target="_blank" rel="noopener">W</a> <a href="tel:+41445212191">T</a> <a href="mailto:a@b.ch">M</a>', $out);

$links = new InlineProfile(['link'], ['page', 'media'], true, $actions, $fr);
$out = $md->toHtml('[K](/kontakt) [P](/media/front/a.pdf) [A](#top)', $links);
check('page localised, media + anchor untouched',
    $out === '<a href="/fr/contact">K</a> <a href="/media/front/a.pdf">P</a> <a href="#top">A</a>', $out);
$out = $md->toHtml('[E](https://example.com) [M](mailto:a@b.ch) [X](action:contact)', $links);
check('external, mailto, action not allowed → literal', !str_contains($out, '<a'), $out);
$noLoc = new InlineProfile(['link'], ['page'], false, [], $fr);
$out = $md->toHtml('[K](/kontakt)', $noLoc);
check('localize=false leaves the canonical path', $out === '<a href="/kontakt">K</a>', $out);
$out = $md->toHtml('[Q](/wohnen?a=1&b=2)', $links);
check('query string survives localise + re-escape', $out === '<a href="/fr/wohnen?a=1&amp;b=2">Q</a>', $out);

$act = new InlineProfile(['link'], ['action'], true, $actions, $fr);
$out = $md->toHtml('[unser Kontaktformular](action:contact)', $act);
check('action: fallback localised, attributes escaped, bad name dropped',
    $out === '<a href="/fr/contact" data-apply-open data-x="a&quot;b">unser Kontaktformular</a>', $out);
$out = $md->toHtml('[x](action:nope)', $act);
check('unknown action → literal', $out === '[x](action:nope)', $out);
$out = $md->toHtml('[x](//evil.example)', new InlineProfile(['link'], InlineProfile::TARGETS));
check('//host rejected under every profile', !str_contains($out, '<a'), $out);
$every = new InlineProfile(['link'], InlineProfile::TARGETS, true, $actions, $fr);
foreach (['/\\evil.example', "/\t/evil.example", '/media/\\..\\x', "/media/\t/evil"] as $bad) {
    $out = $md->toHtml('[x](' . $bad . ')', $every);
    check('profile: ' . json_encode($bad) . ' rejected under every profile', !str_contains($out, '<a'), $out);
}
check('profile: /media/ and an anchor still link', $md->toHtml('[P](/media/a.pdf) [A](#top)', $every) === '<a href="/media/a.pdf">P</a> <a href="#top">A</a>');

echo "InlineMarkdown — links behind placeholders (INLINE-LINK-001)\n";
$out = $md->toHtml('[Bild](/media/a*b*c.jpg) und *kursiv*');
check('legacy: an href with *…* stays unchanged, the text is formatted',
    $out === '<a href="/media/a*b*c.jpg">Bild</a> und <em>kursiv</em>', $out);
$out = $md->toHtml('[Seite](https://x.ch/**a**) **fett**', new InlineProfile(['link', 'bold'], ['external']));
check('profile: an href with **…** stays unchanged', $out === '<a href="https://x.ch/**a**">Seite</a> <strong>fett</strong>', $out);
$out = $md->toHtml("[Zeile 1\nZeile 2](https://x.ch/a\nb) und\nmehr", new InlineProfile(['link', 'break'], ['external']));
check('no <br> inside an href (the label breaks, the text breaks)',
    !preg_match('/href="[^"]*<br>/', $out) && str_contains($out, '>Zeile 1<br>Zeile 2</a>') && str_ends_with($out, 'und<br>mehr'), $out);
$out = $md->toHtml('**[fett](/a)** *a [b](/x) c* [**L**](/y)');
check('nesting stays valid: emphasis around a link, a formatted label',
    $out === '<strong><a href="/a">fett</a></strong> <em>a <a href="/x">b</a> c</em> <a href="/y"><strong>L</strong></a>', $out);
$out = $md->toHtml('*a [b*](/x)');
check('a star pair split by a link boundary never crosses the anchor', $out === '*a <a href="/x">b*</a>', $out);
$out = $md->toHtml("x\x000\x00 [L](/y)");
check('a typed NUL placeholder cannot pull in a link', $out === 'x0 <a href="/y">L</a>', $out);

echo "InlineProfile::fromDescriptor\n";
$p = InlineProfile::fromDescriptor(['key' => 'copy']);
check('no inline key → plain', $p->features() === []);
$p = InlineProfile::fromDescriptor(['inline' => ['bold', 'script', 'link']]);
check('unknown features dropped', $p->features() === ['bold', 'link']);
check('link default targets exclude action', $p->allowsTarget('page') && !$p->allowsTarget('action'));

echo "BlockView\n";
$block  = ['type' => 'faq', 'title' => '**T**', 'copy' => '[K](/kontakt)', 'rows' => [['term' => 'A', 'copy' => '**x**']], 'paras' => ['[K](/kontakt)', '*i*']];
$schema = [
    ['key' => 'title', 'kind' => 'text'],
    ['key' => 'copy',  'kind' => 'textarea', 'inline' => ['link'], 'links' => ['targets' => ['page'], 'localize' => true]],
    ['key' => 'rows',  'kind' => 'list', 'item' => [['key' => 'term', 'kind' => 'text'], ['key' => 'copy', 'kind' => 'textarea', 'inline' => ['bold']]]],
    ['key' => 'paras', 'kind' => 'list', 'item' => 'textarea', 'inline' => ['link'], 'links' => ['localize' => true]],
];
$legacy = new BlockView($block);
check('legacy view formats every field', $legacy->html('title') === '<strong>T</strong>');
$view = new BlockView($block, true, $schema, $actions, $fr);
check('schema view: field without inline is plain', $view->html('title') === '**T**', $view->html('title'));
check('schema view: link localised', $view->html('copy') === '<a href="/fr/contact">K</a>', $view->html('copy'));
$rows = $view->list('rows');
check('object rows inherit the item schema', $rows[0]->html('copy') === '<strong>x</strong>' && $rows[0]->html('term') === 'A');
check('listHtml formats scalar items under the list profile',
    $view->listHtml('paras') === ['<a href="/fr/contact">K</a>', '*i*'], implode(' | ', $view->listHtml('paras')));
check('unknown field on schema view is plain', $view->html('nope') === '');

echo "BlockSchemaValidator\n";
$v = new BlockSchemaValidator();
$schema = [
    ['key' => 'title', 'label' => 'Titel', 'kind' => 'text', 'required' => true, 'maxLength' => 10],
    ['key' => 'link',  'label' => 'Link',  'kind' => 'url'],
    ['key' => 'rows',  'label' => 'Zeilen', 'kind' => 'list', 'min' => 1, 'max' => 2,
     'item' => [['key' => 'term', 'label' => 'Begriff', 'kind' => 'text', 'required' => true]]],
];
check('valid block → no errors', $v->errors(['title' => 'Hallo', 'link' => '/x', 'rows' => [['term' => 'A']]], $schema) === []);
$errors = $v->errors(['title' => '', 'link' => '//evil', 'rows' => []], $schema, 'Intro');
check('required, url, min reported with context', count($errors) === 3 && str_starts_with($errors[0], 'Intro: «Titel»'), implode(' | ', $errors));
foreach (['/\\evil', "/\t/evil", '/\\/evil', '/a b'] as $bad) {
    check('validator: url ' . json_encode($bad) . ' refused (CONTENT-LOCALPATH-001)',
        count($v->errors(['title' => 'Hallo', 'link' => $bad, 'rows' => [['term' => 'A']]], $schema)) === 1);
}
check('validator: /x?a=1&b=2, #top, https and mailto still pass', array_merge(...array_map(
    static fn(string $ok): array => $v->errors(['title' => 'Hallo', 'link' => $ok, 'rows' => [['term' => 'A']]], $schema),
    ['/x?a=1&b=2', '#top', 'https://example.com', 'mailto:a@b.ch']
)) === []);

echo "ImageRenderer (CONTENT-LOCALPATH-001)\n";
$img = new \Z77\Shared\Content\Renderer\ImageRenderer();
foreach (['//evil.example/a.jpg', '/\\evil.example/a.jpg', "/\t/evil.example/a.jpg"] as $bad) {
    check('image src ' . json_encode($bad) . ' → nothing rendered', $img->render(['src' => $bad, 'alt' => 'A'], $md) === '');
}
check('image src /media/a.jpg still renders', $img->render(['src' => '/media/a.jpg', 'alt' => 'A'], $md) === '<img src="/media/a.jpg" alt="A">');
$errors = $v->errors(['title' => 'Viel zu langer Titel', 'rows' => [['term' => 'A'], ['term' => ''], ['term' => 'C']]], $schema);
check('maxLength, max and row field reported', count($errors) === 3, implode(' | ', $errors));

// BLOCK-FAULT-001: the same refusals with their place — what the editor shows at the field.
echo "BlockSchemaValidator::faults — where a refusal stands\n";
$badBlock = ['title' => '', 'link' => '//evil', 'rows' => [['term' => 'A'], ['term' => '']]];
$faults   = $v->faults($badBlock, $schema);
check('a field, a field, the sub-field of the second row',
    array_map(static fn(array $f): array => [$f['field'], $f['row'] ?? null, $f['sub'] ?? null], $faults)
        === [['title', null, null], ['link', null, null], ['rows', 1, 'term']], json_encode($faults));
check('`message` stands at the field, `text` names it',
    $faults[0]['message'] === 'Darf nicht leer sein.' && $faults[0]['text'] === '«Titel» darf nicht leer sein.'
    && $faults[2]['message'] === 'Darf nicht leer sein.' && $faults[2]['text'] === '«Zeilen» Eintrag 2, «Begriff» darf nicht leer sein.', json_encode($faults, JSON_UNESCAPED_UNICODE));
check('errors() is the list of these texts with the context', $v->errors($badBlock, $schema, 'Intro') === array_map(static fn(array $f): string => 'Intro: ' . $f['text'], $faults));
$words = $v->faults(['words' => ['kurz', 'viel zu lang']], [['key' => 'words', 'label' => 'Wörter', 'kind' => 'list', 'item' => 'text', 'min' => 3, 'maxLength' => 5]]);
check('a scalar list: the list itself without a row, a row with its index',
    count($words) === 2 && !isset($words[0]['row']) && $words[1]['row'] === 1 && !isset($words[1]['sub'])
    && $words[1]['text'] === '«Wörter» Eintrag 2 ist zu lang (höchstens 5 Zeichen).', json_encode($words, JSON_UNESCAPED_UNICODE));
check('no fault → []', $v->faults(['title' => 'Hallo', 'rows' => [['term' => 'A']]], $schema) === []);
$asked = [
    [['kind' => 'text', 'required' => true], ''], [['kind' => 'textarea', 'required' => true], ''], [['kind' => 'url', 'required' => true], ''],
    [['kind' => 'select', 'required' => true, 'options' => ['' => '–', 'a' => 'A']], ''], [['kind' => 'multiselect', 'required' => true, 'options' => ['a' => 'A']], []],
    [['kind' => 'multiselect', 'min' => 2, 'options' => ['a' => 'A']], []], [['kind' => 'date', 'required' => true], ''], [['kind' => 'document', 'required' => true], ''],
    [['kind' => 'list', 'required' => true], []], [['kind' => 'list', 'min' => 1], []],
    [['kind' => 'bool', 'required' => true], false], [['kind' => 'text'], ''], [['kind' => 'text', 'min' => 1], ''], [['kind' => 'list', 'max' => 3], []], [['kind' => 'select', 'options' => []], ''],
];
check('isRequired() says exactly what the check does with an empty value, for every kind', array_filter($asked, static fn(array $case): bool
    => BlockSchemaValidator::isRequired($case[0]) !== ($v->errors(['f' => $case[1]], [['key' => 'f'] + $case[0]]) !== [])) === []);

echo "BlockSchemaValidator — select, multiselect, date (ADR-062 addendum 2026-12-04)\n";
$pick = [
    ['key' => 'pos',   'label' => 'Bild',   'kind' => 'select', 'options' => ['' => 'rechts', 'left' => 'links']],
    ['key' => 'level', 'label' => 'Ebene',  'kind' => 'select', 'options' => [1 => 'H1', 2 => 'H2']],
    ['key' => 'tone',  'label' => 'Ton',    'kind' => 'select', 'options' => ['a' => 'A'], 'required' => true],
    ['key' => 'tags',  'label' => 'Themen', 'kind' => 'multiselect', 'options' => ['x' => 'X', 'y' => 'Y', 3 => 'Drei'], 'max' => 2],
    ['key' => 'must',  'label' => 'Pflicht', 'kind' => 'multiselect', 'options' => ['x' => 'X'], 'required' => true],
    ['key' => 'from',  'label' => 'Ab',     'kind' => 'date'],
    ['key' => 'until', 'label' => 'Bis',    'kind' => 'date', 'required' => true],
];
$ok = ['pos' => 'left', 'level' => 2, 'tone' => 'a', 'tags' => ['y', '3'], 'must' => ['x'], 'from' => '', 'until' => '2028-02-29'];
check('valid select / multiselect / date → no errors', $v->errors($ok, $pick) === [], implode(' | ', $v->errors($ok, $pick)));
check('select: int option key matches its digit string, \'\' allowed when optional, missing value too',
    $v->errors(['level' => '1', 'pos' => ''] + $ok, $pick) === [] && $v->errors(array_diff_key($ok, ['pos' => 1, 'level' => 1]), $pick) === []);
$errors = $v->errors(['pos' => 'right', 'level' => '7', 'tone' => ''] + $ok, $pick);
check('select: a value outside the options is an error, required empty too',
    $errors === ['«Bild» ist keine gültige Auswahl.', '«Ebene» ist keine gültige Auswahl.', '«Ton» darf nicht leer sein.'], implode(' | ', $errors));
check('select: a non-scalar or bool value is no option',
    count($v->errors(['pos' => ['left']] + $ok, $pick)) === 1 && count($v->errors(['level' => true] + $ok, $pick)) === 1);
$errors = $v->errors(['tags' => ['x', 'z']] + $ok, $pick);
check('multiselect: a value outside the options', $errors === ['«Themen» enthält eine ungültige Auswahl.'], implode(' | ', $errors));
$errors = $v->errors(['tags' => ['x', 'y', '3'], 'must' => []] + $ok, $pick);
check('multiselect: max, and required = at least one',
    $errors === ['«Themen» erlaubt höchstens 2 Einträge.', '«Pflicht» darf nicht leer sein.'], implode(' | ', $errors));
$errors = $v->errors(['tags' => ['x', 'x']] + $ok, $pick);
check('multiselect: a value twice', $errors === ['«Themen» enthält eine Auswahl doppelt.'], implode(' | ', $errors));
check('multiselect: not a list (string, object) is no choice, missing optional is empty',
    count($v->errors(['tags' => 'x'] + $ok, $pick)) === 1 && count($v->errors(['tags' => ['a' => 'x']] + $ok, $pick)) === 1
    && $v->errors(array_diff_key($ok, ['tags' => 1]), $pick) === []);
check('multiselect: min bounds the count', $v->errors(['t' => ['x']], [['key' => 't', 'kind' => 'multiselect', 'options' => ['x' => 1, 'y' => 2], 'min' => 2]])
    === ['«t» braucht mindestens 2 Einträge.']);
$bad = static fn(string $d): array => $v->errors(['until' => $d] + $ok, $pick);
check('date: not a calendar day / not Y-m-d → error',
    $bad('2027-02-29') === ['«Bis» ist kein gültiges Datum (JJJJ-MM-TT).'] && $bad('2026-13-01') !== [] && $bad('5.12.2026') !== []
    && $bad('2026-12-5') !== [] && $bad(' 2026-12-05') !== [] && $bad('2026-12-05T10:00') !== []);
check('date: required empty, non-string', $bad('  ') === ['«Bis» darf nicht leer sein.'] && count($v->errors(['from' => 20261205] + $ok, $pick)) === 1);
check('date and multiselect as object-row fields', $v->errors(['rows' => [['d' => '2026-02-30', 'm' => ['q']]]], [
    ['key' => 'rows', 'kind' => 'list', 'item' => [['key' => 'd', 'kind' => 'date'], ['key' => 'm', 'kind' => 'multiselect', 'options' => ['p' => 'P']]]],
]) === ['«rows» Eintrag 1, «d» ist kein gültiges Datum (JJJJ-MM-TT).', '«rows» Eintrag 1, «m» enthält eine ungültige Auswahl.']);

echo "BlockSchemaValidator::normalize (ADR-062 addendum point 4)\n";
$schema = [
    ['key' => 'text',  'kind' => 'text'],
    ['key' => 'area',  'kind' => 'textarea', 'default' => 'Vorgabe'],
    ['key' => 'url',   'kind' => 'url'],
    ['key' => 'sel',   'kind' => 'select', 'options' => [1 => 'Eins', 2 => 'Zwei'], 'default' => 2],
    ['key' => 'day',   'kind' => 'date'],
    ['key' => 'on',    'kind' => 'bool'],
    ['key' => 'off',   'kind' => 'bool', 'default' => true],
    ['key' => 'doc',   'kind' => 'document'],
    ['key' => 'multi', 'kind' => 'multiselect', 'options' => [3 => 'Drei', 'x' => 'X']],
    ['key' => 'words', 'kind' => 'list', 'item' => 'text'],
    ['key' => 'docs',  'kind' => 'list', 'item' => 'document'],
    ['key' => 'rows',  'kind' => 'list', 'item' => [['key' => 'n', 'kind' => 'text'], ['key' => 'b', 'kind' => 'bool']]],
    ['kind' => 'text'],
];
$n = BlockSchemaValidator::normalize($schema, []);
check('normalize: every key gets its default or the kind\'s empty value, schema order, no keyless field',
    $n === ['text' => '', 'area' => 'Vorgabe', 'url' => '', 'sel' => '2', 'day' => '', 'on' => false, 'off' => true, 'doc' => null,
            'multi' => [], 'words' => [], 'docs' => [], 'rows' => []], var_export($n, true));
$n = BlockSchemaValidator::normalize($schema, [
    'text' => 5, 'area' => null, 'url' => ['x'], 'sel' => 1, 'day' => '2026-12-05', 'on' => '1', 'off' => false, 'doc' => '17',
    'multi' => ['x', 3], 'words' => ['a', 2, ['no']], 'docs' => ['4', 0, 'x', 9], 'rows' => [['n' => 'A', 'b' => 'on', 'extra' => 1], 'junk'],
    'type' => 'heading',
]);
check('normalize: strings, bool, int|null, lists — as the schema stores them; null = missing; other keys dropped',
    $n === ['text' => '5', 'area' => 'Vorgabe', 'url' => '', 'sel' => '1', 'day' => '2026-12-05', 'on' => true, 'off' => false, 'doc' => 17,
            'multi' => ['x', '3'], 'words' => ['a', '2'], 'docs' => [4, 9], 'rows' => [['n' => 'A', 'b' => true]]], var_export($n, true));
$n = BlockSchemaValidator::normalize($schema, ['on' => '0', 'doc' => 'abc', 'multi' => 'x', 'words' => 'a']);
check('normalize: «0» is false, a bad id null, a scalar where a list belongs []',
    $n['on'] === false && $n['doc'] === null && $n['multi'] === [] && $n['words'] === []);

echo "BlockSchemaValidator::normalizeBools (FW-13, the content save)\n";
$nb = BlockSchemaValidator::normalizeBools([
    ['type' => 't', 'key' => 'k', 'on' => 'on', 'off' => '0', 'text' => 'x',
     'rows' => [['n' => 'A', 'b' => 'on'], ['n' => 'B', 'b' => false], ['n' => 'C'], 'junk']],
    ['type' => 'unknown', 'on' => 'on'],
    ['type' => ['no string']],
], ['t' => [
    ['key' => 'on',   'kind' => 'bool'],
    ['key' => 'off',  'kind' => 'bool'],
    ['key' => 'miss', 'kind' => 'bool'],
    ['key' => 'text', 'kind' => 'text'],
    ['key' => 'rows', 'kind' => 'list', 'item' => [['key' => 'n', 'kind' => 'text'], ['key' => 'b', 'kind' => 'bool']]],
]]);
check('normalizeBools: bools top level and in object rows become bools; other keys, a missing key, a block without schema stay',
    $nb === [
        ['type' => 't', 'key' => 'k', 'on' => true, 'off' => false, 'text' => 'x',
         'rows' => [['n' => 'A', 'b' => true], ['n' => 'B', 'b' => false], ['n' => 'C'], 'junk']],
        ['type' => 'unknown', 'on' => 'on'],
        ['type' => ['no string']],
    ], var_export($nb, true));

echo "Blueprint\n";
$bp = new Blueprint('faq', [
    ['key' => 'intro', 'type' => 'intro', 'label' => 'Einleitung'],
    ['key' => 'rows',  'type' => 'faqTable'],
]);
$schemas = ['intro' => [['key' => 'title', 'kind' => 'text', 'default' => 'Neu'], ['key' => 'items', 'kind' => 'list']], 'faqTable' => []];
$stored = [
    ['type' => 'faqTable', 'key' => 'rows', 'rows' => ['a']],
    ['type' => 'text', 'content' => 'orphan without key'],
    ['type' => 'hero', 'key' => 'intro', 'title' => 'wrong type for slot'],
];
$rows = $bp->arrange($stored, $schemas);
check('arrange: slot order, fresh block for a mismatched slot',
    $rows[0]['slot']['key'] === 'intro' && $rows[0]['block'] === ['type' => 'intro', 'key' => 'intro', 'title' => 'Neu', 'items' => []]
    && $rows[1]['block']['rows'] === ['a']);
check('arrange: orphans last, kept verbatim', count($rows) === 4 && $rows[2]['slot'] === null && $rows[3]['block']['type'] === 'hero');

$posted = [
    ['type' => 'hero', 'key' => 'intro', 'title' => 'Posted'],
    ['type' => 'script', 'key' => 'evil'],
];
$saved = $bp->enforce($posted, $stored, $schemas);
check('enforce: type forced from slot', $saved[0] === ['type' => 'intro', 'key' => 'intro', 'title' => 'Posted']);
check('enforce: slot missing in post keeps the stored block', $saved[1]['rows'] === ['a']);
check('enforce: posted extra block ignored, stored orphans kept',
    count($saved) === 4 && !in_array('script', array_column($saved, 'type'), true));
check('enforce: labels default to the key', $bp->slot('rows')['label'] === 'rows');

try {
    new Blueprint('x', [['key' => 'a', 'type' => 't'], ['key' => 'a', 'type' => 't']]);
    check('duplicate slot key throws', false);
} catch (InvalidArgumentException) {
    check('duplicate slot key throws', true);
}

echo "Blueprint::enforceSlot (page editor, ADR-045 §4)\n";
$bp3 = new Blueprint('faq', [
    ['key' => 'intro', 'type' => 'intro'],
    ['key' => 'rows',  'type' => 'faqTable'],
    ['key' => 'cta',   'type' => 'cta'],
]);
$stored3 = [
    ['type' => 'intro', 'key' => 'intro', 'title' => 'Alt'],
    ['type' => 'faqTable', 'key' => 'rows', 'rows' => ['a']],
    ['type' => 'cta', 'key' => 'cta', 'label' => 'Stored'],
    ['type' => 'text', 'content' => 'orphan'],
];
// A crafted body: the edited slot plus changed OTHER slots, an extra block and
// a changed orphan — only the edited slot may reach the saved blocks.
$posted3 = [
    ['type' => 'cta', 'key' => 'cta', 'label' => 'HACK'],
    ['type' => 'faqTable', 'key' => 'rows', 'rows' => ['HACK']],
    ['type' => 'script', 'key' => 'intro', 'title' => 'Neu'],
    ['type' => 'script', 'key' => 'evil'],
    ['type' => 'text', 'content' => 'orphan changed'],
];
$saved3 = $bp3->enforceSlot('intro', $posted3, $stored3, []);
check('enforceSlot: the edited slot from the post, type from the slot',
    $saved3[0] === ['type' => 'intro', 'key' => 'intro', 'title' => 'Neu'], json_encode($saved3[0]));
check('enforceSlot: other slots from the store, whatever the post says',
    $saved3[1] === $stored3[1] && $saved3[2] === $stored3[2]);
check('enforceSlot: orphans from the store, no extra block',
    count($saved3) === 4 && $saved3[3] === $stored3[3]);
$saved3 = $bp3->enforceSlot('cta', [], $stored3, []);
check('enforceSlot: slot missing in the post keeps the stored block', $saved3 === $stored3);
try {
    $bp3->enforceSlot('nope', $posted3, $stored3, []);
    check('enforceSlot: unknown slot throws', false);
} catch (InvalidArgumentException) {
    check('enforceSlot: unknown slot throws', true);
}

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
