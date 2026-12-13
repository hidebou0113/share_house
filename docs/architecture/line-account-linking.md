# LINE account linking

Duty reminders are pushed to each resident's own LINE account, not to the house's
LINE group. A resident links their LINE account to their account in this app once.

## Decisions (2026-12-13)

- **Personal messages, not the group.** During testing, reminders can go to the
  developer's own LINE only. The number of messages stays well within the free
  monthly quota. Each resident must add the LINE Official Account as a friend.
- **LINE's account linking.** We use the account linking of the Messaging API
  (https://developers.line.biz/en/docs/messaging-api/linking-accounts/) instead
  of our own linking-code scheme. In LINE's flow, the LINE Platform checks that
  the LINE account being linked belongs to the person who opened the link. LINE's
  documentation warns that our own scheme would need more care.

## Flow

1. The resident adds the Official Account and sends it a message.
2. The app issues a link token for that LINE user
   (`POST /v2/bot/user/{userId}/linkToken`) and replies with a link URL. The link
   token is valid for 10 minutes and can be used once.
3. The resident opens the URL and signs in to this app.
4. The app issues a nonce for the signed-in user and redirects to
   `https://access.line.me/dialog/bot/accountLink?linkToken=…&nonce=…`.
5. The LINE Platform sends an `accountLink` webhook event with the LINE user ID
   and the nonce. When `result` is `ok`, the app finds the user by the nonce and
   stores `users.line_user_id`.

### Where each step lives

| Step | Code |
| --- | --- |
| 1–2 | `LineWebhookController` handles `follow` and `message` events from one-to-one chats and calls `LineAccountLinker::offerLink()`. A LINE user who is already linked gets no reply, so ordinary messages are not answered. The reply is a buttons template whose URI action opens `route('line.link')` (`/line/link?linkToken=…`). Replies are free: they do not count toward the monthly message quota. |
| 3 | `/line/link` is a React page (`LineLinkPage`). A signed-out visitor signs in on the same page. Only resident accounts may continue; the resident presses 連携する, so opening a link alone changes nothing. |
| 4 | `POST /api/resident/line-link` (`resident` middleware group) validates `link_token` (up to 255 URL-safe characters), issues a nonce for the signed-in user, and returns the `accountLink` URL built with `http_build_query`. The page then opens it. |
| 5 | `accountLink` events go to `LineAccountLinker::completeLink()`. Events whose `result` is not `ok` are ignored; LINE leaves out `source` and `replyToken` for them. The user is taken from the nonce row, never from the event. The nonce is claimed once, on its own before the user is updated, so a redelivered event cannot link twice and a failed link still uses up the nonce. The link is refused when the user is no longer a current resident, or when the LINE account is linked to another user. The LINE user gets a reply either way; the success reply says the link can be removed at any time. |

Group chats and other event types are ignored. A failed call to the LINE API is
logged with the operation and HTTP status only and does not fail the webhook,
because LINE would only redeliver the same events.

### LINE API calls

`LineMessagingApi` sends the channel access token
(`services.line.channel_access_token`, from `LINE_CHANNEL_ACCESS_TOKEN`) as a
Bearer token, with a 3-second connect timeout and a 5-second timeout. Errors
become `LineApiException`, whose message never contains the token or the body.

## Data

| Table / column | Rule |
| --- | --- |
| `users.line_user_id` | Nullable and unique: one LINE account links to one user. A CHECK constraint accepts only LINE's format, `U` followed by 32 lowercase hexadecimal characters. It is cleared the day after the move-out date. |
| `line_account_link_nonces` | One row per nonce: `user_id`, `nonce_hash`, `expires_at`, `used_at`. |

### Nonces

- `LineAccountLinkNonce::issueFor()` makes a nonce from 32 random bytes
  (`random_bytes`), encoded as URL-safe Base64 without padding: 43 characters.
  LINE asks for an unpredictable, single-use value of 10 to 255 characters and
  recommends at least 128 bits from a secure random generator. User IDs and other
  predictable values must not be used.
- Only the SHA-256 hash of the nonce is stored. A leaked database therefore cannot
  be used to complete a link. A plain hash is enough, because the nonce is 256
  random bits and cannot be guessed from its hash.
- A nonce expires 10 minutes after it is issued, the same lifetime as LINE's link
  token. `findUsable()` and the `usableAt` scope exclude nonces that have expired
  (at the expiry time itself) or been used.
- `claim()` marks a nonce as used with one conditional `UPDATE … WHERE used_at IS NULL`
  and succeeds only when it changed the row. LINE may redeliver a webhook, and
  two deliveries of the same `accountLink` event must not both link.
- Times passed in are converted to the application timezone (UTC) before they are
  stored or compared, so a Japan time cannot shift the expiry by 9 hours.

## Unlinking

LINE asks that users can unlink at any time and are told so when they link.

- `DELETE /api/resident/line-link` clears the signed-in resident's
  `users.line_user_id`. The settings screen calls it after one confirmation.
- `GET /api/me` returns only `line_linked` (true or false), never the LINE user
  ID itself.
- `line:unlink-moved-out` runs every day at 00:15 Japan time and clears
  `line_user_id` for accounts whose move-out date has passed. A resident is still
  resident on the move-out date, so the reminder for that day can still be sent.
  Clearing it means a former resident's LINE user ID is not kept, and the same
  LINE account can be linked to a new account later (for example after re-entry).
