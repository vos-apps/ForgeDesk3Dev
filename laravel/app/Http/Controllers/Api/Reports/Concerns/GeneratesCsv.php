<?php

namespace App\Http\Controllers\Api\Reports\Concerns;

use App\Support\Pricing;

trait GeneratesCsv
{
    private function generateCSV($data, $filename, $headers)
    {
        $filename = $filename.'_'.date('Y-m-d_His').'.csv';

        // Decided now, while the user is known; the callback runs as the response is streamed.
        $hidden = Pricing::hiddenColumns($headers);

        $callback = function () use ($data, $headers, $hidden) {
            $file = fopen('php://output', 'w');
            fputcsv($file, Pricing::columns($headers, $hidden));

            foreach ($data as $row) {
                fputcsv($file, Pricing::columns(array_values((array) $row), $hidden));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
