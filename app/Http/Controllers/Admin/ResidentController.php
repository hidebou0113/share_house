<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreResidentRequest;
use App\Http\Resources\AdminResidentResource;
use App\Models\User;
use App\Support\AccountInvitation;
use App\Support\JapanClock;
use App\Support\RotationBusyException;
use App\Support\RotationMembershipException;
use App\Support\RotationMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResidentController extends Controller
{
    /**
     * List every resident account, in rotation order.
     */
    public function index(AccountInvitation $invitation, JapanClock $clock): AnonymousResourceCollection
    {
        $today = $clock->today();

        $residents = User::query()
            ->where('role', UserRole::Resident->value)
            ->with('rotationMemberships')
            ->get()
            ->sortBy([
                fn (User $a, User $b): int => (AdminResidentResource::currentMembership($a, $today)?->position ?? PHP_INT_MAX)
                    <=> (AdminResidentResource::currentMembership($b, $today)?->position ?? PHP_INT_MAX),
                fn (User $a, User $b): int => $a->id <=> $b->id,
            ])
            ->values();

        $rows = $invitation->rowsFor($residents->pluck('email')->all());

        return AdminResidentResource::collection($residents->map(fn (User $user): array => [
            'user' => $user,
            'invitation' => $invitation->state($rows[$user->email] ?? null),
            'today' => $today,
        ]));
    }

    /**
     * Create a resident account, add it to the end of the rotation, and email the invitation.
     *
     * The account, the membership and the invitation token are saved together or not at all.
     *
     * The account has no usable password until the resident sets one from the invitation link.
     *
     * @throws ValidationException
     */
    public function store(
        StoreResidentRequest $request,
        RotationMembershipService $rotation,
        AccountInvitation $invitation,
        JapanClock $clock,
    ): JsonResponse {
        $user = new User([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            // Nobody knows this password; the resident sets their own from the invitation.
            'password' => Str::random(64),
        ]);
        $user->role = UserRole::Resident;
        $user->move_in_date = $request->moveInDate();
        $user->move_out_date = null;
        $token = null;

        try {
            $rotation->joinNewAccount($user, $request->rotationStartsOn(), function (User $user) use ($invitation, &$token): void {
                $token = $invitation->createToken($user);
            });
        } catch (RotationMembershipException|RotationBusyException $exception) {
            if (User::query()->where('email', $user->email)->exists()) {
                throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => __('validation.attributes.email')])]]);
            }

            throw ValidationException::withMessages(['rotation_starts_on' => [__($exception->getMessage())]]);
        }

        // After the commit: if emailing fails, the account is already invited and the invitation can be sent again.
        $invitation->notify($user, (string) $token);

        return (new AdminResidentResource([
            'user' => $user->load('rotationMemberships'),
            'invitation' => 'pending',
            'today' => $clock->today(),
        ]))->response()->setStatusCode(201);
    }
}
