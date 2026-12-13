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
| No response, timeout, 429, 5xx | `Retryable` | Send again later with the same key. |
| Any other 4xx | `Failed` | Do not send again; the result would not change. |

429 covers both the rate limit and the monthly message limit ("You have reached
your monthly limit."). Both are treated as retryable; `duty:notify` stops after a
fixed number of attempts, so the monthly limit ends as a failure with LINE's
message as the reason.

`reason` holds the HTTP status and LINE's error message, never the request: the
channel access token and the message body are not included. A missing access
token is a configuration error and throws `LineApiException`.

Requests use a 3-second connect timeout and a 5-second total timeout.
