# Task 41 — Independent remediation review 3

Date: 2026-11-05. Reviewed implementation `02fabad` / report `c78a761`.

**Verdict: the two review-2 defects are fixed in exercised local scenarios. Overall Partial: one explicit-apply regression remains, alongside the previously disclosed notification/account gaps.** No product changes, production access, deployment, push, version bump, Android build or APK export.

## Confirmed fixes

- Failed table request retains metrics and exports the successful table snapshot: all-table metrics retained, draft table 7, CSV has no table_id.
- Existing browser suite also verifies successful table apply/export and stale date-response protection.
- Calendar 31-to-30-day month transition retains exactly one tabbable day.
- Home from day 10 lands at actual column 0 (observed day 4).
- PageDown retains day 10 focus on a BUTTON instead of BODY. Existing suite also exercises PageUp and End.
- Actual validation toast remains topmost over nested product/category dialogs.

## Remaining [P2] Draft date is applied by changing the table, bypassing explicit Apply

`frontend/src/admin/ReportsPanel.tsx`, `onTableDraftChange`: `load(draftFrom, draftTo, next)` sends and commits the unapplied date draft immediately.

Executable reproduction:
1. Load the initial midnight report.
2. Change start time to 01:00; do not click «نمایش آمار در این تاریخ».
3. Change the table selector.
4. A summary request is sent and successful status becomes `1405/08/14 01:00 — 1405/08/15 00:00`. The draft marker disappears despite no Apply click.

The original requirement makes the button the date-application action. This path also bypasses date/range validation inside `applyFilters`.

Required minimal correction: either keep table changes as drafts until Apply, or preserve immediate table filtering using the last successfully applied dates. Do not silently apply draft dates through a table change. Add a test that edits date/time, changes table, and proves the draft dates remain unapplied until the explicit button. Preserve failed/pending export snapshots and stale-response protection.

## Checks actually run

PASS: frontend `npm run lint`, `npm run typecheck`, `npm run build` (web only); `node scripts/check-task41.mjs`; `node scripts/check-task41-browser.cjs` at 320/390; `docker compose exec -T wordpress php /scripts/check-task41-media.php`.

Independent check: `node scripts/reproduce-task41-review-3.cjs` passes assertions for the repaired cases and confirms the remaining indirect-apply defect. Mocked report HTTP, local administrator session, no real order submission. Successful execution confirms observations, not full acceptance.

Old defect reproducer remains unchanged as historical evidence. New screenshot is untracked under `artifacts/task-41-review-3/`.

## Scope still incomplete

Native APK background Push is unimplemented (not merely unverified). PWA runtime restore/revocation/account switching and real-device delivery remain unverified. Production ava/mohammadnikkar media workflows remain unverified; local media tests establish role behavior only. Physical keyboard/safe-area behavior remains unverified.

No release performed or approved. No APK generated.
