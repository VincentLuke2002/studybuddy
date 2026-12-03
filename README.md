<p align="center">
  <img src="docs/images/readme-banner.svg" alt="StudyBuddy — Find your study crew. Connect. Plan. Focus. Learn together." width="100%">
</p>

<h1 align="center">StudyBuddy</h1>

<p align="center"><strong>Find your study crew. Plan a session. Learn together.</strong></p>

<p align="center">
  <a href="#getting-started">Get started</a> &nbsp;·&nbsp;
  <a href="#screenshots">Screenshots</a> &nbsp;·&nbsp;
  <a href="#technology">Tech stack</a> &nbsp;·&nbsp;
  <a href="#deployment">Deployment</a>
</p>

---

StudyBuddy helps students discover classmates, organize study sessions, and stay connected through consent-based messaging. It brings buddy discovery, group collaboration, planning, and focus tools into a responsive web application.

## Screenshots

Actual screenshots of the locally running application. Public pages are shown to keep account details and conversations private.

### Desktop · Find your study crew

![StudyBuddy landing page on desktop, showing the notebook-paper theme, lime accents, and study session cards](docs/images/landing-desktop.png)

<table>
  <tr>
    <th width="72%">Account registration</th>
    <th width="28%">Mobile experience</th>
  </tr>
  <tr>
    <td valign="top"><img src="docs/images/registration-desktop.png" alt="StudyBuddy account registration on desktop" width="100%"></td>
    <td valign="top"><img src="docs/images/landing-mobile.png" alt="StudyBuddy landing page at a 390-pixel mobile viewport" width="100%"></td>
  </tr>
</table>

## Features

| Area | What students can do |
| --- | --- |
| Discovery | Find students by school, course, location, and availability; search people and view profiles. |
| Connections | Send, accept, or decline Study Buddy requests. Accepted connections unlock direct messaging, subject to privacy settings. |
| Sessions | Host open or approval-only sessions, invite classmates, manage participants, and see buddies already in a session. |
| Messaging | Chat directly or in groups with replies, edits, deletion, reactions, pins, mentions, search, and private attachments. |
| Conversation status | See typing, presence, unread counts, and read receipts, with privacy controls. |
| Planning and focus | Organize tasks and deadlines, view the study calendar, and track focus sessions and streaks. |
| Profiles and settings | Manage school/course details, availability, profile visibility, messaging preferences, and account security. |
| Navigation | Move between pages with partial navigation, grouped menus, and a mobile drawer. |

New installations start empty. **No demo accounts, real user records, private uploads, or database backups are included.**

## Technology

<p>
  <img src="https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&amp;logo=php&amp;logoColor=white" alt="PHP 8.3">
  <img src="https://img.shields.io/badge/MariaDB-11.4-003545?style=for-the-badge&amp;logo=mariadb&amp;logoColor=white" alt="MariaDB 11.4">
  <img src="https://img.shields.io/badge/Apache-D22128?style=for-the-badge&amp;logo=apache&amp;logoColor=white" alt="Apache">
  <img src="https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&amp;logo=javascript&amp;logoColor=black" alt="JavaScript">
  <img src="https://img.shields.io/badge/HTML5-E34F26?style=for-the-badge&amp;logo=html5&amp;logoColor=white" alt="HTML5">
  <img src="https://img.shields.io/badge/CSS-663399?style=for-the-badge&amp;logo=css&amp;logoColor=white" alt="CSS">
  <img src="https://img.shields.io/badge/Tailwind_CSS-3.4-06B6D4?style=for-the-badge&amp;logo=tailwindcss&amp;logoColor=white" alt="Tailwind CSS 3.4">
  <img src="https://img.shields.io/badge/Docker-2496ED?style=for-the-badge&amp;logo=docker&amp;logoColor=white" alt="Docker">
  <img src="https://img.shields.io/badge/Node.js-22+-5FA04E?style=for-the-badge&amp;logo=nodedotjs&amp;logoColor=white" alt="Node.js 22 or newer, for development tooling">
</p>

- **Server:** PHP 8.3, Apache, PDO MySQL
- **Database:** MariaDB 11.4
- **Interface:** server-rendered PHP, vanilla JavaScript, Tailwind CSS 3.4, custom CSS
- **Local services:** Docker Compose and Mailpit
- **Development checks:** PHP regression scripts and Playwright

Node.js builds CSS and runs browser checks. The application does not require a Node.js server.

## Getting started

Install Docker Desktop with Docker Compose, then clone the repository:

```sh
git clone https://github.com/VincentLuke2002/studybuddy.git
cd studybuddy
```

Create local configuration:

```powershell
# Windows PowerShell
Copy-Item .env.example .env
```

```sh
# macOS / Linux
cp .env.example .env
```

Replace `DB_PASS` and `DB_ROOT_PASS` with different, long passwords **before the first start**:

```sh
docker compose up -d --build
docker compose ps
```

| Service | Local address |
| --- | --- |
| StudyBuddy | <http://localhost:8080> |
| Mailpit development inbox | <http://localhost:8025> |
| Application health | <http://localhost:8080/health.php> |

Register an account and open its verification email in Mailpit. Mailpit captures local email; it does not deliver to real inboxes. Tables are initialized automatically on the first database connection.

### Everyday commands

```sh
docker compose logs -f app       # View application logs
docker compose up -d --build     # Rebuild after source changes
docker compose stop             # Stop services; preserve data
docker compose start            # Start existing containers
docker compose down             # Remove containers; named volumes remain
```

The Docker image contains a copy of the source and disables PHP timestamp checks. Rebuild after editing PHP, JavaScript, or CSS. Avoid `docker compose down -v` unless you intend to delete the database and persistent files.

Changing passwords in `.env` does not update credentials in an already initialized database volume. Rotate those credentials in MariaDB as well.

## Configuration

Configuration comes from environment variables. Templates are provided for local Docker, production Docker, and experimental container hosting.

| Variable | Purpose |
| --- | --- |
| `APP_URL` | Canonical URL used in application and email links. |
| `APP_TIMEZONE` | Application timezone; local default is `Asia/Manila`. |
| `DB_NAME`, `DB_USER`, `DB_PASS` | Application database credentials. |
| `DB_ROOT_PASS` | MariaDB initialization password for Compose. |
| `MAIL_FROM` | Sender address; production also requires SMTP configuration. |
| `APP_ENV`, `APP_DEBUG` | Environment and error visibility, supplied by deployment configuration. |
| `TRUST_PROXY` | Trust forwarded HTTPS headers only behind a trusted reverse proxy. |
| `SESSION_DRIVER`, `FILE_STORAGE_DRIVER` | Filesystem defaults; database-backed options support stateless containers. |

Local Compose supplies the database and Mailpit hostnames. See [.env.production.example](.env.production.example) for production SMTP, proxy, and port variables. Never commit populated environment files or credentials.

## Project structure

```text
studybuddy/
├── assets/
│   ├── css/                 # Custom styles and Tailwind source/output
│   └── js/                  # Navigation and messaging clients
├── includes/                # Authentication, models, storage, shared UI
├── tests/                   # Browser and PHP regression checks
├── uploads/                 # Empty upload directories; runtime files ignored
├── *.php                    # Pages and API endpoints
├── Dockerfile               # CSS build and PHP/Apache image
├── docker-compose.yml       # Local app, MariaDB, and Mailpit
├── compose.production.yml   # Production app and database
└── .env*.example            # Configuration templates without secrets
```

The app is a PHP monolith. Pages render on the server; JavaScript enhances navigation and polls API endpoints. Models use PDO, while `includes/db.php` creates and updates the schema. Deploy page changes and their matching assets together.

## Development

Install Node.js 22 or newer for local CSS builds and browser checks:

```sh
npm ci
npm run build:css
```

Docker builds CSS automatically using the committed lockfile. The generated stylesheet is retained for environments that serve source directly.

## Testing

See [tests/README.md](tests/README.md) for prerequisites, commands, and coverage.

```sh
npm ci
npx playwright install chromium
npm run test:security
npm run test:messaging
```

Use a disposable local database with verified test accounts and accepted buddy connections. Fixtures temporarily create authenticated sessions, messages, and groups, then clean up their own records. Do not run integration checks against production.

## Deployment

### Docker on a server

1. Provision a Docker-capable server and point a domain at it.
2. Copy `.env.production.example` to `.env` and replace all placeholders, including independent database passwords and real SMTP credentials.
3. Set `APP_URL` to the final HTTPS URL.
4. Start the production services:

   ```sh
   docker compose -f compose.production.yml up -d --build
   ```

5. Put an HTTPS reverse proxy in front of `127.0.0.1:8080` (or `APP_PORT`). Forward the original host and HTTPS scheme. Enable `TRUST_PROXY` only behind that trusted proxy.
6. Verify `/health.php`, registration, real email delivery, messaging, and private downloads on the deployed host.

Production Compose binds the app to localhost, keeps MariaDB off public host ports, and excludes Mailpit. Back up the database and avatar/message upload volumes, and test restoration before relying on the deployment.

### Other hosting configurations

`Dockerfile.vercel`, `Caddyfile.vercel`, `vercel.json`, and `.env.vercel.example` are retained as **experimental configuration**, not a verified deployment path. They require compatible container hosting, an external MySQL-compatible database, and SMTP. Validate current provider support and account limits before using them. GitHub Pages cannot run this PHP/MariaDB app.

Publishing this repository to GitHub shares the source code; a live website still needs an application host and database.

## Security and operations

- Password hashing uses Argon2id when available. Email verification, single-use reset tokens, and login throttling protect account access.
- Session IDs rotate on login, sessions expire, and password changes invalidate previous authenticated sessions.
- State-changing requests use CSRF protection. Queries use prepared statements; private conversation/file access is checked on the server.
- Uploads have size/type restrictions. Preserve Apache or Caddy access rules to protect application internals and private attachments.
- Messaging uses polling rather than WebSockets. Measure load on the actual host before making concurrency commitments.
- Messages allow 2,000 characters, uploads 4 MB, and sends 30 per minute per account. History loads in pages of 100 messages.
- Text drafts remain in the current browser tab, scoped to account and conversation. Files must be reselected after reload. Retry deduplication covers the same pending send while the page remains open.
- Schema changes run during database initialization. Back up before upgrades and allow the database user to apply these changes.

Local regression checks do not guarantee production security or capacity. Keep dependencies patched and validate the deployment before inviting users.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Port 8080 or 8025 is occupied | Stop the conflicting process or adjust local Compose ports and `APP_URL`. |
| Database connection fails | Inspect `docker compose ps` and `docker compose logs db`; compare credentials with the initialized volume. |
| Verification link is invalid or expired | Request a fresh email and open its newest link; confirm `APP_URL`. |
| Source edits do not appear | Rebuild with `docker compose up -d --build`. |
| Checks report missing accounts | Create the test accounts and connections described in `tests/README.md`. |

## Contributing

Preserve the existing visual identity and coding conventions. Keep changes focused, include relevant checks, and explain setup or schema changes in the pull request. Never include account data, private uploads, credentials, or backups in an issue or commit.
