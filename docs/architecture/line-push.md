# Sending LINE push messages

Duty reminders are push messages to one resident's LINE user ID.
`LineMessagingApi::push()` sends them; `DutyReminderSender`, called by
`duty:notify`, decides what to send and records the result.

## Why a retry key

A request can time out after LINE has already accepted it. Sending it again
would then deliver the reminder twice, while not sending it again could lose it.
LINE's retry key removes the guesswork
([Retry failed API requests](https://developers.line.biz/en/docs/messaging-api/retrying-api-request/)):

1. Make one UUID per reminder before the first attempt and store it with the
   reminder (`duty_notifications.line_retry_key`).
2. Send it in `X-Line-Retry-Key` on every attempt, with the same recipient and
   messages.
3. If LINE already accepted that key, it answers 409 and sends nothing again.

LINE remembers a key for 24 hours after the first request. A request without a
key can never be retried safely, so `push()` refuses a key that is not a UUID.

## Outcomes

`push()` never throws for a response from LINE. It returns a `LinePushResult`
whose `outcome` (`LinePushOutcome`) tells the caller what to do next:

| Response | Outcome | Next |
| --- | --- | --- |
| 2xx | `Sent` | Done. |
| 409 | `AlreadyAccepted` | Done: an earlier attempt with the same key was accepted. |
| No response, timeout, 429 (rate limit), 5xx | `Retryable` | Send again later with the same key. |
| 429 for the monthly limit, any other 4xx | `Failed` | Do not send again; the result would not change. |

429 means either a short-lived rate limit or the monthly message limit. LINE
answers "You have reached your monthly limit." for the latter, and `push()`
recognises it by that message. The monthly limit lasts until the month ends,
long after the 24 hours a retry key is valid, so it is a failure, with LINE's
message as the reason. Every other 429 is retryable.

`reason` holds the HTTP status and LINE's error message, never the request: the
channel access token and the message body are not included. A missing access
token is a configuration error and throws `LineApiException`.

Requests use a 3-second connect timeout and a 5-second total timeout.

## Reminder records

Each reminder is one row in `duty_notifications`:

| Column | Rule |
| --- | --- |
| `kind` | `evening` (the evening before) or `morning` (the morning of the day, #106). |
| `collection_date`, `garbage_type`, `kind` | Unique together: one reminder of each kind per collection day. A CHECK keeps the type on its day (burnable on Tuesday and Friday, plastic on Wednesday). |
| `duty_assignment_id`, `user_id` | The week's assignment and the resident the reminder goes to, as they were when the row was made. Both `RESTRICT` on delete. |
| `status` | `pending` (not sent, or retryable), `sent`, or `failed`. `sent_at` is set exactly when the status is `sent` (CHECK). |
| `attempts`, `last_error` | How many times sending was tried, and the last failure reason from `LinePushResult::$reason`. |
| `line_retry_key` | A UUID made when the row is created (`DutyNotification::creating`). It is unique, and the model refuses to change it, so every attempt sends the same key. |

`INDEX(status, collection_date)` serves the search for reminders still to send.

## Sending a reminder (`duty:notify`)

`DutyReminderSender::sendForTomorrow()` handles tomorrow's collection day in
Japan time:

1. Nothing is sent when tomorrow is not a collection day or is stopped with
   `duty:skip`. When the week has no confirmed assignee yet, a warning is logged
   and nothing is recorded; the hourly `rotation:assign` lets a later run send it.
2. The day's row is found or created with the week's assignee as the recipient.
   Two runs creating it at once end with one row (unique index).
3. In a transaction that locks the row: a row that is no longer `pending` is
   left alone. A recipient who is not a resident on the collection day, or has
   no LINE link, makes the row `failed` with that reason and nothing is sent.
   Otherwise `attempts` is increased and committed.
4. LINE is called outside the transaction, with the row's retry key. The text is
   built only from the row (date and garbage type), so every attempt sends the
   same text, as LINE requires.
5. The outcome is recorded on the row, locked again. Another run may have
   finished in the meantime: a reminder that reached LINE always ends as `sent`,
   and a `sent` row is never changed again.

| Outcome (row still `pending`) | Status |
| --- | --- |
| `Sent`, `AlreadyAccepted` | `sent`, with `sent_at` |
| `Retryable` below `DutyReminderSender::MAX_ATTEMPTS` (5) | stays `pending`, `last_error` set |
| `Retryable` at the limit | `failed` ("Gave up after 5 attempts. …") |
| `Failed` | `failed`, with LINE's reason |

A missing access token is treated as retryable, so it can be fixed before the
evening is over. A failed reminder is logged as a warning and does not fail the
command, so one bad day never blocks the next. No queue is used: the command
sends synchronously.

A row left `pending` after the evening is never retried, because each run only
handles tomorrow; `duty:status` shows such rows.

## Morning reminder

`duty:notify --morning` sends a second reminder on the collection day itself
(`DutyReminderSender::sendForToday`, #106): same record and retry rules, with
`kind = morning`. It is not sent when the assignee already reported the
garbage as put out (`duty_reports`), on a stopped day, or when the week has no
confirmed assignee.

## Reports (「出しました」)

Both reminders are LINE buttons templates with one postback action,
「出しました」, whose data is `action=report&date=YYYY-MM-DD`. The webhook passes
it to `DutyReportRecorder`, which records one `duty_reports` row per
collection day (`collection_date` unique, with the assignment and the
resident) when:

- the LINE user is linked to the week's assignee (other residents are refused),
- the date is a collection day, and today or tomorrow in Japan (the button of
  a past day no longer records; tomorrow's button records from 20:00, when the
  evening reminder starts).

Every case gets a short Japanese reply. Pressing twice keeps one row.

## Schedule and checking results

`duty:notify` runs every 10 minutes from 20:00 to 22:50 Japan time
(`routes/console.php`): 18 runs, enough for `MAX_ATTEMPTS` retries.
`duty:notify --morning` runs every 10 minutes from 7:30 to 8:20, before the
8:30 deadline.
`withoutOverlapping(9)` keeps a run that dies from holding its lock for the
default 24 hours: the lock expires before the next run. A run that finds the reminder already sent or failed
does nothing.

No alert is sent to the administrator in v0.1. Failures are logged as warnings,
and `duty:status {--limit=10}` lists the recent reminders: collection date,
kind, garbage type, recipient, status, attempts, sent time (Japan time), and the last
error. A reminder still `pending` on or after its collection day is shown as
`pending (not sent)`, because it was never delivered and will not be retried;
for a morning reminder this applies from the day after.
