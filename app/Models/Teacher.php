<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\TShirtSize;
use Database\Factories\TeacherFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A school teacher or staff member. Only the fields in PublicTeacherResource are ever public.
 */
class Teacher extends Model
{
    /** @use HasFactory<TeacherFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'name_bangla',
        'photo',
        'post',
        'class_teacher_of',
        'department',
        'highest_educational_degree',
        'father_name',
        'mother_name',
        'gender',
        'present_address',
        'permanent_address',
        'email',
        'mobile_number',
        't_shirt_size',
        'blood_group',
        'membership_status',
        'health_condition',
        'is_current',
        'is_deceased',
        'remarks',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            't_shirt_size' => TShirtSize::class,
            'blood_group' => BloodGroup::class,
            'is_current' => 'boolean',
            'is_deceased' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Whether the public page lists this person under current staff (serving and alive).
     */
    public function isCurrentStaff(): bool
    {
        return $this->is_current && ! $this->is_deceased;
    }
}
