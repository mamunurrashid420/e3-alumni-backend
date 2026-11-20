<?php

namespace App\Exports;

use App\Models\Teacher;

/**
 * @extends AdminListExport<Teacher>
 */
class TeachersExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Teacher): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Teacher $r): mixed => $r->id,
            'Sort Order' => fn (Teacher $r): mixed => $r->sort_order,
            'Name' => fn (Teacher $r): mixed => $r->name,
            'Name (Bangla)' => fn (Teacher $r): mixed => $r->name_bangla,
            'Post' => fn (Teacher $r): mixed => $r->post,
            'Class Teacher Of' => fn (Teacher $r): mixed => $r->class_teacher_of,
            'Department' => fn (Teacher $r): mixed => $r->department,
            'Highest Educational Degree' => fn (Teacher $r): mixed => $r->highest_educational_degree,
            "Father's Name" => fn (Teacher $r): mixed => $r->father_name,
            "Mother's Name" => fn (Teacher $r): mixed => $r->mother_name,
            'Gender' => fn (Teacher $r): mixed => $r->gender,
            'Present Address' => fn (Teacher $r): mixed => $r->present_address,
            'Permanent Address' => fn (Teacher $r): mixed => $r->permanent_address,
            'Email' => fn (Teacher $r): mixed => $r->email,
            'Mobile' => fn (Teacher $r): mixed => $r->mobile_number,
            'T-Shirt Size' => fn (Teacher $r): mixed => $r->t_shirt_size,
            'Blood Group' => fn (Teacher $r): mixed => $r->blood_group,
            'Membership No or Status' => fn (Teacher $r): mixed => $r->membership_status,
            'Health Condition' => fn (Teacher $r): mixed => $r->health_condition,
            'Currently Serving' => fn (Teacher $r): mixed => $r->is_current,
            'Deceased' => fn (Teacher $r): mixed => $r->is_deceased,
            'Remarks' => fn (Teacher $r): mixed => $r->remarks,
            'Photo' => fn (Teacher $r): mixed => $this->fileUrl($r->photo),
        ];
    }
}
