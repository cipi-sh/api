<?php

namespace CipiApi\Services;

use CipiApi\Models\CipiJob;

/**
 * Runs an entry of {@see CipiOps}: checks every value it is given, makes the
 * `cipi` command out of the entry's fixed words and those values, and either
 * runs it now (its JSON, or its text, is the answer) or queues it as a job.
 *
 * A value reaches the command line in one way only: as itself, checked
 * against its type's pattern, through escapeshellarg. No value can add a
 * flag, a word or a second command — the words and the flags are the
 * entry's. A value that is not what its type says is a
 * {@see CipiOpsInputException} (422) before any command exists.
 */
class CipiOpsService
{
    /**
     * Every service here is required. Laravel's container gives a parameter
     * that has a default its default, unless the class is bound: a
     * `?CipiJobService $jobs = null` was null on every server, and every
     * operation that is a job answered 500 (1.63.0).
     */
    public function __construct(
        protected CipiCliService $cli,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
        protected CipiJobService $jobs,
    ) {}

    /**
     * The command of an operation, for these inputs.
     *
     * @param  array<string, mixed>  $input  route parameters, then the query or the body
     *
     * @throws CipiOpsInputException a value is missing or is not what its type says
     * @throws CipiOpsNotFoundException the app named does not exist
     */
    public function command(string $id, array $input): string
    {
        $op = $this->op($id);
        $types = (array) ($op['in'] ?? []);
        foreach (array_keys($input) as $name) {
            if (! array_key_exists($name, $types)) {
                unset($input[$name]);
            }
        }
        foreach ((array) ($op['need'] ?? []) as $name) {
            if (! $this->given($input, $name)) {
                throw new CipiOpsInputException("{$name} is required");
            }
        }
        foreach ((array) ($op['asks'] ?? []) as $name => $with) {
            if ($this->given($input, $name) && ! $this->given($input, $with)) {
                throw new CipiOpsInputException("{$name} goes with {$with}");
            }
        }
        if (isset($op['one_of'])) {
            $given = array_values(array_filter($op['one_of'], fn ($n) => $this->given($input, $n)));
            if (count($given) !== 1) {
                throw new CipiOpsInputException('one of ' . implode(', ', $op['one_of']) . ' — and one only');
            }
        }

        // What goes to standard input is not on the command line, and is checked all the same.
        // A job may have none: what it was not given is not asked for on the command line either.
        $secret = $op['stdin'] ?? null;
        if ($secret !== null && (! isset($op['job']) || $this->given($input, $secret))) {
            $this->values($op['stdin'], $types[$op['stdin']], $input[$op['stdin']] ?? null);
        }

        $parts = [];
        foreach ($op['cmd'] as $part) {
            if (is_string($part)) {
                $sigil = $part[0];
                if ($sigil !== '@' && $sigil !== '?') {
                    $parts[] = $part;

                    continue;
                }
                $name = substr($part, 1);
                if (! $this->given($input, $name)) {
                    if ($sigil === '@') {
                        throw new CipiOpsInputException("{$name} is required");
                    }

                    continue;
                }
                foreach ($this->values($name, $types[$name], $input[$name]) as $value) {
                    $parts[] = $this->word($types[$name], $value);
                }

                continue;
            }

            [$form, $name] = $part;
            $type = $types[$name];
            if ($form === 'k=v') {
                foreach ($this->values($name, $type, $input[$name] ?? null) as $pair) {
                    $parts[] = escapeshellarg($pair);
                }
            } elseif (str_contains($form, '|')) {
                [$yes, $no] = explode('|', $form, 2);
                $parts[] = $this->bool($name, $input[$name] ?? null) ? $yes : $no;
            } elseif (! $this->given($input, $name)) {
                continue;
            } elseif ($name === $secret) {
                $parts[] = $form;
            } elseif (str_ends_with($form, '=')) {
                foreach ($this->values($name, $type, $input[$name]) as $value) {
                    $parts[] = $form . $this->word($type, $value);
                }
            } elseif ($this->bool($name, $input[$name])) {
                $parts[] = $form;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Run an operation that answers at once.
     *
     * @return mixed the command's JSON, or ['output' => its text] for a text operation
     *
     * @throws CipiOpsRefusedException the command ran and said no (its first error line)
     * @throws \RuntimeException an older core, or no answer
     */
    public function run(string $id, array $input): mixed
    {
        $op = $this->op($id);
        $this->version->require(self::min($op), $op['what']);
        $command = $this->command($id, $input);

        // A secret is one line; a file's text goes as it is, every line.
        $result = match (true) {
            ! isset($op['stdin']) => $this->cli->run($command),
            str_starts_with((string) $op['in'][$op['stdin']], 'file:') => $this->cli->runWithText($command, (string) $input[$op['stdin']]),
            default => $this->cli->runWithInput($command, (string) $input[$op['stdin']]),
        };
        $output = (string) ($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new CipiOpsRefusedException(self::firstLine($output, 'cipi ' . $op['cmd'][0] . ' failed'));
        }
        if (($op['out'] ?? 'json') === 'text') {
            return ['output' => self::plain($output)];
        }
        $decoded = self::decode($output);
        if ($decoded === null) {
            throw new \RuntimeException('cipi ' . $op['cmd'][0] . ' did not answer in JSON (Cipi CLI ≥ ' . self::min($op) . ' required)');
        }

        return $decoded;
    }

    /**
     * Queue an operation that is a job.
     *
     * @throws \RuntimeException an older core
     */
    public function dispatch(string $id, array $input): CipiJob
    {
        $op = $this->op($id);
        if (! isset($op['job'])) {
            throw new \LogicException("{$id} is not a job");
        }
        $this->version->require(self::min($op), $op['what']);
        $command = $this->command($id, $input);
        // What the job says it was asked: the inputs, never the secret among them. That goes
        // beside them, encrypted in the queue, and to the command's standard input.
        $params = array_intersect_key($input, (array) ($op['in'] ?? []));
        $secret = $op['stdin'] ?? null;
        if ($secret === null) {
            return $this->jobs->dispatch($op['job'], $command, $params);
        }
        $value = $this->given($input, $secret) ? (string) $input[$secret] : null;
        unset($params[$secret]);

        return $this->jobs->dispatch($op['job'], $command, $params, $value);
    }

    /** The Cipi an operation needs. */
    private static function min(array $op): string
    {
        return (string) ($op['min'] ?? CipiOps::MIN_CIPI);
    }

    public function isJob(string $id): bool
    {
        return isset($this->op($id)['job']);
    }

    /** @return array<string, mixed> */
    protected function op(string $id): array
    {
        return CipiOps::get($id) ?? throw new \LogicException("No operation '{$id}'");
    }

    /**
     * A value on the command line. One of a closed list, or a number, is a
     * bare word — it has been compared with the list, or is digits. Anything
     * else is quoted for the shell.
     */
    private function word(string $type, string $value): string
    {
        return preg_match('/^(enum|int|sshport)(:|$)/', $type) === 1 ? $value : escapeshellarg($value);
    }

    private function given(array $input, string $name): bool
    {
        $v = $input[$name] ?? null;

        return ! ($v === null || $v === '' || $v === []);
    }

    private function bool(string $name, mixed $value): bool
    {
        $b = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (! is_bool($b)) {
            throw new CipiOpsInputException("{$name} is true or false");
        }

        return $b;
    }

    /**
     * A value as the strings that go on the command line: one for most types,
     * several for a list of arguments or a map of settings.
     *
     * @return list<string>
     */
    private function values(string $name, string $type, mixed $value): array
    {
        [$kind, $rest] = array_pad(explode(':', $type, 2), 2, '');

        switch ($kind) {
            case 'bool':
                return [$this->bool($name, $value) ? 'true' : 'false'];

            case 'int':
                [$min, $max] = array_map('intval', explode(':', $rest));
                if (! (is_int($value) || (is_string($value) && preg_match('/^\d{1,9}$/', $value))) || (int) $value < $min || (int) $value > $max) {
                    throw new CipiOpsInputException("{$name} is a number, {$min} to {$max}");
                }

                return [(string) (int) $value];

            case 'sshport':
                if (! (is_int($value) || (is_string($value) && preg_match('/^\d{2,5}$/', $value))) || ! ((int) $value === 22 || ((int) $value >= 1024 && (int) $value <= 65535))) {
                    throw new CipiOpsInputException("{$name} is 22, or 1024 to 65535");
                }

                return [(string) (int) $value];

            case 'enum':
                $allowed = explode('|', $rest);
                if (! is_string($value) || ! in_array($value, $allowed, true)) {
                    throw new CipiOpsInputException("{$name} is one of: " . implode(', ', $allowed));
                }

                return [$value];

            case 'json':
                // As a string or as an object it is read as JSON reads it: {} stays an object.
                if (is_string($value)) {
                    $value = json_decode($value);
                }
                if (is_array($value) && ($value === [] || ! array_is_list($value))) {
                    $value = $value === [] ? new \stdClass : $value;
                } elseif (! $value instanceof \stdClass) {
                    throw new CipiOpsInputException("{$name} is a JSON object");
                }
                $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
                if ($json === false || strlen($json) > CipiOps::JSON_MAX) {
                    throw new CipiOpsInputException("{$name} is too large: " . (int) (CipiOps::JSON_MAX / 1000) . ' KB at most');
                }
                if (str_contains($json, "\0")) {
                    throw new CipiOpsInputException("{$name} holds a character that is not text");
                }

                return [$json];

            case 'list':     // one argument, with commas
            case 'args':     // an argument each
                $items = is_array($value) ? array_values($value) : [$value];
                if ($items === [] || count($items) > 64) {
                    throw new CipiOpsInputException("{$name} is a list of 1 to 64");
                }
                $out = [];
                foreach ($items as $item) {
                    $out[] = $this->scalar($name, $rest, $item);
                }
                $out = array_values(array_unique($out));

                return $kind === 'list' ? [implode(',', $out)] : $out;

            case 'settings': // {key: value} → key=value, an argument each
                $keys = explode(',', $rest);
                $value = is_string($value) ? json_decode($value, true) : $value;
                if (! is_array($value) || $value === [] || array_is_list($value)) {
                    throw new CipiOpsInputException("{$name} is an object of " . implode(', ', $keys));
                }
                $out = [];
                foreach ($value as $key => $v) {
                    if (! in_array((string) $key, $keys, true)) {
                        throw new CipiOpsInputException("{$name}: '{$key}' is not a setting — " . implode(', ', $keys));
                    }
                    if (is_bool($v)) {
                        $v = $v ? 'on' : 'off';
                    }
                    $out[] = $key . '=' . $this->scalar("{$name}.{$key}", 'setting', $v);
                }

                return $out;

            case 'env':      // {KEY: value} → KEY=value, a flag each
                $value = is_string($value) ? json_decode($value, true) : $value;
                if (! is_array($value) || array_is_list($value) || count($value) > 40) {
                    throw new CipiOpsInputException("{$name} is an object of variables, 40 at most");
                }
                $out = [];
                foreach ($value as $key => $v) {
                    $out[] = $this->scalar("{$name}: a name", 'envkey', (string) $key) . '=' . $this->scalar("{$name}.{$key}", 'envval', is_bool($v) ? ($v ? 'true' : 'false') : $v);
                }

                return $out;

            case 'file':     // a file's text, every line of it: only ever on standard input
                $max = (int) $rest * 1024;
                if (! is_string($value) || trim($value) === '' || strlen($value) > $max) {
                    throw new CipiOpsInputException("{$name} is a file's text, {$rest} KB at most");
                }
                if (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8')) {
                    throw new CipiOpsInputException("{$name} holds a character that is not text");
                }

                return [$value];

            case 'app':
                $app = $this->scalar($name, 'app', $value);
                if (! $this->validator->appExists($app)) {
                    throw new CipiOpsNotFoundException("App '{$app}' not found");
                }

                return [$app];

            case 'newapp':
                $app = $this->scalar($name, 'app', $value);
                if ($this->validator->appExists($app)) {
                    throw new CipiOpsInputException("App '{$app}' already exists");
                }

                return [$app];

            case 'newdomain':
                $domain = strtolower($this->scalar($name, 'domain', $value));
                $by = $this->validator->domainUsedBy($domain);
                if ($by !== null) {
                    throw new CipiOpsInputException("Domain '{$domain}' is already used by app '{$by}'");
                }

                return [$domain];

            default:
                return [$this->scalar($name, $kind, $value)];
        }
    }

    private function scalar(string $name, string $type, mixed $value): string
    {
        [$pattern, $what] = CipiOps::TYPES[$type] ?? throw new \LogicException("No type '{$type}'");
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new CipiOpsInputException("{$name} is {$what}");
        }

        return $value;
    }

    /** The CLI's JSON, with whatever it printed before it left out. */
    public static function decode(string $output): mixed
    {
        $plain = self::plain($output);
        $decoded = json_decode($plain, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        // A warning before the JSON: read from the first line that opens it.
        if (preg_match_all('/^[\[{]/m', $plain, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [, $at]) {
                $decoded = json_decode(substr($plain, $at), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    public static function plain(string $output): string
    {
        return trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
    }

    public static function firstLine(string $output, string $fallback): string
    {
        $plain = self::plain($output);
        if (preg_match('/^\[ERROR\]\s*(.+)$/m', $plain, $m)) {
            return trim($m[1]);
        }
        foreach (preg_split('/\R/', $plain) ?: [] as $line) {
            if (trim($line) !== '') {
                return trim($line);
            }
        }

        return $fallback;
    }
}
