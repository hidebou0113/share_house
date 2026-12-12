<?php

namespace App\Support;

use RuntimeException;

/**
 * Thrown when a weekly duty assignment breaks a rotation rule.
 */
class DutyAssignmentException extends RuntimeException {}
