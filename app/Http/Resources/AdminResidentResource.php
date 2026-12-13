<?php

namespace App\Http\Resources;

use App\Models\RotationMembership;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resident as administrators see it.
 *
 * @property-read array{user: User, invitation: 'pending'|'expired'|null} $resource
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
        ['user' => $user, 'invitation' => $invitation] = $this->resource;

        /** @var RotationMembership|null $membership */
        $membership = $user->rotationMemberships->sortByDesc('starts_on')->first();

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
}
