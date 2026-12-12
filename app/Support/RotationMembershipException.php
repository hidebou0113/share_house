<?php

namespace App\Support;

use RuntimeException;

/**
 * Thrown when a rotation membership change breaks a rotation rule.
 */
class RotationMembershipException extends RuntimeException {}
