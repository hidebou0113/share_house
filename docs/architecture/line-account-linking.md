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

Steps 1 to 5 are built in #49. This document records the data they rely on.

## Data

| Table / column | Rule |
| --- | --- |
| `users.line_user_id` | Nullable and unique: one LINE account links to one user. A CHECK constraint accepts only LINE's format, `U` followed by 32 lowercase hexadecimal characters. It is cleared on move-out (#49). |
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
Unlinking clears `users.line_user_id` (#49, #50).
