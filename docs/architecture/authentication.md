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
| POST | `/api/login` | Validate credentials and create a session |
| GET | `/api/me` | Return the current resident's public account fields |
| POST | `/api/logout` | Invalidate the authenticated session |

## Login flow

1. The login rate limiter groups attempts by normalized email and IP address.
2. Laravel's web middleware validates the request against CSRF attacks.
3. `LoginRequest` trims and lowercases the email, then validates both inputs.
4. Laravel's `web` guard verifies the password hash.
5. `JapanClock` supplies today's Japanese calendar date and
   `User::isResidentOn()` verifies that the account is currently resident.
6. Laravel regenerates the session ID to prevent session fixation.
7. Every invalid email, password, future move-in, or completed move-out returns
   the same validation response so the API does not reveal account state.

When an account ceases to be resident after login, `EnsureCurrentResident`
logs it out, invalidates its session, and returns HTTP 401 on its next protected
request. The move-out date itself remains an allowed day because residency date
boundaries are inclusive.

## Authentication and authorization

Authentication answers "who is signed in?" The `auth:sanctum` middleware owns
that decision. Authorization answers "what may this user do?" The returned
`role` will later support administrator Gates, Policies, or middleware, but
hiding an admin link in React will never be treated as authorization.

The future `/admin` screen and the resident screen may have separate visual
entry points while sharing this one session-authentication system. Every admin
API must still enforce the administrator role in Laravel.

## Production settings

Production must use HTTPS with `APP_DEBUG=false` and
`SESSION_SECURE_COOKIE=true`. The session cookie remains HTTP-only with
`SameSite=Lax`. `APP_URL` must match the public application origin so Sanctum
can recognize the first-party SPA.
