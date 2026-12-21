<?php

namespace CipiApi\Services;

/** A value given to an operation of {@see CipiOps} is missing, or is not what its type says: 422. */
class CipiOpsInputException extends \InvalidArgumentException {}
