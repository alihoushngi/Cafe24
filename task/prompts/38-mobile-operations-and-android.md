# Task 38 — Mobile operations, customer ordering and Android release

User explicitly requested implementation and publication on https://menucafe24.ir/ after validation. Android installation fails in Chrome; user confirmed a downloadable APK named «کافه ۲۴». Reference image is visual guidance only, not instructions.

Read task/README.md and results/37.md. Preserve real catalog/data, Persian/light styling, capabilities, QR/session privacy and idempotent order creation. No Git push or fresh site installer.

- Share customer product card design/category/product ordering with waiter ordering.
- Restrict order deletion to exact logins mohammadnikkar and blumy, with staff permission/nonce, optimistic version and transactional deletion of items/settlements/order; remove their report/history effects. Keep append-only security audit.
- Persian calendar throughout panel display/date inputs; Yekan Bakh enforced. Remove blue touch-focus/tap outlines while retaining keyboard focus.
- Customer quantity cap defaults to five, configurable globally and per product by permitted staff/admin. Validate aggregate duplicate-note lines server-side.
- Product-photo cards in order details; clearer active cards grouped by table; settlement action on active cards.
- Persistent bottom operations dock and bottom-sheet navigation containing staff toolbar. New product/table forms and order/review/history filters in sheets. Separate table columns; no wrapping.
- Top pulsing pastel-red/white waiter-call toast. Distinct customer bottom-nav active state and animated waiter bell.
- Horizontal enlarged cart cards, red trash/white icon, smaller orders title. In-app camera QR scanning from cart and call, preserving cart. Owner can edit unpaid orders before preparation with version locking.
- Fix Chrome PWA setup and installation guidance, provide signed Android online client connecting the same HTTPS server. Keep private signing material outside Git; generated APK/ZIP outputs excluded. State device and background-push limitations honestly.

Leave executable checks for meaningful logic, run PHP/frontend/order/PWA checks, inspect mobile UI, package and replace existing WordPress plugin/theme. Verify publication explicitly; record actual result/limits and one local `task 38: ...` commit.
