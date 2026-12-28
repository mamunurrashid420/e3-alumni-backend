<?php

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentApprovedSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

it('sends sms to payee when payment is approved', function () {
    Notification::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $payment = Payment::create([
        'member_id' => null,
        'name' => 'Test Payee',
        'address' => 'Test Address',
        'mobile_number' => '01700000001',
        'payment_purpose' => PaymentPurpose::YearlySubscriptionGeneralMember,
        'payment_method' => 'BANK_TRANSFER',
        'payment_amount' => 500.00,
        'status' => PaymentStatus::Pending,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/payments/{$payment->id}/approve")
        ->assertSuccessful();

    Notification::assertSentTo($payment, PaymentApprovedSms::class);
});

it('does not send sms when payment has no mobile number', function () {
    Notification::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $payment = Payment::create([
        'member_id' => null,
        'name' => 'Test Payee',
        'address' => 'Test Address',
        'mobile_number' => '',
        'payment_purpose' => PaymentPurpose::Donations,
        'payment_method' => 'BANK_TRANSFER',
        'payment_amount' => 1000.00,
        'status' => PaymentStatus::Pending,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/payments/{$payment->id}/approve")
        ->assertSuccessful();

    Notification::assertNotSentTo($payment, PaymentApprovedSms::class);
});

it('returns total approved amount for super admin', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    Payment::create([
        'member_id' => null,
        'name' => 'A',
        'address' => 'Addr',
        'mobile_number' => '01700000001',
        'payment_purpose' => PaymentPurpose::YearlySubscriptionGeneralMember,
        'payment_method' => 'BANK_TRANSFER',
        'payment_amount' => 500.00,
        'status' => PaymentStatus::Approved,
    ]);
    Payment::create([
        'member_id' => null,
        'name' => 'B',
        'address' => 'Addr',
        'mobile_number' => '01700000002',
        'payment_purpose' => PaymentPurpose::Donations,
        'payment_method' => 'BANK_TRANSFER',
        'payment_amount' => 1000.50,
        'status' => PaymentStatus::Approved,
    ]);
    Payment::create([
        'member_id' => null,
        'name' => 'C',
        'address' => 'Addr',
        'mobile_number' => '01700000003',
        'payment_purpose' => PaymentPurpose::Donations,
        'payment_method' => 'BANK_TRANSFER',
        'payment_amount' => 200.00,
        'status' => PaymentStatus::Pending,
    ]);

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/payments/summary')
        ->assertSuccessful();

    $response->assertJsonPath('total_approved_amount', '1500.50');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function guestPaymentPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Guest Payer',
        'address' => 'Dhaka',
        'mobile_number' => '01700000009',
        'payment_purpose' => PaymentPurpose::ReunionRegistrationFee->value,
        'payment_method' => 'BKASH',
        'payment_amount' => 1500,
        'payment_proof_file' => UploadedFile::fake()->image('proof.jpg'),
    ], $overrides);
}

it('accepts the new event and competition fee purposes', function (PaymentPurpose $purpose) {
    $this->post('/api/payments', guestPaymentPayload(['payment_purpose' => $purpose->value]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.payment_purpose', $purpose->value)
        ->assertJsonPath('data.payment_purpose_details', null);
})->with([
    PaymentPurpose::ReunionRegistrationFee,
    PaymentPurpose::PicnicRegistrationFee,
    PaymentPurpose::GetTogetherRegistrationFee,
    PaymentPurpose::DebateCompetitionFee,
    PaymentPurpose::SportsCompetitionFee,
    PaymentPurpose::FairCompetitionFee,
    PaymentPurpose::ApplicationProcessingFee,
]);

it('rejects the retired lifetime yearly subscription purpose', function () {
    $this->post('/api/payments', guestPaymentPayload([
        'payment_purpose' => PaymentPurpose::YearlySubscriptionLifetimeMember->value,
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_purpose');

    expect(Payment::count())->toBe(0);
});

it('requires a description for others and other event fee', function (PaymentPurpose $purpose) {
    $this->post('/api/payments', guestPaymentPayload(['payment_purpose' => $purpose->value]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_purpose_details');

    $this->post('/api/payments', guestPaymentPayload([
        'payment_purpose' => $purpose->value,
        'payment_purpose_details' => 'Iftar mahfil 2027',
    ]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.payment_purpose_details', 'Iftar mahfil 2027');
})->with([PaymentPurpose::Others, PaymentPurpose::OtherEventFee]);

it('drops a description sent with a purpose that does not take one', function () {
    $this->post('/api/payments', guestPaymentPayload([
        'payment_purpose' => PaymentPurpose::Donations->value,
        'payment_purpose_details' => 'ignored',
    ]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.payment_purpose_details', null);
});

it('keeps purpose and description consistent when an admin edits a payment', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $payment = Payment::factory()->create(['payment_purpose' => PaymentPurpose::Donations]);

    $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/payments/{$payment->id}", ['payment_purpose' => PaymentPurpose::Others->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_purpose_details');

    $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/payments/{$payment->id}", [
            'payment_purpose' => PaymentPurpose::Others->value,
            'payment_purpose_details' => 'Library books',
        ])
        ->assertSuccessful();

    expect($payment->fresh()->payment_purpose_details)->toBe('Library books');

    $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/payments/{$payment->id}", ['payment_amount' => 750])
        ->assertSuccessful();

    expect($payment->fresh()->payment_purpose_details)->toBe('Library books');

    $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/payments/{$payment->id}", ['payment_purpose' => PaymentPurpose::Patron->value])
        ->assertSuccessful();

    expect($payment->fresh()->payment_purpose_details)->toBeNull();
});

it('still loads old payments made for the retired purpose', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $payment = Payment::factory()->create(['payment_purpose' => PaymentPurpose::YearlySubscriptionLifetimeMember]);

    $this->actingAs($superAdmin, 'sanctum')
        ->getJson("/api/payments/{$payment->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.payment_purpose', 'YEARLY_SUBSCRIPTION_LIFETIME_MEMBER');
});

it('names the purpose and description in the approval sms', function () {
    $payment = Payment::factory()->create([
        'payment_purpose' => PaymentPurpose::OtherEventFee,
        'payment_purpose_details' => 'Cultural night',
        'payment_amount' => 800,
    ]);

    $sms = (new PaymentApprovedSms($payment))->toSms($payment);

    expect($sms)->toContain('Purpose: Other Event Fee: Cultural night')
        ->and($payment->purposeDescription())->toBe('Other Event Fee: Cultural night');
});

it('sums the collection for the year payments were approved in', function () {
    $this->travelTo('2026-06-01 12:00:00');
    $superAdmin = User::factory()->superAdmin()->create();
    $payment = fn (PaymentStatus $status, int $amount, string $createdAt, ?string $approvedAt) => Payment::factory()->create([
        'status' => $status,
        'payment_amount' => $amount,
        'created_at' => $createdAt,
        'approved_at' => $approvedAt,
    ]);
    $payment(PaymentStatus::Approved, 500, '2024-12-30 10:00:00', '2025-01-02 10:00:00');
    // Approved 1 January 2025, 01:00 in Dhaka.
    $payment(PaymentStatus::Approved, 250, '2024-12-30 10:00:00', '2024-12-31 19:00:00');
    $payment(PaymentStatus::Approved, 100, '2024-05-01 10:00:00', '2024-05-02 10:00:00');
    $payment(PaymentStatus::Pending, 900, '2023-05-01 10:00:00', null);

    $this->actingAs($superAdmin, 'sanctum');

    $this->getJson('/api/payments/summary?year=2025')
        ->assertSuccessful()
        ->assertExactJson(['total_approved_amount' => '750.00', 'years' => [2026, 2025, 2024]]);
    $this->getJson('/api/payments/summary?year=2024')->assertJsonPath('total_approved_amount', '100.00');
    $this->getJson('/api/payments/summary?year=2026')->assertJsonPath('total_approved_amount', '0');
    $this->getJson('/api/payments/summary')->assertJsonPath('total_approved_amount', '850.00');
});

it('forbids non super admin from payments summary', function () {
    $member = User::factory()->create();

    $this->actingAs($member, 'sanctum')
        ->getJson('/api/payments/summary')
        ->assertForbidden();
});

it('stores an optional remarks note with the payment', function () {
    $this->post('/api/payments', guestPaymentPayload(['remarks' => 'Paid on behalf of my brother, SSC 2008.']), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.remarks', 'Paid on behalf of my brother, SSC 2008.');

    $this->post('/api/payments', guestPaymentPayload(['remarks' => '']), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.remarks', null);
});

it('limits remarks to 1000 characters', function () {
    $this->post('/api/payments', guestPaymentPayload(['remarks' => str_repeat('a', 1001)]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('remarks');
});

it('lets an admin edit the remarks', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $payment = Payment::factory()->create(['remarks' => 'Old note']);

    $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/payments/{$payment->id}", ['remarks' => 'Corrected note'])
        ->assertSuccessful()
        ->assertJsonPath('data.remarks', 'Corrected note');

    $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/payments/{$payment->id}", ['payment_amount' => 600])
        ->assertSuccessful();

    expect($payment->fresh()->remarks)->toBe('Corrected note');
});
