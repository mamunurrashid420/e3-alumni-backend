<?php

use App\Models\SiteSetting;
use App\Models\SiteSettingChange;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

// --- Public read ---

it('returns defaults when nothing is stored', function () {
    $response = $this->getJson('/api/site-settings');

    $response->assertOk()
        ->assertJsonPath('data.notice_ticker.speed', 80)
        ->assertJsonPath('data.payment.bkash_number', '01686787972')
        ->assertJsonPath('data.payment.bank_account_number', '0304602002059')
        ->assertJsonPath('data.leadership.president.name', 'Major (Rtd.) Md. Rustom Ali')
        ->assertJsonPath('data.leadership.secretary_general.name', 'Md. Mostafijur Rahman Nanna')
        ->assertJsonPath('data.leadership.secretary_general.closing', 'Warm regards,')
        ->assertJsonPath('data.leadership.president.photo_url', null)
        ->assertJsonPath('data.social.facebook_url', null);

    expect($response->json('data.leadership.president.message_html'))->toStartWith('<p>It is my great honor');
    expect($response->json('data.leadership.secretary_general.message_html'))->toStartWith('<p>The Alumni Association serves as a strong');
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

// --- Admin update ---

it('lets a super admin update one section', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['payment' => ['bkash_number' => '01711111111']])
        ->assertOk()
        ->assertJsonPath('data.payment.bkash_number', '01711111111')
        ->assertJsonPath('changed', ['payment.bkash_number']);

    $this->getJson('/api/site-settings')->assertJsonPath('data.payment.bkash_number', '01711111111');
});

it('accepts multipart updates sent as post with _method put', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->post('/api/site-settings', ['_method' => 'PUT', 'footer' => ['sponsor_line' => 'Sponsored by X']], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.footer.sponsor_line', 'Sponsored by X');
});

it('stores a cleared field as null', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['payment' => ['bkash_number' => '']])
        ->assertOk()
        ->assertJsonPath('data.payment.bkash_number', null);
});

it('rejects members and guests', function () {
    $member = User::factory()->member()->create();

    $this->actingAs($member, 'sanctum')->putJson('/api/site-settings', ['payment' => ['bkash_number' => '1']])->assertForbidden();
    $this->actingAs($member, 'sanctum')->getJson('/api/site-settings/changes')->assertForbidden();

    app('auth')->forgetGuards();

    $this->putJson('/api/site-settings', ['payment' => ['bkash_number' => '1']])->assertUnauthorized();
    $this->getJson('/api/site-settings/changes')->assertUnauthorized();
});

it('validates fields', function (array|Closure $payload, string $errorKey) {
    $admin = User::factory()->superAdmin()->create();
    $payload = $payload instanceof Closure ? $payload() : $payload;

    $this->actingAs($admin, 'sanctum')
        ->post('/api/site-settings', $payload, ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$errorKey]);
})->with([
    'bad url' => [['social' => ['facebook_url' => 'not a url']], 'social.facebook_url'],
    'javascript url' => [['social' => ['facebook_url' => 'javascript:alert(1)']], 'social.facebook_url'],
    'speed too high' => [['notice_ticker' => ['speed' => 500]], 'notice_ticker.speed'],
    'speed cleared' => [['notice_ticker' => ['speed' => '']], 'notice_ticker.speed'],
    'sponsor line too long' => [['footer' => ['sponsor_line' => str_repeat('a', 201)]], 'footer.sponsor_line'],
    'pdf photo' => [fn () => ['leadership' => ['president' => ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]], 'leadership.president.photo'],
]);

it('strips disallowed html from messages', function () {
    $admin = User::factory()->superAdmin()->create();
    $dirty = '<p style="color:red" class="x">Hello <span>there</span><script>alert(1)</script> <a href="javascript:alert(1)" onclick="x()">bad</a> <a href="https://example.com">ok</a><img src=x></p>';

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['leadership' => ['president' => ['message_html' => $dirty]]])
        ->assertOk();

    $stored = app(SiteSettings::class)->get('leadership.president.message_html');

    expect($stored)
        ->toContain('Hello there')
        ->toContain('<a href="https://example.com" rel="noopener noreferrer" target="_blank">ok</a>')
        ->not->toContain('script')
        ->not->toContain('style=')
        ->not->toContain('class=')
        ->not->toContain('onclick')
        ->not->toContain('javascript:')
        ->not->toContain('<img')
        ->not->toContain('<span');
});

it('keeps allowed formatting in messages', function () {
    $admin = User::factory()->superAdmin()->create();
    $html = '<h2>Title</h2><p><strong>Bold</strong> <em>it</em> <u>u</u></p><ul><li>One</li></ul><ol><li>Two</li></ol><blockquote><p>Quote</p></blockquote>';

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['leadership' => ['president' => ['message_html' => $html]]])
        ->assertOk()
        ->assertJsonPath('data.leadership.president.message_html', $html);
});

it('keeps a long bangla message whole', function () {
    $admin = User::factory()->superAdmin()->create();
    $html = '<p>'.str_repeat('অ', 7000).'</p>';

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['leadership' => ['president' => ['message_html' => $html]]])
        ->assertOk();

    expect(app(SiteSettings::class)->get('leadership.president.message_html'))->toBe($html);
});

it('serves new setting keys even when an older settings cache exists', function () {
    $admin = User::factory()->superAdmin()->create();
    // A cache written before `social.youtube_url` existed (e.g. by the previous deploy).
    Cache::forever('site_settings', collect(SiteSettings::definitions())
        ->except('social.youtube_url')
        ->map(fn (array $definition): mixed => $definition['default'])
        ->all());

    $this->getJson('/api/site-settings')->assertOk()->assertJsonPath('data.social.youtube_url', null);
    expect($this->getJson('/api/site-settings')->json('data.social'))->toHaveKey('youtube_url');

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['social' => ['youtube_url' => 'https://youtube.com/x']])
        ->assertOk()
        ->assertJsonPath('data.social.youtube_url', 'https://youtube.com/x');
});

it('stores an empty message as null', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['leadership' => ['secretary_general' => ['message_html' => '<p></p>']]])
        ->assertOk()
        ->assertJsonPath('data.leadership.secretary_general.message_html', null);
});

it('replaces and removes photos', function () {
    $admin = User::factory()->superAdmin()->create();
    $send = fn (array $president) => $this->actingAs($admin, 'sanctum')
        ->post('/api/site-settings', ['_method' => 'PUT', 'leadership' => ['president' => $president]], ['Accept' => 'application/json']);

    $send(['photo' => UploadedFile::fake()->image('one.jpg')])->assertOk();
    $first = app(SiteSettings::class)->get('leadership.president.photo');
    expect($first)->toStartWith('site-settings/');
    Storage::disk('public')->assertExists($first);

    $response = $send(['photo' => UploadedFile::fake()->image('two.png')])->assertOk();
    $second = app(SiteSettings::class)->get('leadership.president.photo');
    expect($response->json('data.leadership.president.photo_url'))->toEndWith($second);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $send(['remove_photo' => '1'])->assertOk()->assertJsonPath('data.leadership.president.photo_url', null);
    Storage::disk('public')->assertMissing($second);

    $send(['remove_photo' => '1'])->assertOk();
});

it('has no bkash qr until one is uploaded, and can replace and remove it', function () {
    $this->getJson('/api/site-settings')->assertOk()->assertJsonPath('data.payment.bkash_qr_url', null);

    $admin = User::factory()->superAdmin()->create();
    $send = fn (array $payment) => $this->actingAs($admin, 'sanctum')
        ->post('/api/site-settings', ['_method' => 'PUT', 'payment' => $payment], ['Accept' => 'application/json']);

    $send(['bkash_qr' => UploadedFile::fake()->image('qr.png')])->assertOk()->assertJsonPath('changed', ['payment.bkash_qr']);
    $first = app(SiteSettings::class)->get('payment.bkash_qr');
    Storage::disk('public')->assertExists($first);
    expect($this->getJson('/api/site-settings')->json('data.payment.bkash_qr_url'))->toEndWith($first);
    expect($this->getJson('/api/site-settings')->json('data.payment'))->not->toHaveKey('bkash_qr');

    // Saving only the text fields keeps the picture.
    $send(['bkash_number' => '01711111111'])->assertOk();
    Storage::disk('public')->assertExists($first);

    $send(['remove_bkash_qr' => '1'])->assertOk()->assertJsonPath('data.payment.bkash_qr_url', null);
    Storage::disk('public')->assertMissing($first);

    $send(['bkash_qr' => UploadedFile::fake()->create('qr.pdf', 10, 'application/pdf')])
        ->assertUnprocessable()->assertJsonValidationErrors('payment.bkash_qr');
});

it('logs only changed keys with old and new values', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['payment' => ['bkash_number' => '01799999999', 'bank_name' => 'Sonali Bank PLC']])
        ->assertOk()
        ->assertJsonPath('changed', ['payment.bkash_number']);

    expect(SiteSettingChange::count())->toBe(1);
    $change = SiteSettingChange::first();
    expect($change->key)->toBe('payment.bkash_number')
        ->and($change->old_value)->toBe('01686787972')
        ->and($change->new_value)->toBe('01799999999')
        ->and($change->user_id)->toBe($admin->id);
});

it('lists changes for a prefix newest first', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin, 'sanctum');

    $this->putJson('/api/site-settings', ['payment' => ['bkash_number' => '01711111111']])->assertOk();
    $this->putJson('/api/site-settings', ['payment' => ['bank_name' => 'Other Bank']])->assertOk();
    $this->putJson('/api/site-settings', ['social' => ['facebook_url' => 'https://facebook.com/x']])->assertOk();

    $this->getJson('/api/site-settings/changes?prefix=payment.')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.key', 'payment.bank_name')
        ->assertJsonPath('data.0.old_value', 'Sonali Bank PLC')
        ->assertJsonPath('data.0.new_value', 'Other Bank')
        ->assertJsonPath('data.0.changed_by.name', $admin->name)
        ->assertJsonPath('data.1.key', 'payment.bkash_number')
        ->assertJsonStructure(['data' => [['id', 'key', 'old_value', 'new_value', 'changed_by', 'created_at']], 'meta', 'links']);
});

it('rejects a message that is longer than 20000 characters after cleaning', function () {
    $admin = User::factory()->superAdmin()->create();
    // 20,000 characters as sent; the sanitizer re-encodes each quote as an entity, so the cleaned HTML is longer.
    $html = '<p>'.str_repeat('"', 20000 - 7).'</p>';

    $this->actingAs($admin, 'sanctum')
        ->putJson('/api/site-settings', ['leadership' => ['president' => ['message_html' => $html]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['leadership.president.message_html']);

    expect(app(SiteSettings::class)->get('leadership.president.message_html'))->toStartWith('<p>It is my great honor');
});
