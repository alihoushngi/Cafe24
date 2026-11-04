# Task 37 — Grouped infinite customer menu and publication

User request: replace customer menu pagination with infinite scrolling; show category heading, all its products, then the next category and products. Publish after verification.

Read task/README.md and task/results/36.md. Preserve current Persian/light/pale-orange design, category directory, category filtering, cart, table/session and order behavior. Use existing public APIs; no schema or business-data changes. Respect category sort order and hierarchy, finish each category before starting the next, deduplicate multi-category items. Search/category changes must discard stale results; append failures retain previous items and allow retry without skipping a page. Provide accessible loading/end states and manual continuation fallback without numbered pages.

Run a small executable check for category/page sequencing, ownership, search, filtering, empty/end and retry. Run frontend lint/typecheck/build and existing route/locale/cart checks. Verify actual scrolling/search/category behavior in the browser and mobile overflow. Package and update the existing production theme, never rerun installer or import data. Verify production and save screenshots outside Git. Record results/limits, update current status, commit task files locally; no push.
