<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A year level (1-4) a day of an activity is limited to (ActivityDay::yearLevels).
 */
class ActivityDayYearLevel extends Model
{
    protected $table = 'activity_day_year_level';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['activity_day_id', 'year_level'];

    protected $casts = ['year_level' => 'integer'];
}
