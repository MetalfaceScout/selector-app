<?php

namespace App\Actions\Lfstats;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use App\Models\Center;

class FetchCenters
{
    public function fetch() {
        $centers = Http::lfstats()->get('/api/centers')->throw()->json('data');

        foreach ($centers as $center) {
            if ($center['slug'] == '') {
                throw new RuntimeException('Fetching centers returned no slug');
            }
        }

        $rows = collect($centers)->map(fn (array $center) => [
            'lf_center_id' => $center['slug'],
            'pretty_name' => $center['name'],
            'short_name' => $center['short_name']
        ])->all();

        Center::upsert($rows, uniqueBy: ['lf_center_id'], update: ['pretty_name', 'short_name']);
    }
}
