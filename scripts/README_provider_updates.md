Processor for provider_update events

This script processes provider_update events enqueued in the existing `webhook_events` table and POSTs the payload to each user's `provider_update_url`.

Files
- `scripts/process_provider_updates.php` — CLI worker. Use `php scripts/process_provider_updates.php` to run manually.

How it works
- Reads up to 50 events with `event_type = 'provider_update'` ordered by `created_at`.
- Looks up `users.provider_update_url` for each event; if missing the event is removed and logged.
- Posts JSON payload (sender_id, api_key, amount, sms_quantity, reference) to the configured URL.
- On success the event row is deleted. On failure the script increments `_attempts` inside the JSON payload and retries up to 3 times. After 3 attempts the row is deleted and logged.

Running manually

PowerShell / Command Prompt (Windows):

```powershell
cd C:\wamp64\www\sms-gateway
php scripts\process_provider_updates.php
```

Linux / macOS:

```bash
cd /path/to/sms-gateway
php scripts/process_provider_updates.php
```

Scheduling

- Windows Task Scheduler: create a task that invokes `php` with `C:\wamp64\www\sms-gateway\scripts\process_provider_updates.php` on a schedule (e.g., every 1-2 minutes).
- Cron (Linux): add an entry like `*/2 * * * * /usr/bin/php /path/to/sms-gateway/scripts/process_provider_updates.php >/dev/null 2>&1` to run every 2 minutes.

Notes
- Make sure PHP CLI used by the scheduler is the same PHP installation that has access to your PDO extension and can read the `config/database.php` connection.
- The worker logs progress to `logs/gateway.log` via `gateway_log()`.
