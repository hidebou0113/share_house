# User and residency design

## One user model

Residents and administrators sign in through the same `users` table instead
of separate `users` and `admins` tables, so there is one authentication system.
They are separate accounts with separate roles:

- A `resident` account is a person who lives in the house. It has residency
  dates and can join the duty rotation.
- An `admin` account is an operator of the application. It is not a resident,
  has no residency dates, and never joins the duty rotation.
- The `master` account is the one operator that may also add and stop
  administrator accounts (#61, #83). It has every administrator power (the
  `admin` gate and `/api/admin/*`) and is the only account that passes the
  `master` gate. Like an administrator it has no residency dates. There is at
  most one: the invisible generated column `master_marker` is 1 for the master
  and NULL otherwise, and a unique index on it rejects a second master. The
  screens to add and stop administrators come with the administrator screens
  (phase 3). In production the first account is the master, created with
  `app:create-user`.

A person who both lives in the house and administers the application uses two
accounts, for example with an email alias such as `name+admin@example.com`.
Keeping the accounts separate means an administrator who moves out does not
change the administrator account, and handing administration over only needs a
new administrator account.

The three concerns remain independent:

- `role` controls authorization (`master`, `admin`, or `resident`).
- `move_in_date` and `move_out_date` describe the residency period of a
  resident account.
- Rotation participation will be represented by a separate membership table in
  a later Issue because joining a duty rotation is different from living in the
  house.

## Residency dates

For a resident account, `move_in_date` is required and `move_out_date` is
nullable while the person still lives in the house. For an administrator
account, both dates must be `NULL`. The MySQL check constraint
`users_role_residency_check` enforces both rules, and `User::isResidentOn()`
returns `false` for every administrator account.

Both boundary dates are inclusive: a resident is a resident on both their
move-in date and their move-out date.

When the administrator separation was introduced, existing administrator rows
had their residency dates cleared, because an administrator account is no
longer a resident by definition. A person who also lives in the house needs a
separate resident account.

When this schema is first applied to an existing development database, legacy
users are backfilled from the date portion of `created_at` before
`move_in_date` becomes required. If a legacy row has no creation timestamp, the
migration date is used as a deterministic fallback. These values exist only to
upgrade pre-production development data and should be corrected if that data is
kept for real operation.

Date fields represent Japanese calendar dates and do not contain a timezone.
Code that asks whether a person is currently resident must first obtain today's
date in `Asia/Tokyo`, then pass that date to `User::isResidentOn()`.

## LINE user ID

`line_user_id` is the LINE account that receives the user's duty reminders. It is
nullable and unique, and is set through LINE's account linking. See
[LINE account linking](line-account-linking.md).

## Roles and protected attributes

The PHP `UserRole` enum gives application code a type-safe role value. The
MySQL enum independently rejects unknown values written outside the Laravel
application. A test compares both definitions so changes cannot silently make
them inconsistent.

`role`, `move_in_date`, and `move_out_date` are not mass assignable. They affect
authorization or account availability and must be assigned explicitly by a
trusted use case. Strict Eloquent behavior is enabled outside production so an
accidental mass assignment fails visibly during development and tests.

## Commands, seeders, and factories

- `app:create-user` creates a real local or operational account through hidden
  password prompts and validation.
- `DatabaseSeeder` must not create an account with publicly known credentials.
- `LocalDemoSeeder` creates demo accounts with a shared password for trying the
  application in a local browser. It runs only when called explicitly
  (`db:seed --class=LocalDemoSeeder`), refuses unless `APP_ENV` is `local`, and
  refuses when any account already exists. See the README.
- `UserFactory` creates test data and may bypass mass-assignment protection as
  part of controlled test setup.
