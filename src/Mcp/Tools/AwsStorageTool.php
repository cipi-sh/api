<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiAwsService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('An app\'s files on an S3 bucket of its own (cipi aws storage, Cipi CLI ≥ 5.30.0). on: the bucket (versioning, ACLs off, HTTPS only), readable by anyone only under the public prefixes given (none: private), and the settings Laravel (FILESYSTEM_DISK=s3), Symfony (AWS_BUCKET) or WordPress (WP Offload Media) read — run again to change the prefixes. off: back to the local disk; the bucket and its files stay. sync: copy a folder of the app\'s ~/shared (from) to the bucket (to, a prefix), deleting nothing on either side. Deleting the bucket is the server\'s shell only. Dispatches an async job; poll JobShow. Needs aws-manage.')]
class AwsStorageTool extends Tool
{
    public function __construct(
        protected CipiAwsService $aws,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'tokenCan') && ! $user->tokenCan('aws-manage')) {
            return Response::text('Error: this token has no aws-manage ability');
        }
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }
        if (! $this->validator->appExists($name)) {
            return Response::text("Error: App '{$name}' not found");
        }
        $action = $request->get('action');
        $input = match ($action) {
            'on' => ['public' => array_values((array) ($request->get('public') ?? [])), 'force' => (bool) ($request->get('force') ?? false)],
            'sync' => array_filter(['from' => $request->get('from'), 'to' => $request->get('to')], fn ($v) => $v !== null && $v !== ''),
            'off' => [],
            default => null,
        };
        if ($input === null) {
            return Response::text('Error: action must be on, off or sync');
        }
        if (count($input['public'] ?? []) > 10) {
            return Response::text('Error: at most 10 public prefixes');
        }
        if ($err = $this->aws->inputError($input)) {
            return Response::text("Error: {$err}");
        }
        $job = match ($action) {
            'on' => $this->jobs->dispatch('aws-storage-on', $this->aws->storageOnCommand($name, $input), ['app' => $name] + $input),
            'sync' => $this->jobs->dispatch('aws-storage-sync', $this->aws->syncCommand($name, $input), ['app' => $name] + $input),
            'off' => $this->jobs->dispatch('aws-storage-off', $this->aws->storageOffCommand($name), ['app' => $name]),
        };

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'action' => $schema->string()->enum(['on', 'off', 'sync'])->description('on, off, or sync existing files')->required(),
            'public' => $schema->array()->items($schema->string())->description('With on: the prefixes anyone may read (avatars/, media/); empty or left out: none'),
            'force' => $schema->boolean()->description('With on: replace AWS keys the app already has in .env'),
            'from' => $schema->string()->description('With sync: a folder inside the app\'s ~/shared (WordPress: wp-content/uploads by default)'),
            'to' => $schema->string()->description('With sync: the prefix in the bucket, ending with /'),
        ];
    }
}
