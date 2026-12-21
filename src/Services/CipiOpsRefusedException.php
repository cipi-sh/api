<?php

namespace CipiApi\Services;

/** The CLI ran and said no — its first error line is the message: 422. */
class CipiOpsRefusedException extends \RuntimeException {}
