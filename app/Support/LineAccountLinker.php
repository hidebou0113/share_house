<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\LineAccountLinkNonce;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * LINE's account linking: connects a resident's LINE account to their account in this app.
 *
 * @see https://developers.line.biz/en/docs/messaging-api/linking-accounts/
 * @see docs/architecture/line-account-linking.md
 */
class LineAccountLinker
{
    public const LINK_STARTED_TEXT = 'ゴミ当番の通知を受け取るには、アプリのアカウントと連携してください。リンクの有効期限は10分です。';

    public const LINKED_TEXT = '連携が完了しました。ゴミ当番の日の前日に、このトークでお知らせします。連携はアプリの設定画面からいつでも解除できます。';

    public const NOT_LINKED_TEXT = '連携できませんでした。もう一度メッセージを送って、表示されるリンクからやり直してください。';

    public function __construct(
        private readonly LineMessagingApi $line,
        private readonly JapanClock $clock,
    ) {}

    /**
     * Send a LINE user who is not linked yet a link to start linking. A linked LINE user gets no reply, so
     * ordinary messages from residents are not answered every time.
     *
     * @throws LineApiException
     */
    public function offerLink(string $lineUserId, string $replyToken): void
    {
        if (User::query()->where('line_user_id', $lineUserId)->exists()) {
            return;
        }

        $linkToken = $this->line->issueLinkToken($lineUserId);

        $this->line->reply($replyToken, [[
            'type' => 'template',
            'altText' => self::LINK_STARTED_TEXT,
            'template' => [
                'type' => 'buttons',
                'text' => self::LINK_STARTED_TEXT,
                'actions' => [[
                    'type' => 'uri',
                    'label' => 'アカウントと連携する',
                    'uri' => route('line.link', ['linkToken' => $linkToken]),
                ]],
            ],
        ]]);
    }

    /**
     * Issue a nonce for the signed-in resident and return the LINE URL that completes the link.
     */
    public function linkUrlFor(User $user, string $linkToken): string
    {
        $nonce = LineAccountLinkNonce::issueFor($user, CarbonImmutable::now());

        return 'https://access.line.me/dialog/bot/accountLink?'.http_build_query([
            'linkToken' => $linkToken,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Complete the link from an `accountLink` event whose result is "ok".
     *
     * The user comes from the nonce, never from the event, and the nonce is claimed once, so a redelivered event
     * cannot link twice. Returns whether the LINE account is now linked.
     */
    public function completeLink(string $nonce, string $lineUserId): bool
    {
        $now = CarbonImmutable::now();

        try {
            return $this->link($nonce, $lineUserId, $now);
        } catch (UniqueConstraintViolationException) {
            // Another user linked the same LINE account at the same moment; that user keeps it.
            Log::info('LINE account link ignored: the LINE account was linked to another user at the same time.');

            return false;
        }
    }

    private function link(string $nonce, string $lineUserId, CarbonImmutable $now): bool
    {
        // Claimed on its own, before the transaction below, so the nonce stays used even when linking fails.
        $linkNonce = LineAccountLinkNonce::findUsable($nonce, $now);

        if ($linkNonce === null || ! $linkNonce->claim($now)) {
            Log::info('LINE account link ignored: the nonce is unknown, expired, or already used.');

            return false;
        }

        return DB::transaction(function () use ($linkNonce, $lineUserId): bool {
            $user = User::query()->lockForUpdate()->findOrFail($linkNonce->user_id);

            if ($user->role !== UserRole::Resident || ! $user->isResidentOn($this->clock->today())) {
                Log::info('LINE account link ignored: the user is no longer a current resident.', ['user_id' => $user->id]);

                return false;
            }

            $linkedElsewhere = User::query()
                ->where('line_user_id', $lineUserId)
                ->whereKeyNot($user->id)
                ->exists();

            if ($linkedElsewhere) {
                Log::info('LINE account link ignored: the LINE account is linked to another user.', ['user_id' => $user->id]);

                return false;
            }

            $user->forceFill(['line_user_id' => $lineUserId])->save();

            return true;
        });
    }

    /**
     * Tell the LINE user how linking ended.
     *
     * @throws LineApiException
     */
    public function replyLinkResult(string $replyToken, bool $linked): void
    {
        $this->line->reply($replyToken, [[
            'type' => 'text',
            'text' => $linked ? self::LINKED_TEXT : self::NOT_LINKED_TEXT,
        ]]);
    }

    /**
     * Stop sending reminders to the user's LINE account.
     */
    public function unlink(User $user): void
    {
        $user->forceFill(['line_user_id' => null])->save();
    }

    /**
     * Unlink every account whose move-out date has passed, so a former resident's LINE user ID is not kept and the
     * same LINE account can be linked again later. Returns the number of accounts unlinked.
     */
    public function unlinkMovedOut(): int
    {
        return User::query()
            ->whereNotNull('line_user_id')
            ->where('move_out_date', '<', $this->clock->today()->toDateString())
            ->update(['line_user_id' => null]);
    }
}
