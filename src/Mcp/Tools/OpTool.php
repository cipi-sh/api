<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiOps;
use CipiApi\Services\CipiOpsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * A tool that is one operation of {@see CipiOps} (Cipi CLI ≥ 6.0.0): the
 * same command, the same checks on every value as the REST route. A tool's
 * class names its operation, says in a line what each input is, and may
 * leave inputs out (ONLY) or narrow one (NARROW) — an agent is not given the
 * scan that submits forms.
 */
abstract class OpTool extends Tool
{
    /** The operation's id in {@see CipiOps}. */
    protected const OP = '';

    /** @var array<string, string> input => what it is, for the schema */
    protected const INPUTS = [];

    /** @var array<string, list<string>> input => the values a tool takes, of the ones the operation does */
    protected const NARROW = [];

    /** @var array<string, string> the tool's name for an input => the operation's (app => name) */
    protected const RENAME = [];

    public function __construct(protected CipiOpsService $ops) {}

    public function handle(Request $request): Response
    {
        $input = [];
        foreach (array_keys(static::INPUTS) as $name) {
            $value = $request->get($name);
            if ($value === null || $value === '') {
                continue;
            }
            if (isset(static::NARROW[$name]) && ! in_array($value, static::NARROW[$name], true)) {
                return Response::text("Error: {$name} is one of: " . implode(', ', static::NARROW[$name]));
            }
            $input[static::RENAME[$name] ?? $name] = $value;
        }

        try {
            if ($this->ops->isJob(static::OP)) {
                $job = $this->ops->dispatch(static::OP, $input);

                return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
            }

            return Response::text((string) json_encode($this->ops->run(static::OP, $input), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        $op = CipiOps::get(static::OP) ?? [];
        $types = (array) ($op['in'] ?? []);
        $required = array_merge((array) ($op['need'] ?? []), array_map(fn ($p) => substr($p, 1), array_filter($op['cmd'] ?? [], fn ($p) => is_string($p) && $p[0] === '@')));

        $out = [];
        foreach (static::INPUTS as $name => $what) {
            $opName = static::RENAME[$name] ?? $name;
            $type = (string) ($types[$opName] ?? 'word');
            [$kind, $rest] = array_pad(explode(':', $type, 2), 2, '');
            $field = match (true) {
                $kind === 'bool' => $schema->boolean(),
                $kind === 'int', $kind === 'sshport' => $schema->integer(),
                $kind === 'enum' => $schema->string()->enum(static::NARROW[$name] ?? explode('|', $rest)),
                $kind === 'list', $kind === 'args' => $schema->array()->items($schema->string()),
                default => $schema->string(),   // json, settings and env are given as a JSON object in a string
            };
            $field = $field->description($what);
            $out[$name] = in_array($opName, $required, true) ? $field->required() : $field;
        }

        return $out;
    }
}
