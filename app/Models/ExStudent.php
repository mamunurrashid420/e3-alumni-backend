<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\TShirtSize;
use Database\Factories\ExStudentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A former student typed in by an admin for the batch-wise list. When linked to a member, the list shows the
 * member's live details instead of the typed ones; health, deceased and remarks always come from this row and
 * never touch the member account.
 */
class ExStudent extends Model
{
    /** @use HasFactory<ExStudentFactory> */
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
        'father_name',
        'mother_name',
        'gender',
        'ssc_year',
        'jsc_year',
        'highest_educational_degree',
        'present_address',
        'permanent_address',
        'email',
        'mobile_number',
        'profession',
        'designation',
        'institute_name',
        't_shirt_size',
        'blood_group',
        'health_condition',
        'is_deceased',
        'remarks',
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
            'ssc_year' => 'integer',
            'jsc_year' => 'integer',
            'is_deceased' => 'boolean',
        ];
    }

    /**
     * The member this ex-student is linked to, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Batch year by the members' rule: SSC year, otherwise JSC year.
     */
    public function batchYear(): ?int
    {
        return $this->ssc_year ?? $this->jsc_year;
    }
}
