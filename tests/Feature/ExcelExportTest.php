<?php

use App\Enums\EventKind;
use App\Enums\PaymentStatus;
use App\Enums\SubCommittee;
use App\Exports\AdminListExport;
use App\Exports\BatchStudentsExport;
use App\Models\CommitteeTerm;
use App\Models\DataList;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\ExStudent;
use App\Models\MemberProfile;
use App\Models\MembershipApplication;
use App\Models\Payment;
use App\Models\SubCommitteeMember;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

dataset('export endpoints', [
    'membership applications' => ['/api/membership-applications/export', 'membership-applications'],
    'members' => ['/api/members/export', 'members'],
    'blood donors' => ['/api/members/export?blood_donors=1', 'blood-donors'],
    'payments' => ['/api/payments/export', 'payments'],
    'self declarations' => ['/api/self-declarations/export', 'self-declarations'],
    'scholarships' => ['/api/scholarships/export', 'scholarships'],
    'scholarship applications' => ['/api/scholarship-applications/export', 'scholarship-applications'],
    'downloads' => ['/api/downloads/export', 'downloads'],
    'gallery' => ['/api/gallery-photos/export', 'gallery'],
    'notices' => ['/api/notices/export', 'notices'],
    'news' => ['/api/news/export', 'news'],
    'jobs' => ['/api/jobs/export', 'jobs'],
    'events' => ['/api/events/export', 'events'],
    'convening committee' => ['/api/about/convening-committee/export', 'convening-committee'],
    'advisory body' => ['/api/about/advisory-body/export', 'advisory-body'],
    'executive committee' => ['/api/executive-committee/export', 'executive-committee'],
    'honor board' => ['/api/about/honor-board/export', 'honor-board'],
    'batch representatives' => ['/api/about/batch-representatives/export', 'batch-representatives'],
    'sub-committees' => ['/api/sub-committees/export', 'sub-committees'],
    'teachers' => ['/api/teachers/export', 'teachers'],
    'batch students' => ['/api/batch-students/export', 'batch-students'],
    'built list' => ['/api/data-lists/hospitals/rows/export', 'hospitals'],
]);

/**
 * Rows of an export as heading => value arrays.
 *
 * @return list<array<string, mixed>>
 */
function exportRows(AdminListExport $export): array
{
    return $export->query()->get()
        ->map(fn ($model): array => array_combine($export->headings(), $export->map($model)))
        ->all();
}

it('downloads a real xlsx file for super admins', function (string $url, string $prefix) {
    $superAdmin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($superAdmin, 'sanctum')->get($url);

    $response->assertOk()->assertDownload($prefix.'-'.now()->format('Y-m-d').'.xlsx');
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');
})->with('export endpoints');

it('forbids members from exporting', function (string $url) {
    $member = User::factory()->member()->create();

    $this->actingAs($member, 'sanctum')->getJson($url)->assertForbidden();
})->with('export endpoints');

it('requires authentication to export', function (string $url) {
    $this->getJson($url)->assertUnauthorized();
})->with('export endpoints');

it('exports membership applications with the list status filter and file links', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    MembershipApplication::factory()->approved()->create(['full_name' => 'Approved Person', 'photo' => 'membership-applications/photo.jpg']);
    MembershipApplication::factory()->pending()->create(['full_name' => 'Pending Person']);

    $this->actingAs($superAdmin, 'sanctum')
        ->get('/api/membership-applications/export?status=APPROVED')
        ->assertOk();

    Excel::assertDownloaded('membership-applications-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1
            && $rows[0]['Full Name'] === 'Approved Person'
            && $rows[0]['Status'] === 'APPROVED'
            && str_ends_with($rows[0]['Photo'], '/storage/membership-applications/photo.jpg');
    });
});

it('exports members with profile fields and the search filter', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $alice = User::factory()->member()->create(['name' => 'Alice Alumni', 'member_id' => 'G-2005-0001']);
    MemberProfile::create(['user_id' => $alice->id, 'blood_group' => 'O+', 'comments' => 'Lives abroad']);
    User::factory()->member()->create(['name' => 'Bob Batch', 'member_id' => 'G-2006-0002']);

    $this->actingAs($superAdmin, 'sanctum')->get('/api/members/export?search=alice')->assertOk();

    Excel::assertDownloaded('members-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1
            && $rows[0]['Member ID'] === 'G-2005-0001'
            && $rows[0]['Blood Group'] === 'O+'
            && $rows[0]['Comments'] === 'Lives abroad'
            && $rows[0]['Account'] === 'Active';
    });
});

it('exports only blood donors of the requested group', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    foreach (['A+' => 'G-2005-0001', 'B+' => 'G-2005-0002'] as $group => $memberId) {
        $member = User::factory()->member()->create(['member_id' => $memberId]);
        MemberProfile::create(['user_id' => $member->id, 'blood_group' => $group]);
    }
    User::factory()->member()->create(['member_id' => 'G-2005-0003']);

    $this->actingAs($superAdmin, 'sanctum')->get('/api/members/export?blood_donors=1&blood_group=a%2B')->assertOk();

    Excel::assertDownloaded('blood-donors-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1 && $rows[0]['Member ID'] === 'G-2005-0001';
    });
});

it('exports payments filtered by status', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    Payment::factory()->create(['status' => PaymentStatus::Approved, 'name' => 'Paid Member']);
    Payment::factory()->create(['status' => PaymentStatus::Rejected, 'name' => 'Rejected Member']);

    $this->actingAs($superAdmin, 'sanctum')->get('/api/payments/export?status=APPROVED')->assertOk();

    Excel::assertDownloaded('payments-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1 && $rows[0]['Name'] === 'Paid Member' && $rows[0]['Status'] === 'APPROVED';
    });
});

it("exports only the selected event's registrations", function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $event = Event::factory()->create();
    $otherEvent = Event::factory()->create();
    EventRegistration::create(['event_id' => $event->id, 'name' => 'Guest One', 'phone' => '01711111111', 'registered_at' => now(), 'guest_count' => 2]);
    EventRegistration::create(['event_id' => $otherEvent->id, 'name' => 'Someone Else', 'registered_at' => now()]);

    $this->actingAs($superAdmin, 'sanctum')->get("/api/events/{$event->id}/registrations/export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-registrations-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1 && $rows[0]['Name'] === 'Guest One';
    });
});

it('exports one count column per fee row', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $event = Event::factory()->open()->withFees(500, 1000, ['Ex-student' => 800])->create(['kind' => EventKind::Picnic])->fresh();
    $this->postJson("/api/events/{$event->id}/register-guest", [
        'participant_fee_id' => $event->fees->firstWhere('name', 'Ex-student')->id,
        'photo' => UploadedFile::fake()->image('me.jpg'),
        'name' => 'Rahim',
        'phone' => '01711111111',
        'address' => 'Jahapur',
        'ssc_jsc' => 'SSC 2005',
        'father_name' => 'Karim',
        'email' => 'rahim@example.com',
        'workplace' => 'Jahapur School',
        'guests' => 2,
    ])->assertCreated();

    $this->actingAs($superAdmin, 'sanctum')->get("/api/events/{$event->id}/registrations/export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-registrations-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return $rows[0]['Guest count'] === 2
            && $rows[0]['Member count'] === 0
            && $rows[0]['Ex-student count'] === 1
            && $rows[0]['Participant Type'] === 'Ex-student'
            && str_contains($rows[0]['Photo'], '/photos/participant_')
            && $rows[0]['Fee Breakdown'] === 'Ex-student ×1 @ 800.00; Guest ×2 @ 1000.00'
            && $rows[0]["Father's Name"] === 'Karim'
            && $rows[0]['SSC/JSC Batch'] === 'SSC 2005'
            && $rows[0]['Total Fees'] === '2800.00'
            && $rows[0]['Email'] === 'rahim@example.com'
            && $rows[0]['Workplace'] === 'Jahapur School'
            && $rows[0]['Permanent Address'] === 'Jahapur'
            && ! array_key_exists('Address', $rows[0])
            && ! array_key_exists('Guests', $rows[0]);
    });
});

it('keeps stored fields after the event kind changes', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $event = Event::factory()->open()->withFees(500, 1000, ['Ex-student' => 800])->create(['kind' => EventKind::Picnic])->fresh();
    $this->postJson("/api/events/{$event->id}/register-guest", [
        'participant_fee_id' => $event->fees->firstWhere('name', 'Ex-student')->id,
        'photo' => UploadedFile::fake()->image('me.jpg'),
        'name' => 'Rahim',
        'phone' => '01711111111',
        'address' => 'Jahapur',
        'ssc_jsc' => 'SSC 2005',
    ])->assertCreated();
    $event->update(['kind' => EventKind::Sports]);

    $this->actingAs($superAdmin, 'sanctum')->getJson("/api/events/{$event->id}/registrations")
        ->assertJsonPath('data.0.ssc_jsc', 'SSC 2005');
    $this->actingAs($superAdmin, 'sanctum')->get("/api/events/{$event->id}/registrations/export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-registrations-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        return exportRows($export)[0]['SSC/JSC Batch'] === 'SSC 2005';
    });
});

it('exports the team under the name the admin gave it', function () {
    Excel::fake();
    $event = Event::factory()->create(['kind' => EventKind::Sports, 'team_label' => 'House']);
    $registration = EventRegistration::create([
        'event_id' => $event->id, 'name' => 'Rahim', 'team_name' => 'Padma', 'institute_name' => 'Jahapur School',
        'team_member_count' => 3, 'registered_at' => now(),
    ]);
    $registration->teamMembers()->createMany([
        ['name' => 'Karim', 'phone' => '01722222222', 'father_name' => 'Abdul', 'email' => 'karim@example.com'],
        ['name' => 'Salam', 'phone' => '01733333333', 'sort_order' => 1],
    ]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->get("/api/events/{$event->id}/registrations/export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-registrations-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $row = exportRows($export)[0];

        return $row['House Name'] === 'Padma'
            && $row['Institute'] === 'Jahapur School'
            && $row['People in House'] === 3
            && $row['House Members'] === 'Karim (01722222222), father: Abdul, karim@example.com; Salam (01733333333)';
    });
});

it('keeps both photo columns when the admin calls a team "Institute"', function () {
    Excel::fake();
    $event = Event::factory()->create(['kind' => EventKind::Sports, 'team_label' => 'Institute']);
    EventRegistration::create([
        'event_id' => $event->id, 'name' => 'Rahim', 'team_name' => 'Padma', 'registered_at' => now(),
        'team_photo' => 'events/team.jpg', 'institute_photo' => 'events/school.jpg',
    ]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->get("/api/events/{$event->id}/registrations/export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-registrations-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $row = exportRows($export)[0];

        return str_ends_with($row['Team Photo'], 'events/team.jpg') && str_ends_with($row['Institute Photo'], 'events/school.jpg');
    });
});

it('forbids members from exporting event registrations', function () {
    $member = User::factory()->member()->create();
    $event = Event::factory()->create();

    $this->actingAs($member, 'sanctum')->getJson("/api/events/{$event->id}/registrations/export")->assertForbidden();
});

it('exports the shown sub-committee and term with remarks', function () {
    Excel::fake();
    $this->travelTo('2027-06-01');
    $current = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $past = CommitteeTerm::factory()->create(['label' => '2023–2026', 'starts_on' => '2023-01-07', 'ends_on' => '2026-01-06']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $current->id, 'committee' => SubCommittee::Sports, 'name' => 'Shown', 'remarks' => 'internal']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $current->id, 'committee' => SubCommittee::Women, 'name' => 'Other committee']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $past->id, 'committee' => SubCommittee::Sports, 'name' => 'Other term']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->get("/api/sub-committees/export?committee=sports&term={$current->id}")
        ->assertOk();

    Excel::assertDownloaded('sub-committees-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1
            && $rows[0]['Name'] === 'Shown'
            && $rows[0]['Committee'] === 'Sports Affairs Sub-Committee'
            && $rows[0]['Term'] === '2026–2029'
            && $rows[0]['Remarks'] === 'internal';
    });
});

it('exports the filtered teachers with private fields', function () {
    Excel::fake();
    Teacher::factory()->create(['name' => 'Late Teacher', 'is_deceased' => true, 'remarks' => 'internal', 'father_name' => 'Father']);
    Teacher::factory()->create(['name' => 'Serving Teacher']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->get('/api/teachers/export?alive=deceased')
        ->assertOk();

    Excel::assertDownloaded('teachers-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1
            && $rows[0]['Name'] === 'Late Teacher'
            && $rows[0]['Deceased'] === 'Yes'
            && $rows[0]['Remarks'] === 'internal'
            && $rows[0]["Father's Name"] === 'Father';
    });
});

it('exports the shown batch rows with a source column', function () {
    Excel::fake();
    $member = User::factory()->member()->create(['name' => 'Member Person', 'member_id' => 'G-2005-0001']);
    MemberProfile::create(['user_id' => $member->id, 'ssc_year' => 2005]);
    ExStudent::factory()->create(['name' => 'Late Ex', 'ssc_year' => 2005, 'is_deceased' => true, 'remarks' => 'note']);
    ExStudent::factory()->create(['name' => 'Other Batch', 'ssc_year' => 1999]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->get('/api/batch-students/export?batch=2005')
        ->assertOk();

    Excel::assertDownloaded('batch-students-'.now()->format('Y-m-d').'.xlsx', function (BatchStudentsExport $export) {
        $rows = $export->collection()->map(fn (array $row): array => array_combine($export->headings(), $row))->keyBy('Name');

        return $rows->count() === 2
            && $rows['Member Person']['Source'] === 'Member'
            && $rows['Member Person']['Member ID'] === 'G-2005-0001'
            && $rows['Late Ex']['Source'] === 'Ex-student'
            && $rows['Late Ex']['Deceased'] === 'Yes'
            && $rows['Late Ex']['Remarks'] === 'note';
    });
});

it('exports a built list with section headings and a serial, applying the search', function () {
    Excel::fake();
    $admin = User::factory()->superAdmin()->create();
    $lab = DataList::where('slug', 'lab-equipment')->firstOrFail();
    $name = $lab->columns()->where('label', 'Science Lab Name')->value('key');
    $beaker = $lab->columns()->where('label', 'Beaker')->value('key');
    $this->actingAs($admin, 'sanctum')->postJson('/api/data-lists/lab-equipment/rows', ['values' => [$name => 'Chemistry Lab', $beaker => 12]])->assertCreated();
    $this->actingAs($admin, 'sanctum')->postJson('/api/data-lists/lab-equipment/rows', ['values' => [$name => 'Physics Lab']])->assertCreated();

    $this->actingAs($admin, 'sanctum')->get('/api/data-lists/lab-equipment/rows/export?search=chem')->assertOk();

    Excel::assertDownloaded('lab-equipment-'.now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return count($rows) === 1
            && $rows[0]['Serial'] === 1
            && $rows[0]['Science Lab Name'] === 'Chemistry Lab'
            && $rows[0]['General Lab Equipment: Beaker'] === 12
            && array_key_exists('Physics Lab Equipment: Others', $rows[0])
            && array_key_exists('Biology Lab Equipment: Others', $rows[0]);
    });
});

it('keeps every export column when headings repeat', function () {
    Excel::fake();
    $admin = User::factory()->superAdmin()->create();
    $slug = $this->actingAs($admin, 'sanctum')->postJson('/api/data-lists', ['name' => 'Rooms', 'group' => 'School'])->json('data.slug');
    foreach ([['label' => 'Serial', 'type' => 'text'], ['label' => 'Others', 'type' => 'text', 'section' => 'Lab'], ['label' => 'Lab: Others', 'type' => 'text']] as $column) {
        $this->actingAs($admin, 'sanctum')->postJson("/api/data-lists/{$slug}/columns", $column)->assertCreated();
    }
    $keys = DataList::where('slug', $slug)->firstOrFail()->columns()->pluck('key')->all();
    $this->actingAs($admin, 'sanctum')->postJson("/api/data-lists/{$slug}/rows", ['values' => array_combine($keys, ['S-1', 'x', 'y'])])->assertCreated();

    $this->actingAs($admin, 'sanctum')->get("/api/data-lists/{$slug}/rows/export")->assertOk();

    Excel::assertDownloaded("{$slug}-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $row = exportRows($export)[0];

        return $row === ['Serial' => 1, 'Serial (2)' => 'S-1', 'Lab: Others' => 'x', 'Lab: Others (2)' => 'y'];
    });
});

it('exports the souvenir columns in the client order', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $event = Event::factory()->open()->withFees(500, 1000, ['Ex-student' => 800])->create(['kind' => EventKind::Picnic])->fresh();
    $this->postJson("/api/events/{$event->id}/register-guest", [
        'participant_fee_id' => $event->fees->firstWhere('name', 'Ex-student')->id,
        'photo' => UploadedFile::fake()->image('me.jpg'),
        'name' => 'Rahim',
        'father_name' => 'Karim',
        'ssc_jsc' => 'SSC 2005',
        'address' => 'Jahapur, Babuganj',
        'email' => 'rahim@example.com',
        'phone' => '01711111111',
        'occupation' => 'Teacher',
        'workplace' => 'Jahapur School',
    ])->assertCreated();

    $this->actingAs($superAdmin, 'sanctum')->get("/api/events/{$event->id}/registrations/souvenir-export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-souvenir-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $rows = exportRows($export);

        return $rows[0] === [
            'Name' => 'Rahim',
            "Father's Name" => 'Karim',
            'SSC Batch' => 'SSC 2005',
            'Permanent Address' => 'Jahapur, Babuganj',
            'E-mail' => 'rahim@example.com',
            'Mobile number' => '01711111111',
            'Occupation' => 'Teacher',
            'Institute / Workplace Name' => 'Jahapur School',
        ];
    });
});

it('falls back to the member account on old souvenir rows', function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $member = User::factory()->member()->create(['name' => 'Old Member', 'email' => 'old@example.com', 'phone' => '01722222222']);
    $event = Event::factory()->create();
    EventRegistration::create(['event_id' => $event->id, 'user_id' => $member->id, 'registered_at' => now()]);

    $this->actingAs($superAdmin, 'sanctum')->get("/api/events/{$event->id}/registrations/souvenir-export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-souvenir-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        $row = exportRows($export)[0];

        return $row['Name'] === 'Old Member'
            && $row['E-mail'] === 'old@example.com'
            && $row['Mobile number'] === '01722222222';
    });
});

it("exports only the selected event's souvenir rows, oldest first", function () {
    Excel::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $event = Event::factory()->create();
    $otherEvent = Event::factory()->create();
    EventRegistration::create(['event_id' => $event->id, 'name' => 'Today', 'registered_at' => now()]);
    EventRegistration::create(['event_id' => $event->id, 'name' => 'Yesterday', 'registered_at' => now()->subDay()]);
    EventRegistration::create(['event_id' => $otherEvent->id, 'name' => 'Elsewhere', 'registered_at' => now()]);

    $this->actingAs($superAdmin, 'sanctum')->get("/api/events/{$event->id}/registrations/souvenir-export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-souvenir-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        return array_column(exportRows($export), 'Name') === ['Yesterday', 'Today'];
    });
});

it('leaves rejected registrations out of the souvenir export', function () {
    Excel::fake();
    $event = Event::factory()->create();
    foreach (['Waiting' => 'PENDING', 'Approved' => 'APPROVED', 'Rejected' => 'REJECTED'] as $name => $status) {
        EventRegistration::create(['event_id' => $event->id, 'name' => $name, 'status' => $status, 'registered_at' => now()]);
    }

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->get("/api/events/{$event->id}/registrations/souvenir-export")->assertOk();

    Excel::assertDownloaded("event-{$event->id}-souvenir-".now()->format('Y-m-d').'.xlsx', function (AdminListExport $export) {
        return array_column(exportRows($export), 'Name') === ['Waiting', 'Approved'];
    });
});

it('blocks the souvenir export for members', function () {
    $member = User::factory()->member()->create();
    $event = Event::factory()->create();

    $this->actingAs($member, 'sanctum')->get("/api/events/{$event->id}/registrations/souvenir-export")->assertForbidden();
});
