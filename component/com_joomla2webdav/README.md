# Joomla2WebDAV

Experimental Joomla component for versioned backups via WebDAV.

## Version

0.4.5

## Changes

- Fixes finished job persistence.
- Cron no longer returns an old completed job forever.
- Finished jobs are removed from job.json while last.log is preserved.

## External cron

Call the generated cron URL every 2–5 minutes.


## 0.4.5

- Adds cron debug fields: server_time, backup_time and last_scheduled_run.
- Adds a force-run cron test URL.
- Resets last_scheduled_run when schedule settings change.


## 0.4.5

- Adds admin task=log endpoint.
- Adds independent live log polling every 2 seconds.
- Loads last saved log when opening the backend page.


## 0.4.5

- Removes live log UI and polling.
- Keeps progress bar, status text and last saved log only.
