# Cafe24 Remediation Audit

Date: 2026-11-03 (Asia/Tehran).  
Tested code tip before this audit commit packaging: `f5b8d0a` (includes F01–F09).  
Environment: Docker `wordpress:6.7-php8.2-apache` + MariaDB 11.4 on `localhost:8080`; Node for frontend build only (not required on host for install).  
Historical reports preserved: [`FINAL-AUDIT.md`](FINAL-AUDIT.md) (superseded for readiness), [`INDEPENDENT-REVIEW.md`](INDEPENDENT-REVIEW.md), [`remediation/results/`](remediation/results/).

## Overall status: Partial — local remediation progress; not production-ready

Runnable remediation gate passes. Clean ZIP install on a separate non-`wp_` prefix volume, full logged-in staff/admin visual matrix, real VAPID device Push, and multi-process races remain open.

## R01–R15 status

| ID | Finding | Status | Evidence |
|---|---|---|---|
| R01 | Guest retry duplicate orders | **Fixed** | Intent persistence + by-key recovery (F01); `check-orders` idempotency |
| R02 | Staff missing items/notes | **Fixed** | Staff detail/timeline (F03); feed + order DTO |
| R03 | Admin create product validation | **Fixed** | CatalogPanel categories/primary (F04); `check-catalog` |
| R04 | Catalog CRUD / media missing | **Fixed** | CatalogPanel + `wp.media` (F04) |
| R05 | Dashboard 400 without from/to | **Fixed** | ReportsPanel Tehran day range (F06); summary no longer 400 |
| R06 | No real Web Push transport | **Partial** | minishlink/web-push + outbox/worker/SSRF (F07); stub checks Pass; live VAPID/device **untested** |
| R07 | Feed race cursor-after-orders | **Partial** | Cursor-first feed (F02); multi-process race **not re-proven** |
| R08 | PWA scope on assets | **Partial** | REST SW/manifest + `Service-Worker-Allowed` (F08); browser SW install matrix **partial** |
| R09 | Cart add replaces qty | **Fixed** | `addLine` merge (F01) |
| R10 | Price conflict no cart repair | **Fixed** | Price review flow (F01) |
| R11 | QR print noopener handle | **Partial** | about:blank sync open + escape (F05); phone decode **untested** |
| R12 | Report product metrics wrong | **Fixed** | Served-only popular, least zeros, CSV export (F06); `check-reports` |
| R13 | History/detail incomplete | **Partial** | Guest/staff/admin improved (F01/F03/F05); full login E2E matrix incomplete |
| R14 | Settle/rotate UI incomplete | **Partial** | Settle/rotate dialogs (F05); dual-admin race UI **untested** |
| R15 | Event insert not rolled back | **Fixed** | `Events::append` errors + rollback (F02); `check-events` fault injection |

## Core product mapping (post-remediation)

| Area | Gate | Result |
|---|---|---|
| Frontend type/lint/locale/build | `sh scripts/check-remediation.sh` | Pass (exit 0) |
| Schema/auth/catalog/tables/orders/ops/events | via `check-security.sh` | Pass |
| Reports math + CSV | `sh scripts/check-reports.sh` | Pass (settled 80000, least zero) |
| Push outbox stub + SSRF | `sh scripts/check-push.sh` | Pass |
| PWA routes | `sh scripts/check-pwa.sh` + HTTP 200 | Pass |
| Customer menu browser | `artifacts/remediation-f09/menu-en-light.png` | Observed EN/light menu load |

## ZIP packages

Built with `sh scripts/package-zips.sh` (includes plugin `vendor/` web-push).

| File | SHA-256 |
|---|---|
| `dist/cafe24-theme.zip` | `551181d6a229d74502fc58fb45670ee00ccc2f5cb530ee0d97bbf691357fd485` |
| `dist/cafe24-core.zip` | `71360d48650f26ade6dbf08b352dda33334a5d0f0f4dab67a7a025444b5722e7` |

Copy: `task/remediation/checksums-sha256.txt`.  
ZIP contains Yekan Bakh woff2, built assets, `vendor/autoload.php`, `vendor/minishlink/web-push`; no `.env` / `node_modules`.

## Install / upgrade / restore

| Scenario | Status |
|---|---|
| ZIP build + checksum | **Done** |
| Clean install on disposable WP + non-`wp_` prefix from ZIP only | **Not run** (dev stack remains bind-mounted source) |
| Upgrade from prior baseline ZIP | **Not run** (prior ZIP baseline not isolated this wave) |
| DB/uploads restore drill | **Not run** |

## Open blockers before production

1. Real VAPID keys + controlled test subscription + locked-phone receipt proof  
2. Disposable clean install/upgrade/restore with non-`wp_` prefix  
3. Logged-in staff/admin browser matrix (fa/en × light/dark, 320 / zoom 200%)  
4. Multi-process feed/order/settle races beyond single-process PHP checks  
5. Font/license owner confirmation for public distribution  
6. Production secrets, HTTPS, cron reliability for push worker  

## Local commits this remediation wave (no push)

F01 `a8b4d06` · F02 `2b33e2d` · F03 `f430661` · F04 `5211b47` · F05 `487ad31` · F06 `4e6cbe9` · F07 `3b0b4b1` · F08 `38ac201` · F09 `f5b8d0a` · F10 (this packaging/audit commit follows)
