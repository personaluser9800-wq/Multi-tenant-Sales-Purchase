# AGENTS.md

Canonical agent entrypoint for this repo.

## Repo Shape
- Single Laravel 11 app, not a monorepo.
- Do not look for nested app `AGENTS.md` files unless the repo is later split into apps.

## Startup Context
Load only:
1. This file.
2. [docs/context/domain-router.md](docs/context/domain-router.md).
3. Exactly one detail file chosen by the router, only when the task needs domain invariants.
4. Narrow source ranges found with `rg`.

Do not load by default: `vendor/`, `node_modules/`, `storage/`, `public/build/`, `graphify-out/`, `graphify-selected/`, logs, generated reports, old plans, or `docs/archive/`.

For files over 30 KB, inspect headings or search hits first; read only useful ranges.

## Source Reading
- Inventory: `rg --files`.
- Find behavior: `rg -n "term" app routes config database tests resources`.
- Then read small spans around hits. Prefer source over stale docs.
- Use tests under `tests/Feature/` as executable workflow examples.

## Context Budgets
- `AGENTS.md` <= 4,000 chars.
- Domain router <= 2,000 chars.
- Detail file <= 8,000 chars.
- Normal startup path <= 12,000 chars total.
- Shared cross-app/API contract docs should split near 6,000-8,000 chars.

## Update Rules
- Update the smallest matching active context file.
- Keep active context as invariants, routes, file pointers, and gotchas.
- Do not append implementation chronology, verification transcripts, chat logs, or release history to active context.
- Put historical plans, generated docs, snapshots, and verification history under `docs/archive/`.
- Run `php scripts/audit-context.php` after context changes.

## App Invariants
- Tenant-scoped app data must stay scoped by `tenant_id`.
- Feature access is module-gated by `tenant_feature` middleware and `config/tenant-features.php`.
- Financial writes should keep sales, purchases, payments, ledger, and item ledger consistent through the existing services.
