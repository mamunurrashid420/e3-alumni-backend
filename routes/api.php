<?php

use App\Http\Controllers\Api\AdvisoryBodyMemberController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchRepresentativeController;
use App\Http\Controllers\Api\CertificateSignatoryController;
use App\Http\Controllers\Api\CommitteeTermController;
use App\Http\Controllers\Api\ConstitutionPageController;
use App\Http\Controllers\Api\ConveningCommitteeMemberController;
use App\Http\Controllers\Api\DataListColumnController;
use App\Http\Controllers\Api\DataListController;
use App\Http\Controllers\Api\DataListRowController;
use App\Http\Controllers\Api\DownloadController;
use App\Http\Controllers\Api\EventCardController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventRegistrationApprovalController;
use App\Http\Controllers\Api\ExecutiveCommitteeMemberController;
use App\Http\Controllers\Api\ExStudentController;
use App\Http\Controllers\Api\GalleryPhotoController;
use App\Http\Controllers\Api\HomepageController;
use App\Http\Controllers\Api\HonorBoardEntryController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\MemberCardController;
use App\Http\Controllers\Api\MembershipApplicationController;
use App\Http\Controllers\Api\MemberTypeController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\NoticeController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProgramController;
use App\Http\Controllers\Api\PublicExecutiveCommitteeController;
use App\Http\Controllers\Api\PublicMemberController;
use App\Http\Controllers\Api\ScholarshipApplicationController;
use App\Http\Controllers\Api\ScholarshipController;
use App\Http\Controllers\Api\ScholarshipHolderController;
use App\Http\Controllers\Api\SelfDeclarationController;
use App\Http\Controllers\Api\SiteSettingController;
use App\Http\Controllers\Api\SouvenirBookController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\StudentListImportController;
use App\Http\Controllers\Api\SubCommitteeMemberController;
use App\Http\Controllers\Api\TeacherController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\OptionalSanctumAuth;
use Illuminate\Support\Facades\Route;

// Admin Excel exports. Registered first so "export" is not captured by public {model} routes such as /events/{event}.
Route::middleware(['auth:sanctum', 'super_admin'])->group(function () {
    Route::get('/membership-applications/export', [MembershipApplicationController::class, 'export']);
    Route::get('/members/export', [UserController::class, 'export']);
    Route::get('/payments/export', [PaymentController::class, 'export']);
    Route::get('/self-declarations/export', [SelfDeclarationController::class, 'export']);
    Route::get('/scholarships/export', [ScholarshipController::class, 'export']);
    Route::get('/scholarship-applications/export', [ScholarshipApplicationController::class, 'export']);
    Route::get('/downloads/export', [DownloadController::class, 'export']);
    Route::get('/gallery-photos/export', [GalleryPhotoController::class, 'export']);
    Route::get('/notices/export', [NoticeController::class, 'export']);
    Route::get('/news/export', [NewsController::class, 'export']);
    Route::get('/jobs/export', [JobController::class, 'export']);
    Route::get('/events/export', [EventController::class, 'export']);
    Route::get('/events/{event}/registrations/export', [EventController::class, 'exportRegistrations']);
    Route::get('/events/{event}/registrations/souvenir-export', [EventController::class, 'exportSouvenir']);
    Route::get('/about/convening-committee/export', [ConveningCommitteeMemberController::class, 'export']);
    Route::get('/about/advisory-body/export', [AdvisoryBodyMemberController::class, 'export']);
    Route::get('/executive-committee/export', [ExecutiveCommitteeMemberController::class, 'export']);
    Route::get('/about/honor-board/export', [HonorBoardEntryController::class, 'export']);
    Route::get('/about/batch-representatives/export', [BatchRepresentativeController::class, 'export']);
    Route::get('/sub-committees/export', [SubCommitteeMemberController::class, 'export']);
    Route::get('/teachers/export', [TeacherController::class, 'export']);
    Route::get('/batch-students/export', [ExStudentController::class, 'export']);
    Route::get('/data-lists/{dataList:slug}/rows/export', [DataListRowController::class, 'export']);
});

Route::get('/user', [UserController::class, 'showCurrentUser'])->middleware('auth:sanctum');

Route::put('/user', [UserController::class, 'updateProfile'])->middleware('auth:sanctum');
Route::match(['put', 'post'], '/user/profile', [UserController::class, 'updateMemberProfile'])->middleware('auth:sanctum');
Route::put('/user/password', [PasswordController::class, 'change'])->middleware(['auth:sanctum', 'throttle:change-password']);

// Authentication routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:forgot-password');
Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:reset-password');

// Membership application routes (public)
Route::post('/membership-applications', [MembershipApplicationController::class, 'store']);

// Member types route (public)
Route::get('/member-types', [MemberTypeController::class, 'index']);

// Scholarships (public read active; index checks auth for admin)
Route::get('/scholarships', [ScholarshipController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/scholarship-holders', [ScholarshipHolderController::class, 'index']);

// Scholarship application (public submit; user_id set if authenticated)
Route::post('/scholarship-applications', [ScholarshipApplicationController::class, 'store']);

// Admit card, opened with the private link texted to the applicant
Route::get('/admit-cards/{token}', [ScholarshipApplicationController::class, 'publicAdmitCard']);

// Event card and photo card, opened with the private links sent on approval
Route::get('/event-cards/{token}', [EventCardController::class, 'show']);
Route::get('/event-cards/{token}/photo-card-design', [EventCardController::class, 'design']);

// About Us content (public read)
Route::get('/about/members', [PublicMemberController::class, 'index']);
Route::get('/about/members/batch-years', [PublicMemberController::class, 'batchYears']);
Route::get('/about/convening-committee', [ConveningCommitteeMemberController::class, 'index']);
Route::get('/about/advisory-body', [AdvisoryBodyMemberController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/sub-committees', [SubCommitteeMemberController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/about/teachers', [TeacherController::class, 'publicIndex']);
Route::get('/about/executive-committee', [PublicExecutiveCommitteeController::class, 'index'])->middleware(OptionalSanctumAuth::class);

// Committee terms (public: started terms; with auth super_admin sees all)
Route::get('/committee-terms', [CommitteeTermController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/about/honor-board', [HonorBoardEntryController::class, 'index']);
Route::get('/about/batch-representatives', [BatchRepresentativeController::class, 'index']);

// Payment routes (public)
Route::post('/payments', [PaymentController::class, 'store']);
Route::get('/member-cards/{token}', [MemberCardController::class, 'check']);
Route::get('/members/{memberId}/info', [PaymentController::class, 'getMemberInfo']);

// Downloads (public read)
Route::get('/downloads', [DownloadController::class, 'index']);

// Homepage: single combined endpoint for all public homepage data
Route::get('/homepage', [HomepageController::class, 'index'])->middleware(OptionalSanctumAuth::class);

// Homepage program cards (public: visible only; with auth super_admin sees all)
Route::get('/programs', [ProgramController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/programs/{program}', [ProgramController::class, 'show'])->whereNumber('program')->middleware(OptionalSanctumAuth::class);

// Constitution pages tree (public: visible only; with auth super_admin sees all)
Route::get('/constitution-pages', [ConstitutionPageController::class, 'index'])->middleware(OptionalSanctumAuth::class);

// Site settings (public read)
Route::get('/site-settings', [SiteSettingController::class, 'show']);

// Homepage stats (public)
Route::get('/stats', [StatsController::class, 'index']);

// Gallery photos (public read)
Route::get('/gallery-photos', [GalleryPhotoController::class, 'index']);

// Notices (public: active only; with auth super_admin sees all in index)
Route::get('/notices', [NoticeController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/notices/{notice}', [NoticeController::class, 'show']);

// News (public read published only; with auth super_admin sees all)
Route::get('/news', [NewsController::class, 'index'])->middleware(OptionalSanctumAuth::class);
Route::get('/news/slug/{slug}', [NewsController::class, 'showBySlug'])->middleware(OptionalSanctumAuth::class);

// Job listings (public read)
Route::get('/jobs', [JobController::class, 'index']);
Route::get('/jobs/{job}', [JobController::class, 'showPublic']);

// Events (public read)
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{event}/registrations', [EventController::class, 'registrations'])->middleware(['auth:sanctum', 'super_admin']);
Route::get('/events/{event}', [EventController::class, 'show'])->middleware(OptionalSanctumAuth::class);
Route::post('/events/{event}/register-guest', [EventController::class, 'registerGuest']);

// Authenticated routes for any signed-in user (members and super admins)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    // Token management routes
    Route::prefix('tokens')->group(function () {
        Route::get('/', [TokenController::class, 'index']);
        Route::post('/', [TokenController::class, 'store']);
        Route::delete('/{tokenId}', [TokenController::class, 'destroy']);
        Route::delete('/', [TokenController::class, 'destroyAll']);
    });

    // Payments: members list and view their own; super admin sees all
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment');

    // Self-declaration (member submits)
    Route::post('/self-declarations', [SelfDeclarationController::class, 'store']);
    Route::get('/user/self-declaration', [SelfDeclarationController::class, 'mine']);
    Route::get('/user/self-declarations/{selfDeclaration}/form', [SelfDeclarationController::class, 'myForm']);
    Route::get('/user/id-card', [MemberCardController::class, 'mine']);
    Route::get('/user/certificate-signatories', [CertificateSignatoryController::class, 'show']);
    Route::get('/user/registration-form', [UserController::class, 'myRegistrationForm']);

    // Event registration (member only)
    Route::post('/events/{event}/register', [EventController::class, 'register']);
    Route::delete('/events/{event}/register', [EventController::class, 'unregister']);

    // Super admin only. Controllers also check the role inline.
    Route::middleware('super_admin')->group(function () {
        // Payment routes (super admin only)
        Route::get('/payments/summary', [PaymentController::class, 'summary']);
        Route::put('/payments/{payment}', [PaymentController::class, 'update']);
        Route::post('/payments/{payment}/approve', [PaymentController::class, 'approve']);
        Route::post('/payments/{payment}/reject', [PaymentController::class, 'reject']);

        // Membership application routes (super admin only)
        Route::get('/membership-applications', [MembershipApplicationController::class, 'index']);
        Route::get('/membership-applications/summary', [MembershipApplicationController::class, 'summary']);
        Route::get('/membership-applications/{membershipApplication}', [MembershipApplicationController::class, 'show']);
        Route::put('/membership-applications/{membershipApplication}', [MembershipApplicationController::class, 'update']);
        Route::post('/membership-applications/{membershipApplication}/approve', [MembershipApplicationController::class, 'approve']);
        Route::post('/membership-applications/{membershipApplication}/reject', [MembershipApplicationController::class, 'reject']);
        Route::get('/membership-applications/{membershipApplication}/messages', [MembershipApplicationController::class, 'messages']);
        Route::post('/membership-applications/{membershipApplication}/messages', [MembershipApplicationController::class, 'sendMessage']);
        Route::get('/membership-applications/{membershipApplication}/registration-form', [MembershipApplicationController::class, 'registrationForm']);

        // Member management routes (super admin only)
        Route::get('/members', [UserController::class, 'index']);
        Route::get('/members/{user}', [UserController::class, 'show']);
        Route::put('/members/{user}', [UserController::class, 'update']);
        Route::put('/members/{user}/profile', [UserController::class, 'updateMemberProfileForMember']);
        Route::post('/members/{user}/resend-sms', [UserController::class, 'resendSms']);
        Route::get('/members/{user}/registration-form', [UserController::class, 'registrationForm']);
        Route::get('/members/{user}/id-card', [MemberCardController::class, 'show']);
        Route::post('/members/{user}/id-card/new-code', [MemberCardController::class, 'newCode']);
        Route::post('/members/{user}/renew-membership', [UserController::class, 'renewMembership']);
        Route::post('/members/{user}/disable', [UserController::class, 'disable']);
        Route::post('/members/{user}/enable', [UserController::class, 'enable']);
        Route::delete('/members/{user}', [UserController::class, 'destroy']);

        // Self-declaration routes (super admin only)
        Route::get('/self-declarations', [SelfDeclarationController::class, 'index']);
        Route::get('/self-declarations/{selfDeclaration}', [SelfDeclarationController::class, 'show']);
        Route::get('/self-declarations/{selfDeclaration}/form', [SelfDeclarationController::class, 'form']);
        Route::post('/self-declarations/{selfDeclaration}/approve', [SelfDeclarationController::class, 'approve']);
        Route::post('/self-declarations/{selfDeclaration}/reject', [SelfDeclarationController::class, 'reject']);

        // About Us content (super admin only)
        Route::post('/about/convening-committee', [ConveningCommitteeMemberController::class, 'store']);
        Route::get('/about/convening-committee/{conveningCommitteeMember}', [ConveningCommitteeMemberController::class, 'show']);
        Route::put('/about/convening-committee/{conveningCommitteeMember}', [ConveningCommitteeMemberController::class, 'update']);
        Route::delete('/about/convening-committee/{conveningCommitteeMember}', [ConveningCommitteeMemberController::class, 'destroy']);

        Route::post('/committee-terms', [CommitteeTermController::class, 'store']);
        Route::put('/committee-terms/{committeeTerm}', [CommitteeTermController::class, 'update']);
        Route::delete('/committee-terms/{committeeTerm}', [CommitteeTermController::class, 'destroy']);

        Route::get('/executive-committee', [ExecutiveCommitteeMemberController::class, 'index']);
        Route::post('/executive-committee', [ExecutiveCommitteeMemberController::class, 'store']);
        Route::get('/executive-committee/{executiveCommitteeMember}', [ExecutiveCommitteeMemberController::class, 'show']);
        Route::match(['put', 'post'], '/executive-committee/{executiveCommitteeMember}', [ExecutiveCommitteeMemberController::class, 'update']);
        Route::delete('/executive-committee/{executiveCommitteeMember}', [ExecutiveCommitteeMemberController::class, 'destroy']);

        Route::post('/about/advisory-body', [AdvisoryBodyMemberController::class, 'store']);
        Route::get('/about/advisory-body/{advisoryBodyMember}', [AdvisoryBodyMemberController::class, 'show']);
        Route::put('/about/advisory-body/{advisoryBodyMember}', [AdvisoryBodyMemberController::class, 'update']);
        Route::delete('/about/advisory-body/{advisoryBodyMember}', [AdvisoryBodyMemberController::class, 'destroy']);

        Route::post('/sub-committees', [SubCommitteeMemberController::class, 'store']);
        Route::post('/sub-committees/reorder', [SubCommitteeMemberController::class, 'reorder']);
        Route::match(['put', 'post'], '/sub-committees/{subCommitteeMember}', [SubCommitteeMemberController::class, 'update'])->whereNumber('subCommitteeMember');
        Route::delete('/sub-committees/{subCommitteeMember}', [SubCommitteeMemberController::class, 'destroy'])->whereNumber('subCommitteeMember');

        Route::get('/teachers', [TeacherController::class, 'index']);
        Route::post('/teachers', [TeacherController::class, 'store']);
        Route::post('/teachers/reorder', [TeacherController::class, 'reorder']);
        Route::match(['put', 'post'], '/teachers/{teacher}', [TeacherController::class, 'update'])->whereNumber('teacher');
        Route::delete('/teachers/{teacher}', [TeacherController::class, 'destroy'])->whereNumber('teacher');

        Route::get('/batch-students', [ExStudentController::class, 'index']);
        Route::get('/batch-students/batch-years', [ExStudentController::class, 'batchYears']);
        Route::get('/batch-students/import/template', [StudentListImportController::class, 'template']);
        Route::post('/batch-students/import/check', [StudentListImportController::class, 'check']);
        Route::post('/batch-students/import/problems', [StudentListImportController::class, 'problems']);
        Route::post('/batch-students/import', [StudentListImportController::class, 'store']);
        Route::post('/ex-students', [ExStudentController::class, 'store']);
        Route::get('/ex-students/{exStudent}', [ExStudentController::class, 'show'])->whereNumber('exStudent');
        Route::match(['put', 'post'], '/ex-students/{exStudent}', [ExStudentController::class, 'update'])->whereNumber('exStudent');
        Route::delete('/ex-students/{exStudent}', [ExStudentController::class, 'destroy'])->whereNumber('exStudent');
        Route::post('/ex-students/{exStudent}/link', [ExStudentController::class, 'link'])->whereNumber('exStudent');
        Route::delete('/ex-students/{exStudent}/link', [ExStudentController::class, 'unlink'])->whereNumber('exStudent');

        Route::get('/data-lists', [DataListController::class, 'index']);
        Route::post('/data-lists', [DataListController::class, 'store']);
        Route::get('/data-lists/{dataList:slug}', [DataListController::class, 'show']);
        Route::put('/data-lists/{dataList:slug}', [DataListController::class, 'update']);
        Route::delete('/data-lists/{dataList:slug}', [DataListController::class, 'destroy']);
        Route::scopeBindings()->group(function () {
            Route::post('/data-lists/{dataList:slug}/columns', [DataListColumnController::class, 'store']);
            Route::post('/data-lists/{dataList:slug}/columns/reorder', [DataListColumnController::class, 'reorder']);
            Route::put('/data-lists/{dataList:slug}/columns/{column}', [DataListColumnController::class, 'update'])->whereNumber('column');
            Route::delete('/data-lists/{dataList:slug}/columns/{column}', [DataListColumnController::class, 'destroy'])->whereNumber('column');
            Route::get('/data-lists/{dataList:slug}/rows', [DataListRowController::class, 'index']);
            Route::post('/data-lists/{dataList:slug}/rows', [DataListRowController::class, 'store']);
            Route::match(['put', 'post'], '/data-lists/{dataList:slug}/rows/{row}', [DataListRowController::class, 'update'])->whereNumber('row');
            Route::delete('/data-lists/{dataList:slug}/rows/{row}', [DataListRowController::class, 'destroy'])->whereNumber('row');
            Route::post('/data-lists/{dataList:slug}/rows/{row}/move', [DataListRowController::class, 'move'])->whereNumber('row');
        });

        Route::post('/about/honor-board', [HonorBoardEntryController::class, 'store']);
        Route::get('/about/honor-board/{honorBoardEntry}', [HonorBoardEntryController::class, 'show']);
        Route::put('/about/honor-board/{honorBoardEntry}', [HonorBoardEntryController::class, 'update']);
        Route::delete('/about/honor-board/{honorBoardEntry}', [HonorBoardEntryController::class, 'destroy']);

        Route::post('/about/batch-representatives', [BatchRepresentativeController::class, 'store']);
        Route::get('/about/batch-representatives/{batchRepresentative}', [BatchRepresentativeController::class, 'show']);
        Route::put('/about/batch-representatives/{batchRepresentative}', [BatchRepresentativeController::class, 'update']);
        Route::delete('/about/batch-representatives/{batchRepresentative}', [BatchRepresentativeController::class, 'destroy']);

        // Gallery photos (super admin only)
        Route::post('/gallery-photos', [GalleryPhotoController::class, 'store']);
        Route::get('/gallery-photos/{galleryPhoto}', [GalleryPhotoController::class, 'show']);
        Route::put('/gallery-photos/{galleryPhoto}', [GalleryPhotoController::class, 'update']);
        Route::delete('/gallery-photos/{galleryPhoto}', [GalleryPhotoController::class, 'destroy']);

        // Notices (super admin only)
        Route::post('/notices', [NoticeController::class, 'store']);
        Route::put('/notices/{notice}', [NoticeController::class, 'update']);
        Route::delete('/notices/{notice}', [NoticeController::class, 'destroy']);

        // News (super admin only)
        Route::post('/news', [NewsController::class, 'store']);
        Route::get('/news/{news}', [NewsController::class, 'show']);
        Route::put('/news/{news}', [NewsController::class, 'update']);
        Route::delete('/news/{news}', [NewsController::class, 'destroy']);

        // Job listings (super admin only; GET /jobs/{job} is public)
        Route::post('/jobs', [JobController::class, 'store']);
        Route::put('/jobs/{job}', [JobController::class, 'update']);
        Route::delete('/jobs/{job}', [JobController::class, 'destroy']);

        // Events (super admin only)
        Route::post('/events', [EventController::class, 'store']);
        Route::put('/events/{event}', [EventController::class, 'update']);
        Route::delete('/events/{event}', [EventController::class, 'destroy']);
        Route::delete('/events/{event}/photos/{eventPhoto}', [EventController::class, 'destroyPhoto']);
        Route::get('/events/{event}/souvenir-book', [SouvenirBookController::class, 'show']);
        Route::get('/events/{event}/registrations/{registration}/card', [EventController::class, 'card']);
        Route::post('/events/{event}/registrations/{registration}/approve', [EventRegistrationApprovalController::class, 'approve']);
        Route::post('/events/{event}/registrations/{registration}/reject', [EventRegistrationApprovalController::class, 'reject']);
        Route::post('/events/{event}/registrations/{registration}/message', [EventRegistrationApprovalController::class, 'sendMessage']);
        Route::get('/events/{event}/photo-card-design', [EventCardController::class, 'adminDesign']);
        Route::post('/events/{event}/photo-card-design', [EventCardController::class, 'storeDesign']);
        Route::delete('/events/{event}/photo-card-design', [EventCardController::class, 'destroyDesign']);

        // Downloads (super admin only)
        Route::post('/downloads', [DownloadController::class, 'store']);
        Route::get('/downloads/{download}', [DownloadController::class, 'show']);
        Route::put('/downloads/{download}', [DownloadController::class, 'update']);
        Route::delete('/downloads/{download}', [DownloadController::class, 'destroy']);

        // Scholarships (super admin only)
        Route::post('/scholarships', [ScholarshipController::class, 'store']);
        Route::get('/scholarships/{scholarship}', [ScholarshipController::class, 'show']);
        Route::put('/scholarships/{scholarship}', [ScholarshipController::class, 'update']);
        Route::delete('/scholarships/{scholarship}', [ScholarshipController::class, 'destroy']);

        // Programs (super admin only). Reorder is registered before /programs/{program}.
        Route::post('/programs/reorder', [ProgramController::class, 'reorder']);
        Route::post('/programs', [ProgramController::class, 'store']);
        Route::match(['put', 'post'], '/programs/{program}', [ProgramController::class, 'update'])->whereNumber('program');
        Route::delete('/programs/{program}', [ProgramController::class, 'destroy'])->whereNumber('program');

        // Constitution pages (super admin only)
        Route::post('/constitution-pages/reorder', [ConstitutionPageController::class, 'reorder']);
        Route::post('/constitution-pages/images', [ConstitutionPageController::class, 'uploadImage']);
        Route::post('/constitution-pages', [ConstitutionPageController::class, 'store']);
        Route::match(['put', 'post'], '/constitution-pages/{constitutionPage}', [ConstitutionPageController::class, 'update']);
        Route::delete('/constitution-pages/{constitutionPage}', [ConstitutionPageController::class, 'destroy']);

        // Site settings (super admin only; GET /site-settings is public)
        Route::match(['put', 'post'], '/site-settings', [SiteSettingController::class, 'update']);
        Route::get('/site-settings/changes', [SiteSettingController::class, 'changes']);

        // Scholarship applications (super admin only)
        Route::get('/scholarship-applications', [ScholarshipApplicationController::class, 'index']);
        Route::get('/scholarship-applications/{scholarshipApplication}', [ScholarshipApplicationController::class, 'show']);
        Route::get('/scholarship-applications/{scholarshipApplication}/photo', [ScholarshipApplicationController::class, 'photo']);
        Route::get('/scholarship-applications/{scholarshipApplication}/admit-card', [ScholarshipApplicationController::class, 'admitCard']);
        Route::post('/scholarship-applications/{scholarshipApplication}/admit-card-sms', [ScholarshipApplicationController::class, 'sendAdmitCardSms']);
        Route::put('/scholarship-applications/{scholarshipApplication}/winner', [ScholarshipApplicationController::class, 'markWinner']);
        Route::delete('/scholarship-applications/{scholarshipApplication}/winner', [ScholarshipApplicationController::class, 'unmarkWinner']);
        Route::get('/scholarship-applications/{scholarshipApplication}/certificate-signatories', [ScholarshipApplicationController::class, 'certificateSignatories']);
        Route::get('/scholarship-grades', [ScholarshipApplicationController::class, 'grades']);
        Route::post('/scholarship-applications/{scholarshipApplication}/approve', [ScholarshipApplicationController::class, 'approve']);
        Route::post('/scholarship-applications/{scholarshipApplication}/reject', [ScholarshipApplicationController::class, 'reject']);
    });
});
