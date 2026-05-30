# Changelog

## 0.5.0

- Adds last successful backup timestamp tracking.
- Adds support for an administrator dashboard status module.
- Stores backup health data for external status display.

## Module 0.1.0

- Adds Joomla administrator dashboard module.
- Shows green status if the latest backup is younger than 26 hours.
- Shows red status if the latest backup is older than 26 hours or missing.
- Links to the Joomla2WebDAV component.

## 0.4.5

- Removes live log UI.
- Keeps progress bar, status text and last saved log.

## 0.4.3

- Adds cron debug fields.
- Adds force-run test URL.
- Resets scheduled-run state when schedule settings change.

## 0.4.2

- Fixes finished job persistence.
- Cron no longer returns an old completed job forever.

## 0.4.1

- Adds public token-protected frontend cron endpoint.
- Admin page shows an absolute cron URL.

## 0.4.0

- Adds external cron scheduling.
- Adds configurable daily backup time.

## 0.3.0

- Adds AJAX worker.
- Adds database dump, ZIP split and WebDAV upload workflow.

## 0.2.x

- Adds admin configuration page.
- Adds basic WebDAV, database and ZIP services.

## 0.1.0

- Initial prototype.
