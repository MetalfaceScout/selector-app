<?php

namespace App\Models;

use Database\Factories\CenterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A laser tag site, identified by its Laserforce site code (lfstats calls it the slug).
 *
 * @property int $id
 * @property string $lf_center_id
 * @property string|null $short_name
 * @property string $pretty_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['lf_center_id', 'short_name', 'pretty_name'])]
class Center extends Model
{
    /** @use HasFactory<CenterFactory> */
    use HasFactory;
}
