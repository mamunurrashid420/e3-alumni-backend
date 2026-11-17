<?php

use App\Services\ConstitutionHtmlSanitizer;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

it('keeps tables, figures and allowed layout attributes', function () {
    $src = Storage::disk('public')->url('constitution/a.webp');
    $html = '<p data-align="center" data-hanging="true">ক) লাইন</p><h4 data-align="right">শিরোনাম</h4>'
        .'<table><thead><tr><th colspan="2">নাম</th></tr></thead><tbody><tr><td>১</td><td>২</td></tr></tbody></table>'
        .'<figure data-size="half"><img src="'.$src.'" alt="ছবি" width="10" height="20" /><figcaption>ক্যাপশন</figcaption></figure>';

    expect(ConstitutionHtmlSanitizer::clean($html))->toBe($html);
});

it('drops scripts, handlers, styles, foreign images and bad attribute values', function () {
    $out = ConstitutionHtmlSanitizer::clean(
        '<p style="color:red" onclick="x()" data-align="justify" data-indent="9">লেখা</p>'
        .'<script>alert(1)</script><img src="https://evil.test/x.png"><figure data-size="huge"><figcaption>c</figcaption></figure>'
    );

    expect($out)->toBe('<p>লেখা</p><figure><figcaption>c</figcaption></figure>');
});

it('drops javascript urls, relative images and class attributes', function () {
    $src = Storage::disk('public')->url('constitution/a.webp');
    $out = ConstitutionHtmlSanitizer::clean(
        '<p class="x"><a href="javascript:alert(1)">link</a></p>'
        .'<img src="javascript:alert(1)"><img src="/storage/other.png"><img src="data:image/png;base64,AAAA">'
        .'<img src="'.$src.'" onerror="x()" class="y" style="z">'
    );

    expect($out)->not->toContain('javascript')
        ->and($out)->not->toContain('other.png')
        ->and($out)->not->toContain('data:')
        ->and($out)->not->toContain('onerror')
        ->and($out)->not->toContain('class')
        ->and($out)->not->toContain('style')
        ->and($out)->toContain('<img src="'.$src.'" />')
        ->and(substr_count($out, '<img'))->toBe(1);
});

it('keeps allowed indent values and the link settings', function () {
    $out = ConstitutionHtmlSanitizer::clean('<p data-indent="2">x</p><p><a href="https://a.test">l</a></p>');

    expect($out)->toContain('<p data-indent="2">x</p>')
        ->and($out)->toContain('rel="noopener noreferrer"')
        ->and($out)->toContain('target="_blank"');
});

it('keeps text from pasted word markup', function () {
    expect(ConstitutionHtmlSanitizer::clean('<div class="MsoNormal"><span style="font-family:Nirmala">সদস্য</span> পদ</div>'))
        ->toBe('সদস্য পদ');
});

it('returns null for empty content but keeps an image-only page', function () {
    $src = Storage::disk('public')->url('constitution/a.webp');
    expect(ConstitutionHtmlSanitizer::clean('<p> </p>'))->toBeNull()
        ->and(ConstitutionHtmlSanitizer::clean(null))->toBeNull()
        ->and(ConstitutionHtmlSanitizer::clean('<figure data-size="full"><img src="'.$src.'"></figure>'))->not->toBeNull()
        ->and(ConstitutionHtmlSanitizer::clean('<table><tbody><tr><td> </td></tr></tbody></table>'))->not->toBeNull();
});

it('drops valueless and empty layout attributes', function () {
    expect(ConstitutionHtmlSanitizer::clean('<p data-align=center data-hanging>x</p>'))->toBe('<p data-align="center">x</p>')
        ->and(ConstitutionHtmlSanitizer::clean('<p data-hanging="">x</p>'))->toBe('<p>x</p>')
        ->and(ConstitutionHtmlSanitizer::clean('<p data-align>x</p>'))->toBe('<p>x</p>')
        ->and(ConstitutionHtmlSanitizer::clean('<figure data-size><figcaption>c</figcaption></figure>'))
        ->toBe('<figure><figcaption>c</figcaption></figure>');
});

it('only keeps images that are plain files directly in the constitution folder', function () {
    $prefix = Storage::disk('public')->url('constitution/');
    $good = $prefix.str_repeat('aB3', 10).'xy.webp';

    foreach (['../../api/user', '%2e%2e/%2e%2e/x', 'a.webp?x=1', 'sub/a.webp', 'a.webp#f', 'a.gif'] as $bad) {
        expect(ConstitutionHtmlSanitizer::clean('<img src="'.$prefix.$bad.'">'))->toBeNull();
    }

    expect(ConstitutionHtmlSanitizer::clean('<img src="'.$good.'">'))->toBe('<img src="'.$good.'" />');
});

it('keeps photos stored under an old app url and points them at the current one', function () {
    Storage::fake('public', ['url' => 'https://new.example/storage']);
    $name = str_repeat('aB3', 10).'xy.webp';
    $current = 'https://new.example/storage/constitution/'.$name;

    foreach (['http://old.example/storage/constitution/'.$name, 'https://new.example/storage/constitution/'.$name, '/storage/constitution/'.$name] as $src) {
        expect(ConstitutionHtmlSanitizer::clean('<figure data-size="full"><img src="'.$src.'" alt="ছবি"></figure>'))
            ->toBe('<figure data-size="full"><img src="'.$current.'" alt="ছবি" /></figure>');
    }
});

it('still drops photos outside the constitution folder whatever the host', function () {
    Storage::fake('public', ['url' => 'https://new.example/storage']);

    foreach ([
        'http://old.example/storage/other/a.webp',
        'http://old.example/evil/storage/constitution/a.webp',
        'http://old.example/storage/constitution/../a.webp',
        'http://old.example/storage/constitution/sub/a.webp',
        'http://old.example/storage/constitution/a.webp?x=1',
        'http://old.example/storage/constitution/a.gif',
        '//evil.test/storage/constitution/a.webp',
        'storage/constitution/a.webp',
    ] as $bad) {
        expect(ConstitutionHtmlSanitizer::clean('<img src="'.$bad.'">'))->toBeNull();
    }
});
