<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A year level (1-4) a schedule of an activity is limited to (ActivitySchedule::levels).
 */
class ActivityScheduleYearLevel extends Model
{
    protected $table = 'activity_schedule_year_level';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['activity_schedule_id', 'year_level'];

    protected $casts = ['year_level' => 'integer'];
}
