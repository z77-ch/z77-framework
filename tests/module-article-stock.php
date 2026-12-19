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
 *     stock lock, inserts only — §6.1; model: tests/persistence-doctrine-tx.php K);
 *   - (F, database — stage 2) the read model: `StockFigures` (on hand, reserved, available, at a
 *     moment) and the queries of Lager › Bestand / Bewegungen — only articles that «führen Bestand»
 *     are shown (Q3), filters, sorts and counts agree with the journal;
 *     F601–F604 (stage 6): what ONE document finds (`availableFor()`), «Bestand per Stichtag»
 *     (`StockAtList`) and its action — the window, the two files, the refused days and groups;
 *   - (U, database — stage 3) manual movements through `StockBook`: every kind with its sign, the
 *     document and its movements in one unit of work, what is refused (nothing written), the
 *     counter document (once — the unique key holds against a second user too), an article with
 *     only a manual movement is not deletable;
 *   - (G, database — stage 4) the go-live step: `StockGoLive` over a source of the harness — what is
 *     missing is read from the journal (no «done» is stored), a run takes it, a failure stays, a repeat
 *     and a source without documents find nothing;
 *   - (V, database — stage 2) the measurement of plan §4.3: a journal of 500 000 rows; the list
 *     page of 50, the sort by stock, the dated list and the movement page — each timed and held
 *     against a limit (the result is recorded in article.md «stock journal»).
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
$costFile = $root . '/packages/module-article/res/migrations/Version20261218170000.php';
$costSql  = is_file($costFile) ? (string) file_get_contents($costFile) : '';
check('O3 stage 2: the cost price migration is SCHEMA only and adds `article_variant.cost_price` NUMERIC(15, 2), nullable (plan §4.4); down drops it',
    $costSql !== '' && preg_match('/addSql\(\s*\'\s*(INSERT|UPDATE|DELETE)\b/i', $costSql) === 0
    && str_contains($costSql, "ALTER TABLE article_variant ADD cost_price NUMERIC(15, 2) DEFAULT NULL") && str_contains($costSql, "ALTER TABLE article_variant DROP cost_price"));

$docFile = $root . '/packages/module-article/res/migrations/Version20261219110000.php';
$docSql  = is_file($docFile) ? (string) file_get_contents($docFile) : '';
check('O4 stage 3: the `stock_document` migration is SCHEMA only and expand only (a new table, no existing one altered); kind, note VARCHAR(255) NOT NULL, actor, created_at, the document it reverses by a unique key',
    $docSql !== '' && preg_match('/addSql\(\s*\'\s*(INSERT|UPDATE|DELETE)\b/i', $docSql) === 0 && preg_match('/ALTER TABLE (?!stock_document )/', $docSql) === 0
    && str_contains($docSql, 'CREATE TABLE stock_document (') && str_contains($docSql, 'note VARCHAR(255) NOT NULL') && str_contains($docSql, 'UNIQUE INDEX uniq_stock_document_reverses (reverses_id)'));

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
$namespaces = "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$root}/packages/kernel/shared']],\n";   // the PDF layout of F604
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
check('J3a stage 2: `article_variant.cost_price` is DECIMAL(15,2) and nullable',
    $db->fetchOne('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'article_variant', 'cost_price']) === 'decimal(15,2)'
    && $db->fetchOne('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'article_variant', 'cost_price']) === 'YES');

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

// ── F. the read model and the screen queries (stage 2) ───────────────────

echo "F. Figures and the queries of Lager › Bestand / Bewegungen (stage 2)\n";
$fFigures = new \Z77\Module\Article\Stock\StockFigures($em);
/** @var \Z77\Module\Article\Stock\Repositories\StockMovementRepository $fJournal */
$fJournal = $em->getRepository(StockMovement::class);
$fOf      = $fFigures->of([$v1, $v2, $v1, 0, 999999]);
check('F1 StockFigures::of(): every id asked answered once (none booked = zero), thousandths — v1 on hand −3.750, reserved 1, available −4.750; the service v2 zero; ofVariant() the same',
    array_keys($fOf) === [$v1, $v2, 999999] && $fOf[$v1]->onHand === -3750 && $fOf[$v1]->reserved === 1000 && $fOf[$v1]->available() === -4750
    && $fOf[$v2]->onHand === 0 && $fOf[999999]->onHand === 0 && $fFigures->ofVariant($v1)->available() === -4750 && $fFigures->of([]) === [],
    json_encode(array_map(static fn($f) => [$f->onHand, $f->reserved], $fOf)));
$db->executeStatement("UPDATE stock_movement SET effective_at = '2026-01-10 10:00:00', booked_at = '2026-01-10 10:00:00' WHERE source_ref = '301'");
check('F2 onHandAt(): the stock at a moment counts the movements with effective_at ≤ it — before 301 was dated back nothing, on its day −1.250, today −3.750; asked ids answered with 0',
    $fFigures->onHandAt(new \DateTimeImmutable('2026-01-09 23:59:59'), [$v1, $v2]) === [$v1 => 0, $v2 => 0]
    && $fFigures->onHandAt(new \DateTimeImmutable('2026-01-10 23:59:59'), [$v1]) === [$v1 => -1250]
    && $fFigures->onHandAt(new \DateTimeImmutable('now'), [$v1])[$v1] === -3750 && ($fFigures->onHandAt(new \DateTimeImmutable('now'))[$v1] ?? null) === -3750);
$fGlass = $articles->create(new \Z77\Module\Article\Services\ArticleDraft(number: 'G-1', name: 'Glas', unit: 'Stk', price: '', priceMode: 'net', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3200', stockRelevant: true, productGroup: $group, costPrice: '2.50'));
$fV3    = (int) $variants->defaultOf($fGlass)->getId();
$tx->run(fn() => $ledger->bringTo(new StockRequest('order', '400', 'lines', 'harness', [new StockLineTarget('1', $fV3, '0', '-12')])));
$fList  = static fn(array $args = []) => $fJournal->stockList(new \Z77\Module\Article\Stock\Repositories\StockListSearch(...$args), 0, 50, 'CHF');
$fNums  = static fn(array $rows): array => array_map(static fn($r) => $r->number, $rows);
$fAll   = $fList();
check('F3 Bestand: only articles that «führen Bestand» (the service S-1 is journalled but not shown — Q3); sorted by number; each row with its figures and cost price; the count agrees',
    $fNums($fAll) === ['G-1', 'W-1'] && $fAll[0]->figure->onHand === 12000 && $fAll[0]->costPrice?->toDecimal() === '2.50' && $fAll[0]->value()?->toDecimal() === '30.00'
    && $fAll[1]->figure->onHand === -3750 && $fAll[1]->costPrice === null && $fAll[1]->value() === null
    && $fJournal->countStockList(new \Z77\Module\Article\Stock\Repositories\StockListSearch()) === 2, json_encode($fNums($fAll)));
check('F4 sorts by a figure (the larger first or last) and the filter «negativ»; the text search by a part of the number / the name',
    $fNums($fList(['sort' => 'on_hand', 'descending' => true])) === ['G-1', 'W-1'] && $fNums($fList(['sort' => 'on_hand'])) === ['W-1', 'G-1']
    && $fNums($fList(['sort' => 'available'])) === ['W-1', 'G-1'] && $fNums($fList(['sort' => 'reserved', 'descending' => true])) === ['W-1', 'G-1']
    && $fNums($fList(['negativeOnly' => true])) === ['W-1'] && $fJournal->countStockList(new \Z77\Module\Article\Stock\Repositories\StockListSearch(negativeOnly: true)) === 1
    && $fNums($fList(['number' => 'g-'])) === ['G-1'] && $fNums($fList(['name' => 'ein'])) === ['W-1'] && $fNums($fList(['number' => '%'])) === []);
$articles->setActive((int) $fGlass->getId(), false);
check('F5 «Status»: an inactive article only under «Alle» / «Inaktive»; a group without the article shows nothing',
    $fNums($fList()) === ['W-1'] && $fNums($fList(['active' => 'all'])) === ['G-1', 'W-1'] && $fNums($fList(['active' => 'inactive'])) === ['G-1']
    && $fNums($fList(['groupIds' => [$group]])) === ['W-1'] && $fNums($fList(['groupIds' => []])) === []);
$articles->setActive((int) $fGlass->getId(), true);
$fMoves = static fn(array $args = [], int $limit = 50) => $fJournal->movements(new \Z77\Module\Article\Stock\Repositories\StockMovementSearch(...$args), 0, $limit);
$fM     = $fMoves();
$fShown = (int) $db->fetchOne('SELECT COUNT(*) FROM stock_movement m JOIN article_variant v ON v.id = m.variant_id JOIN article_product p ON p.id = v.product_id WHERE p.stock_relevant = 1');
check('F6 Bewegungen: the movements of the articles that «führen Bestand» only (none of S-1), newest first by effective_at then id; the count agrees; the row carries number, name, deltas, origin',
    count($fM) === $fShown && $fJournal->countMovements(new \Z77\Module\Article\Stock\Repositories\StockMovementSearch()) === $fShown
    && !in_array('S-1', array_map(static fn($r) => $r->number, $fM), true) && $fM[0]->number === 'G-1' && $fM[0]->quantityDelta === 12000 && $fM[0]->sourceRef === '400'
    && end($fM)->effectiveAt->format('Y-m-d') === '2026-01-10' && end($fM)->sourceRef === '301'
    && $fMoves(['descending' => false])[0]->sourceRef === '301', json_encode([count($fM), $fShown]));
check('F7 the movement filters: a source type, a kind (no receipt yet), the period of «Zeitpunkt», the article number',
    count($fMoves(['sourceType' => 'order'])) === $fShown && $fMoves(['sourceType' => 'other']) === [] && $fMoves(['kind' => 'receipt']) === []
    && array_map(static fn($r) => $r->sourceRef, $fMoves(['period' => ['2026-01-10', '2026-01-10']])) === ['301']
    && $fMoves(['period' => ['2026-01-11', '2026-01-11']]) === []
    && array_unique(array_map(static fn($r) => $r->number, $fMoves(['number' => 'G-']))) === ['G-1']);

// ── F6xx. what stage 6 reads: available for ONE order, the stock of a day ─

$f6Tx = static fn(string $ref, string $reserved, string $consumed) => $tx->run(fn() => $ledger->bringTo(new StockRequest('order', $ref, 'lines', 'harness', [new StockLineTarget('1', $fV3, $reserved, $consumed)])));
$f6Count = static fn(int $variant, string $quantity, string $kind) => $db->insert('stock_movement', ['variant_id' => $variant, 'place_code' => 'main', 'kind' => $kind, 'quantity_delta' => $quantity, 'reserved_delta' => '0.000',
    'source_type' => '', 'source_ref' => '', 'line_ref' => '', 'trigger_text' => 'harness', 'reason' => null, 'effective_at' => date('Y-m-d H:i:s'), 'booked_at' => date('Y-m-d H:i:s'), 'actor' => 'harness']);
$f6Never = $fFigures->availableFor([$v1, $fV3], 'order', null);
$f6Count($fV3, '1.000', 'receipt');
$f6Count($fV3, '-1.000', 'correction');
$f6Tx('601', '5', '0');
$f6Tx('602', '3', '0');
check('F601 availableFor(): what ONE document finds — its own reservation is not counted against it, the others\' are; a document not saved yet (null) and an unknown one hold nothing; a variant whose stock was NEVER RECORDED (only movements of documents, or none) is left out — owner 2026-12-19',
    $f6Never === [] && $fFigures->ofVariant($fV3)->available() === 4000 && $fFigures->availableFor([$fV3, $v1, $fV3, 999999], 'order', '601') === [$fV3 => 9000]
    && $fFigures->availableFor([$fV3], 'order', '602') === [$fV3 => 7000] && $fFigures->availableFor([$fV3], 'order', null) === [$fV3 => 4000]
    && $fFigures->availableFor([$fV3], 'other', '601') === [$fV3 => 4000] && $fFigures->availableFor([], 'order', '601') === [],
    json_encode([$f6Never, $fFigures->availableFor([$fV3, $v1, 999999], 'order', '601')]));
$f6Count($v1, number_format(-$fFigures->ofVariant($v1)->onHand / 1000, 3, '.', ''), 'stocktake');
check('F601b a stocktake that brings an article to 0 records its stock: it is answered now, on hand 0 minus what is reserved',
    $fFigures->ofVariant($v1)->onHand === 0 && $fFigures->availableFor([$v1], 'order', null) === [$v1 => -1000], json_encode($fFigures->availableFor([$v1], 'order', null)));
$db->executeStatement("DELETE FROM stock_movement WHERE kind = 'stocktake' AND variant_id = ?", [$v1]);   // the checks below count on v1's own stock
$f6Day  = static fn(string $day, ?array $groups = null) => \Z77\Module\Article\Stock\StockAtList::read($em, new \DateTimeImmutable($day), $groups, '', 'CHF', new \DateTimeImmutable('now'));
$f6Show = static fn(\Z77\Module\Article\Stock\StockAtList $l): array => array_map(static fn($r) => [$r->number, $r->figure->onHand, $r->value()?->toDecimal()], $l->rows);
$f6Now  = $f6Day(date('Y-m-d'));
$f6Then = $f6Day('2026-01-10');
check('F602 «Bestand per Stichtag»: today = the stock of now, an earlier day = the movements up to and INCLUDING that day; only articles that «führen Bestand», also with stock 0; no reservation in it; the total only of what has a cost price',
    $f6Show($f6Now) === [['G-1', 12000, '30.00'], ['W-1', -3750, null]] && $f6Now->total()->toDecimal() === '30.00' && $f6Now->withoutCostPrice() === 1 && $f6Now->rows[0]->figure->reserved === 0
    && $f6Show($f6Then) === [['G-1', 0, '0.00'], ['W-1', -1250, null]] && $f6Show($f6Day('2026-01-09')) === [['G-1', 0, '0.00'], ['W-1', 0, null]],
    json_encode([$f6Show($f6Now), $f6Show($f6Then)]));
$db->executeStatement('UPDATE article_variant SET cost_price = ? WHERE id = ?', ['3.00', $fV3]);
$articles->setActive((int) $fGlass->getId(), false);
check('F603 computed on every call with TODAY\'s cost price; an inactive article only while it held stock that day; the product group narrows it',
    $f6Show($f6Day(date('Y-m-d')))[0] === ['G-1', 12000, '36.00'] && $f6Show($f6Day('2026-01-10')) === [['W-1', -1250, null]]
    && count($f6Day(date('Y-m-d'), [$group])->rows) === 2 && $f6Day(date('Y-m-d'), [])->rows === []);
$articles->setActive((int) $fGlass->getId(), true);

// The action itself, over the real list, templates and files.
$f6Host = new class($em) {
    use \Z77\Module\Article\Ui\StockControllerTrait { atDateAction as public; }
    public array $context = [];
    public object $help;
    public object $layoutManager;
    public function __construct(private UnifiedEntityManager $uem)
    {
        $this->help          = new class { public function attach(mixed ...$a): void {} };
        $this->layoutManager = new class { public function removeSection(string $s): void {} public function addPartials(string ...$a): void {} };
    }
    protected function em(): UnifiedEntityManager { return $this->uem; }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse
    {
        $this->context = ['content' => $content, 'name' => $filename, 'mime' => $mimeType, 'inline' => $inline];
        return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline);
    }
};
// The ONE request double of this harness (F604, U): `DI::set()` keeps the FIRST registration of a name.
\Z77\Core\DI::getInstance()->set('Request', fn() => new class {
    public function getGetParameter(string $p): mixed { return $_GET[$p] ?? null; }
    public function isPost(): bool { return $GLOBALS['z77UPost'] ?? false; }
    public function getPostParameters(): array { return $_POST; }
    public function getMode(): \Z77\Core\Http\RequestMode { return ($GLOBALS['z77UFetch'] ?? false) ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
}, true);
$f6Ask = static function (array $get) use ($f6Host): array {
    $_GET = $get;
    $f6Host->atDateAction();

    return $f6Host->context;
};
$f6Today = date('Y-m-d');
$f6Csv   = $f6Ask(['date' => $f6Today, 'group' => (string) $group, 'format' => 'csv']);
$f6Pdf   = $f6Ask(['date' => '2026-01-10', 'format' => 'pdf']);
$f6Open  = $f6Ask(['group' => (string) $group]);
$f6Late  = $f6Ask(['date' => date('Y-m-d', strtotime('+1 day')), 'format' => 'pdf']);
$f6None  = $f6Ask(['date' => '2026-02-30', 'format' => 'csv']);
$f6Gone  = $f6Ask(['date' => $f6Today, 'group' => '999999', 'format' => 'csv']);
check('F604 the action: the window with today and the list\'s group; «CSV» and «PDF» answer a download of that day; a day in the future, one that does not exist and an unknown group answer the form with the error at its field — no file',
    $f6Csv['name'] === 'bestand-per-' . $f6Today . '.csv' && $f6Csv['inline'] === false && str_contains($f6Csv['content'], "\r\nG-1;Glas;Stk;12;3.00;36.00\r\n") && str_contains($f6Csv['content'], 'Warengruppe: ')
    && $f6Pdf['name'] === 'bestand-per-2026-01-10.pdf' && $f6Pdf['mime'] === 'application/pdf' && $f6Pdf['inline'] === false && str_starts_with($f6Pdf['content'], '%PDF-')
    && $f6Open['date'] === $f6Today && $f6Open['group'] === $group && $f6Open['errors'] === []
    && ($f6Late['errors']['date'] ?? '') === 'Der Stichtag liegt in der Zukunft — höchstens heute.' && ($f6None['errors']['date'] ?? '') === 'Ein Datum wählen.' && ($f6Gone['errors']['group'] ?? '') === 'Diese Warengruppe gibt es nicht mehr.',
    json_encode([$f6Csv['name'] ?? null, $f6Csv['content'] ?? null, $f6Pdf['name'] ?? null, $f6Open['date'] ?? null, $f6Late['errors'] ?? null, $f6None['errors'] ?? null, $f6Gone['errors'] ?? null], JSON_UNESCAPED_UNICODE));
// The movements of this section go again: U counts receipts, corrections and order movements of the journal.
$db->executeStatement("DELETE FROM stock_movement WHERE source_type = '' OR (source_type = 'order' AND source_ref IN ('601', '602'))");

// ── U. manual movements (stage 3) ────────────────────────────────────────

echo "U. Manual movements — StockBook, the stock document, its counter document (stage 3)\n";
$uBook    = new \Z77\Module\Article\Stock\StockBook($em);
$uDraft   = static fn(string $kind, array $lines, string $note = 'Testnotiz') => new \Z77\Module\Article\Stock\StockDocumentDraft($kind, $note, 'harness',
    array_map(static fn(array $l) => new \Z77\Module\Article\Stock\StockDocumentLine($l[0], $l[1]), $lines));
$uInvalid = \Z77\Module\Article\Stock\InvalidStockDocumentException::class;
$uOnHand  = static fn(int $variant): int => $fFigures->ofVariant($variant)->onHand;
$uStart   = [$uOnHand($v1), $uOnHand($fV3)];
$uDoc     = $uBook->record($uDraft('receipt', [[$v1, 24000], [$fV3, 750]], '  Lieferung, LS 8812 '));
$uRowsOf  = static fn(?int $id): array => $db->fetchAllAssociative("SELECT * FROM stock_movement WHERE source_type = 'stock-document' AND source_ref = ? ORDER BY id", [(string) $id]);
$uRows    = $uRowsOf($uDoc->getId());
$uHead    = $db->fetchAssociative('SELECT * FROM stock_document WHERE id = ?', [$uDoc->getId()]);
check('U1 a goods receipt: one document (note trimmed, actor) and one movement per line, numbered; kind and note of the document, no reservation, booked = effective = the document\'s moment; the stock rises by it',
    $count('stock_document') === 1 && $uHead['kind'] === 'receipt' && $uHead['note'] === 'Lieferung, LS 8812' && $uHead['actor'] === 'harness' && $uHead['reverses_id'] === null
    && array_map(static fn($m) => [$m['line_ref'], (int) $m['variant_id'], $m['quantity_delta'], $m['reserved_delta'], $m['kind'], $m['reason'], $m['trigger_text'], $m['place_code']], $uRows)
        === [['1', $v1, '24.000', '0.000', 'receipt', 'Lieferung, LS 8812', 'record', 'main'], ['2', $fV3, '0.750', '0.000', 'receipt', 'Lieferung, LS 8812', 'record', 'main']]
    && $uRows[0]['booked_at'] === $uHead['created_at'] && $uRows[0]['effective_at'] === $uHead['created_at'] && [$uOnHand($v1), $uOnHand($fV3)] === [$uStart[0] + 24000, $uStart[1] + 750], json_encode($uRows));
$uBefore = $uOnHand($v1);
$uBook->record($uDraft('correction', [[$v1, -1000], [$v1, 3000]]));
$uBook->record($uDraft('shrinkage', [[$v1, -750]]));
$uBook->record($uDraft('breakage', [[$v1, -2000]]));
$uBook->record($uDraft('opening', [[$v1, 5000]]));
$uBook->record($uDraft('opening', [[$v1, -1500]], 'Übernahmedifferenz'));
$uBook->record($uDraft('receipt', [[$v2, 1000]]));
check('U2 every kind: a correction either way, shrinkage and breakage out, an opening balance in — and out for an import\'s takeover difference (Q8, no kind of its own); an article without «führt Bestand» is booked too (the flag decides what is shown)',
    $uOnHand($v1) === $uBefore + 2000 - 750 - 2000 + 5000 - 1500 && $uOnHand($v2) === 1000 && $count('stock_document') === 7);
$uMoves   = $count('stock_movement');
$uRefused = [];
foreach ([
    'kind'     => $uDraft('stocktake', [[$v1, 1000]]),
    'note'     => $uDraft('receipt', [[$v1, 1000]], '   '),
    'long'     => $uDraft('receipt', [[$v1, 1000]], str_repeat('x', 256)),
    'none'     => $uDraft('receipt', []),
    'zero'     => $uDraft('correction', [[$v1, 1000], [$v1, 0]]),
    'sign in'  => $uDraft('receipt', [[$v1, -1000]]),
    'sign out' => $uDraft('breakage', [[$v1, 1000]]),
    'variant'  => $uDraft('receipt', [[$v1, 1000], [999999, 1000]]),
    'size'     => $uDraft('receipt', [[$v1, 1_000_000_000_000]]),
] as $what => $draft) {
    $e = caught(static fn() => $uBook->record($draft), $uInvalid);
    $uRefused[$what] = $e === null ? null : [array_keys($e->errors), array_keys($e->lineErrors)];
}
check('U3 refused, nothing written: no manual kind, no note, a note too long, no line, quantity 0, a sign against the kind, an unknown article, a quantity beyond the column — each error at its place',
    $uRefused === ['kind' => [['kind'], []], 'note' => [['note'], []], 'long' => [['note'], []], 'none' => [['lines'], []], 'zero' => [[], [1]], 'sign in' => [[], [0]], 'sign out' => [[], [0]], 'variant' => [[], [1]], 'size' => [[], [0]]]
    && $count('stock_document') === 7 && $count('stock_movement') === $uMoves, json_encode($uRefused));
$uE = caught(fn() => $tx->run(function () use ($uBook, $uDraft, $v1) {
    $uBook->record($uDraft('receipt', [[$v1, 1000]]));
    throw new \RuntimeException('the import fails later');
}), \RuntimeException::class);
check('U4 record() JOINS the caller\'s unit of work (a project\'s import): a later failure leaves neither document nor movement',
    $uE?->getMessage() === 'the import fails later' && $count('stock_document') === 7 && $count('stock_movement') === $uMoves);
$uNow     = [$uOnHand($v1), $uOnHand($fV3)];
$uCounter = $uBook->reverse((int) $uDoc->getId(), ' falsche Lieferung ', 'harness');
check('U5 the counter document: a NEW document of kind `correction`, note «Storno Lagerbeleg n: <reason>», every line with the opposite sign; the first document and its movements unchanged; the stock as before the receipt',
    $uCounter->getKind() === 'correction' && $uCounter->getNote() === 'Storno Lagerbeleg ' . $uDoc->getId() . ': falsche Lieferung' && $uCounter->getReverses()?->getId() === $uDoc->getId()
    && array_map(static fn($m) => $m['quantity_delta'], $uRowsOf($uCounter->getId())) === ['-24.000', '-0.750'] && $uRowsOf($uCounter->getId())[0]['trigger_text'] === 'reverse'
    && $db->fetchAssociative('SELECT * FROM stock_document WHERE id = ?', [$uDoc->getId()]) === $uHead && $uRowsOf($uDoc->getId()) === $uRows
    && [$uOnHand($v1), $uOnHand($fV3)] === [$uNow[0] - 24000, $uNow[1] - 750]);
$uMoves = $count('stock_movement');
check('U6 reversed ONCE: a second «Stornieren» is refused and writes nothing; so are no reason, a reason too long for the note, and a document that does not exist',
    caught(static fn() => $uBook->reverse((int) $uDoc->getId(), 'nochmals', 'harness'), \Z77\Module\Article\Stock\StockDocumentReversedException::class) !== null
    && caught(static fn() => $uBook->reverse((int) $uCounter->getId(), ' ', 'harness'), $uInvalid) !== null
    && caught(static fn() => $uBook->reverse((int) $uCounter->getId(), str_repeat('x', 250), 'harness'), $uInvalid) !== null
    && caught(static fn() => $uBook->reverse(999999, 'x', 'harness'), \OutOfBoundsException::class) !== null
    && $count('stock_document') === 8 && $count('stock_movement') === $uMoves);
check('U7 two users at the same moment: the unique key refuses a second counter document in the DATABASE; a counter document can itself be reversed',
    caught(static fn() => $db->executeStatement("INSERT INTO stock_document (kind, note, actor, created_at, reverses_id) VALUES ('correction', 'x', 'x', NOW(), ?)", [$uDoc->getId()]), \Doctrine\DBAL\Exception\UniqueConstraintViolationException::class) !== null
    && $uBook->reverse((int) $uCounter->getId(), 'Storno war falsch', 'harness')->getReverses()?->getId() === $uCounter->getId() && [$uOnHand($v1), $uOnHand($fV3)] === $uNow);
$uOnly  = $articles->create($jDraft('S-9', 'Nur ein Wareneingang', false));
$uOnlyV = (int) $variants->defaultOf($uOnly)->getId();
$uBook->record($uDraft('receipt', [[$uOnlyV, 1000]]));
check('U8 an article whose ONLY movement is a manual one is not deletable (the foreign key — «deaktivieren»)',
    caught(fn() => $articles->delete((int) $uOnly->getId(), $uOnly->getVersion()), \Z77\Module\Article\Services\ArticleInUseException::class) !== null && $uOnHand($uOnlyV) === 1000);
check('U9 Bewegungen finds them: the filters «Wareneingang» and «Korrektur»; the document\'s number is the movement\'s reference; a source filter finds none of them',
    array_unique(array_map(static fn($r) => $r->sourceType, $fMoves(['kind' => 'receipt']))) === ['stock-document'] && count($fMoves(['kind' => 'receipt'])) === 2
    && count($fMoves(['kind' => 'correction'])) === 6 && $fMoves(['kind' => 'receipt'])[0]->sourceRef === (string) $uDoc->getId() && count($fMoves(['sourceType' => 'order'])) === $fShown);
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Article\\Migrations']);
check('U10 diff after the manual movements still reports NO change', $code !== 0 && str_contains($out, 'No changes detected'), trim($out));

// The real actions (Ui\StockDocumentControllerTrait) in a host double: what the window sends and gets back (the request: F604).
$GLOBALS['z77USession'] = [];
\Z77\Core\DI::getInstance()
    ->set('AuthService', fn() => new class {
        public function getCurrentUser(): object { return new class { public function getUserName(): string { return 's.tester'; } }; }
    }, true)
    ->set('CsrfService', fn() => new class {
        public function generateEntityToken(string $context, int|string $id): string { return $context . '-' . $id; }
        public function validateEntityToken(string $token, string $context, int|string $id): bool { return $token === $context . '-' . $id; }
    }, true)
    ->set('SessionManager', fn() => new class {
        public function get(string $k, mixed $default = null): mixed { return $GLOBALS['z77USession'][$k] ?? $default; }
        public function set(string $k, mixed $v): void { $GLOBALS['z77USession'][$k] = $v; }
    }, true);
$uHostOf = static fn() => new class($em) {
    use \Z77\Module\Article\Ui\StockDocumentControllerTrait { addAction as public; lineAction as public; viewAction as public; reverseAction as public; articlePickAction as public; }
    public array $context = [];
    public array $templates = [];
    public array $flashes = [];
    public ?string $redirectedTo = null;
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public function __construct(private UnifiedEntityManager $em)
    {
        $host = $this;
        $this->layoutManager  = new class($host) {
            public function __construct(private object $host) {}
            public function removeSection(string $s): void {}
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->host->templates[] = $path . '/' . $name; }
        };
        $this->messageService = new class($host) {
            public function __construct(private object $host) {}
            public function pushFlash(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
        };
        $this->help = new class { public function attach(mixed ...$a): void {} };
    }
    protected function em(): UnifiedEntityManager { return $this->em; }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->flashes[] = ['error', $text]; return $this->fetch()->setStatus('error'); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
};
/** One request: the action's answer, the host, its commands (name → params) and its data. */
$uCall = static function (string $action, array $get, ?array $post = null, bool $fetch = true) use ($uHostOf): array {
    $_GET = $get;
    $_POST = $post ?? [];
    $GLOBALS['z77UPost']  = $post !== null;
    $GLOBALS['z77UFetch'] = $fetch;
    $host   = $uHostOf();
    $answer = $host->{$action . 'Action'}();
    $read   = static fn(string $p) => $answer instanceof \Z77\Core\Http\Response\FetchResponse ? (new \ReflectionProperty($answer, $p))->getValue($answer) : null;

    return [$host, $read('commands') ?? [], $read('data')];
};
$uNames = static fn(array $commands): array => array_map(static fn(array $c): string => (string) ($c['action'] ?? ''), $commands);

$uDocs = $count('stock_document');
[$uGet]  = $uCall('add', ['kind' => 'receipt', 'article' => 'W-1', '_origin' => 'region:stock-list']);
$uPost   = ['op' => 'save', 'note' => 'LS 9001', 'form_key' => $uGet->context['formKey'], '_origin' => 'region:stock-list', 'rows' => ['0' => ['article' => 'W-1', 'quantity' => '6'], 'n1' => ['article' => 'G-1', 'quantity' => '0.25']]];
$uBefore = $uOnHand($v1);
[$uSave, $uCmds] = $uCall('add', ['kind' => 'receipt'], $uPost);
$uLast   = (int) $db->fetchOne('SELECT MAX(id) FROM stock_document');
check('U11 the window through its real action: GET with the ⋮ article shows its row, stock and identity; a save books both rows (a scripted row key too) as the logged-in user, closes the window, reloads the list it came from and says the number',
    $uGet->templates === ['Backend/StockDocumentController/edit'] && $uGet->context['form']->rows() === [['article' => 'W-1', 'quantity' => '']] && $uGet->context['onHand'] === ['W-1' => $uBefore] && $uGet->context['preset']?->getNumber() === 'W-1'
    && $uNames($uCmds) === ['close-window', 'refresh-region'] && $uSave->flashes === [['success', "Lagerbeleg {$uLast} gebucht — Wareneingang"]]
    && $uOnHand($v1) === $uBefore + 6000 && count($uRowsOf($uLast)) === 2 && $uRowsOf($uLast)[0]['actor'] === 's.tester', json_encode([$uSave->flashes, $uNames($uCmds)]));
[$uTwice, $uCmds] = $uCall('add', ['kind' => 'receipt'], $uPost);
check('U12 the SAME form sent a second time books nothing («schon gebucht»); as a page a booking redirects to Bewegungen; an unknown kind is refused',
    $uTwice->flashes === [['error', 'Diese Lagerbewegung ist schon gebucht — nichts wurde nochmals gebucht.']] && $uCmds === [] && $count('stock_document') === $uDocs + 1 && $uOnHand($v1) === $uBefore + 6000
    && $uCall('add', ['kind' => 'breakage'], ['note' => 'x', 'form_key' => 'fedcba9876543210', 'rows' => [['article' => 'W-1', 'quantity' => '6']]], false)[0]->redirectedTo === '/backend/order/stock-movement/list'
    && $uOnHand($v1) === $uBefore && $uCall('add', ['kind' => 'stocktake'])[0]->flashes === [['error', 'Diese Art von Lagerbewegung gibt es nicht.']]);
[$uBad]  = $uCall('add', ['kind' => 'receipt'], ['op' => 'save', 'note' => '', 'form_key' => 'aaaaaaaaaaaaaaaa', 'rows' => [['article' => 'S-1', 'quantity' => '1']]]);
$uFill   = static fn(string $number): array => $uCall('line', ['value' => $number]);
check('U13 a refusal re-renders the window with the errors and the SAME form key; the window takes no article without «führt Bestand»; a row\'s article fills name, unit and stock, an unknown one EMPTIES them and says so',
    $uBad->templates === ['Backend/StockDocumentController/edit'] && $uBad->context['formKey'] === 'aaaaaaaaaaaaaaaa' && $uBad->context['form']->rowError(0, 'article') === 'Artikel S-1 führt keinen Bestand.' && $uBad->context['form']->error('note') !== ''
    && $uFill('W-1')[2] === ['fill' => ['name' => 'Wein', 'unit' => 'Stk', 'on_hand' => \Z77\Module\Article\Stock\QuantityFormat::of($uBefore)]]
    && $uFill('W-99')[2] === ['fill' => ['name' => '', 'unit' => '', 'on_hand' => '']] && $uFill('W-99')[0]->flashes === [['error', 'Artikel W-99 gibt es nicht.']] && $uFill('')[0]->flashes === []);
[$uPick] = $uCall('articlePick', ['q' => '']);
[, $uPickCmds]   = $uCall('articlePick', [], ['article' => 'W-1', 'target' => 'stock-row-0-article', '_origin' => 'window:3']);
[, $uPickNew]    = $uCall('articlePick', [], ['article' => 'W-1', 'target' => '', '_origin' => 'window:3']);
[$uPickNo]       = $uCall('articlePick', [], ['article' => 'S-1', 'target' => '', '_origin' => 'window:3']);
check('U14 the picker in the stock window: only articles that «führen Bestand», the column «Bestand» instead of a price; a pick fills the row and moves to its quantity, «+ Artikel» adds a row; a service posted by hand is refused',
    array_map(static fn($v) => $v->getNumber(), $uPick->context['rows']) === ['G-1', 'W-1'] && $uPick->context['priceLabel'] === 'Bestand' && $uPick->context['prices'][$v1] === \Z77\Module\Article\Stock\QuantityFormat::of($uBefore)
    && $uNames($uPickCmds) === ['close-modal', 'set-value', 'focus'] && $uNames($uPickNew) === ['add-row'] && $uPickNo->flashes === [['error', 'Artikel S-1 führt keinen Bestand.']], json_encode([$uNames($uPickCmds), $uPickNo->flashes]));
[$uView] = $uCall('view', ['id' => (string) $uLast]);
[$uAsk]  = $uCall('reverse', ['id' => (string) $uLast]);
$uToken  = ['entity_csrf' => $uAsk->context['entityCsrf'], '_origin' => 'region:stock-movement-list'];
[$uEmpty]          = $uCall('reverse', ['id' => (string) $uLast], ['reason' => ''] + $uToken);
[$uForged]         = $uCall('reverse', ['id' => (string) $uLast], ['reason' => 'x', 'entity_csrf' => 'nope']);
[$uDone, $uDoneCm] = $uCall('reverse', ['id' => (string) $uLast], ['reason' => 'doppelt'] + $uToken);
[$uAgain]          = $uCall('reverse', ['id' => (string) $uLast], ['reason' => 'doppelt'] + $uToken);
check('U15 the document and «Stornieren …»: the lines read, the question counts them; no reason and a forged token book nothing; a storno books the counter document, closes and reloads; a second one is refused; the document then names its counter document',
    count($uView->context['movements']) === 2 && $uView->context['reversal'] === null && $uAsk->context['lines'] === 2 && $uEmpty->context['error'] === 'Bitte einen Grund angeben.' && $uForged->flashes[0][0] === 'error'
    && $uNames($uDoneCm) === ['close-window', 'refresh-region'] && str_starts_with($uDone->flashes[0][1], "Lagerbeleg {$uLast} storniert — Gegenbeleg ")
    && $uAgain->flashes === [['error', "Lagerbeleg {$uLast} ist schon storniert — nichts wurde gebucht."]] && $uCall('view', ['id' => (string) $uLast])[0]->context['reversal'] !== null
    && $uCall('view', ['id' => '999999'])[0]->flashes === [['error', 'Lagerbeleg nicht gefunden']], json_encode([$uDone->flashes, $uAgain->flashes]));

// ── G. the go-live step (stage 4) ─────────────────────────────────────────

echo "G. Go-live — «Lager in Betrieb nehmen» (P7b stage 4)\n";
// A source of its own (`golive`) — the orders behind the real one are tests/module-order.php M73–M81.
$gSource = new class($v1, $v2) implements \Z77\Module\Article\Stock\StockSource {
    /** @var array<string, array{0: string, 1: list<StockLineTarget>}> */
    public array $open;
    public array $broken = ['3'];
    public function __construct(int $v1, int $v2)
    {
        $this->open = [
            '1' => ['Termin', [new StockLineTarget('1', $v1, '2'), new StockLineTarget('2', $v2, '1')]],
            '2' => ['Termin', [new StockLineTarget('3', $v1, '-4')]],   // a return in Termin reserves nothing (Q4) — nothing is missing
            '3' => ['Geliefert', [new StockLineTarget('4', $v1, '0', '1.5')]],
            '4' => ['Geliefert', [new StockLineTarget('5', $v1, '0', '3')]],
        ];
    }
    public function sourceType(): string { return 'golive'; }
    public function documents(UnifiedEntityManager $em): array
    {
        return array_map(fn(int|string $ref) => new \Z77\Module\Article\Stock\StockSourceDocument((string) $ref, ...$this->open[$ref]), array_keys($this->open));
    }
    public function noun(int $count): string { return $count === 1 ? 'Lieferung' : 'Lieferungen'; }
    public function resync(UnifiedEntityManager $em, string $actor, array $refs, \Closure $goOn): \Z77\Module\Article\Stock\StockResyncResult
    {
        $taken = $movements = $left = 0;
        $failures = [];
        foreach ($refs as $i => $ref) {
            if (!$goOn()) { $left = count($refs) - $i; break; }
            if (in_array($ref, $this->broken, true)) { $failures[] = ['ref' => $ref, 'message' => 'gesperrt']; continue; }
            $movements += StockLedgers::default($em, $actor)->bringTo(new StockRequest('golive', $ref, \Z77\Module\Article\Stock\StockGoLive::TRIGGER, $actor, $this->open[$ref][1]))->movements;
            $taken++;
        }
        return new \Z77\Module\Article\Stock\StockResyncResult($taken, $movements, $failures, $left);
    }
};
$gLive  = new \Z77\Module\Article\Stock\StockGoLive($em, ['golive' => $gSource]);
$gLine  = static fn(): string => \Z77\Module\Article\Stock\StockPendingGroup::line($gLive->pending());
$gRows  = static fn(): int => (int) $db->fetchOne("SELECT COUNT(*) FROM stock_movement WHERE source_type = 'golive'");
check('G1 pending = the documents whose targets the journal does not hold, by the ledger\'s own rule: a return in Termin is not missing; the words of the source; counting books nothing',
    $gLine() === '1 Lieferung in Termin, 2 in Geliefert' && $gLive->pending()[0]->reserves && !$gLive->pending()[1]->reserves && $gRows() === 0, $gLine());
$gNoTime = $gLive->run('harness', 0.0)['golive'];
check('G2 a run without time left takes nothing and says how many are left — nothing is lost', $gNoTime->taken === 0 && $gNoTime->left === 3 && !$gNoTime->isComplete() && $gLine() === '1 Lieferung in Termin, 2 in Geliefert' && $gRows() === 0);
$gRun = $gLive->run('harness')['golive'];
check('G3 a run takes the rest although one document fails; the failed one STAYS pending (nothing else records «done»)',
    $gRun->taken === 2 && $gRun->movements === 3 && $gRun->failures === [['ref' => '3', 'message' => 'gesperrt']] && !$gRun->isComplete() && $gLine() === '1 Lieferung in Geliefert' && $gRows() === 3, $gLine());
$gSource->broken = [];
$gRun = $gLive->run('harness')['golive'];
check('G4 the repeat takes only that one — then the step is done: nothing pending, a further run does not even ask the source',
    $gRun->taken === 1 && $gRun->movements === 1 && $gRun->isComplete() && $gLive->pending() === [] && $gLive->run('harness') === [] && $gRows() === 4);
$gSource->open['4'] = ['Geliefert', [new StockLineTarget('5', $v1, '0', '1')]];
check('G5 a difference that would bring consumed stock back counts as pending too (the run names it — the reason is the user\'s)', $gLine() === '1 Lieferung in Geliefert');
$gNew = new \Z77\Module\Article\Stock\StockGoLive($em, []);
$gEmpty = clone $gSource;
$gEmpty->open = [];
check('G6 a new installation: no source, or a source without documents — nothing pending, nothing to run',
    $gNew->pending() === [] && $gNew->run('harness') === [] && (new \Z77\Module\Article\Stock\StockGoLive($em, ['golive' => $gEmpty]))->pending() === []
    && \Z77\Module\Article\Stock\StockSources::fromModules(\Z77\Core\DI::getModuleManager()) === []);

// ── V. the measurement of plan §4.3 (500 000 rows) ───────────────────────

echo "V. Measurement — a journal of 500 000 rows (plan §4.3)\n";
// 2 000 stock articles (copies of W-1 by SQL), 250 movements each, spread over the last 250 hours.
$vLimitMs = 1000;   // the answer budget of ONE query of a list page (stage 2, recorded in article.md)
$digits   = '(SELECT 0 AS d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
$cols     = static fn(string $table): array => $db->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME <> ? ORDER BY ORDINAL_POSITION', [$dbName, $table, 'id']);
$vStart   = microtime(true);
$pCols    = $cols('article_product');
$db->executeStatement('INSERT INTO article_product (`' . implode('`, `', $pCols) . '`) SELECT '
    . implode(', ', array_map(static fn(string $c): string => $c === 'name' ? "CONCAT('Messartikel ', LPAD(n.k, 4, '0'))" : "p.`{$c}`", $pCols))
    . " FROM article_product p JOIN (SELECT a.d + 10 * b.d + 100 * c.d + 1000 * e.d AS k FROM {$digits} a, {$digits} b, {$digits} c, {$digits} e WHERE e.d < 2) n WHERE p.id = ?", [(int) $wine->getId()]);
$vCols = $cols('article_variant');
$db->executeStatement('INSERT INTO article_variant (`' . implode('`, `', $vCols) . '`) SELECT '
    . implode(', ', array_map(static fn(string $c): string => match ($c) { 'product_id' => 'np.id', 'number' => "CONCAT('M-', LPAD(np.id, 6, '0'))", default => "v.`{$c}`" }, $vCols))
    . " FROM article_variant v JOIN article_product np ON np.name LIKE 'Messartikel %' WHERE v.id = ?", [$v1]);
$vVariants = (int) $db->fetchOne("SELECT COUNT(*) FROM article_variant WHERE number LIKE 'M-%'");
$db->executeStatement("INSERT INTO stock_movement (variant_id, place_code, quantity_delta, reserved_delta, kind, source_type, source_ref, line_ref, trigger_text, reason, actor, booked_at, effective_at)"
    . " SELECT v.id, 'main', IF(n.k % 5 = 0, 10, -1), IF(n.k % 7 = 0, 1, 0), 'source', 'order', CONCAT('m', n.k), '1', 'lines', NULL, 'measure',"
    . " NOW() - INTERVAL n.k HOUR, NOW() - INTERVAL n.k HOUR"
    . " FROM article_variant v JOIN (SELECT a.d + 10 * b.d + 100 * c.d AS k FROM {$digits} a, {$digits} b, {$digits} c WHERE a.d + 10 * b.d + 100 * c.d < 250) n WHERE v.number LIKE 'M-%'");
$vRows = $count('stock_movement');
printf("  …  %d articles, %d journal rows written in %.1f s\n", $vVariants, $vRows, microtime(true) - $vStart);
$db->fetchAllAssociative('ANALYZE TABLE stock_movement, article_variant, article_product');   // a result set: fetched, else the connection stays busy
/** The best of three runs of $fn in ms (the first warms the buffer pool). */
$vTime = static function (callable $fn): array {
    $best = PHP_FLOAT_MAX;
    $out  = null;
    for ($i = 0; $i < 3; $i++) {
        $t    = hrtime(true);
        $out  = $fn();
        $best = min($best, (hrtime(true) - $t) / 1e6);
    }
    return [$best, $out];
};
$vSearch  = static fn(array $a = []) => new \Z77\Module\Article\Stock\Repositories\StockListSearch(...$a);
$vMSearch = static fn(array $a = []) => new \Z77\Module\Article\Stock\Repositories\StockMovementSearch(...$a);
$vMeasure = [
    'Bestand, page 1 by number (+ count)'   => fn() => [$fJournal->stockList($vSearch(), 0, 50, 'CHF'), $fJournal->countStockList($vSearch())],
    'Bestand, sorted by stock (+ count)'    => fn() => [$fJournal->stockList($vSearch(['sort' => 'on_hand', 'descending' => true]), 0, 50, 'CHF'), $fJournal->countStockList($vSearch(['sort' => 'on_hand']))],
    'Bestand, filter «negativ» (+ count)'   => fn() => [$fJournal->stockList($vSearch(['negativeOnly' => true]), 0, 50, 'CHF'), $fJournal->countStockList($vSearch(['negativeOnly' => true]))],
    'Bestand, last page by number'          => fn() => $fJournal->stockList($vSearch(), 1950, 50, 'CHF'),
    'dated list: on hand of all at a day'   => fn() => $fFigures->onHandAt(new \DateTimeImmutable('-5 days')),
    'figures of 50 articles (article list)' => fn() => $fFigures->of(array_map('intval', $db->fetchFirstColumn("SELECT id FROM article_variant WHERE number LIKE 'M-%' ORDER BY id LIMIT 50"))),
    'Bewegungen, page 1 newest (+ count)'   => fn() => [$fJournal->movements($vMSearch(), 0, 50), $fJournal->countMovements($vMSearch())],
    'Bewegungen, one article (+ count)'     => fn() => [$fJournal->movements($vMSearch(['number' => 'M-000100']), 0, 50), $fJournal->countMovements($vMSearch(['number' => 'M-000100']))],
    'Bewegungen, one day (+ count)'         => fn() => [$fJournal->movements($vMSearch(['period' => [date('Y-m-d', strtotime('-3 days')), date('Y-m-d', strtotime('-3 days'))]]), 0, 50), $fJournal->countMovements($vMSearch(['period' => [date('Y-m-d', strtotime('-3 days')), date('Y-m-d', strtotime('-3 days'))]]))],
];
$vSlow = [];
$vOut  = [];
foreach ($vMeasure as $label => $fn) {
    [$ms, $vOut[$label]] = $vTime($fn);
    printf("  …  %-40s %7.1f ms\n", $label, $ms);
    if ($ms > $vLimitMs) {
        $vSlow[] = sprintf('%s %.0f ms', $label, $ms);
    }
}
$vTop = $vOut['Bestand, sorted by stock (+ count)'][0][0] ?? null;
check('V1 the journal holds 500 000 measurement rows over 2 000 stock articles', $vVariants === 2000 && $vRows >= 500000, "{$vVariants} articles, {$vRows} rows");
check('V2 the answers are right at that size: 2 002 stock articles shown; the stock of a measurement article = 50 × 10 − 200 × 1 = 300; the sort by stock puts the largest first; 50 movements a page',
    ($vOut['Bestand, page 1 by number (+ count)'][1] ?? 0) === 2002 && count($vOut['Bestand, page 1 by number (+ count)'][0]) === 50
    && $vTop !== null && $vTop->figure->onHand === 300000 && count($vOut['Bewegungen, page 1 newest (+ count)'][0]) === 50
    && ($vOut['Bewegungen, one article (+ count)'][1] ?? 0) === 250);
check("V3 every query of a list page answers within {$vLimitMs} ms on 500 000 rows (best of three) — journal only holds (Q1, no balance row)", $vSlow === [], implode(' · ', $vSlow));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
