# WhatsApp CRM

A multi-tenant CRM for sending WhatsApp messages and files to clients, built on Meta's official **WhatsApp Cloud API**. Each business that buys it gets its own workspace and connects its own WhatsApp number through Meta's Embedded Signup; Meta bills each business directly for messages.

Stack: Laravel 13, PHP 8.3+, MySQL/MariaDB, Blade (no JS build step), database queue.

## What v1 does

| Screen | |
|---|---|
| Inbox | All conversations, unread, "mine", and whether the 24h window is open |
| Clients | Search/filter by status and tag, add, CSV import/export, custom fields per workspace |
| Client page | Details, consent, WhatsApp-style chat (auto-refreshes), send text, file, or template; Files tab |
| Templates | Create and submit to Meta (incl. document/image/video headers), sync from Meta, live review status |
| Bulk send | Template to a filtered list, map placeholders to client fields, preview, send now or schedule, per-recipient results, retry failed |
| Settings | Connect WhatsApp (Embedded Signup), statuses, custom fields, opt-out keywords, cold-send cap, team |
| Workspaces (seller only) | Every business, connection, quality, volume, plan limits, suspend |

### WhatsApp rules enforced in code (`app/Services/Messaging/SendGuard.php`)
- Free-form text and files only within 24h of the client's last message; after that, approved templates only.
- Opted-out clients get nothing. Replying STOP (configurable) opts out; START opts back in.
- Templates to clients without recorded opt-in need an explicit "I accept the risk" confirmation, and bulk cold sends are capped per day per workspace.
- Bulk sends respect the number's Meta messaging tier (250 / 1K / 2K / 10K / 100K per 24h); extra recipients wait and go out automatically.
- If Meta flags the number's quality, running bulk sends pause.
- Incoming files are copied to our storage immediately (Meta's media links expire).

## Setup

```bash
composer install
cp .env.example .env && php artisan key:generate
# set DB_* and META_* / WHATSAPP_* in .env
php artisan migrate
php artisan crm:super-admin you@example.com "Your Name"   # seller account
```

Run these permanently on the server (Supervisor/systemd):

```bash
php artisan queue:work --tries=5      # sends messages, processes webhooks, downloads media
php artisan schedule:work             # or cron: * * * * * php artisan schedule:run
```

Then log in, open **Workspaces**, add a business and its admin. The business admin connects WhatsApp under **Settings**.

### Meta configuration
1. In your Meta app (WhatsApp use case), set the webhook URL to `https://YOUR-DOMAIN/webhooks/whatsapp` with the verify token from `WHATSAPP_WEBHOOK_VERIFY_TOKEN`, and subscribe to `messages`, `message_template_status_update`, `phone_number_quality_update`.
2. Create an Embedded Signup configuration (Facebook Login for Business) and put its ID in `META_EMBEDDED_SIGNUP_CONFIG_ID`. Add your domain to the app's allowed domains.
3. `META_APP_SECRET` is used to verify webhook signatures; requests without a valid `X-Hub-Signature-256` are rejected.

The privacy page at `/privacy` is a placeholder; replace it before App Review.

## Tests

```bash
php artisan test
```

Covers webhook signature and routing, inbound messages/files, STOP/START, status ordering, template review updates, quality pause, the 24h and opt-in rules, file size limits, bulk-send audience/tier/cold caps/scheduling, CSV import, tenant isolation, and that every screen renders. All Meta calls are faked; nothing has been run against the live API yet. Tests pass on SQLite and MariaDB.
