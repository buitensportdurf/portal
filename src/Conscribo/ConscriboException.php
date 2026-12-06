<?php

namespace App\Conscribo;

use RuntimeException;

/**
 * Conscribo is not configured, unreachable, or refused a request. Callers fall back to the
 * committee checking accounts by hand, and never draw conclusions about membership from it.
 */
class ConscriboException extends RuntimeException {}
