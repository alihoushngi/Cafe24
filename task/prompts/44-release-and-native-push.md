# Task 44 — Release reviewed fixes and implement management Android FCM

User explicitly authorizes implementation, local commit, hosting deployment and new APKs. This overrides earlier Task43 local-only restrictions. No Git push authorized.

Prerequisites: task/results/41.md, 42.md, 42-review.md, 43.md; existing production1.4.2. Preserve unrelated WIP and business data. Back up before overwriting; retain signing identities and previous assets. Release coherent1.4.3 theme/core/customer/manage versions.

Use the supplied Firebase management config and Service Account privately outside Git/public_html. Add Firebase Messaging SDK to management only, native permission/token lifecycle, authenticated account-scoped token registration, server HTTPv1 delivery through durable outbox, high-priority audible notification channel, logout/capability revocation and transient retries. Preserve browser/PWA Web Push. Validate actual source and signed APKs; distinguish provider auth/build/mock proof from physical locked-device notification delivery. Do not claim device success without evidence.

Run relevant local regressions, verify live versions/assets/downloads, record checks and limits in task/results/44.md, create one task44 local commit. Never commit SDKs, credentials, generated bundles/APKs or unrelated screenshots.
