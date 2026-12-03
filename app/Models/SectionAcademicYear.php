<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SectionAcademicYear extends Model
{
    protected $table = 'section_academic_year';
    protected $primaryKey = 'say_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'say_sec_id', 'say_ay_id', 'say_dept_id', 'say_sec_name', 'say_year_level', 'say_no_of_student',
        'say_max_capacity', 'say_status', 'say_is_evening',
    ];

    protected $casts = [
        'say_year_level' => 'integer',
        'say_no_of_student' => 'integer',
        'say_max_capacity' => 'integer',
        'say_is_evening' => 'boolean',
    ];
}
