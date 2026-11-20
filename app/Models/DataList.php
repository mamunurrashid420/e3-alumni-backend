<?php

namespace App\Models;

use Database\Factories\DataListFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An admin-built list (Hospitals, Ambulances, Library…): its columns are defined by admins and each row stores its
 * values by column key. The slug is fixed at creation so links survive a rename.
 */
class DataList extends Model
{
    /** @use HasFactory<DataListFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'group',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<DataListColumn, $this>
     */
    public function columns(): HasMany
    {
        return $this->hasMany(DataListColumn::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<DataListRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(DataListRow::class);
    }

    /**
     * A URL slug for a new list, unique among lists ("hospitals", "hospitals-2"…).
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 100, '') ?: 'list';
        $slug = $base;
        for ($n = 2; self::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /**
     * A storage key for a new column, unique within this list. Keys never change, so renaming a column keeps its
     * values.
     */
    public function uniqueColumnKey(string $label): string
    {
        $base = Str::limit(Str::slug($label, '_'), 60, '') ?: 'column';
        $taken = $this->columns()->pluck('key')->all();
        $key = $base;
        for ($n = 2; in_array($key, $taken, true); $n++) {
            $key = $base.'_'.$n;
        }

        return $key;
    }
}
