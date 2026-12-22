<?php

/**
 * module-contact harness (CLI) — a contact with n typed addresses (plan §4a,
 * the P1 exit criterion) against a REAL MariaDB (ADR-039 decision 16),
 * throwaway schema per run, created by the module's own MIGRATION through
 * the `z77-db` application (never `SchemaTool`): the harness proves the
 * migration as much as the module.
 *
 * What is load-bearing here:
 *
 *   - `migrate` on an empty database creates `contact`, `address` and
 *     `contact_address` in `utf8mb4_unicode_ci` / InnoDB (decisions 17, 18),
 *     a second `migrate` is a no-op and `diff` reports NO change afterwards —
 *     the mapping and the migration agree;
 *   - the address-type seed (four rows) passes its validator, resolves by
 *     code — deactivated still resolves — and an unknown code is refused;
 *   - a contact with three typed addresses is written in ONE `save()` and
 *     read back through a fresh `UnifiedEntityManager` with every field
 *     (umlauts included); two links may share one address row, and the row
 *     goes only with its last link;
 *   - validation: required fields by kind, ISO language and country, the
 *     zip format per country; a failed save writes nothing;
 *   - the reference rule (ADR-043 decision 19): a new link needs an ACTIVE
 *     type, an existing link keeps a deactivated one, no delete of a type or
 *     a contact anywhere — service, master data, backend traits;
 *   - the list search finds by company, name (either order) and e-mail;
 *   - the list limit comes from contactConfig `contactListLimit` (default
 *     200), a project override wins, anything but a positive int throws;
 *   - the deprecated newsletter consent (ADR-063): off every form, still accepted by the
 *     service, gone with a changed e-mail address; and the read API for a mailing (`activeMailRows()`,
 *     `mailRowsByType()`): scalar rows, one query each;
 *   - the contact groups (contact-groups-bauplan.md stage 1, data side): the
 *     tree, its validator and draft offline (I); create / rename / move /
 *     delete, `setGroups()` and the DISTINCT `memberTotals()` against the
 *     database (J); the tree screen searches like a list (KT, owner
 *     2026-12-09 — `ContactGroupListing`, the shared `TreeSearch`);
 *   - the sections other modules add to the dialog (SE, ADR-063 decision 20): the registry
 *     `contactSections`, a section that throws, the markup, `refresh()`.
 *
 * Run: php tests/module-contact.php
 * Needs what tests/persistence-doctrine.php needs (vendor/ with Doctrine, a
 * reachable MariaDB, credentials in `%USERPROFILE%\.z77\mariadb.txt` or
 * Z77_TEST_DB_*). Nothing is written into the repository; the schema
 * `z77test_<random>` and the temp installation are removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-contact: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Contact\Entities\Address;
use Z77\Module\Contact\Entities\AddressType;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Entities\ContactGroup;
use Z77\Module\Contact\Entities\ContactGroupMember;
use Z77\Module\Contact\Entities\ContactKind;
use Z77\Module\Contact\Repositories\AddressTypeRepository;
use Z77\Module\Contact\Repositories\ContactAddressRepository;
use Z77\Module\Contact\Repositories\ContactRepository;
use Z77\Module\Contact\Services\AddressTypeCodeChangedException;
use Z77\Module\Contact\Services\AddressTypeMasterData;
use Z77\Module\Contact\Services\AddressTypes;
use Z77\Module\Contact\Services\ContactGroupDraft;
use Z77\Module\Contact\Services\ContactGroupInUseException;
use Z77\Module\Contact\Services\ContactGroupService;
use Z77\Module\Contact\Services\ContactGroupTree;
use Z77\Module\Contact\Services\ContactService;
use Z77\Module\Contact\Services\InvalidAddressException;
use Z77\Module\Contact\Services\InvalidContactException;
use Z77\Module\Contact\Services\InvalidContactGroupException;
use Z77\Module\Contact\Ui\AddressTypeControllerTrait;
use Z77\Module\Contact\Ui\ContactControllerTrait;
use Z77\Module\Contact\Ui\ContactForm;
use Z77\Module\Contact\Validators\AddressTypeValidator;
use Z77\Module\Contact\Validators\AddressValidator;
use Z77\Module\Contact\Validators\ContactGroupValidator;
use Z77\Module\Contact\Validators\ContactValidator;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;

$pass = 0;
$fail = 0;

/** $detail (what was seen) is printed under a FAIL only — a check passes it to make a failure readable. */
function check(string $label, bool $ok, mixed $detail = null): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n" . (is_string($detail) && $detail !== '' ? "       got: {$detail}\n" : ''); }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

function throws(callable $fn, string $class): bool
{
    return caught($fn, $class) !== null;
}

// ── credentials: never in the repository ─────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (str_starts_with($line, $credentials['user'] . '=')) {
            $credentials['password'] = substr($line, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '') {
    fwrite(STDERR, "module-contact: no database password — %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD.\n");
    exit(2);
}

// ── throwaway schema (deliberately NOT in our collation) and installation ─

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-contact-' . getmypid();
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

// The REAL package is the module's source path: its config announces the
// entities, its res/migrations holds the migration, its data/ the seed.
$package = str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-contact'));
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n"
    . "'Z77\\\\Module\\\\Contact\\\\' => ['sourcePaths' => ['{$package}']],\n"
    . "]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'contact', 'modules' => ['contact' => []]];");
$write('config/client/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");   // ContactForm reads it (E13e)
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
// Seed the way the installer does: `*.default.json` → `data/…` with the marker stripped.
@mkdir($base . '/data/framework/contact', 0777, true);
copy($package . '/data/framework/contact/address_types.default.json', $base . '/data/framework/contact/address_types.json');

/**
 * The DI wiring Bootstrap::__construct() + pullUpServices() do, reduced to
 * what the drivers and the CLI read. Calling it again is the «fresh
 * request»: a new UnifiedEntityManager, a new Doctrine EntityManager, an
 * empty Identity Map — what is read afterwards comes from the database.
 */
$wireDi = static function () use ($base): UnifiedEntityManager {
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        // ContactForm (E13e) reads the default language and the site's languages.
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return DI::getUnifiedEntityManager();
};
$wireDi();

$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$tables    = fn() => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$tableInfo = fn(string $table) => $db->fetchAssociative('SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, $table]);
$count     = fn(string $table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");

/** Runs one z77-db command in-process on a fresh application; returns [exit code, output]. */
$run = static function (array $input): array {
    $app = MigrationsApplication::create(
        DoctrineBootstrap::buildEntityManager(),
        MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
        DI::getCacheManager()->generatedPhp(),
        MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new BufferedOutput();
    $code = $app->run(new ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration (z77-db migrate on an empty database)\n";
$config = DI::getModuleManager()->getModuleConfig('contact');
check('A0 the module config announces exactly the five Doctrine entities (the group tree and its membership since 2026-12-07)', $config?->get('doctrineEntities') === [Contact::class, Address::class, ContactAddress::class, ContactGroup::class, ContactGroupMember::class]);
$dirs = MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder());
check('A1 the module\'s res/migrations is collected under Z77\\Module\\Contact\\Migrations', ($dirs['Z77\\Module\\Contact\\Migrations'] ?? '') === $package . '/res/migrations');
check('A2 the database is empty', $tables() === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A3 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
check('A4 … migrated up to the newest module migration (the package one runs first, by timestamp)', str_contains($out, 'Z77\\Module\\Contact\\Migrations\\Version20261209150000'));
check('A5 contact, address, contact_address, contact_group, contact_group_member exist (plus number_range and the metadata table)', $tables() === ['address', 'contact', 'contact_address', 'contact_group', 'contact_group_member', 'number_range', MigrationsApplication::STORAGE_TABLE]);
$allUnicode = true;
foreach (['contact', 'address', 'contact_address', 'contact_group', 'contact_group_member'] as $table) {
    $info = $tableInfo($table);
    $allUnicode = $allUnicode && ($info['TABLE_COLLATION'] ?? '') === 'utf8mb4_unicode_ci' && ($info['ENGINE'] ?? '') === 'InnoDB';
}
check('A6 every module table is utf8mb4_unicode_ci and InnoDB although the database default is general_ci', $allUnicode);
$columns = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLLATION_NAME IS NOT NULL', [$dbName, 'contact']);
check('A7 … and so is every string column of contact', $columns !== [] && count(array_unique($columns)) === 1 && reset($columns) === 'utf8mb4_unicode_ci');
$fks = $db->fetchFirstColumn('SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY 1', [$dbName, 'contact_address']);
check('A8 contact_address has foreign keys to address and contact — and none to the file-based type', $fks === ['address', 'contact']);
[$code, $out] = $run(['command' => 'migrate']);
check('A9 a second migrate is a no-op', $code === 0 && str_contains($out, 'Already at the latest version'));
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Contact\\Migrations']);
check('A10 diff after migrate reports NO change — mapping and migration agree', $code !== 0 && str_contains($out, 'No changes detected') && count(glob($package . '/res/migrations/Version*.php')) === 6);
[$code, $out] = $run(['command' => 'status']);
check('A11 status lists the module namespace and seven executed migrations (package, the first, the address e-mail/phone, the Briefanrede, the newsletter consent, the contact groups, the group «Kürzel»)', $code === 0 && str_contains($out, 'Z77\\Module\\Contact\\Migrations') && preg_match('/\| Executed\s+\|\s+7\s+\|/', $out) === 1);
$addrColumns = $db->fetchAllAssociativeIndexed("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'address' AND COLUMN_NAME IN ('email', 'phone')", [$dbName]);
$upOf = (static fn(string $s) => substr($s, strpos($s, 'function up'), strpos($s, 'function down') - strpos($s, 'function up')))(file_get_contents($package . '/res/migrations/Version20261022160000.php'));
check('A12 the address e-mail and phone (owner 2026-10-22, Version20261022160000, schema only): address.email VARCHAR(190) / address.phone VARCHAR(40), NOT NULL DEFAULT \'\' — every existing address reads «none»',
    ($addrColumns['email']['COLUMN_TYPE'] ?? '') === 'varchar(190)' && ($addrColumns['phone']['COLUMN_TYPE'] ?? '') === 'varchar(40)'
    && ($addrColumns['email']['IS_NULLABLE'] ?? '') === 'NO' && ($addrColumns['phone']['IS_NULLABLE'] ?? '') === 'NO'
    && in_array($addrColumns['email']['COLUMN_DEFAULT'] ?? null, ["''", ''], true) && in_array($addrColumns['phone']['COLUMN_DEFAULT'] ?? null, ["''", ''], true)
    && !str_contains($upOf, 'UPDATE') && !str_contains($upOf, 'DROP'));
$letterColumn = $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'address' AND COLUMN_NAME = 'letter_salutation'", [$dbName]) ?: [];
check('A13 the Briefanrede (owner 2026-11-13, Version20261113150000, schema only): address.letter_salutation VARCHAR(120) NOT NULL DEFAULT \'\' — every existing address reads «none» (the default greeting)',
    ($letterColumn['COLUMN_TYPE'] ?? '') === 'varchar(120)' && ($letterColumn['IS_NULLABLE'] ?? '') === 'NO' && in_array($letterColumn['COLUMN_DEFAULT'] ?? null, ["''", ''], true));
$consentColumns = $db->fetchAllAssociativeIndexed("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'contact' AND COLUMN_NAME IN ('newsletter_consent_source', 'newsletter_consent_at')", [$dbName]);
$consentUp = (static fn(string $s) => substr($s, strpos($s, 'function up'), strpos($s, 'function down') - strpos($s, 'function up')))(file_get_contents($package . '/res/migrations/Version20261206140000.php'));
check('A14 the newsletter consent of a contact (owner 2026-12-06, Q1, Version20261206140000, schema only): contact.newsletter_consent_source VARCHAR(190) NOT NULL DEFAULT \'\' and contact.newsletter_consent_at DATETIME NULL — every existing contact reads «no consent»; expand only',
    ($consentColumns['newsletter_consent_source']['COLUMN_TYPE'] ?? '') === 'varchar(190)' && ($consentColumns['newsletter_consent_source']['IS_NULLABLE'] ?? '') === 'NO'
    && in_array($consentColumns['newsletter_consent_source']['COLUMN_DEFAULT'] ?? null, ["''", ''], true)
    && ($consentColumns['newsletter_consent_at']['COLUMN_TYPE'] ?? '') === 'datetime' && ($consentColumns['newsletter_consent_at']['IS_NULLABLE'] ?? '') === 'YES'
    && !str_contains($consentUp, 'UPDATE') && !str_contains($consentUp, 'DROP'));
$groupFks  = $db->fetchAllKeyValue('SELECT COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY COLUMN_NAME', [$dbName, 'contact_group']);
$memberFks = $db->fetchAllKeyValue('SELECT COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY COLUMN_NAME', [$dbName, 'contact_group_member']);
$uniqueCols = $db->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'contact_group_member' AND INDEX_NAME = ? AND NON_UNIQUE = 0 ORDER BY SEQ_IN_INDEX", [$dbName, ContactGroupMember::UNIQUE_CONTACT_GROUP]);
$cascades  = (int) $db->fetchOne("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME IN ('contact_group', 'contact_group_member') AND DELETE_RULE <> 'RESTRICT'", [$dbName]);
$groupsUp  = (static fn(string $s) => substr($s, strpos($s, 'function up'), strpos($s, 'function down') - strpos($s, 'function up')))(file_get_contents($package . '/res/migrations/Version20261207150000.php'));
check('A15 the contact groups (owner 2026-12-07, Version20261207150000, schema only): contact_group.parent_id → contact_group, contact_group_member.contact_id → contact and .contact_group_id → contact_group, unique on (contact_id, contact_group_id), no ON DELETE CASCADE; expand only',
    $groupFks === ['parent_id' => 'contact_group'] && $memberFks === ['contact_group_id' => 'contact_group', 'contact_id' => 'contact']
    && $uniqueCols === ['contact_id', 'contact_group_id'] && $cascades === 0
    && !str_contains($groupsUp, 'UPDATE') && !str_contains($groupsUp, 'DROP') && !str_contains($groupsUp, 'INSERT'));
$codeColumn = $db->fetchAssociative("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'contact_group' AND COLUMN_NAME = 'code'", [$dbName]) ?: [];
$codeIndex  = $db->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'contact_group' AND INDEX_NAME = ? AND NON_UNIQUE = 0", [$dbName, ContactGroup::UNIQUE_CODE]);
$codeUp     = (static fn(string $s) => substr($s, strpos($s, 'function up'), strpos($s, 'function down') - strpos($s, 'function up')))(file_get_contents($package . '/res/migrations/Version20261209150000.php'));
check('A16 the group «Kürzel» (owner 2026-12-09, Version20261209150000, schema only): contact_group.code VARCHAR(8) NULL DEFAULT NULL (every existing group reads «none»), the unique index uniq_contact_group_code on it, unicode_ci (case-insensitive); expand only',
    ($codeColumn['COLUMN_TYPE'] ?? '') === 'varchar(8)' && ($codeColumn['IS_NULLABLE'] ?? '') === 'YES' && in_array($codeColumn['COLUMN_DEFAULT'] ?? 'x', [null, 'NULL'], true)
    && ($codeColumn['COLLATION_NAME'] ?? '') === 'utf8mb4_unicode_ci' && $codeIndex === ['code'] && ContactGroup::CODE_LENGTH === 8
    && !str_contains($codeUp, 'UPDATE') && !str_contains($codeUp, 'DROP') && !str_contains($codeUp, 'INSERT'));


// ── B. address types: seed, lookup, reference rule (read side) ───────────

echo "B. Address types (file-based seed)\n";
$em    = $wireDi();
$types = $em->getRepository(AddressType::class);
check('B1 convention repository resolves', $types instanceof AddressTypeRepository);
check('B2 five seed rows: main, invoice, delivery, regional, newsletter («Newsletter», owner 2026-10-22) — in that order', array_map(fn(AddressType $t) => $t->getCode(), $types->allInOrder()) === ['main', 'invoice', 'delivery', 'regional', 'newsletter']
    && $types->findByCode('newsletter')?->getLabel() === 'Newsletter');
check('B3 every seed row is active and passes its validator', array_reduce($types->allInOrder(), fn($ok, AddressType $t) => $ok && $t->isActive() && (new AddressTypeValidator($t, $types))->isValid(), true));
check('B4 labels are German with umlauts intact (UTF-8, no BOM)', $types->findByCode('invoice')?->getLabel() === 'Rechnungsadresse');
$lookup = AddressTypes::from($em);
check('B5 labelOf() by code, case- and space-insensitive', $lookup->labelOf(' Invoice ') === 'Rechnungsadresse');
check('B6 labelOf() never throws — the raw code for a missing row', $lookup->labelOf('nope') === 'nope');
check('B7 active() offers all five, all() is keyed by code', count($lookup->active()) === 5 && array_keys($lookup->all()) === ['main', 'invoice', 'delivery', 'regional', 'newsletter']);
check('B8 there is no resolve() that throws — it arrives with the snapshot consumer (P3)', !method_exists(AddressTypes::class, 'resolve'));
$v = new AddressTypeValidator(new AddressType(['code' => 'MAIN', 'label' => 'Doppelt']), $types);
check('B9 duplicate code refused (setter lower-cases)', !$v->isValid() && $v->hasFieldError('code'));
$v = new AddressTypeValidator(new AddressType(['code' => '1st', 'label' => 'x']), $types);
check('B10 code starting with a digit refused', !$v->isValid() && $v->hasFieldError('code'));
$v = new AddressTypeValidator(new AddressType(['code' => 'ok-code', 'label' => '']), $types);
check('B11 empty label refused', !$v->isValid() && $v->hasFieldError('label'));

// ── C. a contact with n typed addresses — one save, one flush ────────────

echo "C. Contact with n typed addresses (the P1 exit criterion)\n";
$service = new ContactService($em);
$muster  = new Contact(['kind' => 'organisation', 'company' => 'Müller & Söhne AG', 'first_name' => 'Ursula', 'last_name' => 'Müller', 'language' => 'DE', 'email' => 'Info@Mueller.ch', 'phone' => '+41 44 123 45 67']);
check('C0 setters normalize language (lower) — e-mail lower-casing is the body cleaner\'s job', $muster->getLanguage() === 'de');
$main = new ContactAddress($muster, 'main', new Address(['salutation' => 'Firma', 'name' => 'Müller & Söhne AG', 'street' => 'Bahnhofstrasse', 'house_no' => '1', 'zip' => '8001', 'city' => 'Zürich', 'country' => 'ch']));
check('C1 the constructor points back to the contact but does NOT attach', $main->getContact() === $muster && $muster->getAddresses() === []);
$muster->addAddress($main);
$muster->addAddress(new ContactAddress($muster, 'invoice', new Address(['name' => 'Müller & Söhne AG', 'address_row' => 'Buchhaltung', 'street' => 'Postfach', 'zip' => '8021', 'city' => 'Zürich', 'email' => ' buchhaltung@mueller.ch ', 'phone' => ' 044 123 45 00 '])));
$muster->addAddress(new ContactAddress($muster, 'delivery', new Address(['salutation' => 'Herr', 'first_name' => 'Peter', 'name' => 'Müller', 'street' => 'Industriestrasse', 'house_no' => '12a', 'zip' => '8600', 'city' => 'Dübendorf']), 'Lager Ost'));
check('C2 three links attached; country is upper-cased at the setter', count($muster->getAddresses()) === 3 && $main->getAddress()->getCountry() === 'CH');
check('C3 nothing written before save()', $count('contact') === 0 && $count('address') === 0 && $count('contact_address') === 0);
$service->save($muster);
check('C4 one save(): contact, three addresses, three links have ids', $muster->getId() !== null && $count('contact') === 1 && $count('address') === 3 && $count('contact_address') === 3
    && array_reduce($muster->getAddresses(), fn($ok, ContactAddress $l) => $ok && $l->getId() !== null && $l->getAddress()->getId() !== null, true));
$musterId = $muster->getId();

$em2   = $wireDi();   // fresh request: new EntityManager, empty Identity Map
$repo  = $em2->getRepository(Contact::class);
$links = $em2->getRepository(ContactAddress::class);
check('C5 convention repositories resolve on the Doctrine side', $repo instanceof ContactRepository && $links instanceof ContactAddressRepository);
$read = $repo->find($musterId);
check('C6 the contact reads back with every field, umlauts intact', $read !== null && $read->getCompany() === 'Müller & Söhne AG' && $read->isOrganisation() && $read->getKind() === ContactKind::Organisation->value && $read->getLastName() === 'Müller' && $read->getPhone() === '+41 44 123 45 67' && $read->isActive());
$readLinks = $links->findByContact($read);
check('C7 three typed addresses in creation order: main, invoice, delivery', array_map(fn(ContactAddress $l) => $l->getTypeCode(), $readLinks) === ['main', 'invoice', 'delivery']);
check('C8 the link title travels («Lager Ost» on the delivery address)', $readLinks[2]->getTitle() === 'Lager Ost' && $readLinks[0]->getTitle() === '');
check('C9 address fields round-trip (addressee, row, house number, zip, city)', $readLinks[1]->getAddress()->getAddressRow() === 'Buchhaltung' && $readLinks[2]->getAddress()->getHouseNo() === '12a' && $readLinks[2]->getAddress()->getFirstName() === 'Peter' && $readLinks[0]->getAddress()->getZip() === '8001' && $readLinks[0]->getAddress()->getCity() === 'Zürich');
check('C9b the address\'s own e-mail and phone (2026-10-22) round-trip, trimmed at the setter; an address without them reads \'\'',
    $readLinks[1]->getAddress()->getEmail() === 'buchhaltung@mueller.ch' && $readLinks[1]->getAddress()->getPhone() === '044 123 45 00'
    && $readLinks[0]->getAddress()->getEmail() === '' && $readLinks[0]->getAddress()->getPhone() === '');
check('C10 the inverse side sees the same three links', count($read->getAddresses()) === 3);
check('C11 every link type resolves through AddressTypes', array_map(fn(ContactAddress $l) => AddressTypes::from($em2)->labelOf($l->getTypeCode()), $readLinks) === ['Hauptadresse', 'Rechnungsadresse', 'Lieferadresse']);
check('C12 displayName: company with the contact person in brackets', $read->displayName() === 'Müller & Söhne AG (Müller Ursula)');
check('C13 Address::oneLine()', $readLinks[0]->getAddress()->oneLine() === 'Bahnhofstrasse 1, 8001 Zürich');
$addressRef = new \ReflectionClass(Address::class);
check('C13b the addresses are fetch-joined — no lazy proxy left uninitialised (the list\'s N+1)', array_reduce($readLinks, fn($ok, ContactAddress $l) => $ok && !$addressRef->isUninitializedLazyObject($l->getAddress()), true));

echo "C. … a person\n";
$anna = new Contact(['kind' => 'person', 'first_name' => 'Anna', 'last_name' => 'Ébauche', 'language' => 'fr', 'email' => 'anna@example.ch']);
$anna->addAddress(new ContactAddress($anna, 'main', new Address(['salutation' => 'Madame', 'first_name' => 'Anna', 'name' => 'Ébauche', 'street' => 'Rue du Lac', 'house_no' => '3', 'zip' => '1003', 'city' => 'Lausanne'])));
(new ContactService($em2))->save($anna);
$em3  = $wireDi();
$repo = $em3->getRepository(Contact::class);
check('C14 a person saves with one address', $anna->getId() !== null && count($em3->getRepository(ContactAddress::class)->findByContact($repo->find($anna->getId()))) === 1);
check('C15 displayName for a person: «Last First»', $repo->find($anna->getId())->displayName() === 'Ébauche Anna');
$noName = new Contact(['kind' => 'person', 'first_name' => 'Ohne', 'language' => 'de']);
$e      = caught(fn() => (new ContactService($em3))->save($noName), InvalidContactException::class);
check('C17 a person without a last name is refused by save()', $e !== null && $e->validator->hasFieldError('last_name') && $noName->getId() === null);
check('C18 … and nothing was written', $count('contact') === 2);

echo "C. … search (Doctrine-only SQL behind the unified API)\n";
$em4 = $wireDi();
$repo = $em4->getRepository(Contact::class);
$names = fn(array $rows) => array_map(fn(Contact $c) => $c->displayName(), $rows);
check('C20 empty query: everything, sorted by the shown name (É before M under unicode_ci)', $names($repo->search('', 50)) === ['Ébauche Anna', 'Müller & Söhne AG (Müller Ursula)'] && $repo->countMatching('') === 2);
check('C21 by company fragment, case-insensitive', $names($repo->search('söhne', 50)) === ['Müller & Söhne AG (Müller Ursula)']);
check('C22 by «First Last» and by «Last First»', $names($repo->search('Anna Ébauche', 50)) === ['Ébauche Anna'] && $names($repo->search('Ébauche Anna', 50)) === ['Ébauche Anna']);
check('C23 by e-mail', $names($repo->search('anna@example', 50)) === ['Ébauche Anna']);
check('C24 no match → empty, count 0', $repo->search('nobody', 50) === [] && $repo->countMatching('nobody') === 0);
check('C26 limit is honoured, count still says how many match', count($repo->search('', 1)) === 1 && $repo->countMatching('') === 2);
$grouped = $em4->getRepository(ContactAddress::class)->findForContacts($repo->search('', 50));
check('C27 findForContacts groups the links of several contacts by contact id (link order), one query, addresses loaded', array_keys($grouped) === [$musterId, $anna->getId()] && count($grouped[$musterId]) === 3 && count($grouped[$anna->getId()]) === 1
    && array_reduce(array_merge(...array_values($grouped)), fn($ok, ContactAddress $l) => $ok && !$addressRef->isUninitializedLazyObject($l->getAddress()), true));
check('C27b findForContacts([]) is [] without a query', $em4->getRepository(ContactAddress::class)->findForContacts([]) === []);

echo "C. … LIKE wildcards and the escape character are literal (ESCAPE '!')\n";
$svc4 = new ContactService($em4);
foreach (['A_B', 'A%B', 'A!B', 'AxB', 'A\\B'] as $company) {
    $svc4->save(new Contact(['kind' => 'organisation', 'company' => $company, 'language' => 'de']));
}
$found = fn(string $q) => array_map(fn(Contact $c) => $c->getCompany(), array_filter($repo->search($q, 50), fn(Contact $c) => str_starts_with($c->getCompany(), 'A')));
check('C28 «_» matches only A_B (not AxB)', array_values($found('_')) === ['A_B']);
check('C29 «%» matches only A%B', array_values($found('%')) === ['A%B']);
check('C30 «!» (the escape character itself) matches only A!B', array_values($found('!')) === ['A!B']);
check('C31 a backslash matches only A\\B', array_values($found('\\')) === ['A\\B']);
check('C32 «A_» and «!B» narrow as literals', array_values($found('A_')) === ['A_B'] && array_values($found('!B')) === ['A!B'] && $repo->countMatching('%') === 1);
foreach ($repo->search('A', 50) as $c) {
    if (preg_match('/^A.B$/', $c->getCompany())) { $db->executeStatement('DELETE FROM contact WHERE id = ?', [$c->getId()]); }
}

// ── D. validation ────────────────────────────────────────────────────────

echo "D. Validation\n";
$em5     = $wireDi();
$service = new ContactService($em5);
$refusedContact = function (array $row, string $field) use ($service): bool {
    $e = caught(fn() => $service->save(new Contact($row)), InvalidContactException::class);
    return $e !== null && $e->validator->hasFieldError($field);
};
check('D1 organisation without company → company', $refusedContact(['kind' => 'organisation', 'last_name' => 'X', 'language' => 'de'], 'company'));
check('D2 person without last name → last_name', $refusedContact(['kind' => 'person', 'company' => 'X', 'language' => 'de'], 'last_name'));
check('D3 person with last name but no company passes the validator', (new ContactValidator(new Contact(['kind' => 'person', 'last_name' => 'X', 'language' => 'de'])))->isValid());
check('D4 organisation with company but no name passes', (new ContactValidator(new Contact(['kind' => 'organisation', 'company' => 'X', 'language' => 'de'])))->isValid());
check('D5 unknown kind → kind', $refusedContact(['kind' => 'robot', 'last_name' => 'X', 'language' => 'de'], 'kind'));
check('D6 language «deu» → language; empty → language', $refusedContact(['kind' => 'person', 'last_name' => 'X', 'language' => 'deu'], 'language') && $refusedContact(['kind' => 'person', 'last_name' => 'X'], 'language'));
check('D7 undeliverable e-mail → email; empty e-mail is fine', $refusedContact(['kind' => 'person', 'last_name' => 'X', 'language' => 'de', 'email' => 'not-an-address'], 'email') && (new ContactValidator(new Contact(['kind' => 'person', 'last_name' => 'X', 'language' => 'de', 'email' => ''])))->isValid());
check('D8 nothing was written by the refused saves', $count('contact') === 2);
check('D9 the kind set is the model\'s two', array_map(fn(ContactKind $k) => $k->value, ContactKind::cases()) === ['person', 'organisation']);

$addressOk = fn(array $row) => (new AddressValidator(new Address($row)))->isValid();
$addressField = function (array $row): array {
    $v = new AddressValidator(new Address($row));
    $v->isValid();
    return array_keys($v->getFieldErrors());
};
$full = ['name' => 'Muster', 'street' => 'Weg', 'house_no' => '1', 'zip' => '8000', 'city' => 'Zürich', 'country' => 'CH'];
check('D10 a complete CH address passes', $addressOk($full));
check('D11 missing name / street / zip / city each refused', $addressField(['zip' => '8000', 'city' => 'Zürich']) === ['name', 'street'] && $addressField(['name' => 'X', 'street' => 'Y']) === ['zip', 'city']);
check('D12 CH zip must be four digits (80001, 800, 8O00 refused)', !$addressOk(['zip' => '80001'] + $full) && !$addressOk(['zip' => '800'] + $full) && !$addressOk(['zip' => '8O00'] + $full));
check('D13 DE 80331 and GB «SW1A 1AA» accepted, DE «12» refused', $addressOk(['zip' => '80331', 'country' => 'DE'] + $full) && $addressOk(['zip' => 'SW1A 1AA', 'country' => 'GB'] + $full) && !$addressOk(['zip' => '12', 'country' => 'DE'] + $full));
check('D14 country: lower-case input is normalized, three letters refused', (new Address(['country' => 'de']))->getCountry() === 'DE' && !$addressOk(['country' => 'CHE'] + $full) && !$addressOk(['country' => ''] + $full));
check('D15 city shorter than 2 refused', !$addressOk(['city' => 'Z'] + $full));
check('D15b the address e-mail (2026-10-22): empty or deliverable — «kein-at», a reserved TLD and 191 characters refused on `email` with a German message; the phone free text up to 40, 41 refused on `phone`',
    $addressOk(['email' => ''] + $full) && $addressOk(['email' => 'rechnung@muster.ch', 'phone' => '+41 44 123 45 67'] + $full)
    && $addressField(['email' => 'kein-at'] + $full) === ['email'] && $addressField(['email' => 'a@b.test'] + $full) === ['email']
    && $addressField(['email' => str_repeat('a', 180) . '@muster.ch'] + $full) === ['email']
    && $addressField(['phone' => str_repeat('1', 41)] + $full) === ['phone'] && $addressOk(['phone' => str_repeat('1', 40)] + $full)
    && (static function () use ($full): bool { $v = new AddressValidator(new Address(['email' => 'kein-at'] + $full)); $v->isValid(); return str_starts_with($v->getFieldError('email'), 'E-Mail'); })());

$org = $em5->getRepository(Contact::class)->find($musterId);
$bad = new ContactAddress($org, 'delivery', new Address(['name' => 'Ohne Strasse', 'zip' => '8000', 'city' => 'Zürich']));
$e   = caught(fn() => $service->addAddress($bad), InvalidAddressException::class);
check('D16 addAddress() with an invalid address is refused with the address validator\'s field error', $e !== null && $e->addressValidator->hasFieldError('street') && !$e->linkValidator->hasErrors());
check('D17 … nothing was written, and the link was NOT attached to the managed contact', $count('address') === 4 && $count('contact_address') === 4 && count($org->getAddresses()) === 3);
$bad = new ContactAddress($org, 'delivery', new Address($full), str_repeat('x', 81));
$e   = caught(fn() => $service->addAddress($bad), InvalidAddressException::class);
check('D18 a link title over 80 characters is the link validator\'s error', $e !== null && $e->linkValidator->hasFieldError('title'));
$fresh = new Contact(['kind' => 'person', 'last_name' => 'Neu', 'language' => 'de']);
$fresh->addAddress(new ContactAddress($fresh, 'main', new Address(['name' => 'Neu'])));   // incomplete address
$e = caught(fn() => $service->save($fresh), InvalidAddressException::class);
check('D19 a new contact with an invalid attached address: refused as a whole, contact not written', $e !== null && $fresh->getId() === null && $count('contact') === 2);
$existingLink = $em5->getRepository(ContactAddress::class)->findByContact($org)[0];
check('D20 the LogicExceptions: save(existing), update(new), addAddress(existing link), saveAddress(new link)',
    throws(fn() => $service->save($org), \LogicException::class)
    && throws(fn() => $service->update(new Contact(), []), \LogicException::class)
    && throws(fn() => $service->addAddress($existingLink), \LogicException::class)
    && throws(fn() => $service->saveAddress(new ContactAddress($org, 'main', new Address($full)), [], []), \LogicException::class));

echo "D. … validate BEFORE mutating a managed entity (ADR-039 decision 9 — the reviewer's probes)\n";
$em5b = $wireDi();
$svc  = new ContactService($em5b);
$org  = $em5b->getRepository(Contact::class)->find($musterId);
$e    = caught(fn() => $svc->update($org, ['company' => '']), InvalidContactException::class);
check('D21 update() with an empty company on an organisation is refused; the managed entity is untouched', $e !== null && $e->validator->hasFieldError('company') && $org->getCompany() === 'Müller & Söhne AG');
check('D22 … the exception carries the DRAFT with the submitted value, same id, own empty collection', $e->draft !== $org && $e->draft->getCompany() === '' && $e->draft->getId() === $musterId && $e->draft->getAddresses() === []);
$other = $em5b->getRepository(Contact::class)->find($anna->getId());
$svc->update($other, ['phone' => '+41 21 000 00 00']);   // an unrelated, valid write in the SAME EntityManager
check('D23 a later flush of something else writes nothing of the refused change (probe P2)', $db->fetchOne('SELECT company FROM contact WHERE id = ?', [$musterId]) === 'Müller & Söhne AG' && $db->fetchOne('SELECT phone FROM contact WHERE id = ?', [$anna->getId()]) === '+41 21 000 00 00');
$badLink = new ContactAddress($org, 'main', new Address(['name' => '', 'street' => '', 'zip' => 'x', 'city' => '']));
caught(fn() => $svc->addAddress($badLink), InvalidAddressException::class);
$svc->update($other, ['phone' => '+41 21 000 00 01']);
check('D24 a refused addAddress() leaves no link and no address behind after the next flush (probe P1)', $count('contact_address') === 4 && $count('address') === 4 && count($org->getAddresses()) === 3);
$link = $em5b->getRepository(ContactAddress::class)->findByContact($org)[0];
$e    = caught(fn() => $svc->saveAddress($link, ['type_code' => 'main', 'title' => 'Sitz'], ['zip' => '99', 'street' => 'Neue Strasse']), InvalidAddressException::class);
check('D25 saveAddress() with a bad zip is refused; link and address are untouched, the draft carries the input', $e !== null && $e->addressValidator->hasFieldError('zip') && $link->getTitle() === '' && $link->getAddress()->getStreet() === 'Bahnhofstrasse' && $link->getAddress()->getZip() === '8001'
    && $e->link !== $link && $e->link->getTitle() === 'Sitz' && $e->link->getAddress()->getZip() === '99' && $e->link->getAddress()->getStreet() === 'Neue Strasse');
$svc->update($other, ['phone' => '+41 21 000 00 02']);
check('D26 … and the next flush writes none of it (probe P3)', $db->fetchOne('SELECT street FROM address WHERE id = ?', [$link->getAddress()->getId()]) === 'Bahnhofstrasse' && $db->fetchOne('SELECT title FROM contact_address WHERE id = ?', [$link->getId()]) === '');
$svc->saveAddress($link, ['type_code' => 'main', 'title' => 'Sitz'], ['street' => 'Bahnhofstrasse', 'house_no' => '2']);
check('D27 a valid saveAddress() applies link and address values and flushes', $db->fetchOne('SELECT house_no FROM address WHERE id = ?', [$link->getAddress()->getId()]) === '2' && $db->fetchOne('SELECT title FROM contact_address WHERE id = ?', [$link->getId()]) === 'Sitz');
$svc->saveAddress($link, ['type_code' => 'main', 'title' => ''], ['house_no' => '1']);
// The editor's path for the e-mail and phone (2026-10-22): the posted `address_email` / `address_phone`
// through ContactForm::addressValues() (the address dialog's mapping) into saveAddress().
$posted = ContactForm::addressValues(['address_email' => ' Sitz@Mueller.CH ', 'address_phone' => ' 044 123 45 01 ', 'email' => 'contact-field@x.ch']);
$e = caught(fn() => $svc->saveAddress($link, ['type_code' => 'main', 'title' => ''], ['email' => 'kein-at']), InvalidAddressException::class);
check('D27b the address dialog maps `address_email` / `address_phone` (not the contact\'s `email`); a bad e-mail is refused on `email` and nothing written; a valid pair is saved',
    ($posted['email'] ?? null) !== null && strcasecmp($posted['email'], 'sitz@mueller.ch') === 0 && isset($posted['phone'])
    && $e !== null && $e->addressValidator->hasFieldError('email') && $link->getAddress()->getEmail() === ''
    && (static function () use ($svc, $link, $posted, $db): bool {
        $svc->saveAddress($link, ['type_code' => 'main', 'title' => ''], $posted);
        return strcasecmp((string) $db->fetchOne('SELECT email FROM address WHERE id = ?', [$link->getAddress()->getId()]), 'sitz@mueller.ch') === 0
            && $db->fetchOne('SELECT phone FROM address WHERE id = ?', [$link->getAddress()->getId()]) === '044 123 45 01';
    })());
$postedLetter = ContactForm::addressValues(['address_letter_salutation' => '  Liebe   Lulu ']);
$svc->saveAddress($link, ['type_code' => 'main', 'title' => ''], $postedLetter);
$letterSaved = $db->fetchOne('SELECT letter_salutation FROM address WHERE id = ?', [$link->getAddress()->getId()]);
check('D27d the Briefanrede (owner 2026-11-13): posted as `address_letter_salutation`, cleaned like a text field, saved on the address; 121 characters refused on `letter_salutation`',
    $letterSaved === 'Liebe Lulu' && $addressField(['letter_salutation' => str_repeat('a', 121)] + $full) === ['letter_salutation'] && $addressOk(['letter_salutation' => 'Sehr geehrter Herr Meier'] + $full),
    var_export($letterSaved, true));
$fieldsTpl = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/_addressFields.tpl.php');
$addrHelpTpl = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/_addressFieldsHelp.tpl.php');
check('D27e the shared address block carries «Briefanrede» under the block\'s prefix (contact, address dialog, the order\'s «anpassen»); the default is named in its help section, not on the screen (ui-patterns U4): `_addressFieldsHelp`, rendered by contact\'s list help and the order window\'s help, keyed by a prefix-free `data-help-key`; the block carries no hint text',
    str_contains($fieldsTpl, 'name="<?= e($prefix) ?>letter_salutation" data-help-key="address_letter_salutation"') && str_contains($fieldsTpl, '<label>Briefanrede</label>')
    && !str_contains($fieldsTpl, '«Guten Tag Herr Meier»') && !str_contains($fieldsTpl, 'be-form__hint') && !str_contains($fieldsTpl, '<small>(')
    && str_contains($addrHelpTpl, '<section data-help-field="address_letter_salutation">') && str_contains($addrHelpTpl, '«Guten Tag Herr Meier»')
    && str_contains(file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php'), "partial('Backend/ContactController/_addressFieldsHelp'")
    && str_contains(file_get_contents(__DIR__ . '/../packages/module-order/res/view/templates/Backend/OrderController/edit.help.tpl.php'), "partial('Backend/ContactController/_addressFieldsHelp', ['withLink' => false]"));
check('D27c the shared address block (`_addressFields` — contact dialog, address dialog, debtor\'s «+ Kontakt», the order\'s «anpassen») carries «E-Mail» and «Telefon» under the block\'s prefix',
    str_contains($fieldsTpl, 'name="<?= e($prefix) ?>email"') && str_contains($fieldsTpl, 'name="<?= e($prefix) ?>phone"')
    && str_contains($fieldsTpl, '<label>E-Mail') && str_contains($fieldsTpl, '<label>Telefon</label>') && str_contains($fieldsTpl, "\$addrError('email')"));
$e = caught(fn() => $svc->update($org, ['kind' => 'person', 'last_name' => '']), InvalidContactException::class);
check('D28 a refused kind switch leaves the managed entity an organisation', $e !== null && $org->isOrganisation() && $db->fetchOne('SELECT kind FROM contact WHERE id = ?', [$musterId]) === 'organisation');

echo "D. … the unique constraint under a race becomes the validator\'s field error (no 500)\n";
$em5c = $wireDi();
$svc  = new ContactService($em5c);
$org  = $em5c->getRepository(Contact::class)->find($musterId);
$mainAddress = $em5c->getRepository(ContactAddress::class)->findByContact($org)[0]->getAddress();
$twice = new ContactAddress($org, 'main', $mainAddress);   // the same address row under the same type — only the index sees it
$e = caught(fn() => $svc->addAddress($twice), InvalidAddressException::class);
check('D29 linking one address twice under one type: the unique index is reported as a type_code field error', $e !== null && $e->linkValidator->hasFieldError('type_code') && str_contains($e->linkValidator->getFieldError('type_code'), 'bereits'));
check('D30 … the row count is unchanged and the EntityManager was replaced (DOCTRINE-TX-004) — a fresh read works', $count('contact_address') === 4 && $em5c->getRepository(Contact::class)->find($musterId)->getCompany() === 'Müller & Söhne AG');

// ── E. the reference rule: type by code, active for new, deactivate never delete ─

echo "E. Reference rule (ADR-043 decision 19)\n";
$em6     = $wireDi();
$service = new ContactService($em6);
$org     = $em6->getRepository(Contact::class)->find($musterId);
$unknown = new ContactAddress($org, 'warehouse', new Address($full));
$e       = caught(fn() => $service->addAddress($unknown), InvalidAddressException::class);
check('E1 an unknown type code is refused on the link (type_code)', $e !== null && $e->linkValidator->hasFieldError('type_code') && str_contains($e->linkValidator->getFieldError('type_code'), 'warehouse'));
$regional = new ContactAddress($org, 'Regional', new Address(['name' => 'Müller Bern', 'street' => 'Marktgasse', 'house_no' => '5', 'zip' => '3011', 'city' => 'Bern']), 'Filiale Bern');
$service->addAddress($regional);
check('E2 a link with an active type is added (code normalized to lower-case) and attached', $regional->getId() !== null && $regional->getTypeCode() === 'regional' && $count('contact_address') === 5 && in_array($regional, $org->getAddresses(), true));

$master = new AddressTypeMasterData($em6);
$types  = $em6->getRepository(AddressType::class);
$master->setActive($types->findByCode('regional'), false);
$em7    = $wireDi();
check('E3 deactivation is persisted', !$em7->getRepository(AddressType::class)->findByCode('regional')->isActive() && count(AddressTypes::from($em7)->active()) === 4);
check('E4 a deactivated type still resolves for the existing link', AddressTypes::from($em7)->labelOf('regional') === 'Regionaladresse');
$service7 = new ContactService($em7);
$org7     = $em7->getRepository(Contact::class)->find($musterId);
$again    = new ContactAddress($org7, 'regional', new Address($full));
$e        = caught(fn() => $service7->addAddress($again), InvalidAddressException::class);
check('E5 a NEW link with the deactivated type is refused', $e !== null && $e->linkValidator->hasFieldError('type_code') && str_contains($e->linkValidator->getFieldError('type_code'), 'inaktiv'));
$existing = null;
foreach ($em7->getRepository(ContactAddress::class)->findByContact($org7) as $l) {
    if ($l->getTypeCode() === 'regional') { $existing = $l; }
}
$service7->saveAddress($existing, ['type_code' => 'regional', 'title' => 'Filiale Bern (Bundesplatz)'], ['house_no' => '7']);
$em8 = $wireDi();
$reread = $em8->getRepository(ContactAddress::class)->find($existing->getId());
check('E6 the EXISTING link KEEPS its deactivated type and stays editable (link and address in one flush)', $reread->getTitle() === 'Filiale Bern (Bundesplatz)' && $reread->getAddress()->getHouseNo() === '7' && $reread->getTypeCode() === 'regional');
$delivery = null;
foreach ($em8->getRepository(ContactAddress::class)->findByContact($em8->getRepository(Contact::class)->find($musterId)) as $l) {
    if ($l->getTypeCode() === 'delivery') { $delivery = $l; }
}
$e = caught(fn() => (new ContactService($em8))->saveAddress($delivery, ['type_code' => 'regional', 'title' => ''], []), InvalidAddressException::class);
check('E6b SWITCHING an existing link TO the deactivated type is refused (owner 2026-09-21), the link untouched', $e !== null && $e->linkValidator->hasFieldError('type_code') && $delivery->getTypeCode() === 'delivery');
(new ContactService($em8))->saveAddress($delivery, ['type_code' => 'invoice', 'title' => 'Lager Ost'], []);
check('E6c switching to an ACTIVE type is fine', $db->fetchOne('SELECT type_code FROM contact_address WHERE id = ?', [$delivery->getId()]) === 'invoice');
(new ContactService($em8))->saveAddress($delivery, ['type_code' => 'delivery', 'title' => 'Lager Ost'], []);
$master8 = new AddressTypeMasterData($em8);
$types8  = $em8->getRepository(AddressType::class);
$t = $types8->findByCode('regional');
$t->setCode('region');
check('E7 renaming an existing type code is refused', throws(fn() => $master8->save($t), AddressTypeCodeChangedException::class) && $wireDi()->getRepository(AddressType::class)->findByCode('regional') !== null);
$t = $types8->findByCode('regional');
$t->setLabel('Regionaladresse (Filiale)');
$master8->save($t);
check('E8 changing the label saves', $wireDi()->getRepository(AddressType::class)->findByCode('regional')?->getLabel() === 'Regionaladresse (Filiale)');
$new = new AddressType(['code' => 'billing-copy', 'label' => 'Rechnungskopie']);
$master8->save($new);
check('E9 a new type saves and gets an id', $new->getId() !== null && $wireDi()->getRepository(AddressType::class)->findByCode('billing-copy') !== null);
check('E10 the write side has no delete for a type', !method_exists(AddressTypeMasterData::class, 'remove') && !method_exists(AddressTypeMasterData::class, 'delete') && !method_exists(AddressTypeMasterData::class, 'removeType'));
check('E11 the write side deletes a contact only through delete($contact, ContactUsages) — the modules answer (owner 2026-12-09, section CD); no remove() / removeContact()',
    method_exists(ContactService::class, 'delete') && !method_exists(ContactService::class, 'remove') && !method_exists(ContactService::class, 'removeContact')
    && (string) (new \ReflectionMethod(ContactService::class, 'delete'))->getParameters()[1]->getType() === \Z77\Module\Contact\Usage\ContactUsages::class);
$methodsOf = fn(string $trait) => array_map(fn(\ReflectionMethod $m) => $m->getName(), (new \ReflectionClass($trait))->getMethods());
$contactActions = $methodsOf(ContactControllerTrait::class);
check('E12 the contact trait deletes a contact through the question confirm-delete and the POST delete (owner 2026-12-09, section CD) — beside the address removal and the active switch; no remove action',
    !in_array('removeAction', $contactActions, true) && in_array('deleteAction', $contactActions, true) && in_array('confirmDeleteAction', $contactActions, true)
    && in_array('removeAddressAction', $contactActions, true) && in_array('toggleActiveAction', $contactActions, true));
$typeActions = $methodsOf(AddressTypeControllerTrait::class);
check('E13 the address-type trait exposes no delete at all', array_filter($typeActions, fn($m) => stripos($m, 'remove') !== false || stripos($m, 'delete') !== false) === [] && in_array('toggleActiveAction', $typeActions, true));
$traitSource = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php');
$formSource = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactForm.php');
check('E13b the trait never maps a body onto a managed entity (source guard: mapFromArray only on the NEW `$address` of add-address in the trait, and on the NEW contact / address ContactForm builds itself for «add» — 2026-10-10)',
    preg_match_all('/->mapFromArray\(/', $traitSource) === 1 && str_contains($traitSource, '$address->mapFromArray(')
    && !str_contains($traitSource, '$link->mapFromArray') && !str_contains($traitSource, 'getAddress()->mapFromArray') && !str_contains($traitSource, '$shown->mapFromArray')
    && preg_match_all('/->mapFromArray\(/', $formSource) === 2 && str_contains($formSource, '$this->contact->mapFromArray(') && str_contains($formSource, '$this->address->mapFromArray(')
    && str_contains($formSource, '$this->contact = new Contact()') && str_contains($formSource, '$this->address = new Address()'));
$formOptional = (new ContactForm(addressRequired: false))->fromPost(['kind' => 'person', 'last_name' => 'Ohne', 'language' => 'de', 'type_code' => 'main', 'address_country' => 'CH']);
$formRequired = (new ContactForm(addressRequired: true))->fromPost(['kind' => 'person', 'last_name' => 'Ohne', 'language' => 'de', 'type_code' => 'main', 'address_country' => 'CH']);
check('E13e ContactForm, the NEW-contact building block (Rule 9, DEBTOR-CONTACT-001): an empty address block is no address when optional (the contact screen) and a validated address when required (debtor\'s «+ Kontakt»); the save goes through ContactService and refuses the empty required block',
    $formOptional->contact->getAddresses() === [] && count($formRequired->contact->getAddresses()) === 1
    && !$formRequired->save(new ContactService($wireDi())) && $formRequired->addressValidator?->hasFieldError('street') === true && $formRequired->contact->getId() === null
    && $formRequired->vars(AddressTypes::from($wireDi()))['required'] === true
    && str_contains($traitSource, 'new ContactForm(addressRequired: false)')
    && str_contains(file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/edit.tpl.php'), "partial('Backend/ContactController/_contactFields'"));
$typeSource = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/AddressTypeControllerTrait.php');
$contactTpl = __DIR__ . '/../packages/module-contact/res/view/templates/Backend/';
check('E13c ADR-047 addendum 2026-10-10: a one-row save answers in place (replaceRow with the row partial `_row`, the list renders the same) — contact: edit, switch, and add/edit/remove address through addressesAnswer() (ui-patterns K3); type: edit, switch; a new contact / type with insertRow. No reload left',
    substr_count($traitSource, '$this->contactRowAnswer(') === 3 && substr_count($traitSource, '$this->addressesAnswer(') === 3 && !str_contains($traitSource, "addCommand('reload')") && str_contains($traitSource, '->insertRow(')
    && substr_count($typeSource, '$this->addressTypeRowAnswer(') === 2 && !str_contains($typeSource, "addCommand('reload')") && str_contains($typeSource, '->insertRow(')
    && str_contains(file_get_contents($contactTpl . 'ContactController/listAction.tpl.php'), 'data-entity-list="contact"')
    && str_contains(file_get_contents($contactTpl . 'ContactController/listAction.tpl.php'), "partial('Backend/ContactController/_row'")
    && str_contains(file_get_contents($contactTpl . 'AddressTypeController/listAction.tpl.php'), "partial('Backend/AddressTypeController/_row'")
    && str_contains(file_get_contents($contactTpl . 'ContactController/_row.tpl.php'), 'data-entity="contact:')
    && str_contains(file_get_contents($contactTpl . 'AddressTypeController/_row.tpl.php'), 'data-entity="addressType:'));
check('E13d ADR-049 rev. 2026-10-10: no contact dialog keeps .be-modal__footer — the action row is partials/modalActions; only the field-less questions «Kontakt … löschen» (2026-12-09), «Adresse entfernen» and «Kontaktgruppe … löschen» (ui-patterns K4) keep it at the end',
    array_filter(glob($contactTpl . '*/*.tpl.php'), fn($f) => str_contains(file_get_contents($f), 'be-modal__footer')) === []
    && array_values(array_map(fn($f) => basename(dirname($f)) . '/' . basename($f), array_filter(glob($contactTpl . '*/*.tpl.php'), fn($f) => str_contains(file_get_contents($f), "'end' => true"))))
        === ['ContactController/confirmDelete.tpl.php', 'ContactController/confirmRemoveAddress.tpl.php', 'ContactGroupController/confirmDelete.tpl.php']);
// The contact-role registry (owner decision 2026-10-12): other modules contribute a role
// («Debitor») through config `contactRoles`; this module renders it and knows none.
$roleOk = new class implements \Z77\Module\Contact\Roles\ContactRoleInterface {
    public function label(): string { return 'Probe'; }
    public function state(Contact $contact): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(false); }
    public function stateForNew(): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(false); }
    public function switchOn(Contact $contact): void {}
    public function switchOff(Contact $contact): void {}
};
$roleClass = get_class($roleOk);
$rolesOf   = fn(array $map) => new \Z77\Module\Contact\Roles\ContactRoles($map);
check('E13f the contact-role registry: a declared role is found by key, an unknown key is null; this harness installs no contributing module, so fromModules() is empty',
    array_keys($rolesOf(['probe' => $roleClass])->all()) === ['probe'] && $rolesOf(['probe' => $roleClass])->role('probe')?->label() === 'Probe'
    && $rolesOf(['probe' => $roleClass])->role('nope') === null
    && \Z77\Module\Contact\Roles\ContactRoles::fromModules(DI::getModuleManager())->all() === []);
check('E13g … a bad declaration fails when the registry is built: a list instead of a map, an invalid key, a missing class, a class that is no role',
    throws(fn() => $rolesOf([$roleClass]), \RuntimeException::class)
    && throws(fn() => $rolesOf(['Bad Key' => $roleClass]), \RuntimeException::class)
    && throws(fn() => $rolesOf(['probe' => 'No\\Such\\RoleClass']), \RuntimeException::class)
    && throws(fn() => $rolesOf(['probe' => \stdClass::class]), \RuntimeException::class));
$rolesTpl = file_get_contents($contactTpl . 'ContactController/_roles.tpl.php');
$e13hEdit = file_get_contents($contactTpl . 'ContactController/edit.tpl.php');
check('E13h the contact dialog renders the roles generically as FIELDS of its one form (ui-patterns K2, owner 2026-12-08 Q1): `_roles` INSIDE edit\'s form, roles[<key>] with a hidden 0 before the switch, applied AFTER the contact\'s save (add and edit) — no toggle-role / remove-role, no answer in place; module-contact references no class of another module (examples in docblocks name module-debtor in prose only)',
    strpos($e13hEdit, "partial('Backend/ContactController/_roles'") !== false && strpos($e13hEdit, "partial('Backend/ContactController/_roles'") < strpos($e13hEdit, '</form>')
    && substr_count($e13hEdit, '</form>') === 1 && str_contains($rolesTpl, 'name="roles[') && strpos($rolesTpl, 'value="0"') < strpos($rolesTpl, 'class="be-switch__input"')
    && !str_contains($rolesTpl, 'data-fetch-toggle') && !str_contains($rolesTpl . $traitSource, 'toggle-role') && !str_contains($rolesTpl . $traitSource, 'remove-role')
    && !str_contains($rolesTpl, 'data-entity="contactRoles:') && !str_contains($traitSource, "replaceRow('contactRoles'")
    && !(new \ReflectionClass(ContactControllerTrait::class))->hasMethod('toggleRoleAction') && !(new \ReflectionClass(ContactControllerTrait::class))->hasMethod('removeRoleAction')
    && strpos($traitSource, '$form->save($this->contactService())') < strpos($traitSource, '$this->applyRoles($contact, self::rolePlan(')
    && array_filter(
        array_merge(glob(__DIR__ . '/../packages/module-contact/src/*/*.php'), glob($contactTpl . '*/*.tpl.php')),
        fn($f) => preg_match('/Module\\\\Debtor|DebtorProfile/', file_get_contents($f)) === 1
    ) === []);
$em9    = $wireDi();
$links9 = $em9->getRepository(ContactAddress::class);
$org9   = $em9->getRepository(Contact::class)->find($musterId);
$shared = $links9->findByContact($org9)[0]->getAddress();   // the main address row
$copy   = new ContactAddress($org9, 'billing-copy', $shared, 'gleiche Adresse');
(new ContactService($em9))->addAddress($copy);
check('E14 two links may share one address row (invoice copy = main address)', $copy->getId() !== null && $count('contact_address') === 6 && $count('address') === 5 && $links9->countByAddress($shared) === 2);
check('E15 countByTypeCode (what the type list shows)', $links9->countByTypeCode('main') === 2 && $links9->countByTypeCode('billing-copy') === 1 && $links9->countByTypeCode('nope') === 0);
(new ContactService($em9))->removeAddress($copy);
check('E16 removing one of the two links keeps the shared address row', $count('contact_address') === 5 && $count('address') === 5 && $links9->countByAddress($shared) === 1);
$em10    = $wireDi();
$links10 = $em10->getRepository(ContactAddress::class);
$org10   = $em10->getRepository(Contact::class)->find($musterId);
$lastRegional = null;
foreach ($links10->findByContact($org10) as $l) {
    if ($l->getTypeCode() === 'regional') { $lastRegional = $l; }
}
(new ContactService($em10))->removeAddress($lastRegional);
check('E17 removing the LAST link of an address removes the row too, the contact stays', $count('contact_address') === 4 && $count('address') === 4 && $count('contact') === 2);
check('E18 … and the contact\'s collection no longer holds it', count($wireDi()->getRepository(Contact::class)->find($musterId)->getAddresses()) === 3);

// ── F. deactivate a contact ──────────────────────────────────────────────

echo "F. Deactivate, never delete\n";
$em11 = $wireDi();
(new ContactService($em11))->setActive($em11->getRepository(Contact::class)->find($musterId), false);
$read = $wireDi()->getRepository(Contact::class)->find($musterId);
check('F1 deactivation is persisted, the addresses stay', !$read->isActive() && count($read->getAddresses()) === 3);
check('F2 the row is still found by search (history)', count($wireDi()->getRepository(Contact::class)->search('Müller', 10)) === 1);
$em12 = $wireDi();
$c    = $em12->getRepository(Contact::class)->find($musterId);
(new ContactService($em12))->update($c, ['email' => 'kontakt@mueller.ch']);
check('F3 editing an existing contact re-validates and saves without touching its links', $wireDi()->getRepository(Contact::class)->find($musterId)->getEmail() === 'kontakt@mueller.ch' && $count('contact_address') === 4);
check('F4 Contact::addAddress() refuses a link built for another contact', throws(function () use ($em12, $musterId, $anna) {
    $link = new ContactAddress($em12->getRepository(Contact::class)->find($musterId), 'main', new Address());
    $em12->getRepository(Contact::class)->find($anna->getId())->addAddress($link);
}, \LogicException::class));

// ── G. the list limit comes from the module config (owner, 2026-09-21) ───

echo "G. List limit (contactConfig contactListLimit)\n";
$wireDi();
check('G1 the package config carries contactListLimit = 200 (the constant)', DI::getModuleManager()->getModuleConfig('contact')?->get('contactListLimit') === 200 && ContactService::DEFAULT_LIST_LIMIT === 200);
check('G2 listLimit() reads the package default', ContactService::listLimit() === 200);
check('G3 the trait has no hard-coded limit and no longer reads listLimit(): since ui-patterns K1 the contact list PAGES (ContactListing, 50 per page); listLimit() has no list any more since the debtor master data pages too (2026-12-20, contact.md CONTACT-LIMIT-001)',
    !str_contains($traitSource, 'CONTACT_LIST_LIMIT') && !str_contains($traitSource, 'ContactService::listLimit()') && str_contains($traitSource, 'ContactListing::definition('));
/** DI with a ModuleManager whose contact config is exactly $config (the project's override copy). */
$withContactConfig = static function (array $config): void {
    $mm = new class extends ModuleManager {
        public array $fake = [];
        public function __construct() {}
        public function getModuleConfig(string $moduleKey): ?\Z77\Core\Config\Config
        {
            return $moduleKey === 'contact' ? new \Z77\Core\Config\Config($this->fake) : null;
        }
    };
    $mm->fake = $config;
    DI::getInstance(true)->set('ModuleManager', $mm, true);
};
$withContactConfig(['contactListLimit' => 25]);
check('G4 a project override sets its own limit', ContactService::listLimit() === 25);
$withContactConfig([]);
check('G5 an override copy without the key falls back to the default', ContactService::listLimit() === 200);
foreach (['G6 0' => 0, 'G7 negative' => -5, 'G8 numeric string' => '50', 'G9 float' => 50.0, 'G10 null' => null] as $label => $bad) {
    $withContactConfig(['contactListLimit' => $bad]);
    $e = caught(fn() => ContactService::listLimit(), \UnexpectedValueException::class);
    check("{$label} is refused loudly (UnexpectedValueException naming the key)", $e !== null && str_contains($e->getMessage(), 'contactListLimit'));
}
$em13 = $wireDi();
check('G11 the repository honours the limit it is given', count($em13->getRepository(Contact::class)->search('', 1)) === 1 && $em13->getRepository(Contact::class)->countMatching('') === $count('contact'));

// ── H. newsletter consent and the read API for a mailing (newsletter-sources-bauplan.md stage 2) ─

echo "H. The deprecated newsletter consent (ADR-063 decision 19) and the mail rows\n";
$emH  = $wireDi();
$svcH = new ContactService($emH);
$addr = static fn(string $name, string $email, array $more = []) => new Address($more + ['name' => $name, 'street' => 'Weg', 'house_no' => '1', 'zip' => '3000', 'city' => 'Bern', 'country' => 'CH', 'email' => $email]);
$meier  = new Contact(['kind' => 'person', 'first_name' => 'Vreni', 'last_name' => 'Meier', 'language' => 'de', 'email' => 'vreni@example.ch', 'newsletter_consent_source' => '  Messe Bern 2026 ', 'newsletter_consent_at' => new \DateTimeImmutable('2026-11-01 08:00:00')]);
$meier->addAddress(new ContactAddress($meier, 'newsletter', $addr('Meier', 'news1@example.ch', ['salutation' => 'Frau', 'title' => 'Dr.', 'first_name' => 'Vreni', 'letter_salutation' => 'Liebe Vreni'])));
$meier->addAddress(new ContactAddress($meier, 'main', $addr('Meier', 'haupt@example.ch')));
$meier->addAddress(new ContactAddress($meier, 'newsletter', $addr('Meier Büro', 'news2@example.ch')));
$svcH->save($meier);
$hRead = $wireDi()->getRepository(Contact::class)->find($meier->getId());
check('H1 the service still accepts the deprecated consent fields of a new contact: source (trimmed) and time read back from the database',
    $hRead->getNewsletterConsentSource() === 'Messe Bern 2026' && $hRead->getNewsletterConsentAt()?->format('Y-m-d H:i:s') === '2026-11-01 08:00:00');
$emH2 = $wireDi();
(new ContactService($emH2))->update($emH2->getRepository(Contact::class)->find($meier->getId()), ['newsletter_consent_source' => 'Telefon', 'newsletter_consent_at' => new \DateTimeImmutable('2026-11-30 09:15:00')]);
$hRow = $db->fetchAssociative('SELECT newsletter_consent_source, newsletter_consent_at FROM contact WHERE id = ?', [$meier->getId()]);
check('H2 … and of a change', $hRow['newsletter_consent_source'] === 'Telefon' && $hRow['newsletter_consent_at'] === '2026-11-30 09:15:00');
$emH4 = $wireDi();
(new ContactService($emH4))->update($emH4->getRepository(Contact::class)->find($meier->getId()), ['newsletter_consent_source' => 'Anmeldeliste', 'newsletter_consent_at' => new \DateTimeImmutable('2026-12-01 10:00:00')]);
$emH4b = $wireDi();
(new ContactService($emH4b))->update($emH4b->getRepository(Contact::class)->find($meier->getId()), ['phone' => '031 000 00 00']);
check('H4 an update without the consent fields leaves the consent untouched', $db->fetchOne('SELECT newsletter_consent_at FROM contact WHERE id = ?', [$meier->getId()]) === '2026-12-01 10:00:00');
$emH5   = $wireDi();
$future = caught(fn() => (new ContactService($emH5))->update($emH5->getRepository(Contact::class)->find($meier->getId()), ['newsletter_consent_at' => new \DateTimeImmutable('+2 days')]), InvalidContactException::class);
$long   = caught(fn() => (new ContactService($emH5))->update($emH5->getRepository(Contact::class)->find($meier->getId()), ['newsletter_consent_source' => str_repeat('x', 191)]), InvalidContactException::class);
check('H5 refused: a consent time in the future (newsletter_consent_at), a source of 191 characters (newsletter_consent_source, 190 is the column) — nothing written',
    $future !== null && $future->validator->hasFieldError('newsletter_consent_at') && $long !== null && $long->validator->hasFieldError('newsletter_consent_source')
    && (new ContactValidator(new Contact(['kind' => 'person', 'last_name' => 'X', 'language' => 'de', 'newsletter_consent_source' => str_repeat('x', 190)])))->isValid()
    && $db->fetchAssociative('SELECT newsletter_consent_source, newsletter_consent_at FROM contact WHERE id = ?', [$meier->getId()]) === ['newsletter_consent_source' => 'Anmeldeliste', 'newsletter_consent_at' => '2026-12-01 10:00:00']);
$hConsent = static fn(): array => array_values((array) $db->fetchAssociative('SELECT newsletter_consent_source, newsletter_consent_at FROM contact WHERE id = ?', [$meier->getId()]));
$hUpdate  = static function (array $values) use ($wireDi, $meier): void {
    $em = $wireDi();
    (new ContactService($em))->update($em->getRepository(Contact::class)->find($meier->getId()), $values);
};
$hUpdate(['email' => ' VRENI@example.ch ']);
$hSame = $hConsent();
$hUpdate(['email' => 'neu@example.ch', 'newsletter_consent_source' => 'Telefon neu', 'newsletter_consent_at' => new \DateTimeImmutable('2026-12-02 10:00:00')]);
$hOwn = $hConsent();
$hUpdate(['email' => 'vreni@example.ch']);
check('H3 another e-mail address leaves the recorded consent behind (owner Q7: a yes is for the address it was given for) — the same address in other letters keeps it, a change that brings its own consent keeps that',
    $hSame === ['Anmeldeliste', '2026-12-01 10:00:00'] && $hOwn === ['Telefon neu', '2026-12-02 10:00:00'] && $hConsent() === ['', null]);
$hUpdate(['newsletter_consent_source' => 'Anmeldeliste', 'newsletter_consent_at' => new \DateTimeImmutable('2026-12-01 10:00:00')]);
$plain = new Contact(['kind' => 'organisation', 'company' => 'Ohne Adresse AG', 'language' => 'fr', 'email' => 'info@ohne.ch']);
(new ContactService($wireDi()))->save($plain);
$stale = ContactForm::contactValues(['last_name' => 'X', 'newsletter_consent' => true, 'newsletter_consent_source' => ' Messe ', 'newsletter_consent_at' => '2026-12-01T09:15']);
$staleForm = (new ContactForm(addressRequired: false))->fromPost(['kind' => 'person', 'last_name' => 'X', 'language' => 'de', 'newsletter_consent_source' => 'Messe', 'newsletter_consent_at' => '2026-12-01T09:15']);
check('H6 no form writes the consent any more: what a dialog opened before the update still posts (switch, source, time) is dropped — neither a yes nor a deletion',
    $stale === ['last_name' => 'X'] && $staleForm->contact->getNewsletterConsentSource() === '' && $staleForm->contact->getNewsletterConsentAt() === null);
$hTpls   = implode('', array_map(file_get_contents(...), glob($contactTpl . 'ContactController/*.tpl.php')));
$helpTpl = file_get_contents($contactTpl . 'ContactController/list.help.tpl.php');
check('H8 no contact template shows the consent (no switch, no «woher», no «am»); the help says where the answer stands and names no module',
    !str_contains($hTpls, 'newsletter_consent') && !str_contains($hTpls, 'Einwilligung (woher)') && !str_contains($hTpls, 'CONSENT_')
    && str_contains($helpTpl, 'Newsletter › Marketing-Datensätze') && str_contains($helpTpl, 'nie gefragt') && !str_contains($helpTpl, 'module-newsletter'));

$inactive = new Contact(['kind' => 'person', 'last_name' => 'Ruhend', 'language' => 'de', 'email' => 'ruht@example.ch']);
$inactive->addAddress(new ContactAddress($inactive, 'newsletter', $addr('Ruhend', 'ruht-news@example.ch')));
$svcI = new ContactService($wireDi());
$svcI->save($inactive);
$svcI->setActive($inactive, false);
$emM      = $wireDi();
$cRepo    = $emM->getRepository(Contact::class);
$lRepo    = $emM->getRepository(ContactAddress::class);
$conn     = (fn() => $this->connection())->call($cRepo);
$question = static fn(): int => (int) $conn->fetchNumeric("SHOW SESSION STATUS LIKE 'Questions'")[1];
/** How many statements $fn sent on the repositories' connection (the second SHOW counts itself once). */
$queries  = static function (callable $fn) use ($question): array {
    $start  = $question();
    $result = $fn();

    return [$result, $question() - $start - 1];
};
[$rows, $nRows] = $queries(fn() => $cRepo->activeMailRows());
$rowById = array_column($rows, null, 'id');
check('H9 activeMailRows(): every ACTIVE contact as a scalar row in id order — inactive ones (the deactivated Müller AG, «Ruhend») are not there; ONE query',
    $nRows === 1 && array_keys($rowById) === array_map('intval', $db->fetchFirstColumn('SELECT id FROM contact WHERE active = 1 ORDER BY id'))
    && !isset($rowById[$musterId]) && !isset($rowById[(int) $inactive->getId()]) && isset($rowById[(int) $plain->getId()]));
check('H10 … a row carries exactly id (int), kind, company, first / last name, language, e-mail and the two consent fields — no entity',
    array_keys($rowById[(int) $meier->getId()]) === ['id', 'kind', 'company', 'first_name', 'last_name', 'language', 'email', 'newsletter_consent_source', 'newsletter_consent_at']
    && $rowById[(int) $meier->getId()]['id'] === (int) $meier->getId() && $rowById[(int) $meier->getId()]['email'] === 'vreni@example.ch'
    && $rowById[(int) $meier->getId()]['newsletter_consent_source'] === 'Anmeldeliste' && $rowById[(int) $meier->getId()]['newsletter_consent_at'] === '2026-12-01 10:00:00'
    && $rowById[(int) $plain->getId()]['newsletter_consent_source'] === '' && $rowById[(int) $plain->getId()]['newsletter_consent_at'] === null
    && $rowById[(int) $plain->getId()]['language'] === 'fr');
[$links, $nLinks] = $queries(fn() => $lRepo->mailRowsByType(['newsletter', 'main']));
$mine = $links[(int) $meier->getId()] ?? [];
check('H11 mailRowsByType([newsletter, main]): contact id ⇒ its links of those types in link-id order — two «newsletter» links and the main one; a contact without any address has no key; ONE query',
    $nLinks === 1 && array_column($mine, 'type_code') === ['newsletter', 'main', 'newsletter'] && array_column($mine, 'email') === ['news1@example.ch', 'haupt@example.ch', 'news2@example.ch']
    && array_column($mine, 'link_id') === array_map('intval', $db->fetchFirstColumn("SELECT id FROM contact_address WHERE contact_id = ? ORDER BY id", [$meier->getId()]))
    && !isset($links[(int) $plain->getId()]));
check('H12 … a row carries the link id (int), the type and the address\'s salutation, title, first name, name, e-mail and letter salutation',
    $mine[0] === ['link_id' => $mine[0]['link_id'], 'type_code' => 'newsletter', 'salutation' => 'Frau', 'title' => 'Dr.', 'first_name' => 'Vreni', 'name' => 'Meier', 'email' => 'news1@example.ch', 'letter_salutation' => 'Liebe Vreni']
    && is_int($mine[0]['link_id']));
[$only, $nOnly] = $queries(fn() => $lRepo->mailRowsByType(['newsletter']));
[$none, $nNone] = $queries(fn() => $lRepo->mailRowsByType([]));
check('H13 … one type only narrows (two newsletter links); [] answers [] without a query',
    array_column($only[(int) $meier->getId()] ?? [], 'email') === ['news1@example.ch', 'news2@example.ch'] && $nOnly === 1 && $none === [] && $nNone === 0);

// ── I. the contact-group tree (offline — contact-groups-bauplan.md stage 1) ─

echo "I. Contact-group tree (offline)\n";
/** A saved group without a database: the id set by reflection, the parent as the relation. */
$cgroup = static function (int $id, string $name, ?ContactGroup $parent = null, int $sort = 0): ContactGroup {
    $group = new ContactGroup();
    (new \ReflectionProperty(ContactGroup::class, 'id'))->setValue($group, $id);
    $group->rename($name);
    $group->moveUnder($parent);
    $group->setSortKey($sort);

    return $group;
};
$gKunden      = $cgroup(1, 'Kunden', null, 0);
$gLieferanten = $cgroup(2, 'Lieferanten', null, 1);
$gSchweiz     = $cgroup(3, 'Schweiz', $gKunden, 0);
$gDeutschCh   = $cgroup(4, 'Deutsch', $gSchweiz, 1);
$gGesundheit  = $cgroup(5, 'Gesundheit', $gSchweiz, 0);
$gDeutschland = $cgroup(6, 'Deutschland', $gKunden, 1);
$gDeutschDe   = $cgroup(7, 'Deutsch', $gDeutschland, 0);
$cTree = new ContactGroupTree([$gDeutschDe, $gLieferanten, $gDeutschCh, $gKunden, $gDeutschland, $gGesundheit, $gSchweiz]);
$cFlat = static fn(array $rows): array => array_map(static fn(array $r): string => $r['group']->getName() . ':' . $r['depth'], $rows);
check('I1 rows(): tree order (roots and siblings by sort key, each followed by its subtree) with the depth, whatever order the groups arrive in',
    $cFlat($cTree->rows()) === ['Kunden:0', 'Schweiz:1', 'Gesundheit:2', 'Deutsch:2', 'Deutschland:1', 'Deutsch:2', 'Lieferanten:0']);
check('I2 path(): «Kunden › Schweiz › Deutsch» (plan D8 — the two «Deutsch» told apart), a root is its name, an unknown id \'\'',
    $cTree->path(4) === 'Kunden › Schweiz › Deutsch' && $cTree->path(7) === 'Kunden › Deutschland › Deutsch' && $cTree->path(2) === 'Lieferanten' && $cTree->path(99) === '');
check('I3 subtreeIds(): the group first, then every level below in tree order; a leaf is itself; unknown is []; find() / isEmpty()',
    $cTree->subtreeIds(1) === [1, 3, 5, 4, 6, 7] && $cTree->subtreeIds(4) === [4] && $cTree->subtreeIds(99) === []
    && $cTree->find(5) === $gGesundheit && $cTree->find(99) === null && !$cTree->isEmpty() && (new ContactGroupTree([]))->isEmpty() && (new ContactGroupTree([]))->rows() === []);
check('I4 a group whose parent is missing is shown as a root rather than lost',
    $cFlat((new ContactGroupTree([$gSchweiz, $gDeutschCh]))->rows()) === ['Schweiz:0', 'Deutsch:1']);
check('I5 the tree answers exactly the five questions of the plan (§5) — nothing else on it',
    array_values(array_diff(array_map(static fn(\ReflectionMethod $m) => $m->getName(), (new \ReflectionClass(ContactGroupTree::class))->getMethods(\ReflectionMethod::IS_PUBLIC)), ['__construct']))
        === ['isEmpty', 'find', 'rows', 'path', 'subtreeIds']);
$cErrors = static function (ContactGroupDraft $draft, ?ContactGroup $existing = null) use ($cTree): array {
    $v = new ContactGroupValidator($draft, $cTree, $existing);
    $v->isValid();

    return $v->getFieldErrors();
};
check('I6 a complete new group is valid; the name is required and at most 80 (80 fine, 81 refused)',
    $cErrors(new ContactGroupDraft('Französisch', 3)) === [] && isset($cErrors(new ContactGroupDraft('', 3))['name'])
    && $cErrors(new ContactGroupDraft(str_repeat('ü', 80), 3)) === [] && isset($cErrors(new ContactGroupDraft(str_repeat('x', 81), 3))['name']));
check('I7 a name is unique among its SIBLINGS, case-insensitive («Eine Gruppe «Deutsch» gibt es auf dieser Ebene schon.»); the same name under another parent and the group\'s own name are fine',
    ($cErrors(new ContactGroupDraft('deutsch', 3))['name'] ?? '') === 'Eine Gruppe «Deutsch» gibt es auf dieser Ebene schon.'
    && isset($cErrors(new ContactGroupDraft('DEUTSCH', 6))['name'])
    && $cErrors(new ContactGroupDraft('Deutsch', 1)) === [] && $cErrors(new ContactGroupDraft('Deutsch', 0)) === []
    && $cErrors(new ContactGroupDraft('Deutsch', 3), $gDeutschCh) === [] && $cErrors(new ContactGroupDraft('Kunden', 0), $gKunden) === []);
check('I8 the parent: unknown refused; the group itself or one below it refused (a cycle — «… nicht unter sich selbst oder eine ihrer Untergruppen …»); another branch and the top level are fine (a move)',
    str_contains($cErrors(new ContactGroupDraft('X', 99))['parent_id'] ?? '', 'gibt es nicht mehr')
    && ($cErrors(new ContactGroupDraft('Schweiz', 4), $gSchweiz)['parent_id'] ?? '') === 'Eine Gruppe kann nicht unter sich selbst oder eine ihrer Untergruppen gehängt werden.'
    && isset($cErrors(new ContactGroupDraft('Schweiz', 3), $gSchweiz)['parent_id'])
    && $cErrors(new ContactGroupDraft('Schweiz', 2), $gSchweiz) === [] && $cErrors(new ContactGroupDraft('Schweiz', 0), $gSchweiz) === []);
$cBody = ContactGroupDraft::fromArray(['name' => '  Gesundheit ', 'parent_id' => ' 3 ', 'evil' => ['x']]);
check('I9 the draft from a form body: trimmed; a parent that is no number (or negative, or an array) is 0 = a root; missing keys are \'\' / 0',
    $cBody->name === 'Gesundheit' && $cBody->parentId === 3 && $cBody->mapToArray() === ['name' => 'Gesundheit', 'parent_id' => 3, 'code' => ''] && $cBody->code === null
    && ContactGroupDraft::fromArray(['parent_id' => '-1'])->parentId === 0 && ContactGroupDraft::fromArray(['parent_id' => ['3']])->parentId === 0
    && ContactGroupDraft::fromArray([])->name === '' && ContactGroupDraft::fromArray([])->parentId === 0);
// The «Kürzel» (owner 2026-12-09): optional, at most 8, unique across ALL groups (case-insensitive), trimmed, '' = none.
$cCoded = static function (int $id, string $name, ?string $code, ?ContactGroup $parent = null) use ($cgroup): ContactGroup {
    $group = $cgroup($id, $name, $parent);
    $group->setCode($code);

    return $group;
};
$kgKunden = $cCoded(11, 'Kunden', 'KD');
$kgVip    = $cCoded(12, 'VIP-Kunden', 'VIP', $kgKunden);
$kgLief   = $cCoded(13, 'Lieferanten Schweiz', null);
$kgTree   = new ContactGroupTree([$kgKunden, $kgVip, $kgLief]);
$kgErrors = static function (ContactGroupDraft $draft, ?ContactGroup $existing = null) use ($kgTree): array {
    $v = new ContactGroupValidator($draft, $kgTree, $existing);
    $v->isValid();

    return $v->getFieldErrors();
};
check('I9b the «Kürzel» (owner 2026-12-09): optional (none and \'\' valid), at most 8 characters (8 fine, 9 refused), unique across ALL groups — another level too, case-insensitive («Das Kürzel «VIP» hat schon die Gruppe «Kunden › VIP-Kunden».»); the group\'s own code is fine; the draft trims it, an empty field is null',
    $kgErrors(new ContactGroupDraft('Neu', 0)) === [] && $kgErrors(new ContactGroupDraft('Neu', 0, '12345678')) === []
    && str_contains($kgErrors(new ContactGroupDraft('Neu', 0, '123456789'))['code'] ?? '', 'maximal 8 Zeichen')
    && ($kgErrors(new ContactGroupDraft('Neu', 13, 'vip'))['code'] ?? '') === 'Das Kürzel «VIP» hat schon die Gruppe «Kunden › VIP-Kunden».'
    && isset($kgErrors(new ContactGroupDraft('Neu', 0, 'kd'))['code']) && $kgErrors(new ContactGroupDraft('VIP-Kunden', 11, 'VIP'), $kgVip) === []
    && $kgErrors(new ContactGroupDraft('VIP-Kunden', 11, 'KD'), $kgVip) !== []
    && ContactGroupDraft::fromArray(['name' => 'X', 'code' => '  CH-DE '])->code === 'CH-DE' && ContactGroupDraft::fromArray(['name' => 'X', 'code' => '   '])->code === null
    && ContactGroupDraft::fromArray(['name' => 'X', 'code' => ['VIP']])->code === null && ContactGroupDraft::fromArray(['name' => 'X'])->mapToArray()['code'] === '');
check('I9c the short label of a group (the cell «Gruppen»): its «Kürzel», else its name — cut to 8 characters with «…» when longer; groupCell(): the contact\'s DIRECT groups in tree order, joined « · », the full paths as the title (one per line); an unknown id is left out; none → [\'\', \'\']',
    $kgVip->shortLabel() === 'VIP' && $kgLief->shortLabel() === 'Liefera…' && $cgroup(14, 'Partner')->shortLabel() === 'Partner' && $cgroup(15, 'Partners')->shortLabel() === 'Partners'
    && \Z77\Module\Contact\Ui\ContactListing::groupCell([13, 12, 99], $kgTree) === ['VIP · Liefera…', "Kunden › VIP-Kunden\nLieferanten Schweiz"]
    && \Z77\Module\Contact\Ui\ContactListing::groupCell([11], $kgTree) === ['KD', 'Kunden']
    && \Z77\Module\Contact\Ui\ContactListing::groupCell([], $kgTree) === ['', ''] && \Z77\Module\Contact\Ui\ContactListing::groupCell([99], $kgTree) === ['', '']);
check('I10 ContactGroup is a TreeNode of the shared TreeService (no TreeNodeTrait — a Doctrine entity); its parent moves only through moveUnder()',
    $gDeutschCh instanceof \Z77\Shared\Tree\TreeNode && !in_array(\Z77\Shared\Tree\TreeNodeTrait::class, class_uses(ContactGroup::class), true)
    && $gDeutschCh->getParentId() === 3 && throws(fn() => $gDeutschCh->setParentId(1), \LogicException::class) && caught(fn() => $gDeutschCh->setParentId(3), \Throwable::class) === null);
check('I11 the membership is a link entity with a constructor and no setters; Contact carries no collection of it (plan D2)',
    array_values(array_filter(get_class_methods(ContactGroupMember::class), static fn(string $m) => str_starts_with($m, 'set'))) === []
    && !str_contains(file_get_contents(__DIR__ . '/../packages/module-contact/src/Entities/Contact.php'), 'ContactGroup'));

// ── J. contact groups against the database (stage 1) ──────────────────────

echo "J. Contact groups against the database\n";
$emJ  = $wireDi();
$gs   = new ContactGroupService($emJ);
$jKunden      = $gs->create(new ContactGroupDraft('Kunden'));
$jLieferanten = $gs->create(new ContactGroupDraft('Lieferanten'));
$jSchweiz     = $gs->create(new ContactGroupDraft('Schweiz', (int) $jKunden->getId()));
$jAusland     = $gs->create(new ContactGroupDraft('Ausland', (int) $jKunden->getId()));
$jEuropa      = $gs->create(new ContactGroupDraft('Europa', (int) $jKunden->getId()));
$jDeutsch     = $gs->create(new ContactGroupDraft('Deutsch', (int) $jSchweiz->getId()));
$jGesundheit  = $gs->create(new ContactGroupDraft('Gesundheit', (int) $jSchweiz->getId()));
$jId  = static fn(ContactGroup $g): int => (int) $g->getId();
$sortOf = static fn(ContactGroup $g): int => (int) $db->fetchOne('SELECT sort_key FROM contact_group WHERE id = ?', [$g->getId()]);
check('J1 create(): every group gets an id and goes to the END of its siblings (TreeService::nextSortKey) — roots 0, 1; under Kunden 0, 1, 2; under Schweiz 0, 1',
    $count('contact_group') === 7
    && [$sortOf($jKunden), $sortOf($jLieferanten), $sortOf($jSchweiz), $sortOf($jAusland), $sortOf($jEuropa), $sortOf($jDeutsch), $sortOf($jGesundheit)] === [0, 1, 0, 1, 2, 0, 1]);
$jTree = $wireDi()->getRepository(ContactGroup::class)->tree();
check('J2 the convention repository reads the whole tree back in ONE query, in tree order, with the paths',
    $cFlat($jTree->rows()) === ['Kunden:0', 'Schweiz:1', 'Deutsch:2', 'Gesundheit:2', 'Ausland:1', 'Europa:1', 'Lieferanten:0']
    && $jTree->path($jId($jDeutsch)) === 'Kunden › Schweiz › Deutsch');
$e = caught(fn() => $gs->create(new ContactGroupDraft('schweiz', $jId($jKunden))), InvalidContactGroupException::class);
check('J3 a duplicate sibling name is refused with the validator and the draft; nothing written',
    $e !== null && $e->validator->hasFieldError('name') && $e->draft->name === 'schweiz' && $count('contact_group') === 7);

$svcJ = new ContactService($emJ);
$jOne = new Contact(['kind' => 'person', 'first_name' => 'Gruppe', 'last_name' => 'Eins', 'language' => 'de']);
$jTwo = new Contact(['kind' => 'person', 'first_name' => 'Gruppe', 'last_name' => 'Zwei', 'language' => 'de']);
$svcJ->save($jOne);
$svcJ->save($jTwo);
/** @var \Z77\Module\Contact\Repositories\ContactGroupRepository $jRepo */
$jRepo = $emJ->getRepository(ContactGroup::class);
$gs->setGroups($jOne, [$jId($jDeutsch), $jId($jKunden)]);
check('J4 setGroups() adds the links; groupIdsOf() answers them ascending',
    $count('contact_group_member') === 2 && $jRepo->groupIdsOf((int) $jOne->getId()) === [$jId($jKunden), $jId($jDeutsch)] && $jRepo->groupIdsOf((int) $jTwo->getId()) === []);
$jConn   = (fn() => $this->connection())->call($jRepo);
$jWrites = static fn(): int => (int) array_sum(array_map('intval', $jConn->fetchAllKeyValue("SHOW SESSION STATUS WHERE Variable_name IN ('Com_insert', 'Com_update', 'Com_delete', 'Com_begin')")));
$memberIds = $db->fetchFirstColumn('SELECT id FROM contact_group_member ORDER BY id');
$before    = $jWrites();
$gs->setGroups($jOne, [$jId($jKunden), $jId($jDeutsch)]);
check('J5 the same set again (another order) writes nothing — no BEGIN, no INSERT, no DELETE; the rows keep their ids',
    $jWrites() === $before && $db->fetchFirstColumn('SELECT id FROM contact_group_member ORDER BY id') === $memberIds);
$gs->setGroups($jOne, [$jId($jKunden), 999999]);
check('J6 setGroups() removes what is no longer ticked and DROPS an id that is no group (deleted in the meantime) — no error',
    $jRepo->groupIdsOf((int) $jOne->getId()) === [$jId($jKunden)] && $count('contact_group_member') === 1);
check('J7 setGroups() refuses a contact without an id (save it first)',
    throws(fn() => $gs->setGroups(new Contact(['kind' => 'person', 'last_name' => 'Neu', 'language' => 'de']), [$jId($jKunden)]), \LogicException::class));
$gs->setGroups($jOne, [$jId($jKunden), $jId($jDeutsch)]);
$gs->setGroups($jTwo, [$jId($jSchweiz)]);
$detachedTwo = $wireDi()->getRepository(Contact::class)->find((int) $jTwo->getId());
(new ContactGroupService($wireDi()))->setGroups($detachedTwo, [$jId($jSchweiz), $jId($jGesundheit)]);
check('J8 setGroups() with a contact loaded by ANOTHER EntityManager works (the service takes its own managed instance)',
    $wireDi()->getRepository(ContactGroup::class)->groupIdsOf((int) $jTwo->getId()) === [$jId($jSchweiz), $jId($jGesundheit)]);
$emT    = $wireDi();
$tRepo  = $emT->getRepository(ContactGroup::class);
$tTree  = $tRepo->tree();
$tConn  = (fn() => $this->connection())->call($tRepo);
$tAsked = static fn(): int => (int) $tConn->fetchNumeric("SHOW SESSION STATUS LIKE 'Questions'")[1];
$q0     = $tAsked();
$totals = $tRepo->memberTotals($tTree);
$nTotal = $tAsked() - $q0 - 1;
check('J9 memberTotals(): DISTINCT contacts incl. sub-groups — «Eins» in Kunden AND Kunden › Schweiz › Deutsch counts ONCE; every group present, 0 included; ONE query',
    $totals[$jId($jKunden)] === 2 && $totals[$jId($jSchweiz)] === 2 && $totals[$jId($jDeutsch)] === 1 && $totals[$jId($jGesundheit)] === 1
    && $totals[$jId($jAusland)] === 0 && $totals[$jId($jLieferanten)] === 0 && count($totals) === 7 && $nTotal === 1
    && $tRepo->memberTotals(new ContactGroupTree([])) === []);

$gs = new ContactGroupService($emK = $wireDi());
$gs->update($jId($jGesundheit), new ContactGroupDraft('Gesundheitswesen', $jId($jSchweiz)));
check('J10 rename: the name changes, the place and the sort key stay',
    $db->fetchOne('SELECT name FROM contact_group WHERE id = ?', [$jId($jGesundheit)]) === 'Gesundheitswesen' && $sortOf($jGesundheit) === 1
    && (int) $db->fetchOne('SELECT parent_id FROM contact_group WHERE id = ?', [$jId($jGesundheit)]) === $jId($jSchweiz));
$gs->update($jId($jSchweiz), new ContactGroupDraft('Schweiz', $jId($jLieferanten)));
$mTree = $wireDi()->getRepository(ContactGroup::class)->tree();
check('J11 move: Schweiz goes under Lieferanten at the end of its new siblings; its sub-groups follow (by id, nothing rewritten); the siblings it left are renumbered densely (Ausland 0, Europa 1)',
    $mTree->path($jId($jDeutsch)) === 'Lieferanten › Schweiz › Deutsch' && $mTree->path($jId($jGesundheit)) === 'Lieferanten › Schweiz › Gesundheitswesen'
    && $sortOf($jSchweiz) === 0 && $sortOf($jAusland) === 0 && $sortOf($jEuropa) === 1);
$mTotals = $wireDi()->getRepository(ContactGroup::class)->memberTotals($mTree);
check('J12 … the members follow too: «Eins» keeps Kunden and Deutsch, Kunden now counts only «Eins», Lieferanten both',
    $wireDi()->getRepository(ContactGroup::class)->groupIdsOf((int) $jOne->getId()) === [$jId($jKunden), $jId($jDeutsch)]
    && $mTotals[$jId($jKunden)] === 1 && $mTotals[$jId($jLieferanten)] === 2 && $count('contact_group_member') === 4);
check('J13 the service refuses a move into the own subtree (cycle) and a duplicate on the new level; an unknown group is a ContactException; nothing written',
    throws(fn() => $gs->update($jId($jSchweiz), new ContactGroupDraft('Schweiz', $jId($jDeutsch))), InvalidContactGroupException::class)
    && throws(fn() => $gs->update($jId($jAusland), new ContactGroupDraft('Europa', $jId($jKunden))), InvalidContactGroupException::class)
    && throws(fn() => $gs->update(999999, new ContactGroupDraft('X')), \Z77\Module\Contact\Services\ContactException::class)
    && (int) $db->fetchOne('SELECT parent_id FROM contact_group WHERE id = ?', [$jId($jSchweiz)]) === $jId($jLieferanten)
    && $db->fetchOne('SELECT name FROM contact_group WHERE id = ?', [$jId($jAusland)]) === 'Ausland');
$e = caught(fn() => (new ContactGroupService($wireDi()))->delete($jId($jSchweiz)), ContactGroupInUseException::class);
check('J14 delete refused while the group has a sub-group (owner Q1) — nothing removed',
    $e !== null && $e->groupId === $jId($jSchweiz) && $count('contact_group') === 7 && $count('contact_group_member') === 4);
$contactsBefore = $count('contact');
(new ContactGroupService($wireDi()))->delete($jId($jDeutsch));
check('J15 delete of a group WITH members (owner Q1): its membership rows and the group go in one transaction; the contacts stay, «Eins» keeps Kunden',
    $count('contact_group') === 6 && $count('contact_group_member') === 3 && $count('contact') === $contactsBefore
    && (int) $db->fetchOne('SELECT COUNT(*) FROM contact_group_member WHERE contact_group_id = ?', [$jId($jDeutsch)]) === 0
    && $wireDi()->getRepository(ContactGroup::class)->groupIdsOf((int) $jOne->getId()) === [$jId($jKunden)]);
(new ContactGroupService($wireDi()))->delete($jId($jAusland));
check('J16 an empty leaf is deleted; a group that is gone already is no error (delete twice)',
    $count('contact_group') === 5 && caught(fn() => (new ContactGroupService($wireDi()))->delete($jId($jAusland)), \Throwable::class) === null);
check('J17 the write side is ContactGroupService alone: ContactService has no group method, the contact entity no group field',
    array_filter(get_class_methods(ContactService::class), static fn(string $m) => stripos($m, 'group') !== false) === []
    && !array_key_exists('groups', (new Contact())->mapToArray()));
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Contact\\Migrations']);
check('J18 diff after the group writes still reports NO change', $code !== 0 && str_contains($out, 'No changes detected'));
// contactIdsIn() — the read of the newsletter parameter «Gruppe» (contact-groups-bauplan §7, ui-patterns K8).
// The state now: «Eins» in Kunden; «Zwei» in Lieferanten › Schweiz AND Lieferanten › Schweiz › Gesundheitswesen.
$iRepo  = $wireDi()->getRepository(ContactGroup::class);
$iConn  = (fn() => $this->connection())->call($iRepo);
$iAsked = static fn(): int => (int) $iConn->fetchNumeric("SHOW SESSION STATUS LIKE 'Questions'")[1];
$q0     = $iAsked();
$iNone  = $iRepo->contactIdsIn([]);
$iNoneQ = $iAsked() - $q0 - 1;
$q0     = $iAsked();
$iBoth  = $iRepo->contactIdsIn([$jId($jSchweiz), $jId($jGesundheit)]);
$iBothQ = $iAsked() - $q0 - 1;
$iTree  = $iRepo->tree();
check('J19 contactIdsIn(): the contacts of a set of groups DISTINCT and ascending — «Zwei» in Schweiz AND its sub-group once; with Kunden «Eins» and «Zwei»; a whole subtree (Lieferanten) through subtreeIds(); a deleted or unknown id adds nobody; ONE query, `[]` → `[]` with NONE',
    $iNone === [] && $iNoneQ === 0 && $iBoth === [(int) $jTwo->getId()] && $iBothQ === 1
    && $iRepo->contactIdsIn([$jId($jGesundheit), $jId($jKunden), $jId($jSchweiz)]) === [(int) $jOne->getId(), (int) $jTwo->getId()]
    && $iRepo->contactIdsIn($iTree->subtreeIds($jId($jLieferanten))) === [(int) $jTwo->getId()]
    && $iRepo->contactIdsIn([$jId($jDeutsch), 999999]) === [] && $iTree->subtreeIds($jId($jDeutsch)) === [],
    json_encode([$iNone, $iNoneQ, $iBoth, $iBothQ]));

// ── K7. Adresstypen: a standard list, the code made from the label (ui-patterns-bauplan K7) ─

echo "K7. Address types: the code made from the label, the standard list (ui-patterns K7, owner 2026-12-08)\n";
$kEm     = $wireDi();
$kMaster = new AddressTypeMasterData($kEm);
$kTypes  = $kEm->getRepository(AddressType::class);
check('K7-1 codeFor(): the label through Naming::toSlug() in lower case — «Lager Ost» → lager-ost, «Büro» → buero (umlaut transliterated), «UBS Depot» → ubs-depot (no hyphen per capital)',
    $kMaster->codeFor('Lager Ost') === 'lager-ost' && $kMaster->codeFor('Büro') === 'buero' && $kMaster->codeFor('UBS Depot') === 'ubs-depot'
    && $kMaster->codeFor('  Zürich – Nord!  ') === 'zuerich-nord');
check('K7-2 … cut to 16 characters, no trailing hyphen: «Lieferadresse Zürich Nord» → lieferadresse-zu; «Abholstelle Ost Nord» → abholstelle-ost (the cut fell on a hyphen)',
    $kMaster->codeFor('Lieferadresse Zürich Nord') === 'lieferadresse-zu' && $kMaster->codeFor('Abholstelle Ost Nord') === 'abholstelle-ost');
check('K7-3 … a slug that does not start with a letter, or is shorter than two, gets «typ-» before it; a label without a letter or digit is «typ»',
    $kMaster->codeFor('2. Lager') === 'typ-2-lager' && $kMaster->codeFor('A') === 'typ-a' && $kMaster->codeFor('–') === 'typ' && $kMaster->codeFor('') === 'typ');
check('K7-4 … a code in use (active or not) gets -2: «Newsletter» → newsletter-2 (seed), «Regional» → regional-2 (the deactivated seed row counts too)',
    $kMaster->codeFor('Newsletter') === 'newsletter-2' && $kMaster->codeFor('Regional') === 'regional-2');
$kFirst = new AddressType(['label' => 'Lager Ost']);
$kMaster->assignCode($kFirst);
$kFirstValid = (new AddressTypeValidator($kFirst, $kTypes))->isValid();
$kMaster->save($kFirst);
$kSecond = new AddressType(['label' => 'Lager Ost']);
$kMaster->save($kSecond);                                   // save() makes the code too (a script path)
$kThird = new AddressType(['label' => 'Lager Ost']);
$kMaster->assignCode($kThird);
$kLong1 = new AddressType(['label' => 'Lieferadresse Zürich Nord']);
$kMaster->save($kLong1);
$kLong2 = new AddressType(['label' => 'Lieferadresse Zürich Süd']);
$kMaster->assignCode($kLong2);
check('K7-5 a collision counts up: the second «Lager Ost» → lager-ost-2, the third → lager-ost-3; a cut code that collides keeps the 16: lieferadresse-zu → lieferadresse-2',
    $kFirst->getCode() === 'lager-ost' && $kSecond->getCode() === 'lager-ost-2' && $kThird->getCode() === 'lager-ost-3'
    && $kLong1->getCode() === 'lieferadresse-zu' && $kLong2->getCode() === 'lieferadresse-2');
check('K7-6 every made code passes the validator with its repository (format and uniqueness)',
    $kFirstValid && (new AddressTypeValidator($kThird, $wireDi()->getRepository(AddressType::class)))->isValid()
    && (new AddressTypeValidator($kLong2, $wireDi()->getRepository(AddressType::class)))->isValid()
    && array_reduce(['Büro', '2. Lager', 'A', '–', 'Lieferadresse Zürich Nord'], fn($ok, $l) => $ok && (new AddressTypeValidator(new AddressType(['code' => $kMaster->codeFor($l), 'label' => $l]), $kTypes))->isValid(), true));
$kKeep = new AddressType(['code' => 'eigener-code', 'label' => 'Lager Ost']);
$kMaster->assignCode($kKeep);
$kStored = $wireDi()->getRepository(AddressType::class)->findByCode('lager-ost');
$kStoredCode = $kStored->getCode();
(new AddressTypeMasterData($wireDi()))->assignCode($kStored);
check('K7-7 assignCode() leaves a given code (a seed, a script) and a STORED type alone — an existing code never changes',
    $kKeep->getCode() === 'eigener-code' && $kStored->getCode() === $kStoredCode);
$kEmR    = $wireDi();
$kRename = $kEmR->getRepository(AddressType::class)->findByCode('lager-ost');
$kRename->setLabel('Lager Bern');
(new AddressTypeMasterData($kEmR))->save($kRename);
check('K7-8 renaming «Lager Ost» → «Lager Bern» keeps the code lager-ost (no new type, no new code)',
    $wireDi()->getRepository(AddressType::class)->findByCode('lager-ost')?->getLabel() === 'Lager Bern'
    && $wireDi()->getRepository(AddressType::class)->findByCode('lager-bern') === null);

$kListing = \Z77\Module\Contact\Ui\AddressTypeListing::class;
$kDef     = $kListing::definition();
$kAll  = $wireDi()->getRepository(AddressType::class)->allInOrder();
$kRows = static fn(array $query): array => array_map(fn(AddressType $t) => $t->getCode(), $kListing::apply($kAll, $kDef->read($query)));
$kHeads = array_map(fn($c) => $c->isSlot() ? '·' : $c->label, $kDef->columns());
check('K7-9 the list after the table rule: Aktiv · (pencil) · Bezeichnung · Adressen — no Code column; Bezeichnung searches and sorts, the default sort; the filter extra «active» starts on «active»',
    $kHeads === ['Aktiv', '·', 'Bezeichnung', 'Adressen'] && $kDef->column('f_label')->isSortable() && $kDef->defaultSort === 'label'
    && $kDef->extraDefault('active') === 'active' && $kDef->extras()['active'] === ['active', 'inactive', 'all']);
$kLabels = array_map(fn(AddressType $t) => mb_strtolower($t->getLabel()), $kListing::apply($kAll, $kDef->read(['active' => 'all'])));
$kSorted = $kLabels;
sort($kSorted);
check('K7-10 apply(): «Aktive» hides the deactivated «regional», «Inaktive» shows only it, «Alle» both; an unknown value falls back to «Aktive»; sorted by label A–Z (descending on request)',
    !in_array('regional', $kRows([]), true) && $kRows(['active' => 'inactive']) === ['regional'] && count($kRows(['active' => 'all'])) === count($kAll)
    && $kRows(['active' => 'bogus']) === $kRows([]) && $kLabels === $kSorted
    && $kRows(['active' => 'all', 'dir' => 'desc']) === array_reverse($kRows(['active' => 'all'])));
check('K7-11 the column search «Bezeichnung»: a part, case-insensitive («LAGER» finds «Lager Bern» and «Lager Ost», in label order); combined with the filter («Filiale» only under «Alle»)',
    $kRows(['f_label' => 'LAGER']) === ['lager-ost', 'lager-ost-2']
    && $kRows(['f_label' => 'filiale', 'active' => 'all']) === ['regional'] && $kRows(['f_label' => 'filiale']) === []);
$kNew = new AddressType(['code' => 'zz', 'label' => 'Kurier']);
(fn() => $this->id = 999)->call($kNew);
check('K7-12 nextAfter(): a new row is inserted before the next ACTIVE type by label («Kurier» before «Lager Bern»), none after the last',
    $kListing::nextAfter($kNew, $kAll)?->getCode() === 'lager-ost'
    && $kListing::nextAfter((function () { $t = new AddressType(['code' => 'zzz', 'label' => 'Zzz']); (fn() => $this->id = 998)->call($t); return $t; })(), $kAll) === null);

$kTpl   = __DIR__ . '/../packages/module-contact/res/view/templates/Backend/AddressTypeController/';
$kRow   = file_get_contents($kTpl . '_row.tpl.php');
$kEdit  = file_get_contents($kTpl . 'edit.tpl.php');
$kList  = file_get_contents($kTpl . 'listAction.tpl.php');
$kHelp  = file_get_contents($kTpl . 'list.help.tpl.php');
$kBar   = file_get_contents($kTpl . 'toolbar.tpl.php');
$kTrait = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/AddressTypeControllerTrait.php');
check('K7-13 the row: switch, then the pencil (one action → its icon, opens the edit dialog), then the label as <label for> of its search, then the count; the code is not shown; no ⋮, no tree row',
    strpos($kRow, 'data-fetch-toggle=') < strpos($kRow, '#icon-edit') && strpos($kRow, '#icon-edit') < strpos($kRow, "inputId('f_label')")
    && str_contains($kRow, '/edit?id=') && str_contains($kRow, 'data-entity="addressType:')
    && !str_contains($kRow, 'getCode()') && !str_contains($kRow, '<code>') && !str_contains($kRow, '⋮') && !str_contains($kRow, 'be-tree'));
check('K7-14 the dialog asks for no code (no field, no «z.B. delivery»); the list is a standard list (listReset, listFind, listHead, pager) in a fetch region, no search field; the toolbar carries the filter «active» (the shared listFilter since K1)',
    !str_contains($kEdit, 'name="code"') && !str_contains($kEdit, 'z.B. delivery') && !str_contains($kEdit, '>Code<') && str_contains($kEdit, 'name="label"')
    && str_contains($kList, "partial('partials/listReset'") && str_contains($kList, "partial('partials/listFind'") && str_contains($kList, "partial('partials/listHead'")
    && str_contains($kList, "partial('partials/pager'") && str_contains($kList, 'data-fetch-region=') && !str_contains($kList, 'be-tree') && !str_contains($kList, 'type="search"')
    && str_contains($kBar, "partial('partials/listFilter'") && str_contains($kBar, "'key' => 'active'") && str_contains($kTrait, "addPartials('toolbar', 'Backend/AddressTypeController'"));
check('K7-15 the trait never takes a code from the request (unset before mapping) and makes it before the validator; the «Code ist fix» refusal is gone with the field',
    str_contains($kTrait, "unset(\$body['code'])") && strpos($kTrait, "unset(\$body['code'])") < strpos($kTrait, '->mapFromArray(')
    && strpos($kTrait, '->assignCode($type)') < strpos($kTrait, 'new AddressTypeValidator($type, $this->addressTypeRepo())')
    && !str_contains($kTrait, 'AddressTypeCodeChangedException') && !str_contains($kTrait, 'nach dem Anlegen fix'));
check('K7-16 the help: the «Code» section says what the code is (made from the label, lager-ost, fixed) — no input rules («2–16 Zeichen»), no ⋮; «Stift» and «Aktive ▾» named',
    !str_contains($kHelp, '2–16 Zeichen') && !str_contains($kHelp, '⋮') && !str_contains($kHelp, 'z.B. Code')
    && str_contains($kHelp, 'data-help-field="code"') && str_contains($kHelp, '<code>lager-ost</code>') && str_contains($kHelp, 'bleibt er fix')
    && str_contains($kHelp, '<strong>Stift</strong>') && str_contains($kHelp, '<strong>Aktive ▾</strong>') && str_contains($kHelp, 'data-help-field="label"'));

// ── K1. Kontakte as a standard list; the filters «Aktive» and «Rolle» (ui-patterns-bauplan K1) ─

echo "K1. The contact list as a standard list, the filters «Aktive ▾» / «Rolle ▾» (ui-patterns K1, owner 2026-12-08)\n";
$k1Em  = $wireDi();
$k1Svc = new ContactService($k1Em);
$k1Addr = static fn(string $name, string $zip, string $city): Address => new Address(['name' => $name, 'street' => 'Weg', 'house_no' => '1', 'zip' => $zip, 'city' => $city, 'country' => 'CH']);
$k1Alpha = new Contact(['kind' => 'organisation', 'company' => 'K1 Alpha AG', 'first_name' => 'Hans', 'last_name' => 'Muster', 'language' => 'de', 'email' => 'alpha@k1-muster.ch', 'phone' => '061 111 11 11']);
$k1Alpha->addAddress(new ContactAddress($k1Alpha, 'main', $k1Addr('K1 Alpha AG', '4051', 'Basel')));
$k1Beta = new Contact(['kind' => 'organisation', 'company' => 'K1 Beta GmbH', 'language' => 'de', 'email' => 'beta@k1-muster.ch']);
// The invoice address in Basel comes FIRST in link order — «Ort» is the MAIN address (Zürich).
$k1Beta->addAddress(new ContactAddress($k1Beta, 'invoice', $k1Addr('K1 Beta GmbH', '4001', 'Basel')));
$k1Beta->addAddress(new ContactAddress($k1Beta, 'main', $k1Addr('K1 Beta GmbH', '8001', 'Zürich')));
$k1Delta = new Contact(['kind' => 'organisation', 'company' => 'K1 Delta AG', 'language' => 'de', 'phone' => '044 999 00 00']);
$k1Gamma = new Contact(['kind' => 'person', 'first_name' => 'Lea', 'last_name' => 'K1 Gamma', 'company' => 'Atelier Rot', 'language' => 'de']);
$k1Gamma->addAddress(new ContactAddress($k1Gamma, 'main', $k1Addr('K1 Gamma', '4057', 'Basel')));
foreach ([$k1Alpha, $k1Beta, $k1Delta, $k1Gamma] as $k1c) { $k1Svc->save($k1c); }
$k1Svc->setActive($k1Gamma, false);
$k1Ids  = ['alpha' => (int) $k1Alpha->getId(), 'beta' => (int) $k1Beta->getId(), 'delta' => (int) $k1Delta->getId(), 'gamma' => (int) $k1Gamma->getId()];
$k1Name = array_flip($k1Ids);
$k1Repo = $wireDi()->getRepository(Contact::class);
$k1Def  = \Z77\Module\Contact\Ui\ContactListing::definition(['probe']);
/** The contacts a query finds (always narrowed to the K1 contacts by name unless f_name is given), as short names. */
$k1Find = static function (array $query, ?array $only = null, array $except = []) use ($k1Repo, $k1Def, $k1Name): array {
    $search = \Z77\Module\Contact\Ui\ContactListing::search($k1Def->read($query + ['f_name' => 'K1']), $only, $except);
    return array_map(static fn(Contact $c): string => $k1Name[(int) $c->getId()] ?? '?', $k1Repo->findBySearch($search, 0, 50));
};
$k1Count = static fn(array $query, ?array $only = null, array $except = []): int => $k1Repo->countBySearch(\Z77\Module\Contact\Ui\ContactListing::search($k1Def->read($query + ['f_name' => 'K1']), $only, $except));
$k1Heads = array_map(fn($c) => $c->isSlot() ? '·' : $c->label, $k1Def->columns());
check('K1-1 the list after the table rule: Aktiv · (⋮) · Name · Ort · E-Mail · Telefon; every data column searches, only Name sorts (Ort NOT — open point 7), the default sort; 50 per page; Telefon drops first, E-Mail next',
    $k1Heads === ['Aktiv', '·', 'Name', 'Ort', 'E-Mail', 'Telefon']
    && $k1Def->searchKeys() === ['f_name', 'f_city', 'f_email', 'f_phone'] && $k1Def->sorts() === ['name'] && $k1Def->defaultSort === 'name'
    && !$k1Def->column('f_city')->isSortable() && $k1Def->pageSize === 50
    && $k1Def->column('f_phone')->priority === '3' && $k1Def->column('f_email')->priority === '2' && $k1Def->column('f_city')->priority === null);
check('K1-2 the extras: «active» = active (default) · inactive · all; «role» = \'\' (all, default) · every listing role · «_none» (a value no role key can take); without a role only \'\' and «_none»',
    $k1Def->extras()['active'] === ['active', 'inactive', 'all'] && $k1Def->extraDefault('active') === 'active'
    && $k1Def->extras()['role'] === ['', 'probe', '_none'] && $k1Def->extraDefault('role') === ''
    && \Z77\Module\Contact\Ui\ContactListing::definition()->extras()['role'] === ['', '_none']
    && preg_match(\Z77\Module\Contact\Roles\ContactRoles::KEY_PATTERN, \Z77\Module\Contact\Ui\ContactListing::NO_ROLE) === 0
    && $k1Def->read(['role' => 'nope'])->extra('role') === '' && $k1Def->read(['active' => 'bogus'])->extra('active') === 'active');
check('K1-3 the active filter: «Aktive» (default) hides the deactivated Gamma, «Inaktive» shows only it, «Alle» all four — sorted by the shown name (company / last name), descending on request; the count follows',
    $k1Find([]) === ['alpha', 'beta', 'delta'] && $k1Count([]) === 3
    && $k1Find(['active' => 'inactive']) === ['gamma'] && $k1Count(['active' => 'inactive']) === 1
    && $k1Find(['active' => 'all']) === ['alpha', 'beta', 'delta', 'gamma'] && $k1Count(['active' => 'all']) === 4
    && $k1Find(['active' => 'all', 'dir' => 'desc']) === ['gamma', 'delta', 'beta', 'alpha']);
check('K1-4 the column «Name»: company, last or first name, the person in either order («Hans Muster», «muster hans» find Alpha by its contact person); «Beta» finds Beta',
    $k1Find(['f_name' => 'Hans Muster']) === ['alpha'] && $k1Find(['f_name' => 'muster hans']) === ['alpha'] && $k1Find(['f_name' => 'k1 beta']) === ['beta']
    && $k1Find(['f_name' => 'Lea K1 Gamma', 'active' => 'all']) === ['gamma']);
check('K1-5 the column «Ort» searches the MAIN address — town, zip or «zip town»: «Basel» finds Alpha (and the inactive Gamma under «Alle»), NOT Beta (its Basel address is the invoice one); «8001 Zürich» finds Beta; a contact without address is never found by town',
    $k1Find(['f_city' => 'Basel']) === ['alpha'] && $k1Find(['f_city' => 'basel', 'active' => 'all']) === ['alpha', 'gamma']
    && $k1Find(['f_city' => '4051']) === ['alpha'] && $k1Find(['f_city' => '8001 Zürich']) === ['beta'] && $k1Find(['f_city' => '4001']) === []);
check('K1-6 the columns «E-Mail» and «Telefon» search the contact\'s own e-mail / phone; the columns AND together; LIKE wildcards stay literal',
    $k1Find(['f_email' => 'beta@k1']) === ['beta'] && $k1Find(['f_phone' => '999']) === ['delta'] && $k1Find(['f_phone' => '061 111']) === ['alpha']
    && $k1Find(['f_city' => 'Basel', 'f_email' => 'beta']) === [] && $k1Find(['f_email' => '%']) === [] && $k1Find(['f_email' => '_']) === []);
$k1Role = static fn(array $ids, string $label): object => new class($ids, $label) implements \Z77\Module\Contact\Roles\ContactRoleInterface, \Z77\Module\Contact\Roles\ListsContacts {
    public function __construct(private array $ids, private string $text) {}
    public function label(): string { return $this->text; }
    public function state(Contact $contact): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(in_array($contact->getId(), $this->ids, true)); }
    public function stateForNew(): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(false); }
    public function switchOn(Contact $contact): void {}
    public function switchOff(Contact $contact): void {}
    public function contactIds(): array { return $this->ids; }
    public function provesCustomer(): bool { return true; }
};
$k1Roles = ['probe' => $k1Role([$k1Ids['alpha'], $k1Ids['gamma']], 'Probe'), 'other' => $k1Role([$k1Ids['delta']], 'Andere')];
$k1Host  = new class { use ContactControllerTrait; };
$k1Ids4  = (new \ReflectionMethod($k1Host, 'roleFilterIds'))->invoke(null, 'probe', $k1Roles);
$k1None  = (new \ReflectionMethod($k1Host, 'roleFilterIds'))->invoke(null, '_none', $k1Roles);
$k1All   = (new \ReflectionMethod($k1Host, 'roleFilterIds'))->invoke(null, '', $k1Roles);
check('K1-7 the role filter (a stub role listing Alpha + Gamma, another listing Delta): a role → only its holders (id IN), «ohne Rolle» → none of ANY listing role\'s holders (id NOT IN), «Alle» → not narrowed; a role holding nobody → nothing, count 0',
    $k1Ids4 === [[$k1Ids['alpha'], $k1Ids['gamma']], []] && $k1All === [null, []]
    && $k1None[0] === null && array_values(array_diff([$k1Ids['alpha'], $k1Ids['gamma'], $k1Ids['delta']], $k1None[1])) === [] && count($k1None[1]) === 3
    && $k1Find([], $k1Ids4[0]) === ['alpha'] && $k1Find(['active' => 'all'], $k1Ids4[0]) === ['alpha', 'gamma']
    && $k1Find(['active' => 'all'], null, $k1None[1]) === ['beta'] && $k1Count(['active' => 'all'], null, $k1None[1]) === 1
    && $k1Find([], []) === [] && $k1Count([], []) === 0);
check('K1-8 the options of «Rolle ▾»: «Alle», each listing role by its label (singular — open point 1), «ohne Rolle»; none without a listing role (the filter is not shown)',
    \Z77\Module\Contact\Ui\ContactListing::roleOptions(['probe' => 'Probe', 'other' => 'Andere']) === ['' => 'Alle', 'probe' => 'Probe', 'other' => 'Andere', '_none' => 'ohne Rolle']
    && \Z77\Module\Contact\Ui\ContactListing::roleOptions([]) === []
    && throws(fn() => new \Z77\Module\Contact\Repositories\ContactSearch(sort: 'city'), \InvalidArgumentException::class)
    && throws(fn() => new \Z77\Module\Contact\Repositories\ContactSearch(active: 'bogus'), \InvalidArgumentException::class));
$k1Links = $wireDi()->getRepository(ContactAddress::class);
$k1Read  = $wireDi()->getRepository(Contact::class);
check('K1-9 the cells: Name = the company with the contact person beside it (an organisation), «Last First» with the company beside it (a person); Ort = zip and town of the first MAIN address (not the invoice one listed first), \'\' without',
    \Z77\Module\Contact\Ui\ContactListing::nameParts($k1Read->find($k1Ids['alpha'])) === ['K1 Alpha AG', 'Muster Hans']
    && \Z77\Module\Contact\Ui\ContactListing::nameParts($k1Read->find($k1Ids['gamma'])) === ['K1 Gamma Lea', 'Atelier Rot']
    && \Z77\Module\Contact\Ui\ContactListing::nameParts($k1Read->find($k1Ids['delta'])) === ['K1 Delta AG', '']
    && \Z77\Module\Contact\Ui\ContactListing::place($k1Links->findByContact($k1Read->find($k1Ids['beta']))) === '8001 Zürich'
    && \Z77\Module\Contact\Ui\ContactListing::place([]) === '');

$k1Tpl    = __DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/';
$k1Row    = file_get_contents($k1Tpl . '_row.tpl.php');
$k1List   = file_get_contents($k1Tpl . 'listAction.tpl.php');
$k1Bar    = file_get_contents($k1Tpl . 'toolbar.tpl.php');
$k1Help   = file_get_contents($k1Tpl . 'list.help.tpl.php');
$k1Host2  = (string) @file_get_contents(__DIR__ . '/../packages/module-backend/res/view/templates/Contact/ContactController/list.hc2.tpl.php');
$k1Filter = file_get_contents(__DIR__ . '/../packages/kernel/shared/res/view/templates/partials/listFilter.tpl.php');
check('K1-10 the row: the switch in a LEFT leading cell (be-list__cell--switch, aria-label «Aktiv: …»), then the pencil (the contact dialog — K3 replaced the ⋮), then Name (be-list__cell--name) · Ort · E-Mail · Telefon, each a <label for> of its column search; no tree row',
    str_contains($k1Row, 'be-list__cell be-list__cell--switch') && strpos($k1Row, 'be-list__cell--switch') < strpos($k1Row, 'data-fetch-toggle=')
    && str_contains($k1Row, "e('Aktiv: '") && strpos($k1Row, 'data-fetch-toggle=') < strpos($k1Row, '/edit?id=')
    && strpos($k1Row, '/edit?id=') < strpos($k1Row, "inputId('f_name')") && strpos($k1Row, "inputId('f_name')") < strpos($k1Row, "inputId('f_city')")
    && strpos($k1Row, "inputId('f_city')") < strpos($k1Row, "inputId('f_email')") && strpos($k1Row, "inputId('f_email')") < strpos($k1Row, "inputId('f_phone')")
    && str_contains($k1Row, 'be-list__cell be-list__cell--name') && str_contains($k1Row, 'data-entity="contact:')
    && !str_contains($k1Row, 'be-tree__node') && !str_contains($k1Row, 'be-list__cell--actions'));
check('K1-11 the list is a standard list (listReset, listFind, listHead, pager) in a fetch region, the table states its active filter (data-active-filter); no search field, no ?q= in the list, the toolbar or the host; the trait reads no `q` any more',
    str_contains($k1List, "partial('partials/listReset'") && str_contains($k1List, "partial('partials/listFind'") && str_contains($k1List, "partial('partials/listHead'")
    && str_contains($k1List, "partial('partials/pager'") && str_contains($k1List, 'data-fetch-region=') && str_contains($k1List, 'data-active-filter="<?= e($filter) ?>"')
    && str_contains($k1List, 'data-entity-list="contact"') && !str_contains($k1List, 'be-tree')
    && !str_contains($k1List . $k1Bar . $k1Host2, 'type="search"') && !str_contains($k1List . $k1Bar . $k1Host2, 'name="q"')
    && !str_contains($traitSource, "getGetParameter('q')") && str_contains($traitSource, 'countBySearch(') && str_contains($traitSource, 'findBySearch('));
check('K1-12 the toolbar: «Aktive ▾» and «Rolle ▾» through the shared partials/listFilter (keys active / role, «Rolle» only with options); the backend hc2 slot gets it from the trait (no backend host file); a new contact is inserted under the list\'s head',
    str_contains($k1Bar, "partial('partials/listFilter'") && str_contains($k1Bar, "'key' => 'active'") && str_contains($k1Bar, "'key' => 'role'")
    && str_contains($k1Bar, "(\$roleOptions ?? []) !== []") && $k1Host2 === '' && str_contains($traitSource, "addPartials('toolbar', 'Backend/ContactController', self::CONTACT_NS, 'hc2')")
    && str_contains($traitSource, "insertRow('contact', \$this->contactRowHtml(\$contact), 'after', '', FetchResponse::listTarget('contact') . ' > .be-list__head')"));
check('K1-13 the shared filter (Z77\\Shared partials/listFilter, Rule 9): links over a list extra through the tree picker with a FLAT node list (a tree only when `parents` is given — K4) — ListState::query(), the extra\'s default as «all», no <select>, no <form>, no script of its own',
    str_contains($k1Filter, "partial('partials/treePicker'") && str_contains($k1Filter, '$state->query([$key =>') && str_contains($k1Filter, '$parents = $parents ?? [];')
    && str_contains($k1Filter, "'parent' => \$parent === null ? null : (string) \$parent")
    && str_contains($k1Filter, 'extraDefault($key)') && !str_contains($k1Filter, '<select') && !str_contains($k1Filter, '<form') && !str_contains($k1Filter, '<script'));
$k1Scss = file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_list.scss');
$k1Css  = file_get_contents(__DIR__ . '/../packages/module-backend/res/assets/css/base.css');
check('K1-14 LIST-INACTIVE-STRIKE-001 (owner 2026-12-08): an inactive row strikes its NAME cell (a class, not :first-of-type); under data-active-filter="inactive" nothing is muted or struck (v2 and v1); the switch cell is a left leading cell — in the SCSS source and the built base.css',
    str_contains($k1Scss, '.be-list__row--inactive .be-list__cell--name { text-decoration: line-through; }') && !str_contains($k1Scss, ':first-of-type { text-decoration')
    && str_contains($k1Scss, '[data-active-filter="inactive"] .be-list__row--inactive .be-list__cell { opacity: 1; }')
    && str_contains($k1Scss, '[data-active-filter="inactive"] .be-tree__node--inactive') && str_contains($k1Scss, '.be-list__cell--switch {')
    && str_contains($k1Css, '.be-list__row--inactive .be-list__cell--name{text-decoration:line-through}') && !str_contains($k1Css, ':first-of-type{text-decoration:line-through}')
    && str_contains($k1Css, '[data-active-filter=inactive] .be-list__row--inactive .be-list__cell--name{text-decoration:none}'));
$k1TypeRow  = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/AddressTypeController/_row.tpl.php');
$k1TypeList = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/AddressTypeController/listAction.tpl.php');
$k1TypeBar  = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/AddressTypeController/toolbar.tpl.php');
$k1Article  = file_get_contents(__DIR__ . '/../packages/module-article/res/view/templates/Backend/ArticleController/_row.tpl.php');
check('K1-15 the address types follow: the switch in the left leading cell, «Bezeichnung» named as the name cell, the table states its filter, the toolbar is the shared filter (K7\'s interim GET form with «Anzeigen» gone); the article list names «Bezeichnung», not «Nr.» / «Warengruppe»',
    str_contains($k1TypeRow, 'be-list__cell be-list__cell--switch') && !str_contains($k1TypeRow, 'be-list__cell--actions') && str_contains($k1TypeRow, 'be-list__cell be-list__cell--name')
    && str_contains($k1TypeList, 'data-active-filter=') && !str_contains($k1TypeBar, '<form') && !str_contains($k1TypeBar, 'Anzeigen') && !str_contains($k1TypeBar, 'INTERIM')
    && preg_match('~class="be-list__cell be-list__cell--name" for="<\?= e\(\$definition->inputId\(\'f_name\'\)\) \?>"~', $k1Article) === 1);
check('K1-16 the help: the list paragraph names the columns, the magnifier / a click into a cell, «Aktive ▾» and «Rolle ▾», «Zurücksetzen» keeping the filters; no search field and no 200-limit any more',
    str_contains($k1Help, '<strong>Aktive ▾</strong>') && str_contains($k1Help, '<strong>Rolle ▾</strong>') && str_contains($k1Help, 'ein Klick in eine Zelle öffnet die Suche') && !str_contains($k1Help, 'Lupe')
    && str_contains($k1Help, 'ohne Rolle') && str_contains($k1Help, '<strong>Zurücksetzen</strong>')
    && !str_contains($k1Help, 'Das Suchfeld') && !str_contains($k1Help, 'höchstens 200') && !str_contains($k1Help, 'blättert noch nicht'));

// ── K2. The contact dialog: large, two columns, one scroll area, roles with «Speichern» (ui-patterns-bauplan K2) ─

echo "K2. The contact dialog: two columns, roles saved with «Speichern» (ui-patterns K2, owner 2026-12-08)\n";
$k2Host = new class { use ContactControllerTrait; };
$k2Call = static fn(string $method, mixed ...$args): mixed => (new \ReflectionMethod($k2Host, $method))->invoke(null, ...$args);
$k2State = static fn(bool $on, string $offConfirm = '', bool $switchable = true, string $reason = ''): \Z77\Module\Contact\Roles\ContactRoleState
    => new \Z77\Module\Contact\Roles\ContactRoleState($on, switchable: $switchable, reason: $reason, offConfirm: $offConfirm);
check('K2-1 the posted roles: roles[<key>] — the switch\'s boolean (core.js) or the hidden 0 / the field\'s 1 (a plain form); only registered keys, an absent key is no change; the ticks roles_confirm[<key>]',
    $k2Call('postedRoles', ['roles' => ['debtor' => true, 'creditor' => '0', 'nope' => '1']], ['debtor', 'creditor', 'other']) === ['debtor' => true, 'creditor' => false]
    && $k2Call('postedRoles', ['roles' => ['debtor' => '1']], ['debtor']) === ['debtor' => true] && $k2Call('postedRoles', ['roles' => ['debtor' => false]], ['debtor']) === ['debtor' => false]
    && $k2Call('postedRoles', [], ['debtor']) === [] && $k2Call('postedRoles', ['roles' => 'x'], ['debtor']) === []
    && $k2Call('confirmedRoles', ['roles_confirm' => ['debtor' => true, 'creditor' => false, 'x' => '1']]) === ['debtor' => true, 'x' => true]
    && $k2Call('confirmedRoles', []) === []);
$k2States = ['ask' => $k2State(true, 'Weg?'), 'locked' => $k2State(true, 'Weg?', false, 'Belege'), 'plain' => $k2State(true), 'off' => $k2State(false, '', false, 'inaktiv')];
$k2Plan  = $k2Call('rolePlan', ['ask' => false, 'locked' => false, 'plain' => false, 'off' => true], $k2States, []);
$k2Tick  = $k2Call('rolePlan', ['ask' => false], $k2States, ['ask' => true]);
$k2Same  = $k2Call('rolePlan', ['ask' => true, 'off' => false], $k2States, []);
check('K2-2 the role plan (nothing written): OFF of a role naming offConfirm is ASKED — without the tick it stops the save (unconfirmed), with it a change; OFF of a state that is not switchable is refused with its reason, WITHOUT the question (interim until K6); ON is a change even where the state is not switchable (the role refuses at the save); an unchanged or absent role is nothing',
    $k2Plan === ['changes' => ['plain' => false, 'off' => true], 'refused' => ['locked' => 'Belege'], 'confirm' => ['ask'], 'unconfirmed' => ['ask']]
    && $k2Tick === ['changes' => ['ask' => false], 'refused' => [], 'confirm' => ['ask'], 'unconfirmed' => []]
    && $k2Same === ['changes' => [], 'refused' => [], 'confirm' => [], 'unconfirmed' => []]
    && $k2Call('rolePlan', ['locked' => false], ['locked' => $k2State(true, '', false)], [])['refused'] !== []);
$k2Calls   = new \ArrayObject();   // the switches the two stub roles saw, in order
$k2Refuser = new class implements \Z77\Module\Contact\Roles\ContactRoleInterface {
    public static ?\ArrayObject $calls = null;
    public function label(): string { return 'Erste'; }
    public function state(Contact $contact): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(false); }
    public function stateForNew(): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(false); }
    public function switchOn(Contact $contact): void { self::$calls[] = 'Erste on'; throw new \Z77\Module\Contact\Roles\ContactRoleRefusedException('Erste geht nicht.'); }
    public function switchOff(Contact $contact): void { self::$calls[] = 'Erste off'; }
};
$k2Taker = new class implements \Z77\Module\Contact\Roles\ContactRoleInterface {
    public static ?\ArrayObject $calls = null;
    public function label(): string { return 'Zweite'; }
    public function state(Contact $contact): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(true); }
    public function stateForNew(): \Z77\Module\Contact\Roles\ContactRoleState { return new \Z77\Module\Contact\Roles\ContactRoleState(false); }
    public function switchOn(Contact $contact): void { self::$calls[] = 'Zweite on'; }
    public function switchOff(Contact $contact): void { self::$calls[] = 'Zweite off'; }
};
$k2Refuser::$calls = $k2Calls;
$k2Taker::$calls   = $k2Calls;
// A host whose registry holds the two stubs (the registry instantiates a role by its class, as E13f).
$k2Apply = new class(new \Z77\Module\Contact\Roles\ContactRoles(['first' => get_class($k2Refuser), 'second' => get_class($k2Taker)])) {
    use ContactControllerTrait;
    public object $messageService;
    public function __construct(private \Z77\Module\Contact\Roles\ContactRoles $stubRoles) { $this->messageService = new class { public array $flashes = []; public function pushFlash(string $type, string $text): void { $this->flashes[] = $type . ': ' . $text; } }; }
    private function contactRoles(): \Z77\Module\Contact\Roles\ContactRoles { return $this->stubRoles; }
    public function apply(Contact $contact, array $changes): array { return $this->applyRoles($contact, $changes); }
};
$k2Refused = $k2Apply->apply(new Contact(['kind' => 'person', 'last_name' => 'Probe', 'language' => 'de']), ['second' => false, 'first' => true]);
check('K2-3 applyRoles(): the changed roles in REGISTRATION order, each through its own switch; a refusal does not stop the others and comes back as its sentence (the role line\'s error), a done change as a flash',
    $k2Refused === ['first' => 'Erste geht nicht.'] && $k2Calls->getArrayCopy() === ['Erste on', 'Zweite off']
    && $k2Apply->messageService->flashes === ['success: «Probe» ist nicht mehr Zweite']);
$k2Src  = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php');
$k2EditFn = substr($k2Src, strpos($k2Src, 'protected function editAction()'), strpos($k2Src, 'private function editFields(') - strpos($k2Src, 'protected function editAction()'));
check('K2-4 the edit save in order (source): the posted draft checked and the roles planned FIRST — an unconfirmed «off» or a field error returns the dialog with the POSTED values before anything is written; then ContactService::update(); then applyRoles(); a refusal keeps the saved contact — the dialog again with the sentence on the role line and the list row refilled, no close-modal',
    strpos($k2EditFn, "self::rolePlan(") < strpos($k2EditFn, "\$plan['unconfirmed'] !== []")
    && strpos($k2EditFn, "\$plan['unconfirmed'] !== []") < strpos($k2EditFn, '$this->contactService()->update(')
    && strpos($k2EditFn, 'ContactService::draftOf($contact, $values)') < strpos($k2EditFn, "\$plan['unconfirmed'] !== []")
    && strpos($k2EditFn, '$this->contactService()->update(') < strpos($k2EditFn, '$this->applyRoles($contact, $plan[\'changes\'])')
    && str_contains($k2EditFn, "->addCommand('replace-html', ['target' => FetchResponse::rowTarget('contact'")
    && substr_count($k2EditFn, "addCommand('close-modal')") === 1 && str_contains($k2EditFn, "\$plan['refused'] + \$this->applyRoles(")
    && !str_contains($k2Src, 'applyRolesToNew') && !str_contains($k2Src, 'rolesAnswer') && !str_contains($k2Src, "'contactRole.'"));
$k2Tpl    = __DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/';
$k2Edit   = file_get_contents($k2Tpl . 'edit.tpl.php');
$k2Roles  = file_get_contents($k2Tpl . '_roles.tpl.php');
check('K2-6 the dialog: ONE body (be-modal__body--blocks) in ONE form, two columns of blocks with declared measures (--be-form-blocks); left Kontakt (+ Erste Adresse on «add»), right Rollen and Gruppen, without either no right column; the role line: hidden 0, the switch NEVER disabled, the summary only for a role that is on, the link; the question as a tick roles_confirm[<key>] «Ja, <Rolle> entfernen»; the refusal under the line',
    substr_count($k2Edit, 'class="be-modal__body') === 1 && str_contains($k2Edit, 'class="be-modal__body be-modal__body--blocks"') && str_contains($k2Edit, '--be-form-blocks:')
    && substr_count($k2Edit, 'class="be-form__column"') === 2 && strpos($k2Edit, '>Kontakt</h3>') < strpos($k2Edit, '<div class="be-form__column"><?= raw($right) ?></div>')
    && strpos($k2Edit, "partial('Backend/ContactController/_roles'") < strpos($k2Edit, "partial('Backend/ContactController/_groupFields'") && str_contains($k2Edit, "<?php if (\$right !== ''): ?>")
    && !str_contains($k2Roles, 'disabled') && str_contains($k2Roles, "\$state->on && \$state->summary !== ''") && str_contains($k2Roles, 'name="roles_confirm[')
    && str_contains($k2Roles, '>Ja, <?= e($role[\'label\']) ?> entfernen<') && str_contains($k2Roles, 'data-z77-field-error><?= e($role[\'error\']) ?>')
    && !str_contains($k2Roles, '<form') && !str_contains($k2Roles, 'sofort'));
$k2Modal = file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_modal.scss');
$k2Forms = file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_forms.scss');
$k2Css   = file_get_contents(__DIR__ . '/../packages/module-backend/res/assets/css/base.css');
check('K2-7 «as large as its content needs» (backend-screen.md §4): the block dialog is fit-content up to 95vw, no pixel cap; beside the docked help calc(100vw - 28rem); the body is the ground, the blocks its cards; ⤢ still wins (after it) — in the SCSS source and the built base.css',
    preg_match('/\.be-modal:has\(\.be-modal__body--blocks\)\s*\{\s*width:\s*fit-content;\s*max-width:\s*95vw;\s*\}/', $k2Modal) === 1
    && strpos($k2Modal, '.be-modal:has(.be-modal__body--blocks) {') < strpos($k2Modal, '.be-modal[data-fullscreen] {')
    && str_contains($k2Modal, '.be-modal:has(.be-modal__body--blocks):has(> .z77-help.is-docked:not(.is-full))') && str_contains($k2Modal, '.be-modal__body--blocks {')
    && str_contains($k2Forms, '.be-form__column {') && str_contains($k2Forms, '.be-form__block > .be-form__grid { margin-bottom: 0; }')
    && str_contains($k2Css, '.be-modal:has(.be-modal__body--blocks){width:fit-content;max-width:95vw}') && str_contains($k2Css, '.be-form__column{'));
$k2Help = file_get_contents($k2Tpl . 'list.help.tpl.php');
// Without the «Adressen» part: since K3 an address IS saved at once in its own window (the help says so,
// «sofort») — the «no sofort» guards the dialog's own fields and roles, which wait for «Speichern».
$k2HelpDialog = substr($k2Help, 0, (int) strpos($k2Help, '<h4>Adressen</h4>')) . substr($k2Help, (int) strpos($k2Help, '<section data-help-field="roles">'));
check('K2-8 the help: roles are taken with «Speichern» — no «sofort», no greyed switch; a section for the roles (F1 on them)',
    str_contains($k2Help, '<h4>Adressen</h4>') && !str_contains($k2HelpDialog, 'sofort') && !str_contains($k2Help, 'ausgegraut') && str_contains($k2Help, '<section data-help-field="roles">')
    && str_contains($k2Help, 'Ja, … entfernen'));

// ── K3. Addresses as cards, the address window in three groups, the «Aktionen» dialog gone (ui-patterns-bauplan K3) ─

echo "K3. Addresses as cards in the contact dialog, the address window above it, the pencil in the row (ui-patterns K3, owner 2026-12-08)\n";
$k3Full = new Address(['salutation' => 'Herr', 'title' => 'Dr.', 'first_name' => 'Hans', 'name' => 'Muster', 'address_row' => 'c/o  Firma', 'street' => 'Bahnhofstrasse', 'house_no' => '1', 'zip' => '8001', 'city' => 'Zürich', 'email' => 'h@muster.ch', 'phone' => '044 111 22 33']);
$k3Org  = new Address(['name' => 'Muster AG', 'zip' => '79539', 'city' => 'Lörrach', 'country' => 'de']);
check('K3-1 Address::lines() — the letter lines of a card: salutation, «title first name name», the address row (spaces collapsed), street + no., zip + town; the country only when not the home country (as debtor\'s AddressSnapshot::lines()); empty parts leave no line; contactLine() «e-mail · phone», \'\' without',
    $k3Full->lines() === ['Herr', 'Dr. Hans Muster', 'c/o Firma', 'Bahnhofstrasse 1', '8001 Zürich']
    && $k3Org->lines() === ['Muster AG', '79539 Lörrach', 'DE'] && $k3Org->lines('DE') === ['Muster AG', '79539 Lörrach']
    && (new Address())->lines() === [] && $k3Full->contactLine() === 'h@muster.ch · 044 111 22 33' && $k3Org->contactLine() === '');
$k3Tpl    = __DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/';
$k3Cards  = file_get_contents($k3Tpl . '_addressCards.tpl.php');
$k3Edit   = file_get_contents($k3Tpl . 'edit.tpl.php');
$k3Window = file_get_contents($k3Tpl . 'editAddress.tpl.php');
$k3Remove = file_get_contents($k3Tpl . 'confirmRemoveAddress.tpl.php');
$k3Fields = file_get_contents($k3Tpl . '_addressFields.tpl.php');
$k3Row    = file_get_contents($k3Tpl . '_row.tpl.php');
$k3Help   = file_get_contents($k3Tpl . 'list.help.tpl.php');
$k3WinHelp = (string) @file_get_contents($k3Tpl . 'editAddress.help.tpl.php');
$k3Src    = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php');
// The markup without PHP comments: a template's docblock names what is gone and why (`data-fetch-get`, ⋮,
// `.be-modal__header`) — the «not there» conditions are about the rendered markup, not the explanation.
$codeOf   = static fn(string $src): string => implode('', array_map(static fn($t): string => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t, token_get_all($src)));
check('K3-2 the cards (an exception to the table rule — contact.md): ONE block node data-entity="contactAddresses:<id>", «+ Adresse» in its head, one .be-form__card per link — the type (and «Bezeichnung») as the head, «Bearbeiten» on the card, the letter lines, e-mail · phone; both open the address WINDOW (data-window-open), no data-fetch-get, no table, no form of its own',
    str_contains($k3Cards, 'data-entity="contactAddresses:<?= (int) $contactId ?>"') && str_contains($k3Cards, 'class="be-form__block-head"')
    && str_contains($k3Cards, 'data-window-open="<?= e($actionBase) ?>/add-address?id=') && str_contains($k3Cards, 'data-window-open="<?= e($actionBase) ?>/edit-address?id=')
    && str_contains($k3Cards, 'class="be-form__card"') && str_contains($k3Cards, 'class="be-form__card-label"') && str_contains($k3Cards, '$addressTypes->labelOf($link->getTypeCode())')
    && str_contains($k3Cards, '$address->lines()') && str_contains($k3Cards, '$address->contactLine()') && str_contains($k3Cards, '>Bearbeiten</button>')
    && !str_contains($codeOf($k3Cards), 'data-fetch-get') && !str_contains($codeOf($k3Cards), 'be-list__table') && !str_contains($codeOf($k3Cards), '<form'));
check('K3-3 the dialog shows the cards on «edit» only, in the LEFT column after «Kontakt» (before the right column); «add» keeps «Erste Adresse»; the trait reads the cards by the contact id (a re-rendered draft shows the stored addresses)',
    str_contains($k3Edit, "<?php if (!\$isNew && !empty(\$addressCards)): ?>") && strpos($k3Edit, '>Kontakt</h3>') < strpos($k3Edit, "partial('Backend/ContactController/_addressCards'")
    && strpos($k3Edit, "partial('Backend/ContactController/_addressCards'") < strpos($k3Edit, '>Erste Adresse</h3>')
    && strpos($k3Edit, "partial('Backend/ContactController/_addressCards'") < strpos($k3Edit, '<div class="be-form__column"><?= raw($right) ?></div>')
    && str_contains($k3Src, "'addressCards' => \$isNew ? null : \$this->addressCardVars((int) \$shown->getId())") && str_contains($k3Src, '$contact = $this->contacts()->find($contactId);'));
check('K3-4 the address editor is a WINDOW (WIN-002 — the popup holds the contact): root data-window="contact-address" with its title, no .be-modal__header; the action row Speichern · «Entfernen …» (edit only, data-window-link to the question), no «Schliessen» (the × of the window); the fields grouped; the question loads into the same window, its warning kept, «Abbrechen» back to the editor, the row at the end',
    str_contains($k3Window, ' data-window="contact-address"') && str_contains($k3Window, 'data-window-title="') && !str_contains($codeOf($k3Window), 'be-modal__header')
    && str_contains($k3Window, "/confirm-remove-address?id=' . (int) \$link->getId()) . '\" data-window-link>Entfernen …</a>") && str_contains($k3Window, "'extra' => \$remove")
    && str_contains($k3Window, "'grouped'          => true") && str_contains($k3Window, 'data-fetch-post="<?= e($target) ?>"')
    && str_contains($k3Remove, ' data-window="contact-address"') && str_contains($k3Remove, 'Bereits erstellte Belege behalten ihre Kopie.')
    && str_contains($k3Remove, "'cancelHref' => \$actionBase . '/edit-address?id='") && str_contains($k3Remove, "'end' => true") && !str_contains($codeOf($k3Remove), 'be-modal__header'));
$k3Answer = substr($k3Src, strpos($k3Src, 'private function addressesAnswer('), 700);
check('K3-5 a save in the window (add, edit, remove) answers with the cards replaced in place (replaceRow contactAddresses), the contact\'s list row (its «Ort» follows) and close-window — never close-modal: the dialog beneath stays with what was typed',
    str_contains($k3Answer, "\$this->contactRowAnswer(\$contact)") && str_contains($k3Answer, "->replaceRow('contactAddresses', \$id, \$this->addressCardsHtml(")
    && str_contains($k3Answer, "->addCommand('close-window')") && substr_count($k3Src, 'return $this->addressesAnswer(') === 3
    && substr_count($k3Src, "addCommand('close-modal')") === 3 /* the contact dialog's save, the role answer, the deleted contact (2026-12-09) */ && str_contains($k3Src, "partial('Backend/ContactController/_addressCards'"));
check('K3-6 three groups as an OPT-IN of the shared block (Rule 9): «Empfänger» before Anrede, «Anschrift» before Strasse, «Erreichbar unter» before E-Mail, each only under `grouped` (default false); no «Firma» field; only the address window sets it — «Erste Adresse», debtor\'s «+ Kontakt», the order\'s cards, creditor\'s adoption do not',
    str_contains($k3Fields, '$grouped   = $grouped ?? false;') && substr_count($k3Fields, '<?php if ($grouped): ?><div class="be-form__section">') === 3
    && strpos($k3Fields, '>Empfänger</div>') < strpos($k3Fields, '<label>Anrede</label>') && strpos($k3Fields, '<label>Adresszusatz</label>') < strpos($k3Fields, '>Anschrift</div>')
    && strpos($k3Fields, '>Anschrift</div>') < strpos($k3Fields, '<label>Strasse</label>') && strpos($k3Fields, '<label>Land</label>') < strpos($k3Fields, '>Erreichbar unter</div>')
    && strpos($k3Fields, '>Erreichbar unter</div>') < strpos($k3Fields, '<label>E-Mail') && !str_contains($k3Fields, '<label>Firma</label>')
    && !str_contains($k3Edit, "'grouped'")
    && !str_contains(file_get_contents(__DIR__ . '/../packages/module-debtor/res/view/templates/Backend/InvoiceController/newContact.tpl.php'), "'grouped'")
    && !str_contains(file_get_contents(__DIR__ . '/../packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php'), "'grouped'")
    && !str_contains(file_get_contents(__DIR__ . '/../packages/module-creditor/res/view/templates/Backend/CreditorJournalController/adopt.tpl.php'), "'grouped'"));
check('K3-7 the «Aktionen» dialog is gone (route, action, template): the row\'s one action is the pencil — a be-list__state button that opens the contact dialog (/edit?id=, table rule 5c: a modal dialog where the topic doc says so), no ⋮; the listing names the slot «Bearbeiten»',
    !method_exists(ContactControllerTrait::class, 'actionsAction') && !in_array('actionsAction', $contactActions, true) && !is_file($k3Tpl . 'actions.tpl.php')
    && str_contains($k3Row, 'class="be-list__cell be-list__state be-list__state--editable"') && str_contains($k3Row, 'data-fetch-get="<?= e($actionBase) ?>/edit?id=<?= $id ?>"')
    && str_contains($k3Row, '#icon-edit') && !str_contains($codeOf($k3Row), '/actions?id=') && !str_contains($codeOf($k3Row), '⋮') && !str_contains($codeOf($k3Row), 'be-tree__menu')
    && str_contains(file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactListing.php'), "Column::slot('Bearbeiten')"));
check('K3-8 the help: the address window carries its OWN help (a window has no fallback to the page\'s) — attached before html(), rendering the shared address_* sections (F1 in «PLZ»); list.help names the pencil, the cards, «+ Adresse» and the window — no ⋮ and no «Aktionen» any more; D27e still holds (list.help renders the sections too)',
    str_contains($k3Src, "\$this->help->attach('Backend/ContactController/editAddress.help', self::CONTACT_NS, [], 'Hilfe: Adresse');")
    && strpos($k3Src, "attach('Backend/ContactController/editAddress.help'") < strpos($k3Src, "addPartials('editAddress'")
    && str_contains($k3WinHelp, "partial('Backend/ContactController/_addressFieldsHelp'") && str_contains($k3WinHelp, '<strong>Empfänger</strong>')
    && str_contains($k3Help, '<strong>Stift</strong>') && str_contains($k3Help, '<strong>+ Adresse</strong>') && str_contains($k3Help, 'als Karte')
    && !str_contains($k3Help, '⋮') && !str_contains($k3Help, 'Aktionen') && str_contains($k3Help, "partial('Backend/ContactController/_addressFieldsHelp'"));

// ── K4. Kontaktgruppen: the tree screen, «Gruppen» in the dialog, the group filter (ui-patterns-bauplan K4) ─

echo "K4. Contact groups: the tree screen, the collapsed «Gruppen» in the dialog, «Gruppe ▾» in the list (ui-patterns K4, owner 2026-12-08)\n";
if (!function_exists('e')) {
    require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';
}
/** Renders a template of module-contact (or a `Z77\Shared` partial) offline — the `$this->partial()` the templates call. */
$k4R = new class(__DIR__ . '/../packages/') {
    public function __construct(private string $pkg) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = $ns === 'Z77\Shared' ? $this->pkg . 'kernel/shared/res/view/templates/' : $this->pkg . 'module-contact/res/view/templates/';

        return (function (string $file, array $vars): string { extract($vars, EXTR_SKIP); ob_start(); require $file; return (string) ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$k4L   = \Z77\Module\Contact\Ui\ContactListing::class;
$k4Def = $k4L::definition();
check('K4-1 the list extra «group»: a PATTERN extra (any group id; \'\' = «Alle», the default) — a non-id falls back to \'\'; the tree decides later whether the id is a group',
    $k4Def->extras()['group'] === $k4L::GROUP_PATTERN && $k4Def->extraDefault('group') === ''
    && $k4Def->read(['group' => '4'])->extra('group') === '4' && $k4Def->read(['group' => 'x'])->extra('group') === ''
    && $k4Def->read(['group' => '0'])->extra('group') === '' && $k4Def->read(['group' => '-3'])->extra('group') === '' && $k4Def->read([])->extra('group') === '');
check('K4-2 the options of «Gruppe ▾»: «Alle», then every group by its NAME in tree order (the two «Deutsch» apart by their parents); the parents for the tree picker; none for an empty tree (the filter is not shown)',
    $k4L::groupOptions($cTree) === ['' => 'Alle', 1 => 'Kunden', 3 => 'Schweiz', 5 => 'Gesundheit', 4 => 'Deutsch', 6 => 'Deutschland', 7 => 'Deutsch', 2 => 'Lieferanten']
    && $k4L::groupParents($cTree) === [1 => null, 3 => '1', 5 => '3', 4 => '3', 6 => '1', 7 => '6', 2 => null]
    && $k4L::groupOptions(new ContactGroupTree([])) === [] && $k4L::groupParents(new ContactGroupTree([])) === []);
check('K4-3 groupIds(): the chosen group WITH its sub-groups (Kunden › Schweiz → Schweiz, Gesundheit, Deutsch); «Alle» and an id that is no group (any more) → null = not narrowed',
    $k4L::groupIds($k4Def->read(['group' => '3']), $cTree) === [3, 5, 4] && $k4L::groupIds($k4Def->read(['group' => '4']), $cTree) === [4]
    && $k4L::groupIds($k4Def->read([]), $cTree) === null && $k4L::groupIds($k4Def->read(['group' => '99']), $cTree) === null);

$k4Gs    = new ContactGroupService($wireDi());
$k4Top   = $k4Gs->create(new ContactGroupDraft('K4 Kunden'));
$k4Sub   = $k4Gs->create(new ContactGroupDraft('K4 Schweiz', (int) $k4Top->getId()));
$k4Other = $k4Gs->create(new ContactGroupDraft('K4 Partner'));
$k4Contact = static fn(string $key): Contact => $wireDi()->getRepository(Contact::class)->find($k1Ids[$key]);
$k4Gs->setGroups($k4Contact('alpha'), [(int) $k4Top->getId(), (int) $k4Sub->getId()]);   // in a group AND its sub-group (plan D6)
$k4Gs->setGroups($k4Contact('beta'), [(int) $k4Top->getId()]);
$k4Gs->setGroups($k4Contact('gamma'), [(int) $k4Sub->getId()]);                           // the inactive one
$k4Gs->setGroups($k4Contact('delta'), [(int) $k4Other->getId()]);
$k4Tree  = $wireDi()->getRepository(ContactGroup::class)->tree();
$k4Find  = static function (array $query, ?array $only = null) use ($k1Repo, $k1Def, $k1Name, $k4Tree, $k4L): array {
    $state = $k1Def->read($query + ['f_name' => 'K1']);
    return array_map(static fn(Contact $c): string => $k1Name[(int) $c->getId()] ?? '?', $k1Repo->findBySearch($k4L::search($state, $only, [], $k4L::groupIds($state, $k4Tree)), 0, 50));
};
$k4Count = static function (array $query) use ($k1Repo, $k1Def, $k4Tree, $k4L): int {
    $state = $k1Def->read($query + ['f_name' => 'K1']);
    return $k1Repo->countBySearch($k4L::search($state, null, [], $k4L::groupIds($state, $k4Tree)));
};
$k4Top_ = (string) $k4Top->getId();
$k4Sub_ = (string) $k4Sub->getId();
check('K4-4 the group filter against the database: «K4 Kunden» includes its sub-group — Alpha (in both, ONE row) and Beta; Gamma (inactive, only in the sub-group) under «Alle»; the count follows',
    $k4Find(['group' => $k4Top_]) === ['alpha', 'beta'] && $k4Count(['group' => $k4Top_]) === 2
    && $k4Find(['group' => $k4Top_, 'active' => 'all']) === ['alpha', 'beta', 'gamma'] && $k4Count(['group' => $k4Top_, 'active' => 'all']) === 3
    && $k4Find(['group' => $k4Sub_, 'active' => 'all']) === ['alpha', 'gamma'] && $k4Find(['group' => (string) $k4Other->getId()]) === ['delta']);
check('K4-5 … AND with a column search and a role: «K4 Kunden» + «Ort» Basel → Alpha (Beta lives in Zürich); + the holders of a role (Beta) → Beta; an unknown group id → the list unfiltered',
    $k4Find(['group' => $k4Top_, 'f_city' => 'Basel']) === ['alpha'] && $k4Find(['group' => $k4Top_], [$k1Ids['beta'], $k1Ids['delta']]) === ['beta']
    && $k4Find(['group' => '999999']) === ['alpha', 'beta', 'delta']);
check('K4-6 a group filter naming no group at all (groupIds []) finds nothing without a query; null is not narrowed',
    $k1Repo->findBySearch(new \Z77\Module\Contact\Repositories\ContactSearch(name: 'K1', groupIds: []), 0, 50) === []
    && $k1Repo->countBySearch(new \Z77\Module\Contact\Repositories\ContactSearch(name: 'K1', groupIds: [])) === 0
    && $k1Repo->countBySearch(new \Z77\Module\Contact\Repositories\ContactSearch(name: 'K1', groupIds: null)) === 3);

$k4Chosen = static fn(array $body): ?array => (new \ReflectionMethod($k2Host, 'chosenGroups'))->invoke(null, $body);
check('K4-7 chosenGroups(): groups[<id>] — the checkbox\'s boolean (core.js) or the hidden 0 / the box\'s 1 (a plain form) → the ticked ids; a key that is no id is dropped; the section not posted → null (memberships untouched), all unticked → []',
    $k4Chosen(['groups' => ['12' => '1', '13' => '0', '14' => true, '15' => false, 'x' => '1', '0' => '1', '-2' => '1']]) === [12, 14]
    && $k4Chosen([]) === null && $k4Chosen(['groups' => 'x']) === null && $k4Chosen(['groups' => ['12' => '0', '13' => false]]) === []);
$k4CSrc  = file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php');
$k4Edit  = substr($k4CSrc, strpos($k4CSrc, 'protected function editAction()'), strpos($k4CSrc, 'private function editFields(') - strpos($k4CSrc, 'protected function editAction()'));
$k4Add   = substr($k4CSrc, strpos($k4CSrc, 'protected function addAction()'), strpos($k4CSrc, 'protected function editAction()') - strpos($k4CSrc, 'protected function addAction()'));
check('K4-8 the groups are saved with «Speichern» (source): edit — the contact first, then setGroups() when the section was posted, then the roles; a refused save renders the POSTED ticks; add — after the contact\'s save, before the roles; the ticks shown come from groupIdsOf() (its production caller), none while the tree is empty',
    strpos($k4Edit, '$this->contactService()->update(') < strpos($k4Edit, '$this->contactGroupService()->setGroups($contact, $groups)')
    && strpos($k4Edit, '$this->contactGroupService()->setGroups($contact, $groups)') < strpos($k4Edit, "\$this->applyRoles(\$contact, \$plan['changes'])")
    && str_contains($k4Edit, 'if ($groups !== null) {') && substr_count($k4Edit, '$confirmed), $groups, self::postedDirtyBase($body));') === 2
    && strpos($k4Add, '$form->save($this->contactService())') < strpos($k4Add, '->setGroups($contact, $groups)') && strpos($k4Add, '->setGroups($contact, $groups)') < strpos($k4Add, '$this->applyRoles(')
    && str_contains($k4CSrc, '$this->contactGroups()->groupIdsOf($contactId)') && str_contains($k4CSrc, "if (\$tree->isEmpty()) {\n            return null;")
    && str_contains($k4CSrc, "'groupVars'    => \$this->groupVars(\$shown->getId(), \$groupIds)"));
$k4Fields = $k4R->partial('Backend/ContactController/_groupFields', ['tree' => $cTree, 'checked' => [2, 4]]);
$k4Toggle = preg_match('/<input class="be-reveal__toggle"[^>]*>/', $k4Fields, $k4M) === 1 ? $k4M[0] : '';
check('K4-9 «Gruppen» (rendered): ALWAYS collapsed — a .be-reveal toggle WITHOUT a name and never checked, its label the head line «Gruppen» + the PATHS of the ticks in tree order; one .be-choice per group, a hidden 0 before each box, indented by --node-depth, F1 → «groups»; no <details>, no hint; «keine» without a tick; nothing for an empty tree',
    $k4Toggle !== '' && !str_contains($k4Toggle, 'name=') && !str_contains($k4Toggle, 'checked')
    && str_contains($k4Fields, '<span class="be-form__reveal-summary">Kunden › Schweiz › Deutsch, Lieferanten</span>')
    && substr_count($k4Fields, '<input type="hidden" name="groups[') === 7 && substr_count($k4Fields, 'class="be-choice__input" name="groups[') === 7
    && strpos($k4Fields, '<input type="hidden" name="groups[4]" value="0">') < strpos($k4Fields, 'class="be-choice__input" name="groups[4]" value="1" data-help-key="groups" checked>')
    && str_contains($k4Fields, 'name="groups[2]" value="1" data-help-key="groups" checked>') && str_contains($k4Fields, 'name="groups[1]" value="1" data-help-key="groups">')
    && str_contains($k4Fields, 'style="--node-depth: 2"') && !str_contains($k4Fields, '<details') && !str_contains($k4Fields, '<small')
    && str_contains($k4R->partial('Backend/ContactController/_groupFields', ['tree' => $cTree, 'checked' => []]), '>keine</span>')
    && $k4R->partial('Backend/ContactController/_groupFields', ['tree' => new ContactGroupTree([]), 'checked' => []]) === '');
$k4EditTpl = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/edit.tpl.php');
check('K4-10 the dialog: «Gruppen» in the RIGHT column under «Rollen», inside the one form, only with groupVars (a tree); without a role and a group there is no right column — the block «Newsletter» is gone (ADR-063)',
    strpos($k4EditTpl, "partial('Backend/ContactController/_roles'") < strpos($k4EditTpl, "partial('Backend/ContactController/_groupFields'")
    && str_contains($k4EditTpl, "(!empty(\$groupVars) ? \$this->partial('Backend/ContactController/_groupFields'") && !str_contains($k4EditTpl, '>Newsletter</h3>')
    && str_contains($k4EditTpl, "<?= \$right !== '' ? ' minmax(0, 28rem)' : '' ?>")
    && strpos($k4EditTpl, '<?= raw($right) ?>') < strpos($k4EditTpl, '</form>')
    && strrpos(substr($k4EditTpl, 0, (int) strpos($k4EditTpl, '<?= raw($right) ?>')), "<?php if (\$right !== ''): ?>") !== false);

$k4Totals = [1 => 3, 3 => 2, 5 => 0, 4 => 1, 6 => 1, 7 => 1, 2 => 0];
$k4Tree0  = $k4R->partial('Backend/ContactGroupController/listAction', ['tree' => $cTree, 'totals' => $k4Totals, 'actionBase' => '/backend/contact/contact-group', 'contactList' => '/backend/contact/contact/list']);
check('K4-11 the tree screen (rendered, since 2026-12-09 the chart\'s pattern — the tree table of the standard list): the ⋮ as its ONE leading cell (no switch, no trailing icon) in the fetch region; a row: ⋮ (context menu) · the name (the heading\'s weight with sub-groups, indented by depth) · the Kürzel · the contacts as a link to the contact list of the group («Alle»), nothing at 0; the empty tree says so',
    str_contains($k4Tree0, 'class="be-list__table be-list__table--tree"') && str_contains($k4Tree0, 'data-entity-list="contactGroup"') && str_contains($k4Tree0, 'data-fetch-region="contact-group-list"')
    && substr_count($k4Tree0, 'data-entity="contactGroup:') === 7 && preg_match('/be-list__row--group be-list__row--l1" data-entity="contactGroup:1"/', $k4Tree0) === 1
    && preg_match('/be-list__row--group be-list__row--l1" data-entity="contactGroup:3"/', $k4Tree0) === 1 && str_contains($k4Tree0, '<div class="be-list__row" data-entity="contactGroup:5">')
    && str_contains($k4Tree0, 'style="--node-depth:2"') && !str_contains($k4Tree0, 'be-tree--hub')
    && preg_match('/aria-haspopup="menu" aria-expanded="false"\s+data-menu-open="\/backend\/contact\/contact-group\/actions\?id=1"/', $k4Tree0) === 1
    && str_contains($k4Tree0, 'href="/backend/contact/contact/list?active=all&amp;group=1" title="3 Kontakte dieser Gruppe zeigen">3</a>') && str_contains($k4Tree0, 'title="1 Kontakt dieser Gruppe zeigen">1</a>')
    && substr_count($k4Tree0, 'dieser Gruppe zeigen') === 5 && !str_contains($k4Tree0, 'be-switch') && !str_contains($k4Tree0, 'be-icon-btn')
    && str_contains($k4R->partial('Backend/ContactGroupController/listAction', ['tree' => new ContactGroupTree([]), 'totals' => []]), 'Noch keine Kontaktgruppe.'));
$k4Menu = $k4R->partial('Backend/ContactGroupController/actions', ['group' => $gSchweiz, 'actionBase' => '/backend/contact/contact-group']);
check('K4-12 the ⋮ menu: three items — «Bearbeiten», «Untergruppe anlegen» (add?parent=), «Löschen …» (danger) — each opening its MODAL dialog; no header, no action row',
    str_contains($k4Menu, '<div class="be-menu" role="menu"') && substr_count($k4Menu, 'role="menuitem"') === 3
    && str_contains($k4Menu, 'data-fetch-get="/backend/contact/contact-group/edit?id=3"') && str_contains($k4Menu, 'data-fetch-get="/backend/contact/contact-group/add?parent=3"')
    && str_contains($k4Menu, 'be-menu__item--danger" role="menuitem" data-fetch-get="/backend/contact/contact-group/confirm-delete?id=3"')
    && str_contains($k4Menu, 'Untergruppe anlegen') && !str_contains($k4Menu, 'be-modal__') && !str_contains($k4Menu, 'modalActions'));
$k4GHost    = new class { use \Z77\Module\Contact\Ui\ContactGroupControllerTrait; };
$k4Parents  = (new \ReflectionMethod($k4GHost, 'contactGroupParents'))->invoke(null, $cTree, $gSchweiz);
$k4GDraft   = new ContactGroupDraft('Schweiz', 1);
$k4GEdit    = $k4R->partial('Backend/ContactGroupController/edit', ['group' => $gSchweiz, 'draft' => $k4GDraft, 'validator' => new ContactGroupValidator($k4GDraft, $cTree, $gSchweiz), 'parents' => $k4Parents, 'path' => $cTree->path(3), 'entityCsrf' => 'tok', 'actionBase' => '/backend/contact/contact-group']);
$k4BadDraft = new ContactGroupDraft('', 6);
$k4BadVal   = new ContactGroupValidator($k4BadDraft, $cTree, null);
$k4BadVal->isValid();
$k4GNew     = $k4R->partial('Backend/ContactGroupController/edit', ['group' => null, 'draft' => $k4BadDraft, 'validator' => $k4BadVal, 'parents' => (new \ReflectionMethod($k4GHost, 'contactGroupParents'))->invoke(null, $cTree, null), 'path' => '', 'entityCsrf' => '', 'actionBase' => '/backend/contact/contact-group']);
check('K4-13 the group dialog (a MODAL, plan D10): title by the PATH, «Speichern» under it, «Name» and «Übergeordnete Gruppe» — the shared tree picker as a form field (2026-12-20), its select posts `parent_id`: «— keine (oberste Ebene)» = 0 first, the groups by their path, WITHOUT the group\'s own subtree (Schweiz: not Schweiz, Gesundheit, Deutsch); «anlegen» without a token, the posted parent selected, the field error shown',
    $k4Parents === [['id' => 1, 'parent' => null, 'name' => 'Kunden'], ['id' => 6, 'parent' => 1, 'name' => 'Deutschland'], ['id' => 7, 'parent' => 6, 'name' => 'Deutsch'], ['id' => 2, 'parent' => null, 'name' => 'Lieferanten']]
    && str_contains($k4GEdit, '<h2 class="be-modal__title">Kontaktgruppe «Kunden › Schweiz» bearbeiten</h2>') && str_contains($k4GEdit, 'data-fetch-post="/backend/contact/contact-group/edit?id=3"')
    && str_contains($k4GEdit, 'name="entity_csrf" value="tok"') && str_contains($k4GEdit, 'name="name" value="Schweiz"') && str_contains($k4GEdit, '<option value="1" selected>Kunden</option>')
    && str_contains($k4GEdit, '<label for="contact-group-parent">Übergeordnete Gruppe</label>') && str_contains($k4GEdit, '<select class="be-tree-picker__select" name="parent_id" id="contact-group-parent" aria-label="Übergeordnete Gruppe" data-tree-picker-select>')
    && str_contains($k4GEdit, '<option value="0">keine (oberste Ebene)</option>') && str_contains($k4GEdit, '<option value="7">Kunden › Deutschland › Deutsch</option>')
    && !str_contains($k4GEdit, '<option value="5"') && !str_contains($k4GEdit, '<option value="3"') && strpos($k4GEdit, 'class="be-modal__header"') < strpos($k4GEdit, 'class="z77-form-actions"')
    && str_contains($k4GNew, '>Kontaktgruppe anlegen<') && !str_contains($k4GNew, 'entity_csrf') && str_contains($k4GNew, 'data-fetch-post="/backend/contact/contact-group/add"')
    && str_contains($k4GNew, '<option value="6" selected>') && str_contains($k4GNew, 'data-z77-field-error'), $k4GEdit);
$k4CycDraft = new ContactGroupDraft('Schweiz', 4);
$k4CycVal   = new ContactGroupValidator($k4CycDraft, $cTree, $gSchweiz);
$k4CycVal->isValid();
$k4GCycle   = $k4R->partial('Backend/ContactGroupController/edit', ['group' => $gSchweiz, 'draft' => $k4CycDraft, 'validator' => $k4CycVal, 'parents' => $k4Parents, 'path' => $cTree->path(3), 'entityCsrf' => 'tok', 'actionBase' => '/backend/contact/contact-group']);
check('K4-13b a parent out of the own subtree (not offered, but posted) is refused by the server as before: the select aria-invalid (the field draws the border), the message under it, no such option',
    $k4CycVal->hasFieldError('parent_id') && str_contains($k4GCycle, 'aria-label="Übergeordnete Gruppe" aria-invalid="true" data-tree-picker-select>')
    && str_contains($k4GCycle, e($k4CycVal->getFieldError('parent_id'))) && !str_contains($k4GCycle, '<option value="4"'), $k4GCycle);
$k4Del    = static fn(int $children, int $members): string => $k4R->partial('Backend/ContactGroupController/confirmDelete', ['group' => $gDeutschCh, 'path' => $cTree->path(4), 'children' => $children, 'members' => $members, 'entityCsrf' => 'tok', 'actionBase' => '/backend/contact/contact-group']);
$k4Refuse = (new \ReflectionClass($k4GHost))->getConstant('CONTACT_GROUP_HAS_CHILDREN');
check('K4-14 the delete question (owner Q1): the group by its PATH; with members «12 Kontakte verlieren diese Gruppe. Die Kontakte bleiben bestehen.» (1 → «1 Kontakt verliert»; none → no sentence), «Löschen» (danger) with the bar at the END; with sub-groups the refusal (the same sentence the action answers) only — no form, no action row, the × closes (ADR-049 addendum 2026-12-08)',
    str_contains($k4Del(0, 12), '<p>Gruppe «Kunden › Schweiz › Deutsch» löschen?</p>') && str_contains($k4Del(0, 12), '<p>12 Kontakte verlieren diese Gruppe. Die Kontakte bleiben bestehen.</p>')
    && str_contains($k4Del(0, 1), '<p>1 Kontakt verliert diese Gruppe.') && !str_contains($k4Del(0, 0), 'verlier')
    && str_contains($k4Del(0, 12), 'data-fetch-post="/backend/contact/contact-group/delete"') && str_contains($k4Del(0, 12), 'name="id"          value="4"')
    && str_contains($k4Del(0, 12), 'class="z77-form-actions z77-form-actions--end"') && str_contains($k4Del(0, 12), 'be-btn--danger">Löschen<')
    && is_string($k4Refuse) && str_contains($k4Del(2, 12), '<p>' . $k4Refuse . '</p>') && !str_contains($k4Del(2, 12), '<form') && !str_contains($k4Del(2, 12), 'type="submit"') && !str_contains($k4Del(2, 12), 'Schliessen') && !str_contains($k4Del(2, 12), 'z77-form-actions'));
$k4GSrc     = str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactGroupControllerTrait.php')); // line endings follow the checkout (core.autocrlf)
$k4GMethods = $methodsOf(\Z77\Module\Contact\Ui\ContactGroupControllerTrait::class);
$k4Attrs    = static fn(string $m): array => array_map(static fn(\ReflectionAttribute $a): string => $a->getName(), (new \ReflectionMethod(\Z77\Module\Contact\Ui\ContactGroupControllerTrait::class, $m))->getAttributes());
check('K4-15 the trait: list · actions · add · edit · confirm-delete · delete (POST, fetch, entity token «contactGroup»), no switch; every write through ContactGroupService (no persist / remove / flush here); a write answers close-modal + refresh-region of the tree; memberTotals() feeds the rows and the question',
    array_values(array_intersect(['listAction', 'actionsAction', 'addAction', 'editAction', 'confirmDeleteAction', 'deleteAction'], $k4GMethods)) === ['listAction', 'actionsAction', 'addAction', 'editAction', 'confirmDeleteAction', 'deleteAction']
    && !in_array('toggleActiveAction', $k4GMethods, true) && in_array(\Z77\Shared\Attributes\Csrf::class, $k4Attrs('addAction'), true)
    && in_array(\Z77\Shared\Attributes\Fetch::class, $k4Attrs('deleteAction'), true) && in_array(\Z77\Shared\Attributes\HttpMethod::class, $k4Attrs('deleteAction'), true)
    && !preg_match('/->(persist|remove|flush)\(/', $k4GSrc) && str_contains($k4GSrc, '$this->contactGroupService()->create($draft)') && str_contains($k4GSrc, '$this->contactGroupService()->update((int) $group->getId(), $draft)')
    && str_contains($k4GSrc, '$this->contactGroupService()->delete($id)') && str_contains($k4GSrc, "private const CONTACT_GROUP_TOKEN = 'contactGroup';")
    && str_contains($k4GSrc, "->addCommand('close-modal')\n            ->addCommand('refresh-region', ['name' => ContactGroupLayout::REGION]);")
    && substr_count($k4GSrc, '->memberTotals(') === 2 && str_contains($k4GSrc, "\$this->help->attach('Backend/ContactGroupController/list.help', self::CONTACT_GROUP_NS, [], 'Hilfe: Kontaktgruppen', toolbar: true);"));
$k4Bk   = __DIR__ . '/../packages/module-backend/';
$k4Seed = array_values(array_filter(json_decode(file_get_contents(__DIR__ . '/../packages/module-contact/data/framework/routing/navigation.d/module-contact.json'), true), static fn(array $e): bool => $e['key'] === 'kontaktgruppen'))[0] ?? [];
check('K4-16 the mount: host ContactGroupController (group contact) uses the trait, its config delegates to ContactGroupLayout (BASE, REGION, body = listAction), the action cell «+ Kontaktgruppe» opens the modal; the navigation seed «Kontaktgruppen» under Stammdaten › Kontakte after Adresstypen (ADR-050)',
    str_contains(file_get_contents($k4Bk . 'src/Ui/Controllers/Contact/ContactGroupController.php'), 'use ContactGroupControllerTrait;')
    && str_contains(file_get_contents($k4Bk . 'src/Ui/Config/Contact/contactGroupControllerConfig.inc.php'), 'return \Z77\Module\Contact\Ui\ContactGroupLayout::config();')
    && \Z77\Module\Contact\Ui\ContactGroupLayout::BASE === '/backend/contact/contact-group' && \Z77\Module\Contact\Ui\ContactGroupLayout::REGION === 'contact-group-list'
    && \Z77\Module\Contact\Ui\ContactGroupLayout::config()['levelElements']['body']['main'][0]['path'] === 'Backend/ContactGroupController'
    && str_contains(file_get_contents($k4Bk . 'res/view/templates/Contact/ContactGroupController/list.act.tpl.php'), "class=\"be-btn be-btn--primary\" data-fetch-get=\"<?= e((\$actionBase ?? \Z77\Module\Contact\Ui\ContactGroupLayout::BASE) . '/add') ?>\"")
    && str_contains(file_get_contents($k4Bk . 'res/view/templates/Contact/ContactGroupController/list.act.tpl.php'), '<span class="be-btn__label">Kontaktgruppe</span>')
    && ($k4Seed['name'] ?? '') === 'Kontaktgruppen' && ($k4Seed['group'] ?? '') === 'contact' && ($k4Seed['controller'] ?? '') === 'contact-group'
    && ($k4Seed['action'] ?? '') === 'list' && ($k4Seed['parent_key'] ?? '') === 'stammdaten-kontakte' && ($k4Seed['sort_key'] ?? -1) === 1);
$k4Bar     = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/toolbar.tpl.php');
$k4Picker  = $k4R->partial('partials/listFilter', ['state' => $k4Def->read(['group' => '4', 'f_name' => 'x']), 'key' => 'group', 'label' => 'Gruppe', 'options' => $k4L::groupOptions($cTree), 'parents' => $k4L::groupParents($cTree), 'action' => '/backend/contact/contact/list'], 'Z77\Shared');
check('K4-17 «Gruppe ▾»: the third toolbar filter through the shared listFilter, only while a group exists; rendered, it is a TREE picker — the island carries each node\'s parent, the field shows the path «Kunden › … › Deutsch», «×» back to «Alle», every link keeps the other state (the column search)',
    str_contains($k4Bar, "'key' => 'group', 'label' => 'Gruppe'") && str_contains($k4Bar, "'parents' => \$groupParents ?? []") && str_contains($k4Bar, "<?php if ((\$groupOptions ?? []) !== []): ?>")
    && str_contains($k4CSrc, 'ContactListing::search($state, $only, $except, ContactListing::groupIds($state, $tree), $columns)') && str_contains($k4CSrc, "'groupOptions'   => ContactListing::groupOptions(\$tree)")
    && str_contains($k4Picker, '{"id":4,"parent":"3","name":"Deutsch"') && str_contains($k4Picker, '{"id":1,"parent":null,"name":"Kunden"')
    && str_contains($k4Picker, '<span class="be-tree-picker__up">Kunden › … › </span>Deutsch') && str_contains($k4Picker, 'class="be-tree-picker__clear"')
    && str_contains($k4Picker, 'group=3') && str_contains($k4Picker, 'f_name=x'));
$k4Help  = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php');
$k4GHelp = file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactGroupController/list.help.tpl.php');
check('K4-18 the help: Kontakte names «Gruppe ▾» (sub-groups included) and has the section «groups» (collapsed, the paths, «Speichern»); Kontaktgruppen explains the tree, the ⋮, «+ Kontaktgruppe», the delete rule and has the sections «name» / «parent_id»',
    str_contains($k4Help, '<strong>Gruppe ▾</strong>') && str_contains($k4Help, 'samt ihren Untergruppen') && str_contains($k4Help, '<section data-help-field="groups">')
    && str_contains($k4Help, 'Kunden › Schweiz › Deutsch') && str_contains($k4GHelp, '<strong>+ Kontaktgruppe</strong>') && str_contains($k4GHelp, '<strong>Untergruppe anlegen</strong>')
    && str_contains($k4GHelp, 'Eine Gruppe umfasst immer ihre Untergruppen') && str_contains($k4GHelp, 'zuerst die Untergruppen verschieben oder löschen')
    && str_contains($k4GHelp, '<section data-help-field="name">') && str_contains($k4GHelp, '<section data-help-field="parent_id">'));
$k4Scss = file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_forms.scss');
$k4Css  = file_get_contents(__DIR__ . '/../packages/module-backend/res/assets/css/base.css');
check('K4-19 the look (SCSS source and the built base.css): the collapsed block\'s head line and its caret on the .be-reveal toggle, the tree checkbox indented by --node-depth; no :has(.be-reveal',
    str_contains($k4Scss, '.be-form__tree-choice { padding-left: calc(var(--node-depth, 0) * 1.5rem); }') && str_contains($k4Scss, '.be-reveal__toggle:checked ~ .be-form__reveal-head::before { transform: rotate(90deg); }')
    && str_contains($k4Css, '.be-form__tree-choice{padding-left:calc(var(--node-depth, 0)*1.5rem)}') && str_contains($k4Css, '.be-reveal__toggle:checked~.be-form__reveal-head::before{transform:rotate(90deg)}')
    && !str_contains($k4Scss . $k4Css, ':has(.be-reveal'));

// ── C4. The column chooser «Spalten» on the contact list (list-columns-bauplan C4) ─

echo "C4. The column chooser «Spalten» on the contact list (list-columns C4, 2026-12-09)\n";
$c4L        = \Z77\Module\Contact\Ui\ContactListing::class;
$c4Declared = $c4L::definition()->declared();
check('C4-1 the ids: «Name» fixed; «Aktiv» (the switch, no id, not fixed) and the pencil (a slot) are leading cells, no column of the chooser; Ort, E-Mail, Telefon choosable (their search keys) — and «Gruppen» (f_groups, off by default, 2026-12-09)',
    array_values(array_map(static fn($c) => $c->id, array_filter($c4Declared, static fn($c) => $c->isChoosable()))) === ['f_city', 'f_email', 'f_phone', 'f_groups']
    && array_values(array_map(static fn($c) => $c->label, array_filter($c4Declared, static fn($c) => $c->fixed))) === ['Name']
    && $c4Declared[0]->label === 'Aktiv' && $c4Declared[0]->id === null && !$c4Declared[0]->fixed && $c4Declared[1]->isSlot());
$c4Contact = $k4Contact('alpha');
$c4Links   = $wireDi()->getRepository(ContactAddress::class)->findByContact($c4Contact);
// The chooser's form carries the session token (partials/csrfField): a double after the last $wireDi() (it resets the container).
\Z77\Core\DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-c4'; } }, true);
// The chosen definition as ColumnChoice::apply() hands it (withHidden(): the stored hidden ids; «Name» is fixed and ignored).
$c4Def   = $c4L::definition(['probe'])->withHidden(['f_city', 'f_phone', 'f_name']);
$c4State = $c4Def->read(['active' => 'all', 'f_email' => 'alpha', 'f_city' => 'Basel']);
$c4List  = static fn($def, $state): string => $k4R->partial('Backend/ContactController/listAction', [
    'contacts' => [$c4Contact], 'linksByContact' => [(int) $c4Contact->getId() => $c4Links], 'definition' => $def, 'state' => $state, 'paging' => $state->paging(1),
    'actionBase' => '/backend/contact/contact',
]);
$c4Html  = $c4List($c4Def, $c4State);
$c4Alone = $k4R->partial('Backend/ContactController/_row', ['contact' => $c4Contact, 'links' => $c4Links, 'definition' => $c4Def, 'actionBase' => '/backend/contact/contact']);
check('C4-2 a hidden set (Ort, Telefon; the fixed «Name» ignored): head and row carry the same four cells (Aktiv · pencil · Name · E-Mail) — the row a save or the switch answers with alone (`_row`, contactRowHtml()) too; the search of the hidden «Ort» ends, the e-mail search and the filter stay; «Spalten (2 von 5)» (Gruppen counted, off by default) before «Zurücksetzen» and the title, «Name» ticked and disabled; the chooser returns to the list with its state',
    $c4Def->isChosen() && $c4Def->shows('f_name') && !$c4Def->shows('f_city') && count($c4Def->columns()) === 4
    && preg_match_all('/class="be-list__col[ "]/', $c4Html) === 4 && preg_match_all('/class="be-list__cell[ "]/', $c4Html) === 4 && preg_match_all('/class="be-list__cell[ "]/', $c4Alone) === 4
    && !str_contains($c4Html, 'data-field="place"') && !str_contains($c4Html, '061 111 11 11') && str_contains($c4Html, 'alpha@k1-muster.ch') && !str_contains($c4Html, 'id="contact-find-f_city"')
    && $c4State->value('f_city') === '' && $c4State->parsed('f_email') === 'alpha' && $c4State->extra('active') === 'all'
    && str_contains($c4Html, '>Spalten (2 von 5) <span') && substr_count($c4Html, ' checked disabled>') === 1 && !str_contains($c4Html, '>Aktiv</span></label>')
    && str_contains($c4Html, 'name="list" value="contact-find"') && str_contains($c4Html, 'name="csrf_token" value="tok-c4"')
    && str_contains($c4Html, 'name="return" value="/backend/contact/contact/list?f_email=alpha&amp;active=all"')
    && strpos($c4Html, 'popovertarget="contact-find-columns"') < strpos($c4Html, '>Zurücksetzen</a>') && strpos($c4Html, 'popovertarget="contact-find-columns"') < strpos($c4Html, 'be-list__section-title'),
    mb_substr(strip_tags($c4Html), 0, 200));
$c4None  = $c4List($c4L::definition(['probe']), $c4L::definition(['probe'])->read([]));
$c4Trait = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php'));
$c4Row   = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/_row.tpl.php'));
$c4Help  = (string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php');
check('C4-3 without a choice all six columns (the default set — «Gruppen» off by default) and «Spalten (4 von 5)»; the trait builds the list AND the row answer (contactRowHtml()) through `ColumnChoice::apply()` with the contributed columns, the row builds no definition of its own; the help names «Spalten» and what stays fixed',
    preg_match_all('/class="be-list__col[ "]/', $c4None) === 6 && preg_match_all('/class="be-list__cell[ "]/', $c4None) === 6 && preg_match('/>Spalten \(4 von 5\) <span class="be-caret" aria-hidden="true">/', $c4None) === 1
    && str_contains($c4None, 'data-field="place"') && str_contains($c4None, '061 111 11 11') && !str_contains($c4None, 'data-field="groups"')
    && str_contains($c4Trait, '$definition = ColumnChoice::apply(ContactListing::definition(array_keys($roles), $columns));') && str_contains($c4Trait, '$definition = ColumnChoice::apply(ContactListing::definition([], $columns));')
    && !str_contains($c4Row, 'ContactListing::definition(') && substr_count($c4Row, '$definition->shows(') === 4
    && str_contains($c4Help, '<strong>Spalten</strong>') && str_contains($c4Help, '<strong>Name</strong> bleibt immer, ebenso Schalter und Stift am Zeilenanfang'));

// ── D3. the contact dialog asks before it drops unsaved changes (owner 2026-12-08, fetch.md stage 1) ─

echo "D3. The contact dialog: a dirty form — the shared popup asks only after a real change (owner 2026-12-08)\n";
$d3Vars = static fn(Contact $entry, array $roles, string $dirtyBase): array => [
    'entry' => $entry, 'validator' => new ContactValidator($entry), 'kindLabels' => ContactForm::kindLabels(), 'languages' => ['de', 'fr', 'it', 'en'],
    'address' => new Address([]), 'typeCode' => '', 'linkTitle' => '', 'types' => [], 'linkValidator' => null, 'addressValidator' => null,
    'roleVars' => ['contactId' => $entry->getId(), 'roles' => $roles], 'groupVars' => null, 'addressCards' => null,
    'entityCsrf' => $entry->getId() === null ? '' : 'tok-d3', 'actionBase' => '/backend/contact/contact', 'dirtyBase' => $dirtyBase,
];
$d3Role = static fn(bool $on): array => ['key' => 'debtor', 'label' => 'Debitor', 'on' => $on, 'error' => '', 'ask' => false, 'confirmed' => false,
    'state' => new \Z77\Module\Contact\Roles\ContactRoleState($on, summary: 'Nr. 1001', linkUrl: '/backend/finance/debtor-profile/edit?id=7', linkLabel: 'Debitor bearbeiten …')];
$d3Edit = $k4R->partial('Backend/ContactController/edit', $d3Vars($c4Contact, [$d3Role(true)], ''));
$d3Back = $k4R->partial('Backend/ContactController/edit', $d3Vars($c4Contact, [$d3Role(true)], '0a1b2c3d'));
$d3New  = $k4R->partial('Backend/ContactController/edit', $d3Vars(new Contact(['kind' => 'person', 'language' => 'de']), [$d3Role(false)], ''));
$d3Form = static fn(string $html): string => (preg_match('/<form [^>]*>/', $html, $m) === 1 ? $m[0] : '');
check('D3-1 the dialog form opts in: data-dirty="clean" on «edit» AND «add» (never "dirty" — DIRTY-NEW-001), its id for the waiting link, «Speichern» the data-dirty-submit; the hidden _dirty_base empty after a GET, the posted hash echoed after a re-render that saved nothing',
    str_contains($d3Form($d3Edit), 'id="contact-form"') && str_contains($d3Form($d3Edit), 'data-dirty="clean"') && str_contains($d3Form($d3New), 'data-dirty="clean"')
    && !str_contains($d3Edit . $d3New, 'data-dirty="dirty"') && str_contains($d3Form($d3Edit), 'data-fetch-post="/backend/contact/contact/edit?id=' . $c4Contact->getId() . '"')
    && preg_match('/<button type="submit" class="be-btn be-btn--primary" data-dirty-submit="">Speichern<\/button>/', $d3Edit) === 1
    && preg_match('/<button type="submit"[^>]*data-dirty-submit=""[^>]*>Speichern</', $d3New) === 1
    && str_contains($d3Edit, '<input type="hidden" name="_dirty_base" value="">') && str_contains($d3Back, '<input type="hidden" name="_dirty_base" value="0a1b2c3d">')
    && strpos($d3Edit, 'name="_dirty_base"') > strpos($d3Edit, '<form ') && strpos($d3Edit, 'name="_dirty_base"') < strpos($d3Edit, '</form>')
    && !str_contains($d3Edit, 'data-popup-close') && !str_contains($d3Edit, 'data-window-confirm-close'),
    $d3Form($d3Edit));
check('D3-2 the role link («Debitor bearbeiten …», still data-fetch-get — its answer replaces the dialog) waits while the contact form is dirty: data-dirty-locks="contact-form" with its own sentence; so does «Löschen …» on «edit» (2026-12-09, CD7) — two locks there, none on «add»; the role SWITCH is never locked (Q1)',
    preg_match('/<button type="button"[^>]*data-fetch-get="\/backend\/finance\/debtor-profile\/edit\?id=7" data-dirty-locks="contact-form" data-dirty-locks-title="Erst speichern\. [^"]+">Debitor bearbeiten …<\/button>/', $d3Edit) === 1
    && substr_count($d3Edit, 'data-dirty-locks=') === 2 && !str_contains($d3New, 'data-dirty-locks=')
    && preg_match('/<input type="checkbox" class="be-switch__input" name="roles\[debtor\]" value="1" checked>/', $d3Edit) === 1);
$d3Src    = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php'));
$d3EditFn = substr($d3Src, strpos($d3Src, 'protected function editAction()'), strpos($d3Src, 'private function editFields(') - strpos($d3Src, 'protected function editAction()'));
$d3AddFn  = substr($d3Src, strpos($d3Src, 'protected function addAction()'), strpos($d3Src, 'protected function editAction()') - strpos($d3Src, 'protected function addAction()'));
$d3Posted = static fn(array $body): string => (new \ReflectionMethod($k2Host, 'postedDirtyBase'))->invoke(null, $body);
check('D3-3 _dirty_base is echoed ONLY where nothing was saved (source): the edit\'s refusal before the write and InvalidContactException, the add\'s fall-through; a re-render after a save (a refused role) starts clean; postedDirtyBase() takes 8 hex only',
    substr_count($d3EditFn, 'self::postedDirtyBase($body)') === 2 && substr_count($d3AddFn, 'self::postedDirtyBase(') === 1
    && strpos($d3EditFn, 'self::postedDirtyBase($body)') < strpos($d3EditFn, '$this->contactService()->update(')
    && !str_contains(substr($d3EditFn, strpos($d3EditFn, '$this->applyRoles(')), 'postedDirtyBase')
    && strpos($d3AddFn, 'self::postedDirtyBase(') > strrpos($d3AddFn, "->addCommand('close-modal')")
    && $d3Posted(['_dirty_base' => '0a1b2c3d']) === '0a1b2c3d' && $d3Posted(['_dirty_base' => '0A1B2C3D']) === '' && $d3Posted(['_dirty_base' => '"><x']) === ''
    && $d3Posted(['_dirty_base' => ['x']]) === '' && $d3Posted([]) === '');

// ── KG. «Kürzel» of a group, the columns «Gruppen» and «Kd-Nr.» on the contact list (owner 2026-12-09) ─

echo "KG. The group «Kürzel», the columns «Gruppen» and the contributed «Kd-Nr.» on the contact list (owner 2026-12-09)\n";
$kgEm  = $wireDi();
$kgGs  = new ContactGroupService($kgEm);
$kgVipG  = $kgGs->create(new ContactGroupDraft('KG Premium', 0, ' VIP '));
$kgChDe  = $kgGs->create(new ContactGroupDraft('KG Deutschschweiz', (int) $kgVipG->getId(), 'CH-DE'));
$kgNoCode = $kgGs->create(new ContactGroupDraft('KG Lieferanten'));
$kgDup   = caught(fn() => $kgGs->create(new ContactGroupDraft('KG Andere', 0, 'vip')), InvalidContactGroupException::class);
$kgLong  = caught(fn() => $kgGs->create(new ContactGroupDraft('KG Lang', 0, 'ABCDEFGHI')), InvalidContactGroupException::class);
$kgGs->update((int) $kgNoCode->getId(), new ContactGroupDraft('KG Lieferanten', 0, 'LF'));
$kgCodes = fn() => $db->fetchAllKeyValue("SELECT name, code FROM contact_group WHERE name LIKE 'KG %' ORDER BY id");
$kgAfterSet = $kgCodes();
$kgGs->update((int) $kgNoCode->getId(), new ContactGroupDraft('KG Lieferanten', 0, null));
check('KG1 the service writes the «Kürzel» trimmed (« VIP » → «VIP»), an update sets and clears it (null = none, two groups without one are fine), a duplicate in another case and a 9th character are refused on `code` before anything is written; the index refuses a duplicate written past the validator',
    $kgAfterSet === ['KG Premium' => 'VIP', 'KG Deutschschweiz' => 'CH-DE', 'KG Lieferanten' => 'LF']
    && $kgCodes() === ['KG Premium' => 'VIP', 'KG Deutschschweiz' => 'CH-DE', 'KG Lieferanten' => null]
    && isset($kgDup->validator->getFieldErrors()['code']) && isset($kgLong->validator->getFieldErrors()['code'])
    && (int) $db->fetchOne("SELECT COUNT(*) FROM contact_group WHERE name IN ('KG Andere', 'KG Lang')") === 0
    && throws(fn() => $db->insert('contact_group', ['name' => 'KG Roh', 'sort_key' => 99, 'code' => 'vip']), \Doctrine\DBAL\Exception\UniqueConstraintViolationException::class));
// setGroups() SETS the groups (missing ones removed) — the K4 groups are named again to stay.
$kgGs->setGroups($k4Contact('alpha'), [(int) $k4Top->getId(), (int) $k4Sub->getId(), (int) $kgVipG->getId(), (int) $kgChDe->getId(), (int) $kgNoCode->getId()]);
$kgGs->setGroups($k4Contact('beta'), [(int) $k4Top->getId(), (int) $kgChDe->getId()]);
$kgDbTree = $wireDi()->getRepository(ContactGroup::class)->tree();
$kgGroupRepo = $wireDi()->getRepository(ContactGroup::class);
$kgByContact = $kgGroupRepo->groupIdsByContact([$k1Ids['alpha'], $k1Ids['beta'], 999999]);
$kgAlphaCell = $k4L::groupCell($kgByContact[$k1Ids['alpha']] ?? [], $kgDbTree);
check('KG2 groupIdsByContact(): the DIRECT groups of each contact of the page in ONE query (an id in no group absent); the cell of Alpha: its K4 groups and the KG ones in tree order by «Kürzel» or the shortened name — «… · VIP · CH-DE · KG Lief…», the full paths as the title',
    $kgGroupRepo->groupIdsByContact([]) === [] && !isset($kgByContact[999999]) && ($kgByContact[$k1Ids['beta']] ?? []) === [(int) $k4Top->getId(), (int) $kgChDe->getId()]
    && str_ends_with($kgAlphaCell[0], 'VIP · CH-DE · KG Lief…') && str_contains($kgAlphaCell[1], "KG Premium\nKG Premium › KG Deutschschweiz\nKG Lieferanten")
    && str_starts_with($kgAlphaCell[0], 'K4 Kund… · K4 Schw…'),
    json_encode([$kgAlphaCell, $kgByContact], JSON_UNESCAPED_UNICODE));
$kgFind = static function (array $query) use ($k1Repo, $k1Name, $k4L): array {
    $def   = $k4L::definition()->withHidden([], [$k4L::GROUPS]);
    $state = $def->read($query + ['f_name' => 'K1']);
    return array_map(static fn(Contact $c): string => $k1Name[(int) $c->getId()] ?? '?', $k1Repo->findBySearch($k4L::search($state), 0, 50));
};
check('KG3 the column «Gruppen» searches in the database over the DIRECT groups: by «Kürzel» (part, any case — «ch-de» finds Alpha and Beta, «VIP» Alpha), a group without one by its name («Lieferanten» — what the cell shows); a group WITH one not by its name («Premium» finds nothing); its search is not read while the column is hidden (the default set)',
    $kgFind(['f_groups' => 'ch-de']) === ['alpha', 'beta'] && $kgFind(['f_groups' => 'VIP']) === ['alpha'] && $kgFind(['f_groups' => 'Lieferanten']) === ['alpha']
    && $kgFind(['f_groups' => 'Premium']) === [] && $kgFind(['f_groups' => 'XYZ']) === []
    && $k4L::definition()->read(['f_groups' => 'VIP'])->parsed('f_groups') === null);
// A contributed column as a role module would register it (module-debtor's «Kd-Nr.» — here a stub over the contact table:
// a number for the K1 organisations, NULL for the person) — module-contact knows no module.
$kgStub = new class implements \Z77\Module\Contact\Columns\ContactColumnInterface {
    public function label(): string { return 'Kd-Nr.'; }
    public function width(): string { return '6.5rem'; }
    public function numeric(): bool { return true; }
    public function parser(): \Closure { return \Z77\Shared\Listing\Parsers::integer(9); }
    public function expression(string $contactId): string { return "(SELECT 5000 + x.id FROM contact x WHERE x.id = {$contactId} AND x.kind = 'organisation')"; }
    public function condition(string $expression, mixed $value): array { return ["{$expression} = ?", [(int) $value], [\Doctrine\DBAL\ParameterType::INTEGER]]; }
};
$kgCols    = new \Z77\Module\Contact\Columns\ContactColumns(['customer_number' => $kgStub]);
$kgNoCols  = \Z77\Module\Contact\Columns\ContactColumns::fromModules(\Z77\Core\DI::getModuleManager());
$kgDecl    = $k4L::definition([], $kgCols);
$kgShown   = $kgDecl->withHidden([], ['f_customer_number']);
check('KG4 «Kd-Nr.» only with a contributing module: without one (this installation: module-contact alone) the registry is empty and the list has no such column; with one it stands right after «Name» — a search column f_customer_number sorted by customer_number, LEFT-aligned (a naming number, LIST-ALIGN-001 2026-12-22: not `numeric`) yet descending first, OFF by default (not in the default set, offered in «Spalten»); a bad registration fails loudly',
    $kgNoCols->all() === [] && $kgNoCols->listColumns() === [] && count($k4L::definition()->declared()) === 7
    && array_map(static fn($c) => $c->id, $kgDecl->declared()) === [null, null, 'f_name', 'f_customer_number', 'f_city', 'f_email', 'f_phone', 'f_groups']
    && $kgDecl->column('f_name')->fixed && !$kgDecl->shows('f_customer_number') && !in_array('f_customer_number', $kgDecl->searchKeys(), true)
    && $kgShown->shows('f_customer_number') && $kgShown->column('f_customer_number')->label === 'Kd-Nr.' && !$kgShown->column('f_customer_number')->numeric
    && in_array('customer_number', $kgShown->sorts(), true) && $kgShown->descendingFirst('customer_number') && $kgShown->column('f_customer_number')->offByDefault
    && throws(fn() => new \Z77\Module\Contact\Columns\ContactColumns(['Bad-Id' => $kgStub]), \RuntimeException::class)
    && throws(fn() => new \Z77\Module\Contact\Columns\ContactColumns(['x_id' => \stdClass::class]), \RuntimeException::class)
    && throws(fn() => new \Z77\Module\Contact\Columns\ContactColumns([$kgStub]), \RuntimeException::class));
$kgRun = static function (array $query) use ($k1Repo, $k1Name, $k4L, $kgCols, $kgShown): array {
    $state = $kgShown->read($query + ['f_name' => 'K1', 'active' => 'all']);
    return array_map(static fn(Contact $c): string => $k1Name[(int) $c->getId()] ?? '?', $k1Repo->findBySearch($k4L::search($state, null, [], null, $kgCols), 0, 50));
};
$kgValues = $wireDi()->getRepository(Contact::class)->columnValues(['customer_number' => $kgStub], [$k1Ids['alpha'], $k1Ids['gamma']]);
check('KG5 the contributed column in the database: searched exactly over its SQL (5000 + Beta\'s id finds Beta alone), sorted by it — ascending and descending, the contact without a value (Gamma, a person) LAST either way; the cells of a page in ONE query (columnValues(): id → text, \'\' without a value); a sort by an undeclared key is refused by the search object',
    $kgRun(['f_customer_number' => (string) (5000 + $k1Ids['beta'])]) === ['beta']
    && $kgRun(['sort' => 'customer_number', 'dir' => 'asc']) === ['alpha', 'beta', 'delta', 'gamma'] && $kgRun(['sort' => 'customer_number', 'dir' => 'desc']) === ['delta', 'beta', 'alpha', 'gamma']
    && $kgValues == [$k1Ids['alpha'] => ['customer_number' => (string) (5000 + $k1Ids['alpha'])], $k1Ids['gamma'] => ['customer_number' => '']]
    && $wireDi()->getRepository(Contact::class)->columnValues([], [$k1Ids['alpha']]) === []
    && throws(fn() => new \Z77\Module\Contact\Repositories\ContactSearch(sort: 'customer_number'), \InvalidArgumentException::class)
    && $k1Repo->countBySearch($k4L::search($kgShown->read(['f_customer_number' => (string) (5000 + $k1Ids['beta']), 'f_name' => 'K1']), null, [], null, $kgCols)) === 1);
$kgAlpha = $k4Contact('alpha');
$kgLinks = $wireDi()->getRepository(ContactAddress::class)->findByContact($kgAlpha);
\Z77\Core\DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-kg'; } }, true);
$kgBoth  = $kgDecl->withHidden(['f_phone'], ['f_customer_number', 'f_groups']);
$kgRow   = $k4R->partial('Backend/ContactController/_row', ['contact' => $kgAlpha, 'links' => $kgLinks, 'definition' => $kgBoth, 'actionBase' => '/backend/contact/contact',
    'columns' => $kgCols->shown($kgBoth), 'values' => ['customer_number' => '5001'], 'groupCell' => ['VIP · CH-DE', "KG Premium\nKG Premium › KG Deutschschweiz"]]);
$kgListHtml = $k4R->partial('Backend/ContactController/listAction', [
    'contacts' => [$kgAlpha], 'linksByContact' => [(int) $kgAlpha->getId() => $kgLinks], 'definition' => $kgBoth, 'state' => $kgBoth->read([]), 'paging' => $kgBoth->read([])->paging(1),
    'cells' => ['columns' => $kgCols->shown($kgBoth), 'values' => [(int) $kgAlpha->getId() => ['customer_number' => '5001']], 'groups' => [(int) $kgAlpha->getId() => ['VIP · CH-DE', 'KG Premium']]],
    'actionBase' => '/backend/contact/contact',
]);
$kgDefault = $k4R->partial('Backend/ContactController/_row', ['contact' => $kgAlpha, 'links' => $kgLinks, 'definition' => $kgDecl, 'actionBase' => '/backend/contact/contact',
    'columns' => $kgCols->shown($kgDecl), 'values' => ['customer_number' => '5001'], 'groupCell' => ['VIP', 'KG Premium']]);
check('KG6 the row with both columns chosen (Telefon hidden): Aktiv · pencil · Name · Kd-Nr. (left-aligned mono — LIST-ALIGN-001 2026-12-22 —, a label of its search, through the shared partials/contactColumnCells) · Ort · E-Mail · Gruppen («VIP · CH-DE», the paths as the title) — head and row the same seven cells; in the default set neither cell exists',
    preg_match_all('/class="be-list__cell[ "]/', $kgRow) === 7 && preg_match_all('/class="be-list__col[ "]/', $kgListHtml) === 7 && preg_match_all('/class="be-list__cell[ "]/', $kgListHtml) === 7
    && str_contains($kgRow, '<label class="be-list__cell be-list__cell--mono" for="contact-find-f_customer_number" data-field="customer_number">5001</label>')
    && str_contains($kgRow, 'for="contact-find-f_groups" data-priority="3" data-field="groups" title="KG Premium' . "\n" . 'KG Premium › KG Deutschschweiz">VIP · CH-DE</label>')
    && strpos($kgRow, 'data-field="name"') < strpos($kgRow, 'data-field="customer_number"') && strpos($kgRow, 'data-field="customer_number"') < strpos($kgRow, 'data-field="place"')
    && strpos($kgRow, 'data-field="email"') < strpos($kgRow, 'data-field="groups"') && !str_contains($kgRow, 'data-field="phone"')
    && str_contains($kgListHtml, 'name="optional[]" value="f_customer_number"') && str_contains($kgListHtml, 'name="optional[]" value="f_groups"')
    && !str_contains($kgDefault, 'data-field="customer_number"') && !str_contains($kgDefault, 'data-field="groups"') && preg_match_all('/class="be-list__cell[ "]/', $kgDefault) === 6,
    $kgRow);
$kgTraitSrc = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php'));
$kgEditTpl  = $k4R->partial('Backend/ContactGroupController/edit', ['group' => null, 'draft' => new ContactGroupDraft('X', 0, 'VIP'), 'validator' => new ContactGroupValidator(new ContactGroupDraft('X', 0, 'VIP'), $kgDbTree, null), 'parents' => [], 'path' => '', 'entityCsrf' => '', 'actionBase' => '/backend/contact/contact-group']);
$kgGHelp    = (string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactGroupController/list.help.tpl.php');
$kgCHelp    = (string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php');
check('KG7 the trait reads both columns only while shown (contactRowCells(): the contributed values through columnValues(), the groups through groupIdsByContact()) for the list AND the row answer; the group dialog has «Kürzel» (maxlength 8, the posted value) between Name and the parent, with its help section; the contact list\'s help names the two columns off by default',
    str_contains($kgTraitSrc, '$this->contacts()->columnValues($shown, $ids)') && str_contains($kgTraitSrc, '$this->contactGroups()->groupIdsByContact($ids)')
    && str_contains($kgTraitSrc, '$definition->shows(ContactListing::GROUPS)') && substr_count($kgTraitSrc, '$this->contactRowCells(') === 2
    && str_contains($kgEditTpl, 'name="code" value="VIP" maxlength="8"') && strpos($kgEditTpl, 'name="name"') < strpos($kgEditTpl, 'name="code"') && strpos($kgEditTpl, 'name="code"') < strpos($kgEditTpl, 'name="parent_id"')
    && str_contains($kgGHelp, '<section data-help-field="code">') && str_contains($kgGHelp, '<h4>Kürzel</h4>')
    && str_contains($kgCHelp, 'Zwei Spalten sind zuerst aus') && str_contains($kgCHelp, '<strong>Kd-Nr.</strong>') && str_contains($kgCHelp, 'nach dem <strong>Kürzel</strong>'));

// ── CD. deleting a contact without documents (owner 2026-12-09, CONTACT-ERASURE-001 part 1) ─
// The modules holding documents answer through `contactUsage` (Usage\ContactUsages); this harness installs
// module-contact alone, so stub providers stand in. Self-contained: its contacts, addresses and groups are its own.

echo "CD. Deleting a contact without documents: the usage registry, the delete in one unit of work, the refusal, the rollback, the screen\n";

/** A provider whose answers the section sets: reasons per contact id, what release() did, a failure to raise. */
final class HarnessCdUsage implements \Z77\Module\Contact\Usage\ContactUsageInterface
{
    /** @var array<int, list<string>> */
    public array $blocked = [];
    /** @var array<int, list<string>> reasons that appear only once release() ran (a document «written meanwhile») */
    public array $lateReasons = [];
    /** @var list<int> */
    public array $released = [];
    public ?\Throwable $failOnRelease = null;
    /** a raw write release() makes first (to prove it is rolled back) */
    public ?string $writeOnRelease = null;

    public function blockers(UnifiedEntityManager $em, int $contactId): array
    {
        return $this->blocked[$contactId] ?? [];
    }

    public function release(UnifiedEntityManager $em, Contact $contact): void
    {
        $id = (int) $contact->getId();
        $this->released[] = $id;
        if (isset($this->lateReasons[$id])) {
            $this->blocked[$id] = $this->lateReasons[$id];
        }
        if ($this->writeOnRelease !== null) {
            (fn() => $this->connection())->call($em->getRepository(Contact::class))->executeStatement($this->writeOnRelease, [$id]);
        }
        if ($this->failOnRelease !== null) {
            throw $this->failOnRelease;
        }
    }
}
/** A provider that cannot be built without arguments — refused at registration. */
final class HarnessCdNeedsArgs implements \Z77\Module\Contact\Usage\ContactUsageInterface
{
    public function __construct(public int $x) {}
    public function blockers(UnifiedEntityManager $em, int $contactId): array { return []; }
    public function release(UnifiedEntityManager $em, Contact $contact): void {}
}
/** A second provider that always names the same reason twice and an empty one — deduplicated, dropped. */
final class HarnessCdEcho implements \Z77\Module\Contact\Usage\ContactUsageInterface
{
    public function blockers(UnifiedEntityManager $em, int $contactId): array { return $contactId === 424242 ? ['Hat Rechnungen', ' ', 'Hat Probe-Belege', 'Hat Rechnungen'] : []; }
    public function release(UnifiedEntityManager $em, Contact $contact): void {}
}
/** A ModuleManager double whose one module «probe» declares $declared under `contactUsage`. */
$cdModules = static function (mixed $declared, array $extensions = []): ModuleManager {
    $mm = new class extends ModuleManager {
        public mixed $declared = null;
        public array $extensions = [];
        public function __construct() {}
        public function getModuleKeys(): array { return ['probe']; }
        public function getModuleConfig(string $moduleKey): ?\Z77\Core\Config\Config { return new \Z77\Core\Config\Config(['contactUsage' => $this->declared]); }
        public function getConfigExtensions(string $moduleKey, string $configKey): array { return $this->extensions; }
    };
    $mm->declared   = $declared;
    $mm->extensions = $extensions;

    return $mm;
};
$cdUsagesOf = static fn(array $providers): \Z77\Module\Contact\Usage\ContactUsages => new \Z77\Module\Contact\Usage\ContactUsages($providers);
$cdEm0      = $wireDi();
$cdFirst    = new HarnessCdUsage();
$cdFirst->blocked[424242] = ['Hat Aufträge'];
$cdFrom     = \Z77\Module\Contact\Usage\ContactUsages::fromModules($cdModules([HarnessCdUsage::class, HarnessCdEcho::class], ['contactUsage of the extension file' => [HarnessCdEcho::class]]));
check('CD1 the usage registry: every provider\'s reasons in registration order, each once, empty ones dropped; none for an unreferenced contact; fromModules() takes the module key and the extension file (a class once) — this installation (module-contact alone) registers none',
    $cdUsagesOf([$cdFirst, new HarnessCdEcho()])->blockers($cdEm0, 424242) === ['Hat Aufträge', 'Hat Rechnungen', 'Hat Probe-Belege']
    && $cdUsagesOf([$cdFirst, new HarnessCdEcho()])->blockers($cdEm0, 1) === [] && $cdUsagesOf([])->blockers($cdEm0, 424242) === []
    && $cdFrom->blockers($cdEm0, 424242) === ['Hat Rechnungen', 'Hat Probe-Belege']
    && \Z77\Module\Contact\Usage\ContactUsages::fromModules(DI::getModuleManager())->blockers($cdEm0, 424242) === []
    && \Z77\Module\Contact\Usage\ContactUsages::CONFIG_KEY === 'contactUsage');
check('CD2 … a bad declaration fails when the registry is built, naming its origin: a map instead of a list, a missing class, a class that is no provider, a provider that needs arguments',
    throws(fn() => \Z77\Module\Contact\Usage\ContactUsages::fromModules($cdModules(['x' => HarnessCdEcho::class])), \RuntimeException::class)
    && throws(fn() => \Z77\Module\Contact\Usage\ContactUsages::fromModules($cdModules(['No\\Such\\Usage'])), \RuntimeException::class)
    && throws(fn() => \Z77\Module\Contact\Usage\ContactUsages::fromModules($cdModules([\stdClass::class])), \RuntimeException::class)
    && str_contains((string) caught(fn() => \Z77\Module\Contact\Usage\ContactUsages::fromModules($cdModules([HarnessCdNeedsArgs::class])), \RuntimeException::class)?->getMessage(), "contactUsage of module 'probe'"));

// Two contacts sharing an address row, both in a group: X is deleted, Y stays with the shared row and its membership.
$cdGs    = new ContactGroupService($wireDi());
$cdGroup = $cdGs->create(new ContactGroupDraft('CD Gruppe'));
$cdOther = $cdGs->create(new ContactGroupDraft('CD Andere'));
$cdX = new Contact(['kind' => 'organisation', 'company' => 'CD Löschbar AG', 'language' => 'de', 'email' => 'cd-x@example.ch']);
$cdX->addAddress(new ContactAddress($cdX, 'main', new Address(['name' => 'CD Löschbar AG', 'street' => 'Weg', 'house_no' => '1', 'zip' => '3000', 'city' => 'Bern', 'country' => 'CH'])));
$cdX->addAddress(new ContactAddress($cdX, 'invoice', new Address(['name' => 'CD Geteilt', 'street' => 'Gasse', 'house_no' => '2', 'zip' => '3000', 'city' => 'Bern', 'country' => 'CH'])));
(new ContactService($wireDi()))->save($cdX);
$cdXId     = (int) $cdX->getId();
$cdShared  = (int) $db->fetchOne("SELECT address_id FROM contact_address WHERE contact_id = ? AND type_code = 'invoice'", [$cdXId]);
$cdOwnAddr = (int) $db->fetchOne("SELECT address_id FROM contact_address WHERE contact_id = ? AND type_code = 'main'", [$cdXId]);
$cdY = new Contact(['kind' => 'person', 'last_name' => 'CD Bleibt', 'language' => 'de']);
(new ContactService($wireDi()))->save($cdY);
$cdYId  = (int) $cdY->getId();
$cdEmY  = $wireDi();
$cdSharedRow = null;   // the managed address row, through X's links (the E14 way)
foreach ($cdEmY->getRepository(ContactAddress::class)->findByContact($cdEmY->getRepository(Contact::class)->find($cdXId)) as $cdL) {
    if ($cdL->getTypeCode() === 'invoice') { $cdSharedRow = $cdL->getAddress(); }
}
(new ContactService($cdEmY))->addAddress(new ContactAddress($cdEmY->getRepository(Contact::class)->find($cdYId), 'main', $cdSharedRow));
$cdGs->setGroups($wireDi()->getRepository(Contact::class)->find($cdXId), [(int) $cdGroup->getId(), (int) $cdOther->getId()]);
$cdGs->setGroups($wireDi()->getRepository(Contact::class)->find($cdYId), [(int) $cdGroup->getId()]);
$cdRows = static fn(int $contactId): array => [
    'contact' => (int) $db->fetchOne('SELECT COUNT(*) FROM contact WHERE id = ?', [$contactId]),
    'links'   => (int) $db->fetchOne('SELECT COUNT(*) FROM contact_address WHERE contact_id = ?', [$contactId]),
    'members' => (int) $db->fetchOne('SELECT COUNT(*) FROM contact_group_member WHERE contact_id = ?', [$contactId]),
];
$cdAddressExists = static fn(int $addressId): bool => (int) $db->fetchOne('SELECT COUNT(*) FROM address WHERE id = ?', [$addressId]) === 1;
$cdXBefore = $cdRows($cdXId);
$cdYBefore = $cdRows($cdYId);

$cdProvider = new HarnessCdUsage();
$cdEmX      = $wireDi();
(new ContactService($cdEmX))->delete($cdEmX->getRepository(Contact::class)->find($cdXId), $cdUsagesOf([$cdProvider]));
check('CD3 a contact nothing documentary references is DELETED with what it owns, in one unit of work: the contact row, its two links, its group memberships (both groups stay), its OWN address row — the address row Y\'s link shares stays; Y untouched; the provider released exactly X once',
    $cdXBefore === ['contact' => 1, 'links' => 2, 'members' => 2] && $cdYBefore === ['contact' => 1, 'links' => 1, 'members' => 1]
    && $cdRows($cdXId) === ['contact' => 0, 'links' => 0, 'members' => 0] && $cdRows($cdYId) === $cdYBefore
    && !$cdAddressExists($cdOwnAddr) && $cdAddressExists($cdShared)
    && (int) $db->fetchOne('SELECT COUNT(*) FROM contact_group WHERE id IN (?, ?)', [(int) $cdGroup->getId(), (int) $cdOther->getId()]) === 2
    && $cdProvider->released === [$cdXId] && $wireDi()->getRepository(Contact::class)->find($cdXId) === null,
    json_encode([$cdXBefore, $cdRows($cdXId), $cdYBefore, $cdRows($cdYId), $cdProvider->released]));

// Z: refused by a provider (a stub standing for debtor and order) — nothing written, release() never asked.
$cdZ = new Contact(['kind' => 'person', 'last_name' => 'CD Beleg', 'language' => 'de']);
$cdZ->addAddress(new ContactAddress($cdZ, 'main', new Address(['name' => 'CD Beleg', 'street' => 'Weg', 'house_no' => '3', 'zip' => '3000', 'city' => 'Bern', 'country' => 'CH'])));
(new ContactService($wireDi()))->save($cdZ);
$cdZId = (int) $cdZ->getId();
$cdGs->setGroups($wireDi()->getRepository(Contact::class)->find($cdZId), [(int) $cdGroup->getId()]);
$cdRefuser = new HarnessCdUsage();
$cdRefuser->blocked[$cdZId] = ['Hat Rechnungen', 'Hat Aufträge'];
$cdZBefore = $cdRows($cdZId);
$cdEmZ     = $wireDi();
$cdRefused = caught(fn() => (new ContactService($cdEmZ))->delete($cdEmZ->getRepository(Contact::class)->find($cdZId), $cdUsagesOf([$cdRefuser])), \Z77\Module\Contact\Services\ContactInUseException::class);
check('CD4 a contact a provider names documents for is REFUSED (ContactInUseException with the reasons and the German sentence «… kann nicht gelöscht werden: Hat Rechnungen, Hat Aufträge. …»); nothing written, release() never asked',
    $cdRefused !== null && $cdRefused->reasons === ['Hat Rechnungen', 'Hat Aufträge'] && $cdRefused->name === 'CD Beleg'
    && $cdRefused->sentence() === 'Kontakt «CD Beleg» kann nicht gelöscht werden: Hat Rechnungen, Hat Aufträge. Mit dem Schalter «Aktiv» in der Liste deaktivieren.'
    && $cdRows($cdZId) === $cdZBefore && $cdZBefore === ['contact' => 1, 'links' => 1, 'members' => 1] && $cdRefuser->released === [],
    json_encode([$cdRefused?->reasons, $cdRows($cdZId)]));

// W: release() writes, then a document turns up under the module's own lock (it throws ContactInUseException) — all rolled back.
$cdW = new Contact(['kind' => 'person', 'last_name' => 'CD Rollback', 'language' => 'de', 'email' => 'cd-w@example.ch']);
$cdW->addAddress(new ContactAddress($cdW, 'main', new Address(['name' => 'CD Rollback', 'street' => 'Weg', 'house_no' => '4', 'zip' => '3000', 'city' => 'Bern', 'country' => 'CH'])));
(new ContactService($wireDi()))->save($cdW);
$cdWId = (int) $cdW->getId();
$cdGs->setGroups($wireDi()->getRepository(Contact::class)->find($cdWId), [(int) $cdGroup->getId()]);
$cdLate = new HarnessCdUsage();
$cdLate->writeOnRelease = "UPDATE contact SET email = 'touched@example.ch' WHERE id = ?";
$cdLate->failOnRelease  = new \Z77\Module\Contact\Services\ContactInUseException('CD Rollback', ['Hat Rechnungen']);
$cdWBefore = $cdRows($cdWId);
$cdEmW     = $wireDi();
$cdWOut    = caught(fn() => (new ContactService($cdEmW))->delete($cdEmW->getRepository(Contact::class)->find($cdWId), $cdUsagesOf([new HarnessCdUsage(), $cdLate])), \Z77\Module\Contact\Services\ContactInUseException::class);
check('CD5 ROLLBACK: a provider that finds a document under its own lock refuses inside the unit of work — the exception comes out, the raw write of release() is undone, contact, link, address and membership all still there',
    $cdWOut !== null && $cdWOut->reasons === ['Hat Rechnungen'] && $cdLate->released === [$cdWId]
    && $cdRows($cdWId) === $cdWBefore && $cdWBefore === ['contact' => 1, 'links' => 1, 'members' => 1]
    && $db->fetchOne('SELECT email FROM contact WHERE id = ?', [$cdWId]) === 'cd-w@example.ch',
    json_encode([$cdWOut?->reasons, $cdRows($cdWId), $db->fetchOne('SELECT email FROM contact WHERE id = ?', [$cdWId])]));

// V: no provider knows the reference — a table of a project points at the contact; the database refuses the DELETE.
$db->executeStatement('CREATE TABLE harness_cd_document (id INT AUTO_INCREMENT NOT NULL, contact_id INT NOT NULL, PRIMARY KEY (id), CONSTRAINT fk_harness_cd_contact FOREIGN KEY (contact_id) REFERENCES contact (id)) ENGINE = InnoDB');
$cdV = new Contact(['kind' => 'person', 'last_name' => 'CD Fremdbeleg', 'language' => 'de']);
$cdV->addAddress(new ContactAddress($cdV, 'main', new Address(['name' => 'CD Fremdbeleg', 'street' => 'Weg', 'house_no' => '5', 'zip' => '3000', 'city' => 'Bern', 'country' => 'CH'])));
(new ContactService($wireDi()))->save($cdV);
$cdVId = (int) $cdV->getId();
$cdGs->setGroups($wireDi()->getRepository(Contact::class)->find($cdVId), [(int) $cdGroup->getId()]);
$db->insert('harness_cd_document', ['contact_id' => $cdVId]);
$cdVAddr   = (int) $db->fetchOne('SELECT address_id FROM contact_address WHERE contact_id = ?', [$cdVId]);
$cdVBefore = $cdRows($cdVId);
$cdSilent  = new HarnessCdUsage();
$cdEmV     = $wireDi();
$cdVOut    = caught(fn() => (new ContactService($cdEmV))->delete($cdEmV->getRepository(Contact::class)->find($cdVId), $cdUsagesOf([$cdSilent])), \Z77\Module\Contact\Services\ContactInUseException::class);
$cdLateV   = new HarnessCdUsage();
$cdLateV->lateReasons[$cdVId] = ['Hat Probe-Belege'];
$cdEmV2    = $wireDi();
$cdVOut2   = caught(fn() => (new ContactService($cdEmV2))->delete($cdEmV2->getRepository(Contact::class)->find($cdVId), $cdUsagesOf([$cdLateV])), \Z77\Module\Contact\Services\ContactInUseException::class);
check('CD6 the FOREIGN KEY is the last guard: links, memberships and the address are removed first in the flush, then the contact\'s DELETE fails — everything rolled back; the reasons are asked once more (a document written meanwhile: «Hat Probe-Belege»), none named → «Wird noch verwendet» (ContactService::STILL_USED)',
    $cdVOut !== null && $cdVOut->reasons === [ContactService::STILL_USED] && ContactService::STILL_USED === 'Wird noch verwendet'
    && $cdVOut->getPrevious() instanceof \Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException
    && $cdVOut2 !== null && $cdVOut2->reasons === ['Hat Probe-Belege']
    && $cdRows($cdVId) === $cdVBefore && $cdVBefore === ['contact' => 1, 'links' => 1, 'members' => 1] && $cdAddressExists($cdVAddr),
    json_encode([$cdVOut?->reasons, $cdVOut2?->reasons, $cdRows($cdVId), $cdVOut ? get_class($cdVOut->getPrevious() ?? $cdVOut) : null]));
$db->executeStatement('DROP TABLE harness_cd_document');

// The screen: the question, the refusal, the button, the trait, the help.
$cdEntry   = $wireDi()->getRepository(Contact::class)->find($cdZId);
$cdAsk     = $k4R->partial('Backend/ContactController/confirmDelete', ['entry' => $cdEntry, 'refusal' => '', 'entityCsrf' => 'tok-cd', 'actionBase' => '/backend/contact/contact']);
$cdNo      = $k4R->partial('Backend/ContactController/confirmDelete', ['entry' => $cdEntry, 'refusal' => $cdRefused?->sentence() ?? '', 'entityCsrf' => 'tok-cd', 'actionBase' => '/backend/contact/contact']);
check('CD7 the question (a modal without a field, ADR-049): the contact by its name, the warning what goes with it, a POST form to /delete with id and the entity token, «Löschen» (danger) and «Abbrechen» (closes the popup) at the END; refused: the sentence with the reasons only — no form, no submit, no action row (the × closes)',
    str_contains($cdAsk, '<h2 class="be-modal__title">Kontakt «CD Beleg» löschen</h2>') && str_contains($cdAsk, '<p>Kontakt «CD Beleg» endgültig löschen?</p>')
    && str_contains($cdAsk, 'Seine Adressen, Gruppenzugehörigkeiten und Rollen werden mitgelöscht.')
    && str_contains($cdAsk, '<form data-fetch-post="/backend/contact/contact/delete">') && str_contains($cdAsk, 'name="id"          value="' . $cdZId . '"')
    && str_contains($cdAsk, 'name="entity_csrf" value="tok-cd"') && str_contains($cdAsk, 'class="z77-form-actions z77-form-actions--end"')
    && str_contains($cdAsk, '<button type="submit" class="be-btn be-btn--danger">Löschen</button>') && str_contains($cdAsk, 'data-popup-close>Abbrechen</button>')
    && str_contains($cdNo, '<p>Kontakt «CD Beleg» kann nicht gelöscht werden: Hat Rechnungen, Hat Aufträge. Mit dem Schalter «Aktiv» in der Liste deaktivieren.</p>')
    && !str_contains($cdNo, '<form') && !str_contains($cdNo, 'type="submit"') && !str_contains($cdNo, 'z77-form-actions') && !str_contains($cdNo, 'Schliessen'),
    $cdNo);
$cdEdit = $k4R->partial('Backend/ContactController/edit', $d3Vars($cdEntry, [], ''));
$cdNew  = $k4R->partial('Backend/ContactController/edit', $d3Vars(new Contact(['kind' => 'person', 'language' => 'de']), [], ''));
check('CD8 the dialog: «Löschen …» (danger) in the action row after «Speichern» on «edit» only — data-fetch-get of confirm-delete?id= (the question replaces the dialog), waiting while the form is dirty (data-dirty-locks="contact-form" with its sentence), F1 at the help section «delete»; none on «add»',
    preg_match('/<button type="button" class="be-btn be-btn--danger" data-fetch-get="\/backend\/contact\/contact\/confirm-delete\?id=' . $cdZId . '" data-dirty-locks="contact-form" data-dirty-locks-title="Erst speichern oder schliessen\. [^"]+" data-help-key="delete">Löschen …<\/button>/', $cdEdit) === 1
    && strpos($cdEdit, '>Speichern</button>') < strpos($cdEdit, '>Löschen …</button>') && strpos($cdEdit, '>Löschen …</button>') < strpos($cdEdit, 'be-modal__body')
    && !str_contains($cdNew, 'Löschen …') && !str_contains($cdNew, 'confirm-delete'),
    $cdEdit);
$cdSrc   = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php'));
$cdDelFn = substr($cdSrc, strpos($cdSrc, 'protected function deleteAction()'), 1400);
$cdAttrs = array_map(static fn(\ReflectionAttribute $a): string => $a->getName(), (new \ReflectionMethod(ContactControllerTrait::class, 'deleteAction'))->getAttributes());
$cdHelp  = (string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php');
$cdSvc   = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Services/ContactService.php'));
check('CD9 the trait: delete is a fetch POST (Fetch, HttpMethod), checks the entity token «contact» FIRST, re-reads the contact and hands it to ContactService::delete() with the registry — the server decides, never the client; a refusal answers its sentence; done: the row removed and the popup closed; the question asks the same registry. The service: one getTransaction()->run(), release() before the own rows. The help: section «delete» (when, why refused, what goes, what stays), no «Gelöscht wird ein Kontakt nie»',
    in_array(\Z77\Shared\Attributes\Fetch::class, $cdAttrs, true) && in_array(\Z77\Shared\Attributes\HttpMethod::class, $cdAttrs, true)
    && strpos($cdDelFn, "validateEntityToken(trim((string) (\$body['entity_csrf'] ?? '')), 'contact', \$id)") < strpos($cdDelFn, '$this->contactService()->delete($contact, $this->contactUsages())')
    && str_contains($cdDelFn, 'catch (ContactInUseException $e)') && str_contains($cdDelFn, 'return $this->fetchError($e->sentence());')
    && str_contains($cdDelFn, "->removeRow('contact', \$id)") && str_contains($cdDelFn, "->addCommand('close-modal')")
    && str_contains($cdSrc, '$reasons  = $this->contactUsages()->blockers($this->em(), $id);') && str_contains($cdSrc, "addPartials('confirmDelete', 'Backend/ContactController', self::CONTACT_NS)")
    && substr_count($cdSvc, '->getTransaction(Contact::class)->run(') === 1 && strpos($cdSvc, '$usages->release($this->em, $contact);') < strpos($cdSvc, '$this->em->remove($contact);')
    && str_contains($cdHelp, '<section data-help-field="delete">') && str_contains($cdHelp, '<h4>Kontakt löschen</h4>') && str_contains($cdHelp, '<strong>kein Beleg</strong>')
    && str_contains($cdHelp, 'bleibt sie gesperrt') && !str_contains($cdHelp, 'Gelöscht wird ein Kontakt nie'));

// ── KT. Kontaktgruppen search like a list (owner 2026-12-09 — backend-screen.md §4, the chart of accounts' pattern) ─

echo "KT. Contact groups: the hierarchy searches like a list — «Name» / «Kürzel» through the column search, the shared TreeSearch (owner 2026-12-09)\n";
$ktL    = \Z77\Module\Contact\Ui\ContactGroupListing::class;
$ktDef  = $ktL::definition();
$ktCols = array_map(static fn(\Z77\Shared\Listing\Column $c): string => $c->key ?? ($c->ariaLabel ?? $c->label), $ktDef->columns());
check('KT1 the definition: id «contact-group» (its region IS ContactGroupLayout::REGION, its inputs contact-group-f_…), the head ⋮ · «Name» · «Kürzel» · «Kontakte», the two search columns fixed (no «Spalten»), no extras',
    $ktDef->id === 'contact-group' && $ktDef->region() === \Z77\Module\Contact\Ui\ContactGroupLayout::REGION && $ktDef->inputId('f_name') === 'contact-group-f_name'
    && $ktCols === ['Aktionen', 'f_name', 'f_code', 'Kontakte'] && $ktDef->searchKeys() === ['f_name', 'f_code'] && $ktDef->extras() === []
    && $ktDef->column('f_name')->fixed && $ktDef->column('f_code')->fixed);
$ktShown = static function (array $query) use ($ktL, $ktDef, $cTree): array {
    $search = $ktL::search($cTree, $ktDef->read($query));

    return [array_values(array_filter(array_map(static fn(array $r): int => (int) $r['group']->getId(), $cTree->rows()), $search->shows(...))), $search->total(), $search->isSearching()];
};
$gSchweiz->setCode('CH');
$gDeutschCh->setCode('CH-DE');
check('KT2 the search (TreeSearch over the tree): at rest every group, counted; «Name» by word parts, case-insensitive — a hit with its PATH, a hit group with its sub-groups; «Kürzel» the same; both given, both must hit; nothing found = nothing shown',
    $ktShown([]) === [[1, 3, 5, 4, 6, 7, 2], 7, false]
    && $ktShown(['f_name' => 'deut']) === [[1, 3, 4, 6, 7], 3, true]
    && $ktShown(['f_name' => 'SCHWEIZ']) === [[1, 3, 5, 4], 3, true]
    && $ktShown(['f_code' => 'ch-de']) === [[1, 3, 4], 1, true]
    && $ktShown(['f_name' => 'deutsch', 'f_code' => 'ch']) === [[1, 3, 4], 1, true]
    && $ktShown(['f_name' => 'nirgends']) === [[], 0, true]);
$ktHtml  = $k4R->partial('Backend/ContactGroupController/listAction', ['tree' => $cTree, 'state' => $ktDef->read(['f_name' => 'gesund']), 'search' => $ktL::search($cTree, $ktDef->read(['f_name' => 'gesund'])), 'totals' => [], 'actionBase' => '/backend/contact/contact-group']);
$ktNone  = $k4R->partial('Backend/ContactGroupController/listAction', ['tree' => $cTree, 'state' => $ktDef->read(['f_name' => 'nirgends']), 'totals' => [], 'actionBase' => '/backend/contact/contact-group']);
$ktRow   = $k4R->partial('Backend/ContactGroupController/_row', ['group' => $gDeutschCh, 'depth' => 2, 'hasChildren' => false, 'members' => 0, 'actionBase' => '/backend/contact/contact-group']);
check('KT3 the screen while searching: the head through listHead WITHOUT sort links, the GET form «contact-group» (listFind), «Zurücksetzen», the badge «1 Treffer»; only the hit and its path; the region reloads from its own address WITH the search; nothing found says so; a row\'s name and Kürzel are labels of their column search',
    str_contains($ktHtml, '<form id="contact-group" method="get" action="/backend/contact/contact-group/list" role="search" data-fetch-region-form>')
    && str_contains($ktHtml, 'id="contact-group-f_name" popovertarget="contact-group-f_name-pop"') && str_contains($ktHtml, 'id="contact-group-f_code" popovertarget="contact-group-f_code-pop"')
    && !str_contains($ktHtml, 'be-list__sort') && str_contains($ktHtml, '>Zurücksetzen</a>') && str_contains($ktHtml, '>1 Treffer</span>')
    && str_contains($ktHtml, 'data-fetch-region-src="/backend/contact/contact-group/list?f_name=gesund"')
    && substr_count($ktHtml, 'data-entity="contactGroup:') === 3 && str_contains($ktHtml, 'data-entity="contactGroup:5"') && !str_contains($ktHtml, 'data-entity="contactGroup:4"')
    && !str_contains($ktHtml, 'be-list__disclosure') && str_contains($ktHtml, 'be-list__item be-list__item--open')
    && str_contains($ktNone, 'Keine Kontaktgruppe gefunden.') && !str_contains($ktNone, 'data-entity="contactGroup:')
    && str_contains($ktRow, '<label class="be-list__cell be-list__cell--name be-list__cell--depth" style="--node-depth:2" for="contact-group-f_name" data-field="name">Deutsch</label>')
    && str_contains($ktRow, 'for="contact-group-f_code" data-field="code">CH-DE</label>'));
$ktSrc  = (string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactGroupControllerTrait.php');
$ktHelp = (string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactGroupController/list.help.tpl.php');
$ktScss = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_list.scss');
$ktCss  = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/assets/css/base.css');
check('KT4 the trait reads the state from the request and hands the TreeSearch to the template; no search field on the screen; the help describes the column search; the free-depth indent in the SCSS source and the built base.css',
    str_contains($ktSrc, '$state   = ContactGroupListing::definition()->readRequest($request);') && str_contains($ktSrc, "'search'      => ContactGroupListing::search(\$tree, \$state),")
    && !str_contains((string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactGroupController/listAction.tpl.php'), 'type="search"')
    && str_contains($ktHelp, '<h4>Suchen pro Feld</h4>') && str_contains($ktHelp, 'Ein Suchfeld gibt es nicht') && str_contains($ktHelp, '<strong>Zurücksetzen</strong>')
    && str_contains($ktScss, '.be-list__cell--depth { padding-left: calc(var(--node-depth, 0) * 1.5rem); }')
    && str_contains($ktCss, '.be-list__cell--depth{padding-left:calc(var(--node-depth, 0)*1.5rem)}'));

// ── SE. the sections other modules add to the dialog (`contactSections`, ADR-063 decision 20, owner 2026-12-17) ─

echo "SE. The sections of other modules in the contact dialog: the registry, a section that throws, the markup, the places that render them (owner 2026-12-17)\n";

/** A section the harness sets: its label and what it answers (or throws). */
final class HarnessSection implements \Z77\Module\Contact\Sections\ContactSection
{
    public function __construct(private string $label = 'Probe', private ?\Closure $answer = null) {}
    public function label(): string { return $this->label; }
    public function state(Contact $contact): \Z77\Module\Contact\Sections\ContactSectionState { return ($this->answer ?? static fn() => new \Z77\Module\Contact\Sections\ContactSectionState(['Nichts da.']))($contact); }
}
/** A section that cannot be built without arguments — refused at registration. */
final class HarnessSectionNeedsArgs implements \Z77\Module\Contact\Sections\ContactSection
{
    public function __construct(public int $x) {}
    public function label(): string { return ''; }
    public function state(Contact $contact): \Z77\Module\Contact\Sections\ContactSectionState { return new \Z77\Module\Contact\Sections\ContactSectionState([]); }
}
/** A ModuleManager double: `contactSections` of each module, and the extension files of the last one. */
$seModules = static function (array $declared, array $extensions = []): ModuleManager {
    $mm = new class extends ModuleManager {
        public array $declared = [];
        public array $extensions = [];
        public function __construct() {}
        public function getModuleKeys(): array { return array_keys($this->declared); }
        public function getModuleConfig(string $moduleKey): ?\Z77\Core\Config\Config { return new \Z77\Core\Config\Config(['contactSections' => $this->declared[$moduleKey]]); }
        public function getConfigExtensions(string $moduleKey, string $configKey): array { return $configKey === 'contactSections' && $moduleKey === array_key_last($this->declared) ? $this->extensions : []; }
    };
    $mm->declared   = $declared;
    $mm->extensions = $extensions;

    return $mm;
};
$seAll   = \Z77\Module\Contact\Sections\ContactSections::class;
$seState = \Z77\Module\Contact\Sections\ContactSectionState::class;
$seSaid  = static fn(callable $fn): string => (string) caught($fn, \RuntimeException::class)?->getMessage();
$seOwn   = static fn(array $sections, Contact $contact): array => array_map(static fn(array $s): array => [$s['label'], $s['state']->title, $s['state']->rows], (new $seAll($sections))->of($contact));
check('SE1 the registry `contactSections`: the lists of every module and its extension files, each class once, in that order; none declared = no section; a map, a missing class, not a section, one that needs arguments — each refused naming where it stands',
    count($seAll::fromModules($seModules(['a' => [HarnessSection::class], 'b' => []], ['b/contactSectionsConfig.inc.php' => [HarnessSection::class]]))->of($cdEntry)) === 1
    && $seAll::fromModules($seModules(['a' => [], 'b' => []]))->of($cdEntry) === []
    && str_contains($seSaid(fn() => $seAll::fromModules($seModules(['a' => ['x' => HarnessSection::class]]))), "contactSections of module 'a' must be a list")
    && str_contains($seSaid(fn() => $seAll::fromModules($seModules(['a' => []], ['a/contactSectionsConfig.inc.php' => ['Nope\\Missing']]))), 'a/contactSectionsConfig.inc.php names a non-existent class')
    && str_contains($seSaid(fn() => $seAll::fromModules($seModules(['a' => [HarnessCdUsage::class]]))), 'does not implement')
    && str_contains($seSaid(fn() => $seAll::fromModules($seModules(['a' => [HarnessSectionNeedsArgs::class]]))), 'without arguments'));

$seLog    = ini_set('error_log', ABS_BASE_PATH . '/sections.log');
$seBroken = $seOwn([new HarnessSection('Bricht', static fn() => throw new \LogicException('geheim')), new HarnessSection('Falsch', static fn() => new $seState(badges: ['ja' => 'lila'])), new HarnessSection('Geht')], $cdEntry);
$seWhy    = (string) file_get_contents(ABS_BASE_PATH . '/sections.log');
ini_set('error_log', (string) $seLog);
check('SE2 a section that throws, or answers a badge there is none of, keeps its block with one sentence and hides no other; the reason is in the error log only',
    $seBroken === [['Bricht', '', [$seAll::FAILED]], ['Falsch', '', [$seAll::FAILED]], ['Geht', '', ['Nichts da.']]]
    && str_contains($seWhy, 'HarnessSection failed') && str_contains($seWhy, 'geheim') && str_contains($seWhy, 'lila'), json_encode([$seBroken, $seWhy], JSON_UNESCAPED_UNICODE));

$seHtml = $k4R->partial('Backend/ContactController/_sections', ['contactId' => 7, 'sections' => [
    ['label' => 'Wer<b>', 'state' => new $seState(['Formular · 12.12.2026', 'Gilt auch für: <i>X</i>'], 'a&b@example.ch', ['ja' => 'success', 'unzustellbar' => 'danger'], '/backend/x/edit?id=3&contact=7', 'Datensatz «a&b» bearbeiten')],
    ['label' => 'Ohne Fenster', 'state' => new $seState([], 'Titel')],
    ['label' => 'Satz', 'state' => new $seState(['Keine E-Mail-Adresse.'])],
]]);
check('SE3 the markup: ONE node contactSections:<contact id>, a block per section; a title makes the card of an address (head with «Bearbeiten» as a window above the dialog, badges, lines), without a window address no «Bearbeiten», without a title plain sentences and no card; everything escaped; no field, no form; nothing at all without a section',
    substr_count($seHtml, 'data-entity="contactSections:7"') === 1 && substr_count($seHtml, 'class="be-form__block"') === 3 && substr_count($seHtml, 'class="be-form__card"') === 2
    && substr_count($seHtml, '<button type="button" class="be-form__card-action" data-window-open="/backend/x/edit?id=3&amp;contact=7"') === 1 && substr_count($seHtml, '>Bearbeiten</button>') === 1
    && str_contains($seHtml, 'aria-label="Datensatz «a&amp;b» bearbeiten"') && str_contains($seHtml, '<span class="be-form__card-label">a&amp;b@<wbr>example.ch</span>')
    && str_contains($seHtml, '<span class="badge badge--success">ja</span>&nbsp; <span class="badge badge--danger">unzustellbar</span>')
    && str_contains($seHtml, 'Wer&lt;b&gt;') && str_contains($seHtml, '&lt;i&gt;X&lt;/i&gt;') && str_contains($seHtml, '<p class="be-form__fact">Keine E-Mail-Adresse.</p>')
    && !str_contains($seHtml, '<input') && !str_contains($seHtml, '<form') && !str_contains($seHtml, 'data-fetch-get')
    && trim($k4R->partial('Backend/ContactController/_sections', ['contactId' => 7, 'sections' => []])) === '', $seHtml);

$sePlain = $k4R->partial('Backend/ContactController/edit', $d3Vars($cdEntry, [], ''));
$seEdit  = $k4R->partial('Backend/ContactController/edit', $d3Vars($cdEntry, [], '') + ['sectionsHtml' => $seHtml]);
$seRole  = $k4R->partial('Backend/ContactController/edit', $d3Vars($cdEntry, [$d3Role(true)], '') + ['sectionsHtml' => $seHtml]);
$seNew   = $k4R->partial('Backend/ContactController/edit', $d3Vars(new Contact(['kind' => 'person', 'language' => 'de']), [], '') + ['sectionsHtml' => $seHtml]);
check('SE4 the dialog: the sections under «Rollen» in the right column, which stands for them alone, too; without a section the dialog is what it was, without a right column; none on «Kontakt anlegen»',
    strpos($seRole, '>Rollen<') < strpos($seRole, 'data-entity="contactSections:7"') && substr_count($seRole, 'data-entity="contactSections:7"') === 1
    && str_contains($seEdit, 'minmax(0, 28rem)') && str_contains($seEdit, 'data-entity="contactSections:7"')
    && !str_contains($sePlain, 'minmax(0, 28rem)') && !str_contains($sePlain, 'contactSections') && !str_contains($seNew, 'contactSections')
    && $sePlain === $k4R->partial('Backend/ContactController/edit', $d3Vars($cdEntry, [], '') + ['sectionsHtml' => '']));

// The answer of a section's window: the node in place, before the window closes — for who may open the contact.
$seAuth = new class { public bool $may = true; public array $asked = []; public function getCurrentUser(): object { return new \stdClass(); }
    public function canReach(mixed $user, string ...$route): bool { $this->asked = $route; return $this->may; } };
$seGive = static function (ModuleManager $modules, int $id) use ($wireDi, $seAuth, $seAll): array {
    $wireDi();
    DI::getInstance()->set('AuthService', fn() => $seAuth, true);
    DI::getInstance()->set('ModuleManager', fn() => $modules, true);
    DI::getInstance()->set('FileFinder', fn() => new class { public function __call(string $n, array $a): mixed { throw new \LogicException('not needed: ' . $n); } }, true);
    $response = new \Z77\Core\Http\Response\FetchResponse();
    $seAll::refresh($response, $id);

    return (fn() => $this->build())->call($response)['commands'] ?? [];
};
$seLog  = ini_set('error_log', ABS_BASE_PATH . '/sections.log');
$seNone = $seGive($seModules(['a' => []]), $cdZId);
$seLost = $seGive($seModules(['a' => [HarnessSection::class]]), 99999999);
$seBad  = $seGive($seModules(['a' => ['Nope\\Missing']]), $cdZId);
$seAuth->may = false;
$seLow  = $seGive($seModules(['a' => [HarnessSection::class]]), $cdZId);
ini_set('error_log', (string) $seLog);
$wireDi();
check('SE5 ContactSections::refresh() for a section\'s window: no command without a section, for a contact that is gone, for a user who may not open the contact dialog (asked: backend/contact/contact/edit); a broken registry fails nothing — the window has saved already',
    [$seNone, $seLost, $seBad, $seLow] === [[], [], [], []] && $seAuth->asked === ['backend', 'contact', 'contact', 'edit'], json_encode([$seNone, $seLost, $seBad, $seLow, $seAuth->asked]));

$seSrc    = $codeOf((string) file_get_contents(__DIR__ . '/../packages/module-contact/src/Ui/ContactControllerTrait.php'));
$seAnswer = substr($seSrc, (int) strpos($seSrc, 'private function addressesAnswer('), 900);
$seRead   = substr($seSrc, (int) strpos($seSrc, 'private function contactSections('), 500);
$seHtmlFn = substr($seSrc, (int) strpos($seSrc, 'private function sectionsHtml('), 300);
$seTree   = implode('', array_map(file_get_contents(...), array_merge(glob(__DIR__ . '/../packages/module-contact/src/*/*.php'), glob(__DIR__ . '/../packages/module-contact/src/App/Config/*.php'))));
$seHelp   = (string) file_get_contents(__DIR__ . '/../packages/module-contact/res/view/templates/Backend/ContactController/list.help.tpl.php');
check('SE6 the trait: the STORED contact is shown, not the draft; a broken registry is said and logged, the contact opens; an address saved in its window shows the sections anew before the window closes; module-contact names no module it would need; the help explains the section, with the answer that stays at the old address',
    str_contains($seHtmlFn, '$this->contacts()->find($contactId)') && str_contains($seRead, 'catch (\Throwable $e)') && str_contains($seRead, 'error_log(') && str_contains($seRead, 'return new ContactSections();')
    && strpos($seAnswer, '->replaceRow(ContactSections::ENTITY, $id, $sections)') !== false && strpos($seAnswer, '->replaceRow(ContactSections::ENTITY') < strpos($seAnswer, "->addCommand('close-window')")
    && !str_contains($seTree, 'Z77\\Module\\Newsletter')
    && preg_match('~<section data-help-field="sections">.*?<h4>Marketing</h4>.*?bleibt bei der alten Adresse.*?</section>~s', $seHelp) === 1);
$seScss = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_forms.scss');
$seCss  = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/assets/css/base.css');
check('SE7 a long card title breaks inside the card and leaves «Bearbeiten» in it — in the SCSS source and the built base.css',
    str_contains($seScss, '.be-form__card-label:has(+ .be-form__card-action) { min-width: 0; overflow-wrap: anywhere; }') && str_contains($seCss, '.be-form__card-label:has(+.be-form__card-action){min-width:0;overflow-wrap:anywhere}'));

echo "\n" . ($fail === 0 ? "PASS — {$pass} checks" : "FAIL — {$fail} of " . ($pass + $fail) . " checks") . "\n";
exit($fail === 0 ? 0 : 1);
