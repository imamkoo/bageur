<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nama batch VIP global memakai angka Romawi: "Mushaf VIP I", "Mushaf VIP II", ...
 * Batch lama berformat "Mushaf VIP Jakarta 1 (GOR)" / "... V1 G7 (GOR)" diubah
 * berdasarkan `batch_number` (V1 -> I). `slug` sengaja dipertahankan agar tautan
 * yang sudah dibagikan tetap berfungsi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('batches')
            ->where('name', 'like', 'Mushaf VIP Jakarta%')
            ->get(['id', 'name', 'batch_number']);

        foreach ($rows as $row) {
            $number = self::vipNumber($row->batch_number, (string) $row->name);

            if ($number < 1) {
                continue;
            }

            DB::table('batches')->where('id', $row->id)->update([
                'name' => 'Mushaf VIP '.self::romanNumeral($number),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        for ($number = 1; $number <= 100; $number++) {
            DB::table('batches')
                ->where('name', 'Mushaf VIP '.self::romanNumeral($number))
                ->update([
                    'name' => "Mushaf VIP Jakarta {$number} (GOR)",
                    'updated_at' => now(),
                ]);
        }
    }

    private static function vipNumber(string|int|null $batchNumber, string $name): int
    {
        if (is_string($batchNumber) && preg_match('/^V(\d+)$/i', $batchNumber, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('/Mushaf VIP Jakarta (\d+)/', $name, $matches)) {
            return (int) $matches[1];
        }

        return (int) preg_replace('/\D+/', '', (string) $batchNumber);
    }

    private static function romanNumeral(int $number): string
    {
        $map = [
            1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD',
            100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL',
            10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I',
        ];

        $result = '';

        foreach ($map as $value => $symbol) {
            while ($number >= $value) {
                $result .= $symbol;
                $number -= $value;
            }
        }

        return $result;
    }
};
