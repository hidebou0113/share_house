<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\CalendarRequest;
use App\Http\Resources\ResidentDashboardResource;
use App\Models\User;
use App\Support\DutySchedule;
use App\Support\JapanClock;
use App\Support\ScheduledWeek;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class ResidentCalendarController extends Controller
{
    /** Months before the current one that can be shown. */
    private const MONTHS_BACK = 12;

    /** Months after the current one that can be shown; later projections are too uncertain to be useful. */
    private const MONTHS_AHEAD = 6;

    /**
     * The weeks of one month for the schedule calendar (#105): who is on duty, the collection days, the stopped days
     * and the reports.
     *
     * @throws ValidationException
     */
    public function __invoke(CalendarRequest $request, DutySchedule $schedule, JapanClock $clock): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $today = $clock->today();
        $month = $request->month();
        $currentMonth = $today->startOfMonth();

        $minMonth = $currentMonth->subMonths(self::MONTHS_BACK)->format('Y-m');
        $maxMonth = $currentMonth->addMonths(self::MONTHS_AHEAD)->format('Y-m');

        // Compared as `YYYY-MM` strings: the requested month and Japan's today are in different timezones.
        if ($month->format('Y-m') < $minMonth || $month->format('Y-m') > $maxMonth) {
            throw ValidationException::withMessages(['month' => [__('This month cannot be shown.')]]);
        }

        $firstWeek = $month->startOfWeek(CarbonInterface::MONDAY);
        $lastWeek = $month->endOfMonth()->startOfDay()->startOfWeek(CarbonInterface::MONDAY);

        $weeks = $schedule->between($firstWeek, $lastWeek);
        $colors = ResidentDashboardResource::colorsFor($weeks);

        return response()->json(['data' => [
            'month' => $month->format('Y-m'),
            'today' => $today->toDateString(),
            'min_month' => $minMonth,
            'max_month' => $maxMonth,
            'weeks' => array_map(
                fn (ScheduledWeek $week): array => ResidentDashboardResource::week($week, $user, $colors),
                $weeks,
            ),
        ]]);
    }
}
