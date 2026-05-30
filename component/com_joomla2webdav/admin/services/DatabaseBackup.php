<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;

class DatabaseBackup
{
    public function initialize(array $job): array
    {
        $db = Factory::getDbo();
        $tables = $db->setQuery('SHOW TABLES')->loadColumn();
        $job['db_tables'] = array_values(array_map('strval', $tables));
        $job['db_table_index'] = 0;
        $job['db_offset'] = 0;
        $job['db_started'] = true;
        $handle = fopen($job['db_file'], 'w');
        if (!$handle) throw new RuntimeException('Unable to create database dump.');
        fwrite($handle, "-- Joomla2WebDAV database backup\n");
        fwrite($handle, "-- Created: " . gmdate('c') . " UTC\n");
        fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");
        fclose($handle);
        $job['log'][] = 'Database dump started: ' . count($job['db_tables']) . ' tables.';
        return $job;
    }

    public function processStep(array $job, int $limit = 200): array
    {
        $db = Factory::getDbo();
        $tables = $job['db_tables'] ?? [];
        $tableIndex = (int)($job['db_table_index'] ?? 0);
        if ($tableIndex >= count($tables)) {
            $handle = fopen($job['db_file'], 'a');
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
            fclose($handle);
            $job['log'][] = 'Database dump finished: ' . $this->formatBytes(filesize($job['db_file']) ?: 0);
            $job['phase'] = 'scan';
            return $job;
        }
        $table = (string)$tables[$tableIndex];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            $job['log'][] = 'Skipping table with invalid name: ' . $table;
            $job['db_table_index'] = $tableIndex + 1;
            $job['db_offset'] = 0;
            return $job;
        }
        $quotedTable = '`' . str_replace('`', '``', $table) . '`';
        $offset = (int)($job['db_offset'] ?? 0);
        $handle = fopen($job['db_file'], 'a');
        if (!$handle) throw new RuntimeException('Unable to continue database dump.');
        if ($offset === 0) {
            $job['log'][] = 'DB table: ' . $table;
            fwrite($handle, "DROP TABLE IF EXISTS {$quotedTable};\n");
            $row = $db->setQuery('SHOW CREATE TABLE ' . $quotedTable)->loadRow();
            if (!$row || empty($row[1])) {
                fclose($handle);
                throw new RuntimeException('Unable to read CREATE TABLE for ' . $table);
            }
            fwrite($handle, $row[1] . ";\n\n");
        }
        $rows = $db->setQuery('SELECT * FROM ' . $quotedTable . ' LIMIT ' . (int)$offset . ', ' . (int)$limit)->loadAssocList();
        foreach ($rows as $row) {
            $columns = array_map(static fn($column) => '`' . str_replace('`', '``', $column) . '`', array_keys($row));
            $values = [];
            foreach ($row as $value) $values[] = $value === null ? 'NULL' : $db->quote((string)$value);
            fwrite($handle, 'INSERT INTO ' . $quotedTable . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ");\n");
        }
        fclose($handle);
        if (count($rows) < $limit) {
            $job['db_table_index'] = $tableIndex + 1;
            $job['db_offset'] = 0;
        } else {
            $job['db_offset'] = $offset + $limit;
        }
        return $job;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 2) . ' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 2) . ' MB';
        return round($bytes / 1073741824, 2) . ' GB';
    }
}
