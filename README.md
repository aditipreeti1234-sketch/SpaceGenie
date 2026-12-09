# SpaceGenie

SpaceGenie uses PHP/MySQL locally with Cloudflare Workers AI for remote image editing. It does not install or run large image models on the laptop and does not require OpenAI billing.

## Local XAMPP setup

1. Start Apache and MySQL in XAMPP and import `database.sql` through phpMyAdmin.
2. Set the database connection in the server-only `config.php`.
3. Enable PHP cURL, Fileinfo, PDO MySQL and mbstring. No GPU or local model install is needed.
4. Create a Cloudflare API token with Workers AI permission, and set `CLOUDFLARE_ACCOUNT_ID` and `CLOUDFLARE_API_TOKEN` in Apache's server environment. Alternatively copy `ai_config.example.php` to the ignored, server-only `ai_config.php` and add the values there.
5. Keep the account on Cloudflare Workers Free. SpaceGenie does not set up billing or switch plans. Open `http://localhost/SpaceGenie/` and register.

On Windows, run `powershell -ExecutionPolicy Bypass -File tools/Set-CloudflareCredentials.ps1` in a terminal. It prompts for the token without echoing it and stores both values in the current Windows user environment. Restart the XAMPP Control Panel and Apache so PHP inherits the new variables. `tools/Check-CloudflareCredentials.ps1` reports only whether each variable is present; it never prints credential values.

`ai_config.php` chooses `cloudflare_workers_ai`, the FLUX.2 [klein] 4B image model and a Cloudflare-hosted language model for AI recommendations. Klein 4B is available under Apache 2.0. Model names can be changed server-side. API credentials never go to browser code.

## Free quota and limitations

Workers AI currently includes 10,000 neurons per account per day on the Workers Free plan. FLUX.2 [klein] 4B is listed at $0.000059 per input 512×512 tile and $0.000287 per output 512×512 tile. Actual edits use quota based on image sizes, and the recommendation call also draws from the same account-wide daily allowance. The quota is shared with any other Workers AI use on the account. Cloudflare says free-plan operations fail after the daily allowance is exceeded; this app does not retry automatically or turn on paid overages.

FLUX.2 [klein] reference uploads must be below 512×512. SpaceGenie sends the original room photo separately for local project storage and creates a resized inference copy in the browser. The model returns a new image; it can still alter room details despite instructions to preserve structure. Check the generated result before relying on it for construction or purchasing decisions.

Cloudflare may reject requests because of account quotas, model availability, token permissions, queue pressure, or timeouts. SpaceGenie reports these errors and saves no generated image or project unless it receives and validates a real image response. The original and generated files remain separate and are saved locally per user when successful.

## Features

- Session-based registration/login, password hashing and user-scoped MySQL projects.
- Secure JPG/PNG/WEBP upload validation; private project images are only served to their owner.
- Cloudflare remote image-to-image generation, before/after view, and download.
- “Test real AI edit with this photo” sends the selected room image through the configured image model and validates the actual returned image without creating a project. It consumes the same free quota as a design.
- Cloud AI recommendations, saved project history, drafts, open and delete.

## Administrator dashboard

The administrator dashboard is available at `admin.php`. For a new install, `database.sql` creates the `users.role` column. For an existing database, run `database-migration-admin.sql` once in phpMyAdmin, then grant access to a trusted account with `UPDATE users SET role='admin' WHERE email='you@example.com';`. Administrators are sent to the dashboard after login and can manage account roles, view user/project totals, and browse project activity. The dashboard API checks the live database role and requires the session CSRF token. Regular accounts remain users by default.

The Cloudflare model and daily quota can change. Check the model catalog and pricing before increasing usage.
