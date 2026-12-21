# ReelZy – Instagram Reels & Audio Downloader

> **Download Reels. Save Your Vibes.**

ReelZy is a lightweight, modular, production-ready **Core PHP 8.2+ & MySQL 8.0+ / MariaDB 10.6+** web application for downloading public Instagram Reels (MP4) and extracting MP3 audio tracks via FFmpeg through an administrator-configured, authorized API provider.

No Laravel, React, Next.js, Node.js, or external Composer dependencies are required—making it fast and straightforward to deploy on shared hosting, cPanel, VPS, or localhost.

---

## Features

### Public Website
- **Homepage (`/`) — Instagram Reels Downloader**: URL input with Paste & Clear controls, strict validation, staged loading states, embedded MP4 preview player with thumbnail & metadata, secure MP4 download button, one-click link to MP3 extraction, How It Works, Features, FAQ accordion, and SEO prose.
- **Audio Page (`/reel-audio`) — Instagram Reel Audio Downloader**: Independent page supporting 128 / 192 / 256 / 320 kbps MP3 conversion via FFmpeg, interactive custom waveform audio player (Play/Pause, seek scrubber, keyboard arrows, mute toggle), audio metadata pills, and MP3 download button.
- **Branding & Themes**: Bespoke `RZ` gradient SVG logo (replaceable in Admin Settings), Purple / Pink / Deep Black / White palette, zero-FOUC manual Light/Dark theme switcher persisted in `localStorage`, and mobile-first responsive layout.
- **SEO Ready**: Unique titles & meta descriptions, canonical URLs, Open Graph & Twitter cards (`og-cover.jpg`), dynamic `/sitemap.xml` and `/robots.txt`, JSON-LD (`WebApplication` + `FAQPage`), semantic HTML, and clean URLs.
- **Legal Pages**: About, Privacy Policy, Terms of Service, Disclaimer, and Contact (`/about`, `/privacy-policy`, `/terms-of-service`, `/disclaimer`, `/contact`).

### Real Configurable Download Engine
- **Modular Strategy Pattern** (`app/Services/`): Swap providers in Admin Settings without editing code:
  - **RapidAPI** (any RapidAPI-hosted Instagram Reels endpoint via `X-RapidAPI-Key` + `X-RapidAPI-Host`)
  - **Meta / Instagram Graph API** (official OAuth Bearer token for Reels owned by a connected Business/Creator account)
  - **Custom Authorized JSON API** (configurable endpoint, GET/POST, auth header/prefix, extra headers, and optional dot-notation JSON field mapping)
- **Honest Dependency Handling**: If API credentials or FFmpeg are missing, clear setup/unavailable notices are shown—no fake APIs or dummy downloads.
- **Compliance**: Public Reels only. ReelZy never requests Instagram passwords or bypasses private-account controls, authentication walls, or technical restrictions.

### Admin Panel (`/rz-manage/`)
- **Secure Authentication**: Username/email login, `password_hash()` (Argon2id/Bcrypt) & `password_verify()`, `session_regenerate_id(true)`, `HttpOnly` / `SameSite=Lax` / `Secure` cookies, idle timeout, User-Agent binding, CSRF protection, and login rate limiting.
- **One-Time First-Admin Setup**: No default credentials are hardcoded anywhere. Create the first admin via `php bin/create-admin.php` or the web setup wizard at `/rz-manage/setup.php` (automatically locked forever once an admin exists).
- **Dashboard**: Live status cards (API, FFmpeg, Site Mode), total visits, today's visitors, page views, video & audio download attempts (success/failed), weekly & monthly statistics, interactive Retina Canvas charts (7D / 30D / 12M), and recent activity tables.
- **Analytics**: Date range presets (`Today`, `7D`, `30D`, `90D`) and custom date picker, daily/weekly/monthly visitors, page-wise traffic, video vs. audio breakdown, device & browser categories, and filterable download logs.
- **Advertisements**: Full CRUD with HTML/JS ad code editor, **sandboxed iframe preview** (both saved ads and unsaved drafts), global master toggle, and individual toggles for all 7 placements (`homepage_top`, `homepage_between`, `homepage_bottom`, `audio_top`, `audio_between`, `audio_bottom`, `footer`). Empty slots remain hidden.
- **Settings**: General & branding (logo/favicon uploads with MIME check & SVG sanitization, maintenance mode, contact info), SEO metadata, encrypted Download API credentials with live **Test API Connection**, FFmpeg status & storage limits + manual temp cleanup, Ad toggles, and full System Compatibility check.
- **Activity Log**: Searchable, filterable, paginated audit trail of administrator actions and sign-in events.

---

## Requirements

- **PHP**: 8.2, 8.3, or 8.4+
- **Required PHP Extensions**: `pdo`, `pdo_mysql`, `curl`, `openssl`, `mbstring`
- **Recommended PHP Extensions**: `fileinfo` (MIME verification), `gd`
- **Database**: MySQL 8.0+ or MariaDB 10.6+
- **Web Server**: Apache (with `mod_rewrite`) or Nginx (or PHP built-in server for local testing)
- **Optional (for MP3 Audio Extraction)**: `FFmpeg` (with `libmp3lame` encoder) and PHP `proc_open()` enabled

Verify your environment before installing:

```bash
php bin/check-requirements.php
```

---

## Folder Structure

```text
ReelZy/
├── app/
│   ├── Config/            # app.php, database.php (PDO)
│   ├── Controllers/       # Public, Download API, and Admin controllers
│   ├── Models/            # Admin, AdminActivity, Advertisement, DownloadLog, PageAnalytics, Setting
│   ├── Services/
│   │   ├── Contracts/     # DownloaderProviderInterface.php
│   │   ├── Providers/     # RapidApiProvider, MetaGraphProvider, GenericJsonApiProvider, ProviderFactory
│   │   ├── InstagramDownloader.php
│   │   ├── VideoDownloader.php
│   │   ├── AudioExtractor.php
│   │   ├── HttpClient.php # SSRF-hardened cURL client with DNS pinning
│   │   ├── RateLimiter.php
│   │   ├── TempFileManager.php
│   │   └── AnalyticsService.php
│   ├── Middleware/        # AdminAuthMiddleware, CsrfMiddleware, MaintenanceMiddleware
│   ├── Helpers/           # Env, Security, Crypto, UrlValidator, Logger, View, Response, Upload, SystemCheck
│   ├── Views/             # layouts/, partials/, public/, admin/
│   └── bootstrap.php
├── public/                # Web root (index.php, audio.php, api/, media.php, assets/, uploads/, .htaccess)
├── admin/                 # Separate admin panel entry points & .htaccess
├── bin/                   # CLI tools: create-admin.php, cleanup-temp.php, check-requirements.php
├── storage/               # temp/, logs/, locks/ (all blocked from web access)
├── database/              # database.sql & database-shared-hosting.sql (schema & defaults)
├── config/                # .env.example (copy to .env)
├── vendor/
├── router.php             # Router for PHP built-in localhost server
├── .htaccess              # Root Apache config for shared hosting / cPanel
└── README.md
```

---

## Installation

### 1. Create the Database & Import Schema

Create the MySQL/MariaDB database and import `database/database.sql`:

```bash
mysql -u root -p < database/database.sql
```

On **cPanel / phpMyAdmin**:
1. Open **MySQL Databases** and create `reelzy_db` (or your prefixed database name) plus a dedicated database user with `ALL PRIVILEGES` on it.
2. Open **phpMyAdmin**, select the database, click **Import**, and upload `database/database.sql`. *(If your shared host enforces a database name prefix, remove the `CREATE DATABASE` / `USE` lines at the top of `database.sql` first.)*

### 2. Configure Environment Variables

Copy `config/.env.example` to `config/.env` and generate a 64-character hex `APP_KEY`:

```bash
cp config/.env.example config/.env
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Edit `config/.env` and set the values using `KEY="value"` syntax:
- `APP_URL` — your full domain without trailing slash (e.g. `https://reelzy.yourdomain.com`)
- `APP_KEY` — the generated 64-char hex key (used for AES-256-GCM encryption of API keys and privacy-preserving visitor hashing)
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `ADMIN_PATH` *(optional, default `rz-manage`)* — custom URL slug for the Admin Panel (the old `/admin` URL returns `404`; not listed in `robots.txt`)
- `ADMIN_SETUP_TOKEN` *(optional)* — if set, protects `/rz-manage/setup.php` before your first admin is created

If your hosting File Manager hides dotfiles, enable **Show Hidden Files** before editing `config/.env`.

### 3. Set Directory Permissions

Ensure the web server user can write to `storage/` and `public/uploads/`:

```bash
chmod -R 750 storage
chmod -R 755 public/uploads
chmod 640 config/.env
```

### 4. Create the First Administrator Account

Choose either method:

**Option A — CLI (recommended on VPS / SSH):**
```bash
php bin/create-admin.php
```
Or non-interactively:
```bash
printf '%s\n' 'YourStrongPassword123!' | php bin/create-admin.php --username=admin --email=admin@example.com --password-stdin
```

**Option B — Web Setup Wizard (ideal for cPanel shared hosting without SSH):**
1. Visit `https://yourdomain.com/rz-manage/setup.php`.
2. Review the hosting compatibility checklist.
3. Enter your username, email, and a strong password (minimum 10 characters).
4. Once submitted, `/rz-manage/setup.php` is **permanently locked** and future visits redirect to `/rz-manage/login.php`.

### 5. Localhost Testing

Run PHP's built-in server from the `ReelZy/` directory (with `router.php` or `-t public`):

```bash
cd ReelZy
php -S 127.0.0.1:8080 router.php
# or:
php -S 127.0.0.1:8080 -t public
```

Open:
- Public Homepage: `http://127.0.0.1:8080/`
- Audio Downloader: `http://127.0.0.1:8080/reel-audio`
- Admin Panel: `http://127.0.0.1:8080/rz-manage/`

### TiDB Cloud SSL/TLS Connection

TiDB Cloud Starter/Essential **Public** endpoints require TLS; for Dedicated clusters, CA-based TLS verification is recommended. Use the hostname, port, database, and username shown in the TiDB **Connect** dialog (normally port `4000`), and make sure your server IP is in the TiDB access list. The TiDB username may include a cluster prefix, such as `u12345.root`.

In `config/.env`, use the TiDB values and enable TLS:

```dotenv
DB_HOST="gw-example.aws.tidbcloud.com"
DB_PORT="4000"
DB_DATABASE="app"
DB_USERNAME="u12345.root"
DB_PASSWORD="your-tidb-password"
DB_SSL="true"
DB_SSL_CA="config/ca.pem"
DB_SSL_VERIFY_SERVER_CERT="true"
```

Upload the CA certificate downloaded from TiDB as `config/ca.pem` (or use another readable path). `DB_SSL_CA` accepts an absolute path or a path relative to the ReelZy root. If it is left empty, ReelZy tries the server's standard CA bundle. Keep `DB_SSL_VERIFY_SERVER_CERT=true` for certificate verification; disabling it is only a temporary troubleshooting option and does not replace a valid CA configuration.

For TiDB Cloud Starter/Essential, the system CA bundle may be sufficient. For Dedicated clusters or certificate-verification errors, use the cluster's downloaded CA certificate. See the official TiDB documentation: [Starter/Essential TLS](https://docs.pingcap.com/tidbcloud/secure-connections-to-serverless-clusters/) and [Dedicated TLS](https://docs.pingcap.com/tidbcloud/tidb-cloud-tls-connect-to-dedicated/).

---

## Configuring the Download Engine (`yt-dlp` or API)

By default, ReelZy **bundles `yt-dlp` (v2026.12.12, trimmed to Instagram-only extractors, ~422 KB, The Unlicense) directly inside `bin/yt-dlp`** (no API key, no `pip install`, no path configuration, and no `chmod +x` or `termux-fix-shebang` required). It executes safely via `python3 bin/yt-dlp` (with PHP `proc_open()` array syntax, no shell, no cookies).

### Requirements (Zero `yt-dlp` install needed)
- **Android (Termux)**: Make sure Python 3 (and optional FFmpeg for HD DASH merge / MP3 audio) is installed once:
  ```bash
  pkg install -y python ffmpeg
  ```
- **Ubuntu / Debian / VPS**: `sudo apt install -y python3 ffmpeg`
- **macOS / Windows**: Python 3 (`brew install python ffmpeg` or `winget install Python.Python.3`)
- **Custom override (optional)**: Leave **Custom yt-dlp Binary Path** and `YTDLP_PATH` blank to use the bundled `bin/yt-dlp`. You can replace `bin/yt-dlp` anytime with the latest release (`curl -L https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp -o bin/yt-dlp`) if Instagram changes its format.

> **Note:** `yt-dlp` runs without a shell, cookies, or login (public Reels only) and requires PHP `proc_open()`. Restricted free shared hosts (such as InfinityFree) disable `proc_open()` — on those hosts, switch **Extraction Provider** to an HTTP API provider below.

### Switching or Using an HTTP API Provider
1. Sign in to `/rz-manage/login.php` and go to **Settings → Download Engine**.
2. Select your provider:
   - **yt-dlp (Direct Local CLI – No API Key)** *(default)*: Auto-detects `yt-dlp` (or enter a custom binary path).
   - **RapidAPI**: Paste the HTTPS endpoint URL, `X-RapidAPI-Host`, HTTP method (`GET` or `POST`), URL parameter name (usually `url`), and your `X-RapidAPI-Key`.
   - **Meta / Instagram Graph API**: Enter your Graph API media edge (defaults to `https://graph.instagram.com/v21.0/me/media`) and your authorized Bearer access token (retrieves Reels owned by the connected Business/Creator account).
   - **Custom Authorized JSON API**: Enter the HTTPS endpoint, method, auth header (`Authorization` or `X-API-Key`), optional prefix (`Bearer`), and any extra headers.
3. For HTTP APIs with non-standard JSON keys, expand **Advanced** and enter dot-notation paths (e.g. `data.video_url`, `data.items.0.thumbnail`).
4. If your API proxies MP4/thumbnail files from its own CDN (instead of `cdninstagram.com` / `fbcdn.net`), add its domain suffix to **Additional Trusted Media CDN Hosts** (or `ALLOWED_MEDIA_HOSTS` in `config/.env`).
5. Click **Save Download Settings**, then click **Test Connection** to verify live status.

> API keys are encrypted at rest with **AES-256-GCM** using `APP_KEY` and are never exposed in frontend JavaScript or echoed back in full to the browser.

---

## FFmpeg Setup & Shared Hosting Compatibility

ReelZy detects FFmpeg automatically on `PATH` and common system paths (`/usr/bin/ffmpeg`, `/usr/local/bin/ffmpeg`, `/opt/homebrew/bin/ffmpeg`, `/data/data/com.termux/files/usr/bin/ffmpeg`).

- **Android (Termux)**: `pkg install -y ffmpeg`
- **Ubuntu / Debian**: `sudo apt update && sudo apt install -y ffmpeg`
- **AlmaLinux / Rocky / RHEL**: `sudo dnf install -y epel-release && sudo dnf install -y ffmpeg`
- **macOS**: `brew install ffmpeg`
- **Custom path / static binary**: Set `FFMPEG_PATH=/path/to/ffmpeg` in `config/.env` or enter it in **Admin → Settings → FFmpeg & Storage**.
- **Shared hosting restrictions**: If your host disables `proc_open()` or does not include FFmpeg, ReelZy shows a generic availability notice publicly (with full technical diagnostics inside the Admin Panel only).

---

## Production Deployment

### Option A: Apache VirtualHost (Recommended — `public/` as DocumentRoot)

`public/index.php` automatically dispatches allowlisted admin routes (`/rz-manage` by default, configurable via `ADMIN_PATH` in `config/.env`; the old `/admin` URL returns `404`) to the separate `ReelZy/admin/` folder, so a separate `Alias` is optional:

```apache
<VirtualHost *:443>
    ServerName reelzy.example.com
    DocumentRoot /var/www/ReelZy/public

    <Directory /var/www/ReelZy/public>
        AllowOverride All
        Require all granted
    </Directory>

    # SSLCertificateFile /etc/letsencrypt/live/reelzy.example.com/fullchain.pem
    # SSLCertificateKeyFile /etc/letsencrypt/live/reelzy.example.com/privkey.pem
</VirtualHost>
```

### Option B: cPanel / Shared Hosting / InfinityFree (Single `public_html` or `htdocs` Root)

1. Upload the **entire contents** of `ReelZy/` directly into `public_html/` or `htdocs/` — including all hidden `.htaccess` files (do **not** wrap them inside an extra `ReelZy/` subfolder, and delete any default host `index2.html` placeholder).
2. `index.php` stays cleanly inside `public/index.php` (no root `index.php` is required). The root `.htaccess` sets `DirectoryIndex public/index.php`, routes `/` and all public traffic directly into `public/`, maps `/rz-manage/` to `admin/`, and blocks direct HTTP access (`403 Forbidden`) to dotfiles and `app/`, `config/`, `database/`, `storage/`, `bin/`, and `vendor/`.
3. **Database import**: On hosts that enforce a prefixed database name (such as InfinityFree or cPanel), select your database in phpMyAdmin and import `database/database-shared-hosting.sql` (it omits `CREATE DATABASE` / `USE` to avoid `#1044 Access denied`).
4. **Environment file**: Edit `config/.env` (enable **Show Hidden Files** in your File Manager if `config/` looks empty). Set your `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `APP_URL`, and a 64-character hex `APP_KEY`. Keep `SESSION_SECURE="auto"`, `SESSION_SAMESITE="Lax"`, `TRUST_PROXY_HEADERS="true"`, `APP_DEBUG="false"`, and `X_FRAME_OPTIONS="SAMEORIGIN"` (so sessions work before and after enabling SSL).
5. **Security check**: Verify that `https://yourdomain.com/config/.env`, `/storage/logs/`, `/database/database.sql`, and `/router.php` all return `403 Forbidden` and do not expose credentials.
6. Uncomment the HTTPS redirect rules in `.htaccess` once your SSL certificate is active.
7. *(Note for InfinityFree)*: InfinityFree's client-area Health Check widget scans `htdocs/` specifically for a root `index.php` file, so it may still display a warning badge even when your live site loads cleanly through `htdocs/.htaccess` → `public/index.php`. Always test your live domain directly in the browser.

### Optional Cron Job for Temp Cleanup

ReelZy automatically purges expired files from `storage/temp/` opportunistically every 5 minutes (no cron required). On high-traffic sites, you may also schedule:

```cron
*/15 * * * * /usr/bin/php /var/www/ReelZy/bin/cleanup-temp.php >/dev/null 2>&1
```

---

## Security Highlights

- **PDO prepared statements** with `ATTR_EMULATE_PREPARES => false` across all queries.
- **Password hashing** with Argon2id (or Bcrypt fallback) and automatic `password_needs_rehash()`.
- **CSRF protection** on every public API request (`X-CSRF-Token` header) and every admin POST form.
- **XSS prevention** via `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` in PHP and `.textContent` rendering in JS. Admin ad previews render inside sandboxed iframes without `allow-same-origin`.
- **SSRF protection** resolving DNS before connecting, rejecting private/loopback/link-local/CGNAT/reserved IPv4 & IPv6 ranges, pinning resolved IPs with `CURLOPT_RESOLVE`, restricting to HTTPS, and validating every redirect hop.
- **URL allowlisting** accepting only `instagram.com` / `www.instagram.com` / `m.instagram.com` Reel paths (`/reel/...` or `/reels/...`) and allowlisted CDN hosts for media streaming.
- **Safe temporary media access** using random 48-char hex tokens bound to the requester's session hash and short TTL, with strict `realpath()` containment and MIME/magic-byte verification.
- **Shell-free FFmpeg execution** via `proc_open($argvArray, ...)` with explicit timeouts and `flock()` concurrency limiting.
- **Privacy-first analytics** storing daily-rotating HMAC-SHA256 visitor hashes instead of raw IP addresses.

---

## Legal Notice

ReelZy is an independent tool and is not affiliated with Instagram or Meta Platforms, Inc. Operators and users are responsible for complying with applicable copyright laws and platform terms of service, and for downloading only content they own or have permission to save.
