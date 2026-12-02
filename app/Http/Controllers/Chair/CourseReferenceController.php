<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Course;
use App\Models\Departments;
use App\Models\Dept_Chair;
use App\Models\CourseReference;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CourseReferenceController extends Controller
{
    public function getDepartments()
    {
        return response()->json(College::with('programs')->get());
    }

    public function getCourses(string $deptId)
    {
        return response()->json(Course::where('course_dept_id', $deptId)->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'course_id' => 'required|uuid|exists:course,course_id',
            'semester' => 'required|integer',
            'year_level' => 'required|integer|min:1|max:4',
        ]);

        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        
        CourseReference::create([
            'id' => (string) Str::uuid(),
            'course_id' => $data['course_id'],
            'dept_id' => $deptChair->dc_dept_id,
            'semester' => $data['semester'],
            'year_level' => $data['year_level'],
        ]);

        return back()->with('success', 'Course shared successfully.');
    }

    public function destroy(string $id)
    {
        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $ref = CourseReference::where('id', $id)->where('dept_id', $deptChair->dc_dept_id)->firstOrFail();
        $ref->delete();

        return back()->with('success', 'Course reference removed.');
    }
}
