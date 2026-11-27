<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans rich text (leadership messages, program details) down to a small allowlist of formatting tags.
 */
class MessageHtmlSanitizer
{
    /**
     * Longest message (in characters) that is accepted as input and stored after cleaning.
     */
    public const MAX_LENGTH = 20000;

    /**
     * Elements whose tag is removed but whose text is kept (common in text pasted from Word or Google Docs).
     *
     * @var list<string>
     */
    public const UNWRAPPED_ELEMENTS = [
        'span', 'font', 'div', 'section', 'article', 'header', 'footer', 'main', 'small', 'big',
        'sup', 'sub', 'mark', 's', 'strike', 'del', 'ins', 'code', 'pre', 'h1', 'h4', 'h5', 'h6',
        'center', 'label', 'abbr', 'cite', 'q', 'dl', 'dt', 'dd',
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
            // No byte cap here: Symfony counts bytes and silently truncates (Bangla is 3 bytes per
            // character). Length is enforced in characters by the request's max:20000 rule instead.
            ->withMaxInputLength(-1);

        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote'] as $element) {
            $config = $config->allowElement($element);
        }

        foreach (self::UNWRAPPED_ELEMENTS as $element) {
            $config = $config->blockElement($element);
        }

        $clean = trim((new HtmlSanitizer($config))->sanitize($html));

        $visibleText = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (trim($visibleText, " \t\n\r\0\x0B\u{00A0}") === '') {
            return null;
        }

        return $clean;
    }
}
