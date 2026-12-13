# Sending LINE push messages

Duty reminders are push messages to one resident's LINE user ID.
`LineMessagingApi::push()` sends them; deciding what and when to send belongs
to `duty:notify`.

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
| `collection_date`, `garbage_type` | Unique together: one reminder per collection day. A CHECK keeps the type on its day (burnable on Tuesday and Friday, plastic on Wednesday). |
| `duty_assignment_id`, `user_id` | The week's assignment and the resident the reminder goes to, as they were when the row was made. Both `RESTRICT` on delete. |
| `status` | `pending` (not sent, or retryable), `sent`, or `failed`. `sent_at` is set exactly when the status is `sent` (CHECK). |
| `attempts`, `last_error` | How many times sending was tried, and the last failure reason from `LinePushResult::$reason`. |
| `line_retry_key` | A UUID made when the row is created (`DutyNotification::creating`). It is unique, and the model refuses to change it, so every attempt sends the same key. |

`INDEX(status, collection_date)` serves the search for reminders still to send.
