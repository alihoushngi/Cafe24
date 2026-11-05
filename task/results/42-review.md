# Task 42 — Independent acceptance review

Date: 2026-11-05. Reviewed implementation `7b4c96d` and report `0620e9c`.

**Verdict: Partial; requirements 2, 3 and 5 are not fully accepted. Native background Push is unimplemented.** Review only, no product source fixes. No production access, deployment, push, version bump, Android build or APK export.

## Confirmed defects

### R1 [P1] Dark report cards have unreadable text

`frontend/src/styles/panels.css` retains light pastel backgrounds for `.c24-metrics p` while `tokens.css` changes inherited text to near white. Actual browser computed colors: background `rgb(255, 247, 241)`, text `rgb(244, 240, 234)`. Screenshot visually confirms unreadable metrics. Other hard-coded white card surfaces, including `.c24-active-order { background:#fff!important }` and `.c24-order-product`, also require an audit.

Required: cover all staff/admin surfaces with theme-aware foreground/background pairs, including metrics and active order/detail cards. Verify contrast and screenshots in the actual pages, not only the theme selector sheet.

### R2 [P1] Invalidated customer session keeps scanner hidden

`frontend/src/menu/MenuApp.tsx`: `hasValidTable = !!session`; no runtime invalidation clears that state. `callWaiter` reports an authentication failure through a toast but retains the old session. Current-call polling also swallows errors.

Reproduced: restore session, return 401 `auth_required` for the call request, click Call waiter. Error toast appears; scanner button count remains 0, table state remains selected, call button is still enabled. Customer cannot recover by rescanning without reloading.

Required: centralize handling of authoritative invalid-session responses across calls/orders/polling; clear stale table/session state and dependent data, restore scanner entry points, preserve cart/notes and unresolved submission evidence. Do not clear a valid session on generic transient errors. Test invalidation plus cart retention.

### R3 [P2] Theme save failures silently discard the user's preference on refresh

`frontend/src/theme/ThemeContext.tsx`: optimistic state/cache updates run before PATCH, whose failure is swallowed. Server bootstrap then wins over the local cache.

Reproduced: mock PATCH `/staff/preferences` as 503, select dark, observe dark UI, reload, observe light. No save error or retry was provided. This fails the promised persistence in a normal network failure scenario.

Required: show saving/error state with retry or rollback to confirmed state; prevent stale save responses from overriding newer selections. Verify failed persistence and recovery, account switching, and successful persistence through real authenticated HTTP.

### R4 [P2] Management image placeholders remain incomplete

`frontend/src/admin/CatalogPanel.tsx` product list and image previews still use raw `<img>` elements or omit the image entirely when absent. Category list likewise uses raw images. The report acknowledges this but still marks requirement 5 Pass. The requested scope explicitly includes management lists/forms.

Required: use the existing shared fallback component at the relevant management slots, retain explicit dimensions, and update CSS selectors that still expect a direct `<img>` (including cart image sizing). Add executable delayed/success/error/cached/URL-change checks. Current source assertions do not establish those transitions.

## Notifications: incomplete implementation, not only missing configuration

Android has a channel/permission/bridge stub, but no FCM SDK/token lifecycle/server native-token registration/sender path. Firebase configuration alone will not make this work. Implement those flows with ownership, logout/revocation handling, duplicate suppression and tap routing, then supply secure configuration. No APK build is authorized. Physical background/locked-screen delivery and sound remain unverified.

PWA Web Push is an existing path; this review did not prove real delivery or sound on a device.

## Checks actually run

PASS: frontend lint/typecheck/web build; `node scripts/check-task42.mjs`; `node scripts/check-task42-browser.cjs` at 320/390; `docker compose exec -T wordpress php /scripts/check-task42-prefs.php`; `node scripts/check-task41.mjs`.

`node scripts/reproduce-task42-review.cjs` confirms R1–R3 using local disposable waiter, mocked theme failure and guest session/call responses. No real calls or orders created. Successful execution confirms defects, not acceptance. Disposable user removed afterward.

Untracked screenshots: `artifacts/task-42-review/dark-reports.png` (visually inspected), `expired-session.png`. Existing suite proves compact chip and scanner gating with a restored session, but not runtime invalidation or cart retention. Preference PHP checks call the service directly; they do not establish REST nonce/ownership denial behavior.

No release approval; no hosting changes; no APK generated.

## Status sync

Execution report `task/results/42.md` was updated to match this verdict (reqs 2/3/5 not accepted; Push incomplete). Review screenshots under `artifacts/task-42-review/`. Product source remediations for R1–R4 are deferred to a follow-up task.
