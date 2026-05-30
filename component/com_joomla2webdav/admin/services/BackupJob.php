<?php
defined('_JEXEC') or die;

class BackupJob
{
    private string $jobFile;
    private string $logFile;
    private string $tmpBase;

    public function __construct(string $jobFile, string $logFile, string $tmpBase)
    {
        $this->jobFile = $jobFile;
        $this->logFile = $logFile;
        $this->tmpBase = $tmpBase;
    }

    public function create(string $message = 'Backup job created.'): array
    {
        if (!is_dir($this->tmpBase)) mkdir($this->tmpBase, 0755, true);
        $timestamp = date('Y-m-d-His');
        $site = preg_replace('/[^A-Za-z0-9._-]/', '-', $_SERVER['HTTP_HOST'] ?? 'joomla');
        $tmpDir = rtrim($this->tmpBase, '/') . '/job-' . $timestamp . '-' . bin2hex(random_bytes(3));
        if (!mkdir($tmpDir, 0755, true)) throw new RuntimeException('Unable to create temporary job directory.');
        $job = [
            'id'=>$timestamp.'-'.bin2hex(random_bytes(3)),
            'phase'=>'db',
            'tmp_dir'=>$tmpDir,
            'site_slug'=>$site,
            'timestamp'=>$timestamp,
            'db_file'=>$tmpDir.'/database.sql',
            'db_tables'=>[],
            'db_table_index'=>0,
            'db_offset'=>0,
            'db_started'=>false,
            'part'=>1,
            'files'=>[],
            'file_index'=>0,
            'zip_path'=>'',
            'zip_size'=>0,
            'created_zips'=>[],
            'upload_index'=>0,
            'done'=>false,
            'log'=>['Start: '.date('Y-m-d H:i:s'), $message],
        ];
        $this->save($job);
        return $job;
    }

    public function load(): array
    {
        return file_exists($this->jobFile) ? (json_decode((string)file_get_contents($this->jobFile), true) ?: []) : [];
    }

    public function save(array $job): void
    {
        $job['log'] = array_slice(array_values($job['log'] ?? []), -300);
        file_put_contents($this->jobFile, json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        file_put_contents($this->logFile, implode("\n", $job['log']));
    }

    public function finish(array $job): void
    {
        $job['log'] = array_slice(array_values($job['log'] ?? []), -300);
        file_put_contents($this->logFile, implode("\n", $job['log']));
        if (!empty($job['tmp_dir'])) $this->deleteDir($job['tmp_dir']);
        @unlink($this->jobFile);
    }

    public function isFinishedJob(array $job): bool
    {
        return !empty($job) && (!empty($job['done']) || ($job['phase'] ?? '') === 'done');
    }

    public function cancel(): void
    {
        $job = $this->load();
        if (!empty($job['tmp_dir'])) $this->deleteDir($job['tmp_dir']);
        @unlink($this->jobFile);
    }

    public function isBackupDue(array $config, string $backupTime): bool
    {
        $today = date('Y-m-d');
        if (($config['last_scheduled_run'] ?? '') === $today) return false;
        return date('H:i') >= $backupTime;
    }

    public function markScheduleRun(string $configFile, array $config): void
    {
        $config['last_scheduled_run'] = date('Y-m-d');
        file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function processStep(array $job, array $config, DatabaseBackup $dbBackup, ZipSplitter $zipSplitter, WebDavClient $client): array
    {
        switch ($job['phase']) {
            case 'db':
                return empty($job['db_started']) ? $dbBackup->initialize($job) : $dbBackup->processStep($job);
            case 'scan':
                $job['log'][] = 'Scanning Joomla files...';
                $job['files'] = $zipSplitter->scanFiles(JPATH_ROOT, $job['tmp_dir']);
                $job['log'][] = count($job['files']) . ' files found.';
                $job['phase'] = 'zip_open';
                return $job;
            case 'zip_open':
                $job = $zipSplitter->openNewZip($job);
                $job['phase'] = 'zip_add';
                return $job;
            case 'zip_add':
                return $zipSplitter->addSomeFiles($job, (int)($config['split_mb'] ?? 500));
            case 'upload':
                return $this->uploadOneZip($job, $config, $client);
            case 'cleanup':
                $deleted = $this->cleanupRemote($job, $config, $client);
                $job['log'][] = 'Deleted old remote backup files: ' . $deleted;
                $job['phase'] = 'done';
                return $job;
            case 'done':
                $job['done'] = true;
                $job['log'][] = 'Finished: ' . date('Y-m-d H:i:s');
                return $job;
        }
        throw new RuntimeException('Unknown backup phase: ' . ($job['phase'] ?? ''));
    }

    private function uploadOneZip(array $job, array $config, WebDavClient $client): array
    {
        $remoteDir = trim((string)($config['remote_dir'] ?? 'joomla-backups'), '/');
        $client->mkcol($remoteDir);
        $index = (int)$job['upload_index'];
        if ($index >= count($job['created_zips'])) {
            $job['phase'] = 'cleanup';
            return $job;
        }
        $zip = $job['created_zips'][$index];
        $remote = $remoteDir . '/' . basename($zip);
        $job['log'][] = 'Upload ' . ($index + 1) . '/' . count($job['created_zips']) . ': ' . basename($zip);
        $client->upload($zip, $remote);
        @unlink($zip);
        $job['upload_index']++;
        if ($job['upload_index'] >= count($job['created_zips'])) $job['phase'] = 'cleanup';
        return $job;
    }

    private function cleanupRemote(array $job, array $config, WebDavClient $client): int
    {
        $remoteDir = trim((string)($config['remote_dir'] ?? 'joomla-backups'), '/');
        $keep = max(1, (int)($config['keep_backups'] ?? 14));
        $files = $client->listZipFiles($remoteDir);
        $prefix = $job['site_slug'] . '-backup-';
        $sets = [];
        foreach ($files as $file) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d{4}-\d{2}-\d{2}-\d{6})-part\d+\.zip$/', $file, $matches)) $sets[$matches[1]][] = $file;
        }
        krsort($sets, SORT_NATURAL);
        $keepKeys = array_slice(array_keys($sets), 0, $keep);
        $deleted = 0;
        foreach ($sets as $timestamp => $setFiles) {
            if (in_array($timestamp, $keepKeys, true)) continue;
            foreach ($setFiles as $file) {
                $client->delete($remoteDir . '/' . $file);
                $deleted++;
            }
        }
        return $deleted;
    }

    public function progress(array $job): int
    {
        $phase = $job['phase'] ?? '';
        if ($phase === 'db') {
            $total = max(1, count($job['db_tables'] ?? []));
            $done = min($total, (int)($job['db_table_index'] ?? 0));
            return 2 + (int)floor(($done / $total) * 8);
        }
        if ($phase === 'scan') return 10;
        if (in_array($phase, ['zip_open','zip_add'], true)) {
            $total = max(1, count($job['files'] ?? []));
            $done = min($total, (int)($job['file_index'] ?? 0));
            return 12 + (int)floor(($done / $total) * 55);
        }
        if ($phase === 'upload') {
            $total = max(1, count($job['created_zips'] ?? []));
            $done = min($total, (int)($job['upload_index'] ?? 0));
            return 70 + (int)floor(($done / $total) * 25);
        }
        if ($phase === 'cleanup') return 96;
        if ($phase === 'done' || !empty($job['done'])) return 100;
        return 0;
    }

    public function message(array $job): string
    {
        return match ($job['phase'] ?? '') {
            'db' => 'Creating database dump...',
            'scan' => 'Scanning files...',
            'zip_open','zip_add' => 'Creating ZIP parts...',
            'upload' => 'Uploading ZIP parts...',
            'cleanup' => 'Cleaning up old backups...',
            'done' => 'Backup finished.',
            default => 'Working...',
        };
    }

    private function deleteDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        @rmdir($dir);
    }
}
