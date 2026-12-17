# TTMed — Medical Practice Management System

TTMed is a multi-tenant SaaS platform for private medical centres in Trinidad and Tobago. A centre subscribes, gets its own subdomain and its own database, and runs its whole day in one place: registration and the queue, nursing triage, the doctor's consultation, prescriptions and documents, billing and cash, laboratory and imaging, inventory and purchasing, and reporting. A new centre can bring its patients, patient history, inventory and price list over from its previous system with the spreadsheet importer.

Each medical centre is completely isolated from every other one. Every request, query, file and background job runs inside the correct centre's context, and platform administrators do not get automatic access to patient records.

For what the system does, module by module, see [FEATURES.md](FEATURES.md). For what changed and when, see [CHANGELOG.md](CHANGELOG.md).

## Technology stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13 on PHP 8.3 |
| Frontend | Livewire 4 with Alpine.js, Tailwind CSS 4, built with Vite |
| Template editor | GrapesJS (visual editor for prescriptions, certificates, purchase orders and other printed documents) |
| Database | MySQL 8, one database per medical centre plus a central platform database. SQLite is used for local demos and tests. |
| Cache and queues | Redis 7, Laravel Horizon |
| Real-time | Laravel Reverb (WebSockets) |
| PDF | DomPDF, rendered from editable templates |
| Spreadsheets | OpenSpout (reads and writes .xlsx for Data Import) |
| Charts | Chart.js (self-hosted), used for growth charts and reports |
| AI | Anthropic Claude (AI scribe, optional), local Whisper for transcription (optional) |
| Error tracking | Sentry |
| Hosting | Nginx and PHP-FPM on a HestiaCP-managed VPS, no Docker |

## How the system is laid out

The bare domain `ttmed.app` serves the marketing website. The platform admin portal runs on its own subdomain. Each medical centre runs on its own subdomain (for example `shiva.ttmed.app`), and the subdomain decides which centre's database is connected before anything else happens, including login.

Medical files (patient documents, imaging, photos, lab attachments) live in private storage under `storage/tenants/{centre}/` and are only ever served through authenticated, permission-checked routes. That folder is excluded from git and must never be committed.

## Local development

```bash
cp .env.example .env
composer install
npm install
php artisan key:generate
php artisan demo:setup
npm run build
php artisan serve
```

`demo:setup` creates a local SQLite demo centre with sample data. Locally you can sign in through `/dev/tenant/demo` with the username `rsharma` and the password `Demo1234!`. Compiled assets in `public/build` are committed, so run `npm run build` and commit the result whenever views or CSS change.

Run the test suite with:

```bash
php artisan test --testsuite=Feature
```

## Deploying

Production updates go through one script, which pulls the code, installs dependencies, clears caches, migrates the platform database and every centre's database, re-caches and restarts PHP-FPM:

```bash
bash /home/coolfiger/web/ttmed.app/public_html/deploy/pull.sh
```

The full server setup is in [DEPLOYMENT.md](DEPLOYMENT.md).

## Console commands

Run these on the server as the site user, from the app folder (for example `sudo -u coolfiger php /home/coolfiger/web/ttmed.app/public_html/artisan …`).

| Command | What it does |
|---|---|
| `tenants:list` | Lists all medical centres |
| `tenants:migrate` | Runs pending database migrations for every centre (or one with `--tenant=code`) |
| `tenants:health` | Checks every centre's database is reachable and fully migrated |
| `tenants:backup` | Runs scheduled backups that are due |
| `tenant:seed-demo {code}` | Wipes and reloads the full demo data set for a demo centre |
| `tenant:demo-extras {code}` | Adds demo data for the newer features without wiping anything (runs once per centre) |
| `tenant:seed-templates {code}` | Loads the default document templates |
| `tenant:seed {code} {class}` | Runs any seeder against one centre |
| `tenant:generate-demo-pdfs {code}` | Creates placeholder lab and imaging PDFs for demo data |
| `integrations:sync-records` | Pulls records from connected EMR/EHR systems into staging |
| `integrations:purge` | Clears expired AI scribe audio, transcripts and staged imports |
| `demo:setup` | Builds the local SQLite demo environment (development only) |

## Documentation

| Document | Contents |
|---|---|
| [FEATURES.md](FEATURES.md) | Every module and what it does |
| [CHANGELOG.md](CHANGELOG.md) | Dated history of what was built and fixed |
| [ARCHITECTURE.md](ARCHITECTURE.md) | System architecture and component design |
| [DATABASE.md](DATABASE.md) | Database design and entity relationships |
| [SECURITY.md](SECURITY.md) | Security architecture and controls |
| [DEPLOYMENT.md](DEPLOYMENT.md) | Server setup and the deploy routine |
| [IMPLEMENTATION_ROADMAP.md](IMPLEMENTATION_ROADMAP.md) | The original 12-phase plan |
| [IMPLEMENTATION_PROGRESS.md](IMPLEMENTATION_PROGRESS.md) | Build status by phase |

## Jurisdiction

Built for Trinidad and Tobago. The default currency is TTD and the default timezone is America/Port_of_Spain. ID formats (national ID, driver's permit, passport) follow T&T conventions and can be adjusted per centre. A legal review against the Data Protection Act and the relevant medical professional regulations must be completed before commercial deployment.
