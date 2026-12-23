<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach (['users', 'vouchers', 'registrations', 'batches', 'districts', 'price_categories'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (Schema::getColumnListing($table) as $column) {
                $type = Schema::getColumnType($table, $column);

                if (! in_array($type, ['timestamp', 'datetime'], true)) {
                    continue;
                }

                $raw = $driver === 'sqlite'
                    ? "DATETIME(\"{$column}\", '+7 hours')"
                    : "DATE_ADD(`{$column}`, INTERVAL 7 HOUR)";

                DB::table($table)
                    ->whereNotNull($column)
                    ->update([$column => DB::raw($raw)]);
            }
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach (['users', 'vouchers', 'registrations', 'batches', 'districts', 'price_categories'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (Schema::getColumnListing($table) as $column) {
                $type = Schema::getColumnType($table, $column);

                if (! in_array($type, ['timestamp', 'datetime'], true)) {
                    continue;
                }

                $raw = $driver === 'sqlite'
                    ? "DATETIME(\"{$column}\", '-7 hours')"
                    : "DATE_SUB(`{$column}`, INTERVAL 7 HOUR)";

                DB::table($table)
                    ->whereNotNull($column)
                    ->update([$column => DB::raw($raw)]);
            }
        }
    }
};
