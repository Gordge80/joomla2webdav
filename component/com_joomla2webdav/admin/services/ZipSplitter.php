<?php
defined('_JEXEC') or die;

class ZipSplitter
{
    public function scanFiles(string $sourceDir, string $tmpDir): array
    {
        $sourceDir = realpath($sourceDir);
        if (!$sourceDir) throw new RuntimeException('Source directory not found.');
        $files = [];
        $exclude = [DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR.'logs'.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR, $tmpDir];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || !$file->isReadable()) continue;
            $path = $file->getRealPath();
            if (!$path) continue;
            $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
            foreach ($exclude as $part) if (strpos($normalized, $part) !== false) continue 2;
            $files[] = $path;
        }
        sort($files, SORT_STRING);
        return $files;
    }

    public function openNewZip(array $job): array
    {
        $zipPath = $this->zipPath($job);
        $zip = new ZipArchive();
        $status = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($status !== true) throw new RuntimeException('Unable to open ZIP. Status: ' . $status);
        if ((int)$job['part'] === 1 && is_readable($job['db_file'])) $zip->addFile($job['db_file'], 'database.sql');
        $zip->close();
        $job['zip_path'] = $zipPath;
        $job['zip_size'] = filesize($zipPath) ?: 0;
        $job['log'][] = 'ZIP part ' . $job['part'] . ' started.';
        return $job;
    }

    public function addSomeFiles(array $job, int $splitMb): array
    {
        $root = realpath(JPATH_ROOT);
        if (!$root) throw new RuntimeException('JPATH_ROOT could not be resolved.');
        $limitBytes = $splitMb * 1024 * 1024;
        $maxFilesPerStep = 200;
        $added = 0;
        $zip = new ZipArchive();
        $status = $zip->open($job['zip_path'], ZipArchive::CREATE);
        if ($status !== true) throw new RuntimeException('Unable to continue ZIP. Status: ' . $status);
        while ($job['file_index'] < count($job['files']) && $added < $maxFilesPerStep) {
            $path = $job['files'][$job['file_index']];
            $job['file_index']++;
            if (!is_readable($path) || !is_file($path)) continue;
            $relative = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);
            $zipName = 'files/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            $zip->addFile($path, $zipName);
            if ($this->isPrecompressed($path)) $zip->setCompressionName($zipName, ZipArchive::CM_STORE);
            $job['zip_size'] += filesize($path) ?: 0;
            $added++;
            if ($job['zip_size'] >= $limitBytes) break;
        }
        $zip->close();
        if ($job['file_index'] >= count($job['files'])) {
            $job['created_zips'][] = $job['zip_path'];
            $job['log'][] = 'ZIP part ' . $job['part'] . ' finished: ' . basename($job['zip_path']);
            $job['phase'] = 'upload';
        } elseif ($job['zip_size'] >= $limitBytes) {
            $job['created_zips'][] = $job['zip_path'];
            $job['log'][] = 'ZIP part ' . $job['part'] . ' finished: ' . basename($job['zip_path']);
            $job['part']++;
            $job['phase'] = 'zip_open';
        }
        return $job;
    }

    private function zipPath(array $job): string
    {
        return rtrim($job['tmp_dir'], '/') . '/' . $job['site_slug'] . '-backup-' . $job['timestamp'] . '-part' . str_pad((string)$job['part'], 3, '0', STR_PAD_LEFT) . '.zip';
    }

    private function isPrecompressed(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg','jpeg','png','gif','webp','avif','pdf','zip','gz','tgz','bz2','7z','rar','mp3','m4a','ogg','mp4','m4v','mov','webm','avi','woff','woff2','ttf','eot'], true);
    }
}
