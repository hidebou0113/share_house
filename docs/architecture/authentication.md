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
