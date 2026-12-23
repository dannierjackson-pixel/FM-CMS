<?php
/**
 * Family Market CMS - Ad database backup SQL builder
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

/**
 * Build the ad database dump from table names, CREATE statements and rows.
 *
 * @param list<array{name: string, create: string, rows: array<int, array<string, mixed>>}> $tables
 * @param callable(string): string $quoteValue
 */
function backupBuildAdDatabaseSql(array $tables, callable $quoteValue, string $createdAt): string
{
    $sql = "-- FM CMS ad server database backup\n-- Created: " . $createdAt . "\n\n"
        . "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        $name = (string) ($table['name'] ?? '');
        $quoted = '`' . str_replace('`', '``', $name) . '`';
        $sql .= 'DROP TABLE IF EXISTS ' . $quoted . ";\n";

        $create = trim((string) ($table['create'] ?? ''));
        if ($create !== '') {
            $sql .= rtrim($create, "; \t\r\n") . ";\n\n";
        } else {
            $sql .= "\n";
        }

        foreach (($table['rows'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $cols = [];
            $vals = [];
            foreach ($row as $col => $val) {
                $cols[] = '`' . str_replace('`', '``', (string) $col) . '`';
                $vals[] = ($val === null) ? 'NULL' : $quoteValue((string) $val);
            }
            if ($cols !== []) {
                $sql .= 'INSERT INTO ' . $quoted . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
            }
        }
        $sql .= "\n";
    }

    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $sql;
}
