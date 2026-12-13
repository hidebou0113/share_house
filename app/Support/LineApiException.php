<?php

namespace App\Support;

use RuntimeException;

/**
 * The LINE Messaging API could not be reached or refused a request.
 *
 * The message names the operation and the HTTP status only, never the access token or the request body.
 */
class LineApiException extends RuntimeException {}
