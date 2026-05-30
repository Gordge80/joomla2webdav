# Joomla2WebDAV

Joomla2WebDAV is an experimental Joomla backup component that creates versioned Joomla file and database backups and uploads them to any WebDAV-compatible storage.

It is designed for shared hosting environments where SSH or shell access is not always available.

> Early beta: please test restore procedures before relying on this as your only production backup.

## Features

- Joomla database dump
- Joomla file backup
- Split ZIP archives for larger installations
- WebDAV upload
- Manual backup start
- External cron-based scheduled backups
- Retention cleanup
- Admin dashboard status module
- Green/red backup health indicator
- Manual restore concept

## Included packages

This repository contains two Joomla install packages:

| Package | Description |
|---|---|
| `dist/com_joomla2webdav-v0.5.0.zip` | Main Joomla backup component |
| `dist/mod_joomla2webdav_status-v0.1.0.zip` | Administrator dashboard status module |

## Screenshots

### Joomla dashboard

![Joomla dashboard](assets/screenshots/joomla-dashboard.png)

### Cron job example

![Cron job example](assets/screenshots/cronjob-example.png)

## Requirements

- Joomla 5 or Joomla 6
- PHP cURL
- PHP ZipArchive
- WebDAV-compatible storage

Tested with:

- Joomla 6.1.0
- Hetzner Storage Box via WebDAV
- ALL-INKL shared hosting

## Installation

1. Download the ZIP packages from the `dist/` folder or from a GitHub release.
2. Install the component:
   - `com_joomla2webdav-v0.5.0.zip`
3. Install the admin dashboard module:
   - `mod_joomla2webdav_status-v0.1.0.zip`
4. Open the Joomla administrator backend.
5. Go to **Components → Joomla2WebDAV**.
6. Configure WebDAV access:
   - WebDAV URL
   - Username
   - Password
   - Remote folder
   - Split size
   - Retention count
   - Scheduled backup time
7. Save the configuration.
8. Test the WebDAV connection.
9. Start a manual backup once.

## External cron setup

The component shows an external cron URL in the Joomla backend.

Configure your hosting provider to call this URL every 2–5 minutes.

Example:

```text
https://example.com/index.php?option=com_joomla2webdav&cron_token=YOUR_TOKEN
```

The extension decides internally whether a backup is due.

## Backup status module

The optional admin module displays the latest successful backup status:

- Green: backup is younger than 26 hours
- Red: backup is older than 26 hours or missing

Enable it under:

```text
System → Administrator Modules
```

Choose a dashboard/control-panel position depending on your Joomla template.

## Restore

Restore is intentionally manual.

Recommended restore workflow:

1. Download all ZIP parts from WebDAV.
2. Extract the files locally.
3. Upload the extracted files to the Joomla web root.
4. Import `database.sql` into the Joomla database.
5. Adjust `configuration.php` if needed.

There is currently no built-in restore UI.

## Project structure

```text
component/com_joomla2webdav/        Main Joomla component source
modules/mod_joomla2webdav_status/  Admin dashboard status module source
dist/                              Installable Joomla ZIP packages
assets/screenshots/                Screenshots for README and releases
```

## Security notes

- The cron endpoint is protected by a generated token.
- Do not share your cron URL publicly.
- WebDAV credentials are currently stored in the component configuration file.
- Use HTTPS for WebDAV connections.

## Roadmap

- Better Joomla-native MVC structure
- Language files
- More exclude options
- Improved log history
- Better dashboard module placement documentation
- Optional email notification
- More restore documentation

## License

GPL-2.0-or-later
