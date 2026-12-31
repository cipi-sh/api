<?php
// Standalone checks for the API classes that do not need the framework:
// minimal stand-ins for the three Laravel pieces they touch.
namespace Illuminate\Http {
    class UploadedFile {
        public function __construct(public string $path, public bool $ok = true) {}
        public function isValid(): bool { return $this->ok; }
        public function getSize(): int { return (int) filesize($this->path); }
        public function getRealPath(): string { return $this->path; }
        public function getErrorMessage(): string { return 'broken'; }
    }
}
namespace Illuminate\Support {
    class Str {
        public static function uuid(): string {
            $b = bin2hex(random_bytes(16));
            return sprintf('%s-%s-4%s-a%s-%s', substr($b, 0, 8), substr($b, 8, 4), substr($b, 13, 3), substr($b, 17, 3), substr($b, 20, 12));
        }
    }
}
// What RunCipiCommand takes from the queue, and the jobs table as far as it asks.
namespace Illuminate\Contracts\Queue { interface ShouldQueue {} }
namespace Illuminate\Bus { trait Queueable {} }
namespace Illuminate\Foundation\Bus { trait Dispatchable {} }
namespace Illuminate\Queue {
    trait InteractsWithQueue {}
    trait SerializesModels {}
    class MaxAttemptsExceededException extends \RuntimeException {}
    class TimeoutExceededException extends MaxAttemptsExceededException {}
}
namespace CipiApi\Models {
    class CipiJob {
        public static array $rows = [];
        public function __construct(public string $status = 'running', public ?string $output = null, public string $type = 'app-deploy', public mixed $params = null, public ?int $exit_code = null) {}
        public static function find(string $id): ?self { return self::$rows[$id] ?? null; }
        public function markCompleted(string $output, int $exitCode): void { $this->status = $exitCode === 0 ? 'completed' : 'failed'; $this->output = $output; $this->exit_code = $exitCode; }
    }
}
namespace Composer {
    // What Composer writes for an installed package, as far as the status service asks.
    class InstalledVersions {
        public static array $pretty = [];
        public static function isInstalled(string $package): bool { return array_key_exists($package, self::$pretty); }
        public static function getPrettyVersion(string $package): ?string { return self::$pretty[$package] ?? null; }
    }
}
namespace {
    $GLOBALS['T'] = sys_get_temp_dir() . '/cipi-api-t-' . getmypid();
    $GLOBALS['CFG'] = ['cipi.db_upload.max_mb' => 1, 'cipi.db_upload.chunk_mb' => 1, 'cipi.db_upload.spool_mb' => 1];
    function storage_path(string $p = ''): string { return $GLOBALS['T'] . '/storage/' . $p; }
    function config(string $k, mixed $d = null): mixed { return $GLOBALS['CFG'][$k] ?? $d; }
    function env(string $k, mixed $d = null): mixed { return $d; }
    $src = ($argv[1] ?? dirname(__DIR__)) . '/src/Services/';
    require dirname($src) . '/Exceptions/AccessCommandsOffException.php';
    foreach (['CipiCliService', 'CipiVersionService', 'CipiValidationService', 'CipiDbUploadService', 'CipiBackupCliService', 'CipiDeployHistoryCliService', 'CipiServerStatusService', 'CipiAppJitService', 'CipiPhpIniService', 'CipiAppDisableFunctionsService', 'CipiFrankenPhpService', 'CipiOutputParser', 'CipiMetricsService', 'CipiNotificationsService', 'CipiIpWhitelistService', 'CipiFirewallService', 'CipiJobAbilities', 'CipiPackageCliService', 'CipiLogReader', 'CipiAppLogsService', 'CipiAppSbomService', 'CipiAuditTrailService', 'CipiServerAuditService', 'CipiAuditFeedService', 'CipiAwsService', 'CipiServerlessService', 'CipiOps', 'CipiOpsInputException', 'CipiOpsNotFoundException', 'CipiOpsRefusedException', 'CipiOpsService', 'CipiNamedAbility', 'CipiDbDumpService'] as $c) {
        require $src . $c . '.php';
    }

    class FakeVersion extends CipiApi\Services\CipiVersionService {
        public function __construct(public ?string $v) {}
        public function installed(): ?string { return $this->v; }
    }
    class FakeStatus extends CipiApi\Services\CipiServerStatusService {
        public ?array $fromCli = null;
        protected function snapshotFromCli(): ?array { return $this->fromCli; }
        protected function snapshotFromHost(): array { return ['system' => ['hostname' => 'host-read'], 'apps' => 0]; }
    }
    class FakeHostPhp extends CipiApi\Services\CipiServerStatusService {
        public array $active = [];
        public function php(): array { return $this->phpInfo(); }
        protected function serviceIsRunning(string $unit): bool { return in_array($unit, $this->active, true); }
        protected function phpPoolCount(string $version): int { return $version === '8.1' ? 2 : 1; }
    }
    class FakeCli extends CipiApi\Services\CipiCliService {
        public array $ran = [];
        public array $texts = [];
        public function runWithText(string $command, string $text): array { $this->texts[] = $text; return $this->run($command); }
        public array $next = ['output' => '', 'exit_code' => 0, 'success' => true];
        public function run(string $command): array {
            if (! $this->commandIsPermitted($command)) { return ['output' => "Command not allowed: {$command}", 'exit_code' => 1, 'success' => false]; }
            $this->ran[] = $command;
            return $this->next;
        }
    }
    $pass = 0; $fail = 0;
    function ok(bool $c, string $m): void { global $pass, $fail; if ($c) { $pass++; echo "  OK: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }
    function thrown(callable $f): ?string { try { $f(); } catch (\Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); } return null; }
    function tmpfile_with(string $data): Illuminate\Http\UploadedFile { $p = tempnam($GLOBALS['T'], 'c'); file_put_contents($p, $data); return new Illuminate\Http\UploadedFile($p); }
    @mkdir($GLOBALS['T'] . '/storage/app', 0700, true);

    echo "--- dump upload\n";
    $up = new CipiApi\Services\CipiDbUploadService(new FakeVersion('5.9.0'));
    ok(str_starts_with((string) thrown(fn () => (new CipiApi\Services\CipiDbUploadService(new FakeVersion('5.8.5')))->requireCore()), 'RuntimeException: Uploading a database dump needs Cipi 5.9.0+'), 'an older core is refused before anything is stored');
    ok(thrown(fn () => (new CipiApi\Services\CipiDbUploadService(new FakeVersion(null)))->requireCore()) !== null, 'an unknown version counts as too old');
    ok(str_contains((string) thrown(fn () => $up->start('dump.zip', 10)), 'Only .sql and .sql.gz'), 'only .sql and .sql.gz');
    ok(str_contains((string) thrown(fn () => $up->start('dump.sql', 0)), 'empty'), 'an empty dump is refused');
    ok(str_contains((string) thrown(fn () => $up->start('dump.sql.gz', 1048577)), 'larger than the limit of 1 MB'), 'over the size limit: refused, and the limit is named');
    $GLOBALS['CFG']['cipi.db_upload.max_mb'] = 3; $GLOBALS['CFG']['cipi.db_upload.spool_mb'] = 4;
    $gz = gzencode(str_repeat("INSERT INTO t VALUES (1);\n", 60000), 1);
    $gz .= random_bytes(max(0, 1500000 - strlen($gz)));   // 1.5 MB that still starts with the gzip magic
    $size = strlen($gz);
    $s = $up->start('../../etc/My Dump (1).SQL.GZ', $size);
    ok(preg_match('/^[0-9a-f-]{36}$/', $s['upload_id']) === 1 && $s['chunks'] === 2 && $s['chunk_size'] === 1048576, 'start: an id, the chunk size and the number of chunks');
    $id = $s['upload_id'];
    ok($up->name($id) === 'My_Dump__1_.SQL.GZ', 'the original name is kept for messages only, sanitised: ' . $up->name($id));
    ok(str_contains((string) thrown(fn () => $up->finalize($id)), 'not complete'), 'restore of an incomplete upload is refused');
    ok(str_starts_with((string) thrown(fn () => $up->append($id, 1, tmpfile_with('x'))), 'LogicException: Chunk 1 is out of order: the next one is 0'), 'a chunk out of order names the one expected');
    $r = $up->append($id, 0, tmpfile_with(substr($gz, 0, 1048576)));
    ok($r['received'] === 1048576 && $r['next'] === 1 && $r['complete'] === false, 'chunk 0 appended');
    ok(str_starts_with((string) thrown(fn () => $up->append($id, 0, tmpfile_with('x'))), 'LogicException'), 'the same chunk twice is refused');
    ok(str_contains((string) thrown(fn () => $up->append($id, 1, tmpfile_with(substr($gz, 1048576) . 'EXTRA'))), 'More data than the size declared'), 'more data than declared is refused');
    ok(str_contains((string) thrown(fn () => $up->append($id, 1, tmpfile_with(str_repeat('a', 1048577)))), 'A chunk must be between'), 'a chunk over the chunk size is refused');
    $r = $up->append($id, 1, tmpfile_with(substr($gz, 1048576)));
    ok($r['complete'] === true && $r['received'] === $size, 'last chunk: complete');
    $path = $up->finalize($id);
    ok($path === $GLOBALS['T'] . '/storage/app/cipi-db-uploads/' . $id . '.sql.gz' && hash_file('sha256', $path) === hash('sha256', $gz), 'finalize: the file is what was sent, under <id>.sql.gz in the API storage');
    ok($up->finalize($id) === $path, 'finalize twice gives the same path');
    ok((fileperms($path) & 0777) === 0600, 'the dump is readable by the API user only');
    ok(str_contains((string) thrown(fn () => $up->start('second.sql', 3000000)), 'Too many uploads'), 'the spool has a limit of its own');
    $up->discard($id);
    ok(! file_exists($path) && glob($up->dir() . '/' . $id . '*') === [], 'discard removes the dump and its record');
    ok(str_starts_with((string) thrown(fn () => $up->finalize($id)), 'OutOfBoundsException'), 'a discarded upload is unknown');
    ok(str_starts_with((string) thrown(fn () => $up->append('../../etc/passwd', 0, tmpfile_with('x'))), 'OutOfBoundsException'), 'an id that is not a UUID is unknown (no path is built from it)');
    $up->discard('../../etc/passwd');
    $s2 = $up->start('plain.sql.gz', 5); $up->append($s2['upload_id'], 0, tmpfile_with('hello'));
    ok(str_contains((string) thrown(fn () => $up->finalize($s2['upload_id'])), 'not gzip-compressed'), 'a .sql.gz that is not gzip is refused');
    $up->discard($s2['upload_id']);
    $s3 = $up->start('zipped.sql', 20); $up->append($s3['upload_id'], 0, tmpfile_with(substr($gz, 0, 20)));
    ok(str_contains((string) thrown(fn () => $up->finalize($s3['upload_id'])), 'upload it as .sql.gz'), 'a gzip named .sql is refused (it would be imported as text)');
    $s4 = $up->start('old.sql', 3); touch($up->dir() . '/' . $s4['upload_id'] . '.part', time() - 90000); touch($up->dir() . '/' . $s4['upload_id'] . '.json', time() - 90000);
    $up->sweep();
    ok(glob($up->dir() . '/' . $s4['upload_id'] . '*') === [], 'what is older than a day is swept');

    echo "--- backup profiles\n";
    $cli = new FakeCli; $bk = new CipiApi\Services\CipiBackupCliService($cli, new FakeVersion('5.9.0'));
    $f = $bk->profileFlags(['scope' => 'db', 'databases' => ['shop', 'shop_*'], 'exclude_databases' => [], 'exclude_tables' => ['*.jobs'], 'every' => '30m', 'destinations' => ['local', 'offsite'], 'keep' => 48, 'encrypt' => true], false);
    ok($f['errors'] === [] && $f['flags'] === ["--scope='db'", "--databases='shop,shop_*'", "--exclude-tables='*.jobs'", "--every='30m'", "--dest='local,offsite'", '--keep=48', '--keep-days=0', '--keep-weeks=0', '--encrypt'], 'create: flags, every value quoted; retention travels whole: ' . implode(' ', $f['flags']));
    $f = $bk->profileFlags(['exclude_databases' => [], 'exclude_tables' => '', 'encrypt' => false], true);
    ok($f['flags'] === ['--exclude-databases=', '--exclude-tables=', '--no-encrypt'], 'edit: an emptied exclusion list is sent empty: ' . implode(' ', $f['flags']));
    $f = $bk->profileFlags(['apps' => []], true);
    ok($f['flags'] === [] && $f['errors'] === [], 'an empty selector is not sent (the CLI would refuse a profile that takes nothing)');
    foreach ([
        'scope' => ['scope' => 'everything'],
        'apps' => ['apps' => ['ok', 'bad name; rm -rf /']],
        'databases' => ['databases' => ['$(id)']],
        'exclude_tables' => ['exclude_tables' => ["x' --dest=evil"]],
        'every' => ['every' => '30 minutes'],
        'cron' => ['cron' => "0 2 * * *\n* * * * * root id"],
        'destinations' => ['destinations' => ['local', 'Bad Dest']],
        'keep' => ['keep' => 0, 'keep_days' => 0],
        'keep_days' => ['keep_days' => '7; id'],
    ] as $field => $in) {
        $f = $bk->profileFlags($in, true);
        ok(isset($f['errors'][$field]) && $f['flags'] === [], "invalid {$field} is an error and builds no flag");
    }
    ok(isset($bk->profileFlags(['every' => '1d', 'cron' => '0 2 * * *'], true)['errors']['every']), 'every and cron together are refused');
    ok($bk->profileFlags(['cron' => '*/15 2-4 * * 1,3'], true)['flags'] === ["--cron='*/15 2-4 * * 1,3'"], 'a five-field cron passes');
    $bk->saveProfile('fast-db', ["--scope='db'"], false);
    $bk->run('fast-db'); $bk->run(null); $bk->toggle('fast-db', false); $bk->remove('fast-db'); $bk->testDestinations('offsite');
    $cli->next = ['output' => '{"profiles":{},"errors":[]}', 'exit_code' => 0, 'success' => true]; $runs = $bk->runs('fast-db');
    $cli->next = ['output' => '{"configured":true,"profiles":[]}', 'exit_code' => 0, 'success' => true]; $st = $bk->status();
    ok($cli->ran === ["backup profile add 'fast-db' --scope='db'", "backup run --detach --profile='fast-db'", 'backup run --detach', "backup profile disable 'fast-db'", "backup profile remove 'fast-db'", "backup destination test 'offsite'", "backup list --json --profile='fast-db'", 'backup status --json'], 'every command the service builds is on the allow-list, and a run is always detached');
    ok($st['configured'] === true && $runs['profiles'] instanceof stdClass, 'status and runs are decoded; an empty profiles map stays an object');
    $cli->next = ['output' => "\e[0;31m[ERROR]\e[0m No such profile: nope", 'exit_code' => 1, 'success' => false];
    ok(thrown(fn () => $bk->toggle('nope', true)) === 'RuntimeException: No such profile: nope', "the CLI's refusal comes back as its message, without colours");
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiBackupCliService(new FakeCli, new FakeVersion('5.8.5')))->status()), 'needs Cipi 5.9.0+'), 'an older core is refused');
    $n = count($cli->ran); $r = $cli->run('backup configure'); $r2 = $cli->run('backup fetch nightly x'); $r3 = $cli->run('backup run --profile=x'); $r4 = $cli->run('backup key show');
    ok(! $r['success'] && ! $r2['success'] && ! $r3['success'] && ! $r4['success'] && count($cli->ran) === $n, 'not on the allow-list: backup configure without flags, fetch, key show without --raw, a run that is not detached');

    echo "--- backup status (1.39.1)\n";
    $cli = new FakeCli; $bk = new CipiApi\Services\CipiBackupCliService($cli, new FakeVersion('5.9.0'));
    $answer = fn (string $output, int $exit = 0) => $cli->next = ['output' => $output, 'exit_code' => $exit, 'success' => $exit === 0];
    $configured = '{"configured": true, "local_dir": "/var/backups/cipi", "destinations": [{"name": "local"}], "profiles": [{"name": "nightly"}]}';
    $answer($configured);
    $st = $bk->status();
    ok($st['configured'] === true && $st['profiles'][0]['name'] === 'nightly' && $st['config_file'] === '/etc/cipi/backup.json' && $st['host'] === gethostname(), 'a configured server: the CLI\'s answer, plus the host and the file it looks for');
    ok(end($cli->ran) === 'backup status --json', 'asked with: cipi backup status --json');
    $answer('{"configured": false, "profiles": [], "destinations": []}');
    $st = $bk->status();
    ok($st['configured'] === false && $st['config_file'] === '/etc/cipi/backup.json' && is_string($st['host']), '"not configured" is passed on only when the CLI says it, with where it looked');
    $answer('{"configured": false, "config_file": "/srv/cipi/backup.json", "host": "from-the-cli"}');
    $st = $bk->status();
    ok($st['config_file'] === '/srv/cipi/backup.json' && $st['host'] === 'from-the-cli', 'a core that says where it looked is believed over the default');
    foreach (['an empty object' => '{}', 'an empty list' => '[]', 'another shape' => '{"profiles": {}, "errors": []}', 'a flag that is not one' => '{"configured": "yes"}', 'a null flag' => '{"configured": null}'] as $what => $out) {
        $answer($out);
        ok(str_starts_with((string) thrown(fn () => $bk->status()), 'RuntimeException: cipi backup status --json answered without a backup status'), "{$what} is refused: no client can read \"not configured\" out of it");
    }
    $answer("sudo: unable to resolve host fra1: Name or service not known\n" . $configured . "\n");
    ok(($bk->status()['configured'] ?? null) === true, 'a line sudo prints before the JSON does not turn the answer into "no JSON"');
    $answer($configured . "\n\033[2m→ shop (default app — cipi use)\033[0m");
    ok(($bk->status()['configured'] ?? null) === true, 'nor does one after it');
    $answer("\n  Backup\n  Not configured — run: cipi backup configure\n");
    $e = (string) thrown(fn () => $bk->status());
    ok(str_contains($e, 'returned no JSON') && str_contains($e, 'it printed "Backup Not configured'), 'text instead of JSON is an error that quotes what was printed: ' . substr($e, 18, 90) . '…');
    $answer('');
    ok(str_contains((string) thrown(fn () => $bk->status()), 'it printed nothing'), 'so is no output at all');
    $answer("sudo: a terminal is required to read the password; either use the -S option to read from standard input or configure an askpass helper\nsudo: a password is required", 1);
    $e = (string) thrown(fn () => $bk->status());
    ok(str_contains($e, 'sudo refused `cipi backup status` for the panel') && str_contains($e, '/etc/sudoers.d/cipi-api') && str_contains($e, 'a terminal is required'), 'sudo refusing the command is said as that, with the file to look at');
    $answer("Sorry, user www-data is not allowed to execute '/usr/local/bin/cipi backup status --json' as root on fra1.", 1);
    ok(str_contains((string) thrown(fn () => $bk->status()), 'sudo refused `cipi backup status`'), 'the same for "not allowed to execute"');
    $answer("sudo-rs: I'm sorry www-data. I'm afraid I can't do that", 1);
    ok(str_contains((string) thrown(fn () => $bk->status()), 'sudo refused `cipi backup status`'), 'and for sudo-rs');
    $answer("sudo: unable to resolve host fra1\n[ERROR] vault: failed to decrypt backup.json", 1);
    ok(thrown(fn () => $bk->status()) === 'RuntimeException: vault: failed to decrypt backup.json', 'a warning from sudo is not a refusal: the CLI\'s own error is the one reported');
    $answer('{"profiles": {"nightly": [{"run": "2026-11-16_020000", "destinations": ["local"]}]}, "errors": []}');
    ok(($bk->runs()['profiles']['nightly'][0]['run'] ?? '') === '2026-11-16_020000', 'the runs are read as before');

    echo "--- status: the API says its own version (1.39.1)\n";
    $statusOf = function (?array $fromCli): array {
        $svc = (new ReflectionClass(FakeStatus::class))->newInstanceWithoutConstructor();
        $svc->fromCli = $fromCli;

        return $svc->snapshot();
    };
    Composer\InstalledVersions::$pretty = ['cipi/api' => 'v1.39.1'];
    $snap = $statusOf(['system' => ['hostname' => 'fra1', 'cipi' => '5.9.0'], 'apps' => 2]);
    ok($snap['system'] === ['hostname' => 'fra1', 'cipi' => '5.9.0', 'api' => '1.39.1'] && $snap['apps'] === 2, 'GET /api/status: system.api next to system.cipi, nothing else touched');
    ok($statusOf(null)['system']['api'] === '1.39.1', 'also when the snapshot is read from the host');
    Composer\InstalledVersions::$pretty = ['cipi/api' => 'dev-main'];
    ok($statusOf(['system' => []])['system']['api'] === 'dev-main', 'a branch build says so');
    Composer\InstalledVersions::$pretty = ['cipi/api' => "1.39.1\n<script>"];
    ok(! array_key_exists('api', $statusOf(['system' => ['cipi' => '5.9.0']])['system']), 'a version that is not one is left out');
    Composer\InstalledVersions::$pretty = [];
    ok($statusOf(['system' => ['cipi' => '5.9.0']])['system'] === ['cipi' => '5.9.0'], 'a package Composer does not know (a path checkout) reports no version rather than a guess');

    echo "--- deploy history\n";
    $cli = new FakeCli; $dh = new CipiApi\Services\CipiDeployHistoryCliService($cli, new FakeVersion('5.9.0'));
    $cli->next = ['output' => '{"app":"shop","count":1,"runs":[{"result":"ok","duration":41}],"log":"/x"}', 'exit_code' => 0, 'success' => true];
    $h = $dh->history('shop', 9999);
    ok($cli->ran === ["deploy --history 'shop' --json --limit=500"] && $h['runs'][0]['duration'] === 41, 'history: the flag goes first (an older core cannot deploy on it), the limit is capped');
    $cli->next = ['output' => '{"apps":{"shop":{"result":"ok"},"blog":null}}', 'exit_code' => 0, 'success' => true];
    $l = $dh->last();
    ok(end($cli->ran) === 'deploy --last --json' && array_key_exists('blog', $l) && $l['blog'] === null, 'last: every app, null for one never deployed');
    $old = new FakeCli; $dho = new CipiApi\Services\CipiDeployHistoryCliService($old, new FakeVersion('5.8.5'));
    ok(str_contains((string) thrown(fn () => $dho->history('shop')), 'needs Cipi 5.9.0+') && str_contains((string) thrown(fn () => $dho->last()), 'needs Cipi 5.9.0+') && $old->ran === [], 'an older core: refused, and nothing is run');
    foreach (["node install '22'", "node default 'system'", 'node upgrade', "node upgrade '24' --restart", "node remove '20'", "db link 'wpblog' 'blog'", "db unlink 'wpblog' --engine='mariadb'", "db create --name='x' --app='blog'", "db list --json", "backup verify --profile='x'"] as $c) {
        if (! $cli->commandIsPermitted($c)) { ok(false, "not permitted: {$c}"); }
    }
    ok(true, 'the Node, link and verify commands the controllers build are on the allow-list');

    echo "--- PHP 8.6 (1.39.2)\n";
    $GLOBALS['CFG']['cipi.php_versions'] = (require dirname($src, 2) . '/config/cipi.php')['php_versions'];
    $php = fn (?string $core) => new CipiApi\Services\CipiValidationService(new FakeVersion($core));
    ok(in_array('8.6', $GLOBALS['CFG']['cipi.php_versions'], true) && $php('5.9.1')->phpVersionError('8.6') === null && $php('5.10.0')->isValidPhpVersion('8.6'), '8.6 is in the list and accepted on Cipi 5.9.1+');
    ok($php('5.9.0')->phpVersionError('8.6') === 'PHP 8.6 needs Cipi 5.9.1+ — this server runs Cipi 5.9.0. Run: cipi self-update', 'on an older core it is refused with the version it needs, before a job is queued');
    ok($php(null)->phpVersionError('8.6') === null, 'a core whose version cannot be read is let through (the CLI has the last word)');
    ok($php('5.8.0')->phpVersionError('8.5') === null && $php('5.8.0')->phpVersionError(null) === null, 'the other versions do not depend on the core');
    ok(str_starts_with((string) $php('5.9.1')->phpVersionError('8.7'), "Invalid PHP version '8.7'. Allowed: 8.3, 8.4, 8.5, 8.6") && $php('5.9.1')->phpVersionError('8.2') !== null, 'a version outside the list is still refused');
    ok(str_contains((string) $php('5.9.0')->phpInstalledError('8.6'), 'needs Cipi 5.9.1+'), 'app create/edit get the same answer before the "not installed" one');
    ok((new FakeCli)->commandIsPermitted("php install '8.6'"), 'php install 8.6 is on the allow-list');

    echo "--- legacy PHP (7.4–8.2) on a server installed before Cipi 4.5.4\n";
    $legacy = (string) $php('5.9.1')->phpVersionError('8.1');
    ok(str_starts_with($legacy, 'PHP 8.1 is a legacy version') && str_contains($legacy, 'Allowed: 8.3, 8.4, 8.5, 8.6'), 'a legacy version is refused as one, with what can be used instead');
    ok(str_starts_with((string) $php('5.9.1')->phpInstalledError('7.4'), 'PHP 7.4 is a legacy version'), 'app create/edit refuse it the same way, installed or not');
    ok(array_intersect(CipiApi\Services\CipiValidationService::PHP_LEGACY, $GLOBALS['CFG']['cipi.php_versions']) === [], 'no legacy version is in the list of the assignable ones');
    $host = (new ReflectionClass(FakeHostPhp::class))->newInstanceWithoutConstructor();
    $host->active = ['php8.5-fpm', 'php8.1-fpm', 'nginx'];
    ok($host->php() === [['version' => '8.1', 'status' => 'running', 'pools' => 2], ['version' => '8.5', 'status' => 'running', 'pools' => 1]], 'GET /api/status read from the host: a running legacy FPM is listed, oldest first');
    $mcp = file_get_contents(dirname($src) . '/Mcp/Tools/AppCreateTool.php');
    ok(! str_contains($mcp, "'8.4')") && ! str_contains($mcp, 'default: 8.4'), 'the MCP AppCreate tool has no PHP of its own: omitted, the server decides');
    $spec = json_decode(file_get_contents(dirname($src, 2) . '/public/api-docs/openapi.json'), true);
    $enums = [$spec['components']['schemas']['AppEditRequest']['properties']['php']['enum'] ?? null];
    array_walk_recursive($spec, function ($v, $k) use (&$seen) { if ($v === '7.4' || $v === '8.2') { $seen = true; } });
    ok($enums === [['8.3', '8.4', '8.5', '8.6']] && empty($seen), 'OpenAPI offers what the API accepts: no legacy version in any enum');

    echo "--- JIT per app, FrankenPHP builds (1.40.0, Cipi 5.10.0)\n";
    $apps = $GLOBALS['T'] . '/apps.json';
    file_put_contents($apps, json_encode(['shop' => ['php' => '8.5', 'octane' => 'frankenphp'], 'blog' => ['php' => '8.5'], 'spa' => ['php' => '8.5', 'runtime' => 'node']]));
    $GLOBALS['CFG']['cipi.apps_json'] = $apps;
    $cli = new FakeCli;
    $jit = new CipiApi\Services\CipiAppJitService($cli, new CipiApi\Services\CipiValidationService(new FakeVersion('5.10.0')), new FakeVersion('5.10.0'));
    ok($jit->command('blog', ['enabled' => true]) === "app jit 'blog' on", 'on, CLI defaults');
    ok($jit->command('blog', ['enabled' => true, 'mode' => 'function', 'buffer' => '256m']) === "app jit 'blog' on --mode='function' --buffer='256M'", 'on with mode and buffer, quoted, the size upper-cased');
    ok($jit->command('blog', ['enabled' => false]) === "app jit 'blog' off", 'off');
    ok($jit->inputError('blog', ['enabled' => true, 'buffer' => '8M']) === 'buffer must be between 16M and 1G' && $jit->inputError('blog', ['enabled' => true, 'buffer' => '2G']) !== null && $jit->inputError('blog', ['enabled' => true, 'buffer' => '1G']) === null, 'buffer: 16M to 1G, the CLI\'s bounds');
    ok($jit->inputError('blog', ['enabled' => false, 'mode' => 'tracing']) !== null, 'mode or buffer with enabled false is refused');
    ok(str_contains((string) $jit->inputError('spa', ['enabled' => true]), 'Node app'), 'a Node app is refused');
    $oldJit = new CipiApi\Services\CipiAppJitService(new FakeCli, new CipiApi\Services\CipiValidationService(new FakeVersion('5.9.1')), new FakeVersion('5.9.1'));
    ok(str_contains((string) $oldJit->inputError('blog', ['enabled' => true]), 'needs Cipi 5.10.0+'), 'an older core is refused before a job is queued');
    $cli->next = ['output' => "sudo: unable to resolve host x\n" . '{"app":"shop","runtime":"octane","php":"8.5.13","enabled":true,"mode":"tracing","buffer":"128M","supported":true,"note":null}', 'exit_code' => 0, 'success' => true];
    $st = $jit->show('shop');
    ok(end($cli->ran) === "app jit 'shop' --json" && $st['runtime'] === 'octane' && $st['php'] === '8.5.13', 'show: cipi app jit <app> --json, a sudo line around the JSON ignored');
    foreach (["app jit 'blog' on --mode='tracing' --buffer='128M'", "app jit 'blog' off", 'frankenphp status --json', "frankenphp upgrade 'shop' --yes", 'frankenphp upgrade --all --yes'] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allow-list: {$c}");
    }
    ok(! (new FakeCli)->commandIsPermitted("frankenphp use 'shop' x --force") && ! (new FakeCli)->commandIsPermitted('frankenphp import /tmp/x'), 'not on the allow-list: frankenphp use, import');
    $fp = new CipiApi\Services\CipiFrankenPhpService($cli, new FakeVersion('5.10.0'));
    ok($fp->upgradeCommand('shop') === "frankenphp upgrade 'shop' --yes" && $fp->upgradeCommand(null) === 'frankenphp upgrade --all --yes', 'upgrade: one app, or --all');
    $cli->next = ['output' => '{"builds":[{"id":"1.13.2-php8.5.13"}],"apps":[{"app":"shop","state":"ok"}],"autoupdate":true}', 'exit_code' => 0, 'success' => true];
    $st = $fp->status();
    ok(end($cli->ran) === 'frankenphp status --json' && $st['apps'][0]['state'] === 'ok' && $st['autoupdate'] === true, 'status: decoded');
    $cli->next = ['output' => 'FrankenPHP — the binary each Octane app runs', 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $fp->status()), 'returned no status'), 'a table instead of JSON is an error');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiFrankenPhpService(new FakeCli, new FakeVersion('5.9.1')))->upgradeCommand(null)), 'needs Cipi 5.10.0+'), 'FrankenPHP on an older core: refused');
    $abil = file_get_contents(dirname($src) . '/Services/CipiJobAbilities.php');
    ok(str_contains($abil, "'app-jit' => 'apps-edit'") && str_contains($abil, "'frankenphp-upgrade' => 'php-manage'"), 'job types have their ability');
    $parser = (new ReflectionClass(CipiApi\Services\CipiOutputParser::class))->newInstanceWithoutConstructor();
    $pj = new ReflectionMethod($parser, 'parseAppJit');
    ok($pj->invoke($parser, "✓ JIT on for 'blog' (mode=tracing, buffer=128M)") === ['app' => 'blog', 'enabled' => true, 'mode' => 'tracing', 'buffer' => '128M'] && $pj->invoke($parser, "✓ JIT off for 'blog'") === ['app' => 'blog', 'enabled' => false], 'job result: JIT on / off parsed');
    $pu = new ReflectionMethod($parser, 'parseFrankenPhpUpgrade');
    $r = $pu->invoke($parser, "✓ 'shop' runs FrankenPHP 1.13.2 on PHP 8.5.13\n[INFO] 'api' is up to date (1.14.0-php8.6.0)\n[INFO] FrankenPHP 1.14.0 is out and carries PHP 8.6.0; 'shop' is on PHP 8.5, so Cipi keeps it");
    ok($r['apps']['shop']['result'] === 'upgraded' && $r['apps']['api']['result'] === 'up-to-date' && $r['apps']['shop']['available_on_other_php']['php'] === '8.6.0' && $r['rolled_back'] === [], 'job result: per app, upgraded / up to date / a release on another PHP');
    $spec = json_decode(file_get_contents(dirname($src, 2) . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/apps/{name}/jit']['get'], $spec['paths']['/apps/{name}/jit']['put'], $spec['paths']['/frankenphp']['get'], $spec['paths']['/frankenphp/upgrade']['post']), 'OpenAPI documents the four routes');
    $routes = file_get_contents(dirname($src, 2) . '/routes/api.php');
    ok(str_contains($routes, "Route::put('/apps/{name}/jit', [AppJitController::class, 'update'])->middleware('ability:apps-edit')") && str_contains($routes, "Route::post('/frankenphp/upgrade', [FrankenPhpController::class, 'upgrade'])->middleware('ability:php-manage')"), 'routes and their abilities');

    echo "--- Metrics & health history (1.41.0, Cipi 5.11.0)\n";
    $cli = new FakeCli;
    $met = new CipiApi\Services\CipiMetricsService($cli, new FakeVersion('5.11.0'));
    ok($met->seriesCommand([]) === 'metrics show --json', 'series: host, CLI defaults');
    ok($met->seriesCommand(['app' => 'shop', 'metrics' => 'cpu,http_5xx', 'range' => '7d']) === "metrics show --app='shop' --metrics='cpu,http_5xx' --range='7d' --json", 'series: app, metrics, range — quoted');
    ok($met->seriesCommand(['metrics' => 'cpu,mem_mb', 'from' => 1795000000, 'to' => 1795086400]) === "metrics show --metrics='cpu' --from=1795000000 --to=1795086400 --json", 'series: an app metric is dropped for the host; from/to as integers');
    ok(str_starts_with((string) $met->seriesError(['metrics' => 'cpu,nope']), 'Unknown metric(s): nope'), 'series: an unknown metric is named');
    ok($met->seriesError(['to' => 1795000000]) === 'to needs from' && $met->seriesError(['from' => 1795000010, 'to' => 1795000000]) === 'to must be after from', 'series: from/to checked');
    ok(preg_match(CipiApi\Services\CipiMetricsService::RANGE_PATTERN, '30d') === 1 && preg_match(CipiApi\Services\CipiMetricsService::RANGE_PATTERN, "7d'; rm") === 0 && preg_match(CipiApi\Services\CipiMetricsService::RANGE_PATTERN, '0d') === 0, 'range pattern: 30d yes, 0d and anything else no');
    ok($met->settingsCommands(['enabled' => true, 'probe' => false, 'raw_days' => 3, 'rollup_days' => 60, 'resolution_minutes' => 30, 'events_days' => 120]) === ['metrics enable', 'metrics probe off', 'metrics retention --raw=3d --rollup=60d --events=120d --resolution=30m'], 'settings: one command per concern, retention in one');
    ok($met->settingsError([]) !== null && $met->settingsError(['raw_days' => 10, 'rollup_days' => 5]) === 'rollup_days cannot be shorter than raw_days', 'settings: nothing to change, rollup shorter than raw');
    ok($met->heartbeatCommand('https://hc-ping.com/abc', 5) === "metrics heartbeat set 'https://hc-ping.com/abc' --every=5", 'heartbeat: URL quoted');
    $hbRe = substr(CipiApi\Services\CipiMetricsService::HEARTBEAT_RULES['url'][3], 6);
    ok(preg_match($hbRe, 'https://hc-ping.com/abc-123') === 1 && preg_match($hbRe, 'https://x.test/a b') === 0 && preg_match($hbRe, 'ftp://x.test/') === 0, 'heartbeat: https URL yes, a space or another scheme no');
    $cli->next = ['output' => "sudo: x\n" . '{"ts":1,"host":{"values":{"cpu":3}},"apps":[],"events":[]}', 'exit_code' => 0, 'success' => true];
    $o = $met->overview();
    ok(end($cli->ran) === 'metrics overview --json' && $o['host']['values']['cpu'] === 3, 'overview: decoded past a sudo line');
    $cli->next = ['output' => "\033[0;31m[ERROR]\033[0m sqlite3 is not installed — apt-get install -y sqlite3", 'exit_code' => 1, 'success' => false];
    ok(str_contains((string) thrown(fn () => $met->status()), 'sqlite3 is not installed'), 'the CLI\'s [ERROR] line is the message');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiMetricsService(new FakeCli, new FakeVersion('5.10.0')))->overview()), 'needs Cipi 5.11.0+'), 'an older core is refused');
    $cli->next = ['output' => '{"range":2592000,"apps":[{"app":"shop","uptime":99.9}]}', 'exit_code' => 0, 'success' => true];
    $met->uptime(null, '30d');
    ok(end($cli->ran) === "metrics uptime --range='30d' --json", 'uptime: all apps');
    $met->uptime('shop', null);
    ok(end($cli->ran) === "metrics uptime 'shop' --json", 'uptime: one app');
    $cli->next = ['output' => '{"from":1,"to":2,"events":[]}', 'exit_code' => 0, 'success' => true];
    $met->events(['app' => 'shop', 'source' => 'deploy', 'range' => '7d', 'limit' => 20]);
    ok(end($cli->ran) === "metrics events --app='shop' --source='deploy' --range='7d' --limit=20 --json", 'events: filters');
    foreach (['metrics overview --json', "metrics show --app='shop' --json", 'metrics uptime --json', 'metrics events --json', 'metrics status --json', 'metrics retention --raw=7d', 'metrics probe on', 'metrics enable', 'metrics disable', "metrics heartbeat set 'https://x' --every=1", 'metrics heartbeat off', "basicauth agent 'shop' status"] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allow-list: {$c}");
    }
    ok(! (new FakeCli)->commandIsPermitted('metrics openmetrics on --allow=1.2.3.4') && ! (new FakeCli)->commandIsPermitted('metrics reset --yes') && ! (new FakeCli)->commandIsPermitted('metrics prune'), 'not on the allow-list: openmetrics, reset, prune');
    ok(CipiApi\Services\CipiMetricsService::parseAgentStatus('cipi/agent routes (/cipi/): public — the agent checks its own tokens') === ['mode' => 'public', 'public' => true, 'prefix' => '/cipi/'], 'basicauth agent: public, with its prefix');
    ok(CipiApi\Services\CipiMetricsService::parseAgentStatus('cipi/agent routes: behind basic auth (cipi basicauth agent shop public to change)')['mode'] === 'protected', 'basicauth agent: protected');
    ok(CipiApi\Services\CipiMetricsService::parseAgentStatus('cipi/agent routes: nothing left out (basic auth off, or no cipi/agent in the live release)') === ['mode' => 'public', 'public' => false, 'prefix' => null], 'basicauth agent: nothing left out');
    $cfg = file_get_contents(dirname($src, 2) . '/config/cipi.php');
    ok(str_contains($cfg, "'metrics-view'") && str_contains($cfg, "'metrics-manage'"), 'abilities metrics-view and metrics-manage');
    $routes = file_get_contents(dirname($src, 2) . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/metrics', [MetricsController::class, 'overview'])->middleware('ability:metrics-view')") && str_contains($routes, "Route::put('/metrics/settings', [MetricsController::class, 'updateSettings'])->middleware('ability:metrics-manage')") && str_contains($routes, "Route::get('/apps/{name}/metrics', [MetricsController::class, 'appSeries'])->middleware('ability:metrics-view')"), 'metrics routes and their abilities');
    $spec = json_decode(file_get_contents(dirname($src, 2) . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/metrics']['get'], $spec['paths']['/metrics/series']['get'], $spec['paths']['/metrics/uptime']['get'], $spec['paths']['/metrics/events']['get'], $spec['paths']['/metrics/settings']['put'], $spec['paths']['/metrics/heartbeat']['put'], $spec['paths']['/apps/{name}/metrics']['get'], $spec['paths']['/apps/{name}/basicauth/agent']['put']), 'OpenAPI documents the metrics and basicauth agent routes');
    $mcp = file_get_contents(dirname($src, 2) . '/src/Mcp/Servers/CipiServer.php');
    ok(substr_count($mcp, 'Metrics') >= 12, 'six MCP tools registered');

    echo "--- Notifications (1.42.0, Cipi 5.12.0)\n";
    class ScriptCli extends FakeCli {
        public array $by = [];
        public array $inputs = [];
        public function runWithInput(string $command, string $input): array { $this->inputs[] = $input; return $this->run($command); }
        public function run(string $command): array {
            if (! $this->commandIsPermitted($command)) { return ['output' => "Command not allowed: {$command}", 'exit_code' => 1, 'success' => false]; }
            $this->ran[] = $command;
            foreach ($this->by as $prefix => $r) { if (str_starts_with($command, $prefix)) { return $r; } }
            return ['output' => '✓ done', 'exit_code' => 0, 'success' => true];
        }
    }
    $st = ['output' => "sudo: x\n" . json_encode(['channels' => [['id' => 'smtp', 'type' => 'smtp', 'enabled' => true, 'host' => 'smtp.test'], ['id' => 'ops', 'type' => 'slack', 'enabled' => true, 'url' => 'https://hooks.slack.com/services/***'], ['id' => 'oncall', 'type' => 'telegram', 'enabled' => false, 'token_set' => true, 'chat_id' => '-1']], 'triggers' => ['enabled' => 107, 'total' => 109], 'types' => CipiApi\Services\CipiNotificationsService::TYPES]), 'exit_code' => 0, 'success' => true];
    $cli = new ScriptCli; $cli->by = ['notification status --json' => $st];
    $nt = new CipiApi\Services\CipiNotificationsService($cli, new FakeVersion('5.12.0'));
    ok(count($nt->status()['channels']) === 3 && $nt->channel('oncall')['type'] === 'telegram' && $nt->channel('ghost') === null, 'status decoded past a sudo line; channel() finds one by id');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiNotificationsService(new ScriptCli, new FakeVersion('5.11.2')))->status()), 'needs Cipi 5.12.0+'), 'an older core is refused');
    $E = fn (array $i, ?array $c = null) => $nt->channelError($i, $c);
    ok($E(['type' => 'slack', 'id' => 'ops', 'url' => 'https://hooks.slack.com/services/x']) === null, 'add slack: valid');
    ok(str_starts_with((string) $E(['type' => 'slack', 'url' => 'https://x']), 'id is required'), 'add: id required (not for smtp)');
    ok($E(['type' => 'smtp', 'host' => 'h', 'user' => 'u', 'password' => 'p', 'from' => 'a@x.it', 'to' => 'b@x.it']) === null, 'add smtp: no id needed');
    ok(str_starts_with((string) $E(['type' => 'telegram', 'id' => 't', 'token' => '1:a']), 'Required for telegram: chat_id'), 'add: the missing fields are named');
    ok(str_starts_with((string) $E(['type' => 'slack', 'id' => 'a', 'url' => 'https://x', 'token' => 'x']), 'Not a field of a slack channel: token'), 'a field of another type is refused');
    ok(str_contains((string) $E(['type' => 'slack', 'id' => 'a', 'url' => 'http://x']), 'https://'), 'slack: http:// refused');
    ok($E(['type' => 'webhook', 'id' => 'a', 'url' => 'http://intra.test/in']) === null, 'webhook: http:// allowed');
    ok(str_contains((string) $E(['type' => 'resend', 'id' => 'm', 'api_key' => 're_x', 'from' => 'a@x.it', 'to' => 'nope']), 'email'), 'resend: a recipient that is not an address');
    ok($E(['chat_id' => '-2'], ['id' => 'oncall', 'type' => 'telegram']) === null, 'update: only the fields that change, no secret needed');
    ok(str_contains((string) $E(['type' => 'slack'], ['id' => 'oncall', 'type' => 'telegram']), 'remove it and add'), 'update: the type cannot change');
    ok(str_contains((string) $E(['type' => 'slack', 'id' => 'smtp', 'url' => 'https://x']), "'smtp' is the id"), "the id smtp is the SMTP channel's");
    ok($nt->addCommand(['type' => 'telegram', 'id' => 'oncall', 'token' => "1:AB'C", 'chat_id' => '-100']) === "notification add telegram oncall --token='1:AB'\\''C' --chat-id='-100'", 'add: flags with dashes, values quoted');
    ok($nt->addCommand(['type' => 'smtp', 'host' => 'smtp.test', 'port' => 587, 'user' => 'u', 'password' => 'p w', 'from' => 'a@x.it', 'to' => 'b@x.it', 'tls' => false, 'enabled' => true]) === "notification add smtp --host='smtp.test' --port=587 --user='u' --password='p w' --from='a@x.it' --to='b@x.it' --tls=off --enabled=on --no-test", 'add smtp: no id, tls on/off, never the CLI\'s own test');
    ok($nt->updateCommand('mail', 'resend', ['to' => 'a@x.it,b@x.it', 'api_key' => '']) === "notification update mail --to='a@x.it,b@x.it'", 'update: an empty secret is left out (kept)');
    ok($nt->updateCommand('siem', 'webhook', ['clear_secret' => true]) === 'notification update siem --clear-secret', 'update webhook: --clear-secret');
    $cli->ran = [];
    $r = $nt->add(['type' => 'slack', 'id' => 'ops2', 'url' => 'https://hooks.slack.com/services/x', 'enabled' => false]);
    ok($cli->ran[0] === "notification add slack ops2 --url='https://hooks.slack.com/services/x'" && $cli->ran[1] === 'notification disable ops2' && $r['test'] === null, 'add disabled: add, then disable');
    $cli->ran = [];
    $cli->by = ['notification test' => ['output' => "→ Sending test alert to 'ops'...\n\033[0;31m[ERROR]\033[0m Test to 'ops' failed — the service refused the request or did not answer in time", 'exit_code' => 1, 'success' => false], 'notification status --json' => $st];
    $r = $nt->update('ops', 'slack', ['url' => 'https://hooks.slack.com/services/y', 'enabled' => true, 'test' => true]);
    ok($cli->ran[0] === "notification update ops --url='https://hooks.slack.com/services/y'" && $cli->ran[1] === 'notification enable ops' && in_array('notification test ops', $cli->ran, true), 'update: change, enable, test');
    ok($r['test']['ok'] === false && str_starts_with($r['test']['message'], "Test to 'ops' failed"), 'a refused test: ok false, the CLI\'s reason');
    $cli->by['notification test'] = ['output' => "→ Sending...\n✓ Test sent to 'ops' — check the channel", 'exit_code' => 0, 'success' => true];
    ok($nt->test('ops') === ['ok' => true, 'message' => "Test sent to 'ops' — check the channel"], 'a test sent: ok true');
    $cli->ran = []; $nt->remove('smtp');
    ok($cli->ran === ['notification remove smtp --force'], 'remove smtp: --force (no prompt)');
    ok($nt->triggersCommands(['triggers' => ['deploy_success' => false, 'ssh_login' => false, 'deploy_fail' => true], 'off' => ['sudo']]) === ['notification triggers set --on=deploy_fail --off=sudo,deploy_success,ssh_login'], 'triggers: one set, on and off');
    ok($nt->triggersCommands(['all' => false, 'on' => ['deploy_fail']]) === ['notification triggers disable-all', 'notification triggers set --on=deploy_fail'], 'triggers: all off, then the exceptions');
    ok($nt->triggersError([]) !== null && str_contains((string) $nt->triggersError(['triggers' => ['x; rm' => true]]), 'Not a trigger'), 'triggers: nothing to change, a bad name');
    foreach (['notification status --json', 'notification triggers --json', 'notification triggers set --on=a', 'notification triggers reset', 'notification add slack x --url=y', 'notification update x --url=y', 'notification remove x', 'notification test all', 'notification enable x', 'notification disable x'] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allow-list: {$c}");
    }
    $cfg = file_get_contents(dirname($src, 2) . '/config/cipi.php');
    ok(str_contains($cfg, "'notifications-view'") && str_contains($cfg, "'notifications-manage'"), 'abilities notifications-view and notifications-manage');
    $routes = file_get_contents(dirname($src, 2) . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/notifications', [NotificationController::class, 'show'])->middleware('ability:notifications-view,smtp-view')") && str_contains($routes, "Route::put('/notifications/channels/{id}', [NotificationController::class, 'update'])->middleware('ability:notifications-manage,smtp-manage')") && str_contains($routes, "Route::put('/notifications/triggers', [NotificationController::class, 'updateTriggers'])->middleware('ability:notifications-manage,smtp-manage')"), 'notification routes: new abilities, or the smtp ones');
    $spec = json_decode(file_get_contents(dirname($src, 2) . '/public/api-docs/openapi.json'), true);
    ok(version_compare($spec['info']['version'], '1.42.0', '>=') && isset($spec['paths']['/notifications']['get'], $spec['paths']['/notifications/channels']['post'], $spec['paths']['/notifications/channels/{id}']['put'], $spec['paths']['/notifications/channels/{id}/test']['post'], $spec['paths']['/notifications/triggers']['put']), 'OpenAPI >= 1.42.0: the notification routes');
    $mcp = file_get_contents(dirname($src, 2) . '/src/Mcp/Servers/CipiServer.php');
    ok(substr_count($mcp, 'Notification') >= 10, 'five notification MCP tools registered');

    echo "--- 1.43.0 (Cipi 5.13.0)\n";
    foreach (['CipiBasicAuthCliService', 'CipiDatabaseEnginesCliService', 'EnvRawUnsupportedException', 'CipiAppEnvService'] as $c) {
        require_once $src . $c . '.php';
    }
    $parser = new CipiApi\Services\CipiOutputParser;
    // A CLI that answers each command from a script, in order.
    $scripted = new class extends FakeCli {
        public array $answers = [];
        public function run(string $command): array {
            if (! $this->commandIsPermitted($command)) { return ['output' => "Command not allowed: {$command}", 'exit_code' => 1, 'success' => false]; }
            $this->ran[] = $command;
            return array_shift($this->answers) ?? ['output' => '', 'exit_code' => 0, 'success' => true];
        }
    };
    $ansi = "\e[1mBasic auth — shop\e[0m\n━━━━━━━━━━━━━━━━\n  Status     \e[2mdisabled\e[0m\n";
    $c = clone $scripted; $c->answers = [['output' => '{"app":"shop","enabled":true,"users":["admin","ops"],"agent":{"mode":"public","public_prefix":"/cipi/"}}', 'exit_code' => 0, 'success' => true]];
    $st = (new CipiApi\Services\CipiBasicAuthCliService($c, $parser))->status('shop');
    ok($c->ran === ["basicauth status 'shop' --json"] && $st['enabled'] === true && $st['users'] === ['admin', 'ops'] && $st['agent'] === ['mode' => 'public', 'public_prefix' => '/cipi/'], 'basic auth status: --json, users and agent');
    $c = clone $scripted; $c->answers = [['output' => $ansi, 'exit_code' => 1, 'success' => false]];
    $st = null; $err = thrown(function () use ($c, $parser, &$st) { $st = (new CipiApi\Services\CipiBasicAuthCliService($c, $parser))->status('shop'); });
    ok($err === null && $st['enabled'] === false && count($c->ran) === 1, 'Cipi 5.11–5.12 (status printed, then exit 1): read as disabled, no raw output thrown at the panel');
    $c = clone $scripted; $c->answers = [['output' => "Unknown flag", 'exit_code' => 1, 'success' => false], ['output' => "  Status     enabled\n  Users      admin\n", 'exit_code' => 0, 'success' => true]];
    $st = (new CipiApi\Services\CipiBasicAuthCliService($c, $parser))->status('shop');
    ok(count($c->ran) === 2 && $st['enabled'] === true && $st['users'] === ['admin'], 'a core that refuses --json is asked again in text');
    $c = clone $scripted; $c->answers = [['output' => "\e[31m✗\e[0m App 'x' not found", 'exit_code' => 1, 'success' => false], ['output' => "\e[31m✗\e[0m App 'x' not found", 'exit_code' => 1, 'success' => false]];
    $err = (string) thrown(fn () => (new CipiApi\Services\CipiBasicAuthCliService($c, $parser))->status('x'));
    ok(str_contains($err, "App 'x' not found") && ! str_contains($err, "\e["), 'an error comes back without colour codes: ' . $err);
    $c = clone $scripted; $c->answers = [['output' => "\e[32m✓\e[0m User 'admin' added\n\e[32m✓\e[0m Basic auth enabled\n", 'exit_code' => 1, 'success' => false]];
    $en = (new CipiApi\Services\CipiBasicAuthCliService($c, $parser))->enable('shop', 'admin');
    ok($en['enabled'] === true && str_contains($en['notice'] ?? '', 'set the password again'), 'enable on Cipi 5.11–5.12 (enabled, then exit 1): enabled, with a notice');

    $c = clone $scripted; $c->answers = [['output' => '{"default":"mariadb","engines":[{"engine":"mariadb","status":"installed","port":3306,"default":true,"server":"mysql","label":"MySQL"},{"engine":"pgsql","status":"not_installed","port":5432,"default":false,"server":"pgsql","label":"PostgreSQL"}]}', 'exit_code' => 0, 'success' => true]];
    $en = (new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser, new FakeVersion('5.13.0')))->list();
    ok($c->ran === ['db engines --json'] && $en['engines'][0]['server'] === 'mysql' && $en['engines'][0]['label'] === 'MySQL' && $en['engines'][0]['engine'] === 'mariadb', 'engines: --json on 5.13.0, server mysql on the engine mariadb');
    $table = "\n\e[1mDatabase engines\e[0m\n  \e[1mENGINE       STATUS         PORT     DEFAULT\e[0m\n  mariadb      installed      3306     *\n  pgsql        not_installed  5432     \n\n  Install:  cipi db install pgsql\n  Default:  cipi db default <engine>\n  Port 3306 runs MySQL (engine id: mariadb). Back to MariaDB: cipi db switch mariadb\n";
    $c = clone $scripted; $c->answers = [['output' => $table, 'exit_code' => 0, 'success' => true]];
    $en = (new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser, new FakeVersion('5.12.0')))->list();
    ok($c->ran === ['db engines'] && count($en['engines']) === 2 && $en['engines'][0]['server'] === 'mysql' && $en['engines'][1]['label'] === 'PostgreSQL' && $en['default'] === 'mariadb', 'engines: the table on an older core (no --json the sudoers would refuse); the MySQL line read');
    $c = clone $scripted; $c->answers = [['output' => str_replace('Port 3306 runs MySQL', 'MySQL instead of MariaDB', $table), 'exit_code' => 0, 'success' => true]];
    $en = (new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser))->list();
    ok($en['engines'][0]['server'] === 'mariadb' && $en['engines'][0]['label'] === 'MariaDB', 'engines: MariaDB when the table does not say MySQL');

    $vtmp = $GLOBALS['T'] . '/apps.json'; file_put_contents($vtmp, json_encode(['shop' => ['php' => '8.4'], 'site' => ['custom' => true]]));
    $val = new class($vtmp) extends CipiApi\Services\CipiValidationService {
        public function __construct(public string $f) {}
        public function appExists(string $name): bool { return array_key_exists($name, json_decode(file_get_contents($this->f), true)); }
        public function isCustomApp(string $name): bool { return (json_decode(file_get_contents($this->f), true)[$name]['custom'] ?? false) === true; }
    };
    $c = clone $scripted; $c->answers = [['output' => '{"DB_HOST":"127.0.0.1","APP_NAME":"Shop","NEW":"x"}', 'exit_code' => 0, 'success' => true]];
    $env = new CipiApi\Services\CipiAppEnvService($c, $val, new FakeVersion('5.13.0'));
    $r = $env->update('shop', ['NEW' => 'x'], [], ['DB_HOST', 'APP_NAME', 'NEW']);
    ok($c->ran === ["app env 'shop' --set='NEW=x' --order='DB_HOST,APP_NAME,NEW' --json"] && array_keys($r['vars']) === ['DB_HOST', 'APP_NAME', 'NEW'], 'env: set, then --order, vars back in the file order');
    ok(str_contains((string) thrown(fn () => $env->update('shop', [], [], ['A', 'A'])), 'twice'), 'env order: a key twice is refused before the CLI');
    ok(str_contains((string) thrown(fn () => $env->update('shop', [], [], ['A; rm'])), 'Invalid env key'), 'env order: an invalid key is refused');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiAppEnvService(clone $scripted, $val, new FakeVersion('5.12.0')))->update('shop', [], [], ['A'])), 'needs Cipi 5.13.0'), 'env order on an older core: refused, not sent');
    ok(str_contains((string) thrown(fn () => $env->update('shop')), 'set, unset or order'), 'env: nothing to do is refused');
    // The .env as text (Cipi 5.19.2): read and written as it is.
    $file = "APP_NAME=Shop\n\n# Mail\nMAIL_MAILER=ses      # aligned\nMAIL_FROM_NAME=\"\${APP_NAME}\"   \n";
    $c = clone $scripted; $c->answers = [['output' => json_encode(['app' => 'shop', 'text' => $file], JSON_PRETTY_PRINT), 'exit_code' => 0, 'success' => true]];
    $r = (new CipiApi\Services\CipiAppEnvService($c, $val, new FakeVersion('5.19.2')))->raw('shop');
    ok($c->ran === ["app env 'shop' --raw --json"] && $r === ['app' => 'shop', 'text' => $file], 'env raw: --raw --json, the text byte for byte (comments, blank lines, blanks)');
    $c = clone $scripted; $c->answers = [['output' => json_encode(['app' => 'shop', 'text' => $file]), 'exit_code' => 0, 'success' => true]];
    $r = (new CipiApi\Services\CipiAppEnvService($c, $val, new FakeVersion('5.19.2')))->replaceRaw('shop', $file);
    ok($c->ran === ["app env 'shop' --stdin --json"] && $c->texts === [$file] && $r['text'] === $file, 'env raw write: the text on standard input as it is — not on the command line — and the file back');
    foreach ([['', 'empty'], [str_repeat('a', 65537), 'too long'], ["A=1\0B=2", 'NUL']] as [$bad, $why]) {
        $c = clone $scripted;
        ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiAppEnvService($c, $val, new FakeVersion('5.19.2')))->replaceRaw('shop', $bad)), $why) && $c->ran === [], "env raw write: {$why} refused before the CLI");
    }
    ok(str_starts_with((string) thrown(fn () => (new CipiApi\Services\CipiAppEnvService(clone $scripted, $val, new FakeVersion('5.19.1')))->raw('shop')), 'CipiApi\Services\EnvRawUnsupportedException'), 'env raw on an older core: refused (501), not sent');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiAppEnvService(clone $scripted, $val, new FakeVersion('5.19.2')))->raw('site')), 'custom app'), 'env raw: a custom app has no .env');
    $cliSrc2 = file_get_contents($src . 'CipiCliService.php');
    ok(preg_match('/function runWithText\(string \$command, string \$text\): array\s*\{.*?fwrite\(\$pipes\[0\], \$text\);/s', $cliSrc2) === 1, 'runWithText: the text as it is (runWithInput takes one line)');
    $ctl = file_get_contents(dirname($src) . '/Http/Controllers/EnvController.php');
    ok(str_contains($ctl, '$request->getContent()') && str_contains($ctl, 'EnvRawUnsupportedException') && str_contains($ctl, '501'), 'PUT …/env/raw reads the body itself (no TrimStrings), 501 on an older core');
    $routes = file_get_contents(dirname($src, 2) . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/apps/{name}/env/raw'") && str_contains($routes, "Route::put('/apps/{name}/env/raw'") && substr_count($routes, "env/raw', [EnvController::class") === 2 && substr_count($routes, "'updateRaw'])->middleware('ability:apps-env')") === 1, 'routes: GET|PUT /apps/{name}/env/raw under apps-env');
    $spec = json_decode(file_get_contents(dirname($src, 2) . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/apps/{name}/env/raw']['get'], $spec['paths']['/apps/{name}/env/raw']['put'], $spec['components']['schemas']['AppEnvRawResponse']), 'OpenAPI: /apps/{name}/env/raw');
    $c = clone $scripted; $c->answers = [['output' => "\e[31m✗\e[0m Order not applied: the order leaves out APP_KEY", 'exit_code' => 1, 'success' => false]];
    $err = (string) thrown(fn () => (new CipiApi\Services\CipiAppEnvService($c, $val, new FakeVersion('5.13.0')))->update('shop', [], [], ['APP_NAME']));
    ok(str_starts_with($err, 'InvalidArgumentException: ✗ Order not applied: the order leaves out APP_KEY'), "the core's refusal of an order: 422, without colours");

    $bk13 = new CipiApi\Services\CipiBackupCliService(new FakeCli, new FakeVersion('5.13.0'));
    $f = $bk13->profileFlags(['exclude_paths' => ['storage/app/uploads', 'shop:*.mp4', 'my files/a[1]']], true);
    ok($f['errors'] === [] && $f['flags'] === ["--exclude-paths='storage/app/uploads,shop:*.mp4,my files/a[1]'"], 'exclude_paths: one quoted flag: ' . implode(' ', $f['flags']));
    ok($bk13->profileFlags(['exclude_paths' => []], true)['flags'] === ['--exclude-paths='], 'exclude_paths: an empty list on edit clears it');
    foreach (['/var/www', 'shared', '*', 'shop:htdocs', "a'; rm -rf /", "x\ny"] as $bad) {
        ok(isset($bk13->profileFlags(['exclude_paths' => [$bad]], true)['errors']['exclude_paths']), 'exclude_paths refused: ' . json_encode($bad));
    }
    ok(str_contains((string) ($bk->profileFlags(['exclude_paths' => ['storage/app/uploads']], true)['errors']['exclude_paths'] ?? ''), 'needs Cipi 5.13.0'), 'exclude_paths on an older core: refused (it would ignore the flag)');
    ok($bk->profileFlags(['exclude_paths' => []], true) === ['flags' => [], 'errors' => []] || ($bk->profileFlags(['exclude_paths' => []], true)['flags'] ?? null) === [], 'exclude_paths: an empty list on an older core passes no flag');

    // Cipi 6: the buckets of Cipi Storage in a profile — a scope of their own, and a list kept with the rest.
    $bk6 = new CipiApi\Services\CipiBackupCliService(new FakeCli, new FakeVersion('6.0.0'));
    $f = $bk6->profileFlags(['scope' => 'storage', 'buckets' => ['media', 'docs-*']], false);
    ok($f['errors'] === [] && $f['flags'] === ["--scope='storage'", "--buckets='media,docs-*'"], 'scope storage and its buckets: ' . implode(' ', $f['flags']));
    ok($bk6->profileFlags(['buckets' => ['*']], true)['flags'] === ["--buckets='*'"] && $bk6->profileFlags(['buckets' => []], true)['flags'] === ['--buckets='] && $bk6->profileFlags(['buckets' => []], false)['flags'] === [],
        'buckets: * for every one; an empty list clears it on edit, and passes nothing on a new profile');
    foreach (['Media', 'a b', 'media,docs', "x'; id", '../x', str_repeat('a', 64)] as $bad) {
        ok(isset($bk6->profileFlags(['buckets' => [$bad]], true)['errors']['buckets']), 'buckets refused: ' . json_encode($bad));
    }
    ok(str_contains((string) ($bk13->profileFlags(['scope' => 'storage'], false)['errors']['scope'] ?? ''), 'needs Cipi 6.0.0') && str_contains((string) ($bk13->profileFlags(['buckets' => ['media']], true)['errors']['buckets'] ?? ''), 'needs Cipi 6.0.0')
        && $bk13->profileFlags(['buckets' => []], true)['flags'] === [], 'scope storage and buckets on an older core: refused (no buckets there); an empty list passes nothing');
    ok(str_contains((string) file_get_contents(dirname(__DIR__) . '/src/Http/Controllers/BackupController.php'), "'exclude_paths', 'buckets',"), 'the controller takes buckets with the other fields of a profile');

    ok($parser->parse('app-deploy-unlock', "\e[32m✓\e[0m Deploy unlocked — run: cipi deploy shop\n\e[32m✓\e[0m Automatic deploys resumed — commit 0ff6512a9c1e deploys again on the next push or webhook\n") === ['unlocked' => true, 'resumed' => true, 'resumed_commit' => '0ff6512a9c1e'], 'unlock: lock removed and commit resumed');
    ok($parser->parse('app-deploy-unlock', "✓ Automatic deploys resumed\n") === ['unlocked' => false, 'resumed' => true], 'unlock: only a paused commit');
    $spec = json_decode(file_get_contents(dirname($src, 2) . '/public/api-docs/openapi.json'), true);
    $sc = $spec['components']['schemas'];
    ok(version_compare($spec['info']['version'], '1.43.0', '>=') && isset($sc['AppEnvUpdateRequest']['properties']['order'], $sc['BackupProfileRequest']['properties']['exclude_paths'], $sc['BackupProfileCreateRequest']['properties']['exclude_paths'], $sc['DbEnginesResponse']['properties']['data']['properties']['engines']['items']['properties']['server'], $sc['DeployStatusResponse']['properties']['data']['properties']['paused_commit'], $sc['BasicAuthStatusResponse']['properties']['data']['properties']['agent'], $sc['JobResultAppDeployUnlock']['properties']['resumed']), 'OpenAPI 1.43.0: order, exclude_paths, server, paused_commit, agent, resumed');
    ok(str_contains(file_get_contents(dirname($src, 2) . '/src/Mcp/Tools/AppEnvUpdateTool.php'), "'order' =>"), 'MCP AppEnvUpdate: order');
    ok(str_contains(file_get_contents(dirname($src, 2) . '/src/Http/Controllers/BackupController.php'), "'exclude_paths',"), 'backup controller passes exclude_paths');

    echo "--- firewall (Cipi 5.14.0)\n";
    $F = 'CipiApi\Services\CipiFirewallService';
    foreach (['8080' => '8080', '0080' => '80', '8000:8100' => '8000:8100', 22 => '22', ' 443 ' => '443'] as $in => $want) {
        ok($F::normalizePort($in) === $want, "port " . json_encode($in) . " → {$want}");
    }
    foreach (['0', '65536', '8000:7000', '8000:8000', '22;id', '80,443', 'ssh', '-1', '', '1:70000'] as $bad) {
        ok($F::normalizePort($bad) === null, 'port refused: ' . json_encode($bad));
    }
    ok($F::normalizePort(['22']) === null, 'port refused: an array');
    $cli = new FakeCli;
    $fw = new $F($cli, new FakeVersion('5.14.0'), new CipiApi\Services\CipiIpWhitelistService($cli));
    foreach (['1.2.3.4', '10.0.0.0/8', '2001:db8::/48', '::1'] as $a) { ok($fw->isAddress($a), "address {$a}"); }
    foreach (['*', '1.2.3.4;id', '999.1.1.1', '', '1.2.3.4/33', 'example.com', '-1.2.3.4', "1.2.3.4\n5.6.7.8"] as $a) { ok(! $fw->isAddress($a), 'not an address: ' . json_encode($a)); }
    ok($F::tooWide('0.0.0.0/0') && $F::tooWide('10.0.0.0/7') && ! $F::tooWide('10.0.0.0/8') && $F::tooWide('2001::/15') && ! $F::tooWide('2001:db8::/16') && ! $F::tooWide('1.2.3.4'), 'too wide: IPv4 below /8, IPv6 below /16');
    ok($fw->takesIn('203.0.113.0/24', $fw->clientIp('::ffff:203.0.113.9')) && $fw->takesIn('203.0.113.9', '203.0.113.9') && ! $fw->takesIn('203.0.114.0/24', '203.0.113.9') && ! $fw->takesIn('203.0.113.0/24', ''), 'the caller: in a range, itself, IPv4-mapped IPv6 read as IPv4; nobody when unknown');
    $cli->next = ['output' => "\e[32m✓\e[0m Allowed 8080/tcp", 'exit_code' => 0, 'success' => true];
    ok($fw->allow('8080', null) === 'Allowed 8080/tcp', 'allow: the CLI line, without colours or ✓');
    $fw->allow('5432', '10.0.0.0/8', 'udp');
    $fw->remove('8080', null);
    $fw->remove('3000', null, 'any');
    $fw->remove('22', '198.51.100.0/24', 'tcp', 'deny');
    $fw->block('192.0.2.66'); $fw->unblock('2001:db8:bad::/48');
    $fw->attempts(5); $fw->attempts(null);
    $cli->next = ['output' => 'IP 11.2.3.45 unbanned', 'exit_code' => 0, 'success' => true]; $fw->unban('11.2.3.45');
    $fw->crowdsecAllow('203.0.113.0/24');
    $cli->next = ['output' => 'Removed 203.0.113.0/24', 'exit_code' => 0, 'success' => true]; $fw->crowdsecUnallow('203.0.113.0/24');
    ok($cli->ran === [
        "firewall allow '8080'", "firewall allow '5432' --from='10.0.0.0/8' --proto='udp'",
        "firewall remove '8080'", "firewall remove '3000' --proto='any'", "firewall remove '22' --from='198.51.100.0/24' --deny",
        "firewall block '192.0.2.66'", "firewall unblock '2001:db8:bad::/48'", 'firewall attempts 5', 'firewall attempts default',
        "ban unban '11.2.3.45'", "crowdsec allow '203.0.113.0/24'", "crowdsec unallow '203.0.113.0/24'",
    ], 'every change is a whitelisted command, values quoted: ' . json_encode($cli->ran));
    $cli->next = ['output' => "\e[0;31m[ERROR]\e[0m Port 443 is how this server is reached (SSH, HTTP, HTTPS): it is not closed from here\n  To close it to the world, Zero Trust keeps it working: cipi zt lock http|ssh", 'exit_code' => 1, 'success' => false];
    $err = (string) thrown(fn () => $fw->remove('443', null));
    ok(str_starts_with($err, 'InvalidArgumentException: Port 443 is how this server is reached') && ! str_contains($err, '[ERROR]') && ! str_contains($err, "\e"), "the CLI's refusal: 422 with its words, no colours, no [ERROR]");
    $cli->next = ['output' => "\e[1;33m[WARN]\e[0m 1.2.3.4 is not currently banned", 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $fw->unban('1.2.3.4')), '1.2.3.4 is not currently banned'), 'unban of an address not banned: 422');
    $cli->next = ['output' => "[WARN] 9.9.9.9 is not on the extra allowlist", 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $fw->crowdsecUnallow('9.9.9.9')), 'not on the CrowdSec allowlist'), 'unallow of an address not there: 422');
    $old = new $F(new FakeCli, new FakeVersion('5.13.1'), new CipiApi\Services\CipiIpWhitelistService(new FakeCli));
    ok(str_starts_with((string) thrown(fn () => $old->allow('8080', null)), 'RuntimeException: The firewall from the panel needs Cipi 5.14.0+ — this server runs Cipi 5.13.1'), 'an older core: refused before anything runs (503)');
    ok(str_starts_with((string) thrown(fn () => $old->status()), 'RuntimeException'), '…the status too');
    ok($F::crowdsecEnableCommand('203.0.113.9') === "crowdsec enable --allow='203.0.113.9'" && $F::crowdsecEnableCommand('') === 'crowdsec enable', 'crowdsec enable: the caller allowlisted');
    $perm = new CipiApi\Services\CipiCliService;
    ok($perm->commandIsPermitted($F::crowdsecEnableCommand('203.0.113.9')) && $perm->commandIsPermitted('crowdsec disable --force') && $perm->commandIsPermitted('firewall status --json'), 'crowdsec enable, disable --force and the status are whitelisted');
    foreach (['firewall deny 22', 'crowdsec disable', 'crowdsec rescue token', 'crowdsec refresh', 'firewall status', 'firewall list'] as $c) {
        ok(! $perm->commandIsPermitted($c), "not whitelisted: {$c}");
    }

    echo "--- ban lift --from, ban check (Cipi 5.31.0)\n";
    $cli31 = new FakeCli;
    $fw31 = new $F($cli31, new FakeVersion('5.31.0'), new CipiApi\Services\CipiIpWhitelistService($cli31));
    $cli31->next = ['output' => "  Lifted the ban of 203.0.113.7 in fail2ban:recidive (repeat offenders)\n\e[32m✓\e[0m Ban lifted: 203.0.113.7 (recidive)", 'exit_code' => 0, 'success' => true];
    $out31 = $fw31->unban('203.0.113.7', 'recidive');
    $cli31->next = ['output' => 'Ban lifted: 203.0.113.7', 'exit_code' => 0, 'success' => true]; $fw31->unban('203.0.113.7');
    $cli31->next = ['output' => 'Ban lifted', 'exit_code' => 0, 'success' => true]; $fw31->unban('203.0.113.0/24', 'crowdsec');
    ok(array_slice($cli31->ran, -3) === ["ban lift '203.0.113.7' --from='recidive'", "ban unban '203.0.113.7'", "ban lift '203.0.113.0/24' --from='crowdsec'"],
        'one source: ban lift --from, quoted; every source: ban unban, as before: ' . json_encode(array_slice($cli31->ran, -3)));
    ok(str_contains($out31, 'Ban lifted: 203.0.113.7 (recidive)') && ! str_contains($out31, "\e"), "lift: the CLI's lines, no colours");
    $cli31->next = ['output' => "\e[1;33m[WARN]\e[0m 203.0.113.7 is not banned in recidive\n  Still banned:\n    ● fail2ban:sshd (failed SSH logins)  22h left", 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $fw31->unban('203.0.113.7', 'recidive')), '203.0.113.7 is not banned in recidive'), 'not banned in that source: 422');
    $cli31->next = ['output' => "[ERROR] No jail 'nosuch' — the jails: recidive, sshd", 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $fw31->unban('203.0.113.7', 'nosuch')), "InvalidArgumentException: No jail 'nosuch' — the jails: recidive, sshd"), "an unknown jail: the CLI's refusal, 422");
    ok($F::isSource('recidive') && $F::isSource('sshd') && $F::isSource('crowdsec') && $F::isSource('nginx-http-auth')
        && ! $F::isSource('rec;id') && ! $F::isSource('../x') && ! $F::isSource('') && ! $F::isSource('a b') && ! $F::isSource(str_repeat('a', 65)), 'from: a jail name or crowdsec, nothing else');
    $old31 = new $F(new FakeCli, new FakeVersion('5.30.0'), new CipiApi\Services\CipiIpWhitelistService(new FakeCli));
    ok(str_starts_with((string) thrown(fn () => $old31->unban('203.0.113.7', 'recidive')), 'RuntimeException: Lifting one ban of an address (cipi ban lift --from) needs Cipi 5.31.0+'), 'one source on an older core: 503 before anything runs');
    ok(str_starts_with((string) thrown(fn () => $old31->checkBan('203.0.113.7')), 'RuntimeException'), '…check too');
    $cliOld = new FakeCli; $old31b = new $F($cliOld, new FakeVersion('5.30.0'), new CipiApi\Services\CipiIpWhitelistService($cliOld));
    $cliOld->next = ['output' => 'IP 1.2.3.4 unbanned', 'exit_code' => 0, 'success' => true]; $old31b->unban('1.2.3.4');
    ok($cliOld->ran === ["ban unban '1.2.3.4'"], 'every source on an older core: ban unban, as it always worked');
    $cli31->next = ['output' => json_encode(['ip' => '203.0.113.7', 'banned' => true, 'fail2ban' => true, 'crowdsec' => true, 'bans' => [
        ['source' => 'fail2ban', 'jail' => 'recidive', 'repeat_offenders' => true, 'since' => '2026-12-10 10:00:00', 'until' => '2026-12-17 10:00:00', 'bantime' => 604800, 'left' => 601200, 'permanent' => false],
        ['source' => 'fail2ban', 'jail' => 'sshd', 'repeat_offenders' => false, 'since' => '2026-12-10 10:00:00', 'until' => null, 'bantime' => -1, 'left' => null, 'permanent' => true],
        ['source' => 'crowdsec', 'reason' => 'crowdsecurity/ssh-bf', 'duration' => '3h59m', 'origin' => 'crowdsec', 'extra' => 'x'],
    ]]), 'exit_code' => 0, 'success' => true];
    $chk = $fw31->checkBan('203.0.113.7');
    ok(end($cli31->ran) === "ban check '203.0.113.7' --json" && $chk['banned'] === true && count($chk['bans']) === 3
        && $chk['bans'][0] === ['source' => 'fail2ban', 'jail' => 'recidive', 'repeat_offenders' => true, 'since' => '2026-12-10 10:00:00', 'until' => '2026-12-17 10:00:00', 'bantime' => 604800, 'left' => 601200, 'permanent' => false]
        && $chk['bans'][1]['permanent'] === true && $chk['bans'][1]['left'] === null
        && $chk['bans'][2] === ['source' => 'crowdsec', 'reason' => 'crowdsecurity/ssh-bf', 'duration' => '3h59m', 'origin' => 'crowdsec'], 'check: each source typed, nothing else passed through');
    $cli31->next = ['output' => '{"ip":"192.0.2.1","banned":false,"bans":[],"fail2ban":true,"crowdsec":false}', 'exit_code' => 0, 'success' => true];
    ok($fw31->checkBan('192.0.2.1') === ['ip' => '192.0.2.1', 'banned' => false, 'bans' => [], 'fail2ban' => true, 'crowdsec' => false], 'check: an address nobody banned');
    $cli31->next = ['output' => '[ERROR] Neither fail2ban nor CrowdSec is running', 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $fw31->checkBan('192.0.2.1')), 'InvalidArgumentException: Neither fail2ban nor CrowdSec is running'), "check: the CLI's refusal, 422");
    $st31 = $F::normalizeStatus(['fail2ban' => ['jails' => [
        ['jail' => 'recidive', 'banned' => ['203.0.113.7'], 'count' => 1, 'repeat_offenders' => true, 'bans' => [['ip' => '203.0.113.7', 'since' => '2026-12-10 10:00:00', 'until' => '2026-12-17 10:00:00', 'bantime' => 604800, 'left' => 601200, 'permanent' => false, 'x' => 1]]],
        ['jail' => 'sshd', 'banned' => ['198.51.100.20'], 'count' => 1],
    ]]]);
    $jr = $st31['fail2ban']['jails'];
    ok($jr[0]['repeat_offenders'] === true && $jr[0]['bans'] === [['ip' => '203.0.113.7', 'since' => '2026-12-10 10:00:00', 'until' => '2026-12-17 10:00:00', 'bantime' => 604800, 'left' => 601200, 'permanent' => false]]
        && $jr[1]['repeat_offenders'] === false && $jr[1]['bans'] === [['ip' => '198.51.100.20', 'since' => null, 'until' => null, 'bantime' => null, 'left' => null, 'permanent' => false]],
        'firewall status: each jail with repeat_offenders and its bans; an older core: the addresses, no times');
    ok($F::normalizeStatus(['fail2ban' => ['jails' => [['jail' => 'recidive', 'banned' => []]]]])['fail2ban']['jails'][0]['repeat_offenders'] === true, '…recidive is the repeat offenders, even from an older core');
    ok($perm->commandIsPermitted("ban lift '203.0.113.7' --from='recidive'") && $perm->commandIsPermitted("ban check '203.0.113.7' --json") && $perm->commandIsPermitted("ban unban '203.0.113.7'")
        && ! $perm->commandIsPermitted('ban list'), 'whitelisted: ban lift, ban check, ban unban — not ban list');
    $routes31 = file_get_contents(dirname($src, 2) . '/routes/api.php');
    ok(str_contains($routes31, "Route::get('/firewall/bans/{ip}', [FirewallController::class, 'banCheck'])->middleware('ability:firewall-view')->where('ip', '[0-9A-Fa-f:.]+');")
        && str_contains($routes31, "Route::delete('/firewall/bans', [FirewallController::class, 'unban'])->middleware('ability:firewall-manage');"), 'routes: GET /firewall/bans/{ip} (firewall-view), DELETE /firewall/bans takes from (firewall-manage)');
    $fc31 = file_get_contents(dirname($src, 2) . '/src/Http/Controllers/FirewallController.php');
    ok(str_contains($fc31, "'from' => 'nullable|string|max:64'") && str_contains($fc31, 'CipiFirewallService::isSource($from)') && str_contains($fc31, "fail2ban bans addresses, not ranges"), 'controller: from checked, a range only for crowdsec');
    $bansPath = $spec['paths']['/firewall/bans'] ?? [];
    ok(isset($bansPath['delete']['requestBody']['content']['application/json']['schema']['properties']['from'], $spec['paths']['/firewall/bans/{ip}']['get'])
        && isset($sc['FirewallStatus']['properties']['fail2ban']['properties']['jails']['items']['properties']['bans'], $sc['FirewallStatus']['properties']['fail2ban']['properties']['jails']['items']['properties']['repeat_offenders'], $sc['BanCheckResponse']),
        'OpenAPI: from, GET /firewall/bans/{ip} and BanCheckResponse, each jail with repeat_offenders and bans');
    $mcp31 = file_get_contents(dirname($src, 2) . '/src/Mcp/Tools/FirewallStatusTool.php');
    ok(str_contains($mcp31, '$this->firewall->checkBan(') && str_contains($mcp31, "'ip' =>"), 'MCP FirewallStatus: ip, where that address is banned');
    ok(CipiApi\Services\CipiJobAbilities::forType('crowdsec-enable') === 'firewall-manage' && CipiApi\Services\CipiJobAbilities::forType('crowdsec-disable') === 'firewall-manage', 'CrowdSec jobs are read back with firewall-manage');
    $raw = '{"ufw":{"installed":true,"active":true,"default_incoming":"deny","default_outgoing":"allow","rules":[{"action":"allow","log":false,"proto":"tcp","port":"22","to":"any","from":"any","app":"","direction":"in","interface":"","comment":"","family":"both","managed_by":"","kind":"port","protected":true,"removable":false},{"action":"deny","port":"any","proto":"any","from":"192.0.2.66","family":"v4","kind":"block","removable":true},"junk"]},"protected_ports":[22,80,443,"x"],"zero_trust":{"lock_http":true},"fail2ban":{"installed":true,"running":true,"attempts":3,"attempts_default":3,"attempts_custom":null,"findtime":3600,"bantime":86400,"jails":[{"jail":"sshd","banned":["11.2.3.45"],"count":1,"total":9,"failed":2},{"x":1}]},"crowdsec":{"installed":false,"decisions":[{"ip":""}],"enable_blockers":["Only 300 MB of RAM free"]}}';
    $cli2 = new FakeCli; $cli2->next = ['output' => $raw, 'exit_code' => 0, 'success' => true];
    $st = (new $F($cli2, new FakeVersion('5.14.0'), new CipiApi\Services\CipiIpWhitelistService($cli2)))->status();
    ok($cli2->ran === ['firewall status --json'], 'status: one command');
    ok(count($st['ufw']['rules']) === 2 && $st['ufw']['rules'][0]['protected'] === true && $st['ufw']['rules'][1]['kind'] === 'block' && $st['ufw']['rules'][1]['to'] === 'any' && $st['ufw']['rules'][1]['managed_by'] === '', 'status: rules typed, every key present, junk dropped');
    ok($st['protected_ports'] === [22, 80, 443] && $st['zero_trust'] === ['lock_http' => true, 'lock_ssh' => false, 'by' => ['http' => [], 'ssh' => []]], 'status: protected ports and Zero Trust locks (an older core does not say who holds them)');
    ok($st['fail2ban']['attempts'] === 3 && $st['fail2ban']['attempts_custom'] === null && count($st['fail2ban']['jails']) === 1 && $st['fail2ban']['jails'][0]['banned'] === ['11.2.3.45'], 'status: fail2ban');
    ok($st['crowdsec']['installed'] === false && $st['crowdsec']['decisions'] === [] && $st['crowdsec']['enable_blockers'] === ['Only 300 MB of RAM free'] && $st['crowdsec']['allowlist'] === [], 'status: CrowdSec, a decision without an address dropped');
    $cli2->next = ['output' => 'not json', 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => (new $F($cli2, new FakeVersion('5.14.0'), new CipiApi\Services\CipiIpWhitelistService($cli2)))->status()), 'invalid JSON'), 'status: invalid JSON is an error, never an empty firewall');
    $routes = file_get_contents(dirname($src, 2) . '/routes/api.php');
    // 1.45.0 adds the three real-ip routes, firewall-manage too; 1.59.0 GET /firewall/bans/{ip}, firewall-view.
    ok(substr_count($routes, "FirewallController::class") === 20 && str_contains($routes, "Route::get('/firewall', [FirewallController::class, 'status'])->middleware('ability:firewall-view')") && substr_count($routes, "->middleware('ability:firewall-view')") >= 2 && substr_count($routes, "->middleware('ability:firewall-manage')") === 18, 'routes: the two reads with firewall-view, the eighteen changes with firewall-manage');
    $cfg = file_get_contents(dirname($src, 2) . '/config/cipi.php');
    ok(str_contains($cfg, "'firewall-view' =>") && str_contains($cfg, "'firewall-manage' =>"), 'abilities firewall-view and firewall-manage');
    ok(isset($spec['paths']['/firewall']['get'], $spec['paths']['/firewall/rules']['post'], $spec['paths']['/firewall/rules']['delete'], $spec['paths']['/firewall/blocks']['delete'], $spec['paths']['/firewall/attempts']['put'], $spec['paths']['/firewall/bans']['delete'], $spec['paths']['/firewall/crowdsec/enable']['post'], $spec['paths']['/firewall/crowdsec/allowlist']['delete'], $sc['FirewallStatus'], $sc['FirewallRule']) && version_compare($spec['info']['version'], '1.44.0', '>='), 'OpenAPI 1.44.0+: the firewall routes and schemas');
    $mcp = file_get_contents(dirname($src, 2) . '/src/Mcp/Servers/CipiServer.php');
    preg_match('/defaultPaginationLength = (\d+)/', $mcp, $pg);
    ok(substr_count($mcp, '::class,') <= (int) ($pg[1] ?? 0) && str_contains($mcp, 'FirewallStatusTool::class'), 'MCP: FirewallStatus, and every tool fits in one tools/list page (' . substr_count($mcp, '::class,') . ' ≤ ' . ($pg[1] ?? '?') . ')');

    echo "--- optional packages (Cipi 5.14.0)\n";
    $P = 'CipiApi\Services\CipiPackageCliService';
    foreach (['browsershot', 'fonts-cjk', 'image-optimizers', 'avif', 'tesseract'] as $id) { ok($P::validId($id), "id {$id}"); }
    foreach (['', 'Browsershot', 'ffmpeg;id', '-ffmpeg', 'a b', '../x', str_repeat('a', 41), "ffmpeg\n"] as $bad) { ok(! $P::validId($bad), 'not an id: ' . json_encode($bad)); }
    ok($P::installCommand('browsershot') === "package install 'browsershot' --yes" && $P::removeCommand('pdftk') === "package remove 'pdftk' --yes", 'commands: the id quoted, --yes, never --force or --autoremove');
    $perm = new CipiApi\Services\CipiCliService;
    ok($perm->commandIsPermitted($P::installCommand('browsershot')) && $perm->commandIsPermitted($P::removeCommand('pdftk')) && $perm->commandIsPermitted('package list --json'), 'install, remove and list are whitelisted');
    ok(! $perm->commandIsPermitted('package purge ffmpeg') && ! $perm->commandIsPermitted('packages install x'), 'nothing else of package is');
    ok(CipiApi\Services\CipiJobAbilities::forType('package-install') === 'packages-manage' && CipiApi\Services\CipiJobAbilities::forType('package-remove') === 'packages-manage', 'package jobs are read back with packages-manage');
    $cli = new FakeCli;
    $cli->next = ['output' => '{"packages":[{"id":"browsershot","packages":["libnss3","libasound2t64"],"description":"Libraries","kind":"libraries","binaries":[],"missing":["libnss3"],"installed":false,"partial":false},{"id":"pdftk","packages":["pdftk-java"],"description":"PDF","kind":"tools","binaries":["pdftk"],"missing":[],"installed":true,"partial":false},{"x":1}]}', 'exit_code' => 0, 'success' => true];
    $pk = new $P($cli, new FakeVersion('5.14.0'));
    $list = $pk->list();
    ok(count($list) === 2 && $list[0]['kind'] === 'libraries' && $list[0]['missing'] === ['libnss3'] && $list[0]['binaries'] === [] && $list[1]['binaries'] === ['pdftk'] && $list[1]['installed'] === true, 'list: kind, binaries, missing typed; junk dropped');
    ok($pk->find('pdftk')['installed'] === true && $pk->find('chromium') === null, 'find: an entry of the catalog, null for anything else');
    $cli->next = ['output' => '{"packages":[{"id":"ffmpeg","packages":["ffmpeg"],"description":"Video","installed":true,"partial":false}]}', 'exit_code' => 0, 'success' => true];
    $l = $pk->list();
    ok($l[0]['kind'] === 'tools' && $l[0]['binaries'] === [] && $l[0]['missing'] === [] && $l[0]['source'] === 'ubuntu' && $l[0]['version'] === null && $l[0]['outdated'] === false, 'list from an older core: tools from Ubuntu, empty binaries and missing');
    $cli->next = ['output' => '{"packages":[{"id":"sec-nuclei","packages":[],"description":"nuclei","kind":"tools","binaries":["nuclei"],"missing":[],"installed":false,"partial":false,"source":"upstream","version":"3.11.1","installed_version":"3.10.0","outdated":true},{"id":"sec-zap","packages":["openjdk-21-jre-headless"],"description":"ZAP","kind":"tools","binaries":["zap.sh"],"missing":["zap.sh"],"installed":false,"partial":false,"source":"upstream","version":"2.17.0","installed_version":null,"outdated":false}]}', 'exit_code' => 0, 'success' => true];
    $l = $pk->list();
    ok($l[0]['source'] === 'upstream' && $l[0]['version'] === '3.11.1' && $l[0]['installed_version'] === '3.10.0' && $l[0]['outdated'] === true && $l[1]['installed_version'] === null && $l[1]['outdated'] === false, 'list: upstream entries with the pinned version, the installed one, outdated');
    ok(thrown(fn () => $pk->requireManage()) === null, 'Cipi 5.14.0 may install from the panel');
    ok(str_starts_with((string) thrown(fn () => (new $P(new FakeCli, new FakeVersion('5.13.1')))->requireManage()), 'RuntimeException: Installing and removing packages from the panel needs Cipi 5.14.0+ — this server runs Cipi 5.13.1'), 'an older core (its sudoers list only): 503');
    $parser = new CipiApi\Services\CipiOutputParser;
    $r = $parser->parse('package-install', "\e[0;36m→\e[0m Installing libreoffice-writer-nogui...\n\n\e[0;32m✓\e[0m libreoffice installed — soffice available\n");
    ok($r === ['package' => 'libreoffice', 'installed' => true, 'already' => false, 'binaries' => ['soffice'], 'missing' => []], 'parse install: the entry and its binaries');
    ok($parser->parse('package-install', "✓ browsershot installed\n")['binaries'] === [] && $parser->parse('package-install', "✓ ffmpeg is already installed\n")['already'] === true, 'parse install: libraries, already there');
    $r = $parser->parse('package-install', "→ Downloading nuclei_3.11.1_linux_amd64.zip...\n[INFO] SHA-256 matches the pin\n\n✓ sec-nuclei 3.11.1 installed — nuclei available\n");
    ok($r === ['package' => 'sec-nuclei', 'installed' => true, 'already' => false, 'binaries' => ['nuclei'], 'missing' => [], 'version' => '3.11.1'], 'parse install: an upstream entry and its version');
    ok($parser->parse('package-install', "✓ sec-zap 2.17.0 is already installed\n") === ['package' => 'sec-zap', 'version' => '2.17.0', 'installed' => true, 'already' => true], 'parse install: upstream, already there');
    ok(($parser->parse('package-install', "[ERROR] Checksum mismatch for nuclei_3.11.1_linux_amd64.zip — refused\n", false)['error'] ?? '') === 'Checksum mismatch for nuclei_3.11.1_linux_amd64.zip — refused', 'parse install refused on a checksum: the CLI\'s words');
    $r = $parser->parse('package-remove', "→ Purging what only sec-zap needed: openjdk-21-jre-headless java-common...\n✓ sec-zap removed\n");
    ok($r === ['package' => 'sec-zap', 'removed' => true, 'apt' => ['openjdk-21-jre-headless', 'java-common']], 'parse remove: an upstream entry and the apt packages only it needed');
    $r = $parser->parse('package-remove', "→ Purging pdftk-java default-jre-headless...\n✓ pdftk removed\n");
    ok($r === ['package' => 'pdftk', 'removed' => true, 'apt' => ['pdftk-java', 'default-jre-headless']], 'parse remove: what apt purged');
    ok($parser->parse('package-remove', "[INFO] browsershot: other packages still use these libraries — nothing to remove\n")['still_needed'] === true, 'parse remove: libraries still needed');
    ok(($parser->parse('package-remove', "[ERROR] Removing ffmpeg would also remove: reports\n", false)['error'] ?? '') === 'Removing ffmpeg would also remove: reports', "parse remove refused: the CLI's words");
    $routes = file_get_contents(dirname($src, 2) . '/routes/api.php');
    ok(str_contains($routes, "Route::post('/packages/{package}', [PackageController::class, 'install'])->middleware('ability:packages-manage')") && str_contains($routes, "Route::delete('/packages/{package}', [PackageController::class, 'remove'])->middleware('ability:packages-manage')"), 'routes: POST and DELETE /packages/{package} with packages-manage');
    ok(str_contains(file_get_contents(dirname($src, 2) . '/config/cipi.php'), "'packages-manage' =>"), 'ability packages-manage');
    $ctl = file_get_contents(dirname($src, 2) . '/src/Http/Controllers/PackageController.php');
    ok(str_contains($ctl, 'validId($package)') && str_contains($ctl, '->find($package)') && str_contains($ctl, '->requireManage()'), 'controller: the id checked, found in the catalog, the core new enough — before any job');
    ok(str_contains($ctl, "! \$entry['installed'] && ! \$entry['partial'] && ! \$entry['outdated']"), 'controller: an outdated upstream entry may be removed (and installed: it updates)');
    ok(isset($spec['paths']['/packages/{package}']['post'], $spec['paths']['/packages/{package}']['delete'], $sc['JobResultPackageInstall'], $sc['JobResultPackageRemove'], $sc['PackagesResponse']['properties']['data']['items']['properties']['kind']), 'OpenAPI: the package routes, kind, the job results');

    echo "--- nginx directives, live job output, IPv6 (Cipi 5.14.0)\n";
    $root = $argv[1] ?? dirname(__DIR__);
    foreach (['CipiNginxCliService', 'NginxConfigRefusedException'] as $c) {
        require_once $root . "/src/Services/{$c}.php";
    }
    $ncli = new FakeCli;
    $ng = new CipiApi\Services\CipiNginxCliService($ncli, new CipiApi\Services\CipiOutputParser);
    $ncli->next = ['output' => '{"app":"shop","config":"expires 1d;\n","bytes":12,"max_bytes":32768,"file":"/etc/nginx/cipi-custom/shop.conf","active":true,"suspended":false}', 'exit_code' => 0, 'success' => true];
    $shown = $ng->show('shop');
    ok($ncli->ran === ["nginx show 'shop' --json"] && $shown === ['app' => 'shop', 'config' => "expires 1d;\n", 'bytes' => 12, 'max_bytes' => 32768, 'active' => true, 'suspended' => false], 'nginx show: the text, its size, whether it is live — not the path on the server');
    $ncli->ran = [];
    $ng->update('shop', "expires 7d;\r\nlocation /x { deny all; }\r\n");
    ok($ncli->ran[0] === "nginx set 'shop' --content-b64='" . base64_encode("expires 7d;\nlocation /x { deny all; }\n") . "'" && $ncli->ran[1] === "nginx show 'shop' --json", 'nginx update: the text goes as base64, line ends as LF, then it is read back');
    $ncli->ran = [];
    $ng->update('shop', "  \n\t");
    ok($ncli->ran[0] === "nginx reset 'shop'", 'nginx update: an empty text removes the directives');
    $ncli->next = ['output' => "\e[0;31m[ERROR]\e[0m Not accepted from the API — the whole nginx language is for 'cipi nginx edit shop' at the server\n  line 1: `listen` is not allowed from the API — the ports of an app are Cipi's\n  line 2: root: a path under /home/shop/, without variables or `..`", 'exit_code' => 1, 'success' => false];
    $refused = null;
    try { $ng->update('shop', "listen 81;\nroot /etc;"); } catch (CipiApi\Services\NginxConfigRefusedException $e) { $refused = $e; }
    ok($refused !== null && count($refused->reasons()) === 3 && str_starts_with($refused->reasons()[0], 'Not accepted from the API') && $refused->reasons()[1] === "line 1: `listen` is not allowed from the API — the ports of an app are Cipi's", 'nginx update: what the CLI refuses comes back as reasons, one per line, without colours');
    $ncli->next = ['output' => "[ERROR] nginx refused the directives — nothing changed\n  line 2: unknown directive \"boom\"", 'exit_code' => 1, 'success' => false];
    $refused = null;
    try { $ng->update('shop', "expires 1d;\nboom;"); } catch (CipiApi\Services\NginxConfigRefusedException $e) { $refused = $e; }
    ok($refused !== null && $refused->reasons() === ['nginx refused the directives — nothing changed', 'line 2: unknown directive "boom"'], 'nginx update: nginx\'s own verdict too');
    $ncli->next = ['output' => '[ERROR] Use: cipi nginx default-server on|off|status | security | upgrade [--yes]', 'exit_code' => 1, 'success' => false];
    ok(str_contains((string) thrown(fn () => $ng->show('shop')), 'Cipi 5.14.0+ is required') && str_starts_with((string) thrown(fn () => $ng->update('shop', 'expires 1d;')), 'RuntimeException'), 'nginx: a CLI before 5.14.0 is told apart from a refused text');
    $ncli->next = ['output' => '[ERROR] nginx configuration is already invalid — fix it first (nginx -t)', 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $ng->update('shop', 'expires 1d;')), 'RuntimeException: [ERROR] nginx configuration is already invalid'), 'nginx update: a server problem is not a refused text (503, not 422)');
    $perm = new CipiApi\Services\CipiCliService;
    ok($perm->commandIsPermitted("nginx show 'shop' --json") && $perm->commandIsPermitted("nginx set 'shop' --content-b64='eA=='") && $perm->commandIsPermitted("nginx reset 'shop'")
        && ! $perm->commandIsPermitted("nginx edit 'shop'") && ! $perm->commandIsPermitted('nginx upgrade --yes') && ! $perm->commandIsPermitted('nginx default-server off') && ! $perm->commandIsPermitted('nginx security'), 'allowed commands: nginx show, set, reset — not edit, upgrade, default-server');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/apps/{name}/nginx', [NginxController::class, 'show'])->middleware('ability:nginx-view');")
        && str_contains($routes, "Route::put('/apps/{name}/nginx', [NginxController::class, 'update'])->middleware('ability:nginx-manage');")
        && str_contains($routes, "Route::delete('/apps/{name}/nginx', [NginxController::class, 'destroy'])->middleware('ability:nginx-manage');"), 'routes: GET with nginx-view, PUT and DELETE with nginx-manage');
    $abilities = (string) file_get_contents($root . '/config/cipi.php');
    ok(str_contains($abilities, "'nginx-view' =>") && str_contains($abilities, "'nginx-manage' =>"), 'abilities: nginx-view, nginx-manage');
    $nctl = (string) file_get_contents($root . '/src/Http/Controllers/NginxController.php');
    ok(str_contains($nctl, "'reasons' => \$e->reasons()], 422") && str_contains($nctl, "'config' => 'present|nullable|string|max:' . CipiNginxCliService::MAX_BYTES"), 'controller: a refused text is a 422 with the reasons');
    ok(isset($spec['paths']['/apps/{name}/nginx']['get'], $spec['paths']['/apps/{name}/nginx']['put'], $spec['paths']['/apps/{name}/nginx']['delete'], $sc['NginxDirectives']), 'OpenAPI: /apps/{name}/nginx');

    // A job's output while it runs.
    $stream = new class extends CipiApi\Services\CipiCliService {
        public string $line = '';
        protected function shellLine(string $command): string { return $this->line . ' 2>&1'; }
    };
    $stream->line = "sh -c 'printf \"one  \\n\"; sleep 0.3; printf \"two\\n\" >&2; sleep 0.3; printf \"three\\t\\n\\n\"; exit 3'";
    $seenAt = []; $t0 = microtime(true);
    $streamed = $stream->runStreaming('status', function (string $soFar) use (&$seenAt, $t0) { $seenAt[] = [microtime(true) - $t0, $soFar]; });
    ok($streamed === $stream->run('status') && $streamed === ['output' => "one\ntwo\nthree\n", 'exit_code' => 3, 'success' => false], 'runStreaming: the result run() gives — output as exec() shapes it, the exit code');
    ok(count($seenAt) >= 2 && $seenAt[0][1] === "one  \n" && $seenAt[0][0] < 0.25 && str_ends_with(end($seenAt)[1], "three\t\n\n"), 'runStreaming: the output is handed over as it arrives, whole so far each time');
    ok($stream->runStreaming('rm -rf /', fn () => null)['output'] === 'Command not allowed: rm -rf /', 'runStreaming: a command not allowed is not run');
    $stream->line = "sh -c 'echo x'";
    ok($stream->runStreaming('status', function () { throw new RuntimeException('db down'); }) === ['output' => 'x', 'exit_code' => 0, 'success' => true], 'runStreaming: a failing listener does not stop the command');
    ok(CipiApi\Services\CipiCliService::asExec('') === '' && CipiApi\Services\CipiCliService::asExec("a \n\nb") === "a\n\nb", 'asExec: trailing whitespace of a line, the last newline');
    $jobSrc = (string) file_get_contents($root . '/src/Jobs/RunCipiCommand.php');
    $modelSrc = (string) file_get_contents($root . '/src/Models/CipiJob.php');
    $statusSrc = (string) file_get_contents($root . '/src/Services/CipiJobStatusService.php');
    ok(str_contains($jobSrc, '$cipi->runStreaming($this->command, function (string $soFar) use ($job, &$saved): void {') && str_contains($jobSrc, 'if ($now - $saved >= 1.0) {') && str_contains($jobSrc, "\$job->markCompleted(\$result['output'], \$result['exit_code']);"), 'job: progress saved once a second at most, the final output as before');
    ok(str_contains($modelSrc, "if (\$this->status !== 'running') {") && str_contains($modelSrc, 'substr($output, -self::PROGRESS_CHARS)') && (bool) preg_match('/recordProgress.*?catch \(\\\\Throwable\)/s', $modelSrc), 'job model: progress only while running, its last 50,000 characters, never an error');
    ok(str_contains($statusSrc, "\$job->status === 'running' && is_string(\$job->output) && \$job->output !== ''") && str_contains($statusSrc, "\$data['output'] = \$this->truncateOutput(CipiCliService::asExec(\$job->output));"), 'GET /jobs/{id}: a running job carries its output so far, no result yet');

    // The server's IPv6 address.
    $S = CipiApi\Services\CipiServerStatusService::class;
    $ipOut = "2: eth0    inet6 2a01:4f8:c0c:1234:aaaa:bbbb:cccc:dddd/64 scope global temporary dynamic \\       valid_lft 600sec\n2: eth0    inet6 2A01:4F8:C0C:1234::1/64 scope global \\       valid_lft forever preferred_lft forever\n3: docker0    inet6 fd00:dead:beef::1/48 scope global \\  valid_lft forever\n";
    ok($S::firstPublicIpv6($ipOut) === '2a01:4f8:c0c:1234::1', 'IPv6: the first global address — not a temporary one, lower case');
    ok($S::firstPublicIpv6('') === null && $S::firstPublicIpv6("3: docker0    inet6 fd00::1/48 scope global \n4: x inet6 2001:db8::5/64 scope global deprecated \n") === null && $S::firstPublicIpv6('2: eth0    inet6 2001:db8::7;id/64 scope global') === null, 'IPv6: none, only unique-local or deprecated ones, or not an address: null');
    ok(str_contains((string) file_get_contents($root . '/src/Services/CipiServerStatusService.php'), "'ipv6' => \$this->publicIpv6(),") && isset($spec['paths']) && str_contains((string) file_get_contents($root . '/public/api-docs/openapi.json'), '"ipv6": {'), 'status: system.ipv6, in the OpenAPI too');

    echo "--- 1.45.0 (Cipi 5.15.0): Cloudflare real IP, events per channel, MySQL's warning\n";
    $F = 'CipiApi\Services\CipiFirewallService';
    $st = $F::normalizeStatus(['real_ip' => ['enabled' => true, 'provider' => 'cloudflare', 'header' => 'CF-Connecting-IP', 'kept_by' => 'real-ip', 'ranges' => '22', 'refreshed_at' => '2026-11-25T03:23:00Z', 'nightly_refresh' => true, 'can_disable' => true, 'bans_active' => true]]);
    ok($st['real_ip'] === ['enabled' => true, 'provider' => 'cloudflare', 'header' => 'CF-Connecting-IP', 'kept_by' => 'real-ip', 'ranges' => 22, 'refreshed_at' => '2026-11-25T03:23:00Z', 'nightly_refresh' => true, 'can_disable' => true, 'bans_active' => true], 'status: real_ip, typed');
    ok($F::normalizeStatus([])['real_ip'] === null && $F::normalizeStatus(['real_ip' => ['kept_by' => 'evil', 'ranges' => 'x']])['real_ip']['kept_by'] === null, 'status: real_ip null on an older core; an unknown kept_by is null');
    $cli = new FakeCli;
    $fw = new $F($cli, new FakeVersion('5.15.0'), new CipiApi\Services\CipiIpWhitelistService($cli));
    $cli->next = ['output' => "\e[32m✓\e[0m nginx now takes the visitor's address from Cloudflare (22 ranges, refreshed every night)", 'exit_code' => 0, 'success' => true];
    ok(str_starts_with($fw->realIpEnable(), "nginx now takes the visitor's address"), 'real-ip on: the CLI line, without colours');
    $fw->realIpRefresh(); $fw->realIpDisable();
    ok($cli->ran === ['nginx real-ip cloudflare', 'nginx real-ip refresh', 'nginx real-ip off --yes'], 'real-ip: on, refresh, off --yes — whitelisted: ' . json_encode($cli->ran));
    $cli->next = ['output' => '[ERROR] nginx already has a real_ip configuration that Cipi did not write (set_real_ip_from in /etc/nginx)', 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $fw->realIpEnable()), 'InvalidArgumentException: nginx already has a real_ip configuration'), "real-ip: the CLI's refusal is a 422 with its words");
    $old = new $F(new FakeCli, new FakeVersion('5.14.0'), new CipiApi\Services\CipiIpWhitelistService(new FakeCli));
    ok(str_starts_with((string) thrown(fn () => $old->realIpEnable()), 'RuntimeException: Cloudflare real IP from the panel needs Cipi 5.15.0+'), 'real-ip on an older core: 503 before anything runs');
    $perm = new CipiApi\Services\CipiCliService;
    foreach (['nginx real-ip status --json', 'nginx real-ip cloudflare', 'nginx real-ip refresh', 'nginx real-ip off --yes'] as $c) { ok($perm->commandIsPermitted($c), "whitelisted: {$c}"); }
    foreach (['nginx real-ip off', 'nginx real-ip status', 'nginx upgrade', 'nginx default-server on'] as $c) { ok(! $perm->commandIsPermitted($c), "not whitelisted: {$c}"); }
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/FirewallController.php');
    ok(str_contains($ctl, "if (\$request->headers->has('CF-Connecting-IP')) {") && str_contains($ctl, '], 409);'), 'real-ip off: refused (409) when the request came through Cloudflare');
    ok(str_contains($routes, "Route::put('/firewall/real-ip', [FirewallController::class, 'realIpEnable'])->middleware('ability:firewall-manage')") && str_contains($routes, "Route::delete('/firewall/real-ip', [FirewallController::class, 'realIpDisable'])->middleware('ability:firewall-manage')") && str_contains($routes, "Route::post('/firewall/real-ip/refresh', [FirewallController::class, 'realIpRefresh'])->middleware('ability:firewall-manage')"), 'routes: real-ip with firewall-manage');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/firewall/real-ip']['put'], $spec['paths']['/firewall/real-ip']['delete'], $spec['paths']['/firewall/real-ip/refresh']['post'], $spec['components']['schemas']['FirewallStatus']['properties']['real_ip']) && version_compare($spec['info']['version'], '1.45.0', '>='), 'OpenAPI ≥ 1.45.0: real-ip routes and real_ip');

    // Events per channel.
    $N = 'CipiApi\Services\CipiNotificationsService';
    $cli = new ScriptCli; $cli->by = ['notification status --json' => ['output' => json_encode(['channels' => [['id' => 'smtp', 'type' => 'smtp', 'enabled' => true, 'events' => null], ['id' => 'ops', 'type' => 'slack', 'enabled' => true, 'events' => ['security']]]]), 'exit_code' => 0, 'success' => true]];
    $nt = new $N($cli, new FakeVersion('5.15.0'));
    ok($N::eventsFlag(['security', 'deploy', 'security']) === '--events=security,deploy' && $N::eventsFlag(null) === '--events=all' && $N::eventsFlag([]) === '--events=all' && $N::eventsFlag(['deploy', 'all']) === '--events=all', 'events: one flag; null, [] or "all" — everything');
    ok($nt->channelError(['events' => ['security', 'backup_fail', 'basic-auth', 'urgent']], ['id' => 'ops', 'type' => 'slack']) === null, 'events: categories, triggers, urgent');
    ok(str_starts_with((string) $nt->channelError(['events' => ['Security;id']], ['id' => 'ops', 'type' => 'slack']), 'events:'), 'events: a selector out of shape is refused');
    ok($nt->addCommand(['type' => 'slack', 'id' => 'sec', 'url' => 'https://hooks.slack.com/x', 'events' => ['security']]) === "notification add slack sec --url='https://hooks.slack.com/x' --events=security", 'add: --events with the channel');
    ok($nt->updateCommand('smtp', 'smtp', ['events' => ['deploy']]) === 'notification update smtp --events=deploy', 'update smtp, events alone: no SMTP reconfigure, no test');
    ok($nt->updateCommand('smtp', 'smtp', ['to' => 'a@x.it', 'events' => null]) === "notification update smtp --to='a@x.it' --events=all --no-test", 'update smtp with a field: --no-test as before');
    $nt->update('ops', 'slack', ['events' => ['deploy', 'urgent']]);
    ok(in_array('notification update ops --events=deploy,urgent', $cli->ran, true), 'update: events alone reach the CLI');
    $older = new $N(new ScriptCli, new FakeVersion('5.14.0'));
    ok(str_contains((string) thrown(fn () => $older->update('ops', 'slack', ['events' => ['security']])), 'needs Cipi 5.15.0+'), 'events on an older core: refused, not silently ignored');
    ok(str_contains((string) thrown(fn () => $older->update('ops', 'slack', ['url' => 'https://hooks.slack.com/y'])), 'needs Cipi') === false, 'an older core still takes the other fields');

    // A client's stderr is not a database.
    require_once $src . 'CipiDatabaseListCliService.php';
    $D = 'CipiApi\Services\CipiDatabaseListCliService';
    $rows = [['name' => 'mysql: [Warning] Using a password on the command line interface can be insecure.', 'size_mb' => 0], ['name' => 'mozart'], ['name' => 'WARNING: database "shop" has a collation version mismatch'], ['name' => 'shop_tenant_1'], ['name' => 'mysql_archive'], 'junk'];
    ok(array_column($D::withoutClientNoise($rows), 'name') === ['mozart', 'shop_tenant_1', 'mysql_archive'], 'db list: the MySQL warning and psql notices are not databases; a name like mysql_archive is');

    echo "--- 1.46.0 (Cipi 5.16.0): Zero Trust details\n";
    require_once $src . 'CipiZtCliService.php';
    $Z = 'CipiApi\Services\CipiZtCliService';
    $zjson = ['enabled' => true, 'token' => true, 'tunnel' => ['id' => 't1', 'name' => 'cipi-mozart', 'running' => true, 'status' => 'healthy', 'connectors' => [['id' => 'c1', 'this_server' => true]]],
        'real_ip' => true, 'lock' => ['http' => true, 'http_mode' => 'dark', 'ssh' => false],
        'hostnames' => [['app' => 'shop', 'domains' => ['shop.example.com'], 'access' => ['enabled' => true, 'paths' => ['/admin'], 'allow' => ['@acme.io']]]],
        'ssh' => ['hostname' => 'ssh.example.com'], 'tcp' => [], 'service_tokens' => [['name' => 'panel', 'for' => 'api', 'client_id' => 'x.access']]];
    $cli = new ScriptCli; $cli->by = ['zt status --json' => ['output' => "sudo: unable to resolve host mozart\n" . json_encode($zjson, JSON_PRETTY_PRINT), 'exit_code' => 0, 'success' => true]];
    $zs = (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status();
    ok($zs['enabled'] === true && $zs['cloudflared'] === 'running' && $zs['tunnel'] === 'cipi-mozart' && $zs['lock_http'] === 'true (dark)' && $zs['lock_ssh'] === 'false' && $zs['ssh_hostname'] === 'ssh.example.com' && $zs['real_ip'] === 'CF-Connecting-IP', 'zt: the summary fields, read from the JSON of Cipi 5.16.0');
    ok(($zs['details']['hostnames'][0]['access']['paths'] ?? null) === ['/admin'] && $zs['raw'] === '' && in_array('zt status --json', $cli->ran, true), 'zt: details is the whole JSON; one call, zt status --json');
    $text = "\n  Cloudflare Zero Trust\n━━━━\n  cloudflared      \e[0;36mrunning\e[0m\n  Tunnel           cipi-old\n  real_ip          CF-Connecting-IP\n  lock http        false\n  lock ssh         false\n  SSH hostname     not configured\n";
    $cli = new ScriptCli; $cli->by = ['zt status --json' => ['output' => $text, 'exit_code' => 0, 'success' => true]];
    $zs = (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status();
    ok($zs['enabled'] === true && $zs['cloudflared'] === 'running' && $zs['tunnel'] === 'cipi-old' && $zs['details'] === null && str_contains($zs['raw'], 'Cloudflare Zero Trust'), 'zt on an older Cipi: the text it prints for the same command, as before');
    $cli = new ScriptCli; $cli->by = ['zt status --json' => ['output' => "\n  Cloudflare Zero Trust\n  not enabled  —  cipi zt enable\n", 'exit_code' => 0, 'success' => true]];
    $zs = (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status();
    ok($zs['enabled'] === false && $zs['tunnel'] === null, 'zt off on an older Cipi');
    $zs = $Z::fromJson(['enabled' => false, 'tunnel' => null]);
    ok($zs['enabled'] === false && $zs['cloudflared'] === null && $zs['details'] === ['enabled' => false, 'tunnel' => null], 'zt off in JSON');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(version_compare($spec['info']['version'], '1.46.0', '>=') && isset($spec['components']['schemas']['ZtStatusResponse']['properties']['data']['properties']['details']), 'OpenAPI ≥ 1.46.0: details on GET /zt');

    echo "--- 1.47.0 (Cipi 5.17.0): page cache, Octane PHP, Valkey per app, notification settings\n";
    foreach (['CipiPageCacheService', 'PageCacheRefusedException', 'CipiValkeyCliService', 'ValkeyRefusedException'] as $c) { require_once $src . $c . '.php'; }
    $P = 'CipiApi\Services\CipiPageCacheService';
    $parser = new CipiApi\Services\CipiOutputParser;
    $cstat = ['app' => 'blog', 'supported' => true, 'kind' => 'fastcgi', 'enabled' => true, 'active' => true, 'ttl' => '10m', 'ttl_seconds' => 600, 'size' => '256m', 'clear_on_deploy' => true, 'files' => 12, 'bytes' => 4096, 'path' => '/var/cache/nginx/cipi/blog', 'suspended' => false, 'clear_command' => 'sudo /usr/local/bin/cipi-cache-clear blog'];
    $okJson = fn (array $j) => ['output' => "sudo: unable to resolve host x\n" . json_encode($j, JSON_PRETTY_PRINT), 'exit_code' => 0, 'success' => true];
    foreach (['cache --json', "cache 'blog' status --json", "cache 'blog' on --ttl='10m' --size='256m' --no-deploy-clear", "cache 'blog' off", "cache 'blog' clear", "frankenphp php 'shop' --json", "frankenphp php 'shop' '8.5' --yes", "frankenphp restart 'shop'", 'notification timezone --json', "notification timezone 'Europe/Rome' --json", "notification server-name 'production' --json", 'valkey list --json', "valkey isolate 'shop' --yes", 'valkey isolate --all --yes', "valkey share 'shop' --yes --no-copy", "valkey restart 'shop'", 'valkey flush-shared --yes'] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allowed: cipi {$c}");
    }
    ok(! (new FakeCli)->commandIsPermitted('valkey flush-shared --force --yes') && ! (new FakeCli)->commandIsPermitted('valkey list') && ! (new FakeCli)->commandIsPermitted("frankenphp use 'shop' x"), 'not allowed: flush-shared --force, a valkey list that is not JSON, frankenphp use');

    $cli = new ScriptCli; $cli->by = ["cache 'blog' status --json" => $okJson($cstat), 'cache --json' => $okJson(['apps' => [$cstat, ['app' => 'spa', 'supported' => false] + $cstat]])];
    $pc = new $P($cli, new FakeVersion('5.17.0'), $parser);
    ok($pc->show('blog')['ttl_seconds'] === 600 && $pc->show('blog')['clear_command'] === 'sudo /usr/local/bin/cipi-cache-clear blog', 'page cache: the status, decoded past a sudo line');
    ok(count($pc->list()['apps']) === 2 && end($cli->ran) === 'cache --json', 'page cache: the list of every app');
    $pc->update('blog', ['enabled' => true, 'ttl' => '1h', 'size' => '2g', 'clear_on_deploy' => false]);
    ok(in_array("cache 'blog' on --ttl='1h' --size='2g' --no-deploy-clear", $cli->ran, true), 'page cache on: ttl, size and --no-deploy-clear, each quoted');
    $pc->update('blog', ['enabled' => true]);
    ok(in_array("cache 'blog' on", $cli->ran, true), 'page cache on with nothing else: what is stored stays');
    $pc->update('blog', ['enabled' => true, 'clear_on_deploy' => true]);
    ok(in_array("cache 'blog' on --deploy-clear", $cli->ran, true), 'clear_on_deploy true is --deploy-clear');
    $pc->update('blog', ['enabled' => false]);
    ok(in_array("cache 'blog' off", $cli->ran, true), 'page cache off');
    ok($pc->inputError(['enabled' => false, 'ttl' => '10m']) !== null && $pc->inputError(['enabled' => false]) === null && $pc->inputError(['enabled' => false, 'ttl' => null, 'size' => '']) === null, 'ttl, size and clear_on_deploy only with enabled: true (null and empty count as not given)');
    ok($pc->inputError(['enabled' => true, 'ttl' => '10 minutes']) !== null && $pc->inputError(['enabled' => true, 'ttl' => '31d']) !== null && $pc->inputError(['enabled' => true, 'ttl' => '30d']) === null && $pc->inputError(['enabled' => true, 'ttl' => '0s']) !== null, 'ttl: s, m, h, d — one second to thirty days');
    ok($pc->inputError(['enabled' => true, 'size' => '8m']) !== null && $pc->inputError(['enabled' => true, 'size' => '101g']) !== null && $pc->inputError(['enabled' => true, 'size' => '100g']) === null && $pc->inputError(['enabled' => true, 'size' => '1G']) !== null, 'size: 16m to 100g');
    ok($P::ttlSeconds('90s') === 90 && $P::ttlSeconds('2h') === 7200 && $P::ttlSeconds('1d') === 86400 && $P::ttlSeconds('x') === null && $P::sizeValid('16m') && ! $P::sizeValid('15m'), 'ttlSeconds and sizeValid, as the CLI counts them');
    $cli->by = ["cache 'blog' clear" => ['output' => "\e[0;32m✓\e[0m Page cache of 'blog' emptied — 128 page(s); the next visit to each page runs PHP and caches it again", 'exit_code' => 0, 'success' => true]] + $cli->by;
    ok($pc->clear('blog')['cleared'] === 128 && $pc->clear('blog')['enabled'] === true, 'clear: the pages deleted, and the status after it');
    $cli->by = ["cache 'blog' clear" => ['output' => "[INFO] The page cache of 'blog' is off — nothing to empty", 'exit_code' => 0, 'success' => true]] + $cli->by;
    ok($pc->clear('blog')['cleared'] === 0, 'clear with the cache off: nothing deleted, no error');
    $pj = ['output' => "sudo: unable to resolve host x\n" . json_encode(['app' => 'blog', 'enabled' => true, 'purged' => 3, 'targets' => ['/hello/', '/news/*']]), 'exit_code' => 0, 'success' => true];
    $cli = new ScriptCli; $cli->by = ["cache 'blog' purge --json '/hello/' '/news/*'" => $pj];
    $pc18 = new $P($cli, new FakeVersion('5.18.0'), $parser);
    ok($pc18->purge('blog', ['/hello/', '/news/*', '/hello/']) === ['app' => 'blog', 'enabled' => true, 'purged' => 3, 'targets' => ['/hello/', '/news/*']] && end($cli->ran) === "cache 'blog' purge --json '/hello/' '/news/*'", 'purge: some pages, each quoted, once, and the files deleted');
    ok((new FakeCli)->commandIsPermitted("cache 'blog' purge --json '/hello/'"), 'allowed: cipi cache <app> purge');
    foreach (['hello', '/a b', "/x'", '/a*b', '/a?b=1', 'https://x.test', 'ftp://x.test/a', '/$(id)', "/a\n/b"] as $bad) {
        ok($P::purgeError([$bad]) !== null, 'purge refuses ' . json_encode($bad));
    }
    ok($P::purgeError(['/', '/blog/*', 'https://www.example.com/blog/post/', 'http://example.com:8080/x/', '/caff%C3%A8/']) === null && $P::purgeError([]) !== null && $P::purgeError(array_fill(0, 501, '/x')) !== null, 'purge takes a path, a prefix and a URL; not none, not 501');
    $before = count($cli->ran);
    ok(str_starts_with((string) thrown(fn () => $pc18->purge('blog', ['/ok', '/a id'])), 'CipiApi\Services\PageCacheRefusedException') && count($cli->ran) === $before, 'purge: a bad page is a 422 before anything runs');
    ok(str_contains((string) thrown(fn () => (new $P(new FakeCli, new FakeVersion('5.17.0'), $parser))->purge('blog', ['/x'])), 'needs Cipi 5.18.0+'), 'purge on an older core: refused, with the version it needs');
    $cli->by = ["cache 'blog' purge --json 'https://evil.test/x'" => ['output' => "[ERROR] Not a page of 'blog': https://evil.test/x — a path …", 'exit_code' => 1, 'success' => false]];
    ok(str_starts_with((string) thrown(fn () => $pc18->purge('blog', ['https://evil.test/x'])), "CipiApi\\Services\\PageCacheRefusedException: Not a page of 'blog'"), 'purge: a host that is not the app\'s is the server\'s 422');
    $cli = new ScriptCli; $cli->by = ["cache 'blog' on" => ['output' => "\e[0;31m[ERROR]\e[0m nginx refused the configuration — nothing changed\n  [emerg] \"fastcgi_cache\" zone \"cipi_blog\" is unknown", 'exit_code' => 1, 'success' => false]];
    $pc = new $P($cli, new FakeVersion('5.17.0'), $parser);
    ok(str_starts_with((string) thrown(fn () => $pc->update('blog', ['enabled' => true])), 'CipiApi\Services\PageCacheRefusedException: nginx refused the configuration'), 'nginx refusing the cache is a refusal (422), with the CLI\'s words');
    $cli->by = ["cache 'spa' on" => ['output' => "[ERROR] 'spa' is a Node app: its pages come from its own server", 'exit_code' => 1, 'success' => false]];
    ok(str_starts_with((string) thrown(fn () => $pc->update('spa', ['enabled' => true])), 'CipiApi\Services\PageCacheRefusedException'), 'a Node app is a refusal too');
    // The paths an app keeps out of its cache.
    $cli = new ScriptCli; $cli->by = ["cache 'blog' status --json" => $okJson($cstat + ['exclude' => ['/cart*'], 'exclude_max' => 50])];
    $pc = new $P($cli, new FakeVersion('5.17.0'), $parser);
    foreach (["cache 'blog' exclude set '/cart*,/feed'", "cache 'blog' exclude remove --all", "cache 'blog' on --exclude='/cart*,/feed'", "cache 'blog' on --exclude=''"] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allowed: cipi {$c}");
    }
    $pc->update('blog', ['enabled' => true, 'ttl' => '1h', 'exclude' => ['/cart*', 'feed', '/cart*', '/a**b']]);
    ok(in_array("cache 'blog' on --ttl='1h' --exclude='/cart*,/feed,/a*b'", $cli->ran, true), 'page cache on with exclude: the whole list in one quoted value, each path with its /, once');
    $pc->update('blog', ['enabled' => true, 'exclude' => []]);
    ok(in_array("cache 'blog' on --exclude=''", $cli->ran, true), 'an empty exclude with on: none of its own');
    $pc->update('blog', ['enabled' => true, 'exclude' => null]);
    ok(end($cli->ran) === "cache 'blog' status --json" && in_array("cache 'blog' on", $cli->ran, true), 'exclude null or left out: the list stays');
    ok($pc->exclude('blog', ['/my-account*', 'checkout'])['exclude'] === ['/cart*'] && in_array("cache 'blog' exclude set '/my-account*,/checkout'", $cli->ran, true), 'exclude alone: exclude set, and the status after it');
    $pc->exclude('blog', []);
    ok(in_array("cache 'blog' exclude remove --all", $cli->ran, true), 'an empty list alone: exclude remove --all');
    $X = fn (array $paths) => $P::excludeError($paths);
    ok($X(['/cart*', 'feed', '/shop/*/reviews', '/caff%C3%A8_1.0~x', '/']) === null, 'exclude: letters, digits, . _ ~ % - / and *');
    $badPaths = ['/a b', "/x';id", '/a;b', '/a"b', '/a$b', '/a{b}', '/a|b', '/(a)', '/a\\b', '/a?b=1', '/a,b', "/a\nb", '', '/' . str_repeat('a', 128)];
    ok(count(array_filter($badPaths, fn ($b) => $X([$b]) === null)) === 0 && $X([7]) !== null && $X([['/a']]) !== null, 'exclude: a space, a quote, ; $ { | ( \\ ? , a line break, an empty one, 129 characters, a number are refused');
    ok(str_contains((string) $X(['/*']), 'every page') && str_contains((string) $X(['*']), 'every page') && str_contains((string) $X(['/**']), 'every page'), 'exclude: /* is every page — the cache off, not a path');
    ok($X(array_map(fn ($i) => "/p{$i}", range(1, 50))) === null && str_contains((string) $X(array_map(fn ($i) => "/p{$i}", range(1, 51))), '50 paths at most'), 'exclude: 50 paths at most');
    $before = count($cli->ran);
    ok(str_starts_with((string) thrown(fn () => $pc->exclude('blog', ['/ok', '/a;rm -rf'])), 'CipiApi\Services\PageCacheRefusedException') && count($cli->ran) === $before, 'exclude: a path that is not one never reaches the CLI');
    ok($pc->inputError(['enabled' => false, 'exclude' => []]) !== null && $pc->inputError(['enabled' => false, 'exclude' => null]) === null && $pc->inputError(['enabled' => true, 'exclude' => ['/a;b']]) !== null && $pc->inputError(['enabled' => true, 'exclude' => ['/a*']]) === null, 'exclude in PUT /cache: with enabled true only, and checked');
    ok($P::excludeList(['a', '/a', '//b', '/c**d']) === ['/a', '/b', '/c*d'], 'excludeList: as the CLI keeps them');
    $cli->by = ["cache 'blog' exclude set" => ['output' => "[ERROR] nginx refused the configuration — nothing changed", 'exit_code' => 1, 'success' => false]];
    ok(str_starts_with((string) thrown(fn () => $pc->exclude('blog', ['/x'])), 'CipiApi\Services\PageCacheRefusedException: nginx refused'), 'exclude: nginx refusing is a 422 with its words');
    ok(str_contains((string) thrown(fn () => (new $P(new FakeCli, new FakeVersion('5.16.0'), $parser))->exclude('blog', ['/x'])), 'needs Cipi 5.17.0+'), 'exclude on an older core: refused before anything runs');
    $cli->by = ["cache 'blog' status" => ['output' => 'sudo: a password is required', 'exit_code' => 1, 'success' => false]];
    ok(str_contains((string) thrown(fn () => $pc->show('blog')), 'cipi api update'), 'sudoers older than the core: the message says what to run');
    ok(str_contains((string) thrown(fn () => (new $P(new FakeCli, new FakeVersion('5.16.0'), $parser))->show('blog')), 'needs Cipi 5.17.0+') && str_contains((string) thrown(fn () => (new $P(new FakeCli, new FakeVersion('5.16.0'), $parser))->update('blog', ['enabled' => true])), 'needs Cipi 5.17.0+'), 'page cache on an older core: refused before anything runs');

    $op = ['app' => 'shop', 'php' => '8.5', 'octane_php' => '8.6.0', 'build' => '1.14.0-php8.6.0-99137391', 'frankenphp' => '1.14.0', 'state' => 'mismatch', 'restart_pending' => false, 'available_php' => ['8.5', '8.6'], 'fix' => ['command' => 'cipi frankenphp php shop 8.5', 'why' => 'a build with PHP 8.5 is on this server']];
    $cli = new ScriptCli; $cli->by = ["frankenphp php 'shop' --json" => $okJson($op)];
    $fp = new CipiApi\Services\CipiFrankenPhpService($cli, new FakeVersion('5.17.0'));
    ok($fp->appPhp('shop')['state'] === 'mismatch' && $fp->appPhp('shop')['fix']['command'] === 'cipi frankenphp php shop 8.5' && $fp->appPhp('shop')['available_php'] === ['8.5', '8.6'], 'Octane: what answers requests, what runs the rest, and the fix for a mismatch');
    ok($fp->phpCommand('shop', '8.6') === "frankenphp php 'shop' '8.6' --yes" && $fp->restartCommand('shop') === "frankenphp restart 'shop'", 'Octane: the PHP by its number, and the restart');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiFrankenPhpService(new FakeCli, new FakeVersion('5.16.0')))->phpCommand('shop', '8.5')), 'needs Cipi 5.17.0+') && (new CipiApi\Services\CipiFrankenPhpService(new FakeCli, new FakeVersion('5.16.0')))->upgradeCommand('shop') !== '', 'Octane PHP on an older core: refused — the upgrade of 5.10.0 still goes');
    $cli->by = ["frankenphp php 'shop' --json" => ['output' => "sudo: a password is required", 'exit_code' => 1, 'success' => false]];
    ok(str_contains((string) thrown(fn () => $fp->appPhp('shop')), 'cipi api update'), 'Octane: sudoers older than the core');
    $po = new ReflectionMethod($parser, 'parseOctanePhp'); $po->setAccessible(true);
    ok($po->invoke($parser, "✓ 'shop' is on PHP 8.5: Octane on 1.14.0-php8.5.4-aa11bb22, Composer, artisan, cron and workers on /usr/bin/php8.5") === ['app' => 'shop', 'php' => '8.5', 'build' => '1.14.0-php8.5.4-aa11bb22', 'changed' => true], 'job octane-php: the app, its PHP and its build');
    ok($po->invoke($parser, "[INFO] 'shop' is on PHP 8.5 already — Octane on 1.14.0-php8.5.4-aa11bb22, the rest on /usr/bin/php8.5")['changed'] === false, 'job octane-php: already there');
    ok(($po->invoke($parser, "[ERROR] Octane did not come up\n[ERROR] 'shop' was not moved: it stays on PHP 8.5, Octane on x")['changed'] ?? null) === false, 'job octane-php: left where it was');
    ok($parser->parse('octane-restart', '✓ shop-octane restarted and answering') === ['app' => 'shop', 'restarted' => true] && $parser->parse('octane-restart', '[INFO] shop-octane is stopped (supervisorctl start shop-octane) — left as it is')['stopped'] === true, 'job octane-restart');

    $V = 'CipiApi\Services\CipiValkeyCliService';
    $vl = ['shared_port' => 6379, 'apps' => [['app' => 'shop', 'uses' => 'own', 'port' => 6401, 'instance' => 'running', 'memory' => '2.31M', 'keys' => 412], ['app' => 'blog', 'uses' => 'shared', 'port' => null, 'instance' => null, 'memory' => null, 'keys' => null], ['app' => 'crm', 'uses' => 'external', 'port' => null, 'instance' => null, 'memory' => null, 'keys' => null]]];
    $cli = new ScriptCli; $cli->by = ['valkey list --json' => $okJson($vl)];
    $vk = new $V($cli, new FakeVersion('5.17.0'), $parser);
    $l = $vk->list();
    ok($l['shared'] === ['blog'] && $l['isolated'] === 1 && $l['shared_port'] === 6379 && count($l['apps']) === 3, 'valkey: the list, who is still on the shared instance, how many have their own');
    ok($vk->app('shop')['port'] === 6401 && $vk->app('ghost') === null, 'valkey: one app of the list');
    ok($vk->isolateCommand('blog') === "valkey isolate 'blog' --yes" && $vk->isolateCommand(null) === 'valkey isolate --all --yes' && $vk->isolateCommand('blog', false) === "valkey isolate 'blog' --yes --no-copy" && $vk->shareCommand('shop') === "valkey share 'shop' --yes", 'valkey: isolate one or --all, share — always --yes, --no-copy when asked');
    $newPass = 'S3cretNewSharedPassw0rdThatMustNotLeak0000';
    $cli->by = ['valkey flush-shared --yes' => ['output' => "✓ Shared Valkey emptied\n\n✓ New Valkey password: {$newPass}\n⚠ SAVE THIS PASSWORD — shown only once", 'exit_code' => 0, 'success' => true]] + $cli->by;
    $fl = $vk->flushShared();
    ok($fl['flushed'] === true && ! str_contains(json_encode($fl), $newPass), 'flush-shared: done, and the new password is nowhere in the answer');
    $cli->by = ['valkey flush-shared --yes' => ['output' => "[ERROR] Still in use by: blog crm — move them first (cipi valkey isolate --all), or --force", 'exit_code' => 1, 'success' => false]] + $cli->by;
    $e = (string) thrown(fn () => $vk->flushShared());
    ok(str_starts_with($e, 'CipiApi\Services\ValkeyRefusedException') && str_contains($e, 'blog crm') && ! str_contains($e, '--force'), 'flush-shared while apps use it: refused, the apps named, --force not suggested');
    $cli->by = ['valkey flush-shared --yes' => ['output' => "✓ Shared Valkey emptied\n✓ New Valkey password: {$newPass}\nsed: cannot write", 'exit_code' => 1, 'success' => false]] + $cli->by;
    ok(! str_contains((string) thrown(fn () => $vk->flushShared()), $newPass), 'flush-shared failing half way: the output is not in the error either');
    $cli->by = ["valkey restart 'blog'" => ['output' => '[ERROR] Usage: cipi valkey restart <app>  (an app with its own instance — cipi valkey list)', 'exit_code' => 1, 'success' => false]] + $cli->by;
    ok(str_starts_with((string) thrown(fn () => $vk->restart('blog')), 'CipiApi\Services\ValkeyRefusedException'), 'restart of an app without its own instance: refused');
    ok(str_contains((string) thrown(fn () => (new $V(new FakeCli, new FakeVersion('5.16.0'), $parser))->list()), 'needs Cipi 5.17.0+'), 'valkey from the API on an older core: refused');
    $mv = $parser->parse('valkey-isolate', "✓ shop: own Valkey on 127.0.0.1:6401 — 412 key(s) copied\n✓ blog: own Valkey on 127.0.0.1:6402\n✓ 2 app(s) moved to their own instance\n[WARN] Left on the shared instance: crm old — see above");
    ok($mv['moved'][0] === ['app' => 'shop', 'uses' => 'own', 'port' => 6401, 'keys_copied' => 412] && $mv['moved'][1]['keys_copied'] === null && $mv['left'] === ['crm', 'old'] && $mv['shared_can_be_flushed'] === false, 'job valkey-isolate: who moved, with port and keys, and who was left');
    $mv = $parser->parse('valkey-isolate', "✓ blog: own Valkey on 127.0.0.1:6402 — 3 key(s) copied\n[INFO] No app uses the shared instance any more. It still holds the old keys");
    ok($mv['shared_can_be_flushed'] === true, 'job valkey-isolate: nobody left on the shared instance');
    ok($parser->parse('valkey-share', '✓ shop: back on the shared Valkey (127.0.0.1:6379)')['moved'][0] === ['app' => 'shop', 'uses' => 'shared', 'port' => 6379, 'keys_copied' => null], 'job valkey-share');

    $ns = ['timezone' => null, 'server_timezone' => 'Etc/UTC', 'server_name' => null, 'hostname' => 'vmi12334', 'now' => '2026-11-26 10:00:00 UTC'];
    $cli = new ScriptCli; $cli->by = ['notification timezone --json' => $okJson($ns), "notification timezone 'Europe/Rome' --json" => $okJson(['timezone' => 'Europe/Rome', 'now' => '2026-11-26 11:00:00 CET'] + $ns), "notification server-name 'production' --json" => $okJson(['timezone' => 'Europe/Rome', 'server_name' => 'production'] + $ns), 'notification timezone server --json' => $okJson($ns), 'notification server-name --clear --json' => $okJson($ns)];
    $nt = new CipiApi\Services\CipiNotificationsService($cli, new FakeVersion('5.17.0'));
    ok($nt->settings()['hostname'] === 'vmi12334' && $nt->settings()['timezone'] === null, 'notification settings: read');
    $r = $nt->updateSettings(['timezone' => 'Europe/Rome', 'server_name' => 'production']);
    ok($r['server_name'] === 'production' && $r['timezone'] === 'Europe/Rome' && in_array("notification timezone 'Europe/Rome' --json", $cli->ran, true) && in_array("notification server-name 'production' --json", $cli->ran, true), 'notification settings: time zone and name set, the answer is the settings after both');
    $nt->updateSettings(['timezone' => null, 'server_name' => '']);
    ok(in_array('notification timezone server --json', $cli->ran, true) && in_array('notification server-name --clear --json', $cli->ran, true), 'null or "" puts the server\'s own time zone and the hostname back');
    $cli->by["notification server-name 'eu west 1' --json"] = $okJson(['server_name' => 'eu west 1'] + $ns);
    $n = count($cli->ran); $nt->updateSettings(['server_name' => 'eu west 1']);
    ok(count($cli->ran) === $n + 1 && end($cli->ran) === "notification server-name 'eu west 1' --json", 'only what is given is changed; a name with spaces is one argument');
    ok($nt->settingsError([]) !== null && $nt->settingsError(['timezone' => 'Europe/Rome; rm -rf /']) !== null && $nt->settingsError(['timezone' => '../../etc/passwd']) !== null && $nt->settingsError(['timezone' => 'America/Argentina/Buenos_Aires']) === null && $nt->settingsError(['timezone' => 'UTC']) === null && $nt->settingsError(['timezone' => null]) === null, 'time zone: an IANA name, nothing a shell or a path reads');
    ok($nt->settingsError(['server_name' => '--clear']) !== null && $nt->settingsError(['server_name' => str_repeat('a', 41)]) !== null && $nt->settingsError(['server_name' => "prod\nSubject: x"]) !== null && $nt->settingsError(['server_name' => 'prod $(id)']) !== null && $nt->settingsError(['server_name' => 'production']) === null && $nt->settingsError(['server_name' => 'EU West 1.a_b-c']) === null, 'server name: letters, digits, spaces, dots, dashes, underscores; not an option, not a header');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiNotificationsService(new ScriptCli, new FakeVersion('5.16.0')))->settings()), 'needs Cipi 5.17.0+') && count((new CipiApi\Services\CipiNotificationsService(new ScriptCli, new FakeVersion('5.16.0')))->flags([])) === 0, 'notification settings on an older core: refused; the channels of 5.12.0 are not');

    $abil = (string) file_get_contents($src . 'CipiJobAbilities.php');
    ok(str_contains($abil, "'octane-php' => 'php-manage'") && str_contains($abil, "'octane-restart' => 'php-manage'") && str_contains($abil, "'valkey-isolate' => 'services-manage'") && str_contains($abil, "'valkey-share' => 'services-manage'"), 'the new job types have their ability');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    foreach ([
        "Route::get('/cache', [PageCacheController::class, 'list'])->middleware('ability:nginx-view')",
        "Route::get('/apps/{name}/cache', [PageCacheController::class, 'show'])->middleware('ability:nginx-view')",
        "Route::put('/apps/{name}/cache', [PageCacheController::class, 'update'])->middleware('ability:nginx-manage')",
        "Route::put('/apps/{name}/cache/exclude', [PageCacheController::class, 'exclude'])->middleware('ability:nginx-manage')",
        "Route::post('/apps/{name}/cache/clear', [PageCacheController::class, 'clear'])->middleware('ability:nginx-manage')",
        "Route::post('/apps/{name}/cache/purge', [PageCacheController::class, 'purge'])->middleware('ability:nginx-manage')",
        "Route::get('/apps/{name}/octane', [FrankenPhpController::class, 'appPhp'])->middleware('ability:php-view')",
        "Route::put('/apps/{name}/octane/php', [FrankenPhpController::class, 'switchPhp'])->middleware('ability:php-manage')",
        "Route::post('/apps/{name}/octane/restart', [FrankenPhpController::class, 'restart'])->middleware('ability:php-manage')",
        "Route::get('/valkey', [ValkeyController::class, 'list'])->middleware('ability:services-view')",
        "Route::post('/valkey/isolate', [ValkeyController::class, 'isolate'])->middleware('ability:services-manage')",
        "Route::post('/valkey/share', [ValkeyController::class, 'share'])->middleware('ability:services-manage')",
        "Route::post('/valkey/flush-shared', [ValkeyController::class, 'flushShared'])->middleware('ability:services-manage')",
        "Route::post('/valkey/{name}/restart', [ValkeyController::class, 'restart'])->middleware('ability:services-manage')",
        "Route::get('/notifications/settings', [NotificationController::class, 'settings'])->middleware('ability:notifications-view,smtp-view')",
        "Route::put('/notifications/settings', [NotificationController::class, 'updateSettings'])->middleware('ability:notifications-manage,smtp-manage')",
    ] as $line) {
        ok(str_contains($routes, $line), 'route: ' . substr($line, 7, strpos($line, ',') - 7));
    }
    ok(strpos($routes, "'/valkey/flush-shared'") < strpos($routes, "'/valkey/{name}/restart'"), 'the fixed /valkey paths come before /valkey/{name}/restart');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $sc = $spec['components']['schemas'];
    ok(version_compare($spec['info']['version'], '1.47.0', '>=') && isset($spec['paths']['/cache']['get'], $spec['paths']['/apps/{name}/cache']['get'], $spec['paths']['/apps/{name}/cache']['put'], $spec['paths']['/apps/{name}/cache/clear']['post'], $spec['paths']['/apps/{name}/cache/exclude']['put'], $sc['PageCacheExclude'], $sc['PageCache']['properties']['exclude'], $sc['PageCacheRequest']['properties']['exclude'], $spec['paths']['/apps/{name}/octane']['get'], $spec['paths']['/apps/{name}/octane/php']['put'], $spec['paths']['/apps/{name}/octane/restart']['post'], $spec['paths']['/valkey']['get'], $spec['paths']['/valkey/isolate']['post'], $spec['paths']['/valkey/share']['post'], $spec['paths']['/valkey/flush-shared']['post'], $spec['paths']['/valkey/{name}/restart']['post'], $spec['paths']['/notifications/settings']['get'], $spec['paths']['/notifications/settings']['put'], $sc['PageCache'], $sc['PageCacheRequest'], $sc['OctanePhp'], $sc['ValkeyList'], $sc['NotificationSettings'], $sc['JobResultOctanePhp'], $sc['JobResultValkeyMove']), 'OpenAPI 1.47.0: the new routes and schemas');
    $refs = []; array_walk_recursive($spec, function ($v, $k) use (&$refs) { if ($k === '$ref') { $refs[$v] = true; } });
    $missing = array_filter(array_keys($refs), function ($r) use ($spec) { $n = $spec; foreach (explode('/', substr($r, 2)) as $seg) { if (! isset($n[$seg])) { return true; } $n = $n[$seg]; } return false; });
    ok($missing === [], 'OpenAPI: every $ref points at something' . ($missing ? ': ' . implode(', ', $missing) : ''));
    $sud = '/home/claude/cipi/lib/cipi-api-sudoers.sh';
    if (is_file(getenv('CIPI_CORE_SUDOERS') ?: $sud)) {
        $sudoers = (string) file_get_contents(getenv('CIPI_CORE_SUDOERS') ?: $sud);
        ok(str_contains($sudoers, 'cipi cache *') && str_contains($sudoers, 'cipi valkey flush-shared --yes,') && str_contains($sudoers, 'cipi frankenphp php *') && str_contains($sudoers, 'cipi notification server-name *') && ! str_contains($sudoers, 'cipi valkey flush-shared *'), 'the core\'s sudoers carry what the API runs (flush-shared spelled out)');
    }

    echo "--- 1.48.0 (Cipi 5.18.0): the mesh network in GET /zt, who holds a firewall lock\n";
    $mesh = ['enabled' => true, 'provider' => 'tailscale', 'label' => 'Tailscale', 'connected' => true, 'state' => 'Running', 'ip' => '100.101.102.103',
        'fqdn' => 'web1.tail1234.ts.net', 'peers' => ['total' => 3, 'online' => 2], 'key_expiry' => null, 'lock' => ['ssh' => true, 'http' => false], 'warnings' => []];
    $zs = $Z::fromJson(['enabled' => false, 'tunnel' => null, 'mesh' => $mesh]);
    ok($zs['enabled'] === false && $zs['tunnel'] === null && $zs['lock_ssh'] === null && $zs['mesh'] === 'tailscale' && $zs['mesh_state'] === 'connected' && $zs['mesh_ip'] === '100.101.102.103',
        'zt: a mesh without Cloudflare — enabled stays Cloudflare\'s, mesh says tailscale, connected, its address');
    ok(($zs['details']['mesh']['lock'] ?? null) === ['ssh' => true, 'http' => false] && ($zs['details']['mesh']['peers']['online'] ?? null) === 2, 'zt: details.mesh is what the CLI says, whole');
    $zs = $Z::fromJson($zjson + ['mesh' => ['enabled' => true, 'provider' => 'netbird', 'connected' => false, 'state' => 'NeedsLogin', 'ip' => null]]);
    ok($zs['enabled'] === true && $zs['tunnel'] === 'cipi-mozart' && $zs['mesh'] === 'netbird' && $zs['mesh_state'] === 'disconnected' && $zs['mesh_ip'] === null, 'zt: Cloudflare and a mesh side by side; a mesh that is down has no address');
    $zs = $Z::fromJson(['enabled' => true, 'tunnel' => ['name' => 't'], 'mesh' => ['enabled' => false, 'provider' => null, 'active' => null]]);
    ok($zs['mesh'] === null && $zs['mesh_state'] === null && $zs['mesh_ip'] === null, 'zt: no mesh on');
    $zs = $Z::fromJson($zjson);
    ok(array_key_exists('mesh', $zs) && $zs['mesh'] === null && $zs['mesh_state'] === null, 'zt on Cipi 5.16/5.17 (no mesh in the JSON): the keys are there, null');
    $zs = $Z::fromJson(['enabled' => false, 'mesh' => ['enabled' => true, 'provider' => '', 'ip' => '']]);
    ok($zs['mesh'] === null && $zs['mesh_ip'] === null, 'zt: a mesh with no provider name is no mesh');
    $cli = new ScriptCli; $cli->by = ['zt status --json' => ['output' => $text, 'exit_code' => 0, 'success' => true]];
    $zs = (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status();
    ok(array_key_exists('mesh', $zs) && $zs['mesh'] === null && $zs['mesh_ip'] === null && $zs['tunnel'] === 'cipi-old', 'zt on a Cipi that prints text: mesh null, the rest as before');
    $raw2 = json_decode($raw, true); $raw2['zero_trust'] = ['lock_http' => true, 'lock_ssh' => true, 'by' => ['http' => ['cloudflare', 'tailscale'], 'ssh' => ['tailscale', ['x']]]];
    $cli2 = new FakeCli; $cli2->next = ['output' => json_encode($raw2), 'exit_code' => 0, 'success' => true];
    $st = (new $F($cli2, new FakeVersion('5.18.0'), new CipiApi\Services\CipiIpWhitelistService($cli2)))->status();
    ok($st['zero_trust'] === ['lock_http' => true, 'lock_ssh' => true, 'by' => ['http' => ['cloudflare', 'tailscale'], 'ssh' => ['tailscale']]], 'firewall status: who holds each lock, strings only');
    $perm = new CipiApi\Services\CipiCliService;
    // Cloudflare's side stays with the operator; of the mesh, only what the sudoers spell out.
    foreach (['zt enable --token=k', 'zt disable --yes', 'zt lock http --yes', 'zt lock ssh --yes', 'zt unlock http', 'zt hostname add shop', 'zt access set shop', 'zt reset',
        'zt tailscale disable', 'zt tailscale lock ssh', 'zt tailscale lock http', 'zt netbird ssh enable', 'zt tailscale up', 'zt headscale enable --auth-key=k'] as $c) {
        ok(! $perm->commandIsPermitted($c), "not whitelisted: {$c}");
    }
    ok($perm->commandIsPermitted('zt status --json'), 'zt status --json is what the API may run');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $zp = $spec['components']['schemas']['ZtStatusResponse']['properties']['data']['properties'];
    ok(version_compare($spec['info']['version'], '1.48.0', '>=') && isset($zp['mesh'], $zp['mesh_state'], $zp['mesh_ip']) && str_contains($zp['details']['description'], '`mesh`')
        && isset($spec['components']['schemas']['FirewallStatus']['properties']['zero_trust']['properties']['by']['properties']['ssh']), 'OpenAPI ≥ 1.48.0: mesh on GET /zt, by on the firewall locks');

    echo "--- the mesh from the panel (Cipi 5.18.0, ability zt-manage)\n";
    require_once $src . 'ZtRefusedException.php';
    require_once $src . 'CipiZtMeshService.php';
    $M = 'CipiApi\Services\CipiZtMeshService';
    $R = 'CipiApi\Services\ZtRefusedException';
    foreach (['zt tailscale enable --auth-key=k', 'zt netbird enable --setup-key=k', 'zt tailscale disable --yes', "zt tailscale disable --yes --via='100.64.0.2'", 'zt tailscale lock ssh --yes', "zt netbird lock http --yes --via='203.0.113.9'",
        'zt tailscale unlock ssh', 'zt netbird unlock http', 'zt tailscale ssh enable', 'zt tailscale ssh disable', "zt status --json --via='203.0.113.9'"] as $c) {
        ok($perm->commandIsPermitted($c), "whitelisted: {$c}");
    }
    $sud = getenv('CIPI_CORE_SUDOERS') ?: '/home/claude/cipi/lib/cipi-api-sudoers.sh';
    if (is_file($sud)) {
        $sudoers = (string) file_get_contents($sud);
        $missing = [];
        foreach (CipiApi\Services\CipiCliService::ALLOWED_COMMANDS as $a) {
            if (! str_starts_with($a, 'zt tailscale') && ! str_starts_with($a, 'zt netbird')) { continue; }
            $line = '/usr/local/bin/cipi ' . (str_ends_with($a, ' ') ? $a . '*' : $a) . ',';
            if (! str_contains($sudoers, $line)) { $missing[] = $a; }
        }
        ok($missing === [], 'every mesh command of the whitelist is a line of the core\'s sudoers' . ($missing ? ': ' . implode(' | ', $missing) : ''));
        ok(str_contains($sudoers, 'cipi zt tailscale disable --yes *,') && str_contains($sudoers, 'cipi zt netbird lock http --yes *,') && ! str_contains($sudoers, 'cipi zt tailscale lock ssh --yes *') && ! str_contains($sudoers, 'cipi zt tailscale *') && ! str_contains($sudoers, 'cipi zt netbird ssh'),
            'sudoers: --via only where it is read (leave, lock http); lock ssh takes nothing more; no wildcard over the mesh; no NetBird SSH');
    }
    $J = fn (array $i) => $M::joinError($i);
    ok($J(['provider' => 'tailscale', 'key' => 'tskey-auth-kABC123CNTRL-xyz']) === null && $J(['provider' => 'netbird', 'key' => 'A1B2C3D4-E5F6-7890-ABCD-EF1234567890']) === null, 'join: an auth key, a setup key');
    ok($J(['provider' => 'tailscale']) === null && $J(['provider' => 'netbird', 'key' => '']) === null, 'join without a key: a client already connected is taken as it is');
    ok(str_contains((string) $J(['provider' => 'zerotier', 'key' => 'abcdefgh']), 'tailscale or netbird') && str_contains((string) $J([]), 'tailscale or netbird'), 'join: tailscale or netbird, nothing else');
    foreach (["tskey'; id", 'short', 'has space key', 'a"b"cdefgh', "tskey-\nx-abcdef", 'tskey$(id)x', 'tskey`id`xx'] as $bad) {
        ok(str_contains((string) $J(['provider' => 'tailscale', 'key' => $bad]), 'does not look like a key'), 'join: not a key ' . json_encode($bad));
    }
    ok(str_contains((string) $J(['provider' => 'tailscale', 'key' => 'tskey-abcdef', 'hostname' => 'web_1']), 'Not a hostname') && $J(['provider' => 'tailscale', 'key' => 'tskey-abcdef', 'hostname' => 'web-1']) === null, 'join: a hostname is letters, digits and -');
    ok(str_contains((string) $J(['provider' => 'tailscale', 'key' => 'tskey-abcdef', 'control_url' => 'ftp://x']), 'coordination server') && str_contains((string) $J(['provider' => 'netbird', 'key' => 'abcdefgh', 'control_url' => "https://nb.test'; id"]), 'coordination server')
        && $J(['provider' => 'tailscale', 'key' => 'tskey-abcdef', 'control_url' => 'https://headscale.example.com:8443']) === null && $J(['provider' => 'netbird', 'key' => 'abcdefgh', 'control_url' => 'https://netbird.example.com/']) === null, 'join: a control URL is http(s)://host[:port]');
    ok($M::tags('cipi, tag:prod ,cipi') === ['tag:cipi', 'tag:prod'] && $M::tags(['a', 'tag:b']) === ['tag:a', 'tag:b'] && $M::tags(null) === [] && $M::tags('') === [] && $M::tags('ok,no way') === null && $M::tags([['x']]) === null && $M::tags("a';id") === null, 'tags: a list or a,b — tag: added, doubles dropped; a bad one is refused');
    ok(str_contains((string) $J(['provider' => 'tailscale', 'key' => 'tskey-abcdef', 'tags' => 'no way']), 'Not a tag'), 'join: a tag that is not one');
    foreach (['tags' => 'cipi', 'ssh' => true, 'reauth' => true] as $f => $v) {
        ok(str_contains((string) $J(['provider' => 'netbird', 'key' => 'abcdefgh', $f => $v]), "'{$f}' is Tailscale's"), "join NetBird: {$f} is Tailscale's");
    }
    ok(str_contains((string) $J(['provider' => 'tailscale', 'reauth' => true]), 'needs a key') && $J(['provider' => 'tailscale', 'reauth' => true, 'key' => 'tskey-abcdef']) === null, 'join: reauth needs a key');
    ok($M::joinCommand(['provider' => 'tailscale', 'key' => 'tskey-auth-k1', 'hostname' => 'web1', 'control_url' => 'https://hs.example.com', 'tags' => ['cipi', 'tag:prod'], 'direct' => true, 'accept_dns' => true, 'accept_routes' => true, 'ssh' => true, 'reauth' => true])
        === "zt tailscale enable --auth-key='tskey-auth-k1' --hostname='web1' --login-server='https://hs.example.com' --tags='tag:cipi,tag:prod' --direct --accept-dns --accept-routes --ssh --reauth", 'join Tailscale: every flag, values quoted');
    ok($M::joinCommand(['provider' => 'netbird', 'key' => 'A1B2C3D4-E5F6', 'hostname' => 'web1', 'control_url' => 'https://nb.example.com', 'direct' => false, 'accept_dns' => '0', 'ssh' => true, 'tags' => 'x'])
        === "zt netbird enable --setup-key='A1B2C3D4-E5F6' --hostname='web1' --management-url='https://nb.example.com'", 'join NetBird: its own flag names; nothing of Tailscale\'s, nothing that is off');
    ok($M::joinCommand(['provider' => 'tailscale']) === 'zt tailscale enable --adopt' && $perm->commandIsPermitted('zt tailscale enable --adopt') && ! $perm->commandIsPermitted('zt tailscale enable')
        && $M::joinCommand(['provider' => 'netbird', 'key' => '', 'hostname' => 'web1']) === "zt netbird enable --adopt --hostname='web1'", 'join without a key: --adopt, so the CLI takes a connected client and never waits for a key; the bare command is not one the API runs');

    $meshOn = fn (string $p, array $more = []) => ['zt status' => ['output' => json_encode(['enabled' => false, 'tunnel' => null, 'mesh' => ['enabled' => true, 'provider' => $p, 'connected' => true, 'ip' => '100.64.0.7'] + $more]), 'exit_code' => 0, 'success' => true]];
    $meshOff = ['zt status' => ['output' => json_encode(['enabled' => false, 'tunnel' => null, 'mesh' => ['enabled' => false, 'provider' => null]]), 'exit_code' => 0, 'success' => true]];
    $mk = function (array $by, string $v = '5.18.0') use ($M, $Z) {
        $cli = new ScriptCli; $cli->by = $by;
        return [new $M($cli, new FakeVersion($v), new $Z($cli, new CipiApi\Services\CipiOutputParser), new CipiApi\Services\CipiIpWhitelistService($cli)), $cli];
    };
    [$ms, $cli] = $mk($meshOff, '5.17.2');
    foreach (['join' => fn () => $ms->join(['provider' => 'tailscale', 'key' => 'tskey-abcdef']), 'leave' => fn () => $ms->leave(''), 'lock' => fn () => $ms->lock('ssh', ''), 'unlock' => fn () => $ms->unlock('ssh'), 'ssh' => fn () => $ms->providerSsh(true)] as $what => $f) {
        $e = (string) thrown($f);
        ok(str_starts_with($e, 'RuntimeException: The mesh network from the panel needs Cipi 5.18.0+'), "an older core: {$what} is refused before anything runs");
    }
    ok($cli->ran === [], 'an older core: nothing ran');
    [$ms, $cli] = $mk($meshOff);
    ok($ms->clientIp('::ffff:203.0.113.9') === '203.0.113.9' && $ms->clientIp('100.64.0.2') === '100.64.0.2' && $ms->clientIp('fd7a:115c:a1e0::1') === 'fd7a:115c:a1e0::1' && $ms->clientIp("1.2.3.4'; id") === '' && $ms->clientIp(null) === '' && $ms->clientIp('unix:') === '', 'the caller\'s address: an IP as it is, anything else nothing');
    ok($ms->provider() === null, 'no mesh: provider is null');
    foreach (['leave' => fn () => $ms->leave('1.2.3.4'), 'lock' => fn () => $ms->lock('http', '1.2.3.4'), 'unlock' => fn () => $ms->unlock('http'), 'ssh' => fn () => $ms->providerSsh(true)] as $what => $f) {
        ok(thrown($f) === $R . ': This server is on no mesh network', "no mesh: {$what} has nothing to work on");
    }
    $cli->ran = [];
    $cli->by = ['zt tailscale enable' => ['output' => "\e[0;36m→\e[0m Installing Tailscale...\n\e[0;32m✓\e[0m Tailscale: web1 is on the network as 100.64.0.7", 'exit_code' => 0, 'success' => true]] + $meshOff;
    $out = $ms->join(['provider' => 'tailscale', 'key' => 'tskey-auth-k1', 'hostname' => 'web1']);
    ok($cli->ran === ["zt tailscale enable --auth-key='tskey-auth-k1' --hostname='web1'"] && $out === "Installing Tailscale...\nTailscale: web1 is on the network as 100.64.0.7", 'join: one command; what the CLI said, without colours');
    $cli->by = ['zt netbird enable' => ['output' => "\e[0;31m[ERROR]\e[0m The setup key A1B2C3D4-E5F6-7890 was refused by the management server", 'exit_code' => 1, 'success' => false]] + $meshOff;
    $e = (string) thrown(fn () => $ms->join(['provider' => 'netbird', 'key' => 'A1B2C3D4-E5F6-7890']));
    ok($e === $R . ': The setup key [key] was refused by the management server', 'a refused join: the CLI\'s words — and never the key, even if it repeats it');
    ok(str_contains((string) thrown(fn () => $ms->join(['provider' => 'netbird', 'key' => 'abcdefgh', 'ssh' => true])), "'ssh' is Tailscale's"), 'join validates again by itself: nothing runs on a bad request');

    [$ms, $cli] = $mk($meshOn('tailscale'));
    ok($ms->provider() === 'tailscale', 'provider: the mesh the server is on');
    $cli->ran = []; $ms->lock('ssh', '203.0.113.9');
    ok(end($cli->ran) === 'zt tailscale lock ssh --yes', 'lock ssh: nothing more than --yes (it is not the panel\'s way in)');
    $ms->lock('http', '203.0.113.9');
    ok(end($cli->ran) === "zt tailscale lock http --yes --via='203.0.113.9'", 'lock http: where the caller comes from goes with it, last');
    $ms->lock('http', '');
    ok(end($cli->ran) === 'zt tailscale lock http --yes', 'lock http with no address to give: the CLI then takes the caller for unknown, and refuses');
    $ms->lock('http', '127.0.0.1', '198.51.100.7');
    ok(end($cli->ran) === "zt tailscale lock http --yes --via='127.0.0.1' --client='198.51.100.7'", 'lock http from a panel on this server: the address of the person at it too');
    $ms->lock('ssh', '127.0.0.1', '198.51.100.7');
    ok(end($cli->ran) === 'zt tailscale lock ssh --yes', 'lock ssh never carries an address');
    $ms->unlock('ssh'); ok(end($cli->ran) === 'zt tailscale unlock ssh', 'unlock ssh');
    $ms->unlock('http'); ok(end($cli->ran) === 'zt tailscale unlock http', 'unlock http');
    $ms->leave('100.64.0.2'); ok(end($cli->ran) === "zt tailscale disable --yes --via='100.64.0.2'", 'leave: --yes and the caller\'s address');
    $ms->providerSsh(true); ok(end($cli->ran) === 'zt tailscale ssh enable', 'Tailscale SSH on');
    $ms->providerSsh(false); ok(end($cli->ran) === 'zt tailscale ssh disable', 'Tailscale SSH off');
    ok(thrown(fn () => $ms->lock('rdp', '')) === $R . ": 'port' is ssh or http" && thrown(fn () => $ms->unlock('22')) === $R . ": 'port' is ssh or http", 'a port that is neither ssh nor http');
    ok(! array_filter($cli->ran, fn ($c) => str_contains($c, '--force')), 'nothing the API runs carries --force');
    $cli->by = ['zt tailscale lock ssh' => ['output' => "\e[0;31m[ERROR]\e[0m Nobody has signed in over SSH through Tailscale yet. Do it once from a device of the network (ssh cipi@100.64.0.7): that login is the proof that it works, and then the port can be closed.", 'exit_code' => 1, 'success' => false]] + $meshOn('tailscale');
    $e = (string) thrown(fn () => $ms->lock('ssh', '203.0.113.9'));
    ok(str_starts_with($e, $R . ': Nobody has signed in over SSH through Tailscale yet.') && str_contains($e, 'ssh cipi@100.64.0.7'), 'a refused lock: the CLI\'s reason, whole');
    $cli->by = ['zt tailscale disable' => ['output' => '', 'exit_code' => 1, 'success' => false]] + $meshOn('tailscale');
    ok(thrown(fn () => $ms->leave('')) === $R . ': cipi zt tailscale disable failed', 'a failure that says nothing still says what failed');

    [$ms, $cli] = $mk($meshOn('netbird'));
    $cli->ran = []; $ms->lock('http', '100.64.0.2'); $ms->leave('::1');
    ok($cli->ran[1] === "zt netbird lock http --yes --via='100.64.0.2'" && $cli->ran[3] === "zt netbird disable --yes --via='::1'", 'NetBird: the same commands under its own name');
    $n = count($cli->ran);
    ok(str_contains((string) thrown(fn () => $ms->providerSsh(true)), "NetBird's own SSH server is not turned on by Cipi") && ! array_filter(array_slice($cli->ran, $n), fn ($c) => ! str_starts_with($c, 'zt status')), 'NetBird: its SSH server is not Cipi\'s to turn on — nothing runs');

    $cli = new ScriptCli; $cli->by = $meshOn('tailscale', ['panel' => ['via' => 'public', 'from' => '203.0.113.9', 'blocked' => ['lock_ssh' => null, 'lock_http' => 'The panel reaches this server\'s API on its public address', 'disable' => null]]]);
    $zs = (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status('203.0.113.9');
    ok($cli->ran === ["zt status --json --via='203.0.113.9'"] && ($zs['details']['mesh']['panel']['via'] ?? null) === 'public' && str_starts_with((string) $zs['details']['mesh']['panel']['blocked']['lock_http'], 'The panel reaches'), 'status with the caller\'s address: what the panel may do from there, as the CLI says it');
    $cli->ran = []; (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status(); (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status('');
    ok($cli->ran === ['zt status --json', 'zt status --json'], 'status without an address: the command as it always was');
    $cli->ran = []; (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status('127.0.0.1', '198.51.100.7'); (new $Z($cli, new CipiApi\Services\CipiOutputParser))->status(null, '198.51.100.7');
    ok($cli->ran === ["zt status --json --via='127.0.0.1' --client='198.51.100.7'", "zt status --json --client='198.51.100.7'"] && $perm->commandIsPermitted($cli->ran[0]), 'status from a panel on this server: the browser\'s address goes too');

    $routes = (string) file_get_contents($root . '/routes/api.php');
    foreach ([
        "Route::get('/zt', [ZtController::class, 'status'])->middleware('ability:zt-view')",
        "Route::post('/zt/mesh', [ZtMeshController::class, 'join'])->middleware('ability:zt-manage')",
        "Route::delete('/zt/mesh', [ZtMeshController::class, 'leave'])->middleware('ability:zt-manage')",
        "Route::post('/zt/mesh/lock', [ZtMeshController::class, 'lock'])->middleware('ability:zt-manage')",
        "Route::delete('/zt/mesh/lock', [ZtMeshController::class, 'unlock'])->middleware('ability:zt-manage')",
        "Route::put('/zt/mesh/ssh', [ZtMeshController::class, 'ssh'])->middleware('ability:zt-manage')",
    ] as $line) {
        ok(str_contains($routes, $line), 'route: ' . substr($line, 7, strpos($line, ',') - 7));
    }
    ok(substr_count($routes, 'ability:zt-manage') === 5 && ! preg_match('/zt\/mesh.*ability:zt-view/', $routes), 'every change of the mesh needs zt-manage; zt-view only reads');
    $cfg = (string) file_get_contents($root . '/config/cipi.php');
    ok(str_contains($cfg, "'zt-manage' => ") && str_contains($cfg, "'zt-view' => 'View Zero Trust status"), 'abilities: zt-manage is one; zt-view reads both sides');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/ZtMeshController.php');
    ok(! str_contains($ctl, 'dispatch(') && ! str_contains($ctl, 'CipiJob') && str_contains($ctl, "'key' => 'nullable|string|max:512'") && substr_count($ctl, '], 422)') === 2 && str_contains($ctl, '], 503)'), 'the controller: synchronous (a key never reaches the jobs table); 422 for a refusal, 503 for an older core');
    ok(str_contains($ctl, "'client' => 'nullable|ip'") && str_contains((string) file_get_contents($root . '/src/Http/Controllers/ZtController.php'), "\$request->query('client')"), 'the browser\'s address is an IP or nothing, on the lock and on the status');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $sc = $spec['components']['schemas'];
    ok(is_array($spec) && isset($spec['paths']['/zt/mesh']['post'], $spec['paths']['/zt/mesh']['delete'], $spec['paths']['/zt/mesh/lock']['post'], $spec['paths']['/zt/mesh/lock']['delete'], $spec['paths']['/zt/mesh/ssh']['put'], $sc['ZtMeshJoinRequest'], $sc['ZtMeshLockRequest'], $sc['ZtMeshSshRequest'], $sc['ZtMeshChangeResponse']), 'OpenAPI: the five routes of the mesh and their schemas');
    ok(str_contains(json_encode($spec['paths']['/zt/mesh']['post']), 'zt-manage') && str_contains(json_encode($spec['paths']['/zt/mesh/lock']['post']), 'zt-manage') && in_array('Zero Trust', array_column($spec['tags'], 'name'), true) && isset($spec['paths']['/zt/mesh']['post']['responses']['422'], $spec['paths']['/zt/mesh']['post']['responses']['503'], $sc['ZtMeshLockRequest']['properties']['client']) && ($spec['paths']['/zt']['get']['parameters'][0]['name'] ?? null) === 'client', 'OpenAPI: zt-manage, 422 and 503 on a change; client on the lock and on the status');
    $refs = []; array_walk_recursive($spec, function ($v, $k) use (&$refs) { if ($k === '$ref') { $refs[$v] = true; } });
    $missing = array_filter(array_keys($refs), function ($r) use ($spec) { $n = $spec; foreach (explode('/', substr($r, 2)) as $seg) { if (! isset($n[$seg])) { return true; } $n = $n[$seg]; } return false; });
    ok($missing === [], 'OpenAPI: every $ref still points at something' . ($missing ? ': ' . implode(', ', $missing) : ''));

    echo "--- deploy config: the two clocks of a deploy, and a Node app's options (Cipi 5.18.0)\n";
    require_once $root . '/src/Services/CipiAppDeployConfigService.php';
    $DCS = CipiApi\Services\CipiAppDeployConfigService::class;
    $dcApps = new class(new FakeVersion('5.18.0')) extends CipiApi\Services\CipiValidationService {
        public function getApps(): array { return ['shop' => ['php' => '8.5'], 'front' => ['custom' => true, 'runtime' => 'node'], 'static' => ['custom' => true]]; }
    };
    $dcCli = new FakeCli;
    $dcCli->next = ['output' => "\e[32m✓\e[0m Deploy config updated for shop (deploy.php regenerated)\n{\"app\":\"shop\",\"keep_releases\":5,\"build_timeout\":2700,\"step_timeout\":600}", 'exit_code' => 0, 'success' => true];
    $dc = new $DCS($dcCli, $dcApps, new FakeVersion('5.18.0'));
    ok($dc->buildFlags(['build_timeout' => 2700, 'step_timeout' => '600']) === ["--build-timeout='2700'", "--step-timeout='600'"] && $dc->buildFlags(['build_timeout' => null, 'keep_releases' => 3]) === ["--keep-releases='3'"],
        'build_timeout and step_timeout become the CLI\'s flags, in seconds; null leaves one alone');
    $refused = 0;
    foreach ([['build_timeout' => 59], ['build_timeout' => 3601], ['build_timeout' => '1800; id'], ['build_timeout' => 12.5], ['build_timeout' => true], ['step_timeout' => 1801], ['step_timeout' => 'abc'], ['step_timeout' => [300]]] as $bad) {
        try { $dc->buildFlags($bad); } catch (InvalidArgumentException $e) { $refused += (int) str_contains($e->getMessage(), 'must be a number of seconds between'); }
    }
    ok($refused === 8, 'out of bounds (60-3600, 60-1800), a fraction, a word, a command, a boolean, a list: each refused before the CLI is asked');
    $data = $dc->update('shop', ['build_timeout' => 2700, 'step_timeout' => 600]);
    ok($dcCli->ran === ["app deploy-config 'shop' --build-timeout='2700' --step-timeout='600' --json"] && $data['build_timeout'] === 2700 && $data['step_timeout'] === 600, 'update: one CLI call, and the answer is the config after it');
    $dcCli->ran = [];
    $dcCli->next = ['output' => '{"app":"front","runtime":"node","keep_releases":5,"predeploy_snapshot":false,"build_timeout":900,"step_timeout":300}', 'exit_code' => 0, 'success' => true];
    ok($dc->show('front')['runtime'] === 'node' && $dc->update('front', ['build_timeout' => 900, 'keep_releases' => 5, 'migrate' => null])['build_timeout'] === 900
        && $dcCli->ran === ["app deploy-config 'front' --json", "app deploy-config 'front' --keep-releases='5' --build-timeout='900' --json"], 'a Node app has deploy options too: keep_releases, predeploy_snapshot and the two clocks');
    $msg = ''; try { $dc->update('front', ['migrate' => false, 'build_timeout' => 900]); } catch (InvalidArgumentException $e) { $msg = $e->getMessage(); }
    ok(str_contains($msg, "'front' is a Node app") && str_contains($msg, 'not migrate') && count($dcCli->ran) === 2, 'an artisan option sent to a Node app is refused by name, and nothing runs');
    $msg = ''; try { $dc->show('static'); } catch (RuntimeException $e) { $msg = $e->getMessage(); }
    ok(str_contains($msg, 'custom app'), 'a classic custom app has no recipe, as before');
    $oldCli = new FakeCli; $old = new $DCS($oldCli, $dcApps, new FakeVersion('5.17.0'));
    $msgs = [];
    foreach ([fn () => $old->update('shop', ['step_timeout' => 600]), fn () => $old->show('front')] as $call) { try { $call(); } catch (RuntimeException $e) { $msgs[] = $e->getMessage(); } }
    ok(count($msgs) === 2 && str_contains($msgs[0], 'step_timeout needs Cipi 5.18.0+') && str_contains($msgs[1], 'Node app need Cipi 5.18.0+') && $oldCli->ran === [], 'an older core is told so (503) instead of taking a flag for nothing');
    $oldCli->next = ['output' => '{"app":"shop","keep_releases":3}', 'exit_code' => 0, 'success' => true];
    ok($old->update('shop', ['keep_releases' => 3])['keep_releases'] === 3, '…and what it always knew still goes through');
    $dctl = (string) file_get_contents($root . '/src/Http/Controllers/DeployConfigController.php');
    ok(str_contains($dctl, "'build_timeout' => 'nullable|integer|min:60|max:3600'") && str_contains($dctl, "'step_timeout' => 'nullable|integer|min:60|max:1800'"), 'the controller validates both');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $dcProps = $spec['components']['schemas']['DeployConfigUpdateRequest']['properties'];
    ok(($dcProps['build_timeout']['maximum'] ?? 0) === 3600 && ($dcProps['step_timeout']['maximum'] ?? 0) === 1800 && str_contains($spec['paths']['/apps/{name}/deploy-config']['put']['description'], 'Node app'), 'OpenAPI: the two fields, their bounds, the Node app');

    echo "--- POST /api/apps: db — a database made with a custom or a Node app (Cipi 5.18.0)\n";
    $v518 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.18.0'));
    ok($v518->appDbError(null, 'custom') === null && $v518->appDbError('', 'laravel') === null && $v518->appDbError('wpblog', 'custom') === null && $v518->appDbError('front_db', 'node') === null, 'no db, or a name for a custom or a Node app: nothing to say');
    ok(str_contains((string) $v518->appDbError('extra', 'laravel'), 'a Laravel app is created with its own database'), 'a Laravel app has its own database: db is refused');
    $badDb = 0; foreach (['WP', '1abc', 'a', 'bad-name', 'x; id', "it's", str_repeat('a', 65)] as $n) { $badDb += (int) str_contains((string) $v518->appDbError($n, 'custom'), "Invalid db '"); }
    ok($badDb === 7, 'a name that is not a database name never reaches the command line');
    ok(str_contains((string) (new CipiApi\Services\CipiValidationService(new FakeVersion('5.17.0')))->appDbError('wpblog', 'custom'), "'db' needs Cipi 5.18.0+"), 'an older core is told so instead of creating an app without its database');
    $actl = (string) file_get_contents($root . '/src/Http/Controllers/AppController.php');
    ok(str_contains($actl, "'db' => 'nullable|string|max:64',") && str_contains($actl, "\$this->validator->appDbError(\$validated['db'], \$phpFw ?? (\$isNodeRequest ? 'node' : (\$request->boolean('custom') ? 'custom' : 'laravel')))")
        && str_contains($actl, "str_contains(\$err, 'needs Cipi') ? 503 : 422") && (bool) preg_match('/if \(! \$withDb\) \{\s+unset\(\$validated\[\'engine\'\]\);/', $actl),
        'the controller: checked before the job; 503 for an older core, 422 otherwise; engine kept for a custom app only with db');
    $mcpCreate = (string) file_get_contents($root . '/src/Mcp/Tools/AppCreateTool.php');
    ok(str_contains($mcpCreate, "\$this->validator->appDbError(\$db, \$phpFw ?? (\$isNode ? 'node' : (\$custom ? 'custom' : 'laravel')))") && str_contains($mcpCreate, "\$params['db'] = \$db;") && str_contains($mcpCreate, "'db' => \$schema->string()"), 'MCP AppCreate: the same field, the same checks');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(($spec['components']['schemas']['AppCreateRequest']['properties']['db']['pattern'] ?? '') === '^[a-z][a-z0-9_]{1,63}$', 'OpenAPI: db on AppCreateRequest');
    $parser = (string) file_get_contents($root . '/src/Services/CipiOutputParser.php');
    ok((bool) preg_match('/Database\s+(\S+)\s*\/\s*(\S+)/', "  Database    wpblog / s3cr3tPASS  (MariaDB)", $dbm) && $dbm[1] === 'wpblog' && $dbm[2] === 's3cr3tPASS' && str_contains($parser, "preg_match('/Database\\s+(\\S+)\\s*\\/\\s*(\\S+)/'"), "the job result carries the database's name and password: the CLI prints them on the line the parser reads");

    echo "--- moving apps to another server (cipi sync, Cipi 5.18.0, ability sync-manage)\n";
    require_once $root . '/src/Services/SyncUnsupportedException.php';
    require_once $root . '/src/Services/CipiSyncService.php';
    $SY = CipiApi\Services\CipiSyncService::class;
    $mkKey = fn (string $type, string $comment = 'cipi@fra1') => $type . ' ' . base64_encode(pack('N', strlen($type)) . $type . pack('N', 32) . random_bytes(32)) . ($comment !== '' ? ' ' . $comment : '');
    $kSrc = $mkKey('ssh-ed25519');
    ok($SY::normalizeKey("  {$kSrc}\n") === $kSrc && $SY::normalizeKey($mkKey('ssh-ed25519', '')) !== null && $SY::normalizeKey($mkKey('ecdsa-sha2-nistp256', 'ops@laptop')) !== null, 'a public key: a type, the key, at most a comment');
    $bad = ['', 'ssh-ed25519', 'ssh-ed25519 AAAA', "{$kSrc}\ncommand=\"id\" {$kSrc}", 'command="id" ' . $kSrc, 'from="*" ' . $kSrc, $kSrc . ' extra words', str_replace('ssh-ed25519 ', 'ssh-rsa ', $kSrc), 'ssh-ed25519 ' . base64_encode(random_bytes(51)) . ' x', $kSrc . ';id', $mkKey('ssh-dss')];
    ok(array_filter($bad, fn ($k) => $SY::normalizeKey($k) !== null) === [], 'not a key: nothing, half of one, two lines, sshd options in front, words behind, a type that is not the key\'s own, a command');
    $d = $SY::describeKey($kSrc);
    ok($d['type'] === 'ssh-ed25519' && $d['comment'] === 'cipi@fra1' && (bool) preg_match('/^SHA256:[A-Za-z0-9+\/]{43}$/', $d['fingerprint']), 'its fingerprint, as ssh-keygen -l prints it');
    $syApps = new class(new FakeVersion('5.18.0')) extends CipiApi\Services\CipiValidationService {
        public function getApps(): array { return ['shop' => [], 'blog' => []]; }
    };
    $syCli = new FakeCli;
    $sy = new $SY($syCli, $syApps, new FakeVersion('5.18.0'));
    $syCli->next = ['output' => $kSrc . "\n", 'exit_code' => 0, 'success' => true];
    ok($sy->key()['key'] === $kSrc && $syCli->ran === ['sync pubkey --raw'], 'GET /sync/key: this server\'s key, read with pubkey --raw');
    $syCli->ran = [];
    $syCli->next = ['output' => '{"ok":true,"host":"203.0.113.9","port":2222,"user":"cipi","cipi":"5.18.0","auto_passphrase":true,"reason":null,"message":null}', 'exit_code' => 0, 'success' => true];
    $c = $sy->check('203.0.113.9', 2222);
    ok($c['ok'] === true && $c['cipi'] === '5.18.0' && $c['auto_passphrase'] === true && $syCli->ran === ["sync check --host='203.0.113.9' --port='2222' --user='cipi' --json"], 'check: one CLI call, the target\'s answer');
    $syCli->next = ['output' => "{\"ok\":false,\"host\":\"203.0.113.9\",\"port\":22,\"user\":\"cipi\",\"cipi\":null,\"auto_passphrase\":false,\"reason\":\"not-trusted\",\"message\":\"203.0.113.9 does not trust this server's sync key yet\"}", 'exit_code' => 1, 'success' => false];
    $c = $sy->check('203.0.113.9');
    ok($c['ok'] === false && $c['reason'] === 'not-trusted' && str_contains((string) $c['message'], 'does not trust'), 'check: a target that says no is an answer, not an error');
    $refused = 0;
    foreach ([['host;id', 22, 'cipi'], ['-oProxyCommand=x', 22, 'cipi'], ['a b', 22, 'cipi'], ['h.example', 0, 'cipi'], ['h.example', 70000, 'cipi'], ['h.example', 22, 'root;id'], ['h.example', 22, '-l']] as [$h, $po, $u]) {
        try { $sy->check($h, $po, $u); } catch (InvalidArgumentException) { $refused++; }
    }
    ok($refused === 7 && count($syCli->ran) === 2, 'a host, a port or a user that is not one never reaches the command line');
    $syCli->ran = []; $syCli->next = ['output' => '✓ Key added', 'exit_code' => 0, 'success' => true];
    ok($sy->trust($kSrc)['fingerprint'] === $d['fingerprint'] && $sy->untrust(" {$kSrc} ")['key'] === $kSrc
        && $syCli->ran === ['sync trust --key=' . escapeshellarg($kSrc), 'sync untrust --key=' . escapeshellarg($kSrc)], 'trust and untrust: the key as one quoted flag');
    $syCli->next = ['output' => '[WARN] Key already trusted', 'exit_code' => 0, 'success' => true];
    $again = $sy->trust($kSrc)['changed'];
    $syCli->next = ['output' => '✓ Key added to cipi\'s authorized_keys', 'exit_code' => 0, 'success' => true];
    $first = $sy->trust($kSrc)['changed'];
    $syCli->next = ['output' => 'That key is not trusted here: nothing to remove', 'exit_code' => 0, 'success' => true];
    ok($again === false && $first === true && $sy->untrust($kSrc)['changed'] === false, 'changed: whether this call added (or removed) the key — a wizard takes back only the trust it added');
    $syCli->ran = array_slice($syCli->ran, 0, 2);
    $refused = 0; foreach ($bad as $k) { try { $sy->trust($k); } catch (InvalidArgumentException) { $refused++; } }
    ok($refused === count($bad) && count($syCli->ran) === 2, 'what is not a key is refused before the CLI is asked');
    $cmd = $sy->pushCommand('203.0.113.9', 22, 'cipi', ['shop', 'blog', 'shop'], true, false);
    ok($cmd === "sync push 'shop' 'blog' --host='203.0.113.9' --port='22' --user='cipi' --import --auto-passphrase --with-db", 'a transfer: the apps, the target, import on arrival, a passphrase the CLI makes — ' . $cmd);
    ok($sy->pushCommand('fra2.example.com', 2222, 'cipi', [], false, true) === "sync push --host='fra2.example.com' --port='2222' --user='cipi' --import --auto-passphrase --with-storage", 'no app named: every app of the server');
    ok(str_contains((string) thrown(fn () => $sy->pushCommand('203.0.113.9', 22, 'cipi', ['shop', 'nosuch'], false, false)), "App 'nosuch' not found"), 'an app that is not there is refused before the job');
    $perm = new CipiApi\Services\CipiCliService;
    ok($perm->commandIsPermitted($cmd) && $perm->commandIsPermitted('sync pubkey --raw') && $perm->commandIsPermitted("sync check --host='x' --json") && $perm->commandIsPermitted("sync trust --key='k'") && $perm->commandIsPermitted("sync untrust --key='k'"), 'whitelisted: the key, check, trust, untrust, push');
    ok(! $perm->commandIsPermitted('sync export shop') && ! $perm->commandIsPermitted('sync import /tmp/x.tar.gz.enc --yes') && ! $perm->commandIsPermitted('sync list /tmp/x') && ! $perm->commandIsPermitted('sync pubkey') && ! $perm->commandIsPermitted('sync push'), 'not whitelisted: export, import, list — an archive at a path the caller names');
    $oldSy = new $SY(new FakeCli, $syApps, new FakeVersion('5.17.0'));
    $n = 0; foreach ([fn () => $oldSy->key(), fn () => $oldSy->check('h.example'), fn () => $oldSy->trust($kSrc), fn () => $oldSy->pushCommand('h.example', 22, 'cipi', [], false, false)] as $call) {
        try { $call(); } catch (CipiApi\Services\SyncUnsupportedException $e) { $n += (int) str_contains($e->getMessage(), 'need Cipi 5.18.0+'); }
    }
    ok($n === 4, 'an older core: every call says what it needs (503)');
    require_once $root . '/src/Services/CipiJobTimeout.php';
    ok(CipiApi\Services\CipiJobTimeout::forCommand($cmd) === 7200 && CipiApi\Services\CipiJobTimeout::forCommand("sync check --host='x' --json") === 600, 'a transfer has two hours, like a deploy: databases and storage travel with the apps');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    foreach (["Route::get('/sync/key', [SyncController::class, 'key'])", "Route::post('/sync/check', [SyncController::class, 'check'])", "Route::post('/sync/trust', [SyncController::class, 'trust'])", "Route::delete('/sync/trust', [SyncController::class, 'untrust'])", "Route::post('/sync/push', [SyncController::class, 'push'])"] as $line) {
        ok(str_contains($routes, $line . "->middleware('ability:sync-manage')"), 'route: ' . substr($line, 7, strpos($line, ',') - 7));
    }
    $sctl = (string) file_get_contents($root . '/src/Http/Controllers/SyncController.php');
    ok(! preg_match('/[\'"]passphrase[\'"]\s*=>/', $sctl) && str_contains($sctl, "\$this->jobs->dispatch('sync-push', \$command, [") && str_contains((string) file_get_contents($root . '/src/Services/CipiJobAbilities.php'), "'sync-push' => 'sync-manage'")
        && str_contains((string) file_get_contents($root . '/config/cipi.php'), "'sync-manage' => "), 'no route takes a passphrase; the transfer is a job read with sync-manage; the ability is one');
    $sud = getenv('CIPI_CORE_SUDOERS') ?: '/home/claude/cipi/lib/cipi-api-sudoers.sh';
    if (is_file($sud)) {
        $sudoers = (string) file_get_contents($sud); $missing = [];
        foreach (CipiApi\Services\CipiCliService::ALLOWED_COMMANDS as $a) {
            if (! str_starts_with($a, 'sync ')) { continue; }
            if (! str_contains($sudoers, '/usr/local/bin/cipi ' . (str_ends_with($a, ' ') ? $a . '*' : $a) . ',')) { $missing[] = $a; }
        }
        ok($missing === [], 'every sync command of the whitelist is a line of the core\'s sudoers' . ($missing ? ': ' . implode(' | ', $missing) : ''));
    }
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/sync/key']['get'], $spec['paths']['/sync/check']['post'], $spec['paths']['/sync/trust']['post'], $spec['paths']['/sync/trust']['delete'], $spec['paths']['/sync/push']['post'], $spec['components']['schemas']['SyncPushRequest'], $spec['components']['schemas']['SyncKey'])
        && ! str_contains(json_encode($spec['components']['schemas']['SyncPushRequest']), '"passphrase"') && in_array('Sync', array_column($spec['tags'] ?? [], 'name'), true), 'OpenAPI: the five routes, their schemas, a Sync tag — and no passphrase field');
    $refs = []; array_walk_recursive($spec, function ($v, $k) use (&$refs) { if ($k === '$ref') { $refs[$v] = true; } });
    $missing = array_filter(array_keys($refs), function ($r) use ($spec) { $n = $spec; foreach (explode('/', substr($r, 2)) as $seg) { if (! isset($n[$seg])) { return true; } $n = $n[$seg]; } return false; });
    ok($missing === [], 'OpenAPI: every $ref points at something' . ($missing ? ': ' . implode(', ', $missing) : ''));

    echo "--- how long a job may run (a deploy: two hours)\n";
    require_once $root . '/src/Services/CipiJobTimeout.php';
    $JT = CipiApi\Services\CipiJobTimeout::class;
    ok($JT::forCommand("deploy 'shop'") === 7200 && $JT::DEPLOY_SECONDS === 7200, "a deploy has two hours: the build alone may be given one of them");
    ok($JT::forCommand("deploy 'shop' --rollback") === 600 && $JT::forCommand("deploy 'shop' --unlock") === 600 && $JT::forCommand("deploy 'shop' --status --json") === 600, 'a rollback, an unlock, a status: ten minutes, as before');
    ok($JT::forCommand("app create --user='shop' --domain='shop.test'") === 600 && $JT::forCommand("backup run 'shop'") === 600 && $JT::forCommand('deploy') === 600 && $JT::forCommand('') === 600 && $JT::SECONDS === 600, 'every other command: ten minutes');
    ok($JT::isDeploy(" deploy 'shop' ") && ! $JT::isDeploy("app deploy-config 'shop' --json") && ! $JT::isDeploy("redeploy 'shop'"), 'a deploy is `deploy <app>` and nothing after it');
    $stopped = $JT::stoppedOutput("task deploy:vendors\ntask cipi:node_build\n", "deploy 'shop'", 7200);
    ok(str_starts_with($stopped, "task deploy:vendors\ntask cipi:node_build\n\n[cipi-api] Stopped after 120 minutes") && str_contains($stopped, '`cipi deploy shop --status`'), 'a deploy the worker stopped: what it had printed, then why and where to look');
    $stopped = $JT::stoppedOutput(null, "db restore 'shop' --file='/x.sql'", 600);
    ok($stopped === '[cipi-api] Stopped after 10 minutes: the time the API gives a job of this kind. The command had not ended.', 'another job stopped with nothing printed: the one line');
    $jobSrc = (string) file_get_contents($root . '/src/Jobs/RunCipiCommand.php');
    ok(str_contains($jobSrc, 'public int $timeout = CipiJobTimeout::SECONDS;') && str_contains($jobSrc, '$this->timeout = CipiJobTimeout::forCommand($command);') && str_contains($jobSrc, 'public int $tries = 1;'), 'RunCipiCommand: the limit is set when the job is made, and travels with it');
    ok((bool) preg_match('/public function failed\(\?\\\\Throwable \$e = null\): void.*?in_array\(\$job->status, \[\'pending\', \'running\'\], true\).*?instanceof TimeoutExceededException.*?CipiJobTimeout::EXIT_CODE.*?\$this->discardUpload\(\$job\);/s', $jobSrc)
        && $JT::EXIT_CODE === 124, 'RunCipiCommand::failed(): a job the worker gave up is closed as failed (124 for a timeout) instead of staying "running"; the dump of a restore is discarded');
    ok(! str_contains($jobSrc, '$e->getMessage()'), '…and the text of an exception never becomes the output of a job');
    // The job itself, with the queue and the jobs table stood in for.
    $GLOBALS['DISCARDED'] = [];
    if (! function_exists('app')) {
        function app(string $class): object { return new class { public function discard(string $id): void { $GLOBALS['DISCARDED'][] = $id; } }; }
    }
    require_once $root . '/src/Jobs/RunCipiCommand.php';
    $J = CipiApi\Jobs\RunCipiCommand::class; $M = CipiApi\Models\CipiJob::class;
    ok((new $J('a', "deploy 'shop'"))->timeout === 7200 && (new $J('a', "deploy 'shop' --rollback"))->timeout === 600 && (new $J('a', "ssl install 'shop'"))->timeout === 600 && (new $J('a', "deploy 'shop'"))->tries === 1,
        'a job is made with its limit: 7200 for a deploy, 600 for the rest, one try');
    $M::$rows = ['d1' => new $M('running', "task deploy:vendors\ntask cipi:node_build")];
    (new $J('d1', "deploy 'shop'"))->failed(new Illuminate\Queue\TimeoutExceededException('App\Jobs has timed out.'));
    ok($M::$rows['d1']->status === 'failed' && $M::$rows['d1']->exit_code === 124 && str_starts_with($M::$rows['d1']->output, "task deploy:vendors\ntask cipi:node_build\n\n[cipi-api] Stopped after 120 minutes")
        && ! str_contains($M::$rows['d1']->output, 'timed out'), 'a deploy stopped at its two hours: failed, 124, its output kept, the reason under it');
    $M::$rows = ['r1' => new $M('running', 'Restoring…', 'db-restore', ['upload_id' => 'abc'])];
    (new $J('r1', "db restore 'shop'"))->failed(new RuntimeException('SQLSTATE[HY000]: database is locked (password=hunter2)'));
    ok($M::$rows['r1']->status === 'failed' && $M::$rows['r1']->exit_code === 1 && $M::$rows['r1']->output === "Restoring…\n\n[cipi-api] The job ended with an error before the result of the command was saved."
        && $GLOBALS['DISCARDED'] === ['abc'], 'a job whose handler threw: failed, 1, no word of the exception; the uploaded dump is discarded');
    $M::$rows = ['c1' => new $M('completed', 'successfully deployed!', 'app-deploy', null, 0)];
    (new $J('c1', "deploy 'shop'"))->failed(new Illuminate\Queue\MaxAttemptsExceededException('attempted too many times'));
    ok($M::$rows['c1']->status === 'completed' && $M::$rows['c1']->output === 'successfully deployed!' && $M::$rows['c1']->exit_code === 0, 'a job that had ended keeps its result, whatever the queue says afterwards');
    (new $J('gone', "deploy 'shop'"))->failed(null);
    ok(true, 'a job that is not in the table any more: nothing to close, nothing thrown');
    ok(str_contains((string) file_get_contents($root . '/CHANGELOG.md'), 'CipiJobTimeout') && str_contains((string) file_get_contents($root . '/README.md'), 'a deploy gets two hours'), 'CHANGELOG and README say it');

    echo "--- backups to SFTP, and how Cipi updates itself (Cipi 5.18.0)\n";
    $sjson = ['output' => "sudo: x\n" . json_encode(['name' => 'box', 'type' => 'sftp', 'host' => 'u1.your-storagebox.de', 'port' => 23, 'user' => 'u1', 'path' => 'cipi', 'created_at' => 1, 'public_key' => 'ssh-ed25519 AAAAC3Nz cipi-backup-box@web1']), 'exit_code' => 0, 'success' => true];
    $cli = new ScriptCli; $cli->by = ["backup sftp add 'box'" => $sjson, "backup sftp edit 'box'" => $sjson,
        "backup sftp key 'box' --raw" => ['output' => "ssh-ed25519 AAAAC3Nz cipi-backup-box@web1\n", 'exit_code' => 0, 'success' => true]];
    $bk18 = new CipiApi\Services\CipiBackupCliService($cli, new FakeVersion('5.18.0'));
    $d = $bk18->saveSftp('box', ['host' => 'u1.your-storagebox.de', 'port' => 23, 'user' => 'u1', 'path' => 'cipi'], false);
    ok(end($cli->ran) === "backup sftp add 'box' '--host=u1.your-storagebox.de' '--port=23' '--user=u1' '--path=cipi' --json" && $d['public_key'] === 'ssh-ed25519 AAAAC3Nz cipi-backup-box@web1', 'SFTP destination: add with each value quoted; the answer has the key to install');
    $bk18->saveSftp('box', ['port' => 22, 'new_key' => true], true);
    ok(end($cli->ran) === "backup sftp edit 'box' '--port=22' --new-key --json", 'edit: only what is given, and --new-key');
    ok($bk18->sftpKey('box') === 'ssh-ed25519 AAAAC3Nz cipi-backup-box@web1', 'the public key, one line');
    ok($bk18->sftpErrors(['host' => 'a;b', 'user' => 'x y', 'port' => 70000, 'path' => '../etc'], false) === ['host' => 'host must be an IP address or a hostname', 'user' => 'user: letters, digits, . _ - (64 at most)', 'port' => 'port must be between 1 and 65535', 'path' => 'path: a folder on the remote — letters, digits, . _ - /, no ..']
        && array_keys($bk18->sftpErrors([], false)) === ['host', 'user'] && $bk18->sftpErrors([], true) === [] && $bk18->sftpErrors(['host' => 'fd7a:115c::1', 'user' => 'u123', 'port' => '23', 'path' => '/srv/backups'], false) === [], 'the fields checked before anything runs: host, user, port, folder');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiBackupCliService(new FakeCli, new FakeVersion('5.17.0')))->saveSftp('box', ['host' => 'h', 'user' => 'u'], false)), 'needs Cipi 5.18.0+'), 'SFTP on an older core: refused, with the version');
    foreach (["backup sftp add 'box' '--host=h' --json", "backup sftp key 'box' --raw", "backup sftp remove 'box'", 'self-update policy --json', "self-update policy --verify=on --json"] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allowed: cipi {$c}");
    }
    ok(! (new FakeCli)->commandIsPermitted('self-update') && ! (new FakeCli)->commandIsPermitted('self-update --now') && ! (new FakeCli)->commandIsPermitted('backup configure'),
        'not allowed: starting an update, backup configure without flags');

    require_once $root . '/src/Services/SelfUpdatePolicyRefusedException.php';
    require_once $root . '/src/Services/CipiSelfUpdateService.php';
    $pol = ['output' => "sudo: x\n" . json_encode(['verify' => true, 'delay_hours' => 12, 'delay_default_hours' => 12, 'signers' => [['fingerprint' => 'SHA256:x', 'principal' => 'andrea@cipi.sh']], 'signers_ready' => true, 'pending' => null, 'held' => null]), 'exit_code' => 0, 'success' => true];
    $cli = new ScriptCli; $cli->by = ['self-update policy' => $pol];
    $su = new CipiApi\Services\CipiSelfUpdateService($cli, new FakeVersion('5.18.0'));
    ok($su->show()['delay_hours'] === 12 && end($cli->ran) === 'self-update policy --json', 'policy: read');
    $fp = 'SHA256:' . str_repeat('A', 43);
    $su->update(['verify' => true, 'delay_hours' => 12, 'fingerprint' => $fp]);
    ok(end($cli->ran) === "self-update policy --verify=on --delay=12h '--fingerprint={$fp}' --json", 'policy: the check on with the fingerprint compared, a delay of 12 hours');
    $su->update(['verify' => false, 'delay_hours' => 0]);
    ok(end($cli->ran) === 'self-update policy --verify=off --delay=off --json', 'policy: both off');
    $before = count($cli->ran);
    ok(str_starts_with((string) thrown(fn () => $su->update(['delay_hours' => 169])), 'CipiApi\Services\SelfUpdatePolicyRefusedException') && str_starts_with((string) thrown(fn () => $su->update(['fingerprint' => 'SHA256:bad;id'])), 'CipiApi\Services\SelfUpdatePolicyRefusedException') && count($cli->ran) === $before, 'a delay past a week, a fingerprint that is not one: 422 before anything runs');
    $cli->by = ['self-update policy' => ['output' => '[ERROR] Say which key you checked: --fingerprint=SHA256:… — nothing changed', 'exit_code' => 1, 'success' => false]];
    ok(str_starts_with((string) thrown(fn () => $su->update(['verify' => true])), 'CipiApi\Services\SelfUpdatePolicyRefusedException: Say which key you checked'), 'the server asking for the fingerprint is a 422 in its words');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiSelfUpdateService(new FakeCli, new FakeVersion('5.17.0')))->show()), 'needs Cipi 5.18.0+'), 'policy on an older core: refused, with the version');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    foreach (["Route::get('/self-update/policy', [SelfUpdateController::class, 'show'])->middleware('ability:updates-view')", "Route::put('/self-update/policy', [SelfUpdateController::class, 'update'])->middleware('ability:updates-manage')",
        "Route::post('/backups/destinations', [BackupController::class, 'createDestination'])->middleware('ability:backups-manage')", "Route::put('/backups/destinations/{name}', [BackupController::class, 'updateDestination'])->middleware('ability:backups-manage')",
        "Route::get('/backups/destinations/{name}/key', [BackupController::class, 'destinationKey'])->middleware('ability:backups-view')", "Route::delete('/backups/destinations/{name}', [BackupController::class, 'deleteDestination'])->middleware('ability:backups-manage')"] as $r) {
        ok(str_contains($routes, $r), 'route: ' . substr($r, 0, 70));
    }
    $cfg = (string) file_get_contents($root . '/config/cipi.php');
    ok(str_contains($cfg, "'updates-view' =>") && str_contains($cfg, "'updates-manage' =>"), 'abilities updates-view and updates-manage');
    ok(str_contains((string) file_get_contents($root . '/src/Http/Controllers/BackupController.php'), "if (! in_array(\$type, ['sftp', 's3'], true)) {"), 'a destination is an SFTP server or (Cipi 5.19.0) an S3 bucket');

    echo "--- backups set up from the panel: S3 buckets, the default bucket, the key, prune (Cipi 5.19.0)\n";
    $s3json = ['output' => "→ Testing\n" . json_encode(['name' => 'offsite', 'type' => 's3', 'bucket' => 'acme-offsite', 'region' => 'eu-central-1', 'endpoint' => '']), 'exit_code' => 0, 'success' => true];
    $cli = new ScriptCli; $cli->by = ["backup destination add 'offsite'" => $s3json, "backup destination edit 'offsite'" => $s3json,
        'backup key show --raw' => ['output' => "dGhlLWtleQ==\n", 'exit_code' => 0, 'success' => true]];
    $bk19 = new CipiApi\Services\CipiBackupCliService($cli, new FakeVersion('5.19.0'));
    $d = $bk19->saveS3('offsite', ['bucket' => 'acme-offsite', 'key' => 'AKIAX', 'secret' => 'sEcR3t/+=', 'region' => 'eu-central-1'], false);
    ok(end($cli->ran) === "backup destination add 'offsite' '--bucket=acme-offsite' '--key=AKIAX' '--region=eu-central-1' --secret-stdin --json" && $cli->inputs === ['sEcR3t/+='] && $d['bucket'] === 'acme-offsite',
        'S3 bucket: the secret on standard input (--secret-stdin), never on the command line');
    ok(! str_contains(implode(' ', $cli->ran), 'sEcR3t'), '…and in no command that ran');
    $bk19->saveS3('offsite', ['region' => 'us-east-1'], true);
    ok(end($cli->ran) === "backup destination edit 'offsite' '--region=us-east-1' --json" && count($cli->inputs) === 1, 'edit without a secret: nothing on stdin, the secret kept by the server');
    ok($bk19->s3Errors([], false) === ['bucket' => 'bucket is required', 'key' => 'key is required', 'secret' => 'secret is required'] && $bk19->s3Errors([], true) === []
        && array_keys($bk19->s3Errors(['bucket' => 'Bad_Bucket!', 'region' => 'eu central', 'endpoint' => 'ftp://x', 'key' => "a\nb", 'secret' => "has space"], true)) === ['bucket', 'region', 'endpoint', 'key', 'secret']
        && $bk19->s3Errors(['secret' => "quo'te"], true) === ['secret' => 'secret: printable characters, no space, no quote'] && array_keys($bk19->s3Errors(['key' => "AKIA\n"], true)) === ['key'] && $bk19->s3Errors(['endpoint' => 'none'], true) === [], 'the fields of a bucket checked before anything runs; a line break, a space or a quote in a key is refused');
    $bk19->configure();
    ok(end($cli->ran) === 'backup configure --local-only', 'configure: backups on the server — the local folder and the nightly profile; nothing else (5.19.0 takes --local-only too)');
    ok(str_contains((string) thrown(fn () => $bk19->saveS3('s3', ['bucket' => 'b', 'key' => 'k', 'secret' => 's'], false)), 'needs Cipi 5.19.1+')
        && str_contains((string) thrown(fn () => $bk19->saveSftp('box', ['host' => 'h', 'user' => 'u', 'profiles' => ['default']], false)), 'needs Cipi 5.19.1+')
        && str_contains((string) thrown(fn () => $bk19->removeDestination('s3')), 'needs Cipi 5.19.1+'), 'the bucket named s3 and --use: Cipi 5.19.1');
    $bk19 = new CipiApi\Services\CipiBackupCliService($cli, new FakeVersion('5.19.1'));
    $cli->by["backup destination add 's3'"] = ['output' => json_encode(['name' => 's3', 'type' => 's3', 'bucket' => 'acme', 'region' => 'eu-central-1', 'endpoint' => '']), 'exit_code' => 0, 'success' => true];
    $d = $bk19->saveS3('s3', ['bucket' => 'acme', 'key' => 'AKIAX', 'secret' => 'sEcR3t', 'profiles' => ['default', 'hourly-db']], false);
    ok(end($cli->ran) === "backup destination add 's3' '--bucket=acme' '--key=AKIAX' --secret-stdin '--use=default,hourly-db' --json" && $d['name'] === 's3' && end($cli->inputs) === 'sEcR3t',
        'S3 on a par: a bucket named s3 added like any other, the profiles sent there too (--use)');
    $cli->by["backup sftp add 'box'"] = ['output' => json_encode(['name' => 'box', 'type' => 'sftp', 'host' => 'h', 'port' => 22, 'user' => 'u', 'path' => '', 'public_key' => 'ssh-ed25519 AAAA k']), 'exit_code' => 0, 'success' => true];
    $bk19->saveSftp('box', ['host' => 'h', 'user' => 'u', 'profiles' => ['default']], false);
    ok(str_contains(end($cli->ran), "'--use=default' --json"), '…an SFTP server too');
    $bk19->removeDestination('s3'); ok(end($cli->ran) === "backup destination remove 's3'", 'remove s3, like any other');
    ok($bk19->profilesError(null) === null && $bk19->profilesError(['default', 'hourly-db']) === null && $bk19->profilesError('default') !== null && $bk19->profilesError(['Bad;']) !== null && $bk19->profilesError(['a' => 'default']) !== null, 'profiles: a list of profile names');
    ok($bk19->encryptionKey() === 'dGhlLWtleQ==' && end($cli->ran) === 'backup key show --raw', 'the key, once: key show --raw');
    $bk19->rotateKey(); ok(end($cli->ran) === 'backup key rotate', 'key rotate');
    ok($bk19->pruneCommand('nightly', true) === "backup prune --profile='nightly' --dry-run" && $bk19->pruneCommand(null, false) === 'backup prune', 'prune: a profile, a dry run');
    $bk19->removeDestination('offsite'); ok(end($cli->ran) === "backup destination remove 'offsite'", 'remove: an S3 bucket or an SFTP server, on 5.19.0');
    $bk18r = new CipiApi\Services\CipiBackupCliService($cli, new FakeVersion('5.18.0')); $bk18r->removeDestination('box'); ok(end($cli->ran) === "backup sftp remove 'box'", '…backup sftp remove on 5.18.0');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiBackupCliService(new FakeCli, new FakeVersion('5.18.0')))->saveS3('x', ['bucket' => 'b'], false)), 'needs Cipi 5.19.0+')
        && str_contains((string) thrown(fn () => (new CipiApi\Services\CipiBackupCliService(new FakeCli, new FakeVersion('5.18.0')))->configure()), 'needs Cipi 5.19.0+'), 'S3 and configure on an older core: refused, with the version');
    foreach (["backup configure --local-only", "backup destination add 's3' '--use=default' --json", "backup destination add 'x' --json", "backup destination edit 'x' --json", "backup destination remove 'x'", 'backup key show --raw', 'backup key rotate', 'backup prune', "backup prune --profile='x' --dry-run"] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allowed: cipi {$c}");
    }
    $routes = (string) file_get_contents($root . '/routes/api.php');
    foreach (["Route::put('/backups/config', [BackupController::class, 'configure'])->middleware('ability:backups-manage')", "Route::get('/backups/key', [BackupController::class, 'key'])->middleware('ability:backups-manage')",
        "Route::post('/backups/key/rotate', [BackupController::class, 'rotateKey'])->middleware('ability:backups-manage')", "Route::post('/backups/prune', [BackupController::class, 'prune'])->middleware('ability:backups-manage')"] as $r) {
        ok(str_contains($routes, $r), 'route: ' . substr($r, 0, 60));
    }
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/BackupController.php');
    ok(str_contains($ctl, "public function configure(): JsonResponse") && str_contains($ctl, "\$name === 'local' || (\$name === 's3' && \$type !== 's3')") && str_contains($ctl, "\$this->backup->profilesError(\$in['profiles'] ?? null)") && substr_count($ctl, "\$fields + array_intersect_key(\$in, ['profiles' => true])") === 2, 'the setup takes no body; any name but local (s3 an S3 bucket\'s); profiles checked');
    $cliSrc = (string) file_get_contents($root . '/src/Services/CipiCliService.php');
    ok(str_contains($cliSrc, 'public function runWithInput(string $command, string $input): array') && str_contains($cliSrc, "[0 => ['pipe', 'r'], 1 => ['pipe', 'w']]"), 'runWithInput: the secret into the command\'s standard input');

    echo "--- 1.50.0 (Cipi 5.20.0): the page cache in memory, the WordPress object cache\n";
    foreach (['CipiObjectCacheService', 'ObjectCacheRefusedException'] as $c) { require_once $src . $c . '.php'; }
    $O = 'CipiApi\Services\CipiObjectCacheService';
    $P = 'CipiApi\Services\CipiPageCacheService';
    $parser = new CipiApi\Services\CipiOutputParser;
    $okJson = fn (array $j) => ['output' => "sudo: unable to resolve host x\n" . json_encode($j, JSON_PRETTY_PRINT), 'exit_code' => 0, 'success' => true];
    $cstat = ['app' => 'blog', 'supported' => true, 'kind' => 'fastcgi', 'enabled' => true, 'active' => true, 'ttl' => '10m', 'ttl_seconds' => 600, 'size' => '256m', 'clear_on_deploy' => true, 'files' => 12, 'bytes' => 4096, 'path' => '/var/cache/nginx/cipi/blog', 'suspended' => false, 'clear_command' => 'sudo /usr/local/bin/cipi-cache-clear blog'];
    $ostat = ['app' => 'blog', 'supported' => true, 'wordpress' => true, 'enabled' => true, 'memory' => '64mb', 'memory_mb' => 64, 'ready' => false,
        'config' => ['path' => '/home/blog/htdocs/wp-config.php', 'state' => 'on', 'conflict' => null], 'dropin' => 'none', 'plugin' => 'redis-cache',
        'instance' => 'running', 'port' => 6402, 'used_memory' => '1.2M', 'used_bytes' => 1258291, 'keys' => 10, 'hits' => 90, 'misses' => 10, 'evicted' => 0, 'hit_ratio' => 94.7,
        'ram' => ['ram_mb' => 4096, 'share_percent' => 25, 'limit_mb' => 1024, 'others_mb' => 0], 'flush_command' => 'sudo cipi cache blog object flush'];
    foreach (["cache 'blog' object status --json", "cache 'blog' object on", "cache 'blog' object on --memory='128mb'", "cache 'blog' object off", "cache 'blog' object flush", "cache 'blog' on --storage='memory'"] as $c) {
        ok((new FakeCli)->commandIsPermitted($c), "allowed: cipi {$c}");
    }
    $cli = new ScriptCli; $cli->by = ["cache 'blog' object status --json" => $okJson($ostat)];
    $oc = new $O($cli, new FakeVersion('5.20.0'), $parser);
    $st = $oc->show('blog');
    ok($st['port'] === 6402 && $st['hit_ratio'] === 94.7 && ! array_key_exists('password', $st) && ! str_contains(json_encode($st), 'WP_REDIS_PASSWORD'), 'object cache: the status, decoded past a sudo line — no password in it');
    $oc->update('blog', ['enabled' => true, 'memory' => '128M']);
    ok(in_array("cache 'blog' object on --memory='128mb'", $cli->ran, true), 'object cache on: the memory as Valkey writes it (128M → 128mb), quoted');
    $oc->update('blog', ['enabled' => true]);
    ok(in_array("cache 'blog' object on", $cli->ran, true), 'on with nothing else: what is stored stays');
    $oc->update('blog', ['enabled' => false]);
    ok(in_array("cache 'blog' object off", $cli->ran, true), 'object cache off');
    ok($O::inputError(['enabled' => false, 'memory' => '64mb']) !== null && $O::inputError(['enabled' => false]) === null && $O::inputError(['enabled' => true, 'memory' => '15mb']) !== null
        && $O::inputError(['enabled' => true, 'memory' => '9gb']) !== null && $O::inputError(['enabled' => true, 'memory' => '8gb']) === null && $O::inputError(['enabled' => true, 'memory' => "64mb; rm -rf /"]) !== null, 'memory: 16mb to 8gb, only with enabled true, nothing but a size');
    ok($O::memoryNormalize('1G') === '1gb' && $O::memoryNormalize('64m') === '64mb' && $O::memoryNormalize('256MB') === '256mb' && $O::memoryNormalize('64 mb') === null, 'memoryNormalize, as the CLI counts it');
    $before = count($cli->ran);
    ok(str_starts_with((string) thrown(fn () => $oc->update('blog', ['enabled' => true, 'memory' => 'lots'])), 'CipiApi\Services\ObjectCacheRefusedException') && count($cli->ran) === $before, 'a memory that is not one never reaches the CLI');
    $cli->by = ["cache 'blog' object flush" => ['output' => "\e[0;32m✓\e[0m Object cache of 'blog' emptied — 42 key(s); WordPress fills it again as pages are asked for", 'exit_code' => 0, 'success' => true]] + $cli->by;
    ok($oc->flush('blog')['flushed'] === 42, 'flush: the keys deleted, and the status after it');
    foreach (["[ERROR] No WordPress in 'blog': no wp-config.php that loads wp-settings.php in /home/blog/htdocs or the folder above it",
              "[ERROR] /home/blog/htdocs/wp-config.php defines WP_REDIS_HOST itself — it would win over Cipi's lines.",
              "[ERROR] 'shop' is a Laravel app: its cache, sessions and queues are on Valkey through its .env already",
              "[ERROR] In memory, the caches of this server would take 1200 MB of its 4096 MB of RAM — more than the 25% (1024 MB) Cipi lets them have."] as $err) {
        $cli->by = ["cache 'blog' object on" => ['output' => $err, 'exit_code' => 1, 'success' => false]] + $cli->by;
        ok(str_starts_with((string) thrown(fn () => $oc->update('blog', ['enabled' => true])), 'CipiApi\Services\ObjectCacheRefusedException: '), 'a refusal is a 422 with the CLI\'s words: ' . substr($err, 8, 40));
    }
    $cli->by = ["cache 'blog' object on" => ['output' => 'Segmentation fault', 'exit_code' => 139, 'success' => false]] + $cli->by;
    ok(str_starts_with((string) thrown(fn () => $oc->update('blog', ['enabled' => true])), 'RuntimeException: Segmentation fault'), 'anything else is a 503');
    ok(str_contains((string) thrown(fn () => (new $O(new ScriptCli, new FakeVersion('5.19.2'), $parser))->show('blog')), '5.20.0'), 'an older core: refused, with the version, before anything runs');

    // The page cache in memory
    $cli = new ScriptCli; $cli->by = ["cache 'blog' status --json" => $okJson($cstat + ['storage' => 'memory', 'in_memory' => true, 'memory' => ['tmpfs_mb' => 320, 'ram_mb' => 4096, 'share_percent' => 25, 'limit_mb' => 1024, 'others_mb' => 0]])];
    $pc20 = new $P($cli, new FakeVersion('5.20.0'), $parser);
    ok($pc20->show('blog')['storage'] === 'memory' && $pc20->show('blog')['memory']['tmpfs_mb'] === 320, 'page cache: storage, in_memory and the RAM in the status');
    $pc20->update('blog', ['enabled' => true, 'storage' => 'memory']);
    ok(in_array("cache 'blog' on --storage='memory'", $cli->ran, true), 'storage memory: --storage, quoted');
    ok($pc20->inputError(['enabled' => false, 'storage' => 'memory']) !== null && $pc20->inputError(['enabled' => true, 'storage' => 'ram']) !== null && $pc20->inputError(['enabled' => true, 'storage' => 'disk']) === null, 'storage: disk or memory, only with enabled true');
    $old = new $P(new ScriptCli, new FakeVersion('5.19.2'), $parser);
    ok(str_contains((string) thrown(fn () => $old->update('blog', ['enabled' => true, 'storage' => 'memory'])), '5.20.0'), 'storage on an older core: refused with the version — the old CLI would not know the flag');
    $cli->by = ["cache 'blog' on" => ['output' => '[ERROR] In memory, the caches of this server would take 2000 MB of its 4096 MB of RAM — more than the 25% (1024 MB) Cipi lets them have.', 'exit_code' => 1, 'success' => false]] + $cli->by;
    ok(str_starts_with((string) thrown(fn () => $pc20->update('blog', ['enabled' => true, 'storage' => 'memory'])), 'CipiApi\Services\PageCacheRefusedException: In memory'), 'more memory than the server gives caches: a 422, with the numbers');

    $routes = (string) file_get_contents($root . '/routes/api.php');
    foreach (["Route::get('/apps/{name}/cache/object', [ObjectCacheController::class, 'show'])->middleware('ability:services-view')",
        "Route::put('/apps/{name}/cache/object', [ObjectCacheController::class, 'update'])->middleware('ability:services-manage')",
        "Route::post('/apps/{name}/cache/object/flush', [ObjectCacheController::class, 'flush'])->middleware('ability:services-manage')"] as $r) {
        ok(str_contains($routes, $r), 'route: ' . substr($r, 0, 70));
    }
    ok(strpos($routes, "'/apps/{name}/cache/object'") < strpos($routes, "Route::get('/node'") && ! preg_match("#Route::\\w+\\('/apps/\\{name\\}/cache/\\{#", $routes), 'the object cache routes are spelled out — no wildcard under /cache');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/ObjectCacheController.php');
    ok(substr_count($ctl, "appExists(\$name)") === 3 && str_contains($ctl, 'catch (ObjectCacheRefusedException $e)') && str_contains($ctl, '422'), 'the controller: the app checked first, a refusal is a 422');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $mtool = (string) file_get_contents($root . '/src/Mcp/Tools/ObjectCacheShowTool.php');
    ok(str_contains($mcp, 'ObjectCacheShowTool::class') && str_contains($mtool, '#[IsReadOnly]') && ! str_contains($mcp, 'ObjectCacheUpdateTool'), 'MCP: the object cache read-only, like Valkey per app');
    ok(str_contains((string) file_get_contents($root . '/src/Mcp/Tools/PageCacheUpdateTool.php'), "'storage', 'clear_on_deploy'"), 'MCP: the page cache update takes storage');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $sc = $spec['components']['schemas'];
    ok(version_compare($spec['info']['version'], '1.50.0', '>=') && isset($spec['paths']['/apps/{name}/cache/object']['get'], $spec['paths']['/apps/{name}/cache/object']['put'], $spec['paths']['/apps/{name}/cache/object/flush']['post'],
        $sc['ObjectCache']['properties']['ready'], $sc['ObjectCacheRequest']['properties']['memory'], $sc['PageCacheRequest']['properties']['storage'], $sc['PageCache']['properties']['in_memory']), 'OpenAPI 1.50.0: the object cache routes and schemas, storage on the page cache');
    ok(! str_contains(json_encode($sc['ObjectCache']), '"password"'), 'OpenAPI: no password in the object cache schema');

    echo "--- 1.51.0 (Cipi 5.22.0): HTTP/2 and HTTP/3 for the whole server\n";
    $F = 'CipiApi\Services\CipiFirewallService';
    $st = $F::normalizeStatus(['protocols' => [
        'nginx' => ['version' => '1.31.9', 'security' => 'patched', 'floor' => '1.31.9', 'autoupdate' => false],
        'http2' => ['enabled' => true, 'available' => true, 'reason' => null, 'elsewhere' => []],
        'http3' => ['enabled' => true, 'available' => true, 'reason' => null, 'elsewhere' => [], 'https_vhosts' => '3', 'vhosts' => '2', 'without' => ['old'], 'udp' => 'closed', 'held_by' => ['cloudflare']],
    ]]);
    ok($st['protocols'] === [
        'nginx' => ['version' => '1.31.9', 'security' => 'patched', 'floor' => '1.31.9', 'autoupdate' => false],
        'http2' => ['enabled' => true, 'available' => true, 'reason' => null, 'elsewhere' => []],
        'http3' => ['enabled' => true, 'available' => true, 'reason' => null, 'elsewhere' => [], 'https_vhosts' => 3, 'vhosts' => 2, 'without' => ['old'], 'udp' => 'closed', 'held_by' => ['cloudflare']],
    ], 'status: protocols, typed');
    ok($F::normalizeStatus([])['protocols'] === null && array_key_exists('protocols', $F::normalizeStatus([])), 'status: protocols null on a core that does not report them');
    $odd = $F::normalizeStatus(['protocols' => ['nginx' => ['security' => 'fine', 'version' => ''], 'http2' => ['available' => false, 'reason' => 'nginx 1.24.0 has no http2 directive', 'elsewhere' => ['/etc/nginx/conf.d/http2.conf', ['x']]], 'http3' => ['udp' => 'wide-open', 'held_by' => 'tailscale']]])['protocols'];
    ok($odd['nginx'] === ['version' => null, 'security' => null, 'floor' => null, 'autoupdate' => null] && $odd['http2'] === ['enabled' => false, 'available' => false, 'reason' => 'nginx 1.24.0 has no http2 directive', 'elsewhere' => ['/etc/nginx/conf.d/http2.conf']]
        && $odd['http3']['udp'] === 'closed' && $odd['http3']['held_by'] === [] && $odd['http3']['vhosts'] === 0, 'status: an unknown security or udp value is not passed on; every key is there');
    $cli = new FakeCli;
    $fw = new $F($cli, new FakeVersion('5.22.0'), new CipiApi\Services\CipiIpWhitelistService($cli));
    $cli->next = ['output' => "\e[32m✓\e[0m HTTP/3 is on — 2 app vhost(s) answer it on 443/udp\n  \e[2m443/udp is open in the firewall.\e[0m", 'exit_code' => 0, 'success' => true];
    ok(str_starts_with($fw->protocol('http3', true), 'HTTP/3 is on — 2 app vhost(s)'), 'http3 on: the CLI line, without colours');
    $fw->protocol('http3', false); $fw->protocol('http2', true); $fw->protocol('http2', false);
    ok($cli->ran === ['nginx http3 on', 'nginx http3 off', 'nginx http2 on', 'nginx http2 off'], 'http2 / http3: on and off, spelled out — whitelisted: ' . json_encode($cli->ran));
    $cli->next = ['output' => "[ERROR] nginx 1.31.8 is below 1.31.9, the release with the latest HTTP/3 fixes: with HTTP/3 on, what it lacks can be reached\n  First: cipi nginx upgrade", 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $fw->protocol('http3', true)), 'InvalidArgumentException: nginx 1.31.8 is below 1.31.9'), "http3 on an nginx below its floor: the CLI's refusal is a 422 with its words");
    $cli->ran = [];
    ok(str_starts_with((string) thrown(fn () => $fw->protocol('spdy', true)), 'InvalidArgumentException: The protocol is http2 or http3') && $cli->ran === [], 'anything but http2 or http3 never reaches the CLI');
    $oldCli = new FakeCli;
    $old = new $F($oldCli, new FakeVersion('5.21.0'), new CipiApi\Services\CipiIpWhitelistService($oldCli));
    ok(str_starts_with((string) thrown(fn () => $old->protocol('http3', true)), 'RuntimeException: HTTP/3 from the panel needs Cipi 5.22.0+')
        && str_starts_with((string) thrown(fn () => $old->protocol('http2', false)), 'RuntimeException: HTTP/2 from the panel needs Cipi 5.22.0+') && $oldCli->ran === [], 'on an older core: 503 before anything runs');
    $perm = new CipiApi\Services\CipiCliService;
    foreach (['nginx http2 status --json', 'nginx http2 on', 'nginx http2 off', 'nginx http3 status --json', 'nginx http3 on', 'nginx http3 off'] as $c) { ok($perm->commandIsPermitted($c), "whitelisted: {$c}"); }
    foreach (['nginx http2 status', 'nginx http3', 'nginx http2', 'nginx http4 on', 'nginx security'] as $c) { ok(! $perm->commandIsPermitted($c), "not whitelisted: {$c}"); }
    $svc = (string) file_get_contents($root . '/src/Services/CipiFirewallService.php');
    ok(! str_contains($svc, '--force') || ! preg_match('/nginx \{\$protocol\}[^;]*--force/', $svc), 'the API never sends --force with them');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/FirewallController.php');
    ok(str_contains($ctl, "protocol('http2', true)") && str_contains($ctl, "protocol('http2', false)") && str_contains($ctl, "protocol('http3', true)") && str_contains($ctl, "protocol('http3', false)"), 'the controller: on and off for each');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $all = true;
    foreach ([['put', 'http2', 'http2Enable'], ['delete', 'http2', 'http2Disable'], ['put', 'http3', 'http3Enable'], ['delete', 'http3', 'http3Disable']] as [$verb, $path, $method]) {
        $all = $all && str_contains($routes, "Route::{$verb}('/firewall/{$path}', [FirewallController::class, '{$method}'])->middleware('ability:firewall-manage')");
    }
    ok($all, 'routes: PUT|DELETE /firewall/http2 and /firewall/http3, firewall-manage');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $fp = $spec['components']['schemas']['FirewallStatus']['properties'];
    ok(version_compare($spec['info']['version'], '1.51.0', '>=') && isset($spec['paths']['/firewall/http2']['put'], $spec['paths']['/firewall/http2']['delete'], $spec['paths']['/firewall/http3']['put'], $spec['paths']['/firewall/http3']['delete'],
        $fp['protocols']['properties']['http2']['properties']['elsewhere'], $fp['protocols']['properties']['http3']['properties']['held_by'], $fp['protocols']['properties']['nginx']['properties']['floor'], $fp['protocols']['properties']['nginx']['properties']['autoupdate'], $fp['real_ip']), 'OpenAPI 1.51.0: the four routes and protocols in the firewall status');
    $ops = [];
    foreach ($spec['paths'] as $methods) { foreach ($methods as $o) { if (is_array($o) && isset($o['operationId'])) { $ops[] = $o['operationId']; } } }
    ok(count($ops) === count(array_unique($ops)) && in_array('firewallHttp3Enable', $ops, true), 'OpenAPI: every operationId once');
    ok(str_contains((string) file_get_contents($root . '/src/Mcp/Tools/FirewallStatusTool.php'), 'HTTP/2 and HTTP/3 (protocols'), 'MCP: the firewall status tool says what protocols is');

    echo "--- 1.51.1: an app with no log file of a type is not a server to update\n";
    class FakeLogValidator extends CipiApi\Services\CipiValidationService {
        public function appExists(string $name): bool { return $name === 'shop'; }
        public function isCustomApp(string $name): bool { return false; }
    }
    class FakeLogReader extends CipiApi\Services\CipiLogReader {
        public array $tailed = [];
        public array $tailFiles = [];
        public function tailPaginatedViaSudo(array $patterns, int $page, int $perPage): array { $this->tailed[] = $patterns; return $this->tailFiles; }
    }
    $lcli = new FakeCli();
    $lreader = new FakeLogReader();
    $logs = new CipiApi\Services\CipiAppLogsService($lreader, new FakeLogValidator(), $lcli);
    // The CLI answers with one empty file (laravel.log since its rotation): listed, 0 lines, no warning.
    $lcli->next = ['output' => "===CIPI_LOG_FILE:/home/shop/shared/storage/logs/laravel.log:0===\n===CIPI_LOG_END===", 'exit_code' => 0, 'success' => true];
    $r = $logs->readPaginated('shop', 'laravel', 1, 20);
    ok(count($r['files']) === 1 && $r['files'][0]['path'] === '/home/shop/shared/storage/logs/laravel.log' && $r['files'][0]['total_lines'] === 0 && $r['files'][0]['lines'] === [] && ! isset($r['warnings']) && $lreader->tailed === [],
        'an empty file: listed with 0 lines, no warning, no second read');
    ok(($lcli->ran[0] ?? '') === "app logs read 'shop' --type=laravel --page=1 --per-page=20", 'the command is cipi app logs read, as before');
    // The CLI answers with nothing: the app has no file of this type (php-fpm-error.log before its first error).
    $lcli->next = ['output' => '', 'exit_code' => 0, 'success' => true];
    $r = $logs->readPaginated('shop', 'php', 1, 20);
    ok($r['files'] === [] && ! isset($r['warnings']) && $lreader->tailed === [], 'no file of the type: files empty, no warning to update the server, no second read');
    // The CLI does not answer (not allowed, failed): the direct read, then the warning.
    $lcli->next = ['output' => 'sudo: a password is required', 'exit_code' => 1, 'success' => false];
    $r = $logs->readPaginated('shop', 'php', 1, 20);
    ok($r['files'] === [] && count($lreader->tailed) === 1 && $lreader->tailed[0] === ['/home/shop/logs/php-fpm-*.log']
        && str_contains($r['warnings'][0] ?? '', 'On the server run: sudo cipi self-update && sudo cipi api update')
        && str_contains($r['warnings'][0] ?? '', 'cipi app logs read shop --type=php --page=1 --per-page=20'), 'the CLI did not answer: the direct read, then the warning — its commands as sudo cipi');
    $lreader->tailFiles = [['path' => '/home/shop/logs/php-fpm-error.log', 'total_lines' => 1, 'page' => 1, 'per_page' => 20, 'total_pages' => 1, 'lines' => ['PHP Warning: x']]];
    $r = $logs->readPaginated('shop', 'php', 1, 20);
    ok(count($r['files']) === 1 && ! isset($r['warnings']), '…and when the direct read finds the file: no warning');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(version_compare($spec['info']['version'], '1.51.1', '>=') && str_contains($spec['paths']['/apps/{name}/logs']['get']['description'] ?? '', 'An empty `files` without `warnings`'), 'OpenAPI 1.51.1: what an empty file and an empty files mean');

    // ── 1.52.0: WordPress, Symfony and Laravel Rust apps (Cipi 5.23.0) ──
    echo "\n--- app types named by framework\n";
    $v523 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.23.0'));
    $wp = ['framework' => 'wordpress', 'repository' => 'git@github.com:acme/blog.git'];
    ok($v523->phpFramework('wordpress') === 'wordpress' && $v523->phpFramework('symfony') === 'symfony' && $v523->phpFramework('next') === null && $v523->phpFramework('laravel-rust') === null && $v523->phpFramework(null) === null
        && $v523->isRustFramework('laravel-rust') && ! $v523->isRustFramework('wordpress'), 'wordpress and symfony are PHP frameworks; laravel-rust is its own; the Node presets are neither');
    ok($v523->frameworkAppError(['framework' => 'next']) === null && $v523->frameworkAppError([]) === null, 'a Node preset, or no framework: not this check');
    ok($v523->frameworkAppError($wp) === null && $v523->frameworkAppError($wp + ['docroot' => 'web', 'engine' => 'mariadb', 'db' => 'blog', 'node_build' => 'npm ci && npm run build', 'php' => '8.4']) === null, 'WordPress: a repository; Bedrock (docroot web), MariaDB, db, node_build, php');
    ok(str_contains((string) $v523->frameworkAppError(['framework' => 'wordpress']), 'repository is required for WordPress apps') && str_contains((string) $v523->frameworkAppError(['framework' => 'wordpress']), 'is a custom app')
        && str_contains((string) $v523->frameworkAppError(['framework' => 'symfony', 'repository' => '']), 'repository is required for Symfony apps')
        && str_contains((string) $v523->frameworkAppError(['framework' => 'laravel-rust']), 'repository is required for Laravel Rust apps'), 'a repository is required for the three: an SFTP-only site is a custom app');
    ok(str_contains((string) $v523->frameworkAppError($wp + ['engine' => 'pgsql']), 'MySQL/MariaDB only') && str_contains((string) $v523->frameworkAppError($wp + ['docroot' => 'dist']), "docroot 'web' or 'public'")
        && $v523->frameworkAppError($wp + ['docroot' => '/web/']) === null, 'WordPress: PostgreSQL refused; a docroot is web, public or nothing');
    $v527 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.27.0'));
    ok($v527->frameworkAppError($wp + ['docroot' => 'public']) === null && $v527->frameworkAppError($wp + ['docroot' => '/public/', 'engine' => 'mariadb']) === null
        && str_contains((string) $v523->frameworkAppError($wp + ['docroot' => 'public']), 'A Radicle app (docroot public) needs Cipi 5.27.0+')
        && (new CipiApi\Services\CipiValidationService(new FakeVersion('5.26.0')))->frameworkAppError($wp + ['docroot' => 'public']) !== null
        && (new CipiApi\Services\CipiValidationService)->frameworkAppError($wp + ['docroot' => 'public']) === null,
        'WordPress: Radicle (docroot public) from Cipi 5.27.0; an older core refuses it before a job is queued');
    ok(str_contains((string) $v523->frameworkAppError($wp + ['custom' => true]), 'cannot be combined with custom or octane') && str_contains((string) $v523->frameworkAppError($wp + ['octane' => 'frankenphp']), 'cannot be combined')
        && str_contains((string) $v523->frameworkAppError($wp + ['node' => 'ssr']), "'node' is for Node apps") && str_contains((string) $v523->frameworkAppError($wp + ['start' => 'node x']), "'start' requires a Node app")
        && str_contains((string) $v523->frameworkAppError($wp + ['queue' => false]), "'queue' is for Laravel Rust and Laravel Go apps"), 'not with custom, octane, node, a Node field or a Laravel Rust one');
    $sf = ['framework' => 'symfony', 'repository' => 'git@github.com:acme/api.git'];
    ok($v523->frameworkAppError($sf) === null && $v523->frameworkAppError($sf + ['db' => 'api', 'engine' => 'pgsql', 'docroot' => 'public']) === null
        && $v523->frameworkAppError($sf + ['engine' => 'pgsql']) === null && str_contains((string) $v523->frameworkAppError($sf + ['engine' => 'pgsql', 'no_db' => true]), "not with 'no_db'")
        && str_contains((string) $v523->frameworkAppError($sf + ['db' => 'api', 'no_db' => true]), 'exclude each other'), 'Symfony: a database named after the app unless no_db (engine alone names its engine); db with no_db, or engine with no_db, refused');
    ok($v523->frameworkAppError($sf + ['worker' => 'async', 'scheduler' => true]) === null && $v523->frameworkAppError($sf + ['worker' => 'high,async']) === null
        && str_contains((string) $v523->frameworkAppError($sf + ['worker' => 'a b;c']), "Invalid 'worker'") && str_contains((string) $v523->frameworkAppError($sf + ['queue' => true]), "a Symfony app takes 'worker'")
        && str_contains((string) $v523->frameworkAppError($sf + ['ssr' => true]), "'ssr' is for Laravel Rust and Laravel Go apps")
        && str_contains((string) $v523->frameworkAppError($wp + ['worker' => 'async']), "'worker' is for Symfony apps") && str_contains((string) $v523->frameworkAppError($wp + ['scheduler' => true]), "WordPress's cron already runs")
        && $v523->frameworkAppError(['framework' => 'laravel-rust', 'repository' => 'git@github.com:acme/f.git', 'ssr' => true]) === null
        && str_contains((string) $v523->frameworkAppError(['framework' => 'laravel-rust', 'repository' => 'git@github.com:acme/f.git', 'worker' => 'async']), "a Laravel Rust app has 'queue'"),
        'Symfony: Messenger workers (transport names) and the scheduler with the app; WordPress has neither; ssr is a Laravel Rust app\'s, worker is not');
    $rs = ['framework' => 'laravel-rust', 'repository' => 'git@github.com:acme/blog.git'];
    ok($v523->frameworkAppError($rs) === null && $v523->frameworkAppError($rs + ['node' => 'ssr', 'engine' => 'pgsql', 'build' => 'npm run build', 'health_path' => '/healthz', 'node_version' => '24', 'queue' => false, 'scheduler' => false]) === null
        && $v523->frameworkAppError($rs + ['no_db' => true]) === null, 'Laravel Rust: its options, an engine without db (it has a database unless no_db), no_db');
    ok(str_contains((string) $v523->frameworkAppError($rs + ['node' => 'spa']), 'is a server') && str_contains((string) $v523->frameworkAppError($rs + ['start' => 'node x']), 'starts the binary Cipi builds')
        && str_contains((string) $v523->frameworkAppError($rs + ['output' => 'dist']), "'output' is not for Laravel Rust apps") && str_contains((string) $v523->frameworkAppError($rs + ['php' => '8.4']), 'PHP version does not apply')
        && str_contains((string) $v523->frameworkAppError($rs + ['no_db' => true, 'engine' => 'pgsql']), "not with 'no_db'"), '…not spa or static, no start, no output, no php, no engine with no_db');
    $v522 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.22.1'));
    ok(str_contains((string) $v522->frameworkAppError($wp), 'A WordPress app needs Cipi 5.23.0+') && str_contains((string) $v522->frameworkAppError($rs), 'A Laravel Rust app needs Cipi 5.23.0+') && $v522->frameworkAppError(['framework' => 'next']) === null, 'an older core is told so, before a job is queued (a Node preset is not held back)');
    $fwApps = $T . '/apps-frameworks.json';
    file_put_contents($fwApps, json_encode(['blog' => ['custom' => true, 'framework' => 'wordpress'], 'api' => ['custom' => true, 'framework' => 'symfony'], 'fast' => ['custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'laravel-rust'], 'web' => ['custom' => true, 'runtime' => 'node', 'node_framework' => 'next'], 'shop' => [], 'old' => ['custom' => true]]));
    $prevApps = $GLOBALS['CFG']['cipi.apps_json'] ?? null; $GLOBALS['CFG']['cipi.apps_json'] = $fwApps;
    ok($v523->getAppFramework('blog') === 'wordpress' && $v523->getAppFramework('api') === 'symfony' && $v523->getAppFramework('fast') === 'laravel-rust' && $v523->getAppFramework('web') === null && $v523->getAppFramework('shop') === null && $v523->getAppFramework('old') === null && $v523->getAppFramework('nope') === null,
        'framework of an app: wordpress, symfony, laravel-rust; null for Laravel, custom and Node apps (a Node preset is not a type)');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps;
    $actl = (string) file_get_contents($root . '/src/Http/Controllers/AppController.php');
    ok(str_contains($actl, "\$isNode = \$request->filled('node') || (\$request->filled('framework') && \$phpFw === null);") && str_contains($actl, '$this->validator->frameworkAppError([')
        && str_contains($actl, "\$args[] = '--no-db';") && str_contains($actl, "\$args[] = '--no-queue';") && str_contains($actl, "\$args[] = '--no-scheduler';")
        && str_contains($actl, "in_array(\$k, ['custom', 'octane', 'no_db', 'queue', 'scheduler', 'ssr', 'worker', 'public', 'shared_dirs', 'switch'], true)")
        && str_contains($actl, "\$args[] = '--ssr';") && str_contains($actl, "\$args[] = '--worker=' . escapeshellarg(\$worker);") && str_contains($actl, "\$args[] = '--scheduler';"),
        'the controller: WordPress and Symfony are not Node requests; the type is checked before the job; no_db, queue, scheduler, ssr and worker become their flags and nothing else');
    ok(str_contains($actl, "'framework' => \$this->validator->getAppFramework(\$name),") && str_contains($actl, "\$app['framework'] = \$this->validator->getAppFramework(\$name);"), 'GET /api/apps and /api/apps/{name} say framework');
    ok(str_contains($actl, "\$rustFields[\$key] = \$request->boolean(\$key) ? 'on' : 'off';") && str_contains($actl, "'queue', 'scheduler' and 'ssr' only apply to Laravel Rust and Laravel Go apps") && str_contains($actl, "foreach (['queue', 'scheduler', 'ssr'] as \$key)") && str_contains($actl, "does not apply to a Laravel Rust or Laravel Go app"), 'PUT /api/apps/{name}: queue, scheduler and ssr for a Laravel Rust app (--queue=on|off…); node, start, output refused for it');
    $mcpCreate = (string) file_get_contents($root . '/src/Mcp/Tools/AppCreateTool.php');
    ok(str_contains($mcpCreate, '$this->validator->frameworkAppError([') && str_contains($mcpCreate, "'no_db' => \$schema->boolean()") && str_contains($mcpCreate, "\$params['framework'] = \$phpFw;") && str_contains($mcpCreate, 'laravel-rust'), 'MCP AppCreate: the same types, the same checks');

    echo "--- the Rust toolchain and the wildcard guard (Cipi 5.23.0)\n";
    require_once $root . '/src/Services/CipiRustCliService.php';
    $rcli = new FakeCli; $rust = new CipiApi\Services\CipiRustCliService($rcli, new FakeVersion('5.23.0'));
    $rcli->next = ['output' => "\e[0m" . '{"installed":true,"version":"1.99.0","cargo":"1.99.0","channel":"stable","root":"/opt/cipi/rust","min_version":"1.99","meets_minimum":true,"apps":[{"app":"fast","queue":true,"scheduler":false,"ssr":true,"reverb":false,"toolchain":"1.99.0"},{"bad":1}],"toolchains":[{"name":"1.99.0","apps":["fast"]}],"toolchains_max":6}', 'exit_code' => 0, 'success' => true];
    $st = $rust->status();
    ok($rcli->ran === ['rust status --json'] && $st['installed'] === true && $st['version'] === '1.99.0' && $st['meets_minimum'] === true && $st['toolchains_max'] === 6
        && $st['apps'] === [['app' => 'fast', 'queue' => true, 'scheduler' => false, 'ssr' => true, 'reverb' => false, 'toolchain' => '1.99.0']] && $st['toolchains'] === [['name' => '1.99.0', 'apps' => ['fast']]],
        'GET /api/rust: the server\'s Rust, the pinned toolchains with their apps, each app with its options');
    $rcli->next = ['output' => '{"installed":false,"version":null,"cargo":null,"apps":[],"toolchains":[]}', 'exit_code' => 0, 'success' => true];
    ok($rust->status()['installed'] === false && $rust->status()['version'] === null && $rust->status()['channel'] === 'stable', '…not installed: said, with nothing invented');
    $rcli->next = ['output' => 'Rust 1.99.0', 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $rust->status()), 'invalid JSON'), '…an answer that is not JSON is an error, not an empty toolchain');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiRustCliService(new FakeCli, new FakeVersion('5.22.0')))->status()), '5.23.0'), '…an older core is told so');
    ok(CipiApi\Services\CipiRustCliService::command('install') === 'rust install' && CipiApi\Services\CipiRustCliService::command('prune') === 'rust prune'
        && CipiApi\Services\CipiRustCliService::cleanCommand('fast') === "rust clean 'fast'" && thrown(fn () => CipiApi\Services\CipiRustCliService::command('remove')) !== null,
        'the jobs: install, update, prune, an app\'s build cache — removing Rust is not one of them');
    $perm = new FakeCli;
    ok($perm->commandIsPermitted('rust status --json') && $perm->commandIsPermitted('rust update') && $perm->commandIsPermitted("rust clean 'fast'") && $perm->commandIsPermitted('nginx wildcards --json') && $perm->commandIsPermitted('nginx wildcards sync')
        && ! $perm->commandIsPermitted('rust remove') && ! $perm->commandIsPermitted('nginx wildcards'), 'the commands the API may run: those, spelled out');
    ok(CipiApi\Services\CipiJobAbilities::forType('rust-install') === 'node-runtimes-manage' && CipiApi\Services\CipiJobAbilities::forType('rust-prune') === 'node-runtimes-manage'
        && CipiApi\Services\CipiJobAbilities::forType('rust-clean') === 'node-manage', 'their jobs are read with the abilities of the Node family');
    $wcli = new FakeCli; $wng = new CipiApi\Services\CipiNginxCliService($wcli, new CipiApi\Services\CipiOutputParser);
    $wcli->next = ['output' => '{"file":"/etc/nginx/sites-available/~cipi-wildcard-guard","active":true,"names":[{"name":"crm.example.com","wildcard":"*.example.com","vhost":"crm","wildcard_vhost":"shop","https":true,"http3":false,"sockets":["tcp4","tcp6"]}]}', 'exit_code' => 0, 'success' => true];
    $w = $wng->wildcards();
    ok($wcli->ran === ['nginx wildcards --json'] && $w['active'] === true && $w['names'] === [['name' => 'crm.example.com', 'wildcard' => '*.example.com', 'app' => 'crm', 'wildcard_app' => 'shop', 'https' => true, 'http3' => false, 'sockets' => ['tcp4', 'tcp6']]],
        'GET /api/nginx/wildcards: each held name, the wildcard above it, the two apps, the sockets it is held on');
    $wcli->ran = []; $wng->wildcardsSync();
    ok($wcli->ran === ['nginx wildcards sync', 'nginx wildcards --json'], 'POST /api/nginx/wildcards/sync: the guard written again, then the report');
    $wcli->next = ['output' => 'Use: cipi nginx show|edit|set|reset <app>', 'exit_code' => 1, 'success' => false];
    ok(str_contains((string) thrown(fn () => $wng->wildcards()), 'Cipi 5.23.0+ is required'), '…a core that does not know the command is told what it needs');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/rust', [RustController::class, 'status'])->middleware('ability:node-view');") && str_contains($routes, "Route::post('/rust/prune', [RustController::class, 'prune'])->middleware('ability:node-runtimes-manage');")
        && str_contains($routes, "Route::post('/apps/{name}/rust/clean', [RustController::class, 'clean'])->middleware('ability:node-manage');")
        && str_contains($routes, "Route::get('/nginx/wildcards', [NginxController::class, 'wildcards'])->middleware('ability:nginx-view');")
        && str_contains($routes, "Route::post('/nginx/wildcards/sync', [NginxController::class, 'wildcardsSync'])->middleware('ability:nginx-manage');") && ! str_contains($routes, "'/rust/remove'") && ! preg_match("#Route::delete\\('/rust#", $routes),
        'routes: reading under the view abilities, changes under the manage ones; no route removes Rust');
    $rctl = (string) file_get_contents($root . '/src/Http/Controllers/RustController.php');
    ok(str_contains($rctl, '$this->validator->isRustApp($name)') && str_contains($rctl, "is not a Laravel Rust app\"], 409") && str_contains($rctl, 'CipiRustCliService::MIN_CIPI'), 'the controller: an app that is not a Laravel Rust app is a 409, an older core a 503, before any job');
    $GLOBALS['CFG']['cipi.apps_json'] = $fwApps;
    ok($v523->isRustApp('fast') && ! $v523->isRustApp('web') && ! $v523->isRustApp('api') && ! $v523->isRustApp('nope'), 'a Laravel Rust app is told from a Node app and a Symfony one');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps;
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $acr = $spec['components']['schemas']['AppCreateRequest']['properties'];
    ok(version_compare($spec['info']['version'], '1.52.0', '>=') && array_slice(array_values(array_diff($acr['framework']['enum'], ['laravel-go'])), -3) === ['wordpress', 'symfony', 'laravel-rust'] && isset($acr['no_db'], $acr['queue'], $acr['scheduler'])
        && isset($spec['components']['schemas']['AppEditRequest']['properties']['queue'], $spec['components']['schemas']['AppEditRequest']['properties']['scheduler']), 'OpenAPI 1.52.0: the three frameworks, no_db, queue and scheduler on create; queue and scheduler on edit');

    echo "--- 1.53.0 (Cipi 5.24.0): the server's domain, webhooks for every type, previews, each type's commands, logs and .env\n";
    foreach (['CipiServerDomainService', 'ServerDomainRefusedException', 'CipiWebhookService', 'CipiPreviewService', 'CipiAppRunService', 'CipiAppDeployConfigService'] as $c) {
        require_once $root . '/src/Services/' . $c . '.php';
    }
    class SeqCli extends FakeCli {
        public array $queue = [];
        public function run(string $command): array {
            if (! $this->commandIsPermitted($command)) { return ['output' => "Command not allowed: {$command}", 'exit_code' => 1, 'success' => false]; }
            $this->ran[] = $command;
            return array_shift($this->queue) ?? $this->next;
        }
    }
    $j = fn (array $d, int $rc = 0) => ['output' => json_encode($d), 'exit_code' => $rc, 'success' => $rc === 0];
    $txt = fn (string $t, int $rc = 0) => ['output' => $t, 'exit_code' => $rc, 'success' => $rc === 0];
    $apps524 = $T . '/apps-524.json';
    file_put_contents($apps524, json_encode([
        'shop' => ['repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'webhook_auto' => 'off'],
        'blog' => ['custom' => true, 'framework' => 'wordpress', 'repository' => 'git@github.com:acme/blog.git', 'branch' => 'main', 'docroot' => ''],
        'bed' => ['custom' => true, 'framework' => 'wordpress', 'repository' => 'git@github.com:acme/bed.git', 'branch' => 'main', 'docroot' => 'web'],
        'rad' => ['custom' => true, 'framework' => 'wordpress', 'repository' => 'git@github.com:acme/rad.git', 'branch' => 'main', 'docroot' => 'public'],
        'api' => ['custom' => true, 'framework' => 'symfony', 'repository' => 'git@github.com:acme/api.git', 'branch' => 'main'],
        'fast' => ['custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'laravel-rust', 'repository' => 'https://github.com/laravel/rust.git', 'branch' => '0.x', 'git_public' => true],
        'web' => ['custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'next', 'repository' => 'git@github.com:acme/web.git', 'branch' => 'main'],
        'site' => ['custom' => true, 'repository' => ''],
        'shopfx7asfy' => ['repository' => 'git@github.com:acme/shop.git', 'branch' => 'feature/x', 'preview_of' => 'shop'],
    ]));
    $GLOBALS['CFG']['cipi.apps_json'] = $apps524;
    $v524 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.24.0'));
    $ver524 = new FakeVersion('5.24.0'); $ver523 = new FakeVersion('5.23.3');
    ok(array_map(fn ($a) => $v524->getAppKind($a), ['shop', 'blog', 'api', 'fast', 'web', 'site']) === ['laravel', 'wordpress', 'symfony', 'laravel-rust', 'node', 'custom'], 'what an app is, in one word: laravel, wordpress, symfony, laravel-rust, node, custom');
    ok($v524->getPreviewOf('shopfx7asfy') === 'shop' && $v524->getPreviewOf('shop') === null && $v524->isPublicRepository('fast') && ! $v524->isPublicRepository('shop') && ! $v524->isWebhookAuto('shop') && $v524->isWebhookAuto('blog'),
        'an app says whether it is a preview, whether its repository is somebody else\'s, whether a push deploys');
    ok($v524->coreOlderThan('5.25.0') && ! $v524->coreOlderThan('5.24.0') && ! (new CipiApi\Services\CipiValidationService)->coreOlderThan('9.0.0'), 'coreOlderThan: known and older — an unknown core answers for itself');

    // The .env of every app that has one.
    $envG = new class(new FakeCli, $v524, $ver524) extends CipiApi\Services\CipiAppEnvService {
        public function guard(string $a): ?string { try { $this->assertLaravelApp($a); return null; } catch (\Throwable $e) { return $e->getMessage(); } }
    };
    ok($envG->guard('shop') === null && $envG->guard('blog') === null && $envG->guard('api') === null && $envG->guard('fast') === null && $envG->guard('web') === null,
        '.env: a WordPress, Symfony, Laravel Rust or Node app has one (they were refused as "custom apps")');
    ok(str_contains((string) $envG->guard('site'), 'is a custom app and has no .env') && str_contains((string) $envG->guard('nope'), 'not found'), '…a plain custom app still has none');

    // Deploy options, per type.
    $dcli = new FakeCli; $dcli->next = $j(['app' => 'x', 'keep_releases' => 5]);
    $dc = new CipiApi\Services\CipiAppDeployConfigService($dcli, $v524, $ver524);
    $dc->update('api', ['migrate' => false, 'keep_releases' => 3]);
    ok($dcli->ran === ["app deploy-config 'api' --keep-releases='3' --no-migrate --json"], 'deploy-config: a Symfony app has its recipe — releases kept, Doctrine migrations on or off');
    $dcli->ran = []; $dc->update('blog', ['node_build' => null]); $dc->update('fast', ['migrate' => true]); $dc->show('bed');
    ok($dcli->ran === ["app deploy-config 'blog' --no-node-build --json", "app deploy-config 'fast' --migrate --json", "app deploy-config 'bed' --json"], '…WordPress (its asset build), Laravel Rust (its migrations: refused before, as a Node app)');
    $dcli->ran = [];
    ok(str_contains((string) thrown(fn () => $dc->update('blog', ['migrate' => true])), "'blog' is a WordPress app: its recipe has no artisan hooks") && str_contains((string) thrown(fn () => $dc->update('api', ['optimize' => true])), 'not optimize')
        && str_contains((string) thrown(fn () => $dc->update('fast', ['node_build' => 'npm run build'])), 'not node_build') && str_contains((string) thrown(fn () => $dc->update('web', ['migrate' => true])), 'is a Node app') && $dcli->ran === [],
        '…what a type does not take is refused before the CLI: no migrations for WordPress, no artisan hooks for any');
    ok(str_contains((string) thrown(fn () => $dc->show('site')), 'is a custom app and has no deploy.php recipe')
        && str_contains((string) thrown(fn () => (new CipiApi\Services\CipiAppDeployConfigService(new FakeCli, $v524, new FakeVersion('5.22.1')))->show('api')), '5.23.0'), '…a custom app has no recipe; a Symfony app on a core that does not know the type is told so');

    // Commands, per type.
    $run = new CipiApi\Services\CipiAppRunService($v524);
    ok(in_array('wp', $run->allowedCommands(), true) && thrown(fn () => $run->validateCommand('wp plugin list')) === null && thrown(fn () => $run->validateCommand('php bin/console cache:clear')) === null,
        'run: wp (WP-CLI) is on the list, and Symfony\'s console is php bin/console');
    ok(str_contains((string) thrown(fn () => $run->validateCommand('wp shell')), 'not allowed') && str_contains((string) thrown(fn () => $run->validateCommand('wp db cli')), 'wp db cli is interactive')
        && str_contains((string) thrown(fn () => $run->validateCommand('wp post edit 1')), 'not allowed') && str_contains((string) thrown(fn () => $run->validateCommand('wp plugin list --prompt=name')), 'interactive')
        && thrown(fn () => $run->validateCommand('wp cli version')) === null && thrown(fn () => $run->validateCommand('wp db check')) === null, '…wp: no shell, no editor, no prompt, no database console — and wp cli version is none of those');
    $bad = [];
    foreach (CipiApi\Services\CipiAppRunService::SUGGESTED as $kind => $list) { foreach ($list as $cmd) { if (thrown(fn () => $run->validateCommand($cmd)) !== null) { $bad[] = "{$kind}: {$cmd}"; } } }
    ok($bad === [] && array_keys(CipiApi\Services\CipiAppRunService::SUGGESTED) === ['laravel', 'wordpress', 'symfony', 'laravel-rust', 'laravel-go', 'node', 'custom'], 'every suggestion, for every kind of app, passes the checks a command is put through: ' . implode('; ', $bad));
    $cf = $run->commandsFor('blog');
    ok($cf['type'] === 'wordpress' && $cf['suggested'][0] === 'wp core version' && $run->commandsFor('api')['suggested'][1] === 'php bin/console cache:clear' && $run->commandsFor('shop')['suggested'][0] === 'composer install --no-dev --no-interaction'
        && $run->commandsFor('web')['type'] === 'node' && $run->commandsFor('fast')['type'] === 'laravel-rust' && $run->commandsFor('site')['suggested'][2] === 'git status' && thrown(fn () => $run->commandsFor('nope')) !== null,
        'GET /api/apps/{name}/run-commands: the kind of the app, and what is worth running in it');

    // Logs, per type.
    $logs = new class(new CipiApi\Services\CipiLogReader, $v524, new FakeCli) extends CipiApi\Services\CipiAppLogsService {
        public function patterns(string $a, string $t): array { return $this->resolvePatterns($a, $t); }
    };
    ok($logs->availableTypes('shop') === ['laravel', 'nginx', 'php', 'worker', 'deploy'] && $logs->availableTypes('api') === ['symfony', 'nginx', 'php', 'worker', 'deploy'] && $logs->availableTypes('blog') === ['wordpress', 'nginx', 'php', 'deploy']
        && $logs->availableTypes('web') === ['node', 'nginx', 'deploy'] && $logs->availableTypes('fast') === ['rust', 'nginx', 'worker', 'deploy'] && $logs->availableTypes('site') === ['nginx', 'php'],
        'logs: the types an app has, its own first — no PHP for a Node app, no worker for WordPress, no deploys without a repository');
    ok($logs->ownType('api') === 'symfony' && $logs->ownType('fast') === 'rust' && $logs->ownType('site') === null, '…and which one is the app\'s own');
    ok($logs->patterns('api', 'app') === ['/home/api/shared/var/log/*.log'] && $logs->patterns('api', 'symfony') === $logs->patterns('api', 'app') && $logs->patterns('shop', 'laravel') === ['/home/shop/shared/storage/logs/*.log']
        && $logs->patterns('blog', 'wordpress') === ['/home/blog/current/wp-content/debug.log', '/home/blog/logs/wordpress*.log'] && $logs->patterns('bed', 'app')[0] === '/home/bed/current/web/app/debug.log'
        && $logs->patterns('rad', 'app') === ['/home/rad/current/public/content/debug.log', '/home/rad/shared/storage/logs/*.log', '/home/rad/logs/wordpress*.log']
        && $logs->patterns('web', 'node') === ['/home/web/logs/node-*.log'] && $logs->patterns('fast', 'rust') === ['/home/fast/logs/node-*.log', '/home/fast/shared/storage/logs/*.log'] && $logs->patterns('site', 'app') === ['/home/site/logs/*.log'],
        '…where each kind writes it: storage/logs, var/log, debug.log (Bedrock: web/app; Radicle: public/content, and Acorn\'s storage/logs), the Node process');
    ok($logs->patterns('shop', 'all') === ['/home/shop/shared/storage/logs/*.log', '/home/shop/logs/*.log'] && $logs->patterns('web', 'all') === ['/home/web/logs/*.log'] && $logs->patterns('blog', 'all') === ['/home/blog/current/wp-content/debug.log', '/home/blog/logs/*.log'],
        '…all: the app\'s own log first, then ~/logs, nothing named twice');
    ok($logs->typeError('api', 'symfony') === null && $logs->typeError('api', 'nginx') === null && $logs->typeError('site', 'laravel') === null && str_contains((string) $logs->typeError('api', 'wordpress'), "is a symfony app: it has no wordpress log. Its types: all, app, symfony, nginx, php, worker, deploy.")
        && str_starts_with((string) thrown(fn () => $logs->readPaginated('api', 'wordpress')), 'InvalidArgumentException') && str_starts_with((string) thrown(fn () => $logs->read('blog', 'node')), 'InvalidArgumentException'),
        '…the log of another kind of app is a 422, with the types this one has');
    ok($logs->typeError('api', 'laravel') === null && $logs->typeError('blog', 'laravel') === null && $logs->typeError('web', 'laravel') === null && $logs->patterns('api', 'laravel') === $logs->patterns('api', 'app') && $logs->patterns('blog', 'laravel') === $logs->patterns('blog', 'app'),
        '…but "laravel", the name the app\'s own log had for every kind, still answers with it: a client that was not updated keeps reading a Symfony app\'s var/log');
    $lcli = new FakeCli; $lcli->next = $txt("===CIPI_LOG_FILE:/home/api/shared/var/log/prod.log:2===\none\ntwo\n===CIPI_LOG_END===");
    $lr = (new CipiApi\Services\CipiAppLogsService(new CipiApi\Services\CipiLogReader, $v524, $lcli))->readPaginated('api', 'app', 1, 50);
    ok($lcli->ran === ["app logs read 'api' --type=app --page=1 --per-page=50"] && $lr['app_log'] === 'symfony' && $lr['available_types'][0] === 'symfony' && $lr['files'][0]['path'] === '/home/api/shared/var/log/prod.log', 'GET /api/apps/{name}/logs?type=app: read by the CLI, with the name of the app\'s own log');

    // The server's domain.
    $state = ['configured' => true, 'domain' => 'cipi.example.com', 'wildcard' => '*.cipi.example.com', 'webhooks' => ['host' => 'webhooks.cipi.example.com', 'url' => 'https://webhooks.cipi.example.com/<app>', 'certificate' => true, 'https' => true, 'apps' => ['shop', 'blog', 7]],
        'api_suggestion' => 'api.cipi.example.com', 'api_domain' => null, 'preview_pattern' => '<app>-<branch>-<random>.cipi.example.com', 'previews' => [['name' => 'shopfx7asfy', 'app' => 'shop', 'branch' => 'feature/x', 'domain' => 'shop-feature-x-7asfy.cipi.example.com'], ['bad' => 1]]];
    $scli = new SeqCli; $scli->next = $j($state); $sd = new CipiApi\Services\CipiServerDomainService($scli, $ver524);
    $st = $sd->status();
    ok($scli->ran === ['server domain status --json'] && $st['configured'] === true && $st['domain'] === 'cipi.example.com' && $st['webhooks']['apps'] === ['shop', 'blog'] && $st['webhooks']['certificate'] === true && $st['api_suggestion'] === 'api.cipi.example.com' && $st['api_domain'] === null
        && $st['previews'] === [['name' => 'shopfx7asfy', 'app' => 'shop', 'branch' => 'feature/x', 'domain' => 'shop-feature-x-7asfy.cipi.example.com']], 'GET /api/server/domain: the wildcard, the webhook host with its certificate and apps, the name suggested for the API, the previews');
    $scli->next = $j(['configured' => false, 'domain' => null, 'wildcard' => null, 'webhooks' => null, 'api_suggestion' => null, 'previews' => []]);
    $none = $sd->status(); ok($none['configured'] === false && $none['domain'] === null && $none['webhooks'] === null && $none['previews'] === [], '…a server without one: said, with nothing invented');
    ok(CipiApi\Services\CipiServerDomainService::base('*.Example.com') === 'example.com' && CipiApi\Services\CipiServerDomainService::base('*.cipi.example.com.') === 'cipi.example.com' && CipiApi\Services\CipiServerDomainService::base('example.com') === 'example.com'
        && CipiApi\Services\CipiServerDomainService::base('*') === null && CipiApi\Services\CipiServerDomainService::base('*.*.example.com') === null && CipiApi\Services\CipiServerDomainService::base("x.com; rm -rf /") === null && CipiApi\Services\CipiServerDomainService::base('') === null,
        'the domain: a wildcard, given with or without its "*.", a third level too — what is not a domain is refused');
    $scli->ran = []; $scli->next = $j(['configured' => false, 'domain' => null, 'webhooks' => null, 'previews' => []]);
    ok($sd->setCommand('*.Cipi.Example.com') === "server domain set '*.cipi.example.com'" && $scli->ran === ['server domain status --json'], 'PUT /api/server/domain: the command of a job — nothing is changed while the request waits');
    ok($sd->setCommand('cipi.example.com', false, true) === "server domain set '*.cipi.example.com' --no-ssl --skip-dns-check", '…ssl: false and skip_dns_check: true are the CLI\'s two flags');
    $scli->ran = []; ok(str_starts_with((string) thrown(fn () => $sd->setCommand('not a domain')), 'InvalidArgumentException') && $scli->ran === [], '…what is not a domain never reaches the CLI');
    $scli->next = $j($state);
    ok($sd->setCommand('*.cipi.example.com') === "server domain set '*.cipi.example.com'"
        && str_starts_with((string) thrown(fn () => $sd->setCommand('*.other.example.com')), "CipiApi\Services\ServerDomainRefusedException: The server's domain is cipi.example.com, and previews live under it: shopfx7asfy"),
        '…the same domain again is fine (its certificate, its endpoints); another one while previews live under this one is refused before a job (422)');
    ok(str_starts_with((string) thrown(fn () => $sd->removeCommand()), 'CipiApi\Services\ServerDomainRefusedException: Previews live under cipi.example.com: shopfx7asfy'), 'DELETE /api/server/domain: refused while previews live under it');
    $scli->next = $j(['configured' => true, 'domain' => 'cipi.example.com', 'webhooks' => null, 'previews' => []]);
    ok($sd->removeCommand() === 'server domain remove --yes', '…and the command of a job otherwise');
    $scli->next = $j(['configured' => false, 'domain' => null, 'webhooks' => null, 'previews' => []]);
    ok($sd->removeCommand() === null, '…no domain: nothing to queue (422)');
    $scli->ran = []; $scli->next = $j($state); $sd->sync();
    ok($scli->ran === ['server domain sync', 'server domain status --json'], 'POST /api/server/domain/sync: local, answered at once with the state after it');
    $scli->queue = [$txt("[ERROR] No server domain is set\n", 1)];
    ok(str_starts_with((string) thrown(fn () => $sd->sync()), 'CipiApi\Services\ServerDomainRefusedException: No server domain is set'), '…its refusal is the CLI\'s, in its words (422)');
    $scli->queue = [];
    $sdc = (string) file_get_contents($root . '/src/Http/Controllers/ServerDomainController.php');
    ok(str_contains($sdc, "\$this->jobs->dispatch('server-domain-set', \$command") && str_contains($sdc, "\$this->jobs->dispatch('server-domain-remove', \$command") && substr_count($sdc, "'status' => 'pending'], 202") === 2
        && CipiApi\Services\CipiJobAbilities::ABILITIES['server-domain-set'] === 'nginx-manage' && CipiApi\Services\CipiJobAbilities::ABILITIES['server-domain-remove'] === 'nginx-manage',
        'setting and removing are jobs under nginx-manage: a certificate and every app\'s webhook on its provider outlast a request');
    $op = new CipiApi\Services\CipiOutputParser;
    ok($op->parse('server-domain-set', "[INFO] Server domain: *.cipi.example.com\n[OK] Saved\n[OK] Certificate installed for webhooks.cipi.example.com\n") === ['domain' => 'cipi.example.com', 'webhooks' => 'https://webhooks.cipi.example.com/<app>', 'certificate' => true]
        && $op->parse('preview-create', "…\n  PREVIEW_NAME: shopnewcart7asfy\n  PREVIEW_URL: https://shop-new-cart-7asfy.cipi.example.com\n") === ['preview' => 'shopnewcart7asfy', 'url' => 'https://shop-new-cart-7asfy.cipi.example.com'],
        'job results: the domain and where webhooks answer; the name and the URL of a new preview');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiServerDomainService(new FakeCli, $ver523))->status()), 'The server domain needs Cipi 5.24.0+'), '…an older core is told so, and nothing is run');

    // The webhook of an app.
    $hook = ['app' => 'blog', 'available' => true, 'reason' => null, 'mode' => 'server', 'url' => 'https://webhooks.cipi.example.com/blog', 'token' => 'abc123', 'branch' => 'main', 'auto' => true, 'agent' => false, 'ready' => true, 'needs' => null,
        'server_domain' => 'cipi.example.com', 'provider' => 'github', 'registered' => true, 'hook_id' => 77, 'registered_url' => 'https://webhooks.cipi.example.com/blog', 'in_sync' => true, 'public' => false];
    $wcli = new SeqCli; $wcli->next = $j($hook); $wh = new CipiApi\Services\CipiWebhookService($wcli, $v524, $ver524);
    $w = $wh->show('blog');
    ok($wcli->ran === ["app webhook show 'blog' --json"] && $w['mode'] === 'server' && $w['url'] === 'https://webhooks.cipi.example.com/blog' && $w['token'] === 'abc123' && $w['auto'] === true && $w['hook_id'] === '77' && $w['registered'] === true && $w['ready'] === true,
        'GET /api/apps/{name}/webhook: where a push goes, who answers, the secret, automatic or not, what the provider has — for a WordPress app as for any other');
    $wcli->next = $j(['available' => false, 'reason' => 'the repository is public and not yours', 'mode' => 'bogus', 'public' => true]);
    $w = $wh->show('fast'); ok($w['available'] === false && $w['public'] === true && $w['mode'] === 'none' && $w['url'] === null && $w['token'] === null && $w['auto'] === true, '…a public repository that is not yours: no webhook, and why; an unknown mode is not passed on');
    ok($w['can_enable'] === false, '…a core that does not say whether it can be turned on: it is not offered');
    $wcli->next = $j(['available' => false, 'reason' => 'it is not turned on for this app (cipi app webhook auto old on)', 'mode' => 'none', 'can_enable' => true]);
    $w = $wh->show('fast'); ok($w['can_enable'] === true && $w['available'] === false && $w['url'] === null, '…a custom PHP app from before, on a server with a domain: no webhook, and it can have one');
    $wcli->ran = []; $wcli->next = $j(['auto' => false] + $hook); $w = $wh->setAuto('blog', false);
    ok($wcli->ran === ["app webhook auto 'blog' off", "app webhook show 'blog' --json"] && $w['auto'] === false, 'PUT /api/apps/{name}/webhook/auto: off, then the webhook after it');
    $wcli->ran = []; $wh->setAuto('shop', true); ok($wcli->ran[0] === "app webhook auto 'shop' on", '…and on');
    $wcli->ran = []; $wcli->queue = [$txt("✓ Secret saved\nWEBHOOK_URL: https://webhooks.cipi.example.com/blog\nWEBHOOK_TOKEN: new\nWEBHOOK_ID: 90\nWEBHOOK_ROTATED: true\nWEBHOOK_REGISTERED: true")];
    $r = $wh->rotate('blog');
    ok($wcli->ran === ["app webhook rotate 'blog'", "app webhook show 'blog' --json"] && $r['registered'] === true && str_contains($r['message'], 'registered on the Git provider'), 'POST /api/apps/{name}/webhook/rotate: a new secret, registered');
    $wcli->queue = [$txt("WEBHOOK_TOKEN: new\nWEBHOOK_REGISTERED: false")]; $r = $wh->rotate('blog');
    ok($r['registered'] === false && str_contains($r['message'], 'still has the old one'), '…without a provider token the secret changes here, and the answer says the provider has to be told');
    $wcli->queue = [$txt("[ERROR] 'site' has no webhook: the app has no Git repository", 1)];
    ok(str_starts_with((string) thrown(fn () => $wh->rotate('site')), "CipiApi\Services\ServerDomainRefusedException: 'site' has no webhook") && str_starts_with((string) thrown(fn () => $wh->show('nope')), 'OutOfBoundsException')
        && str_contains((string) thrown(fn () => (new CipiApi\Services\CipiWebhookService(new FakeCli, $v524, $ver523))->show('blog')), '5.24.0'), '…an app without a webhook is a 422, an unknown app a 404, an older core a 503');

    // Previews.
    $pcli = new SeqCli; $pv = new CipiApi\Services\CipiPreviewService($pcli, $v524, $ver524);
    $pcli->next = $j(['server_domain' => 'cipi.example.com', 'previews' => [['name' => 'shopfx7asfy', 'app' => 'shop', 'branch' => 'feature/x', 'domain' => 'shop-feature-x-7asfy.cipi.example.com', 'url' => 'https://shop-feature-x-7asfy.cipi.example.com', 'php' => '8.4', 'created_at' => '2026-12-02T10:00:00Z', 'keep' => false, 'auto' => true, 'webhook' => true, 'database' => 'shopfx7asfy'], 'x']]);
    $pl = $pv->list();
    ok($pcli->ran === ['preview list --json'] && $pl['server_domain'] === 'cipi.example.com' && count($pl['previews']) === 1 && $pl['previews'][0]['name'] === 'shopfx7asfy' && $pl['previews'][0]['database'] === 'shopfx7asfy' && $pl['previews'][0]['keep'] === false,
        'GET /api/previews: each preview with its app, branch, URL, database and whether it is kept');
    $pcli->ran = []; $pv->list('shop'); ok($pcli->ran === ["preview list 'shop' --json"] && str_starts_with((string) thrown(fn () => $pv->list('nope')), 'OutOfBoundsException'), 'GET /api/apps/{name}/previews: that app\'s');
    ok($pv->createCommand('shop', 'feature/New_Cart') === "preview create 'shop' 'feature/New_Cart'" && $pv->createCommand('api', 'fix', ['db' => 'none', 'deploy' => false, 'ssl' => false, 'keep' => true]) === "preview create 'api' 'fix' --db=none --no-deploy --no-ssl --keep"
        && $pv->createCommand('shop', 'feature/y', ['db' => 'copy']) === "preview create 'shop' 'feature/y' --db=copy", 'POST /api/apps/{name}/previews: the job\'s command — db (empty, copy, none), deploy, ssl, keep');
    ok(str_contains((string) thrown(fn () => $pv->createCommand('shop', 'main')), "is the branch 'shop' itself deploys") && str_contains((string) thrown(fn () => $pv->createCommand('shop', 'feature/x')), "already has a preview of 'feature/x': shopfx7asfy")
        && str_contains((string) thrown(fn () => $pv->createCommand('site', 'x')), 'is a custom app') && str_contains((string) thrown(fn () => $pv->createCommand('shopfx7asfy', 'y')), 'is itself a preview')
        && str_contains((string) thrown(fn () => $pv->createCommand('shop', 'feature/y', ['db' => 'none'])), 'A Laravel app always has its own database') && str_contains((string) thrown(fn () => $pv->createCommand('shop', 'a b; rm')), 'Invalid branch')
        && str_contains((string) thrown(fn () => $pv->createCommand('shop', 'x', ['db' => 'all'])), 'db is one of') && str_starts_with((string) thrown(fn () => $pv->createCommand('nope', 'x')), 'OutOfBoundsException'),
        '…what cannot work is refused before a job is queued: the app\'s own branch, a branch that has a preview, a custom app, a preview, a Laravel app without a database, a bad branch');
    ok($pv->deleteCommand('shopfx7asfy') === "preview delete 'shopfx7asfy' --yes" && str_contains((string) thrown(fn () => $pv->deleteCommand('shop')), "'shop' is not a preview: an app is deleted with DELETE /api/apps/shop") && str_starts_with((string) thrown(fn () => $pv->deleteCommand('nope')), 'OutOfBoundsException'),
        'DELETE /api/previews/{name}: a preview only — this route never deletes an app');
    $pcli->ran = []; $pcli->queue = [$txt('✓ kept')]; $k = $pv->keep('shopfx7asfy', true);
    ok($pcli->ran === ["preview keep 'shopfx7asfy' on", 'preview list --json'] && $k['name'] === 'shopfx7asfy' && str_contains((string) thrown(fn () => $pv->keep('shop', true)), 'is not a preview'), 'PUT /api/previews/{name}/keep: on or off, a preview only');
    ok(str_contains((string) thrown(fn () => (new CipiApi\Services\CipiPreviewService(new FakeCli, $v524, $ver523))->list()), 'Previews of a branch needs Cipi 5.24.0+'), '…an older core is told so');

    $perm = new FakeCli;
    ok($perm->commandIsPermitted('server domain status --json') && $perm->commandIsPermitted("server domain set '*.example.com'") && $perm->commandIsPermitted('server domain remove --yes') && $perm->commandIsPermitted('server domain sync')
        && $perm->commandIsPermitted("app webhook show 'x' --json") && $perm->commandIsPermitted("app webhook auto 'x' off") && $perm->commandIsPermitted("app webhook rotate 'x'") && $perm->commandIsPermitted('preview list --json')
        && $perm->commandIsPermitted("preview create 'shop' 'x'") && $perm->commandIsPermitted("preview delete 'p' --yes") && $perm->commandIsPermitted("preview keep 'p' on")
        && ! $perm->commandIsPermitted('preview sweep') && ! $perm->commandIsPermitted('server domain remove') && ! $perm->commandIsPermitted('server domain'), 'the commands the API may run: those, spelled out — the sweep is the server\'s cron, and a remove is always --yes');
    ok(CipiApi\Services\CipiJobAbilities::forType('preview-create') === 'apps-create' && CipiApi\Services\CipiJobAbilities::forType('preview-delete') === 'apps-delete'
        && CipiApi\Services\CipiJobTimeout::forCommand("preview create 'shop' 'feature/x'") === CipiApi\Services\CipiJobTimeout::DEPLOY_SECONDS && CipiApi\Services\CipiJobTimeout::forCommand("preview delete 'p' --yes") === CipiApi\Services\CipiJobTimeout::SECONDS,
        'a preview is created under apps-create and deleted under apps-delete; a create ends with a deploy, and may run as long as one');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $want = ["Route::get('/apps/{name}/webhook', [WebhookController::class, 'show'])->middleware('ability:apps-edit');", "Route::put('/apps/{name}/webhook/auto', [WebhookController::class, 'auto'])->middleware('ability:apps-edit');",
        "Route::post('/apps/{name}/webhook/rotate', [WebhookController::class, 'rotate'])->middleware('ability:apps-edit');", "Route::get('/previews', [PreviewController::class, 'list'])->middleware('ability:apps-view');",
        "Route::post('/apps/{name}/previews', [PreviewController::class, 'create'])->middleware('ability:apps-create');", "Route::delete('/previews/{name}', [PreviewController::class, 'delete'])->middleware('ability:apps-delete');",
        "Route::get('/server/domain', [ServerDomainController::class, 'show'])->middleware('ability:apps-view');", "Route::put('/server/domain', [ServerDomainController::class, 'update'])->middleware('ability:nginx-manage');",
        "Route::delete('/server/domain', [ServerDomainController::class, 'destroy'])->middleware('ability:nginx-manage');", "Route::get('/apps/{name}/run-commands', [AppRunController::class, 'commandsFor'])->middleware('ability:apps-run');"];
    ok(array_filter($want, fn ($r) => ! str_contains($routes, $r)) === [], 'routes: the webhook under apps-edit (its answer has the secret), previews under the abilities of apps, the server domain read by whoever lists apps and changed under nginx-manage');
    $actl = (string) file_get_contents($root . '/src/Http/Controllers/AppController.php');
    ok(str_contains($actl, "\$args[] = '--public';") && str_contains($actl, "\$publicFlag = \$wanted ? '--public' : '--no-public';") && str_contains($actl, "'public_repository' => \$this->validator->isPublicRepository(\$name),")
        && str_contains($actl, "\$app['preview_of'] = \$this->validator->getPreviewOf(\$name);") && str_contains($actl, "'kind' => \$this->validator->getAppKind(\$name),") && str_contains($actl, "\$app['webhook_auto'] = \$this->validator->isWebhookAuto(\$name);"),
        'POST and PUT /api/apps take public (a public repository that is not yours); GET says kind, preview_of, public_repository and webhook_auto');
    $art = (string) file_get_contents($root . '/src/Http/Controllers/ArtisanController.php');
    ok(str_contains($art, '$this->validator->isCustomApp($name) && ! $this->validator->isCompiledApp($name)'), 'POST /api/apps/{name}/artisan: a Laravel Rust app has its commands compiled in, and is no longer refused as a custom app');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps;
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $paths = $spec['paths'] ?? [];
    ok(version_compare($spec['info']['version'], '1.53.0', '>=') && isset($paths['/server/domain']['get'], $paths['/server/domain']['put'], $paths['/server/domain']['delete'], $paths['/server/domain/sync']['post'],
        $paths['/apps/{name}/webhook']['get'], $paths['/apps/{name}/webhook/auto']['put'], $paths['/apps/{name}/webhook/rotate']['post'], $paths['/previews']['get'], $paths['/apps/{name}/previews']['get'], $paths['/apps/{name}/previews']['post'],
        $paths['/previews/{name}']['delete'], $paths['/previews/{name}/keep']['put'], $paths['/apps/{name}/run-commands']['get'])
        && in_array('app', $paths['/apps/{name}/logs']['get']['parameters'][1]['schema']['enum'], true)
        && isset($spec['components']['schemas']['AppCreateRequest']['properties']['public'], $spec['components']['schemas']['AppEditRequest']['properties']['public']), 'OpenAPI 1.53.0: the thirteen new operations, public on create and edit, the log type app');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $hookTool = (string) file_get_contents($root . '/src/Mcp/Tools/AppWebhookShowTool.php');
    ok(str_contains($mcp, 'ServerDomainShowTool::class') && str_contains($mcp, 'PreviewListTool::class') && str_contains($mcp, 'PreviewCreateTool::class') && str_contains($mcp, 'PreviewDeleteTool::class')
        && str_contains($mcp, 'AppWebhookShowTool::class') && str_contains($mcp, 'AppWebhookAutoTool::class') && ! str_contains($mcp, 'ServerDomainSetTool'), 'MCP: the server domain read-only, the webhook of an app, previews');
    ok(str_contains($hookTool, "unset(\$hook['token'])") && str_contains($hookTool, '#[IsReadOnly]'), 'MCP: the webhook secret is never in an answer');
    ok(str_contains((string) file_get_contents($root . '/src/Mcp/Tools/PreviewDeleteTool.php'), '#[IsDestructive]') && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/PreviewCreateTool.php'), '$this->previews->createCommand('), 'MCP: a preview is created and deleted with the checks of the routes');
    $mcpCreate = (string) file_get_contents($root . '/src/Mcp/Tools/AppCreateTool.php');
    ok(str_contains($mcpCreate, "\$args[] = '--public';") && str_contains($mcpCreate, "'public' => \$schema->boolean()") && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/AppRunCommandsTool.php'), '$this->runner->commandsFor($name)'), 'MCP: AppCreate takes public; AppRunCommands suggests by type');

    echo "--- 1.54.0 (Cipi 5.25.0): a certificate of your own for an app\n";
    foreach (['CipiCustomCertService', 'CustomCertRefusedException', 'CipiSslDnsCliService'] as $c) {
        require_once $root . '/src/Services/' . $c . '.php';
    }
    $CC = CipiApi\Services\CipiCustomCertService::class;
    $certPem = "-----BEGIN CERTIFICATE-----\r\nMIIBleaf\r\n-----END CERTIFICATE-----\r\n";
    $chainPem = "-----BEGIN CERTIFICATE-----\nMIIBintermediate\n-----END CERTIFICATE-----";
    $keyPem = "-----BEGIN PRIVATE KEY-----\nMIIEsecret\n-----END PRIVATE KEY-----\n\n\n";
    $rsaKey = "-----BEGIN RSA PRIVATE KEY-----\nMIIEold\n-----END RSA PRIVATE KEY-----\n";
    $ver525 = new FakeVersion('5.25.0');
    $info = ['app' => 'shop', 'active' => true, 'installed' => true, 'names' => ['shop.example.com', 'www.shop.example.com'], 'subject' => 'CN=shop.example.com', 'issuer' => 'CN=Example CA,O=Example',
        'self_signed' => false, 'not_before' => 'Dec  4 00:00:00 2026 GMT', 'not_after' => 'Dec  4 23:59:59 2027 GMT', 'days_left' => 365, 'chain_length' => 2, 'fingerprint_sha256' => 'AB:CD'];

    $cli = new SeqCli; $old = new $CC($cli, new FakeVersion('5.24.0'));
    ok(str_starts_with((string) thrown(fn () => $old->show('shop')), 'RuntimeException: A certificate of your own needs Cipi 5.25.0+') && thrown(fn () => $old->install('shop', $certPem, $keyPem)) !== null
        && thrown(fn () => $old->remove('shop')) !== null && $cli->ran === [] && $cli->texts === [], 'a core older than 5.25.0: refused with the version it needs, and nothing runs — no key is handed to a CLI that would not know what to do with it');
    ok(thrown(fn () => (new $CC(new SeqCli, new FakeVersion(null)))->show('shop')) !== null, 'an unknown version counts as too old');

    $cli = new SeqCli; $cc = new $CC($cli, $ver525);
    $cli->queue = [$j($info)];
    $got = $cc->show('shop');
    ok($cli->ran === ["ssl custom 'shop' --json"], 'show: cipi ssl custom <app> --json');
    ok($got['installed'] && $got['active'] && $got['names'] === ['shop.example.com', 'www.shop.example.com'] && $got['issuer'] === 'CN=Example CA,O=Example' && $got['days_left'] === 365 && $got['chain_length'] === 2
        && $got['not_after'] === 'Dec  4 23:59:59 2027 GMT' && $got['expires_at'] === '2027-12-04T23:59:59Z' && $got['fingerprint_sha256'] === 'AB:CD' && $got['self_signed'] === false,
        'show: names, issuer, dates as openssl prints them and the expiry in ISO 8601, days left, the length of the chain');
    ok(! array_key_exists('certificate', $got) && ! array_key_exists('private_key', $got) && ! str_contains(json_encode($got), 'BEGIN'), 'show: never the certificate, never the key');
    $cli->queue = [$j(['app' => 'shop', 'active' => false, 'installed' => false])];
    $none = $cc->show('shop');
    ok($none === ['app' => 'shop', 'installed' => false, 'active' => false, 'names' => [], 'subject' => null, 'issuer' => null, 'self_signed' => false, 'not_before' => null, 'not_after' => null, 'expires_at' => null, 'days_left' => null, 'chain_length' => 0, 'fingerprint_sha256' => null],
        'show: an app with none says so with every field there');
    $cli->queue = [$j(['app' => 'shop', 'active' => true, 'installed' => false])];
    ok($cc->show('shop')['active'] === false, 'show: a flag without the files is not a certificate the app is served with');
    $cli->queue = [$j(['installed' => true, 'active' => false] + $info)];
    ok($cc->show('shop')['active'] === false, 'show: installed and not served (an entry that came with cipi sync) is told apart');
    $cli->queue = [$txt("\e[0;31m[ERROR]\e[0m App 'nope' not found", 1)];
    ok(thrown(fn () => $cc->show('nope')) === "RuntimeException: App 'nope' not found", 'show: the CLI\'s error is the message, without its colours');
    $cli->queue = [$txt('Usage: cipi ssl {install|force|status|…}')];
    ok(str_contains((string) thrown(fn () => $cc->show('shop')), 'invalid JSON'), 'show: what is not the report is not passed on as one');

    echo "--- the text of a certificate, checked before the CLI is given a key\n";
    ok($CC::pemError($certPem, $keyPem) === null && $CC::pemError($certPem . $chainPem, $rsaKey) === null && $CC::pemError($certPem, $keyPem, $chainPem) === null && $CC::pemError($certPem, $keyPem, '   ') === null,
        'a certificate and its key; a full chain; an RSA key in the old format; the chain apart; an empty chain');
    ok(str_contains((string) $CC::pemError('MIIBnotpem', $keyPem), "'certificate' is not a PEM certificate") && str_contains((string) $CC::pemError($keyPem, $keyPem), "'certificate' is not a PEM certificate"), 'what is not a PEM certificate is refused, and a .p12 is said to be converted first');
    ok(str_contains((string) $CC::pemError($certPem . $keyPem, $keyPem), "'certificate' holds a private key"), 'a key pasted with the certificate is refused: it would be read from the wrong field');
    ok(str_contains((string) $CC::pemError($certPem, $certPem), "'private_key' is not a PEM private key") && str_contains((string) $CC::pemError($certPem, 'secret'), "'private_key' is not a PEM private key"), 'what is not a PEM key is refused');
    ok(str_contains((string) $CC::pemError($certPem, $keyPem . $rsaKey), 'more than one key'), 'two keys are refused');
    ok(str_contains((string) $CC::pemError($certPem, "-----BEGIN ENCRYPTED PRIVATE KEY-----\nx\n-----END ENCRYPTED PRIVATE KEY-----\n"), 'passphrase')
        && str_contains((string) $CC::pemError($certPem, "-----BEGIN RSA PRIVATE KEY-----\nProc-Type: 4,ENCRYPTED\nDEK-Info: AES-256-CBC,00\n\nx\n-----END RSA PRIVATE KEY-----\n"), 'passphrase'), 'a key with a passphrase is refused in both formats, with the command that removes it');
    ok(str_contains((string) $CC::pemError($certPem, $keyPem, $keyPem), "'chain' holds a private key") && str_contains((string) $CC::pemError($certPem, $keyPem, 'hello'), "'chain' is not a PEM certificate"), 'the chain takes certificates only');
    ok(str_contains((string) $CC::pemError($certPem . str_repeat('A', $CC::MAX_BYTES), $keyPem), 'More than 256 KB'), 'more than the CLI reads is refused here');
    ok(! str_contains((string) $CC::pemError($certPem, $keyPem . $rsaKey), 'MIIEsecret') && ! str_contains((string) $CC::pemError($certPem . $keyPem, $keyPem), 'MIIEsecret'), 'a refusal never quotes the key');
    $pem = $CC::pem($certPem, $keyPem, $chainPem);
    ok($pem === "-----BEGIN CERTIFICATE-----\nMIIBleaf\n-----END CERTIFICATE-----\n-----BEGIN CERTIFICATE-----\nMIIBintermediate\n-----END CERTIFICATE-----\n-----BEGIN PRIVATE KEY-----\nMIIEsecret\n-----END PRIVATE KEY-----\n",
        'what the CLI reads: the certificate, its chain, the key — Windows line ends gone, each block ending with one newline');
    ok($CC::blocks($pem) === ['CERTIFICATE', 'CERTIFICATE', 'PRIVATE KEY'], 'the blocks of a text, in order');

    echo "--- installing and removing it\n";
    $cli = new SeqCli; $cc = new $CC($cli, $ver525);
    $out = "\e[0;36m→\e[0m Checking the certificate for shop.example.com...\n\e[0;32m✓\e[0m Certificate of your own installed for shop.example.com\n"
        . "\e[1;33m[WARN]\e[0m The certificate is not valid for the alias old.example.com: browsers will warn there\n\e[1;33m[WARN]\e[0m It expires in 12 days\n  Nothing renews it";
    $cli->queue = [$txt($out), $j($info)];
    $done = $cc->install('shop', $certPem, $keyPem, $chainPem);
    ok($cli->ran === ["ssl custom 'shop' --pem-stdin", "ssl custom 'shop' --json"], 'install: cipi ssl custom <app> --pem-stdin, then the certificate read back');
    ok($cli->texts === [$pem], 'install: the certificate, the chain and the key on standard input, as one text');
    ok(! str_contains(implode(' ', $cli->ran), 'PRIVATE') && ! str_contains(implode(' ', $cli->ran), 'MIIE'), 'install: nothing of the key on a command line');
    ok($done['certificate']['active'] === true && $done['notes'] === ['The certificate is not valid for the alias old.example.com: browsers will warn there', 'It expires in 12 days'], 'install: the certificate, and what the CLI warned about and did anyway');
    ok(! str_contains(json_encode($done), 'MIIE') && ! str_contains(json_encode($done), 'BEGIN'), 'install: the answer has neither the key nor the certificate');
    $cli->ran = []; $cli->texts = [];
    $cli->queue = [$txt("\e[0;36m→\e[0m Checking the certificate for shop.example.com...\n\e[0;31m[ERROR]\e[0m The private key is not the key of this certificate\n  Send the key the certificate was requested with.", 1)];
    $refused = thrown(fn () => $cc->install('shop', $certPem, $keyPem));
    ok($refused === 'CipiApi\Services\CustomCertRefusedException: The private key is not the key of this certificate Send the key the certificate was requested with.' && $cli->ran === ["ssl custom 'shop' --pem-stdin"],
        'install: the CLI\'s refusal is the error, in its words with the hint under it — and nothing is read back as if it had worked');
    $cli->ran = []; $cli->texts = [];
    ok(str_starts_with((string) thrown(fn () => $cc->install('shop', $certPem, 'not a key')), 'CipiApi\Services\CustomCertRefusedException') && $cli->ran === [] && $cli->texts === [], 'install: what the text already says is wrong never reaches the CLI');
    $cli->ran = []; $cli->texts = []; $cli->queue = [$txt('ok'), $j($info)];
    $cc->install("a'b", $certPem, $keyPem);
    ok($cli->ran[0] === "ssl custom 'a'\\''b' --pem-stdin", 'install: the app name is quoted for the shell');
    $cli->ran = []; $cli->queue = [$txt("\e[0;32m✓\e[0m Certificate of your own removed from 'shop'\n\e[0;32m[INFO]\e[0m 'shop' is served with its Let's Encrypt certificate again"), $j(['app' => 'shop', 'active' => false, 'installed' => false])];
    $gone = $cc->remove('shop');
    ok($cli->ran === ["ssl custom 'shop' --remove", "ssl custom 'shop' --json"] && $gone['certificate']['installed'] === false && $gone['notes'] === [], 'remove: cipi ssl custom <app> --remove, then what is left');
    $cli->ran = []; $cli->queue = [$txt("\e[0;32m✓\e[0m removed\n\e[1;33m[WARN]\e[0m 'shop' has no certificate now: it answers on http:// only"), $j(['app' => 'shop', 'active' => false, 'installed' => false])];
    ok($cc->remove('shop')['notes'] === ["'shop' has no certificate now: it answers on http:// only"], 'remove: an app left without a certificate is told in the notes');
    $cli->queue = [$txt('[ERROR] nginx refused the vhost', 1)];
    ok(thrown(fn () => $cc->remove('shop')) === 'CipiApi\Services\CustomCertRefusedException: nginx refused the vhost', 'remove: a refusal is the error');

    $plainCli = new CipiApi\Services\CipiCliService;
    ok($plainCli->commandIsPermitted("ssl custom 'shop' --pem-stdin") && $plainCli->commandIsPermitted("ssl custom 'shop' --json") && $plainCli->commandIsPermitted("ssl custom 'shop' --remove"), 'the three commands are on the allow-list');
    $dns = new CipiApi\Services\CipiSslDnsCliService(new SeqCli);
    ok($dns->installCommand('shop', null, null, null, false) === "ssl install 'shop'" && $dns->installCommand('shop', null, null, null, false, true) === "ssl install 'shop' --replace-custom"
        && $dns->installCommand('shop', 'cloudflare', 'main', true, false, true) === "ssl install 'shop' --dns='cloudflare' --account='main' --wildcard --replace-custom", 'ssl install: --replace-custom only when asked, after the other options');

    $routes = (string) file_get_contents($root . '/routes/api.php');
    $want = ["Route::get('/apps/{name}/ssl/custom', [SslController::class, 'customShow'])->middleware('ability:ssl-manage');", "Route::put('/apps/{name}/ssl/custom', [SslController::class, 'customInstall'])->middleware('ability:ssl-manage');",
        "Route::delete('/apps/{name}/ssl/custom', [SslController::class, 'customRemove'])->middleware('ability:ssl-manage');"];
    ok(array_filter($want, fn ($r) => ! str_contains($routes, $r)) === [], 'routes: GET, PUT and DELETE /apps/{name}/ssl/custom under ssl-manage');
    $sctl = (string) file_get_contents($root . '/src/Http/Controllers/SslController.php');
    $from = strpos($sctl, 'public function customInstall'); $to = strpos($sctl, 'protected function servedWithCustom');
    $customPart = substr($sctl, $from, $to - $from);
    ok($from !== false && $to !== false && ! str_contains($customPart, 'dispatch(') && str_contains($customPart, '$this->custom->install(') && str_contains($customPart, '$this->custom->remove('),
        'the controller installs and removes in the request: a private key is never given to a job');
    ok(str_contains($sctl, "'replace_custom' => 'nullable|boolean'") && str_contains($sctl, '! $replaceCustom && $this->servedWithCustom($name)') && str_contains($sctl, '], 409);')
        && str_contains($sctl, '$this->version->atLeast(CipiCustomCertService::MIN_CIPI)'), 'POST /apps/{name}/ssl: an app served with a certificate of its own is a 409 unless replace_custom — asked only of a core that knows them');
    ok(str_contains($customPart, 'CustomCertRefusedException $e') && str_contains($customPart, '], 422);') && str_contains($customPart, '], 503);') && str_contains($customPart, "has no certificate of its own\"], 404);"),
        'the answers: 422 for a refusal, 503 for a core that is too old, 404 for a removal with nothing to remove');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $op = $spec['paths']['/apps/{name}/ssl/custom'] ?? [];
    ok(version_compare($spec['info']['version'], '1.54.0', '>=') && isset($op['get'], $op['put'], $op['delete']) && ($op['put']['requestBody']['content']['application/json']['schema']['$ref'] ?? '') === '#/components/schemas/SslCustomInstallRequest'
        && ($spec['components']['schemas']['SslCustomInstallRequest']['required'] ?? []) === ['certificate', 'private_key'] && isset($spec['components']['schemas']['SslCustomCertificate']['properties']['expires_at'])
        && isset($spec['components']['schemas']['SslInstallRequest']['properties']['replace_custom'], $spec['paths']['/apps/{name}/ssl']['post']['responses']['409']), 'OpenAPI 1.54.0: the three operations, their schemas, replace_custom and the 409 of the Let\'s Encrypt install');
    $refs = []; array_walk_recursive($spec, function ($v, $k) use (&$refs) { if ($k === '$ref') { $refs[$v] = true; } });
    $missing = array_filter(array_keys($refs), function ($r) use ($spec) { $n = $spec; foreach (array_slice(explode('/', $r), 1) as $part) { if (! isset($n[$part])) { return true; } $n = $n[$part]; } return false; });
    ok($missing === [], 'OpenAPI: every $ref points at something' . ($missing ? ': ' . implode(', ', $missing) : ''));
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $tool = (string) file_get_contents($root . '/src/Mcp/Tools/SslCustomShowTool.php');
    ok(str_contains($mcp, 'SslCustomShowTool::class') && str_contains($tool, '#[IsReadOnly]') && ! str_contains($mcp, 'SslCustomInstall') && ! is_file($root . '/src/Mcp/Tools/SslCustomInstallTool.php')
        && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/SslInstallTool.php'), "\$request->get('replace_custom') === true"), 'MCP: the certificate is read, never installed — a private key does not go through a conversation; SslInstall takes replace_custom');

    echo "--- Laravel Go apps and the server's Go (Cipi 5.25.0)\n";
    require_once $root . '/src/Services/CipiGoCliService.php';
    $prevApps525 = $GLOBALS['CFG']['cipi.apps_json'] ?? null;
    $apps525 = $GLOBALS['T'] . '/apps-525.json';
    file_put_contents($apps525, json_encode([
        'shop' => ['repository' => 'git@github.com:acme/shop.git', 'branch' => 'main'],
        'fast' => ['custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'laravel-rust', 'repository' => 'git@github.com:acme/fast.git', 'branch' => '0.x'],
        'gopher' => ['custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'laravel-go', 'repository' => 'git@github.com:acme/gopher.git', 'branch' => '0.x', 'go_ssr' => true, 'go_ssr_port' => 13800],
        'web' => ['custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'next', 'repository' => 'git@github.com:acme/web.git', 'branch' => 'main'],
    ]));
    $GLOBALS['CFG']['cipi.apps_json'] = $apps525;
    $v525 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.25.0'));
    $v524b = new CipiApi\Services\CipiValidationService(new FakeVersion('5.24.0'));
    $go = ['framework' => 'laravel-go', 'repository' => 'git@github.com:acme/gopher.git'];
    ok($v525->isGoFramework('laravel-go') && ! $v525->isGoFramework('laravel-rust') && $v525->isCompiledFramework('laravel-go') && $v525->isCompiledFramework('laravel-rust') && ! $v525->isCompiledFramework('symfony') && ! $v525->isCompiledFramework(null)
        && $v525->frameworkLabel('laravel-go') === 'Laravel Go', 'laravel-go is a framework of its own, and with laravel-rust a compiled one');
    ok($v525->frameworkAppError($go) === null && $v525->frameworkAppError($go + ['node' => 'ssr', 'build' => 'npm run build', 'health_path' => '/up', 'node_version' => '24', 'queue' => false, 'scheduler' => false, 'ssr' => true, 'engine' => 'pgsql']) === null
        && $v525->frameworkAppError($go + ['no_db' => true]) === null && $v525->frameworkAppError($go + ['go_main' => './cmd/server']) === null, 'a Laravel Go app is created with what a Laravel Rust app takes, and go_main');
    ok(str_contains((string) $v525->frameworkAppError(['framework' => 'laravel-go']), 'repository is required for Laravel Go apps') && str_contains((string) $v525->frameworkAppError($go + ['node' => 'spa']), 'A Laravel Go app is a server')
        && str_contains((string) $v525->frameworkAppError($go + ['start' => 'node x']), "'start' is not for Laravel Go apps") && str_contains((string) $v525->frameworkAppError($go + ['php' => '8.5']), 'PHP version does not apply to Laravel Go apps')
        && str_contains((string) $v525->frameworkAppError($go + ['worker' => 'async']), "a Laravel Go app has 'queue'") && str_contains((string) $v525->frameworkAppError($go + ['custom' => true]), 'cannot be combined with custom or octane')
        && str_contains((string) $v525->frameworkAppError($go + ['no_db' => true, 'engine' => 'pgsql']), "not with 'no_db'"), 'what it refuses, in the name of the type: no repository, a Node mode, start, a PHP version, a Symfony worker, custom, an engine without a database');
    ok(str_starts_with((string) $v524b->frameworkAppError($go), 'A Laravel Go app needs Cipi 5.25.0+') && $v524b->frameworkAppError(['framework' => 'laravel-rust', 'repository' => 'git@github.com:acme/fast.git']) === null,
        'a core older than 5.25.0 is told what Laravel Go needs before a job is queued; Laravel Rust is what it was there');
    ok($v525->goMainError(null) === null && $v525->goMainError('.') === null && $v525->goMainError('./cmd/server') === null && $v525->goMainError('./cmd/api-v2/main_pkg') === null
        && $v525->goMainError('cmd/server') !== null && $v525->goMainError('/etc') !== null && $v525->goMainError('./cmd/../../etc') !== null && $v525->goMainError('./cmd; rm -rf /') !== null && $v525->goMainError('./' . str_repeat('a', 200)) !== null,
        'go_main: . or a directory of the repository as ./cmd/server — no absolute path, no .., nothing a shell would read');
    ok(str_contains((string) $v525->frameworkAppError($go + ['go_main' => '../x']), "Invalid 'go_main'") && $v525->frameworkAppError(['framework' => 'laravel-rust', 'repository' => 'x', 'go_main' => './cmd/server']) === "'go_main' is for Laravel Go apps", 'go_main is checked with the app, and is not a Laravel Rust app\'s');
    ok($v525->getAppFramework('gopher') === 'laravel-go' && $v525->getAppKind('gopher') === 'laravel-go' && $v525->isGoApp('gopher') && ! $v525->isRustApp('gopher') && $v525->isCompiledApp('gopher') && $v525->isCompiledApp('fast')
        && ! $v525->isGoApp('fast') && ! $v525->isCompiledApp('web') && ! $v525->isCompiledApp('shop') && $v525->getAppKind('web') === 'node' && $v525->getAppFramework('fast') === 'laravel-rust',
        'an app says it is a Laravel Go app: its kind and framework are laravel-go; a Next app is still a Node app, a Laravel Rust app still its own');
    ok(in_array('go', CipiApi\Services\CipiAppLogsService::TYPES, true) && CipiApi\Services\CipiAppRunService::SUGGESTED['laravel-go'] === CipiApi\Services\CipiAppRunService::SUGGESTED['laravel-rust'], 'its log type is go; the commands suggested in it are a compiled app\'s');
    $dcSrc = (string) file_get_contents($root . '/src/Services/CipiAppDeployConfigService.php');
    ok(str_contains($dcSrc, "'laravel-go' => ['keep_releases', 'predeploy_snapshot', 'build_timeout', 'step_timeout', 'migrate'],"), 'its deploy options: the releases kept, the snapshot, the two clocks, migrate');

    $cli = new SeqCli; $goSvc = new CipiApi\Services\CipiGoCliService($cli, $ver525);
    $cli->queue = [$j(['installed' => true, 'version' => '1.27.2', 'channel' => 'stable', 'root' => '/opt/cipi/go', 'min_version' => '1.27', 'meets_minimum' => true, 'apps' => [
        ['app' => 'gopher', 'queue' => true, 'scheduler' => true, 'ssr' => true, 'ssr_port' => 13800, 'reverb' => false, 'main' => '.', 'built_with' => '1.27.2'],
        ['app' => 'svc', 'queue' => false, 'scheduler' => false, 'ssr' => false, 'ssr_port' => 13801, 'reverb' => true, 'main' => './cmd/server', 'built_with' => null],
        'junk', ['queue' => true]]])];
    $st = $goSvc->status();
    ok($cli->ran === ['go status --json'] && $st['installed'] && $st['version'] === '1.27.2' && $st['root'] === '/opt/cipi/go' && $st['meets_minimum'] && count($st['apps']) === 2, 'GET /api/go: cipi go status --json — the server\'s Go and its Laravel Go apps');
    ok($st['apps'][0] === ['app' => 'gopher', 'queue' => true, 'scheduler' => true, 'ssr' => true, 'ssr_port' => 13800, 'reverb' => false, 'main' => '.', 'built_with' => '1.27.2']
        && $st['apps'][1]['ssr_port'] === null && $st['apps'][1]['main'] === './cmd/server' && $st['apps'][1]['built_with'] === null, 'each app: queue, scheduler, SSR with its own port (only while it is on), Reverb, the main package, the Go its binary was built with — null until the first deploy');
    $cli->queue = [$j(['installed' => false, 'version' => null, 'apps' => []])];
    $none = $goSvc->status();
    ok($none['installed'] === false && $none['version'] === null && $none['apps'] === [] && $none['channel'] === 'stable' && $none['meets_minimum'] === false, 'a server without Go says so');
    $cli->queue = [$txt('Usage: cipi …')];
    ok(str_contains((string) thrown(fn () => $goSvc->status()), 'invalid JSON') && str_starts_with((string) thrown(fn () => (new CipiApi\Services\CipiGoCliService(new SeqCli, new FakeVersion('5.24.0')))->status()), 'RuntimeException: Go from the panel needs Cipi 5.25.0+'),
        'what is not the report is not passed on as one; an older core is told what it needs, and nothing runs');
    ok(CipiApi\Services\CipiGoCliService::command('install') === 'go install' && CipiApi\Services\CipiGoCliService::command('update') === 'go update' && thrown(fn () => CipiApi\Services\CipiGoCliService::command('remove')) !== null
        && CipiApi\Services\CipiGoCliService::cleanCommand("a'b") === "go clean 'a'\\''b'", 'the jobs: go install, go update, go clean <app> — and no remove');
    $plainCli = new CipiApi\Services\CipiCliService;
    ok($plainCli->commandIsPermitted('go status --json') && $plainCli->commandIsPermitted('go install') && $plainCli->commandIsPermitted('go update') && $plainCli->commandIsPermitted("go clean 'gopher'") && ! $plainCli->commandIsPermitted('go remove'), 'the allow-list has the four commands, and not go remove');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $want = ["Route::get('/go', [GoController::class, 'status'])->middleware('ability:node-view');", "Route::post('/go/install', [GoController::class, 'install'])->middleware('ability:node-runtimes-manage');",
        "Route::post('/go/update', [GoController::class, 'update'])->middleware('ability:node-runtimes-manage');", "Route::post('/apps/{name}/go/clean', [GoController::class, 'clean'])->middleware('ability:node-manage');"];
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    ok(array_filter($want, fn ($r) => ! str_contains($routes, $r)) === [] && ! str_contains($routes, '/go/remove') && str_contains($abil, "'go-install' => 'node-runtimes-manage',") && str_contains($abil, "'go-update' => 'node-runtimes-manage',") && str_contains($abil, "'go-clean' => 'node-manage',"),
        'routes and jobs under the abilities of the Node family, as Rust\'s are; no route removes Go');
    $goCtl = (string) file_get_contents($root . '/src/Http/Controllers/GoController.php');
    ok(str_contains($goCtl, "is not a Laravel Go app\"], 409);") && str_contains($goCtl, '$this->validator->isGoApp($name)') && str_contains($goCtl, "CipiGoCliService::MIN_CIPI, 'Go from the panel'"), 'go clean: 409 for an app that is not a Laravel Go app; every route 503 on an older core');
    $actl = (string) file_get_contents($root . '/src/Http/Controllers/AppController.php');
    ok(str_contains($actl, '$isCompiled = $this->validator->isCompiledFramework($framework);') && str_contains($actl, "'go_main' => 'go-main',") && str_contains($actl, "\$rustFields['go-main'] = \$validated['go_main'];")
        && str_contains($actl, "'go_main' only applies to Laravel Go apps") && str_contains($actl, '! $this->validator->isCompiledApp($name)') && ! str_contains($actl, 'CipiValidationService::RUST_FRAMEWORK'),
        'POST /api/apps creates one (framework: laravel-go, go_main → --go-main); PUT takes queue, scheduler, ssr and go_main for it');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $paths = $spec['paths'] ?? [];
    ok(isset($paths['/go']['get'], $paths['/go/install']['post'], $paths['/go/update']['post'], $paths['/apps/{name}/go/clean']['post'], $spec['components']['schemas']['GoStatusResponse']['properties']['data']['properties']['apps']['items']['properties']['built_with'])
        && in_array('laravel-go', $spec['components']['schemas']['AppCreateRequest']['properties']['framework']['enum'], true) && isset($spec['components']['schemas']['AppCreateRequest']['properties']['go_main'], $spec['components']['schemas']['AppEditRequest']['properties']['go_main']),
        'OpenAPI: the four Go operations and their schema, laravel-go among the frameworks, go_main on create and edit');
    $refs = []; array_walk_recursive($spec, function ($v, $k) use (&$refs) { if ($k === '$ref') { $refs[$v] = true; } });
    $missing = array_filter(array_keys($refs), function ($r) use ($spec) { $n = $spec; foreach (array_slice(explode('/', $r), 1) as $part) { if (! isset($n[$part])) { return true; } $n = $n[$part]; } return false; });
    ok($missing === [], 'OpenAPI: every $ref points at something' . ($missing ? ': ' . implode(', ', $missing) : ''));
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $mcpCreate = (string) file_get_contents($root . '/src/Mcp/Tools/AppCreateTool.php');
    ok(str_contains($mcp, 'GoStatusTool::class') && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/GoStatusTool.php'), '#[IsReadOnly]') && str_contains($mcpCreate, '$this->validator->isCompiledFramework($framework)')
        && str_contains($mcpCreate, "\$args[] = '--go-main=' . escapeshellarg(\$goMain);") && str_contains($mcpCreate, "'go_main' => \$goMain,"), 'MCP: GoStatus reads it; AppCreate makes a Laravel Go app with the same checks, go_main included');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps525;

    echo "--- Shared directories, the switch of a deploy, clones of custom apps, the status of an app (Cipi 5.26.0)\n";
    foreach (['CipiAppStatusService', 'CipiAppCloneService'] as $c) { require_once $root . '/src/Services/' . $c . '.php'; }
    $prevApps526 = $GLOBALS['CFG']['cipi.apps_json'] ?? null;
    $apps526 = $GLOBALS['T'] . '/apps-526.json';
    file_put_contents($apps526, json_encode([
        'shop' => ['domain' => 'shop.test', 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'shared_dirs' => 'public/uploads,public/media'],
        'site' => ['domain' => 'site.test', 'custom' => true, 'docroot' => 'wp', 'databases' => [['name' => 'site', 'engine' => 'mariadb']]],
        'blog' => ['domain' => 'blog.test', 'custom' => true, 'framework' => 'wordpress', 'repository' => 'git@github.com:acme/blog.git', 'branch' => 'main'],
        'web' => ['domain' => 'web.test', 'custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'next', 'node_shared_dirs' => 'media', 'repository' => 'x', 'branch' => 'main'],
        'spa' => ['domain' => 'spa.test', 'custom' => true, 'runtime' => 'node', 'node_mode' => 'spa', 'repository' => 'x', 'branch' => 'main'],
        'fast' => ['domain' => 'fast.test', 'custom' => true, 'runtime' => 'node', 'node_mode' => 'ssr', 'node_framework' => 'laravel-rust', 'node_switch' => 'recreate', 'shared_dirs' => 'public/files', 'repository' => 'x', 'branch' => '0.x'],
        'shop-feat-x1y2' => ['domain' => 'shop-feat.example.com', 'preview_of' => 'shop', 'repository' => 'x', 'branch' => 'feat'],
    ]));
    $GLOBALS['CFG']['cipi.apps_json'] = $apps526;
    $v526 = new CipiApi\Services\CipiValidationService(new FakeVersion('5.26.0'));
    $v525c = new CipiApi\Services\CipiValidationService(new FakeVersion('5.25.0'));
    $e = null;
    ok($v526->sharedDirsNormalize(['public/uploads', ' var/data/ ', './media']) === 'public/uploads,var/data,media' && $v526->sharedDirsNormalize('public/uploads, var/data') === 'public/uploads,var/data'
        && $v526->sharedDirsNormalize('') === '' && $v526->sharedDirsNormalize('none') === '' && $v526->sharedDirsNormalize([]) === '' && $v526->sharedDirsNormalize(null) === ''
        && $v526->sharedDirsNormalize('a,a') === 'a', 'shared_dirs: a list or a string with commas, trimmed; "", none and [] are only what the type shares');
    $bad = ['../etc', '/etc', 'public/../..', '.git', 'x/.env.local', 'vendor/x', 'node_modules', '.ssh', 'a b', "a\nb", 'x;rm', '$(id)', 'a//b', './.'];
    ok(array_filter($bad, fn ($d) => $v526->sharedDirsNormalize($d) !== null) === [] && $v526->sharedDirsNormalize('../etc', $e) === null && str_contains((string) $e, 'is not a directory inside the repository')
        && $v526->sharedDirsNormalize(array_map(fn ($i) => "d{$i}", range(1, 11)), $e) === null && str_contains((string) $e, 'at most 10') && $v526->sharedDirsNormalize([1], $e) === null,
        'what is not a directory of the repository is refused before the CLI: .., absolute paths, .git, .env, vendor, node_modules, .ssh, shell; at most 10');
    ok($v526->takesSharedDirs('shop') && $v526->takesSharedDirs('blog') && $v526->takesSharedDirs('web') && $v526->takesSharedDirs('fast') && ! $v526->takesSharedDirs('site') && ! $v526->takesSharedDirs('nope'),
        'every app deployed in releases takes shared_dirs — Laravel, WordPress, Node, Laravel Rust — not a custom one');
    ok($v526->getSharedDirs('shop') === ['public/uploads', 'public/media'] && $v526->getSharedDirs('web') === ['media'] && $v526->getSharedDirs('fast') === ['public/files'] && $v526->getSharedDirs('site') === [],
        'the shared directories as apps.json keeps them: a Node app\'s node_shared_dirs, a compiled app\'s shared_dirs');
    ok($v526->switchNormalize('recreate') === 'recreate' && $v526->switchNormalize('Blue-Green') === 'bluegreen' && $v526->switchNormalize('stop-then-start') === 'recreate' && $v526->switchNormalize('restart') === null && $v526->switchNormalize(null) === null,
        'switch: bluegreen or recreate');
    ok($v526->hasOwnServer('web') && $v526->hasOwnServer('fast') && ! $v526->hasOwnServer('spa') && ! $v526->hasOwnServer('shop')
        && $v526->getAppSwitch('fast') === 'recreate' && $v526->getAppSwitch('web') === 'bluegreen' && $v526->getAppSwitch('shop') === null && $v526->getAppSwitch('spa') === null,
        'an app with a server of its own — Node SSR, Laravel Rust — says bluegreen or recreate; the others null');

    $actl = (string) file_get_contents($root . '/src/Http/Controllers/AppController.php');
    ok(str_contains($actl, "\$args[] = '--shared-dirs=' . escapeshellarg(\$sharedDirs);") && str_contains($actl, "\$args[] = '--switch=recreate';")
        && str_contains($actl, "\$args[] = '--shared-dirs=' . escapeshellarg(\$sharedFlag);") && str_contains($actl, "\$sharedFlag = \$sharedNew === '' ? 'none' : \$sharedNew;")
        && str_contains($actl, "\$this->validator->coreOlderThan('5.26.0')") && str_contains($actl, "'shared_dirs' => \$this->validator->getSharedDirs(\$name),") && str_contains($actl, "\$app['switch'] = \$this->validator->getAppSwitch(\$name);"),
        'create and edit send --shared-dirs (none to empty the list) and --switch; list and show return both; 503 on an older core');
    ok(str_contains($actl, "\$sharedNew !== implode(',', \$this->validator->getSharedDirs(\$name))") && str_contains($actl, "\$switchNew !== \$this->validator->getAppSwitch(\$name)") && str_contains($actl, "\$sharedFlag === null && \$switchFlag === null"),
        'edit: an unchanged list or switch is nothing to change');

    $cli = new SeqCli; $stSvc = new CipiApi\Services\CipiAppStatusService($cli, new FakeVersion('5.26.0'));
    $cli->queue = [$j(['app' => 'shop', 'kind' => 'laravel', 'scheduler' => ['enabled' => true, 'state' => 'ok', 'last_run' => '2026-12-06T10:00:00Z', 'last_exit' => 0, 'age_seconds' => 40],
        'processes' => ['a' => ['name' => 'shop-worker-default', 'role' => 'worker', 'state' => 'RUNNING']], 'databases' => [['name' => 'shop', 'engine' => 'mariadb', 'bytes' => 1048576, 'tables' => 42]],
        'valkey' => null, 'checks' => [['level' => 'crit', 'check' => 'app_debug', 'message' => 'APP_DEBUG is on in production']], 'summary' => ['crit' => 1, 'warn' => 0]])];
    $st = $stSvc->status('shop');
    ok($cli->ran === ["app status 'shop' --json"] && $st['scheduler']['state'] === 'ok' && $st['processes'] === [['name' => 'shop-worker-default', 'role' => 'worker', 'state' => 'RUNNING']] && $st['databases'][0]['tables'] === 42
        && $st['checks'][0]['check'] === 'app_debug' && $st['summary'] === ['crit' => 1, 'warn' => 0], 'GET /apps/{name}/status: cipi app status <app> --json, the lists as lists');
    $cli->queue = [$txt('Usage: cipi app …')];
    ok(str_contains((string) thrown(fn () => $stSvc->status('shop')), 'invalid JSON') && str_starts_with((string) thrown(fn () => (new CipiApi\Services\CipiAppStatusService(new SeqCli, new FakeVersion('5.25.0')))->status('shop')), 'RuntimeException: App status needs Cipi 5.26.0+'),
        'what is not the report is not passed on; an older core is told what it needs, and nothing runs');
    $cli->queue = [$txt("App 'shop' not found", 1)];
    ok(str_contains((string) thrown(fn () => $stSvc->status('shop')), "App 'shop' not found"), 'the CLI\'s refusal in its words');

    $Clone = new class($v526) extends CipiApi\Services\CipiAppCloneService { public array $taken = []; protected function pending(string $user): bool { return in_array($user, $this->taken, true); } };
    $Clone525 = new class($v525c) extends CipiApi\Services\CipiAppCloneService { protected function pending(string $user): bool { return false; } };
    $plan = $Clone->command('shop', ['domain' => 'staging.shop.test', 'name' => 'shopstg', 'branch' => 'develop', 'env' => 'staging']);
    ok($plan['command'] === "app clone 'shop' --domain='staging.shop.test' --name='shopstg' --branch='develop' --env='staging' --with-db"
        && $plan['params'] === ['app' => 'shop', 'user' => 'shopstg', 'domain' => 'staging.shop.test', 'branch' => 'develop', 'env' => 'staging', 'with_db' => true, 'custom' => false], 'a Laravel app: cipi app clone with what was sent, the data copied');
    $plan = $Clone->command('site', ['domain' => 'demo.site.test', 'with_db' => false]);
    ok($plan['command'] === "app clone 'site' --domain='demo.site.test' --no-db" && $plan['params']['custom'] === true, 'a custom app: its files and empty databases with with_db false');
    ok(str_starts_with((string) thrown(fn () => $Clone525->command('site', ['domain' => 'demo.site.test'])), 'RuntimeException: Cloning a custom app needs Cipi 5.26.0+') && thrown(fn () => $Clone525->command('shop', ['domain' => 'x.shop.test'])) === null,
        'a custom app on an older core: 503 before a job; a Laravel app is cloned as before');
    ok(str_starts_with((string) thrown(fn () => $Clone->command('web', ['domain' => 'a.test'])), 'InvalidArgumentException: A Node, Laravel Rust or Laravel Go app is copied as the preview of a branch')
        && str_starts_with((string) thrown(fn () => $Clone->command('fast', ['domain' => 'a.test'])), 'InvalidArgumentException: A Node')
        && str_starts_with((string) thrown(fn () => $Clone->command('blog', ['domain' => 'a.test'])), 'InvalidArgumentException: A WordPress or Symfony app is copied as the preview of a branch, with a copy of its database')
        && str_starts_with((string) thrown(fn () => $Clone->command('shop-feat-x1y2', ['domain' => 'a.test'])), "InvalidArgumentException: 'shop-feat-x1y2' is a preview"),
        'Node, compiled, WordPress and Symfony apps — releases of a repository — are pointed to a preview; a preview to its app');
    $Clone->taken = ['busy'];
    ok(str_starts_with((string) thrown(fn () => $Clone->command('nope', ['domain' => 'a.test'])), 'OutOfBoundsException')
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => 'site.test'])), "OverflowException: Domain 'site.test' is already used by app 'site'")
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => 'a.test', 'name' => 'site'])), "OverflowException: App 'site' already exists")
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => 'a.test', 'name' => 'busy'])), "OverflowException: App 'busy' already exists")
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => 'a.test', 'name' => 'A'])), 'InvalidArgumentException')
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => ''])), 'InvalidArgumentException')
        && str_starts_with((string) thrown(fn () => $Clone->command('site', ['domain' => 'a.test', 'branch' => 'dev'])), "InvalidArgumentException: 'branch' is for a Laravel app")
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => 'a.test', 'branch' => 'a;b'])), 'InvalidArgumentException: Invalid branch')
        && str_starts_with((string) thrown(fn () => $Clone->command('shop', ['domain' => 'a.test', 'env' => 'Prod!'])), 'InvalidArgumentException'),
        'refused before a job: an unknown app (404), a domain or a name taken — also by a clone or a create still running (409) — a bad name, domain, branch or env (422)');

    $parser = new CipiApi\Services\CipiOutputParser;
    $cloneOut = "Cloning 'site' → 'demo' (demo.site.test): a custom app — its files, 1 database(s)...\n  APP CREATED: demo\n  Domain:   demo.site.test\n  PHP:      8.4\n  SSH       demo / Xy12pass\n"
        . "✓ Files copied (12M)\n→ Database site → demo (MariaDB)...\n⚠ Still naming 'site' (check, the clone must not write there): config/old.php:3\n  Databases\n    demo: user demo, the password of site\n    demo2: user demo2, password N3wPass — a new one: set it in the clone's files\n✓ Cloned 'site' → 'demo'\n";
    $r = $parser->parse('app-clone', $cloneOut);
    ok(($r['app'] ?? null) === 'demo' && ($r['cloned_from'] ?? null) === 'site' && ($r['domain'] ?? null) === 'demo.site.test' && ($r['ssh']['user'] ?? null) === 'demo'
        && ($r['databases'] ?? null) === [['name' => 'demo', 'user' => 'demo', 'password_of' => 'site'], ['name' => 'demo2', 'user' => 'demo2', 'password' => 'N3wPass']]
        && count($r['warnings'] ?? []) === 1 && str_starts_with($r['warnings'][0], "Still naming 'site'"), 'the app-clone result: the clone, its source, its databases and how each signs in, what still names the source\'s');
    ok($parser->parse('app-clone', "✗ Domain 'x' is already used") === null, 'a clone that did not happen has no result');

    // The webhook of a new app is what the core printed, line by line (_app_summary_git in lib/app.sh).
    // It was made up from the domain when no line had one: a custom PHP app got cipi/agent's /cipi/webhook, which nothing answers there.
    $created = fn (string $lines) => $parser->parse('app-create', "  APP CREATED: site\n  Domain:   site.test\n  PHP:      8.4\n  Home:     /home/site\n  SSH       site / Xy12pass\n" . $lines) ?? [];
    $r = $created("  \e[1mType\e[0m        Custom\n  \e[1mGit\e[0m         github deploy key ✓\n\n  Next: cipi deploy site\n");
    ok(($r['app'] ?? null) === 'site' && ! array_key_exists('webhook', $r) && ! array_key_exists('webhook_token', $r), 'app-create of an app without a webhook: none, not the /cipi/webhook of cipi/agent');
    $r = $created("  Webhook     none — a push does not deploy 'site'\n              Give the server a domain of its own: cipi server domain set *.example.com\n");
    ok(! array_key_exists('webhook', $r) && ! array_key_exists('webhook_token', $r), 'the same when the core says there is none');
    $r = $created("  Git         public repository, read over https ✓ (no deploy key needed)\n  Webhook     not available — the repository is not yours: nobody but its owner can add a webhook to it\n");
    ok(! array_key_exists('webhook', $r), 'nor are the words for a repository of somebody else its URL');
    $r = $created("  \e[1mGit\e[0m         \e[0;32mgithub auto-configured ✓\e[0m\n  \e[1mWebhook\e[0m     \e[0;36mhttps://webhooks.example.com/site\e[0m\n");
    ok(($r['webhook'] ?? null) === 'https://webhooks.example.com/site' && ! array_key_exists('webhook_token', $r), 'the URL Cipi registered');
    $r = $created("  Webhook     https://site.test/cipi/webhook  (push events)\n  Token       t0kenOfTheApp\n");
    ok(($r['webhook'] ?? null) === 'https://site.test/cipi/webhook' && ($r['webhook_token'] ?? null) === 't0kenOfTheApp', 'the one to add by hand: the URL without the words after it, and its token');
    $r = $created("  Webhook     https://webhooks.example.com/site  (push events)\n  Secret      s3cretOfTheApp\n");
    ok(($r['webhook_token'] ?? null) === 's3cretOfTheApp', 'a Node, WordPress, Symfony or custom PHP app calls it Secret');
    $r = $created("  Webhook     not created on github — 403 Resource not accessible\n              a push will not deploy until it exists — fix the token, then: cipi git refresh site\n              or add it by hand: https://webhooks.example.com/site  (Token: t0kenOfTheApp)\n");
    ok(($r['webhook'] ?? null) === 'https://webhooks.example.com/site' && ($r['webhook_token'] ?? null) === 't0kenOfTheApp', 'refused by the provider: the URL and the token to add by hand, not the refusal');

    $plainCli = new CipiApi\Services\CipiCliService;
    ok($plainCli->commandIsPermitted("app status 'shop' --json") && $plainCli->commandIsPermitted("app clone 'site' --domain='a.test' --no-db") && ! $plainCli->commandIsPermitted('app statuses'), 'the allow-list has app status and app clone');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    ok(str_contains($routes, "Route::post('/apps/{name}/clone', [AppController::class, 'clone'])->middleware('ability:apps-create');") && str_contains($routes, "Route::get('/apps/{name}/status', [AppStatusController::class, 'show'])->middleware('ability:apps-view,health-view');")
        && str_contains($abil, "'app-clone' => 'apps-create',") && CipiApi\Services\CipiJobAbilities::ABILITIES['app-clone'] === 'apps-create', 'routes: clone under apps-create (a job of that ability), status under apps-view or health-view');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $sc = $spec['components']['schemas'];
    ok(version_compare($spec['info']['version'] ?? '', '1.55.0', '>=') && isset($spec['paths']['/apps/{name}/clone']['post'], $spec['paths']['/apps/{name}/status']['get'], $sc['AppCloneRequest'], $sc['AppStatusResponse'], $sc['JobResultAppClone'])
        && isset($sc['AppCreateRequest']['properties']['shared_dirs'], $sc['AppCreateRequest']['properties']['switch'], $sc['AppEditRequest']['properties']['shared_dirs'], $sc['AppEditRequest']['properties']['switch'])
        && isset($sc['AppShowResponse']['properties']['data']['properties']['shared_dirs'], $sc['AppListResponse']['properties']['data']['items']['properties']['switch'], $sc['DeployRun']['properties']['commit'], $sc['DeployRun']['properties']['subject'])
        && in_array('app-clone', $sc['JobStatusResponse']['properties']['data']['properties']['type']['enum'], true), 'OpenAPI 1.55.0: clone and status, shared_dirs and switch on create, edit, list and show, the commit of a deploy and its title');
    $refs = []; array_walk_recursive($spec, function ($v, $k) use (&$refs) { if ($k === '$ref') { $refs[$v] = true; } });
    $missing = array_filter(array_keys($refs), function ($r) use ($spec) { $n = $spec; foreach (array_slice(explode('/', $r), 1) as $part) { if (! isset($n[$part])) { return true; } $n = $n[$part]; } return false; });
    ok($missing === [], 'OpenAPI: every $ref points at something' . ($missing ? ': ' . implode(', ', $missing) : ''));
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $mcpCreate = (string) file_get_contents($root . '/src/Mcp/Tools/AppCreateTool.php');
    $mcpEdit = (string) file_get_contents($root . '/src/Mcp/Tools/AppEditTool.php');
    preg_match('/protected array \$tools = \[(.*?)\];/s', $mcp, $tm);
    ok(str_contains($mcp, 'AppStatusTool::class') && str_contains($mcp, 'AppCloneTool::class') && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/AppStatusTool.php'), '#[IsReadOnly]')
        && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/AppCloneTool.php'), "\$this->jobs->dispatch('app-clone', \$plan['command'], \$plan['params'])")
        && str_contains($mcpCreate, "\$args[] = '--shared-dirs=' . escapeshellarg(\$sharedDirs);") && str_contains($mcpEdit, "\$extra['shared-dirs'] = \$sharedNew === '' ? 'none' : \$sharedNew;") && str_contains($mcpEdit, "\$extra['switch'] = \$switchNew;")
        && substr_count($tm[1] ?? '', '::class') < 220, 'MCP: AppStatus (read-only) and AppClone, with the service the route uses; AppCreate and AppEdit take shared_dirs and switch; every tool still on the one page of tools/list');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps526;

    echo "--- PHP functions disabled per app (1.56.0, Cipi 5.28.1)\n";
    $prevApps5281 = $GLOBALS['CFG']['cipi.apps_json'] ?? null;
    $apps = $GLOBALS['T'] . '/apps-5281.json';
    file_put_contents($apps, json_encode(['shop' => ['php' => '8.5'], 'spa' => ['php' => '8.5', 'runtime' => 'node']]));
    $GLOBALS['CFG']['cipi.apps_json'] = $apps;
    $cli = new FakeCli;
    $df = new CipiApi\Services\CipiAppDisableFunctionsService($cli, new CipiApi\Services\CipiValidationService(new FakeVersion('5.28.1')), new FakeVersion('5.28.1'));
    ok($df->command('shop', ['functions' => ['Exec', 'shell_exec', 'exec']]) === "ini disable add 'exec,shell_exec' --app='shop'", 'add: cipi ini disable add <list> --app=<app>, lower-cased, once each, quoted');
    $rx = substr(CipiApi\Services\CipiAppDisableFunctionsService::RULES['functions.*'][3], 6);
    ok(preg_match($rx, 'shell_exec') === 1 && preg_match($rx, 'exec;id') === 0 && preg_match($rx, '../x') === 0 && preg_match($rx, '1exec') === 0, 'a function name, nothing else: no ;, no /, not a digit first');
    ok(str_contains(CipiApi\Services\CipiAppDisableFunctionsService::RULES['functions'], 'max:100'), 'at most 100 in one call, as the CLI');
    ok(str_contains((string) $df->inputError('spa', ['functions' => ['exec']]), 'Node app') && $df->inputError('shop', ['functions' => ['exec']]) === null, 'a Node app is refused, a PHP app is not');
    $oldDf = new CipiApi\Services\CipiAppDisableFunctionsService(new FakeCli, new CipiApi\Services\CipiValidationService(new FakeVersion('5.28.0')), new FakeVersion('5.28.0'));
    ok(str_contains((string) $oldDf->inputError('shop', ['functions' => ['exec']]), 'needs Cipi 5.28.1+'), 'an older core is refused before a job is queued');
    $cli->next = ['output' => "[sudo] ok\n{\"app\":\"shop\",\"php\":\"8.5\",\"functions\":[\"exec\",\"system\"],\"suggested\":[\"exec\",\"passthru\"]}", 'exit_code' => 0, 'success' => true];
    $st = $df->show('shop');
    ok(end($cli->ran) === "ini disable list --app='shop' --json" && $st['functions'] === ['exec', 'system'] && $st['suggested'][1] === 'passthru', 'show: cipi ini disable list --app=<app> --json, a line around the JSON ignored');
    $cli->next = ['output' => "[ERROR] 'shop' has no PHP-FPM pool: nothing to disable functions in", 'exit_code' => 1, 'success' => false];
    ok(thrown(fn () => $df->show('shop')) === "RuntimeException: 'shop' has no PHP-FPM pool: nothing to disable functions in", 'show: the CLI\'s error, in its words');
    $real = (new ReflectionClass(CipiApi\Services\CipiCliService::class))->newInstanceWithoutConstructor();
    ok($real->commandIsPermitted("ini disable add 'exec' --app='shop'") && $real->commandIsPermitted("ini disable list --app='shop' --json"), 'the API may run ini disable list and add');
    ok(! $real->commandIsPermitted("ini disable remove 'exec' --app='shop'") && ! $real->commandIsPermitted("ini set disable_functions='' --app='shop'") && ! $real->commandIsPermitted("ini reset --app='shop'"), 'never ini disable remove, nor ini set or reset');
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    ok(str_contains($abil, "'app-disable-functions' => 'apps-edit'"), 'the job has its ability: apps-edit');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/apps/{name}/disable-functions', [AppDisableFunctionsController::class, 'show'])->middleware('ability:apps-view')")
        && str_contains($routes, "Route::post('/apps/{name}/disable-functions', [AppDisableFunctionsController::class, 'add'])->middleware('ability:apps-edit')")
        && substr_count($routes, '/disable-functions') === 2, 'routes: GET (apps-view) and POST (apps-edit), nothing that takes a function off');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $dp = $spec['paths']['/apps/{name}/disable-functions'] ?? [];
    ok(version_compare($spec['info']['version'], '1.56.0', '>=') && array_keys($dp) === ['get', 'post'] && isset($spec['components']['schemas']['AppDisableFunctionsResponse'], $spec['components']['schemas']['AppDisableFunctionsAddRequest']), 'OpenAPI 1.56.0: GET and POST /apps/{name}/disable-functions, and their schemas');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps5281;


    echo "--- The SBOM of an app (1.57.0, Cipi 5.29.0)\n";
    $S = CipiApi\Services\CipiAppSbomService::class;
    ok($S::command('shop') === "app sbom 'shop' --format=cyclonedx", 'default: CycloneDX');
    ok($S::command('shop', 'spdx', true, '20261209101500') === "app sbom 'shop' --format=spdx --dev --release='20261209101500'", 'spdx, --dev, --release quoted');
    ok($S::command('shop', 'summary') === "app sbom 'shop' --json", 'summary: --json');
    ok(! str_contains($S::command('shop', 'cyclonedx', true, 'r1'), '--output'), 'never --output: the API takes the document on standard output');
    ok($S::inputError('xml', null) === 'format: cyclonedx, spdx or summary' && $S::inputError('cyclonedx', null) === null, 'format: one of three');
    ok($S::inputError('spdx', '../../etc') !== null && $S::inputError('spdx', 'a/b') !== null && $S::inputError('spdx', '-x') !== null && $S::inputError('spdx', '20261209101500') === null, 'release: a release name, nothing that walks out of releases/');
    $cli = new FakeCli;
    $sb = new CipiApi\Services\CipiAppSbomService($cli, new FakeVersion('5.29.0'));
    $cli->next = ['output' => "[sudo] ok\n{\"bomFormat\":\"CycloneDX\",\"specVersion\":\"1.6\",\"metadata\":{\"component\":{\"name\":\"shop\",\"properties\":[{\"name\":\"cipi:release\",\"value\":\"20261209101500\"}]}},\"components\":[]}", 'exit_code' => 0, 'success' => true];
    $doc = $sb->document('shop');
    ok(end($cli->ran) === "app sbom 'shop' --format=cyclonedx" && $doc['bomFormat'] === 'CycloneDX', 'document: the CLI run, a line around the JSON ignored');
    ok($S::filename('shop', $doc, 'cyclonedx') === 'shop-20261209101500.cdx.json', 'filename: <app>-<release>.cdx.json');
    ok($S::filename('shop', ['name' => 'shop-20261209101500'], 'spdx') === 'shop-20261209101500.spdx.json' && $S::filename('shop', ['release' => '../x'], 'summary') === 'shop-current.sbom.json', 'filename: spdx from its name; a release that is not one becomes "current"');
    ok($S::contentType('cyclonedx') === 'application/vnd.cyclonedx+json' && $S::contentType('spdx') === 'application/spdx+json', 'media types of CycloneDX and SPDX');
    $cli->next = ['output' => '{"spdxVersion":"SPDX-2.3"}', 'exit_code' => 0, 'success' => true];
    ok(thrown(fn () => $sb->document('shop', 'cyclonedx')) === 'RuntimeException: cipi app sbom returned no document (Cipi CLI ≥ 5.29.0 required)', 'a document of another format: refused');
    $cli->next = ['output' => "[ERROR] 'shop' has no live release yet — deploy it first: cipi deploy shop", 'exit_code' => 1, 'success' => false];
    ok(thrown(fn () => $sb->document('shop')) === "RuntimeException: 'shop' has no live release yet — deploy it first: cipi deploy shop", "the CLI's error, in its words");
    $old = new CipiApi\Services\CipiAppSbomService(new FakeCli, new FakeVersion('5.28.1'));
    ok(str_contains((string) thrown(fn () => $old->document('shop')), 'needs Cipi 5.29.0+'), 'an older core: refused before anything runs');
    $real = (new ReflectionClass(CipiApi\Services\CipiCliService::class))->newInstanceWithoutConstructor();
    ok($real->commandIsPermitted("app sbom 'shop' --format=cyclonedx"), 'the API may run app sbom');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/apps/{name}/sbom', [AppSbomController::class, 'show'])->middleware('ability:apps-view')") && substr_count($routes, '/sbom') === 1, 'route: GET /apps/{name}/sbom (apps-view), read-only');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/AppSbomController.php');
    ok(str_contains($ctl, "'Content-Disposition', 'attachment; filename=\"'") && str_contains($ctl, "return response()->json(['data' => \$doc], 200);"), 'controller: the document itself (download=1: an attachment), the summary as {data}');

    echo "--- The audit trail (1.57.0)\n";
    $A = CipiApi\Services\CipiAuditTrailService::class;
    ok($A::shouldRecord('POST', 'api/apps', 202) && $A::shouldRecord('DELETE', 'api/apps/shop', 200) && $A::shouldRecord('PUT', '/api/apps/shop/env', 422), 'every POST, PUT, PATCH, DELETE — whatever it answered');
    ok($A::shouldRecord('GET', 'api/apps/shop/env', 200) && $A::shouldRecord('GET', 'api/apps/shop/env/raw', 200) && $A::shouldRecord('GET', 'api/apps/shop/auth', 200) && $A::shouldRecord('GET', 'api/backups/key', 200) && $A::shouldRecord('GET', 'api/audit-log', 200), 'the reads of a secret: .env, auth.json, the backup key — and of the trail');
    ok(! $A::shouldRecord('GET', 'api/apps', 200) && ! $A::shouldRecord('GET', 'api/jobs/abc', 200) && ! $A::shouldRecord('GET', 'api/apps/shop/sbom', 200) && ! $A::shouldRecord('GET', 'api/apps/shop/envy', 200), 'not the reads of the rest (polling a job, the list of apps, an SBOM)');
    ok($A::shouldRecord('GET', 'api/apps', 401) && $A::shouldRecord('GET', 'api/status', 403), 'every 401 and 403');
    ok($A::sanitizeActor("andrea@acme.test\n\x1b[31m") === 'andrea@acme.test[31m' && $A::sanitizeActor(str_repeat('x', 300)) === str_repeat('x', 190) && $A::sanitizeActor('  ') === null && $A::sanitizeActor(['a']) === null, 'X-Cipi-Actor: printable, at most 190 characters, nothing else');
    $c = $A::canonical(['prev' => null, 'app' => 'shop', 'v' => 1, 'seq' => 7, 'ts' => '2026-12-09T10:00:00Z', 'event' => 'api.request', 'method' => 'POST', 'path' => '/api/apps/shop/deploy', 'status' => 202, 'token' => ['id' => 3, 'name' => 'gui'], 'actor' => null, 'body' => 'SECRET']);
    ok($c === '{"v":1,"seq":7,"ts":"2026-12-09T10:00:00Z","event":"api.request","method":"POST","path":"/api/apps/shop/deploy","status":202,"token":{"id":3,"name":"gui"},"app":"shop"}', 'canonical: fixed key order, nulls left out, nothing that is not a field (no body)');
    $rows = []; $prev = null;
    foreach ([1, 2, 3, 4] as $i) { $r = $A::canonical(['v' => 1, 'seq' => $i, 'ts' => 't', 'event' => 'api.request', 'prev' => $prev]); $h = $A::chainHash($prev, $r); $rows[] = ['seq' => $i, 'record' => $r, 'prev_hash' => $prev, 'hash' => $h]; $prev = $h; }
    $v = $A::verifyRows($rows);
    ok($v['chain'] === 'ok' && $v['records'] === 4 && $v['first_seq'] === 1 && $v['last_seq'] === 4, 'verify: four records, chain intact');
    ok($A::verifyRows(array_slice($rows, 1))['chain'] === 'ok', 'the oldest pruned: the first left is the anchor');
    $gap = $rows; unset($gap[1]);
    $v = $A::verifyRows(array_values($gap));
    ok($v['chain'] === 'broken' && $v['broken_at'] === 3 && str_contains($v['reason'], 'taken out'), 'a record taken out: broken at the next one');
    $edit = $rows; $edit[2]['record'] = str_replace('api.request', 'api.read', $edit[2]['record']);
    $v = $A::verifyRows($edit);
    ok($v['chain'] === 'broken' && $v['broken_at'] === 3 && str_contains($v['reason'], 'does not match its hash'), 'a record changed: broken there');
    $re = $rows; $re[2]['record'] = str_replace('api.request', 'api.read', $re[2]['record']); $re[2]['hash'] = $A::chainHash($re[2]['prev_hash'], $re[2]['record']);
    $v = $A::verifyRows($re);
    ok($v['chain'] === 'broken' && $v['broken_at'] === 4 && str_contains($v['reason'], 'does not follow'), 'a record changed and its hash recomputed: the next one says so');
    ok($A::verifyRows([])['chain'] === 'empty', 'nothing recorded yet: empty');
    $mw = (string) file_get_contents($root . '/src/Http/Middleware/RecordAuditTrail.php');
    ok(! str_contains($mw, 'getContent()') || str_contains($mw, '$status === 202'), 'the middleware reads a response body only for a 202 (its job_id)');
    ok(! preg_match('/->(all|input)\(\)|getContent\(\)\s*;?\s*\$request/', $mw) && ! str_contains($mw, "->input('params.arguments')"), 'never a request body: only the MCP tool name and its app argument');
    $prov = (string) file_get_contents($root . '/src/CipiApiServiceProvider.php');
    ok(str_contains($prov, "aliasMiddleware('cipi.audit', RecordAuditTrail::class)"), 'cipi.audit middleware alias');
    ok(str_contains($routes, "Route::prefix('api')->middleware(['cipi.audit', 'cipi.ip', 'auth:sanctum'])") && str_contains((string) file_get_contents($root . '/routes/mcp.php'), "['cipi.audit', 'cipi.ip', 'auth:sanctum', 'ability:mcp-access']"), 'first in the API and MCP middleware: what the allowlist or the token refuses is recorded too');
    ok(str_contains($routes, "Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('ability:audit-view')") && str_contains($routes, "Route::get('/audit-log/verify', [AuditLogController::class, 'verify'])->middleware('ability:audit-view')") && substr_count($routes, "'/audit-log") === 2, 'routes: GET /audit-log and /audit-log/verify (audit-view), nothing that changes or deletes a record');
    $cfg = (string) file_get_contents($root . '/config/cipi.php');
    ok(str_contains($cfg, "'audit-view' =>") && str_contains($cfg, "'retention_days' => (int) env('CIPI_AUDIT_RETENTION_DAYS', 365)"), 'ability audit-view; retention 365 days');
    $mig = (string) file_get_contents($root . '/database/migrations/2026_12_09_000000_create_cipi_audit_log_table.php');
    $colsOk = true; foreach (['seq', 'created_at', 'method', 'path', 'status', 'token_name', 'ip', 'record', 'prev_hash', 'hash'] as $col) { $colsOk = $colsOk && str_contains($mig, "'{$col}'"); }
    ok($colsOk && str_contains($mig, "->unique()"), 'table: the columns cipi compliance reads (seq, created_at, method, path, status, token_name, ip), seq unique');
    $svc = (string) file_get_contents($root . '/src/Services/CipiAuditTrailService.php');
    ok(str_contains($svc, "openlog('cipi-api', LOG_PID | LOG_ODELAY, LOG_AUTHPRIV)") && str_contains($svc, "gmdate('Y-m-d H:i:s')"), 'syslog: cipi-api, authpriv (Cipi 5.29.0 keeps a root copy); created_at in UTC');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    preg_match('/protected array \$tools = \[(.*?)\];/s', $mcp, $tm);
    ok(str_contains($mcp, 'AppSbomTool::class') && str_contains($mcp, 'AuditLogTool::class')
        && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/AppSbomTool.php'), '#[IsReadOnly]')
        && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/AuditLogTool.php'), "tokenCan('audit-view')")
        && substr_count($tm[1] ?? '', '::class') < 220, 'MCP: AppSbom (read-only) and AuditLog (read-only, audit-view too); every tool still on one page of tools/list');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(version_compare($spec['info']['version'], '1.57.0', '>=') && isset($spec['paths']['/apps/{name}/sbom']['get'], $spec['paths']['/audit-log']['get'], $spec['paths']['/audit-log/verify']['get'], $spec['components']['schemas']['AuditLogRecord'], $spec['components']['schemas']['AppSbomSummaryResponse']), 'OpenAPI 1.57.0: /apps/{name}/sbom, /audit-log, /audit-log/verify, their schemas');

    echo "--- Who changed what, everywhere (1.58.0, Cipi 5.30.0)\n";
    ok($A::sanitizeActorIp('203.0.113.9') === '203.0.113.9' && $A::sanitizeActorIp('2001:db8::1') === '2001:db8::1'
        && $A::sanitizeActorIp('203.0.113.9, 10.0.0.1') === null && $A::sanitizeActorIp("1.2.3.4\n") === '1.2.3.4' && $A::sanitizeActorIp('x') === null && $A::sanitizeActorIp(['1.1.1.1']) === null,
        'X-Cipi-Actor-Ip: one IP address, or nothing');
    $c2 = $A::canonical(['v' => 1, 'seq' => 8, 'ts' => 't', 'event' => 'api.request', 'ip' => '127.0.0.1', 'actor' => 'jane@acme.test', 'actor_ip' => '203.0.113.9', 'app' => 'shop']);
    ok($c2 === '{"v":1,"seq":8,"ts":"t","event":"api.request","ip":"127.0.0.1","actor":"jane@acme.test","actor_ip":"203.0.113.9","app":"shop"}', 'canonical: actor_ip after actor');
    ok($c === $A::canonical(['prev' => null, 'app' => 'shop', 'v' => 1, 'seq' => 7, 'ts' => '2026-12-09T10:00:00Z', 'event' => 'api.request', 'method' => 'POST', 'path' => '/api/apps/shop/deploy', 'status' => 202, 'token' => ['id' => 3, 'name' => 'gui'], 'actor' => null, 'actor_ip' => null, 'body' => 'SECRET']), 'a record without actor_ip: the same as before 1.58.0 (the chain of older records holds)');
    ok(str_contains($mw, "'actor_ip' => CipiAuditTrailService::sanitizeActorIp(\$request->header('X-Cipi-Actor-Ip'))") && str_contains($mw, "'ip' => \$request->ip()"), 'middleware: the address the API saw and, next to it, the one the client claims');
    $svc2 = (string) file_get_contents($root . '/src/Services/CipiAuditTrailService.php');
    ok(str_contains($svc2, "\$w->where('path', 'not like', '/api/audit-log%')->orWhere('event', '!=', 'api.read');"), 'include_audit_reads=0: who opened the trail left out (a refusal stays)');

    $SV = CipiApi\Services\CipiServerAuditService::class;
    ok($SV::listCommand(7, 50) === 'audit list --json --days=7 --per-page=50 --page=1 --not-origin=api', 'cipi audit list: without what the API did (it has its own records)');
    ok($SV::listCommand(9999, 99999, 'shop', 'jane@laptop', true) === "audit list --json --days=3650 --per-page=5000 --page=1 --app='shop' --operator='jane@laptop'", 'bounds, --app and --operator quoted, the API\'s too with source=server');
    $cli = new FakeCli;
    ok($cli->commandIsPermitted('audit list --json --days=7') && $cli->commandIsPermitted('audit verify --json') && ! $cli->commandIsPermitted('audit purge'), 'the CLI allow-list: audit list and audit verify, nothing else');
    $srvOld = new CipiApi\Services\CipiServerAuditService(new FakeCli, new FakeVersion('5.29.0'));
    ok(! $srvOld->available() && str_contains((string) $srvOld->unavailableReason(), 'Cipi 5.30.0') && str_contains((string) $srvOld->unavailableReason(), 'Cipi 5.29.0'), 'Cipi 5.29.0: no server records, and why');
    ok($srvOld->verify()['chain'] === 'unavailable', 'verify on an older Cipi: unavailable');
    $srv = new CipiApi\Services\CipiServerAuditService($cli, new FakeVersion('5.30.0'));
    $cli->next = ['output' => json_encode(['data' => [
        ['seq' => 5, 'ts' => '2026-12-10T00:35:00Z', 'event' => 'cli.action', 'action' => 'APP DELETED: shop', 'command' => 'cipi app delete shop', 'app' => 'shop', 'origin' => 'ssh', 'operator' => 'cipi', 'sudo_user' => 'cipi', 'ip' => '203.0.113.9', 'key' => 'jane@laptop', 'key_fp' => 'SHA256:x', 'pid' => 9, 'prev' => 'abc', 'source' => 'server'],
        ['seq' => 3, 'ts' => '2026-12-10T00:31:00Z', 'action' => 'FIREWALL BLOCK 198.51.100.7', 'command' => 'cipi firewall block 198.51.100.7', 'origin' => 'cron', 'operator' => 'root'],
    ], 'meta' => ['total' => 2, 'ledger' => true]]), 'exit_code' => 0, 'success' => true];
    $got = $srv->newest(7, 50);
    ok(end($cli->ran) === 'audit list --json --days=7 --per-page=50 --page=1 --not-origin=api' && $got['total'] === 2 && $got['records'][0]['source'] === 'server' && $got['records'][0]['event'] === 'cli.action'
        && $got['records'][0]['key'] === 'jane@laptop' && ! isset($got['records'][0]['prev']) && ! isset($got['records'][0]['pid']), 'server records: source server, event cli.action, who and from where — not the chain\'s own fields');
    $cli->next = ['output' => '{"records":4,"first_seq":1,"last_seq":4,"chain":"ok","broken_at":null,"reason":null}', 'exit_code' => 0, 'success' => true];
    ok($srv->verify() === ['records' => 4, 'first_seq' => 1, 'last_seq' => 4, 'chain' => 'ok', 'broken_at' => null, 'reason' => null], 'cipi audit verify --json');

    $F = CipiApi\Services\CipiAuditFeedService::class;
    ok($F::sides([]) === ['api', 'server'] && $F::sides(['source' => 'server']) === ['server'] && $F::sides(['source' => 'api']) === ['api'], 'source: all (default), api, server');
    ok($F::sides(['token' => 'gui']) === ['api'] && $F::sides(['status' => '4xx']) === ['api'] && $F::sides(['event' => 'auth.denied']) === ['api'] && $F::sides(['event' => 'cli.action']) === ['server'], 'filters only one side knows narrow the list to it');
    $m = $F::mergePage(
        [['source' => 'api', 'seq' => 14, 'ts' => '2026-12-10T00:34:43Z'], ['source' => 'api', 'seq' => 8, 'ts' => '2026-12-10T00:32:16Z']],
        [['source' => 'server', 'seq' => 5, 'ts' => '2026-12-10T00:35:00Z'], ['source' => 'server', 'seq' => 4, 'ts' => '2026-12-10T00:32:16Z']], 1, 3);
    ok(array_map(fn ($r) => $r['source'] . $r['seq'], $m) === ['server5', 'api14', 'server4'], 'merged newest first; the same second: the server\'s first');
    ok(array_map(fn ($r) => $r['source'] . $r['seq'], $F::mergePage($m, [], 2, 2)) === ['server4'], 'page 2');

    $trail = new class extends CipiApi\Services\CipiAuditTrailService {
        public array $asked = [];
        public function list(array $f): array { $this->asked[] = ['list', $f]; return ['data' => [['source' => 'api', 'seq' => 1, 'ts' => '2026-12-10T00:00:00Z']], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1, 'days' => 7]]; }
        public function newest(array $f, int $limit): array { $this->asked[] = ['newest', $f, $limit]; return ['records' => [['source' => 'api', 'seq' => 14, 'ts' => '2026-12-10T00:34:43Z']], 'total' => 14]; }
        public function verify(): array { return ['records' => 14, 'first_seq' => 1, 'last_seq' => 14, 'chain' => 'ok', 'broken_at' => null, 'reason' => null]; }
    };
    $cli->next = ['output' => json_encode(['data' => [['seq' => 5, 'ts' => '2026-12-10T00:35:00Z', 'origin' => 'ssh', 'ip' => '203.0.113.9', 'action' => 'APP DELETED: shop']], 'meta' => ['total' => 1, 'ledger' => true]]), 'exit_code' => 0, 'success' => true];
    $feed = new CipiApi\Services\CipiAuditFeedService($trail, $srv);
    $out = $feed->list(['days' => 7, 'page' => 2, 'per_page' => 10, 'include_audit_reads' => false]);
    ok(end($cli->ran) === 'audit list --json --days=7 --per-page=20 --page=1 --not-origin=api' && $trail->asked[0][0] === 'newest' && $trail->asked[0][2] === 20
        && $out['meta']['total'] === 15 && $out['meta']['source'] === 'all' && $out['meta']['sources']['server']['available'] === true && $out['meta']['sources']['api']['total'] === 14 && $out['data'] === [],
        'all: the newest page×per_page of each side, totals added, page 2 of 15 records empty here');
    $out = $feed->list(['days' => 7]);
    ok(array_column($out['data'], 'source') === ['server', 'api'] && $out['data'][0]['ip'] === '203.0.113.9', 'all, page 1: the SSH change first, then the panel\'s');
    $out = $feed->list(['days' => 7, 'actor' => 'Jane (cipi-cli)']);
    ok($out['meta']['sources']['server']['total'] === 0 && array_column($out['data'], 'source') === ['api'], 'an actor the server cannot have: none of its records');
    $out = $feed->list(['days' => 7, 'token' => 'gui']);
    ok($trail->asked[count($trail->asked) - 1][0] === 'list' && ($out['meta']['sources']['server']['filtered_out'] ?? false) === true, 'a token filter: the API\'s list alone, said');
    $feedOld = new CipiApi\Services\CipiAuditFeedService($trail, $srvOld);
    $out = $feedOld->list(['days' => 7]);
    ok($out['meta']['sources']['server']['available'] === false && str_contains($out['meta']['sources']['server']['reason'], 'self-update') && array_column($out['data'], 'source') === ['api'], 'Cipi 5.29.0: the API\'s records, and why the server\'s are not there');
    $cli->next = ['output' => '{"records":2,"first_seq":1,"last_seq":2,"chain":"ok","broken_at":null,"reason":null}', 'exit_code' => 0, 'success' => true];
    $v = $feed->verify();
    ok($v['chain'] === 'ok' && $v['records'] === 14 && $v['server']['chain'] === 'ok' && $v['server']['records'] === 2, 'verify: the API\'s chain where it was, the server\'s under server');
    $ctl2 = (string) file_get_contents($root . '/src/Http/Controllers/AuditLogController.php');
    ok(str_contains($ctl2, "'source' => 'nullable|string|in:all,api,server'") && str_contains($ctl2, "'include_audit_reads' => 'nullable|boolean'") && str_contains($ctl2, 'in:api.request,api.read,mcp.call,auth.denied,cli.action'), 'controller: source, include_audit_reads, event cli.action');
    $tool2 = (string) file_get_contents($root . '/src/Mcp/Tools/AuditLogTool.php');
    ok(str_contains($tool2, 'CipiAuditFeedService $feed') && str_contains($tool2, "'source' => \$schema->string()->enum(['all', 'api', 'server'])"), 'MCP AuditLog: the same list, source too');
    ok(version_compare($spec['info']['version'], '1.58.0', '>=') && isset($spec['components']['schemas']['AuditLogServerRecord']) && in_array('server', $spec['paths']['/audit-log']['get']['parameters'][array_search('source', array_column($spec['paths']['/audit-log']['get']['parameters'], 'name'))]['schema']['enum'] ?? [], true), 'OpenAPI 1.58.0: source, the server record');

    echo "--- AWS: SES and S3 for an app (1.58.0, Cipi 5.30.0)\n";
    $W = CipiApi\Services\CipiAwsService::class;
    $cli = new FakeCli;
    $aws = new $W($cli, new FakeVersion('5.30.0'));
    ok($aws->mailOnCommand('shop', ['domain' => 'Example.COM']) === "aws mail 'shop' on --domain='example.com'"
        && $aws->mailOnCommand('shop', ['domain' => 'example.com', 'force' => true]) === "aws mail 'shop' on --domain='example.com' --force", 'mail on: --domain lower-cased and quoted, --force only when asked');
    ok($aws->mailOffCommand('shop') === "aws mail 'shop' off" && $aws->storageOffCommand('shop') === "aws storage 'shop' off" && $aws->rotateCommand('shop') === "aws keys 'shop' rotate" && $aws->installCommand() === 'aws install', 'mail off, storage off, keys rotate, install');
    ok($aws->storageOnCommand('shop', []) === "aws storage 'shop' on --public='none'"
        && $aws->storageOnCommand('shop', ['public' => ['avatars/', 'media/', 'avatars/'], 'force' => true]) === "aws storage 'shop' on --public='avatars/,media/' --force", 'storage on: the public prefixes given replace the bucket\'s, once each; none given: none');
    ok($aws->syncCommand('shop', ['from' => 'storage/app/public', 'to' => 'media/']) === "aws storage 'shop' sync --from='storage/app/public' --to='media/'" && $aws->syncCommand('blog', []) === "aws storage 'blog' sync", 'sync: --from and --to quoted; neither (classic WordPress: wp-content/uploads)');
    ok($aws->inputError(['domain' => 'example.com']) === null && $aws->inputError(['domain' => 'mail.example.co.uk']) === null
        && $aws->inputError(['domain' => 'example']) === 'Invalid domain' && $aws->inputError(['domain' => "example.com';id"]) === 'Invalid domain' && $aws->inputError(['domain' => '-x.com']) === 'Invalid domain', 'domain: a domain name, nothing else');
    ok($aws->inputError(['public' => ['avatars/', 'media/public/']]) === null && $aws->inputError(['public' => ['avatars']]) !== null && $aws->inputError(['public' => ['/abs/']]) !== null
        && $aws->inputError(['public' => ['a/../b/']]) !== null && $aws->inputError(['public' => ['a//b/']]) !== null && $aws->inputError(['public' => ['A/']]) !== null, 'public prefixes: relative, lower case, ending with /, no .., no //');
    ok($aws->inputError(['from' => 'storage/app/public', 'to' => 'media/']) === null && $aws->inputError(['from' => '../etc']) !== null && $aws->inputError(['from' => '/home/x']) !== null
        && $aws->inputError(['from' => 'a/../../b']) !== null && $aws->inputError(['from' => 'x', 'to' => 'media']) !== null, 'sync: from inside ~/shared (no /, no ..), to a prefix');
    $old = new $W(new FakeCli, new FakeVersion('5.29.0'));
    ok(str_contains((string) $old->inputError(['domain' => 'example.com']), 'needs Cipi 5.30.0+') && str_contains((string) thrown(fn () => $old->server()), 'needs Cipi 5.30.0+') && (new $W(new FakeCli, new FakeVersion(null)))->inputError([]) !== null, 'an older (or unknown) core: refused before anything runs or is queued');
    $cli->next = ['output' => "[sudo] ok\n" . json_encode(['installed' => true, 'ec2' => true, 'account' => '123456789012', 'region' => 'eu-south-1', 'guard' => true, 'apps' => [['app' => 'shop', 'mail' => 'example.com', 'mail_attached' => true, 'bucket' => null, 'storage_attached' => false]]]), 'exit_code' => 0, 'success' => true];
    $sv = $aws->server();
    ok(end($cli->ran) === 'aws status --json' && $sv['guard'] === true && $sv['apps'][0]['mail'] === 'example.com', 'server: cipi aws status --json, a line around the JSON ignored');
    $cli->next = ['output' => json_encode(['app' => 'shop', 'target' => 'laravel', 'key_id' => 'AKIAEXAMPLE', 'mail' => ['domain' => 'example.com', 'records' => [['type' => 'CNAME', 'name' => 'a._domainkey.example.com', 'value' => 'a.dkim.amazonses.com']], 'sandbox' => true], 'storage' => null]), 'exit_code' => 0, 'success' => true];
    $ap = $aws->app('shop');
    ok(end($cli->ran) === "aws status 'shop' --json" && $ap['mail']['records'][0]['type'] === 'CNAME' && ! array_key_exists('key_secret', $ap), 'app: cipi aws status <app> --json — the key id, never a secret');
    $cli->next = ['output' => '{"app":"shop","target":"laravel","ok":false,"checks":[{"status":"fail","item":"aws/aws-sdk-php","hint":"composer require aws/aws-sdk-php"}]}', 'exit_code' => 0, 'success' => true];
    ok($aws->doctor('shop')['ok'] === false && end($cli->ran) === "aws doctor 'shop' --json", 'doctor: cipi aws doctor <app> --json');
    $cli->next = ['output' => '{"account":"123456789012","boundary_name":"cipi-app-boundary","role_name":"cipi-server","boundary_policy":{},"server_policy":{}}', 'exit_code' => 0, 'success' => true];
    ok($aws->policy()['role_name'] === 'cipi-server' && end($cli->ran) === 'aws policy --json', 'policy: cipi aws policy --json');
    $cli->next = ['output' => "\e[0;31m[ERROR]\e[0m AWS is not set up — sudo cipi aws policy, then sudo cipi aws install", 'exit_code' => 1, 'success' => false];
    $e = (string) thrown(fn () => $aws->app('shop'));
    ok($e === 'RuntimeException: AWS is not set up — sudo cipi aws policy, then sudo cipi aws install' && $W::isNotSetUp($e) && $W::isNotSetUp('No instance metadata: this server is not an EC2 instance.') && ! $W::isNotSetUp("App 'shop' not found"), 'the CLI\'s error in its words; "not set up" and "not an EC2 instance" answer 409');
    $cli->next = ['output' => 'AWS: not set up', 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $aws->server()), 'returned no JSON'), 'no JSON back: said so');
    $real = (new ReflectionClass(CipiApi\Services\CipiCliService::class))->newInstanceWithoutConstructor();
    ok($real->commandIsPermitted('aws status --json') && $real->commandIsPermitted('aws policy --json') && $real->commandIsPermitted('aws install') && $real->commandIsPermitted("aws doctor 'shop' --json")
        && $real->commandIsPermitted("aws mail 'shop' on --domain='example.com'") && $real->commandIsPermitted("aws storage 'shop' sync --from='x'") && $real->commandIsPermitted("aws keys 'shop' rotate"), 'the API may run aws status, policy, install, doctor, mail, storage, keys');
    ok(! $real->commandIsPermitted("aws mail 'shop' destroy --confirm='shop'") && ! $real->commandIsPermitted("aws storage 'shop' destroy --confirm=shop") && ! $real->commandIsPermitted("aws storage  'shop'  destroy")
        && ! $real->commandIsPermitted('aws uninstall') && ! $real->commandIsPermitted('aws uninstall --force') && ! $real->commandIsPermitted('aws policy') && $real->commandIsPermitted("aws storage 'destroy' off"), 'never destroy nor uninstall, whatever the spacing; an app called destroy is still an app');
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    $jobsOk = true; foreach (['aws-install', 'aws-mail-on', 'aws-mail-off', 'aws-storage-on', 'aws-storage-off', 'aws-storage-sync', 'aws-keys-rotate'] as $jt) { $jobsOk = $jobsOk && str_contains($abil, "'{$jt}' => 'aws-manage'"); }
    ok($jobsOk, 'every AWS job needs aws-manage to be read');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $rOk = true;
    foreach ([
        "Route::get('/aws', [AwsController::class, 'server'])->middleware('ability:aws-view')",
        "Route::get('/aws/policy', [AwsController::class, 'policy'])->middleware('ability:aws-view')",
        "Route::post('/aws/install', [AwsController::class, 'install'])->middleware('ability:aws-manage')",
        "Route::get('/apps/{name}/aws', [AwsController::class, 'show'])->middleware('ability:aws-view')",
        "Route::get('/apps/{name}/aws/doctor', [AwsController::class, 'doctor'])->middleware('ability:aws-view')",
        "Route::post('/apps/{name}/aws/mail', [AwsController::class, 'mailOn'])->middleware('ability:aws-manage')",
        "Route::delete('/apps/{name}/aws/mail', [AwsController::class, 'mailOff'])->middleware('ability:aws-manage')",
        "Route::post('/apps/{name}/aws/storage', [AwsController::class, 'storageOn'])->middleware('ability:aws-manage')",
        "Route::delete('/apps/{name}/aws/storage', [AwsController::class, 'storageOff'])->middleware('ability:aws-manage')",
        "Route::post('/apps/{name}/aws/storage/sync', [AwsController::class, 'sync'])->middleware('ability:aws-manage')",
        "Route::post('/apps/{name}/aws/keys/rotate', [AwsController::class, 'rotate'])->middleware('ability:aws-manage')",
    ] as $r) { $rOk = $rOk && str_contains($routes, $r); }
    $awsLines = implode("\n", preg_grep('/AwsController::class|\/aws/', explode("\n", $routes)));
    ok($rOk && substr_count($routes, "AwsController::class") === 18 && ! str_contains($awsLines, 'destroy') && ! str_contains($awsLines, 'uninstall'), 'routes: reads with aws-view, changes with aws-manage; none deletes');
    $cfg = (string) file_get_contents($root . '/config/cipi.php');
    ok(str_contains($cfg, "'aws-view' =>") && str_contains($cfg, "'aws-manage' =>"), 'abilities aws-view and aws-manage');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/AwsController.php');
    ok(str_contains($ctl, "CipiAwsService::isNotSetUp(\$e->getMessage()) ? 409 : 503") && str_contains($ctl, "'status' => 'pending'], 202)") && str_contains($ctl, "], 422)"), 'controller: 409 when AWS is not set up, 503 otherwise; changes are jobs (202); bad input 422');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    preg_match('/protected array \$tools = \[(.*?)\];/s', $mcp, $tm);
    $tSt = (string) file_get_contents($root . '/src/Mcp/Tools/AwsStatusTool.php');
    $tMa = (string) file_get_contents($root . '/src/Mcp/Tools/AwsMailTool.php');
    $tSo = (string) file_get_contents($root . '/src/Mcp/Tools/AwsStorageTool.php');
    ok(str_contains($mcp, 'AwsStatusTool::class') && str_contains($mcp, 'AwsMailTool::class') && str_contains($mcp, 'AwsStorageTool::class')
        && str_contains($tSt, '#[IsReadOnly]') && str_contains($tSt, "tokenCan('aws-view')") && str_contains($tMa, "tokenCan('aws-manage')") && str_contains($tSo, "tokenCan('aws-manage')")
        && ! str_contains($tMa . $tSo, 'destroy') && substr_count($tm[1] ?? '', '::class') < 220, 'MCP: AwsStatus (read-only, aws-view), AwsMail and AwsStorage (aws-manage), no destroy; every tool still on one page of tools/list');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/aws']['get'], $spec['paths']['/aws/policy']['get'], $spec['paths']['/aws/install']['post'], $spec['paths']['/apps/{name}/aws']['get'], $spec['paths']['/apps/{name}/aws/doctor']['get'],
            $spec['paths']['/apps/{name}/aws/mail']['post'], $spec['paths']['/apps/{name}/aws/mail']['delete'], $spec['paths']['/apps/{name}/aws/storage']['post'], $spec['paths']['/apps/{name}/aws/storage']['delete'],
            $spec['paths']['/apps/{name}/aws/storage/sync']['post'], $spec['paths']['/apps/{name}/aws/keys/rotate']['post'], $spec['components']['schemas']['AwsAppResponse'], $spec['components']['schemas']['AwsServerResponse'])
        && in_array('AWS', array_column($spec['tags'], 'name'), true) && version_compare($spec['info']['version'], '1.58.0', '>='), 'OpenAPI 1.58.0+: the AWS paths, schemas and tag');
    $refsOk = true;
    array_walk_recursive($spec, function ($v, $k) use (&$refsOk, $spec) {
        if ($k === '$ref' && str_starts_with($v, '#/')) { $n = $spec; foreach (explode('/', substr($v, 2)) as $seg) { if (! isset($n[$seg])) { $refsOk = false; return; } $n = $n[$seg]; } }
    });
    ok($refsOk, 'OpenAPI: every $ref resolves');
    $JT = CipiApi\Services\CipiJobTimeout::class;
    ok($JT::forCommand($aws->syncCommand('shop', ['from' => 'storage/app/public'])) === $JT::DEPLOY_SECONDS && $JT::forCommand($aws->syncCommand('blog', [])) === $JT::DEPLOY_SECONDS
        && $JT::forCommand($aws->storageOnCommand('shop', [])) === $JT::SECONDS && $JT::forCommand($aws->mailOnCommand('shop', ['domain' => 'example.com'])) === $JT::SECONDS && $JT::forCommand("aws storage 'sync' off") === $JT::SECONDS,
        'a copy to the bucket has the time of a transfer (2 hours); the rest of aws, ten minutes');

    echo "--- Lambda: cipi serverless (1.59.0, Cipi 5.31.0)\n";
    $L = CipiApi\Services\CipiServerlessService::class;
    $cli = new FakeCli;
    $sls = new $L($cli, new FakeVersion('5.31.0'));
    ok($sls->enableCommand('shop', ['mode' => 'offload', 'routes' => ['/pdf/', '/exports/', '/pdf/'], 'memory' => 2048, 'timeout' => 60, 'concurrency' => 20])
        === "serverless enable 'shop' --mode='offload' --routes='/pdf/,/exports/' --memory=2048 --timeout=60 --concurrency=20", 'enable offload: routes once each, the numbers as numbers');
    ok($sls->enableCommand('shop', ['mode' => 'primary', 'assets' => ['build', 'favicon.ico'], 'routes_vps' => [], 'origin' => 'Origin.Example.com', 'nat' => 'gateway'])
        === "serverless enable 'shop' --mode='primary' --assets='build,favicon.ico' --routes-vps='none' --origin='origin.example.com' --nat='gateway'"
        && $sls->enableCommand('shop', ['mode' => 'primary']) === "serverless enable 'shop' --mode='primary'", 'enable primary: assets, routes_vps (empty: none), origin lower-cased; left out: kept');
    ok($sls->disableCommand('shop') === "serverless disable 'shop'" && $sls->deployCommand('shop') === "serverless deploy 'shop'" && $sls->deployCommand('shop', ['force' => true]) === "serverless deploy 'shop' --force"
        && $sls->envSyncCommand('shop') === "serverless env sync 'shop'" && $sls->cutoverCommand('shop') === "serverless cutover 'shop'" && $sls->failbackCommand('shop') === "serverless failback 'shop'"
        && $sls->setupCommand([]) === 'serverless setup' && $sls->setupCommand(['nat' => 'gateway']) === "serverless setup --nat='gateway'", 'disable, deploy (--force), env sync, cutover, failback, setup (--nat)');
    ok($sls->inputError(['mode' => 'offload', 'routes' => ['/pdf/', '/a/b/']]) === null && $sls->inputError(['mode' => 'offload', 'routes' => ['/pdf']]) !== null && $sls->inputError(['mode' => 'offload', 'routes' => ['/']]) !== null
        && $sls->inputError(['mode' => 'offload', 'routes' => ['/a/../b/']]) !== null && $sls->inputError(['mode' => 'offload', 'routes' => ["/a/';id;'/"]]) !== null && $sls->inputError(['mode' => 'offload', 'routes' => ['/a%20b/']]) !== null,
        'routes: a prefix with both slashes; not /, no .., no quote, no %-escape');
    ok($sls->inputError(['mode' => 'primary', 'timeout' => 28]) === null && str_contains((string) $sls->inputError(['mode' => 'primary', 'timeout' => 29]), 'at most 28')
        && $sls->inputError(['mode' => 'offload', 'timeout' => 900]) === null, 'timeout: 28 in primary mode (API Gateway), 900 in offload');
    ok(str_contains((string) $sls->inputError(['mode' => 'offload', 'assets' => ['build']]), 'primary mode') && str_contains((string) $sls->inputError(['mode' => 'primary', 'routes' => ['/pdf/']]), 'offload mode')
        && $sls->inputError(['mode' => 'primary', 'assets' => ['../etc']]) !== null && $sls->inputError(['mode' => 'primary', 'routes_vps' => ['/.well-known/x/']]) !== null
        && $sls->inputError(['mode' => 'primary', 'origin' => 'not a host']) !== null && $sls->inputError(['mode' => 'primary', 'assets' => ['build', 'css/filament'], 'routes_vps' => ['/exports/'], 'origin' => 'origin.example.com']) === null,
        'each mode its own settings; assets in public/, routes_vps not Let\'s Encrypt\'s, origin a hostname');
    $old = new $L(new FakeCli, new FakeVersion('5.30.0'));
    ok(str_contains((string) $old->inputError(['mode' => 'offload']), 'needs Cipi 5.31.0+') && str_contains((string) thrown(fn () => $old->server()), 'needs Cipi 5.31.0+'), 'an older core: refused before anything runs or is queued');
    $cli->next = ['output' => json_encode(['setup' => true, 'nat' => 'instance', 'cidr' => '172.31.255.192/26', 'proxy' => true, 'ports' => [3306], 'apps' => [['app' => 'shop', 'mode' => 'offload', 'version' => '3']]]), 'exit_code' => 0, 'success' => true];
    ok($sls->server()['apps'][0]['version'] === '3' && end($cli->ran) === 'serverless status --json', 'server: cipi serverless status --json');
    $cli->next = ['output' => json_encode(['app' => 'shop', 'enabled' => true, 'mode' => 'offload', 'alias_version' => '3', 'in_sync' => true, 'routes' => ['/pdf/']]), 'exit_code' => 0, 'success' => true];
    ok($sls->app('shop')['alias_version'] === '3' && end($cli->ran) === "serverless status 'shop' --json", 'app: cipi serverless status <app> --json');
    $cli->next = ['output' => '{"app":"shop","mode":"primary","ok":false,"checks":[]}', 'exit_code' => 0, 'success' => true];
    ok($sls->doctor('shop', 'primary')['ok'] === false && end($cli->ran) === "serverless doctor 'shop' --json --mode=primary" && $sls->doctor('shop')['app'] === 'shop' && end($cli->ran) === "serverless doctor 'shop' --json", 'doctor, with --mode=primary when asked');
    $cli->next = ['output' => "2026-12-10T10:00:00 START\n2026-12-10T10:00:01 END\n", 'exit_code' => 0, 'success' => true];
    $lg = $sls->logs('shop', ['since' => '2h', 'function' => 'artisan']);
    ok($lg['lines'] === ['2026-12-10T10:00:00 START', '2026-12-10T10:00:01 END'] && end($cli->ran) === "serverless logs 'shop' --since='2h' --function='artisan'", 'logs: the lines, --since and --function quoted');
    $cli->next = ['output' => "service: cipi-shop\n", 'exit_code' => 0, 'success' => true];
    ok($sls->eject('shop')['yaml'] === "service: cipi-shop\n" && end($cli->ran) === "serverless eject 'shop'", 'eject: the serverless.yml as text');
    $cli->next = ['output' => "\e[0;31m[ERROR]\e[0m Lambda is not on for 'shop' — sudo cipi serverless enable shop", 'exit_code' => 1, 'success' => false];
    $e = (string) thrown(fn () => $sls->app('shop'));
    ok(str_contains($e, "Lambda is not on for 'shop'") && $L::isNotSetUp($e) && $L::isNotSetUp('Lambda is not set up on this server') && ! $L::isNotSetUp("App 'shop' not found"), 'the CLI\'s error in its words; not set up and off answer 409');
    $real = new CipiApi\Services\CipiCliService;
    ok($real->commandIsPermitted('serverless status --json') && $real->commandIsPermitted("serverless enable 'shop' --mode='offload' --routes='/pdf/'") && $real->commandIsPermitted("serverless disable 'shop'")
        && $real->commandIsPermitted("serverless deploy 'shop' --force") && $real->commandIsPermitted("serverless env sync 'shop'") && $real->commandIsPermitted("serverless cutover 'shop'") && $real->commandIsPermitted("serverless failback 'shop'")
        && $real->commandIsPermitted("serverless logs 'shop' --since='1h' --function='web'") && $real->commandIsPermitted("serverless eject 'shop'") && $real->commandIsPermitted("serverless doctor 'shop' --json") && $real->commandIsPermitted("serverless setup --nat='gateway'"),
        'the API may run status, setup, doctor, logs, eject, enable, disable, deploy, env sync, cutover, failback');
    ok(! $real->commandIsPermitted("serverless run 'shop' -- migrate") && ! $real->commandIsPermitted('serverless uninstall') && ! $real->commandIsPermitted('serverless  uninstall') && ! $real->commandIsPermitted("serverless run shop") && ! $real->commandIsPermitted('serverless env shop'),
        'never artisan on Lambda nor uninstall, whatever the spacing');
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    $jobsOk = true; foreach (['serverless-setup', 'serverless-enable', 'serverless-disable', 'serverless-deploy', 'serverless-env-sync', 'serverless-cutover', 'serverless-failback'] as $jt) { $jobsOk = $jobsOk && str_contains($abil, "'{$jt}' => 'serverless-manage'"); }
    ok($jobsOk, 'every Lambda job needs serverless-manage to be read');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $rOk = true;
    foreach ([
        "Route::get('/serverless', [ServerlessController::class, 'server'])->middleware('ability:serverless-view')",
        "Route::post('/serverless/setup', [ServerlessController::class, 'setup'])->middleware('ability:serverless-manage')",
        "Route::get('/apps/{name}/serverless', [ServerlessController::class, 'show'])->middleware('ability:serverless-view')",
        "Route::get('/apps/{name}/serverless/doctor', [ServerlessController::class, 'doctor'])->middleware('ability:serverless-view')",
        "Route::get('/apps/{name}/serverless/logs', [ServerlessController::class, 'logs'])->middleware('ability:serverless-view')",
        "Route::get('/apps/{name}/serverless/eject', [ServerlessController::class, 'eject'])->middleware('ability:serverless-view')",
        "Route::post('/apps/{name}/serverless', [ServerlessController::class, 'enable'])->middleware('ability:serverless-manage')",
        "Route::delete('/apps/{name}/serverless', [ServerlessController::class, 'disable'])->middleware('ability:serverless-manage')",
        "Route::post('/apps/{name}/serverless/deploy', [ServerlessController::class, 'deploy'])->middleware('ability:serverless-manage')",
        "Route::post('/apps/{name}/serverless/env/sync', [ServerlessController::class, 'envSync'])->middleware('ability:serverless-manage')",
        "Route::post('/apps/{name}/serverless/cutover', [ServerlessController::class, 'cutover'])->middleware('ability:serverless-manage')",
        "Route::post('/apps/{name}/serverless/failback', [ServerlessController::class, 'failback'])->middleware('ability:serverless-manage')",
    ] as $r) { $rOk = $rOk && str_contains($routes, $r); }
    ok($rOk && substr_count($routes, 'ServerlessController::class') === 12 && ! preg_match('/serverless\/(run|uninstall)/', $routes), 'routes: reads with serverless-view, changes with serverless-manage; no run, no uninstall');
    $cfg = (string) file_get_contents($root . '/config/cipi.php');
    ok(str_contains($cfg, "'serverless-view' =>") && str_contains($cfg, "'serverless-manage' =>"), 'abilities serverless-view and serverless-manage');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/ServerlessController.php');
    ok(str_contains($ctl, "CipiServerlessService::isNotSetUp(\$e->getMessage()) ? 409 : 503") && str_contains($ctl, "'status' => 'pending'], 202)") && str_contains($ctl, "], 422)"), 'controller: 409 when not set up, 503 otherwise; changes are jobs (202); bad input 422');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    preg_match('/protected array \$tools = \[(.*?)\];/s', $mcp, $tm);
    $tSl = (string) file_get_contents($root . '/src/Mcp/Tools/ServerlessTool.php');
    ok(str_contains($mcp, 'ServerlessTool::class') && str_contains($tSl, "'serverless-manage' : 'serverless-view'") && ! str_contains($tSl, 'enableCommand') && ! str_contains($tSl, 'cutoverCommand')
        && substr_count($tm[1] ?? '', '::class') < 220, 'MCP: one Serverless tool — status, doctor, logs (view), deploy, env_sync (manage); no enable, disable or cutover; still one page of tools/list');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/serverless']['get'], $spec['paths']['/serverless/setup']['post'], $spec['paths']['/apps/{name}/serverless']['get'], $spec['paths']['/apps/{name}/serverless']['post'], $spec['paths']['/apps/{name}/serverless']['delete'],
            $spec['paths']['/apps/{name}/serverless/doctor']['get'], $spec['paths']['/apps/{name}/serverless/logs']['get'], $spec['paths']['/apps/{name}/serverless/eject']['get'], $spec['paths']['/apps/{name}/serverless/deploy']['post'],
            $spec['paths']['/apps/{name}/serverless/env/sync']['post'], $spec['paths']['/apps/{name}/serverless/cutover']['post'], $spec['paths']['/apps/{name}/serverless/failback']['post'],
            $spec['components']['schemas']['ServerlessAppResponse'], $spec['components']['schemas']['ServerlessServerResponse'], $spec['components']['schemas']['ServerlessEnableRequest'],
            $spec['components']['schemas']['AwsPolicyResponse']['properties']['data']['properties']['server_lambda_policy'])
        && in_array('Serverless', array_column($spec['tags'], 'name'), true) && version_compare($spec['info']['version'], '1.59.0', '>='), 'OpenAPI 1.59.0+: the Lambda paths, schemas, tag; the Lambda policy in aws/policy');
    $refsOk = true;
    array_walk_recursive($spec, function ($v, $k) use (&$refsOk, $spec) {
        if ($k === '$ref' && str_starts_with($v, '#/')) { $n = $spec; foreach (explode('/', substr($v, 2)) as $seg) { if (! isset($n[$seg])) { $refsOk = false; return; } $n = $n[$seg]; } }
    });
    ok($refsOk, 'OpenAPI: every $ref resolves');
    $JT = CipiApi\Services\CipiJobTimeout::class;
    ok($JT::forCommand($sls->enableCommand('shop', ['mode' => 'offload', 'routes' => ['/pdf/']])) === $JT::DEPLOY_SECONDS && $JT::forCommand($sls->disableCommand('shop')) === $JT::DEPLOY_SECONDS
        && $JT::forCommand($sls->deployCommand('shop')) === $JT::DEPLOY_SECONDS && $JT::forCommand($sls->envSyncCommand('shop')) === $JT::DEPLOY_SECONDS && $JT::forCommand($sls->setupCommand([])) === $JT::DEPLOY_SECONDS
        && $JT::forCommand($sls->cutoverCommand('shop')) === $JT::SECONDS && $JT::forCommand($sls->failbackCommand('shop')) === $JT::SECONDS,
        'a deploy to Lambda, a network, CloudFront deleted: two hours; cutover and failback: ten minutes');


    echo "--- AWS: RDS, ElastiCache, SQS for an app (1.60.0, Cipi 5.32.0)\n";
    $W = CipiApi\Services\CipiAwsService::class;
    $cli = new FakeCli;
    $aws = new $W($cli, new FakeVersion('5.32.0'));
    ok($aws->databaseOnCommand('shop', []) === "aws database 'shop' on"
        && $aws->databaseOnCommand('shop', ['dedicated' => true, 'class' => 'db.t4g.small', 'storage' => 50, 'replace' => true, 'force' => true]) === "aws database 'shop' on --dedicated --class='db.t4g.small' --storage=50 --replace --force"
        && $aws->databaseOnCommand('shop', ['copy' => false, 'replace' => true]) === "aws database 'shop' on --no-copy", 'database on: dedicated, class, storage, --no-copy or --replace, --force');
    ok($aws->databaseOffCommand('shop') === "aws database 'shop' off --yes" && $aws->cacheOffCommand('shop') === "aws cache 'shop' off" && $aws->queuesOffCommand('shop') === "aws queues 'shop' off", 'off: database (--yes, the API asked for it), cache, queues');
    ok($aws->cacheOnCommand('shop', []) === "aws cache 'shop' on" && $aws->cacheOnCommand('shop', ['dedicated' => true, 'class' => 'cache.t4g.small', 'sessions' => true]) === "aws cache 'shop' on --dedicated --class='cache.t4g.small' --sessions"
        && $aws->cacheOnCommand('shop', ['sessions' => false]) === "aws cache 'shop' on --no-sessions", 'cache on: dedicated, class, sessions on or off; left out: as they are');
    ok($aws->queuesOnCommand('shop', ['names' => ['default', 'pdf', 'default']]) === "aws queues 'shop' on --names='default,pdf'", 'queues on: the names once each, in their order');
    ok($aws->dataInputError(['_kind' => 'database', 'class' => 'db.t4g.micro']) === null && $aws->dataInputError(['_kind' => 'database', 'class' => 'cache.t4g.micro']) !== null
        && $aws->dataInputError(['_kind' => 'database', 'class' => "db.t4g.micro';id"]) !== null && $aws->dataInputError(['_kind' => 'cache', 'class' => 'cache.t4g.micro']) === null
        && $aws->dataInputError(['_kind' => 'cache', 'class' => 'db.t4g.micro']) !== null, 'class: db.* for RDS, cache.* for ElastiCache, nothing else');
    ok($aws->dataInputError(['_kind' => 'queues', 'names' => ['default', 'pdf-high_1']]) === null && $aws->dataInputError(['_kind' => 'queues', 'names' => ['Bad']]) !== null
        && $aws->dataInputError(['_kind' => 'queues', 'names' => [str_repeat('q', 37)]]) !== null && $aws->dataInputError(['_kind' => 'database', 'copy' => false, 'replace' => true]) !== null, 'queues: lower case, 36 at most; replace not with copy false');
    $old = new $W(new FakeCli, new FakeVersion('5.31.0'));
    ok(str_contains((string) $old->dataInputError(['_kind' => 'cache']), '5.32.0'), 'an older Cipi: refused, and says which');
    $cli->next = ['output' => '{"network":{"vpc":"vpc-1","subnets":{"a":"s1","b":"s2"},"cidrs":{},"sg":"sg-1"},"instances":[{"id":"cipi-x-db","kind":"database","shared":true,"apps":["shop"]}]}', 'exit_code' => 0, 'success' => true];
    $in = $aws->instances();
    ok(end($cli->ran) === 'aws instances --json' && $in['instances'][0]['apps'] === ['shop'], 'instances: cipi aws instances --json');
    $JT = CipiApi\Services\CipiJobTimeout::class;
    ok($JT::forCommand($aws->databaseOnCommand('shop', [])) === $JT::DEPLOY_SECONDS && $JT::forCommand($aws->cacheOnCommand('shop', ['dedicated' => true])) === $JT::DEPLOY_SECONDS
        && $JT::forCommand($aws->databaseOffCommand('shop')) === $JT::SECONDS && $JT::forCommand($aws->queuesOnCommand('shop', ['names' => ['default']])) === $JT::SECONDS
        && $JT::forCommand("aws database 'on' off --yes") === $JT::SECONDS, 'an instance created and a database copied: two hours; off and queues: ten minutes');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    $rOk = true;
    foreach ([
        "Route::get('/aws/instances', [AwsController::class, 'instances'])->middleware('ability:aws-view')",
        "Route::post('/apps/{name}/aws/database', [AwsController::class, 'databaseOn'])->middleware('ability:aws-manage')",
        "Route::delete('/apps/{name}/aws/database', [AwsController::class, 'databaseOff'])->middleware('ability:aws-manage')",
        "Route::post('/apps/{name}/aws/cache', [AwsController::class, 'cacheOn'])->middleware('ability:aws-manage')",
        "Route::delete('/apps/{name}/aws/cache', [AwsController::class, 'cacheOff'])->middleware('ability:aws-manage')",
        "Route::post('/apps/{name}/aws/queues', [AwsController::class, 'queuesOn'])->middleware('ability:aws-manage')",
        "Route::delete('/apps/{name}/aws/queues', [AwsController::class, 'queuesOff'])->middleware('ability:aws-manage')",
    ] as $r) { $rOk = $rOk && str_contains($routes, $r); }
    ok($rOk, 'routes: instances with aws-view; database, cache, queues on and off with aws-manage');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/AwsController.php');
    ok(str_contains($ctl, "'yes' => 'accepted'") === false && str_contains((string) file_get_contents($root . '/src/Services/CipiAwsService.php'), "'yes' => 'accepted'") && str_contains($ctl, "unset(\$validated['yes'])"), 'database off: yes required, not passed on to the job');
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    ok(str_contains($abil, "'aws-database-on' => 'aws-manage'") && str_contains($abil, "'aws-queues-off' => 'aws-manage'"), 'the new jobs are aws-manage\'s');
    $clis = (string) file_get_contents($root . '/src/Services/CipiCliService.php');
    ok(str_contains($clis, "'aws database '") && str_contains($clis, "'aws cache '") && str_contains($clis, "'aws queues '") && str_contains($clis, "'aws instances --json'") && ! str_contains($clis, "'aws instances destroy"), 'CLI allow-list: database, cache, queues, instances --json — no instances destroy');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $tDa = (string) file_get_contents($root . '/src/Mcp/Tools/AwsDataTool.php');
    preg_match('/protected array \$tools = \[(.*?)\];/s', $mcp, $tm);
    ok(str_contains($mcp, 'AwsDataTool::class') && str_contains($tDa, "tokenCan('aws-manage')") && ! str_contains($tDa, 'destroy') && str_contains($tDa, "set yes to true")
        && substr_count($tm[1] ?? '', '::class') < 220 && str_contains($mcp, 'public int $defaultPaginationLength = 220;'), 'MCP: AwsData (aws-manage), database off needs yes, no destroy; every tool on one page');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(isset($spec['paths']['/aws/instances']['get'], $spec['paths']['/apps/{name}/aws/database']['post'], $spec['paths']['/apps/{name}/aws/database']['delete'],
            $spec['paths']['/apps/{name}/aws/cache']['post'], $spec['paths']['/apps/{name}/aws/cache']['delete'], $spec['paths']['/apps/{name}/aws/queues']['post'], $spec['paths']['/apps/{name}/aws/queues']['delete'],
            $spec['components']['schemas']['AwsInstancesResponse'], $spec['components']['schemas']['AwsAppDatabase'])
        && $spec['components']['schemas']['AwsDatabaseOffRequest']['required'] === ['yes'] && isset($spec['components']['schemas']['AwsAppResponse']['properties']['data']['properties']['queues'])
        && version_compare($spec['info']['version'], '1.60.0', '>='), 'OpenAPI 1.60.0+: the paths, the schemas, yes required to go back');
    $refsOk = true;
    array_walk_recursive($spec, function ($v, $k) use (&$refsOk, $spec) {
        if ($k === '$ref' && str_starts_with($v, '#/')) { $n = $spec; foreach (explode('/', substr($v, 2)) as $seg) { if (! isset($n[$seg])) { $refsOk = false; return; } $n = $n[$seg]; } }
    });
    ok($refsOk, 'OpenAPI: every $ref resolves');

    echo "--- CrowdSec without its rescue listener (1.60.0, Cipi 5.32.0, issue #627)\n";
    $F = CipiApi\Services\CipiFirewallService::class;
    ok($F::crowdsecEnableCommand('203.0.113.9', false) === "crowdsec enable --no-rescue --allow='203.0.113.9'"
        && $F::crowdsecEnableCommand('203.0.113.9', false, true) === "crowdsec enable --no-rescue --console-access --allow='203.0.113.9'"
        && $F::crowdsecEnableCommand('', true) === 'crowdsec enable --rescue' && $F::crowdsecEnableCommand('', null, true) === 'crowdsec enable',
        'enable: --no-rescue (with --console-access when said), --rescue, or the server\'s choice; console access only with no rescue');
    $perm = new CipiApi\Services\CipiCliService;
    ok($perm->commandIsPermitted($F::crowdsecEnableCommand('203.0.113.9', false, true)) && $perm->commandIsPermitted('crowdsec rescue on')
        && $perm->commandIsPermitted('crowdsec rescue off') && $perm->commandIsPermitted('crowdsec rescue off --console-access')
        && ! $perm->commandIsPermitted('crowdsec rescue token') && ! $perm->commandIsPermitted('crowdsec rescue rotate'),
        'whitelisted: rescue on and off; never the token or its rotation');
    $cliR = new FakeCli; $fwR = new $F($cliR, new FakeVersion('5.32.0'), new CipiApi\Services\CipiIpWhitelistService(new FakeCli));
    $cliR->next = ['output' => "\e[32m✓\e[0m Rescue off: no listener, no port, no token", 'exit_code' => 0, 'success' => true];
    ok($fwR->crowdsecRescue(false, true) === 'Rescue off: no listener, no port, no token' && $fwR->crowdsecRescue(true) !== '' && $fwR->crowdsecRescue(false) !== ''
        && $cliR->ran === ['crowdsec rescue off --console-access', 'crowdsec rescue on', 'crowdsec rescue off'], 'rescue: on, off, off with the console named: ' . json_encode($cliR->ran));
    $cliR->next = ['output' => "\e[0;31m[ERROR]\e[0m No way back after a ban without the rescue: CrowdSec drops every packet from a banned address, the panel's too.\n  Any of these is one:", 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $fwR->crowdsecRescue(false)), 'InvalidArgumentException: No way back after a ban without the rescue'), "off with no way back: the CLI's refusal, a 422 with its words");
    $oldR = new $F(new FakeCli, new FakeVersion('5.31.0'), new CipiApi\Services\CipiIpWhitelistService(new FakeCli));
    ok(str_starts_with((string) thrown(fn () => $oldR->crowdsecRescue(false)), 'RuntimeException: CrowdSec without its rescue listener needs Cipi 5.32.0+'), 'an older core: refused before anything runs (it would start the listener all the same)');
    $stR = $F::normalizeStatus(['crowdsec' => ['installed' => true, 'rescue' => 'off', 'rescue_off' => true, 'rescue_console_access' => false,
        'recovery' => [['kind' => 'mesh', 'detail' => 'Tailscale: SSH from any device of the network'], ['kind' => 'other', 'detail' => 'x'], 'junk', ['kind' => 'allowlist']]]]);
    ok($stR['crowdsec']['rescue'] === 'off' && $stR['crowdsec']['rescue_off'] === true && $stR['crowdsec']['rescue_console_access'] === false
        && $stR['crowdsec']['recovery'] === [['kind' => 'mesh', 'detail' => 'Tailscale: SSH from any device of the network'], ['kind' => 'allowlist', 'detail' => '']],
        'status: rescue off, and the ways back typed (an unknown kind dropped)');
    $st0 = $F::normalizeStatus(['crowdsec' => ['installed' => true]]);
    ok($st0['crowdsec']['rescue_off'] === false && $st0['crowdsec']['recovery'] === [] && $st0['crowdsec']['rescue_console_access'] === false, '…an older core: false and none');
    $routesR = (string) file_get_contents($root . '/routes/api.php');
    $ctlR = (string) file_get_contents($root . '/src/Http/Controllers/FirewallController.php');
    ok(str_contains($routesR, "Route::post('/firewall/crowdsec/rescue', [FirewallController::class, 'crowdsecRescue'])->middleware('ability:firewall-manage');")
        && str_contains($ctlR, "'enabled' => 'required|boolean', 'console_access' => 'nullable|boolean'") && str_contains($ctlR, "'rescue' => 'nullable|boolean', 'console_access' => 'nullable|boolean'")
        && str_contains($ctlR, "console_access goes with rescue: false.") && str_contains($ctlR, '$this->firewall->requireRescueChoice();'),
        'routes and controller: POST /firewall/crowdsec/rescue (firewall-manage); enable takes rescue and console_access, checked; an older core refused for them');
    $specR = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $csProps = $specR['components']['schemas']['FirewallStatus']['properties']['crowdsec']['properties'] ?? [];
    ok(isset($specR['paths']['/firewall/crowdsec/rescue']['post'], $specR['paths']['/firewall/crowdsec/enable']['post']['requestBody']['content']['application/json']['schema']['properties']['rescue'], $csProps['rescue_off'], $csProps['recovery'], $csProps['rescue_console_access'])
        && $specR['paths']['/firewall/crowdsec/rescue']['post']['requestBody']['content']['application/json']['schema']['required'] === ['enabled'],
        'OpenAPI: the rescue route, enable\'s body, the new fields of the status');

    echo "--- certificate authorities of a private network (1.61.0, Cipi 5.33.0)\n";
    require_once $src . 'CipiSslCaService.php';
    $CA = CipiApi\Services\CipiSslCaService::class;
    $pemCa = "-----BEGIN CERTIFICATE-----\nMIIBszCCAVmgAwIBAgIUQ0FDQQ==\n-----END CERTIFICATE-----\n";
    ok($CA::pemError($pemCa) === null, 'one CA certificate: fine');
    ok(str_contains((string) $CA::pemError($pemCa . $pemCa), '2 certificates: one CA per name'), 'two certificates: refused, said why');
    ok(str_contains((string) $CA::pemError($pemCa . "-----BEGIN PRIVATE KEY-----\nx\n-----END PRIVATE KEY-----\n"), 'holds a private key'), 'a private key with it: refused before the CLI runs');
    ok(str_contains((string) $CA::pemError('hello'), 'not a PEM certificate'), 'not PEM: refused');
    $cliC = new FakeCli; $caS = new $CA($cliC, new FakeVersion('5.33.0'));
    $cliC->next = ['output' => '{"name":"acme-root-ca-2026","added":true,"subject":"CN=Acme Root CA 2026","issuer":"CN=Acme Root CA 2026","expires":"2036-12-12","sha256":"3A:1F","ca":true,"self_signed":true}', 'exit_code' => 0, 'success' => true];
    $added = $caS->trustAdd($pemCa . "\r\n", 'acme-root-ca-2026');
    ok($added['name'] === 'acme-root-ca-2026' && $added['added'] === true && $added['ca'] === true
        && $cliC->ran === ["ssl trust add --pem-stdin --json --name='acme-root-ca-2026'"] && $cliC->texts === [rtrim($pemCa) . "\n"],
        'trustAdd: --pem-stdin, the name quoted, the certificate on standard input (CRLF made LF), never on the command line');
    ok(str_contains((string) thrown(fn () => $caS->trustAdd($pemCa, 'Bad Name')), "Invalid name 'Bad Name'"), 'a name that is not one: refused here');
    $cliC->next = ['output' => "\e[0;31m[ERROR]\e[0m That is a server's certificate, not a CA's: CN=app.internal, issued by CN=Acme\n  Trust the CA that issued it.", 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $caS->trustAdd($pemCa)), "CipiApi\Services\CustomCertRefusedException: That is a server's certificate, not a CA's"), "the CLI's refusal, in its words (a 422)");
    ok(str_contains((string) thrown(fn () => (new $CA(new FakeCli, new FakeVersion('5.32.2')))->trustList()), '5.33.0'), 'an older core: refused before anything runs');
    $cliC->ran = []; $cliC->next = ['output' => '{"authorities":[{"name":"lab","subject":"CN=Lab CA","issuer":"CN=Lab CA","expires":"2027-12-15","sha256":"AA:BB","ca":true,"self_signed":true},"junk"],"bundle":"/etc/ssl/certs/ca-certificates.crt"}', 'exit_code' => 0, 'success' => true];
    $list = $caS->trustList();
    ok(count($list) === 1 && $list[0]['name'] === 'lab' && $list[0]['expires'] === '2027-12-15' && $cliC->ran === ['ssl trust list --json'], 'trustList: the authorities, junk dropped');
    ok(str_starts_with((string) thrown(fn () => $caS->trustRemove('nothere')), 'OutOfBoundsException'), 'trustRemove of an unknown name: a 404');
    ok($CA::acmeError('http://ca/directory', null, null) !== null && $CA::acmeError('https://ca.internal:9000/acme/acme/directory', 'kid', null) !== null
        && $CA::acmeError('https://ca.internal:9000/acme/acme/directory', null, null) === null && $CA::acmeError('https://ca.internal/d; rm -rf /', null, null) !== null
        && $CA::acmeError('https://ca.internal/directory', 'kid-1', 'c2VjcmV0LWhtYWMta2V5LTEyMzQ1Njc4') === null, 'acmeError: https only, a URL and nothing else, EAB both or neither');
    $cliC->ran = []; $cliC->next = ['output' => "\e[32m✓\e[0m set\n{\"ca\":\"custom\",\"server\":\"https://ca.internal:9000/acme/acme/directory\",\"eab\":true,\"eab_kid\":\"kid-1\",\"reachable\":true,\"certificates\":[]}", 'exit_code' => 0, 'success' => true];
    $acme = $caS->acmeSet('https://ca.internal:9000/acme/acme/directory', 'kid-1', 'c2VjcmV0LWhtYWMta2V5LTEyMzQ1Njc4');
    ok($acme['ca'] === 'custom' && $acme['eab_kid'] === 'kid-1' && ! array_key_exists('eab_hmac', $acme)
        && $cliC->ran === ["ssl acme set --json --server='https://ca.internal:9000/acme/acme/directory' --eab-kid='kid-1' --eab-hmac='c2VjcmV0LWhtYWMta2V5LTEyMzQ1Njc4'"],
        'acmeSet: the values quoted; the answer read past a line before the JSON; never the HMAC key');
    ok($CA::acme([])['ca'] === 'letsencrypt' && $CA::acme([])['server'] === null && $CA::acme([])['reachable'] === null, "acme(): Let's Encrypt when no server");
    $perm2 = new CipiApi\Services\CipiCliService;
    ok($perm2->commandIsPermitted('ssl trust list --json') && $perm2->commandIsPermitted("ssl trust add --pem-stdin --json --name='x'") && $perm2->commandIsPermitted("ssl trust remove 'x' --json")
        && $perm2->commandIsPermitted('ssl acme show --json') && $perm2->commandIsPermitted('ssl acme remove --json'), 'whitelisted: ssl trust, ssl acme');
    $routesC = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routesC, "Route::post('/ssl/trust', [SslCaController::class, 'trustAdd'])->middleware('ability:ssl-manage');")
        && str_contains($routesC, "Route::put('/ssl/acme', [SslCaController::class, 'acmeSet'])->middleware('ability:ssl-manage');")
        && str_contains($routesC, "Route::delete('/ssl/trust/{name}', [SslCaController::class, 'trustRemove'])->middleware('ability:ssl-manage');"), 'routes: /ssl/trust and /ssl/acme, ssl-manage');
    $mcpC = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    ok(str_contains($mcpC, 'SslCaShowTool::class') && str_contains((string) file_get_contents($root . '/src/Mcp/Tools/SslCaShowTool.php'), '#[IsReadOnly]'), 'MCP: SslCaShow, read-only');
    $specC = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    ok(isset($specC['paths']['/ssl/trust']['get'], $specC['paths']['/ssl/trust']['post'], $specC['paths']['/ssl/trust/{name}']['delete'], $specC['paths']['/ssl/acme']['put'], $specC['components']['schemas']['SslAcme']['properties']['eab_kid'])
        && ! isset($specC['components']['schemas']['SslAcme']['properties']['eab_hmac']) && version_compare($specC['info']['version'], '1.61.0', '>='), 'OpenAPI 1.61.0: the paths and schemas; the HMAC key only in the request');

    echo "--- the deploy key of an app, Deployer's verbosity, a database server uninstalled (1.62.0, Cipi 5.34.0)\n";
    foreach (['CipiDeployVerbosity', 'DeployKeyRefusedException', 'CipiDeployKeyService', 'DbUninstallRefusedException', 'CipiDatabaseEnginesCliService', 'CipiDbUninstallService', 'CipiSslCaService', 'CipiJobTimeout'] as $c) {
        require_once $src . $c . '.php';
    }
    require_once $root . '/src/Exceptions/MysqlDatabaseListingUnavailableException.php';
    $DK = CipiApi\Services\CipiDeployKeyService::class;
    $v534 = new FakeVersion('5.34.0'); $shopOnly = new FakeLogValidator;
    $keyJson = '{"app":"shop","public_key":"ssh-ed25519 AAAAC3Nza shop@cipi","type":"ed25519","fingerprint":"SHA256:abc","repository":"git@github.com:acme/shop.git","branch":"main","public_repository":false,"needed":true,"provider":"github","provider_label":"GitHub","token":true,"registered":true,"key_id":"100","title":"cipi:shop","where":["GitHub: repository → Settings → Deploy keys → Add deploy key"]}';
    $kc = new FakeCli; $kc->next = ['output' => $keyJson, 'exit_code' => 0, 'success' => true];
    $dk = new $DK($kc, $shopOnly, $v534);
    $k = $dk->show('shop');
    ok($kc->ran === ["app deploy-key 'shop' --json"] && $k['public_key'] === 'ssh-ed25519 AAAAC3Nza shop@cipi' && $k['fingerprint'] === 'SHA256:abc' && $k['registered'] === true && $k['token'] === true
        && $k['key_id'] === '100' && $k['needed'] === true && count($k['where']) === 1 && $k['title'] === 'cipi:shop', 'deploy key: read with --json, every field');
    $kc->next = ['output' => '{"app":"shop","public_key":null,"type":null,"fingerprint":null,"repository":null,"branch":null,"public_repository":false,"needed":false,"provider":null,"provider_label":null,"token":false,"registered":false,"key_id":null,"title":"cipi:shop","where":[]}', 'exit_code' => 0, 'success' => true];
    $k = $dk->show('shop');
    ok($k['public_key'] === null && $k['repository'] === null && $k['needed'] === false && $k['where'] === [] && $k['key_id'] === null, 'deploy key: an app without a repository — nulls, nothing to add');
    ok($k['reads_with'] === null, 'deploy key: a core that does not say what reads the repository');
    $kc->next = ['output' => '{"app":"shop","public_key":"ssh-ed25519 AAAAC3Nza shop@cipi","type":"ed25519","fingerprint":"SHA256:abc","repository":"https://hub.example.com/git/acme/shop.git","branch":"main","public_repository":false,"needed":false,"reads_with":"token","provider":"hub","provider_label":"Hub","token":true,"registered":false,"key_id":null,"title":"cipi:shop","where":[]}', 'exit_code' => 0, 'success' => true];
    $k = $dk->show('shop');
    ok($k['reads_with'] === 'token' && $k['needed'] === false && $k['provider_label'] === 'Hub' && $DK::message($k) === 'New deploy key in place. The repository needs none.', 'deploy key: a repository on Hub is read with a token — the key goes nowhere');
    ok(str_starts_with((string) thrown(fn () => $dk->show('nothere')), 'OutOfBoundsException'), 'deploy key of an unknown app: a 404');
    $oldK = new FakeCli;
    ok(str_contains((string) thrown(fn () => (new $DK($oldK, $shopOnly, new FakeVersion('5.33.0')))->show('shop')), 'needs Cipi 5.34.0+')
        && str_contains((string) thrown(fn () => (new $DK($oldK, $shopOnly, new FakeVersion('5.33.0')))->regenerate('shop')), 'needs Cipi 5.34.0+') && $oldK->ran === [], 'deploy key on an older core: refused before anything runs (a 503)');
    // The steps are on standard error and the answer on standard output: a synchronous call reads both, the JSON last.
    $regen = "\e[36m→\e[0m New deploy key...\n\e[36m→\e[0m GitHub: the new key on the repository...\n\e[32m✓\e[0m New key in place\n\n"
        . json_encode(json_decode($keyJson, true) + ['regenerated' => true, 'manual' => false, 'forge_error' => null, 'previous_fingerprint' => 'SHA256:old', 'previous_removed' => true, 'repository_access' => 'ok', 'repository_error' => null], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $kc->ran = []; $kc->next = ['output' => $regen, 'exit_code' => 0, 'success' => true];
    $r = $dk->regenerate('shop');
    ok($kc->ran === ["app deploy-key 'shop' --regenerate --yes --json"] && $r['regenerated'] === true && $r['manual'] === false && $r['previous_fingerprint'] === 'SHA256:old' && $r['previous_removed'] === true
        && $r['repository_access'] === 'ok' && $r['forge_error'] === null && $r['registered'] === true && $r['public_key'] === 'ssh-ed25519 AAAAC3Nza shop@cipi',
        'regenerate: --yes always (the CLI never asks from here), the answer read past the steps');
    ok(str_contains($DK::message($r), 'added to the repository on GitHub') && str_contains($DK::message($r), 'old one was removed'), 'regenerate: the message says the provider has it');
    $refusal = "\e[36m→\e[0m New deploy key...\n\e[36m→\e[0m GitHub: the new key on the repository...\n\e[0;31m[ERROR]\e[0m GitHub did not take the new key: GitHub deploy key failed (HTTP 404): 'acme/shop' is not visible to the saved token\n\e[32m[INFO]\e[0m Nothing changed: 'shop' still reads the repository with its key (SHA256:abc)\n[INFO] Check the token (cipi git github-token <token>), then: cipi app deploy-key shop --regenerate\n[INFO] Or without GitHub — the new key made here, added to the repository by hand: cipi app deploy-key shop --regenerate --manual";
    $kc->next = ['output' => $refusal, 'exit_code' => 1, 'success' => false];
    $refused = null; try { $dk->regenerate('shop'); } catch (CipiApi\Services\DeployKeyRefusedException $e) { $refused = $e; }
    ok($refused !== null && $refused->forgeRefused === true && str_starts_with($refused->getMessage(), 'GitHub did not take the new key: GitHub deploy key failed (HTTP 404)') && ! str_contains($refused->getMessage(), "\e[") && ! str_contains($refused->getMessage(), '[INFO]'),
        'the Git provider refuses the key: a 422 with forge_refused, the error line alone, no colours');
    $kc->ran = []; $manualJson = json_decode($keyJson, true); $manualJson['registered'] = false; $manualJson['key_id'] = null;
    $kc->next = ['output' => "[WARN] --manual: GitHub is not asked\n" . json_encode($manualJson + ['regenerated' => true, 'manual' => true, 'forge_error' => null, 'previous_fingerprint' => 'SHA256:old', 'previous_removed' => false, 'repository_access' => null, 'repository_error' => null], JSON_PRETTY_PRINT), 'exit_code' => 0, 'success' => true];
    $r = $dk->regenerate('shop', true);
    ok($kc->ran === ["app deploy-key 'shop' --regenerate --yes --json --manual"] && $r['manual'] === true && $r['registered'] === false && $r['repository_access'] === null && $r['key_id'] === null
        && str_contains($DK::message($r), 'Add it to the repository'), 'manual: the way past the refusal — the provider is not asked, the key is the person\'s to add');
    $kc->next = ['output' => "[ERROR] A deploy of 'shop' is running, with the key in use — wait for it: cipi deploy shop --status", 'exit_code' => 1, 'success' => false];
    $refused = null; try { $dk->regenerate('shop'); } catch (CipiApi\Services\DeployKeyRefusedException $e) { $refused = $e; }
    ok($refused !== null && $refused->forgeRefused === false && str_contains($refused->getMessage(), 'A deploy of'), 'another refusal (a deploy is running): a 422 without forge_refused');
    ok($DK::lastError("[ERROR] one\n[INFO] x\n[ERROR] two\n  hint") === 'two' && $DK::lastError("plain words") === 'plain words' && $DK::lastError('') === null, 'lastError: the last [ERROR] line, without its prefix');
    $ctlK = (string) file_get_contents($root . '/src/Http/Controllers/DeployKeyController.php');
    ok(str_contains($ctlK, "'forge_refused' => \$e->forgeRefused,") && str_contains($ctlK, "'hint' => \$e->forgeRefused ? 'manual' : null,") && str_contains($ctlK, "\$request->validate(['manual' => 'nullable|boolean'])")
        && (bool) preg_match('/catch \(DeployKeyRefusedException \$e\).*?\], 422\);/s', $ctlK), 'controller: manual is a boolean; a refusal is a 422 with forge_refused and hint');

    $DV = CipiApi\Services\CipiDeployVerbosity::class;
    ok($DV::level(null) === 0 && $DV::level(0) === 0 && $DV::level(3) === 3 && $DV::level('2') === 2 && $DV::level(4) === null && $DV::level(-1) === null && $DV::level('-vvv') === null
        && $DV::level('3; rm -rf /') === null && $DV::level(true) === null && $DV::level(1.5) === null && $DV::level(['3']) === null, 'verbose: 0 to 3 and nothing else');
    ok($DV::flag(0) === '' && $DV::flag(1) === ' -v' && $DV::flag(2) === ' -vv' && $DV::flag(3) === ' -vvv' && $DV::flag(9) === '', 'verbose: the flag is one of three, written here');
    $JT = CipiApi\Services\CipiJobTimeout::class;
    ok($JT::forCommand("deploy 'shop' -vvv") === $JT::DEPLOY_SECONDS && $JT::forCommand("deploy 'shop' -v") === $JT::DEPLOY_SECONDS && $JT::forCommand("deploy 'shop'") === $JT::DEPLOY_SECONDS
        && $JT::forCommand("deploy 'shop' --rollback -vv") === $JT::SECONDS && $JT::forCommand("deploy 'shop' --unlock") === $JT::SECONDS && $JT::forCommand("deploy 'shop' -vvvv") === $JT::SECONDS,
        'a verbose deploy has its two hours all the same; a rollback stays quick');
    ok(str_contains($JT::stoppedOutput('', "deploy 'shop' -vvv", 7200), '`cipi deploy shop --status`'), 'a verbose deploy that is stopped: the note names the app, not the flag');
    $ctlD = (string) file_get_contents($root . '/src/Http/Controllers/DeployController.php');
    ok(str_contains($ctlD, "\$command = 'deploy ' . escapeshellarg(\$name) . CipiDeployVerbosity::flag(\$verbose);") && str_contains($ctlD, "\$command = 'deploy ' . escapeshellarg(\$name) . ' --rollback' . CipiDeployVerbosity::flag(\$verbose);")
        && str_contains($ctlD, 'CipiDeployVerbosity::level($request->input(\'verbose\'))') && str_contains($ctlD, '$this->version->require(CipiDeployVerbosity::MIN_CIPI, CipiDeployVerbosity::FEATURE);'),
        'controller: deploy and rollback take verbose; refused (422) when it is not a level, and on an older core (503) above 0');
    foreach (['AppDeployTool', 'AppDeployRollbackTool'] as $t) {
        $toolSrc = (string) file_get_contents($root . "/src/Mcp/Tools/{$t}.php");
        ok(str_contains($toolSrc, 'CipiDeployVerbosity::flag($verbose)') && str_contains($toolSrc, "'verbose' => \$schema->integer()"), "MCP {$t}: verbose");
    }

    $US = CipiApi\Services\CipiDbUninstallService::class;
    $enginesJson = fn (string $server, bool $pg = false, bool $my = true) => ['output' => json_encode(['default' => 'mariadb', 'local' => $my || $pg, 'engines' => [
        ['engine' => 'mariadb', 'status' => $my ? 'installed' : 'not_installed', 'port' => 3306, 'default' => true, 'server' => $server, 'label' => $server === 'mysql' ? 'MySQL' : 'MariaDB'],
        ['engine' => 'pgsql', 'status' => $pg ? 'installed' : 'not_installed', 'port' => 5432, 'default' => false, 'server' => 'pgsql', 'label' => 'PostgreSQL'],
    ]]), 'exit_code' => 0, 'success' => true];
    $planJson = fn (array $over = []) => ['output' => json_encode($over + ['engine' => 'mariadb', 'server' => 'mariadb', 'label' => 'MariaDB', 'default' => true, 'answers' => true, 'databases' => ['shop', 'wpdb'], 'registry' => ['shop'],
        'apps' => [['app' => 'shop', 'database' => 'local'], ['app' => 'ext', 'database' => 'prod.abc.rds.amazonaws.com'], ['app' => 'lite', 'database' => 'sqlite']], 'apps_local' => ['shop'], 'apps_elsewhere' => ['ext', 'lite'],
        'switch' => ['to' => 'mysql', 'label' => 'MySQL', 'possible' => false], 'remove' => ['needs_force' => true, 'default_after' => null, 'engines_after' => []]], JSON_PRETTY_PRINT), 'exit_code' => 0, 'success' => true];
    $un = function (array $answers, string $version = '5.34.0') use ($scripted, $parser, $US) {
        $c = clone $scripted; $c->ran = []; $c->answers = $answers; $ver = new FakeVersion($version);

        return [new $US($c, new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser, $ver), $ver), $c];
    };
    [$u, $c] = $un([$enginesJson('mariadb')]);
    $en = (new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser, new FakeVersion('5.34.0')))->list();
    ok($en['local'] === true && $en['default'] === 'mariadb' && count($en['engines']) === 2, 'engines: local passed through');
    [$u, $c] = $un([['output' => '{"default":"mariadb","local":false,"engines":[{"engine":"mariadb","status":"not_installed","port":3306,"default":true,"server":"mariadb","label":"MariaDB"}]}', 'exit_code' => 0, 'success' => true]]);
    $en = (new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser, new FakeVersion('5.34.0')))->list();
    ok($en['local'] === false && $en['default'] === 'mariadb', 'engines: local false — no database server on this machine');
    [$u, $c] = $un([['output' => '{"default":"mariadb","engines":[{"engine":"mariadb","status":"installed","port":3306,"default":true,"server":"mariadb","label":"MariaDB"}]}', 'exit_code' => 0, 'success' => true]]);
    $en = (new CipiApi\Services\CipiDatabaseEnginesCliService($c, $parser, new FakeVersion('5.33.0')))->list();
    ok($en['local'] === true, 'engines: a core that does not say local — whether an engine is installed');

    [$u, $c] = $un([$enginesJson('mariadb'), $planJson()]);
    $plan = $u->plan('mariadb');
    ok($c->ran === ['db engines --json', "db uninstall 'mariadb' --plan --json"] && $plan['databases'] === ['shop', 'wpdb'] && $plan['apps_local'] === ['shop'] && $plan['apps'][1] === ['app' => 'ext', 'database' => 'prod.abc.rds.amazonaws.com']
        && $plan['switch'] === ['to' => 'mysql', 'label' => 'MySQL', 'possible' => false] && $plan['remove'] === ['needs_force' => true, 'default_after' => null, 'engines_after' => []] && $plan['answers'] === true,
        'uninstall plan: read with --plan --json, nothing changes');
    [$u, $c] = $un([$enginesJson('mysql'), $planJson(['server' => 'mysql', 'label' => 'MySQL'])]);
    $u->plan('mariadb');
    ok($c->ran[1] === "db uninstall 'mysql' --plan --json", 'the engine id mariadb means the server that runs on port 3306: mysql is sent where MySQL runs');
    [$u, $c] = $un([$enginesJson('mariadb')]);
    ok(str_contains((string) thrown(fn () => $u->plan('mysql')), 'DbUninstallRefusedException: Port 3306 runs MariaDB, not MySQL') && count($c->ran) === 1, 'mysql where MariaDB runs: refused here (a 422)');
    [$u, $c] = $un([$enginesJson('mariadb')]);
    ok(str_contains((string) thrown(fn () => $u->plan('pgsql')), 'DbUninstallRefusedException: PostgreSQL is not installed') && count($c->ran) === 1, 'an engine that is not installed: refused here');
    [$u, $c] = $un([]);
    ok(str_starts_with((string) thrown(fn () => $u->plan('oracle; id')), 'InvalidArgumentException') && $c->ran === [], 'a name that is not mariadb, mysql or pgsql: refused before anything runs');
    [$u, $c] = $un([], '5.33.0');
    ok(str_contains((string) thrown(fn () => $u->plan('mariadb')), 'needs Cipi 5.34.0+') && str_contains((string) thrown(fn () => $u->prepare('mariadb', 'remove')), 'needs Cipi 5.34.0+') && $c->ran === [], 'uninstall on an older core: refused before anything runs (a 503)');
    [$u, $c] = $un([$enginesJson('mariadb', true), $planJson(['engine' => 'pgsql', 'server' => 'pgsql', 'label' => 'PostgreSQL', 'default' => false, 'switch' => null, 'apps' => [], 'apps_local' => [], 'remove' => ['needs_force' => false, 'default_after' => 'mariadb', 'engines_after' => ['mariadb']]])]);
    $ready = $u->prepare('pgsql', 'remove');
    ok($ready['command'] === "db uninstall 'pgsql' --remove --yes --json" && $ready['name'] === 'pgsql' && $ready['plan']['switch'] === null && $ready['plan']['remove']['default_after'] === 'mariadb', 'remove: --yes always, the plan with it');
    [$u, $c] = $un([$enginesJson('mariadb'), $planJson()]);
    ok(str_contains((string) thrown(fn () => $u->prepare('mariadb', 'remove')), 'Apps still read their database on this server: shop'), 'remove while an app still reads the server, without force: refused before a job is queued');
    [$u, $c] = $un([$enginesJson('mariadb'), $planJson()]);
    ok($u->prepare('mariadb', 'remove', true, true)['command'] === "db uninstall 'mariadb' --remove --yes --force --no-dump --json", 'remove with force and no_dump');
    [$u, $c] = $un([$enginesJson('mariadb'), $planJson(['answers' => false, 'apps_local' => [], 'remove' => ['needs_force' => false, 'default_after' => null, 'engines_after' => []]])]);
    ok(str_contains((string) thrown(fn () => $u->prepare('mariadb', 'remove')), 'does not answer'), 'a server that does not answer: a removal needs no_dump');
    [$u, $c] = $un([$enginesJson('mariadb'), $planJson()]);
    ok(str_contains((string) thrown(fn () => $u->prepare('mariadb', 'switch')), 'cannot be replaced with MySQL: that runs only on a server with no databases on port 3306'), 'switch with databases on port 3306: refused, said why');
    [$u, $c] = $un([$enginesJson('mariadb'), $planJson(['databases' => [], 'registry' => [], 'apps' => [], 'apps_local' => [], 'apps_elsewhere' => [], 'switch' => ['to' => 'mysql', 'label' => 'MySQL', 'possible' => true]])]);
    ok($u->prepare('mariadb', 'switch')['command'] === "db uninstall 'mariadb' --switch --yes --json", 'switch on an empty server');
    [$u, $c] = $un([]);
    ok(str_contains((string) thrown(fn () => $u->prepare('mariadb', 'switch', true)), 'force and no_dump go with action: remove') && str_contains((string) thrown(fn () => $u->prepare('mariadb', 'destroy')), "Invalid action 'destroy'") && $c->ran === [], 'force with switch, an unknown action: refused');
    [$u, $c] = $un([$enginesJson('mariadb'), ['output' => "\e[0;31m[ERROR]\e[0m MariaDB is not installed", 'exit_code' => 1, 'success' => false]]);
    ok(str_contains((string) thrown(fn () => $u->plan('mariadb')), 'DbUninstallRefusedException: MariaDB is not installed'), "the CLI's refusal of a plan, in its words");

    $removed = "→ Dumping 1 database(s)...\n✓ MariaDB removed — the command-line client stays\n[INFO] The last dumps: /var/backups/cipi-db-uninstall/mariadb-20261217120000\n"
        . json_encode(['engine' => 'mariadb', 'action' => 'removed', 'server' => 'mariadb', 'installed' => false, 'databases' => ['shop'], 'dumps' => '/var/backups/cipi-db-uninstall/mariadb-20261217120000', 'data_kept' => '/var/lib/mysql.mariadb-removed-20261217120000', 'apps_local' => [], 'apps_elsewhere' => ['ext'], 'default' => null, 'engines' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    $res = $parser->parse('db-uninstall', $removed, true);
    ok($res['action'] === 'removed' && $res['installed'] === false && $res['databases'] === ['shop'] && $res['dumps'] === '/var/backups/cipi-db-uninstall/mariadb-20261217120000' && $res['data_kept'] === '/var/lib/mysql.mariadb-removed-20261217120000'
        && $res['apps_elsewhere'] === ['ext'] && $res['default'] === null && $res['engines'] === [], 'job result db-uninstall: the JSON after the steps (a job keeps standard error and standard output)');
    $res = $parser->parse('db-uninstall', "→ Switching...\n" . '{"engine":"mariadb","action":"switched","from":"mariadb","server":"mysql","installed":true}', true);
    ok($res === ['engine' => 'mariadb', 'action' => 'switched', 'server' => 'mysql', 'installed' => true, 'from' => 'mariadb'], 'job result db-uninstall: switched');
    $res = $parser->parse('db-uninstall', "\e[0;31m[ERROR]\e[0m Apps still read their database on this server: shop\n  Point them elsewhere first", false);
    ok($res === ['error' => 'Apps still read their database on this server: shop'], 'job result db-uninstall: a refusal is its error');
    ok($JT::forCommand("db uninstall 'mariadb' --remove --yes --json") === $JT::DEPLOY_SECONDS && $JT::forCommand("db uninstall 'mariadb' --switch --yes --json") === $JT::SECONDS, 'a removal dumps every database first: two hours; a switch ten minutes');

    $perm3 = new CipiApi\Services\CipiCliService;
    ok($perm3->commandIsPermitted("app deploy-key 'shop' --json") && $perm3->commandIsPermitted($DK::regenerateCommand('shop', true)) && $perm3->commandIsPermitted("deploy 'shop' -vvv") && $perm3->commandIsPermitted("deploy 'shop' --rollback -v")
        && $perm3->commandIsPermitted("db uninstall 'mysql' --plan --json") && $perm3->commandIsPermitted($US::command('pgsql', 'remove', true, true)) && ! $perm3->commandIsPermitted('db default pgsql') && ! $perm3->commandIsPermitted('db switch mysql'),
        'whitelisted: app deploy-key, db uninstall; deploy -v under deploy');
    $sudoers = dirname($root) . '/cipi/lib/cipi-api-sudoers.sh';
    if (is_file($sudoers)) {
        $su = (string) file_get_contents($sudoers);
        ok(str_contains($su, '/usr/local/bin/cipi app deploy-key *') && str_contains($su, '/usr/local/bin/cipi db uninstall *') && str_contains($su, '/usr/local/bin/cipi deploy *') && str_contains($su, '/usr/local/bin/cipi db engines --json'), "the core's sudoers allow each of them");
    }
    ok(CipiApi\Services\CipiJobAbilities::forType('db-uninstall') === 'dbs-manage', 'job type db-uninstall: dbs-manage');
    $routesK = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routesK, "Route::get('/apps/{name}/deploy-key', [DeployKeyController::class, 'show'])->middleware('ability:apps-view,deploy-manage');")
        && str_contains($routesK, "Route::post('/apps/{name}/deploy-key/regenerate', [DeployKeyController::class, 'regenerate'])->middleware('ability:deploy-manage');")
        && str_contains($routesK, "Route::get('/dbs/engines/{engine}/uninstall', [DbController::class, 'uninstallPlan'])->middleware('ability:dbs-manage');")
        && str_contains($routesK, "Route::post('/dbs/engines/{engine}/uninstall', [DbController::class, 'uninstallEngine'])->middleware('ability:dbs-manage');"), 'routes: the deploy key, the uninstall plan and job');
    $ctlU = (string) file_get_contents($root . '/src/Http/Controllers/DbController.php');
    ok(str_contains($ctlU, "'action' => 'required|string|in:remove,switch',") && str_contains($ctlU, "'force' => 'nullable|boolean',") && str_contains($ctlU, "'no_dump' => 'nullable|boolean',")
        && str_contains($ctlU, "\$this->jobs->dispatch('db-uninstall', \$ready['command'], \$params);"), 'controller: action required, force and no_dump booleans, the job db-uninstall');
    $mcpK = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $toolsK = 0; foreach (['AppDeployKeyShowTool' => true, 'AppDeployKeyRegenerateTool' => false, 'DbUninstallPlanTool' => true, 'DbUninstallTool' => false] as $t => $readOnly) {
        $toolSrc = (string) file_get_contents($root . "/src/Mcp/Tools/{$t}.php");
        if (str_contains($mcpK, "        {$t}::class,") && str_contains($mcpK, "use CipiApi\\Mcp\\Tools\\{$t};") && str_contains($toolSrc, '#[IsReadOnly]') === $readOnly) { $toolsK++; }
    }
    ok($toolsK === 4 && substr_count($mcpK, 'Tool::class,') <= 220, 'MCP: AppDeployKeyShow and DbUninstallPlan read-only, AppDeployKeyRegenerate and DbUninstall not; all on one page');
    $specK = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $scK = $specK['components']['schemas'] ?? [];
    ok(is_array($specK) && version_compare($specK['info']['version'], '1.62.0', '>=') && isset($specK['paths']['/apps/{name}/deploy-key']['get'], $specK['paths']['/apps/{name}/deploy-key/regenerate']['post'], $specK['paths']['/dbs/engines/{engine}/uninstall']['get'], $specK['paths']['/dbs/engines/{engine}/uninstall']['post'],
        $scK['DeployKey']['properties']['where'], $scK['DeployKeyRegenerateError']['properties']['forge_refused'], $scK['DbUninstallPlan']['properties']['remove'], $scK['DbUninstallRequest']['properties']['no_dump'], $scK['JobResultDbUninstall']['properties']['data_kept'],
        $scK['DbEnginesResponse']['properties']['data']['properties']['local'], $scK['DeployVerboseRequest']['properties']['verbose'], $specK['paths']['/apps/{name}/deploy']['post']['requestBody'], $specK['paths']['/apps/{name}/deploy/rollback']['post']['requestBody'])
        && $scK['DbUninstallRequest']['required'] === ['action'] && ! isset($scK['DeployKey']['properties']['private_key']), 'OpenAPI 1.62.0: the paths and schemas');
    $clK = (string) file_get_contents($root . '/CHANGELOG.md'); $rdK = (string) file_get_contents($root . '/README.md');
    ok(str_contains($clK, '## [1.62.0] - 2026-12-17') && str_contains($clK, 'For Cipi 5.34.0') && str_contains($rdK, '/api/apps/{name}/deploy-key/regenerate') && str_contains($rdK, '/api/dbs/engines/{engine}/uninstall') && str_contains($rdK, '`AppDeployKeyShow`') && str_contains($rdK, '`DbUninstall`'), 'CHANGELOG and README say it');

    echo "--- The PHP settings, and an app's own cookies in the page cache (1.63.0, Cipi 6.0.0)\n";
    $prevApps535 = $GLOBALS['CFG']['cipi.apps_json'] ?? null;
    $apps = $GLOBALS['T'] . '/apps-5350.json';
    file_put_contents($apps, json_encode(['shop' => ['php' => '8.5'], 'spa' => ['php' => '8.5', 'runtime' => 'node']]));
    $GLOBALS['CFG']['cipi.apps_json'] = $apps;
    $I = CipiApi\Services\CipiPhpIniService::class;
    $cli = new FakeCli;
    $ini = new $I($cli, new CipiApi\Services\CipiValidationService(new FakeVersion('6.0.0')), new FakeVersion('6.0.0'));
    $list = '{"scope":"server","app":null,"php":"8.5","versions":["8.4","8.5"],"fpm":true,"settings":[{"key":"memory_limit","type":"size","description":"Memory a single request may allocate","value":"256M","source":"server","set":true},{"key":"upload_max_filesize","type":"size","description":"Largest accepted uploaded file","value":"2M","source":"default","set":false}]}';
    $cli->next = ['output' => "[sudo] ok\n{$list}", 'exit_code' => 0, 'success' => true];
    $st = $ini->show();
    ok(end($cli->ran) === 'ini list --json' && $st['scope'] === 'server' && $st['versions'] === ['8.4', '8.5'] && $st['settings'][0]['key'] === 'memory_limit' && $st['settings'][0]['set'] === true, 'the server: cipi ini list --json, a line around the JSON ignored');
    $cli->next = ['output' => str_replace(['"scope":"server","app":null', '"set":true}'], ['"scope":"app","app":"shop"', '"set":false,"server_value":"256M"}'], $list), 'exit_code' => 0, 'success' => true];
    $st = $ini->show('shop');
    ok(end($cli->ran) === "ini list --app='shop' --json" && $st['scope'] === 'app' && $st['app'] === 'shop' && $st['settings'][0]['server_value'] === '256M', "an app: cipi ini list --app=<app> --json, with the server's value it follows");
    $cli->next = ['output' => '{"settable":[{"key":"memory_limit","type":"size","description":"Memory"}],"denied":[{"key":"open_basedir","reason":"Cipi sets this per app"}]}', 'exit_code' => 0, 'success' => true];
    $k = $ini->keys();
    ok(end($cli->ran) === 'ini keys --json' && $k['settable'][0]['key'] === 'memory_limit' && $k['denied'][0]['key'] === 'open_basedir', 'keys: cipi ini keys --json — what can be set, and what cannot with why');
    $cli->next = ['output' => "[ERROR] No PHP installation found under /etc/php", 'exit_code' => 1, 'success' => false];
    ok(thrown(fn () => $ini->show()) === 'RuntimeException: No PHP installation found under /etc/php', "show: the CLI's error, in its words");
    $cli->next = ['output' => '{"app":"shop"}', 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $ini->show()), 'returned no settings'), 'show: an answer without settings is an error, never an empty list');
    $old = new $I(new FakeCli, new CipiApi\Services\CipiValidationService(new FakeVersion('5.34.0')), new FakeVersion('5.34.0'));
    ok(str_contains((string) thrown(fn () => $old->show()), 'needs Cipi 6.0.0+') && str_contains((string) thrown(fn () => $old->keys()), 'needs Cipi 6.0.0+') && str_contains((string) $old->scopeError(null), 'needs Cipi 6.0.0+'), 'an older core is refused: reading, and before a job is queued');

    $s = $I::settings(['settings' => ['upload_max_filesize' => ' 64M ', 'max_input_vars' => 5000, 'display_errors' => false, 'opcache.enable' => true, 'date.timezone' => 'Europe/Rome']]);
    ok($s === ['upload_max_filesize' => '64M', 'max_input_vars' => '5000', 'display_errors' => 'Off', 'opcache.enable' => 'On', 'date.timezone' => 'Europe/Rome'] && $I::settingsError($s) === null, 'the settings of a request: trimmed, a number as its digits, a boolean as On or Off, a name with dots kept');
    ok($ini->setCommand(null, $s) === "ini set 'upload_max_filesize=64M' 'max_input_vars=5000' 'display_errors=Off' 'opcache.enable=On' 'date.timezone=Europe/Rome'", 'set, the server: cipi ini set with every pair quoted, in one command');
    ok($ini->setCommand('shop', ['memory_limit' => '-1']) === "ini set 'memory_limit=-1' --app='shop'", 'set, an app: --app=<app>; -1 is a value');
    $bad = 0;
    foreach ([['memory_limit' => '512M; rm -rf /'], ['memory_limit' => "1G' --app='other"], ['memory_limit' => '$(id)'], ['memory_limit' => '1 G'], ['memory_limit' => ''], ['memory_limit' => str_repeat('1', 65)],
              ['Memory_Limit' => '1G'], ['memory limit' => '1G'], ['memory_limit=1G x' => '1'], ['--app' => 'x'], ['.hidden' => '1'], ['a..b' => '1'], ['x;y' => '1'], [str_repeat('a', 65) => '1'], []] as $set) {
        $bad += $I::settingsError($I::settings(['settings' => $set])) === null ? 1 : 0;
    }
    $bad += $I::settingsError($I::settings(['settings' => ['memory_limit' => ['1G']]])) === null ? 1 : 0;
    $bad += $I::settingsError(array_fill_keys(array_map(fn ($i) => "key{$i}", range(1, 41)), '1')) === null ? 1 : 0;
    ok($bad === 0, 'a value with a space, a quote, a ; or a $( , an empty one, a list; a name with a capital, a space, a =, a leading dash or dot; none, or 41: refused before a command is made');
    ok($I::names(['keys' => ['memory_limit', ' memory_limit ', 'opcache.enable']]) === ['memory_limit', 'opcache.enable'] && $I::namesError(['memory_limit', 'opcache.enable']) === null
        && $I::namesError(['memory_limit', 'x y']) !== null && $I::namesError([]) !== null && $I::namesError(['a;b']) !== null, 'the names to take back: once each, each a name');
    ok($ini->unsetCommand(null, ['memory_limit', 'opcache.enable']) === "ini unset 'memory_limit' 'opcache.enable'" && $ini->unsetCommand('shop', ['memory_limit']) === "ini unset 'memory_limit' --app='shop'", 'unset: cipi ini unset, every name quoted, --app for an app');
    ok(str_contains((string) $ini->scopeError('spa'), 'Node app') && $ini->scopeError('shop') === null && $ini->scopeError(null) === null, 'a Node app is refused, a PHP app and the server are not');

    $real = (new ReflectionClass(CipiApi\Services\CipiCliService::class))->newInstanceWithoutConstructor();
    ok($real->commandIsPermitted('ini list --json') && $real->commandIsPermitted("ini list --app='shop' --json") && $real->commandIsPermitted('ini keys --json')
        && $real->commandIsPermitted("ini set 'memory_limit=512M' 'log_errors=On' --app='shop'") && $real->commandIsPermitted("ini unset 'memory_limit'"), 'the API may run ini list, keys, set and unset');
    $denied = 0;
    foreach (["ini reset", "ini reset --app='shop'", "ini get 'memory_limit'", "ini disable remove 'exec' --app='shop'", "ini set 'open_basedir=/'", "ini set 'memory_limit=1G' 'auto_prepend_file=/tmp/x.php'",
              "ini set disable_functions='' --app='shop'", "ini set 'extension=evil.so'", "ini set 'zend_extension=x'", "ini set 'error_log=/tmp/x'", "ini set 'session.save_path=/tmp'", "ini unset 'open_basedir' --app='shop'", "ini unset 'memory_limit' 'disable_functions'"] as $c) {
        $denied += $real->commandIsPermitted($c) ? 0 : 1;
    }
    ok($denied === 13, 'never ini reset, ini get or ini disable remove; never open_basedir, disable_functions, auto_prepend_file, extension, error_log or session.save_path, alone or among others');
    ok($real->commandIsPermitted("ini set 'memory_limit=1G' --app='extension'") && $real->commandIsPermitted("ini set 'log_errors=On'"), '…an app called extension, and log_errors, are not those');

    $out = "\e[32m✓\e[0m upload_max_filesize = 64M  (server-wide, FPM + CLI)\n\e[32m✓\e[0m max_input_vars = 5000  (server-wide, FPM + CLI)\n\e[33m[WARN]\e[0m post_max_size was 8M, below upload_max_filesize=64M — raising it to 64M as well.\n\e[36m→\e[0m php8.4-fpm restarted\n\e[36m→\e[0m php8.5-fpm restarted\n";
    ok($parser->parse('php-ini-set', $out) === ['scope' => 'server', 'settings' => ['upload_max_filesize' => '64M', 'max_input_vars' => '5000'], 'raised' => ['post_max_size' => '64M'], 'restarted' => ['8.4', '8.5']], 'the result of a set: what was written, what was raised with it, which PHP-FPM restarted');
    $r = $parser->parse('app-ini-set', "✓ max_input_vars = 9000  (app 'shop')\n→ php8.5-fpm restarted\n");
    ok($r === ['scope' => 'app', 'settings' => ['max_input_vars' => '9000'], 'raised' => [], 'restarted' => ['8.5'], 'app' => 'shop'], '…for an app: its name');
    ok($parser->parse('php-ini-unset', "✓ memory_limit removed server-wide — it now follows the PHP default\n✓ max_input_vars removed server-wide — it now follows the PHP default\n→ php8.5-fpm restarted\n") === ['scope' => 'server', 'unset' => ['memory_limit', 'max_input_vars'], 'restarted' => ['8.5']]
        && $parser->parse('app-ini-unset', "✓ memory_limit removed for 'shop' — it now follows the server-wide value\n")['app'] === 'shop' && $parser->parse('php-ini-set', "[ERROR] 'open_basedir' cannot be set", false) === ['error' => "'open_basedir' cannot be set"], 'the result of an unset: the names; a refusal is its error, in the CLI\'s words');
    $abil = (string) file_get_contents($root . '/src/Services/CipiJobAbilities.php');
    ok(str_contains($abil, "'app-ini-set' => 'apps-edit'") && str_contains($abil, "'app-ini-unset' => 'apps-edit'") && str_contains($abil, "'php-ini-set' => 'php-manage'") && str_contains($abil, "'php-ini-unset' => 'php-manage'"), 'the four jobs have their ability: apps-edit for an app, php-manage for the server');
    $routes = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routes, "Route::get('/php/ini', [PhpIniController::class, 'server'])->middleware('ability:php-view')") && str_contains($routes, "Route::get('/php/ini/keys', [PhpIniController::class, 'keys'])->middleware('ability:php-view')")
        && str_contains($routes, "Route::put('/php/ini', [PhpIniController::class, 'serverSet'])->middleware('ability:php-manage')") && str_contains($routes, "Route::delete('/php/ini', [PhpIniController::class, 'serverUnset'])->middleware('ability:php-manage')")
        && str_contains($routes, "Route::get('/apps/{name}/ini', [PhpIniController::class, 'app'])->middleware('ability:apps-view')") && str_contains($routes, "Route::put('/apps/{name}/ini', [PhpIniController::class, 'appSet'])->middleware('ability:apps-edit')")
        && str_contains($routes, "Route::delete('/apps/{name}/ini', [PhpIniController::class, 'appUnset'])->middleware('ability:apps-edit')") && substr_count($routes, 'PhpIniController::class') === 7 && ! str_contains($routes, 'ini/reset'), 'routes: the server (php-view, php-manage), an app (apps-view, apps-edit), and none that resets');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    ok(str_contains($mcp, 'PhpIniShowTool::class,') && str_contains($mcp, 'PhpIniSetTool::class,') && str_contains($mcp, 'PhpIniUnsetTool::class,') && str_contains($mcp, 'PageCacheCookiesTool::class,'), 'MCP: PhpIniShow, PhpIniSet, PhpIniUnset, PageCacheCookies');

    // An app's own cookies that keep a request out of its page cache.
    $P = CipiApi\Services\CipiPageCacheService::class;
    $cli = new FakeCli;
    $cli->next = ['output' => '{"app":"blog","supported":true,"enabled":true,"exclude":[],"cookies":["wmc_current_currency","pll_*"],"cookies_max":20}', 'exit_code' => 0, 'success' => true];
    $pc = new $P($cli, new FakeVersion('6.0.0'), $parser);
    $st = $pc->cookies('blog', ['wmc_current_currency', 'pll_*', 'wmc_current_currency']);
    ok(in_array("cache 'blog' cookies set 'wmc_current_currency,pll_*'", $cli->ran, true) && end($cli->ran) === "cache 'blog' status --json" && $st['cookies'] === ['wmc_current_currency', 'pll_*'] && $st['cookies_max'] === 20, 'cookies: cookies set with the whole list in one quoted value, once each, and the status after it');
    $pc->cookies('blog', []);
    ok(in_array("cache 'blog' cookies remove --all", $cli->ran, true), 'an empty list: cookies remove --all');
    $before = count($cli->ran);
    $refused = 0;
    foreach ([['*'], ['a b'], ['a;b'], ['na.me'], ['x=1'], ['$(id)'], ["a'b"], ['*a'], [str_repeat('x', 65)], [''], array_map(fn ($i) => "c{$i}", range(1, 21))] as $names) {
        $refused += str_starts_with((string) thrown(fn () => $pc->cookies('blog', $names)), 'CipiApi\Services\PageCacheRefusedException') ? 1 : 0;
    }
    ok($refused === 11 && count($cli->ran) === $before, 'cookies: * alone, a space, ; . = $( a quote, a * that is not last, 65 characters, nothing, 21 of them — none reaches the CLI');
    ok(str_contains((string) $P::cookiesError(['*']), 'every cookie') && $P::cookiesError(['pll_*', 'A-b_1']) === null, '* alone says it would be every cookie; a family and any case are names');
    ok(str_contains((string) thrown(fn () => (new $P(new FakeCli, new FakeVersion('5.34.0'), $parser))->cookies('blog', ['x'])), 'needs Cipi 6.0.0+'), 'cookies on an older core: refused before anything runs');
    $cli->next = ['output' => "[ERROR] nginx refused the configuration — nothing changed", 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $pc->cookies('blog', ['x'])), 'CipiApi\Services\PageCacheRefusedException: nginx refused'), 'cookies: nginx refusing is a 422 with its words');
    ok(str_contains($routes, "Route::put('/apps/{name}/cache/cookies', [PageCacheController::class, 'cookies'])->middleware('ability:nginx-manage')"), 'route: PUT /apps/{name}/cache/cookies, nginx-manage');

    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $sc = $spec['components']['schemas'] ?? [];
    ok(is_array($spec) && version_compare($spec['info']['version'], '1.63.0', '>=') && array_keys($spec['paths']['/apps/{name}/ini'] ?? []) === ['get', 'put', 'delete'] && array_keys($spec['paths']['/php/ini'] ?? []) === ['get', 'put', 'delete']
        && isset($spec['paths']['/php/ini/keys']['get'], $spec['paths']['/apps/{name}/cache/cookies']['put'], $sc['PhpIniResponse']['properties']['data']['properties']['settings'], $sc['PhpIniSetRequest']['properties']['settings'], $sc['PhpIniUnsetRequest']['properties']['keys'], $sc['PhpIniKeysResponse'], $sc['PageCacheCookies'], $sc['PageCache']['properties']['cookies'], $sc['PageCache']['properties']['cookies_max'], $sc['ObjectCache']['properties']['layout'])
        && $sc['PhpIniSetRequest']['required'] === ['settings'] && ! isset($spec['paths']['/php/ini/reset']), 'OpenAPI 1.63.0: the paths and schemas, and no reset');
    $cl = (string) file_get_contents($root . '/CHANGELOG.md'); $rd = (string) file_get_contents($root . '/README.md');
    ok(str_contains($cl, '## [1.63.0] - 2026-12-18') && str_contains($cl, 'For Cipi 6.0.0') && str_contains($rd, '/api/php/ini') && str_contains($rd, '/api/apps/{name}/ini') && str_contains($rd, '/api/apps/{name}/cache/cookies'), 'CHANGELOG and README say it');

    echo "--- Cipi 6: the operations table (CipiOps) — Shield, the scanner, the balancer, the Optimizer, analytics, PITR, WordPress, Docker…\n";
    $O = CipiApi\Services\CipiOps::class;
    $all = $O::all();
    $cli = new FakeCli;
    $validator = new CipiApi\Services\CipiValidationService(new FakeVersion('6.0.0'));
    if (! class_exists(CipiApi\Services\CipiJobService::class, false)) { require $root . '/src/Services/CipiJobService.php'; }
    $jobs = new class($cli) extends CipiApi\Services\CipiJobService {
        public array $queued = [];
        public ?string $secret = null;
        public function dispatch(string $type, string $command, array $params = [], ?string $secret = null): CipiApi\Models\CipiJob {
            if (! $this->cli->commandIsPermitted($command)) { throw new \RuntimeException("not permitted: {$command}"); }
            if (CipiApi\Services\CipiJobAbilities::forType($type) === null) { throw new \RuntimeException("no ability: {$type}"); }
            $this->queued[] = [$type, $command, $params]; $this->secret = $secret;
            return new CipiApi\Models\CipiJob('pending', null, $type, $params);
        }
    };
    $ops = new CipiApi\Services\CipiOpsService($cli, $validator, new FakeVersion('6.0.0'), $jobs);
    $cmd = fn (string $id, array $in = []) => $ops->command($id, $in);
    $bad = fn (string $id, array $in) => (string) thrown(fn () => $ops->command($id, $in));

    // The table itself.
    $routes6 = []; $shape = true; $abilities = array_keys((array) (require $root . '/config/cipi.php')['token_abilities']);
    foreach ($all as $id => $op) {
        $key = $op['route'][0] . ' ' . $op['route'][1];
        $shape = $shape && ! isset($routes6[$key]) && in_array($op['route'][0], ['GET', 'POST', 'PUT', 'DELETE'], true) && in_array($op['ability'], $abilities, true)
            && is_string($op['doc'] ?? null) && is_string($op['what'] ?? null) && (! isset($op['stdin']) || isset($op['in'][$op['stdin']]));
        $routes6[$key] = true;
        foreach ($op['cmd'] as $part) {
            $name = is_array($part) ? $part[1] : (in_array($part[0], ['@', '?'], true) ? substr($part, 1) : null);
            $shape = $shape && ($name === null || isset($op['in'][$name]));
        }
        preg_match_all('/\{(\w+)\}/', $op['route'][1], $m);
        foreach ($m[1] as $name) { $shape = $shape && isset($op['in'][$name]); }
        // A GET changes nothing: it is never a job. What is read under a -view ability is a GET, or a POST that only asks (a preview, a test request).
        $shape = $shape && ! ($op['route'][0] === 'GET' && isset($op['job']));
    }
    ok(count($all) >= 110 && $shape, count($all) . ' operations: a route each and none twice, an ability the tokens know, every value of a command and of a path declared');
    $jobTypes = $O::jobAbilities();
    ok(count($jobTypes) >= 60 && array_intersect_key($jobTypes, CipiApi\Services\CipiJobAbilities::ABILITIES) === [] && CipiApi\Services\CipiJobAbilities::forType('shield-apply') === 'shield-manage'
        && CipiApi\Services\CipiJobAbilities::forType('db-pitr-recover') === 'dbs-manage' && CipiApi\Services\CipiJobAbilities::forType('app-create') === 'apps-create' && CipiApi\Services\CipiJobAbilities::forType('nope') === null,
        'each job of the table is read back under its own ability; none takes the name of an older job');
    $writesUnderView = array_keys(array_filter($all, fn ($op) => isset($op['job']) && str_ends_with($op['ability'], '-view')));
    ok($writesUnderView === [], 'no job runs under a -view ability');

    // Every operation makes a command the allowlist takes — with every value given.
    $sample = ['name' => 'shop', 'rules' => ['rate' => [['path' => '/login', 'rate' => '10r/m']]], 'config' => ['method' => 'least-conn'], 'entries' => ['Hello' => 'Ciao'], 'settings' => null,
        'limit' => 50, 'action' => 'blocked', 'path' => '/blog?x=1', 'range' => null, 'method' => 'POST', 'data' => 'a=1&b=2', 'agent' => 'curl/8', 'ip' => '203.0.113.7', 'mode' => 'closed',
        'profile' => 'standard', 'schedule' => 'weekly', 'at' => '03:30', 'day' => 'mon', 'notify' => 'issues', 'min_severity' => 'high', 'engines' => 'standard', 'errors' => 'on', 'purge' => true,
        'pentest_confirmed' => false, 'status' => null, 'severity' => 'high', 'category' => 'errors', 'code' => 'SHOP-12', 'note' => 'known, fixed in the next release', 'id' => '20261218-101500', 'format' => 'html',
        'token' => 'abcdefghijklmnop1234', 'balancer' => 'shoplb', 'tcp' => false, 'domain' => 'shop.example.com', 'port' => 8443, 'backends' => ['10.0.0.11', '10.0.0.12:8080'], 'aliases' => ['www.shop.example.com'],
        'scheme' => 'https', 'health' => '/up', 'health_tcp' => false, 'proxy_protocol' => false, 'allow' => ['10.0.0.0/8'], 'backend' => '10.0.0.11:80', 'enabled' => true, 'force_https' => 'on', 'lines' => 500,
        'version' => 3, 'lang' => 'pt-br', 'formats' => 'webp,avif', 'quality' => 80, 'top' => 20, 'from' => '2026-11-01', 'to' => null, 'retention' => 12, 'ip_days' => 7, 'returning_days' => 30,
        'anonymize' => true, 'before' => '2026-01-01', 'size' => '2G', 'value' => 10, 'days' => 7, 'restart' => true, 'database' => 'shop_db', 'ago' => '15m', 'as' => 'shop_before', 'skip_refused' => true,
        'seconds' => '0.5', 'no_index' => true, 'app' => 'shop', 'db' => 'shop_db', 'what' => 'plugins', 'only' => ['akismet', 'woocommerce'], 'no_snapshot' => false, 'snapshot' => '20261218-090000', 'user' => 'admin',
        'preset' => 'mailpit', 'tag' => 'v1.21', 'memory' => '256m', 'cpus' => '0.5', 'env' => ['TZ' => 'Europe/Rome'], 'service' => 'mail', 'addresses' => ['10.0.0.5', '10.1.0.0/16'], 'header' => 'X-Real-IP',
        'cdn' => 'bunny', 'url' => 'https://lb.example.com/ips.txt', 'params' => ['aff_id', 'ref'], 'max' => 50,
        'hostname' => 'mail.example.com', 'implicit' => '465', 'selector' => 'cipi', 'host' => 'smtp.relay.example.com', 'password' => 'p4ss w0rd!', 'hours' => 48,
        'bucket' => 'media', 'quota' => '5G', 'max_objects' => 100000, 'key' => 'uploads', 'scope' => 'read', 'no_env' => true, 'expire_days' => 30, 'prefix' => 'tmp/', 'abort_days' => 7,
        'origins' => ['https://app.example.com', 'https://*.example.org'], 'username' => 'andrea', 'admin_email' => 'ada@example.com', 'admin_user' => 'ada', 'php' => '8.6', 'engine' => 'mariadb', 'sqlite' => false, 'db_host' => 'db.example.com', 'db_port' => 3306, 'db_name' => 'stats', 'db_user' => 'stats', 'db_password' => 'p4ss w0rd!', 'ssl' => true, 'registry' => 'ghcr.io', 'compose' => "services:\n  web: {image: nginx}\n", 'container' => 'web'];
    $perOp = ['marketplace.show' => ['id' => 'indiestats'], 'marketplace.install' => ['id' => 'indiestats', 'domain' => 'stats.example.com', 'user' => 'indiestats'], 'secscan.set' => ['settings' => ['profile' => 'deep', 'errors' => false]], 'analytics.set' => ['settings' => ['retention' => 12, 'anonymize' => true]], 'secscan.issue' => ['status' => 'false-positive'],
        'secscan.issues' => ['status' => 'open'], 'analytics.show' => ['range' => '30d', 'to' => '2026-11-30'], 'pitr.recover' => ['to' => '2026-12-18 14:30:00', 'ago' => null, 'name' => 'shop_db'],
        'pitr.points' => ['name' => 'shop_db'], 'docker.add' => ['name' => 'mail', 'path' => null, 'port' => null], 'balancer.create' => ['name' => 'shoplb', 'method' => 'least-conn'], 'sshport.move' => ['port' => 2222], 'slowlog.digest' => ['range' => 'all'],
        'waf.top' => ['range' => '24h'], 'traffic.list' => ['range' => '7d'], 'traffic.show' => ['range' => '1h'],
        'mailer.user.add' => ['user' => 'news@shop.example.com'], 'mailer.user.password' => ['user' => 'news@shop.example.com'], 'mailer.user.remove' => ['user' => 'news@shop.example.com'], 'mailer.relay' => ['user' => 'apikey', 'port' => 2525],
        'mailer.test' => ['from' => 'hello@shop.example.com', 'to' => 'someone@example.net'], 'mailer.queue.delete' => ['id' => '4F2B1C0A9D'], 'mailer.port' => ['port' => 2525, 'implicit' => 'off'], 'mailer.install' => ['port' => 587],
        'storage.bucket.quota' => ['max_objects' => 'none'], 'storage.key.show' => ['key' => 'GK0123456789abcdef01234567']];
    $notAllowed = []; $built = [];
    foreach ($all as $id => $op) {
        $in = array_intersect_key(($perOp[$id] ?? []) + $sample, $op['in'] ?? []);
        $c = $cmd($id, $in); $built[$id] = $c;
        if (! $cli->commandIsPermitted($c)) { $notAllowed[] = "{$id}: {$c}"; }
    }
    ok($notAllowed === [], 'every operation, with every value it takes, makes a command the allowlist lets through' . ($notAllowed ? ' — not: ' . implode(' | ', array_slice($notAllowed, 0, 3)) : ''));
    ok($built['shield.apply'] === "shield 'shop' apply '{\"rate\":[{\"path\":\"/login\",\"rate\":\"10r/m\"}]}'" && $built['shield.off'] === "shield 'shop' off --yes" && $built['waf.failure'] === "waf failure closed"
        && $built['waf.test'] === "shield 'shop' waf test '/blog?x=1' --method=POST --data='a=1&b=2' --agent='curl/8' --ip='203.0.113.7' --json", 'Shield and the WAF: ' . $built['shield.apply']);
    ok($built['secscan.on'] === "secscan 'shop' on --profile=standard --schedule=weekly --at='03:30' --day='mon' --notify=issues --min-severity=high --engines=standard --errors=on"
        && $built['secscan.set'] === "secscan 'shop' set 'profile=deep' 'errors=off'" && $built['secscan.issue'] === "secscan 'shop' issue 'SHOP-12' false-positive --note='known, fixed in the next release'"
        && $built['secscan.scan'] === "secscan 'shop' scan --profile=standard --json" && $built['secscan.report'] === "secscan 'shop' report '20261218-101500' --format=json" && $built['secscan.wpscan'] === 'secscan wpscan-token',
        'the Security Scanner: ' . $built['secscan.set']);
    ok($cmd('secscan.scan', ['name' => 'shop', 'profile' => 'pentest', 'pentest_confirmed' => true]) === "secscan 'shop' scan --profile=pentest --yes --json", 'the pentest profile goes with --yes only when the caller says it was confirmed');
    ok(str_starts_with($built['balancer.create'], "balancer create 'shoplb' --domain='shop.example.com' --port=8443 --backends='10.0.0.11,10.0.0.12:8080' --aliases='www.shop.example.com' --scheme=https")
        && $cmd('balancer.create', ['name' => 'shoplb', 'domain' => 'shop.example.com', 'backends' => ['10.0.0.11', '10.0.0.12:8080'], 'method' => 'sticky', 'health' => '/up']) === "balancer create 'shoplb' --domain='shop.example.com' --backends='10.0.0.11,10.0.0.12:8080' --method=sticky --health='/up'"
        && $cmd('balancer.create', ['name' => 'dblb', 'tcp' => true, 'port' => 3307, 'backends' => ['10.0.0.21:3306'], 'health_tcp' => true, 'proxy_protocol' => true, 'allow' => ['10.0.0.0/8', '192.168.1.5']]) === "balancer create 'dblb' --tcp --port=3307 --backends='10.0.0.21:3306' --health --proxy-protocol --allow='10.0.0.0/8,192.168.1.5'"
        && $built['balancer.apply'] === "balancer apply 'shoplb' '{\"method\":\"least-conn\"}' --json" && $built['balancer.drain'] === "balancer drain 'shoplb' '10.0.0.11:80'" && $built['balancer.maintenance'] === "balancer maintenance 'shoplb' on"
        && $built['balancer.delete'] === "balancer delete 'shoplb' --yes", 'the balancer: HTTP and TCP, apply, drain, maintenance');
    ok($built['optimizer.apply'] === "optimizer 'shop' apply '{\"rate\":[{\"path\":\"/login\",\"rate\":\"10r/m\"}]}' --json" && $cmd('optimizer.apply', ['name' => 'shop']) === "optimizer 'shop' apply --json"
        && $built['optimizer.preview'] === "optimizer 'shop' preview '/blog?x=1' '{\"rate\":[{\"path\":\"/login\",\"rate\":\"10r/m\"}]}' --json" && $built['optimizer.state'] === "optimizer 'shop' on"
        && $cmd('optimizer.state', ['name' => 'shop', 'enabled' => false]) === "optimizer 'shop' off" && $built['optimizer.tm.set'] === "optimizer 'shop' tm 'pt-br' set '{\"Hello\":\"Ciao\"}'"
        && $built['optimizer.images'] === "optimizer 'shop' images --formats='webp,avif' --quality=80" && $built['optimizer.rollback'] === "optimizer 'shop' rollback 3", 'the Optimizer: apply with rules or the file, preview, on and off, a translation memory');
    ok($built['analytics.show'] === "analytics 'shop' show --range=30d --from='2026-11-01' --to='2026-11-30' --top=20 --json" && $built['analytics.on'] === "analytics 'shop' on --retention=12 --ip-days=7 --returning-days=30 --anonymize"
        && $built['analytics.set'] === "analytics 'shop' set 'retention=12' 'anonymize=on'" && $built['analytics.purge'] === "analytics 'shop' purge --before='2026-01-01' --yes" && $built['traffic.show'] === "traffic 'shop' --range=1h --top=20 --json"
        && $built['swap.resize'] === "swap resize '2G'" && $built['swap.state'] === 'swap on' && $built['swap.swappiness'] === "swap swappiness 10", 'traffic, analytics, swap');
    ok($built['pitr.recover'] === "db pitr recover 'shop_db' --to='2026-12-18 14:30:00' --as='shop_before' --skip-refused --json" && $built['pitr.on'] === "db pitr on --days=7 --yes" && $built['pitr.off'] === 'db pitr off --restart'
        && $cmd('pitr.off', []) === 'db pitr off' && $built['pitr.base'] === "db pitr base 'shop_db'" && $cmd('pitr.base', []) === 'db pitr base' && $built['slowlog.on'] === "db slowlog on --seconds='0.5' --no-index"
        && $built['slowlog.digest'] === "db slowlog digest 'shop' --db='shop_db' --range=all --top=20 --json", 'point-in-time recovery and the slow query log');
    ok(str_contains($bad('pitr.recover', ['name' => 'shop_db']), 'one of to, ago') && str_contains($bad('pitr.recover', ['name' => 'shop_db', 'to' => '2026-12-18 14:30', 'ago' => '5m']), 'and one only'), 'recover: a moment or how long ago — one, not both, not none');
    ok($built['wp.update'] === "wp 'shop' update plugins --only='akismet,woocommerce' --json" && $built['wp.rollback'] === "wp 'shop' rollback '20261218-090000' --yes --json" && $built['wp.login'] === "wp 'shop' login --user='admin' --json", 'WordPress: update, rollback, a link into wp-admin');
    ok($built['docker.add'] === "docker add 'mail' --preset=mailpit --tag='v1.21' --memory='256m' --cpus='0.5' --app='shop' --env='TZ=Europe/Rome'" && $built['docker.remove'] === "docker remove 'mail' --purge --yes"
        && $built['docker.env'] === "docker show 'mail' --secrets --json" && $all['docker.env']['ability'] === 'docker-manage' && $all['docker.show']['ability'] === 'docker-view', 'Docker services: a preset; the values of its variables only under docker-manage');
    ok($cmd('docker.add', ['name' => 'worker', 'image' => 'ghcr.io/acme/worker:1.4', 'port' => '9000,9001', 'volume' => '/data', 'command' => 'worker --queue=high']) === "docker add 'worker' --image='ghcr.io/acme/worker:1.4' --port='9000,9001' --volume='/data' --command='worker --queue=high'"
        && $cmd('docker.add', ['name' => 'reg', 'image' => 'registry.example.com:5000/team/app@sha256:' . str_repeat('a', 64), 'port' => '80']) === "docker add 'reg' --image='registry.example.com:5000/team/app@sha256:" . str_repeat('a', 64) . "' --port='80'"
        && $cmd('docker.add', ['name' => 'stack', 'git' => 'git@github.com:acme/stack.git', 'branch' => 'release/2.x', 'path' => 'deploy/compose.yml', 'env' => ['DB_PASS' => 's3cret']]) === "docker add 'stack' --git='git@github.com:acme/stack.git' --branch='release/2.x' --path='deploy/compose.yml' --env='DB_PASS=s3cret'"
        && $cmd('docker.add', ['name' => 'shop', 'staged' => true, 'memory' => '1g']) === "docker add 'shop' --compose=staged --memory='1g'"
        && $built['docker.stage'] === "docker stage 'mail' --env='TZ=Europe/Rome' --json" && $built['docker.key'] === "docker key 'mail' --json" && $built['docker.login'] === "docker login 'ghcr.io' --username='andrea'"
        && $built['docker.logout'] === "docker logout 'ghcr.io'" && $built['docker.logs'] === "docker logs 'mail' --lines=500 --service='web'" && ! str_contains($built['docker.stage'], 'services:') && ! str_contains($built['docker.login'], 'p4ss'),
        'Docker: any image, a private registry\'s too; a Compose project from Git or from the file staged — the file and the token on standard input, never on the command line');
    ok(str_contains($bad('docker.add', ['name' => 'x', 'preset' => 'mailpit', 'image' => 'nginx:1']), 'and one only') && str_contains($bad('docker.add', ['name' => 'x']), 'one of preset, image, git, staged')
        && str_contains($bad('docker.add', ['name' => 'x', 'git' => 'https://github.com/a/b.git', 'staged' => true]), 'and one only'), 'a service is one of a preset, an image, a repository or a staged file — not two, not none');
    ok($built['sshport.move'] === "ssh port move 2222" && $built['sshport.confirm'] === 'ssh port confirm --force' && $built['realip.proxy'] === "nginx real-ip proxy '10.0.0.5' '10.1.0.0/16' --header='X-Real-IP'"
        && $built['realip.cdn'] === "nginx real-ip bunny" && $built['realip.proxy_protocol'] === "nginx real-ip proxy-protocol '10.0.0.5' '10.1.0.0/16' --port=8443" && $built['cache.params'] === "cache 'shop' params set 'aff_id' 'ref'"
        && $cmd('cache.params', ['name' => 'shop']) === "cache 'shop' params set" && $built['cache.warm'] === "cache 'shop' warm on --max=50" && $built['encryption.status'] === 'encryption status --json', 'the SSH port, real-ip, the caches, encryption\'s status');

    ok($built['mailer.install'] === "mailer install --hostname='mail.example.com' --port=587 --implicit='465'" && $built['mailer.port'] === "mailer port 2525 --implicit='off'" && $built['mailer.access'] === "mailer access '10.0.0.5' '10.1.0.0/16'"
        && $built['mailer.access.open'] === 'mailer access open' && $built['mailer.power'] === 'mailer on' && $cmd('mailer.power', ['enabled' => false]) === 'mailer off' && $built['mailer.check'] === "mailer check 'shop.example.com' --json"
        && $cmd('mailer.check', []) === 'mailer check --json' && $built['mailer.domain.add'] === "mailer domain add 'shop.example.com' --limit=50 --selector='cipi' --json" && $built['mailer.domain.limit'] === "mailer domain limit 'shop.example.com' 50"
        && $cmd('mailer.domain.limit', ['domain' => 'shop.example.com', 'limit' => 0]) === "mailer domain limit 'shop.example.com' 0" && $built['mailer.domain.remove'] === "mailer domain remove 'shop.example.com' --yes"
        && $built['mailer.user.add'] === "mailer user add 'news@shop.example.com' --limit=50 --json" && $built['mailer.user.password'] === "mailer user password 'news@shop.example.com' --json"
        && $built['mailer.test'] === "mailer test 'hello@shop.example.com' 'someone@example.net' --json" && $built['mailer.queue.delete'] === "mailer queue delete '4F2B1C0A9D'" && $built['mailer.queue.clear'] === 'mailer queue delete --all'
        && $built['mailer.log'] === "mailer log --lines=500 --domain='shop.example.com' --hours=48 --json", 'Cipi Mailer: install, ports, access, domains, users, a test, the queue, the log');
    ok($built['mailer.relay'] === "mailer relay 'smtp.relay.example.com' --port=2525 --user='apikey' --password-stdin" && ! str_contains($built['mailer.relay'], 'p4ss') && $all['mailer.relay']['stdin'] === 'password' && ! isset($all['mailer.relay']['job'])
        && str_contains($bad('mailer.relay', ['host' => 'smtp.relay.example.com', 'user' => 'apikey']), 'password is required') && $built['mailer.relay.off'] === 'mailer relay off',
        'a relay: its password is asked, and is no part of the command');
    $shownOnce = ['mailer.domain.add', 'mailer.user.add', 'mailer.user.password', 'storage.key.create'];
    ok(array_filter($shownOnce, fn ($id) => isset($all[$id]['job']) || ($all[$id]['out'] ?? 'json') !== 'json' || isset($all[$id]['mcp'])) === [] && ! isset($all['mailer.test']['mcp'], $all['storage.key.create']['mcp']),
        'what answers with a password or a secret answers at once, to the caller — it is never a job (a job\'s output is kept), and no agent tool makes one');
    ok($built['storage.install'] === 'storage install' && $built['storage.bucket.create'] === "storage bucket create 'shop' --quota='5G' --max-objects=100000" && $built['storage.bucket.quota'] === "storage bucket quota 'media' '5G' --max-objects='none'"
        && $built['storage.bucket.delete'] === "storage bucket delete 'media' --yes" && $built['storage.key.create'] === "storage key create 'shop' --json" && $built['storage.key.show'] === "storage key show 'GK0123456789abcdef01234567'"
        && $built['storage.allow'] === "storage allow 'media' 'uploads' --scope=read" && $built['storage.deny'] === "storage deny 'media' 'uploads'" && $built['storage.link'] === "storage link 'media' 'shop' --scope=read --no-env"
        && $cmd('storage.link', ['bucket' => 'media', 'name' => 'shop']) === "storage link 'media' 'shop'" && $built['storage.unlink'] === "storage unlink 'media' 'shop'"
        && $built['storage.lifecycle'] === "storage lifecycle 'media' --expire-days=30 --prefix='tmp/' --abort-days=7" && $built['storage.lifecycle.off'] === "storage lifecycle 'media' off"
        && $built['storage.cors'] === "storage cors 'media' 'https://app.example.com' 'https://*.example.org'" && $built['storage.public'] === "storage public 'media' on --domain='shop.example.com'" && $built['storage.public.off'] === "storage public 'media' off"
        && $built['storage.endpoint'] === "storage endpoint 'shop.example.com'" && $built['storage.endpoint.off'] === 'storage endpoint off', 'Cipi Storage: buckets, keys and scopes, an app linked, lifecycle, CORS, public, the endpoint');
    ok(str_starts_with($bad('storage.link', ['bucket' => 'media', 'name' => 'ghost']), 'CipiApi\Services\CipiOpsNotFoundException') && str_contains($bad('storage.link', ['bucket' => 'media', 'name' => 'shop', 'scope' => 'full']), 'scope is one of: read, write, read-write')
        && $all['storage.key.show']['ability'] === 'storage-view' && ! in_array('--secret', $all['storage.key.show']['cmd'], true), 'an app is linked only if it exists, and never as the bucket\'s owner; a key is shown without its secret');

    // What no value can do.
    $refused = 0; $tries = [
        ['shield.show', ['name' => 'shop; id']], ['shield.show', ['name' => '--json']], ['shield.show', ['name' => 'Shop']], ['shield.apply', ['name' => 'shop', 'rules' => '[1,2]']], ['shield.apply', ['name' => 'shop', 'rules' => 'not json']],
        ['shield.apply', ['name' => 'shop', 'rules' => ['x' => str_repeat('a', 100001)]]], ['waf.failure', ['mode' => 'open --now']], ['waf.events', ['name' => 'shop', 'limit' => '10; rm']], ['waf.events', ['name' => 'shop', 'limit' => 5000]],
        ['waf.test', ['name' => 'shop', 'path' => '-x']], ['waf.test', ['name' => 'shop', 'path' => "/a'b"]], ['waf.test', ['name' => 'shop', 'path' => '/a', 'agent' => "--data=x\nY"]], ['waf.test', ['name' => 'shop', 'path' => '/a', 'agent' => '-A']],
        ['secscan.issue', ['name' => 'shop', 'code' => 'SHOP-12', 'status' => 'delete']], ['secscan.issue', ['name' => 'shop', 'code' => '../x', 'status' => 'ack']], ['secscan.set', ['name' => 'shop', 'settings' => ['engines' => 'all']]],
        ['secscan.set', ['name' => 'shop', 'settings' => ['profile' => 'deep --yes']]], ['secscan.scan', ['name' => 'shop', 'profile' => 'nuclear']], ['secscan.wpscan', ['token' => 'short']], ['secscan.wpscan', ['token' => "abcdefghijklmnop\n--clear"]],
        ['balancer.create', ['name' => 'lb', 'backends' => ['10.0.0.1']]], ['balancer.create', ['name' => 'shoplb', 'backends' => ['10.0.0.1 --tcp']]], ['balancer.create', ['name' => 'shoplb', 'backends' => []]], ['balancer.create', ['name' => 'shoplb', 'backends' => ['a'], 'port' => 80]],
        ['balancer.drain', ['balancer' => 'shoplb', 'backend' => '$(id)']], ['optimizer.preview', ['name' => 'shop', 'path' => 'http://evil']], ['optimizer.tm', ['name' => 'shop', 'lang' => '../../etc']], ['optimizer.rollback', ['name' => 'shop', 'version' => '1 --file=/etc/passwd']],
        ['analytics.show', ['name' => 'shop', 'range' => '10y']], ['analytics.show', ['name' => 'shop', 'from' => 'yesterday']], ['analytics.on', ['name' => 'shop', 'retention' => 25]], ['analytics.set', ['name' => 'shop', 'settings' => ['file' => '/etc/passwd']]],
        ['swap.resize', ['size' => '2T']], ['swap.swappiness', ['value' => 101]], ['pitr.on', ['days' => 36]], ['pitr.recover', ['name' => 'shop_db', 'to' => "2026-12-18 14:30:00' --purge"]], ['pitr.recover', ['name' => 'shop_db', 'ago' => '15m', 'as' => 'Shop-New']],
        ['slowlog.on', ['seconds' => 'fast']], ['wp.update', ['name' => 'shop', 'what' => 'everything']], ['wp.update', ['name' => 'shop', 'only' => ['a b']]], ['wp.login', ['name' => 'shop', 'user' => '--user=root']], ['docker.add', ['name' => 'mail', 'preset' => 'evil/image']],
        ['docker.add', ['name' => 'mail', 'preset' => 'mailpit', 'env' => ['BAD KEY' => 'x']]], ['docker.add', ['name' => 'mail', 'preset' => 'mailpit', 'env' => ['K' => "a\nb"]]], ['docker.add', ['name' => 'Mail', 'preset' => 'mailpit']], ['docker.logs', ['service' => 'mail', 'lines' => 99999]],
        ['docker.add', ['name' => 'x', 'image' => 'Evil/Image:1']], ['docker.add', ['name' => 'x', 'image' => 'a/../b:1']], ['docker.add', ['name' => 'x', 'image' => 'x:1 --privileged']], ['docker.add', ['name' => 'x', 'image' => 'x:1', 'port' => 'http']],
        ['docker.add', ['name' => 'x', 'image' => 'x:1', 'port' => '80', 'volume' => '../etc']], ['docker.add', ['name' => 'x', 'image' => 'x:1', 'port' => '80', 'volume' => '/data/../etc']], ['docker.add', ['name' => 'x', 'image' => 'x:1', 'port' => '80', 'command' => "a\nb"]],
        ['docker.add', ['name' => 'x', 'git' => 'file:///etc']], ['docker.add', ['name' => 'x', 'git' => 'http://github.com/a/b.git']], ['docker.add', ['name' => 'x', 'git' => 'https://user:tok@github.com/a/b.git']], ['docker.add', ['name' => 'x', 'git' => 'ext::sh -c id']],
        ['docker.add', ['name' => 'x', 'git' => 'https://github.com/a/b.git', 'branch' => '--upload-pack=id']], ['docker.add', ['name' => 'x', 'git' => 'https://github.com/a/b.git', 'path' => '../../etc/shadow']], ['docker.add', ['name' => 'x', 'git' => 'https://github.com/a/b.git', 'path' => '/etc']],
        ['docker.stage', ['service' => 'x', 'compose' => '']], ['docker.stage', ['service' => 'x', 'compose' => "services: {}\0"]], ['docker.stage', ['service' => 'x', 'compose' => str_repeat('#', 262145)]], ['docker.stage', ['service' => 'x', 'compose' => "\xff\xfe"]],
        ['docker.login', ['registry' => 'GHCR.io', 'username' => 'a', 'password' => 'x']], ['docker.login', ['registry' => 'ghcr.io/x', 'username' => 'a', 'password' => 'x']], ['docker.login', ['registry' => 'ghcr.io', 'username' => 'a b', 'password' => 'x']], ['docker.login', ['registry' => 'ghcr.io', 'username' => 'a', 'password' => "x\ny"]],
        ['docker.logs', ['service' => 'mail', 'container' => '--follow']],
        ['marketplace.install', ['id' => 'roundcube', 'domain' => 's.example.com', 'smtp_host' => 'mail.example.com']], ['marketplace.install', ['id' => 'roundcube', 'domain' => 's.example.com', 'imap_host' => 'ssl://mail.example.com']], ['marketplace.install', ['id' => 'roundcube', 'domain' => 's.example.com', 'imap_host' => 'mail.example.com:993 --yes']],
        ['marketplace.show', ['id' => '--json']], ['marketplace.install', ['id' => 'https://evil.example/x.git', 'domain' => 's.example.com']], ['marketplace.install', ['id' => 'indiestats']], ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com --yes']],
        ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'user' => 'shop']], ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'php' => '8.6; id']], ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'admin_user' => "ada\n"]],
        ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'db_host' => 'db.example.com']], ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'db_password' => 'x']], ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'db_host' => 'db.example.com', 'db_password' => "a\nb"]],
        ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'db_host' => 'mysql://db', 'db_password' => 'x']], ['marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'db_host' => 'db.example.com', 'db_user' => '-x', 'db_password' => 'x']],
        ['sshport.move', ['port' => 80]], ['sshport.move', ['port' => '2222 --now']], ['sshport.move', ['port' => 70000]], ['realip.proxy', ['addresses' => ['10.0.0.1; id']]], ['realip.proxy', ['addresses' => []]], ['realip.url', ['url' => 'http://plain.example.com/x']],
        ['realip.url', ['url' => 'https://x.example.com/a b']], ['realip.cdn', ['cdn' => 'cloudflare --yes']], ['cache.params', ['name' => 'shop', 'params' => ['a=b']]], ['cache.warm', ['name' => 'shop']], ['cache.warm', ['name' => 'shop', 'enabled' => 'maybe']],
        ['mailer.install', ['hostname' => 'mail.example.com --port=25']], ['mailer.install', ['hostname' => 'Mail.Example.com']], ['mailer.install', ['hostname' => 'mail.example.com', 'port' => 25]], ['mailer.install', ['port' => 587]],
        ['mailer.port', ['port' => '587; id']], ['mailer.access', ['addresses' => ['open; id']]], ['mailer.access', ['addresses' => []]], ['mailer.domain.add', ['domain' => '-x.example.com']], ['mailer.domain.add', ['domain' => 'shop.example.com', 'selector' => 'a b']],
        ['mailer.domain.limit', ['domain' => 'shop.example.com', 'limit' => 'none --yes']], ['mailer.user.add', ['user' => 'news']], ['mailer.user.add', ['user' => "news@shop.example.com\nx"]], ['mailer.user.add', ['user' => '--json@shop.example.com']],
        ['mailer.relay', ['host' => 'smtp.x.com', 'user' => 'a:b', 'password' => 'x']], ['mailer.relay', ['host' => 'smtp.x.com', 'user' => '--password=x', 'password' => 'x']], ['mailer.relay', ['host' => 'smtp.x.com', 'user' => 'u', 'password' => "a\nb"]],
        ['mailer.test', ['from' => 'hello@shop.example.com', 'to' => 'x@y.z --all']], ['mailer.test', ['from' => 'hello@shop.example.com', 'to' => '-f@evil.example']], ['mailer.queue.delete', ['id' => '--all']], ['mailer.queue.delete', ['id' => 'ALL']],
        ['mailer.log', ['lines' => 99999]], ['mailer.log', ['domain' => '../x']], ['storage.bucket.create', ['name' => 'Media']], ['storage.bucket.create', ['name' => 'me..dia']], ['storage.bucket.create', ['name' => 'media', 'quota' => '5 G']],
        ['storage.bucket.create', ['name' => '--json']], ['storage.bucket.quota', ['bucket' => 'media', 'quota' => 'lots']], ['storage.key.create', ['name' => 'Uploads']], ['storage.key.show', ['key' => 'uploads --secret']], ['storage.key.show', ['key' => '--secret']],
        ['storage.allow', ['bucket' => 'media', 'key' => 'uploads', 'scope' => 'admin']], ['storage.lifecycle', ['bucket' => 'media', 'expire_days' => 0]], ['storage.lifecycle', ['bucket' => 'media', 'expire_days' => 3, 'prefix' => '../x y']],
        ['storage.lifecycle', ['bucket' => 'media', 'expire_days' => 3, 'prefix' => '-x']], ['storage.cors', ['bucket' => 'media', 'origins' => ['javascript:alert(1)']]], ['storage.cors', ['bucket' => 'media', 'origins' => ['off']]],
        ['storage.cors', ['bucket' => 'media', 'origins' => []]], ['storage.public', ['bucket' => 'media']], ['storage.public', ['bucket' => 'media', 'domain' => 'x.example.com; id']], ['storage.endpoint', ['domain' => 'off']], ['storage.endpoint', ['domain' => '*.example.com']],
    ];
    foreach ($tries as [$id, $in]) { $refused += str_starts_with($bad($id, $in), 'CipiApi\Services\CipiOpsInputException') ? 1 : 0; }
    ok($refused === count($tries), count($tries) . ' values that are not what they should be — a flag, a second command, a quote, a line break, a path, a number out of range, a word that is not on the list: each refused before a command exists (' . $refused . ')');
    ok(str_starts_with($bad('shield.show', ['name' => 'ghost']), 'CipiApi\Services\CipiOpsNotFoundException: App \'ghost\' not found') && str_starts_with($bad('slowlog.digest', ['app' => 'ghost']), 'CipiApi\Services\CipiOpsNotFoundException'), 'an app that is not there: not found, for a path and for a filter');
    ok($cmd('shield.show', ['name' => 'shop', 'extra' => '--yes', 'rules' => '{}']) === "shield 'shop' --json", 'a value the operation does not take is not looked at');
    ok($cmd('shield.apply', ['name' => 'shop', 'rules' => json_decode('{"bots":{},"block":[]}')]) === "shield 'shop' apply '{\"bots\":{},\"block\":[]}'" && $cmd('shield.apply', ['name' => 'shop', 'rules' => '{"bots":{},"block":[]}']) === "shield 'shop' apply '{\"bots\":{},\"block\":[]}'"
        && $cmd('optimizer.tm.set', ['name' => 'shop', 'lang' => 'en', 'entries' => ["It's" => "C'è"]]) === "optimizer 'shop' tm 'en' set '{\"It'\\''s\":\"C'\\''è\"}'", 'JSON goes as it was sent — {} stays an object, a quote is escaped for the shell');

    // What the allowlist never lets through, whatever makes the command.
    $never = ['waf uninstall', 'waf uninstall --yes', 'encryption enable --size=10G', 'encryption unlock', 'encryption status', 'encryption passphrase', 'encryption disable --yes', "ssh port '2222' --now", 'ssh port 2222 --now',
        "ssh port '2222' --minutes=600", 'ssh port confirm', "logs forward syslog 'evil.example.com'", 'logs forward off', "docker add 'x' --compose='/etc'", "docker add 'x' --compose=/srv/app", "docker add 'x' --compose=-", "docker add 'x' --compose=staged2", "docker add 'x' --compose='staged'",
        "docker add 'x' --git='https://github.com/a/b.git' --compose ../x", 'docker add', 'docker stage', 'docker login', 'docker key ', "docker add 'x' --preset=mailpit --file=/etc/shadow", 'docker presets', 'db pitr off --purge --yes', 'db pitr off --restart --purge', "secscan 'shop' scan --scheduled",
        "optimizer 'shop' apply --file=/etc/shadow", "optimizer 'shop' preview '/' --file=/root/x", 'analytics geo update --file=/etc/passwd', 'swap status', 'swappiness 10', 'waf failure maybe', 'nginx real-ip off', 'docker', 'ssh port', "ssh port '2222'", 'ssh port 2222 extra', 'ssh port 80', 'ssh port 2222', 'ssh port move 2222 --now', 'ssh port move 2222 --minutes=5', 'ssh port move 80', "ssh port move '2222'", 'ssh port move',
        'mailer uninstall', 'mailer uninstall --yes', "mailer relay 'smtp.x.com' --user='u' --password='secret'", "mailer relay 'smtp.x.com' --user='u'", "mailer relay 'smtp.x.com' --password-stdin --password='x'", 'mailer', 'mailer online', 'mailer offline',
        'storage uninstall --purge --yes', 'storage uninstall', "storage export 'media' '/tmp/x.tar.gz'", "storage import 'media' '/etc/passwd'", "storage key show 'uploads' --secret", "storage key show 'uploads' --secret --json",
        "storage install --data='/etc'", 'storage install --sha256=00', 'storage', 's3 status --json', 'storage installx'];
    $let = array_values(array_filter($never, fn ($c) => $cli->commandIsPermitted($c)));
    ok($let === [], 'never run, whatever asks: the WAF removed, a disk\'s key, SSH moved in one step, where the logs go, a Docker project from a file of the server, the bases deleted, a file of the server read' . ($let ? ' — let through: ' . implode(' | ', $let) : ''));
    ok($cli->commandIsPermitted('ssh list') && $cli->commandIsPermitted("ssh add 'ssh-ed25519 AAAA'") && $cli->commandIsPermitted("ini set 'memory_limit=512M'") && $cli->commandIsPermitted("cache 'shop' cookies add 'x'"), 'what was allowed before still is');

    // Running one.
    $cli->ran = []; $cli->next = ['output' => "\e[33m[WARN]\e[0m something\n{\"app\":\"shop\",\"waf\":{\"mode\":\"detect\"}}", 'exit_code' => 0, 'success' => true];
    $r = $ops->run('shield.show', ['name' => 'shop']);
    ok($r === ['app' => 'shop', 'waf' => ['mode' => 'detect']] && $cli->ran === ["shield 'shop' --json"], 'run: the command\'s JSON, a warning before it left out');
    $cli->ran = []; $cli->texts = []; $cli->next = ['output' => '{"ok":false,"errors":["web: privileged — never"]}', 'exit_code' => 0, 'success' => true];
    $yml = "services:\n  web:\n    image: nginx\n    privileged: true\n";
    $r = $ops->run('docker.stage', ['service' => 'shop', 'compose' => $yml]);
    ok($r === ['ok' => false, 'errors' => ['web: privileged — never']] && $cli->texts === [$yml] && $cli->ran === ["docker stage 'shop' --json"], 'docker.stage: the compose file to standard input with every line, the reasons it is refused answered as they are');
    $cli->next = ['output' => "line one\n\e[32m✓\e[0m line two", 'exit_code' => 0, 'success' => true];
    ok($ops->run('docker.logs', ['service' => 'mail']) === ['output' => "line one\n✓ line two"], 'a text operation answers its text, without colours');
    $cli->next = ['output' => "[ERROR] The WAF is off for 'shop': cipi shield shop waf detect", 'exit_code' => 1, 'success' => false];
    ok(str_starts_with((string) thrown(fn () => $ops->run('waf.events', ['name' => 'shop'])), "CipiApi\Services\CipiOpsRefusedException: The WAF is off for 'shop'"), 'the CLI saying no is its own exception (422), with its words');
    $cli->next = ['output' => 'not json', 'exit_code' => 0, 'success' => true];
    ok(str_contains((string) thrown(fn () => $ops->run('shield.list', [])), 'did not answer in JSON (Cipi CLI ≥ 6.0.0 required)'), 'an answer that is not JSON: said');
    $oldOps = new CipiApi\Services\CipiOpsService(new FakeCli, $validator, new FakeVersion('5.34.0'), $jobs);
    ok(str_contains((string) thrown(fn () => $oldOps->run('shield.list', [])), 'needs Cipi 6.0.0+') && str_contains((string) thrown(fn () => $oldOps->dispatch('shield.harden', ['name' => 'shop'])), 'Shield needs Cipi 6.0.0+'), 'an older core: refused before anything runs or is queued');
    $cli->texts = []; $cli->next = ['output' => 'saved', 'exit_code' => 0, 'success' => true];
    $secret = new class($cli, $validator, new FakeVersion('6.0.0'), $jobs) extends CipiApi\Services\CipiOpsService {};
    $withInput = new class extends FakeCli { public array $inputs = []; public function runWithInput(string $command, string $input): array { $this->inputs[] = [$command, $input]; return ['output' => 'saved', 'exit_code' => 0, 'success' => true]; } };
    $opsIn = new CipiApi\Services\CipiOpsService($withInput, $validator, new FakeVersion('6.0.0'), $jobs);
    ok($opsIn->run('secscan.wpscan', ['token' => 'abcdefghijklmnop1234']) === ['output' => 'saved'] && $withInput->inputs === [['secscan wpscan-token', 'abcdefghijklmnop1234']] && $withInput->ran === [], 'the WPScan token goes to the command\'s standard input: not on its command line');
    ok($opsIn->run('mailer.relay', ['host' => 'smtp.relay.example.com', 'user' => 'apikey', 'password' => 'p4ss w0rd!']) === ['output' => 'saved'] && end($withInput->inputs) === ["mailer relay 'smtp.relay.example.com' --user='apikey' --password-stdin", 'p4ss w0rd!'] && $withInput->ran === [],
        'a relay\'s password goes to the command\'s standard input too — never on its command line, never in a job');
    $jobs->queued = [];
    $j = $ops->dispatch('pitr.recover', ['name' => 'shop_db', 'ago' => '15m', 'other' => 'x']);
    ok($j->type === 'db-pitr-recover' && $jobs->queued === [['db-pitr-recover', "db pitr recover 'shop_db' --ago='15m' --json", ['name' => 'shop_db', 'ago' => '15m']]], 'a job: its type, its command, and the inputs it was given — nothing else');
    ok(str_starts_with((string) thrown(fn () => $ops->dispatch('shield.show', ['name' => 'shop'])), 'LogicException') && $ops->isJob('shield.apply') && ! $ops->isJob('shield.show'), 'an operation that answers at once is not queued');

    // The routes, the controller, the MCP tools, the documents.
    $routes = (string) file_get_contents($root . '/routes/api.php');
    ok(str_contains($routes, "foreach (CipiOps::all() as \$id => \$op) {") && str_contains($routes, "OpsController::class)") && str_contains($routes, "->defaults('op', \$id)") && str_contains($routes, "->middleware('ability:' . \$op['ability'])")
        && strpos($routes, 'foreach (CipiOps::all()') < strpos($routes, "Route::post('/dbs/{name}/backup'"), 'routes: one for each entry, its ability as middleware, before the routes of a database');
    $ctl = (string) file_get_contents($root . '/src/Http/Controllers/OpsController.php');
    ok(str_contains($ctl, '$request->route(\'op\')') && str_contains($ctl, 'CipiOpsNotFoundException $e') && str_contains($ctl, '], 404)') && str_contains($ctl, '], 422)') && str_contains($ctl, '], 503)') && str_contains($ctl, '], 202)')
        && str_contains($ctl, "if (\$name !== 'op')"), 'the controller: 202 for a job, 404, 422, 503 — and the path wins over the body');
    $mcp = (string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php');
    $tools = array_filter(array_map(fn ($op) => $op['mcp'] ?? null, $all));
    $missing = array_filter($tools, fn ($t) => ! str_contains($mcp, "        {$t}Tool::class,") || ! str_contains($mcp, "use CipiApi\\Mcp\\Tools\\{$t}Tool;") || ! is_file($root . "/src/Mcp/Tools/{$t}Tool.php"));
    preg_match_all('/^        \w+::class,$/m', $mcp, $registered); preg_match('/defaultPaginationLength = (\d+)/', $mcp, $pl);
    ok(count($tools) === 49 && $missing === [] && (int) $pl[1] > count($registered[0]), count($tools) . ' MCP tools, each registered — and the list is longer than the tools are many (' . count($registered[0]) . ' of ' . $pl[1] . ')');
    $scan = (string) file_get_contents($root . '/src/Mcp/Tools/SecscanScanTool.php');
    ok(str_contains($scan, "'profile' => ['quick', 'standard', 'deep'],") && ! str_contains($scan, 'pentest_confirmed') && ! str_contains((string) file_get_contents($root . '/src/Mcp/Tools/DockerAddTool.php'), "'env'"), 'an agent is not given the scan that submits forms');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $undocumented = [];
    foreach ($all as $id => $op) { if (! isset($spec['paths'][$op['route'][1]][strtolower($op['route'][0])])) { $undocumented[] = $id; } }
    $rec = $spec['paths']['/dbs/{name}/pitr/recover']['post'] ?? []; $add = $spec['paths']['/docker/services']['post']['requestBody']['content']['application/json']['schema'] ?? [];
    $stage = $spec['paths']['/docker/staged/{service}']['put']['requestBody']['content']['application/json']['schema'] ?? [];
    ok($undocumented === [] && isset($rec['responses']['202']) && str_contains($rec['description'] ?? '', 'Requires `dbs-manage` ability') && ($add['required'] ?? []) === ['name']
        && ($add['properties']['preset']['enum'] ?? []) === ['mailpit', 'gotenberg', 'rabbitmq', 'mongodb'] && isset($add['properties']['image'], $add['properties']['git'], $add['properties']['staged']) && ! isset($add['properties']['compose'])
        && str_contains($add['description'] ?? '', 'One of preset, image, git, staged') && ($stage['properties']['compose']['maxLength'] ?? 0) === 262144 && ! isset($spec['paths']['/encryption']['put'], $spec['paths']['/encryption']['post'])
        && in_array('Security Scanner', array_column($spec['tags'], 'name'), true), 'OpenAPI: every operation has its path; a Docker service is one of a preset, an image, a repository, a staged file; encryption is read');
    $cl = (string) file_get_contents($root . '/CHANGELOG.md'); $rd = (string) file_get_contents($root . '/README.md');
    ok(str_contains($cl, count($all) . ' operations') && str_contains($cl, 'Never run, whatever asks') && str_contains($rd, '`SecscanScan`') && str_contains($rd, '/api/dbs/{name}/pitr/recover') && str_contains($rd, 'Never from the API, whatever asks'), 'CHANGELOG and README say it: ' . count($all) . ' operations');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps535;

    echo "--- what Laravel's container gives a constructor (1.63.1)\n";
    // Laravel 12 and 13 give a parameter that has a default its default, unless its
    // class is bound: they do not build it. CipiOpsService had `?CipiJobService $jobs = null`
    // and was given null on every server — every Cipi 6 operation that is a job answered 500.
    // A service a class needs is required; a default only where null is meant and handled
    // (an older core that is not asked its version).
    $optional = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (! str_ends_with((string) $file, '.php') || ! preg_match('/function __construct\s*\((.*?)\)\s*(\{|:)/s', (string) file_get_contents((string) $file), $m)) {
            continue;
        }
        if (preg_match_all('/\?\s*([A-Z]\w*)\s+\$(\w+)\s*=\s*null/', $m[1], $params, PREG_SET_ORDER)) {
            foreach ($params as [, $type, $name]) {
                if ($type !== 'Throwable') {
                    $optional[] = basename((string) $file, '.php') . '::$' . $name . ' (' . $type . ')';
                }
            }
        }
    }
    sort($optional);
    $meant = ['CipiAppDeployConfigService::$version (CipiVersionService)', 'CipiAppEnvService::$version (CipiVersionService)', 'CipiDatabaseEnginesCliService::$version (CipiVersionService)',
        'CipiSyncService::$version (CipiVersionService)', 'CipiValidationService::$cipiVersion (CipiVersionService)'];
    ok($optional === $meant, 'no service a class needs is optional — Laravel would give it null: ' . implode(', ', array_diff($optional, $meant) ?: ['none']));
    $opsParams = (new ReflectionClass(CipiApi\Services\CipiOpsService::class))->getConstructor()->getParameters();
    $jobsParam = $opsParams[count($opsParams) - 1];
    ok(! $jobsParam->isDefaultValueAvailable() && (string) $jobsParam->getType() === 'CipiApi\Services\CipiJobService',
        'CipiOpsService: the job service is required, so the container builds it and a job is queued (it was null: 500)');
    $GLOBALS['CFG']['cipi.apps_json'] = $prevApps535;

    echo "\n--- which Cipi this server runs, when the API may not read the file (1.63.2, #651)\n";
    // The file written with a stricter umask than 022: root's alone. The API asks Cipi through
    // its sudoers — `cipi version` (Cipi 6.0.2+), then `cipi status` — and says why it does not know.
    $versionOf = function (string|false $file, bool $exists, array $answers) {
        return new class($file, $exists, $answers) extends CipiApi\Services\CipiVersionService {
            public array $asked = [];

            public function __construct(public string|false $file, public bool $exists, public array $answers) {}

            protected function readFile(): string|false { return $this->file; }

            protected function fileExists(): bool { return $this->exists; }

            protected function askCipi(string $command): string { $this->asked[] = $command; return $this->answers[$command] ?? ''; }
        };
    };
    CipiApi\Services\CipiVersionService::forget();
    $v = $versionOf("6.0.2\n", true, []);
    ok($v->installed() === '6.0.2' && $v->asked === [], 'the file, when it can be read: nothing asked of Cipi');
    CipiApi\Services\CipiVersionService::forget();
    $v = $versionOf(false, true, ['version' => "Cipi v6.0.2\n"]);
    ok($v->installed() === '6.0.2' && $v->asked === ['version'] && $v->atLeast('6.0.0'), 'unreadable: sudo cipi version (Cipi 6.0.2+ sudoers)');
    CipiApi\Services\CipiVersionService::forget();
    $v = $versionOf(false, true, ['status' => "\e[1mServer Status\e[0m\n\n\e[1mSystem\e[0m\n  IP             \e[36m203.0.113.10\e[0m\n  Cipi           \e[36mv6.0.1\e[0m\n"]);
    ok($v->installed() === '6.0.1' && $v->asked === ['version', 'status'], 'unreadable, cipi version not allowed (6.0.1 sudoers): read from sudo cipi status, colours and all');
    $again = $versionOf(false, true, []);
    ok($again->installed() === '6.0.1' && $again->asked === [], 'found once for the request: another service of it asks nothing again');
    CipiApi\Services\CipiVersionService::forget();
    $v = $versionOf(false, true, []);
    $said = '';
    try { $v->require('6.0.0', 'Balancers'); } catch (RuntimeException $e) { $said = $e->getMessage(); }
    ok($v->installed() === null && $v->unreadable() && str_contains($said, 'Balancers needs Cipi 6.0.0+ — the API could not read which Cipi this server runs (/etc/cipi/version is not readable by it)')
        && str_contains($said, 'sudo chmod 644 /etc/cipi/version') && ! str_contains($said, 'unknown Cipi version'),
        'nothing answers: not "an unknown Cipi version" — the file the API cannot read, and how to fix it: ' . $said);
    CipiApi\Services\CipiVersionService::forget();
    $v = $versionOf(false, false, []);
    $said = '';
    try { $v->require('6.0.0', 'Balancers'); } catch (RuntimeException $e) { $said = $e->getMessage(); }
    ok(! $v->unreadable() && str_contains($said, 'this server runs an unknown Cipi version. Run: cipi self-update'), 'no file at all: an unknown version, as before');
    CipiApi\Services\CipiVersionService::forget();
    $v = $versionOf("5.34.0\n", true, []);
    $said = '';
    try { $v->require('6.0.0', 'Balancers'); } catch (RuntimeException $e) { $said = $e->getMessage(); }
    ok(str_contains($said, 'this server runs Cipi 5.34.0. Run: cipi self-update'), 'an older Cipi: said as before');
    CipiApi\Services\CipiVersionService::forget();

    echo "--- a dump downloaded (cipi-sh/cipi#642)\n";
    $dumpsOn = function (?string $core = '6.0.5'): CipiApi\Services\CipiDbDumpService {
        return new class(new FakeVersion($core), new CipiApi\Services\CipiOutputParser()) extends CipiApi\Services\CipiDbDumpService {
            /** @var array{0: string, 1: int} */
            public array $says = ['12345', 0];
            public string $prints = '';
            protected function ask(string $file): array { return $this->says; }
            public function lineOf(string $file, string $flags = ''): string { return parent::line($file, $flags); }
            protected function line(string $file, string $flags = ''): string { return $this->prints; }
        };
    };
    $dumps = $dumpsOn();
    $dump = 'mariadb_shop_20261222_101112.sql.gz';
    $saved = fn (string $path) => "→ Backing up 'shop' (mariadb)...\n✓ Saved: {$path} (58M)";
    $backup = fn (string $path, string $status = 'completed', string $type = 'db-backup', mixed $params = ['name' => 'shop']) => new CipiApi\Models\CipiJob($status, $saved($path), $type, $params, 0);
    ok($dumps->fileOf($backup("/var/log/cipi/backups/{$dump}"), 'shop') === $dump, 'the file is the one the backup says it saved: its name, never its path');
    ok($dumps->fileOf($backup('/var/log/cipi/backups/pgsql_a_b2_20261222_235959.sql.gz', params: ['name' => 'a_b2']), 'a_b2') === 'pgsql_a_b2_20261222_235959.sql.gz', 'a PostgreSQL one');
    ok($dumps->fileOf(null, 'shop') === null && $dumps->fileOf($backup("/var/log/cipi/backups/{$dump}"), 'blog') === null && $dumps->fileOf($backup("/var/log/cipi/backups/{$dump}", params: null), 'shop') === null, 'no job, a backup of another database, a job that does not say which: none');
    ok($dumps->fileOf($backup("/var/log/cipi/backups/{$dump}", 'failed'), 'shop') === null && $dumps->fileOf($backup("/var/log/cipi/backups/{$dump}", 'running'), 'shop') === null && $dumps->fileOf($backup("/var/log/cipi/backups/{$dump}", type: 'db-password'), 'shop') === null, 'a backup that failed or still runs, a job of another type: none');
    $elsewhere = array_filter(['/etc/passwd.sql.gz', "/var/log/cipi/{$dump}", "/var/log/cipi/backups/../{$dump}", "/var/log/cipi/backups/x/{$dump}", '/var/log/cipi/backups/shop.sql.gz', '/var/log/cipi/backups/mariadb_shop_predeploy.sql.gz', "/home/shop/{$dump}"], fn ($path) => $dumps->fileOf($backup($path), 'shop') !== null);
    ok($elsewhere === [], 'a path that is not in the folder of the backups, or not a name `cipi db backup` gives: none');
    ok($dumps->size($dump) === 12345, 'its size, from cipi db read-dump --size');
    $dumps->says = ['', 1]; $gone = $dumps->size($dump); $dumps->says = ['0', 0]; $empty = $dumps->size($dump); $dumps->says = ["[ERROR] x", 0];
    ok($gone === null && $empty === null && $dumps->size($dump) === null, 'no longer there, empty, an answer that is not a number: no size');
    ok($dumps->lineOf($dump) === "sudo -n /usr/local/bin/cipi db read-dump '{$dump}' 2>/dev/null" && $dumps->lineOf($dump, ' --size') === "sudo -n /usr/local/bin/cipi db read-dump '{$dump}' --size 2>/dev/null", 'what it runs: never a password asked, stderr left out');
    $bytes = random_bytes(3 * 1048576 + 17); file_put_contents($GLOBALS['T'] . '/dump', $bytes);
    $dumps->prints = 'cat ' . escapeshellarg($GLOBALS['T'] . '/dump') . '; echo noise >&2';
    $dumps->prints = "( {$dumps->prints} ) 2>/dev/null";
    ob_start(); $dumps->send($dump); $sent = (string) ob_get_clean();
    ok($sent === $bytes, 'the dump goes out byte for byte (3 MB)');
    ok($dumps->maxBytes() === 1024 * 1048576 && $dumps->linkMinutes() === 5, 'by default: 1 GB, 5 minutes');
    $GLOBALS['CFG']['cipi.db_download.link_minutes'] = 600; $long = $dumps->linkMinutes(); $GLOBALS['CFG']['cipi.db_download.link_minutes'] = 0; $short = $dumps->linkMinutes(); unset($GLOBALS['CFG']['cipi.db_download.link_minutes']);
    ok($long === 60 && $short === 1, 'a link lasts from 1 minute to an hour, whatever the configuration says');
    ok(CipiApi\Services\CipiDbDumpService::human(3435973837) === '3.2 GB' && CipiApi\Services\CipiDbDumpService::human(1073741824) === '1 GB' && CipiApi\Services\CipiDbDumpService::human(1500000) === '2 MB', 'sizes in words: 3.2 GB, 1 GB, 2 MB');
    ok(thrown(fn () => $dumpsOn('6.0.5')->requireCore()) === null && str_contains((string) thrown(fn () => $dumpsOn('6.0.4')->requireCore()), 'Downloading a database dump needs Cipi 6.0.5+') && thrown(fn () => $dumpsOn(null)->requireCore()) !== null, 'Cipi 6.0.5 or later: an older one, or an unknown one, is said');
    ok(! (new CipiApi\Services\CipiCliService())->commandIsPermitted("db read-dump '{$dump}'"), 'not a command a job may run: a dump would end up in the jobs table');

    $config = (array) (require $root . '/config/cipi.php');
    $GLOBALS['CFG']['cipi.token_abilities_by_name'] = $config['token_abilities_by_name'];
    $tokenWith = fn (mixed $abilities) => new class($abilities) { public function __construct(public mixed $abilities) {} };
    $userWith = fn (mixed $token) => new class($token) { public function __construct(private mixed $token) {} public function currentAccessToken(): mixed { return $this->token; } };
    $named = fn (mixed $abilities) => CipiApi\Services\CipiNamedAbility::held($userWith($tokenWith($abilities)), 'dbs-download');
    ok($named(['*', 'dbs-download']) && $named(['dbs-manage', 'dbs-download']) && ! $named(['*']) && ! $named(['dbs-manage']) && ! $named([]) && ! $named(null), 'dbs-download: only a token that names it — not one with full access');
    ok(! CipiApi\Services\CipiNamedAbility::held(null, 'dbs-download') && ! CipiApi\Services\CipiNamedAbility::held($userWith(null), 'dbs-download') && ! CipiApi\Services\CipiNamedAbility::held($userWith(new stdClass()), 'dbs-download'), 'no user, no token, a token with no list: no');
    ok(CipiApi\Services\CipiNamedAbility::all() === ['dbs-download'] && array_diff($config['token_abilities_by_name'], array_keys($config['token_abilities'])) === [], 'every ability given by name is in the list cipi api token create reads');

    $audit = CipiApi\Services\CipiAuditTrailService::class; $uuid = '01a29fd5-c948-711a-995f-72088baf6ee7';
    ok($audit::shouldRecord('GET', "/api/dbs/shop/dumps/{$uuid}", 200) && $audit::shouldRecord('POST', "/api/dbs/shop/dumps/{$uuid}/link", 201) && ! $audit::shouldRecord('GET', '/api/dbs/dumps/limits', 200) && ! $audit::shouldRecord('GET', '/api/dbs', 200), 'the audit trail: the link and the download, not the limits');
    $routesD = (string) file_get_contents($root . '/routes/api.php'); $ctl = (string) file_get_contents($root . '/src/Http/Controllers/DbDumpController.php');
    $open = substr($routesD, (int) strrpos($routesD, "Route::prefix('api')"));
    ok(str_contains($routesD, "Route::post('/dbs/{name}/dumps/{job}/link', [DbDumpController::class, 'link'])->middleware('ability:dbs-manage')->whereUuid('job');")
        && str_contains($open, "->middleware(['cipi.audit', 'cipi.ip'])->group(") && ! str_contains($open, 'auth:sanctum') && substr_count($open, 'Route::get(') === 1 && preg_match('/Route::(post|put|delete|patch|any)\(/', $open) === 0
        && str_contains($open, "Route::get('/dbs/{name}/dumps/{job}', [DbDumpController::class, 'download'])->whereUuid('job')"), 'routes: the link with a token; the file outside auth:sanctum, alone there, still audited and held to the IP allowlist');
    ok(! str_contains($routesD, 'ability:dbs-download') && strpos($ctl, 'CipiNamedAbility::held($request->user()') !== false && strpos($ctl, 'hasValidRelativeSignature()') < strpos($ctl, '$this->dumps->send($file)') && str_contains($ctl, 'CipiNamedAbility::on($token'), 'the ability is asked by name — ability: would let full access through — and again when the link is used');
    $specD = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true)['paths'];
    ok(isset($specD['/dbs/dumps/limits']['get'], $specD['/dbs/{name}/dumps/{job}/link']['post']['responses']['409'], $specD['/dbs/{name}/dumps/{job}']['get']['responses']['200']['content']['application/gzip']) && $specD['/dbs/{name}/dumps/{job}']['get']['security'] === []
        && str_contains((string) file_get_contents($root . '/README.md'), '--full-access --abilities=dbs-download'), 'OpenAPI and README say it');
    ok(! str_contains((string) file_get_contents($root . '/src/Mcp/Servers/CipiServer.php'), 'Dump') , 'no MCP tool downloads a dump');

    echo "\n--- the commands that give access to the server (cipi api access-commands, 1.65.0)\n";
    foreach (['Services/CipiPanelAccessService', 'Http/Middleware/EnsureAccessCommands'] as $c) {
        require_once $root . "/src/{$c}.php";
    }
    $accessOf = function (?string $file, ?string $cipi) {
        return new class(new FakeVersion($cipi), $file) extends CipiApi\Services\CipiPanelAccessService {
            public function __construct($version, public ?string $file) { parent::__construct($version); }

            protected function read(): string|false { return $this->file ?? false; }
        };
    };
    $read = fn (?string $file, ?string $cipi = '6.1.0') => array_diff_key($accessOf($file, $cipi)->state(), ['change' => 1]);
    ok($read("on\n") === ['supported' => true, 'enabled' => true, 'chosen' => true], 'on');
    ok($read("off\n") === ['supported' => true, 'enabled' => false, 'chosen' => true], 'off');
    ok($read("on kept\n") === ['supported' => true, 'enabled' => true, 'chosen' => false], 'on kept: what the update left, nobody has chosen');
    foreach ([null, '', "\n", "ON\n", "yes\n", "off kept\n", "only\non\n", "\non\n"] as $f) {
        ok($read($f)['enabled'] === false, 'off, as the core reads it: ' . json_encode($f));
    }
    ok($read(null, '6.0.4') === ['supported' => false, 'enabled' => true, 'chosen' => true] && $read("off\n", null)['enabled'] === true, 'a core before 6.1.0, or one not known: they work as they always did');

    $exec = new class extends CipiApi\Services\CipiCliService {
        public string $line = '';

        protected function shellLine(string $command): string { return $this->line; }
    };
    $caught = function (callable $run): ?CipiApi\Exceptions\AccessCommandsOffException {
        try { $run(); } catch (CipiApi\Exceptions\AccessCommandsOffException $e) { return $e; }

        return null;
    };
    $exec->line = "printf '\\033[0;31m[ERROR]\\033[0m Not from the panel: this gives access to the server, and those commands are off for the panel (cipi api access-commands)\\n  On the server: sudo cipi self-update policy --verify=off --delay=off\\n'; false";
    $e = $caught(fn () => $exec->run('self-update policy --verify=off --json'));
    ok($e !== null && $e->body()['code'] === 'access_commands_off' && $e->body()['command'] === 'sudo cipi self-update policy --verify=off --delay=off' && ! $e instanceof RuntimeException,
        'the refusal of the core, whatever command it is: a 403 of its own, with the command to run on the server');
    $e = $caught(fn () => $exec->runWithInput("backup configure --bucket='b' --secret-stdin --json", 's3cr3t'));
    ok($e !== null && ! str_contains(json_encode($e->body()), 's3cr3t'), 'the same where a secret goes on standard input, which is not said');
    $exec->line = "echo '[ERROR] Invalid IP or CIDR: x'; false";
    ok($caught(fn () => $exec->run("api ip-whitelist add 'x'")) === null && $exec->run("api ip-whitelist add 'x'")['exit_code'] === 1, 'any other refusal: as before');
    $exec->line = "echo 'Not from the panel: this gives access to the server'";
    ok($caught(fn () => $exec->run('app logs read x')) === null, 'the same words in the output of a command that worked are nothing');

    $routes = (string) file_get_contents($root . '/routes/api.php');
    preg_match_all('/Route::(\w+)\(\'([^\']+)\'[^;]*cipi\.access:([a-z-]+)/', $routes, $m, PREG_SET_ORDER);
    $gated = array_map(fn ($r) => strtoupper($r[1]) . ' ' . $r[2], $m);
    ok($gated === ['POST /backups/destinations', 'PUT /backups/destinations/{name}', 'DELETE /backups/destinations/{name}', 'GET /backups/key', 'POST /ssh/keys', 'POST /zt/mesh', 'PUT /zt/mesh/ssh', 'POST /sync/trust', 'POST /sync/push'],
        'the routes refused before anything runs: ' . implode(', ', $gated));
    ok($m !== [] && array_diff(array_column($m, 3), array_keys(CipiApi\Services\CipiPanelAccessService::COMMANDS)) === [], 'each names a command of the list');
    ok(str_contains($routes, "'/zt/mesh/ssh', [ZtMeshController::class, 'ssh'])->middleware('ability:zt-manage')->middleware('cipi.access:mesh-ssh,enabled')"), 'Tailscale SSH is turned off from the panel whatever the switch');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    // /ssh/keys is not in the OpenAPI yet, none of its methods.
    $undocumented = array_filter($gated, function ($g) use ($spec) {
        [$method, $path] = explode(' ', $g);

        return $path !== '/ssh/keys' && ! str_contains($spec['paths'][$path][strtolower($method)]['description'] ?? '', 'access_commands_off');
    });
    ok(isset($spec['paths']['/access-commands']['get']) && $undocumented === [], 'in the OpenAPI: the switch, and the 403 of each' . ($undocumented ? ': ' . implode(', ', $undocumented) : ''));
    $common = @file_get_contents(dirname($root) . '/cipi/lib/common.sh');
    if (is_string($common) && str_contains($common, 'panel_access_guard()')) {
        ok(str_contains($common, 'error "Not from the panel: this gives access to the server') && str_contains($common, 'echo "  On the server: sudo cipi ${1}"'), 'the words looked for are the ones the core says');
    }

    echo "--- Cipi 6.3.0: an app on SQLite or on a database elsewhere, a server without a database server\n";
    $none = new FakeCli; $none->next = ['output' => "\033[0;31m[ERROR]\033[0m No database engines installed. Run: cipi db install mariadb", 'exit_code' => 1, 'success' => false];
    $lister = fn (FakeCli $c, string $v) => new CipiApi\Services\CipiDatabaseListCliService($c, new CipiApi\Services\CipiOutputParser, new FakeVersion($v));
    ok($lister($none, '6.2.0')->list() === [], 'GET /dbs without a database server, on the Cipi that stops there: an empty list, not a 503');
    $none->next = ['output' => '{"databases": [], "local": false}', 'exit_code' => 0, 'success' => true];
    ok($lister($none, '6.3.0')->list() === [], '…and on the one that says it');
    $none->next = ['output' => 'Cannot connect to MariaDB', 'exit_code' => 1, 'success' => false];
    ok(str_contains((string) thrown(fn () => $lister($none, '6.3.0')->list()), 'Cannot connect to MariaDB'), 'a database server that does not answer is still a failure');

    $eng = function (string $v) { $c = new FakeCli; $c->next = ['output' => '{"local": false, "default": "mariadb", "engines": []}', 'exit_code' => 0, 'success' => true]; return (new CipiApi\Services\CipiDatabaseEnginesCliService($c, new CipiApi\Services\CipiOutputParser, new FakeVersion($v)))->list(); };
    ok($eng('6.3.0')['apps_elsewhere'] === true && $eng('6.3.0')['local'] === false && $eng('6.2.0')['apps_elsewhere'] === false, 'engines: apps_elsewhere, whether an app can be made on a database that is not here');

    $v63 = new CipiApi\Services\CipiValidationService(new FakeVersion('6.3.0'));
    $at = fn (array $f, string $kind = 'laravel') => $v63->databaseElsewhere($f, $kind);
    ok($at([]) === ['error' => null, 'flags' => [], 'params' => [], 'secret' => null] && $at(['sqlite' => false, 'db_host' => '', 'db_port' => null], 'custom')['error'] === null
        && (new CipiApi\Services\CipiValidationService(new FakeVersion('5.0.0')))->databaseElsewhere(['db_ssl' => false, 'db_check' => true], 'laravel')['error'] === null, 'none of the fields: nothing, on any type and any Cipi');
    ok($at(['sqlite' => true]) === ['error' => null, 'flags' => ['--sqlite'], 'params' => ['sqlite' => true], 'secret' => null] && $at(['sqlite' => '1'], 'laravel-go')['flags'] === ['--sqlite'], 'sqlite: --sqlite');
    $all = $at(['db_host' => ' db.example.com ', 'db_port' => 3307, 'db_name' => 'shop', 'db_user' => 'shop@app', 'db_password' => "p'w \$x", 'db_ssl' => true, 'db_check' => false]);
    ok($all['error'] === null && $all['secret'] === "p'w \$x" && $all['flags'] === ["--db-host='db.example.com'", "--db-port='3307'", "--db-name='shop'", "--db-user='shop@app'", '--db-password-stdin', "--db-ssl-ca='/etc/ssl/certs/ca-certificates.crt'", '--db-no-check'],
        'db_host: the flags of cipi app create, the password on standard input');
    ok(! str_contains(implode(' ', $all['flags']) . json_encode($all['params']), "p'w") && $all['params'] === ['db_host' => 'db.example.com', 'db_port' => '3307', 'db_name' => 'shop', 'db_user' => 'shop@app', 'db_ssl' => true, 'db_check' => false], '…which is in no flag and in no parameter of the job');
    ok($at(['db_host' => 'db.example.com:5433', 'db_password' => 'x'], 'symfony')['params'] === ['db_host' => 'db.example.com', 'db_port' => '5433'], 'host:port');
    $says = fn (string $words, array $f, string $kind = 'laravel') => str_contains((string) $at($f, $kind)['error'], $words) && $at($f, $kind)['flags'] === [] && $at($f, $kind)['secret'] === null;
    $ext = ['db_host' => 'db.example.com', 'db_password' => 'x'];
    ok($says("goes with 'db_host'", ['db_user' => 'shop']) && $says("goes with 'db_host'", ['db_password' => 'x']) && $says("'db_password' is required", ['db_host' => 'db.example.com']) && $says('exclude each other', $ext + ['sqlite' => true])
        && $says("excludes 'db'", $ext + ['db' => 'x']) && $says("excludes 'db'", ['sqlite' => true, 'no_db' => true]), 'what does not go together is said');
    ok($says('whose .env Cipi writes', $ext, 'custom') && $says('whose .env Cipi writes', ['sqlite' => true], 'node') && $says('not on SQLite', ['sqlite' => true], 'wordpress') && $says('MySQL/MariaDB only', $ext + ['engine' => 'pgsql'], 'wordpress') && $says('MySQL/MariaDB only', $ext + ['db_port' => 5432], 'wordpress')
        && $at($ext, 'wordpress')['error'] === null && $at($ext, 'laravel-rust')['error'] === null, 'by type: not for custom and Node, WordPress on MySQL alone');
    ok($says("Invalid 'db_host'", ['db_host' => 'mysql://db', 'db_password' => 'x']) && $says("Invalid 'db_host'", ['db_host' => '-x', 'db_password' => 'x']) && $says("Invalid 'db_host'", ['db_host' => '$(id)', 'db_password' => 'x']) && $says("Invalid 'db_port'", $ext + ['db_port' => 70000])
        && $says("Invalid 'db_name'", $ext + ['db_name' => 'a b']) && $says("Invalid 'db_user'", $ext + ['db_user' => 'a#b']) && $says("Invalid 'db_user'", $ext + ['db_user' => "a'b"]) && $says("Invalid 'db_password'", ['db_password' => "a\nb"] + $ext) && $says('cannot be written', ['db_password' => "a'\"b"] + $ext, 'wordpress'), 'a wrong value is an answer, not a job that fails');
    ok($says("'db_ssl' is for Laravel", $ext + ['db_ssl' => true], 'symfony') && $says("'db_ssl' is for Laravel", $ext + ['db_ssl' => true, 'engine' => 'pgsql']), 'db_ssl: Laravel on MySQL or MariaDB');
    $old = (new CipiApi\Services\CipiValidationService(new FakeVersion('6.2.0')))->databaseElsewhere($ext, 'laravel');
    ok(str_contains((string) $old['error'], "'db_host' needs Cipi 6.3.0+") && $old['secret'] === null, 'an older Cipi: which one it needs (503)');
    // The flags are the ones the core takes.
    $coreDb = @file_get_contents(dirname($root) . '/cipi/lib/app-db.sh');
    if (is_string($coreDb)) {
        ok(! array_filter(['db_host', 'db_port', 'db_name', 'db_user', 'db_password_stdin', 'db_ssl_ca', 'db_no_check', 'sqlite'], fn ($f) => ! str_contains($coreDb, 'ARG_' . $f)), 'every flag is one the core reads');
    }

    // The secret on its way to the command.
    $pipe = new class extends CipiApi\Services\CipiCliService {
        public string $line = '';
        protected function shellLine(string $command): string { return $this->line . ' 2>&1'; }
    };
    $pipe->line = "sh -c 'read -r l; printf \"%s|\" \"\$l\"; cat; echo; exit 4'";
    ok($pipe->runStreaming("app create --user='x'", fn () => null, "s3 cr\$t\nmore") === ['output' => 's3 cr$tmore|', 'exit_code' => 4, 'success' => false], 'runStreaming with a secret: one line on standard input, then its end');
    $pipe->line = 'false';
    ok($pipe->runStreaming("app create --user='x'", fn () => null, str_repeat('x', 256))['exit_code'] === 1, 'a command that ends before it reads is not an error of ours');
    if (! interface_exists('Illuminate\Contracts\Queue\ShouldBeEncrypted', false)) { eval('namespace Illuminate\Contracts\Queue; interface ShouldBeEncrypted {}'); }
    require_once $root . '/src/Jobs/RunCipiCommand.php';
    require_once $root . '/src/Jobs/RunCipiCommandWithSecret.php';
    $secretJob = new CipiApi\Jobs\RunCipiCommandWithSecret('id', "app create --user='x' --db-password-stdin", 's3cr3t');
    $input = fn (object $j) => (fn () => $this->input())->call($j);
    ok($secretJob instanceof Illuminate\Contracts\Queue\ShouldBeEncrypted && $input($secretJob) === 's3cr3t' && $input(new CipiApi\Jobs\RunCipiCommand('id', 'status')) === null && ! str_contains($secretJob->command, 's3cr3t') && ! str_contains((string) json_encode($secretJob), 's3cr3t'),
        'the job with a secret is encrypted in the queue; the others have none');
    $jobService = (string) file_get_contents($root . '/src/Services/CipiJobService.php');
    ok(str_contains($jobService, 'RunCipiCommandWithSecret::dispatch($job->id, $command, $secret);') && ! preg_match('/CipiJob::create\(\[[^\]]*secret/s', $jobService), '…and its row does not have the secret');

    $actl = (string) file_get_contents($root . '/src/Http/Controllers/AppController.php');
    ok(str_contains($actl, 'array_diff_key($validated, array_flip(CipiValidationService::DB_ELSEWHERE_FIELDS))') && str_contains($actl, "\$validated + \$elsewhere['params'], \$elsewhere['secret'])") && strpos($actl, 'DB_ELSEWHERE_FIELDS))') < strpos($actl, "\$args = ['app create'];"), 'the controller: the fields leave the job\'s parameters before the command is built');
    $mcpCreate = (string) file_get_contents($root . '/src/Mcp/Tools/AppCreateTool.php');
    $spec = json_decode((string) file_get_contents($root . '/public/api-docs/openapi.json'), true);
    $fields = CipiApi\Services\CipiValidationService::DB_ELSEWHERE_FIELDS;
    ok(! array_filter($fields, fn ($f) => ! str_contains($mcpCreate, "'{$f}' => \$schema->") || ! isset($spec['components']['schemas']['AppCreateRequest']['properties'][$f]) || ! str_contains($actl, "'{$f}' => 'nullable|")) && ($spec['components']['schemas']['AppCreateRequest']['properties']['db_password']['writeOnly'] ?? false) === true,
        'every field: in the controller, in the MCP tool, in the OpenAPI');
    $appsFile = $T . '/apps-db-at.json';
    file_put_contents($appsFile, json_encode(['a' => ['db_at' => 'sqlite'], 'b' => ['db_at' => 'external'], 'c' => [], 'd' => ['db_at' => 'x']]));
    $v63at = new class($appsFile) extends CipiApi\Services\CipiValidationService {
        public function __construct(public string $f) {}
        public function getApps(): array { return json_decode((string) file_get_contents($this->f), true); }
    };
    ok(array_map(fn ($n) => $v63at->getDbAt($n), ['a', 'b', 'c', 'd', 'gone']) === ['sqlite', 'external', null, null, null] && substr_count($actl, '$this->validator->getDbAt($name)') === 2 && isset($spec['components']['schemas']['AppShowResponse']['properties']['data']['properties']['db_at']), 'db_at: in the list and in the app');
    ok(str_contains((string) file_get_contents($root . '/README.md'), '`db_password` is required with `db_host`'), 'README');

    echo "\n--- the marketplace (1.67.0, Cipi 6.3.0)\n";
    $mpApps = $T . '/apps-marketplace.json';
    file_put_contents($mpApps, json_encode(['shop' => ['domain' => 'shop.example.com', 'aliases' => ['www.shop.example.com']], 'stats' => ['marketplace' => 'indiestats', 'marketplace_login' => 'ada@example.com'], 'pma' => ['marketplace' => 'phpmyadmin', 'marketplace_login' => '']]));
    $mpValidator = new class($mpApps) extends CipiApi\Services\CipiValidationService {
        public function __construct(public string $f) {}
        public function getApps(): array { return json_decode((string) file_get_contents($this->f), true); }
        public function appExists(string $name): bool { return isset($this->getApps()[$name]); }
    };
    $mpCli = new ScriptCli; $jobs->queued = []; $jobs->secret = null;
    $mp = new CipiApi\Services\CipiOpsService($mpCli, $mpValidator, new FakeVersion('6.3.0'), $jobs);
    $mpCli->by = ['marketplace list --json' => ['output' => '{"apps":[{"id":"boogle","needs":[]},{"id":"hackly","needs":[{"id":"pkg:nmap","name":"Nmap","installed":false}]}]}', 'exit_code' => 0, 'success' => true],
        "marketplace show 'nope' --json" => ['output' => "\033[0;31m[ERROR]\033[0m Nothing called 'nope' in the marketplace", 'exit_code' => 1, 'success' => false]];
    ok($mp->run('marketplace.list', [])['apps'][1]['needs'][0]['name'] === 'Nmap', 'the list, with what each needs');
    ok(str_contains((string) thrown(fn () => $mp->run('marketplace.show', ['id' => 'nope'])), "CipiOpsRefusedException: Nothing called 'nope'"), 'one that is not there: refused, in the words of the core');
    $mp->dispatch('marketplace.install', ['id' => 'indiestats', 'domain' => 'Stats.example.com', 'ssl' => true]);
    ok($jobs->queued[0][1] === "marketplace install 'indiestats' --domain='stats.example.com' --ssl --yes" && $jobs->secret === null, 'installed with a domain alone: ' . $jobs->queued[0][1]);
    $mp->dispatch('marketplace.install', ['id' => 'indiestats', 'domain' => 'stats.example.com', 'user' => 'numbers', 'admin_email' => 'ada@example.com', 'db_host' => 'db.example.com', 'db_port' => 3306, 'db_password' => 'S3cret!pw']);
    ok($jobs->queued[1][1] === "marketplace install 'indiestats' --domain='stats.example.com' --user='numbers' --admin-email='ada@example.com' --db-host='db.example.com' --db-port=3306 --db-password-stdin --yes"
        && $jobs->secret === 'S3cret!pw' && ! str_contains(json_encode($jobs->queued), 'S3cret'), 'on a database elsewhere: its password goes beside the job, not in its command nor in its parameters');
    $mp->dispatch('marketplace.install', ['id' => 'roundcube', 'domain' => 'webmail.example.com', 'imap_host' => 'imap.example.com', 'smtp_host' => 'smtp.example.com:465']);
    ok(array_pop($jobs->queued)[1] === "marketplace install 'roundcube' --domain='webmail.example.com' --imap-host='imap.example.com' --smtp-host='smtp.example.com:465' --yes", 'Roundcube: with the servers of its mail');
    ok(str_contains((string) thrown(fn () => $mp->dispatch('marketplace.install', ['id' => 'indiestats', 'domain' => 'www.shop.example.com'])), "already used by app 'shop'")
        && str_contains((string) thrown(fn () => $mp->dispatch('marketplace.install', ['id' => 'indiestats', 'domain' => 's.example.com', 'user' => 'stats'])), "App 'stats' already exists") && count($jobs->queued) === 2, 'a domain or a name that is taken: an answer, not a job that fails');
    $mpOld = new CipiApi\Services\CipiOpsService($mpCli, $mpValidator, new FakeVersion('6.2.0'), $jobs);
    ok(str_contains((string) thrown(fn () => $mpOld->run('marketplace.list', [])), 'Cipi 6.3.0') && str_contains((string) thrown(fn () => $mpOld->dispatch('marketplace.password', ['name' => 'stats'])), 'Cipi 6.3.0') && ! str_contains((string) thrown(fn () => $mpOld->run('wp.list', [])), 'needs Cipi'), 'on Cipi 6.2.0: needs 6.3.0, and the operations of 6.0.0 do not');
    $JTm = CipiApi\Services\CipiJobTimeout::class; $JAm = CipiApi\Services\CipiJobAbilities::class;
    ok($JTm::forCommand("marketplace install 'hackly' --domain='s.example.com' --yes") === 7200 && $JTm::forCommand("marketplace password 'stats'") === 600 && $JAm::forType('marketplace-install') === 'apps-create' && $JAm::forType('marketplace-password') === 'apps-edit', 'an installation has two hours; each job is read under its own ability');
    $mpOut = "  APP CREATED: numbers\n━━━━\n  Domain:     stats.example.com\n  PHP:        8.6\n  Home:       /home/numbers\n\n  SSH         numbers / SshPw123\n  Database    numbers / DbPw456  (MariaDB)\n\n  Git         public repository, read over https ✓ (no deploy key needed)\n"
        . "\n━━━━\n  \033[0;32m\033[1mIndieStats IS INSTALLED: numbers\033[0m\n━━━━\n  Address:    http://stats.example.com/login\n  Username:   ada@example.com\n  Password:   AdminPw789\n  Shown only now. A new one: cipi marketplace password numbers\n\n  Updates:    cipi deploy numbers\n";
    $prs = new CipiApi\Services\CipiOutputParser; $r = $prs->parse('marketplace-install', $mpOut);
    ok($r['app'] === 'numbers' && $r['ssh']['password'] === 'SshPw123' && $r['database']['password'] === 'DbPw456' && $r['marketplace'] === ['name' => 'IndieStats', 'address' => 'http://stats.example.com/login', 'username' => 'ada@example.com', 'password' => 'AdminPw789'], 'the result: the app as app-create says it, and its administrator');
    $r = $prs->parse('marketplace-install', substr($mpOut, 0, (int) strpos($mpOut, "\n━━━━\n  \033")) . "\n[ERROR] the first deploy did not finish", false);
    ok($r['app'] === 'numbers' && ! isset($r['marketplace']) && $prs->parse('marketplace-install', '[ERROR] Domain is already used', false) === ['error' => 'Domain is already used'], 'stopped halfway: the app, and no administrator; stopped before: the reason');
    ok($prs->parse('marketplace-password', "✓ Password changed\n\n  Address:    https://pma.example.com/\n  Username:   admin\n  Password:   NewPw321  shown only now\n") === ['address' => 'https://pma.example.com/', 'username' => 'admin', 'password' => 'NewPw321'], 'a new password: in the result');
    ok($prs->parse('marketplace-password', "✓ API key changed\n\n  Address:    https://go.example.com\n  API key:    0f8fad5b  shown only now\n") === ['address' => 'https://go.example.com', 'api_key' => '0f8fad5b']
        && $prs->parse('marketplace-install', "  Roundcube IS INSTALLED: webmail\n  Address:    https://webmail.example.com\n\n  Mail:       ssl://imap.example.com:993  tls://smtp.example.com:587\n") === ['app' => 'webmail', 'marketplace' => ['name' => 'Roundcube', 'address' => 'https://webmail.example.com']], 'an API key, or nothing to sign in with: no user name and no password');
    ok($mpValidator->getMarketplace('stats') === ['id' => 'indiestats', 'login' => 'ada@example.com'] && $mpValidator->getMarketplace('pma') === ['id' => 'phpmyadmin', 'login' => null] && $mpValidator->getMarketplace('shop') === null && substr_count($actl, '$this->validator->getMarketplace($name)') === 2
        && isset($spec['components']['schemas']['AppShowResponse']['properties']['data']['properties']['marketplace'], $spec['components']['schemas']['MarketplaceApp']) && ($spec['paths']['/marketplace/{id}/install']['post']['requestBody']['content']['application/json']['schema']['properties']['db_password']['writeOnly'] ?? false), 'marketplace: in the list of the apps and in the app; the OpenAPI');
    $sudoers = @file_get_contents(dirname($root) . '/cipi/lib/cipi-api-sudoers.sh');
    if (is_string($sudoers) && str_contains($sudoers, 'cipi marketplace')) {
        $mpLines = array_filter(['marketplace list --json', 'marketplace show *', 'marketplace install *', 'marketplace password *', 'marketplace update *'], fn ($l) => ! str_contains($sudoers, "/usr/local/bin/cipi {$l},"));
        ok($mpLines === [], 'the core\'s sudoers have each of these commands');
    }

    echo "\n=== {$pass} passed, {$fail} failed ===\n";
    exit($fail === 0 ? 0 : 1);
}
