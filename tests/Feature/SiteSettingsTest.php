<?php

use App\Models\SiteSetting;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// --- Public read ---

it('returns defaults when nothing is stored', function () {
    $response = $this->getJson('/api/site-settings');

    $response->assertOk()
        ->assertJsonPath('data.notice_ticker.speed', 80)
        ->assertJsonPath('data.payment.bkash_number', '01686787972')
        ->assertJsonPath('data.payment.bank_account_number', '0304602002059')
        ->assertJsonPath('data.leadership.president.name', 'Major (Rtd.) Md. Rustom Ali')
        ->assertJsonPath('data.leadership.secretary_general.message_html', null)
        ->assertJsonPath('data.leadership.president.photo_url', null)
        ->assertJsonPath('data.social.facebook_url', null);

    expect($response->json('data.leadership.president.message_html'))->toStartWith('<p>It is my great honor');
    expect($response->json('data'))->not->toHaveKey('batch_years');
});

it('returns stored values over defaults', function () {
    SiteSetting::create(['key' => 'payment.bkash_number', 'value' => '01700000000']);
    app(SiteSettings::class)->forgetCache();

    $this->getJson('/api/site-settings')
        ->assertOk()
        ->assertJsonPath('data.payment.bkash_number', '01700000000')
        ->assertJsonPath('data.payment.bank_name', 'Sonali Bank PLC');
});

it('is public', function () {
    $this->getJson('/api/site-settings')->assertOk();
});

it('outputs photo urls instead of paths', function () {
    SiteSetting::create(['key' => 'leadership.president.photo', 'value' => 'site-settings/p.jpg']);
    app(SiteSettings::class)->forgetCache();

    $response = $this->getJson('/api/site-settings')->assertOk();

    expect($response->json('data.leadership.president.photo_url'))->toEndWith('/storage/site-settings/p.jpg');
    expect($response->json('data.leadership.president'))->not->toHaveKey('photo');
});
