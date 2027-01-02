<?php

use App\Http\Controllers\Academic\{AttendanceController, BatchController, ConsentController, EnrollmentController, ProgramController, StudentController, SubjectController, TeacherController};
use App\Http\Controllers\Admin\{ImportController, SettingController, TerminologyController, ThemeController};
use App\Http\Controllers\Exams\{ExamController, ResultController};
use App\Http\Controllers\Fees\{FeeController, FeeRefundController};
use App\Http\Controllers\Sms\{SmsCreditController, SmsLogController, SmsSenderController};
use App\Http\Controllers\Public\{BootstrapController, HealthController};
use App\Http\Controllers\QuestionBank\{QbBlueprintController, QbConceptController, QbCurriculumController, QbEarningController, QbFinderController, QbImportController, QbGraphDatasetController, QbLibraryController, QbMediaController, QbOmrFormController, QbPaperController, QbPaperFolderController, QbPricingController, QbPurchaseController, QbQuestionController, QbPublicQuizController, QbQuizController, QbResourceController, QbStudentController, QbStudentListController, QbStudentOrderCallbackController, QbStudentQuizController, QbStudentWalletOrderController, QbWithdrawalController, QbWriterController};
use App\Http\Controllers\Privacy\StudentPrivacyController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Shared\{AuditLogController, DashboardController, NotificationController};
use App\Http\Controllers\SuperAdmin\{InstitutionController, TenantPurgeController, UniversalSmsController};
use App\Http\Controllers\Auth\{LoginController, PasswordResetController, SessionController};
use App\Http\Controllers\Hr\{StaffController,StaffAttendanceController,TeacherAttendanceController,LeaveTypeController,LeaveController};
use App\Http\Controllers\Hr\{SalaryComponentController,SalaryStructureController,SalaryRevisionController,IncrementBatchController,BonusSchemeController,PayAccountController,SalaryAdvanceController,SalaryAdjustmentController};
use Illuminate\Support\Facades\Route;

// Structure: docs/templates/laravel-core-files.md "routes/api.php". Every group runs on exactly one kind of host.
Route::prefix('v1')->group(function () {

    // ─── 1. Any host ───────────────────────────────────────────
    Route::middleware(['tenant:optional', 'locale'])->group(function () {
        Route::get('/health',                 HealthController::class);   // invokable: a closure would break route:cache
        Route::get('/bootstrap',              [BootstrapController::class, 'show']);
        Route::post('/auth/login',            [LoginController::class, 'login'])->middleware('throttle:login');
        Route::post('/auth/verify-otp',       [LoginController::class, 'verifyOtp'])->middleware('throttle:otp');   // D68 (4)
        Route::post('/auth/google',           [LoginController::class, 'google'])->middleware('throttle:login');   // R2.1.1 / D111 (3)
        Route::post('/auth/forgot-password',  [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:login');
        Route::post('/auth/reset-password',   [PasswordResetController::class, 'reset'])->middleware('throttle:login');

        // Shared by Super Admin (central host) and tenant users (their own host) - one route, host-aware check
        Route::middleware(['auth:sanctum', 'host.user'])->group(function () {
            Route::post('/auth/logout',       [LoginController::class, 'logout']);
            Route::get('/auth/me',            [LoginController::class, 'me']);
            Route::post('/uploads/from-link', \App\Http\Controllers\Uploads\LinkFileController::class)->middleware(['password.fresh', 'throttle:link-file']);   // D394 (3) UPL.3
        });
    });

    // D58: bKash brings the payer back here after an SMS-wallet recharge (central host, no login - `ref` finds our own record)
    Route::middleware(['tenant:central', 'throttle:60,1'])->get('/billing/bkash/callback', [\App\Http\Controllers\Billing\SmsRechargeCallbackController::class, 'bkash']);
    // D187 SUB.2: bKash brings the payer back here after paying for module subscriptions (central host, no login - `ref` finds our record)
    Route::middleware(['tenant:central', 'throttle:60,1'])->get('/billing/subscription/bkash/callback', [\App\Http\Controllers\Billing\SubscriptionCallbackController::class, 'bkash']);
    // QB.9: bKash brings a student back here after paying for question-bank items (`ref` finds our own order; central host, no login)
    Route::middleware(['tenant:central', 'throttle:60,1'])->get('/qb/student-orders/bkash/callback', [QbStudentOrderCallbackController::class, 'bkash']);
    // D218 WAL.3: bKash brings a student back here after topping up their own wallet (central host, no login - `ref` finds our record)
    Route::middleware(['tenant:central', 'throttle:60,1'])->get('/wallet/student/bkash/callback', [\App\Http\Controllers\Wallet\StudentWalletCallbackController::class, 'bkash']);
    // D217 OPAY.1: a payment provider notifies us here (central host, no login - the ref finds the row; the adapter authenticates)
    Route::middleware(['tenant:central', 'throttle:120,1'])->match(['get', 'post'], '/fees/payment/{gateway}/notify', [\App\Http\Controllers\Payments\FeePaymentCallbackController::class, 'notify'])->where('gateway', '[a-z0-9_]{1,30}');
    if (!app()->environment('production')) {   // the fake gateway's "customer paid" simulator: dev and tests only
        Route::middleware(['tenant:central', 'throttle:60,1'])->post('/dev/fakeqr/pay', [\App\Http\Controllers\Payments\FeePaymentCallbackController::class, 'fakePay']);
    }
    // QB.10: the platform's public quizzes (central host, no login; checked on the server, nothing saved, never the right answers)
    Route::middleware(['tenant:central', 'locale', 'throttle:public-quiz'])->prefix('public/qb')->group(function () {
        Route::get('/quizzes',                            [QbPublicQuizController::class, 'index']);
        Route::get('/quizzes/{id}',                       [QbPublicQuizController::class, 'show'])->whereNumber('id');
        Route::post('/quizzes/{id}/check',                [QbPublicQuizController::class, 'check'])->whereNumber('id');
    });

    // D251 LND.1: the SN-LMS landing page data (central host, no login)
    Route::middleware(['tenant:central', 'locale', 'throttle:60,1'])->get('/public/platform', [\App\Http\Controllers\Platform\PlatformLandingController::class, 'show']);
    Route::middleware(['tenant:central', 'throttle:120,1'])->get('/public/platform/logo', [\App\Http\Controllers\Platform\PlatformLandingController::class, 'logo']);   // D262 LOGO.1

    // D90: central-host recipient activation; public creation remains disabled by default.
    Route::middleware(['tenant:central', 'locale'])->group(function () {
        Route::post('/public/institutions', [\App\Http\Controllers\Auth\PublicInstitutionSignupController::class, 'store'])->middleware('throttle:signup');
        Route::post('/public/institutions/{id}/verify', [\App\Http\Controllers\Auth\PublicInstitutionSignupController::class, 'verify'])->middleware('throttle:activation-verify')->whereNumber('id');
        Route::post('/public/institutions/{id}/verification', [\App\Http\Controllers\Auth\PublicInstitutionSignupController::class, 'resend'])->middleware('throttle:activation-resend')->whereNumber('id');
        // D165 (1) ST.1: a student's own registration (the account lives on learn.<base domain>, active once the mobile code is entered)
        Route::get('/public/learners/class-levels', [\App\Http\Controllers\Learner\LearnerSignupController::class, 'classLevels'])->middleware('throttle:30,1');
        Route::post('/public/learners', [\App\Http\Controllers\Learner\LearnerSignupController::class, 'store'])->middleware('throttle:signup');
        Route::post('/public/learners/{id}/verify', [\App\Http\Controllers\Learner\LearnerSignupController::class, 'verify'])->middleware('throttle:activation-verify')->whereNumber('id');
        Route::post('/public/learners/{id}/resend', [\App\Http\Controllers\Learner\LearnerSignupController::class, 'resend'])->middleware('throttle:activation-resend')->whereNumber('id');
        // D390 (4) TCH.1: a teacher's own registration (the account lives on teach.<base domain>)
        Route::post('/public/teacher-accounts', [\App\Http\Controllers\Learner\TeacherRegistrationController::class, 'store'])->middleware('throttle:signup');
        Route::post('/public/teacher-accounts/{id}/verify', [\App\Http\Controllers\Learner\TeacherRegistrationController::class, 'verify'])->middleware('throttle:activation-verify')->whereNumber('id');
        Route::post('/public/teacher-accounts/{id}/resend', [\App\Http\Controllers\Learner\TeacherRegistrationController::class, 'resend'])->middleware('throttle:activation-resend')->whereNumber('id');
    });

    // D350 GDE.2: the Super Admin edits the platform-wide page guide texts (no tenant rows, so no tenancy bypass)
    Route::middleware(['tenant:central', 'locale', 'auth:sanctum', 'role:super_admin'])->prefix('platform')->group(function () {
        Route::get('/page-guides', [\App\Http\Controllers\Guides\PlatformPageGuideController::class, 'index']);
        Route::put('/page-guides/{page}', [\App\Http\Controllers\Guides\PlatformPageGuideController::class, 'update'])->where('page', \App\Http\Controllers\Guides\PageGuideController::KEY);
    });

    // ─── 2. Central host only: Super Admin (Step 4.7 dashboard, Step 5.3 panel) ───
    Route::middleware(['tenant:central', 'locale', 'auth:sanctum', 'role:super_admin', 'tenancy.bypass'])->prefix('super')->group(function () {
        Route::get('/dashboard',              [DashboardController::class, 'superAdmin']);
        // Step 5.3 (D55-D58): institutions, their SMS wallet, the universal SMS API
        Route::post('/institutions/{id}/approve-registration', [\App\Http\Controllers\Auth\InstitutionApprovalController::class, 'approve'])->whereNumber('id');
        Route::get('/institutions',                   [InstitutionController::class, 'index']);
        Route::post('/institutions',                  [InstitutionController::class, 'store']);
        Route::get('/institutions/{id}',              [InstitutionController::class, 'show'])->whereNumber('id');
        Route::put('/institutions/{id}',              [InstitutionController::class, 'update'])->whereNumber('id');
        Route::delete('/institutions/{id}',           [InstitutionController::class, 'destroy'])->whereNumber('id');
        Route::patch('/institutions/{id}/toggle',     [InstitutionController::class, 'toggleStatus'])->whereNumber('id');
        Route::post('/institutions/{id}/direct-activation', [InstitutionController::class, 'activateDirectly'])->whereNumber('id')->middleware('throttle:10,1');   // D170 (3)
        Route::post('/institutions/{id}/sms-credits', [SmsCreditController::class, 'adjust'])->whereNumber('id');
        Route::get('/institutions/{id}/admin-handovers', [\App\Http\Controllers\Admin\AdminHandoverController::class, 'forSuper'])->whereNumber('id');   // D287 (4) ADH.1
        Route::get('/sms-settings',                   [UniversalSmsController::class, 'show']);
        Route::get('/sms-senders',                    [UniversalSmsController::class, 'senders']);   // D261 SAP.1 (read-only)
        // D260 SAP.2: the ready-made looks (docs/THEMING.md)
        Route::get('/theme-presets',                  [\App\Http\Controllers\SuperAdmin\ThemePresetController::class, 'index']);
        Route::post('/theme-presets',                 [\App\Http\Controllers\SuperAdmin\ThemePresetController::class, 'store']);
        Route::put('/theme-presets/{id}',             [\App\Http\Controllers\SuperAdmin\ThemePresetController::class, 'update'])->whereNumber('id');
        Route::delete('/theme-presets/{id}',          [\App\Http\Controllers\SuperAdmin\ThemePresetController::class, 'destroy'])->whereNumber('id');
        // D260 SAP.3: every institution's own domains (docs/modules/custom-domain.md, D270)
        Route::get('/domains', [\App\Http\Controllers\SuperAdmin\DomainApprovalController::class, 'index']);
        Route::post('/domains/{id}/approve', [\App\Http\Controllers\SuperAdmin\DomainApprovalController::class, 'approve'])->whereNumber('id');
        Route::post('/domains/{id}/reject', [\App\Http\Controllers\SuperAdmin\DomainApprovalController::class, 'reject'])->whereNumber('id');
        Route::post('/domains/{id}/disable', [\App\Http\Controllers\SuperAdmin\DomainApprovalController::class, 'disable'])->whereNumber('id');
        Route::post('/domains/{id}/recheck', [\App\Http\Controllers\SuperAdmin\DomainApprovalController::class, 'recheck'])->whereNumber('id')->middleware('throttle:30,1');
        // D250 MB.1: head offices and branches
        Route::get('/branches',                       [\App\Http\Controllers\SuperAdmin\SuperBranchController::class, 'index']);
        Route::post('/branches/link',                 [\App\Http\Controllers\SuperAdmin\SuperBranchController::class, 'link']);
        Route::post('/branches/{id}/unlink',          [\App\Http\Controllers\SuperAdmin\SuperBranchController::class, 'unlink'])->whereNumber('id');
        Route::post('/branches/{id}/activate',        [\App\Http\Controllers\SuperAdmin\SuperBranchController::class, 'activate'])->whereNumber('id');
        // D251 LND.1: the SN-LMS landing page's promotional video
        Route::get('/landing',                        [\App\Http\Controllers\SuperAdmin\SuperLandingController::class, 'show']);
        Route::put('/landing',                        [\App\Http\Controllers\SuperAdmin\SuperLandingController::class, 'update']);
        // D262 LOGO.1: the platform's own logo (default: the SN-LMS mark)
        Route::post('/settings/logo',                 [\App\Http\Controllers\SuperAdmin\SuperLandingController::class, 'uploadLogo'])->middleware('throttle:20,1');
        Route::delete('/settings/logo',               [\App\Http\Controllers\SuperAdmin\SuperLandingController::class, 'deleteLogo']);
        // D165 ST.2: SSC / HSC exam batches (moving the exam end date moves every purchase made under the batch)
        Route::get('/qb/exam-batches',                [\App\Http\Controllers\SuperAdmin\QbExamBatchController::class, 'index']);
        Route::post('/qb/exam-batches',               [\App\Http\Controllers\SuperAdmin\QbExamBatchController::class, 'store']);
        Route::put('/qb/exam-batches/{id}',           [\App\Http\Controllers\SuperAdmin\QbExamBatchController::class, 'update'])->whereNumber('id');
        Route::get('/qb/student-sources',             [\App\Http\Controllers\SuperAdmin\QbStudentSourceController::class, 'show']);   // D382 QBSRC.1
        Route::put('/qb/student-sources',             [\App\Http\Controllers\SuperAdmin\QbStudentSourceController::class, 'update']);
        // D391 QBUP.1: the questions of one import with their ids
        Route::get('/qb/updates/imports/{id}/questions.json', [\App\Http\Controllers\QuestionBank\QbBulkUpdateController::class, 'questions'])->whereUuid('id')->middleware('throttle:20,1');
        // D391 QBUP.2: a file of new answers for questions in the bank - upload, old beside new, write the chosen ones
        Route::post('/qb/updates',                    [\App\Http\Controllers\QuestionBank\QbBulkUpdateController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/qb/updates/{id}',                [\App\Http\Controllers\QuestionBank\QbBulkUpdateController::class, 'show'])->whereUuid('id');
        Route::get('/qb/updates/{id}/questions',      [\App\Http\Controllers\QuestionBank\QbBulkUpdateController::class, 'compare'])->whereUuid('id');
        Route::post('/qb/updates/{id}/apply',         [\App\Http\Controllers\QuestionBank\QbBulkUpdateController::class, 'apply'])->whereUuid('id');
        // D387 (3) QBL.3: reported comments of every institution
        Route::get('/qb/comment-reviews',             [\App\Http\Controllers\QuestionBank\QbCommentReviewController::class, 'all']);
        Route::put('/qb/comment-reviews/{id}',        [\App\Http\Controllers\QuestionBank\QbCommentReviewController::class, 'decide'])->whereNumber('id');
        // D164 AI-P1.5: the assistant's free answers and daily limit, and its usage report
        Route::get('/ai-settings',                    [\App\Http\Controllers\Ai\AiPlatformController::class, 'settings']);
        Route::put('/ai-settings',                    [\App\Http\Controllers\Ai\AiPlatformController::class, 'update']);
        Route::get('/ai-report',                      [\App\Http\Controllers\Ai\AiPlatformController::class, 'report']);
        // D166 AI-Q4 part 2: the platform help articles (write, edit -> draft, approve) and the Super Admin panel's own help question
        Route::get('/ai-help-articles',               [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'superIndex']);
        Route::post('/ai-help-articles',              [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'superStore']);
        Route::put('/ai-help-articles/{id}',          [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'superUpdate'])->whereNumber('id');
        Route::post('/ai-help-articles/{id}/approve', [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'superApprove'])->whereNumber('id');
        Route::post('/ai-help',                       [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'superAsk'])->middleware('throttle:60,1');
        Route::put('/sms-settings',                   [UniversalSmsController::class, 'update']);
        // D187 SUB.1: each paid module's one price (monthly / yearly); a change is a new row
        Route::get('/module-prices',                  [\App\Http\Controllers\SuperAdmin\ModulePriceController::class, 'index']);
        Route::post('/module-prices',                 [\App\Http\Controllers\SuperAdmin\ModulePriceController::class, 'store']);
        Route::get('/online-quiz-fees', [\App\Http\Controllers\OnlineQuiz\SuperOnlineQuizFeeController::class, 'show']);   // D247
        Route::put('/online-quiz-fees', [\App\Http\Controllers\OnlineQuiz\SuperOnlineQuizFeeController::class, 'update']);
        // D281 CDM.3: buying domains through Cloudflare Registrar - the switch, the taka rate and fee, and every purchase
        Route::get('/domain-purchase-settings', [\App\Http\Controllers\Admin\SuperDomainPurchaseController::class, 'show']);
        Route::put('/domain-purchase-settings', [\App\Http\Controllers\Admin\SuperDomainPurchaseController::class, 'update']);
        Route::get('/domain-purchases',         [\App\Http\Controllers\Admin\SuperDomainPurchaseController::class, 'index']);
        // D187 SUB.2: coupons (percent; pausing stops new redemptions)
        // D193 EXP.1 (D38): back an institution up; restore an export / backup as a NEW institution
        Route::post('/institutions/{id}/backup',    [\App\Http\Controllers\Export\SuperExportController::class, 'backup'])->whereNumber('id');
        Route::post('/institutions/import',           [\App\Http\Controllers\Export\SuperExportController::class, 'import']);
        // D390 GIFT.3: opening balances
        Route::get('/wallet/welcome-offers',             [\App\Http\Controllers\Wallet\WelcomeOfferController::class, 'index']);
        Route::post('/wallet/welcome-offers',            [\App\Http\Controllers\Wallet\WelcomeOfferController::class, 'store']);
        Route::patch('/wallet/welcome-offers/{id}',      [\App\Http\Controllers\Wallet\WelcomeOfferController::class, 'update'])->whereNumber('id');
        // D390 GIFT.2: gift coupons
        Route::get('/wallet/gift-coupons',               [\App\Http\Controllers\Wallet\GiftCouponController::class, 'index']);
        Route::post('/wallet/gift-coupons',              [\App\Http\Controllers\Wallet\GiftCouponController::class, 'store']);
        Route::post('/wallet/gift-coupons/{id}/stop',    [\App\Http\Controllers\Wallet\GiftCouponController::class, 'stop'])->whereNumber('id');
        // D390 GIFT.1: a wallet credited for cash handed over
        Route::get('/wallet/cash',                       [\App\Http\Controllers\Wallet\CashRechargeController::class, 'index']);
        Route::get('/wallet/cash/find',                  [\App\Http\Controllers\Wallet\CashRechargeController::class, 'find']);
        Route::post('/wallet/cash',                      [\App\Http\Controllers\Wallet\CashRechargeController::class, 'store']);
        Route::post('/wallet/cash/{wallet}/{id}/reverse', [\App\Http\Controllers\Wallet\CashRechargeController::class, 'reverse'])->whereNumber('id');
        // D218 WAL.1: manual wallet top-ups of every institution, and where to send the money
        Route::get('/wallet/recharge-requests',               [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'index']);
        Route::get('/wallet/recharge-requests/{id}/receipt',  [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'receipt'])->whereNumber('id');
        Route::post('/wallet/recharge-requests/{id}/approve', [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'approve'])->whereNumber('id');
        Route::post('/wallet/recharge-requests/{id}/reject',  [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'reject'])->whereNumber('id');
        Route::get('/wallet/instructions',                    [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'instructions']);
        Route::put('/wallet/instructions',                    [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'updateInstructions']);
        // D263 WQR.1: the Bangla QR image shown on every institution's wallet page
        Route::get('/wallet/bangla-qr',                       [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'banglaQr']);
        Route::post('/wallet/bangla-qr',                      [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'uploadBanglaQr'])->middleware('throttle:20,1');
        Route::delete('/wallet/bangla-qr',                    [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'deleteBanglaQr']);
        // D264 WQR.3: each method's account number, label and QR
        Route::get('/wallet/channels',                        [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'channels']);
        Route::put('/wallet/channels/{method}',               [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'updateChannel']);
        Route::get('/wallet/channels/{method}/qr',            [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'channelQr']);
        Route::post('/wallet/channels/{method}/qr',           [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'uploadChannelQr'])->middleware('throttle:20,1');
        Route::delete('/wallet/channels/{method}/qr',         [\App\Http\Controllers\Wallet\SuperWalletRechargeController::class, 'deleteChannelQr']);
        // D217 OPAY.3: online fee payments of every institution - the review queue
        Route::get('/online-payments',                [\App\Http\Controllers\Payments\SuperOnlinePaymentController::class, 'index']);
        Route::post('/online-payments/{id}/resolve',  [\App\Http\Controllers\Payments\SuperOnlinePaymentController::class, 'resolve'])->whereNumber('id');
        Route::post('/online-payments/{id}/verify',   [\App\Http\Controllers\Payments\SuperOnlinePaymentController::class, 'verify'])->whereNumber('id');
        // D193 SUP.1: the platform's support queue
        Route::get('/support/tickets',                [\App\Http\Controllers\Support\SuperSupportController::class, 'index']);
        Route::get('/support/tickets/{id}',           [\App\Http\Controllers\Support\SuperSupportController::class, 'show'])->whereNumber('id');
        Route::post('/support/tickets/{id}/messages', [\App\Http\Controllers\Support\SuperSupportController::class, 'message'])->whereNumber('id');
        Route::post('/support/tickets/{id}/assign',   [\App\Http\Controllers\Support\SuperSupportController::class, 'assign'])->whereNumber('id');
        Route::post('/support/tickets/{id}/status',   [\App\Http\Controllers\Support\SuperSupportController::class, 'status'])->whereNumber('id');
        Route::get('/coupons',                        [\App\Http\Controllers\SuperAdmin\CouponController::class, 'index']);
        Route::post('/coupons',                       [\App\Http\Controllers\SuperAdmin\CouponController::class, 'store']);
        Route::patch('/coupons/{id}/status',          [\App\Http\Controllers\SuperAdmin\CouponController::class, 'status'])->whereNumber('id');
        Route::get('/subscriptions',                  [\App\Http\Controllers\SuperAdmin\SubscriptionStatusController::class, 'index']);   // D187 SUB.3
        // Step 8.1 (D27, privacy-and-consent.md 5.3): remove an institution for good - manual, two steps
        Route::get('/tenant-purge/candidates',                      [TenantPurgeController::class, 'candidates']);
        Route::post('/tenant-purge/{institutionId}/dry-run',        [TenantPurgeController::class, 'dryRun'])->whereNumber('institutionId');
        Route::post('/tenant-purge/{institutionId}/execute',        [TenantPurgeController::class, 'execute'])->whereNumber('institutionId');
        // QB.2 (D65): the platform's writers and moderators (switched off, never deleted)
        Route::get('/qb/writers',                     [QbWriterController::class, 'index']);
        Route::post('/qb/writers',                    [QbWriterController::class, 'store']);
        Route::patch('/qb/writers/{id}',              [QbWriterController::class, 'update'])->whereNumber('id');
        // QB.6 (D66): prices (a change = a new row) and the free / partly-free / discount rules (switched off, never deleted)
        Route::get('/qb/prices',                      [QbPricingController::class, 'prices']);
        Route::post('/qb/prices',                     [QbPricingController::class, 'storePrice']);
        Route::get('/qb/price-rules',                 [QbPricingController::class, 'rules']);
        Route::post('/qb/price-rules/preview',        [QbPricingController::class, 'preview']);
        // QB.10: quiz packages and quizzes
        Route::get('/qb/quiz-packages',               [QbQuizController::class, 'packages']);
        Route::post('/qb/quiz-packages',              [QbQuizController::class, 'storePackage']);
        Route::put('/qb/quiz-packages/{id}',          [QbQuizController::class, 'updatePackage'])->whereNumber('id');
        Route::get('/qb/quizzes',                     [QbQuizController::class, 'index']);
        Route::get('/qb/quizzes/{id}',                [QbQuizController::class, 'show'])->whereNumber('id');
        Route::post('/qb/quizzes',                    [QbQuizController::class, 'store']);
        Route::put('/qb/quizzes/{id}',                [QbQuizController::class, 'update'])->whereNumber('id');
        // QB.10b: writers' share, minimum withdrawal, withdrawal requests paid by hand or rejected
        Route::get('/qb/writer-settings',             [QbWithdrawalController::class, 'settings']);
        Route::put('/qb/writer-settings',             [QbWithdrawalController::class, 'updateSettings']);
        Route::get('/qb/withdrawals',                 [QbWithdrawalController::class, 'index']);
        Route::post('/qb/withdrawals/{id}/pay',       [QbWithdrawalController::class, 'pay'])->whereNumber('id');
        Route::post('/qb/withdrawals/{id}/reject',    [QbWithdrawalController::class, 'reject'])->whereNumber('id');
        Route::post('/qb/price-rules',                [QbPricingController::class, 'storeRule']);
        Route::put('/qb/price-rules/{id}',            [QbPricingController::class, 'updateRule'])->whereNumber('id');
        // QB.1 (D65): the question-bank curriculum class → subject → chapter → topic
        Route::get('/qb/curriculum',                  [QbCurriculumController::class, 'tree']);
        // R2.1.5 (D126 (3)): qbank's assessment blueprints (before the {kind} routes so "blueprints" is not read as a kind)
        Route::get('/qb/blueprints',                  [QbBlueprintController::class, 'index']);
        Route::post('/qb/blueprints',                 [QbBlueprintController::class, 'store']);
        Route::put('/qb/blueprints/{id}',             [QbBlueprintController::class, 'update'])->whereNumber('id');
        Route::delete('/qb/blueprints/{id}',          [QbBlueprintController::class, 'destroy'])->whereNumber('id');
        Route::post('/qb/{kind}',                     [QbCurriculumController::class, 'store']);
        Route::put('/qb/{kind}/{id}',                 [QbCurriculumController::class, 'update'])->whereNumber('id');
        Route::delete('/qb/{kind}/{id}',              [QbCurriculumController::class, 'destroy'])->whereNumber('id');
    });

    // ─── 2b. Central host: the question-bank writers' panel (D65, QB.2) - platform content only, no tenant bound, no bypass ───
    Route::middleware(['tenant:central', 'locale', 'auth:sanctum', 'role:content_writer,content_moderator,super_admin', 'password.fresh'])->prefix('writer')->group(function () {
        Route::patch('/change-password',              [QbWriterController::class, 'changePassword']);
        // D365 BELL.3: the bell of the platform's own people (the Super Admin too) - each sees only the own rows
        Route::get('/notifications',                  [NotificationController::class, 'index']);
        Route::patch('/notifications/read-all',       [NotificationController::class, 'markAllRead']);
        Route::patch('/notifications/{id}/read',      [NotificationController::class, 'markRead']);
        // D378 (5) WPUSH.3: push to the own browser on the central host
        Route::put('/push-device',                    [\App\Http\Controllers\Push\PushDeviceController::class, 'store']);
        Route::delete('/push-device',                 [\App\Http\Controllers\Push\PushDeviceController::class, 'destroy']);
        Route::get('/push-preference',                [\App\Http\Controllers\Push\PushDeviceController::class, 'preference']);
        Route::put('/push-preference',                [\App\Http\Controllers\Push\PushDeviceController::class, 'setPreference']);
        Route::get('/dashboard',                      [QbWriterController::class, 'dashboard']);   // R2.1.1 (D110)
        // D164 (3) AI-P1.4: the review of the AI assistant's answers
        Route::get('/ai-reviews',                     [\App\Http\Controllers\Ai\AiReviewController::class, 'index']);
        Route::put('/ai-reviews/{id}',                [\App\Http\Controllers\Ai\AiReviewController::class, 'update'])->whereNumber('id');
        // D389 QBL.4: answers to comments on questions
        Route::get('/comments',                       [\App\Http\Controllers\QuestionBank\QbCommentReplyController::class, 'index']);
        Route::post('/comments/{id}/reply',           [\App\Http\Controllers\QuestionBank\QbCommentReplyController::class, 'store'])->whereNumber('id')->middleware('throttle:30,1');
        Route::delete('/comments/{id}',               [\App\Http\Controllers\QuestionBank\QbCommentReplyController::class, 'destroy'])->whereNumber('id');
        // QB.10b: the writer's own earnings and withdrawal requests
        Route::middleware('role:content_writer')->group(function () {
            Route::get('/earnings',                   [QbEarningController::class, 'summary']);
            Route::get('/withdrawals',                [QbEarningController::class, 'withdrawals']);
            Route::post('/withdrawals',               [QbEarningController::class, 'requestWithdrawal'])->middleware('throttle:10,1');
        });
        Route::get('/curriculum',                     [QbQuestionController::class, 'curriculum']);
        // D141: writers may create shared curriculum entries, but only Super Admins may manage/update/delete the catalogue.
        Route::post('/qb/{kind}',                     [QbCurriculumController::class, 'store'])
            ->middleware('role:content_writer,super_admin')->where('kind', 'subjects|chapters|topics|curriculum-versions|curriculum-nodes');
        Route::get('/question-types',                 [QbQuestionController::class, 'types']);
        Route::get('/questions',                      [QbQuestionController::class, 'index']);
        Route::post('/questions',                     [QbQuestionController::class, 'store'])->middleware('role:content_writer,super_admin');
        Route::get('/questions/{id}',                 [QbQuestionController::class, 'show'])->whereNumber('id');
        Route::put('/questions/{id}',                 [QbQuestionController::class, 'update'])->whereNumber('id')->middleware('role:content_writer,super_admin');
        Route::get('/questions/{id}/revisions',       [QbQuestionController::class, 'revisions'])->whereNumber('id');
        Route::post('/media',                         [QbMediaController::class, 'store'])->middleware('role:content_writer,super_admin');
        // R2.1.2 (D115, D116): qbank's graph datasets (the {id} is the dataset's uuid) - writers their own, moderators read, the Super Admin all
        Route::post('/question-finder',               [QbFinderController::class, 'search'])->middleware('throttle:10,1');   // R2.1.2 (D114 (3))
        Route::get('/graph-datasets/capabilities',    [QbGraphDatasetController::class, 'capabilities']);   // D118 (5)
        Route::get('/graph-datasets',                 [QbGraphDatasetController::class, 'index']);
        Route::post('/graph-datasets',                [QbGraphDatasetController::class, 'store'])->middleware(['role:content_writer,super_admin', 'throttle:60,1']);
        Route::get('/graph-datasets/{id}',            [QbGraphDatasetController::class, 'show'])->whereUuid('id');
        Route::put('/graph-datasets/{id}',            [QbGraphDatasetController::class, 'update'])->whereUuid('id')->middleware('role:content_writer,super_admin');
        Route::delete('/graph-datasets/{id}',         [QbGraphDatasetController::class, 'destroy'])->whereUuid('id')->middleware('role:content_writer,super_admin');
        // R2.1.3 (D123): JSON/TOON import into staging - writers and the Super Admin
        Route::middleware('role:content_writer,super_admin')->group(function () {
            Route::get('/imports',                    [QbImportController::class, 'index']);
            Route::get('/imports/schema.json',        [QbImportController::class, 'schema']);
            Route::get('/imports/example.{format}',   [QbImportController::class, 'example'])->whereIn('format', ['json', 'toon', 'zip']);
            Route::post('/imports',                   [QbImportController::class, 'store'])->middleware('throttle:10,1');
            Route::get('/imports/{id}',               [QbImportController::class, 'show'])->whereUuid('id');
            Route::get('/imports/{id}/records',       [QbImportController::class, 'records'])->whereUuid('id');
            Route::get('/imports/{id}/errors.csv',    [QbImportController::class, 'errors'])->whereUuid('id');
            Route::post('/imports/{id}/resume',       [QbImportController::class, 'resume'])->whereUuid('id');
            Route::patch('/imports/{id}/records/{record}', [QbImportController::class, 'edit'])->whereUuid('id')->whereNumber('record');
            Route::post('/imports/{id}/records/{record}/open-editor', [QbImportController::class, 'openEditor'])->whereUuid('id')->whereNumber('record')->middleware('throttle:10,1');
            Route::post('/imports/{id}/records/{record}/duplicate', [QbImportController::class, 'duplicate'])->whereUuid('id')->whereNumber('record');
            Route::post('/imports/{id}/records/{record}/reject', [QbImportController::class, 'reject'])->whereUuid('id')->whereNumber('record');   // D124
            Route::get('/imports/{id}/source.pdf',    [QbImportController::class, 'source'])->whereUuid('id');
            Route::post('/imports/{id}/settings',     [QbImportController::class, 'settings'])->whereUuid('id');
            Route::post('/imports/{id}/select',       [QbImportController::class, 'select'])->whereUuid('id');
            Route::post('/imports/{id}/finalize',     [QbImportController::class, 'finalize'])->whereUuid('id')->middleware('throttle:qb-import-send');
        });
        Route::post('/questions/{id}/submit',         [QbQuestionController::class, 'submit'])->whereNumber('id')->middleware('role:content_writer,super_admin');
        Route::post('/questions/{id}/publish',        [QbQuestionController::class, 'publish'])->whereNumber('id')->middleware('role:content_moderator,super_admin');
        Route::post('/questions/{id}/reject',         [QbQuestionController::class, 'reject'])->whereNumber('id')->middleware('role:content_moderator,super_admin');
        // QB.5: topic concepts and resources (slide / book / pdf as a PDF) - the same review flow as a question
        Route::get('/concepts',                       [QbConceptController::class, 'index']);
        Route::post('/concepts',                      [QbConceptController::class, 'store'])->middleware('role:content_writer,super_admin');
        Route::get('/concepts/{id}',                  [QbConceptController::class, 'show'])->whereNumber('id');
        Route::put('/concepts/{id}',                  [QbConceptController::class, 'update'])->whereNumber('id')->middleware('role:content_writer,super_admin');
        Route::post('/concepts/{id}/submit',          [QbConceptController::class, 'submit'])->whereNumber('id')->middleware('role:content_writer,super_admin');
        Route::post('/concepts/{id}/publish',         [QbConceptController::class, 'publish'])->whereNumber('id')->middleware('role:content_moderator,super_admin');
        Route::post('/concepts/{id}/reject',          [QbConceptController::class, 'reject'])->whereNumber('id')->middleware('role:content_moderator,super_admin');
        Route::post('/resource-files',                [QbResourceController::class, 'upload'])->middleware('role:content_writer,super_admin');
        Route::get('/resources',                      [QbResourceController::class, 'index']);
        Route::post('/resources',                     [QbResourceController::class, 'store'])->middleware('role:content_writer,super_admin');
        Route::get('/resources/{id}',                 [QbResourceController::class, 'show'])->whereNumber('id');
        Route::put('/resources/{id}',                 [QbResourceController::class, 'update'])->whereNumber('id')->middleware('role:content_writer,super_admin');
        Route::post('/resources/{id}/submit',         [QbResourceController::class, 'submit'])->whereNumber('id')->middleware('role:content_writer,super_admin');
        Route::post('/resources/{id}/publish',        [QbResourceController::class, 'publish'])->whereNumber('id')->middleware('role:content_moderator,super_admin');
        Route::post('/resources/{id}/reject',         [QbResourceController::class, 'reject'])->whereNumber('id')->middleware('role:content_moderator,super_admin');
    });

    // D379 LGL.1: the institution's published privacy policy and terms, whatever its modules are
    Route::get('/public/legal/{doc}', [\App\Http\Controllers\Public\PublicLegalController::class, 'show'])->whereIn('doc', ['privacy', 'terms'])->middleware(['tenant', 'locale', 'throttle:60,1']);

    // D202 PUB.2: the institution's public website on its own host, no login (docs/modules/public-website.md "API")
    Route::middleware(['tenant', 'locale', 'module:public_site', 'throttle:60,1'])->prefix('public')->group(function () {
        Route::get('/site',        [\App\Http\Controllers\Public\PublicSiteController::class, 'show']);
        Route::get('/notices',     [\App\Http\Controllers\Public\PublicSiteController::class, 'notices']);
        Route::get('/manifest',    [\App\Http\Controllers\Public\PublicManifestController::class, 'show']);   // D364 LOGO.2
        Route::post('/admission',  [\App\Http\Controllers\Public\PublicAdmissionController::class, 'store'])->middleware('throttle:admission');
        Route::get('/admission/status', [\App\Http\Controllers\Admission\PublicAdmissionStatusController::class, 'status'])->middleware(['module:admission_cycle', 'throttle:admission-status']);   // D209 ACY.5
        Route::get('/admission/cycles', [\App\Http\Controllers\Admission\PublicAdmissionStatusController::class, 'cycles'])->middleware('module:admission_cycle');   // D209 ACY.5
        Route::get('/verify/{code}', [\App\Http\Controllers\Documents\CertificateController::class, 'verify'])->where('code', '[A-Za-z0-9]{1,16}')->middleware(['module:certificates', 'throttle:verify-code']);   // D210 CERT.1
        Route::get('/calendar',    [\App\Http\Controllers\Calendar\PublicCalendarController::class, 'show'])->middleware('module:academic_calendar');   // D213 CAL.2
        // D286 WEB.1: teacher cards, founders / committee / former staff, successful students, approved parent comments
        Route::get('/teachers',     [\App\Http\Controllers\Public\PublicPeopleController::class, 'teachers']);
        Route::get('/people',       [\App\Http\Controllers\Public\PublicPeopleController::class, 'people']);
        Route::get('/achievers',    [\App\Http\Controllers\Public\PublicPeopleController::class, 'achievers']);
        Route::get('/testimonials', [\App\Http\Controllers\Public\PublicPeopleController::class, 'testimonials']);
        Route::get('/gallery',      [\App\Http\Controllers\Public\PublicGalleryController::class, 'index']);   // D364 GAL.1
        Route::get('/gallery/{id}', [\App\Http\Controllers\Public\PublicGalleryController::class, 'show'])->whereNumber('id');
        Route::get('/alumni',      [\App\Http\Controllers\Alumni\AlumniController::class, 'directory'])->middleware('module:alumni');   // D243 ALM.1: verified entries only, no contact data; 404 while switched off
        Route::get('/admission/cycle/{id}/transparency', [\App\Http\Controllers\Admission\AdmissionListController::class, 'transparency'])->whereNumber('id')->middleware('module:admission_cycle');   // D209 ACY.3
    });

    // D324 FEE.4: a receipt's QR page - view only, no login, a long random code, never indexed; 404 when switched off
    Route::middleware(['tenant', 'locale', 'module:fees', 'throttle:verify-code'])->get('/public/fee-receipts/{code}', [\App\Http\Controllers\Public\PublicFeeReceiptController::class, 'show'])->where('code', '[A-Za-z0-9]{48}');

    // D249 ADV.1: signed punches from an attendance device on its institution's host - no login; the HMAC is the credential (attendance-devices.md section 3)
    Route::middleware(['tenant', 'device.auth', 'module:attendance_devices', 'throttle:device'])->post('/device/punches', [\App\Http\Controllers\Devices\DevicePunchIngestController::class, 'store']);

    // D383 WIFI.1: an attendance phone's background work - no login; its own key is the credential and opens nothing else
    Route::middleware(['tenant', 'locale', 'throttle:presence', 'presence.key', 'module:teacher_attendance'])->group(function () {
        Route::post('/presence/events', [\App\Http\Controllers\Presence\PresenceController::class, 'events']);
        Route::post('/presence/status', [\App\Http\Controllers\Presence\PresenceController::class, 'status']);
    });

    // D90: recipient staff activation is tenant-bound but does not require an existing login.
    // D250 MB.2: the branch host exchanges a one-time head office entry code for the branch session - tenant-bound, no login
    Route::middleware(['tenant', 'locale', 'throttle:10,1'])->post('/branch-session/start', [\App\Http\Controllers\Branches\BranchSessionController::class, 'start']);
    Route::middleware(['tenant', 'locale', 'throttle:activation-verify'])->post('/auth/activate', [\App\Http\Controllers\Auth\AccountActivationController::class, 'store']);

    // ─── 3. Tenant host only ───────────────────────────────────
    Route::middleware(['tenant', 'locale', 'auth:sanctum', 'tenant.user', 'password.fresh', 'subscription', \App\Http\Middleware\SelfTeacherBoundary::class, \App\Http\Middleware\AdminPanelSwitch::class, \App\Http\Middleware\DepartmentModeSwitch::class, \App\Http\Middleware\StaffIdentityBoundary::class, \App\Http\Middleware\TeacherFeatureGate::class, \App\Http\Middleware\PortalPageGate::class])->group(function () {   // D205 PERM.1: teacher feature switches; D322 ACC.7: portal pages
        Route::get('/teacher/features', [\App\Http\Controllers\Admin\TeacherFeatureController::class, 'mine'])->middleware('role:teacher');
        // D350 GDE.2: a menu page's guide pop-up and the user's own "do not show automatically" choices (self only)
        Route::get('/page-guides/{page}', [\App\Http\Controllers\Guides\PageGuideController::class, 'show'])->where('page', \App\Http\Controllers\Guides\PageGuideController::KEY);
        Route::get('/guide-dismissals', [\App\Http\Controllers\Guides\PageGuideController::class, 'dismissals']);
        Route::put('/guide-dismissals/{page}', [\App\Http\Controllers\Guides\PageGuideController::class, 'dismiss'])->where('page', \App\Http\Controllers\Guides\PageGuideController::KEY);
        Route::delete('/guide-dismissals/{page}', [\App\Http\Controllers\Guides\PageGuideController::class, 'undismiss'])->where('page', \App\Http\Controllers\Guides\PageGuideController::KEY);
        // D287 (3) / D292 PRF.1: own profile for teachers, staff and the admin; contact changes need an OTP to the new address
        Route::middleware(['role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/profile', [\App\Http\Controllers\Profile\OwnProfileController::class, 'show']);
            Route::put('/profile', [\App\Http\Controllers\Profile\OwnProfileController::class, 'update']);
            Route::post('/profile/contact', [\App\Http\Controllers\Profile\OwnProfileController::class, 'requestContact'])->middleware('throttle:6,10');
            Route::post('/profile/contact/verify', [\App\Http\Controllers\Profile\OwnProfileController::class, 'confirmContact'])->middleware('throttle:10,10');
        });
        Route::patch('/staff/profile', [\App\Http\Controllers\Auth\StaffAccountController::class, 'updateOwnProfile'])->middleware('role:institution_staff');
        Route::get('/staff/departments', [\App\Http\Controllers\DepartmentContextController::class, 'index'])->middleware('role:institution_staff,teacher');   // D206 TDM.1
        Route::get('/staff/departments/{id}/portal', [\App\Http\Controllers\DepartmentContextController::class, 'show'])->whereNumber('id')->middleware('role:institution_staff,teacher');
        Route::patch('/auth/change-password', [PasswordResetController::class, 'changePassword']);
        Route::get('/auth/sessions',          [SessionController::class, 'index']);
        Route::delete('/auth/sessions/{id}',  [SessionController::class, 'destroy'])->whereNumber('id');
        Route::post('/auth/logout-all',       [SessionController::class, 'logoutAll']);
        Route::put('/auth/locale',            [LoginController::class, 'locale']);
        Route::get('/notifications',              [NotificationController::class, 'index']);
        Route::patch('/notifications/read-all',   [NotificationController::class, 'markAllRead']);
        Route::patch('/notifications/{id}/read',  [NotificationController::class, 'markRead']);
        // D365 (2) PUSH.1: the phone the IPS Live app runs on, the signed-in person's own
        Route::put('/push-device',                [\App\Http\Controllers\Push\PushDeviceController::class, 'store']);
        Route::delete('/push-device',             [\App\Http\Controllers\Push\PushDeviceController::class, 'destroy']);
        Route::get('/push-preference',            [\App\Http\Controllers\Push\PushDeviceController::class, 'preference']);   // D365 (8) PUSH.2
        Route::put('/push-preference',            [\App\Http\Controllers\Push\PushDeviceController::class, 'setPreference']);
        Route::get('/admin/settings/push',        [\App\Http\Controllers\Push\PushSettingController::class, 'show'])->middleware('role:admin');
        Route::put('/admin/settings/push',        [\App\Http\Controllers\Push\PushSettingController::class, 'update'])->middleware('role:admin');
        // D386 (4) WAKE.1: the morning alarm in the IPS Live app
        Route::get('/alarm',                      [\App\Http\Controllers\Calendar\AlarmController::class, 'show']);
        Route::put('/alarm',                      [\App\Http\Controllers\Calendar\AlarmController::class, 'update'])->middleware('throttle:30,1');
        Route::get('/admin/settings/alarm',       [\App\Http\Controllers\Calendar\AlarmController::class, 'settings'])->middleware('role:admin');
        Route::put('/admin/settings/alarm',       [\App\Http\Controllers\Calendar\AlarmController::class, 'saveSettings'])->middleware('role:admin');

        Route::get('/batches',                    [BatchController::class, 'index']);   // Step 4.1 (also the admission form's list)
        Route::get('/programs',                   [ProgramController::class, 'index']);
        Route::get('/academic-groups',            [\App\Http\Controllers\Academic\AcademicGroupController::class, 'index']);   // D296 (1)
        Route::get('/academic/years',             [\App\Http\Controllers\Academic\YearController::class, 'index']);   // D300 (1)
        // D300 (2)(3) AY.2: places in a class of a coming year - list (teachers, staff), admission (staff), promotion and cancel (principal)
        Route::get('/academic/years/{id}/students',   [\App\Http\Controllers\Academic\YearStudentController::class, 'index'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/students',  [\App\Http\Controllers\Academic\YearStudentController::class, 'store'])->whereNumber('id')->middleware('role:admin,institution_staff');
        // D332/D333 NYA.4: a brand-new student admitted directly into a coming year (admin, staff, teachers); who may be the referrer
        Route::post('/academic/years/{id}/new-student', [\App\Http\Controllers\Academic\YearStudentController::class, 'storeNew'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::put('/students/{id}/referrer', [\App\Http\Controllers\Academic\YearStudentController::class, 'updateReferrer'])->whereNumber('id')->middleware(['role:admin', 'module:students']);
        Route::get('/academic/referrers', [\App\Http\Controllers\Academic\YearStudentController::class, 'referrers'])->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/promote',   [\App\Http\Controllers\Academic\YearStudentController::class, 'promote'])->whereNumber('id')->middleware('role:admin');
        Route::post('/academic/years/{id}/students/{studentId}/special-promote', [\App\Http\Controllers\Academic\YearStudentController::class, 'specialPromote'])->whereNumber(['id', 'studentId'])->middleware('role:admin');   // D317 (C)(a)
        Route::delete('/academic/years/{id}/students/{studentId}', [\App\Http\Controllers\Academic\YearStudentController::class, 'destroy'])->whereNumber(['id', 'studentId'])->middleware('role:admin');
        // D300 (5) AY.3: roll setup of a class in a coming year (teachers and all staff)
        Route::get('/academic/years/{id}/year-end',          [\App\Http\Controllers\Academic\YearEndController::class, 'show'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');   // D348 YE.3
        Route::get('/academic/years/{id}/moves',  [\App\Http\Controllers\Academic\YearEndController::class, 'moves'])->whereNumber('id')->middleware('role:admin');   // D399 YR.1
        Route::post('/academic/years/{id}/moves', [\App\Http\Controllers\Academic\YearEndController::class, 'applyMoves'])->whereNumber('id')->middleware(['role:admin', 'throttle:10,1']);
        Route::get('/academic/years/{id}/roll-setup',        [\App\Http\Controllers\Academic\RollSetupController::class, 'show'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::put('/academic/years/{id}/roll-setup',        [\App\Http\Controllers\Academic\RollSetupController::class, 'update'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/roll-setup/apply', [\App\Http\Controllers\Academic\RollSetupController::class, 'apply'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/roll-setup/manual', [\App\Http\Controllers\Academic\RollSetupController::class, 'manual'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');   // D317 RSU.1
        Route::post('/academic/years/{id}/roll-setup/lock', [\App\Http\Controllers\Academic\RollSetupController::class, 'lock'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');   // D317 RSU.1
        Route::post('/academic/years/{id}/roll-setup/unlock', [\App\Http\Controllers\Academic\RollSetupController::class, 'unlock'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');   // D317 RSU.1
        Route::get('/academic/years/{id}/result-sheets', [\App\Http\Controllers\Academic\RollSetupController::class, 'sheets'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');   // D345 FRR.2
        // D300 (6), D306 AY.4: sections of a class in a coming year and dividing its students (every teacher, staff, principal)
        Route::get('/academic/years/{id}/sections',           [\App\Http\Controllers\Academic\YearSectionController::class, 'index'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/sections',          [\App\Http\Controllers\Academic\YearSectionController::class, 'store'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/sections/divide',   [\App\Http\Controllers\Academic\YearSectionController::class, 'divide'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/sections/transfer', [\App\Http\Controllers\Academic\YearSectionController::class, 'transfer'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/sections/rolls', [\App\Http\Controllers\Academic\YearSectionController::class, 'rolls'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');   // D399 YR.2
        Route::post('/academic/years/{id}/sections/genders', [\App\Http\Controllers\Academic\YearSectionController::class, 'genders'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        // D307 AY.6: the new roll list (PDF) and publishing it (app + SMS)
        Route::get('/academic/years/{id}/roll-list',          [\App\Http\Controllers\Academic\RollListController::class, 'show'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::post('/academic/years/{id}/roll-list/publish', [\App\Http\Controllers\Academic\RollListController::class, 'publish'])->whereNumber('id')->middleware('role:admin,teacher,institution_staff');
        Route::get('/teacher/batches',            [BatchController::class, 'mine'])->middleware('role:teacher,institution_staff');
        Route::get('/batches/{id}',               [BatchController::class, 'show'])->whereNumber('id')->middleware('role:admin,institution_staff');
        Route::get('/programs/{id}',              [ProgramController::class, 'show'])->whereNumber('id')->middleware('role:admin,institution_staff');
        Route::get('/subjects',                  [SubjectController::class, 'index'])->middleware('role:admin,institution_staff');
        Route::get('/subjects/{id}',             [SubjectController::class, 'show'])->whereNumber('id')->middleware('role:admin,institution_staff');
        Route::get('/teachers',                  [TeacherController::class, 'index'])->middleware('role:admin,institution_staff');

        // ── Institution Admin ─────────────────────────────────
        // D169 STW.2: the student view (read only) - the head, and staff whose SELECTED department holds the key (D91, checked in the controller)
        // D287 TSA.1: a teacher views every student too (the list opens on their own classes with `mine=1`)
        // D318 UPC.1: the younger-sibling admission reminders show on every institution user's dashboard (no SMS)
        Route::get('/students/upcoming-siblings',     [StudentController::class, 'upcomingSiblings'])->middleware(['role:admin,institution_staff,teacher,accountant', 'module:students']);
        Route::middleware(['role:admin,institution_staff,teacher', 'module:students'])->group(function () {
            Route::get('/students',                   [StudentController::class, 'index']);
            Route::get('/students/address-options',   [StudentController::class, 'addressOptions']);   // D318 AFL.1
            Route::get('/students/{id}',              [StudentController::class, 'show'])->whereNumber('id');
        });
        Route::post('/students',                      [StudentController::class, 'store'])->middleware(['role:admin,institution_staff', 'module:students']);   // D169 STW.3: staff admit directly (no consent, no fee override)
        // D294 SAF.1: any teacher, and staff with staff.student.update in the selected department, fill the admission form of any student
        Route::put('/students/{id}',                  [StudentController::class, 'update'])->whereNumber('id')->middleware(['role:admin,teacher,institution_staff', 'module:students']);
        // D381 STPW.1: the password the system made for the student - seen or made anew by those who may edit the student (POST: "view only" never sees it)
        Route::middleware(['role:admin,teacher,institution_staff', 'module:students', 'throttle:60,1'])->group(function () {
            Route::post('/students/{id}/password/show', [\App\Http\Controllers\Academic\StudentPasswordController::class, 'show'])->whereNumber('id');
            Route::post('/students/{id}/password',      [\App\Http\Controllers\Academic\StudentPasswordController::class, 'store'])->whereNumber('id');
        });
        Route::get('/students/{id}/enrollments',      [EnrollmentController::class, 'forStudent'])->whereNumber('id')->middleware(['role:admin,institution_staff', 'module:enrollments']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/admin/departments/{department}/members', [\App\Http\Controllers\DepartmentMembershipController::class, 'store'])->whereNumber('department');
            Route::patch('/admin/department-memberships/{id}', [\App\Http\Controllers\DepartmentMembershipController::class, 'update'])->whereNumber('id');
            Route::put('/admin/department-memberships/{id}/duties', [\App\Http\Controllers\DepartmentMembershipController::class, 'assignDuties'])->whereNumber('id');
            Route::get('/admin/departments/{department}/duties', [\App\Http\Controllers\DepartmentDutyController::class, 'index'])->whereNumber('department');
            Route::post('/admin/departments/{department}/duties', [\App\Http\Controllers\DepartmentDutyController::class, 'store'])->whereNumber('department');
            Route::put('/admin/departments/{department}/duties/{duty}', [\App\Http\Controllers\DepartmentDutyController::class, 'update'])->whereNumber(['department', 'duty']);
            Route::get('/admin/departments', [\App\Http\Controllers\DepartmentController::class, 'index']);
            Route::post('/admin/departments', [\App\Http\Controllers\DepartmentController::class, 'store']);
            Route::put('/admin/departments/{id}', [\App\Http\Controllers\DepartmentController::class, 'update'])->whereNumber('id');
            Route::post('/admin/departments/{id}/archive', [\App\Http\Controllers\DepartmentController::class, 'archive'])->whereNumber('id');
            Route::get('/admin/staff', [\App\Http\Controllers\Auth\StaffAccountController::class, 'index']);
            Route::post('/admin/staff', [\App\Http\Controllers\Auth\StaffAccountController::class, 'store']);
            Route::put('/admin/staff/{id}', [\App\Http\Controllers\Auth\StaffAccountController::class, 'update'])->whereNumber('id');
            Route::post('/admin/staff/{id}/activation', [\App\Http\Controllers\Auth\StaffAccountController::class, 'resendActivation'])->whereNumber('id')->middleware('throttle:staff-activation-reissue');
            Route::post('/admin/users/{id}/force-logout', [SessionController::class, 'forceLogout'])->whereNumber('id');
            Route::post('/admin/users/{id}/unlock',       [SessionController::class, 'unlock'])->whereNumber('id');
            Route::get('/admin/settings/terminology',     [TerminologyController::class, 'show']);
            Route::put('/admin/settings/terminology',     [TerminologyController::class, 'update']);
            Route::get('/settings',                       [SettingController::class, 'index']);
            Route::put('/settings',                       [SettingController::class, 'update']);
            Route::get('/admin/settings/general',         [SettingController::class, 'general']);
            Route::put('/admin/settings/general',         [SettingController::class, 'updateGeneral']);
            Route::get('/admin/settings/legal',           [\App\Http\Controllers\Admin\LegalTextController::class, 'show']);   // D379 LGL.1
            Route::put('/admin/settings/legal/{doc}',     [\App\Http\Controllers\Admin\LegalTextController::class, 'update'])->whereIn('doc', ['privacy', 'terms'])->middleware('throttle:30,1');
            Route::post('/admin/settings/legal/{doc}/publish', [\App\Http\Controllers\Admin\LegalTextController::class, 'publish'])->whereIn('doc', ['privacy', 'terms'])->middleware('throttle:30,1');
            Route::get('/admin/settings/language',        [SettingController::class, 'language']);
            Route::put('/admin/settings/language',        [SettingController::class, 'updateLanguage']);
            Route::get('/admin/theme',                    [ThemeController::class, 'show']);
            Route::put('/admin/theme',                    [ThemeController::class, 'update']);
            Route::post('/admin/theme/logo',              [ThemeController::class, 'logo']);
            Route::put('/admin/theme/tokens',             [ThemeController::class, 'tokens']);      // D374 THM.1
            Route::put('/admin/theme/layout',             [ThemeController::class, 'layout']);
            Route::put('/admin/theme/pack',               [ThemeController::class, 'pack']);
            Route::post('/admin/theme/preset',            [ThemeController::class, 'preset']);
            // D205 PERM.1: teacher feature switches - for every teacher, and one teacher's exceptions
            Route::get('/admin/teacher-features',             [\App\Http\Controllers\Admin\TeacherFeatureController::class, 'institution']);
            Route::put('/admin/teacher-features',             [\App\Http\Controllers\Admin\TeacherFeatureController::class, 'updateInstitution']);
            Route::get('/admin/users/{id}/teacher-features',  [\App\Http\Controllers\Admin\TeacherFeatureController::class, 'user'])->whereNumber('id');
            Route::put('/admin/users/{id}/teacher-features',  [\App\Http\Controllers\Admin\TeacherFeatureController::class, 'updateUser'])->whereNumber('id');
            // D312 DLG.1: admin page grants (real admin only)
            Route::get('/admin/page-grants',                  [\App\Http\Controllers\Admin\PageGrantController::class, 'index']);
            Route::put('/admin/users/{id}/page-grants',       [\App\Http\Controllers\Admin\PageGrantController::class, 'update'])->whereNumber('id');
            // D322 ACC.7: student / parent portal pages (real admin only)
            Route::get('/admin/portal-pages/student',          [\App\Http\Controllers\Admin\PortalPageController::class, 'show'])->defaults('portal', 'student');
            Route::get('/admin/portal-pages/parent',           [\App\Http\Controllers\Admin\PortalPageController::class, 'show'])->defaults('portal', 'parent');
            Route::put('/admin/portal-pages/student',          [\App\Http\Controllers\Admin\PortalPageController::class, 'update'])->defaults('portal', 'student');
            Route::put('/admin/portal-pages/parent',           [\App\Http\Controllers\Admin\PortalPageController::class, 'update'])->defaults('portal', 'parent');
            // D375 MSG.1: after a complaint the admin opens one conversation (real admin only)
            Route::get('/admin/messages/people',              [\App\Http\Controllers\Messages\MessageController::class, 'complaintPeople']);
            Route::post('/admin/messages/open',               [\App\Http\Controllers\Messages\MessageController::class, 'openForComplaint']);
            // D207 MODE.1: the D101 staff department mode switch
            Route::get('/admin/staff-mode',                   [\App\Http\Controllers\Admin\StaffModeController::class, 'show']);
            Route::post('/admin/staff-mode/reviews',          [\App\Http\Controllers\Admin\StaffModeController::class, 'review']);
            Route::put('/admin/staff-mode',                   [\App\Http\Controllers\Admin\StaffModeController::class, 'update']);
            Route::get('/admin/users/{id}/access',            [\App\Http\Controllers\Admin\UserAccessController::class, 'show'])->whereNumber('id');   // D205 PERM.3
            // D270 CDM.1: the institution's own domains (Cloudflare for SaaS custom hostnames); feature flag custom_domain
            Route::middleware('feature:custom_domain')->group(function () {
                Route::get('/admin/domains',                  [\App\Http\Controllers\Admin\DomainController::class, 'index']);
                Route::post('/admin/domains',                 [\App\Http\Controllers\Admin\DomainController::class, 'store'])->middleware('throttle:6,1');
                Route::post('/admin/domains/{id}/verify',     [\App\Http\Controllers\Admin\DomainController::class, 'verify'])->whereNumber('id')->middleware('throttle:6,1');
                Route::post('/admin/domains/{id}/primary',    [\App\Http\Controllers\Admin\DomainController::class, 'primary'])->whereNumber('id');
                Route::delete('/admin/domains/{id}',          [\App\Http\Controllers\Admin\DomainController::class, 'destroy'])->whereNumber('id');
                // D281 CDM.3: buy a non-.bd domain through Cloudflare Registrar, paid from the wallet
                Route::get('/admin/domain-purchases',         [\App\Http\Controllers\Admin\DomainPurchaseController::class, 'index']);
                Route::post('/admin/domain-purchases/check',  [\App\Http\Controllers\Admin\DomainPurchaseController::class, 'check'])->middleware('throttle:20,1');
                Route::post('/admin/domain-purchases',        [\App\Http\Controllers\Admin\DomainPurchaseController::class, 'store'])->middleware('throttle:6,1');
            });
            // D202 PUB.2: the public website's settings and hero image
            Route::middleware('module:public_site')->group(function () {
                Route::get('/admin/settings/website',         [\App\Http\Controllers\Admin\WebsiteSettingsController::class, 'show']);
                Route::put('/admin/settings/website',         [\App\Http\Controllers\Admin\WebsiteSettingsController::class, 'update']);
                Route::post('/admin/settings/website/hero',   [\App\Http\Controllers\Admin\WebsiteSettingsController::class, 'hero']);
                Route::post('/admin/settings/website/icon',   [\App\Http\Controllers\Admin\SiteLogoController::class, 'icon']);   // D364 LOGO.2
                Route::post('/admin/settings/website/favicon', [\App\Http\Controllers\Admin\SiteLogoController::class, 'favicon']);
                // D286 WEB.1: people, successful students and parent comments on the public site
                Route::get('/admin/site/people',              [\App\Http\Controllers\Admin\SitePeopleController::class, 'people']);
                Route::post('/admin/site/people',             [\App\Http\Controllers\Admin\SitePeopleController::class, 'storePerson']);
                Route::post('/admin/site/people/{id}',        [\App\Http\Controllers\Admin\SitePeopleController::class, 'updatePerson'])->whereNumber('id');
                Route::delete('/admin/site/people/{id}',      [\App\Http\Controllers\Admin\SitePeopleController::class, 'destroyPerson'])->whereNumber('id');
                Route::get('/admin/site/achievers',           [\App\Http\Controllers\Admin\SitePeopleController::class, 'achievers']);
                Route::post('/admin/site/achievers',          [\App\Http\Controllers\Admin\SitePeopleController::class, 'storeAchiever']);
                Route::post('/admin/site/achievers/{id}',     [\App\Http\Controllers\Admin\SitePeopleController::class, 'updateAchiever'])->whereNumber('id');
                Route::delete('/admin/site/achievers/{id}',   [\App\Http\Controllers\Admin\SitePeopleController::class, 'destroyAchiever'])->whereNumber('id');
                Route::get('/admin/site/testimonials',        [\App\Http\Controllers\Admin\SitePeopleController::class, 'testimonials']);
                Route::patch('/admin/site/testimonials/{id}', [\App\Http\Controllers\Admin\SitePeopleController::class, 'reviewTestimonial'])->whereNumber('id');
                Route::delete('/admin/site/testimonials/{id}',[\App\Http\Controllers\Admin\SitePeopleController::class, 'destroyTestimonial'])->whereNumber('id');
                // D364 GAL.1: the photo gallery
                Route::get('/admin/site/albums', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'index']);
                Route::post('/admin/site/albums', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'store']);
                Route::put('/admin/site/albums/order', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'order']);
                Route::put('/admin/site/albums/{id}', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'update'])->whereNumber('id');
                Route::delete('/admin/site/albums/{id}', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'destroy'])->whereNumber('id');
                Route::post('/admin/site/albums/{id}/items', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'storeItem'])->whereNumber('id');
                Route::put('/admin/site/albums/{id}/items/order', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'orderItems'])->whereNumber('id');
                Route::put('/admin/site/album-items/{id}', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'updateItem'])->whereNumber('id');
                Route::delete('/admin/site/album-items/{id}', [\App\Http\Controllers\Admin\SiteGalleryController::class, 'destroyItem'])->whereNumber('id');
            });
            Route::get('/audit-logs',                     [AuditLogController::class, 'index']);
            Route::get('/audit-logs/{id}',                [AuditLogController::class, 'show'])->whereNumber('id');
            // D287 (4) ADH.1: admin handover - create the new admin, then step down (never the last active admin)
            Route::get('/admin/handover',                 [\App\Http\Controllers\Admin\AdminHandoverController::class, 'show']);
            Route::post('/admin/handover/new-admin',      [\App\Http\Controllers\Admin\AdminHandoverController::class, 'store'])->middleware('throttle:10,10');
            Route::post('/admin/handover/step-down',      [\App\Http\Controllers\Admin\AdminHandoverController::class, 'stepDown']);

            // Data migration wizard (Step 4.2; R1: kind=students only - config release.import_kinds)
            Route::middleware('module:data_migration')->group(function () {
                Route::get('/imports',                    [ImportController::class, 'index']);
                Route::post('/imports',                   [ImportController::class, 'store']);
                Route::get('/imports/templates/{kind}.xlsx', [ImportController::class, 'template'])->where('kind', '[a-z_]+');
                Route::get('/imports/{id}',               [ImportController::class, 'show'])->whereNumber('id');
                Route::put('/imports/{id}/mapping',       [ImportController::class, 'mapping'])->whereNumber('id');
                Route::get('/imports/{id}/errors.xlsx',   [ImportController::class, 'errors'])->whereNumber('id');
                Route::post('/imports/{id}/{action}',     [ImportController::class, 'transition'])->whereNumber('id')->whereIn('action', ['dry-run', 'run', 'rollback']);
            });

            // Academic structure and teachers (Step 4.1)
            Route::post('/programs',                      [ProgramController::class, 'store']);
            Route::put('/programs/{id}',                  [ProgramController::class, 'update'])->whereNumber('id');
            Route::delete('/programs/{id}',               [ProgramController::class, 'destroy'])->whereNumber('id');
            Route::post('/academic-groups',               [\App\Http\Controllers\Academic\AcademicGroupController::class, 'store']);   // D296 (1)
            Route::post('/academic/years/next',           [\App\Http\Controllers\Academic\YearController::class, 'next']);   // D300 (1)
            Route::put('/academic-groups/{id}',           [\App\Http\Controllers\Academic\AcademicGroupController::class, 'update'])->whereNumber('id');
            Route::post('/batches',                       [BatchController::class, 'store']);
            Route::put('/batches/{id}',                   [BatchController::class, 'update'])->whereNumber('id');
            Route::delete('/batches/{id}',                [BatchController::class, 'destroy'])->whereNumber('id');
            Route::get('/batches/{id}/students',          [BatchController::class, 'students'])->whereNumber('id');
            Route::post('/subjects',                      [SubjectController::class, 'store']);
            Route::put('/subjects/{id}',                  [SubjectController::class, 'update'])->whereNumber('id');
            Route::delete('/subjects/{id}',               [SubjectController::class, 'destroy'])->whereNumber('id');
            Route::post('/teachers',                      [TeacherController::class, 'store']);
            Route::get('/teachers/{id}',                  [TeacherController::class, 'show'])->whereNumber('id');
            Route::put('/teachers/{id}',                  [TeacherController::class, 'update'])->whereNumber('id');
            Route::delete('/teachers/{id}',               [TeacherController::class, 'destroy'])->whereNumber('id');

            // Students & enrollment (Step 4.2; the walking-skeleton slice builds these first)
            Route::middleware('module:students')->group(function () {
                Route::delete('/students/{id}',           [StudentController::class, 'destroy'])->whereNumber('id');
                Route::get('/students/{id}/consents',     [ConsentController::class, 'index'])->whereNumber('id');
                Route::post('/students/{id}/consents',    [ConsentController::class, 'store'])->whereNumber('id');
                Route::get('/students/{id}/consent-form.pdf', [ConsentController::class, 'form'])->whereNumber('id');
                Route::post('/students/{id}/anonymize',   [StudentPrivacyController::class, 'anonymize'])->whereNumber('id');   // Step 8.1 (D27)
            });
            Route::middleware('module:enrollments')->group(function () {
                Route::post('/enrollments',               [EnrollmentController::class, 'store']);
                Route::put('/enrollments/{id}',           [EnrollmentController::class, 'update'])->whereNumber('id');
                Route::put('/batches/{id}/rolls',         [EnrollmentController::class, 'saveRolls'])->whereNumber('id');   // D295 (4)
                Route::post('/enrollments/{id}/end',      [EnrollmentController::class, 'end'])->whereNumber('id');
                Route::post('/enrollments/{id}/transfer', [EnrollmentController::class, 'transfer'])->whereNumber('id');
            });
        });

        // ── Admin + Teacher: attendance (Step 4.3; Spike S5b) ──
        // D86 / R3.5: salary structures and previews, no settlement execution.
        // D400 (1) PRL.1: the first salary of many people at once
        Route::middleware(['role:admin,accountant','module:hr_payroll'])->prefix('hr/salary-setup')->group(function(){
            Route::get('/',[\App\Http\Controllers\Hr\SalarySetupController::class,'index']);
            Route::post('/',[\App\Http\Controllers\Hr\SalarySetupController::class,'store']);
            Route::post('/approve',[\App\Http\Controllers\Hr\SalarySetupController::class,'approve']);
            Route::post('/pay-methods',[\App\Http\Controllers\Hr\SalarySetupController::class,'payMethods']);   // D400 (2) PRL.2
            Route::post('/cancel',[\App\Http\Controllers\Hr\SalarySetupController::class,'cancel']);
        });
        Route::middleware(['role:admin,accountant,teacher,institution_staff','module:hr_payroll'])->get('/hr/people/{type}/{id}/salary',[SalaryStructureController::class,'history'])->whereNumber('id');
        Route::middleware(['role:teacher,institution_staff','module:hr_payroll'])->get('/teacher/salary/advances',[SalaryAdvanceController::class,'mine']);
        Route::middleware(['role:admin,accountant,institution_staff','module:hr_payroll'])->prefix('hr')->group(function(){
            Route::get('/salary-components',[SalaryComponentController::class,'index']);
            Route::post('/salary-components',[SalaryComponentController::class,'store']);
            Route::put('/salary-components/{id}',[SalaryComponentController::class,'update'])->whereNumber('id');
            Route::delete('/salary-components/{id}',[SalaryComponentController::class,'destroy'])->whereNumber('id');
            Route::get('/people/{type}/{id}/pay-accounts',[PayAccountController::class,'show'])->whereNumber('id');
            Route::put('/people/{type}/{id}/pay-accounts',[PayAccountController::class,'update'])->whereNumber('id');
            Route::get('/revisions',[SalaryRevisionController::class,'index']);
            Route::post('/revisions',[SalaryRevisionController::class,'store']);
            Route::get('/revisions/{id}',[SalaryRevisionController::class,'show'])->whereNumber('id');
            Route::post('/revisions/{id}/approve',[SalaryRevisionController::class,'approve'])->whereNumber('id');
            Route::post('/revisions/{id}/reject',[SalaryRevisionController::class,'reject'])->whereNumber('id');
            Route::post('/revisions/{id}/cancel',[SalaryRevisionController::class,'cancel'])->whereNumber('id');
            Route::get('/revisions/{id}/letter.pdf',[SalaryRevisionController::class,'letter'])->whereNumber('id');
            Route::post('/increment-batches/preview',[IncrementBatchController::class,'preview']);
            Route::post('/increment-batches',[IncrementBatchController::class,'store']);
            Route::get('/bonus-schemes',[BonusSchemeController::class,'index']);
            Route::post('/bonus-schemes',[BonusSchemeController::class,'store']);
            Route::get('/bonus-schemes/{id}',[BonusSchemeController::class,'show'])->whereNumber('id');
            Route::put('/bonus-schemes/{id}',[BonusSchemeController::class,'update'])->whereNumber('id');
            Route::delete('/bonus-schemes/{id}',[BonusSchemeController::class,'destroy'])->whereNumber('id');
            Route::post('/bonus-schemes/{id}/preview',[BonusSchemeController::class,'preview'])->whereNumber('id');
            Route::post('/bonus-schemes/{id}/apply',[BonusSchemeController::class,'apply'])->whereNumber('id');
            Route::post('/bonus-schemes/{id}/cancel',[BonusSchemeController::class,'cancel'])->whereNumber('id');
            Route::get('/adjustments',[SalaryAdjustmentController::class,'index']);
            Route::post('/adjustments',[SalaryAdjustmentController::class,'store']);
            Route::get('/adjustments/suggest-extra-class',[SalaryAdjustmentController::class,'suggestExtraClass']);
            Route::post('/adjustments/{id}/approve',[SalaryAdjustmentController::class,'approve'])->whereNumber('id');
            Route::post('/adjustments/{id}/cancel',[SalaryAdjustmentController::class,'cancel'])->whereNumber('id');
            Route::get('/advances',[SalaryAdvanceController::class,'index']);
            Route::post('/advances',[SalaryAdvanceController::class,'store']);
            Route::get('/advances/{id}',[SalaryAdvanceController::class,'show'])->whereNumber('id');
            Route::post('/advances/{id}/{action}',[SalaryAdvanceController::class,'transition'])->whereNumber('id')->where('action','approve|reject|disburse|skip-installment|write-off');
        });


        // D400 (3) PRL.3: the institution's own pay rules; who prepares the pay reads them, only the admin changes them
        Route::middleware(['role:admin,accountant','module:hr_payroll'])->get('/hr/payroll-rules',[\App\Http\Controllers\Hr\PayrollRulesController::class,'show']);
        Route::middleware(['role:admin','module:hr_payroll'])->put('/hr/payroll-rules',[\App\Http\Controllers\Hr\PayrollRulesController::class,'update']);

        // R3.7 / D104: payroll runs, payment, payslips and the teacher's own salary (staff-payroll.md §15)
        Route::middleware(['role:admin,accountant','module:hr_payroll'])->prefix('hr')->group(function () {
            Route::get('/payroll-runs',[\App\Http\Controllers\Hr\PayrollRunController::class,'index']);
            Route::post('/payroll-runs',[\App\Http\Controllers\Hr\PayrollRunController::class,'store']);
            Route::get('/payroll-runs/{id}',[\App\Http\Controllers\Hr\PayrollRunController::class,'show'])->whereNumber('id');
            Route::post('/payroll-runs/{id}/{action}',[\App\Http\Controllers\Hr\PayrollRunController::class,'transition'])->whereNumber('id')->whereIn('action',['recompute','review','approve','reject','cancel','pay']);
            Route::get('/payroll-runs/{id}/{file}',[\App\Http\Controllers\Hr\PayrollRunController::class,'download'])->whereNumber('id')->whereIn('file',['disbursement.csv','register.pdf']);
            Route::patch('/payroll-items/{id}',[\App\Http\Controllers\Hr\PayrollItemController::class,'update'])->whereNumber('id');
            Route::get('/payroll-items/{id}/slip.pdf',[\App\Http\Controllers\Hr\PayrollItemController::class,'slip'])->whereNumber('id');
            Route::get('/reports/{name}',[\App\Http\Controllers\Hr\PayrollReportController::class,'show'])->whereIn('name',['register','held','monthly-cost']);
            // R3.8: PF ledger and final settlement (staff-payroll.md §10-§11)
            Route::post('/final-settlement/{type}/{id}/start',[\App\Http\Controllers\Hr\FinalSettlementController::class,'start'])->whereIn('type',['teacher','staff'])->whereNumber('id');
            Route::get('/pf/entries',[\App\Http\Controllers\Hr\ProvidentFundController::class,'index']);
            Route::post('/pf/entries',[\App\Http\Controllers\Hr\ProvidentFundController::class,'store']);
            Route::get('/pf/{type}/{id}/statement.pdf',[\App\Http\Controllers\Hr\ProvidentFundController::class,'statement'])->whereIn('type',['teacher','staff'])->whereNumber('id');
        });
        Route::middleware(['role:teacher','module:hr_payroll'])->prefix('teacher/salary')->group(function () {
            Route::get('/',[\App\Http\Controllers\Hr\TeacherSalaryController::class,'summary']);
            Route::get('/slips',[\App\Http\Controllers\Hr\TeacherSalaryController::class,'slips']);
            Route::get('/slips/{id}.pdf',[\App\Http\Controllers\Hr\TeacherSalaryController::class,'slip'])->whereNumber('id');
            Route::get('/history',[\App\Http\Controllers\Hr\TeacherSalaryController::class,'history']);
        });

        // D85 / R3.4: ordinary staff and leave records; no payroll execution.
        Route::middleware(['role:admin,institution_staff','module:teacher_attendance'])->group(function () {   // D383 (12) WIFI.6: a staff member by the exact department key
            Route::get('/teacher-attendance',[TeacherAttendanceController::class,'index']);
            Route::post('/teacher-attendance',[TeacherAttendanceController::class,'store']);
            Route::post('/teacher-attendance/cancel',[TeacherAttendanceController::class,'cancel']);
            foreach (['teacher','staff'] as $type) {   // each kind by its own department key
                Route::get("/teacher-attendance/requests/{$type}",[\App\Http\Controllers\Hr\StaffAttendanceRequestController::class,'index'])->defaults('type',$type);
                Route::post("/teacher-attendance/requests/{$type}/{id}/decision",[\App\Http\Controllers\Hr\StaffAttendanceRequestController::class,'decide'])->whereNumber('id')->defaults('type',$type);
            }
        });
        // D400 (4) PRL.4: late days excused, and the days without an entry; the admin, or a person ticked for the page
        Route::middleware(['role:admin','module:teacher_attendance'])->prefix('teacher-attendance')->group(function () {
            Route::get('/missing',[\App\Http\Controllers\Hr\LateExcuseController::class,'missing']);
            Route::get('/late',[\App\Http\Controllers\Hr\LateExcuseController::class,'index']);
            foreach (['teacher','staff'] as $type) {
                Route::post("/late/{$type}/{id}",[\App\Http\Controllers\Hr\LateExcuseController::class,'store'])->whereNumber('id')->defaults('type',$type);
                Route::delete("/late/{$type}/{id}",[\App\Http\Controllers\Hr\LateExcuseController::class,'destroy'])->whereNumber('id')->defaults('type',$type);
            }
        });
        // D383 WIFI.1: attendance by the institution's router - the own phone and day of a teacher or staff member (the record is checked), the rest the admin's
        Route::middleware(['role:admin,accountant,teacher,institution_staff', 'module:teacher_attendance'])->prefix('presence')->group(function () {
            Route::get('/requests', [\App\Http\Controllers\Hr\StaffAttendanceRequestController::class, 'mine']);   // WIFI.6
            Route::post('/requests', [\App\Http\Controllers\Hr\StaffAttendanceRequestController::class, 'store'])->middleware('throttle:20,1');
            Route::post('/requests/{id}/cancel', [\App\Http\Controllers\Hr\StaffAttendanceRequestController::class, 'withdraw'])->whereNumber('id');
            Route::get('/me', [\App\Http\Controllers\Presence\PresenceController::class, 'me']);
            Route::put('/by-hand', [\App\Http\Controllers\Presence\PresenceController::class, 'byHand']);   // WIFI.2
            Route::post('/phone', [\App\Http\Controllers\Presence\PresencePhoneController::class, 'store'])->middleware('throttle:20,1');
            Route::delete('/phone', [\App\Http\Controllers\Presence\PresencePhoneController::class, 'destroy']);
            Route::post('/browser', [\App\Http\Controllers\Presence\PresencePhoneController::class, 'storeBrowser'])->middleware('throttle:20,1');   // WIFI.3
            Route::post('/browser/mark', [\App\Http\Controllers\Presence\PresenceController::class, 'browser'])->middleware('throttle:20,1');
        });
        Route::middleware(['role:admin', 'module:teacher_attendance'])->prefix('presence')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Presence\PresenceNetworkController::class, 'settings']);
            Route::put('/settings', [\App\Http\Controllers\Presence\PresenceNetworkController::class, 'saveSettings']);
            Route::get('/networks', [\App\Http\Controllers\Presence\PresenceNetworkController::class, 'index']);
            Route::post('/networks', [\App\Http\Controllers\Presence\PresenceNetworkController::class, 'store']);
            Route::post('/networks/{id}/revoke', [\App\Http\Controllers\Presence\PresenceNetworkController::class, 'revoke'])->whereNumber('id');
            Route::get('/phones', [\App\Http\Controllers\Presence\PresencePhoneController::class, 'index']);
            Route::post('/phones/{id}/decision', [\App\Http\Controllers\Presence\PresencePhoneController::class, 'decide'])->whereNumber('id');
            Route::get('/gaps', [\App\Http\Controllers\Presence\PresenceGapController::class, 'index']);
            Route::post('/gaps/{id}/decision', [\App\Http\Controllers\Presence\PresenceGapController::class, 'decide'])->whereNumber('id');
            Route::get('/days', [\App\Http\Controllers\Presence\PresenceController::class, 'days']);
            Route::get('/review', [\App\Http\Controllers\Presence\PresenceController::class, 'review']);
        });
        Route::middleware(['role:admin,accountant,institution_staff','module:hr_payroll'])->prefix('hr')->group(function () {
            Route::get('/staff',[StaffController::class,'index']);
            Route::post('/staff',[StaffController::class,'store']);
            Route::get('/staff/{id}',[StaffController::class,'show']);
            Route::put('/staff/{id}',[StaffController::class,'update']);
            Route::delete('/staff/{id}',[StaffController::class,'destroy']);
            Route::get('/staff-attendance',[StaffAttendanceController::class,'index']);
            Route::post('/staff-attendance',[StaffAttendanceController::class,'store']);
            Route::post('/staff-attendance/cancel',[StaffAttendanceController::class,'cancel']);   // D383 (12) WIFI.6
            Route::middleware('role:admin')->group(function () {
                Route::get('/leave-types',[LeaveTypeController::class,'index']);
                Route::post('/leave-types',[LeaveTypeController::class,'store']);
                Route::put('/leave-types/{id}',[LeaveTypeController::class,'update']);
                Route::get('/leaves',[LeaveController::class,'index']);
                Route::post('/leaves',[LeaveController::class,'store']);
                Route::get('/leaves/balance',[LeaveController::class,'balance']);
                Route::get('/leaves/{id}/application.pdf',[LeaveController::class,'paper'])->whereNumber('id');   // D393 (3) LVF.3
                Route::get('/leaves/cover-plan',[LeaveController::class,'coverPlan'])->middleware('module:substitution');   // D366 (8) LCR.2
                Route::get('/leaves/cover-plan/candidates',[LeaveController::class,'coverPlanCandidates'])->middleware('module:substitution');
            });
        });
        Route::middleware(['role:teacher', 'module:substitution'])->get('/teacher/substitution-offers', [\App\Http\Controllers\Hr\SubstitutionOfferController::class, 'index']);   // D200 SUBL.5
        // ── D200 SUBL.4: leave-linked substitution slot actions (docs/API.md D96; Idempotency-Key required) ──
        // D201 SUBM.3: institution_staff reach only the reviewer reads and offer / clear / refresh, each behind its exact duty key
        Route::middleware(['role:admin,teacher,institution_staff', 'module:hr_payroll', 'module:substitution'])->group(function () {
            Route::get('/hr/leaves/{leave}/substitution-slots',                         [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'index'])->whereNumber('leave');   // D200 SUBL.5 reads
            Route::get('/hr/leaves/{leave}/substitution-slots/{slot}/candidates',       [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'candidates'])->whereNumber(['leave', 'slot']);
            Route::get('/hr/substitution-slots',                                        [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'needing'])->middleware('role:admin,institution_staff');
            Route::put('/hr/leaves/{leave}/substitution-slots/{slot}/nomination',       [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'nominate')->middleware('role:teacher');
            Route::delete('/hr/leaves/{leave}/substitution-slots/{slot}/nomination',    [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'clear_nomination')->middleware('role:teacher');
            Route::put('/hr/leaves/{leave}/substitution-slots/{slot}/offer',            [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'offer')->middleware('role:admin,institution_staff');
            Route::delete('/hr/leaves/{leave}/substitution-slots/{slot}/offer',         [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'clear_offer')->middleware('role:admin,institution_staff');
            Route::patch('/hr/leaves/{leave}/substitution-slots/{slot}/accept',         [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'accept')->middleware('role:teacher');
            Route::patch('/hr/leaves/{leave}/substitution-slots/{slot}/decline',        [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'decline')->middleware('role:teacher');
            Route::patch('/hr/leaves/{leave}/substitution-slots/{slot}/refresh-source', [\App\Http\Controllers\Hr\LeaveSubstitutionController::class, 'act'])->whereNumber(['leave', 'slot'])->defaults('action', 'refresh_source')->middleware('role:admin,institution_staff');
        });
        Route::middleware(['role:admin,teacher','module:hr_payroll'])->group(function () {
            Route::patch('/hr/leaves/{id}/{action}',[LeaveController::class,'transition'])->where('action','approve|reject|cancel');
        });
        Route::middleware(['role:teacher','module:hr_payroll'])->group(function () {
            Route::get('/teacher/leave',[LeaveController::class,'mine']);
            Route::post('/teacher/leave',[LeaveController::class,'apply']);
            Route::patch('/teacher/leave/{id}/submit',[LeaveController::class,'submit'])->whereNumber('id');   // D366 (4) LCR.1
            Route::get('/teacher/leave/{id}/application.pdf',[LeaveController::class,'ownPaper'])->whereNumber('id');   // D393 (3) LVF.3
        });

        Route::middleware(['role:admin,teacher,institution_staff', 'module:attendance'])->group(function () {
            Route::get('/attendance',                     [AttendanceController::class, 'index']);    // ?batch_id=&date=
            Route::post('/attendance',                    [AttendanceController::class, 'store']);    // { batch_id, date, records[] }
            Route::put('/attendance/{id}',                [AttendanceController::class, 'update'])->whereNumber('id');
            Route::get('/attendance/report',              [AttendanceController::class, 'report']);   // ?batch_id=&month=
            Route::get('/attendance/sheet',               [\App\Http\Controllers\Academic\AttendanceSheetController::class, 'show']);   // D403 ATS.1 PDF ?batch_id=&month=&filled=&whole=
            Route::get('/attendance/summary/{id}',        [AttendanceController::class, 'summary'])->whereNumber('id');
        });
        // D169 (4) STW.5: attendance grants - the head / admin or the batch's teacher in charge (checked in the service); staff see their own
        Route::middleware(['role:admin,teacher', 'module:attendance'])->group(function () {
            Route::get('/batches/{id}/attendance-grants',  [\App\Http\Controllers\Academic\AttendanceGrantController::class, 'index'])->whereNumber('id');
            Route::post('/batches/{id}/attendance-grants', [\App\Http\Controllers\Academic\AttendanceGrantController::class, 'store'])->whereNumber('id');
            Route::delete('/attendance-grants/{id}',       [\App\Http\Controllers\Academic\AttendanceGrantController::class, 'destroy'])->whereNumber('id');
        });
        Route::get('/staff/attendance-batches', [\App\Http\Controllers\Academic\AttendanceGrantController::class, 'mine'])->middleware(['role:institution_staff', 'module:attendance']);

        Route::middleware(['module:cashbook'])->group(function () {
            Route::middleware('role:admin,accountant,institution_staff')->group(function () {
                Route::get('/cashbook', [\App\Http\Controllers\CashBook\CashBookController::class, 'show']);
                Route::get('/cashbook/range', [\App\Http\Controllers\CashBook\CashBookController::class, 'range']);
                Route::get('/cashbook/ledger', [\App\Http\Controllers\CashBook\CashBookController::class, 'ledger']);   // D356 CASH.1
                Route::get('/cashbook/periods', [\App\Http\Controllers\CashBook\CashBookController::class, 'periods']);   // D357 CASHC.1
                Route::get('/cashbook/{date}/report.{ext}', [\App\Http\Controllers\CashBook\CashBookController::class, 'report']);
                Route::post('/cashbook/{date}/close', [\App\Http\Controllers\CashBook\CashBookController::class, 'close']);
            });
            Route::post('/cashbook/{date}/reopen', [\App\Http\Controllers\CashBook\CashBookController::class, 'reopen'])->middleware('role:admin');
            Route::middleware('role:admin,accountant')->group(function () {   // D358 (amends D357 (6)): the admin or the accountant closes and undoes a period
                Route::post('/cashbook/periods', [\App\Http\Controllers\CashBook\CashBookController::class, 'closePeriod']);
                Route::post('/cashbook/periods/{id}/reopen', [\App\Http\Controllers\CashBook\CashBookController::class, 'reopenPeriod'])->whereNumber('id');
            });
        });

        // ── Fees (Step 4.4; slice: dues -> collect -> receipt) ──
        Route::middleware(['module:expenses', 'role:admin,accountant,institution_staff'])->group(function () {
            Route::get('/expenses/report', [\App\Http\Controllers\Expenses\ExpenseController::class, 'report']);
            Route::get('/expenses', [\App\Http\Controllers\Expenses\ExpenseController::class, 'index']);
            Route::post('/expenses', [\App\Http\Controllers\Expenses\ExpenseController::class, 'store']);
            Route::get('/expenses/{id}', [\App\Http\Controllers\Expenses\ExpenseController::class, 'show'])->whereNumber('id');
            Route::put('/expenses/{id}', [\App\Http\Controllers\Expenses\ExpenseController::class, 'update'])->whereNumber('id');
            Route::delete('/expenses/{id}', [\App\Http\Controllers\Expenses\ExpenseController::class, 'destroy'])->whereNumber('id');
        });

        // ── Store / inventory (R3.9, docs/modules/inventory.md) ──
        Route::middleware(['module:inventory', 'role:admin,accountant,institution_staff'])->group(function () {
            Route::get('/inventory/items', [\App\Http\Controllers\Inventory\InventoryItemController::class, 'index']);
            Route::post('/inventory/items', [\App\Http\Controllers\Inventory\InventoryItemController::class, 'store']);
            Route::put('/inventory/items/{id}', [\App\Http\Controllers\Inventory\InventoryItemController::class, 'update'])->whereNumber('id');
            Route::delete('/inventory/items/{id}', [\App\Http\Controllers\Inventory\InventoryItemController::class, 'destroy'])->whereNumber('id');
            Route::get('/inventory/items/{id}/ledger', [\App\Http\Controllers\Inventory\InventoryItemController::class, 'ledger'])->whereNumber('id');
            Route::get('/inventory/stock', [\App\Http\Controllers\Inventory\InventoryReportController::class, 'stock']);
            Route::get('/inventory/reports/{name}', [\App\Http\Controllers\Inventory\InventoryReportController::class, 'show']);   // name checked in the controller, after the role gate
            Route::get('/inventory/sales/{receipt_no}/receipt.pdf', [\App\Http\Controllers\Inventory\InventoryReportController::class, 'receipt']);
            Route::post('/inventory/{type}', [\App\Http\Controllers\Inventory\InventoryMovementController::class, 'store']);   // type checked in the controller, after the role gate (POST /inventory/items is matched first)
        });

        // R3.11 / D107: donations, funds and campaigns (docs/modules/donations.md §4); opt-in module
        Route::middleware(['role:admin,accountant','module:donations'])->group(function () {
            $d = 'App\\Http\\Controllers\\Donations\\';
            Route::get('/donors',[$d.'DonorController','index']);
            Route::post('/donors',[$d.'DonorController','store']);
            Route::get('/donors/{id}',[$d.'DonorController','show'])->whereNumber('id');
            Route::put('/donors/{id}',[$d.'DonorController','update'])->whereNumber('id');
            Route::delete('/donors/{id}',[$d.'DonorController','destroy'])->whereNumber('id');
            Route::get('/donors/{id}/statement.pdf',[$d.'DonorController','statement'])->whereNumber('id');
            Route::get('/donation-funds',[$d.'DonationFundController','index']);
            Route::post('/donation-funds',[$d.'DonationFundController','store']);
            Route::get('/donation-funds/{id}',[$d.'DonationFundController','show'])->whereNumber('id');
            Route::put('/donation-funds/{id}',[$d.'DonationFundController','update'])->whereNumber('id');
            Route::get('/donation-funds/{id}/statement',[$d.'DonationFundController','statement'])->whereNumber('id');
            Route::get('/donation-campaigns',[$d.'DonationCampaignController','index']);
            Route::post('/donation-campaigns',[$d.'DonationCampaignController','store']);
            Route::get('/donation-campaigns/{id}',[$d.'DonationCampaignController','show'])->whereNumber('id');
            Route::put('/donation-campaigns/{id}',[$d.'DonationCampaignController','update'])->whereNumber('id');
            Route::get('/donation-campaigns/{id}/progress',[$d.'DonationCampaignController','progress'])->whereNumber('id');
            Route::get('/donations',[$d.'DonationController','index']);
            Route::post('/donations',[$d.'DonationController','store']);
            Route::get('/donations/{id}',[$d.'DonationController','show'])->whereNumber('id');
            Route::post('/donations/{id}/reverse',[$d.'DonationController','reverse'])->whereNumber('id');
            Route::get('/donations/{id}/receipt.pdf',[$d.'DonationController','receipt'])->whereNumber('id');
        });

        // R3.10 / D106: double-entry accounting (docs/modules/accounting.md §6)
        Route::middleware(['role:admin,accountant','module:accounting'])->prefix('accounting')->group(function () {
            $a = 'App\\Http\\Controllers\\Accounting\\';
            Route::get('/accounts',[$a.'AccountController','index']);
            Route::post('/accounts',[$a.'AccountController','store']);
            Route::put('/accounts/{id}',[$a.'AccountController','update'])->whereNumber('id');
            Route::get('/accounts/tree',[$a.'AccountController','tree']);
            Route::get('/vouchers',[$a.'VoucherController','index']);
            Route::post('/vouchers',[$a.'VoucherController','store']);
            Route::get('/vouchers/{id}',[$a.'VoucherController','show'])->whereNumber('id');
            Route::post('/vouchers/{id}/{action}',[$a.'VoucherController','transition'])->whereNumber('id')->whereIn('action',['post','reverse']);
            Route::get('/budgets',[$a.'BudgetController','index']);
            Route::post('/budgets',[$a.'BudgetController','store']);
            Route::get('/budgets/{id}',[$a.'BudgetController','show'])->whereNumber('id');
            Route::put('/budgets/{id}',[$a.'BudgetController','update'])->whereNumber('id');
            Route::put('/budgets/{id}/lines',[$a.'BudgetController','lines'])->whereNumber('id');
            Route::post('/budgets/{id}/approve',[$a.'BudgetController','approve'])->whereNumber('id');
            Route::get('/reports/{name}',[$a.'AccountingReportController','show'])->whereIn('name',['trial-balance','ledger','income-expenditure','balance-sheet','budget-actual','unposted']);
            Route::get('/bank-reconciliation/{account_id}',[$a.'BankReconciliationController','show'])->whereNumber('account_id');
            Route::post('/bank-reconciliation/{account_id}/{action}',[$a.'BankReconciliationController','act'])->whereNumber('account_id')->whereIn('action',['import','match','unmatch']);
            Route::post('/opening-balances',[$a.'AccountingSettingController','opening']);
            Route::post('/repost',[$a.'AccountingSettingController','repost']);
            Route::put('/settings',[$a.'AccountingSettingController','update']);
        });

        Route::middleware('module:fees')->group(function () {
            Route::get('/fees/payments/student/{id}',     [FeeController::class, 'studentPayments'])->whereNumber('id')->middleware('role:admin,accountant,parent,institution_staff');   // parent: own child only (404)
            Route::middleware('role:admin,accountant,institution_staff')->group(function () {   // D101: staff request and process; approve/reject admin only (FeeRefundService)
                Route::get('/fee-refunds/refundable', [FeeRefundController::class, 'refundable']);
                Route::get('/fee-refunds', [FeeRefundController::class, 'index']);
                Route::post('/fee-refunds', [FeeRefundController::class, 'store']);
                Route::get('/fee-refunds/{id}', [FeeRefundController::class, 'show'])->whereNumber('id');
                Route::post('/fee-refunds/{id}/{action}', [FeeRefundController::class, 'transition'])->whereNumber('id')->whereIn('action', ['approve', 'reject', 'process']);
            });
            Route::middleware('role:admin,accountant,institution_staff')->group(function () {   // D101: department staff with exact staff.fee.* keys
                Route::post('/fees/collect',              [FeeController::class, 'collect']);
                Route::get('/fees/dues',                  [FeeController::class, 'dues']);
                Route::get('/fees/next-year-preview',     [FeeController::class, 'nextYearPreview']);   // D347 YE.1
                Route::get('/fees/receipt/{id}',          [FeeController::class, 'receipt'])->whereNumber('id');
                Route::get('/fees/payments',              [FeeController::class, 'payments']);
            });
            // D377 DUE.1: reminders of unpaid fees
            Route::middleware('role:admin')->group(function () {
                Route::get('/fees/reminders', [\App\Http\Controllers\Fees\FeeReminderController::class, 'index']);
                Route::get('/fees/reminders/students', [\App\Http\Controllers\Fees\FeeReminderController::class, 'students']);
                Route::get('/fees/reminders/settings', [\App\Http\Controllers\Fees\FeeReminderController::class, 'settings']);   // DUE.2: the automatic ones
                Route::put('/fees/reminders/settings', [\App\Http\Controllers\Fees\FeeReminderController::class, 'saveSettings'])->middleware('throttle:30,1');
                Route::put('/fees/reminders/choice', [\App\Http\Controllers\Fees\FeeReminderController::class, 'choose'])->middleware('throttle:30,1');
                Route::get('/fees/reminders/next', [\App\Http\Controllers\Fees\FeeReminderController::class, 'next']);
                Route::post('/fees/reminders/estimate', [\App\Http\Controllers\Fees\FeeReminderController::class, 'estimate'])->middleware('throttle:30,1');
                Route::post('/fees/reminders', [\App\Http\Controllers\Fees\FeeReminderController::class, 'store'])->middleware('throttle:10,1');
                Route::get('/fees/reminders/{id}/report', [\App\Http\Controllers\Fees\FeeReminderController::class, 'report'])->whereNumber('id');
                Route::get('/fees/reminders/{id}/people', [\App\Http\Controllers\Fees\FeeReminderController::class, 'people'])->whereNumber('id');
                Route::post('/fees/reminders/{id}/estimate', [\App\Http\Controllers\Fees\FeeReminderController::class, 'rest'])->whereNumber('id')->middleware('throttle:30,1');
                Route::post('/fees/reminders/{id}/sms', [\App\Http\Controllers\Fees\FeeReminderController::class, 'sendRest'])->whereNumber('id')->middleware('throttle:10,1');
                Route::post('/fees/reminders/{id}/cancel', [\App\Http\Controllers\Fees\FeeReminderController::class, 'cancel'])->whereNumber('id')->middleware('throttle:10,1');
            });
            // D325 RCT.3: cancel a receipt - the admin; a person with the receipts page to edit through the admin panel
            Route::post('/fees/receipts/cancel', [FeeController::class, 'cancelReceipt'])->middleware('role:admin');
            // D275 ADF.3: discounts - the admin gives; accountant / staff (staff.fee_waiver.*, D206 teachers in department mode) list and request
            Route::middleware('role:admin,accountant,institution_staff')->group(function () {
                Route::get('/fees/waivers',               [\App\Http\Controllers\Fees\FeeWaiverController::class, 'index']);
                Route::post('/fees/waivers',              [\App\Http\Controllers\Fees\FeeWaiverController::class, 'store']);
            });
            Route::middleware('role:admin')->group(function () {
                Route::patch('/fees/waivers/{id}/approve', [\App\Http\Controllers\Fees\FeeWaiverController::class, 'approve'])->whereNumber('id');
                Route::patch('/fees/waivers/{id}/reject',  [\App\Http\Controllers\Fees\FeeWaiverController::class, 'reject'])->whereNumber('id');
                Route::patch('/fees/waivers/{id}/end',     [\App\Http\Controllers\Fees\FeeWaiverController::class, 'end'])->whereNumber('id');
            });
            Route::middleware('role:admin')->group(function () {
                // D397 BRD.1: what the SSC / HSC examinees pay after their academic year
                Route::get('/fees/examinees', [\App\Http\Controllers\Fees\ExamineeFeeController::class, 'index']);
                Route::put('/fees/examinees/heads/{id}', [\App\Http\Controllers\Fees\ExamineeFeeController::class, 'head'])->whereNumber('id')->middleware('throttle:60,1');
                Route::get('/fees/examinees/first-stage', [\App\Http\Controllers\Fees\ExamineeFeeController::class, 'firstStage'])->middleware('throttle:30,1');
                Route::put('/fees/examinees/first-stage', [\App\Http\Controllers\Fees\ExamineeFeeController::class, 'saveFirstStage'])->middleware('throttle:30,1');
                // D399 YR.3: the unpaid dues of an ended academic year
                Route::get('/fees/past-years', [\App\Http\Controllers\Fees\PastYearDuesController::class, 'index']);
                Route::get('/fees/past-years/{id}', [\App\Http\Controllers\Fees\PastYearDuesController::class, 'show'])->whereNumber('id')->middleware('throttle:30,1');
                Route::put('/fees/past-years/{id}', [\App\Http\Controllers\Fees\PastYearDuesController::class, 'save'])->whereNumber('id')->middleware('throttle:30,1');
                Route::get('/fees/categories',            [FeeController::class, 'categories']);
                Route::post('/fees/categories',           [FeeController::class, 'storeCategory']);
                Route::put('/fees/categories/{id}',       [FeeController::class, 'updateCategory'])->whereNumber('id');
                Route::get('/fees/categories/{id}/class-amounts', [\App\Http\Controllers\Fees\ClassAmountController::class, 'index'])->whereNumber('id');   // D304 FCS.1
                Route::put('/fees/categories/{id}/class-amounts', [\App\Http\Controllers\Fees\ClassAmountController::class, 'update'])->whereNumber('id');
                Route::get('/fees/report',                [FeeController::class, 'report']);
            });
            Route::get('/parent/fees',                    [FeeController::class, 'dues'])->middleware('role:parent');
        });

        // ── Question bank (D65, QB.1): the admin links a program to a platform class ──
        Route::get('/qb/class-levels',                    [QbCurriculumController::class, 'classLevels'])->middleware(['role:admin', 'module:question_bank']);
        // ── Question bank (D65, QB.5): teachers read published concepts and resources; body / file only once unlocked ──
        Route::middleware(['role:admin,teacher,institution_staff', 'module:question_bank'])->prefix('question-bank')->group(function () {
            Route::get('/curriculum',                     [QbLibraryController::class, 'curriculum']);
            Route::get('/concepts',                       [QbLibraryController::class, 'concepts']);
            Route::get('/concepts/{id}',                  [QbLibraryController::class, 'concept'])->whereNumber('id');
            Route::get('/resources',                      [QbLibraryController::class, 'resources']);
            Route::get('/resources/{id}',                 [QbLibraryController::class, 'resource'])->whereNumber('id');
            // QB.7: questions free to read (answers locked); buying from the institution wallet, once per institution (D66)
            Route::get('/questions',                      [QbPurchaseController::class, 'questions']);
            Route::get('/questions/{id}',                 [QbPurchaseController::class, 'question'])->whereNumber('id');
            Route::get('/quote',                          [QbPurchaseController::class, 'quote']);
            Route::post('/buy',                           [QbPurchaseController::class, 'buy']);
            Route::get('/spending',                       [QbPurchaseController::class, 'spending'])->middleware('role:admin');
            Route::put('/caps',                           [QbPurchaseController::class, 'caps'])->middleware('role:admin');
            Route::post('/buy-many',                      [QbPurchaseController::class, 'buyMany']);
            // QB.8: question papers - a teacher's own, the head teacher's view of all
            Route::get('/papers',                         [QbPaperController::class, 'index']);
            Route::post('/papers',                        [QbPaperController::class, 'store']);
            Route::get('/papers/{id}',                    [QbPaperController::class, 'show'])->whereNumber('id');
            Route::put('/papers/{id}',                    [QbPaperController::class, 'update'])->whereNumber('id');
            Route::delete('/papers/{id}',                 [QbPaperController::class, 'destroy'])->whereNumber('id');
            Route::post('/papers/{id}/finalize',          [QbPaperController::class, 'finalize'])->whereNumber('id');
            Route::get('/papers/{id}/revisions',          [QbPaperController::class, 'revisions'])->whereNumber('id');   // D180 (6)
            Route::get('/papers/{id}/pdf',                [QbPaperController::class, 'pdf'])->whereNumber('id');
            Route::middleware('role:admin,teacher')->group(function () {   // D127: admin and teachers manage OMR forms, not department staff
                Route::get('/papers/{id}/omr-form', [QbOmrFormController::class, 'show'])->whereNumber('id');
                Route::put('/papers/{id}/omr-form', [QbOmrFormController::class, 'save'])->whereNumber('id');
                Route::post('/papers/{id}/omr-form/generate', [QbOmrFormController::class, 'generate'])->whereNumber('id');
                Route::post('/papers/{id}/omr-form/unlock', [QbOmrFormController::class, 'unlock'])->whereNumber('id');
                Route::get('/papers/{id}/omr-form/pdf', [QbOmrFormController::class, 'pdf'])->whereNumber('id');
                Route::post('/papers/{id}/omr-form/scans', [QbOmrFormController::class, 'storeScans'])->whereNumber('id');
                Route::get('/papers/{id}/omr-form/scans', [QbOmrFormController::class, 'scans'])->whereNumber('id');
                Route::put('/omr-scans/{id}', [QbOmrFormController::class, 'updateScan'])->whereNumber('id');
                Route::post('/omr-scans/{id}/approve', [QbOmrFormController::class, 'approveScan'])->whereNumber('id');
                Route::post('/omr-scans/{id}/cancel', [QbOmrFormController::class, 'cancelScan'])->whereNumber('id');
                Route::get('/omr-scans/{id}/image', [QbOmrFormController::class, 'scanImage'])->whereNumber('id');
                Route::get('/papers/{id}/omr-form/results.csv', [QbOmrFormController::class, 'resultsCsv'])->whereNumber('id');
            });
            // D387 (3) QBL.3: comments on questions; the reported ones and the institution's switch are the admin's
            Route::middleware('role:admin')->group(function () {
                Route::get('/comment-reviews',            [\App\Http\Controllers\QuestionBank\QbCommentReviewController::class, 'index']);
                Route::put('/comment-reviews/{id}',       [\App\Http\Controllers\QuestionBank\QbCommentReviewController::class, 'update'])->whereNumber('id');
                Route::put('/comment-settings',           [\App\Http\Controllers\QuestionBank\QbCommentReviewController::class, 'settings']);
            });
            // R2.1.5 (D126 (1)): qbank's folders for papers - the head teacher and teachers (not a D90 staff duty)
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/questions/{id}/comments',    [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'index'])->whereNumber('id');
                Route::post('/questions/{id}/comments',   [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'store'])->whereNumber('id')->middleware('throttle:20,1');
                Route::delete('/comments/{id}',           [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'destroy'])->whereNumber('id');
                Route::post('/comments/{id}/report',      [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'report'])->whereNumber('id')->middleware('throttle:30,1');
                Route::get('/paper-folders',              [QbPaperFolderController::class, 'index']);
                Route::post('/paper-folders',             [QbPaperFolderController::class, 'store']);
                Route::put('/paper-folders/{id}',         [QbPaperFolderController::class, 'update'])->whereNumber('id');
                Route::delete('/paper-folders/{id}',      [QbPaperFolderController::class, 'destroy'])->whereNumber('id');
                Route::put('/papers/{id}/folder',         [QbPaperFolderController::class, 'movePaper'])->whereNumber('id');
                Route::get('/blueprints',                 [QbBlueprintController::class, 'available']);   // D126 (3)
                Route::post('/blueprints/{id}/plan',      [QbBlueprintController::class, 'plan'])->whereNumber('id');
                Route::get('/blueprints/{id}/candidates', [QbBlueprintController::class, 'candidates'])->whereNumber('id');
            });
        });
        // ── Question bank (D65, QB.9): the student portal - own unlocks, bKash orders to the platform merchant ──
        // D165 ST.1/ST.5: a student's own class and exam batch; moving purchases to the student's own account
        Route::middleware('role:student')->group(function () {
            Route::get('/learner/profile',                [\App\Http\Controllers\Learner\LearnerProfileController::class, 'show']);
            Route::put('/learner/profile',                [\App\Http\Controllers\Learner\LearnerProfileController::class, 'update']);
            // D165 ST.5: an institution's student moves valid purchases to their own learners account
            Route::post('/learner/move',                  [\App\Http\Controllers\Learner\StudentMoveController::class, 'start'])->middleware('throttle:5,1');
            Route::post('/learner/move/verify',           [\App\Http\Controllers\Learner\StudentMoveController::class, 'verify'])->middleware('throttle:10,1');
        });
        // D218 WAL.3: a student's own wallet - balance, ledger, manual top-up with the receipt, bKash top-up
        Route::middleware('role:student')->prefix('student/wallet')->group(function () {
            Route::get('/',                               [\App\Http\Controllers\Wallet\StudentWalletController::class, 'show']);
            Route::post('/recharge-requests',             [\App\Http\Controllers\Wallet\StudentWalletController::class, 'request'])->middleware('throttle:10,1');
            Route::post('/bkash',                         [\App\Http\Controllers\Wallet\StudentWalletController::class, 'bkash'])->middleware('throttle:10,1');
            Route::post('/gift-coupon',                   [\App\Http\Controllers\Wallet\GiftCouponRedeemController::class, 'student'])->middleware('throttle:10,1');   // D390 GIFT.2
        });
        // D390 (4) TCH.1: a self-registered teacher's own wallet, the same as a student's; 404 at every real institution (SelfTeacherBoundary)
        Route::middleware('role:teacher')->prefix('teacher/wallet')->group(function () {
            Route::get('/',                               [\App\Http\Controllers\Wallet\StudentWalletController::class, 'show']);
            Route::post('/recharge-requests',             [\App\Http\Controllers\Wallet\StudentWalletController::class, 'request'])->middleware('throttle:10,1');
            Route::post('/bkash',                         [\App\Http\Controllers\Wallet\StudentWalletController::class, 'bkash'])->middleware('throttle:10,1');
            Route::post('/gift-coupon',                   [\App\Http\Controllers\Wallet\GiftCouponRedeemController::class, 'student'])->middleware('throttle:10,1');
        });
        Route::middleware(['role:student', 'module:question_bank'])->prefix('student/qb')->group(function () {
            Route::get('/curriculum',                     [QbStudentController::class, 'curriculum']);
            Route::get('/questions',                      [QbStudentController::class, 'questions']);
            Route::get('/questions/{id}',                 [QbStudentController::class, 'question'])->whereNumber('id');
            Route::get('/concepts',                       [QbStudentController::class, 'concepts']);
            Route::get('/concepts/{id}',                  [QbStudentController::class, 'concept'])->whereNumber('id');
            Route::post('/orders',                        [QbStudentController::class, 'order'])->middleware('throttle:10,1');
            Route::post('/wallet-orders',                 [QbStudentWalletOrderController::class, 'order'])->middleware('throttle:10,1');   // D218 WAL.4
            Route::get('/orders/{ref}',                   [QbStudentController::class, 'orderStatus']);
            Route::get('/validity',                       [QbStudentController::class, 'validity']);   // D165 ST.2
            Route::get('/packs',                          [QbStudentController::class, 'packs']);      // D165 ST.3
            // D165 ST.4: PDFs / books, and practice rounds over the questions the student may open
            Route::get('/resources',                      [QbStudentController::class, 'resources']);
            Route::get('/resources/{id}',                 [QbStudentController::class, 'resource'])->whereNumber('id');
            Route::get('/practice',                       [\App\Http\Controllers\Learner\QbPracticeController::class, 'stats']);
            Route::post('/practice',                      [\App\Http\Controllers\Learner\QbPracticeController::class, 'start'])->middleware('throttle:30,1');
            Route::post('/practice/{id}/submit',          [\App\Http\Controllers\Learner\QbPracticeController::class, 'submit'])->whereNumber('id');
            // D238 MST.1: my mistakes - derived from the student's own practice rounds and quizzes; a practice round from them
            Route::get('/mistakes',                       [\App\Http\Controllers\Learner\QbMistakeController::class, 'index']);
            Route::post('/mistakes/practice',             [\App\Http\Controllers\Learner\QbMistakeController::class, 'practice'])->middleware('throttle:30,1');
            // D387 QBL.1: the student's own lists of questions, and the questions marked read
            Route::get('/lists',                          [QbStudentListController::class, 'index']);
            Route::post('/lists',                         [QbStudentListController::class, 'store'])->middleware('throttle:60,1');
            Route::put('/lists/{id}',                     [QbStudentListController::class, 'update'])->whereNumber('id');
            Route::delete('/lists/{id}',                  [QbStudentListController::class, 'destroy'])->whereNumber('id');
            Route::post('/lists/{id}/read',               [QbStudentListController::class, 'readAll'])->whereNumber('id')->middleware('throttle:30,1');
            Route::put('/lists/{id}/reminder',            [QbStudentListController::class, 'remind'])->whereNumber('id')->middleware('throttle:60,1');   // QBL.2
            Route::delete('/lists/{id}/reminder',         [QbStudentListController::class, 'forget'])->whereNumber('id');
            Route::put('/lists/{id}/questions/{questionId}', [QbStudentListController::class, 'add'])->whereNumber(['id', 'questionId']);
            Route::delete('/lists/{id}/questions/{questionId}', [QbStudentListController::class, 'remove'])->whereNumber(['id', 'questionId']);
            Route::post('/reads/undo',                    [QbStudentListController::class, 'undo']);
            Route::put('/reads/{questionId}',             [QbStudentListController::class, 'read'])->whereNumber('questionId');
            Route::delete('/reads/{questionId}',          [QbStudentListController::class, 'unread'])->whereNumber('questionId');
            // D387 (3) QBL.3: comments on a question whose answer the student may open
            Route::get('/questions/{id}/comments',        [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'index'])->whereNumber('id');
            Route::post('/questions/{id}/comments',       [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'store'])->whereNumber('id')->middleware('throttle:20,1');
            Route::delete('/comments/{id}',               [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'destroy'])->whereNumber('id');
            Route::post('/comments/{id}/report',          [\App\Http\Controllers\QuestionBank\QbCommentController::class, 'report'])->whereNumber('id')->middleware('throttle:30,1');
        });
        // ── Question bank (D66, QB.10): the student's quizzes - free / public / package (while access lasts); marked on the server ──
        Route::middleware(['role:student', 'module:quiz'])->prefix('student/qb')->group(function () {
            Route::get('/quizzes',                        [QbStudentQuizController::class, 'index']);
            Route::get('/quiz-packages',                  [QbStudentQuizController::class, 'packages']);
            Route::post('/quiz-packages/{id}/buy',        [QbStudentQuizController::class, 'buy'])->whereNumber('id')->middleware('throttle:10,1');
            Route::post('/quiz-packages/{id}/wallet-buy', [QbStudentWalletOrderController::class, 'package'])->whereNumber('id')->middleware('throttle:10,1');   // D218 WAL.4
            Route::post('/quizzes/{id}/attempts',         [QbStudentQuizController::class, 'start'])->whereNumber('id');
            Route::get('/attempts',                       [QbStudentQuizController::class, 'attempts']);
            Route::get('/attempts/{id}',                  [QbStudentQuizController::class, 'attempt'])->whereNumber('id');
            Route::put('/attempts/{id}',                  [QbStudentQuizController::class, 'save'])->whereNumber('id');
            Route::post('/attempts/{id}/submit',          [QbStudentQuizController::class, 'submit'])->whereNumber('id');
        });

        // ── SMS (Step 4.6): log and balance; sending happens from attendance / fee collection through SendSmsJob ──
        Route::middleware('module:sms')->group(function () {
            Route::get('/sms-logs',                       [SmsLogController::class, 'index'])->middleware('role:admin,accountant,institution_staff');
            // D208 SMSC.3: manual SMS - send or discard a pending row (admin, accountant)
            Route::middleware('role:admin,accountant')->group(function () {
                Route::post('/sms-logs/send-pending',     [SmsLogController::class, 'sendPending'])->middleware('throttle:20,1');
                Route::post('/sms-logs/{id}/send',        [SmsLogController::class, 'send'])->whereNumber('id')->middleware('throttle:60,1');
                Route::post('/sms-logs/{id}/discard',     [SmsLogController::class, 'discard'])->whereNumber('id');
            });
            // D374 CPL.1: the texts of the SMS
            Route::middleware('role:admin')->group(function () {
                Route::get('/sms/templates',              [\App\Http\Controllers\Sms\SmsTemplateController::class, 'index']);
                Route::post('/sms/templates',             [\App\Http\Controllers\Sms\SmsTemplateController::class, 'store'])->middleware('throttle:30,1');
                Route::post('/sms/templates/preview',     [\App\Http\Controllers\Sms\SmsTemplateController::class, 'preview'])->middleware('throttle:120,1');
                Route::put('/sms/templates/{code}',       [\App\Http\Controllers\Sms\SmsTemplateController::class, 'update'])->where('code', '[a-z0-9_]{1,40}')->middleware('throttle:60,1');
            });
            // D374 CPL.3: the emergency message
            Route::middleware('role:admin')->group(function () {
                Route::get('/sms/emergency',                 [\App\Http\Controllers\Sms\EmergencyController::class, 'index']);
                Route::post('/sms/emergency/estimate',       [\App\Http\Controllers\Sms\EmergencyController::class, 'estimate'])->middleware('throttle:30,1');
                Route::post('/sms/emergency',                [\App\Http\Controllers\Sms\EmergencyController::class, 'store'])->middleware('throttle:10,1');
                Route::post('/sms/emergency/{id}/all-clear', [\App\Http\Controllers\Sms\EmergencyController::class, 'allClear'])->whereNumber('id')->middleware('throttle:10,1');
                Route::get('/sms/emergency/{id}/report',     [\App\Http\Controllers\Sms\EmergencyController::class, 'report'])->whereNumber('id');
            });
            // D374 CPL.2: one SMS for many people
            Route::middleware('role:admin')->group(function () {
                Route::get('/sms/campaigns',                [\App\Http\Controllers\Sms\SmsCampaignController::class, 'index']);
                Route::post('/sms/campaigns',               [\App\Http\Controllers\Sms\SmsCampaignController::class, 'store'])->middleware('throttle:60,1');
                Route::post('/sms/campaigns/{id}/estimate', [\App\Http\Controllers\Sms\SmsCampaignController::class, 'estimate'])->whereNumber('id')->middleware('throttle:30,1');
                Route::post('/sms/campaigns/{id}/send',     [\App\Http\Controllers\Sms\SmsCampaignController::class, 'send'])->whereNumber('id')->middleware('throttle:20,1');
                Route::post('/sms/campaigns/{id}/schedule', [\App\Http\Controllers\Sms\SmsCampaignController::class, 'schedule'])->whereNumber('id')->middleware('throttle:20,1');
                Route::post('/sms/campaigns/{id}/cancel',   [\App\Http\Controllers\Sms\SmsCampaignController::class, 'cancel'])->whereNumber('id')->middleware('throttle:30,1');
                Route::get('/sms/campaigns/{id}/report',    [\App\Http\Controllers\Sms\SmsCampaignController::class, 'report'])->whereNumber('id');
            });
            Route::get('/subscription/sms-credits',       [SmsCreditController::class, 'balance'])->middleware('role:admin');
            // D218 WAL.1: a manual top-up of the central wallet with the receipt
            Route::get('/wallet/recharge-requests',       [\App\Http\Controllers\Wallet\WalletRechargeController::class, 'index'])->middleware('role:admin');
            Route::post('/wallet/recharge-requests',      [\App\Http\Controllers\Wallet\WalletRechargeController::class, 'store'])->middleware(['role:admin', 'throttle:10,1']);
            Route::get('/wallet/recharge-requests/{id}/receipt', [\App\Http\Controllers\Wallet\WalletRechargeController::class, 'receipt'])->whereNumber('id')->middleware('role:admin');
            Route::get('/wallet/gift',                    [\App\Http\Controllers\Wallet\GiftCouponRedeemController::class, 'show'])->middleware('role:admin');   // D390 GIFT.2
            Route::post('/wallet/gift-coupon',            [\App\Http\Controllers\Wallet\GiftCouponRedeemController::class, 'institution'])->middleware(['role:admin', 'throttle:10,1']);
            Route::get('/wallet/bangla-qr',               [\App\Http\Controllers\Wallet\WalletRechargeController::class, 'banglaQr'])->middleware('role:admin');   // D263 WQR.1
            Route::get('/wallet/channels/{method}/qr',    [\App\Http\Controllers\Wallet\WalletRechargeController::class, 'channelQr'])->middleware('role:admin');   // D264 WQR.3
            Route::post('/subscription/sms-credits',      [SmsCreditController::class, 'purchase'])->middleware(['role:admin', 'throttle:10,1']);   // D58: bKash recharge
            // D59: the universal / own API switches and the institution's own BulkSMSBD key + masking sender
            Route::middleware('role:admin')->group(function () {
                Route::get('/admin/settings/sms-sender',    [SmsSenderController::class, 'show']);
                Route::put('/admin/settings/sms-sender',    [SmsSenderController::class, 'update']);
                Route::delete('/admin/settings/sms-sender', [SmsSenderController::class, 'destroy']);
                Route::get('/admin/settings/sms-events',    [\App\Http\Controllers\Sms\SmsEventController::class, 'show']);   // D208 SMSC.3
                Route::put('/admin/settings/sms-events',    [\App\Http\Controllers\Sms\SmsEventController::class, 'update']);
            });
        });

        // ── D187 SUB.2: module subscriptions - quote, bKash checkout, coupon, remove from the next period, invoices (admin; no module gate) ──
        Route::middleware('role:admin')->prefix('subscription')->group(function () {
            Route::get('/modules',                        [\App\Http\Controllers\Billing\SubscriptionController::class, 'show']);
            Route::post('/quote',                         [\App\Http\Controllers\Billing\SubscriptionController::class, 'quote']);
            Route::post('/checkout',                      [\App\Http\Controllers\Billing\SubscriptionController::class, 'checkout'])->middleware('throttle:10,1');   // D218 WAL.2: retired for new payments (410 use_wallet)
            Route::post('/pay-from-wallet',               [\App\Http\Controllers\Billing\WalletSubscriptionController::class, 'pay'])->middleware('throttle:10,1');   // D218 WAL.2
            Route::post('/coupon',                        [\App\Http\Controllers\Billing\SubscriptionController::class, 'redeem'])->middleware('throttle:10,1');
            Route::post('/modules/cancel',                [\App\Http\Controllers\Billing\SubscriptionController::class, 'cancel']);
            Route::post('/modules/resume',                [\App\Http\Controllers\Billing\SubscriptionController::class, 'resume']);
            Route::get('/invoices',                       [\App\Http\Controllers\Billing\SubscriptionController::class, 'invoices']);
            Route::put('/auto-renew',                     [\App\Http\Controllers\Billing\SubscriptionController::class, 'autoRenew']);   // D320 BIL.3
        });

        // ── D193 NTC.1: notice board - every reader lists / opens / acknowledges the notices meant for them; the admin writes them ──
        Route::middleware(['module:notices', 'role:admin,teacher,accountant,parent,student'])->group(function () {
            Route::get('/notices',                        [\App\Http\Controllers\Notices\NoticeController::class, 'index']);
            Route::get('/notices/{id}',                   [\App\Http\Controllers\Notices\NoticeController::class, 'show'])->whereNumber('id');
            Route::post('/notices/{id}/ack',              [\App\Http\Controllers\Notices\NoticeController::class, 'ack'])->whereNumber('id');
        });
        Route::middleware(['module:notices', 'role:admin'])->group(function () {
            Route::post('/notices',                       [\App\Http\Controllers\Notices\NoticeController::class, 'store']);
            Route::put('/notices/{id}',                   [\App\Http\Controllers\Notices\NoticeController::class, 'update'])->whereNumber('id');
            Route::delete('/notices/{id}',                [\App\Http\Controllers\Notices\NoticeController::class, 'destroy'])->whereNumber('id');
            Route::get('/notices/{id}/receipts',          [\App\Http\Controllers\Notices\NoticeController::class, 'receipts'])->whereNumber('id');
        });

        // ── Dashboards (Step 4.7) ──
        Route::get('/admin/dashboard',                    [DashboardController::class, 'admin'])->middleware('role:admin');
        Route::get('/accountant/dashboard',               [DashboardController::class, 'accountant'])->middleware('role:accountant,institution_staff');
        Route::get('/teacher/dashboard',                  [DashboardController::class, 'teacher'])->middleware('role:teacher,institution_staff');

        // ── Reports (Step 4.8): PDF / Excel ──
        Route::middleware('module:reports')->group(function () {
            Route::get('/admin/reports/{type}',           [ReportController::class, 'generate'])->middleware('role:admin');
            Route::get('/accountant/reports/{type}',      [ReportController::class, 'financial'])->middleware('role:accountant,institution_staff');
        });

        // ── Exams & results (Step 4.5) ──
        Route::middleware('module:exams')->group(function () {
            // D297 (4) EXG.2: building exams - admin and staff for every class, a teacher for own classes / subjects (ExamScopeService)
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/exams',                      [ExamController::class, 'index']);
                Route::post('/exams',                     [ExamController::class, 'store']);
                Route::get('/exams/batch-options',        [ExamController::class, 'batchOptions']);   // D397 BRD.2
                Route::get('/exams/{id}',                 [ExamController::class, 'show'])->whereNumber('id');
                Route::put('/exams/{id}',                 [ExamController::class, 'update'])->whereNumber('id');
                Route::get('/exams/{id}/subjects',        [ExamController::class, 'subjects'])->whereNumber('id');
                Route::match(['get', 'delete'], '/exams/part-kinds', [ExamController::class, 'partKinds']);   // D338 (4) EXF.1
                Route::put('/exams/{id}/subjects',        [ExamController::class, 'updateSubjects'])->whereNumber('id');
                Route::delete('/exams/{id}/subjects/{subjectId}', [ExamController::class, 'removeSubject'])->whereNumber(['id', 'subjectId']);   // D297 (3)
                Route::get('/exam-groups',                [\App\Http\Controllers\Exams\ExamGroupController::class, 'index']);
                Route::post('/exam-groups',               [\App\Http\Controllers\Exams\ExamGroupController::class, 'store']);
                Route::get('/exam-groups/{id}',           [\App\Http\Controllers\Exams\ExamGroupController::class, 'show'])->whereNumber('id');
            });
            // D398 (2) BRD.2: the batch of the exams already there - admin only
            Route::middleware('role:admin')->group(function () {
                Route::get('/exams/batches',              [ExamController::class, 'batches']);
                Route::put('/exams/batches',              [ExamController::class, 'setBatches'])->middleware('throttle:60,1');
            });
            // D299 EXG.5: deleting / publishing, group edit, papers, merit list and result SMS - teachers too
            Route::middleware('role:admin,teacher')->group(function () {
                Route::delete('/exams/{id}',              [ExamController::class, 'destroy'])->whereNumber('id');
                Route::post('/exams/{id}/publish',        [ExamController::class, 'publish'])->whereNumber('id');
                // D297 (1) EXG.1: exam groups -> classes -> exams
                Route::put('/exam-groups/{id}',           [\App\Http\Controllers\Exams\ExamGroupController::class, 'update'])->whereNumber('id');
                Route::delete('/exam-groups/{id}',        [\App\Http\Controllers\Exams\ExamGroupController::class, 'destroy'])->whereNumber('id');
                // D158 (3): an exam subject's linked question paper
                Route::put('/exams/{id}/subjects/{subjectId}/paper',    [ExamController::class, 'linkPaper'])->whereNumber(['id', 'subjectId']);
                Route::delete('/exams/{id}/subjects/{subjectId}/paper', [ExamController::class, 'unlinkPaper'])->whereNumber(['id', 'subjectId']);
                Route::get('/exams/{id}/merit-list',      [ExamController::class, 'meritList'])->whereNumber('id');   // D158 (2), coaching-private-batch.md
                Route::get('/exams/{id}/result-sms',      [ExamController::class, 'resultSmsReport'])->whereNumber('id');   // D161 (2)
                Route::post('/exams/{id}/result-sms',     [ExamController::class, 'sendResultSms'])->whereNumber('id');
            });
            Route::middleware('role:admin,teacher,institution_staff')->group(function () {
                Route::get('/results',                    [ResultController::class, 'index']);
                Route::get('/exams/{id}/subjects/{subjectId}/entry', [ResultController::class, 'entrySheet'])->whereNumber(['id', 'subjectId']);
                Route::post('/results/bulk',              [ResultController::class, 'bulkStore']);
                Route::put('/results/{id}',               [ResultController::class, 'update'])->whereNumber('id');
                Route::delete('/results/{id}',            [ResultController::class, 'destroy'])->whereNumber('id');   // D340 (4)
                Route::delete('/exams/{id}/subjects/{subjectId}/marks', [ResultController::class, 'destroySubjectMarks'])->whereNumber(['id', 'subjectId']);
            });
            // D158 (5)(6): the MCQ part from pasted JSON or from the linked paper's graded OMR sheets (preview, then save)
            Route::middleware('role:admin,teacher')->group(function () {
                Route::post('/exams/{id}/subjects/{subjectId}/mcq-import', [ResultController::class, 'mcqImport'])->whereNumber(['id', 'subjectId']);
                // D162: draft -> submit to the head -> update request -> approve / reject (the head: approve, reject, reopen)
                Route::post('/exams/{id}/subjects/{subjectId}/submission', [ResultController::class, 'submission'])->whereNumber(['id', 'subjectId']);
            });
            Route::get('/results/marksheet/{studentId}',  [ResultController::class, 'marksheet'])->whereNumber('studentId')->middleware('role:admin,teacher,parent,institution_staff');
            Route::get('/parent/children/{id}/results',   [ResultController::class, 'forParent'])->whereNumber('id')->middleware('role:parent');
        });

        // ── D193 EXP.1 (D38): the institution's own data export (admin; password again; one a day; download once) ──
        Route::middleware('role:admin')->group(function () {
            Route::get('/admin/exports',                  [\App\Http\Controllers\Export\ExportController::class, 'index']);
            Route::post('/admin/exports',                 [\App\Http\Controllers\Export\ExportController::class, 'store']);
            Route::get('/admin/exports/{id}',             [\App\Http\Controllers\Export\ExportController::class, 'show'])->whereNumber('id');
            Route::get('/admin/exports/{id}/download',    [\App\Http\Controllers\Export\ExportController::class, 'download'])->whereNumber('id');
        });

        // ── D193 SUP.1: support tickets to the platform (admin, accountant) ──
        Route::middleware(['module:support', 'role:admin,accountant'])->group(function () {
            Route::get('/support/tickets',                [\App\Http\Controllers\Support\SupportTicketController::class, 'index']);
            Route::post('/support/tickets',               [\App\Http\Controllers\Support\SupportTicketController::class, 'store']);
            Route::get('/support/tickets/{id}',           [\App\Http\Controllers\Support\SupportTicketController::class, 'show'])->whereNumber('id');
            Route::post('/support/tickets/{id}/messages', [\App\Http\Controllers\Support\SupportTicketController::class, 'message'])->whereNumber('id');
            Route::post('/support/tickets/{id}/close',    [\App\Http\Controllers\Support\SupportTicketController::class, 'close'])->whereNumber('id');
            Route::post('/support/tickets/{id}/reopen',   [\App\Http\Controllers\Support\SupportTicketController::class, 'reopen'])->whereNumber('id');
            Route::post('/support/tickets/{id}/rate',     [\App\Http\Controllers\Support\SupportTicketController::class, 'rate'])->whereNumber('id');
        });

        // ── D193 RTN.1: the weekly class routine (routine.md) ──
        Route::middleware('module:routine')->group(function () {
            Route::get('/routines',                       [\App\Http\Controllers\Routines\RoutineController::class, 'index'])->middleware('role:admin,teacher,student');
            Route::get('/routine-blocks',                 [\App\Http\Controllers\Routines\RoutineBlockController::class, 'index'])->middleware('role:admin,teacher,student');   // D197 AAD.5
            Route::post('/routine-blocks',                [\App\Http\Controllers\Routines\RoutineBlockController::class, 'store'])->middleware('role:admin');
            Route::put('/routine-blocks/{id}',            [\App\Http\Controllers\Routines\RoutineBlockController::class, 'update'])->whereNumber('id')->middleware('role:admin');
            Route::delete('/routine-blocks/{id}',         [\App\Http\Controllers\Routines\RoutineBlockController::class, 'destroy'])->whereNumber('id')->middleware('role:admin');
            Route::get('/routines/teacher',               [\App\Http\Controllers\Routines\RoutineController::class, 'teacher'])->middleware('role:teacher');
            Route::get('/routines/today',                 [\App\Http\Controllers\Routines\RoutineController::class, 'today'])->middleware('role:teacher');
            Route::middleware('role:admin')->group(function () {
                Route::post('/routines',                  [\App\Http\Controllers\Routines\RoutineController::class, 'store']);
                Route::put('/routines/{id}',              [\App\Http\Controllers\Routines\RoutineController::class, 'update'])->whereNumber('id');
                Route::delete('/routines/{id}',           [\App\Http\Controllers\Routines\RoutineController::class, 'destroy'])->whereNumber('id');
                Route::get('/routines/{id}/print',      [\App\Http\Controllers\Routines\RoutineController::class, 'print'])->whereNumber('id');
            });
        });

        // ── D197 AAD.4: period / subject attendance (academics-advanced.md section 3) ──
        Route::middleware(['module:attendance', 'module:period_attendance'])->group(function () {
            Route::get('/teacher/periods/today',              [\App\Http\Controllers\Academic\PeriodAttendanceController::class, 'today'])->middleware('role:teacher');
            Route::post('/period-attendance',                 [\App\Http\Controllers\Academic\PeriodAttendanceController::class, 'store'])->middleware('role:admin,teacher');
            Route::get('/period-attendance/report',           [\App\Http\Controllers\Academic\PeriodAttendanceController::class, 'report'])->middleware('role:admin,teacher');
        });

        // ── D224 SYL.1: syllabus units, coverage ticks, lesson plans, the behind list (docs/modules/syllabus.md) ──
        Route::middleware(['module:syllabus', 'role:admin,teacher'])->group(function () {
            Route::get('/syllabus/units',                     [\App\Http\Controllers\Syllabus\SyllabusUnitController::class, 'index']);
            Route::get('/syllabus/coverage',                  [\App\Http\Controllers\Syllabus\SyllabusCoverageController::class, 'index']);
            Route::post('/syllabus/coverage',                 [\App\Http\Controllers\Syllabus\SyllabusCoverageController::class, 'store']);
            Route::delete('/syllabus/coverage',               [\App\Http\Controllers\Syllabus\SyllabusCoverageController::class, 'destroy']);
            Route::get('/syllabus/behind',                    [\App\Http\Controllers\Syllabus\SyllabusCoverageController::class, 'behind']);
        });
        // D225: lesson plans also for department staff with the exact duty key (StaffIdentityBoundary, DepartmentRouteCatalog)
        Route::middleware(['module:syllabus', 'role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/lesson-plans',                       [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'index']);
            Route::get('/lesson-plans/assignments',           [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'assignments']);   // D224 SYL.3
            Route::post('/lesson-plans',                      [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'store']);
            Route::put('/lesson-plans/{id}',                  [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'update'])->whereNumber('id');
            Route::delete('/lesson-plans/{id}',               [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'destroy'])->whereNumber('id');
            Route::post('/lesson-plans/{id}/taught',          [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'taught'])->whereNumber('id');
            Route::post('/lesson-plans/{id}/skipped',         [\App\Http\Controllers\Syllabus\LessonPlanController::class, 'skipped'])->whereNumber('id');
        });
        Route::middleware(['module:syllabus', 'role:admin'])->group(function () {
            Route::post('/syllabus/units/clone',              [\App\Http\Controllers\Syllabus\SyllabusImportController::class, 'clone']);   // D224 SYL.2
            Route::get('/syllabus/qb-subjects',               [\App\Http\Controllers\Syllabus\SyllabusImportController::class, 'qbSubjects']);
            Route::post('/syllabus/units/from-question-bank', [\App\Http\Controllers\Syllabus\SyllabusImportController::class, 'fromQuestionBank']);
            Route::get('/syllabus/overview',                  [\App\Http\Controllers\Syllabus\SyllabusReportController::class, 'overview']);
            Route::get('/syllabus/settings',                  [\App\Http\Controllers\Syllabus\SyllabusReportController::class, 'settings']);
            Route::put('/syllabus/settings',                  [\App\Http\Controllers\Syllabus\SyllabusReportController::class, 'updateSettings']);
            Route::post('/syllabus/units',                    [\App\Http\Controllers\Syllabus\SyllabusUnitController::class, 'store']);
            Route::put('/syllabus/units/{id}',                [\App\Http\Controllers\Syllabus\SyllabusUnitController::class, 'update'])->whereNumber('id');
            Route::delete('/syllabus/units/{id}',             [\App\Http\Controllers\Syllabus\SyllabusUnitController::class, 'destroy'])->whereNumber('id');
        });

        // ── D223 TPO.1: teacher payouts (coaching-private-batch.md "Teacher Payouts"); pay data (D33): admin and accountant only ──
        Route::middleware(['module:teacher_payouts', 'role:admin,accountant'])->group(function () {
            Route::get('/teacher-payouts',                    [\App\Http\Controllers\Payouts\TeacherPayoutController::class, 'index']);
            Route::post('/teacher-payouts/generate',          [\App\Http\Controllers\Payouts\TeacherPayoutController::class, 'generate']);
            Route::put('/teacher-payouts/{id}',               [\App\Http\Controllers\Payouts\TeacherPayoutController::class, 'update'])->whereNumber('id');
            Route::post('/teacher-payouts/{id}/approve',      [\App\Http\Controllers\Payouts\TeacherPayoutController::class, 'approve'])->whereNumber('id');
            Route::post('/teacher-payouts/{id}/pay',          [\App\Http\Controllers\Payouts\TeacherPayoutController::class, 'pay'])->whereNumber('id');
        });
        Route::middleware(['module:teacher_payouts', 'role:teacher'])->get('/teacher/payouts', [\App\Http\Controllers\Payouts\TeacherPayoutController::class, 'mine']);   // D223 TPO.2: own, read-only

        // ── D202 PUB.1: admission leads (coaching-private-batch.md "Leads") ──
        Route::middleware(['module:leads'])->group(function () {
            Route::get('/leads',                              [\App\Http\Controllers\Leads\LeadController::class, 'index'])->middleware('role:admin,accountant,institution_staff');   // D204 GAP.3: staff with staff.lead.read
            Route::get('/leads/referral-summary',             [\App\Http\Controllers\Leads\LeadController::class, 'referralSummary'])->middleware('role:admin,accountant,institution_staff');   // D203 REF.1
            // D203 REF.1: a teacher or staff member brings an applicant in their own account; their own referrals only
            Route::middleware('role:teacher,institution_staff')->group(function () {
                Route::get('/referrals',                      [\App\Http\Controllers\Leads\LeadReferralController::class, 'index']);
                Route::post('/referrals',                     [\App\Http\Controllers\Leads\LeadReferralController::class, 'store']);
            });
            // D204 GAP.3: staff with staff.lead.create / staff.lead.update; delete and convert stay the admin's
            Route::middleware('role:admin,institution_staff')->group(function () {
                Route::post('/leads',                         [\App\Http\Controllers\Leads\LeadController::class, 'store']);
                Route::put('/leads/{id}',                     [\App\Http\Controllers\Leads\LeadController::class, 'update'])->whereNumber('id');
            });
            Route::middleware('role:admin')->group(function () {
                Route::delete('/leads/{id}',                  [\App\Http\Controllers\Leads\LeadController::class, 'destroy'])->whereNumber('id');
                Route::post('/leads/{id}/convert',            [\App\Http\Controllers\Leads\LeadController::class, 'convert'])->whereNumber('id')->middleware('module:students');
            });
        });

        // ── D210 PTC.1: class promotion and transfer certificates (admin) ──
        Route::middleware(['module:promotion_tc', 'role:admin'])->group(function () {
            Route::post('/students/promote',              [\App\Http\Controllers\Documents\PromotionController::class, 'promote'])->middleware('module:students');
            Route::get('/tc',                             [\App\Http\Controllers\Documents\TcController::class, 'index']);
            Route::post('/students/{id}/tc',              [\App\Http\Controllers\Documents\TcController::class, 'store'])->whereNumber('id')->middleware('module:students');
            Route::get('/tc/{id}/pdf',                    [\App\Http\Controllers\Documents\TcController::class, 'pdf'])->whereNumber('id');
            Route::post('/tc/{id}/cancel',                [\App\Http\Controllers\Documents\TcController::class, 'cancel'])->whereNumber('id');
        });

        // ── D217 OPAY.3: the institution's online payments (the accountant reads) and payment settings (admin) ──
        Route::middleware(['module:fees', 'module:online_payment'])->group(function () {
            Route::middleware('role:admin,accountant')->group(function () {
                Route::get('/admin/payments',                 [\App\Http\Controllers\Payments\PaymentSettingsController::class, 'index']);
                Route::get('/admin/payments/{id}',            [\App\Http\Controllers\Payments\PaymentSettingsController::class, 'show'])->whereNumber('id');
            });
            Route::middleware('role:admin')->group(function () {
                Route::get('/admin/settings/payments',                          [\App\Http\Controllers\Payments\PaymentSettingsController::class, 'settings']);
                Route::put('/admin/settings/payments/gateways/{gateway}',       [\App\Http\Controllers\Payments\PaymentSettingsController::class, 'saveGateway'])->middleware('throttle:10,1');
                Route::post('/admin/settings/payments/gateways/{gateway}/test', [\App\Http\Controllers\Payments\PaymentSettingsController::class, 'testGateway'])->middleware('throttle:10,1');
                Route::delete('/admin/settings/payments/gateways/{gateway}',    [\App\Http\Controllers\Payments\PaymentSettingsController::class, 'disableGateway']);
            });
        });

        // ── D217 OPAY.2: a parent pays chosen dues online ──
        Route::middleware(['module:fees', 'module:online_payment', 'role:parent'])->group(function () {
            Route::get('/parent/fees/payment-options',        [\App\Http\Controllers\Payments\OnlinePaymentController::class, 'options']);
            Route::post('/fees/payment/{gateway}/create',     [\App\Http\Controllers\Payments\OnlinePaymentController::class, 'create'])->middleware('throttle:20,1');   // the role answers before the gateway key is looked at (the controller 404s an unknown key)
            Route::get('/parent/online-payments/{ref}',       [\App\Http\Controllers\Payments\OnlinePaymentController::class, 'status'])->middleware('throttle:120,1');
        });

        // ── D216 RISK.2: risk alerts (admin; a teacher for their batches) ──
        Route::middleware('module:risk_alerts')->prefix('risk')->group(function () {
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/flags',                      [\App\Http\Controllers\Risk\RiskController::class, 'index']);
                Route::get('/students/{id}',              [\App\Http\Controllers\Risk\RiskController::class, 'student'])->whereNumber('id');
                Route::post('/flags/{id}/acknowledge',    [\App\Http\Controllers\Risk\RiskController::class, 'acknowledge'])->whereNumber('id');
                Route::post('/flags/{id}/resolve',        [\App\Http\Controllers\Risk\RiskController::class, 'resolve'])->whereNumber('id');
            });
            Route::middleware('role:admin')->group(function () {
                Route::get('/settings',                   [\App\Http\Controllers\Risk\RiskController::class, 'settings']);
                Route::put('/settings',                   [\App\Http\Controllers\Risk\RiskController::class, 'updateSettings']);
                Route::post('/evaluate',                  [\App\Http\Controllers\Risk\RiskController::class, 'evaluate'])->middleware('throttle:6,1');
            });
        });

        // ── D214 MAD.2: the secondary (Hijri) calendar - display only ──
        Route::get('/settings/calendar',                  [\App\Http\Controllers\Admin\MadrasaSettingsController::class, 'show'])->middleware('role:admin,teacher,accountant,student,parent');
        Route::put('/admin/settings/calendar',            [\App\Http\Controllers\Admin\MadrasaSettingsController::class, 'update'])->middleware('role:admin');

        // ── D235 BHV.1: behaviour log (extended-features.md section 5); staff with exact duty keys ──
        Route::middleware(['module:behavior', 'role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/behavior', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'index']);
            Route::get('/behavior/find', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'find']);   // BHV.2
            Route::get('/students/{id}/behavior', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'forStudent'])->whereNumber('id')->middleware('module:students');
            Route::post('/students/{id}/behavior', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'store'])->whereNumber('id')->middleware('module:students');
            Route::put('/behavior/{id}', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'update'])->whereNumber('id');
            Route::post('/behavior/{id}/notify-parent', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'notify'])->whereNumber('id');
            Route::get('/behavior/summary/{studentId}', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'summaryOf']);
        });
        // D286 (4) WEB.1: a parent's comment for the public site (the admin approves it first)
        Route::middleware(['module:public_site', 'role:parent'])->group(function () {
            Route::get('/parent/testimonials',  [\App\Http\Controllers\Parent\ParentTestimonialController::class, 'index']);
            Route::post('/parent/testimonials', [\App\Http\Controllers\Parent\ParentTestimonialController::class, 'store'])->middleware('throttle:10,60');
        });
        Route::middleware(['module:behavior', 'role:parent'])->get('/parent/children/{id}/behavior', [\App\Http\Controllers\Behavior\BehaviorLogController::class, 'child'])->whereNumber('id');

        // ── D240 VIS.1: visitor log (extended-features.md section 8); staff with exact duty keys; the admin corrects the same day ──
        Route::middleware(['module:visitors', 'role:admin,institution_staff'])->group(function () {
            Route::get('/visitors', [\App\Http\Controllers\Visitor\VisitorLogController::class, 'index']);
            Route::get('/visitors/report', [\App\Http\Controllers\Visitor\VisitorLogController::class, 'report']);
            Route::post('/visitors/check-in', [\App\Http\Controllers\Visitor\VisitorLogController::class, 'checkIn'])->middleware('throttle:60,1');
            Route::patch('/visitors/{id}/check-out', [\App\Http\Controllers\Visitor\VisitorLogController::class, 'checkOut'])->whereNumber('id');
        });
        Route::middleware(['module:visitors', 'role:admin'])->put('/visitors/{id}', [\App\Http\Controllers\Visitor\VisitorLogController::class, 'update'])->whereNumber('id');

        // ── D236 SCH.1: scholarships (advanced-features.md section 8); staff with exact duty keys; a percentage award lowers the monthly tuition ──
        Route::middleware(['module:scholarships', 'role:admin,institution_staff'])->group(function () {
            Route::get('/scholarships', [\App\Http\Controllers\Scholarship\ScholarshipController::class, 'index']);
            Route::post('/scholarships', [\App\Http\Controllers\Scholarship\ScholarshipController::class, 'store']);
            Route::put('/scholarships/{id}', [\App\Http\Controllers\Scholarship\ScholarshipController::class, 'update'])->whereNumber('id');
            Route::patch('/scholarships/{id}/close', [\App\Http\Controllers\Scholarship\ScholarshipController::class, 'close'])->whereNumber('id');
            Route::get('/scholarships/{id}/applications', [\App\Http\Controllers\Scholarship\ScholarshipApplicationController::class, 'index'])->whereNumber('id');
            Route::patch('/scholarships/applications/{id}/award', [\App\Http\Controllers\Scholarship\ScholarshipApplicationController::class, 'award'])->whereNumber('id');
            Route::patch('/scholarships/applications/{id}/revoke', [\App\Http\Controllers\Scholarship\ScholarshipApplicationController::class, 'revoke'])->whereNumber('id');
        });
        Route::middleware(['module:scholarships', 'role:admin,institution_staff,parent,student', 'throttle:30,1'])->post('/scholarships/{id}/apply', [\App\Http\Controllers\Scholarship\ScholarshipApplicationController::class, 'apply'])->whereNumber('id');
        Route::middleware(['module:scholarships', 'role:student'])->get('/student/scholarships', [\App\Http\Controllers\Scholarship\ScholarshipApplicationController::class, 'mine']);
        Route::middleware(['module:scholarships', 'role:parent'])->get('/parent/children/{id}/scholarships', [\App\Http\Controllers\Scholarship\ScholarshipApplicationController::class, 'child'])->whereNumber('id');

        // ── D235 HLT.1: student health records (extended-features.md section 6) - a child's sensitive data; staff with exact duty keys ──
        Route::middleware(['module:students', 'module:health', 'role:admin,teacher,institution_staff'])->get('/students/{id}/health', [\App\Http\Controllers\Health\HealthRecordController::class, 'show'])->whereNumber('id');
        Route::middleware(['module:health', 'role:admin,institution_staff'])->group(function () {
            Route::put('/students/{id}/health', [\App\Http\Controllers\Health\HealthRecordController::class, 'update'])->whereNumber('id')->middleware('module:students');
            Route::get('/health/reports', [\App\Http\Controllers\Health\HealthRecordController::class, 'overview']);   // HLT.2
            Route::get('/health/reports/{programId}', [\App\Http\Controllers\Health\HealthRecordController::class, 'report']);   // the id is checked in the controller (a route pattern would answer 404 before the role check)
        });
        Route::middleware(['module:health', 'role:teacher'])->get('/health/my-students', [\App\Http\Controllers\Health\HealthRecordController::class, 'myStudents']);   // HLT.2
        Route::middleware(['module:health', 'role:parent'])->get('/parent/children/{id}/health', [\App\Http\Controllers\Health\HealthRecordController::class, 'child'])->whereNumber('id');

        // ── D374 (3) MSG.1: messages between a parent and a teacher ──
        Route::middleware('role:teacher,parent')->group(function () {
            Route::get('/messages', [\App\Http\Controllers\Messages\MessageController::class, 'index']);
            Route::get('/messages/{id}', [\App\Http\Controllers\Messages\MessageController::class, 'show'])->whereNumber('id');
            Route::post('/messages', [\App\Http\Controllers\Messages\MessageController::class, 'store'])->middleware('throttle:30,1');
        });

        // ── D235 MTG.1: parent meetings (extended-features.md section 14); staff with exact duty keys ──
        Route::middleware(['module:parent_meeting', 'role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/meetings', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'index']);
            Route::post('/meetings', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'store']);
            Route::put('/meetings/{id}', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'update'])->whereNumber('id');
            Route::patch('/meetings/{id}/cancel', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'cancel'])->whereNumber('id');
            Route::patch('/meetings/{id}/complete', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'complete'])->whereNumber('id');
        });
        Route::middleware(['module:parent_meeting', 'role:parent'])->group(function () {
            Route::get('/parent/meetings', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'parentIndex']);
            Route::post('/parent/meetings', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'parentStore']);
            Route::patch('/parent/meetings/{id}/confirm', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'confirm'])->whereNumber('id');
            Route::patch('/parent/meetings/{id}/reschedule', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'reschedule'])->whereNumber('id');
            Route::patch('/parent/meetings/{id}/cancel', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'parentCancel'])->whereNumber('id');
            Route::get('/parent/children/{id}/teachers', [\App\Http\Controllers\Meeting\ParentMeetingController::class, 'childTeachers'])->whereNumber('id');
        });

        // ── D233 HST.1: hostel (docs/modules/hostel.md); staff with exact duty keys (StaffIdentityBoundary, DepartmentRouteCatalog) ──
        Route::middleware(['module:hostel', 'role:admin,institution_staff'])->group(function () {
            Route::get('/hostel', [\App\Http\Controllers\Hostel\HostelController::class, 'index']);
            Route::post('/hostel', [\App\Http\Controllers\Hostel\HostelController::class, 'store']);
            Route::put('/hostel/{id}', [\App\Http\Controllers\Hostel\HostelController::class, 'update'])->whereNumber('id');
            Route::delete('/hostel/{id}', [\App\Http\Controllers\Hostel\HostelController::class, 'destroy'])->whereNumber('id');
            Route::get('/hostel/reports/occupancy', [\App\Http\Controllers\Hostel\HostelController::class, 'occupancy']);
            Route::get('/hostel/available-rooms', [\App\Http\Controllers\Hostel\HostelRoomController::class, 'available']);
            Route::get('/hostel/{id}/rooms', [\App\Http\Controllers\Hostel\HostelRoomController::class, 'index'])->whereNumber('id');
            Route::post('/hostel/{id}/rooms', [\App\Http\Controllers\Hostel\HostelRoomController::class, 'store'])->whereNumber('id');
            Route::put('/hostel/{id}/rooms/{roomId}', [\App\Http\Controllers\Hostel\HostelRoomController::class, 'update'])->whereNumber('id');
            Route::delete('/hostel/{id}/rooms/{roomId}', [\App\Http\Controllers\Hostel\HostelRoomController::class, 'destroy'])->whereNumber('id');
            Route::get('/hostel/allocations', [\App\Http\Controllers\Hostel\HostelAllocationController::class, 'index']);
            Route::post('/hostel/allocate', [\App\Http\Controllers\Hostel\HostelAllocationController::class, 'allocate']);
            Route::patch('/hostel/allocations/{id}/checkout', [\App\Http\Controllers\Hostel\HostelAllocationController::class, 'checkout'])->whereNumber('id');
            // D233 HST.3: mess
            Route::get('/hostel/{id}/mess', [\App\Http\Controllers\Hostel\HostelMessController::class, 'show'])->whereNumber('id');
            Route::put('/hostel/{id}/mess', [\App\Http\Controllers\Hostel\HostelMessController::class, 'update'])->whereNumber('id');
            Route::get('/hostel/{id}/meals', [\App\Http\Controllers\Hostel\HostelMessController::class, 'meals'])->whereNumber('id');
            Route::put('/hostel/{id}/meals', [\App\Http\Controllers\Hostel\HostelMessController::class, 'markMeals'])->whereNumber('id');
            Route::get('/hostel/{id}/bazar', [\App\Http\Controllers\Hostel\HostelMessController::class, 'bazar'])->whereNumber('id');
            Route::post('/hostel/{id}/bazar', [\App\Http\Controllers\Hostel\HostelMessController::class, 'addBazar'])->whereNumber('id');
            Route::post('/hostel/bazar/{id}/reverse', [\App\Http\Controllers\Hostel\HostelMessController::class, 'reverseBazar'])->whereNumber('id');
            Route::post('/hostel/{id}/mess/close', [\App\Http\Controllers\Hostel\HostelMessController::class, 'close'])->whereNumber('id');
            Route::get('/hostel/{id}/mess/bills', [\App\Http\Controllers\Hostel\HostelMessController::class, 'bills'])->whereNumber('id');
            Route::post('/hostel/mess-bills/{id}/adjust', [\App\Http\Controllers\Hostel\HostelMessController::class, 'adjust'])->whereNumber('id');
            Route::put('/hostel/allocations/{id}/mess', [\App\Http\Controllers\Hostel\HostelMessController::class, 'setMember'])->whereNumber('id');
            // D233 HST.4: visitors, night attendance
            Route::get('/hostel/{id}/visitors', [\App\Http\Controllers\Hostel\HostelVisitorController::class, 'index'])->whereNumber('id');
            Route::post('/hostel/{id}/visitors', [\App\Http\Controllers\Hostel\HostelVisitorController::class, 'store'])->whereNumber('id');
            Route::put('/hostel/visitors/{id}', [\App\Http\Controllers\Hostel\HostelVisitorController::class, 'update'])->whereNumber('id');
            Route::get('/hostel/{id}/attendance', [\App\Http\Controllers\Hostel\HostelAttendanceController::class, 'index'])->whereNumber('id');
            Route::put('/hostel/{id}/attendance', [\App\Http\Controllers\Hostel\HostelAttendanceController::class, 'store'])->whereNumber('id');
        });
        Route::middleware(['module:hostel', 'role:parent'])->get('/parent/children/{id}/hostel', [\App\Http\Controllers\Hostel\HostelController::class, 'child'])->whereNumber('id');
        Route::middleware(['module:hostel', 'role:parent'])->get('/parent/children/{id}/hostel/mess', [\App\Http\Controllers\Hostel\HostelMessController::class, 'child'])->whereNumber('id');   // D233 HST.3
        Route::middleware(['module:hostel', 'role:parent'])->get('/parent/children/{id}/hostel/attendance', [\App\Http\Controllers\Hostel\HostelAttendanceController::class, 'child'])->whereNumber('id');   // D233 HST.4
        Route::middleware(['module:hostel', 'role:parent'])->get('/parent/children/{id}/hostel/visitors', [\App\Http\Controllers\Hostel\HostelVisitorController::class, 'child'])->whereNumber('id');

        // ── D231 OCL.1: online classes (docs/modules/online-class.md); staff with exact duty keys (StaffIdentityBoundary, DepartmentRouteCatalog) ──
        Route::middleware(['module:online_class', 'role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/online-classes',                     [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'index']);
            Route::get('/online-classes/options',             [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'options']);   // D231 OCL.2: the form's lists
            Route::post('/online-classes',                    [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'store']);
            Route::put('/online-classes/{id}',                [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'update'])->whereNumber('id');
            Route::delete('/online-classes/{id}',             [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'destroy'])->whereNumber('id');
            Route::patch('/online-classes/{id}/complete',     [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'complete'])->whereNumber('id');
        });
        Route::middleware(['module:online_class', 'role:parent'])->get('/parent/children/{id}/online-classes', [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'child'])->whereNumber('id');

        // ── D229 TRN.1: transport (docs/modules/transport.md); staff work with exact duty keys (StaffIdentityBoundary, DepartmentRouteCatalog) ──
        Route::middleware(['module:transport', 'role:admin,institution_staff'])->group(function () {
            Route::get('/transport/vehicles',                 [\App\Http\Controllers\Transport\TransportVehicleController::class, 'index']);
            Route::post('/transport/vehicles',                [\App\Http\Controllers\Transport\TransportVehicleController::class, 'store']);
            Route::put('/transport/vehicles/{id}',            [\App\Http\Controllers\Transport\TransportVehicleController::class, 'update'])->whereNumber('id');
            Route::delete('/transport/vehicles/{id}',         [\App\Http\Controllers\Transport\TransportVehicleController::class, 'destroy'])->whereNumber('id');
            Route::get('/transport/routes',                   [\App\Http\Controllers\Transport\TransportRouteController::class, 'index']);
            Route::post('/transport/routes',                  [\App\Http\Controllers\Transport\TransportRouteController::class, 'store']);
            Route::put('/transport/routes/{id}',              [\App\Http\Controllers\Transport\TransportRouteController::class, 'update'])->whereNumber('id');
            Route::delete('/transport/routes/{id}',           [\App\Http\Controllers\Transport\TransportRouteController::class, 'destroy'])->whereNumber('id');
            Route::post('/transport/routes/{id}/stops',       [\App\Http\Controllers\Transport\TransportRouteController::class, 'addStop'])->whereNumber('id');
            Route::get('/transport/routes/{id}/students',     [\App\Http\Controllers\Transport\TransportRouteController::class, 'students'])->whereNumber('id');
            Route::put('/transport/stops/{id}',               [\App\Http\Controllers\Transport\TransportRouteController::class, 'updateStop'])->whereNumber('id');
            Route::delete('/transport/stops/{id}',            [\App\Http\Controllers\Transport\TransportRouteController::class, 'destroyStop'])->whereNumber('id');
            Route::post('/transport/assign',                  [\App\Http\Controllers\Transport\TransportAssignmentController::class, 'assign']);
            Route::post('/transport/students/{id}/unassign',  [\App\Http\Controllers\Transport\TransportAssignmentController::class, 'unassign'])->whereNumber('id');
        });
        Route::middleware(['module:transport', 'role:parent'])->get('/parent/children/{id}/transport', [\App\Http\Controllers\Transport\TransportAssignmentController::class, 'child'])->whereNumber('id');

        // ── D227 LIB.1: library (docs/modules/library.md); staff work with exact duty keys (StaffIdentityBoundary, DepartmentRouteCatalog) ──
        Route::middleware(['module:library', 'role:admin,institution_staff'])->group(function () {
            Route::get('/library/books',                      [\App\Http\Controllers\Library\LibraryBookController::class, 'index']);
            Route::post('/library/books',                     [\App\Http\Controllers\Library\LibraryBookController::class, 'store']);
            Route::put('/library/books/{id}',                 [\App\Http\Controllers\Library\LibraryBookController::class, 'update'])->whereNumber('id');
            Route::delete('/library/books/{id}',              [\App\Http\Controllers\Library\LibraryBookController::class, 'destroy'])->whereNumber('id');
            Route::post('/library/issue',                     [\App\Http\Controllers\Library\LibraryIssueController::class, 'issue']);
            Route::post('/library/return/{issueId}',          [\App\Http\Controllers\Library\LibraryIssueController::class, 'return']);   // the id is checked in the controller (a route pattern would answer 404 before the role check)
            Route::get('/library/issued',                     [\App\Http\Controllers\Library\LibraryIssueController::class, 'issued']);
            Route::get('/library/history/{studentId}',        [\App\Http\Controllers\Library\LibraryIssueController::class, 'history']);
        });
        Route::middleware(['module:library', 'role:admin'])->group(function () {
            Route::get('/library/settings',                   [\App\Http\Controllers\Library\LibraryIssueController::class, 'settings']);
            Route::put('/library/settings',                   [\App\Http\Controllers\Library\LibraryIssueController::class, 'updateSettings']);
            Route::post('/library/issues/{id}/waive',         [\App\Http\Controllers\Library\LibraryIssueController::class, 'waive'])->whereNumber('id');
        });
        Route::middleware(['module:library', 'role:admin,accountant,institution_staff'])->get('/library/overdue', [\App\Http\Controllers\Library\LibraryIssueController::class, 'overdue']);   // LIB.2: the accountant collects the fines listed here (D227 (4))
        Route::middleware(['module:library', 'role:admin,accountant'])->post('/library/issues/{id}/collect-fine', [\App\Http\Controllers\Library\LibraryIssueController::class, 'collectFine'])->whereNumber('id');
        Route::middleware(['module:library', 'role:parent'])->get('/parent/children/{id}/library', [\App\Http\Controllers\Library\LibraryIssueController::class, 'child'])->whereNumber('id');

        // ── D224 SYL.2: the parent's view of a child's syllabus (only when turned on) ──
        Route::get('/parent/children/{id}/syllabus',      [\App\Http\Controllers\Syllabus\SyllabusReportController::class, 'child'])->whereNumber('id')->middleware(['role:parent', 'module:syllabus']);   // D224 SYL.2

        // ── D248 ANL.1: analytics, monthly and yearly ──
        Route::middleware('module:analytics')->group(function () {
            Route::get('/analytics/institution',              [\App\Http\Controllers\Analytics\AnalyticsController::class, 'institution'])->middleware('role:admin,accountant');
            Route::get('/analytics/institution.pdf',          [\App\Http\Controllers\Analytics\AnalyticsController::class, 'institutionPdf'])->middleware('role:admin,accountant');   // D248 ANL.3
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/analytics/batches/{id}',         [\App\Http\Controllers\Analytics\AnalyticsController::class, 'batch'])->whereNumber('id');
                Route::get('/analytics/students/{id}',        [\App\Http\Controllers\Analytics\AnalyticsController::class, 'student'])->whereNumber('id');
                Route::get('/analytics/batches/{id}/report.pdf',  [\App\Http\Controllers\Analytics\AnalyticsController::class, 'batchPdf'])->whereNumber('id');   // D248 ANL.3
                Route::get('/analytics/students/{id}/report.pdf', [\App\Http\Controllers\Analytics\AnalyticsController::class, 'studentPdf'])->whereNumber('id');
            });
            Route::get('/parent/children/{id}/analytics',     [\App\Http\Controllers\Analytics\AnalyticsController::class, 'child'])->whereNumber('id')->middleware('role:parent');
            Route::get('/student/analytics',                  [\App\Http\Controllers\Analytics\AnalyticsController::class, 'mine'])->middleware('role:student');
            Route::get('/parent/children/{id}/analytics.pdf', [\App\Http\Controllers\Analytics\AnalyticsController::class, 'childPdf'])->whereNumber('id')->middleware('role:parent');   // D248 ANL.3
            Route::get('/student/analytics.pdf',              [\App\Http\Controllers\Analytics\AnalyticsController::class, 'minePdf'])->middleware('role:student');
        });

        // ── D214 MAD.1: hifz ──
        Route::middleware('module:hifz')->group(function () {
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/hifz/records',                   [\App\Http\Controllers\Hifz\HifzController::class, 'index']);
                Route::post('/hifz/records',                  [\App\Http\Controllers\Hifz\HifzController::class, 'store'])->middleware('throttle:120,1');
                Route::put('/hifz/records/{id}',              [\App\Http\Controllers\Hifz\HifzController::class, 'update'])->whereNumber('id');
                Route::delete('/hifz/records/{id}',           [\App\Http\Controllers\Hifz\HifzController::class, 'destroy'])->whereNumber('id');
                Route::get('/hifz/students/{id}/progress',    [\App\Http\Controllers\Hifz\HifzController::class, 'progress'])->whereNumber('id');
                Route::get('/hifz/batches/{id}/overview',     [\App\Http\Controllers\Hifz\HifzController::class, 'overview'])->whereNumber('id');
                Route::get('/hifz/reports/monthly.pdf',       [\App\Http\Controllers\Hifz\HifzController::class, 'monthly']);
            });
            Route::get('/parent/children/{id}/hifz',          [\App\Http\Controllers\Hifz\HifzController::class, 'child'])->whereNumber('id')->middleware('role:parent');
        });
        Route::middleware('role:admin')->group(function () {   // the switch itself is not behind module:hifz
            Route::get('/admin/settings/hifz',                [\App\Http\Controllers\Hifz\HifzController::class, 'settings']);
            Route::put('/admin/settings/hifz',                [\App\Http\Controllers\Hifz\HifzController::class, 'updateSettings']);
        });

        // ── D213 CAL.3: exam seat plan (admin) ──
        Route::middleware(['module:exams', 'module:academic_calendar', 'role:admin'])->group(function () {
            Route::post('/exams/{id}/seat-plan/generate',   [\App\Http\Controllers\Calendar\ExamSeatPlanController::class, 'generate'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('/exams/{id}/seat-plan',             [\App\Http\Controllers\Calendar\ExamSeatPlanController::class, 'show'])->whereNumber('id');
            Route::get('/exams/{id}/seat-plan/print',       [\App\Http\Controllers\Calendar\ExamSeatPlanController::class, 'print'])->whereNumber('id');
            Route::put('/exams/{id}/seat-plan/{studentId}', [\App\Http\Controllers\Calendar\ExamSeatPlanController::class, 'adjust'])->whereNumber(['id', 'studentId']);
        });

        // ── D213 CAL.1: academic years and holidays ──
        Route::middleware('module:academic_calendar')->group(function () {
            Route::middleware('role:admin')->group(function () {
                Route::get('/academic-years',                 [\App\Http\Controllers\Calendar\AcademicYearController::class, 'index']);
                Route::post('/academic-years',                [\App\Http\Controllers\Calendar\AcademicYearController::class, 'store']);
                Route::patch('/academic-years/{id}/set-current', [\App\Http\Controllers\Calendar\AcademicYearController::class, 'setCurrent'])->whereNumber('id');
                Route::get('/holidays',                       [\App\Http\Controllers\Calendar\HolidayController::class, 'index']);
                Route::post('/holidays',                      [\App\Http\Controllers\Calendar\HolidayController::class, 'store'])->middleware('throttle:30,1');
                Route::get('/institution-hours',              [\App\Http\Controllers\Calendar\InstitutionHoursController::class, 'show']);   // D386 HRS.2
                Route::put('/institution-hours',              [\App\Http\Controllers\Calendar\InstitutionHoursController::class, 'update'])->middleware('throttle:30,1');
                Route::get('/holidays/weekly',                [\App\Http\Controllers\Calendar\WeeklyHolidayController::class, 'show']);   // D386 HRS.1
                Route::put('/holidays/weekly',                [\App\Http\Controllers\Calendar\WeeklyHolidayController::class, 'update']);
                Route::put('/holidays/{id}',                  [\App\Http\Controllers\Calendar\HolidayController::class, 'update'])->whereNumber('id');
                Route::delete('/holidays/{id}',               [\App\Http\Controllers\Calendar\HolidayController::class, 'destroy'])->whereNumber('id');
            });
            Route::get('/holidays/calendar',                  [\App\Http\Controllers\Calendar\HolidayController::class, 'calendar'])->middleware('role:admin,teacher,student,parent');
            // D213 CAL.2: events and the month calendar
            Route::middleware('role:admin')->group(function () {
                Route::get('/events',                         [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'index']);
                Route::post('/events',                        [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'store'])->middleware('throttle:30,1');
                Route::put('/events/{id}',                    [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'update'])->whereNumber('id');
                Route::delete('/events/{id}',                 [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'destroy'])->whereNumber('id');
                Route::get('/events/{id}/registrations',      [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'registrations'])->whereNumber('id');
            });
            Route::middleware('role:admin,teacher,student,parent')->group(function () {
                Route::get('/calendar',                       [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'calendar']);
                Route::get('/events/upcoming',                [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'upcoming']);
            });
            Route::middleware('role:student')->group(function () {
                Route::post('/events/{id}/register',          [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'register'])->whereNumber('id')->middleware('throttle:30,1');
                Route::delete('/events/{id}/register',        [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'unregister'])->whereNumber('id');
                Route::get('/student/events',                 [\App\Http\Controllers\Calendar\InstitutionEventController::class, 'mine']);
            });
        });

        // ── D243 ALM.1: alumni (extended-features.md section 16); staff with exact duty keys; the directory switch is the admin's ──
        Route::middleware(['module:alumni', 'role:admin,institution_staff'])->group(function () {
            Route::get('/alumni', [\App\Http\Controllers\Alumni\AlumniController::class, 'index']);
            Route::get('/alumni/candidates', [\App\Http\Controllers\Alumni\AlumniController::class, 'candidates']);
            Route::get('/alumni/stats', [\App\Http\Controllers\Alumni\AlumniController::class, 'stats']);
            Route::post('/alumni', [\App\Http\Controllers\Alumni\AlumniController::class, 'store']);
            Route::post('/alumni/from-students', [\App\Http\Controllers\Alumni\AlumniController::class, 'fromStudents']);
            Route::get('/alumni/{id}', [\App\Http\Controllers\Alumni\AlumniController::class, 'show'])->whereNumber('id');
            Route::put('/alumni/{id}', [\App\Http\Controllers\Alumni\AlumniController::class, 'update'])->whereNumber('id');
            Route::patch('/alumni/{id}/verify', [\App\Http\Controllers\Alumni\AlumniController::class, 'verify'])->whereNumber('id');
            Route::delete('/alumni/{id}', [\App\Http\Controllers\Alumni\AlumniController::class, 'destroy'])->whereNumber('id');
        });
        Route::middleware(['module:alumni', 'role:admin'])->match(['get', 'put'], '/alumni/settings', [\App\Http\Controllers\Alumni\AlumniController::class, 'settings']);

        // ── D244 CPD.1: teacher training (advanced-features.md section 10); staff with exact duty keys; a teacher sees and adds their own ──
        Route::middleware(['module:cpd', 'role:admin,institution_staff'])->group(function () {
            Route::get('/training-programs', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'index']);
            Route::post('/training-programs', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'store']);
            Route::get('/training-programs/{id}', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'show'])->whereNumber('id');
            Route::put('/training-programs/{id}', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'update'])->whereNumber('id');
            Route::post('/training-programs/{id}/enroll', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'enroll'])->whereNumber('id');
            Route::patch('/training-programs/{id}/complete', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'complete'])->whereNumber('id');
            Route::get('/hr/cpd-report', [\App\Http\Controllers\Cpd\TrainingProgramController::class, 'report']);
            Route::get('/teachers/{id}/trainings', [\App\Http\Controllers\Cpd\TeacherTrainingController::class, 'forTeacher'])->whereNumber('id');
            Route::put('/teacher-trainings/{id}', [\App\Http\Controllers\Cpd\TeacherTrainingController::class, 'update'])->whereNumber('id');
            Route::patch('/teacher-trainings/{id}/cancel', [\App\Http\Controllers\Cpd\TeacherTrainingController::class, 'cancel'])->whereNumber('id');
        });
        Route::middleware(['module:cpd', 'role:teacher'])->group(function () {
            Route::get('/teacher/trainings', [\App\Http\Controllers\Cpd\TeacherTrainingController::class, 'mine']);
            Route::post('/teacher/trainings', [\App\Http\Controllers\Cpd\TeacherTrainingController::class, 'selfReport'])->middleware('throttle:30,1');
        });

        // ── D249 ADV.1: attendance devices (the device keeps the fingerprint, D35); the admin registers devices; card / device user-ID
        //    mapping by the admin, staff with staff.student.store (students) and a teacher (own batches' students) ──
        Route::middleware(['module:attendance_devices', 'role:admin'])->group(function () {
            Route::get('/attendance-devices', [\App\Http\Controllers\Devices\AttendanceDeviceController::class, 'index']);
            Route::post('/attendance-devices', [\App\Http\Controllers\Devices\AttendanceDeviceController::class, 'store']);
            Route::put('/attendance-devices/{id}', [\App\Http\Controllers\Devices\AttendanceDeviceController::class, 'update'])->whereNumber('id');
            Route::post('/attendance-devices/{id}/rotate-secret', [\App\Http\Controllers\Devices\AttendanceDeviceController::class, 'rotate'])->whereNumber('id');
            Route::get('/device-punches', [\App\Http\Controllers\Devices\DevicePunchReviewController::class, 'index']);   // D249 ADV.2
            Route::post('/device-punches/reprocess', [\App\Http\Controllers\Devices\DevicePunchReviewController::class, 'reprocess']);
            Route::post('/device-punches/{id}/assign', [\App\Http\Controllers\Devices\DevicePunchReviewController::class, 'assign'])->whereNumber('id');
            Route::post('/attendance-devices/{id}/disable', [\App\Http\Controllers\Devices\AttendanceDeviceController::class, 'disable'])->whereNumber('id');
        });
        Route::middleware(['module:attendance_devices', 'role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/person-credentials', [\App\Http\Controllers\Devices\PersonCredentialController::class, 'index']);
            Route::post('/person-credentials', [\App\Http\Controllers\Devices\PersonCredentialController::class, 'store']);
            Route::post('/person-credentials/import', [\App\Http\Controllers\Devices\PersonCredentialController::class, 'import'])->middleware('throttle:10,1');
        });

        // ── D250 MB.1: multi-branch - the head office admin's branches; a branch waits until the Super Admin activates it ──
        Route::middleware(['module:multi_branch', 'role:admin'])->group(function () {
            Route::get('/branches', [\App\Http\Controllers\Branches\BranchController::class, 'index']);
            Route::post('/branches', [\App\Http\Controllers\Branches\BranchController::class, 'store'])->middleware('throttle:10,1');
            Route::get('/branches/report', [\App\Http\Controllers\Branches\BranchController::class, 'report']);   // D250 MB.2
            Route::post('/branches/{id}/enter', [\App\Http\Controllers\Branches\BranchSessionController::class, 'enter'])->whereNumber('id')->middleware('throttle:10,1');
        });
        Route::middleware(['role:admin'])->group(function () {   // D250 MB.2: the head office admin's branch session (no module: the branch may not have it)
            Route::get('/branch-session', [\App\Http\Controllers\Branches\BranchSessionController::class, 'show']);
            Route::post('/branch-session/leave', [\App\Http\Controllers\Branches\BranchSessionController::class, 'leave']);
        });

        // ── D247 OQZ.1: online quiz / exam (extended-features.md section 4); the teacher own exams, staff with exact duty keys ──
        Route::middleware(['module:online_quiz', 'role:admin,teacher,institution_staff'])->group(function () {
            Route::get('/online-exams/options', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'options']);
            Route::get('/online-exams', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'index']);
            Route::post('/online-exams', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'store']);
            Route::get('/online-exams/{id}', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'show'])->whereNumber('id');
            Route::put('/online-exams/{id}', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'update'])->whereNumber('id');
            Route::delete('/online-exams/{id}', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'destroy'])->whereNumber('id');
            Route::post('/online-exams/{id}/publish', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'publish'])->whereNumber('id');
            Route::get('/online-exams/{id}/questions', [\App\Http\Controllers\OnlineQuiz\OnlineExamQuestionController::class, 'index'])->whereNumber('id');
            Route::post('/online-exams/{id}/questions', [\App\Http\Controllers\OnlineQuiz\OnlineExamQuestionController::class, 'store'])->whereNumber('id');
            Route::post('/online-exams/{id}/questions/bulk', [\App\Http\Controllers\OnlineQuiz\OnlineExamQuestionController::class, 'bulk'])->whereNumber('id');
            Route::put('/online-exam-questions/{id}', [\App\Http\Controllers\OnlineQuiz\OnlineExamQuestionController::class, 'update'])->whereNumber('id');
            Route::delete('/online-exam-questions/{id}', [\App\Http\Controllers\OnlineQuiz\OnlineExamQuestionController::class, 'destroy'])->whereNumber('id');
            Route::get('/online-exams/{id}/results', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'results'])->whereNumber('id');
            Route::get('/online-exams/{id}/leaderboard', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'leaderboard'])->whereNumber('id');
            Route::get('/exam-attempts/{id}', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'attempt'])->whereNumber('id');
            Route::patch('/exam-attempts/{id}/grade', [\App\Http\Controllers\OnlineQuiz\OnlineExamController::class, 'grade'])->whereNumber('id');
            Route::get('/exam-attempts/{id}/recordings', [\App\Http\Controllers\OnlineQuiz\OnlineExamProctorController::class, 'recordings'])->whereNumber('id');   // D247 OQZ.4: the examiner / admin, audited
            Route::patch('/exam-attempts/{id}/cancel', [\App\Http\Controllers\OnlineQuiz\OnlineExamProctorController::class, 'cancel'])->whereNumber('id');
        });
        Route::middleware(['module:online_quiz', 'role:student'])->group(function () {
            Route::get('/student/online-exams', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'mine']);
            Route::post('/online-exams/{id}/start', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'start'])->whereNumber('id');
            Route::post('/online-exams/{id}/page', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'page'])->whereNumber('id')->middleware('throttle:120,1');
            Route::post('/online-exams/{id}/answers', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'save'])->whereNumber('id')->middleware('throttle:120,1');
            Route::post('/online-exams/{id}/events', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'event'])->whereNumber('id')->middleware('throttle:120,1');
            Route::post('/online-exams/{id}/submit', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'submit'])->whereNumber('id');
            Route::get('/online-exams/{id}/my-result', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'myResult'])->whereNumber('id');
            Route::post('/online-exams/{id}/recordings', [\App\Http\Controllers\OnlineQuiz\OnlineExamProctorController::class, 'upload'])->whereNumber('id')->middleware('throttle:60,1');   // D247 OQZ.4
        });
        Route::patch('/exam-attempts/{id}/restore', [\App\Http\Controllers\OnlineQuiz\OnlineExamProctorController::class, 'restore'])->whereNumber('id')->middleware(['module:online_quiz', 'role:admin']);
        Route::get('/parent/children/{id}/online-exams', [\App\Http\Controllers\OnlineQuiz\OnlineExamAttemptController::class, 'child'])->whereNumber('id')->middleware(['module:online_quiz', 'role:parent']);

        // ── D242 EVT.1: event competitions (on top of the D213 events): attendance, results, points; staff with exact duty keys ──
        Route::middleware(['module:academic_calendar', 'module:events'])->group(function () {
            Route::middleware('role:admin,institution_staff')->group(function () {
                Route::get('/events/points', [\App\Http\Controllers\Calendar\EventResultController::class, 'points']);
                Route::get('/events/competitions', [\App\Http\Controllers\Calendar\EventResultController::class, 'index']);   // EVT.2
                Route::get('/events/{id}/competition', [\App\Http\Controllers\Calendar\EventResultController::class, 'show'])->whereNumber('id');
                Route::patch('/events/{id}/attendance', [\App\Http\Controllers\Calendar\EventResultController::class, 'attendanceAll'])->whereNumber('id');
                Route::patch('/events/{id}/attendance/{studentId}', [\App\Http\Controllers\Calendar\EventResultController::class, 'attendance'])->whereNumber('id');   // the student id is checked in the controller
                Route::post('/events/{id}/results', [\App\Http\Controllers\Calendar\EventResultController::class, 'store'])->whereNumber('id');
                Route::put('/event-results/{id}', [\App\Http\Controllers\Calendar\EventResultController::class, 'update'])->whereNumber('id');
                Route::delete('/event-results/{id}', [\App\Http\Controllers\Calendar\EventResultController::class, 'destroy'])->whereNumber('id');
            });
            Route::get('/student/awards', [\App\Http\Controllers\Calendar\EventResultController::class, 'mine'])->middleware('role:student');
            Route::get('/parent/children/{id}/awards', [\App\Http\Controllers\Calendar\EventResultController::class, 'child'])->whereNumber('id')->middleware('role:parent');
        });

        // ── D212 HW.1: homework ──
        Route::middleware('module:homework')->group(function () {
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/homework',                   [\App\Http\Controllers\Homework\HomeworkController::class, 'index']);
                Route::post('/homework',                  [\App\Http\Controllers\Homework\HomeworkController::class, 'store'])->middleware('throttle:30,1');
                Route::put('/homework/{id}',              [\App\Http\Controllers\Homework\HomeworkController::class, 'update'])->whereNumber('id');
                Route::delete('/homework/{id}',           [\App\Http\Controllers\Homework\HomeworkController::class, 'destroy'])->whereNumber('id');
            });
            Route::middleware('role:admin,teacher,student,parent')->group(function () {
                Route::get('/homework/{id}',              [\App\Http\Controllers\Homework\HomeworkController::class, 'show'])->whereNumber('id');
                Route::get('/homework/{id}/file',         [\App\Http\Controllers\Homework\HomeworkController::class, 'file'])->whereNumber('id');
            });
            Route::get('/student/homework',               [\App\Http\Controllers\Homework\HomeworkController::class, 'mine'])->middleware('role:student');
            // D212 HW.2: submissions
            Route::post('/homework/{id}/submit',          [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'submit'])->whereNumber('id')->middleware(['role:student', 'throttle:20,1']);
            Route::middleware('role:admin,teacher')->group(function () {
                Route::get('/homework/options',           [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'options']);
                Route::get('/homework/{id}/submissions',  [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'index'])->whereNumber('id');
                Route::post('/homework/{id}/paper',       [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'paper'])->whereNumber('id');
                Route::post('/homework/submissions/{id}/grade', [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'grade'])->whereNumber('id');
            });
            Route::get('/homework/submissions/{id}/file', [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'file'])->whereNumber('id')->middleware('role:admin,teacher,student,parent');
            Route::get('/student/homework/submitted',     [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'mine'])->middleware('role:student');
            Route::get('/parent/homework/submitted',      [\App\Http\Controllers\Homework\HomeworkSubmissionController::class, 'child'])->middleware('role:parent');
            Route::get('/parent/homework',                [\App\Http\Controllers\Homework\HomeworkController::class, 'child'])->middleware('role:parent');
        });

        // ── D211 INST.1: fee installments (admin, accountant) ──
        Route::middleware(['module:fees', 'module:fee_installment', 'role:admin,accountant'])->prefix('fees/installments')->group(function () {
            Route::get('/',                               [\App\Http\Controllers\Fees\FeeInstallmentController::class, 'index']);
            Route::post('/plan',                          [\App\Http\Controllers\Fees\FeeInstallmentController::class, 'store']);
            Route::get('/overdue',                        [\App\Http\Controllers\Fees\FeeInstallmentController::class, 'overdue']);   // D211 INST.2
            Route::post('/{id}/pay',                      [\App\Http\Controllers\Fees\FeeInstallmentController::class, 'pay'])->whereNumber('id')->middleware('throttle:60,1');
            Route::get('/{id}',                           [\App\Http\Controllers\Fees\FeeInstallmentController::class, 'show'])->whereNumber('id');
            Route::put('/{id}',                           [\App\Http\Controllers\Fees\FeeInstallmentController::class, 'update'])->whereNumber('id');
        });

        // ── D210 LTR.1: official letters (admin) ──
        Route::middleware(['module:notices', 'role:admin'])->group(function () {
            Route::get('/letters',                        [\App\Http\Controllers\Documents\LetterController::class, 'index']);
            Route::post('/letters',                       [\App\Http\Controllers\Documents\LetterController::class, 'store']);
            Route::get('/letters/{id}/pdf',               [\App\Http\Controllers\Documents\LetterController::class, 'pdf'])->whereNumber('id');
            Route::post('/letters/{id}/cancel',           [\App\Http\Controllers\Documents\LetterController::class, 'cancel'])->whereNumber('id');
        });

        // ── D210 CERT.1: certificates - attestation, testimonial and others (admin) ──
        Route::middleware(['module:certificates', 'role:admin'])->group(function () {
            Route::get('/certificates',                   [\App\Http\Controllers\Documents\CertificateController::class, 'index']);
            Route::post('/students/{id}/certificates',    [\App\Http\Controllers\Documents\CertificateController::class, 'store'])->whereNumber('id')->middleware('module:students');
            Route::get('/certificates/{id}/pdf',          [\App\Http\Controllers\Documents\CertificateController::class, 'pdf'])->whereNumber('id');
            Route::post('/certificates/{id}/cancel',      [\App\Http\Controllers\Documents\CertificateController::class, 'cancel'])->whereNumber('id');
        });

        // ── D210 MEMO.1: memo (smarak) numbers - the institution's codes and the register (admin) ──
        Route::middleware('role:admin')->group(function () {
            Route::get('/admin/settings/memo',            [\App\Http\Controllers\Memo\MemoSettingsController::class, 'show']);
            Route::put('/admin/settings/memo',            [\App\Http\Controllers\Memo\MemoSettingsController::class, 'update']);
            Route::get('/memo-register',                  [\App\Http\Controllers\Memo\MemoRegisterController::class, 'index']);
            Route::post('/memo-register/{id}/cancel',     [\App\Http\Controllers\Memo\MemoRegisterController::class, 'cancel'])->whereNumber('id');
        });

        // ── D209 ACY.1: admission cycles (admission-cycle.md section 5; admin) ──
        Route::middleware(['module:admission_cycle', 'role:admin'])->prefix('admission/cycles')->group(function () {
            Route::get('/',                               [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'index']);
            Route::post('/',                              [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'store']);
            Route::get('/{id}',                           [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'show'])->whereNumber('id');
            Route::put('/{id}',                           [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'update'])->whereNumber('id');
            Route::post('/{id}/open',                     [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'open'])->whereNumber('id');
            Route::post('/{id}/freeze',                   [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'freeze'])->whereNumber('id');
            Route::post('/{id}/close',                    [\App\Http\Controllers\Admission\AdmissionCycleController::class, 'close'])->whereNumber('id');
        });

        // ── D209 ACY.3: test marks, merit list, verifiable lottery (admin) ──
        Route::middleware(['module:admission_cycle', 'role:admin'])->prefix('admission/cycles/{id}')->whereNumber('id')->group(function () {
            Route::post('/test-marks',                    [\App\Http\Controllers\Admission\AdmissionListController::class, 'marks']);
            Route::post('/list/merit',                    [\App\Http\Controllers\Admission\AdmissionListController::class, 'merit']);
            Route::post('/list/lottery',                  [\App\Http\Controllers\Admission\AdmissionListController::class, 'lottery'])->middleware('throttle:10,1');
            Route::post('/draw/recommit',                 [\App\Http\Controllers\Admission\AdmissionListController::class, 'recommit']);
            Route::get('/draw',                           [\App\Http\Controllers\Admission\AdmissionListController::class, 'draw']);
        });

        // ── D209 ACY.4: after the list - confirm, decline, admit, the result SMS (admin) ──
        Route::middleware(['module:admission_cycle', 'role:admin'])->prefix('admission')->group(function () {
            Route::post('/leads/{id}/confirm',            [\App\Http\Controllers\Admission\AdmissionDecisionController::class, 'confirm'])->whereNumber('id');
            Route::post('/leads/{id}/decline',            [\App\Http\Controllers\Admission\AdmissionDecisionController::class, 'decline'])->whereNumber('id');
            Route::post('/leads/{id}/admit',              [\App\Http\Controllers\Admission\AdmissionDecisionController::class, 'admit'])->whereNumber('id')->middleware('module:students');
            Route::post('/cycles/{id}/result-sms',        [\App\Http\Controllers\Admission\AdmissionDecisionController::class, 'resultSms'])->whereNumber('id')->middleware('throttle:5,1');
        });

        // ── D209 ACY.2: the application fee (admin; the accountant collects cash and sees the list) ──
        Route::middleware('module:admission_cycle')->prefix('admission')->group(function () {
            Route::middleware('role:admin')->group(function () {
                Route::get('/fee-methods',                    [\App\Http\Controllers\Admission\LeadPaymentController::class, 'methods']);
                Route::put('/fee-methods',                    [\App\Http\Controllers\Admission\LeadPaymentController::class, 'updateMethods']);
                Route::post('/lead-payments/{id}/reverse',    [\App\Http\Controllers\Admission\LeadPaymentController::class, 'reverse'])->whereNumber('id');
            });
            Route::middleware('role:admin,accountant')->group(function () {
                Route::get('/fee-cycles',                     [\App\Http\Controllers\Admission\LeadPaymentController::class, 'cycles']);   // the accountant's read-only cycle list
                Route::get('/cycles/{id}/applications',       [\App\Http\Controllers\Admission\LeadPaymentController::class, 'applications'])->whereNumber('id');
                Route::get('/leads/{id}/payments',            [\App\Http\Controllers\Admission\LeadPaymentController::class, 'index'])->whereNumber('id');
                Route::post('/leads/{id}/payments',           [\App\Http\Controllers\Admission\LeadPaymentController::class, 'store'])->whereNumber('id')->middleware('throttle:60,1');
            });
        });

        // ── D197 AAD.3: student leave requests (academics-advanced.md section 5) ──
        Route::middleware(['module:attendance', 'module:student_leave'])->group(function () {
            Route::post('/parent/children/{id}/leave-requests', [\App\Http\Controllers\Academic\StudentLeaveController::class, 'store'])->whereNumber('id')->middleware('role:parent');
            Route::get('/parent/leave-requests',              [\App\Http\Controllers\Academic\StudentLeaveController::class, 'forParent'])->middleware('role:parent');
            Route::get('/leave-requests/students',            [\App\Http\Controllers\Academic\StudentLeaveController::class, 'index'])->middleware('role:admin,teacher');
            Route::patch('/leave-requests/students/{id}',     [\App\Http\Controllers\Academic\StudentLeaveController::class, 'decide'])->whereNumber('id')->middleware('role:admin,teacher');
        });

        // ── D197 AAD.2: weighted final results and the tabulation sheet (academics-advanced.md section 1) ──
        Route::middleware(['module:exams', 'module:result_sheets'])->group(function () {
            Route::middleware('role:admin')->group(function () {
                Route::get('/result-sheets',                  [\App\Http\Controllers\Exams\ResultSheetController::class, 'index']);
                Route::post('/result-sheets',                 [\App\Http\Controllers\Exams\ResultSheetController::class, 'store']);
                Route::get('/result-sheets/{id}',             [\App\Http\Controllers\Exams\ResultSheetController::class, 'show'])->whereNumber('id');
                Route::put('/result-sheets/{id}',             [\App\Http\Controllers\Exams\ResultSheetController::class, 'update'])->whereNumber('id');
                Route::delete('/result-sheets/{id}',          [\App\Http\Controllers\Exams\ResultSheetController::class, 'destroy'])->whereNumber('id');
                Route::post('/result-sheets/{id}/compute',    [\App\Http\Controllers\Exams\ResultSheetController::class, 'compute'])->whereNumber('id');
                Route::post('/result-sheets/{id}/publish',    [\App\Http\Controllers\Exams\ResultSheetController::class, 'publish'])->whereNumber('id');
                Route::post('/result-sheets/{id}/new-version', [\App\Http\Controllers\Exams\ResultSheetController::class, 'newVersion'])->whereNumber('id');
                Route::post('/result-sheets/{id}/copy',       [\App\Http\Controllers\Exams\ResultSheetController::class, 'copy'])->whereNumber('id');   // D343 FRR.1
                Route::get('/result-sheets/{id}/tabulation.pdf', [\App\Http\Controllers\Exams\ResultSheetController::class, 'tabulation'])->whereNumber('id');
                Route::get('/result-sheets/{id}/export.xlsx', [\App\Http\Controllers\Exams\ResultSheetController::class, 'export'])->whereNumber('id');
            });
            Route::get('/result-sheets/{id}/preview',         [\App\Http\Controllers\Exams\ResultSheetController::class, 'preview'])->whereNumber('id')->middleware('role:admin,teacher');
            Route::get('/student/final-results',              [\App\Http\Controllers\Exams\ResultSheetController::class, 'forStudent'])->middleware('role:student');
            Route::get('/parent/children/{id}/final-results', [\App\Http\Controllers\Exams\ResultSheetController::class, 'forParent'])->whereNumber('id')->middleware('role:parent');
        });

        // ── D197 AAD.1: dues hold back admit cards / results; exemptions (academics-advanced.md section 2) ──
        Route::middleware(['module:students', 'module:fees', 'role:admin,accountant'])->group(function () {
            Route::get('/students/{id}/due-block',                [\App\Http\Controllers\Fees\DueBlockController::class, 'show'])->whereNumber('id');
            Route::post('/students/{id}/due-block-exemptions',    [\App\Http\Controllers\Fees\DueBlockController::class, 'grant'])->whereNumber('id');
            Route::delete('/students/{id}/due-block-exemptions',  [\App\Http\Controllers\Fees\DueBlockController::class, 'revoke'])->whereNumber('id');
        });
        Route::middleware(['module:exams', 'module:admit_card', 'role:admin'])->get('/exams/{id}/admit-cards/blocked', [\App\Http\Controllers\Fees\DueBlockController::class, 'blockedForExam'])->whereNumber('id');

        // ── D193 ADM.1: admit cards (exams' schedule) and student ID cards, PDF only ──
        Route::middleware(['module:exams', 'module:admit_card', 'role:admin'])->get('/exams/{id}/admit-cards/bulk', [\App\Http\Controllers\Cards\AdmitCardController::class, 'bulk'])->whereNumber('id');
        Route::middleware(['module:exams', 'module:admit_card', 'role:student'])->get('/student/exams/{id}/admit-card', [\App\Http\Controllers\Cards\AdmitCardController::class, 'mine'])->whereNumber('id');
        Route::middleware(['module:students', 'module:id_cards', 'role:admin'])->group(function () {
            Route::get('/students/id-cards/bulk',     [\App\Http\Controllers\Cards\IdCardController::class, 'bulk']);
            Route::get('/students/{id}/card',         [\App\Http\Controllers\Cards\IdCardController::class, 'show'])->whereNumber('id');
        });

        // ── AI assistant (D164 P1): teachers and the head of the institution, own chats only ──
        Route::middleware(['module:ai_assistant', 'role:admin,teacher,student,parent,accountant,institution_staff'])->group(function () {   // D165 ST.6: students; D166 AI-Q4: parents and accountants (the help guide only); D168: staff (help only)
            Route::get('/ai/conversations',           [\App\Http\Controllers\Ai\AiConversationController::class, 'index']);
            Route::post('/ai/conversations',          [\App\Http\Controllers\Ai\AiConversationController::class, 'store']);
            Route::get('/ai/conversations/{id}',      [\App\Http\Controllers\Ai\AiConversationController::class, 'show'])->whereNumber('id');
            Route::delete('/ai/conversations/{id}',   [\App\Http\Controllers\Ai\AiConversationController::class, 'destroy'])->whereNumber('id');   // D165 ST.6: delete an own chat
            Route::post('/ai/conversations/{id}/messages', [\App\Http\Controllers\Ai\AiConversationController::class, 'ask'])->whereNumber('id');   // AI-P1.2
            Route::get('/ai/settings',                [\App\Http\Controllers\Ai\AiConversationController::class, 'settings'])->middleware('role:admin');   // AI-P1.4
            Route::put('/ai/settings',                [\App\Http\Controllers\Ai\AiConversationController::class, 'settings'])->middleware('role:admin');
            Route::post('/ai/attachments',          [\App\Http\Controllers\Ai\AiAttachmentController::class, 'store'])->middleware(['role:admin,teacher,student', 'throttle:10,1']);   // D166 (5) AI-Q5: photo → OCR text (question askers only)
            Route::put('/ai/messages/{id}/rating',    [\App\Http\Controllers\Ai\AiConversationController::class, 'rate'])->whereNumber('id');   // AI-P1.3
            // D166 AI-Q4 part 2: the head's own wording of an approved platform help article (edit -> draft, approve)
            Route::middleware('role:admin')->group(function () {
                Route::get('/ai/help-articles',               [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'index']);
                Route::post('/ai/help-articles',              [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'store']);
                Route::put('/ai/help-articles/{id}',          [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'update'])->whereNumber('id');
                Route::post('/ai/help-articles/{id}/approve', [\App\Http\Controllers\Ai\AiHelpArticleController::class, 'approve'])->whereNumber('id');
            });
        });

        // ── D195 STP.1: the student's own portal (the student comes from the login, never from the request) ──
        Route::middleware('role:student')->group(function () {
            Route::get('/student/dashboard',              [DashboardController::class, 'student']);
            Route::get('/student/library',                [\App\Http\Controllers\Library\LibraryIssueController::class, 'mine'])->middleware('module:library');   // D227 LIB.1
            Route::get('/student/transport',              [\App\Http\Controllers\Transport\TransportAssignmentController::class, 'mine'])->middleware('module:transport');   // D229 TRN.1
            Route::get('/student/online-classes',         [\App\Http\Controllers\OnlineClass\OnlineClassController::class, 'mineStudent'])->middleware('module:online_class');   // D231 OCL.1
            Route::get('/student/hostel',                 [\App\Http\Controllers\Hostel\HostelController::class, 'mine'])->middleware('module:hostel');   // D233 HST.1
            Route::get('/student/hostel/mess',            [\App\Http\Controllers\Hostel\HostelMessController::class, 'mine'])->middleware('module:hostel');   // D233 HST.3
            Route::get('/student/hostel/attendance',      [\App\Http\Controllers\Hostel\HostelAttendanceController::class, 'mine'])->middleware('module:hostel');   // D233 HST.4
            Route::get('/student/syllabus',               [\App\Http\Controllers\Syllabus\SyllabusReportController::class, 'mine'])->middleware('module:syllabus');   // D224 SYL.2
            Route::get('/student/results',                [ResultController::class, 'forStudent'])->middleware('module:exams');
            Route::get('/student/fees',                   [FeeController::class, 'forStudent'])->middleware('module:fees');
            Route::get('/student/attendance',             [AttendanceController::class, 'forStudent'])->middleware('module:attendance');
        });

        // ── Parent (Step 4.7) ──
        Route::middleware('role:parent')->group(function () {
            Route::get('/parent/children',                [DashboardController::class, 'parentChildren']);
            Route::post('/parent/children/{id}/gift-coupon', [\App\Http\Controllers\Wallet\GiftCouponRedeemController::class, 'child'])->whereNumber('id')->middleware('throttle:10,1');   // D390 GIFT.2
            Route::get('/parent/dashboard',               [DashboardController::class, 'parent']);
            Route::get('/parent/children/{id}/attendance', [AttendanceController::class, 'forParent'])->whereNumber('id')->middleware('module:attendance');
            Route::get('/parent/consents',                [ConsentController::class, 'mine'])->middleware('module:students');
            Route::put('/parent/consents/{type}',         [ConsentController::class, 'update'])->middleware('module:students');
            Route::get('/parent/children/{id}/export',    [StudentPrivacyController::class, 'export'])->whereNumber('id');   // Step 8.1: privacy-and-consent.md 5.2
        });
    });
});

// ─── D273 RM: the mobile app's API (docs/modules/mobile-app.md section 16). Only on an institution's own host - its {slug}
// subdomain or active custom domain (section 2a); none on the central host. A phone token works only here, a web token never here.
Route::prefix('mobile/v1')->middleware(['tenant', 'locale'])->group(function () {
    Route::post('/auth/login', [\App\Http\Controllers\Mobile\AuthController::class, 'login'])->middleware(['throttle:login', 'mobile.version']);
    Route::get('/bootstrap/public', [\App\Http\Controllers\Mobile\BootstrapController::class, 'public'])->middleware('throttle:mobile-public');   // D273 RM.2: before sign-in

    Route::middleware(['auth:sanctum', 'tenant.user', 'mobile.device'])->group(function () {
        Route::post('/auth/logout',              [\App\Http\Controllers\Mobile\AuthController::class, 'logout']);
        Route::get('/devices',                   [\App\Http\Controllers\Mobile\DeviceController::class, 'index']);
        Route::post('/devices/{id}/revoke',      [\App\Http\Controllers\Mobile\DeviceController::class, 'revoke'])->whereNumber('id');
        Route::put('/devices/current/push-token', [\App\Http\Controllers\Mobile\DeviceController::class, 'pushToken']);
        Route::get('/bootstrap', [\App\Http\Controllers\Mobile\BootstrapController::class, 'show'])->middleware('mobile.version');

        // D273 / D276 RM.2: first load and change feed (mobile-app.md section 4)
        Route::middleware(['password.fresh', 'subscription', 'mobile.version'])->group(function () {
            Route::get('/sync/snapshot', [\App\Http\Controllers\Mobile\SyncReadController::class, 'snapshot']);
            Route::get('/sync/changes',  [\App\Http\Controllers\Mobile\SyncReadController::class, 'changes']);
            // D279: one student's dues when the student is opened (admin / accountant; mobile-app.md section 4)
            Route::get('/students/{id}/dues', [\App\Http\Controllers\Mobile\StudentDuesController::class, 'show'])->whereNumber('id')->middleware('module:fees');
            // D278 / D280 RM.16: saving question-bank items on the phone - the catalog by own class, a one-time link, the download (mobile-app.md section 17)
            Route::get('/offline/catalog', [\App\Http\Controllers\Mobile\OfflineContentController::class, 'catalog']);
            Route::post('/offline/items/{kind}/{id}/link', [\App\Http\Controllers\Mobile\OfflineContentController::class, 'link'])->where('kind', '[a-z_]{1,30}')->whereNumber('id');
            Route::get('/offline/download/{token}', [\App\Http\Controllers\Mobile\OfflineContentController::class, 'download'])->where('token', '[A-Za-z0-9]{1,128}');
        });
    });
});
