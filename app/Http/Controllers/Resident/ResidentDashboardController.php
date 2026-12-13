<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Http\Resources\ResidentDashboardResource;
use App\Models\User;
use App\Support\DutySchedule;
use App\Support\JapanClock;
use Illuminate\Http\Request;

class ResidentDashboardController extends Controller
{
    /** Weeks shown in the schedule on the home page. */
    private const UPCOMING_WEEKS = 4;

    /** Weeks searched for the resident's next duty: more than the largest rotation of six residents. */
    private const SEARCHED_WEEKS = 13;

    /**
     * Show the signed-in resident's home page data.
     */
    public function __invoke(Request $request, DutySchedule $schedule, JapanClock $clock): ResidentDashboardResource
    {
        /** @var User $user */
        $user = $request->user();

        return new ResidentDashboardResource([
            'user' => $user,
            'today' => $clock->today(),
            'weeks' => $schedule->weeks(self::SEARCHED_WEEKS),
            'upcomingCount' => self::UPCOMING_WEEKS,
        ]);
    }
}
