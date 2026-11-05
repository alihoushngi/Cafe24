Task 41 — Staff ordering, media access, notifications, reports and price entry

Project: /Users/ali/Desktop/Projects/24Caffee
Production: https://menucafe24.ir/
Baseline: release 1.4.2, commit 5fa666a
Prerequisite: task/results/40.md

Implement all requirements below. Then independently review the complete diff, run meaningful regression checks, fix discovered defects and produce an evidence-based acceptance report.

Scope: local implementation and verification only. Do not deploy, push, bump release versions or replace Android signing keys. The releasing agent handles publication afterward.

Follow AGENTS.md. Use codebase-memory-mcp first for code discovery. Read task/README.md and prerequisite results. Preserve unrelated changes. Never commit credentials, keys, APKs, generated bundles or runtime files.

Save this prompt as task/prompts/41-staff-workflow-and-reports.md.

1. Rename Catalog

In all staff/admin interfaces, replace the visible Persian label «کاتالوگ» with «غذاها», including navigation, sheets, headings and accessible labels.

Keep internal identifiers and API routes unless a functional change requires otherwise. Do not rename the separate «دسته‌بندی‌ها» section.

2. Fix media access for Ava and Mohammad

Resolve the actual WordPress accounts corresponding to «آوا» and «محمد» using available account data. Do not guess usernames or confuse Mohammad with another account.

These waiters must be able to:
- Open the media library from product/category forms.
- Select permitted existing images.
- Upload permitted image files.
- Set a featured image and product gallery.
- Save the product successfully.

Investigate server-side capabilities, media modal dependencies, REST/AJAX permissions and upload handling. Fix the underlying permission issue; do not merely show controls.

Use the existing cafe permission model. Do not grant administrator privileges or bypass cookie authentication, nonces, capability checks, MIME validation or upload restrictions.

If account identities cannot be resolved locally, implement and test the correct role/capability behavior; explicitly list the production-account verification still required.

3. Improve image action labels

Replace:
- «تصویر اصلی» with «انتخاب تصویر اصلی»
- «گالری» with «ایجاد گالری محصول»

Apply these to the relevant product image action buttons. Preserve existing image selection, previews, ordering and removal behavior.

4. Improve waiter table-order entry

When a waiter selects a product card while creating an order for a table:
- Show quantity decrement/increment controls directly on that card.
- Show the current selected quantity.
- Keep quantities synchronized with the draft order.
- Decrementing to zero removes the item.
- Do not trigger product selection accidentally when using quantity controls.
- Preserve applicable existing quantity rules and server-side validation.

After the first item is selected, display a compact sticky order summary within reach on mobile:
- Show the selected item count; use total quantity consistently.
- Provide «مشاهده جزئیات و ثبت سفارش».
- Open an order-review bottom sheet with selected products, quantities, prices, total and existing note controls where applicable.
- Submit only after explicit confirmation.
- Retain the draft when the sheet is dismissed or submission fails.
- Prevent duplicate submission.
- Clear the draft only after confirmed success or an explicit user reset.

Do not force users to scroll to the bottom of the product list. Position the summary above the existing operations dock, respecting safe-area insets and keyboard visibility. It must not cover quantity controls, the final product or essential actions.

5. Fix repeated notification activation

Ava and Mohammad report repeatedly needing «فعال‌سازی اعلان» in both Android APK and PWA.

Investigate and distinguish:
- Browser notification permission.
- Service-worker registration and Push subscription.
- Server subscription ownership and persistence.
- Authentication expiry, logout/login and application restart.
- Android WebView capabilities versus browser/PWA support.

For supported environments, one successful activation should remain effective across refresh, navigation and restart while permission and subscription remain valid.

Restore actual subscription state automatically. Reconcile missing/expired subscriptions when technically possible without repeatedly asking for permission. Reassign or register subscriptions safely for the authenticated account. Handle revoked permission, expired authentication and subscription failures honestly.

Do not use a localStorage flag as proof that notifications work. Do not display “enabled” without verifying the required state.

Existing Android WebViews do not implement native background Push. If native notification delivery is required to satisfy this behavior, implement the real native/server integration and required Android permission handling. A browser-only fix must not be reported as an APK fix.

Never request notification permission without the appropriate user action. Do not send notifications to another logged-in account or expose subscription credentials.

If native infrastructure or physical-device access is unavailable, identify the exact blocker and mark that criterion Partial/Blocked rather than inventing success.

6. Keep all toasts above other UI

Audit every customer, waiter and admin toast.

Toasts must remain visible above sheets, dialogs, backdrops, sticky summaries and navigation.

Native modal dialogs occupy the browser top layer: a huge z-index alone is insufficient. Ensure the toast rendering strategy works with the existing native Dialog implementation, including stacked sheets.

Preserve accessible announcements, dismissal and underlying form interaction. Respect reduced-motion preferences.

7. Reports: Persian calendar and separate time selection

In the statistics section:
- Replace manual date entry with a professional Persian/Jalali calendar picker.
- Show Persian dates and labels.
- Provide separate time inputs for each relevant date boundary.
- Retain the existing report filtering semantics and Asia/Tehran timezone.
- Convert to the API’s expected UTC format correctly.
- Validate invalid dates and reversed ranges.
- Handle Persian calendar month/year boundaries correctly.

Changing the draft date/time must not immediately request a new report.

Add «نمایش آمار در این تاریخ». Clicking it validates and applies the draft range, then fetches the report.

Retain the existing report while refreshing. Provide loading, error and empty states. Clearly distinguish the currently displayed range from unapplied draft changes.

Prefer existing components/dependencies. If none can provide a correct, accessible Persian calendar, choose the smallest justified solution; do not build an unreliable date converter.

Verify mobile layout, RTL, month/year navigation, selection, keyboard access and focus behavior.

8. Price-entry assistance

For both new-product creation and product editing, show small live helper text beneath the price input containing:
- The price with three-digit grouping.
- The same amount written in Persian words.
- An explicit «تومان» unit.

For example:
1234567
۱٬۲۳۴٬۵۶۷ تومان
یک میلیون و دویست و سی و چهار هزار و پانصد و شصت و هفت تومان

Preserve the numeric API/storage format. Support Persian and Arabic digits at the input boundary. Avoid floating-point rounding and unsafe-integer errors.

Handle empty, zero, invalid and out-of-range values explicitly. Do not convert malformed input into a misleading valid amount. Keep existing server validation.

Helpers must update while typing without moving the cursor or breaking editing.

Verification and independent review

Run lint, typecheck, build and relevant existing regression checks. Add focused runnable regression checks for non-trivial new behavior.

After implementation, review the diff as a reviewer and attempt to disprove each requirement. Fix defects, then rerun affected checks.

Required acceptance evidence:
- «غذاها» labels throughout staff/admin UI.
- Permission-based media selection, upload and product save for a real local waiter.
- Explicit status for live Ava/Mohammad account verification.
- Quantity changes directly on product cards.
- Sticky summary and review sheet at 320px and 390px.
- Draft retention on dismissal/failure and duplicate-submit protection.
- Toast visibility above one and multiple modal sheets.
- Persian calendar, separate times, explicit apply button and correct API range.
- Price grouping/words, digit normalization and invalid-value handling.
- Notification state after refresh/restart, permission denial/revocation and account switching.
- Separate results for PWA and Android APK; foreground/background and physical-device results must be distinguished.

Never describe source inspection, mocks, a successful APK build or granted browser permission as proof of real-device Push delivery.

Report

Write task/results/41.md with:
1. Outcome: Complete / Partial / Blocked.
2. Requirement-by-requirement acceptance table.
3. Changed files and implementation summary.
4. Exact checks run and results.
5. Screenshots or reproducible evidence.
6. Notification root cause and architecture by platform.
7. Unverified device/account scenarios and release blockers.
8. Independent-review defects found and fixes.
9. Local commit hash.

Create one descriptive local commit:
task 41: improve staff ordering, media access, notifications and reports

If incomplete, explicitly say so in the commit message and report. Do not push or deploy.
