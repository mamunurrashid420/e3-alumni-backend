<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\ScholarshipApplicationStatus;
use Database\Factories\ScholarshipApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScholarshipApplication extends Model
{
    /** @use HasFactory<ScholarshipApplicationFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'scholarship_id',
        'applicant_name',
        'applicant_email',
        'applicant_phone',
        'applicant_address',
        'class_or_grade',
        'school_name',
        'parent_or_guardian_name',
        'eiin',
        'father_name',
        'mother_name',
        'date_of_birth',
        'gender',
        'photo',
        'academic_proof_file',
        'other_document_file',
        'statement',
        'applicant_signature',
        'user_id',
        'status',
        'approved_by',
        'approved_at',
        'rejected_reason',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ScholarshipApplicationStatus::class,
            'approved_at' => 'datetime',
            'date_of_birth' => 'date',
            'gender' => Gender::class,
            'roll_number' => 'integer',
        ];
    }

    /**
     * Get the scholarship.
     */
    public function scholarship(): BelongsTo
    {
        return $this->belongsTo(Scholarship::class);
    }

    /**
     * Get the user who submitted (if logged in).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who approved this application.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Scope a query to only include pending applications.
     */
    public function scopePending($query)
    {
        return $query->where('status', ScholarshipApplicationStatus::Pending);
    }
}
