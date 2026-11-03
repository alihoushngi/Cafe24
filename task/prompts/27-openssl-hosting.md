# Task 27 — remove mandatory sodium extension

User request: install Cafe24 on shared hosting without installing sodium.
Use the already-required OpenSSL extension for authenticated table-token encryption.
Preserve random opaque tokens, hashes, QR URLs, key version and access controls.
Keep legacy secretbox reads when sodium exists; return an actionable error otherwise.
Remove sodium from fresh-installer requirements and update current deployment docs.
Leave a runnable crypto check, test actual PHP without sodium, rebuild all packages,
verify a disposable fresh install and QR/session flow without sodium, then commit locally.
Never publish secrets, regenerate existing keys or push.
