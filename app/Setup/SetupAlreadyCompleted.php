<?php

namespace App\Setup;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Setup runs once; afterwards it behaves as if it did not exist.
 */
class SetupAlreadyCompleted extends NotFoundHttpException {}
