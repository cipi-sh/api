<?php

namespace CipiApi\Services;

/** A certificate of the operator's own was refused — by a check here or by the CLI, in its words: a 422. */
class CustomCertRefusedException extends \RuntimeException {}
