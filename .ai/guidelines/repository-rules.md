# Repository rules

## Source of truth

- Treat the Issue or stated requirements and its Acceptance Criteria as the source of truth.
- Do not invent product behavior. Surface material ambiguity and wait for a human decision.
- Keep changes inside the approved Issue scope. Do not include opportunistic refactors.

## Design references

- UI work must follow `docs/design/ui-plan.md`.
- Domain and data design decisions live in `docs/architecture/`.

## Review and verification rules

- Reviewer roles are non-editing roles. They may inspect evidence but must not create, modify, or delete files.
- Reviewer roles must not use the Laravel Boost `record-rule` MCP tool or run Tinker, because both change project state. Read-only Boost tools such as `database-schema`, `database-query`, `read-log-entries`, and `search-docs` are allowed.
- Do not report formatter or other mechanically enforceable style findings; leave them to the repository's automated checks.
- Report only findings that are reproducible from the stated change scope and supported by concrete evidence.
- Never claim a test, lint, typecheck, build, or scenario passed unless it was actually run and its successful result was observed.
- Record checks that could not run as `blocked` or `not run`, with the reason.
- Do not commit, push, merge, publish, deploy, or perform production operations unless a human explicitly requests that separate action.
- This repository does not define a `/ship`-style autonomous flow.

## Tests

- Name PHPUnit test methods in Japanese as `test_対象_条件_期待する結果`, where `対象` is the method, endpoint, or command under test (for example `test_isResidentOn_退去日の翌日の場合_falseを返すこと`, `test_login_退去日の当日の場合_ログインできること`).
- Name Vitest cases in Japanese as `it('条件の場合、期待する結果になること')`, grouped by `describe('コンポーネント名')`.
- Each test checks one condition and one expected result.
- These naming rules take precedence over naming advice in the `testing-best-practices` skill.
- `pint.json` disables Pint's `php_unit_method_casing` rule so that it does not rewrite these names into snake_case. Keep it disabled.
- Place tests according to the Laravel documentation (https://laravel.com/docs/13.x/testing):
  - Pure logic that needs neither the application nor the database: `tests/Unit/`.
  - Models (tables, constraints, scopes, casts, relationships): `tests/Feature/Models/`.
  - HTTP endpoints and Artisan commands: `tests/Feature/`.
  - React components and screens: Vitest next to the component.

## Commands

- Discover authoritative commands from repository documentation, manifests, task runners, and CI configuration.
- Prefer the narrowest relevant verification first, then run the full required checks when feasible.
- Do not install dependencies or change tool configuration merely to make a check pass without human approval.
