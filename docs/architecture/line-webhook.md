# LINE webhook

`POST /api/line/webhook` (`line.webhook`) receives webhooks from the LINE
Platform.

## Signature verification

`VerifyLineSignature` runs before anything reads the body, following
[Verify webhook signature](https://developers.line.biz/en/docs/messaging-api/verify-webhook-signature/):

1. Read `X-Line-Signature` and the channel secret
   (`services.line.channel_secret`, from `LINE_CHANNEL_SECRET`).
2. Compute `base64(HMAC-SHA256(channel secret, raw request body))` over the
   exact bytes received. The body is not decoded or re-encoded first.
3. Compare with `hash_equals`. A missing header, a missing channel secret, or a
   mismatch returns 403 and the request is not processed.

The route does not use the session or authentication, and it is excluded from
CSRF validation (`bootstrap/app.php`), because LINE authenticates it with the
signature. No rate limit is set yet: LINE may send events in bursts, so a limit
is added only once the expected volume is known. LINE
does not publish its IP addresses, so the signature is the only check.

## Handling

A verified request returns 200, including the empty-`events` request sent by the
Console's Verify button. Events from one-to-one chats are used for account
linking (`follow`, `message`, `accountLink`); see
[LINE account linking](line-account-linking.md). A `postback` event is the
「出しました」 button of a duty reminder (#106): `DutyReportRecorder` records a
`duty_reports` row and replies with the result (see
[LINE push](line-push.md#reports-出しました)). Everything else is ignored.
The payload is never stored, and neither the channel secret nor the body is
written to logs.
