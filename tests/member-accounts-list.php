<?php

/**
 * Service › Member-Konten as a standard list (CLI, real stack in PHP's built-in server) — member.md
 * «backend screen «Member-Konten»», listing.md.
 *
 * What is load-bearing here:
 *
 *   - the list: the operator's queue at rest, a search and a sort on every column of what the row
 *     shows, 50 per page, the count, the ⋮ / the single icon / the empty cell by the account's state;
 *   - THE PROMISE TO PROJECTS (C, D): a mount written before the list became a standard list keeps
 *     working without a change — `memberListRows()` / `Title` / `Empty` / `Base` / `memberRowNotes()`
 *     overridden, the same without `memberListBase()`, a mount with a `listAction()` of its own that
 *     hands over `accounts` only, roles named per action, and a project's own copy of the OLD
 *     template, which must still see every account;
 *   - the actions and their guards are the ones from before.
 *
 * What it cannot prove: how it looks, and the ⋮ opening in a browser (core.js, `core-js`).
 *
 * Run: php tests/member-accounts-list.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "member-accounts-list: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';
require_once __DIR__ . '/../packages/module-member/src/Entities/MemberAccount.php';
require_once __DIR__ . '/../packages/module-member/src/Ui/MemberAccountListing.php';

use Z77\Module\Member\Entities\MemberAccount;
use Z77\Module\Member\Ui\MemberAccountListing;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   {$label}\n";
    } else {
        $fail++;
        echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n";
    }
}

// ── the accounts: 70, the queue's three states, one with 2FA ─────────────────
$row = static fn(string $id, string $email, string $state, string $created, array $more = []): array => $more + [
    'id' => $id, 'email' => $email, 'state' => $state, 'created_at' => $created, 'first_name' => null, 'last_name' => null, 'company' => null,
    'confirmed_at' => $state === 'registered' ? null : $created, 'roles' => $state === 'active' ? ['customer'] : [],
];
$data = [
    $row('m-open', 'olga@example.ch', 'confirmed', '2026-12-03T10:00:00+01:00', ['first_name' => 'Olga', 'last_name' => 'Über', 'company' => 'Muster & Söhne', 'origin' => 'demo']),
    $row('m-invited', 'ivo@example.ch', 'confirmed', '2026-12-01T10:00:00+01:00', ['first_name' => 'Ivo', 'last_name' => 'Gast']),
    $row('m-new', 'nina@example.ch', 'registered', '2026-12-04T10:00:00+01:00', ['first_name' => 'Nina']),
    $row('m-totp', 'toni@example.ch', 'active', '2026-11-30T10:00:00+01:00', ['first_name' => '<b>Toni</b>', 'totp_secret' => 'x', 'totp_activated_at' => '2026-12-01T10:00:00+01:00']),
];
for ($i = 1; $i <= 66; $i++) {
    $data[] = $row('m-a' . $i, sprintf('aktiv%02d@example.ch', $i), 'active', '2026-10-' . sprintf('%02d', 1 + $i % 28) . 'T10:00:00+02:00', ['company' => 'Firma ' . $i]);
}

// ── A. the list class alone ──────────────────────────────────────────────────
echo "A. The list: what it shows, searches and sorts\n";
$accounts = array_map(static function (array $r): MemberAccount {
    $account = new MemberAccount($r);
    (new ReflectionProperty(MemberAccount::class, 'id'))->setValue($account, $r['id']);   // no setter: the store assigns it

    return $account;
}, $data);
$queue    = MemberAccountListing::queue($accounts);
$ids      = static fn(array $rows): string => implode(' ', array_map(static fn(MemberAccount $a): string => substr((string) $a->getId(), 2), $rows));
$asked    = 0;
$member   = static function (MemberAccount $a) use (&$asked): array {
    $asked++;

    return match ($a->getId()) {
        'm-invited' => [['ref' => 'p1', 'label' => 'Muster AG', 'usable' => false, 'note' => 'eingeladen von Rita']],
        'm-totp'    => [['ref' => 'p1', 'label' => 'Muster AG', 'usable' => true, 'note' => ''], ['ref' => 'p2', 'label' => 'Beispiel GmbH', 'usable' => true, 'note' => '']],
        default     => [],
    };
};
$notes = ['m-new' => 'mit Zeichnung'];
$extra = ['f_created', 'f_confirmed', 'f_tenant'];
$def   = MemberAccountListing::definition(true)->withHidden([], $extra);   // with the columns off by default ticked
$find  = static fn(array $query): string => $ids(MemberAccountListing::apply($queue, $def->read($query), $member, $notes));
check('A1 at rest the operator\'s queue: confirmed, registered, active — inside a state the oldest first; «Status» turned round is the queue backwards',
    str_starts_with($find([]), 'invited open new a28 a56 ') && $find([]) === $ids($queue) && $find(['dir' => 'desc']) === $ids(array_reverse($queue)), substr($find([]), 0, 60));
check('A2 … and it asks the project for no membership: only «Mandant» and «Freischaltung» need them', $asked === 0, (string) $asked);
check('A3 every column searches what the row shows: a part of the text, case-insensitive (umlauts too); dates by day, month, year; two searches narrow together; an unreadable date does not narrow',
    $find(['f_email' => 'OLGA']) === 'open' && $find(['f_name' => 'über']) === 'open' && $find(['f_company' => 'söhne']) === 'open' && $find(['f_state' => 'wartet']) === 'invited open'
    && $find(['f_tenant' => 'beispiel']) === 'totp' && $find(['f_activation' => 'erzeugt']) === 'open' && $find(['f_activation' => 'rita']) === 'invited' && $find(['f_activation' => 'demo']) === 'open'
    && $find(['f_note' => 'zeich']) === 'new' && $find(['f_created' => '04.12.2026']) === 'new' && $find(['f_created' => '12.2026']) === 'invited open new' && $find(['f_confirmed' => '12.2026']) === 'invited open'
    && $find(['f_state' => 'wartet', 'f_tenant' => 'muster']) === 'invited' && $find(['f_created' => 'gestern']) === $ids($queue) && $find(['f_email' => 'niemand']) === '');
check('A4 every column sorts, both ways; ties keep the queue\'s order',
    str_starts_with($find(['sort' => 'created']), 'new open invited totp ') && str_ends_with($find(['sort' => 'created', 'dir' => 'asc']), ' totp invited open new')
    && str_ends_with($find(['sort' => 'email']), ' invited new open totp') && str_starts_with($find(['sort' => 'tenant', 'dir' => 'desc']), 'totp invited open new ') && str_starts_with($find(['sort' => 'note', 'dir' => 'desc']), 'new invited open ')
    && array_diff(array_filter(array_map(static fn($c) => $c->sort, $def->declared())), $def->sorts()) === []);
$by = array_column(array_map(static fn(MemberAccount $a): array => [$a->getId(), implode(' ', array_column(MemberAccountListing::actions($a), 'path'))], $accounts), 1, 0);
check('A5 the actions by state: waiting «Freischalten» and «Ablehnen», unconfirmed «Ablehnen», active none but the 2FA reset where 2FA is set up',
    $by['m-open'] === 'confirm-activate confirm-reject' && $by['m-new'] === 'confirm-reject' && $by['m-totp'] === 'confirm-totp-reset' && $by['m-a1'] === '', json_encode(array_slice($by, 0, 5)));

$plain = MemberAccountListing::definition();
$drop  = static fn(?string $priority): array => array_values(array_map(static fn($c): string => $c->label, array_filter($plain->columns(), static fn($c): bool => !$c->isSlot() && $c->priority === $priority)));
check('A6 who approves must see WHO it is: the default set is E-Mail, Name, Firma, Freischaltung, Status; by width Firma leaves first, then Name, the others stay; Registriert, Bestätigt and Mandant wait in «Spalten», not searched while hidden',
    $drop('3') === ['Firma'] && $drop('2') === ['Name'] && $drop(null) === ['E-Mail', 'Freischaltung', 'Status'] && array_filter($extra, $plain->shows(...)) === [] && $plain->read(['f_tenant' => 'x'])->parsed('f_tenant') === null);

// ── the site: the framework's mount, and three mounts of a project ───────────
$root = dirname(__DIR__);
$base = sys_get_temp_dir() . '/z77-member-list-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
register_shutdown_function(static function () use ($base): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($base);
});
$site = str_replace('\\', '/', $base) . '/site';
$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $root, [
    ['id' => 1, 'username' => 'max', 'name' => 'Max Muster', 'email' => 'max.muster@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0],
    ['id' => 2, 'username' => 'eva', 'name' => 'Eva Muster', 'email' => 'eva.muster@example.ch', 'password_hash' => $hash, 'roles' => ['editor'], 'sort_key' => 1],
]);
realFlowAddMember($site, $root, ['membershipHook' => 'ListMembershipHook'], strtr(<<<'PHP'
final class ListMembershipHook
{
    public function __invoke($account): array
    {
        file_put_contents('SITE/hook.log', $account->getId() . "\n", FILE_APPEND);
        return $account->getId() === 'm-invited' ? [['ref' => 'p1', 'label' => 'Muster AG', 'usable' => false, 'note' => 'eingeladen von Rita']] : [];
    }
}
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Backend\\';
    if (str_starts_with($class, $prefix) && is_file($file = 'SITE/project-backend/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php')) { require $file; }
}, prepend: true);
PHP, ['SITE' => $site]));

// The project's side, exactly as it was written for the list before 2026-12-20.
$put = static function (string $rel, string $content) use ($site): void {
    if (!is_dir(dirname($site . '/' . $rel))) {
        mkdir(dirname($site . '/' . $rel), 0777, true);
    }
    file_put_contents($site . '/' . $rel, $content);
};
$mount = static function (string $name, string $body) use ($put): void {
    $put("project-backend/src/Ui/Controllers/Service/{$name}Controller.php", "<?php\nnamespace Z77\\Module\\Backend\\Ui\\Controllers\\Service;\n"
        . "class {$name}Controller extends \\Z77\\Module\\Backend\\Ui\\Controllers\\BackendAbstractController\n{\n    use \\Z77\\Module\\Member\\Ui\\AccountsControllerTrait;\n{$body}\n}\n");
    $put('project-backend/src/Ui/Config/Service/' . lcfirst($name) . 'ControllerConfig.inc.php', "<?php\nreturn \\Z77\\Module\\Member\\Ui\\AccountsLayout::config();\n");
};
$mount('MemberInvites', <<<'PHP'
    protected function memberListRows(): array
    {
        return array_filter($this->memberAccounts()->all(), static fn($a) => !$a->isActive());
    }
    protected function memberListTitle(): string { return 'Einladungen & Anfragen'; }
    protected function memberListEmpty(): string { return 'Keine Einladung offen.'; }
    protected function memberListBase(): string { return '/backend/service/member-invites'; }
    protected function memberRowNotes(array $rows): array
    {
        $notes = [];
        foreach ($rows as $account) {
            $notes[(string) $account->getId()] = $account->getId() === 'm-new' ? 'mit <i>Zeichnung</i>' : '';
        }
        return $notes;
    }
PHP);
$mount('MemberActive', '    protected function memberListRows(): array { return array_values(array_filter($this->memberAccounts()->all(), static fn($a) => $a->isActive())); }');
$mount('MemberOwn', "    protected function listAction(): \\Z77\\Core\\Http\\Response\\HtmlResponse { return \$this->html(['accounts' => array_values(array_reverse(\$this->memberAccounts()->all()))]); }");
$put('project-backend/src/App/Config/backendConfig.inc.php', "<?php\n\$config = require " . var_export(str_replace('\\', '/', $root) . '/packages/module-backend/src/App/Config/backendConfig.inc.php', true) . ";\n"
    . "\$config['controllers']['service']['MemberInvitesController'] = ['actions' => ['listAction' => 'editor', 'confirmActivateAction' => 'editor', 'activateAction' => 'editor']];\nreturn \$config;\n");
$finder = $site . '/config/fileFinder.inc.php';
file_put_contents($finder, str_replace("=> \$entry('module-backend'),", "=> array_merge_recursive(['sourcePaths' => ['{$site}/project-backend']], \$entry('module-backend')),", (string) file_get_contents($finder)));
$accountsFile = $site . '/data/framework/member/accounts.json';
$store = static fn(array $rows) => file_put_contents($accountsFile, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$store($data);

$port  = realFlowServer($site, $base . '/sessions', $base . '/server.log');
$login = static function (string $user) use (&$port): RealFlowBrowser {
    $b = new RealFlowBrowser($port);
    $b->go('/backend/system/login/login', ['csrf_token' => $b->pageToken('/login'), 'username' => $user, 'password' => 'Passwort-Sehr-Lang-1']);

    return $b;
};
$admin = $login('max');
/** The list part of an answer, its account ids in order, and one row. */
$shown = static fn(string $html): string => implode(' ', array_map(static fn(string $id): string => substr($id, 2), preg_match_all('/data-account-id="([^"]+)"/', $html, $m) ? $m[1] : []));
$rowOf = static fn(string $html, string $id): string => explode('data-account-id="', explode('data-account-id="' . $id . '"', $html, 2)[1] ?? '', 2)[0];
$count = static fn(string $html): string => preg_match('/be-list__section-badge"[^>]*>(\d+)</', $html, $m) ? $m[1] : '';
$hooks = static function () use ($site): int {
    $n = is_file($site . '/hook.log') ? count(file($site . '/hook.log')) : 0;
    @unlink($site . '/hook.log');

    return $n;
};

echo "B. The framework's mount\n";
$url  = '/backend/service/member-accounts';
$r    = $admin->go($url . '/list');
$html = $r[2];
check('B1 the page: a fetch region, 50 of 70 in the queue\'s order, the count, the pager, «Spalten», no «Zurücksetzen» at rest, no column «Hinweis», the toolbar counts the waiting of ALL accounts',
    $r[0] === 200 && str_contains($html, 'data-fetch-region="member-account-find-list"') && str_starts_with($shown($html), 'invited open new ') && substr_count($html, 'data-account-id=') === 50 && $count($html) === '70'
    && str_contains($html, '70 Konten · Seite 1 von 2') && !str_contains($html, '>Zurücksetzen</a>') && !str_contains($html, 'Hinweis suchen') && str_contains(preg_replace('/\s+/', ' ', $html), '2 Konten warten auf Freischaltung'),
    $r[0] . ' ' . $count($html) . ' ' . substr($shown($html), 0, 60));
$open = $rowOf($html, 'm-open');
check('B2 a waiting row: the ⋮ first, every cell opens its column\'s search, the sentence which activation it is; the project\'s note with an invitation; values escaped',
    str_contains($open, 'data-menu-open="' . $url . '/list?menu=m-open"') && !str_contains($open, 'data-fetch-get') && substr_count($open, '<label class="be-list__cell" for="member-account-find-f_') === 5
    && str_contains($open, '>erzeugt einen neuen Mandanten — über «demo»</label>') && str_contains($rowOf($html, 'm-invited'), '>hängt an «Muster AG» an — eingeladen von Rita</label>')
    && str_contains($open, '>Muster &amp; Söhne</label>') && !str_contains($open, '>03.12.2026<') && str_contains($html, '>Spalten (5 von 8) ') && !str_contains($html, '<b>Toni'));
check('B3 one action → its icon, opening the same question as before; none → an empty cell',
    substr_count($rowOf($html, 'm-new'), '<button') === 1 && str_contains($rowOf($html, 'm-new'), 'class="be-icon-btn"') && str_contains($rowOf($html, 'm-new'), 'data-fetch-get="' . $url . '/confirm-reject?id=m-new"') && !str_contains($rowOf($html, 'm-a28'), '<button')
    && str_contains($rowOf($admin->go($url . '/list?f_email=toni')[2], 'm-totp'), 'data-fetch-get="' . $url . '/confirm-totp-reset?id=m-totp"'));
$hooks();
$r = $admin->fetchGet($url . '/list?page=2');
check('B4 page 2 as a load of the list alone: the last 20, no page around it, and the project is asked for the shown rows only',
    $r[0] === 200 && substr_count($r[2], 'data-account-id=') === 20 && !str_contains($r[2], '<html') && ($n = $hooks()) === 20, $r[0] . ' ' . substr_count($r[2], 'data-account-id=') . ' hook ' . ($n ?? '-'));
$r = $admin->fetchGet($url . '/list?f_state=wartet&sort=email&dir=desc');
check('B5 search and sort by the address: two waiting accounts, e-mail Z–A, the count follows, «Zurücksetzen» appears; nothing found says so',
    $shown($r[2]) === 'open invited' && $count($r[2]) === '2' && str_contains($r[2], '>Zurücksetzen</a>') && str_contains($admin->fetchGet($url . '/list?f_email=niemand')[2], 'Kein Konto gefunden.'), $shown($r[2]));
$r = $admin->fetchGet($url . '/list?menu=m-open');
check('B6 the ⋮ answers the menu alone: «Freischalten …» and «Ablehnen …» with their questions; an unknown account is refused',
    $r[0] === 200 && str_contains($r[2], 'class="be-menu" role="menu"') && !str_contains($r[2], 'data-account-id') && substr_count($r[2], 'role="menuitem"') === 2
    && str_contains($r[2], $url . '/confirm-activate?id=m-open"') && str_contains($r[2], $url . '/confirm-reject?id=m-open"') && str_contains($admin->fetchGet($url . '/list?menu=m-nobody')[2], 'Konto nicht gefunden'));
$page = $admin->go($url . '/list?menu=m-open');
check('B7 the same address opened as a page is the list', $page[0] === 200 && str_contains($page[2], 'data-fetch-region="member-account-find-list"') && $count($page[2]) === '70', (string) $page[0]);

echo "C. A project's mounts, written for the list before 2026-12-20\n";
$own  = '/backend/service/member-invites';
$r    = $admin->go($own . '/list');
$html = $r[2];
check('C1 `memberListRows()`, title, note, base: its three accounts only, its title, its count, every link and action on ITS address; the notes as the column «Hinweis», escaped, searchable',
    $r[0] === 200 && $shown($html) === 'invited open new' && $count($html) === '3' && str_contains($html, '>Einladungen &amp; Anfragen</h2>') && !str_contains($html, '/backend/service/member-accounts')
    && str_contains($html, $own . '/confirm-reject?id=m-new"') && str_contains($html, $own . '/list?menu=m-open"') && str_contains($html, 'title="Hinweis suchen"') && str_contains($html, '<span class="badge badge--info">mit &lt;i&gt;Zeichnung&lt;/i&gt;</span>')
    && $shown($admin->fetchGet($own . '/list?f_note=zeichnung')[2]) === 'new' && str_contains($admin->fetchGet($own . '/list?menu=m-open')[2], $own . '/confirm-activate?id=m-open"'), $r[0] . ' ' . $shown($html));
$editor = $login('eva');
check('C2 roles named per action, none of them new: the operator who could activate still can — the list, the ⋮, the question; what was closed to him stays closed',
    $shown($editor->go($own . '/list')[2]) === 'invited open new' && str_contains($editor->fetchGet($own . '/list?menu=m-open')[2], 'role="menuitem"') && str_contains($editor->fetchGet($own . '/confirm-activate?id=m-open')[2], 'Konto freischalten')
    && !str_contains($editor->fetchGet($own . '/confirm-reject?id=m-open')[2], 'Konto ablehnen') && !str_contains($editor->go($url . '/list')[2], 'data-account-id'));
$r = $admin->go('/backend/service/member-active/list?f_company=firma+1');
check('C3 a mount that never set `memberListBase()`: search, sort and pages stay on its own list, the actions work through the first mount\'s as before',
    substr_count($r[2], 'data-account-id=') === 11 && str_contains($r[2], 'href="/backend/service/member-active/list?f_company=firma+1&amp;sort=email"') && str_contains($r[2], 'action="/backend/service/member-active/list"')
    && str_contains($admin->go('/backend/service/member-active/list?f_email=toni')[2], $url . '/confirm-totp-reset?id=m-totp"'), (string) substr_count($r[2], 'data-account-id='));
$r    = $admin->go('/backend/service/member-own/list');
$html = $r[2];
check('C4 a mount with its own `listAction()` handing over `accounts` only: all 70 in ITS order on one page, the actions as icons side by side, no dead search, sort or menu',
    $r[0] === 200 && substr_count($html, 'data-account-id=') === 70 && str_starts_with($shown($html), 'a66 a65 ') && $count($html) === '70' && str_contains($rowOf($html, 'm-open'), '/confirm-activate?id=m-open"') && str_contains($rowOf($html, 'm-open'), '/confirm-reject?id=m-open"')
    && !str_contains($html, 'data-menu-open="/backend/service/member') && !str_contains($html, 'data-fetch-region="member') && !str_contains($html, 'name="f_') && !str_contains($html, 'be-list__sort') && str_contains($html, '>Freischaltung<') && str_contains($rowOf($html, 'm-open'), '>03.12.2026</label>'), $r[0] . ' ' . substr_count($html, 'data-account-id='));

echo "D. The deeds are the ones from before\n";
$post = static function (RealFlowBrowser $b, string $base, string $question, string $deed, string $id): array {
    preg_match('/name="entity_csrf" value="([^"]+)"/', $b->fetchGet("{$base}/{$question}?id={$id}")[2], $m);

    return $b->fetchPost("{$base}/{$deed}", ['account_id' => $id, 'entity_csrf' => $m[1] ?? ''], $b->pageToken($base . '/list'));
};
$state = static function (string $id) use ($accountsFile): string {
    clearstatcache();
    $rows = array_column((array) json_decode((string) file_get_contents($accountsFile), true), 'state', 'id');

    return $rows[$id] ?? 'gone';
};
$r = $post($editor, $own, 'confirm-activate', 'activate', 'm-open');
check('D1 «Freischalten» from the project\'s mount: the account is active, the answer closes the question and reloads', $state('m-open') === 'active' && str_contains($r[2], 'close-modal') && str_contains($r[2], 'reload'), $state('m-open') . ' ' . substr($r[2], 0, 200));
$post($editor, $own, 'confirm-reject', 'reject', 'm-new');
check('D2 «Ablehnen» refused to a role that never had it', $state('m-new') === 'registered', $state('m-new'));
$post($admin, $own, 'confirm-reject', 'reject', 'm-new');
check('D3 «Ablehnen» deletes the account, the list is down to the invited one', $state('m-new') === 'gone' && $shown($admin->go($own . '/list')[2]) === 'invited', $state('m-new'));
$post($admin, $own, 'confirm-reject', 'reject', 'm-invited');
check('D4 the empty list says the mount\'s own sentence', str_contains($admin->go($own . '/list')[2], 'Keine Einladung offen.'));

echo "E. A project's own copy of the old template\n";
$store($data);
$put('project-override/res/view/templates/Backend/AccountsController/listAction.tpl.php', <<<'PHP'
<?php $labelsOf = static fn(array $rows): string => implode(', ', array_map(static fn(array $m): string => (string)$m['label'], $rows)); ?>
<div id="old"><h2><?= e($listTitle) ?></h2><b><?= count($accounts) ?></b>
<?php foreach ($accounts as $account): $mine = $memberships[(string)$account->getId()] ?? []; $note = $rowNotes[(string) $account->getId()] ?? ''; ?>
<p data-account-id="<?= e((string)$account->getId()) ?>"><?= e($labelsOf($mine)) ?>|<?= e($note) ?><button data-fetch-get="<?= e($actionBase) ?>/confirm-reject?id=<?= e($account->getId()) ?>">x</button></p>
<?php endforeach; ?></div>
PHP);
// The running server remembers where a template lies (APCu) — a second one starts with the copy in place.
$port  = realFlowServer($site, $base . '/sessions2', $base . '/server.log');
$admin = $login('max');
$r = $admin->go($url . '/list?page=2&f_email=olga');
check('E1 it still gets every account in the queue\'s order, with the project\'s memberships — never one page of them, whatever the address says',
    str_contains($r[2], '<div id="old">') && substr_count($r[2], 'data-account-id=') === 70 && str_starts_with($shown($r[2]), 'invited open new ') && str_contains($rowOf($r[2], 'm-invited'), 'Muster AG|'), $r[0] . ' ' . substr_count($r[2], 'data-account-id='));
check('E2 … its notes and its own address on a narrowed mount', str_contains($rowOf($html = $admin->go($own . '/list')[2], 'm-new'), '|mit &lt;i&gt;Zeichnung&lt;/i&gt;') && str_contains($html, $own . '/confirm-reject?id=m-new"'));

$log = (string) @file_get_contents($base . '/server.log');
check('F1 no PHP warning or error on the way', !preg_match('/PHP (Warning|Fatal|Notice|Deprecated)|Uncaught/', $log), substr((string) strstr($log, 'PHP '), 0, 400));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
