# Regression checks

Use only a disposable local Docker Compose deployment at `http://localhost:8080`. These tools can create authenticated sessions and temporarily modify conversation state. They are excluded from Docker build contexts.

## Prerequisites

- Running Docker services and Node.js 22+ with `npm ci` completed.
- Three verified test accounts, with at least one accepted Study Buddy pair.
- For `message-permissions.php`, one account needs two accepted buddies.
- No simultaneous activity on these test accounts.

Register and verify accounts using Mailpit. Demo accounts are not seeded. Keep credentials in environment variables.

## HTTP security

```sh
npm run test:security
```

Checks private attachment permissions for the sender, recipient, unrelated user, and guest, plus unauthenticated API behavior. Fixtures clean up their records in a `finally` block.

## Messaging

```sh
npx playwright install chromium
npm run test:messaging
```

Checks direct/group sends, lost-response retry deduplication, pagination, read receipts, edit/delete permissions, reactions, pins, attachments, drafts, expired sessions, and desktop/mobile layout. Screenshots in ignored `test-results/` can contain test account details. Normal completion and handled failures clean up fixtures; interruptions or container crashes may require manual cleanup.

## Navigation

Provide a verified account and an accepted buddy ID. PowerShell example:

```powershell
$env:STUDYBUDDY_TEST_EMAIL = 'your-test-account@example.com'
$env:STUDYBUDDY_TEST_PASSWORD = 'your-local-test-password'
$env:STUDYBUDDY_TEST_BUDDY_ID = '2'
npm run test:navigation
```

Replace these values with your test data. Checks cover routes, active states, mobile menus, overflow, and partial navigation at multiple viewport widths. Reports stay local.

## PHP model and session checks

```sh
docker compose cp tests/security-checks.php app:/tmp/security-checks.php
docker compose exec -T app php /tmp/security-checks.php helpers
docker compose exec -T app php /tmp/security-checks.php rate
docker compose exec -T app php /tmp/security-checks.php session
docker compose exec -T app php /tmp/security-checks.php idle
docker compose exec -T app php /tmp/security-checks.php absolute
docker compose exec -T app php /tmp/security-checks.php token

docker compose cp tests/message-permissions.php app:/tmp/message-permissions.php
docker compose exec -T app php /tmp/message-permissions.php

docker compose cp tests/messaging-rate.php app:/tmp/messaging-rate.php
docker compose exec -T app php /tmp/messaging-rate.php
```

Model checks use transactions where applicable. A `SKIP` means required relationships are missing; it is not a passed assertion. These checks are not a substitute for load testing or a production security review.
