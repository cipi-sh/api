<?php

namespace CipiApi\Services;

/**
 * What Cipi 6 added, as the panel reaches it: one table.
 *
 * Shield and the WAF, the Security Scanner, the balancer, the Optimizer,
 * traffic and analytics, point-in-time recovery, the slow query log,
 * WordPress, Docker services, swap, the SSH port, where the visitor's address
 * comes from, the state of encryption and of log forwarding — some ninety
 * operations that all have the same shape: a route, an ability, a `cipi`
 * command made of fixed words and of values that are checked one by one, and
 * an answer that is the command's JSON (read at once) or a job. The marketplace
 * of Cipi 6.3.0 has the same shape, and is here too.
 *
 * So they are data, not ninety controllers. {@see CipiOpsService} builds the
 * command and runs it; {@see \CipiApi\Http\Controllers\OpsController} is the
 * one controller; routes/api.php registers a route for each entry; the MCP
 * tools and the OpenAPI document are made from the same entries.
 *
 * An entry:
 *
 *   'route'   [METHOD, path]             {name} in a path is an input too
 *   'ability' the token ability          a job is read back under the same one
 *   'cmd'     the command, part by part:
 *               'word'                   as it is
 *               '@x'                     the input x, required
 *               '?x'                     the input x, when given
 *               ['--flag=', 'x']         --flag=<x>, when given
 *               ['--flag', 'x']          --flag, when x is true — or when x is given, if x is the 'stdin'
 *               ['a|b', 'x']             a when x is true, b when false (required)
 *   'in'      input => type              see TYPES; 'app' also has to exist
 *   'asks'    input => the input it is no use without
 *   'min'     the Cipi that has it       absent: MIN_CIPI
 *   'job'     the job type               absent: run now, answer its output
 *   'out'     'json' (default) | 'text'
 *   'stdin'   the input written to the command's standard input: a secret (one line), or a
 *             file's text (type 'file:<KB>'), which never goes on a command line. In a job
 *             it waits in the queue encrypted, and is not in what the job says it was asked
 *   'what'    the feature, for "needs Cipi ≥ 6.0.0"
 *   'doc'     one line, for the OpenAPI document and the MCP tool
 *   'mcp'     the MCP tool's class name, for the operations an agent gets
 *
 * What is not here is not reachable: no entry runs `cipi encryption` beyond
 * its status, `cipi waf uninstall`, `cipi ssh port <n> --now`, `cipi logs
 * forward syslog|off`, a compose file or folder of the server for a Docker
 * project (the panel sends the file: docker.stage), `cipi db pitr off --purge`, `cipi mailer uninstall`, or `cipi storage export|import|
 * uninstall` and a storage key's secret after it was made — and
 * {@see CipiCliService} refuses them whatever asks.
 */
final class CipiOps
{
    public const MIN_CIPI = '6.0.0';

    /** A JSON value goes to the CLI as one argument: Linux takes 128 KB for one. */
    public const JSON_MAX = 100000;

    /**
     * What a value may be. A pattern is the whole value: nothing here can
     * start with a dash, hold a quote, a space or a control character —
     * except 'text' and 'envval', which are escaped like every other value
     * and are never the first thing of an argument the CLI reads as a flag.
     *
     * @var array<string, array{0: string, 1: string}> type => [pattern, what it is]
     */
    public const TYPES = [
        'app' => ['/^[a-z][a-z0-9]{2,31}$/', 'an app'],
        'balancer' => ['/^[a-z][a-z0-9]{2,31}$/', 'a balancer\'s name: 3 to 32 lower-case letters and digits, a letter first'],
        'service' => ['/^[a-z][a-z0-9-]{1,30}[a-z0-9]$/', 'a service\'s name: lower-case letters, digits and -, 3 to 32 characters'],
        'db' => ['/^[a-z][a-z0-9_]{1,63}$/', 'a database\'s name'],
        'issue' => ['/^[A-Z][A-Z0-9]{1,31}-[0-9]{1,6}$/', 'an issue\'s code (SHOP-12)'],
        'id' => ['/^[0-9A-Za-z][0-9A-Za-z._-]{0,63}$/', 'an id'],
        'backend' => ['/^[0-9A-Za-z\[][0-9A-Za-z.:_\[\]-]{0,99}$/', 'a backend: its number, its label or its address'],
        'hostport' => ['/^[0-9A-Za-z\[][0-9A-Za-z.:\[\]-]{0,99}$/', 'a host, or host:port'],
        'lang' => ['/^[a-z]{2}(-[a-z]{2})?$/', 'a language (en, de, pt-br)'],
        'urlpath' => ['/^\/[A-Za-z0-9._~%\/?&=+:@,!*-]{0,500}$/', 'a path that starts with /'],
        'datetime' => ['/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', 'a moment: YYYY-MM-DD HH:MM:SS, on the server\'s clock'],
        'date' => ['/^\d{4}-\d{2}-\d{2}$/', 'a day: YYYY-MM-DD'],
        'time' => ['/^\d{2}:\d{2}$/', 'a time: HH:MM'],
        'ago' => ['/^\d{1,5}[mhd]$/', 'how long ago: 15m, 2h, 1d'],
        'size' => ['/^[1-9]\d{0,5}[MG]$/', 'a size: 2G, 4096M'],
        'mem' => ['/^[1-9]\d{0,4}[mg]$/', 'memory: 256m, 1g'],
        'cpus' => ['/^\d{1,2}(\.\d{1,2})?$/', 'CPUs: 0.5, 1, 2'],
        'tag' => ['/^[A-Za-z0-9_][A-Za-z0-9._-]{0,127}$/', 'an image tag'],
        'domain' => ['/^(\*\.)?[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/', 'a domain'],
        'cidr' => ['/^[0-9A-Fa-f][0-9A-Fa-f:.]{1,44}(\/\d{1,3})?$/', 'an address or a network (203.0.113.7, 10.0.0.0/8)'],
        'header' => ['/^[A-Za-z][A-Za-z0-9-]{0,63}$/', 'a header\'s name'],
        'url' => ['/^https:\/\/[A-Za-z0-9.-]{1,253}(:\d{1,5})?(\/[A-Za-z0-9._~%\/?&=+:@,!-]{0,500})?$/', 'an https:// address'],
        'word' => ['/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,63}$/', 'a word'],
        'user' => ['/^[A-Za-z0-9_][A-Za-z0-9_.@-]{0,59}$/', 'a user name'],
        'rate' => ['/^[1-9]\d{0,4}r\/[sm]$/', 'a rate: 10r/m, 5r/s'],
        'seconds' => ['/^\d{1,3}(\.\d{1,2})?$/', 'seconds: 0.5, 1, 2'],
        'formats' => ['/^(webp|avif)(,(webp|avif))?$/', 'webp, avif or webp,avif'],
        'envkey' => ['/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', 'a variable\'s name'],
        'envval' => ['/^[^\x00-\x1f\x7f]{0,500}$/u', 'one line, 500 characters at most'],
        'text' => ['/^[^\x00-\x1f\x7f-][^\x00-\x1f\x7f]{0,299}$/u', 'one line, 300 characters at most'],
        'token' => ['/^[A-Za-z0-9_-]{16,128}$/', 'a token'],
        'category' => ['/^[a-z-]{2,20}$/', 'a category: errors, exposure, dependencies…'],
        'setting' => ['/^[A-Za-z0-9_][A-Za-z0-9_:.-]{0,31}$/', 'a setting\'s value: one word'],
        'maildomain' => ['/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', 'a domain, in lower case (example.com)'],
        'mailuser' => ['/^[a-z0-9][a-z0-9._-]{0,62}@[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', 'a user of the mail service: name@domain, in lower case'],
        'address' => ['/^[A-Za-z0-9][A-Za-z0-9._%+-]{0,63}@[A-Za-z0-9]([A-Za-z0-9.-]{1,251}[A-Za-z0-9])$/', 'an email address'],
        'selector' => ['/^[a-z0-9]{1,32}$/', 'a DKIM selector: lower-case letters and digits'],
        'queueid' => ['/^[0-9A-Za-z]{6,20}$/', 'a message\'s id in the queue'],
        'login' => ['/^[A-Za-z0-9_][^\s:\x00-\x1f\x7f]{0,199}$/u', 'a user name: no space, no colon'],
        'secret' => ['/^[^\x00-\x1f\x7f]{1,500}$/u', 'one line, 500 characters at most'],
        'bucket' => ['/^[a-z0-9]([a-z0-9-]|\.(?!\.)){1,61}[a-z0-9]$/', 'a bucket\'s name: 3 to 63 lower-case letters, digits, - and .'],
        'storagekey' => ['/^(GK[0-9a-f]{24}|[a-z0-9][a-z0-9._-]{0,62})$/', 'a storage key: its name, or its id (GK…)'],
        'keyname' => ['/^[a-z0-9][a-z0-9._-]{0,62}$/', 'a key\'s name: lower-case letters, digits, . _ -'],
        'quota' => ['/^([1-9]\d{0,6}[MGT]|none)$/', 'a size — 500M, 5G, 1T — or none'],
        'count' => ['/^([1-9]\d{0,11}|none)$/', 'a number, or none'],
        'origin' => ['/^(\*|https?:\/\/[A-Za-z0-9.*-]{1,253}(:\d{1,5})?)$/', 'an origin: https://app.example.com'],
        'prefix' => ['/^[A-Za-z0-9._\/][A-Za-z0-9._\/-]{0,199}$/', 'the start of the objects\' names: tmp/, exports/2026'],
        'image' => ['/^(?!.*(\/\/|\.\.))([a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?\/)?[a-z0-9]([a-z0-9._\/-]{0,198}[a-z0-9])?(:[A-Za-z0-9_][A-Za-z0-9._-]{0,127})?(@sha256:[a-f0-9]{64})?$/', 'an image: vendor/name:tag, ghcr.io/org/name:tag'],
        'ports' => ['/^\d{1,5}(,\d{1,5}){0,7}$/', 'the ports it listens on in its container: 8080, or 8080,8443'],
        'cpath' => ['/^\/(?!.*\.\.)[A-Za-z0-9._\/-]{1,200}$/', 'a folder of the container: /data'],
        'git' => ['/^(?!.*\.\.)(https:\/\/[A-Za-z0-9.-]{1,253}(:\d{1,5})?\/|git@[A-Za-z0-9.-]{1,253}:|ssh:\/\/git@[A-Za-z0-9.-]{1,253}(:\d{1,5})?\/)[A-Za-z0-9._~\/-]{1,300}$/', 'a repository: https://github.com/org/repo.git, or git@github.com:org/repo.git'],
        'gitref' => ['/^(?![-\/])(?!.*\.\.)[A-Za-z0-9._\/-]{0,99}[A-Za-z0-9._-]$/', 'a branch or a tag'],
        'relpath' => ['/^(?![-\/])(?!.*\.\.)[A-Za-z0-9._\/-]{1,200}$/', 'a path in the repository: deploy/compose.yml, or its folder'],
        'registry' => ['/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?$/', 'a registry: its host, ghcr.io, registry.gitlab.com'],
        'php' => ['/^[78]\.\d$/D', 'a PHP version: 8.6'],
        'adminuser' => ['/^[A-Za-z0-9][A-Za-z0-9._-]{2,39}$/D', 'a user name: 3 to 40 letters, digits, dots, dashes, underscores'],
        'dbhost' => ['/^[A-Za-z0-9_]([A-Za-z0-9._-]{0,251}[A-Za-z0-9])?$/D', 'the address of a database: a name or an IPv4 address, without a scheme'],
        'mailserver' => ['/^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?(:[1-9][0-9]{0,4})?$/D', 'a mail server: a name or an IPv4 address, with :port or without'],
        'dbname' => ['/^[A-Za-z0-9_][A-Za-z0-9_$.-]{0,63}$/D', 'a database\'s name'],
        'dbuser' => ['/^[^\s\x00-\x1f\x7f\'"\\\\`#-][^\s\x00-\x1f\x7f\'"\\\\`#]{0,127}$/Du', 'a database user'],
        'dbpass' => ['/^[^\x00-\x1f\x7f]{1,256}$/Du', 'one line, 256 characters at most'],
        'regtoken' => ['/^[^\x00-\x1f\x7f]{1,4096}$/u', 'a password or a token: one line, 4096 characters at most'],
    ];

    private const RANGES_SHORT = 'enum:1h|6h|24h|7d|30d';
    private const RANGES_LONG = 'enum:today|yesterday|24h|7d|30d|90d|12m|24m';

    /** @return array<string, array<string, mixed>> id => entry */
    public static function all(): array
    {
        static $ops = null;

        return $ops ??= self::shield() + self::secscan() + self::balancer() + self::optimizer()
            + self::traffic() + self::databases() + self::wordpress() + self::docker() + self::mailer() + self::storage() + self::server() + self::marketplace();
    }

    /** @return array<string, mixed>|null */
    public static function get(string $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    /** Every job type of the table, with its ability — what {@see CipiJobAbilities} adds to its own. */
    public static function jobAbilities(): array
    {
        $out = [];
        foreach (self::all() as $op) {
            if (isset($op['job'])) {
                $out[$op['job']] = $op['ability'];
            }
        }

        return $out;
    }

    private static function shield(): array
    {
        $what = 'Shield';

        return [
            'shield.list' => ['route' => ['GET', '/shield'], 'ability' => 'shield-view', 'cmd' => ['shield', '--json'], 'what' => $what,
                'doc' => 'Every app and what protects it: rate limits, IP rules, blocked paths, refused bots, the WAF.', 'mcp' => 'ShieldList'],
            'shield.show' => ['route' => ['GET', '/apps/{name}/shield'], 'ability' => 'shield-view', 'cmd' => ['shield', '@name', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'An app\'s Shield: rate, ip, block, bots, waf — and what the WAF engine is doing.', 'mcp' => 'ShieldShow'],
            'shield.apply' => ['route' => ['PUT', '/apps/{name}/shield'], 'ability' => 'shield-manage', 'job' => 'shield-apply',
                'cmd' => ['shield', '@name', 'apply', '@rules'], 'in' => ['name' => 'app', 'rules' => 'json'], 'what' => $what,
                'doc' => 'Replace parts of an app\'s Shield at once: {rate, ip, block, bots, waf} — a part left out stays as it is. nginx -t before the reload; refused, nothing changes.', 'mcp' => 'ShieldApply'],
            'shield.harden' => ['route' => ['POST', '/apps/{name}/shield/harden'], 'ability' => 'shield-manage', 'job' => 'shield-harden',
                'cmd' => ['shield', '@name', 'harden'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'A sensible start for the app\'s kind: rate limits on its login, the paths nobody should reach, scanners refused. Adds; takes nothing away.', 'mcp' => 'ShieldHarden'],
            'shield.off' => ['route' => ['DELETE', '/apps/{name}/shield'], 'ability' => 'shield-manage', 'job' => 'shield-off',
                'cmd' => ['shield', '@name', 'off', '--yes'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'Remove every rule of an app\'s Shield and turn its WAF off (the WAF\'s exclusions are kept).'],
            'waf.events' => ['route' => ['GET', '/apps/{name}/waf/events'], 'ability' => 'shield-view',
                'cmd' => ['shield', '@name', 'waf', 'events', ['--limit=', 'limit'], ['--action=', 'action'], ['--path=', 'path'], '--json'],
                'in' => ['name' => 'app', 'limit' => 'int:1:1000', 'action' => 'enum:blocked|would-block|flagged', 'path' => 'urlpath'], 'what' => 'The WAF',
                'doc' => 'What the WAF refused, or would have: time, address, request, rule, score.', 'mcp' => 'WafEvents'],
            'waf.top' => ['route' => ['GET', '/apps/{name}/waf/top'], 'ability' => 'shield-view',
                'cmd' => ['shield', '@name', 'waf', 'top', ['--range=', 'range'], '--json'], 'in' => ['name' => 'app', 'range' => self::RANGES_SHORT], 'what' => 'The WAF',
                'doc' => 'The rules, addresses and paths the WAF met most.'],
            'waf.test' => ['route' => ['POST', '/apps/{name}/waf/test'], 'ability' => 'shield-view',
                'cmd' => ['shield', '@name', 'waf', 'test', '@path', ['--method=', 'method'], ['--data=', 'data'], ['--agent=', 'agent'], ['--ip=', 'ip'], '--json'],
                'in' => ['name' => 'app', 'path' => 'urlpath', 'method' => 'enum:GET|POST|PUT|PATCH|DELETE|HEAD', 'data' => 'envval', 'agent' => 'text', 'ip' => 'cidr'], 'what' => 'The WAF',
                'doc' => 'Ask the WAF about a request without sending it to the app: the verdict and the rules that matched.'],
            'waf.status' => ['route' => ['GET', '/waf'], 'ability' => 'shield-view', 'cmd' => ['waf', 'status', '--json'], 'what' => 'The WAF',
                'doc' => 'The WAF engine: installed, running, its versions, what it does when it cannot answer.'],
            'waf.install' => ['route' => ['POST', '/waf/install'], 'ability' => 'shield-manage', 'job' => 'waf-install', 'cmd' => ['waf', 'install'], 'what' => 'The WAF',
                'doc' => 'Build and start the WAF engine (OWASP Coraza with the Core Rule Set).'],
            'waf.upgrade' => ['route' => ['POST', '/waf/upgrade'], 'ability' => 'shield-manage', 'job' => 'waf-upgrade', 'cmd' => ['waf', 'upgrade'], 'what' => 'The WAF',
                'doc' => 'Build the WAF engine again from the source this Cipi ships.'],
            'waf.restart' => ['route' => ['POST', '/waf/restart'], 'ability' => 'shield-manage', 'job' => 'waf-restart', 'cmd' => ['waf', 'restart'], 'what' => 'The WAF',
                'doc' => 'Restart the WAF engine.'],
            'waf.failure' => ['route' => ['PUT', '/waf/failure'], 'ability' => 'shield-manage', 'job' => 'waf-failure',
                'cmd' => ['waf', 'failure', '@mode'], 'in' => ['mode' => 'enum:open|closed'], 'need' => ['mode'], 'what' => 'The WAF',
                'doc' => 'What nginx does when the engine does not answer: open (go on without it) or closed (refuse).'],
        ];
    }

    private static function secscan(): array
    {
        $what = 'The Security Scanner';
        $settings = ['profile' => 'enum:quick|standard|deep', 'schedule' => 'enum:daily|weekly|monthly|off', 'at' => 'time', 'day' => 'word',
            'notify' => 'enum:issues|always|off', 'min_severity' => 'enum:low|medium|high|critical'];
        $flags = [['--profile=', 'profile'], ['--schedule=', 'schedule'], ['--at=', 'at'], ['--day=', 'day'], ['--notify=', 'notify'], ['--min-severity=', 'min_severity']];

        return [
            'secscan.list' => ['route' => ['GET', '/secscan'], 'ability' => 'secscan-view', 'cmd' => ['secscan', 'list', '--json'], 'what' => $what,
                'doc' => 'Every app\'s Security Scanner — on or off, last grade, open issues — and the engines installed.', 'mcp' => 'SecscanList'],
            'secscan.status' => ['route' => ['GET', '/apps/{name}/secscan'], 'ability' => 'secscan-view', 'cmd' => ['secscan', '@name', 'status', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'An app\'s Security Scanner: its settings, its last scan, its open issues by severity.', 'mcp' => 'SecscanStatus'],
            'secscan.on' => ['route' => ['POST', '/apps/{name}/secscan'], 'ability' => 'secscan-manage', 'job' => 'secscan-on',
                'cmd' => array_merge(['secscan', '@name', 'on'], $flags, [['--engines=', 'engines'], ['--errors=', 'errors']]),
                'in' => ['name' => 'app', 'engines' => 'enum:all|standard|none', 'errors' => 'enum:on|off'] + $settings, 'what' => $what,
                'doc' => 'Turn the Security Scanner on for an app. Installs the engines asked for (all, standard, none).'],
            'secscan.set' => ['route' => ['PUT', '/apps/{name}/secscan'], 'ability' => 'secscan-manage', 'out' => 'text',
                'cmd' => ['secscan', '@name', 'set', ['k=v', 'settings']], 'in' => ['name' => 'app', 'settings' => 'settings:profile,schedule,at,day,notify,min_severity,errors'], 'need' => ['settings'], 'what' => $what,
                'doc' => 'Change an app\'s scanner settings: profile, schedule, at, day, notify, min_severity, errors.'],
            'secscan.off' => ['route' => ['DELETE', '/apps/{name}/secscan'], 'ability' => 'secscan-manage', 'job' => 'secscan-off',
                'cmd' => ['secscan', '@name', 'off', ['--purge', 'purge']], 'in' => ['name' => 'app', 'purge' => 'bool'], 'what' => $what,
                'doc' => 'Turn the Security Scanner off for an app; purge also deletes its reports and its register of issues.'],
            'secscan.scan' => ['route' => ['POST', '/apps/{name}/secscan/scan'], 'ability' => 'secscan-manage', 'job' => 'secscan-scan',
                'cmd' => ['secscan', '@name', 'scan', ['--profile=', 'profile'], ['--yes', 'pentest_confirmed'], '--json'],
                'in' => ['name' => 'app', 'profile' => 'enum:quick|standard|deep|pentest', 'pentest_confirmed' => 'bool'], 'what' => $what,
                'doc' => 'Scan an app now. quick: Cipi\'s own checks. standard and deep add the engines. pentest runs ZAP\'s active scan, which submits forms: it needs pentest_confirmed.', 'mcp' => 'SecscanScan'],
            'secscan.issues' => ['route' => ['GET', '/apps/{name}/secscan/issues'], 'ability' => 'secscan-view',
                'cmd' => ['secscan', '@name', 'issues', ['--status=', 'status'], ['--severity=', 'severity'], ['--category=', 'category'], '--json'],
                'in' => ['name' => 'app', 'status' => 'enum:active|open|ack|fixed|false_positive|all', 'severity' => 'enum:low|medium|high|critical', 'category' => 'category'], 'what' => $what,
                'doc' => 'An app\'s register of issues: code, status, severity, title, evidence, remedy, history. Without a status: the open and acknowledged ones.', 'mcp' => 'SecscanIssues'],
            'secscan.issue' => ['route' => ['PUT', '/apps/{name}/secscan/issues/{code}'], 'ability' => 'secscan-manage', 'out' => 'text',
                'cmd' => ['secscan', '@name', 'issue', '@code', '@status', ['--note=', 'note']],
                'in' => ['name' => 'app', 'code' => 'issue', 'status' => 'enum:ack|fixed|false-positive|reopen', 'note' => 'text'], 'need' => ['status'], 'what' => $what,
                'doc' => 'Mark an issue: ack (known), fixed, false-positive, reopen — with a note.', 'mcp' => 'SecscanIssueMark'],
            'secscan.reports' => ['route' => ['GET', '/apps/{name}/secscan/reports'], 'ability' => 'secscan-view', 'cmd' => ['secscan', '@name', 'reports', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'The reports kept for an app: id, when, profile, grade.'],
            'secscan.report' => ['route' => ['GET', '/apps/{name}/secscan/reports/{id}'], 'ability' => 'secscan-view',
                'cmd' => ['secscan', '@name', 'report', '@id', '--format=json'], 'in' => ['name' => 'app', 'id' => 'id'], 'what' => $what,
                'doc' => 'One report, whole: every check, every engine, every finding.', 'mcp' => 'SecscanReport'],
            'secscan.report.latest' => ['route' => ['GET', '/apps/{name}/secscan/report'], 'ability' => 'secscan-view',
                'cmd' => ['secscan', '@name', 'report', '--format=json'], 'in' => ['name' => 'app'], 'what' => $what, 'doc' => 'The last report of an app.'],
            'secscan.report.page' => ['route' => ['GET', '/apps/{name}/secscan/reports/{id}/page'], 'ability' => 'secscan-view', 'out' => 'text',
                'cmd' => ['secscan', '@name', 'report', '@id', ['--format=', 'format']], 'in' => ['name' => 'app', 'id' => 'id', 'format' => 'enum:html|md|text'], 'need' => ['format'], 'what' => $what,
                'doc' => 'A report for people: html (prints to PDF), md or text.'],
            'secscan.errors' => ['route' => ['GET', '/apps/{name}/secscan/errors'], 'ability' => 'secscan-view', 'cmd' => ['secscan', '@name', 'errors', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'The app\'s errors read from its logs: each one once, with how many times and when.', 'mcp' => 'SecscanErrors'],
            'secscan.tools' => ['route' => ['GET', '/secscan/tools'], 'ability' => 'secscan-view', 'cmd' => ['secscan', 'tools', 'status', '--json'], 'what' => $what,
                'doc' => 'The engines: which are installed, for which profile.'],
            'secscan.tools.install' => ['route' => ['POST', '/secscan/tools/install'], 'ability' => 'secscan-manage', 'job' => 'secscan-tools-install',
                'cmd' => ['secscan', 'tools', 'install', ['--engines=', 'engines']], 'in' => ['engines' => 'enum:all|standard'], 'what' => $what, 'doc' => 'Install the engines.'],
            'secscan.tools.update' => ['route' => ['POST', '/secscan/tools/update'], 'ability' => 'secscan-manage', 'job' => 'secscan-tools-update',
                'cmd' => ['secscan', 'tools', 'update'], 'what' => $what, 'doc' => 'Update the engines\' own data: Nuclei\'s templates, Trivy\'s database.'],
            'secscan.wpscan' => ['route' => ['PUT', '/secscan/wpscan-token'], 'ability' => 'secscan-manage', 'out' => 'text', 'stdin' => 'token',
                'cmd' => ['secscan', 'wpscan-token'], 'in' => ['token' => 'token'], 'need' => ['token'], 'what' => $what,
                'doc' => 'The WPScan API token, for the vulnerabilities of plugins and themes. Written to the command\'s standard input: never on a command line, never in a job.'],
            'secscan.wpscan.clear' => ['route' => ['DELETE', '/secscan/wpscan-token'], 'ability' => 'secscan-manage', 'out' => 'text',
                'cmd' => ['secscan', 'wpscan-token', '--clear'], 'what' => $what, 'doc' => 'Forget the WPScan API token.'],
        ];
    }

    private static function balancer(): array
    {
        $what = 'The balancer';
        $methods = 'enum:round-robin|least-conn|ip-hash|uri-hash|random|sticky';

        return [
            'balancer.list' => ['route' => ['GET', '/balancers'], 'ability' => 'balancer-view', 'cmd' => ['balancer', 'list', '--json'], 'what' => $what,
                'doc' => 'Every balancer: its name, what it answers, its backends and how many are up.', 'mcp' => 'BalancerList'],
            'balancer.show' => ['route' => ['GET', '/balancers/{balancer}'], 'ability' => 'balancer-view', 'cmd' => ['balancer', 'show', '@balancer', '--json'], 'in' => ['balancer' => 'balancer'], 'what' => $what,
                'doc' => 'A balancer, whole: backends and their state, method, health check, canary, routes, options, certificate.', 'mcp' => 'BalancerShow'],
            'balancer.create' => ['route' => ['POST', '/balancers'], 'ability' => 'balancer-manage', 'job' => 'balancer-create',
                'cmd' => ['balancer', 'create', '@name', ['--tcp', 'tcp'], ['--domain=', 'domain'], ['--port=', 'port'], ['--backends=', 'backends'], ['--aliases=', 'aliases'],
                    ['--scheme=', 'scheme'], ['--method=', 'method'], ['--health=', 'health'], ['--health', 'health_tcp'], ['--proxy-protocol', 'proxy_protocol'], ['--allow=', 'allow']],
                'in' => ['name' => 'balancer', 'tcp' => 'bool', 'domain' => 'domain', 'port' => 'int:1024:65535', 'backends' => 'list:hostport', 'aliases' => 'list:domain',
                    'scheme' => 'enum:http|https', 'method' => $methods, 'health' => 'urlpath', 'health_tcp' => 'bool', 'proxy_protocol' => 'bool', 'allow' => 'list:cidr'],
                'need' => ['name', 'backends'], 'what' => $what,
                'doc' => 'A balancer: a domain (HTTP) or, with tcp, a port — and the servers behind it. Its certificate is asked for separately (ssl).'],
            'balancer.apply' => ['route' => ['PUT', '/balancers/{balancer}'], 'ability' => 'balancer-manage', 'job' => 'balancer-apply',
                'cmd' => ['balancer', 'apply', '@balancer', '@config', '--json'], 'in' => ['balancer' => 'balancer', 'config' => 'json'], 'what' => $what,
                'doc' => 'Change a balancer at once: {aliases, scheme, method, backends, health, canary, routes, options, maintenance, force_https, allow, proxy_protocol} — a part left out stays as it is.', 'mcp' => 'BalancerApply'],
            'balancer.drain' => ['route' => ['POST', '/balancers/{balancer}/backends/{backend}/drain'], 'ability' => 'balancer-manage', 'job' => 'balancer-drain',
                'cmd' => ['balancer', 'drain', '@balancer', '@backend'], 'in' => ['balancer' => 'balancer', 'backend' => 'backend'], 'what' => $what,
                'doc' => 'Take a backend out for a deploy: no new request, the ones under way end.', 'mcp' => 'BalancerDrain'],
            'balancer.undrain' => ['route' => ['POST', '/balancers/{balancer}/backends/{backend}/undrain'], 'ability' => 'balancer-manage', 'job' => 'balancer-undrain',
                'cmd' => ['balancer', 'undrain', '@balancer', '@backend'], 'in' => ['balancer' => 'balancer', 'backend' => 'backend'], 'what' => $what,
                'doc' => 'Put a drained backend back.', 'mcp' => 'BalancerUndrain'],
            'balancer.maintenance' => ['route' => ['PUT', '/balancers/{balancer}/maintenance'], 'ability' => 'balancer-manage', 'job' => 'balancer-maintenance',
                'cmd' => ['balancer', 'maintenance', '@balancer', ['on|off', 'enabled']], 'in' => ['balancer' => 'balancer', 'enabled' => 'bool'], 'need' => ['enabled'], 'what' => $what,
                'doc' => 'Answer 503 with a page instead of asking the backends, or go back.'],
            'balancer.domain' => ['route' => ['PUT', '/balancers/{balancer}/domain'], 'ability' => 'balancer-manage', 'job' => 'balancer-domain',
                'cmd' => ['balancer', 'domain', '@balancer', '@domain', ['--aliases=', 'aliases']], 'in' => ['balancer' => 'balancer', 'domain' => 'domain', 'aliases' => 'list:domain'], 'need' => ['domain'], 'what' => $what,
                'doc' => 'The domain a balancer answers, and its aliases.'],
            'balancer.ssl' => ['route' => ['POST', '/balancers/{balancer}/ssl'], 'ability' => 'balancer-manage', 'job' => 'balancer-ssl',
                'cmd' => ['balancer', 'ssl', '@balancer', ['--force-https=', 'force_https']], 'in' => ['balancer' => 'balancer', 'force_https' => 'enum:on|off'], 'what' => $what,
                'doc' => 'Ask for a balancer\'s certificate (its domain has to point here already).'],
            'balancer.stats' => ['route' => ['GET', '/balancers/{balancer}/stats'], 'ability' => 'balancer-view',
                'cmd' => ['balancer', 'stats', '@balancer', ['--lines=', 'lines'], '--json'], 'in' => ['balancer' => 'balancer', 'lines' => 'int:100:200000'], 'what' => $what,
                'doc' => 'What each backend answered, from the balancer\'s log: requests, errors, times.', 'mcp' => 'BalancerStats'],
            'balancer.check' => ['route' => ['POST', '/balancers/{balancer}/check'], 'ability' => 'balancer-manage', 'job' => 'balancer-check',
                'cmd' => ['balancer', 'check', '@balancer', '--force'], 'in' => ['balancer' => 'balancer'], 'what' => $what, 'doc' => 'Run a balancer\'s health checks now.'],
            'balancer.delete' => ['route' => ['DELETE', '/balancers/{balancer}'], 'ability' => 'balancer-manage', 'job' => 'balancer-delete',
                'cmd' => ['balancer', 'delete', '@balancer', '--yes'], 'in' => ['balancer' => 'balancer'], 'what' => $what, 'doc' => 'Remove a balancer: its vhost, its certificate, its checks. The backends are not touched.'],
        ];
    }

    private static function optimizer(): array
    {
        $what = 'The Optimizer';

        return [
            'optimizer.list' => ['route' => ['GET', '/optimizer'], 'ability' => 'optimizer-view', 'cmd' => ['optimizer', 'list', '--json'], 'what' => $what,
                'doc' => 'Every app\'s Optimizer: on or off, what its rules do, its version.'],
            'optimizer.engine' => ['route' => ['GET', '/optimizer/engine'], 'ability' => 'optimizer-view', 'cmd' => ['optimizer', 'engine', 'status', '--json'], 'what' => $what,
                'doc' => 'The engine that rewrites pages: nginx\'s JavaScript module, installed or not.'],
            'optimizer.engine.install' => ['route' => ['POST', '/optimizer/engine/install'], 'ability' => 'optimizer-manage', 'job' => 'optimizer-engine-install',
                'cmd' => ['optimizer', 'engine', 'install'], 'what' => $what, 'doc' => 'Install nginx\'s JavaScript module.'],
            'optimizer.status' => ['route' => ['GET', '/apps/{name}/optimizer'], 'ability' => 'optimizer-view', 'cmd' => ['optimizer', '@name', 'status', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'An app\'s Optimizer: on or off, its file, what is applied, whether the file changed since.', 'mcp' => 'OptimizerStatus'],
            'optimizer.show' => ['route' => ['GET', '/apps/{name}/optimizer/rules'], 'ability' => 'optimizer-view', 'cmd' => ['optimizer', '@name', 'show', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'The rules as they are applied: {rules, redirects, translations, performance} — rules is the list of page rules.', 'mcp' => 'OptimizerShow'],
            'optimizer.init' => ['route' => ['POST', '/apps/{name}/optimizer/init'], 'ability' => 'optimizer-manage', 'out' => 'text',
                'cmd' => ['optimizer', '@name', 'init'], 'in' => ['name' => 'app'], 'what' => $what, 'doc' => 'Write a first optimizer.json in the app\'s home, if there is none.'],
            'optimizer.apply' => ['route' => ['PUT', '/apps/{name}/optimizer/rules'], 'ability' => 'optimizer-manage', 'job' => 'optimizer-apply',
                'cmd' => ['optimizer', '@name', 'apply', '?rules', '--json'], 'in' => ['name' => 'app', 'rules' => 'json'], 'what' => $what,
                'doc' => 'Check the rules, compile them and give them to nginx. With rules: they are written to the app\'s optimizer.json first. Without: the file as it is. A rule that is refused changes nothing.', 'mcp' => 'OptimizerApply'],
            'optimizer.state' => ['route' => ['PUT', '/apps/{name}/optimizer'], 'ability' => 'optimizer-manage', 'job' => 'optimizer-state',
                'cmd' => ['optimizer', '@name', ['on|off', 'enabled']], 'in' => ['name' => 'app', 'enabled' => 'bool'], 'need' => ['enabled'], 'what' => $what,
                'doc' => 'Turn an app\'s Optimizer on or off. Off, the app answers as it always did; the rules are kept.'],
            'optimizer.preview' => ['route' => ['POST', '/apps/{name}/optimizer/preview'], 'ability' => 'optimizer-view',
                'cmd' => ['optimizer', '@name', 'preview', '@path', '?rules', '--json'], 'in' => ['name' => 'app', 'path' => 'urlpath', 'rules' => 'json'], 'need' => ['path'], 'what' => $what,
                'doc' => 'A page as the app makes it and as a visitor gets it — or would, with rules that are not applied yet: both, and what differs.', 'mcp' => 'OptimizerPreview'],
            'optimizer.versions' => ['route' => ['GET', '/apps/{name}/optimizer/versions'], 'ability' => 'optimizer-view', 'cmd' => ['optimizer', '@name', 'versions', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'What was applied, and when.'],
            'optimizer.rollback' => ['route' => ['POST', '/apps/{name}/optimizer/rollback'], 'ability' => 'optimizer-manage', 'job' => 'optimizer-rollback',
                'cmd' => ['optimizer', '@name', 'rollback', '?version'], 'in' => ['name' => 'app', 'version' => 'int:1:999999'], 'what' => $what,
                'doc' => 'Apply an earlier version again (the one before, when none is named).'],
            'optimizer.tm' => ['route' => ['GET', '/apps/{name}/optimizer/tm/{lang}'], 'ability' => 'optimizer-view', 'cmd' => ['optimizer', '@name', 'tm', '@lang', '--json'], 'in' => ['name' => 'app', 'lang' => 'lang'], 'what' => $what,
                'doc' => 'A language\'s translation memory: text of the page → its translation.'],
            'optimizer.tm.set' => ['route' => ['PUT', '/apps/{name}/optimizer/tm/{lang}'], 'ability' => 'optimizer-manage', 'out' => 'text',
                'cmd' => ['optimizer', '@name', 'tm', '@lang', 'set', '@entries'], 'in' => ['name' => 'app', 'lang' => 'lang', 'entries' => 'json'], 'need' => ['entries'], 'what' => $what,
                'doc' => 'Add or change translations: {"Text of the page": "Its translation"} — null takes one away.'],
            'optimizer.missing' => ['route' => ['GET', '/apps/{name}/optimizer/missing'], 'ability' => 'optimizer-view',
                'cmd' => ['optimizer', '@name', 'missing', ['--lang=', 'lang'], '--json'], 'in' => ['name' => 'app', 'lang' => 'lang'], 'what' => $what,
                'doc' => 'The texts a visitor saw that had no translation.'],
            'optimizer.missing.clear' => ['route' => ['DELETE', '/apps/{name}/optimizer/missing'], 'ability' => 'optimizer-manage',
                'cmd' => ['optimizer', '@name', 'missing', '--clear', '--json'], 'in' => ['name' => 'app'], 'what' => $what, 'doc' => 'Empty the list of texts without a translation.'],
            'optimizer.images' => ['route' => ['POST', '/apps/{name}/optimizer/images'], 'ability' => 'optimizer-manage', 'job' => 'optimizer-images',
                'cmd' => ['optimizer', '@name', 'images', ['--formats=', 'formats'], ['--quality=', 'quality']], 'in' => ['name' => 'app', 'formats' => 'formats', 'quality' => 'int:30:100'], 'what' => $what,
                'doc' => 'Make the .webp / .avif copies nginx serves to the browsers that take them.'],
        ];
    }

    private static function traffic(): array
    {
        return [
            'traffic.list' => ['route' => ['GET', '/traffic'], 'ability' => 'metrics-view', 'cmd' => ['traffic', 'list', ['--range=', 'range'], '--json'], 'in' => ['range' => self::RANGES_SHORT], 'what' => 'Traffic',
                'doc' => 'Every app: requests, bandwidth, errors — from nginx\'s access logs.', 'mcp' => 'TrafficList'],
            'traffic.show' => ['route' => ['GET', '/apps/{name}/traffic'], 'ability' => 'metrics-view',
                'cmd' => ['traffic', '@name', ['--range=', 'range'], ['--top=', 'top'], '--json'], 'in' => ['name' => 'app', 'range' => self::RANGES_SHORT, 'top' => 'int:1:100'], 'what' => 'Traffic',
                'doc' => 'An app\'s traffic: requests, bandwidth, visitors, statuses, bots, the most asked and the heaviest addresses, 404s, 5xx, a timeline.', 'mcp' => 'TrafficShow'],
            'traffic.timing' => ['route' => ['GET', '/traffic/timing'], 'ability' => 'metrics-view', 'cmd' => ['traffic', 'timing', 'status', '--json'], 'what' => 'Traffic',
                'doc' => 'Whether the access logs say how long each request took.'],
            'traffic.timing.set' => ['route' => ['PUT', '/traffic/timing'], 'ability' => 'metrics-manage', 'job' => 'traffic-timing',
                'cmd' => ['traffic', 'timing', ['on|off', 'enabled']], 'in' => ['enabled' => 'bool'], 'need' => ['enabled'], 'what' => 'Traffic',
                'doc' => 'Add (or take away) the time each request took at the end of every app\'s log line.'],
            'analytics.list' => ['route' => ['GET', '/analytics'], 'ability' => 'analytics-view', 'cmd' => ['analytics', 'list', '--json'], 'what' => 'Analytics',
                'doc' => 'Every app\'s analytics: on or off, since when, how much is kept.', 'mcp' => 'AnalyticsList'],
            'analytics.show' => ['route' => ['GET', '/apps/{name}/analytics'], 'ability' => 'analytics-view',
                'cmd' => ['analytics', '@name', 'show', ['--range=', 'range'], ['--from=', 'from'], ['--to=', 'to'], ['--top=', 'top'], '--json'],
                'in' => ['name' => 'app', 'range' => self::RANGES_LONG, 'from' => 'date', 'to' => 'date', 'top' => 'int:1:100'], 'what' => 'Analytics',
                'doc' => 'An app\'s analytics for a period: requests, bandwidth, statuses, visitors (new, returning), countries, addresses, paths, referrers, browsers, systems, devices, a timeline — and the period before, to compare.', 'mcp' => 'AnalyticsShow'],
            'analytics.on' => ['route' => ['POST', '/apps/{name}/analytics'], 'ability' => 'analytics-manage', 'job' => 'analytics-on',
                'cmd' => ['analytics', '@name', 'on', ['--retention=', 'retention'], ['--ip-days=', 'ip_days'], ['--returning-days=', 'returning_days'], ['--anonymize', 'anonymize']],
                'in' => ['name' => 'app', 'retention' => 'int:1:24', 'ip_days' => 'int:0:365', 'returning_days' => 'int:1:365', 'anonymize' => 'bool'], 'what' => 'Analytics',
                'doc' => 'Turn analytics on for an app: months kept (24 at most), days client addresses are kept (0: never), whether they are cut to their network.'],
            'analytics.set' => ['route' => ['PUT', '/apps/{name}/analytics'], 'ability' => 'analytics-manage', 'out' => 'text',
                'cmd' => ['analytics', '@name', 'set', ['k=v', 'settings']], 'in' => ['name' => 'app', 'settings' => 'settings:retention,ip_days,returning_days,anonymize'], 'need' => ['settings'], 'what' => 'Analytics',
                'doc' => 'Change an app\'s analytics settings: retention, ip_days, returning_days, anonymize.'],
            'analytics.off' => ['route' => ['DELETE', '/apps/{name}/analytics'], 'ability' => 'analytics-manage', 'job' => 'analytics-off',
                'cmd' => ['analytics', '@name', 'off', ['--purge', 'purge']], 'in' => ['name' => 'app', 'purge' => 'bool'], 'what' => 'Analytics',
                'doc' => 'Turn analytics off for an app; purge also deletes what was collected.'],
            'analytics.purge' => ['route' => ['POST', '/apps/{name}/analytics/purge'], 'ability' => 'analytics-manage', 'job' => 'analytics-purge',
                'cmd' => ['analytics', '@name', 'purge', ['--before=', 'before'], '--yes'], 'in' => ['name' => 'app', 'before' => 'date'], 'what' => 'Analytics',
                'doc' => 'Delete what was collected for an app — all of it, or what is older than a day.'],
            'analytics.geo' => ['route' => ['GET', '/analytics/geo'], 'ability' => 'analytics-view', 'cmd' => ['analytics', 'geo', 'status', '--json'], 'what' => 'Analytics',
                'doc' => 'The list that tells the country of an address: there or not, how old.'],
            'analytics.geo.update' => ['route' => ['POST', '/analytics/geo/update'], 'ability' => 'analytics-manage', 'job' => 'analytics-geo-update',
                'cmd' => ['analytics', 'geo', 'update'], 'what' => 'Analytics', 'doc' => 'Download DB-IP\'s free country list (CC BY 4.0).'],
            'swap.show' => ['route' => ['GET', '/swap'], 'ability' => 'status-view', 'cmd' => ['swap', 'status', '--json'], 'what' => 'Swap', 'doc' => 'The server\'s swap: size, in use, swappiness.'],
            'swap.resize' => ['route' => ['PUT', '/swap/size'], 'ability' => 'services-manage', 'job' => 'swap-resize', 'cmd' => ['swap', 'resize', '@size'], 'in' => ['size' => 'size'], 'need' => ['size'], 'what' => 'Swap',
                'doc' => 'Make the swap file again at another size (2G, 4096M).'],
            'swap.state' => ['route' => ['PUT', '/swap'], 'ability' => 'services-manage', 'job' => 'swap-state', 'cmd' => ['swap', ['on|off', 'enabled']], 'in' => ['enabled' => 'bool'], 'need' => ['enabled'], 'what' => 'Swap',
                'doc' => 'Turn swap on or off.'],
            'swap.swappiness' => ['route' => ['PUT', '/swap/swappiness'], 'ability' => 'services-manage', 'job' => 'swap-swappiness',
                'cmd' => ['swap', 'swappiness', '@value'], 'in' => ['value' => 'int:0:100'], 'need' => ['value'], 'what' => 'Swap', 'doc' => 'How readily the kernel swaps: 0 to 100.'],
        ];
    }

    private static function databases(): array
    {
        $pitr = 'Point-in-time recovery';
        $slow = 'The slow query log';

        return [
            'pitr.status' => ['route' => ['GET', '/dbs/pitr'], 'ability' => 'dbs-view', 'cmd' => ['db', 'pitr', 'status', '--json'], 'what' => $pitr,
                'doc' => 'Point-in-time recovery: on or off, the days kept, the binary log, and for each database from when it can be brought back.', 'mcp' => 'DbPitrStatus'],
            'pitr.on' => ['route' => ['POST', '/dbs/pitr'], 'ability' => 'dbs-manage', 'job' => 'db-pitr-on',
                'cmd' => ['db', 'pitr', 'on', ['--days=', 'days'], '--yes'], 'in' => ['days' => 'int:1:35'], 'what' => $pitr,
                'doc' => 'Turn point-in-time recovery on: MariaDB restarts once to start its binary log, then a base of every database is taken.'],
            'pitr.off' => ['route' => ['DELETE', '/dbs/pitr'], 'ability' => 'dbs-manage', 'job' => 'db-pitr-off',
                'cmd' => ['db', 'pitr', 'off', ['--restart', 'restart']], 'in' => ['restart' => 'bool'], 'what' => $pitr,
                'doc' => 'Turn point-in-time recovery off. The bases stay (deleting them is the server\'s shell); with restart the database server stops writing its binary log now.'],
            'pitr.base' => ['route' => ['POST', '/dbs/pitr/base'], 'ability' => 'dbs-manage', 'job' => 'db-pitr-base',
                'cmd' => ['db', 'pitr', 'base', '?database'], 'in' => ['database' => 'db'], 'what' => $pitr, 'doc' => 'Take a base now — of one database, or of every one.'],
            'pitr.points' => ['route' => ['GET', '/dbs/{name}/pitr'], 'ability' => 'dbs-view', 'cmd' => ['db', 'pitr', 'points', '@name', '--json'], 'in' => ['name' => 'db'], 'what' => $pitr,
                'doc' => 'A database\'s bases, and from when it can be brought back.'],
            'pitr.recover' => ['route' => ['POST', '/dbs/{name}/pitr/recover'], 'ability' => 'dbs-manage', 'job' => 'db-pitr-recover',
                'cmd' => ['db', 'pitr', 'recover', '@name', ['--to=', 'to'], ['--ago=', 'ago'], ['--as=', 'as'], ['--skip-refused', 'skip_refused'], '--json'],
                'in' => ['name' => 'db', 'to' => 'datetime', 'ago' => 'ago', 'as' => 'db', 'skip_refused' => 'bool'], 'one_of' => ['to', 'ago'], 'what' => $pitr,
                'doc' => 'A database as it was at a moment, into a new database beside it: the one in use is never touched. The job\'s output has the new database\'s name, user and password.', 'mcp' => 'DbPitrRecover'],
            'slowlog.status' => ['route' => ['GET', '/dbs/slowlog'], 'ability' => 'dbs-view', 'cmd' => ['db', 'slowlog', 'status', '--json'], 'what' => $slow,
                'doc' => 'The slow query log: on or off, its limit, its size.'],
            'slowlog.on' => ['route' => ['PUT', '/dbs/slowlog'], 'ability' => 'dbs-manage', 'job' => 'db-slowlog-on',
                'cmd' => ['db', 'slowlog', 'on', ['--seconds=', 'seconds'], ['--no-index', 'no_index']], 'in' => ['seconds' => 'seconds', 'no_index' => 'bool'], 'what' => $slow,
                'doc' => 'Write down the queries that take longer than seconds — and, with no_index, the ones that use no index. No restart.'],
            'slowlog.off' => ['route' => ['DELETE', '/dbs/slowlog'], 'ability' => 'dbs-manage', 'job' => 'db-slowlog-off', 'cmd' => ['db', 'slowlog', 'off'], 'what' => $slow, 'doc' => 'Stop writing the slow query log.'],
            'slowlog.digest' => ['route' => ['GET', '/dbs/slowlog/digest'], 'ability' => 'dbs-view',
                'cmd' => ['db', 'slowlog', 'digest', '?app', ['--db=', 'db'], ['--range=', 'range'], ['--top=', 'top'], '--json'],
                'in' => ['app' => 'app', 'db' => 'db', 'range' => 'enum:1h|6h|24h|7d|30d|all', 'top' => 'int:1:100'], 'what' => $slow,
                'doc' => 'Which queries cost the time, by database and app: their shape, never their values — count, total and worst time, rows read for rows returned.', 'mcp' => 'DbSlowlogDigest'],
            'slowlog.clear' => ['route' => ['POST', '/dbs/slowlog/clear'], 'ability' => 'dbs-manage', 'job' => 'db-slowlog-clear', 'cmd' => ['db', 'slowlog', 'clear'], 'what' => $slow, 'doc' => 'Empty the slow query log.'],
        ];
    }

    private static function wordpress(): array
    {
        $what = 'WordPress';

        return [
            'wp.list' => ['route' => ['GET', '/wordpress'], 'ability' => 'wordpress-view', 'cmd' => ['wp', 'list', '--json'], 'what' => $what,
                'doc' => 'Every WordPress on the server: its version, what is behind.', 'mcp' => 'WordpressList'],
            'wp.status' => ['route' => ['GET', '/apps/{name}/wordpress'], 'ability' => 'wordpress-view', 'cmd' => ['wp', '@name', 'status', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'An app\'s WordPress: core, plugins and themes with the updates that wait, whether Cipi may update it (code kept in Git is updated by a deploy), its snapshots.', 'mcp' => 'WordpressStatus'],
            'wp.update' => ['route' => ['POST', '/apps/{name}/wordpress/update'], 'ability' => 'wordpress-manage', 'job' => 'wp-update',
                'cmd' => ['wp', '@name', 'update', '?what', ['--only=', 'only'], ['--no-snapshot', 'no_snapshot'], '--json'],
                'in' => ['name' => 'app', 'what' => 'enum:core|plugins|themes|all', 'only' => 'list:word', 'no_snapshot' => 'bool'], 'what' => $what,
                'doc' => 'Update core, plugins, themes or all — a snapshot of the database and the files first, a check that the site still answers after, and back by itself when it does not.', 'mcp' => 'WordpressUpdate'],
            'wp.update.db' => ['route' => ['POST', '/apps/{name}/wordpress/update-db'], 'ability' => 'wordpress-manage', 'job' => 'wp-update-db',
                'cmd' => ['wp', '@name', 'update', '--db'], 'in' => ['name' => 'app'], 'what' => $what, 'doc' => 'Run WordPress\' database update, after a core update that asks for it.'],
            'wp.snapshots' => ['route' => ['GET', '/apps/{name}/wordpress/snapshots'], 'ability' => 'wordpress-view', 'cmd' => ['wp', '@name', 'snapshots', '--json'], 'in' => ['name' => 'app'], 'what' => $what,
                'doc' => 'The snapshots taken before updates: when, why, what they hold.'],
            'wp.rollback' => ['route' => ['POST', '/apps/{name}/wordpress/rollback'], 'ability' => 'wordpress-manage', 'job' => 'wp-rollback',
                'cmd' => ['wp', '@name', 'rollback', '?snapshot', '--yes', '--json'], 'in' => ['name' => 'app', 'snapshot' => 'id'], 'what' => $what,
                'doc' => 'Put a snapshot back — the last one, when none is named: the database and the files as they were.', 'mcp' => 'WordpressRollback'],
            'wp.login' => ['route' => ['POST', '/apps/{name}/wordpress/login'], 'ability' => 'wordpress-manage',
                'cmd' => ['wp', '@name', 'login', ['--user=', 'user'], '--json'], 'in' => ['name' => 'app', 'user' => 'user'], 'what' => $what,
                'doc' => 'A link into wp-admin as an administrator: good once, for a minute. Notified and logged.'],
        ];
    }

    private static function docker(): array
    {
        $what = 'Docker services';

        return [
            'docker.list' => ['route' => ['GET', '/docker'], 'ability' => 'docker-view', 'cmd' => ['docker', 'list', '--json'], 'what' => $what,
                'doc' => 'Docker installed or not, every service — a preset, an image or a project with its containers: state, the ports it answers on 127.0.0.1, limits — and the registries Docker is signed in to.', 'mcp' => 'DockerList'],
            'docker.presets' => ['route' => ['GET', '/docker/presets'], 'ability' => 'docker-view', 'cmd' => ['docker', 'presets', '--json'], 'what' => $what,
                'doc' => 'The services ready to add: mailpit, gotenberg, rabbitmq, mongodb.'],
            'docker.install' => ['route' => ['POST', '/docker/install'], 'ability' => 'docker-manage', 'job' => 'docker-install', 'cmd' => ['docker', 'install'], 'what' => $what,
                'doc' => 'Install Docker from Ubuntu\'s own packages, set to publish on 127.0.0.1.'],
            'docker.add' => ['route' => ['POST', '/docker/services'], 'ability' => 'docker-manage', 'job' => 'docker-add',
                'cmd' => ['docker', 'add', '@name', ['--preset=', 'preset'], ['--tag=', 'tag'], ['--image=', 'image'], ['--port=', 'port'], ['--volume=', 'volume'], ['--command=', 'command'],
                    ['--git=', 'git'], ['--branch=', 'branch'], ['--path=', 'path'], ['--compose=staged', 'staged'], ['--memory=', 'memory'], ['--cpus=', 'cpus'], ['--app=', 'app'], ['--env=', 'env']],
                'in' => ['name' => 'service', 'preset' => 'enum:mailpit|gotenberg|rabbitmq|mongodb', 'tag' => 'tag', 'image' => 'image', 'port' => 'ports', 'volume' => 'cpath', 'command' => 'text',
                    'git' => 'git', 'branch' => 'gitref', 'path' => 'relpath', 'staged' => 'bool', 'memory' => 'mem', 'cpus' => 'cpus', 'app' => 'app', 'env' => 'env'],
                'need' => ['name'], 'one_of' => ['preset', 'image', 'git', 'staged'], 'what' => $what,
                'doc' => 'Add a service and start it: a preset; any image (with port, and volume, command if it needs them; a private one after docker.login); or a Compose project — from Git (git, branch, path: a private repository is read with docker.key) or the compose file sent with docker.stage (staged: true). A project\'s compose file is read and checked first: no privileged, no capabilities, no device, no host network, nothing mounted from outside its folder. Every port is published on 127.0.0.1 only. For a project, env feeds its ${VARIABLES}.', 'mcp' => 'DockerAdd'],
            'docker.stage' => ['route' => ['PUT', '/docker/staged/{service}'], 'ability' => 'docker-manage', 'stdin' => 'compose',
                'cmd' => ['docker', 'stage', '@service', ['--env=', 'env'], '--json'], 'in' => ['service' => 'service', 'compose' => 'file:256', 'env' => 'env'], 'need' => ['compose'], 'what' => $what,
                'doc' => 'Send a project\'s compose file (its text, 256 KB at most) to be read and checked: {ok: true, containers: [service, image, build, ports]} — kept for docker.add with staged: true — or {ok: false, errors: [what it asks that is refused, one a line]}. env: the values its ${VARIABLES} need, for the check.'],
            'docker.key' => ['route' => ['POST', '/docker/keys/{service}'], 'ability' => 'docker-manage', 'cmd' => ['docker', 'key', '@service', '--json'], 'in' => ['service' => 'service'], 'what' => $what,
                'doc' => 'The deploy key a project\'s private repository is read with (made the first time, the same after): add its public_key to the repository, read access.'],
            'docker.login' => ['route' => ['PUT', '/docker/registries/{registry}'], 'ability' => 'docker-manage', 'out' => 'text', 'stdin' => 'password',
                'cmd' => ['docker', 'login', '@registry', ['--username=', 'username']], 'in' => ['registry' => 'registry', 'username' => 'login', 'password' => 'regtoken'], 'need' => ['username', 'password'], 'what' => $what,
                'doc' => 'Sign Docker in to a private registry (the password or token goes to docker login\'s standard input, kept in root\'s Docker configuration): its images can then be added.'],
            'docker.logout' => ['route' => ['DELETE', '/docker/registries/{registry}'], 'ability' => 'docker-manage', 'out' => 'text', 'cmd' => ['docker', 'logout', '@registry'], 'in' => ['registry' => 'registry'], 'what' => $what,
                'doc' => 'Sign Docker out of a registry: its credentials leave the server.'],
            'docker.show' => ['route' => ['GET', '/docker/services/{service}'], 'ability' => 'docker-view', 'cmd' => ['docker', 'show', '@service', '--json'], 'in' => ['service' => 'service'], 'what' => $what,
                'doc' => 'A service: state, image, ports, limits, the names of its variables, the lines for the app\'s .env (values hidden).'],
            'docker.env' => ['route' => ['GET', '/docker/services/{service}/env'], 'ability' => 'docker-manage', 'cmd' => ['docker', 'show', '@service', '--secrets', '--json'], 'in' => ['service' => 'service'], 'what' => $what,
                'doc' => 'A service with the values of its variables — the passwords a preset made.'],
            'docker.start' => ['route' => ['POST', '/docker/services/{service}/start'], 'ability' => 'docker-manage', 'job' => 'docker-start', 'cmd' => ['docker', 'start', '@service'], 'in' => ['service' => 'service'], 'what' => $what, 'doc' => 'Start a service.'],
            'docker.stop' => ['route' => ['POST', '/docker/services/{service}/stop'], 'ability' => 'docker-manage', 'job' => 'docker-stop', 'cmd' => ['docker', 'stop', '@service'], 'in' => ['service' => 'service'], 'what' => $what, 'doc' => 'Stop a service.'],
            'docker.restart' => ['route' => ['POST', '/docker/services/{service}/restart'], 'ability' => 'docker-manage', 'job' => 'docker-restart', 'cmd' => ['docker', 'restart', '@service'], 'in' => ['service' => 'service'], 'what' => $what, 'doc' => 'Restart a service.'],
            'docker.logs' => ['route' => ['GET', '/docker/services/{service}/logs'], 'ability' => 'docker-view', 'out' => 'text',
                'cmd' => ['docker', 'logs', '@service', ['--lines=', 'lines'], ['--service=', 'container']], 'in' => ['service' => 'service', 'lines' => 'int:1:2000', 'container' => 'word'], 'what' => $what,
                'doc' => 'What a service wrote — for a project, all its containers, or the one named by container.'],
            'docker.pull' => ['route' => ['POST', '/docker/services/{service}/pull'], 'ability' => 'docker-manage', 'job' => 'docker-pull', 'cmd' => ['docker', 'pull', '@service'], 'in' => ['service' => 'service'], 'what' => $what,
                'doc' => 'Pull a service\'s image again and restart on it. A project: its repository read again, its compose file checked again, pulled and built — refused or failed, it runs as before.'],
            'docker.remove' => ['route' => ['DELETE', '/docker/services/{service}'], 'ability' => 'docker-manage', 'job' => 'docker-remove',
                'cmd' => ['docker', 'remove', '@service', ['--purge', 'purge'], '--yes'], 'in' => ['service' => 'service', 'purge' => 'bool'], 'what' => $what,
                'doc' => 'Remove a service. Its data stays (a project: its folder and volumes), unless purge — which takes a project\'s deploy key too.'],
        ];
    }

    private static function mailer(): array
    {
        $what = 'Cipi Mailer';
        $v = 'mailer-view';
        $m = 'mailer-manage';

        return [
            'mailer.status' => ['route' => ['GET', '/mailer'], 'ability' => $v, 'cmd' => ['mailer', 'status', '--json'], 'what' => $what,
                'doc' => 'The mail service: installed, running, its name and ports, who may reach them, the relay, how many domains and users, the queue, what was sent today.', 'mcp' => 'MailerStatus'],
            'mailer.check' => ['route' => ['GET', '/mailer/check'], 'ability' => $v, 'cmd' => ['mailer', 'check', '?domain', '--json'], 'in' => ['domain' => 'maildomain'], 'what' => $what,
                'doc' => 'Can this server deliver — outbound port 25, its name, reverse DNS, certificate, blocklists — and is each domain\'s DNS right: SPF, DKIM, DMARC, with the record to publish.', 'mcp' => 'MailerCheck'],
            'mailer.install' => ['route' => ['POST', '/mailer/install'], 'ability' => $m, 'job' => 'mailer-install',
                'cmd' => ['mailer', 'install', ['--hostname=', 'hostname'], ['--port=', 'port'], ['--implicit=', 'implicit']],
                'in' => ['hostname' => 'maildomain', 'port' => 'int:26:65535', 'implicit' => 'setting'], 'need' => ['hostname'], 'what' => $what,
                'doc' => 'Install the mail service (send-only Postfix, OpenDKIM): the name it answers with, the port clients sign in on (587), the implicit-TLS port (465, or off).'],
            'mailer.port' => ['route' => ['PUT', '/mailer/port'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'port', '@port', ['--implicit=', 'implicit']],
                'in' => ['port' => 'int:26:65535', 'implicit' => 'setting'], 'what' => $what,
                'doc' => 'The port clients sign in on — another one where a provider blocks 587 — and the implicit-TLS port (a number, or off). Delivery to the recipients is always their port 25.'],
            'mailer.access' => ['route' => ['PUT', '/mailer/access'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'access', '@addresses'], 'in' => ['addresses' => 'args:cidr'], 'what' => $what,
                'doc' => 'Only these addresses and networks reach the sign-in ports.'],
            'mailer.access.open' => ['route' => ['DELETE', '/mailer/access'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'access', 'open'], 'what' => $what,
                'doc' => 'The sign-in ports are reached from anywhere (a user name, a password and TLS are still asked).'],
            'mailer.power' => ['route' => ['PUT', '/mailer/enabled'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', ['on|off', 'enabled']], 'in' => ['enabled' => 'bool'], 'what' => $what,
                'doc' => 'Close or reopen its ports. Domains, users and keys are kept; what is in the queue is still delivered.'],
            'mailer.tls' => ['route' => ['POST', '/mailer/tls'], 'ability' => $m, 'job' => 'mailer-tls', 'cmd' => ['mailer', 'tls'], 'what' => $what,
                'doc' => 'A Let\'s Encrypt certificate for the service\'s name (it has to point to this server).'],
            'mailer.domains' => ['route' => ['GET', '/mailer/domains'], 'ability' => $v, 'cmd' => ['mailer', 'domain', 'list', '--json'], 'what' => $what,
                'doc' => 'The domains mail is sent for: selector, daily limit, sent today, users.', 'mcp' => 'MailerDomains'],
            'mailer.domain.add' => ['route' => ['POST', '/mailer/domains'], 'ability' => $m,
                'cmd' => ['mailer', 'domain', 'add', '@domain', ['--limit=', 'limit'], ['--selector=', 'selector'], '--json'],
                'in' => ['domain' => 'maildomain', 'limit' => 'int:0:9999999', 'selector' => 'selector'], 'what' => $what,
                'doc' => 'Add a domain: its DKIM key is made, and its first user (smtp@domain). The answer holds the DNS records to publish and that user\'s password — shown this once.'],
            'mailer.domain.show' => ['route' => ['GET', '/mailer/domains/{domain}'], 'ability' => $v, 'cmd' => ['mailer', 'domain', 'show', '@domain', '--json'], 'in' => ['domain' => 'maildomain'], 'what' => $what,
                'doc' => 'A domain: its users, and each DNS record — SPF, DKIM, DMARC — with what to publish and whether it is there.', 'mcp' => 'MailerDomainShow'],
            'mailer.domain.limit' => ['route' => ['PUT', '/mailer/domains/{domain}/limit'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'domain', 'limit', '@domain', '@limit'],
                'in' => ['domain' => 'maildomain', 'limit' => 'int:0:9999999'], 'what' => $what, 'doc' => 'How many messages a day a domain may send (0: no limit).'],
            'mailer.domain.rotate' => ['route' => ['POST', '/mailer/domains/{domain}/rotate'], 'ability' => $m, 'cmd' => ['mailer', 'domain', 'rotate', '@domain', '--json'], 'in' => ['domain' => 'maildomain'], 'what' => $what,
                'doc' => 'A new DKIM key under a new selector. The answer holds the record to publish; the old one can go in a few days.'],
            'mailer.domain.remove' => ['route' => ['DELETE', '/mailer/domains/{domain}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'domain', 'remove', '@domain', '--yes'], 'in' => ['domain' => 'maildomain'], 'what' => $what,
                'doc' => 'Remove a domain, its users and its DKIM key.'],
            'mailer.users' => ['route' => ['GET', '/mailer/users'], 'ability' => $v, 'cmd' => ['mailer', 'user', 'list', '--json'], 'what' => $what,
                'doc' => 'The users that sign in: domain, daily limit, sent today. Never a password.'],
            'mailer.user.add' => ['route' => ['POST', '/mailer/users'], 'ability' => $m, 'cmd' => ['mailer', 'user', 'add', '@user', ['--limit=', 'limit'], '--json'],
                'in' => ['user' => 'mailuser', 'limit' => 'int:0:9999999'], 'what' => $what,
                'doc' => 'A user of a domain already added. It sends from addresses of its own domain and no other. The answer holds its password — shown this once.'],
            'mailer.user.password' => ['route' => ['POST', '/mailer/users/{user}/password'], 'ability' => $m, 'cmd' => ['mailer', 'user', 'password', '@user', '--json'], 'in' => ['user' => 'mailuser'], 'what' => $what,
                'doc' => 'A new password for a user: the old one stops working. Shown this once.'],
            'mailer.user.remove' => ['route' => ['DELETE', '/mailer/users/{user}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'user', 'remove', '@user'], 'in' => ['user' => 'mailuser'], 'what' => $what,
                'doc' => 'A user can no longer sign in.'],
            'mailer.relay' => ['route' => ['PUT', '/mailer/relay'], 'ability' => $m, 'out' => 'text', 'stdin' => 'password',
                'cmd' => ['mailer', 'relay', '@host', ['--port=', 'port'], ['--user=', 'user'], '--password-stdin'],
                'in' => ['host' => 'maildomain', 'port' => 'int:25:65535', 'user' => 'login', 'password' => 'secret'], 'need' => ['user', 'password'], 'what' => $what,
                'doc' => 'Send everything through a relay (a provider\'s SMTP) — where the server\'s provider blocks outbound port 25. The password travels on standard input, never on a command line.'],
            'mailer.relay.off' => ['route' => ['DELETE', '/mailer/relay'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'relay', 'off'], 'what' => $what,
                'doc' => 'Mail leaves from this server itself again.'],
            'mailer.test' => ['route' => ['POST', '/mailer/test'], 'ability' => $m, 'cmd' => ['mailer', 'test', '@from', '@to', '--json'], 'in' => ['from' => 'mailuser', 'to' => 'address'], 'what' => $what,
                'doc' => 'Send a test message from an address of one of the domains, and say how its delivery went.'],
            'mailer.queue' => ['route' => ['GET', '/mailer/queue'], 'ability' => $v, 'cmd' => ['mailer', 'queue', '--json'], 'what' => $what,
                'doc' => 'What waits to be delivered: sender, recipients, the reason of the last attempt.', 'mcp' => 'MailerQueue'],
            'mailer.queue.flush' => ['route' => ['POST', '/mailer/queue/flush'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'queue', 'flush'], 'what' => $what,
                'doc' => 'Try every waiting message again now.'],
            'mailer.queue.delete' => ['route' => ['DELETE', '/mailer/queue/{id}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'queue', 'delete', '@id'], 'in' => ['id' => 'queueid'], 'what' => $what,
                'doc' => 'Delete one message from the queue.'],
            'mailer.queue.clear' => ['route' => ['DELETE', '/mailer/queue'], 'ability' => $m, 'out' => 'text', 'cmd' => ['mailer', 'queue', 'delete', '--all'], 'what' => $what,
                'doc' => 'Delete everything from the queue.'],
            'mailer.log' => ['route' => ['GET', '/mailer/log'], 'ability' => $v, 'cmd' => ['mailer', 'log', ['--lines=', 'lines'], ['--domain=', 'domain'], ['--hours=', 'hours'], '--json'],
                'in' => ['lines' => 'int:1:2000', 'domain' => 'maildomain', 'hours' => 'int:1:720'], 'what' => $what,
                'doc' => 'The deliveries: when, from, to, sent / deferred / bounced, the receiving server\'s answer — and totals by domain. No message\'s content is kept.', 'mcp' => 'MailerLog'],
        ];
    }

    private static function storage(): array
    {
        $what = 'Cipi Storage';
        $v = 'storage-view';
        $m = 'storage-manage';
        $bk = ['bucket' => 'bucket'];

        return [
            'storage.status' => ['route' => ['GET', '/storage'], 'ability' => $v, 'cmd' => ['storage', 'status', '--json'], 'what' => $what,
                'doc' => 'The S3 storage of the server (Garage): installed, running, its endpoint, and every bucket — what it holds, its quota, who reaches it, public or not.', 'mcp' => 'StorageStatus'],
            'storage.install' => ['route' => ['POST', '/storage/install'], 'ability' => $m, 'job' => 'storage-install', 'cmd' => ['storage', 'install'], 'what' => $what,
                'doc' => 'Install the storage: Garage, one node, S3 on 127.0.0.1:3900 — reached by the apps of the server, and by nothing else until asked.'],
            'storage.buckets' => ['route' => ['GET', '/storage/buckets'], 'ability' => $v, 'cmd' => ['storage', 'bucket', 'list', '--json'], 'what' => $what,
                'doc' => 'The buckets and their totals.', 'mcp' => 'StorageBuckets'],
            'storage.bucket.create' => ['route' => ['POST', '/storage/buckets'], 'ability' => $m, 'out' => 'text',
                'cmd' => ['storage', 'bucket', 'create', '@name', ['--quota=', 'quota'], ['--max-objects=', 'max_objects']],
                'in' => ['name' => 'bucket', 'quota' => 'quota', 'max_objects' => 'int:1:999999999999'], 'what' => $what,
                'doc' => 'A bucket, private: no key reaches it until one is allowed or an app linked.', 'mcp' => 'StorageBucketCreate'],
            'storage.bucket.show' => ['route' => ['GET', '/storage/buckets/{bucket}'], 'ability' => $v, 'cmd' => ['storage', 'bucket', 'show', '@bucket', '--json'], 'in' => $bk, 'what' => $what,
                'doc' => 'A bucket: objects, bytes, quota, its apps, its keys and their scopes, lifecycle rules, CORS origins, public or not and on which domain.', 'mcp' => 'StorageBucketShow'],
            'storage.bucket.quota' => ['route' => ['PUT', '/storage/buckets/{bucket}/quota'], 'ability' => $m, 'out' => 'text',
                'cmd' => ['storage', 'bucket', 'quota', '@bucket', '@quota', ['--max-objects=', 'max_objects']], 'in' => $bk + ['quota' => 'quota', 'max_objects' => 'count'], 'what' => $what,
                'doc' => 'The most a bucket may hold: a size (or none), and a number of objects (or none).'],
            'storage.bucket.delete' => ['route' => ['DELETE', '/storage/buckets/{bucket}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'bucket', 'delete', '@bucket', '--yes'], 'in' => $bk, 'what' => $what,
                'doc' => 'Delete a bucket. It has to be empty: nothing deletes objects on your behalf.'],
            'storage.keys' => ['route' => ['GET', '/storage/keys'], 'ability' => $v, 'cmd' => ['storage', 'key', 'list', '--json'], 'what' => $what,
                'doc' => 'The keys and what each may do on each bucket. Never a secret.'],
            'storage.key.create' => ['route' => ['POST', '/storage/keys'], 'ability' => $m, 'cmd' => ['storage', 'key', 'create', '@name', '--json'], 'in' => ['name' => 'keyname'], 'what' => $what,
                'doc' => 'A key for something that is not an app of this server. The answer holds its secret — shown this once. It reaches no bucket until allowed.'],
            'storage.key.show' => ['route' => ['GET', '/storage/keys/{key}'], 'ability' => $v, 'cmd' => ['storage', 'key', 'show', '@key'], 'in' => ['key' => 'storagekey'], 'what' => $what,
                'doc' => 'A key and its scope on each bucket (the secret is read at the server\'s shell).'],
            'storage.key.delete' => ['route' => ['DELETE', '/storage/keys/{key}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'key', 'delete', '@key', '--yes'], 'in' => ['key' => 'storagekey'], 'what' => $what,
                'doc' => 'Delete a key: it opens nothing any more.'],
            'storage.allow' => ['route' => ['PUT', '/storage/buckets/{bucket}/keys/{key}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'allow', '@bucket', '@key', ['--scope=', 'scope']],
                'in' => $bk + ['key' => 'storagekey', 'scope' => 'enum:read|write|read-write|full'], 'what' => $what,
                'doc' => 'What a key may do on a bucket — read, write, read-write, or full (which also changes the bucket\'s settings). Exactly that scope: what it had and is not in it is taken away.'],
            'storage.deny' => ['route' => ['DELETE', '/storage/buckets/{bucket}/keys/{key}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'deny', '@bucket', '@key'], 'in' => $bk + ['key' => 'storagekey'], 'what' => $what,
                'doc' => 'A key no longer reaches a bucket.'],
            'storage.link' => ['route' => ['PUT', '/storage/buckets/{bucket}/apps/{name}'], 'ability' => $m, 'out' => 'text',
                'cmd' => ['storage', 'link', '@bucket', '@name', ['--scope=', 'scope'], ['--no-env', 'no_env']], 'in' => $bk + ['name' => 'app', 'scope' => 'enum:read|write|read-write', 'no_env' => 'bool'], 'what' => $what,
                'doc' => 'Give an app a key of its own on a bucket, and AWS_* in its .env. Several apps can share one bucket, each with its own key.', 'mcp' => 'StorageLink'],
            'storage.unlink' => ['route' => ['DELETE', '/storage/buckets/{bucket}/apps/{name}'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'unlink', '@bucket', '@name'], 'in' => $bk + ['name' => 'app'], 'what' => $what,
                'doc' => 'An app no longer reaches a bucket; the other apps on it are untouched.'],
            'storage.lifecycle' => ['route' => ['PUT', '/storage/buckets/{bucket}/lifecycle'], 'ability' => $m, 'out' => 'text',
                'cmd' => ['storage', 'lifecycle', '@bucket', ['--expire-days=', 'expire_days'], ['--prefix=', 'prefix'], ['--abort-days=', 'abort_days']],
                'in' => $bk + ['expire_days' => 'int:1:99999', 'prefix' => 'prefix', 'abort_days' => 'int:1:9999'], 'what' => $what,
                'doc' => 'Delete objects (all, or those under a prefix) a number of days after they were written, and clean uploads left unfinished. Deleted is deleted: there are no versions.'],
            'storage.lifecycle.off' => ['route' => ['DELETE', '/storage/buckets/{bucket}/lifecycle'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'lifecycle', '@bucket', 'off'], 'in' => $bk, 'what' => $what,
                'doc' => 'A bucket deletes nothing by itself any more.'],
            'storage.cors' => ['route' => ['PUT', '/storage/buckets/{bucket}/cors'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'cors', '@bucket', '@origins'], 'in' => $bk + ['origins' => 'args:origin'], 'what' => $what,
                'doc' => 'The origins whose pages may read and upload straight from the browser.'],
            'storage.cors.off' => ['route' => ['DELETE', '/storage/buckets/{bucket}/cors'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'cors', '@bucket', 'off'], 'in' => $bk, 'what' => $what,
                'doc' => 'A bucket answers no other site\'s scripts.'],
            'storage.public' => ['route' => ['PUT', '/storage/buckets/{bucket}/public'], 'ability' => $m, 'job' => 'storage-public', 'cmd' => ['storage', 'public', '@bucket', 'on', ['--domain=', 'domain']],
                'in' => $bk + ['domain' => 'maildomain'], 'need' => ['domain'], 'what' => $what,
                'doc' => 'Let anyone read a bucket, as a site on a domain that points to this server (HTTPS by Let\'s Encrypt). Reading only: writing still takes a key.'],
            'storage.public.off' => ['route' => ['DELETE', '/storage/buckets/{bucket}/public'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'public', '@bucket', 'off'], 'in' => $bk, 'what' => $what,
                'doc' => 'A bucket is private again: only its keys read it.'],
            'storage.endpoint' => ['route' => ['PUT', '/storage/endpoint'], 'ability' => $m, 'job' => 'storage-endpoint', 'cmd' => ['storage', 'endpoint', '@domain'], 'in' => ['domain' => 'maildomain'], 'what' => $what,
                'doc' => 'Put the S3 API on a domain with HTTPS, for other servers. A key is asked, as always.'],
            'storage.endpoint.off' => ['route' => ['DELETE', '/storage/endpoint'], 'ability' => $m, 'out' => 'text', 'cmd' => ['storage', 'endpoint', 'off'], 'what' => $what,
                'doc' => 'The S3 API answers this server only.'],
        ];
    }

    private static function server(): array
    {
        return [
            'encryption.status' => ['route' => ['GET', '/encryption'], 'ability' => 'status-view', 'cmd' => ['encryption', 'status', '--json'], 'what' => 'Encryption at rest',
                'doc' => 'Encryption at rest: on or off, the volume, what is on it, how the key is kept. Read-only: a disk\'s key does not go through a panel.', 'mcp' => 'EncryptionStatus'],
            'sshport.show' => ['route' => ['GET', '/ssh/port'], 'ability' => 'ssh-view', 'cmd' => ['ssh', 'port', '--json'], 'what' => 'The SSH port',
                'doc' => 'The port SSH answers on, and a change that waits to be confirmed.'],
            'sshport.move' => ['route' => ['PUT', '/ssh/port'], 'ability' => 'ssh-manage', 'job' => 'ssh-port-move', 'cmd' => ['ssh', 'port', 'move', '@port'], 'in' => ['port' => 'sshport'], 'need' => ['port'], 'what' => 'The SSH port',
                'doc' => 'Move SSH: it answers the old port and the new one until the change is confirmed; unconfirmed, it goes back by itself after ten minutes.'],
            'sshport.confirm' => ['route' => ['POST', '/ssh/port/confirm'], 'ability' => 'ssh-manage', 'job' => 'ssh-port-confirm', 'cmd' => ['ssh', 'port', 'confirm', '--force'], 'what' => 'The SSH port',
                'doc' => 'Close the old port. Only once someone has signed in through the new one: the panel cannot see that.'],
            'sshport.revert' => ['route' => ['POST', '/ssh/port/revert'], 'ability' => 'ssh-manage', 'job' => 'ssh-port-revert', 'cmd' => ['ssh', 'port', 'revert'], 'what' => 'The SSH port',
                'doc' => 'Give the change up: back to the port of before.'],
            'realip.sources' => ['route' => ['GET', '/firewall/real-ip/sources'], 'ability' => 'firewall-view', 'cmd' => ['nginx', 'real-ip', 'sources', '--json'], 'what' => 'The visitor\'s address behind a proxy',
                'doc' => 'What nginx can be told it is behind: Cloudflare, a proxy or balancer, a tunnel on this server, a CDN, a list of your own, the PROXY protocol.'],
            'realip.proxy' => ['route' => ['PUT', '/firewall/real-ip/proxy'], 'ability' => 'firewall-manage', 'job' => 'real-ip-proxy',
                'cmd' => ['nginx', 'real-ip', 'proxy', '@addresses', ['--header=', 'header']], 'in' => ['addresses' => 'args:cidr', 'header' => 'header'], 'need' => ['addresses'], 'what' => 'The visitor\'s address behind a proxy',
                'doc' => 'Behind a load balancer, a reverse proxy or a Cipi balancer: believe the header only from these addresses.'],
            'realip.tunnel' => ['route' => ['PUT', '/firewall/real-ip/tunnel'], 'ability' => 'firewall-manage', 'job' => 'real-ip-tunnel',
                'cmd' => ['nginx', 'real-ip', 'tunnel', ['--header=', 'header']], 'in' => ['header' => 'header'], 'what' => 'The visitor\'s address behind a proxy',
                'doc' => 'Behind an agent on this server (ngrok, Tailscale Funnel, frp…): believe the header from this server only.'],
            'realip.cdn' => ['route' => ['PUT', '/firewall/real-ip/cdn'], 'ability' => 'firewall-manage', 'job' => 'real-ip-cdn',
                'cmd' => ['nginx', 'real-ip', '@cdn'], 'in' => ['cdn' => 'enum:fastly|bunny|cloudfront'], 'need' => ['cdn'], 'what' => 'The visitor\'s address behind a proxy',
                'doc' => 'Behind a CDN whose addresses are published: read now, and again every night.'],
            'realip.url' => ['route' => ['PUT', '/firewall/real-ip/url'], 'ability' => 'firewall-manage', 'job' => 'real-ip-url',
                'cmd' => ['nginx', 'real-ip', 'url', '@url', ['--header=', 'header']], 'in' => ['url' => 'url', 'header' => 'header'], 'need' => ['url'], 'what' => 'The visitor\'s address behind a proxy',
                'doc' => 'Believe the header from the addresses of a list of your own (https), read every night.'],
            'realip.proxy_protocol' => ['route' => ['PUT', '/firewall/real-ip/proxy-protocol'], 'ability' => 'firewall-manage', 'job' => 'real-ip-proxy-protocol',
                'cmd' => ['nginx', 'real-ip', 'proxy-protocol', '@addresses', ['--port=', 'port']], 'in' => ['addresses' => 'args:cidr', 'port' => 'int:1024:65535'], 'need' => ['addresses'], 'what' => 'The visitor\'s address behind a proxy',
                'doc' => 'Behind something that forwards TCP: the PROXY protocol on a port of its own, open to these addresses only.'],
            'logforward.status' => ['route' => ['GET', '/logs/forward'], 'ability' => 'status-view', 'cmd' => ['logs', 'forward', 'status', '--json'], 'what' => 'Log forwarding',
                'doc' => 'Whether the logs are copied to a syslog server, which, and what is followed. Where they go is the server\'s shell.'],
            'logforward.test' => ['route' => ['POST', '/logs/forward/test'], 'ability' => 'services-manage', 'cmd' => ['logs', 'forward', 'test', '--json'], 'what' => 'Log forwarding',
                'doc' => 'Send a test line to the syslog server.'],
            'cache.params' => ['route' => ['PUT', '/apps/{name}/cache/params'], 'ability' => 'nginx-manage', 'job' => 'cache-params',
                'cmd' => ['cache', '@name', 'params', 'set', '?params'], 'in' => ['name' => 'app', 'params' => 'args:word'], 'what' => 'An app\'s own tracking parameters',
                'doc' => 'The whole list of the query parameters that do not change the app\'s pages (a campaign\'s, a newsletter\'s): 20 at most; none clears it.'],
            'cache.warm' => ['route' => ['PUT', '/apps/{name}/cache/warm'], 'ability' => 'nginx-manage', 'job' => 'cache-warm',
                'cmd' => ['cache', '@name', 'warm', ['on|off', 'enabled'], ['--max=', 'max']], 'in' => ['name' => 'app', 'enabled' => 'bool', 'max' => 'int:1:200'], 'need' => ['enabled'], 'what' => 'Warming the page cache',
                'doc' => 'Ask for the home page and the sitemap\'s pages again after a purge or a deploy — max of them.'],
            'cache.warm.now' => ['route' => ['POST', '/apps/{name}/cache/warm'], 'ability' => 'nginx-manage', 'job' => 'cache-warm-now',
                'cmd' => ['cache', '@name', 'warm', 'now', '--json'], 'in' => ['name' => 'app'], 'what' => 'Warming the page cache', 'doc' => 'Warm an app\'s page cache now.'],
        ];
    }

    /**
     * Ready-made applications (Cipi 6.3.0). The catalogue is the core's, and it
     * is closed: an entry is an id, never a repository or a package. The
     * administrator's password is made by Cipi and is in the job's result,
     * like the SSH and database passwords of any new app.
     */
    private static function marketplace(): array
    {
        $what = 'The marketplace';
        $app = ['name' => 'app'];

        return [
            'marketplace.list' => ['route' => ['GET', '/marketplace'], 'ability' => 'apps-view', 'min' => '6.3.0', 'cmd' => ['marketplace', 'list', '--json'], 'what' => $what,
                'doc' => 'The applications Cipi installs ready to use, in alphabetical order: what each is for, its PHP and its database, how one signs in, and what it needs on the server — installed already or not.', 'mcp' => 'MarketplaceList'],
            'marketplace.show' => ['route' => ['GET', '/marketplace/{id}'], 'ability' => 'apps-view', 'min' => '6.3.0', 'cmd' => ['marketplace', 'show', '@id', '--json'], 'in' => ['id' => 'id'], 'what' => $what,
                'doc' => 'One application of the marketplace.'],
            'marketplace.install' => ['route' => ['POST', '/marketplace/{id}/install'], 'ability' => 'apps-create', 'min' => '6.3.0', 'job' => 'marketplace-install', 'stdin' => 'db_password',
                'cmd' => ['marketplace', 'install', '@id', ['--domain=', 'domain'], ['--user=', 'user'], ['--admin-email=', 'admin_email'], ['--admin-user=', 'admin_user'], ['--php=', 'php'], ['--engine=', 'engine'],
                    ['--sqlite', 'sqlite'], ['--db-host=', 'db_host'], ['--db-port=', 'db_port'], ['--db-name=', 'db_name'], ['--db-user=', 'db_user'], ['--db-password-stdin', 'db_password'],
                    ['--imap-host=', 'imap_host'], ['--smtp-host=', 'smtp_host'], ['--ssl', 'ssl'], '--yes'],
                'in' => ['id' => 'id', 'domain' => 'newdomain', 'user' => 'newapp', 'admin_email' => 'address', 'admin_user' => 'adminuser', 'php' => 'php', 'engine' => 'enum:mariadb|pgsql',
                    'sqlite' => 'bool', 'db_host' => 'dbhost', 'db_port' => 'int:1:65535', 'db_name' => 'dbname', 'db_user' => 'dbuser', 'db_password' => 'dbpass',
                    'imap_host' => 'mailserver', 'smtp_host' => 'mailserver', 'ssl' => 'bool'],
                'need' => ['domain'], 'asks' => ['db_host' => 'db_password', 'db_port' => 'db_host', 'db_name' => 'db_host', 'db_user' => 'db_host', 'db_password' => 'db_host', 'smtp_host' => 'imap_host'], 'what' => $what,
                'doc' => 'Install an application: the app, its database, what it needs on the server (needs, in the list), its first deploy and its administrator. The result has the address and what one signs in with (login, in the list): a user name and a password, a password alone, or an API key, shown only there.', 'mcp' => 'MarketplaceInstall'],
            'marketplace.password' => ['route' => ['POST', '/apps/{name}/marketplace/password'], 'ability' => 'apps-edit', 'min' => '6.3.0', 'job' => 'marketplace-password',
                'cmd' => ['marketplace', 'password', '@name'], 'in' => $app, 'what' => $what, 'doc' => 'A new password for the administrator of an app of the marketplace, or a new API key, made by Cipi: it is in the result, and shown only there. Refused for an application that has neither (login: none).'],
            'marketplace.update' => ['route' => ['POST', '/apps/{name}/marketplace/update'], 'ability' => 'apps-edit', 'min' => '6.3.0', 'job' => 'marketplace-update',
                'cmd' => ['marketplace', 'update', '@name'], 'in' => $app, 'what' => $what, 'doc' => 'Put the current release in place, with its settings and what was added to it kept. An application that comes from its repository (kind: app, in the list) is updated by a deploy, WordPress by its own update.'],
        ];
    }
}
