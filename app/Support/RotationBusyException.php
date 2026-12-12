<?php

namespace App\Support;

use RuntimeException;

/**
 * Thrown when another rotation change holds the rotation lock for too long.
 */
class RotationBusyException extends RuntimeException {}
