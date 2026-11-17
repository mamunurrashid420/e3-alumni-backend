<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans admin-written constitution page HTML down to an allowlist of tags, tables, figures and layout attributes.
 */
class ConstitutionHtmlSanitizer
{
    /**
     * Longest page content (in characters) that is accepted.
     */
    public const MAX_LENGTH = 200000;

    /**
     * Allowed values per layout attribute; anything else is removed.
     *
     * @var array<string, list<string>>
     */
    private const ATTRIBUTE_VALUES = [
        'data-align' => ['left', 'center', 'right'],
        'data-indent' => ['1', '2', '3'],
        'data-hanging' => ['true'],
        'data-size' => ['full', 'half'],
    ];

    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->forceAttribute('a', 'target', '_blank')
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowRelativeMedias()
            ->allowMediaSchemes(['http', 'https'])
            ->allowElement('figure', ['data-size'])
            ->allowElement('figcaption')
            ->allowElement('p', ['data-align', 'data-indent', 'data-hanging'])
            ->allowElement('h2', ['data-align'])
            ->allowElement('h3', ['data-align'])
            ->allowElement('h4', ['data-align'])
            ->allowElement('th', ['colspan', 'rowspan'])
            ->allowElement('td', ['colspan', 'rowspan'])
            // No byte cap here: Symfony counts bytes and silently truncates (Bangla is 3 bytes per
            // character). Length is enforced in characters by the request's max rule instead.
            ->withMaxInputLength(-1);

        foreach (['br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tr'] as $element) {
            $config = $config->allowElement($element);
        }

        // h4 is allowed here, so it must not be unwrapped like it is for messages.
        foreach (array_diff(MessageHtmlSanitizer::UNWRAPPED_ELEMENTS, ['h4']) as $element) {
            $config = $config->blockElement($element);
        }

        $clean = trim((new HtmlSanitizer($config))->sanitize($html));

        $clean = self::pointImagesAtCurrentUrl($clean);

        $clean = preg_replace_callback(
            '/ (data-align|data-indent|data-hanging|data-size)(?:="([^"]*)")?(?=[\s\/>])/',
            fn (array $match): string => in_array($match[2] ?? '', self::ATTRIBUTE_VALUES[$match[1]], true) ? $match[0] : '',
            $clean
        ) ?? '';

        $clean = trim($clean);

        $visibleText = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $hasStructure = stripos($clean, '<img') !== false || stripos($clean, '<table') !== false;
        if (! $hasStructure && trim($visibleText, " \t\n\r\0\x0B\u{00A0}") === '') {
            return null;
        }

        return $clean;
    }

    /**
     * Keeps only photos stored directly in our constitution folder and points each at the current public URL.
     *
     * A src is matched by its path, not its host, so content saved under an earlier APP_URL (another domain,
     * http instead of https) keeps its photos; every kept src is rewritten to the current disk URL, so the
     * output never points anywhere else. Any other image is removed.
     */
    public static function pointImagesAtCurrentUrl(string $html): string
    {
        $mediaPrefix = Storage::disk('public')->url('constitution/');
        $prefixPath = (string) parse_url($mediaPrefix, PHP_URL_PATH);

        return preg_replace_callback('/<img\b[^>]*>/i', function (array $match) use ($mediaPrefix, $prefixPath): string {
            if (preg_match('/\ssrc="([^"]*)"/', $match[0], $src) !== 1) {
                return '';
            }

            $value = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('#^(?:https?://[^/?\#]+)?(/[^?\#]*)\z#i', $value, $url) !== 1 || ! str_starts_with($url[1], $prefixPath)) {
                return '';
            }

            $name = substr($url[1], strlen($prefixPath));
            if (preg_match('/^[A-Za-z0-9]+\.(jpe?g|png|webp)\z/', $name) !== 1) {
                return '';
            }

            $current = ' src="'.htmlspecialchars($mediaPrefix.$name, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"';

            return preg_replace_callback('/\ssrc="[^"]*"/', fn (): string => $current, $match[0], 1) ?? '';
        }, $html) ?? '';
    }
}
