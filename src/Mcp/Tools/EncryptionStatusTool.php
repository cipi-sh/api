<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Encryption at rest: on or off, the volume, what is on it, how the key is kept. Read-only: a disk\'s key does not go through a panel. (cipi encryption status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class EncryptionStatusTool extends OpTool
{
    protected const OP = 'encryption.status';

    protected const INPUTS = [
    ];
}
