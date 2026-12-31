<?php

namespace CipiApi\Services;

class CipiOutputParser
{
    public function parse(string $type, string $output, bool $success = true): ?array
    {
        $plain = $this->stripAnsi($output);

        $result = match ($type) {
            'app-create' => $this->parseAppCreate($plain),
            'marketplace-install' => $this->parseMarketplaceInstall($plain),
            'marketplace-password' => $this->parseMarketplaceLogin($plain),
            'app-clone' => $this->parseAppClone($plain),
            'app-edit' => $this->parseAppEdit($plain),
            'app-webhook-recreate' => $this->parseAppWebhookRecreate($plain),
            'app-delete' => $this->parseAppDelete($plain),
            'app-suspend' => $this->parseAppSuspend($plain),
            'app-unsuspend' => $this->parseAppUnsuspend($plain),
            'app-deploy' => $this->parseAppDeploy($plain),
            'app-deploy-rollback' => $this->parseAppDeployRollback($plain),
            'app-deploy-unlock' => $this->parseAppDeployUnlock($plain),
            'app-artisan' => $this->parseAppArtisan($plain, $success),
            'app-run' => $this->parseAppRun($plain, $success),
            'alias-create' => $this->parseAliasCreate($plain),
            'alias-delete' => $this->parseAliasDelete($plain),
            'www-add' => $this->parseWwwAdd($plain),
            'www-force-to-root' => $this->parseWwwForce($plain, 'to-root'),
            'www-force-from-root' => $this->parseWwwForce($plain, 'from-root'),
            'www-clear' => $this->parseWwwClear($plain),
            'ssl-install' => $this->parseSslInstall($plain),
            'ssl-force' => $this->parseSslForce($plain),
            'db-create' => $this->parseDbCreate($plain),
            'db-list' => $this->parseDbList($plain),
            'db-engines' => $this->parseDbEngines($plain),
            'db-delete' => $this->parseDbDelete($plain),
            'db-backup' => $this->parseDbBackup($plain),
            'db-restore' => $this->parseDbRestore($plain),
            'db-password' => $this->parseDbPassword($plain),
            'db-install' => $this->parseDbInstall($plain),
            'db-uninstall' => $this->parseDbUninstall($plain),
            'php-install' => $this->parsePhpInstall($plain),
            'php-remove' => $this->parsePhpRemove($plain),
            'service-restart' => $this->parseServiceRestart($plain),
            'basicauth-enable' => $this->parseBasicAuthEnable($plain),
            'basicauth-disable' => $this->parseBasicAuthDisable($plain),
            'basicauth-status' => $this->parseBasicAuthStatus($plain),
            'node-restart' => $this->parseNodeRestart($plain),
            'app-fix-permissions' => $this->parseAppFixPermissions($plain),
            'app-limits' => $this->parseAppLimits($plain),
            'app-jit' => $this->parseAppJit($plain),
            'php-ini-set', 'app-ini-set' => $this->parseIniSet($plain),
            'php-ini-unset', 'app-ini-unset' => $this->parseIniUnset($plain),
            'frankenphp-upgrade' => $this->parseFrankenPhpUpgrade($plain),
            'octane-php' => $this->parseOctanePhp($plain),
            'octane-restart' => $this->parseOctaneRestart($plain),
            'valkey-isolate', 'valkey-share' => $this->parseValkeyMove($plain),
            'package-install' => $this->parsePackageInstall($plain),
            'package-remove' => $this->parsePackageRemove($plain),
            'app-yml-apply' => $this->parseAppYmlApply($plain),
            'preview-create' => $this->parsePreviewCreate($plain),
            'server-domain-set' => $this->parseServerDomainSet($plain),
            'status' => $this->parseStatus($plain),
            default => null,
        };

        if (! $success && $result === null) {
            $result = ['error' => $this->extractErrorMessage($plain)];
        }

        return $result;
    }

    protected function extractErrorMessage(string $text): ?string
    {
        if (preg_match('/\[ERROR\]\s*(.+?)(?:\n|$)/', $text, $m)) {
            return trim($m[1]);
        }
        $lines = array_filter(explode("\n", $text), fn ($l) => trim($l) !== '');
        $last = end($lines);
        return $last ? trim($last) : null;
    }

    public function stripAnsi(string $text): string
    {
        return preg_replace('/\x1b\[[0-9;]*m/', '', $text);
    }

    protected function extractLabel(string $text, string $label): ?string
    {
        if (preg_match('/' . preg_quote($label, '/') . '\s*([^\n]+)/', $text, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    protected function parseAppCreate(string $text): ?array
    {
        $app = null;
        if (preg_match('/APP\s+CREATED:\s*(\S+)/', $text, $m)) {
            $app = trim($m[1]);
        }
        if (! $app) {
            return null;
        }

        $domain = $this->extractLabel($text, 'Domain:');
        $php = $this->extractLabel($text, 'PHP:');
        $home = $this->extractLabel($text, 'Home:');
        // Environment label (Cipi 5.8.0+ prints it; absent on older cores).
        $env = $this->extractLabel($text, 'Env:');

        $sshUser = $sshPassword = null;
        if (preg_match('/SSH\s+(\S+)\s*\/\s*(\S+)/', $text, $m)) {
            $sshUser = $m[1];
            $sshPassword = $m[2];
        }

        $dbUser = $dbPassword = null;
        if (preg_match('/Database\s+(\S+)\s*\/\s*(\S+)/', $text, $m)) {
            $dbUser = $m[1];
            $dbPassword = $m[2];
        }

        $deployKey = null;
        if (preg_match('/(ssh-(?:ed25519|rsa)\s+[A-Za-z0-9+\/=]+\s+\S+)/', $text, $m)) {
            $deployKey = trim($m[1]);
        }

        [$webhook, $token] = $this->parseAppWebhook($text);

        // Asset build (Laravel node_build, Cipi 5.6.0+) or Node app build command.
        $build = null;
        if (preg_match('/^\s*Build:\s*(.+?)\s*(?:\(every deploy[^)]*\))?\s*$/m', $text, $m)) {
            $build = trim($m[1]);
        }

        return array_filter([
            'app' => $app,
            'domain' => $domain,
            'php' => $php,
            'env' => $env,
            'home' => $home,
            'ssh' => ($sshUser || $sshPassword) ? [
                'user' => $sshUser,
                'password' => $sshPassword,
            ] : null,
            'database' => ($dbUser || $dbPassword) ? [
                'user' => $dbUser,
                'password' => $dbPassword,
            ] : null,
            'deploy_key' => $deployKey,
            'webhook' => $webhook,
            'webhook_token' => $token,
            'build' => $build,
            'repository_access' => $this->parseRepositoryAccess($text),
        ], fn ($v) => $v !== null);
    }

    /**
     * `cipi marketplace install`: the app as `cipi app create` says it, and under
     * `marketplace` its name, its address and its administrator. An installation that
     * stopped halfway has the first part alone: the app is there, the rest is not.
     */
    protected function parseMarketplaceInstall(string $text): ?array
    {
        $app = $this->parseAppCreate($text);
        if (! preg_match('/^\s*(.+) IS INSTALLED: (\S+)\s*$/m', $text, $m, PREG_OFFSET_CAPTURE)) {
            return $app;
        }

        return ($app ?? ['app' => $m[2][0]]) + ['marketplace' => ['name' => trim($m[1][0])] + ($this->parseMarketplaceLogin(substr($text, $m[0][1])) ?? [])];
    }

    /** The address, and what `cipi marketplace` prints once to sign in with: a user name and a password, a password alone, or an API key. */
    protected function parseMarketplaceLogin(string $text): ?array
    {
        $out = [];
        foreach (['address' => 'Address', 'username' => 'Username', 'password' => 'Password', 'api_key' => 'API key'] as $key => $label) {
            if (preg_match('/^\s*' . $label . ':\s+(\S+)/m', $text, $m)) {
                $out[$key] = $m[1];
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * The webhook of a new app and its secret, as the summary prints them: on lines of
     * their own, or in "or add it by hand: <url>  (Token: <token>)" when the provider
     * refused it. A URL only, never the words that take its place, and nothing when the
     * core printed none: until 1.65.0 a missing one was made up as
     * https://<domain>/cipi/webhook, the route of cipi/agent, so a custom PHP app
     * was given an address that nothing answers.
     *
     * @return array{0: string|null, 1: string|null}
     */
    protected function parseAppWebhook(string $text): array
    {
        if (preg_match('/^\s*or add it by hand:\s*(https?:\/\/\S+)\s+\((?:Token|Secret):\s*([^\s)]+)\)/m', $text, $m)) {
            return [$m[1], $m[2]];
        }

        $webhook = preg_match('/^[ \t]*Webhook[ \t]+(https?:\/\/\S+)/m', $text, $m) ? $m[1] : null;
        $token = preg_match('/^[ \t]*(?:Token|Secret)[ \t]+(\S+)[ \t]*$/m', $text, $m) ? $m[1] : null;

        return [$webhook, $token];
    }

    /**
     * Whether the app's deploy key can read its repository — the check Cipi
     * 5.6.0+ runs on app create and on app edit --repository / --branch.
     * Null when the output carries no check (older Cipi, no repository).
     *
     * @return array{status: string, branch?: string, error?: string, hint?: string}|null
     */
    protected function parseRepositoryAccess(string $text): ?array
    {
        $access = null;
        if (preg_match("/Repository reachable — branch '([^']+)' found/u", $text, $m)) {
            $access = ['status' => 'ok', 'branch' => $m[1]];
        } elseif (preg_match('/Repository\s+reachable ✓\s*\(branch ([^)]+)\)/u', $text, $m)) {
            $access = ['status' => 'ok', 'branch' => trim($m[1])];
        } elseif (preg_match("/reachable, but it has no branch '([^']+)'/u", $text, $m)) {
            $access = ['status' => 'nobranch', 'branch' => $m[1]];
        } elseif (preg_match('/Cannot read the repository with the deploy key(?::\s*([^\n]+))?/u', $text, $m)
            || preg_match('/Repository\s+not readable with the deploy key/u', $text, $m)) {
            $access = ['status' => 'denied'];
            if (! empty($m[1])) {
                $access['error'] = trim($m[1]);
            }
        }
        if ($access === null) {
            return null;
        }
        if ($access['status'] !== 'ok') {
            // The command Cipi suggests: save or renew the forge token, then
            // refresh the key; or, on an unknown host, trust it / add the key.
            if (preg_match('/(cipi git \S+-token <[^>]+>(?: <[^>]+>)* && cipi git refresh \S+)/', $text, $h)
                || preg_match('/(cipi git \S+-token <[^>]+>(?: <[^>]+>)*)/', $text, $h)
                || preg_match('/(cipi deploy \S+ --trust-host=<host\[:port\]>)/', $text, $h)
                || preg_match('/(cipi app edit \S+ --branch=<name>)/', $text, $h)) {
                $access['hint'] = $h[1];
            }
        }

        return $access;
    }

    /**
     * `cipi app clone`: what app create printed for the clone, the app it is the copy of,
     * and for a custom app the databases made for it — the user of each, and whether it
     * signs in with the source's password or a new one (then in the answer: set it in the
     * clone's files) — and what the copy still names of the source's database.
     */
    protected function parseAppClone(string $text): ?array
    {
        if (! preg_match("/Cloned '([^']+)' → '([^']+)'/u", $text, $m)) {
            return null;
        }
        $out = $this->parseAppCreate($text) ?? [];
        $out['app'] = $m[2];
        $out['cloned_from'] = $m[1];
        $dbs = [];
        if (preg_match_all('/^\s+(\S+): user (\S+), (?:the password of (\S+)|password (\S+) — a new one)/mu', $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $d) {
                $dbs[] = array_filter([
                    'name' => $d[1],
                    'user' => $d[2],
                    'password_of' => ($d[3] ?? '') !== '' ? $d[3] : null,
                    'password' => ($d[4] ?? '') !== '' ? $d[4] : null,
                ], fn ($v) => $v !== null);
            }
        }
        if ($dbs !== []) {
            $out['databases'] = $dbs;
        }
        $warnings = [];
        if (preg_match_all("/^.*(?:Still naming '[^']+'|No file of the copy names|could not be copied|did not finish).*$/mu", $text, $w)) {
            foreach ($w[0] as $line) {
                $warnings[] = trim(preg_replace('/^\W+\s*/u', '', $line));
            }
        }
        if ($warnings !== []) {
            $out['warnings'] = $warnings;
        }

        return $out;
    }

    protected function parseAppEdit(string $text): ?array
    {
        $changes = [];
        if (preg_match_all('/✓\s+(.+?)(?:\n|$)/', $text, $matches)) {
            foreach ($matches[1] as $m) {
                $m = trim($m);
                if (preg_match('/^(\w+)\s*→\s*(.+)$/', $m, $c)) {
                    $changes[strtolower(trim($c[1]))] = trim($c[2]);
                } elseif ($m === 'Repository updated') {
                    $changes['repository'] = 'updated';
                }
            }
        }
        if (str_contains($text, 'Nothing changed')) {
            return ['changes' => [], 'message' => 'Nothing changed'];
        }
        if (empty($changes)) {
            return null;
        }
        $result = ['changes' => $changes];
        if ($access = $this->parseRepositoryAccess($text)) {
            $result['repository_access'] = $access;
        }

        return $result;
    }

    protected function parseAppWebhookRecreate(string $text): ?array
    {
        $url = $this->extractLabel($text, 'WEBHOOK_URL:');
        $token = $this->extractLabel($text, 'WEBHOOK_TOKEN:');
        $id = $this->extractLabel($text, 'WEBHOOK_ID:');
        $rotated = $this->extractLabel($text, 'WEBHOOK_ROTATED:');

        if ($url === null && $token === null && ! str_contains($text, 'Webhook recreated')) {
            return null;
        }

        return array_filter([
            'webhook_url' => $url,
            'webhook_token' => $token,
            'webhook_id' => $id,
            'rotated' => $rotated === 'true' || $rotated === '1',
            'recreated' => true,
        ], fn ($v) => $v !== null);
    }

    protected function parseDbInstall(string $text): ?array
    {
        if (preg_match('/(MariaDB|PostgreSQL)\s+installed/i', $text, $m)) {
            return ['engine' => str_contains(strtolower($m[1]), 'postgre') ? 'pgsql' : 'mariadb', 'installed' => true];
        }
        if (preg_match('/already installed/i', $text)) {
            return ['installed' => true, 'message' => 'Already installed'];
        }

        return null;
    }

    /**
     * `cipi db uninstall <server> --remove|--switch --yes --json` (Cipi
     * 5.34.0): the steps come first (the CLI prints them on standard error,
     * and a job keeps both), the answer is the JSON object at the end.
     * `action` is removed, switched or unchanged. Null when there is none: a
     * refusal, read as the error it is.
     */
    protected function parseDbUninstall(string $text): ?array
    {
        $d = CipiSslCaService::lastJson(trim($text));
        if (! is_array($d) || ! is_string($d['action'] ?? null) || ! is_string($d['engine'] ?? null)) {
            return null;
        }
        $str = fn (string $k): ?string => is_string($d[$k] ?? null) && $d[$k] !== '' ? $d[$k] : null;
        $strings = fn (string $k): array => array_values(array_filter((array) ($d[$k] ?? []), fn ($v) => is_string($v) && $v !== ''));
        $result = [
            'engine' => $d['engine'],
            'action' => $d['action'],
            'server' => $str('server'),
            'installed' => (bool) ($d['installed'] ?? false),
        ];
        if ($d['action'] !== 'removed') {
            return $result + ['from' => $str('from')];
        }

        return $result + [
            'databases' => $strings('databases'),
            'dumps' => $str('dumps'),
            'data_kept' => $str('data_kept'),
            'apps_local' => $strings('apps_local'),
            'apps_elsewhere' => $strings('apps_elsewhere'),
            'default' => $str('default'),
            'engines' => $strings('engines'),
        ];
    }

    /** `cipi package install <id> --yes` (Cipi 5.14.0): which entry, and whether it was already there. */
    protected function parsePackageInstall(string $text): ?array
    {
        // An upstream entry names its version: "✓ sec-nuclei 3.11.1 installed".
        if (preg_match('/✓\s+([a-z0-9-]+)(?:\s+(\d[\w.+-]*))? is already installed/u', $text, $m)) {
            return array_filter(['package' => $m[1], 'version' => $m[2] ?? null, 'installed' => true, 'already' => true], fn ($v) => $v !== null && $v !== '');
        }
        if (preg_match('/✓\s+([a-z0-9-]+)(?:\s+(\d[\w.+-]*))? installed(?:\s+—\s+(\S+) available)?/u', $text, $m)) {
            $missing = preg_match('/Installed, but these are missing:\s*(.+)/u', $text, $mm) ? preg_split('/\s+/', trim($mm[1])) : [];
            $result = ['package' => $m[1], 'installed' => true, 'already' => false,
                'binaries' => isset($m[3]) && $m[3] !== '' ? explode(',', $m[3]) : [], 'missing' => $missing];
            if (($m[2] ?? '') !== '') {
                $result['version'] = $m[2];
            }

            return $result;
        }
        if (preg_match('/\[WARN\]\s+Installed, but these are missing:\s*(.+)/u', $text, $m)) {
            return ['installed' => true, 'already' => false, 'binaries' => [], 'missing' => preg_split('/\s+/', trim($m[1]))];
        }

        return null;
    }

    /** `cipi package remove <id> --yes` (Cipi 5.14.0): removed, not there, or libraries other packages still use. */
    protected function parsePackageRemove(string $text): ?array
    {
        if (preg_match('/✓\s+([a-z0-9-]+) removed/u', $text, $m)) {
            $removed = preg_match('/Purging what only \S+ needed:\s+(.+?)\.\.\./u', $text, $mm) || preg_match('/Purging\s+(.+?)\.\.\./u', $text, $mm)
                ? preg_split('/\s+/', trim($mm[1])) : [];

            return ['package' => $m[1], 'removed' => true, 'apt' => $removed];
        }
        if (preg_match('/([a-z0-9-]+): other packages still use these libraries/u', $text, $m)) {
            return ['package' => $m[1], 'removed' => false, 'still_needed' => true];
        }
        if (preg_match('/([a-z0-9-]+) is not installed/u', $text, $m)) {
            return ['package' => $m[1], 'removed' => false, 'still_needed' => false];
        }

        return null;
    }

    protected function parsePhpInstall(string $text): ?array
    {
        if (preg_match('/PHP\s+(\d+\.\d+)\s+installed/i', $text, $m)) {
            return ['version' => $m[1], 'installed' => true];
        }
        if (preg_match('/PHP\s+(\d+\.\d+)\s+already installed/i', $text, $m)) {
            return ['version' => $m[1], 'installed' => true, 'message' => 'Already installed'];
        }

        return null;
    }

    protected function parsePhpRemove(string $text): ?array
    {
        if (preg_match('/PHP\s+(\d+\.\d+)\s+removed/i', $text, $m)) {
            return ['version' => $m[1], 'removed' => true];
        }

        return null;
    }

    protected function parseServiceRestart(string $text): ?array
    {
        $restarted = [];
        if (preg_match_all('/✓\s+(\S+)\s+(?:restarted|reloaded)/i', $text, $m)) {
            $restarted = $m[1];
        }
        if ($restarted === [] && preg_match('/(\S+)\s+(?:restarted|reloaded)/i', $text, $m)) {
            $restarted = [$m[1]];
        }

        return $restarted !== [] ? ['restarted' => array_values($restarted)] : null;
    }

    /** `cipi preview create`: the two lines it ends with, for whoever started it. */
    protected function parsePreviewCreate(string $text): ?array
    {
        if (! preg_match('/^\s*PREVIEW_NAME:\s*(\S+)\s*$/m', $text, $name)) {
            return null;
        }
        preg_match('/^\s*PREVIEW_URL:\s*(\S+)\s*$/m', $text, $url);

        return array_filter([
            'preview' => $name[1],
            'url' => $url[1] ?? null,
        ], fn ($v) => $v !== null);
    }

    /** `cipi server domain set`: the domain, where webhooks answer, and whether it has its certificate. */
    protected function parseServerDomainSet(string $text): ?array
    {
        if (! preg_match('/Server domain:\s*\*\.(\S+)/', $text, $m)) {
            return null;
        }

        return [
            'domain' => $m[1],
            'webhooks' => 'https://webhooks.' . $m[1] . '/<app>',
            'certificate' => (bool) preg_match('/Certificate installed for \S+|Certificate for \S+ already installed/', $text),
        ];
    }

    protected function parseAppDelete(string $text): ?array
    {
        if (preg_match("/'([^']+)'\s+deleted/", $text, $m)) {
            return ['app' => $m[1], 'deleted' => true];
        }
        return null;
    }

    protected function parseAppSuspend(string $text): ?array
    {
        if (preg_match('/unsuspend/i', $text)) {
            return null;
        }
        if (preg_match('/suspend(?:ed)?/i', $text)) {
            $app = null;
            if (preg_match("/'([^']+)'\s+suspended/i", $text, $m)) {
                $app = $m[1];
            }
            return array_filter([
                'app' => $app,
                'suspended' => true,
            ], fn ($v) => $v !== null);
        }
        return null;
    }

    protected function parseAppUnsuspend(string $text): ?array
    {
        if (preg_match('/unsuspend(?:ed)?/i', $text) || preg_match('/restored/i', $text)) {
            $app = null;
            if (preg_match("/'([^']+)'\s+(?:unsuspended|restored)/i", $text, $m)) {
                $app = $m[1];
            }
            return array_filter([
                'app' => $app,
                'suspended' => false,
            ], fn ($v) => $v !== null);
        }
        return null;
    }

    protected function parseAppArtisan(string $text, bool $success): array
    {
        return [
            'success' => $success,
            'output_preview' => mb_substr(trim($text), 0, 500),
        ];
    }

    protected function parseAppRun(string $text, bool $success): array
    {
        return [
            'success' => $success,
            'output_preview' => mb_substr(trim($text), 0, 500),
        ];
    }

    protected function parseAppDeploy(string $text): ?array
    {
        if (preg_match('/deployed\s+successfully/i', $text)) {
            $app = null;
            if (preg_match("/'([^']+)'\s+deployed/i", $text, $m)) {
                $app = $m[1];
            }

            return array_filter([
                'app' => $app,
                'deployed' => true,
            ], fn ($v) => $v !== null);
        }

        return null;
    }

    protected function parseAppDeployRollback(string $text): ?array
    {
        if (preg_match('/rollback\s+completed/i', $text) || preg_match('/rolled\s+back/i', $text)) {
            $app = null;
            if (preg_match("/'([^']+)'\s+rolled\s+back/i", $text, $m)) {
                $app = $m[1];
            }

            return array_filter([
                'app' => $app,
                'rolled_back' => true,
            ], fn ($v) => $v !== null);
        }

        return null;
    }

    protected function parseAppDeployUnlock(string $text): ?array
    {
        // Cipi 5.13.0: --unlock also resumes the automatic deploys of a
        // commit that failed ("Automatic deploys resumed — commit <sha> …").
        $resumed = null;
        if (preg_match('/automatic\s+deploys\s+resumed(?:\s+—\s+commit\s+([0-9a-f]{7,64}))?/iu', $text, $r)) {
            $resumed = ($r[1] ?? '') !== '' ? $r[1] : true;
        }
        $unlocked = preg_match('/deploy\s+unlocked/i', $text) || preg_match('/unlock\s+completed/i', $text);
        if ($unlocked || $resumed !== null) {
            $app = null;
            if (preg_match("/'([^']+)'\s+(?:deploy\s+)?unlocked/i", $text, $m)) {
                $app = $m[1];
            }

            return array_filter([
                'app' => $app,
                'unlocked' => (bool) $unlocked,
                'resumed' => $resumed !== null ? true : null,
                'resumed_commit' => is_string($resumed) ? $resumed : null,
            ], fn ($v) => $v !== null);
        }

        return null;
    }

    protected function parseNodeRestart(string $text): ?array
    {
        if (preg_match("/'([^']+)'\s+restarted\s+with\s+no\s+downtime/i", $text, $m)) {
            return ['app' => $m[1], 'restarted' => true];
        }
        if (preg_match("/'([^']+)'\s+is served by nginx/i", $text, $m)) {
            return ['app' => $m[1], 'restarted' => false, 'note' => 'spa/static app — no Node process to restart'];
        }

        return null;
    }

    protected function parseAppFixPermissions(string $text): ?array
    {
        if (preg_match("/Permissions restored for\s+(\S+)/i", $text, $m)) {
            return ['app' => trim($m[1], "'\""), 'fixed' => true];
        }

        return null;
    }

    /**
     * `cipi ini set`: what was written (`✓ memory_limit = 512M  (server-wide, FPM + CLI)`,
     * `✓ max_input_vars = 5000  (app 'shop')`), what was raised with it so that it
     * takes effect (`post_max_size was 8M, below upload_max_filesize=64M — raising it
     * to 64M as well.`), and which PHP-FPM restarted.
     */
    protected function parseIniSet(string $text): ?array
    {
        if (! preg_match_all("/^\\s*✓\\s+([a-z][a-z0-9_.]*) = (\\S+)\\s+\\((server-wide, FPM \\+ CLI|app '([^']+)')\\)/mu", $text, $set, PREG_SET_ORDER)) {
            return null;
        }
        $result = ['scope' => 'server', 'settings' => [], 'raised' => [], 'restarted' => []];
        foreach ($set as $m) {
            $result['settings'][$m[1]] = $m[2];
            if (($m[4] ?? '') !== '') {
                $result['scope'] = 'app';
                $result['app'] = $m[4];
            }
        }
        if (preg_match_all('/([a-z][a-z0-9_.]*) was (\\S+), below [a-z0-9_.]+=\\S+ — raising it to (\\S+) as well/u', $text, $raised, PREG_SET_ORDER)) {
            foreach ($raised as $m) {
                $result['raised'][$m[1]] = $m[3];
            }
        }
        if (preg_match_all('/php([0-9]\\.[0-9])-fpm restarted/', $text, $fpm)) {
            $result['restarted'] = array_values(array_unique($fpm[1]));
        }

        return $result;
    }

    /**
     * `cipi ini unset`: the names taken back (`✓ memory_limit removed server-wide — …`,
     * `✓ max_input_vars removed for 'shop' — …`).
     */
    protected function parseIniUnset(string $text): ?array
    {
        if (! preg_match_all("/^\\s*✓\\s+([a-z][a-z0-9_.]*) removed (server-wide|for '([^']+)')/mu", $text, $unset, PREG_SET_ORDER)) {
            return null;
        }
        $result = ['scope' => 'server', 'unset' => [], 'restarted' => []];
        foreach ($unset as $m) {
            $result['unset'][] = $m[1];
            if (($m[3] ?? '') !== '') {
                $result['scope'] = 'app';
                $result['app'] = $m[3];
            }
        }
        if (preg_match_all('/php([0-9]\\.[0-9])-fpm restarted/', $text, $fpm)) {
            $result['restarted'] = array_values(array_unique($fpm[1]));
        }

        return $result;
    }

    protected function parseAppJit(string $text): ?array
    {
        if (preg_match("/JIT on for '([^']+)' \\(mode=([a-z]+), buffer=([0-9]+[MG])\\)/", $text, $m)) {
            return ['app' => $m[1], 'enabled' => true, 'mode' => $m[2], 'buffer' => $m[3]];
        }
        if (preg_match("/JIT (?:is already )?off for '([^']+)'/", $text, $m)) {
            return ['app' => $m[1], 'enabled' => false];
        }
        if (preg_match("/JIT is already on for '([^']+)' \\(mode=([a-z]+), buffer=([0-9]+[MG])\\)/", $text, $m)) {
            return ['app' => $m[1], 'enabled' => true, 'mode' => $m[2], 'buffer' => $m[3]];
        }

        return null;
    }

    /**
     * One entry per app the upgrade looked at: moved (with the build), up to
     * date, rolled back, or left on its PHP minor because the release is on
     * another one.
     */
    protected function parseFrankenPhpUpgrade(string $text): ?array
    {
        $apps = [];
        if (preg_match_all("/'([a-z][a-z0-9]{2,31})' runs FrankenPHP ([0-9.]+) on PHP ([0-9.]+)/", $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $apps[$m[1]] = ['result' => 'upgraded', 'frankenphp' => $m[2], 'php' => $m[3]];
            }
        }
        if (preg_match_all("/'([a-z][a-z0-9]{2,31})' is up to date \\(([^)]+)\\)/", $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $apps[$m[1]] ??= ['result' => 'up-to-date', 'build' => $m[2]];
            }
        }
        if (preg_match_all("/FrankenPHP ([0-9.]+) is out and carries PHP ([0-9.]+); '([a-z][a-z0-9]{2,31})' is on PHP ([0-9.]+)/", $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $apps[$m[3]]['available_on_other_php'] = ['frankenphp' => $m[1], 'php' => $m[2]];
            }
        }
        $rolledBack = [];
        if (preg_match_all("/Octane did not come up on (\\S+) — back to (\\S+)/", $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $rolledBack[] = ['tried' => $m[1], 'back_to' => $m[2]];
            }
        }
        if ($apps === [] && $rolledBack === []) {
            return null;
        }

        return ['apps' => $apps, 'rolled_back' => $rolledBack];
    }

    /**
     * `cipi frankenphp php <app> X.Y`: the app on one PHP, with the build
     * Octane runs — or already there, or left where it was.
     */
    protected function parseOctanePhp(string $text): ?array
    {
        if (preg_match("/'([a-z][a-z0-9]{2,31})' is on PHP ([0-9.]+): Octane on (\\S+?),/", $text, $m)) {
            return ['app' => $m[1], 'php' => $m[2], 'build' => $m[3], 'changed' => true];
        }
        if (preg_match("/'([a-z][a-z0-9]{2,31})' is on PHP ([0-9.]+) already — Octane on (\\S+?),/u", $text, $m)) {
            return ['app' => $m[1], 'php' => $m[2], 'build' => $m[3], 'changed' => false];
        }
        if (preg_match("/'([a-z][a-z0-9]{2,31})' was not moved: it stays on PHP ([0-9.]+)/", $text, $m)) {
            return ['app' => $m[1], 'php' => $m[2], 'changed' => false, 'error' => $this->extractErrorMessage($text)];
        }

        return null;
    }

    protected function parseOctaneRestart(string $text): ?array
    {
        if (preg_match('/([a-z][a-z0-9]{2,31})-octane restarted and answering/', $text, $m)) {
            return ['app' => $m[1], 'restarted' => true];
        }
        if (preg_match('/([a-z][a-z0-9]{2,31})-octane is stopped/', $text, $m)) {
            return ['app' => $m[1], 'restarted' => false, 'stopped' => true];
        }

        return null;
    }

    /**
     * `cipi valkey isolate <app>|--all` and `share <app>`: each app that moved
     * (its port and the keys copied, never a password) and the ones left where
     * they were.
     */
    protected function parseValkeyMove(string $text): ?array
    {
        $moved = [];
        if (preg_match_all('/([a-z][a-z0-9]{2,31}): own Valkey on 127\\.0\\.0\\.1:([0-9]+)(?: — ([0-9]+) key\\(s\\) copied)?/u', $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $moved[] = ['app' => $m[1], 'uses' => 'own', 'port' => (int) $m[2], 'keys_copied' => isset($m[3]) ? (int) $m[3] : null];
            }
        }
        if (preg_match_all('/([a-z][a-z0-9]{2,31}): back on the shared Valkey \\(127\\.0\\.0\\.1:([0-9]+)\\)/', $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $moved[] = ['app' => $m[1], 'uses' => 'shared', 'port' => (int) $m[2], 'keys_copied' => null];
            }
        }
        $left = [];
        if (preg_match('/Left on the shared instance:((?: [a-z][a-z0-9]{2,31})+)/', $text, $m)) {
            $left = preg_split('/\\s+/', trim($m[1])) ?: [];
        }
        if ($moved === [] && $left === []) {
            return null;
        }

        return [
            'moved' => $moved,
            'left' => array_values($left),
            // Nobody left on it: its old keys and the password every app saw can go.
            'shared_can_be_flushed' => str_contains($text, 'No app uses the shared instance any more'),
        ];
    }

    protected function parseAppLimits(string $text): ?array
    {
        $result = [];
        if (preg_match("/Limits updated for\s+'([^']+)'/", $text, $m)) {
            $result['app'] = $m[1];
            $result['limits_updated'] = true;
        }
        if (preg_match("/Disk limit for\s+'([^']+)':\s*([0-9.]+)\s*GB/", $text, $m)) {
            $result['app'] = $m[1];
            $result['disk_limit_gb'] = $m[2] + 0;
        } elseif (preg_match("/Disk limit removed for\s+'([^']+)'/", $text, $m)) {
            $result['app'] = $m[1];
            $result['disk_limit_gb'] = null;
        }
        if (preg_match('/It (already )?uses\s+([0-9.]+)\s*GB(?: now)?\s*\((\d+)%\)/', $text, $m)) {
            $result['disk_used_gb'] = $m[2] + 0;
            $result['disk_percent'] = (int) $m[3];
            $result['over_limit'] = $m[1] !== '';
        }

        return $result !== [] ? $result : null;
    }

    /**
     * `cipi yml apply <app> --yes` (Cipi CLI ≥ 5.6.4). The outcome is always set,
     * failed runs included: blocked, invalid and no-file exit 1 but still say why.
     */
    protected function parseAppYmlApply(string $text): ?array
    {
        $result = ['app' => null, 'outcome' => null, 'applied' => 0, 'failed' => 0, 'failures' => [], 'blockers' => [], 'errors' => []];

        if (preg_match('/Applied (\d+) change\(s\), (\d+) failed/', $text, $m)) {
            $result['outcome'] = 'partial';
            $result['applied'] = (int) $m[1];
            $result['failed'] = (int) $m[2];
        } elseif (preg_match('/Applied (\d+) change\(s\) from cipi\.yml/', $text, $m)) {
            $result['outcome'] = 'applied';
            $result['applied'] = (int) $m[1];
        } elseif (preg_match('/Nothing to do — the server already matches cipi\.yml/u', $text)) {
            $result['outcome'] = 'unchanged';
        } elseif (preg_match('/Nothing was applied — resolve the blocking items/u', $text)) {
            $result['outcome'] = 'blocked';
        } elseif (preg_match('/cipi\.yml is not valid/', $text)) {
            $result['outcome'] = 'invalid';
        } elseif (preg_match("/No cipi\.yml found for '([^']+)'/", $text, $m)) {
            $result['outcome'] = 'no-file';
            $result['app'] = $m[1];
        }

        if (preg_match("/Plan for '([^']+)'/", $text, $m)) {
            $result['app'] = $m[1];
        }
        if (preg_match_all('/^(?:\[ERROR\])?\s*failed:\s*(.+)$/m', $text, $m)) {
            $result['failures'] = array_map('trim', $m[1]);
        }
        if ($result['outcome'] === 'blocked' && preg_match_all('/^\s*✗\s*(.+)$/mu', $text, $m)) {
            $result['blockers'] = array_map('trim', $m[1]);
        }
        if ($result['outcome'] === 'invalid') {
            // The validator's messages follow the header, indented by four spaces.
            $after = preg_split('/cipi\.yml is not valid[^\n]*\n/', $text, 2)[1] ?? '';
            foreach (explode("\n", $after) as $line) {
                if (! preg_match('/^ {4}(\S.*)$/', $line, $m)) {
                    break;
                }
                $result['errors'][] = trim($m[1]);
            }
        }
        if ($result['outcome'] === null) {
            $error = $this->extractErrorMessage($text);
            if ($error === null) {
                return null;
            }
            $result['errors'][] = $error;
        }

        return $result;
    }

    protected function parseAliasCreate(string $text): ?array
    {
        if (preg_match("/'([^']+)'\s+added\s+to\s+'([^']+)'/", $text, $m)) {
            return ['alias' => $m[1], 'app' => $m[2]];
        }
        return null;
    }

    protected function parseAliasDelete(string $text): ?array
    {
        if (preg_match("/'([^']+)'\s+removed\s+from\s+'([^']+)'/", $text, $m)) {
            return ['alias' => $m[1], 'app' => $m[2]];
        }
        return null;
    }

    protected function parseWwwAdd(string $text): ?array
    {
        if (preg_match("/'([^']+)'\s+added\s+to\s+'([^']+)'/", $text, $m)) {
            return ['alias' => $m[1], 'app' => $m[2]];
        }
        if (preg_match("/'([^']+)'\s+is already configured for\s+'([^']+)'/", $text, $m)) {
            return ['alias' => $m[1], 'app' => $m[2], 'already_configured' => true];
        }

        return null;
    }

    protected function parseWwwForce(string $text, string $mode): ?array
    {
        if (preg_match('/WWW\s+redirect:\s*(\S+)\s*→\s*(\S+)/u', $text, $m)
            || preg_match('/WWW\s+redirect:\s*(\S+)\s*->\s*(\S+)/', $text, $m)) {
            return [
                'redirect' => $mode,
                'from' => trim($m[1]),
                'to' => trim($m[2]),
            ];
        }

        return null;
    }

    protected function parseWwwClear(string $text): ?array
    {
        if (preg_match("/WWW\s+redirect\s+cleared\s+for\s+'([^']+)'/i", $text, $m)) {
            return ['app' => $m[1], 'redirect' => null, 'cleared' => true];
        }
        if (preg_match("/No www redirect configured for\s+'([^']+)'/i", $text, $m)) {
            return ['app' => $m[1], 'redirect' => null, 'cleared' => false];
        }

        return null;
    }

    protected function parseSslInstall(string $text): ?array
    {
        if (preg_match('/SSL\s+installed\s+for\s+(\S+)\s+via\s+DNS-01\s+\(([^,)]+),\s*account\s+([^)]+)\)/', $text, $m)) {
            return [
                'domain' => trim($m[1]),
                'installed' => true,
                'force_https' => true,
                'challenge' => 'dns-01',
                'dns' => trim($m[2]),
                'account' => trim($m[3]),
            ];
        }
        if (preg_match('/SSL\s+installed\s+for\s+(\S+)/', $text, $m)) {
            return ['domain' => trim($m[1]), 'installed' => true, 'force_https' => true, 'challenge' => 'http-01'];
        }
        return null;
    }

    protected function parseSslForce(string $text): ?array
    {
        if (preg_match('/HTTP\s*→\s*HTTPS\s+redirect\s+enabled\s+for\s+(\S+)/u', $text, $m)
            || preg_match('/HTTP\s*->\s*HTTPS\s+redirect\s+enabled\s+for\s+(\S+)/', $text, $m)
            || preg_match('/redirect\s+enabled\s+for\s+(\S+)/i', $text, $m)) {
            return ['domain' => trim($m[1]), 'force_https' => true];
        }

        return null;
    }

    protected function parseDbCreate(string $text): ?array
    {
        $engine = $this->extractLabel($text, 'Engine:');
        $name = $this->extractLabel($text, 'Database:') ?? $this->extractLabel($text, 'Name:');
        $user = $this->extractLabel($text, 'Username:') ?? $this->extractLabel($text, 'User:');
        $password = $this->extractLabel($text, 'Password:');
        $url = $this->extractLabel($text, 'URL:');

        // Cipi 4.8 one-liner: Engine: x  Database: y  User: z  Password: p
        if ((! $name || ! $user) && preg_match(
            '/Engine:\s*(\S+)\s+Database:\s*(\S+)\s+User:\s*(\S+)\s+Password:\s*(\S+)/',
            $text,
            $m
        )) {
            $engine = $m[1];
            $name = $m[2];
            $user = $m[3];
            $password = $m[4];
        }

        if (! $name && ! $user) {
            return null;
        }

        return array_filter([
            'engine' => $engine,
            'database' => $name,
            'user' => $user,
            'password' => $password,
            'url' => $url,
        ], fn ($v) => $v !== null);
    }

    protected function parseDbList(string $text): ?array
    {
        $databases = [];
        $lines = explode("\n", $text);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '─') || str_starts_with($line, '=') || str_starts_with($line, '━')) {
                continue;
            }
            if (preg_match('/^(ENGINE|DATABASE|Databases|Name)\b/i', $line) || (str_contains($line, 'DATABASE') && str_contains($line, 'ENGINE'))) {
                continue;
            }
            // Cipi 4.8+: ENGINE DATABASE USER SIZE
            if (preg_match('/^(mariadb|pgsql)\s+(\S+)\s+(\S+)\s+(.+)$/i', $line, $m)) {
                $databases[] = [
                    'engine' => strtolower(trim($m[1])),
                    'name' => trim($m[2]),
                    'user' => trim($m[3]),
                    'size' => trim($m[4]),
                ];
                continue;
            }
            // Legacy: NAME SIZE
            if (preg_match('/^(\S+)\s+(.+)$/', $line, $m)) {
                $databases[] = ['name' => trim($m[1]), 'size' => trim($m[2])];
            } elseif (preg_match('/^(\S+)$/', $line, $m)) {
                $databases[] = ['name' => trim($m[1])];
            }
        }

        return ['databases' => $databases];
    }

    /** The name of what runs on an engine: mariadb, mysql (cipi db switch) or pgsql. */
    public function engineLabel(string $server): string
    {
        return match (strtolower($server)) {
            'mysql' => 'MySQL',
            'pgsql' => 'PostgreSQL',
            default => 'MariaDB',
        };
    }

    protected function parseDbEngines(string $text): ?array
    {
        $engines = [];
        $default = null;
        // Cipi 5.13.0 says under the table when port 3306 runs MySQL.
        $mysql = (bool) preg_match('/^\s*Port 3306 runs MySQL\b/mi', $text);
        $lines = explode("\n", $text);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^ENGINE\b/i', $line) || str_starts_with($line, 'Install:') || str_starts_with($line, 'Default:')) {
                continue;
            }
            if (preg_match('/^(mariadb|pgsql)\s+(\S+)\s+(\S+)(?:\s+(\*))?/i', $line, $m)) {
                $isDefault = ($m[4] ?? '') === '*';
                $port = is_numeric($m[3]) ? (int) $m[3] : null;
                // CLI used to print an em dash for missing engines; accept ASCII
                // `not_installed` (Cipi ≥ 5.0.14) and legacy dash placeholders.
                $rawStatus = strtolower($m[2]);
                $missing = in_array($rawStatus, ['not_installed', 'missing', 'absent', '-', '—', '–'], true)
                    || in_array($m[2], ['—', '–'], true);
                $status = $missing ? 'not_installed' : $rawStatus;
                $engine = strtolower($m[1]);
                $server = $engine === 'mariadb' ? ($mysql ? 'mysql' : 'mariadb') : $engine;
                $engines[] = [
                    'engine' => $engine,
                    'status' => $status,
                    'port' => $port,
                    'default' => $isDefault,
                    'server' => $server,
                    'label' => $this->engineLabel($server),
                ];
                if ($isDefault) {
                    $default = strtolower($m[1]);
                }
            }
        }

        if ($engines === []) {
            return null;
        }

        return [
            'default' => $default,
            'engines' => $engines,
        ];
    }

    protected function parseDbDelete(string $text): ?array
    {
        if (preg_match("/'([^']+)'\s+deleted\s*\(([^)]+)\)/i", $text, $m)) {
            return ['database' => $m[1], 'engine' => trim($m[2]), 'deleted' => true];
        }
        if (preg_match("/'([^']+)'\s+deleted/i", $text, $m)) {
            return ['database' => $m[1], 'deleted' => true];
        }
        if (preg_match('/deleted\s+(?:database\s+)?(\S+)/i', $text, $m)) {
            return ['database' => trim($m[1]), 'deleted' => true];
        }
        return null;
    }

    protected function parseDbBackup(string $text): ?array
    {
        $file = $this->extractLabel($text, 'Backup:') ?? $this->extractLabel($text, 'File:');
        if (! $file && preg_match('/([\/\w\-\.]+\.sql\.gz)/', $text, $m)) {
            $file = trim($m[1]);
        }

        if ($file) {
            return ['file' => $file];
        }

        if (preg_match('/backup\s+completed/i', $text)) {
            return ['backed_up' => true];
        }

        return null;
    }

    protected function parseDbRestore(string $text): ?array
    {
        if (preg_match('/restore[d]?\s+(?:completed|successfully)/i', $text)) {
            $name = null;
            if (preg_match("/'([^']+)'\s+restored/i", $text, $m)) {
                $name = $m[1];
            }
            return array_filter([
                'database' => $name,
                'restored' => true,
            ], fn ($v) => $v !== null);
        }
        return null;
    }

    protected function parseBasicAuthEnable(string $text): ?array
    {
        if (! preg_match('/Basic auth.*enabled/i', $text)) {
            return null;
        }

        $user = $this->extractLabel($text, 'User');
        $password = $this->extractLabel($text, 'Password');
        $users = $user ? [$user] : [];

        return array_filter([
            'enabled' => true,
            'user' => $user,
            'password' => $password,
            'users' => $users,
        ], fn ($v) => $v !== null && $v !== []);
    }

    protected function parseBasicAuthDisable(string $text): ?array
    {
        if (preg_match('/Basic auth.*disabled/i', $text)) {
            return ['enabled' => false, 'users' => []];
        }

        return null;
    }

    protected function parseBasicAuthStatus(string $text): ?array
    {
        $enabled = null;
        if (preg_match('/Status\s+enabled/i', $text)) {
            $enabled = true;
        } elseif (preg_match('/Status\s+disabled/i', $text)) {
            $enabled = false;
        }

        $users = [];
        if (preg_match('/Users\s+([^\n]+)/', $text, $m)) {
            $users = array_values(array_filter(array_map('trim', explode(',', trim($m[1])))));
        }

        if ($enabled === null && empty($users)) {
            return null;
        }

        return [
            'enabled' => $enabled ?? false,
            'users' => $users,
        ];
    }

    protected function parseStatus(string $text): ?array
    {
        $cipi = $this->extractLabel($text, 'Cipi');
        $system = [
            'ip' => $this->extractLabel($text, 'IP'),
            'hostname' => $this->extractLabel($text, 'Hostname'),
            'os' => $this->extractLabel($text, 'OS'),
            'uptime' => $this->extractLabel($text, 'Uptime'),
            'cipi' => $cipi !== null ? ltrim($cipi, 'vV') : null,
        ];

        if ($system['ip'] === null && $system['hostname'] === null && $system['os'] === null) {
            return null;
        }

        $cpuPercent = null;
        if (preg_match('/CPU\s+(\d+)%/', $text, $m)) {
            $cpuPercent = (int) $m[1];
        }

        $memory = null;
        if (preg_match('/Memory\s+(\d+)MB\s*\/\s*(\d+)MB\s*\((\d+)%\)/', $text, $m)) {
            $memory = [
                'used_mb' => (int) $m[1],
                'total_mb' => (int) $m[2],
                'usage_percent' => (int) $m[3],
            ];
        }

        $disk = null;
        if (preg_match('/Disk\s+(\S+)\/(\S+)\s*\((\d+)%\)/', $text, $m)) {
            $disk = [
                'display' => "{$m[1]}/{$m[2]} ({$m[3]}%)",
                'used' => $m[1],
                'total' => $m[2],
                'usage_percent' => (int) $m[3],
            ];
        }

        $services = [];
        if (preg_match('/Services\s*\n(.*?)(?:\n\n|\nPHP|\nApps:)/s', $text, $section)) {
            foreach (explode("\n", $section[1]) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (preg_match('/^([a-z0-9.-]+)\s+\S*\s*(running|stopped)$/i', $line, $m)) {
                    $services[$m[1]] = strtolower($m[2]);
                }
            }
        }

        $php = [];
        if (preg_match_all('/PHP\s+([\d.]+)\s+\S*\s*running\s*\((\d+)\s+pools\)/i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $php[] = [
                    'version' => $m[1],
                    'status' => 'running',
                    'pools' => (int) $m[2],
                ];
            }
        }

        $apps = 0;
        if (preg_match('/Apps:\s*(\d+)/', $text, $m)) {
            $apps = (int) $m[1];
        }

        return [
            'system' => $system,
            'resources' => [
                'cpu' => ['usage_percent' => $cpuPercent],
                'memory' => $memory,
                'disk' => $disk,
            ],
            'services' => $services,
            'php' => $php,
            'apps' => $apps,
        ];
    }

    protected function parseDbPassword(string $text): ?array
    {
        $password = $this->extractLabel($text, 'Password:') ?? $this->extractLabel($text, 'New password:');
        $user = $this->extractLabel($text, 'Username:') ?? $this->extractLabel($text, 'User:');
        $engine = null;

        // Cipi 4.8: New password for 'user' (engine): pass
        if (preg_match("/New password for\s+'([^']+)'\s*\(([^)]+)\):\s*(\S+)/i", $text, $m)) {
            $user = $m[1];
            $engine = trim($m[2]);
            $password = $m[3];
        }

        if ($password) {
            return array_filter([
                'engine' => $engine,
                'user' => $user,
                'password' => $password,
            ], fn ($v) => $v !== null);
        }

        if (preg_match('/password\s+(?:updated|changed|regenerated)/i', $text)) {
            return ['password_changed' => true];
        }

        return null;
    }
}
