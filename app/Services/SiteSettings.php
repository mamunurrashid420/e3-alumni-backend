<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\SiteSettingChange;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Admin-editable site settings stored as key/value rows. This class is the only source of defaults.
 */
class SiteSettings
{
    /** Holds the stored rows only (the old `site_settings` key held merged values and is ignored). */
    private const CACHE_KEY = 'site_settings.stored';

    /**
     * Every setting key with its kind, default and validation rules.
     *
     * @return array<string, array{default: mixed, kind: 'text'|'html'|'image'|'integer'|'url', rules: list<mixed>}>
     */
    public static function definitions(): array
    {
        $text = ['nullable', 'string', 'max:120'];
        $html = ['nullable', 'string', 'max:'.MessageHtmlSanitizer::MAX_LENGTH];
        $image = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        $url = ['nullable', 'url:http,https', 'max:255'];

        return [
            'leadership.president.name' => ['kind' => 'text', 'default' => 'Major (Rtd.) Md. Rustom Ali', 'rules' => $text],
            'leadership.president.title' => ['kind' => 'text', 'default' => 'President', 'rules' => $text],
            'leadership.president.closing' => ['kind' => 'text', 'default' => 'With best wishes,', 'rules' => $text],
            'leadership.president.message_html' => ['kind' => 'html', 'default' => self::presidentMessageDefault(), 'rules' => $html],
            'leadership.president.photo' => ['kind' => 'image', 'default' => null, 'rules' => $image],
            'leadership.secretary_general.name' => ['kind' => 'text', 'default' => 'Md. Mostafijur Rahman Nanna', 'rules' => $text],
            'leadership.secretary_general.title' => ['kind' => 'text', 'default' => 'Secretary General', 'rules' => $text],
            'leadership.secretary_general.closing' => ['kind' => 'text', 'default' => 'Warm regards,', 'rules' => $text],
            'leadership.secretary_general.message_html' => ['kind' => 'html', 'default' => self::secretaryGeneralMessageDefault(), 'rules' => $html],
            'leadership.secretary_general.photo' => ['kind' => 'image', 'default' => null, 'rules' => $image],
            'notice_ticker.speed' => ['kind' => 'integer', 'default' => 80, 'rules' => ['integer', 'min:20', 'max:200']],
            'payment.bkash_number' => ['kind' => 'text', 'default' => '01686787972', 'rules' => ['nullable', 'string', 'max:20']],
            'payment.bkash_qr' => ['kind' => 'image', 'default' => null, 'rules' => $image],
            'payment.bank_name' => ['kind' => 'text', 'default' => 'Sonali Bank PLC', 'rules' => $text],
            'payment.bank_branch' => ['kind' => 'text', 'default' => 'Barisal Corporate Branch, Barisal', 'rules' => $text],
            'payment.bank_account_name' => ['kind' => 'text', 'default' => 'Jahapur Secondary School Alumni Association', 'rules' => $text],
            'payment.bank_account_number' => ['kind' => 'text', 'default' => '0304602002059', 'rules' => $text],
            'footer.sponsor_line' => ['kind' => 'text', 'default' => null, 'rules' => ['nullable', 'string', 'max:200']],
            'social.facebook_url' => ['kind' => 'url', 'default' => null, 'rules' => $url],
            'social.linkedin_url' => ['kind' => 'url', 'default' => null, 'rules' => $url],
            'social.youtube_url' => ['kind' => 'url', 'default' => null, 'rules' => $url],
            'social.twitter_url' => ['kind' => 'url', 'default' => null, 'rules' => $url],
        ];
    }

    /**
     * All settings as a flat key => value map, stored values over defaults.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        // Only the stored rows are cached; defaults are merged on every read, so a deploy that adds,
        // removes or changes a key in definitions() takes effect without clearing the cache.
        $stored = Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => SiteSetting::query()->pluck('value', 'key')->all(),
        );
        $values = [];

        foreach (self::definitions() as $key => $definition) {
            $values[$key] = array_key_exists($key, $stored) ? $stored[$key] : $definition['default'];
        }

        return $values;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Settings as nested groups for the API, with image paths turned into `<name>_url` URLs.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        $definitions = self::definitions();
        $nested = [];

        foreach ($this->all() as $key => $value) {
            if ($definitions[$key]['kind'] === 'image') {
                Arr::set($nested, $key.'_url', $value ? Storage::disk('public')->url($value) : null);

                continue;
            }

            Arr::set($nested, $key, $value);
        }

        return $nested;
    }

    /**
     * Save the given flat key => value pairs, logging one change row per key whose value changed.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> the keys that changed
     */
    public function update(array $values, User $by): array
    {
        $definitions = self::definitions();
        $current = $this->all();
        $changed = [];

        DB::transaction(function () use ($values, $by, $definitions, $current, &$changed): void {
            foreach ($values as $key => $value) {
                if (! isset($definitions[$key])) {
                    continue;
                }

                if ($definitions[$key]['kind'] === 'integer' && $value !== null) {
                    $value = (int) $value;
                }

                if ($current[$key] === $value) {
                    continue;
                }

                SiteSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
                SiteSettingChange::create([
                    'key' => $key,
                    'old_value' => $current[$key],
                    'new_value' => $value,
                    'user_id' => $by->id,
                ]);

                $changed[] = $key;
            }
        });

        $this->forgetCache();

        return $changed;
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Today's President message, used until an admin edits it.
     */
    private static function presidentMessageDefault(): string
    {
        $paragraphs = [
            'It is my great honor and pleasure to welcome you to the Alumni Association of our esteemed School. This association stands as a testament to the enduring bond shared by our alumni and their lifelong connection to the institution that shaped their academic and personal journeys.',
            'The Alumni Association plays a vital role in strengthening relationships among former students, supporting current learners, and contributing to the continued growth and reputation of our institution. Through various academic, professional, and social initiatives, we strive to create opportunities for collaboration, mentorship, and meaningful engagement.',
            'I sincerely thank our respected teachers, advisors, alumni members, and the executive committee for their dedication, commitment, and tireless efforts. Your support and active participation are the foundation of our success and progress.',
            'As we look to the future, our vision is to build a vibrant, inclusive, and forward-looking alumni community that adds value to both its members and the institution. I encourage all alumni to stay connected, share their experiences, and contribute their ideas as we move ahead together.',
            'Let us continue to uphold the values, traditions, and excellence of our institution and work collectively towards a stronger and brighter future.',
        ];

        return implode('', array_map(fn (string $paragraph): string => '<p>'.$paragraph.'</p>', $paragraphs));
    }

    /**
     * Today's Secretary General message (from the old /about/secretary page), used until an admin edits it.
     */
    private static function secretaryGeneralMessageDefault(): string
    {
        $paragraphs = [
            'The Alumni Association serves as a strong and enduring bond among the ex-students of our beloved school. It provides a common platform where former students can reconnect with their roots while contributing meaningfully to the growth and development of both the school and its future generations.',
            'Our mission is to strengthen communication and collaboration among alumni, support current students in their academic and career development, and actively participate in the overall progress of the institution. To achieve these goals, the Alumni Association regularly organizes educational, professional, and social initiatives.',
            'I would like to express my sincere gratitude to our respected teachers, advisors, and all members of the Alumni Association for their guidance, dedication, and continued support. Your active involvement is the true strength and inspiration behind our organization.',
            'Looking ahead, we aspire to build a more dynamic, inclusive, and impactful Alumni Association. Your valuable suggestions, cooperation, and participation will play a vital role in shaping our future endeavors.',
            'Let us move forward together to uphold the values, heritage, and reputation of our school.',
        ];

        return implode('', array_map(fn (string $paragraph): string => '<p>'.$paragraph.'</p>', $paragraphs));
    }
}
