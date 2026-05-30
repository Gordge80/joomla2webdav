<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;

require_once JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/services/WebDavClient.php';
require_once JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/services/BackupJob.php';
require_once JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/services/DatabaseBackup.php';
require_once JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/services/ZipSplitter.php';

$app = Factory::getApplication();
$input = $app->input;

function j2wd_front_json(array $data): void
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function j2wd_front_mark_success(string $configFile, array $config): void
{
    $config['last_success_at'] = date('Y-m-d H:i:s');
    $config['last_success_timestamp'] = time();
    $config['last_scheduled_run'] = date('Y-m-d');
    file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

$configFile = JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/config.json';
$jobFile = JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/job.json';
$logFile = JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/last.log';
$tmpBase = JPATH_ROOT . '/tmp/joomla2webdav';

$config = file_exists($configFile) ? (json_decode((string)file_get_contents($configFile), true) ?: []) : [];

$provided = $input->getString('cron_token', '');
$expected = (string)($config['cron_token'] ?? '');
$force = (int)$input->getInt('force', 0) === 1;

if ($expected === '' || !hash_equals($expected, $provided)) {
    j2wd_front_json(['success' => false, 'message' => 'Invalid cron token.', 'log' => []]);
}

try {
    $jobService = new BackupJob($jobFile, $logFile, $tmpBase);
    $job = $jobService->load();

    if ($jobService->isFinishedJob($job)) {
        $jobService->finish($job);
        $job = [];
    }

    if (!$job) {
        if (empty($config['schedule_enabled'])) {
            j2wd_front_json(['success' => true, 'message' => 'Schedule disabled.', 'progress' => 0, 'done' => true, 'server_time' => date('Y-m-d H:i:s'), 'backup_time' => $config['backup_time'] ?? '', 'last_scheduled_run' => $config['last_scheduled_run'] ?? '', 'log' => ['Schedule disabled.']]);
        }

        $backupTime = (string)($config['backup_time'] ?? '03:00');
        if (!$force && !$jobService->isBackupDue($config, $backupTime)) {
            j2wd_front_json(['success' => true, 'message' => 'No backup due.', 'progress' => 0, 'done' => true, 'server_time' => date('Y-m-d H:i:s'), 'backup_time' => $backupTime, 'last_scheduled_run' => $config['last_scheduled_run'] ?? '', 'log' => ['No backup due.']]);
        }

        $job = $jobService->create('Scheduled backup job created.');
    }

    $dbBackup = new DatabaseBackup();
    $zipSplitter = new ZipSplitter();
    $client = new WebDavClient($config);

    $started = time();
    while (time() - $started < 15 && empty($job['done'])) {
        $job = $jobService->processStep($job, $config, $dbBackup, $zipSplitter, $client);
    }

    if (!empty($job['done'])) {
        $jobService->finish($job);
        j2wd_front_mark_success($configFile, $config);
    } else {
        $jobService->save($job);
    }

    j2wd_front_json([
        'success' => true,
        'message' => $jobService->message($job),
        'progress' => $jobService->progress($job),
        'done' => !empty($job['done']),
        'log' => array_values(array_slice($job['log'] ?? [], -200)),
    ]);
} catch (Throwable $e) {
    $log = file_exists($logFile) ? explode("\n", (string)file_get_contents($logFile)) : [];
    j2wd_front_json(['success' => false, 'message' => $e->getMessage(), 'log' => array_values(array_slice($log, -200))]);
}
