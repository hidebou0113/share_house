# Garbage duty rotation design

## Residency and rotation participation are separate

Living in the house (`users.move_in_date` / `move_out_date`) and taking part in
the garbage duty rotation are different facts. Rotation participation is stored
in `rotation_memberships`, one row per participation period of a resident.

## Membership periods

| Column | Meaning |
| --- | --- |
| `user_id` | The resident. The foreign key uses `RESTRICT`; users are never deleted, so the duty history keeps its member. |
| `position` | The place in the rotation order. It is unique and never reused. |
| `starts_on` | The Monday of the first week in which the member takes part. |
| `ends_on` | The Monday of the first week in which the member no longer takes part, or `NULL` while still participating. |

Periods are half-open on Monday-based weeks: a membership is active in a week
when `starts_on <= week` and (`ends_on IS NULL` or `ends_on > week`). Because
both dates are Mondays, "which members take part in this week" is a simple
comparison against the week's Monday. `RotationMembership::activeInWeek()`
implements this rule.

A membership is closed by setting `ends_on`; it is never deleted, so past duty
assignments keep pointing at the membership that held them.

## Positions are never reused

A new or returning member is appended with `MAX(position) + 1`. A returning
member gets a new membership and a new position instead of their old one.
How a resident who has moved out records a new residency is not decided yet
(see Issue #65); until then `join` rejects a resident with a move-out date.
Keeping old positions untouched means a closed membership can still be used as
the reference point when deciding who comes after it in the rotation.

## Database constraints

| Constraint | Rule |
| --- | --- |
| `rotation_memberships_starts_on_monday_check` | `starts_on` is a Monday. |
| `rotation_memberships_ends_on_monday_check` | `ends_on` is `NULL` or a Monday. |
| `rotation_memberships_period_check` | `ends_on` is `NULL` or later than `starts_on`. |
| Unique `position` | A position belongs to one membership only. |
| Unique `open_user_id` | A virtual column holding `user_id` while `ends_on IS NULL`, so each resident has at most one open membership. |

MySQL has no exclusion constraint for overlapping date ranges. The unique open
membership prevents the common overlap; the join and leave use cases also lock
the user row and check that a new period starts after the previous one ends.

## Weekly duty assignments

`duty_assignments` stores the confirmed duty of each week as a fact.

| Column | Meaning |
| --- | --- |
| `week_start_date` | The Monday of the week. Unique, so a week has at most one assignment. |
| `rotation_membership_id` | The membership that holds the duty. The foreign key uses `RESTRICT`. |

An assignment references the membership rather than the user, so the order
position at the time of the duty stays known even after the resident leaves and
returns with a new membership. Assignments are never recalculated when
memberships change; only weeks without an assignment are decided later.

| Constraint | Rule |
| --- | --- |
| `duty_assignments_week_start_monday_check` | `week_start_date` is a Monday. |
| Unique `week_start_date` | One assignment per week. |

## Joining and leaving

`RotationMembershipService` changes memberships; the `rotation:join` and
`rotation:leave` Artisan commands call it.

- `join(user, week)` appends a resident at `MAX(position) + 1` from the given
  Monday. It rejects administrators, a week before the move-in date, a resident
  with a recorded move-out date, a resident who already has an open period, and a
  period that starts before the previous one ends.
- `leave(user, moveOutDate)` records `users.move_out_date` and closes the open
  period with `ends_on` = the Monday after the move-out week, in one transaction.
  The resident still takes part in the move-out week itself.
  An open period that would only start after that Monday never takes effect and
  no duty can refer to it, so it is deleted instead of closed.
- Every change to the rotation (join, leave, start, and later the weekly
  assignment) runs inside one cache lock, `RotationLock` (`duty-rotation`), so
  a membership cannot change between reading it and confirming a week. A change
  that waits more than 10 seconds for the lock fails with a retryable error.
  The unique indexes stay as a last line of defence.
- Both lock the user row first, so changes to one resident run one at a time.
- Both reject a change that reaches a week whose duty is already confirmed
  (a `duty_assignments` row on or after the affected Monday), so confirmed
  assignments are never changed retroactively.

## Starting the rotation

The first confirmed week is registered explicitly with
`rotation:start --week=YYYY-MM-DD --user=EMAIL` (`DutyRotation::start()`). The
week must be a Monday, the resident must have a membership active in that week,
no assignment may exist yet, and the week may not be later than the current
week (a confirmed week blocks membership changes up to it, so a mistyped future
week would block every join and move-out). Every later week follows the rotation order
from the latest confirmed assignment, so the start is the only assignment
chosen by hand.

## Deciding the next assignee

`DutyRotation::ensureAssignmentFor(week)` confirms the duty of a week. The
`rotation:assign` command calls it for the current week, and the scheduler runs
the command every hour at minute 5 in `Asia/Tokyo`. The first run on Monday
confirms the new week; the later runs change nothing, but retry soon when a run
failed or the server was down. `withoutOverlapping(55)` lets the lock of a run
that died expire before the next hourly run, instead of after the default 24
hours.

- The next assignee is the member active in that week with the smallest
  `position` greater than the previous week's assignee, or the member with the
  smallest `position` when none is greater.
- The previous assignee's `position` is used even if they have left, so the
  order continues from where it was.
- Missing weeks are decided one at a time from the week after the latest
  confirmed week, so a missed Monday run is caught up in order.
- A week with no active member gets no assignment and a warning is logged; the
  following weeks continue from the last confirmed assignee.
- Weeks after the current week are never decided. A forecast of upcoming weeks
  is calculated without saving it (phase 3 dashboard).
- Calling it again for a confirmed week returns the same assignment. It runs
  inside `RotationLock` and a transaction; if a unique violation still occurs,
  the transaction is rolled back and the catch-up runs again (up to 3 times)
  from what the other process confirmed.

## Collection days

| Day | Garbage (`GarbageType`) |
| --- | --- |
| Tuesday | Burnable (`burnable`, 燃えるゴミ) |
| Wednesday | Plastic (`plastic`, プラ・ペット・缶・瓶・ダンボール) |
| Friday | Burnable (`burnable`, 燃えるゴミ) |

The days are fixed in `GarbageType::collectedOn()` until changing them is
needed. The duty of a collection day belongs to the assignee of the
Monday-based week that contains the day, so Tuesday, Wednesday and Friday of one
week share one assignee.

Dates are Japanese calendar dates. Stored timestamps stay in UTC
(`app.timezone`), and scheduled tasks use `app.schedule_timezone`
(`Asia/Tokyo`).

## Stopping a reminder

`notification_skips` lists collection days on which no reminder is sent, for
example when collection is suspended over the New Year holidays.

| Column | Meaning |
| --- | --- |
| `collection_date` | The collection day. Unique, and a CHECK constraint (`notification_skips_collection_day_check`) allows only Tuesday, Wednesday and Friday. |
| `reason` | Optional note shown to the operator. |

`duty:skip {date} {--reason=}` registers a day and rejects a day that is not a
collection day; `duty:unskip {date}` removes it. A skip only stops the reminder;
the weekly assignment stays as it is.

## Checking the reminder (dry run)

`duty:notify --dry-run` shows the reminder for tomorrow in Japanese time: the
collection date, the garbage type, the assignee of the week that contains the
date, and whether the day is stopped. It reads stored facts only
(`DutyReminderPlanner`) and never confirms a week, so an unconfirmed week is
shown as not confirmed. Without `--dry-run`, the command sends the reminder; see
[Sending LINE push messages](line-push.md).

## Schedule shown to residents

`DutySchedule::weeks()` reads the current and following weeks for the resident
home page (`GET /api/resident/dashboard`, #98) without changing anything. A
confirmed week shows its `duty_assignments` row. A later week that is not
confirmed yet is projected with the same rule as `assignWeek` (the member active
in that week with the smallest position after the previous assignee, or the
first one again) and is marked `confirmed: false`, shown as 予定 on the page.
Projections can change when residents join or leave. Other residents appear by
name only.

The schedule calendar (`GET /api/resident/calendar?month=YYYY-MM`, #105) uses
`DutySchedule::between()` for every week, Monday to Sunday, that has a day in
the month. Past weeks show what was confirmed; weeks before the rotation
started have nobody. Months from 12 before to 6 after the current month can be
shown. Each collection day also says whether the assignee reported it as put
out (`duty_reports`, #106).

