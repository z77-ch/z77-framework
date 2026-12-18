<?php

/**
 * module-article-stock harness (CLI) — P7b stock management, the journal ledger
 * (`docs/03-development/p7b-stock-plan.md` §4–§6, §12; ADR-043 with the addendum 2026-12-18).
 * Stage 1: the journal `stock_movement` behind `StockLedger::bringTo()`.
 *
 * What is load-bearing here:
 *
 *   - (O, offline) the stage-1 migration is SCHEMA only (schema and data in separate files —
 *     debtor's rule) and creates the columns of plan §4.1;
 *   - (J, database) the migration on an empty schema, `diff` clean; `JournalStockLedger` walks
 *     the phases of one source — after EVERY step the journal's sums per (line, variant) equal
 *     the targets sent (a negative reservation counting as zero); a repeated call books nothing;
 *     consumed stock coming back is refused without a confirmation (nothing written, the
 *     caller's unit of work rolled back) and booked with it (the reason on the rows that bring
 *     stock back); every article line is journalled — a service too (Q3); negative stock is
 *     booked, nothing refuses (Q2); the ledger JOINS the caller's unit of work — a rollback
 *     there leaves no row, a second call inside it reads the first; two sources are apart; an
 *     article with movements is not deletable (the foreign key, `ArticleInUseException`);
 *   - (R, database, two processes) two sources consume the SAME article at the same moment —
 *     both units of work overlap, both commit, the sum is exact, no deadlock (journal only: no
 *     stock lock, inserts only — §6.1; model: tests/persistence-doctrine-tx.php K).
 *
 * Run: php tests/module-article-stock.php   (group `sales`; through `php tests/run.php`)
 * O needs nothing but PHP. J and R need vendor/ with Doctrine, a reachable MariaDB and the
 * `z77test` credentials in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*; without them J and
 * R are reported SKIPPED. The schema `z77test_<random>` and the temp installation are removed at
 * the end. The script re-invokes ITSELF with `--worker` for R.
 */

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$autoload = $root . '/vendor/autoload.php';
$vendor   = is_file($autoload);
if ($vendor) {
    require $autoload;
}

use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\StockConfirmation;
use Z77\Module\Article\Stock\StockLedgers;
use Z77\Module\Article\Stock\StockLineTarget;
use Z77\Module\Article\Stock\StockReasonRequiredException;
use Z77\Module\Article\Stock\StockRequest;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/** The DI of one installation under $base (the parent and each worker of R). */
function wireStock(string $base, string $cacheName = ''): UnifiedEntityManager
{
    \Z77\Core\DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true);
    \Z77\Core\DI::getCacheManager()->setCacheDir($base . '/var/cache' . ($cacheName !== '' ? '/' . $cacheName : ''));

    return \Z77\Core\DI::getUnifiedEntityManager();
}

// ── worker mode: one of the two processes of R ───────────────────────────
//
// php tests/module-article-stock.php --worker <base> <sourceRef> <variantId> <consumed> <syncDir>
// Opens a unit of work, books <consumed> of the variant for source `order` / <sourceRef>, says so
// (a file in <syncDir>), waits until the OTHER worker said so too — both units of work are open at
// the same time —, then commits. Prints JSON.
if (($argv[1] ?? '') === '--worker') {
    [, , $workerBase, $workerRef, $workerVariant, $workerQty, $syncDir] = $argv;
    define('ABS_BASE_PATH', $workerBase);
    define('DEBUG', false);
    $wem     = wireStock($workerBase, 'worker-' . $workerRef);
    $overlap = false;
    try {
        $movements = $wem->getTransaction(StockMovement::class)->run(function () use ($wem, $workerRef, $workerVariant, $workerQty, $syncDir, &$overlap): int {
            $result = StockLedgers::default($wem, 'worker-' . $workerRef)->bringTo(new StockRequest('order', $workerRef, 'status:scheduled>delivered', 'worker-' . $workerRef, [
                new StockLineTarget('1', (int) $workerVariant, '0', $workerQty),
            ]));
            touch($syncDir . '/' . $workerRef . '.ready');
            $until = microtime(true) + 15;
            while (microtime(true) < $until) {
                if (count(glob($syncDir . '/*.ready') ?: []) >= 2) {
                    $overlap = true;
                    break;
                }
                usleep(20_000);
            }

            return $result->movements;
        });
        echo json_encode(['ok' => true, 'movements' => $movements, 'overlap' => $overlap]);
    } catch (\Throwable $e) {
        echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]);
    }
    exit(0);
}

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

// ── O. the migration (offline) ───────────────────────────────────────────

echo "O. The stage-1 migration (offline)\n";
$migrationFile = $root . '/packages/module-article/res/migrations/Version20261218150000.php';
$migrationSql  = is_file($migrationFile) ? (string) file_get_contents($migrationFile) : '';
check('O1 the migration exists and is SCHEMA only — no INSERT / UPDATE / DELETE (schema and data in separate files)',
    $migrationSql !== '' && preg_match('/addSql\(\s*\'\s*(INSERT|UPDATE|DELETE)\b/i', $migrationSql) === 0);
$columns = ['id', 'variant_id', 'place_code VARCHAR(16)', 'quantity_delta NUMERIC(12, 3) NOT NULL', 'reserved_delta NUMERIC(12, 3) NOT NULL', 'kind VARCHAR(16)',
    'source_type VARCHAR(64)', 'source_ref VARCHAR(128)', 'line_ref VARCHAR(128)', 'trigger_text VARCHAR(128)', 'reason VARCHAR(255) DEFAULT NULL', 'actor VARCHAR(80)',
    'booked_at DATETIME', 'effective_at DATETIME', 'INDEX idx_stock_movement_source (source_type, source_ref)', 'INDEX idx_stock_movement_variant (variant_id, place_code, effective_at)',
    'FOREIGN KEY (variant_id) REFERENCES article_variant (id)'];
check('O2 it creates `stock_movement` with the columns and indexes of plan §4.1 (`trigger_text`, not the keyword `trigger`; the variant by foreign key)',
    array_filter($columns, static fn(string $c) => !str_contains($migrationSql, $c)) === [] && !str_contains($migrationSql, ' trigger VARCHAR'),
    implode(', ', array_filter($columns, static fn(string $c) => !str_contains($migrationSql, $c))));

// ── J. database ──────────────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $credLine) {
        if (str_starts_with($credLine, $credentials['user'] . '=')) {
            $credentials['password'] = substr($credLine, strlen($credentials['user']) + 1);
        }
    }
}
if (!$vendor || $credentials['password'] === '' || !class_exists(\Doctrine\DBAL\DriverManager::class)) {
    $why = !$vendor ? 'no vendor/' : 'no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD';
    echo "J. Database — SKIPPED ({$why})\n";
    echo "R. Two processes — SKIPPED ({$why})\n";
    echo "\n{$pass} passed, {$fail} failed (J, R skipped)\n";
    exit($fail === 0 ? 0 : 1);
}

echo "J. The journal ledger against the database (throwaway schema)\n";

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = \Doctrine\DBAL\DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-article-stock-' . getmypid();
define('ABS_BASE_PATH', $base);
define('DEBUG', false);

$write = function (string $rel, string $content) use ($base): void {
    $path = $base . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
};
$rm = function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
register_shutdown_function(static function () use ($admin, $dbName, $rm, $base): void {
    try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    $rm($base);
});

// The REAL packages; module-financial is not registered (the account check is soft — article.md).
$packages = [
    'Vat'      => $root . '/packages/module-vat',
    'Mandator' => $root . '/packages/module-mandator',
    'Article'  => $root . '/packages/module-article',
];
$namespaces = '';
foreach ($packages as $name => $path) {
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => ['{$path}']],\n";
}
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'vat', 'modules' => ['vat' => [], 'mandator' => [], 'article' => []]];");
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
@mkdir($base . '/data/framework/vat', 0777, true);
foreach (['tax_codes', 'tax_rates'] as $name) {
    copy($packages['Vat'] . '/data/framework/vat/' . $name . '.default.json', $base . '/data/framework/vat/' . $name . '.json');
}

$em = wireStock($base);
$db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$count = fn(string $table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");

/** Runs one z77-db command in-process on a fresh application; returns [exit code, output]. */
$run = static function (array $input): array {
    $app = \Z77\Persistence\Doctrine\Console\MigrationsApplication::create(
        \Z77\Persistence\Doctrine\Bootstrap::buildEntityManager(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::collect(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder()),
        \Z77\Core\DI::getCacheManager()->generatedPhp(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::missing(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $app->run(new \Symfony\Component\Console\Input\ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

[$code, $out] = $run(['command' => 'migrate']);
check('J1 migrate exits 0 — `stock_movement` created after the article tables' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0 && in_array('stock_movement', array_map('strtolower', $db->createSchemaManager()->listTableNames()), true));
$migrations = glob($packages['Article'] . '/res/migrations/Version*.php');
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Article\\Migrations']);
check('J2 diff after migrate reports NO change — mapping and migration agree; no migration file left behind',
    $code !== 0 && str_contains($out, 'No changes detected') && glob($packages['Article'] . '/res/migrations/Version*.php') === $migrations, trim($out));
$jCols = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'stock_movement']);
check('J3 the deltas are DECIMAL(12,3), the place a code of 16, the reason nullable — no version column (insert only)',
    ($jCols['quantity_delta'] ?? '') === 'decimal(12,3)' && ($jCols['reserved_delta'] ?? '') === 'decimal(12,3)' && ($jCols['place_code'] ?? '') === 'varchar(16)'
    && !isset($jCols['version']) && $db->fetchOne('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'stock_movement', 'reason']) === 'YES',
    json_encode($jCols));

// Two articles: a stock article and a SERVICE («führt Bestand» off — journalled all the same, Q3).
$articles = new \Z77\Module\Article\Services\ArticleService($em, 'harness');
$group    = (int) $db->fetchOne("SELECT id FROM article_product_group WHERE parent_id IS NULL AND name = 'Allgemein'");
$jDraft   = static fn(string $number, string $name, bool $stock) => new \Z77\Module\Article\Services\ArticleDraft(
    number: $number, name: $name, unit: 'Stk', price: '10.00', priceMode: 'net', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3200', stockRelevant: $stock, productGroup: $group);
$wine     = $articles->create($jDraft('W-1', 'Wein', true));
$service  = $articles->create($jDraft('S-1', 'Beratung', false));
$variants = $em->getRepository(\Z77\Module\Article\Entities\Variant::class);
$v1       = (int) $variants->defaultOf($wine)->getId();
$v2       = (int) $variants->defaultOf($service)->getId();

$ledger = StockLedgers::default($em, 'harness');
$tx     = $em->getTransaction(StockMovement::class);
/** One order write: the targets of the PHASE (the harness's copy of module-order's rule) in the caller's unit of work. */
$book = static function (string $phase, array $quantities, ?StockConfirmation $confirmation = null, string $ref = '100', string $trigger = 'lines') use ($ledger, $tx) {
    $lines = [];
    foreach ($quantities as $lineRef => [$variant, $qty]) {
        $lines[] = new StockLineTarget((string) $lineRef, $variant, $phase === 'confirmed' ? $qty : '0', in_array($phase, ['delivered', 'closed'], true) ? $qty : '0');
    }

    return $tx->run(fn() => $ledger->bringTo(new StockRequest('order', $ref, $trigger, 'harness', $lines, $confirmation)));
};
/** What the journal holds for a source, per (line, variant): [reserved, consumed] as decimal strings. */
$held = static fn(string $ref = '100'): array => array_map(
    static fn(array $r): array => [$r['line_ref'], (int) $r['variant_id'], $r['r'], $r['c']],
    $db->fetchAllAssociative("SELECT line_ref, variant_id, SUM(reserved_delta) AS r, 0 - SUM(quantity_delta) AS c FROM stock_movement WHERE source_type = 'order' AND source_ref = ? GROUP BY line_ref, variant_id HAVING r <> 0 OR c <> 0 ORDER BY line_ref, variant_id", [$ref]));
/** The figures of a variant over the whole journal: [on hand, reserved]. */
$figures = static fn(int $variant): array => array_values($db->fetchAssociative('SELECT COALESCE(SUM(quantity_delta), 0) AS q, COALESCE(SUM(reserved_delta), 0) AS r FROM stock_movement WHERE variant_id = ?', [$variant]));
$lines = [11 => [$v1, '2'], 12 => [$v2, '1']];

$r = $book('new', $lines, trigger: 'create');
check('J4 Eröffnet: the ledger books nothing — no row', !$r->hasMovements() && $count('stock_movement') === 0);
$r = $book('confirmed', $lines, trigger: 'status:opened>scheduled');
$jRow = $db->fetchAssociative("SELECT * FROM stock_movement WHERE line_ref = '11'");
check('J5 Termin: TWO movements (the service line too — every article line is journalled, Q3); a row carries kind `source`, place `main`, the origin, trigger, actor, no reason, booked = effective',
    $r->movements === 2 && $count('stock_movement') === 2 && $jRow['kind'] === 'source' && $jRow['place_code'] === 'main' && $jRow['source_type'] === 'order' && $jRow['source_ref'] === '100'
    && $jRow['trigger_text'] === 'status:opened>scheduled' && $jRow['actor'] === 'harness' && $jRow['reason'] === null && $jRow['booked_at'] === $jRow['effective_at']
    && (int) $jRow['variant_id'] === $v1 && $jRow['quantity_delta'] === '0.000' && $jRow['reserved_delta'] === '2.000', json_encode($jRow));
check('J6 the sums equal the targets: reserved 2 / 1, consumed 0', $held() === [['11', $v1, '2.000', '0.000'], ['12', $v2, '1.000', '0.000']], json_encode($held()));
$r = $book('confirmed', $lines);
check('J7 the same state again books nothing (idempotent — decision 12)', !$r->hasMovements() && $count('stock_movement') === 2);
$r = $book('delivered', $lines, trigger: 'status:scheduled>delivered');
check('J8 Geliefert: one row per line (reservation released AND stock taken); the sums: reserved 0, consumed 2 / 1; the stock on hand −2 — negative is booked, nothing refuses (Q2)',
    $r->movements === 2 && $held() === [['11', $v1, '0.000', '2.000'], ['12', $v2, '0.000', '1.000']] && $figures($v1) === ['-2.000', '0.000'], json_encode([$held(), $figures($v1)]));
$jBefore = $count('stock_movement');
$jBack   = caught(fn() => $book('confirmed', $lines, trigger: 'status:delivered>scheduled'), StockReasonRequiredException::class);
check('J9 BACK to Termin without a confirmation: refused, naming both lines — nothing written, the unit of work rolled back',
    $jBack?->lineRefs === ['11', '12'] && $count('stock_movement') === $jBefore && !$tx->isOpen() && $held() === [['11', $v1, '0.000', '2.000'], ['12', $v2, '0.000', '1.000']]);
$r = $book('confirmed', $lines, new StockConfirmation('Fehlklick «geliefert»'), trigger: 'status:delivered>scheduled');
check('J10 … with the confirmation: booked, the reason on the rows that bring stock back; the sums equal the Termin targets again',
    $r->movements === 2 && $db->fetchFirstColumn('SELECT reason FROM stock_movement ORDER BY id DESC LIMIT 2') === ['Fehlklick «geliefert»', 'Fehlklick «geliefert»']
    && $held() === [['11', $v1, '2.000', '0.000'], ['12', $v2, '1.000', '0.000']] && $figures($v1) === ['0.000', '2.000']);
$r = $book('confirmed', [11 => [$v1, '5'], 13 => [$v1, '-3']], trigger: 'lines');
check('J11 a line edit in Termin: the quantity raised (+3 reserved), a RETURN line reserves nothing (Q4), the deleted service line released — the sums equal the targets',
    $r->movements === 2 && $held() === [['11', $v1, '5.000', '0.000']] && $figures($v2) === ['0.000', '0.000'], json_encode($held()));
$r = $book('delivered', [11 => [$v1, '5'], 13 => [$v1, '-3']], trigger: 'status:scheduled>delivered');
check('J12 Geliefert: the return is an INFLOW (+3) without a reason, the line consumed 5 — on hand −2',
    $r->movements === 2 && $held() === [['11', $v1, '0.000', '5.000'], ['13', $v1, '0.000', '-3.000']] && $figures($v1) === ['-2.000', '0.000']
    && $db->fetchOne("SELECT reason FROM stock_movement WHERE line_ref = '13' ORDER BY id DESC LIMIT 1") === null, json_encode([$held(), $figures($v1)]));

// The caller's unit of work: the ledger JOINS it.
$jBefore = $count('stock_movement');
$jE = caught(fn() => $tx->run(function () use ($ledger, $v1) {
    $ledger->bringTo(new StockRequest('order', '200', 'create', 'harness', [new StockLineTarget('1', $v1, '0', '4')]));
    throw new \RuntimeException('the caller fails after the stock call');
}), \RuntimeException::class);
check('J13 a failure of the CALLER after the stock call rolls the movements back — no row of source 200', $jE?->getMessage() === 'the caller fails after the stock call' && $count('stock_movement') === $jBefore && $held('200') === []);
$jInner = $tx->run(function () use ($ledger, $v1): array {
    $first  = $ledger->bringTo(new StockRequest('order', '200', 'create', 'harness', [new StockLineTarget('1', $v1, '1', '0')]));
    $second = $ledger->bringTo(new StockRequest('order', '200', 'lines', 'harness', [new StockLineTarget('1', $v1, '1', '0')]));
    return [$first->movements, $second->movements];
});
check('J14 two calls in ONE unit of work: the second reads what the first wrote (nothing to book) — committed together', $jInner === [1, 0] && $held('200') === [['1', $v1, '1.000', '0.000']]);
check('J15 sources are apart: source 200 line 1 and source 100 line 11 hold their own state; the variant sums over both',
    $held('100') === [['11', $v1, '0.000', '5.000'], ['13', $v1, '0.000', '-3.000']] && $figures($v1) === ['-2.000', '1.000']);
$r = $book('cancelled', [], new StockConfirmation('Auftrag 100 gelöscht: Testfall'), trigger: 'delete');
check('J16 «Löschen …» (the EMPTY state with the deletion\'s reason): every key of the source to zero; the reason only on the row that brings consumed stock back',
    $r->movements === 2 && $held('100') === [] && $figures($v1) === ['0.000', '1.000']
    && $db->fetchAllKeyValue("SELECT line_ref, COALESCE(reason, '-') FROM stock_movement WHERE source_ref = '100' AND trigger_text = 'delete'") === ['11' => 'Auftrag 100 gelöscht: Testfall', '13' => '-']);
$jMoves = $count('stock_movement');
$wine   = $em->getRepository(\Z77\Module\Article\Entities\Product::class)->find((int) $wine->getId());
check('J17 an article WITH movements is not deletable — the foreign key refuses, `ArticleInUseException` («deaktivieren»); the journal stays whole',
    caught(fn() => $articles->delete((int) $wine->getId(), $wine->getVersion()), \Z77\Module\Article\Services\ArticleInUseException::class) !== null
    && $count('article_product') === 2 && $count('stock_movement') === $jMoves);
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Article\\Migrations']);
check('J18 diff after the writes still reports NO change', $code !== 0 && str_contains($out, 'No changes detected'), trim($out));

// ── R. two processes consume the same article (journal only — no stock lock) ─

echo "R. Two orders consume the same article at the same moment (two processes)\n";
$syncDir = $base . '/r-sync';
@mkdir($syncDir, 0777, true);
$procs = [];
$pipes = [];
foreach (['301' => '1.250', '302' => '2.500'] as $ref => $qty) {
    $procs[$ref] = proc_open([PHP_BINARY, __FILE__, '--worker', $base, (string) $ref, (string) $v1, $qty, $syncDir], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$ref]);
}
$rResults = [];
foreach ($procs as $ref => $proc) {
    $out = stream_get_contents($pipes[$ref][1]);
    $err = stream_get_contents($pipes[$ref][2]);
    fclose($pipes[$ref][1]);
    fclose($pipes[$ref][2]);
    $exit = proc_close($proc);
    $rResults[$ref] = (json_decode((string) $out, true) ?: ['ok' => false, 'error' => trim($out . ' ' . $err)]) + ['exit' => $exit];
}
check('R1 both workers committed (no deadlock, no lock wait refused) — each booked its one movement',
    ($rResults['301']['ok'] ?? false) && ($rResults['302']['ok'] ?? false) && $rResults['301']['movements'] === 1 && $rResults['302']['movements'] === 1
    && $rResults['301']['exit'] === 0 && $rResults['302']['exit'] === 0, json_encode($rResults, JSON_UNESCAPED_UNICODE));
check('R2 the two units of work were open AT THE SAME TIME (each saw the other\'s mark before its commit)', ($rResults['301']['overlap'] ?? false) && ($rResults['302']['overlap'] ?? false));
check('R3 the sum is exact: on hand −3.750 (−1.250 −2.500 on top of 0), each source holds its own consumption',
    $figures($v1) === ['-3.750', '1.000'] && $held('301') === [['1', $v1, '0.000', '1.250']] && $held('302') === [['1', $v1, '0.000', '2.500']], json_encode([$figures($v1), $held('301'), $held('302')]));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
