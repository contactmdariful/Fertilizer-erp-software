<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** A data-only SQL dump written in PHP, so it works on shared hosting without shell tools. */
class Backup
{
    private const SKIP = ['cache', 'cache_locks', 'personal_access_tokens', 'migrations', 'sqlite_sequence'];

    public static function run(int $keep = 14): string
    {
        Storage::disk('local')->makeDirectory('backups');
        $name = 'backup-'.now()->format('Y-m-d-His').'.sql.gz';
        $gz = gzopen(Storage::disk('local')->path('backups/'.$name), 'wb9');
        $pdo = DB::getPdo();
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb']);
        gzwrite($gz, "-- Sar Khata data backup. Restore into a freshly migrated, empty database.\n".($mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" : ''));
        DB::transaction(function () use ($gz, $pdo, $mysql) {
            foreach (DB::getSchemaBuilder()->getTables($mysql ? DB::getDatabaseName() : null) as $table) {
                $table = $table['name'];
                if (in_array($table, self::SKIP)) {
                    continue;
                }
                foreach (DB::table($table)->cursor() as $row) {
                    $row = (array) $row;
                    $values = array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : $pdo->quote((string) $v)), $row);
                    gzwrite($gz, "INSERT INTO `$table` (`".implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', $values).");\n");
                }
            }
        });
        gzwrite($gz, $mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : '');
        gzclose($gz);
        foreach (collect(Storage::disk('local')->files('backups'))->sortDesc()->values()->slice($keep) as $old) {
            Storage::disk('local')->delete($old);
        }

        return $name;
    }
}
