<?php

namespace App\Models;

use Database\Factories\MemberTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberType extends Model
{
    /** @use HasFactory<MemberTypeFactory> */
    use HasFactory;

    public const PRESIDENT = 'President';

    public const SECRETARY_GENERAL = 'Secretary General';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * Whether holders of this post sign membership certificates.
     */
    public function isSignatoryPost(): bool
    {
        return in_array($this->name, [self::PRESIDENT, self::SECRETARY_GENERAL], true);
    }

    /**
     * Get the users that have this secondary member type.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'secondary_member_type_id');
    }
}
