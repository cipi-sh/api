<?php

namespace CipiApi\Services;

/** A database server that cannot be uninstalled as asked: said before anything runs, in words a person can act on. */
class DbUninstallRefusedException extends \RuntimeException {}
