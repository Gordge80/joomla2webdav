<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

require_once __DIR__ . '/services/WebDavClient.php';
require_once __DIR__ . '/services/BackupJob.php';
require_once __DIR__ . '/services/DatabaseBackup.php';
require_once __DIR__ . '/services/ZipSplitter.php';

$app = Factory::getApplication();
$input = $app->input;
$task = $input->getCmd('task', '');

$configFile = __DIR__ . '/config.json';
$jobFile = __DIR__ . '/job.json';
$logFile = __DIR__ . '/last.log';
$tmpBase = JPATH_ROOT . '/tmp/joomla2webdav';

function j2wd_load_config(string $configFile): array
{
    return file_exists($configFile) ? (json_decode((string)file_get_contents($configFile), true) ?: []) : [];
}

function j2wd_save_config(string $configFile, array $data): void
{
    file_put_contents($configFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function j2wd_json_response(array $data): void
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function j2wd_mark_success(string $configFile, array $config): void
{
    $config['last_success_at'] = date('Y-m-d H:i:s');
    $config['last_success_timestamp'] = time();
    file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function j2wd_generate_token(): string
{
    return bin2hex(random_bytes(24));
}

function j2wd_log_array(array $job): array
{
    return array_values(array_map('strval', array_slice($job['log'] ?? [], -200)));
}

if ($task !== '') {
    if (!Session::checkToken('get') && !Session::checkToken('post')) {
        j2wd_json_response(['success' => false, 'message' => 'Invalid session token.', 'log' => []]);
    }

    try {
        $config = j2wd_load_config($configFile);
        $jobService = new BackupJob($jobFile, $logFile, $tmpBase);

        if ($task === 'test') {
            $client = new WebDavClient($config);
            $client->mkcol($config['remote_dir'] ?? 'joomla-backups');
            $testFile = tempnam(sys_get_temp_dir(), 'j2wd-test-');
            file_put_contents($testFile, 'test ' . gmdate('c'));
            $remote = trim((string)($config['remote_dir'] ?? 'joomla-backups'), '/') . '/j2wd-test-' . time() . '.txt';
            $client->upload($testFile, $remote);
            $client->delete($remote);
            @unlink($testFile);
            j2wd_json_response(['success' => true, 'message' => 'WebDAV connection and write test successful.', 'progress' => 100, 'done' => true, 'log' => ['WebDAV connection and write test successful.']]);
        }

        if ($task === 'start') {
            $oldJob = $jobService->load();
            if ($jobService->isFinishedJob($oldJob)) {
                $jobService->finish($oldJob);
            }
            $job = $jobService->create();
            j2wd_json_response(['success' => true, 'message' => 'Backup job created.', 'progress' => 1, 'done' => false, 'log' => j2wd_log_array($job)]);
        }

        if ($task === 'process') {
            $job = $jobService->load();
            if (!$job) {
                j2wd_json_response(['success' => false, 'message' => 'No active backup job found.', 'log' => []]);
            }

            $dbBackup = new DatabaseBackup();
            $zipSplitter = new ZipSplitter();
            $client = new WebDavClient($config);

            $started = time();
            while (time() - $started < 15 && empty($job['done'])) {
                $job = $jobService->processStep($job, $config, $dbBackup, $zipSplitter, $client);
            }

            if (!empty($job['done'])) {
                if (method_exists($jobService, 'finish')) {
                    $jobService->finish($job);
                }
                j2wd_mark_success($configFile, $config);
            } else {
                $jobService->save($job);
            }

            j2wd_json_response([
                'success' => true,
                'message' => $jobService->message($job),
                'progress' => $jobService->progress($job),
                'done' => !empty($job['done']),
                'log' => j2wd_log_array($job),
            ]);
        }

        if ($task === 'cancel') {
            $jobService->cancel();
            j2wd_json_response(['success' => true, 'message' => 'Backup cancelled.', 'progress' => 0, 'done' => true, 'log' => ['Backup cancelled.']]);
        }

        j2wd_json_response(['success' => false, 'message' => 'Unknown task.', 'log' => []]);
    } catch (Throwable $e) {
        $log = file_exists($logFile) ? explode("\n", (string)file_get_contents($logFile)) : [];
        j2wd_json_response(['success' => false, 'message' => $e->getMessage(), 'log' => array_values(array_slice($log, -200))]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = j2wd_load_config($configFile);
    $data = [
        'base_url' => trim($_POST['base_url'] ?? ''),
        'username' => trim($_POST['username'] ?? ''),
        'password' => trim($_POST['password'] ?? ''),
        'remote_dir' => trim($_POST['remote_dir'] ?? 'joomla-backups'),
        'split_mb' => max(50, min(2048, (int)($_POST['split_mb'] ?? 500))),
        'keep_backups' => max(1, min(100, (int)($_POST['keep_backups'] ?? 14))),
        'schedule_enabled' => !empty($_POST['schedule_enabled']) ? 1 : 0,
        'backup_time' => preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', (string)($_POST['backup_time'] ?? '03:00')) ? (string)$_POST['backup_time'] : '03:00',
        'cron_token' => $old['cron_token'] ?? j2wd_generate_token(),
        'last_scheduled_run' => $old['last_scheduled_run'] ?? '',
    ];

    // If scheduling settings changed, allow a new due-check immediately.
    if (($old['backup_time'] ?? '') !== $data['backup_time'] || (int)($old['schedule_enabled'] ?? 0) !== (int)$data['schedule_enabled']) {
        $data['last_scheduled_run'] = '';
    }

    j2wd_save_config($configFile, $data);
    echo '<div class="alert alert-success">Configuration saved.</div>';
}

$config = j2wd_load_config($configFile);
if (empty($config['cron_token'])) {
    $config['cron_token'] = j2wd_generate_token();
    j2wd_save_config($configFile, $config);
}

$lastLog = file_exists($logFile) ? (string)file_get_contents($logFile) : 'No log yet.';
$token = Session::getFormToken();
$cronUrl = rtrim(Uri::root(), '/') . '/index.php?option=com_joomla2webdav&cron_token=' . urlencode((string)$config['cron_token']);
$forceCronUrl = $cronUrl . '&force=1';

include __DIR__ . '/tmpl/default/default.php';
