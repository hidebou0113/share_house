<?php

namespace App\Http\Resources;

use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resident as administrators see it.
 *
 * @property-read array{user: User, invitation: 'pending'|'expired'|null, today: CarbonImmutable} $resource
 */
class AdminResidentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        ['user' => $user, 'invitation' => $invitation, 'today' => $today] = $this->resource;

        $membership = self::currentMembership($user, $today);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'move_in_date' => $user->move_in_date?->toDateString(),
            'move_out_date' => $user->move_out_date?->toDateString(),
            'line_linked' => $user->line_user_id !== null,
            'rotation' => $membership === null ? null : [
                'position' => $membership->position,
                'starts_on' => $membership->starts_on->toDateString(),
                'ends_on' => $membership->ends_on?->toDateString(),
            ],
            'invitation' => $invitation,
        ];
    }

    /**
     * The membership that is open or has not ended yet; null for a resident who has left the rotation or never
     * joined. Compared as date strings, like RotationMembership::activeInWeek.
     */
    public static function currentMembership(User $user, CarbonImmutable $today): ?RotationMembership
    {
        $week = $today->startOfWeek(CarbonInterface::MONDAY)->toDateString();

        return $user->rotationMemberships
            ->filter(fn (RotationMembership $membership): bool => $membership->ends_on === null
                || $membership->ends_on->toDateString() > $week)
            ->sortByDesc(fn (RotationMembership $membership): string => $membership->starts_on->toDateString())
            ->first();
    }
}
