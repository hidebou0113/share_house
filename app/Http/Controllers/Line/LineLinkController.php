<?php

namespace App\Http\Controllers\Line;

use App\Http\Controllers\Controller;
use App\Http\Requests\Line\StartLineLinkRequest;
use App\Models\User;
use App\Support\LineAccountLinker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LineLinkController extends Controller
{
    public function __construct(private readonly LineAccountLinker $linker) {}

    /**
     * Return the LINE URL that links the signed-in resident to the LINE account the link token was issued for.
     */
    public function store(StartLineLinkRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'redirect_url' => $this->linker->linkUrlFor($user, $request->validated('link_token')),
            ],
        ]);
    }

    /**
     * Unlink the signed-in resident's LINE account.
     */
    public function destroy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->linker->unlink($user);

        return response()->noContent();
    }
}
