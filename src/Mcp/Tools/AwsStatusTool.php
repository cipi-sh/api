<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiAwsService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('AWS on this server (cipi aws, Cipi CLI ≥ 5.30.0, a server on EC2): without name, the server — EC2 or not, set up or not, account, region, role, whether the metadata guard keeps the role to root, the apps using SES, S3, RDS, ElastiCache or SQS, and (Cipi CLI ≥ 5.32.0) the RDS and ElastiCache instances with the apps on each. With name, that app — its SES identity (verified, the DKIM records to add, whether the region is in the SES sandbox), its S3 bucket (public prefixes), its database on RDS, its cache on ElastiCache, its SQS queues (jobs waiting); with doctor: true, what its code still needs (packages, WordPress plugins). With policy: true, the IAM policies to create in the console (a third, server_lambda_policy, for Lambda, from a server that has it). Needs the token ability aws-view as well as mcp-access. Read-only; never a secret.')]
#[IsReadOnly]
class AwsStatusTool extends Tool
{
    public function __construct(
        protected CipiAwsService $aws,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'tokenCan') && ! $user->tokenCan('aws-view')) {
            return Response::text('Error: this token has no aws-view ability');
        }
        $name = $request->get('name');
        try {
            if ((bool) ($request->get('policy') ?? false)) {
                return Response::text(json_encode($this->aws->policy(), JSON_PRETTY_PRINT));
            }
            if ($name === null || $name === '') {
                return Response::text(json_encode($this->aws->server(), JSON_PRETTY_PRINT));
            }
            if (! is_string($name) || ! $this->validator->appExists($name)) {
                return Response::text('Error: App \'' . (is_string($name) ? $name : '') . '\' not found');
            }
            $data = (bool) ($request->get('doctor') ?? false) ? $this->aws->doctor($name) : $this->aws->app($name);

            return Response::text(json_encode($data, JSON_PRETTY_PRINT));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name; left out, the server'),
            'doctor' => $schema->boolean()->description('With name: what the app\'s code still needs'),
            'policy' => $schema->boolean()->description('The IAM policies to create in the AWS console'),
        ];
    }
}
