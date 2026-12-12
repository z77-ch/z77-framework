<?php

/**
 * Restore harness (CLI) — everything about `z77-restore` that can be decided
 * without a database: which source is accepted, which dump is taken out of an
 * archive, and what the service refuses.
 *
 * The database step itself is the one thing NOT covered here: it needs a
 * running MariaDB and a `mysql` binary, so {@see DbRestorerInterface} is faked
 * and the harness asserts WHAT it was handed (file contents, drop flag). The
 * safety backup is switched off for the same reason — it shells out to
 * mysqldump.
 *
 * Run: php tests/backup-restore.php
 */

spl_autoload_register(static function (string $class): void {
    $map = ['Z77\\Shared\\' => __DIR__ . '/../packages/kernel/shared/src/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use Z77\Shared\Backup\BackupHistory;
use Z77\Shared\Backup\BackupRunningException;
use Z77\Shared\Backup\BackupService;
use Z77\Shared\Backup\BackupType;
use Z77\Shared\Backup\DbDumperInterface;
use Z77\Shared\Backup\DbRestorerInterface;
use Z77\Shared\Backup\MysqlDefaultsFile;
use Z77\Shared\Backup\RestoreService;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n"; }
}

/** Fails the check instead of the harness when a throw was expected. */
function throws(string $label, callable $fn, string $needle = ''): void
{
    try {
        $fn();
        check($label . ' (throws)', false);
    } catch (\RuntimeException $e) {
        check($label . ' (throws)', $needle === '' || str_contains($e->getMessage(), $needle));
    }
}

final class FakeRestorer implements DbRestorerInterface
{
    public ?string $sql  = null;
    public ?bool   $drop = null;
    public ?string $binary = null;

    public function restore(#[\SensitiveParameter] array $dbConfig, string $sqlFile, bool $dropExisting = true): void
    {
        $this->sql    = (string)file_get_contents($sqlFile);
        $this->drop   = $dropExisting;
        $this->binary = (string)($dbConfig['mysql'] ?? '');
    }
}

// ── a throw-away project root with a backup tree ───────────────────────────
$root = sys_get_temp_dir() . '/z77-restore-' . bin2hex(random_bytes(4));
mkdir($root . '/backup/db', 0777, true);
mkdir($root . '/backup/full', 0777, true);

$zip = static function (string $path, array $entries): void {
    $archive = new ZipArchive();
    $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $content) {
        $archive->addFromString($name, $content);
    }
    $archive->close();
};

$fullName = '2026-10-09_170846_full.zip';
$dbName   = '2026-10-09_170900_db.zip';

// A full archive as BackupService writes it since 2026-10-09: the tree plus the
// dump — and a second .sql somewhere in the tree, which must NOT win.
$zip($root . '/backup/full/' . $fullName, [
    'database/z77ch.sql'     => "-- the dump\nCREATE TABLE a (i INT);\n",
    'data/framework/x.json'  => '{}',
    'override/legacy/old.sql' => "-- not the dump\n",
]);
// A db archive: one .sql at the root, named after the archive.
$zip($root . '/backup/db/' . $dbName, ['2026-10-09_170900_db.sql' => "-- db type\nCREATE TABLE b (i INT);\n"]);

$service = static function (string $root, ?FakeRestorer $restorer, string $database = 'z77ch'): RestoreService {
    return new RestoreService($root, ['dump' => ['mysql' => 'mysql']], ['name' => $database], $restorer);
};

echo "\nsource resolution\n";
$plain = $service($root, null);
check('archive name resolves inside the backup root', $plain->resolveSource($fullName) === str_replace('\\', '/', $root) . '/backup/full/' . $fullName);
throws('an archive name that is not there', static fn() => $plain->resolveSource('2026-01-01_000000_full.zip'), 'not found in the backup root');
throws('a path outside the pattern that does not exist', static fn() => $plain->resolveSource($root . '/nope.zip'), 'existing file');

file_put_contents($root . '/loose.sql', "-- loose\nCREATE TABLE c (i INT);\n");
file_put_contents($root . '/notes.txt', 'no');
check('a .sql path is accepted as itself', $plain->resolveSource($root . '/loose.sql') === str_replace('\\', '/', $root) . '/loose.sql');
throws('a file that is neither .zip nor .sql', static fn() => $plain->resolveSource($root . '/notes.txt'), 'neither a .zip');
throws('an empty source', static fn() => $plain->resolveSource('  '), 'no source given');

echo "\nwhich dump is read\n";
$fake   = new FakeRestorer();
$result = $service($root, $fake)->restore($fullName, safetyBackup: false);
check('full archive: database/{name}.sql wins over a stray .sql', str_contains((string)$fake->sql, 'the dump'));
check('full archive: the label names the entry', $result['sql'] === 'database/z77ch.sql');
check('full archive: the dump size is reported', $result['bytes'] === strlen("-- the dump\nCREATE TABLE a (i INT);\n"));

$fake = new FakeRestorer();
$service($root, $fake)->restore($dbName, safetyBackup: false);
check('db archive: the single .sql entry is read', str_contains((string)$fake->sql, 'db type'));

$fake = new FakeRestorer();
$service($root, $fake)->restore($root . '/loose.sql', safetyBackup: false);
check('a .sql file is read as it is', str_contains((string)$fake->sql, 'loose'));

echo "\nflags and config\n";
$fake = new FakeRestorer();
$service($root, $fake)->restore($dbName, safetyBackup: false);
check('tables are dropped by default', $fake->drop === true);
$fake = new FakeRestorer();
$service($root, $fake)->restore($dbName, dropExisting: false, safetyBackup: false);
check('--keep-tables reaches the restorer', $fake->drop === false);
check('the client binary comes from the dump block', $fake->binary === 'mysql');

$fake = new FakeRestorer();
(new RestoreService($root, [], ['name' => 'z77ch'], $fake))->restore($dbName, safetyBackup: false);
check('a config without a dump block falls back to mysql', $fake->binary === 'mysql');

echo "\nrefusals\n";
throws(
    'no database configured',
    static fn() => $service($root, new FakeRestorer(), '')->restore($dbName, safetyBackup: false),
    'No database configured'
);

$zip($root . '/backup/full/2026-10-08_120000_full.zip', ['data/x.json' => '{}']);
throws(
    'an archive without any .sql',
    static fn() => $service($root, new FakeRestorer())->restore('2026-10-08_120000_full.zip', safetyBackup: false),
    'carries no .sql dump'
);

$zip($root . '/backup/full/2026-10-07_120000_full.zip', ['a/one.sql' => '-- 1', 'b/two.sql' => '-- 2']);
throws(
    'several .sql and none preferred',
    static fn() => $service($root, new FakeRestorer())->restore('2026-10-07_120000_full.zip', safetyBackup: false),
    'several .sql files'
);

$zip($root . '/backup/db/2026-10-06_120000_db.zip', ['2026-10-06_120000_db.sql' => '']);
throws(
    'an empty dump inside the archive',
    static fn() => $service($root, new FakeRestorer())->restore('2026-10-06_120000_db.zip', safetyBackup: false),
    'is empty'
);

echo "\nhousekeeping\n";
$before = glob(sys_get_temp_dir() . '/z77sql*') ?: [];
$service($root, new FakeRestorer())->restore($fullName, safetyBackup: false);
$after = glob(sys_get_temp_dir() . '/z77sql*') ?: [];
check('the extracted dump is removed again', count($after) <= count($before));

echo "\nlisting\n";
$rows = $plain->sources();
check('db and full archives are listed, newest first', $rows !== [] && $rows[0]['file'] === $dbName);
check('a data archive is not a restore source', !in_array('data', array_column($rows, 'type'), true));

// ── the backup run's own guards (BackupService, not the restore) ─────────
echo "\nbackup run guards\n";
$proj = sys_get_temp_dir() . '/z77-backup-guard-' . bin2hex(random_bytes(4));
mkdir($proj . '/data/framework', 0777, true);
file_put_contents($proj . '/data/framework/x.json', '{}');
mkdir($proj . '/backup/data', 0777, true);
$oldDump   = $proj . '/backup/data/2026-01-01_000000_data.zip.sql';
$oldTmp    = $proj . '/backup/data/2026-01-01_000000_data.zip.tmp';
$freshDump = $proj . '/backup/data/2026-01-02_000000_data.zip.sql';
foreach ([$oldDump, $oldTmp, $freshDump] as $leftover) {
    file_put_contents($leftover, "-- a dump\n");
}
touch($oldDump, time() - 2 * 86400);
touch($oldTmp, time() - 2 * 86400);
$backup = new BackupService($proj, ['retention' => ['data' => 0]]);
$backup->run(BackupType::Data, 'manual');
check('BACKUP-DENY-001: the run seeds the deny file into the backup root', str_contains((string)@file_get_contents($proj . '/backup/.htaccess'), 'Require all denied'));
check('BACKUP-ORPHAN-001: a dump and a .tmp archive of an aborted run, older than a day, are swept', !is_file($oldDump) && !is_file($oldTmp));
check('BACKUP-ORPHAN-001: a fresh one (a run in progress) stays', is_file($freshDump));
file_put_contents($proj . '/backup/.htaccess', "# the operator's own\n");
$backup->run(BackupType::Data, 'manual');
check('BACKUP-DENY-001: seed-once — an existing .htaccess is not touched', (string)file_get_contents($proj . '/backup/.htaccess') === "# the operator's own\n");
$installSrc = (string)file_get_contents(__DIR__ . '/../packages/kernel/core/src/Installer/Install.php');
check('BACKUP-DENY-001: the installer guards backup/ too (DENY_DIRS)', preg_match("~DENY_DIRS\s*=\s*\[[^\]]*'backup'~", $installSrc) === 1);

// ── restore verifies the extracted dump (BACKUP-RESTORE-VERIFY-001) ────────
echo "\nrestore verifies the extracted dump\n";
$corruptName = '2026-10-05_120000_db.zip';
$corruptPath = $root . '/backup/db/' . $corruptName;
$archive     = new ZipArchive();
$archive->open($corruptPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$archive->addFromString('2026-10-05_120000_db.sql', "-- corrupt probe\n" . str_repeat("INSERT INTO t VALUES (1);\n", 200));
$archive->setCompressionName('2026-10-05_120000_db.sql', ZipArchive::CM_STORE);   // stored: the bytes below are the dump
$archive->close();
$raw = (string)file_get_contents($corruptPath);
$at  = strpos($raw, 'INSERT INTO t VALUES (1);', 200);
$raw[$at] = 'X';                                                                  // one flipped byte, sizes unchanged
file_put_contents($corruptPath, $raw);

$fake   = new FakeRestorer();
$before = glob(sys_get_temp_dir() . '/z77sql*') ?: [];
throws(
    'BACKUP-RESTORE-VERIFY-001: a damaged dump entry is refused',
    static fn() => @$service($root, $fake)->restore($corruptName, safetyBackup: false),
    'Restore refused, nothing was dropped'
);
check('BACKUP-RESTORE-VERIFY-001: the restorer was never called (no table touched)', $fake->sql === null && $fake->drop === null);
check('BACKUP-RESTORE-VERIFY-001: the incomplete temporary dump is deleted', count(glob(sys_get_temp_dir() . '/z77sql*') ?: []) <= count($before));
$fake = new FakeRestorer();
$service($root, $fake)->restore($dbName, safetyBackup: false);
check('BACKUP-RESTORE-VERIFY-001: an intact entry passes size + CRC and reaches the restorer', str_contains((string)$fake->sql, 'db type'));

// ── one run per type, private scratch files (BACKUP-LOCK-001) ──────────────
final class RecordingDumper implements DbDumperInterface
{
    /** @var list<string> */
    public array $targets = [];
    public ?int $mode = null;

    public function __construct(private bool $fail = false) {}

    public function dump(#[\SensitiveParameter] array $dbConfig, string $targetSqlFile): void
    {
        $this->targets[] = $targetSqlFile;
        if ($this->fail) {
            throw new \RuntimeException('dump failed on purpose');
        }
        file_put_contents($targetSqlFile, "-- recorded dump\n");
        clearstatcache(true, $targetSqlFile);
        $this->mode = fileperms($targetSqlFile) & 0777;
    }
}

/** True when nobody holds the type lock: take it and give it straight back. */
function lockIsFree(string $lockFile): bool
{
    $handle = @fopen($lockFile, 'c');
    if ($handle === false) {
        return false;
    }
    $free = flock($handle, LOCK_EX | LOCK_NB);
    if ($free) {
        flock($handle, LOCK_UN);
    }
    fclose($handle);

    return $free;
}

echo "\nbackup lock and scratch files\n";
$held = fopen($proj . '/backup/.data.lock', 'c');
flock($held, LOCK_EX | LOCK_NB);
$refused = null;
try {
    $backup->run(BackupType::Data, 'manual');
} catch (BackupRunningException $e) {
    $refused = $e;
}
check('BACKUP-LOCK-001: a second run of the same type is refused while the lock is held', $refused !== null && str_contains($refused->getMessage(), 'already running'));
flock($held, LOCK_UN);
fclose($held);

$countBefore = count($backup->history()->scan(BackupType::Data));
$first  = $backup->run(BackupType::Data, 'manual')->getFileName();
$second = $backup->run(BackupType::Data, 'manual')->getFileName();
check('BACKUP-LOCK-001: the lock is released after a run (the next one goes through)', $first !== '' && $second !== '');
check('BACKUP-LOCK-001: two runs in the same second get two archives, same name format', $first !== $second
    && preg_match(BackupHistory::FILE_PATTERN, $second) === 1
    && count($backup->history()->scan(BackupType::Data)) === $countBefore + 2);

$dumper = new RecordingDumper();
$dbBackup = new BackupService($proj, ['retention' => ['db' => 0]], ['name' => 'z77probe'], $dumper);
$dbBackup->run(BackupType::Db, 'manual');
$dbBackup->run(BackupType::Db, 'manual');
check('BACKUP-LOCK-001: every run dumps into its own scratch file (<final>.zip.<random>.sql)', count($dumper->targets) === 2
    && $dumper->targets[0] !== $dumper->targets[1]
    && preg_match('/_db\.zip\.[0-9a-f]{12}\.sql$/', $dumper->targets[0]) === 1);
check('BACKUP-LOCK-001: the scratch dump is gone after the run', !is_file($dumper->targets[0]) && !is_file($dumper->targets[1]));

$failing = new BackupService($proj, ['retention' => ['db' => 0]], ['name' => 'z77probe'], new RecordingDumper(true));
throws('BACKUP-LOCK-001: a failing run still throws its own error', static fn() => $failing->run(BackupType::Db, 'manual'), 'dump failed on purpose');
check('BACKUP-LOCK-001: the lock is released after an exception too', lockIsFree($proj . '/backup/.db.lock'));

// ── private at creation (BACKUP-PERMS-001) — POSIX modes only ──────────────
echo "\nbackup permissions\n";
if (PHP_OS_FAMILY === 'Windows') {
    echo "  skip POSIX modes (Windows has no group/other bits)\n";
} else {
    $permProj = sys_get_temp_dir() . '/z77-backup-perms-' . bin2hex(random_bytes(4));
    mkdir($permProj . '/data', 0777, true);
    file_put_contents($permProj . '/data/x.json', '{}');
    $permDumper = new RecordingDumper();
    $entry = (new BackupService($permProj, [], ['name' => 'z77probe'], $permDumper))->run(BackupType::Db, 'manual');
    clearstatcache();
    check('BACKUP-PERMS-001: the scratch dump is created 0600', $permDumper->mode === 0600);
    check('BACKUP-PERMS-001: the archive is 0640', (fileperms($permProj . '/backup/db/' . $entry->getFileName()) & 0777) === 0640);
    check('BACKUP-PERMS-001: the type directory has no bits for others', (fileperms($permProj . '/backup/db') & 0007) === 0);
}

// ── fixed excludes of the full archive (BACKUP-SCOPE-001) ───────────────────
echo "\nfixed excludes\n";
$devDirs = ['.git', '.vscode', '.claude'];
foreach ([['vendor'], []] as $configured) {
    $excludes = (new BackupService($proj, ['fullExcludes' => $configured]))->fullExcludes();
    check('BACKUP-SCOPE-001: fullExcludes ' . json_encode($configured) . ' does not bring .git/.vscode/.claude back', array_diff($devDirs, $excludes) === []);
}
$scopeProj = sys_get_temp_dir() . '/z77-backup-scope-' . bin2hex(random_bytes(4));
foreach (['.git' => 'config', '.vscode' => 'sftp.json', '.claude' => 'settings.local.json', 'override' => 'Code.php'] as $sub => $file) {
    mkdir($scopeProj . '/' . $sub, 0777, true);
    file_put_contents($scopeProj . '/' . $sub . '/' . $file, 'x');
}
$scopeEntry = (new BackupService($scopeProj, ['fullExcludes' => ['vendor']]))->run(BackupType::Full, 'manual');
$scopeZip   = new ZipArchive();
$scopeNames = [];
if ($scopeZip->open($scopeProj . '/backup/full/' . $scopeEntry->getFileName()) === true) {
    for ($i = 0; $i < $scopeZip->numFiles; $i++) {
        $scopeNames[] = (string)$scopeZip->getNameIndex($i);
    }
    $scopeZip->close();
}
check('BACKUP-SCOPE-001: the full archive carries the project files', in_array('override/Code.php', $scopeNames, true));
check('BACKUP-SCOPE-001: and no .git, .vscode or .claude, although the configured list omits them',
    array_filter($scopeNames, static fn(string $n): bool => preg_match('~^\.(git|vscode|claude)/~', $n) === 1) === []);

// ── the mysql option file (BACKUP-MYSQL-OPTIONS-001) ───────────────────────
/** Reads one option value back the way the MySQL/MariaDB client does (outer quotes, then the escapes). */
function mysqlOptionValue(string $line): string
{
    $value = trim(substr($line, strpos($line, '=') + 1));
    if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
        $value = substr($value, 1, -1);
    }
    $out = '';
    for ($i = 0, $n = strlen($value); $i < $n; $i++) {
        if ($value[$i] === '\\' && $i < $n - 1) {
            $c = $value[++$i];
            $out .= match ($c) {
                'n' => "\n", 't' => "\t", 'r' => "\r", 'b' => "\x08", 's' => ' ',
                '"' => '"', "'" => "'", '\\' => '\\',
                default => '\\' . $c,
            };
        } else {
            $out .= $value[$i];
        }
    }

    return $out;
}

echo "\nmysql option file\n";
$password = 'p\n#"x\s\\';   // a literal backslash-n, a hash, a quote, backslash-s, a trailing backslash
$lines    = explode("\n", MysqlDefaultsFile::render(['host' => 'db.local', 'port' => 3307, 'user' => 'u\ser', 'password' => $password]));
$byKey    = [];
foreach ($lines as $line) {
    if (str_contains($line, '=')) {
        $byKey[strstr($line, '=', true)] = $line;
    }
}
check('BACKUP-MYSQL-OPTIONS-001: the password with backslash sequences reads back literally', mysqlOptionValue($byKey['password'] ?? '') === $password);
check('BACKUP-MYSQL-OPTIONS-001: the user reads back literally too (one encoder for every value)', mysqlOptionValue($byKey['user'] ?? '') === 'u\ser');
check('BACKUP-MYSQL-OPTIONS-001: every value is double-quoted (a # cannot start a comment)', str_starts_with($byKey['password'] ?? '', 'password="')
    && str_starts_with($byKey['host'] ?? '', 'host="') && ($byKey['port'] ?? '') === 'port="3307"');
foreach (["line\nbreak", "carriage\rreturn", "nul\0byte"] as $bad) {
    $refusedValue = false;
    try {
        MysqlDefaultsFile::render(['host' => 'localhost', 'user' => 'u', 'password' => $bad]);
    } catch (\InvalidArgumentException $e) {
        $refusedValue = !str_contains($e->getMessage(), $bad);
    }
    check('BACKUP-MYSQL-OPTIONS-001: a control character is refused, the value stays out of the message (' . json_encode($bad) . ')', $refusedValue);
}

// ── clean up ───────────────────────────────────────────────────────────────
$rm = static function (string $dir) use (&$rm): void {
    foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $item) {
        $path = $dir . '/' . $item;
        is_dir($path) ? $rm($path) : @unlink($path);
    }
    @rmdir($dir);
};
$rm($root);
$rm($proj);
if (isset($permProj)) {
    $rm($permProj);
}
$rm($scopeProj);

echo "\n{$pass} ok, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
