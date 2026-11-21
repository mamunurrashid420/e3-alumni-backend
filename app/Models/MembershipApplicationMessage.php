<?php

namespace App\Models;

use App\Enums\ApplicantMessageKind;
use App\Enums\MessageDeliveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message an admin sent to a membership applicant by SMS and email, with how each channel went.
 */
class MembershipApplicationMessage extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'membership_application_id',
        'kind',
        'body',
        'sms_status',
        'email_status',
        'sent_by',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ApplicantMessageKind::class,
            'sms_status' => MessageDeliveryStatus::class,
            'email_status' => MessageDeliveryStatus::class,
        ];
    }

    /**
     * @return BelongsTo<MembershipApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(MembershipApplication::class, 'membership_application_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
