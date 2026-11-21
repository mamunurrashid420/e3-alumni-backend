<?php

namespace App\Models;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'member_id',
        'name',
        'address',
        'mobile_number',
        'payment_purpose',
        'payment_purpose_details',
        'payment_method',
        'payment_amount',
        'remarks',
        'payment_proof_file',
        'receipt_file',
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
            'payment_purpose' => PaymentPurpose::class,
            'payment_amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    /**
     * The purpose label, followed by the payer's description when there is one.
     */
    public function purposeDescription(): string
    {
        if (! $this->payment_purpose) {
            return 'N/A';
        }

        $label = $this->payment_purpose->label();

        return filled($this->payment_purpose_details)
            ? "{$label}: {$this->payment_purpose_details}"
            : $label;
    }

    /**
     * Get the user who approved this payment.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Scope a query to only include pending payments.
     */
    public function scopePending($query)
    {
        return $query->where('status', PaymentStatus::Pending->value);
    }

    /**
     * Scope a query to only include approved payments.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', PaymentStatus::Approved->value);
    }

    /**
     * Scope a query to only include rejected payments.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', PaymentStatus::Rejected->value);
    }

    /**
     * Get the URL for the payment proof file.
     */
    public function getPaymentProofFileUrlAttribute(): ?string
    {
        if (! $this->payment_proof_file) {
            return null;
        }

        // Use API route for secure file serving
        $baseUrl = config('app.url');

        return "{$baseUrl}/api/payments/{$this->id}/proof";
    }

    /**
     * The member this payment was made for, matched by member ID (null for non-member payments).
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id', 'member_id');
    }

    /**
     * Whether the payment-approved SMS should go out: not when the member lives abroad (email only).
     */
    public function receivesSms(): bool
    {
        return $this->member?->receivesSms() ?? true;
    }

    /**
     * Route notifications for the SMS channel (payee mobile number).
     */
    public function routeNotificationForSms(): ?string
    {
        return $this->mobile_number;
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

        return "{$baseUrl}/api/payments/{$this->id}/receipt";
    }
}
