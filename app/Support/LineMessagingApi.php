<?php

namespace App\Support;

use App\Enums\LinePushOutcome;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Calls to the LINE Messaging API.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/
 */
class LineMessagingApi
{
    private const BASE_URL = 'https://api.line.me/v2/bot';

    /**
     * Issue a link token for account linking. LINE keeps it valid for 10 minutes and accepts it once.
     *
     * @throws LineApiException
     */
    public function issueLinkToken(string $lineUserId): string
    {
        $response = $this->send('issue a link token', fn (PendingRequest $request): Response => $request
            ->post(self::BASE_URL.'/user/'.rawurlencode($lineUserId).'/linkToken'));

        $linkToken = $response->json('linkToken');

        if (! is_string($linkToken) || $linkToken === '') {
            throw new LineApiException('LINE did not return a link token.');
        }

        return $linkToken;
    }

    /**
     * Reply to a webhook event. Reply messages do not count toward the monthly message quota.
     *
     * @param  list<array<string, mixed>>  $messages
     *
     * @throws LineApiException
     */
    public function reply(string $replyToken, array $messages): void
    {
        $this->send('send a reply', fn (PendingRequest $request): Response => $request
            ->post(self::BASE_URL.'/message/reply', [
                'replyToken' => $replyToken,
                'messages' => $messages,
            ]));
    }

    /**
     * Push messages to one user, with a retry key so that sending again never delivers them twice.
     *
     * The caller makes the retry key once per message and sends the same key, recipient, and messages on every
     * attempt. LINE remembers a key for 24 hours and answers 409 when it already accepted that key.
     *
     * @param  list<array<string, mixed>>  $messages
     *
     * @throws InvalidArgumentException when the retry key is not a UUID
     * @throws LineApiException when the channel access token is not set
     *
     * @see https://developers.line.biz/en/docs/messaging-api/retrying-api-request/
     */
    public function push(string $to, array $messages, string $retryKey): LinePushResult
    {
        if (! Str::isUuid($retryKey)) {
            throw new InvalidArgumentException('The LINE retry key must be a UUID.');
        }

        try {
            $response = $this->request('push a message')
                ->withHeaders(['X-Line-Retry-Key' => $retryKey])
                ->post(self::BASE_URL.'/message/push', [
                    'to' => $to,
                    'messages' => $messages,
                ]);
        } catch (ConnectionException) {
            return new LinePushResult(LinePushOutcome::Retryable, 'LINE did not respond.');
        }

        $status = $response->status();

        return match (true) {
            $response->successful() => new LinePushResult(LinePushOutcome::Sent),
            $status === 409 => new LinePushResult(LinePushOutcome::AlreadyAccepted),
            // The monthly message limit lasts until the month ends, long past the 24 hours a retry key is valid.
            $status === 429 && $this->reachedMonthlyLimit($response) => new LinePushResult(LinePushOutcome::Failed, $this->describe($response)),
            $status === 429, $status >= 500 => new LinePushResult(LinePushOutcome::Retryable, $this->describe($response)),
            default => new LinePushResult(LinePushOutcome::Failed, $this->describe($response)),
        };
    }

    /**
     * Whether a 429 response means the monthly message limit, rather than a short-lived rate limit.
     * LINE answers "You have reached your monthly limit." in that case.
     */
    private function reachedMonthlyLimit(Response $response): bool
    {
        $message = $response->json('message');

        return is_string($message) && str_contains(Str::lower($message), 'monthly limit');
    }

    /**
     * Describe a failed response by its status and LINE's error message, such as "You have reached your monthly
     * limit." The request, and with it the access token, is never included.
     */
    private function describe(Response $response): string
    {
        $message = $response->json('message');

        return is_string($message) && $message !== ''
            ? sprintf('LINE returned HTTP %d: %s', $response->status(), Str::limit($message, 200))
            : sprintf('LINE returned HTTP %d.', $response->status());
    }

    /**
     * @throws LineApiException
     */
    private function request(string $operation): PendingRequest
    {
        $accessToken = config('services.line.channel_access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new LineApiException("Could not {$operation}: the channel access token is not set.");
        }

        return Http::withToken($accessToken)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(5);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws LineApiException
     */
    private function send(string $operation, callable $call): Response
    {
        $request = $this->request($operation);

        try {
            $response = $call($request);
        } catch (ConnectionException) {
            throw new LineApiException("Could not {$operation}: LINE did not respond.");
        }

        if ($response->failed()) {
            throw new LineApiException("Could not {$operation}: LINE returned HTTP {$response->status()}.");
        }

        return $response;
    }
}
