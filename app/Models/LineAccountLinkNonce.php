<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\LineAccountLinkNonceFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time nonce for LINE's account linking, issued to a signed-in user.
 *
 * LINE returns the nonce with the LINE user ID in an `accountLink` webhook event, and the nonce tells which
 * user to link. Only its SHA-256 hash is stored, so a leaked database cannot be used to link an account.
 *
 * @see https://developers.line.biz/en/docs/messaging-api/linking-accounts/
 */
class LineAccountLinkNonce extends Model
{
    /** @use HasFactory<LineAccountLinkNonceFactory> */
    use HasFactory;

    /**
     * How long a nonce may be used. LINE's link token is valid for 10 minutes, so a nonce is not needed for longer.
     */
    public const int LIFETIME_MINUTES = 10;

    /**
     * Random bytes in a nonce. LINE recommends at least 128 bits; 32 bytes encode to 43 characters,
     * within LINE's 10 to 255 character limit.
     */
    private const int RANDOM_BYTES = 32;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the user who asked to link a LINE account.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a nonce for the user and return it. The returned value is the only copy of the nonce.
     */
    public static function issueFor(User $user, CarbonInterface $now): string
    {
        $nonce = rtrim(strtr(base64_encode(random_bytes(self::RANDOM_BYTES)), '+/', '-_'), '=');

        $model = new self;
        $model->forceFill([
            'user_id' => $user->id,
            'nonce_hash' => self::hash($nonce),
            'expires_at' => self::inAppTimezone($now)->addMinutes(self::LIFETIME_MINUTES),
            'used_at' => null,
        ])->save();

        return $nonce;
    }

    /**
     * Find the nonce if it has not been used and has not expired.
     */
    public static function findUsable(string $nonce, CarbonInterface $now): ?self
    {
        return self::query()
            ->usableAt($now)
            ->where('nonce_hash', self::hash($nonce))
            ->first();
    }

    /**
     * Mark the nonce as used, only if nothing else has used it. Returns false when another request got there first,
     * so a webhook that LINE redelivers cannot use the same nonce twice.
     */
    public function claim(CarbonInterface $now): bool
    {
        $claimed = self::query()
            ->whereKey($this->getKey())
            ->usableAt($now)
            ->update(['used_at' => self::inAppTimezone($now), 'updated_at' => self::inAppTimezone($now)]);

        if ($claimed === 1) {
            $this->refresh();
        }

        return $claimed === 1;
    }

    /**
     * Hash a nonce for storage and lookup.
     */
    public static function hash(string $nonce): string
    {
        return hash('sha256', $nonce);
    }

    /**
     * Scope to nonces that have not been used and have not expired at the given time.
     */
    #[Scope]
    protected function usableAt(Builder $query, CarbonInterface $now): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', self::inAppTimezone($now));
    }

    /**
     * Copy a time into the application timezone, in which timestamps are stored, without changing the caller's value.
     * A Japan time passed in would otherwise be stored as if it were UTC, 9 hours off.
     */
    private static function inAppTimezone(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone(config('app.timezone'));
    }
}
