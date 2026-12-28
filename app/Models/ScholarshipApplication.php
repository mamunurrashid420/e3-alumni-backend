<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\ScholarshipApplicationStatus;
use Database\Factories\ScholarshipApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            'certificate_serial' => 'integer',
            'admit_card_sms_sent_at' => 'datetime',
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
     * Whether an admit card can be issued: approved, with a roll number, for a scholarship that has an exam.
     */
    public function hasAdmitCard(): bool
    {
        return $this->status === ScholarshipApplicationStatus::Approved
            && $this->roll_number !== null
            && $this->scholarship?->has_admit_card === true;
    }

    /**
     * The unguessable code in this applicant's admit card link, created on first use and then kept.
     */
    public function ensureAdmitCardToken(): string
    {
        if ($this->admit_card_token === null) {
            $this->admit_card_token = Str::random(20);
            $this->save();
        }

        return $this->admit_card_token;
    }

    /**
     * Advisory lock key that serialises roll number assignment.
     */
    public const ROLL_NUMBER_LOCK = 730_100;

    /**
     * Give this application the next roll number from the counter shared by all scholarships.
     *
     * Does nothing when it already has one. Must run inside a database transaction.
     */
    public function assignNextRollNumber(): void
    {
        if ($this->roll_number !== null) {
            return;
        }

        DB::select('select pg_advisory_xact_lock(?)', [self::ROLL_NUMBER_LOCK]);

        $this->roll_number = (int) static::query()->max('roll_number') + 1;
        $this->save();
    }

    /**
     * Advisory lock key that serialises certificate serial assignment.
     */
    public const CERTIFICATE_SERIAL_LOCK = 730_200;

    /**
     * Give this application the next certificate serial from the counter shared by all scholarships.
     *
     * Keeps an existing serial so a winner who is unmarked and marked again gets the same number.
     * Must run inside a database transaction.
     */
    public function assignCertificateSerialIfMissing(): void
    {
        if ($this->certificate_serial !== null) {
            return;
        }

        DB::select('select pg_advisory_xact_lock(?)', [self::CERTIFICATE_SERIAL_LOCK]);

        $this->certificate_serial = (int) static::query()->max('certificate_serial') + 1;
        $this->save();
    }

    /**
     * Scope a query to only include pending applications.
     */
    public function scopePending($query)
    {
        return $query->where('status', ScholarshipApplicationStatus::Pending);
    }
}
