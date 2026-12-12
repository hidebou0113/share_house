<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accept a webhook only when its X-Line-Signature matches the raw request body.
 *
 * LINE signs the exact body bytes with HMAC-SHA256 keyed by the channel secret and sends the
 * digest in Base64. The body is checked before anything parses it, because any change to it
 * would make a genuine request look tampered with.
 *
 * @see https://developers.line.biz/en/docs/messaging-api/verify-webhook-signature/
 */
class VerifyLineSignature
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $channelSecret = config('services.line.channel_secret');
        $signature = $request->header('X-Line-Signature');

        if (! is_string($channelSecret) || $channelSecret === '' || ! is_string($signature) || $signature === '') {
            abort(Response::HTTP_FORBIDDEN);
        }

        $expected = base64_encode(hash_hmac('sha256', $request->getContent(), $channelSecret, true));

        if (! hash_equals($expected, $signature)) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
