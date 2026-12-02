<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CourseReference extends Model
{
    use HasUuids;

    protected $table = 'course_references';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'dept_id',
        'semester',
        'year_level',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class, 'course_id', 'course_id');
    }

    public function department()
    {
        return $this->belongsTo(Departments::class, 'dept_id', 'dept_id');
    }
}
