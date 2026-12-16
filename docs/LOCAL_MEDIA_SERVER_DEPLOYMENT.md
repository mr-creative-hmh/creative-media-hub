# Creative Media Hub — Local Network Deployment Guide

A complete step-by-step guide for hosting **Creative Media Hub** on a dedicated local machine (Windows PC, mini PC, Intel NUC, or home server) so that any laptop, iPhone, iPad, Android phone, tablet, or Smart TV on the same Wi-Fi or LAN network can access and stream movies and series smoothly.

---

## Architecture Overview

```
                         [ Home Wi-Fi / Router ]
                                    │
         ┌──────────────────────────┼──────────────────────────┐
         ▼                          ▼                          ▼
  [ iPhone / iPad ]        [ Android / Tablet ]       [ Laptop / Smart TV ]
  http://192.168.1.50:8088 http://192.168.1.50:8088   http://192.168.1.50:8088
         │                          │                          │
         └──────────────────────────┼──────────────────────────┘
                                    ▼
               ┌────────────────────────────────────────┐
               │        CREATIVE MEDIA HUB (PC)         │
               │         Host IP: 192.168.1.50          │
               │                                        │
               │  • Windows Firewall: Port 8088 Open    │
               │  • Host Binding: 0.0.0.0:8088          │
               │  • Built Assets: public/build/         │
               │  • Database: SQLite (database.sqlite)  │
               │  • Media Drives: Local HDDs / NAS / SMB│
               └────────────────────────────────────────┘
```

---

## Step 1: Assign a Static Local IP (or DHCP Reservation)

To make sure your server's IP never changes after a router restart:

1. **Find your server's current local IP**:
   Open PowerShell on the server machine and run:

    ```powershell
    ipconfig
    ```

    Look for the `IPv4 Address` under your active Wi-Fi or Ethernet adapter (e.g. `192.168.1.50` or `10.0.0.15`).

2. **(Recommended) Reserve the IP in your router**:
    - Access your home router's admin page (usually `http://192.168.1.1` or `http://192.168.0.1`).
    - Navigate to **DHCP Settings / Address Reservation**.
    - Bind your server machine's MAC address to its current local IP (e.g. `192.168.1.50`).

---

## Step 2: Open Port 8088 in Windows Defender Firewall

By default, Windows blocks incoming connections from other network devices. Allow port `8088` through the firewall:

1. Open **PowerShell as Administrator** (Right-click Start Menu -> _Terminal (Admin)_ or _PowerShell (Admin)_).
2. Run this command:
    ```powershell
    New-NetFirewallRule -DisplayName "Creative Media Hub (LAN Port 8088)" -Direction Inbound -LocalPort 8088 -Protocol TCP -Action Allow
    ```
3. To verify:
    ```powershell
    Get-NetFirewallRule -DisplayName "Creative Media Hub*" | Select-Object DisplayName, Direction, Action, Enabled
    ```

---

## Step 3: Configure `.env` on Creative Media Hub

In your application directory (`C:\Users\hasan\Herd\creative-media-hub\.env`), set the following:

```ini
APP_NAME="Creative Media Hub"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://192.168.1.50:8088

# Database (SQLite is portable and fast)
DB_CONNECTION=sqlite

# Session & Cache (Isolated Dual-SQLite WAL + 30-day persistent sessions)
SESSION_DRIVER=database
SESSION_CONNECTION=sqlite_cache
SESSION_LIFETIME=43200
CACHE_STORE=database
DB_CACHE_CONNECTION=sqlite_cache
DB_CACHE_LOCK_CONNECTION=sqlite_cache
QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=sqlite_cache
```

> **Note**: Replace `192.168.1.50` with your actual server IP from Step 1.

---

## Step 3.5: Choose Your Windows Runtime (Herd Dev vs PHP vs Native FrankenPHP)

| Runtime Option                      | Idle RAM     | Concurrency & Speed                                                            | Setup Command                                   |
| :---------------------------------- | :----------- | :----------------------------------------------------------------------------- | :---------------------------------------------- |
| **Native FrankenPHP (Recommended)** | ~60–100 MB   | Multi-threaded PHP-ZTS + Caddy zstd/gzip + OPcache JIT                         | `powershell -File scripts\setup-frankenphp.ps1` |
| **`php artisan serve` Fallback**    | ~80–120 MB   | Single-threaded PHP built-in server + OPcache INI                              | Bundled in `Start-CreativeMediaHub.bat`         |
| **Laravel Herd + Vite Dev**         | ~500 MB–2 GB | Heavy Nginx + `php-cgi` + Node dev workers (best only for active code editing) | `composer run dev`                              |

To switch to **Native Windows FrankenPHP** and enable 1-click **Standalone App Window Mode** (borderless Edge/Chrome app window with 30-day persistent profile sessions and zero browser clutter):

```powershell
powershell -ExecutionPolicy Bypass -File scripts\setup-frankenphp.ps1
```

This downloads the official `frankenphp-windows-x86_64.zip` into `bin/frankenphp/`, tunes your `.env` for Dual-SQLite (`sqlite_cache`), 30-day persistent logins (`SESSION_LIFETIME=43200`), and opt-in post-scan processing, builds production assets, and runs `php artisan optimize`.

---

## Step 3.5: Choose Your Windows Runtime (Herd Dev vs PHP vs Native FrankenPHP)

| Runtime Option                      | Idle RAM     | Concurrency & Speed                                                            | Setup Command                                   |
| :---------------------------------- | :----------- | :----------------------------------------------------------------------------- | :---------------------------------------------- |
| **Native FrankenPHP (Recommended)** | ~60–100 MB   | Multi-threaded PHP-ZTS + Caddy zstd/gzip + OPcache JIT                         | `powershell -File scripts\setup-frankenphp.ps1` |
| **`php artisan serve` Fallback**    | ~80–120 MB   | Single-threaded PHP built-in server + OPcache INI                              | Bundled in `Start-CreativeMediaHub.bat`         |
| **Laravel Herd + Vite Dev**         | ~500 MB–2 GB | Heavy Nginx + `php-cgi` + Node dev workers (best only for active code editing) | `composer run dev`                              |

To switch to **Native Windows FrankenPHP** and enable 1-click **Standalone App Window Mode** (borderless Edge/Chrome app window with 30-day persistent profile sessions and zero browser clutter):

```powershell
powershell -ExecutionPolicy Bypass -File scripts\setup-frankenphp.ps1
```

This downloads the official `frankenphp-windows-x86_64.zip` into `bin/frankenphp/`, tunes your `.env` for Dual-SQLite (`sqlite_cache`), 30-day persistent logins (`SESSION_LIFETIME=43200`), and opt-in post-scan processing, builds production assets, and runs `php artisan optimize`.

---

## Step 4: Build Optimized Frontend Assets for Production

Running `npm run build` bundles all Vue components, styles, and scripts into `public/build/`. Client devices will receive high-speed static assets directly from PHP without needing Node.js or Vite dev server running in the background.

```powershell
cd C:\Users\hasan\Herd\creative-media-hub
npm run build
```

---

## Step 5: Launch Creative Media Hub (Standalone Desktop App or LAN Mode)

`Start-CreativeMediaHub.bat` automatically prefers **Native Windows FrankenPHP** (`bin\frankenphp\frankenphp.exe` with [Caddyfile](../Caddyfile) and [config/php-production.ini](../config/php-production.ini)) and falls back cleanly to `php artisan serve`:

- **Standalone App Window (Recommended for daily use)**: Double-click **`Launch-CreativeMediaHub-App.vbs`** (zero console window flash; you can pin a shortcut to your Desktop or Start Menu) or run `Start-CreativeMediaHub.bat --app`.
- **LAN Access for Phones, Tablets & Smart TVs**: Run `Start-CreativeMediaHub.bat --lan` to bind port `8088` across your home Wi-Fi (`SERVER_NAME=:8088`), or `--lan --app` for both.
- **Standard Browser Tab**: Run `Start-CreativeMediaHub.bat --browser`.
- **Stop Server**: Double-click **`Stop-CreativeMediaHub.bat`**.

Once running, `Start-CreativeMediaHub.bat` boots locally without spawning any `node.exe` processes:

```text
[*] Runtime: Native Windows FrankenPHP (Caddyfile + OPcache/JIT)
[*] Opening http://127.0.0.1:8088 (bind: 127.0.0.1:8088)
```

---

## Step 6: Configure Autostart on Server Boot (Headless Operation)

To have Creative Media Hub start automatically when the computer boots up (without needing to manually log in and click the batch file):

### Method A: Windows Startup Folder (Easiest)

1. Press `Win + R`, type `shell:startup`, and press Enter.
2. Right-click inside the folder -> **New** -> **Shortcut**.
3. Browse to `C:\Users\hasan\Herd\creative-media-hub\Start-CreativeMediaHub.bat`.
4. Click **Next** -> **Finish**.

### Method B: Windows Task Scheduler (Runs in Background)

1. Press `Win + R`, type `taskschd.msc`, and press Enter.
2. Click **Create Basic Task**.
    - **Name**: `Creative Media Hub`
    - **Trigger**: `When the computer starts`
    - **Action**: `Start a program`
    - **Program/script**: `C:\Users\hasan\Herd\creative-media-hub\Start-CreativeMediaHub.bat`
    - **Start in**: `C:\Users\hasan\Herd\creative-media-hub\`
3. Check **Open the Properties dialog** and select **Run whether user is logged on or not**.

---

## Step 7: Connecting from Client Devices

Any device connected to the same Wi-Fi network can now connect:

### From Laptop / Desktop (Windows, macOS, Linux)

Open Chrome, Edge, Safari, or Firefox and go to:

```
http://192.168.1.50:8088
```

Bookmark the URL for quick access.

### From iPhone / iPad (Safari)

1. Open **Safari** and go to `http://192.168.1.50:8088`.
2. Tap the **Share** button (box with arrow pointing up).
3. Scroll down and tap **Add to Home Screen**.
4. A native-feeling app icon will be added to your home screen with fullscreen cinema playback, gesture brightness/volume swipe controls, and mobile subtitle sheets.

### From Android Phone / Tablet (Chrome)

1. Open **Chrome** and go to `http://192.168.1.50:8088`.
2. Tap the **Three Dots Menu** (top right) -> **Install app** (or **Add to Home screen**).
3. Launch it directly from your app drawer.

### From Smart TV (Samsung Tizen, LG webOS, Android TV, Google TV)

1. Open the TV's built-in **Web Browser** application.
2. Type in `http://192.168.1.50:8088`.
3. Save the page as a bookmark / favorite on your TV home screen.

---

## Troubleshooting & Tips

| Issue                                      | Solution                                                                                                                                                                                                                                                 |
| ------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Phone says "Site cannot be reached"**    | 1. Ensure phone is on the **same Wi-Fi** (not mobile 4G/5G data).<br>2. Confirm port 8088 is allowed in Windows Firewall (Step 2).<br>3. Check if your Wi-Fi router has "AP Isolation" or "Client Isolation" turned ON (turn it OFF in router settings). |
| **Video playback or streaming is slow**    | Ensure media files are on a fast SSD or local drive. If streaming 4K over Wi-Fi, connect the server via an Ethernet cable to your router.                                                                                                                |
| **Subtitle files (.srt/.vtt) not showing** | The scanner indexes `.srt` or `.vtt` files alongside the media files. Run a scan via `/scanner` in the web interface.                                                                                                                                    |
| **Server IP changed after restart**        | Complete Step 1 (DHCP Reservation in your router) so the server always gets the same IP address.                                                                                                                                                         |
