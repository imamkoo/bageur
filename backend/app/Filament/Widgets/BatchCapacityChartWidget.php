<?php

namespace App\Filament\Widgets;

use App\Models\Batch;
use Filament\Widgets\ChartWidget;

class BatchCapacityChartWidget extends ChartWidget
{
    protected ?string $heading = 'Kapasitas Batch per Jenjang';

    protected ?string $description = 'Total kapasitas vs total pendaftar per jenjang: SD, SMP, SMA, dan UMUM.';

    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $levels = [
            'SD' => 'SD',
            'SMP' => 'SMP',
            'SMA' => 'SMA',
            'UMUM' => 'UMUM',
        ];

        $activeCountSubquery = (new Batch)->getActiveRegistrationsCountSubquery(Batch::query());

        // Hitung per batch lalu jumlahkan di PHP. SUM((subquery)) dengan GROUP BY
        // ditolak MariaDB (error 1140: mixing of GROUP columns) karena subquery
        // memakai outer reference `batches.id`.
        $capacity = array_fill_keys(array_keys($levels), 0);
        $filled = array_fill_keys(array_keys($levels), 0);

        $rows = Batch::query()
            ->whereNotNull('education_level')
            ->select('education_level', 'max_capacity')
            ->selectRaw("({$activeCountSubquery}) as active_count")
            ->get();

        foreach ($rows as $row) {
            $bucket = (string) $row->education_level;
            if (! array_key_exists($bucket, $levels)) {
                continue;
            }

            $capacity[$bucket] += (int) $row->max_capacity;
            $filled[$bucket] += (int) $row->active_count;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Kapasitas',
                    'data' => array_values($capacity),
                    'backgroundColor' => 'rgba(99, 102, 241, 0.35)',
                    'borderColor' => 'rgb(99, 102, 241)',
                    'borderWidth' => 1,
                ],
                [
                    'label' => 'Terisi',
                    'data' => array_values($filled),
                    'backgroundColor' => 'rgba(16, 185, 129, 0.55)',
                    'borderColor' => 'rgb(16, 185, 129)',
                    'borderWidth' => 1,
                ],
            ],
            'labels' => array_values($levels),
        ];
    }
}
