<?php

/**
 * The «Verweis» field of a navigation entry (CLI, real stack in PHP's built-in server) —
 * navigation.md NAV-REF-PICK-001 (owner 2026-12-18: «ein neuer Navigationseintrag mit Verweis
 * braucht eine suchmöglichkeit innerhalb des verweis»). The field was a plain <select> of every
 * target («#id · Name (url)»); it is now the shared tree picker as a FORM FIELD
 * (`Z77\Shared` `partials/treePicker` with `name`): the whole menu with its path, searchable over
 * all levels; the value still travels in a <select name="ref"> (the control without JavaScript).
 * What is load-bearing:
 *
 *   A. the dialog renders the field: the picker root with the field marker, the <details> hidden
 *      until the script shows it, the select `ref` with «– kein Verweis» first and EXACTLY the
 *      targets of before as options (non-ref entries with an address, not the entry itself),
 *      each named by its path; the JSON island carries the menu as nodes — view area › slot ›
 *      entries — the groups (area, slot, a menu without an address, the entry itself) not
 *      choosable, ref entries left out, no links; names escaped in the options and the island;
 *   B. an existing ref entry: its target is selected, the field shows the shortened path, the
 *      full path as its title;
 *   C. the server, unchanged: a chosen id is saved as `ref`, «– kein Verweis» ('') clears it,
 *      an unknown id and a ref to a ref are refused with the validator's message and nothing is
 *      written;
 *   D. «Navigations-Ziel» of an URL alias is the same field (2026-12-20): the options are the targets of
 *      before, the id is saved and refused as before.
 *
 * The behaviour in the browser (search, keys, the choice in the select): tests/core-js.mjs (T)
 * and tests/core-js-windows-browser.mjs (12).
 *
 * Run: php tests/navigation-ref-field.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "navigation-ref-field: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

$root = str_replace('\\', '/', dirname(__DIR__));
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-navigation-ref-field-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
register_shutdown_function(static function () use ($base): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($base);
});

$site = $base . '/site';
$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $root, [['id' => 1, 'username' => 'max', 'email' => 'max.muster@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0]]);

// On top of the seed: a menu without an address with two levels below it, a name that must be
// escaped, a ref entry, and a root under a slot nobody registers (legacy data).
$navFile = $site . '/data/framework/routing/navigation.json';
$entry   = static fn(int $id, string $name, string $slot, ?int $parent, int $sort, string $action = ''): array => [
    'id' => $id, 'key' => null, 'name' => $name, 'module' => $action === '' ? '' : 'frontend', 'group' => $action === '' ? '' : 'main',
    'controller' => $action === '' ? '' : 'index', 'action' => $action, 'slot' => $slot, 'ref' => null, 'active' => true, 'param' => '',
    'sort_key' => $sort, 'parent_id' => $parent,
];
$rows   = json_decode((string) file_get_contents($navFile), true);
$rows[] = $entry(40, 'Angebot', 'frontend-main', null, 9);
$rows[] = $entry(41, 'Kurse', '', 40, 0, 'kurse');
$rows[] = $entry(42, 'Yoga', '', 41, 0, 'yoga');
$rows[] = $entry(43, 'Lager & «Keller» <b>', '', 40, 1, 'lager');
$rows[] = ['id' => 44, 'key' => null, 'name' => 'Zum Yoga', 'module' => '', 'group' => '', 'controller' => '', 'action' => '',
    'slot' => '', 'ref' => 42, 'active' => true, 'param' => '', 'sort_key' => 5, 'parent_id' => 3];
$rows[] = $entry(45, 'Altlast', 'gibt-es-nicht', null, 0, 'altlast');
file_put_contents($navFile, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$stored = static function (int $id) use ($navFile): ?array {
    foreach (json_decode((string) file_get_contents($navFile), true) as $row) {
        if ($row['id'] === $id) { return $row; }
    }
    return null;
};
// The targets of before (NavigationController::edit()): not the entry, not a ref, an address.
$targetsFor = static function (?int $self) use ($navFile): array {
    $ids = [];
    foreach (json_decode((string) file_get_contents($navFile), true) as $row) {
        if ($row['id'] !== $self && $row['ref'] === null && $row['module'] !== '') { $ids[] = (string) $row['id']; }
    }
    sort($ids);
    return $ids;
};

$port = realFlowServer($site, $base . '/sessions', $base . '/server.log');
$b    = new RealFlowBrowser($port);
$r    = $b->go('/backend/system/login/login', ['csrf_token' => $b->pageToken('/login'), 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
check('signed in', in_array($r[0], [302, 303], true), (string) $r[0]);
$token = $b->pageToken('/backend/system/dashboard/overview');

// The HTML of a fetch answer (the envelope's `html`, or the body itself).
$html = static function (array $res): string {
    $json = json_decode($res[2], true);
    return is_array($json) ? (string) ($json['html'] ?? $json['data']['html'] ?? $res[2]) : $res[2];
};
$options = static function (string $h): array {
    preg_match('#<select class="be-tree-picker__select" name="ref"[^>]*>(.*?)</select>#s', $h, $m);
    preg_match_all('#<option value="([^"]*)"( selected)?>([^<]*)</option>#', $m[1] ?? '', $o, PREG_SET_ORDER);
    return array_map(static fn(array $x): array => ['value' => $x[1], 'selected' => $x[2] !== '', 'text' => html_entity_decode($x[3], ENT_QUOTES, 'UTF-8')], $o);
};
$island = static function (string $h): ?array {
    if (!preg_match('#id="navigation-ref"[^>]*>.*?<script type="application/json" data-tree-picker-data>(.*?)</script>#s', $h, $m)) { return null; }
    return json_decode($m[1], true);
};

echo "A. The field in the dialog «Neues Kind in …»\n";
$res = $b->fetchGet('/backend/content/navigation/add?parent=3');
$h   = $html($res);
check('A1 the dialog answers', $res[0] === 200 && str_contains($h, 'Neues Kind in «Home»'), $res[0] . ' ' . substr(strip_tags($h), 0, 200));
check('A2 the shared tree picker as a form field: root with the field marker, the <details> hidden until the script shows it, the × hidden, the select `ref` — no bare select any more',
    str_contains($h, '<div class="be-tree-picker be-tree-picker--field" id="navigation-ref" data-tree-picker data-tree-picker-field>')
    && str_contains($h, '<details class="be-tree-picker__details" hidden>')
    && preg_match('#<button type="button" class="be-tree-picker__clear" data-tree-picker-clear [^>]*hidden>×</button>#', $h) === 1
    && str_contains($h, '<select class="be-tree-picker__select" name="ref" aria-label="Verweis" data-tree-picker-select>')
    && !str_contains($h, '<select name="ref">'));
$opts = $options($h);
check('A3 «– kein Verweis» is the first option, the empty value, chosen for a new entry',
    ($opts[0] ?? null) === ['value' => '', 'selected' => true, 'text' => '– kein Verweis'], json_encode($opts[0] ?? null, JSON_UNESCAPED_UNICODE));
$values = array_values(array_filter(array_column($opts, 'value'), static fn($v) => $v !== ''));
sort($values);
check('A4 the options are EXACTLY the targets of before (an address, not a ref) — no menu without an address, no ref entry',
    $values === $targetsFor(null), implode(',', $values) . ' vs ' . implode(',', $targetsFor(null)));
$byValue = array_column($opts, 'text', 'value');
check('A5 an option names its target by the path and the address (the select without JavaScript)',
    ($byValue['42'] ?? '') === 'Frontend › Hauptnavigation › Angebot › Kurse › Yoga (/frontend/main/index/yoga)'
    && ($byValue['8'] ?? '') === 'Backend › Login (/backend/system/login/login)', ($byValue['42'] ?? '-') . ' | ' . ($byValue['8'] ?? '-'));
check('A6 a name is escaped in the option (no markup from data)',
    str_contains($h, 'Angebot › Lager &amp; «Keller» &lt;b&gt; (/frontend/main/index/lager)</option>') && !str_contains($h, '<b>'));
$data  = $island($h);
$nodes = array_column($data['nodes'] ?? [], null, 'id');
check('A7 the data island: no value, «all» is «– kein Verweis» without a link, the texts of the field',
    is_array($data) && $data['value'] === null && $data['all'] === ['label' => '– kein Verweis'] && ($data['text']['search'] ?? '') === 'Eintrag suchen …');
check('A8 the groups: the view areas, the slots of an area with more than one (Frontend: main, meta, route), a menu without an address — in the path, not choosable',
    ($nodes['area:backend'] ?? null) === ['id' => 'area:backend', 'parent' => null, 'name' => 'Backend', 'pick' => false]
    && ($nodes['slot:frontend-main'] ?? null) === ['id' => 'slot:frontend-main', 'parent' => 'area:frontend', 'name' => 'Hauptnavigation', 'pick' => false]
    && ($nodes['slot:frontend-meta']['name'] ?? '') === 'Fusszeile'
    && ($nodes[40] ?? null) === ['id' => 40, 'parent' => 'slot:frontend-main', 'name' => 'Angebot', 'pick' => false],
    json_encode([$nodes['area:backend'] ?? null, $nodes['slot:frontend-main'] ?? null, $nodes[40] ?? null], JSON_UNESCAPED_UNICODE));
check('A8b an area with ONE slot in use has no slot level (the backend\'s Login hangs under «Backend»)',
    ($nodes[8]['parent'] ?? '') === 'area:backend' && !isset($nodes['slot:backend-auth']) && !isset($nodes['slot:backend-main']));
check('A9 a target: its parent and its address as the note, choosable, no link (a field sets a value)',
    ($nodes[42] ?? null) === ['id' => 42, 'parent' => 41, 'name' => 'Yoga', 'note' => '/frontend/main/index/yoga']
    && !str_contains(json_encode($data), '"href"'), json_encode($nodes[42] ?? null, JSON_UNESCAPED_UNICODE));
check('A10 a ref entry is no node; a root under an unknown slot hangs under «Ohne Bereich» and stays choosable',
    !isset($nodes[44]) && ($nodes['area:-']['name'] ?? '') === 'Ohne Bereich' && ($nodes[45]['parent'] ?? '') === 'area:-' && !isset($nodes[45]['pick']));
check('A11 the choosable nodes are exactly the options', (static function () use ($nodes, $values): bool {
    $pick = array_map('strval', array_keys(array_filter($nodes, static fn(array $n) => ($n['pick'] ?? true) !== false)));
    sort($pick);
    return $pick === $values;
})());
check('A12 the island escapes markup (\\u003C, never a raw tag inside the script)',
    preg_match('#data-tree-picker-data>[^<]*Lager \\\\u0026 «Keller» \\\\u003Cb\\\\u003E#u', $h) === 1);
check('A13 the routing toggle still finds its select (navigation/edit.js reads select[name="ref"])',
    str_contains((string) file_get_contents($root . '/packages/module-backend/res/assets/js/navigation/edit.js'), "scope.querySelector('select[name=\"ref\"]')"));

echo "B. An existing ref entry\n";
$res = $b->fetchGet('/backend/content/navigation/edit?id=44');
$h   = $html($res);
$opts = $options($h);
$chosen = array_values(array_filter($opts, static fn(array $o) => $o['selected']));
check('B1 its target is the chosen option', count($chosen) === 1 && $chosen[0]['value'] === '42', json_encode($chosen, JSON_UNESCAPED_UNICODE));
check('B2 the field shows the shortened path, the full path as its title',
    str_contains($h, '<summary class="be-tree-picker__field" title="Frontend › Hauptnavigation › Angebot › Kurse › Yoga" id="navigation-ref-field">')
    && str_contains($h, '<span class="be-tree-picker__value"><span class="be-tree-picker__up">Frontend › … › </span>Yoga</span>'));
check('B3 the island names the value', ($island($h)['value'] ?? null) === 42);
$res = $b->fetchGet('/backend/content/navigation/edit?id=41');
$h   = $html($res);
$self = array_column($island($h)['nodes'] ?? [], null, 'id')[41] ?? null;
check('B4 the entry itself stays in the path (its children hang there) but is no option',
    ($self['pick'] ?? true) === false && !in_array('41', array_column($options($h), 'value'), true) && in_array('42', array_column($options($h), 'value'), true));

echo "C. The server, unchanged\n";
$res = $b->fetchPost('/backend/content/navigation/add?parent=3', ['name' => 'Zu den Kursen', 'parent_id' => 3, 'slot' => '', 'ref' => '41', 'active' => true,
    'module' => '', 'group' => '', 'controller' => '', 'action' => '', 'param' => ''], $token);
$new = null;
foreach (json_decode((string) file_get_contents($navFile), true) as $row) {
    if ($row['name'] === 'Zu den Kursen') { $new = $row; }
}
check('C1 a chosen target is saved as `ref`', ($new['ref'] ?? null) === 41 && ($new['parent_id'] ?? null) === 3, $res[0] . ' ' . substr($res[2], 0, 300));

$editBody = static function (int $id, string $ref) use ($b, $html, $stored): array {
    $form = $html($b->fetchGet('/backend/content/navigation/edit?id=' . $id));
    preg_match('#name="entity_csrf" value="([^"]+)"#', $form, $c);
    preg_match('#name="entity_hash" value="([^"]+)"#', $form, $hh);
    $row = $stored($id);
    return ['entity_csrf' => $c[1] ?? '', 'entity_hash' => $hh[1] ?? '', 'name' => $row['name'], 'slot' => '', 'ref' => $ref, 'active' => true,
        'module' => '', 'group' => '', 'controller' => '', 'action' => '', 'param' => ''];
};
$before = (string) file_get_contents($navFile);
$res = $b->fetchPost('/backend/content/navigation/edit?id=44', $editBody(44, '9999'), $token);
check('C2 an unknown id is refused with the validator\'s message, nothing written',
    str_contains($html($res), 'Ziel-Eintrag #9999 existiert nicht.') && (string) file_get_contents($navFile) === $before, $res[0] . ' ' . substr(strip_tags($html($res)), 0, 300));
$res = $b->fetchPost('/backend/content/navigation/edit?id=44', $editBody(44, (string) ($new['id'] ?? 0)), $token);
check('C3 a ref to a ref (not offered, but posted) is refused, nothing written',
    str_contains($html($res), 'ist selbst ein Verweis') && (string) file_get_contents($navFile) === $before, substr(strip_tags($html($res)), 0, 300));
check('C4 …the refused form keeps the posted choice out of the field (no option for it): «– kein Verweis» shows',
    str_contains($html($res), '<span class="be-tree-picker__value">– kein Verweis</span>'));
$res = $b->fetchPost('/backend/content/navigation/edit?id=44', $editBody(44, '43'), $token);
check('C5 another target is saved', ($stored(44)['ref'] ?? null) === 43, $res[0] . ' ' . substr($res[2], 0, 300));
$res = $b->fetchPost('/backend/content/navigation/edit?id=44', $editBody(44, ''), $token);
check('C6 «– kein Verweis» clears the ref', array_key_exists('ref', (array) $stored(44)) && $stored(44)['ref'] === null, $res[0] . ' ' . substr($res[2], 0, 300));

echo "D. «Navigations-Ziel» of an URL alias: the same field (2026-12-20)\n";
$aliasFile = $site . '/data/framework/routing/navigation_aliases.json';
$aliases   = static fn(): array => json_decode((string) file_get_contents($aliasFile), true);
$res   = $b->fetchGet('/backend/content/navigation-alias/add');
$h     = $html($res);
$aOpts = static function (string $h): array {
    preg_match('#<select class="be-tree-picker__select" name="navigation_id"[^>]*>(.*?)</select>#s', $h, $m);
    preg_match_all('#<option value="([^"]*)"( selected)?>([^<]*)</option>#', $m[1] ?? '', $o, PREG_SET_ORDER);
    return array_map(static fn(array $x): array => ['value' => $x[1], 'selected' => $x[2] !== '', 'text' => html_entity_decode($x[3], ENT_QUOTES, 'UTF-8')], $o);
};
$opts   = $aOpts($h);
$values = array_values(array_filter(array_column($opts, 'value'), static fn($v) => $v !== ''));
sort($values);
check('D1 the shared tree picker, its <label for> on the select `navigation_id`; «– wählen –» = \'\' first and chosen; no × (a target is required)',
    $res[0] === 200 && str_contains($h, '<label for="alias-navigation_id">Navigations-Ziel</label>') && str_contains($h, 'name="navigation_id" id="alias-navigation_id" aria-label="Navigations-Ziel" data-tree-picker-select>')
    && ($opts[0] ?? null) === ['value' => '', 'selected' => true, 'text' => '– wählen –'] && !str_contains($h, 'data-tree-picker-clear'), $res[0] . ' ' . substr(strip_tags($h), 0, 200));
check('D2 the options are EXACTLY the targets of before (an address, not a ref), named by path and address',
    $values === $targetsFor(null) && in_array('Frontend › Hauptnavigation › Angebot › Kurse › Yoga (/frontend/main/index/yoga)', array_column($opts, 'text'), true), implode(',', $values) . ' vs ' . implode(',', $targetsFor(null)));
$before = $aliases();
$res = $b->fetchPost('/backend/content/navigation-alias/add', ['active' => true, 'navigation_id' => '', 'path' => '/yoga', 'is_canonical' => false, 'accepts_slugs' => false], $token);
check('D3 without a target: refused with the message of before, the field marked invalid, nothing written',
    str_contains($html($res), 'Ein Alias braucht ein Navigations-Ziel.') && str_contains($html($res), 'aria-label="Navigations-Ziel" aria-invalid="true" data-tree-picker-select>') && $aliases() === $before, substr(strip_tags($html($res)), 0, 300));
$res = $b->fetchPost('/backend/content/navigation-alias/add', ['active' => true, 'navigation_id' => '42', 'path' => '/yoga', 'is_canonical' => false, 'accepts_slugs' => false], $token);
$new = array_values(array_filter($aliases(), static fn(array $a): bool => $a['path'] === '/yoga'))[0] ?? [];
check('D4 a chosen target is saved as `navigation_id`', ($new['navigation_id'] ?? null) === 42, $res[0] . ' ' . substr($res[2], 0, 300));
$h = $html($b->fetchGet('/backend/content/navigation-alias/edit?id=' . (int) ($new['id'] ?? 0)));
check('D5 … and shown again: the option chosen, the field with the shortened path',
    array_column(array_filter($aOpts($h), static fn(array $o): bool => $o['selected']), 'value') === ['42'] && str_contains($h, '<span class="be-tree-picker__up">Frontend › … › </span>Yoga</span>'));

$log = (string) @file_get_contents($site . '/logs/php-error.log') . (string) @file_get_contents($base . '/server.log');
check('no PHP fatal or warning in the logs', !preg_match('/PHP (Fatal|Warning)/', $log), (string) (preg_match('/.*PHP (Fatal|Warning).*/', $log, $m) ? $m[0] : ''));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
