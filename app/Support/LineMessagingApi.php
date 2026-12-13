<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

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
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws LineApiException
     */
    private function send(string $operation, callable $call): Response
    {
        $accessToken = config('services.line.channel_access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new LineApiException("Could not {$operation}: the channel access token is not set.");
        }

        $request = Http::withToken($accessToken)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(5);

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
