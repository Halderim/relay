<?php

namespace Tests\Concerns;

/**
 * Opt out of the completed Setup that every feature test gets by default,
 * so the test starts on a fresh Instance with no Owner.
 */
trait FreshInstance {}
