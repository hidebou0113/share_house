<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'move_in_date' => $this->move_in_date?->toDateString(),
            'move_out_date' => $this->move_out_date?->toDateString(),
            // Whether reminders can reach the user on LINE. The LINE user ID itself is not sent to the browser.
            'line_linked' => $this->line_user_id !== null,
        ];
    }
}
