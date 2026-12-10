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

#[Description('Send an app\'s mail through Amazon SES, or stop (cipi aws mail, Cipi CLI ≥ 5.30.0). on: an SES identity for domain (one of the app\'s domains or a parent of one), the app\'s own IAM user limited to it, and the settings Laravel (MAIL_MAILER=ses), Symfony (MAILER_DSN) or WordPress (WP Offload SES) read; the DKIM records to add come back in AwsStatus. off: the app\'s earlier mail settings back; the identity stays. force: replace AWS keys the app already has in .env (kept and restored by off). Deleting the identity is the server\'s shell only. Dispatches an async job; poll JobShow. Needs aws-manage.')]
class AwsMailTool extends Tool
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
        if (! in_array($action, ['on', 'off'], true)) {
            return Response::text('Error: action must be on or off');
        }
        $input = $action === 'on' ? ['domain' => (string) ($request->get('domain') ?? ''), 'force' => (bool) ($request->get('force') ?? false)] : [];
        if ($action === 'on' && $input['domain'] === '') {
            return Response::text('Error: domain is required to turn mail on');
        }
        if ($err = $this->aws->inputError($input)) {
            return Response::text("Error: {$err}");
        }
        $job = $action === 'on'
            ? $this->jobs->dispatch('aws-mail-on', $this->aws->mailOnCommand($name, $input), ['app' => $name] + $input)
            : $this->jobs->dispatch('aws-mail-off', $this->aws->mailOffCommand($name), ['app' => $name]);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'action' => $schema->string()->enum(['on', 'off'])->description('on: send through SES; off: back to the app\'s own settings')->required(),
            'domain' => $schema->string()->description('With on: the domain to send as'),
            'force' => $schema->boolean()->description('With on: replace AWS keys the app already has in .env'),
        ];
    }
}
