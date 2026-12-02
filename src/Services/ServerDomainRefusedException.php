<?php

namespace CipiApi\Services;

/** The CLI refused a change of the server domain, a webhook or a preview: its words, for a 422. */
class ServerDomainRefusedException extends \RuntimeException {}
