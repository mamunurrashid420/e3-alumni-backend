<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\MembershipApplicationStatus;
use App\Enums\StudentshipProofType;
use App\Enums\TShirtSize;
use App\PrimaryMemberType;
use Database\Factories\MembershipApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipApplication extends Model
{
    /** @use HasFactory<MembershipApplicationFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'membership_type',
        'full_name',
        'name_bangla',
        'father_name',
        'mother_name',
        'gender',
        'jsc_year',
        'ssc_year',
        'studentship_proof_type',
        'studentship_proof_file',
        'highest_educational_degree',
        'present_address',
        'permanent_address',
        'email',
        'mobile_number',
        'lives_abroad',
        'foreign_phone',
        'profession',
        'designation',
        'institute_name',
        't_shirt_size',
        'blood_group',
        'comments',
        'entry_fee',
        'yearly_fee',
        'payment_years',
        'payment_method',
        'total_paid_amount',
        'receipt_file',
        'photo',
        'signature',
        'status',
        'approved_by',
        'approved_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'membership_type' => PrimaryMemberType::class,
            'gender' => Gender::class,
            'studentship_proof_type' => StudentshipProofType::class,
            't_shirt_size' => TShirtSize::class,
            'blood_group' => BloodGroup::class,
            'status' => MembershipApplicationStatus::class,
            'entry_fee' => 'decimal:2',
            'yearly_fee' => 'decimal:2',
            'total_paid_amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'lives_abroad' => 'boolean',
        ];
    }

    /**
     * Get the user who approved this application.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Messages admins sent to the applicant, newest first.
     *
     * @return HasMany<MembershipApplicationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MembershipApplicationMessage::class)->latest()->latest('id');
    }

    /**
     * Scope a query to only include pending applications.
     */
    public function scopePending($query)
    {
        return $query->where('status', MembershipApplicationStatus::Pending->value);
    }

    /**
     * Scope a query to only include approved applications.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', MembershipApplicationStatus::Approved->value);
    }

    /**
     * Scope a query to only include rejected applications.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', MembershipApplicationStatus::Rejected->value);
    }

    /**
     * Get the URL for the studentship proof file.
     */
    public function getStudentshipProofFileUrlAttribute(): ?string
    {
        if (! $this->studentship_proof_file) {
            return null;
        }

        // Use API route for secure file serving
        $baseUrl = config('app.url');

        return "{$baseUrl}/api/membership-applications/{$this->id}/studentship-proof";
    }

    /**
     * Get the URL for the receipt file.
     */
    public function getReceiptFileUrlAttribute(): ?string
    {
        if (! $this->receipt_file) {
            return null;
        }

        // Use API route for secure file serving
        $baseUrl = config('app.url');

        return "{$baseUrl}/api/membership-applications/{$this->id}/receipt";
    }

    /**
     * Get the URL for the photo file.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo) {
            return null;
        }

        // Use API route for secure file serving
        $baseUrl = config('app.url');

        return "{$baseUrl}/api/membership-applications/{$this->id}/photo";
    }

    /**
     * Get the URL for the signature file.
     */
    public function getSignatureUrlAttribute(): ?string
    {
        if (! $this->signature) {
            return null;
        }

        // Use API route for secure file serving
        $baseUrl = config('app.url');

        return "{$baseUrl}/api/membership-applications/{$this->id}/signature";
    }
}
