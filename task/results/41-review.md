# Task 41 — Independent acceptance review

Date: 2026-11-05. Reviewed HEAD b898369 / implementation1b7619b.
Verdict: **Partial; not accepted as complete.** Review only: no production access, upload, deploy, version bump, Android build or APK export. Product implementation untouched.

## Confirmed findings

### R1 [P1] Reports can show values under the wrong date range

`frontend/src/admin/ReportsPanel.tsx:116` commits appliedFrom/appliedTo before all report requests succeed. With an existing report and a503 response, values remain111 while the “displayed range” changes from00:00 to01:00. Export uses the new range too. Also, load has no request sequencing/cancellation: a slower02:00 request returned222 after a faster03:00 request returned333; final label03:00 showed222.

Required: keep successful report data and its range/filter metadata together; publish them only on successful completion; ignore stale responses. Retry and export must use the intended consistent range.

### R2 [P1] Definitive order rejection locks the draft into an uncorrectable retry

`frontend/src/staff/TableOrder.tsx:109` retains pending for every error, including409 price_conflict. In the browser, both quantity controls and order note/table remain disabled. Retry resends the same key/body and stale price. Only clearing the entire draft unlocks it.

Required: distinguish a definitive rejection from an ambiguous/lost response. Preserve editable draft on validation/price failures; reconcile prices without erasing quantities/notes. Preserve the exact key/body for genuinely uncertain submissions. Cover400/409/network/5xx plus double-click behavior with executable tests.

### R3 [P2] Toasts still fall beneath subsequently opened modal sheets

`frontend/src/ui/Toast.tsx:48` responds only to item changes. A price-error toast opens, then “Add category” opens another native dialog. The popover remains open but is under the newer dialog/backdrop; screenshot visibly darkens it. elementFromPoint at its center returns the new dialog. Calling showPopover on an already-open popover does not reorder the top layer.

Required: guarantee ordering as sheets open/close, including stacked dialogs and pre-existing toasts. Verify actual rendered layering, not merely :popover-open or large z-index.

### R4 [P2] Sticky order summary overlaps the bottom dock

`frontend/src/styles/panels.css:124` hardcodes bottom76px. At320x844 and390x844, summary bottom768px, dock top751.3125px: overlap16.6875px. The existing test only compares against viewport minus40, so misses this.

Required: reserve actual dock height plus safe-area/gap; test summary.bottom <= dock.top, final-product visibility and keyboard behavior.

### R5 [P2] Price helper accepts values outside the actual API limit

`frontend/src/locale/priceWords.ts:64` accepts100000001 as status ok and renders its words. Server Money::MAX_ORDER_TOTAL is100000000; parse_toman rejects100000001. The promised explicit out-of-range feedback is therefore missing for normal API-invalid values.

Required: align price validation/helper with the server contract; test exact maximum and maximum+1 alongside digits, invalid text and safe-integer edges.

### R6 [P2] Calendar grid accessibility is incomplete

`frontend/src/ui/PersianCalendarField.tsx:100` sets role=grid without rows/gridcells or grid keyboard behavior. ArrowLeft from the first day leaves focus on day1; there are zero role=row descendants. Calendar can be tabbed through as buttons, but does not implement its advertised ARIA grid semantics.

Required: implement accessible calendar semantics/navigation or use appropriate simpler semantics; verify day/month/year selection and focus with a keyboard and assistive-technology expectations.

## Requirements still unverified / incomplete

- APK native background Push is **not implemented**. Displaying “unsupported” is honest but does not fulfill the requested Android notification persistence.
- PWA restore has no executable runtime test in check-task41.mjs: those assertions inspect source strings. Real subscription restoration, account switch, revocation and locked-device delivery remain unproven. StaffApp restores on mount only; resume/revocation handling needs targeted verification.
- Actual ava/mohammadnikkar account media access remains unverified. Local media PHP checks pass, but wp_upload_bits/Products::create calls are service-level checks; browser suite checks wp.media existence, not full authenticated media upload/select/save through HTTP/UI. Do not claim these named production workflows verified.

## Checks actually run

PASS: frontend lint/typecheck/web build; check-task41.mjs; check-task41-browser.cjs at320/390; Docker check-task41-media.php; Docker check-staff-access.php.

Additional independent reproducer: `node scripts/reproduce-task41-review.cjs` (same logic run from artifacts/task-41-review/reproduce.cjs). Uses local authenticated session; mocked order409 and report503/delayed responses; no actual orders submitted. Confirms R1-R4 and R6. Evidence: artifacts/task-41-review/metrics.json, sticky-320.png, sticky-390.png, toast-stacked.png (untracked).

R5 separately executed by transpiling the actual priceWords module and comparing100000001 against actual local PHP Money::parse_toman; frontend accepted/server rejected.

## Acceptance summary

| Requirement | Independent verdict |
| --- | --- |
| غذاها / image button labels | Pass local |
| Media access | Local capability/service checks pass; named accounts and full browser workflow unverified |
| Waiter ordering | Partial: on-card quantity works; R2/R4 unresolved |
| Notifications | Partial PWA; native APK feature absent |
| Toasts above all UI | Fail R3 |
| Calendar/reports apply | Partial: explicit apply works, draft edits cause0 requests; R1/R6 unresolved |
| Price hints | Partial: grouping/Persian words work; R5 unresolved |

No production changes. No Android artifact generated. No push. Review commit hash reported in final response.
