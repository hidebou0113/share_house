<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreResidentRequest;
use App\Http\Resources\AdminResidentResource;
use App\Models\User;
use App\Support\AccountInvitation;
use App\Support\RotationBusyException;
use App\Support\RotationMembershipException;
use App\Support\RotationMembershipService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResidentController extends Controller
{
    /**
     * List every resident account, in rotation order.
     */
    public function index(AccountInvitation $invitation): AnonymousResourceCollection
    {
        $residents = User::query()
            ->where('role', UserRole::Resident->value)
            ->with('rotationMemberships')
            ->get()
            ->sortBy([
                fn (User $a, User $b): int => ($a->rotationMemberships->max('position') ?? PHP_INT_MAX)
                    <=> ($b->rotationMemberships->max('position') ?? PHP_INT_MAX),
                fn (User $a, User $b): int => $a->id <=> $b->id,
            ])
            ->values();

        $rows = $invitation->rowsFor($residents->pluck('email')->all());

        return AdminResidentResource::collection($residents->map(fn (User $user): array => [
            'user' => $user,
            'invitation' => $invitation->state($rows[$user->email] ?? null),
        ]));
    }

    /**
     * Create a resident account, add it to the end of the rotation, and email the invitation.
     *
     * The account has no usable password until the resident sets one from the invitation link.
     *
     * @throws ValidationException
     */
    public function store(
        StoreResidentRequest $request,
        RotationMembershipService $rotation,
        AccountInvitation $invitation,
    ): JsonResponse {
        try {
            $user = DB::transaction(function () use ($request, $rotation): User {
                $user = new User([
                    'name' => $request->string('name')->toString(),
                    'email' => $request->string('email')->toString(),
                    // Nobody knows this password; the resident sets their own from the invitation.
                    'password' => Str::random(64),
                ]);
                $user->role = UserRole::Resident;
                $user->move_in_date = $request->moveInDate();
                $user->move_out_date = null;
                $user->save();

                $rotation->join($user, $request->rotationStartsOn());

                return $user;
            });
        } catch (RotationMembershipException|RotationBusyException $exception) {
            throw ValidationException::withMessages(['rotation_starts_on' => [__($exception->getMessage())]]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => __('validation.attributes.email')])]]);
        }

        $invitation->send($user);

        return (new AdminResidentResource([
            'user' => $user->load('rotationMemberships'),
            'invitation' => 'pending',
        ]))->response()->setStatusCode(201);
    }
}
