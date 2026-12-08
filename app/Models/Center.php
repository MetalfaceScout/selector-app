<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

class Center extends Model
{
    //
    public $fillable = [
        'lf_center_id',
        'short_name',
        'pretty_name'
    ];
}
