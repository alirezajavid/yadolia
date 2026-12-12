# Yadolia engineering rules

This single monorepo holds Yadolia source, canonical product documentation and architecture contracts. Keep Laravel in backend/ and the six Quasar apps in frontend/; use independent build outputs. All implementations must follow:
- [Shared engineering standards](docs/engineering/YADOLIA-Engineering-Standards-v0.1.md)
- [Laravel backend standards](docs/engineering/YADOLIA-Backend-Standards-v0.1.md)
- [Vue/Quasar frontend standards](docs/engineering/YADOLIA-Frontend-Standards-v0.1.md)
- [PRD](docs/YADOLIA-PRD-v0.1.md), [architecture](docs/YADOLIA-Architecture-v0.1.md), [data model](docs/YADOLIA-Data-Model-v0.1.md), [backlog](docs/YADOLIA-Backlog-v0.1.md)
- [Identity and role apps](docs/security/YADOLIA-Identity-and-Role-Apps-v0.1.md), [release management](docs/operations/YADOLIA-Release-and-Update-v0.1.md)

## Mandatory project rules
- One Laravel REST API and MySQL, tenant-scoped Modular Monolith. Five independent role frontends and one public website, separately built/deployed. PHP and TypeScript strict; use standard Laravel and Quasar patterns, Pinia for shared domain/app state.
- Never hard-code deployment domains, API URLs or role origins in application code, assets, templates, database records or build artifacts. Use centrally validated environment/runtime configuration; see docs/operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md.
- Keep scope small; do not introduce unnecessary abstractions or dependencies. Follow documented module ownership and API schemas. Never bypass server grading, RBAC, school/subject authorization, subscription quotas, student authentication policy (password/link/both), student link security, or parent-child relation checks.
- Never store credentials, tokens, private student data or production dumps in git, logs, or persistent browser state. Test tenant isolation and invalid roles.
- Make Persian RTL, mobile, accessibility and shared design tokens first-class. Use Vazirmatn as the approved common font centrally; self-host it and follow the documented typography and accessibility requirements.
- Add/maintain relevant tests, lint, typecheck, documentation, and acceptance criteria. Report any checks not run. Do not claim a deployed feature unless verified.
- Keep release/version/build contracts and user-facing changelog synchronized. Conventional Commits. Do not change architectural decisions without an ADR.

- Production auto-deploy polls main in this repository every 30 seconds; a new commit triggers coordinated build of backend and all six frontend apps by default; operator-owned DEPLOY_PUBLIC=false excludes only the disabled/independently hosted public site. Use deploy/deploy.sh and its mandatory activation, smoke, and rollback gates; never publish release metadata before smoke.

- For user-facing feat/fix/perf/security commits, use reviewed Persian Changelog-fa and Changelog-audience trailers (or explicitly internal); maintain product backend/VERSION. Generate the Persian release notes from the exact project SHA range before activation; see release/README.md.

- Put all release trailers in one contiguous block at the end of the commit message. Leave one blank line before the block and no blank lines between trailers.
- Before pushing a release commit, verify that `git interpret-trailers --parse` recognizes `Changelog-fa`, `Changelog-audience`, and `Changelog-description-fa` when present. Run the release changelog generator against the exact range from the deployed SHA to the proposed release SHA.
- For production deployment, follow `deploy/README.md` and verify the live SHA and version on the public site, all five panels, and the API.
