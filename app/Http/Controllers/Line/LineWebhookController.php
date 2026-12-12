<?php

namespace App\Http\Controllers\Line;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LineWebhookController extends Controller
{
    /**
     * Acknowledge a verified webhook.
     *
     * Events are not handled yet; account linking adds that later. The payload is never stored,
     * and a verification request from the LINE Developers Console (empty events) gets 200 too.
     */
    public function __invoke(Request $request): Response
    {
        return response()->noContent(Response::HTTP_OK);
    }
}
