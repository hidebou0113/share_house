# Authentication design

## Why session authentication

The React application and Laravel API are served from the same origin. Sanctum
therefore uses Laravel's normal session cookie instead of issuing an API token.
The browser sends the cookie automatically, JavaScript cannot read the
HTTP-only session cookie, and no credential is stored in `localStorage`.

Sanctum's personal access token migration and the `HasApiTokens` model trait are
intentionally not used. They are unnecessary for this first-party browser
application.

## Endpoints

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/sanctum/csrf-cookie` | Initialize CSRF protection for the SPA |
| POST | `/api/login` | Validate credentials and the login page (`portal`), and create a session |
| GET | `/api/me` | Return the signed-in account's public fields (residents and administrators) |
| POST | `/api/logout` | Invalidate the authenticated session |
| POST | `/api/forgot-password` | Email a password reset link (same answer for every address) |
| POST | `/api/reset-password` | Set a new password with the token from the link |
| POST | `/api/accept-invitation` | Set the first password with the token from an invitation link |

## Login flow

1. The login rate limiter groups attempts by normalized email and IP address.
2. Laravel's web middleware validates the request against CSRF attacks.
3. `LoginRequest` trims and lowercases the email, then validates both inputs.
4. Laravel's `web` guard verifies the password hash.
5. `JapanClock` supplies today's Japanese calendar date and
   `User::canSignInOn()` verifies that the account may sign in: an administrator
   account always may, and a resident account may only while it is resident.
6. `LoginPortal::admits()` verifies that the account belongs on the login page
   it used (`portal`): `admin` (`/admin/login`) admits the master and
   administrator accounts, `resident` (`/resident/login`) admits resident
   accounts (#87). Both checks run inside `Auth::attemptWhen`, before the
   session is created, so a failure looks exactly like a wrong password: no
   session is started, no cookie changes, and no `Login` event fires.
7. Laravel regenerates the session ID to prevent session fixation.
8. Every invalid email, password, future move-in, completed move-out, or account
   on the other login page returns the same validation response so the API does
   not reveal account state or kind.

When a resident account ceases to be resident after login, `EnsureActiveAccount`
(`active.account`) logs it out, invalidates its session, and returns HTTP 401 on
its next protected request. The move-out date itself remains an allowed day because residency date
boundaries are inclusive.

## Authentication and authorization

Authentication answers "who is signed in?" The `auth:sanctum` middleware owns
that decision, and `active.account` keeps only accounts that may still sign in.
Authorization answers "what may this user do?" Gates decide it: `admin` allows
administrator accounts, and `resident` allows resident accounts that live in the
house today (it checks residency itself, so it stays safe outside the group).
Hiding an admin link in React is never treated as authorization.

| Route | Middleware | Who may use it | Otherwise |
| --- | --- | --- | --- |
| `/api/me` | `auth:sanctum`, `active.account` | Any account that may sign in | 401 |
| `/api/resident/*` | `resident` group: `auth:sanctum`, `active.account`, `can:resident` | Resident accounts that currently live in the house | 401 when signed out or moved out, 403 for administrators |
| `/api/admin/*` | `admin` group: `auth:sanctum`, `active.account`, `can:admin` | Administrator accounts | 401 when signed out, 403 for residents |

A failed role check returns 403 and keeps the session, because the account is
still valid; only an account that may no longer sign in is logged out. The
`/admin` screen and the resident screen share this one session-authentication
system, and every API enforces its role in Laravel.

## Production settings

Production must use HTTPS with `APP_DEBUG=false` and
`SESSION_SECURE_COOKIE=true`. The session cookie remains HTTP-only with
`SameSite=Lax`. `APP_URL` must match the public application origin so Sanctum
can recognize the first-party SPA.

## Password rule

Every new password must have at least 12 characters and contain both letters
and digits (`Password::defaults()` in `AppServiceProvider`). Account creation
(`app:create-user`) and password reset use the same rule (#88). Symbols and
upper-case letters are not required: length matters more than composition rules.

## Password reset

Laravel's password broker is used (`PasswordResetController`, #88).

1. The login pages link to `/admin/forgot-password` or
   `/resident/forgot-password`, where the email address is entered.
2. `POST /api/forgot-password` queues a reset link with a token valid for 60
   minutes (`QueuedResetPassword`). It answers 204 for registered and unknown
   addresses alike, and also when a link was sent moments ago, so it does not
   reveal which addresses have accounts. The mail is queued so that a slow or
   failing mail server cannot make registered addresses answer differently.
   The scheduler runs `queue:work --stop-when-empty` every minute, so
   production needs no separate worker process. Requests are limited to 3 a
   minute per address and network address, and 20 an hour per network address
   (`password-reset` limiter); the address alone is not a key, so nobody can
   use up the limit of someone else's address.
3. The link is built from `APP_URL`, never from the request's Host header, so a
   forged header cannot point a genuine email at another site.
4. The link opens the reset page of the account's kind
   (`/admin/reset-password` for the master and administrators,
   `/resident/reset-password` for residents) with `?token=…&email=…`. The mail
   is written in Japanese (`ResetPassword::toMailUsing`); the template's
   fixed lines come from `lang/ja.json`.
5. `POST /api/reset-password` checks the token, sets the new password, rotates
   the remember token, and deletes every database session of the account, since
   someone else may have been using the forgotten password. A wrong, used, or
   expired token, and an unknown address, all fail with one error on `token`.
6. The person then signs in on their login page. Signing in still checks the
   residency dates, so a moved-out resident who resets a password still cannot
   sign in.

Locally `MAIL_MAILER=log` writes the mail to `storage/logs/laravel.log`. The
production mail service is decided with the server setup (#55).

## Invitations

New accounts are invited instead of given a temporary password (#101,
decided 2026-12-13 in `docs/design/admin-plan.md`).

- An administrator adds a resident on `/admin/residents`
  (`POST /api/admin/residents`). The account gets a random password nobody
  knows, joins the end of the rotation, and receives a queued invitation mail
  (`QueuedInvitation`) linking to `/resident/set-password?token=…&email=…`,
  built from `APP_URL` like the reset link.
- Invitation tokens use their own broker (`invitations`) and table
  (`invitation_tokens`) and stay valid for 7 days. A reset token is not accepted
  by `POST /api/accept-invitation`, and an invitation token is not accepted by
  `POST /api/reset-password`.
- Accepting sets the password the same way as a reset (sessions deleted,
  remember token rotated) and deletes the invitation token. A reset through
  "forgot password" also deletes it, so an account counts as invited exactly
  while a row exists in `invitation_tokens`; after 7 days the row stays and the
  invitation counts as expired.
- An administrator can send the invitation again
  (`POST /api/admin/residents/{id}/invitation`) while the resident is still
  invited and has not moved out, at most once a minute.

## Language

The application locale is Japanese (`APP_LOCALE=ja`, #96). `lang/ja/` holds the
authentication, password reset, and validation messages the application uses,
and `lang/ja.json` the fixed lines of the mail template; anything missing falls
back to English. `APP_NAME` is `シェアハウス`, which appears in mail. Laravel
derives the session cookie name and cache prefix from `APP_NAME`, and a Japanese
name makes them empty, so `.env` sets `SESSION_COOKIE` and `CACHE_PREFIX`.
Artisan command output stays in English.
