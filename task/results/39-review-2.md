# Task 39 — Remediation review 2

Reviewed commit: `bd8297beaebd0df25637ef0e1bd10e806354c9a8`.
Date: 2026-11-05.
Decision: **Partial — two confirmed defects remain; do not release yet.**

This was a local review only. No product source edits, version bump, APK rebuild, push, or production upload. Existing untracked artifacts preserved. Code discovery used the project knowledge graph before source inspection.

## Confirmed fixes

Reran `node artifacts/task-39-review/reproduce.cjs` against rebuilt frontend assets on local WordPress:

- At 320px accept and settle share y=848.15625, width=122.5 each, icons on the right.
- At 390px both share y=788.15625, width=157.5 each, icons on the right.
- All relevant section toolbar/navigation/install/account/logout rows measure 310px and have icons.
- Administrator account action appears on `/staff/`; profile fallback exists for non-user-managers in source. The waiter-role profile fallback was not separately exercised in a real browser session.
- Management install does not invoke the mocked shared PWA prompt; management download link is visible.
- Populated cart name remains above quantity controls at 320/390 without page overflow.
- Reports/TableOrder/session/order-edit skeleton implementations are present; reports preserve loaded data during refresh in source. Not all delayed-network paths were re-exercised interactively.
- Staff/admin sheets render settlement method/amount/time from the new DTO field; the actual backend settlement row is now queried.

## Remaining findings

### 1. Menu refresh retains stale products and prices

Source: `frontend/src/menu/useMenuFeed.ts:53–61`.

The setGroups updater closes over the mutable `initial` variable, which is set false immediately after scheduling the update. Under the actual React 18 StrictMode render, the updater can therefore run through the append/deduplication branch instead of replacing refreshed data. Existing product IDs are retained unchanged, so updated prices can be ignored. Independently, a successful empty refresh never calls setGroups because `group` is null, leaving deleted products visible with `hasMore=false` and `error=false`.

Reproduced with the actual TypeScript hook and actual menuFeed implementation, transpiled in memory and rendered using the repository's React/ReactDOM in Chrome:

1. Load categories 1/2 with products priced 100.
2. Load the second category.
3. Refresh with successful empty responses: both old groups remain.
4. Refresh with products now priced 200: both displayed prices remain 100.

This is a functional refresh defect, not merely a loading appearance issue. Preserve old content while the request is pending; reconcile successful refreshed content correctly, including changed prices and empty results. Do not read a subsequently mutated closure flag inside a React state updater. Add a regression check that exercises the actual hook under StrictMode, not only source-text checks.

Local reproducer (untracked, no production access):

```sh
node artifacts/task-39-review-2/reproduce-feed.cjs
```

Uses local frontend TypeScript/React dependencies and the same bundled Playwright path as the previous review. API responses are in-memory fixtures; no database writes.

### 2. Guest POST idempotency replay still returns settlement metadata

Sources:
- `wordpress/cafe24-core/includes/Orders/class-orders.php:90–94`
- `wordpress/cafe24-core/includes/class-rest-orders.php:183–188`

Guest list, GET-by-code, and GET-by-key paths strip settlement. However, guest POST creation returns the raw shared order DTO. Once an order is settled, replaying its original POST body with the same valid idempotency key returns method, amount, and settled_at. The new claim that settlement metadata is stripped from guest DTOs is therefore incomplete. Guest edit also returns the shared DTO (normally with null settlement because paid orders cannot be edited).

Actual local PHP reproduction used the existing disposable Task 38 fixture, captured its original creation key, settled the order, and invoked `Cafe24\Rest_Orders::create` with the original body/key:

```text
REVIEW guest POST replay settlement={"method":"cash","amount_toman":200,"settled_at":"2026-11-04T22:33:20Z"}
```

Existing authorization still restricts this to the owning guest session; this does not demonstrate access to another customer's order. Nevertheless, sanitize all guest response routes, including create/replay/edit, while preserving metadata for authorized staff/admin responses. Add a real fixture test for a settled-order idempotency replay.

The disposable fixture completed its finally cleanup. No production records were accessed or changed.

## Checks rerun

All passed:

```text
frontend: npm run lint
frontend: npm run typecheck
frontend: npm run build
node scripts/check-task38.mjs
node scripts/check-menu-feed.mjs
node scripts/check-locale-theme.mjs
node scripts/check-service-worker.mjs
sh scripts/check-php.sh
docker compose exec -T wordpress php /scripts/check-task38.php
node artifacts/task-39-review/reproduce.cjs
```

The existing reproduction script prints metrics; successful process exit alone is not an assertion-based acceptance test. Its values were inspected independently in this review. Existing Task 38 suites do not cover the two cases above.

## Release boundary

Physical Android coexistence/install/upgrade, camera QR, background Push, and iPhone PWA remain untested. No Android native source changed in the remediation; a release still needs new version codes/names and rebuilt APKs. Both builds succeeded in the preceding review, not rerun here. Resolve the two findings before final versioning/packaging/publication.
