<?php

namespace App\Http\Controllers\Line;

use App\Http\Controllers\Controller;
use App\Support\DutyReportRecorder;
use App\Support\LineAccountLinker;
use App\Support\LineApiException;
use App\Support\LineMessagingApi;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class LineWebhookController extends Controller
{
    /**
     * LINE user IDs are "U" followed by 32 lowercase hexadecimal characters.
     */
    private const LINE_USER_ID_PATTERN = '/^U[0-9a-f]{32}$/';

    public function __construct(
        private readonly LineAccountLinker $linker,
        private readonly DutyReportRecorder $reports,
        private readonly LineMessagingApi $line,
    ) {}

    /**
     * Handle the events of a verified webhook and always acknowledge it.
     *
     * Only one-to-one chats are handled: following the account or sending it a message offers linking, and an
     * `accountLink` event completes it. Other events, and group chats, are ignored. A failed call to LINE is
     * logged and does not fail the webhook, because LINE would only send the same events again. The payload is
     * never stored or logged.
     */
    public function __invoke(Request $request): Response
    {
        $events = $request->json('events');

        foreach (is_array($events) ? $events : [] as $event) {
            if (is_array($event)) {
                $this->handle($event);
            }
        }

        return response()->noContent(Response::HTTP_OK);
    }

    /**
     * @param  array<mixed>  $event
     */
    private function handle(array $event): void
    {
        $type = $event['type'] ?? null;
        $source = is_array($event['source'] ?? null) ? $event['source'] : [];
        $lineUserId = ($source['type'] ?? null) === 'user' ? ($source['userId'] ?? null) : null;
        $replyToken = $event['replyToken'] ?? null;

        if (! is_string($lineUserId) || preg_match(self::LINE_USER_ID_PATTERN, $lineUserId) !== 1) {
            return;
        }

        try {
            if (in_array($type, ['follow', 'message'], true) && is_string($replyToken)) {
                $this->linker->offerLink($lineUserId, $replyToken);
            }

            if ($type === 'accountLink') {
                $this->completeLink($event, $lineUserId, $replyToken);
            }

            if ($type === 'postback') {
                $this->recordReport($event, $lineUserId, $replyToken);
            }
        } catch (LineApiException $exception) {
            Log::warning('LINE webhook event could not be answered.', [
                'event_type' => $type,
                'reason' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<mixed>  $event
     *
     * @throws LineApiException
     */
    private function completeLink(array $event, string $lineUserId, mixed $replyToken): void
    {
        $link = is_array($event['link'] ?? null) ? $event['link'] : [];
        $nonce = $link['nonce'] ?? null;

        // LINE sends "failed" when it could not confirm the LINE user, for example an impersonation attempt.
        if (($link['result'] ?? null) !== 'ok' || ! is_string($nonce) || $nonce === '') {
            return;
        }

        $linked = $this->linker->completeLink($nonce, $lineUserId);

        if (is_string($replyToken)) {
            $this->linker->replyLinkResult($replyToken, $linked);
        }
    }

    /**
     * The 「出しました」 button of a duty reminder (#106).
     */
    private function recordReport(array $event, string $lineUserId, mixed $replyToken): void
    {
        $postback = is_array($event['postback'] ?? null) ? $event['postback'] : [];
        $data = $postback['data'] ?? null;

        if (! is_string($data) || strlen($data) > 300) {
            return;
        }

        $reply = $this->reports->record($lineUserId, $data);

        if (is_string($replyToken)) {
            $this->line->reply($replyToken, [['type' => 'text', 'text' => $reply]]);
        }
    }
}
