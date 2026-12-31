<?php

namespace CipiApi\Services;

use CipiApi\Exceptions\AccessCommandsOffException;

class CipiCliService
{
    /**
     * Prefixes for `cipi <command>` strings that {@see CipiJobService} may queue.
     * Must cover every command built for {@see RunCipiCommand} (controllers + MCP tools).
     */
    public const ALLOWED_COMMANDS = [
        'app create',
        'app edit',
        'app delete',
        'app logs read',
        'app suspend',
        'app unsuspend',
        'app artisan',
        'app run',
        'app deploy-config',
        'app env',
        'app webhook recreate',
        'auth create',
        'auth edit',
        'auth show',
        'auth delete',
        'basicauth enable',
        'basicauth disable',
        'basicauth status',
        'deploy ',
        'alias add',
        'alias remove',
        'www add',
        'www force-to-root',
        'www force-from-root',
        'www clear',
        'www status',
        'ssl install',
        'ssl force',
        'db list',
        'db engines',
        'db install',
        'db create',
        'db backup',
        'db restore',
        'db password',
        'php list',
        'php install',
        'ssh list',
        'ssh add',
        'ssh remove',
        'status',
        'service list',
        'service restart',
        'smtp status',
        'smtp configure',
        'smtp enable',
        'smtp disable',
        'smtp test',
        'smtp delete',
        'health list',
        'health set',
        'health unset',
        'health check',
        'api ip-whitelist',
        // Cipi CLI ≥ 5.2.1
        'app fix-permissions',
        // Cipi CLI ≥ 5.2.2
        'search status',
        'search list',
        'search enable',
        'search disable',
        'package list',
        // Cipi CLI ≥ 5.3.0
        'monitor list',
        'zt status',
        // Cipi CLI ≥ 5.3.1 (API sudoers ≥ 5.4.1)
        'redirect set',
        'redirect enable',
        'redirect disable',
        'redirect unset',
        'redirect add',
        'redirect remove',
        'redirect list',
        'proxy add',
        'proxy remove',
        'proxy list',
        // Cipi CLI ≥ 5.4.0 (API sudoers ≥ 5.4.1)
        'node list',
        'node status',
        'node restart',
        // Cipi CLI ≥ 5.5.0 (`app limits` is older; `--disk` is 5.5.0)
        'app limits',
        'ssl dns list',
        'ssl dns set',
        'ssl dns remove',
        // Cipi CLI ≥ 5.25.0: a certificate of the operator's own for an app.
        // It and its private key go on standard input (runWithText,
        // --pem-stdin): never on this command line, never in a job.
        'ssl custom ',
        // Cipi CLI ≥ 5.33.0: the CAs of your own the server trusts (the
        // certificate on standard input, --pem-stdin), and the ACME server
        // new certificates are asked of.
        'ssl trust ',
        'ssl acme ',
        // Cipi CLI ≥ 5.5.0 (API sudoers ≥ 5.5.2): `disk --json`, `disk db --json`
        'disk',
        // Cipi CLI ≥ 5.6.4 (API sudoers ≥ 5.6.4): `yml plan --json`, `yml apply --yes`, `yml auto`
        'yml plan',
        'yml apply',
        'yml auto',
        // Cipi CLI ≥ 5.9.0 (API sudoers ≥ 5.9.0). `deploy --last` and
        // `deploy --history <app>` are covered by 'deploy ' above.
        'node install',
        'node default',
        'node upgrade',
        'node remove',
        'db link',
        'db unlink',
        'backup status --json',
        'backup list --json',
        'backup run --detach',
        'backup verify',
        'backup profile add',
        'backup profile edit',
        'backup profile remove',
        'backup profile enable',
        'backup profile disable',
        'backup destination test',
        // Cipi CLI ≥ 5.18.0: SFTP destinations only (no secret: the key is made
        // on the server). `backup destination add|edit|remove` take S3 secrets.
        // Cipi CLI ≥ 5.19.0: backups set up and managed from the panel. A
        // secret key goes on standard input (runWithInput, --secret-stdin):
        // never on this command line, never in a job.
        'backup configure ',
        'backup destination add ',
        'backup destination edit ',
        'backup destination remove ',
        'backup key show --raw',
        'backup key rotate',
        'backup prune',
        'backup sftp add ',
        'backup sftp edit ',
        'backup sftp key ',
        'backup sftp remove ',
        // Cipi CLI ≥ 5.18.0: how the server updates Cipi (not the update itself).
        'self-update policy --json',
        'self-update policy ',
        // Cipi CLI ≥ 5.10.0 (API sudoers ≥ 5.10.0)
        'app jit',
        // Cipi CLI ≥ 5.28.1: list and add only — `ini disable remove` is the server's.
        'ini disable list ',
        'ini disable add ',
        // Cipi CLI ≥ 6.0.0: the PHP settings of the server and of an app. Never
        // `ini reset` (not here, not in the sudoers); the settings Cipi manages
        // itself or that would run code are refused by DENIED_PATTERNS below, and
        // by the CLI's own catalog for root too.
        'ini list',
        'ini keys --json',
        'ini set ',
        'ini unset ',
        // Cipi CLI ≥ 5.30.0: AWS for an app — SES and S3. Read, install, on and
        // off, sync, rotate. Never `destroy` nor `aws uninstall`: refused by
        // DENIED_PATTERNS below and by the CLI for www-data (`aws uninstall`
        // is not in the sudoers either).
        'aws status',
        'aws policy --json',
        'aws install',
        'aws doctor ',
        'aws mail ',
        'aws storage ',
        'aws keys ',
        'aws database ',
        'aws cache ',
        'aws queues ',
        'aws instances --json',
        // Cipi CLI ≥ 5.31.0: Lambda for a Laravel app. Never `serverless run`
        // (artisan on Lambda) nor `serverless uninstall`: refused by
        // DENIED_PATTERNS below, not in the sudoers either.
        'serverless status',
        'serverless setup',
        'serverless doctor ',
        'serverless logs ',
        'serverless eject ',
        'serverless enable ',
        'serverless disable ',
        'serverless deploy ',
        'serverless env sync ',
        'serverless cutover ',
        'serverless failback ',
        'frankenphp status',
        'frankenphp upgrade',
        // Cipi CLI ≥ 5.11.0 (API sudoers ≥ 5.11.0). Not openmetrics, prune, reset.
        'metrics overview',
        'metrics status',
        'metrics show',
        'metrics uptime',
        'metrics events',
        'metrics retention',
        'metrics probe',
        'metrics enable',
        'metrics disable',
        'metrics heartbeat',
        'basicauth agent',
        // Cipi CLI ≥ 5.12.0 (API sudoers ≥ 5.12.0): every channel and trigger.
        'notification status --json',
        'notification triggers',
        'notification add ',
        'notification update ',
        'notification remove ',
        'notification test ',
        'notification enable ',
        'notification disable ',
        // Cipi CLI ≥ 5.14.0 (API sudoers ≥ 5.14.0): the Firewall tab. Not
        // `firewall deny` (the panel opens ports and blocks addresses), not
        // `crowdsec rescue|refresh`; `crowdsec disable` only with --force,
        // which there skips the question.
        'firewall status --json',
        'firewall allow ',
        'firewall remove ',
        'firewall block ',
        'firewall unblock ',
        'firewall attempts ',
        'ban unban ',
        // Cipi CLI ≥ 5.31.0: one ban lifted (--from=<jail>|crowdsec), where an address is banned.
        'ban lift ',
        'ban check ',
        'crowdsec enable',
        'crowdsec disable --force',
        'crowdsec allow ',
        'crowdsec unallow ',
        // Cipi CLI ≥ 5.32.0 (issue #627): the rescue listener on or off. Not
        // `crowdsec rescue token|rotate`: they print and mail the token.
        'crowdsec rescue on',
        'crowdsec rescue off',
        // Cipi CLI ≥ 5.14.0: optional packages from the closed catalog, with
        // --yes. The CLI refuses a name outside the catalog, and ignores
        // --force and --autoremove from the panel.
        'package install ',
        'package remove ',
        // Cipi CLI ≥ 5.14.0: an app's own nginx directives. Not `nginx edit`
        // (a terminal), nor upgrade and default-server. From sudo the CLI
        // takes --content-b64 only, and a subset of nginx's language.
        'nginx show ',
        'nginx set ',
        'nginx reset ',
        // Cipi CLI ≥ 5.15.0: the visitor's address behind Cloudflare, each
        // with its arguments spelled out (the sudoers have them so too).
        'nginx real-ip status --json',
        'nginx real-ip cloudflare',
        'nginx real-ip refresh',
        'nginx real-ip off --yes',
        // Cipi CLI ≥ 5.22.0: HTTP/2 and HTTP/3 for the whole server, each
        // with its arguments spelled out — no --force (the sudoers have none).
        'nginx http2 status --json',
        'nginx http2 on',
        'nginx http2 off',
        'nginx http3 status --json',
        'nginx http3 on',
        'nginx http3 off',
        // Cipi CLI ≥ 5.23.0: the names held under another app's wildcard, and
        // the guard written again; the Rust toolchain of Laravel Rust apps —
        // read, installed, updated, pruned, an app's build cache removed.
        // Not `rust remove` (the sudoers have none).
        'nginx wildcards --json',
        'nginx wildcards sync',
        'rust status --json',
        'rust install',
        'rust update',
        'rust prune',
        'rust clean ',
        // Cipi CLI ≥ 5.25.0: the Go of Laravel Go apps — read, installed, updated,
        // an app's caches removed. Not `go remove` (the sudoers have none).
        'go status --json',
        'go install',
        'go update',
        'go clean ',
        // Cipi CLI ≥ 5.17.0 (API sudoers ≥ 5.17.0): the nginx page cache of an
        // app; an Octane app's PHP by its number and its restart; how
        // notifications read; Valkey per app. `valkey flush-shared` is spelled
        // out, and what it prints (a password) is never returned.
        'cache --json',
        'cache ',
        'frankenphp php ',
        'frankenphp restart ',
        'notification timezone ',
        'notification server-name ',
        'valkey list --json',
        'valkey isolate ',
        'valkey share ',
        'valkey restart ',
        'valkey flush-shared --yes',
        // Cipi CLI ≥ 5.18.0 (API sudoers ≥ 5.18.0): the mesh network of Zero
        // Trust, each command spelled out as the sudoers have it. From the
        // panel the CLI ignores --force, and refuses a lock or a leave that
        // would cut the caller off. Nothing of Cloudflare's side: `zt status`.
        'zt tailscale enable ',
        'zt tailscale disable --yes',
        'zt tailscale lock ssh --yes',
        'zt tailscale lock http --yes',
        'zt tailscale unlock ssh',
        'zt tailscale unlock http',
        'zt tailscale ssh enable',
        'zt tailscale ssh disable',
        'zt netbird enable ',
        'zt netbird disable --yes',
        'zt netbird lock ssh --yes',
        'zt netbird lock http --yes',
        'zt netbird unlock ssh',
        'zt netbird unlock http',
        // Cipi CLI ≥ 5.18.0: moving apps to another server from the panel. The
        // transfer makes its own passphrase (--auto-passphrase): none goes
        // through here. Not export, import or list: no archive at a path.
        'sync pubkey --raw',
        'sync check ',
        'sync trust ',
        'sync untrust ',
        'sync push ',
        // Cipi CLI ≥ 5.24.0 (API sudoers ≥ 5.24.0): the server's own domain,
        // the Git webhook of an app for every type, and the previews of a
        // branch. Not `preview sweep`: that is the server's cron.
        'server domain status --json',
        'server domain set ',
        'server domain remove --yes',
        'server domain sync',
        'app webhook show ',
        'app webhook auto ',
        'app webhook rotate ',
        'preview list --json',
        'preview list ',
        'preview create ',
        'preview keep ',
        'preview delete ',
        // Cipi CLI ≥ 5.26.0: how an app is doing inside (read-only, --json),
        // and the copy of an app as an app of its own — custom apps included.
        'app status ',
        'app clone ',
        // Cipi CLI ≥ 5.29.0: the SBOM of an app — read-only, on standard
        // output (the CLI refuses --output from www-data).
        'app sbom ',
        // Cipi CLI ≥ 5.30.0: the server's ledger of changes (SSH, cron, the
        // panel itself) and its hash chain — read-only.
        'audit list ',
        'audit verify ',
        // Cipi CLI ≥ 5.34.0: the deploy key of an app — read (--json: the
        // public key only) and made again (--regenerate --yes, --manual when
        // the Git provider is not to be asked); a database server replaced or
        // removed (`db uninstall <server> --plan|--switch|--remove`, with
        // --yes: the client asks first). Deployer's verbosity on a deploy
        // (`deploy <app> -v|-vv|-vvv`) is under 'deploy ' above.
        'app deploy-key ',
        'db uninstall ',
        // Cipi CLI ≥ 6.0.0: what CipiOps runs — each command spelled out there,
        // word by word. The prefixes below let those in; DENIED_PATTERNS keeps
        // out what no entry may ever run, whatever asks: the WAF's removal,
        // a disk's key, SSH moved in one step, where the logs are sent, a
        // Docker image that is not a preset, the deletion of the bases.
        'shield',
        'waf status --json',
        'waf install',
        'waf upgrade',
        'waf restart',
        'waf failure open',
        'waf failure closed',
        'secscan ',
        'balancer ',
        'optimizer ',
        'traffic ',
        'analytics ',
        'swap status --json',
        'swap resize ',
        'swap on',
        'swap off',
        'swap swappiness ',
        'db pitr ',
        'db slowlog ',
        'marketplace list --json',
        'marketplace show ',
        'marketplace install ',
        'marketplace password ',
        'marketplace update ',
        'wp ',
        'docker list --json',
        'docker presets --json',
        'docker install',
        'docker add ',
        'docker stage ',
        'docker key ',
        'docker login ',
        'docker logout ',
        'docker registries',
        'docker show ',
        'docker start ',
        'docker stop ',
        'docker restart ',
        'docker logs ',
        'docker pull ',
        'docker remove ',
        'mailer status --json',
        'mailer check ',
        'mailer install ',
        'mailer port ',
        'mailer access ',
        'mailer on',
        'mailer off',
        'mailer tls',
        'mailer domain ',
        'mailer user ',
        'mailer relay ',
        'mailer test ',
        'mailer queue ',
        'mailer log ',
        'storage status --json',
        'storage install',
        'storage bucket ',
        'storage key ',
        'storage allow ',
        'storage deny ',
        'storage link ',
        'storage unlink ',
        'storage lifecycle ',
        'storage cors ',
        'storage public ',
        'storage endpoint ',
        'encryption status --json',
        'ssh port --json',
        'ssh port confirm --force',
        'ssh port revert',
        'ssh port move ',
        'nginx real-ip sources --json',
        'nginx real-ip proxy ',
        'nginx real-ip tunnel',
        'nginx real-ip fastly',
        'nginx real-ip bunny',
        'nginx real-ip cloudfront',
        'nginx real-ip url ',
        'nginx real-ip proxy-protocol ',
        'logs forward status --json',
        'logs forward test --json',
    ];

    /**
     * Whether the given command string is permitted (matches a whitelisted prefix).
     */
    public function commandIsPermitted(string $command): bool
    {
        return $this->isAllowed($command);
    }

    public function run(string $command): array
    {
        if (! $this->commandIsPermitted($command)) {
            return [
                'output' => "Command not allowed: {$command}",
                'exit_code' => 1,
                'success' => false,
            ];
        }

        $output = [];
        exec($this->shellLine($command), $output, $exitCode);
        if ($exitCode !== 0) {
            AccessCommandsOffException::throwIfSaid(implode("\n", $output));
        }

        return [
            'output' => implode("\n", $output),
            'exit_code' => $exitCode,
            'success' => $exitCode === 0,
        ];
    }

    /**
     * run(), with $input written to the command's standard input — a secret
     * the CLI reads with --secret-stdin. It is never on the command line (ps,
     * logs), never in a job, never in the answer: the CLI does not print it.
     *
     * @return array{output: string, exit_code: int, success: bool}
     */
    public function runWithInput(string $command, string $input): array
    {
        if (! $this->commandIsPermitted($command)) {
            return ['output' => "Command not allowed: {$command}", 'exit_code' => 1, 'success' => false];
        }
        if (! function_exists('proc_open')) {
            return ['output' => 'proc_open is disabled: a secret cannot be handed to the CLI', 'exit_code' => 1, 'success' => false];
        }
        $process = @proc_open($this->shellLine($command), [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return ['output' => 'The CLI could not be started', 'exit_code' => 1, 'success' => false];
        }
        // Quiet: a command that refuses before it reads has closed its end.
        @fwrite($pipes[0], str_replace(["\r", "\n"], '', $input) . "\n");
        @fclose($pipes[0]);
        $buffer = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            AccessCommandsOffException::throwIfSaid($buffer);
        }

        return ['output' => self::asExec($buffer), 'exit_code' => $exitCode, 'success' => $exitCode === 0];
    }

    /**
     * run(), with $text on the command's standard input exactly as it is —
     * every line, blank and newline (runWithInput() takes one line: a secret).
     * For a whole file the CLI writes byte for byte: `cipi app env --stdin`.
     *
     * @return array{output: string, exit_code: int, success: bool}
     */
    public function runWithText(string $command, string $text): array
    {
        if (! $this->commandIsPermitted($command)) {
            return ['output' => "Command not allowed: {$command}", 'exit_code' => 1, 'success' => false];
        }
        if (! function_exists('proc_open')) {
            return ['output' => 'proc_open is disabled: the text cannot be handed to the CLI', 'exit_code' => 1, 'success' => false];
        }
        $process = @proc_open($this->shellLine($command), [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return ['output' => 'The CLI could not be started', 'exit_code' => 1, 'success' => false];
        }
        fwrite($pipes[0], $text);
        fclose($pipes[0]);
        $buffer = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);

        return ['output' => self::asExec($buffer), 'exit_code' => $exitCode, 'success' => $exitCode === 0];
    }

    /**
     * run(), handing what the command has printed so far to $onOutput each
     * time more of it arrives — for a job, whose output can then be read while
     * it runs (a deploy takes minutes). The result is the one run() gives.
     *
     * $input, when there is one, is a secret for the command's standard input,
     * as in runWithInput(): a command that waits for it is never run without.
     *
     * @param  callable(string): void  $onOutput
     */
    public function runStreaming(string $command, callable $onOutput, #[\SensitiveParameter] ?string $input = null): array
    {
        if (! $this->commandIsPermitted($command) || ! function_exists('proc_open')) {
            return $input === null ? $this->run($command) : $this->runWithInput($command, $input);
        }

        $process = @proc_open($this->shellLine($command), ($input === null ? [] : [0 => ['pipe', 'r']]) + [1 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return $input === null ? $this->run($command) : $this->runWithInput($command, $input);
        }
        if ($input !== null) {
            // Quiet: a command that refuses before it reads has closed its end.
            @fwrite($pipes[0], str_replace(["\r", "\n"], '', $input) . "\n");
            @fclose($pipes[0]);
        }

        $buffer = '';
        while (! feof($pipes[1])) {
            $chunk = fread($pipes[1], 8192);
            if ($chunk === false) {
                break;
            }
            if ($chunk !== '') {
                $buffer .= $chunk;
                try {
                    $onOutput($buffer);
                } catch (\Throwable) {
                    // Showing progress must never be what stops the command.
                }
            }
        }
        fclose($pipes[1]);
        $exitCode = proc_close($process);

        return [
            'output' => self::asExec($buffer),
            'exit_code' => $exitCode,
            'success' => $exitCode === 0,
        ];
    }

    /** The command line both run() and runStreaming() execute: stderr with stdout. */
    protected function shellLine(string $command): string
    {
        return 'sudo /usr/local/bin/cipi ' . $command . ' 2>&1';
    }

    /** Output as exec() returns it: no trailing whitespace on a line, no newline after the last. */
    public static function asExec(string $buffer): string
    {
        if ($buffer === '') {
            return '';
        }
        $lines = explode("\n", str_ends_with($buffer, "\n") ? substr($buffer, 0, -1) : $buffer);

        return implode("\n", array_map('rtrim', $lines));
    }

    /**
     * Never run, whatever prefix lets them in: deleting an app's SES identity
     * or bucket, removing AWS or Lambda from the server, and artisan on
     * Lambda stay the server's shell.
     */
    private const DENIED_PATTERNS = [
        '/^aws\s+(mail|storage)\s+\S+\s+destroy(\s|$)/',
        '/^aws\s+uninstall(\s|$)/',
        '/^serverless\s+(run|uninstall)(\s|$)/',
        // Cipi CLI ≥ 6.0.0.
        '/^waf\s+(uninstall|remove)(\s|$)/',
        '/^encryption\s+(?!status --json$)/',
        '/^ssh\s+port\s.*--now/',
        '/^ssh\s+port\s+(?!--json$|confirm --force$|revert$|move (22|[0-9]{4,5})$)/',
        '/^logs\s+forward\s+(?!(status|test) --json$)/',
        // A Docker project from outside is a repository or the file it sent (docker stage): never a file
        // or a folder of the server, never standard input for add.
        '/^docker\s+add\s.*--compose(?!=staged(\s|$))/',
        '/^docker\s+(add|stage|key|login|logout)\s*$/',
        '/^db\s+pitr\s.*--purge/',
        '/^secscan\s+\S+\s+scan\s.*--scheduled/',
        '/^(shield|secscan|balancer|optimizer|traffic|analytics|wp|docker|swap)\s.*--file\b/',
        // The mail service and the storage: removing them, a relay's password on a command
        // line, a bucket to or from a file of the server, a key's secret after it was made,
        // and a folder of the server chosen from outside stay the server's shell.
        '/^(mailer|storage)\s+uninstall(\s|$)/',
        '/^mailer\s+(on|off|tls)\S/',
        '/^mailer\s+relay\s(?!off$)(?!.*\s--password-stdin$)/',
        '/^mailer\s+relay\s.*--password=/',
        '/^storage\s+(export|import)(\s|$)/',
        '/^storage\s+key\s.*--secret\b/',
        '/^storage\s+install./',
        // A setting Cipi manages itself or that would run code, as one of the names
        // given — not an app that happens to be called so (--app='extension').
        '/^ini\s+(set|unset)\s+(\S+\s+)*[\'"]?(open_basedir|disable_functions|auto_prepend_file|auto_append_file|zend_extension|extension|include_path|error_log|session\.save_path|sys_temp_dir|upload_tmp_dir)([=\'"\s]|$)/i',
    ];

    private function isAllowed(string $command): bool
    {
        foreach (self::DENIED_PATTERNS as $denied) {
            if (preg_match($denied, $command) === 1) {
                return false;
            }
        }
        foreach (self::ALLOWED_COMMANDS as $allowed) {
            if (str_starts_with($command, $allowed)) {
                return true;
            }
        }

        return false;
    }
}
