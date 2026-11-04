# Task 39 — Refine Cafe24 Mobile Interfaces and Separate Android Apps

PROJECT: `/Users/ali/Desktop/Projects/24Caffee`
PRODUCTION: https://menucafe24.ir/
BASELINE: theme/plugin 1.4.0; Task 38 complete (`task/results/38.md`).

## Objective

Implement UI refinements across website, installed PWAs, and Android applications.
Create two separate Android applications:

1. Customer: «کافه ۲۴»
2. Management: «مدیریت کافه ۲۴»

Preserve iPhone PWA install flow. Apply shared UI improvements to that PWA.
Local implementation and verification only — releasing agent handles versions, packages, deploy.

## Do not

Deploy/production changes; push; bump versions; replace signing keys; commit credentials, `.env`, signing material, dumps, APKs, bundles, SDKs, runtime files; report untested work as passed.

## Repository workflow

1. Read AGENTS.md, task/README.md, task/results/38.md.
2. Preserve unrelated Git changes.
3. Prefer codebase-memory-mcp; index if needed; else document fallback.
4. Read sources before edit.
5. Save this prompt as `task/prompts/39-mobile-ui-refinements.md`.
6. Write `task/results/39.md`.
7. Run checks; review diff; stage task-related files; local commit `task 39: refine mobile interfaces and separate Android apps`; report hash.

## Requirements A–G

See original Task 39 brief in the agent chat for full A (staff/admin), B (customer menu), C (two Android apps), D (parity), E (Task 38 regression), F (verification), and G (report sections).

### Acceptance criteria (Gherkin summary)

```gherkin
Feature: Mobile UI refinements and dual Android apps
  Scenario: Staff header compact
    Given a staff or admin shell
    When the page loads
    Then the large branding header is absent
    And compact context labels remain where needed
  Scenario: Sections sheet owns install and account
    Given the بخش‌ها sheet is open
    Then install and account-edit actions appear as full-width icon rows
    And logout remains available
    And Android install targets the management APK
  Scenario: Compact active-order actions
    Given an active order card
    When delete or cancel is tapped
    Then a confirmation bottom sheet opens (no window.confirm)
    And accept/next and تسویه شده sit side by side with icons
    And جزئیات is full-width with an eye icon and opens a details sheet
  Scenario: Customer compact chrome and animated dock
    Given the customer menu
    Then the header is one compact space-between row
    And inactive dock items are icon-only while the active item expands with a label
    And prefers-reduced-motion disables the expansion animation
  Scenario: Dual Android identities
    Given both APKs installed
    Then packages and display names differ
    And customer launches the menu while management launches staff/admin
    And ir.menucafe24.app retains the existing customer upgrade path
```

### Android identity decision

Existing published package `ir.menucafe24.app` (label «کافه ۲۴», signing key outside repo) retains the **customer** role and upgrade path; launch URL corrected to customer menu `/`. New package `ir.menucafe24.manage` is **management** («مدیریت کافه ۲۴»), launch `/staff/`.
