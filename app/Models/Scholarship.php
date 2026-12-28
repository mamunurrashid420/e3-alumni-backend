<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scholarship extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'description',
        'category',
        'is_active',
        'sort_order',
        'has_admit_card',
        'exam_title',
        'exam_centre',
        'exam_year',
        'exam_date',
        'exam_subjects',
        'exam_instructions',
        'results_published_on',
        'convener_name',
        'convener_signature',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'has_admit_card' => 'boolean',
            'exam_year' => 'integer',
            'exam_date' => 'date',
            'exam_subjects' => 'array',
            'results_published_on' => 'date',
        ];
    }

    /**
     * Get the scholarship applications.
     */
    public function scholarshipApplications(): HasMany
    {
        return $this->hasMany(ScholarshipApplication::class);
    }
}
