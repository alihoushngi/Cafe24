# Task 41 — Independent remediation review 2

Date: 2026-11-05. Reviewed implementation `eab81d1` and report `1373f41`.

**Verdict: Partial. R2–R5 pass the exercised local scenarios; R1 and R6 remain incomplete.** No product code changed. No production access, upload, deployment, push, version bump, Android build or APK export.

## Confirmed remaining defects

### R1 [P1] Retained report data and exported table filter can disagree

`frontend/src/admin/ReportsPanel.tsx:128–131`: date range is now committed on successful requests, but `tableId` is still the live selector value. It is not part of the successfully applied report metadata.

Reproduction against local UI with mocked HTTP: load all-table metrics (111), select table 7, fail its report request with 503, click summary CSV. The UI retains the all-table metrics; export requests `table_id=7`. The selected filter also suggests table 7 while the visible metrics still belong to all tables. Same mismatch can occur during a pending filter request.

Required: snapshot the successfully applied table filter together with range and data. Export and displayed filter metadata must use that snapshot. Keep requested/draft filters distinguishable. Cover failed and pending table changes as well as successful changes and out-of-order responses.

The originally reported date-range failure and stale-response overwrite scenarios now pass.

### R6 [P2] Calendar keyboard handling fails across month changes

`frontend/src/ui/PersianCalendarField.tsx:68–106` and month/year navigation handlers:

- Focus day 31 in a 31-day month; move with the month button into a 30-day month. There are now **zero tabbable day cells** because `focusDay` remains 31.
- Focus day 10 and press PageDown. After remounting day cells, `document.activeElement` is **BODY**, not a day in the new month.
- Home computes groups of seven from day 1 rather than the calendar's actual weekday offset. Observed result day 8 at column 4, not the beginning of the displayed week. End uses the same incorrect formula.

Required: clamp the roving day on every month/year change; restore focus after rendering when navigation originates in the grid; calculate Home/End using actual weekday positions. Add executable checks for short months, year boundaries, Home/End and PageUp/PageDown, not just ArrowLeft.

Rows/gridcells and ordinary ArrowLeft navigation now pass.

## Independently verified improvements

- R2: definitive mocked 409 unlocks quantity/note; mocked 503 retries keep identical key/body.
- R3: existing real product-validation toast remains topmost after opening nested Add Category sheet. `elementFromPoint` hits the actual toast. Standard single-sheet check also passes.
- R4: summary/dock overlap check passes at 320 and 390 pixels. Physical mobile keyboard/safe-area behavior remains unverified.
- R5: exact maximum and maximum+1 helper checks pass; 100000001 shows out-of-range feedback in the browser.
- R1: failed date application retains applied date range; newer successful date request wins over stale response.

## Checks run

PASS:
- `npm run lint`, `npm run typecheck`, `npm run build` in frontend (web build only).
- `node scripts/check-task41.mjs`.
- `node scripts/check-task41-browser.cjs` at 320/390.
- `docker compose exec -T wordpress php /scripts/check-task41-media.php`.
- `docker compose exec -T wordpress php /scripts/check-staff-access.php`.
- `node scripts/reproduce-task41-review-2.cjs`: confirms the remaining report/calendar defects and verifies actual nested-sheet toast layering. This is a defect reproducer; successful execution confirms observations, not acceptance.

Untracked local screenshot: `artifacts/task-41-review-2/nested-toast.png`.

## Original requirements still open

Native Android background Push remains unimplemented. PWA runtime subscription restoration/revocation/account switching and physical-device delivery remain unverified. Named production ava/mohammadnikkar upload/select/save remains unverified; local media/capability tests do not establish that production workflow.

No release approval. Nothing deployed; no APK generated.
