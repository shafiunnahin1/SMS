<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Batch, FeeCategory, FeePayment, Institution, Program, Student, Subject, Teacher, User};
use App\Services\{FeeService, StudentService};
use App\Notifications\GeneralNotification;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDef;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// docs/TESTING.md "TenantIsolationTest": two tenants of each of the four types; no tenant-scoped endpoint ever returns another
// tenant's row. The framework discovers the routes itself, so every route added in later steps is checked without editing
// this file - except a route with an {id}, which must say below how to make a row of another tenant (the test fails until it does).
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const TYPES = ['school', 'college', 'coaching', 'private_batch'];

    /** @var array<string, array{institution: Institution, admin: User}> keyed by slug (the slug doubles as a marker in every row) */
    private array $tenants = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TYPES as $type) {
            foreach (['a', 'b'] as $n) {
                $slug = 'iso' . str_replace('_', '', $type) . $n;
                $inst = $this->makeInstitution($slug, $type);
                $admin = $this->makeUser($inst, 'admin');
                $admin->forceFill(['name' => "admin {$slug}"])->save();
                Tenancy::as($inst, function () use ($admin, $slug) {
                    $admin->notify(new GeneralNotification('notice', "note {$slug}", 'notice'));
                    AuditLog::record('isolation.seed', $admin, ['marker' => $slug]);
                });
                $admin->createToken("seed {$slug}");
                $this->tenants[$slug] = ['institution' => $inst, 'admin' => $admin];
                $this->seedReceipt($this->tenants[$slug]);
            }
        }
    }

    /** How to make a row of $other that a route's {id} could point at. Every tenant route with a parameter must be listed. */
    private function foreignIds(): array
    {
        return [
            'GET api/v1/staff/departments/{id}/portal' => null, // CrossTenantRouteTest uses institution_staff and a real foreign department.
            'POST api/mobile/v1/devices/{id}/revoke' => null, // D273 RM.1: needs a phone token; CrossTenantRouteTest::MOBILE_ROW_IDS names MobileDeviceTest
            'GET api/mobile/v1/students/{id}/dues' => null, // D279: needs a phone token; CrossTenantRouteTest::MOBILE_ROW_IDS names MobileStudentDuesTest
            'POST api/mobile/v1/offline/items/{kind}/{id}/link' => null, // D278 RM.16: needs a phone token; CrossTenantRouteTest::MOBILE_ROW_IDS names MobileOfflineLinkTest
            'GET api/mobile/v1/offline/download/{token}' => null, // D280 RM.16: a one-time token, not a row id (MobileOfflineLinkTest)
            'PATCH api/v1/teacher/leave/{id}/submit' => null, // D366 LCR.1: CrossTenantRouteTest
            'GET api/v1/teacher/leave/{id}/application.pdf' => null, // D393 LVF.3: CrossTenantRouteTest
            'GET api/v1/hr/leaves/{id}/application.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\LeaveApplication::factory()->create()->id),   // D393 LVF.3
            'GET api/v1/hr/leaves/{leave}/substitution-slots' => null, // D200 SUBL.5: CrossTenantRouteTest
            'GET api/v1/hr/leaves/{leave}/substitution-slots/{slot}/candidates' => null,
            'PUT api/v1/hr/leaves/{leave}/substitution-slots/{slot}/nomination' => null, // D200 SUBL.4: CrossTenantRouteTest (a foreign leave and slot)
            'DELETE api/v1/hr/leaves/{leave}/substitution-slots/{slot}/nomination' => null,
            'PUT api/v1/hr/leaves/{leave}/substitution-slots/{slot}/offer' => null,
            'DELETE api/v1/hr/leaves/{leave}/substitution-slots/{slot}/offer' => null,
            'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/accept' => null,
            'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/decline' => null,
            'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/refresh-source' => null,
            'GET api/v1/page-guides/{page}' => null, // D350 GDE.2: a page key, not a row id; CrossTenantRouteTest::NOT_ROW_IDS
            'PUT api/v1/guide-dismissals/{page}' => null,
            'DELETE api/v1/guide-dismissals/{page}' => null,
            'PUT api/v1/leads/{id}' => fn (array $other) => $this->seedLead($other),   // D202 PUB.1
            'POST api/v1/admin/domains/{id}/verify' => fn (array $other) => $this->seedDomain($other),   // D270 CDM.1
            'POST api/v1/admin/domains/{id}/primary' => fn (array $other) => $this->seedDomain($other),   // D270 CDM.1
            'DELETE api/v1/admin/domains/{id}' => fn (array $other) => $this->seedDomain($other),   // D270 CDM.1
            'GET api/v1/public/gallery/{id}' => fn (array $other) => $this->seedGalleryItem($other)->album_id,   // D364 GAL.1
            'PUT api/v1/admin/site/albums/{id}' => fn (array $other) => $this->seedGalleryItem($other)->album_id,
            'DELETE api/v1/admin/site/albums/{id}' => fn (array $other) => $this->seedGalleryItem($other)->album_id,
            'POST api/v1/admin/site/albums/{id}/items' => fn (array $other) => $this->seedGalleryItem($other)->album_id,
            'PUT api/v1/admin/site/albums/{id}/items/order' => fn (array $other) => $this->seedGalleryItem($other)->album_id,
            'PUT api/v1/admin/site/album-items/{id}' => fn (array $other) => $this->seedGalleryItem($other)->id,
            'DELETE api/v1/admin/site/album-items/{id}' => fn (array $other) => $this->seedGalleryItem($other)->id,
            'POST api/v1/admin/site/people/{id}' => fn (array $other) => $this->seedSitePerson($other),   // D286 WEB.1
            'DELETE api/v1/admin/site/people/{id}' => fn (array $other) => $this->seedSitePerson($other),
            'POST api/v1/admin/site/achievers/{id}' => fn (array $other) => $this->seedSiteAchiever($other),
            'DELETE api/v1/admin/site/achievers/{id}' => fn (array $other) => $this->seedSiteAchiever($other),
            'PATCH api/v1/admin/site/testimonials/{id}' => fn (array $other) => $this->seedSiteTestimonial($other),
            'DELETE api/v1/admin/site/testimonials/{id}' => fn (array $other) => $this->seedSiteTestimonial($other),
            'GET api/v1/admin/users/{id}/teacher-features' => fn (array $other) => $this->seedTeacherUser($other),   // D205 PERM.1
            'PUT api/v1/admin/users/{id}/teacher-features' => fn (array $other) => $this->seedTeacherUser($other),
            'PUT api/v1/admin/users/{id}/page-grants' => fn (array $other) => $this->seedTeacherUser($other),   // D312 DLG.1
            'GET api/v1/admin/users/{id}/access' => fn (array $other) => $this->seedTeacherUser($other),   // D205 PERM.3
            'POST api/v1/sms-logs/{id}/send' => fn (array $other) => $this->seedPendingSms($other),   // D208 SMSC.3
            'GET api/v1/admission/cycles/{id}' => fn (array $other) => $this->seedCycle($other),   // D209 ACY.1
            'GET api/v1/admission/cycles/{id}/applications' => fn (array $other) => $this->seedCycle($other),   // D209 ACY.2
            'POST api/v1/admission/cycles/{id}/test-marks' => fn (array $other) => $this->seedCycle($other),   // D209 ACY.3
            'POST api/v1/admission/leads/{id}/confirm' => fn (array $other) => $this->seedLead($other),   // D209 ACY.4
            // D383 WIFI.6
            'POST api/v1/presence/requests/{id}/cancel' => $request = fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffAttendanceRequest::create(['user_id' => $other['admin']->id, 'teacher_id' => \App\Models\Teacher::firstOrCreate(['user_id' => $other['admin']->id], ['employee_id' => 'WIFI6'])->id, 'date' => '2026-11-18', 'check_in' => '09:00', 'status' => 'pending'])->id),
            // D400 PRL.4
            'POST api/v1/teacher-attendance/late/teacher/{id}' => $lateTeacher = fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\TeacherAttendance::firstOrCreate(['teacher_id' => \App\Models\Teacher::firstOrCreate(['user_id' => $other['admin']->id], ['employee_id' => 'WIFI6'])->id, 'date' => '2026-11-18'], ['status' => 'late'])->id),
            'DELETE api/v1/teacher-attendance/late/teacher/{id}' => $lateTeacher,
            'POST api/v1/teacher-attendance/late/staff/{id}' => $lateStaff = fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffAttendance::factory()->create(['status' => 'late'])->id),
            'DELETE api/v1/teacher-attendance/late/staff/{id}' => $lateStaff,
            'POST api/v1/teacher-attendance/requests/teacher/{id}/decision' => $request, 'POST api/v1/teacher-attendance/requests/staff/{id}/decision' => $request,
            // D383 WIFI.1
            'POST api/v1/presence/networks/{id}/revoke' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PresenceNetwork::create(['bssid' => 'aa:bb:cc:00:00:01', 'registered_by' => $other['admin']->id, 'registered_at' => now()])->id),
            'POST api/v1/presence/phones/{id}/decision' => fn (array $other) => Tenancy::as($other['institution'], fn () => tap(\App\Models\MobileDevice::create(['user_id' => $other['admin']->id, 'device_uuid' => (string) \Illuminate\Support\Str::uuid(), 'platform' => 'android', 'app_version' => '1.2.0']), fn ($d) => $d->forceFill(['attendance_status' => 'pending'])->save())->id),
            'POST api/v1/presence/gaps/{id}/decision' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PresenceGap::create(['user_id' => $other['admin']->id, 'date' => '2026-11-18', 'out_at' => now(), 'status' => 'auto_counted'])->id),
            'POST api/v1/students/{id}/password' => fn (array $other) => $this->seedStudent($other),   // D381 STPW.1
            'POST api/v1/students/{id}/password/show' => fn (array $other) => $this->seedStudent($other),
            'POST api/v1/students/{id}/tc' => fn (array $other) => $this->seedStudent($other),   // D210 PTC.1
            'POST api/v1/students/{id}/certificates' => fn (array $other) => $this->seedStudent($other),   // D210 CERT.1
            'GET api/v1/letters/{id}/pdf' => fn (array $other) => $this->seedLetter($other),   // D210 LTR.1
            'PATCH api/v1/academic-years/{id}/set-current' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AcademicYear::create(['name' => 'Y-' . uniqid(), 'start_date' => '2026-01-01', 'end_date' => '2026-12-31'])->id),   // D213 CAL.1
            'PUT api/v1/holidays/{id}' => fn (array $other) => $this->seedHoliday($other),
            'PUT api/v1/events/{id}' => fn (array $other) => $this->seedEvent($other),   // D213 CAL.2
            'DELETE api/v1/events/{id}' => fn (array $other) => $this->seedEvent($other),
            'GET api/v1/events/{id}/registrations' => fn (array $other) => $this->seedEvent($other),
            'POST api/v1/events/{id}/register' => null,   // student only: CrossTenantRouteTest::NOT_ROW_IDS, EventTest
            'DELETE api/v1/events/{id}/register' => null,
            'DELETE api/v1/holidays/{id}' => fn (array $other) => $this->seedHoliday($other),
            'GET api/v1/homework/{id}' => fn (array $other) => $this->seedHomework($other),   // D212 HW.1
            'GET api/v1/homework/{id}/submissions' => fn (array $other) => $this->seedHomework($other),   // D212 HW.2
            'POST api/v1/homework/{id}/paper' => fn (array $other) => $this->seedHomework($other),
            'POST api/v1/homework/{id}/submit' => null,   // student only: CrossTenantRouteTest::NOT_ROW_IDS, HomeworkSubmissionTest (another institution's homework 404)
            'POST api/v1/homework/submissions/{id}/grade' => fn (array $other) => $this->seedSubmission($other),
            'GET api/v1/homework/submissions/{id}/file' => fn (array $other) => $this->seedSubmission($other),
            'PUT api/v1/homework/{id}' => fn (array $other) => $this->seedHomework($other),
            'DELETE api/v1/homework/{id}' => fn (array $other) => $this->seedHomework($other),
            'GET api/v1/homework/{id}/file' => fn (array $other) => $this->seedHomework($other),
            'POST api/v1/fees/installments/{id}/pay' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeInstallment::where('plan_id', $this->seedInstallmentPlan($other))->value('id')),   // D211 INST.2
            'GET api/v1/fees/installments/{id}' => fn (array $other) => $this->seedInstallmentPlan($other),   // D211 INST.1
            'PUT api/v1/fees/installments/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeInstallment::where('plan_id', $this->seedInstallmentPlan($other))->value('id')),
            'POST api/v1/letters/{id}/cancel' => fn (array $other) => $this->seedLetter($other),
            'GET api/v1/public/fee-receipts/{code}' => null,   // D324 FEE.4: not a row id - CrossTenantRouteTest::NOT_ROW_IDS, ReceiptLinkTest
            // D379 LGL.1: {doc} is the word privacy or terms, not a row; LegalTextTest: another institution's text is never read or changed
            'GET api/v1/public/legal/{doc}' => null,
            'PUT api/v1/admin/settings/legal/{doc}' => null,
            'POST api/v1/admin/settings/legal/{doc}/publish' => null,
            'GET api/v1/public/verify/{code}' => null,   // D210 CERT.1: not a row id - CrossTenantRouteTest::NOT_ROW_IDS, CertificateTest
            'GET api/v1/certificates/{id}/pdf' => fn (array $other) => $this->seedCertificate($other),
            'POST api/v1/certificates/{id}/cancel' => fn (array $other) => $this->seedCertificate($other),
            'GET api/v1/tc/{id}/pdf' => fn (array $other) => $this->seedTc($other),
            'POST api/v1/tc/{id}/cancel' => fn (array $other) => $this->seedTc($other),
            'POST api/v1/memo-register/{id}/cancel' => fn (array $other) => Tenancy::as($other['institution'], fn () => app(\App\Services\Memo\MemoService::class)->issue('letter', 'X', null, $other['admin']->id)->id),   // D210 MEMO.1
            'POST api/v1/admission/leads/{id}/decline' => fn (array $other) => $this->seedLead($other),
            'POST api/v1/admission/leads/{id}/admit' => fn (array $other) => $this->seedLead($other),
            'POST api/v1/admission/cycles/{id}/result-sms' => fn (array $other) => $this->seedCycle($other),
            'GET api/v1/public/admission/cycle/{id}/transparency' => fn (array $other) => $this->seedCycle($other, 'open'),   // an OPEN foreign cycle: the 404 is the tenant boundary
            'POST api/v1/admission/cycles/{id}/list/merit' => fn (array $other) => $this->seedCycle($other),
            'POST api/v1/admission/cycles/{id}/list/lottery' => fn (array $other) => $this->seedCycle($other),
            'POST api/v1/admission/cycles/{id}/draw/recommit' => fn (array $other) => $this->seedCycle($other),
            'GET api/v1/admission/cycles/{id}/draw' => fn (array $other) => $this->seedCycle($other),
            'GET api/v1/admission/leads/{id}/payments' => fn (array $other) => $this->seedLead($other),
            'POST api/v1/admission/leads/{id}/payments' => fn (array $other) => $this->seedLead($other),
            'POST api/v1/admission/lead-payments/{id}/reverse' => fn (array $other) => $this->seedLeadPayment($other),
            'PUT api/v1/admission/cycles/{id}' => fn (array $other) => $this->seedCycle($other),
            'POST api/v1/admission/cycles/{id}/open' => fn (array $other) => $this->seedCycle($other),
            'POST api/v1/admission/cycles/{id}/freeze' => fn (array $other) => $this->seedCycle($other),
            'POST api/v1/admission/cycles/{id}/close' => fn (array $other) => $this->seedCycle($other),
            'POST api/v1/sms-logs/{id}/discard' => fn (array $other) => $this->seedPendingSms($other),
            'DELETE api/v1/leads/{id}' => fn (array $other) => $this->seedLead($other),
            'POST api/v1/leads/{id}/convert' => fn (array $other) => $this->seedLead($other),
            'PUT api/v1/routine-blocks/{id}' => fn (array $other) => $this->seedRoutineBlock($other),   // D197 AAD.5
            'DELETE api/v1/routine-blocks/{id}' => fn (array $other) => $this->seedRoutineBlock($other),
            'POST api/v1/parent/children/{id}/leave-requests' => null, // D197 AAD.3: CrossTenantRouteTest (parent, foreign child)
            'PATCH api/v1/leave-requests/students/{id}' => fn (array $other) => $this->seedLeave($other),   // D197 AAD.3
            'GET api/v1/parent/children/{id}/final-results' => null, // D197 AAD.2: CrossTenantRouteTest (parent, foreign child)
            'POST api/v1/admin/departments/{department}/members' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DepartmentMembership::factory()->create()),
            'PATCH api/v1/admin/department-memberships/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DepartmentMembership::factory()->create()->id),
            'PUT api/v1/admin/department-memberships/{id}/duties' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DepartmentMembership::factory()->create()->id),
            'GET api/v1/admin/departments/{department}/duties' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DepartmentDuty::factory()->create()),
            'POST api/v1/admin/departments/{department}/duties' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DepartmentDuty::factory()->create()),
            'PUT api/v1/admin/departments/{department}/duties/{duty}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DepartmentDuty::factory()->create()),
            'PUT api/v1/admin/departments/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\InstitutionDepartment::factory()->create()->id),
            'POST api/v1/admin/departments/{id}/archive' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\InstitutionDepartment::factory()->create()->id),
            // D90 new account identities; existing foreign-id cases remain intact.
            'PUT api/v1/admin/staff/{id}' => fn (array $other) => User::firstOrCreate(['institution_id' => $other['institution']->id, 'role' => 'institution_staff'], ['name' => 'Foreign staff fixture', 'password' => 'Fixture@1234', 'is_active' => false])->id,
            'POST api/v1/admin/staff/{id}/activation' => fn (array $other) => User::firstOrCreate(['institution_id' => $other['institution']->id, 'role' => 'institution_staff'], ['name' => 'Foreign staff fixture', 'password' => 'Fixture@1234', 'is_active' => false])->id,
            'PUT api/v1/hr/salary-components/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryComponent::factory()->create()->id),
            'DELETE api/v1/hr/salary-components/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryComponent::factory()->create()->id),
            'GET api/v1/hr/people/{type}/{id}/salary' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'GET api/v1/hr/people/{type}/{id}/pay-accounts' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'PUT api/v1/hr/people/{type}/{id}/pay-accounts' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'GET api/v1/hr/revisions/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryRevision::factory()->create()->id),
            'POST api/v1/hr/revisions/{id}/approve' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryRevision::factory()->create()->id),
            'POST api/v1/hr/revisions/{id}/reject' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryRevision::factory()->create()->id),
            'POST api/v1/hr/revisions/{id}/cancel' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryRevision::factory()->create()->id),
            'GET api/v1/hr/revisions/{id}/letter.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryRevision::factory()->create()->id),
            'GET api/v1/hr/bonus-schemes/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\BonusScheme::factory()->create()->id),
            'PUT api/v1/hr/bonus-schemes/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\BonusScheme::factory()->create()->id),
            'DELETE api/v1/hr/bonus-schemes/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\BonusScheme::factory()->create()->id),
            'POST api/v1/hr/bonus-schemes/{id}/preview' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\BonusScheme::factory()->create()->id),
            'POST api/v1/hr/bonus-schemes/{id}/apply' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\BonusScheme::factory()->create()->id),
            'POST api/v1/hr/bonus-schemes/{id}/cancel' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\BonusScheme::factory()->create()->id),
            'POST api/v1/hr/adjustments/{id}/approve' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryAdjustment::factory()->create()->id),
            'POST api/v1/hr/adjustments/{id}/cancel' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryAdjustment::factory()->create()->id),
            'POST api/v1/hr/final-settlement/{type}/{id}/start' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'GET api/v1/hr/pf/{type}/{id}/statement.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'GET api/v1/hr/payroll-runs/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PayrollRun::factory()->create()->id),
            'POST api/v1/hr/payroll-runs/{id}/{action}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PayrollRun::factory()->create()->id),
            'GET api/v1/hr/payroll-runs/{id}/{file}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PayrollRun::factory()->create()->id),
            'PATCH api/v1/hr/payroll-items/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PayrollItem::factory()->create()->id),
            'GET api/v1/hr/payroll-items/{id}/slip.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\PayrollItem::factory()->create()->id),
            'GET api/v1/hr/reports/{name}' => null,
            'POST api/v1/question-bank/blueprints/{id}/plan' => null,       // D126: a platform blueprint id, the same for every institution
            'GET api/v1/question-bank/blueprints/{id}/candidates' => null,
            'GET api/v1/teacher/salary/slips/{id}.pdf' => null,
            'GET api/v1/hr/advances/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryAdvance::factory()->create()->id),
            'POST api/v1/hr/advances/{id}/{action}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SalaryAdvance::factory()->create()->id),
            'GET api/v1/hr/staff/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'PUT api/v1/hr/staff/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'DELETE api/v1/hr/staff/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffMember::factory()->create()->id),
            'PUT api/v1/hr/leave-types/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\LeaveType::factory()->create()->id),
            'PATCH api/v1/hr/leaves/{id}/{action}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\LeaveApplication::factory()->create()->id),
            'GET api/v1/fee-refunds/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeRefund::factory()->create()->id),
            // Literal {action} checks routing here; RefundCapTest exercises all three actual actions with foreign root IDs.
            'POST api/v1/fee-refunds/{id}/{action}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeRefund::factory()->create()->id),
            // D193 NTC.1
            'GET api/v1/notices/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Notice::create(['title' => 'T', 'content' => 'C', 'target' => 'all'])->id),
            'PUT api/v1/notices/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Notice::create(['title' => 'T', 'content' => 'C', 'target' => 'all'])->id),
            'DELETE api/v1/notices/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Notice::create(['title' => 'T', 'content' => 'C', 'target' => 'all'])->id),
            'POST api/v1/notices/{id}/ack' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Notice::create(['title' => 'T', 'content' => 'C', 'target' => 'all'])->id),
            'GET api/v1/notices/{id}/receipts' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Notice::create(['title' => 'T', 'content' => 'C', 'target' => 'all'])->id),
            'GET api/v1/exams/{id}/admit-cards/bulk' => fn (array $other) => $this->seedExam($other),   // D193 ADM.1
            'POST api/v1/exams/{id}/seat-plan/generate' => fn (array $other) => $this->seedExam($other),   // D213 CAL.3
            'GET api/v1/wallet/recharge-requests/{id}/receipt' => fn (array $other) => $this->seedRechargeRequest($other),   // D218 WAL.1
            'GET api/v1/admin/payments/{id}' => fn (array $other) => $this->seedOnlinePayment($other),   // D217 OPAY.3
            'PUT api/v1/admin/settings/payments/gateways/{gateway}' => null,   // {gateway} is a registry key - CrossTenantRouteTest::NOT_ROW_IDS, PaymentAdminTest
            'POST api/v1/admin/settings/payments/gateways/{gateway}/test' => null,
            'DELETE api/v1/admin/settings/payments/gateways/{gateway}' => null,
            'GET api/v1/wallet/channels/{method}/qr' => null,   // D264 WQR.3: {method} is a payment-method key, the platform's QR - CrossTenantRouteTest::NOT_ROW_IDS, WalletPaymentChannelsTest
            'POST api/v1/fees/payment/{gateway}/create' => null,   // D217 OPAY.2: not row ids - CrossTenantRouteTest::NOT_ROW_IDS, ParentPaymentApiTest
            'GET api/v1/parent/online-payments/{ref}' => null,
            'GET api/v1/risk/students/{id}' => fn (array $other) => $this->seedStudent($other),   // D216 RISK.2
            'POST api/v1/risk/flags/{id}/acknowledge' => fn (array $other) => $this->seedRiskFlag($other),
            'POST api/v1/risk/flags/{id}/resolve' => fn (array $other) => $this->seedRiskFlag($other),
            'GET api/v1/analytics/batches/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Batch::create(['program_id' => \App\Models\Program::create(['name' => 'P'])->id, 'name' => 'AN'])->id),   // D248 ANL.1
            'GET api/v1/analytics/students/{id}' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/parent/children/{id}/analytics' => null,   // parent only: CrossTenantRouteTest plans it
            'GET api/v1/analytics/batches/{id}/report.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Batch::create(['program_id' => \App\Models\Program::create(['name' => 'P'])->id, 'name' => 'AR'])->id),   // D248 ANL.3
            'GET api/v1/analytics/students/{id}/report.pdf' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/parent/children/{id}/analytics.pdf' => null,   // parent only: CrossTenantRouteTest plans it
            'POST api/v1/device-punches/{id}/assign' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DevicePunch::create(['device_id' => \App\Models\AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_' . \Illuminate\Support\Str::random(12), 'secret' => 'x'])->id, 'credential_value' => 'U1', 'punched_at' => '2026-11-14 02:00:00', 'status' => 'unmatched']))->id,   // D249 ADV.2
            'POST api/v1/branches/{id}/enter' => fn (array $other) => $other['institution']->id,   // D250 MB.2: never another head office's institution
            'PUT api/v1/attendance-devices/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_' . \Illuminate\Support\Str::random(12), 'secret' => 'x']))->id,   // D249 ADV.1
            'POST api/v1/attendance-devices/{id}/rotate-secret' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_' . \Illuminate\Support\Str::random(12), 'secret' => 'x']))->id,
            'POST api/v1/attendance-devices/{id}/disable' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_' . \Illuminate\Support\Str::random(12), 'secret' => 'x']))->id,
            'PUT api/v1/hifz/records/{id}' => fn (array $other) => $this->seedHifz($other),   // D214 MAD.1
            'DELETE api/v1/hifz/records/{id}' => fn (array $other) => $this->seedHifz($other),
            'GET api/v1/hifz/students/{id}/progress' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/hifz/batches/{id}/overview' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Batch::create(['program_id' => \App\Models\Program::create(['name' => 'P'])->id, 'name' => 'HZ'])->id),
            'POST api/v1/parent/children/{id}/gift-coupon' => null,   // D390 GIFT.2, parent only: CrossTenantRouteTest plans it
            'GET api/v1/parent/children/{id}/hifz' => null,   // parent only: CrossTenantRouteTest plans it
            'GET api/v1/exams/{id}/seat-plan' => fn (array $other) => $this->seedExam($other),
            'GET api/v1/exams/{id}/seat-plan/print' => fn (array $other) => $this->seedExam($other),
            'PUT api/v1/exams/{id}/seat-plan/{studentId}' => null,   // two ids - CrossTenantRouteTest plans it
            'GET api/v1/students/{id}/card' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/students/{id}/due-block' => fn (array $other) => $this->seedStudent($other),   // D197 AAD.1
            'POST api/v1/students/{id}/due-block-exemptions' => fn (array $other) => $this->seedStudent($other),
            'DELETE api/v1/students/{id}/due-block-exemptions' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/exams/{id}/admit-cards/blocked' => fn (array $other) => $this->seedExam($other),
            'GET api/v1/result-sheets/{id}' => fn (array $other) => $this->seedResultSheet($other),   // D197 AAD.2
            'PUT api/v1/result-sheets/{id}' => fn (array $other) => $this->seedResultSheet($other),
            'DELETE api/v1/result-sheets/{id}' => fn (array $other) => $this->seedResultSheet($other),
            'POST api/v1/result-sheets/{id}/compute' => fn (array $other) => $this->seedResultSheet($other),
            'POST api/v1/result-sheets/{id}/publish' => fn (array $other) => $this->seedResultSheet($other),
            'POST api/v1/result-sheets/{id}/new-version' => fn (array $other) => $this->seedResultSheet($other),
            'POST api/v1/result-sheets/{id}/copy' => fn (array $other) => $this->seedResultSheet($other),   // D343 FRR.1
            'GET api/v1/result-sheets/{id}/tabulation.pdf' => fn (array $other) => $this->seedResultSheet($other),
            'GET api/v1/result-sheets/{id}/export.xlsx' => fn (array $other) => $this->seedResultSheet($other),
            'GET api/v1/result-sheets/{id}/preview' => fn (array $other) => $this->seedResultSheet($other),
            'PUT api/v1/routines/{id}' => fn (array $other) => $this->seedRoutine($other),   // D193 RTN.1
            'DELETE api/v1/routines/{id}' => fn (array $other) => $this->seedRoutine($other),
            'GET api/v1/routines/{id}/print' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Enrollment::where('student_id', $this->seedStudent($other))->value('program_id')),
            'GET api/v1/admin/exports/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\TenantExport::create(['kind' => 'export', 'status' => 'ready', 'file_path' => 'x', 'expires_at' => now()->addDay()])->id),   // D193 EXP.1
            'GET api/v1/admin/exports/{id}/download' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\TenantExport::create(['kind' => 'export', 'status' => 'ready', 'file_path' => 'x', 'expires_at' => now()->addDay()])->id),
            'GET api/v1/support/tickets/{id}' => fn (array $other) => $this->seedTicket($other),   // D193 SUP.1
            'POST api/v1/support/tickets/{id}/messages' => fn (array $other) => $this->seedTicket($other),
            'POST api/v1/support/tickets/{id}/close' => fn (array $other) => $this->seedTicket($other),
            'POST api/v1/support/tickets/{id}/reopen' => fn (array $other) => $this->seedTicket($other),
            'POST api/v1/cashbook/periods/{id}/reopen' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\CashBookPeriod::create(['closed_on' => '2026-01-01'])->id),   // D357 CASHC.1
            'POST api/v1/support/tickets/{id}/rate' => fn (array $other) => $this->seedTicket($other),
            'GET api/v1/expenses/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Expense::factory()->create()->id),
            // Date routes are independently covered by CashBookTenancyTest (no foreign row ID in the URL).
            'GET api/v1/cashbook/{date}/report.{ext}' => null,
            'PUT api/v1/inventory/items/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\InventoryItem::factory()->create()->id),
            'DELETE api/v1/inventory/items/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\InventoryItem::factory()->create()->id),
            'GET api/v1/inventory/items/{id}/ledger' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\InventoryItem::factory()->create()->id),
            'GET api/v1/inventory/reports/{name}' => null,
            // R3.11 / D107 donation rows
            'GET api/v1/donors/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donor::factory()->create()->id),
            'PUT api/v1/donors/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donor::factory()->create()->id),
            'DELETE api/v1/donors/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donor::factory()->create()->id),
            'GET api/v1/donors/{id}/statement.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donor::factory()->create()->id),
            'GET api/v1/donation-funds/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DonationFund::factory()->create()->id),
            'PUT api/v1/donation-funds/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DonationFund::factory()->create()->id),
            'GET api/v1/donation-funds/{id}/statement' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DonationFund::factory()->create()->id),
            'GET api/v1/donation-campaigns/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DonationCampaign::factory()->create()->id),
            'PUT api/v1/donation-campaigns/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DonationCampaign::factory()->create()->id),
            'GET api/v1/donation-campaigns/{id}/progress' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\DonationCampaign::factory()->create()->id),
            'GET api/v1/donations/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donation::factory()->create()->id),
            'POST api/v1/donations/{id}/reverse' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donation::factory()->create()->id),
            'GET api/v1/donations/{id}/receipt.pdf' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Donation::factory()->create()->id),
            // R3.10 / D106 accounting rows
            'PUT api/v1/accounting/accounts/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\LedgerAccount::factory()->create()->id),
            'GET api/v1/accounting/vouchers/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Voucher::factory()->create()->id),
            'POST api/v1/accounting/vouchers/{id}/{action}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Voucher::factory()->create()->id),
            'GET api/v1/accounting/budgets/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Budget::factory()->create()->id),
            'PUT api/v1/accounting/budgets/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Budget::factory()->create()->id),
            'PUT api/v1/accounting/budgets/{id}/lines' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Budget::factory()->create()->id),
            'POST api/v1/accounting/budgets/{id}/approve' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Budget::factory()->create()->id),
            'GET api/v1/accounting/reports/{name}' => null,   // ledger/budget ids in the query: AccountingTenancyTest
            'GET api/v1/accounting/bank-reconciliation/{account_id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\LedgerAccount::factory()->create(['is_cash_or_bank' => true, 'type' => 'asset'])->id),
            'POST api/v1/accounting/bank-reconciliation/{account_id}/{action}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\LedgerAccount::factory()->create(['is_cash_or_bank' => true, 'type' => 'asset'])->id),
            'GET api/v1/inventory/sales/{receipt_no}/receipt.pdf' => null,   // receipt numbers: InventoryTenancyTest
            'POST api/v1/inventory/{type}' => null,   // item_id in the body: InventoryTenancyTest
            'POST api/v1/cashbook/{date}/close' => null,
            'POST api/v1/cashbook/{date}/reopen' => null,
            'PUT api/v1/expenses/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Expense::factory()->create()->id),
            'DELETE api/v1/expenses/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Expense::factory()->create()->id),
            'PATCH api/v1/notifications/{id}/read'         => fn (array $other) => $other['admin']->notifications()->value('id'),
            'DELETE api/v1/auth/sessions/{id}'             => fn (array $other) => $other['admin']->tokens()->value('id'),
            'POST api/v1/admin/users/{id}/force-logout'    => fn (array $other) => $other['admin']->id,
            'POST api/v1/admin/users/{id}/unlock'          => fn (array $other) => $other['admin']->id,
            'GET api/v1/audit-logs/{id}'                   => fn (array $other) => Tenancy::as($other['institution'], fn () => AuditLog::value('id')),
            'GET api/v1/students/{id}'                     => fn (array $other) => $this->seedStudent($other),
            'POST api/v1/students/{id}/anonymize'          => fn (array $other) => $this->seedStudent($other),     // Step 8.1
            'GET api/v1/parent/children/{id}/export'       => null,       // parent-only route (the admin is 403); ErasureRemovesAllStudentFilesTest: another child 404
            'GET api/v1/fees/payments/student/{id}'        => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/fees/receipt/{id}'                 => fn (array $other) => $this->seedReceipt($other),
            'GET api/v1/exams/{id}'                        => fn (array $other) => $this->seedExam($other),
            'PUT api/v1/exams/{id}'                        => fn (array $other) => $this->seedExam($other),
            'DELETE api/v1/exams/{id}'                     => fn (array $other) => $this->seedExam($other),
            'POST api/v1/exams/{id}/publish'               => fn (array $other) => $this->seedExam($other),
            'GET api/v1/exams/{id}/subjects'               => fn (array $other) => $this->seedExam($other),
            'PUT api/v1/exams/{id}/subjects'               => fn (array $other) => $this->seedExam($other),
            'GET api/v1/exam-groups/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\ExamGroup::create(['name' => 'EG', 'academic_year' => 2026])->id),   // D297
            'PUT api/v1/exam-groups/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\ExamGroup::create(['name' => 'EG', 'academic_year' => 2026])->id),   // D297
            'DELETE api/v1/exam-groups/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\ExamGroup::create(['name' => 'EG', 'academic_year' => 2026])->id),   // D297
            'GET api/v1/exams/{id}/merit-list'             => fn (array $other) => $this->seedExam($other),   // D158 (2)
            'GET api/v1/exams/{id}/result-sms'             => fn (array $other) => $this->seedExam($other),   // D161 (2)
            'POST api/v1/exams/{id}/result-sms'            => fn (array $other) => $this->seedExam($other),
            'PUT api/v1/results/{id}'                      => fn (array $other) => $this->seedResult($other),
            'DELETE api/v1/results/{id}'                   => fn (array $other) => $this->seedResult($other),   // D340 DEL.1
            'DELETE api/v1/exams/{id}/subjects/{subjectId}/marks' => null,   // D340 DEL.1: two ids - ExamDeleteTest checks a foreign exam is a 404
            'GET api/v1/exams/{id}/subjects/{subjectId}/entry' => null,   // two ids: ExamSubjectsTest checks a foreign exam is a 404
            'PUT api/v1/exams/{id}/subjects/{subjectId}/paper' => null,      // D158: two ids - CrossTenantRouteTest plans it
            'DELETE api/v1/exams/{id}/subjects/{subjectId}/paper' => null,
            'POST api/v1/exams/{id}/subjects/{subjectId}/mcq-import' => null,
            'POST api/v1/exams/{id}/subjects/{subjectId}/submission' => null,
            'DELETE api/v1/exams/{id}/subjects/{subjectId}' => null,   // D297: two ids - ExamGroupTest checks a foreign exam is a 404
            'DELETE api/v1/academic/years/{id}/students/{studentId}' => null,   // D300 AY.2: two ids - CrossTenantRouteTest checks a foreign year is a 404
            'GET api/v1/batches/{id}/attendance-grants'   => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Batch::create(['program_id' => \App\Models\Program::create(['name' => 'P'])->id, 'name' => 'G'])->id),   // D169 STW.5
            'POST api/v1/batches/{id}/attendance-grants'  => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Batch::create(['program_id' => \App\Models\Program::create(['name' => 'P'])->id, 'name' => 'G'])->id),
            'DELETE api/v1/attendance-grants/{id}'        => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\StaffAttendanceGrant::create(['batch_id' => \App\Models\Batch::create(['program_id' => \App\Models\Program::create(['name' => 'P'])->id, 'name' => 'G'])->id, 'user_id' => $other['admin']->id, 'granted_by' => $other['admin']->id])->id),
            'PUT api/v1/ai/help-articles/{id}'             => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AiHelpArticle::create(['slug' => 'x', 'locale' => 'bn', 'title' => 'x', 'keywords' => '', 'roles' => ['admin'], 'body' => [], 'refs' => [], 'status' => 'draft'])->id),   // D166 AI-Q4 part 2
            'POST api/v1/ai/help-articles/{id}/approve'    => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AiHelpArticle::create(['slug' => 'x', 'locale' => 'bn', 'title' => 'x', 'keywords' => '', 'roles' => ['admin'], 'body' => [], 'refs' => [], 'status' => 'draft'])->id),
            'PUT api/v1/ai/messages/{id}/rating'           => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AiMessage::create(['ai_conversation_id' => \App\Models\AiConversation::create(['user_id' => $other['admin']->id, 'title' => 'x'])->id, 'role' => 'answer', 'body' => 'x'])->id),   // AI-P1.3
            'POST api/v1/ai/conversations/{id}/messages'   => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AiConversation::create(['user_id' => $other['admin']->id, 'title' => 'x'])->id),   // AI-P1.2
            'DELETE api/v1/ai/conversations/{id}'          => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AiConversation::create(['user_id' => $other['admin']->id, 'title' => 'x'])->id),   // D165 ST.6
            'GET api/v1/ai/conversations/{id}'             => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AiConversation::create(['user_id' => $other['admin']->id, 'title' => 'x'])->id),   // D164   // D162: two ids - CrossTenantRouteTest plans it
            'GET api/v1/results/marksheet/{studentId}'     => null,       // MarksheetAccessTest: a foreign student is a 404
            'GET api/v1/parent/children/{id}/results'      => null,       // parent-only route (the admin is 403); ParentResultAccessTest: foreign child 404
            'PUT api/v1/fees/examinees/heads/{id}'         => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeCategory::value('id')   // D397 BRD.1
                ?? \App\Models\FeeCategory::create(['name' => 'Tuition', 'amount' => 500, 'frequency' => 'monthly'])->id),
            'GET api/v1/fees/past-years/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AcademicYear::create(['name' => 'Ended', 'start_date' => today()->subMonths(13), 'end_date' => today()->subDay()])->id),   // D399 YR.3
            'PUT api/v1/fees/past-years/{id}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AcademicYear::create(['name' => 'Ended', 'start_date' => today()->subMonths(13), 'end_date' => today()->subDay()])->id),   // D399 YR.3
            'PUT api/v1/fees/categories/{id}'              => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeCategory::value('id')
                ?? \App\Models\FeeCategory::create(['name' => 'Tuition', 'amount' => 500, 'frequency' => 'monthly'])->id),
            'GET api/v1/fees/categories/{id}/class-amounts' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeCategory::value('id')
                ?? \App\Models\FeeCategory::create(['name' => 'Tuition', 'amount' => 500, 'frequency' => 'monthly'])->id),
            'PUT api/v1/fees/categories/{id}/class-amounts' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\FeeCategory::value('id')
                ?? \App\Models\FeeCategory::create(['name' => 'Tuition', 'amount' => 500, 'frequency' => 'monthly'])->id),
            'PUT api/v1/students/{id}'                     => fn (array $other) => $this->seedStudent($other),
            'DELETE api/v1/students/{id}'                  => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/students/{id}/consents'            => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/students/{id}/consent-form.pdf'    => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/admin/reports/{type}'              => null,   // {type} is a report name, not a row; ReportTest: a foreign program_id is a 422
            'GET api/v1/accountant/reports/{type}'         => null,
            'POST api/v1/students/{id}/consents'           => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/students/{id}/enrollments'         => fn (array $other) => $this->seedStudent($other),
            'PUT api/v1/enrollments/{id}'                  => fn (array $other) => $this->rowOf($other, \App\Models\Enrollment::class),
            'POST api/v1/enrollments/{id}/end'             => fn (array $other) => $this->rowOf($other, \App\Models\Enrollment::class),
            'POST api/v1/enrollments/{id}/transfer'        => fn (array $other) => $this->rowOf($other, \App\Models\Enrollment::class),
            'GET api/v1/programs/{id}'                     => fn (array $other) => $this->rowOf($other, Program::class),
            'PUT api/v1/programs/{id}'                     => fn (array $other) => $this->rowOf($other, Program::class),
            'DELETE api/v1/programs/{id}'                  => fn (array $other) => $this->rowOf($other, Program::class),
            'GET api/v1/batches/{id}'                      => fn (array $other) => $this->rowOf($other, Batch::class),
            'PUT api/v1/batches/{id}'                      => fn (array $other) => $this->rowOf($other, Batch::class),
            'PUT api/v1/batches/{id}/rolls'                => fn (array $other) => $this->rowOf($other, Batch::class),   // D295
            'PUT api/v1/academic-groups/{id}'              => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\AcademicGroup::create(['name' => 'G'.uniqid()])->id),   // D296
            'GET api/v1/academic/years/{id}/students'      => fn (array $other) => $this->foreignYear($other),   // D300 AY.2
            'POST api/v1/academic/years/{id}/students'     => fn (array $other) => $this->foreignYear($other),
            'POST api/v1/academic/years/{id}/new-student'  => fn (array $other) => $this->foreignYear($other),   // D332 NYA.4
            'PUT api/v1/students/{id}/referrer'            => fn (array $other) => $this->seedStudent($other),
            'POST api/v1/academic/years/{id}/promote'      => fn (array $other) => $this->foreignYear($other),
            'GET api/v1/academic/years/{id}/moves'         => fn (array $other) => $this->foreignYear($other),   // D399 YR.1
            'POST api/v1/academic/years/{id}/moves'        => fn (array $other) => $this->foreignYear($other),   // D399 YR.1
            'POST api/v1/academic/years/{id}/students/{studentId}/special-promote' => null,   // D317: two ids - CrossTenantRouteTest checks a foreign year is a 404
            'GET api/v1/academic/years/{id}/roll-setup'    => fn (array $other) => $this->foreignYear($other),   // D300 AY.3
            'GET api/v1/academic/years/{id}/result-sheets' => fn (array $other) => $this->foreignYear($other),   // D345 FRR.2
            'GET api/v1/academic/years/{id}/year-end'      => fn (array $other) => $this->foreignYear($other),   // D348 YE.3
            'PUT api/v1/academic/years/{id}/roll-setup'    => fn (array $other) => $this->foreignYear($other),
            'POST api/v1/academic/years/{id}/roll-setup/apply' => fn (array $other) => $this->foreignYear($other),
            'POST api/v1/academic/years/{id}/roll-setup/manual' => fn (array $other) => $this->foreignYear($other),   // D317
            'POST api/v1/academic/years/{id}/roll-setup/lock' => fn (array $other) => $this->foreignYear($other),   // D317
            'POST api/v1/academic/years/{id}/roll-setup/unlock' => fn (array $other) => $this->foreignYear($other),   // D317
            'GET api/v1/academic/years/{id}/sections' => fn (array $other) => $this->foreignYear($other),   // D306 AY.4
            'POST api/v1/academic/years/{id}/sections' => fn (array $other) => $this->foreignYear($other),   // D306 AY.4
            'POST api/v1/academic/years/{id}/sections/divide' => fn (array $other) => $this->foreignYear($other),   // D306 AY.4
            'POST api/v1/academic/years/{id}/sections/transfer' => fn (array $other) => $this->foreignYear($other),   // D306 AY.4
            'POST api/v1/academic/years/{id}/sections/rolls' => fn (array $other) => $this->foreignYear($other),   // D399 YR.2
            'POST api/v1/academic/years/{id}/sections/genders' => fn (array $other) => $this->foreignYear($other),   // D399 YR.2
            'GET api/v1/academic/years/{id}/roll-list' => fn (array $other) => $this->foreignYear($other),   // D307 AY.6
            'POST api/v1/academic/years/{id}/roll-list/publish' => fn (array $other) => $this->foreignYear($other),
            'DELETE api/v1/batches/{id}'                   => fn (array $other) => $this->rowOf($other, Batch::class),
            'GET api/v1/batches/{id}/students'             => fn (array $other) => $this->rowOf($other, Batch::class),
            'GET api/v1/subjects/{id}'                     => fn (array $other) => $this->seedSubject($other),
            'PUT api/v1/subjects/{id}'                     => fn (array $other) => $this->seedSubject($other),
            'DELETE api/v1/subjects/{id}'                  => fn (array $other) => $this->seedSubject($other),
            'GET api/v1/teachers/{id}'                     => fn (array $other) => $this->seedTeacher($other),
            'PUT api/v1/teachers/{id}'                     => fn (array $other) => $this->seedTeacher($other),
            'DELETE api/v1/teachers/{id}'                  => fn (array $other) => $this->seedTeacher($other),
            'PUT api/v1/attendance/{id}'                   => fn (array $other) => $this->seedAttendance($other),
            'GET api/v1/attendance/summary/{id}'           => fn (array $other) => $this->seedStudent($other),
            // the parent route needs a parent: ParentAttendanceAccessTest checks another tenant's child (404) and another child (403)
            'GET api/v1/parent/children/{id}/attendance'   => null,
            'GET api/v1/imports/{id}'                      => fn (array $other) => $this->seedImport($other),
            'PUT api/v1/imports/{id}/mapping'              => fn (array $other) => $this->seedImport($other),
            'GET api/v1/imports/{id}/errors.xlsx'          => fn (array $other) => $this->seedImport($other),
            // {action} stays literal here, so this proves only routing; ImportFlowTest calls each action on another tenant's job
            'POST api/v1/imports/{id}/{action}'            => fn (array $other) => $this->seedImport($other),
            'GET api/v1/imports/templates/{kind}.xlsx'     => null,
            // the parameter is not a row id: the route only touches the caller's own children (WalkingSkeletonSliceTest, consent test)
            'PUT api/v1/parent/consents/{type}'            => null,
            // QB.5: {id} is a platform catalogue row (no institution_id), not a tenant row; QbLibraryTest: a draft is a 404 and
            // another institution's unlock opens nothing here
            'GET api/v1/question-bank/concepts/{id}'       => null,
            'GET api/v1/question-bank/resources/{id}'      => null,
            'GET api/v1/question-bank/questions/{id}'      => null,   // QB.7: a catalogue row too; QbPurchaseTest: another institution's purchase opens nothing
            // QB.8: an institution's question papers (tenant rows; the admin sees all of its own)
            // QB.9: catalogue rows and the student's own order ref; QbStudentTest: another student's / institution's ones never open
            'GET api/v1/student/qb/questions/{id}'         => null,
            'GET api/v1/student/qb/concepts/{id}'          => null,
            'GET api/v1/student/qb/resources/{id}'         => null,   // D165 ST.4: platform catalogue (published); CrossTenantRouteTest plans it
            'POST api/v1/student/qb/practice/{id}/submit'  => null,   // D165 ST.4: own round (StudentPracticeTest: another student 404)
            'GET api/v1/student/qb/orders/{ref}'           => null,
            // D387 QBL.1: a student's own lists and marks (StudentListsTest: another student 404)
            'PUT api/v1/student/qb/lists/{id}' => null,
            'DELETE api/v1/student/qb/lists/{id}' => null,
            'POST api/v1/student/qb/lists/{id}/read' => null,
            'PUT api/v1/student/qb/lists/{id}/reminder' => null,
            'DELETE api/v1/student/qb/lists/{id}/reminder' => null,
            'PUT api/v1/student/qb/lists/{id}/questions/{questionId}' => null,
            'DELETE api/v1/student/qb/lists/{id}/questions/{questionId}' => null,
            'PUT api/v1/student/qb/reads/{questionId}' => null,
            'DELETE api/v1/student/qb/reads/{questionId}' => null,
            // D387 QBL.3: catalogue question ids; a comment is shared, only its writer deletes it (QuestionCommentsTest)
            'GET api/v1/student/qb/questions/{id}/comments' => null,
            'POST api/v1/student/qb/questions/{id}/comments' => null,
            'DELETE api/v1/student/qb/comments/{id}' => null,
            'POST api/v1/student/qb/comments/{id}/report' => null,
            'GET api/v1/question-bank/questions/{id}/comments' => null,
            'POST api/v1/question-bank/questions/{id}/comments' => null,
            'DELETE api/v1/question-bank/comments/{id}' => null,
            'POST api/v1/question-bank/comments/{id}/report' => null,
            'PUT api/v1/question-bank/comment-reviews/{id}' => fn (array $other) => $this->seedQuestionComment($other),
            // QB.10: student-only routes (the admin is 403); catalogue rows (packages, quizzes) and the student's own attempts -
            // QbQuizTest: another student's attempt is a 404
            'POST api/v1/student/qb/quiz-packages/{id}/buy' => null,
            'POST api/v1/student/qb/quiz-packages/{id}/wallet-buy' => null,
            'PUT api/v1/syllabus/units/{id}' => fn (array $other) => $this->seedSyllabusUnit($other),   // D224 SYL.1
            'GET api/v1/hostel/{id}/mess' => fn (array $other) => $this->seedHostel($other),   // D233 HST.3
            'PUT api/v1/hostel/{id}/mess' => fn (array $other) => $this->seedHostel($other),
            'GET api/v1/hostel/{id}/meals' => fn (array $other) => $this->seedHostel($other),
            'PUT api/v1/hostel/{id}/meals' => fn (array $other) => $this->seedHostel($other),
            'GET api/v1/hostel/{id}/bazar' => fn (array $other) => $this->seedHostel($other),
            'POST api/v1/hostel/{id}/bazar' => fn (array $other) => $this->seedHostel($other),
            'POST api/v1/hostel/bazar/{id}/reverse' => fn (array $other) => $this->seedHostelBazar($other),
            'POST api/v1/hostel/{id}/mess/close' => fn (array $other) => $this->seedHostel($other),
            'GET api/v1/hostel/{id}/mess/bills' => fn (array $other) => $this->seedHostel($other),
            'POST api/v1/hostel/mess-bills/{id}/adjust' => fn (array $other) => $this->seedHostelMessBill($other),
            'PUT api/v1/hostel/allocations/{id}/mess' => fn (array $other) => $this->seedHostelAllocation($other),
            'GET api/v1/parent/children/{id}/hostel/mess' => null,   // parent only: CrossTenantRouteTest plan
            'GET api/v1/hostel/{id}/visitors' => fn (array $other) => $this->seedHostel($other),   // D233 HST.4
            'POST api/v1/hostel/{id}/visitors' => fn (array $other) => $this->seedHostel($other),
            'PUT api/v1/hostel/visitors/{id}' => fn (array $other) => $this->seedHostelVisitor($other),
            'GET api/v1/hostel/{id}/attendance' => fn (array $other) => $this->seedHostel($other),
            'PUT api/v1/hostel/{id}/attendance' => fn (array $other) => $this->seedHostel($other),
            'GET api/v1/parent/children/{id}/hostel/attendance' => null,   // parent only: CrossTenantRouteTest plan
            'GET api/v1/parent/children/{id}/hostel/visitors' => null,
            'GET api/v1/students/{id}/behavior' => fn (array $other) => $this->seedStudent($other),   // D235 BHV.1
            'POST api/v1/students/{id}/behavior' => fn (array $other) => $this->seedStudent($other),
            'PUT api/v1/behavior/{id}' => fn (array $other) => $this->seedBehavior($other),
            'POST api/v1/behavior/{id}/notify-parent' => fn (array $other) => $this->seedBehavior($other),
            'GET api/v1/behavior/summary/{studentId}' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/parent/children/{id}/behavior' => null,   // parent only: CrossTenantRouteTest plan
            'PUT api/v1/scholarships/{id}' => fn (array $other) => $this->seedScholarship($other),   // D236 SCH.1
            'PATCH api/v1/scholarships/{id}/close' => fn (array $other) => $this->seedScholarship($other),
            'PATCH api/v1/fees/waivers/{id}/approve' => fn (array $other) => $this->seedFeeWaiver($other),   // D275 ADF.3
            'PATCH api/v1/fees/waivers/{id}/reject' => fn (array $other) => $this->seedFeeWaiver($other),
            'PATCH api/v1/fees/waivers/{id}/end' => fn (array $other) => $this->seedFeeWaiver($other),
            'GET api/v1/scholarships/{id}/applications' => fn (array $other) => $this->seedScholarship($other),
            'POST api/v1/scholarships/{id}/apply' => fn (array $other) => $this->seedScholarship($other),
            'PATCH api/v1/scholarships/applications/{id}/award' => fn (array $other) => $this->seedScholarshipApplication($other),
            'PATCH api/v1/scholarships/applications/{id}/revoke' => fn (array $other) => $this->seedScholarshipApplication($other),
            'GET api/v1/parent/children/{id}/scholarships' => null,   // parent only: CrossTenantRouteTest plan
            'PATCH api/v1/visitors/{id}/check-out' => fn (array $other) => $this->seedVisitor($other),   // D240 VIS.1
            'PUT api/v1/visitors/{id}' => fn (array $other) => $this->seedVisitor($other),
            'GET api/v1/events/{id}/competition' => fn (array $other) => $this->seedEvent($other),   // D242 EVT.1
            'PATCH api/v1/events/{id}/attendance' => fn (array $other) => $this->seedEvent($other),
            'PATCH api/v1/events/{id}/attendance/{studentId}' => fn (array $other) => $this->seedEvent($other),
            'POST api/v1/events/{id}/results' => fn (array $other) => $this->seedEvent($other),
            'PUT api/v1/event-results/{id}' => fn (array $other) => $this->seedEventResult($other),
            'DELETE api/v1/event-results/{id}' => fn (array $other) => $this->seedEventResult($other),
            'GET api/v1/parent/children/{id}/awards' => null,   // parent only: CrossTenantRouteTest plan
            'GET api/v1/training-programs/{id}' => fn (array $other) => $this->seedTrainingProgram($other),   // D244 CPD.1
            'PUT api/v1/training-programs/{id}' => fn (array $other) => $this->seedTrainingProgram($other),
            'POST api/v1/training-programs/{id}/enroll' => fn (array $other) => $this->seedTrainingProgram($other),
            'PATCH api/v1/training-programs/{id}/complete' => fn (array $other) => $this->seedTrainingProgram($other),
            'GET api/v1/teachers/{id}/trainings' => fn (array $other) => $this->seedTeacher($other),
            'PUT api/v1/teacher-trainings/{id}' => fn (array $other) => $this->seedTeacherTraining($other),
            'PATCH api/v1/teacher-trainings/{id}/cancel' => fn (array $other) => $this->seedTeacherTraining($other),
            'GET api/v1/online-exams/{id}' => fn (array $other) => $this->seedOnlineExam($other),   // D247 OQZ.1
            'PUT api/v1/online-exams/{id}' => fn (array $other) => $this->seedOnlineExam($other),
            'DELETE api/v1/online-exams/{id}' => fn (array $other) => $this->seedOnlineExam($other),
            'POST api/v1/online-exams/{id}/publish' => fn (array $other) => $this->seedOnlineExam($other),
            'GET api/v1/online-exams/{id}/questions' => fn (array $other) => $this->seedOnlineExam($other),
            'POST api/v1/online-exams/{id}/questions' => fn (array $other) => $this->seedOnlineExam($other),
            'POST api/v1/online-exams/{id}/questions/bulk' => fn (array $other) => $this->seedOnlineExam($other),
            'GET api/v1/online-exams/{id}/results' => fn (array $other) => $this->seedOnlineExam($other),
            'GET api/v1/online-exams/{id}/leaderboard' => fn (array $other) => $this->seedOnlineExam($other),
            'POST api/v1/online-exams/{id}/start' => null,   // D247: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamTest: another institution's exam 404)
            'POST api/v1/online-exams/{id}/page' => null,   // D247: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamTest: another institution's exam 404)
            'POST api/v1/online-exams/{id}/answers' => null,   // D247: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamTest: another institution's exam 404)
            'POST api/v1/online-exams/{id}/events' => null,   // D247: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamTest: another institution's exam 404)
            'POST api/v1/online-exams/{id}/submit' => null,   // D247: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamTest: another institution's exam 404)
            'GET api/v1/online-exams/{id}/my-result' => null,   // D247: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamTest: another institution's exam 404)
            'GET api/v1/parent/children/{id}/online-exams' => null,   // parent only: CrossTenantRouteTest plan
            'PUT api/v1/online-exam-questions/{id}' => fn (array $other) => $this->seedExamQuestion($other),
            'DELETE api/v1/online-exam-questions/{id}' => fn (array $other) => $this->seedExamQuestion($other),
            'GET api/v1/exam-attempts/{id}' => fn (array $other) => $this->seedExamAttempt($other),
            'PATCH api/v1/exam-attempts/{id}/grade' => fn (array $other) => $this->seedExamAttempt($other),
            'GET api/v1/exam-attempts/{id}/recordings' => fn (array $other) => $this->seedExamAttempt($other),   // D247 OQZ.4
            'PATCH api/v1/exam-attempts/{id}/cancel' => fn (array $other) => $this->seedExamAttempt($other),
            'PATCH api/v1/exam-attempts/{id}/restore' => fn (array $other) => $this->seedExamAttempt($other),
            'POST api/v1/online-exams/{id}/recordings' => null,   // D247 OQZ.4: student only; CrossTenantRouteTest NOT_ROW_IDS (OnlineExamProctorTest)
            'GET api/v1/alumni/{id}' => fn (array $other) => $this->seedAlumnus($other),   // D243 ALM.1
            'PUT api/v1/alumni/{id}' => fn (array $other) => $this->seedAlumnus($other),
            'PATCH api/v1/alumni/{id}/verify' => fn (array $other) => $this->seedAlumnus($other),
            'DELETE api/v1/alumni/{id}' => fn (array $other) => $this->seedAlumnus($other),
            'GET api/v1/students/{id}/health' => fn (array $other) => $this->seedStudent($other),   // D235 HLT.1
            'PUT api/v1/students/{id}/health' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/health/reports/{programId}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\Program::value('id') ?? \App\Models\Program::create(['name' => 'HLT-P'])->id),
            'GET api/v1/parent/children/{id}/health' => null,   // parent only: CrossTenantRouteTest plan
            'PUT api/v1/sms/templates/{code}' => fn (array $other) => Tenancy::as($other['institution'], fn () => \App\Models\SmsTemplate::firstOrCreate(['code' => 'own_isolation'], ['name' => 'T', 'category' => 'promotional', 'body' => ['bn' => 'x']])->code),   // D374 CPL.1
            'GET api/v1/fees/reminders/{id}/report' => fn (array $other) => $this->seedSmsCampaign($other, 'reminder'),   // D377 DUE.1
            'GET api/v1/fees/reminders/{id}/people' => fn (array $other) => $this->seedSmsCampaign($other, 'reminder'),   // D377 DUE.1
            'POST api/v1/fees/reminders/{id}/estimate' => fn (array $other) => $this->seedSmsCampaign($other, 'reminder'),   // D377 DUE.1
            'POST api/v1/fees/reminders/{id}/sms' => fn (array $other) => $this->seedSmsCampaign($other, 'reminder'),   // D377 DUE.1
            'POST api/v1/fees/reminders/{id}/cancel' => fn (array $other) => $this->seedSmsCampaign($other, 'reminder'),   // D377 DUE.1
            'POST api/v1/sms/emergency/{id}/all-clear' => fn (array $other) => $this->seedSmsCampaign($other, 'emergency'),   // D374 CPL.3
            'GET api/v1/sms/emergency/{id}/report' => fn (array $other) => $this->seedSmsCampaign($other, 'emergency'),
            'POST api/v1/sms/campaigns/{id}/cancel' => fn (array $other) => $this->seedSmsCampaign($other),   // D374 CPL.2
            'POST api/v1/sms/campaigns/{id}/estimate' => fn (array $other) => $this->seedSmsCampaign($other),
            'GET api/v1/sms/campaigns/{id}/report' => fn (array $other) => $this->seedSmsCampaign($other),
            'POST api/v1/sms/campaigns/{id}/schedule' => fn (array $other) => $this->seedSmsCampaign($other),
            'POST api/v1/sms/campaigns/{id}/send' => fn (array $other) => $this->seedSmsCampaign($other),
            'PUT api/v1/meetings/{id}' => fn (array $other) => $this->seedMeeting($other),   // D235 MTG.1
            'PATCH api/v1/meetings/{id}/cancel' => fn (array $other) => $this->seedMeeting($other),
            'PATCH api/v1/meetings/{id}/complete' => fn (array $other) => $this->seedMeeting($other),
            'GET api/v1/messages/{id}' => null,   // D374 MSG.1, parent and teacher only: CrossTenantRouteTest plan
            'PATCH api/v1/parent/meetings/{id}/confirm' => null,   // parent only: CrossTenantRouteTest plan
            'PATCH api/v1/parent/meetings/{id}/reschedule' => null,
            'PATCH api/v1/parent/meetings/{id}/cancel' => null,
            'GET api/v1/parent/children/{id}/teachers' => null,
            'PUT api/v1/hostel/{id}' => fn (array $other) => $this->seedHostel($other),   // D233 HST.1
            'DELETE api/v1/hostel/{id}' => fn (array $other) => $this->seedHostel($other),
            'GET api/v1/hostel/{id}/rooms' => fn (array $other) => $this->seedHostel($other),
            'POST api/v1/hostel/{id}/rooms' => fn (array $other) => $this->seedHostel($other),
            'PUT api/v1/hostel/{id}/rooms/{roomId}' => null,   // two ids - CrossTenantRouteTest plans it
            'DELETE api/v1/hostel/{id}/rooms/{roomId}' => null,
            'PATCH api/v1/hostel/allocations/{id}/checkout' => fn (array $other) => $this->seedHostelAllocation($other),
            'GET api/v1/parent/children/{id}/hostel' => null,   // parent only: CrossTenantRouteTest plan
            'PUT api/v1/online-classes/{id}' => fn (array $other) => $this->seedOnlineClass($other),   // D231 OCL.1
            'DELETE api/v1/online-classes/{id}' => fn (array $other) => $this->seedOnlineClass($other),
            'PATCH api/v1/online-classes/{id}/complete' => fn (array $other) => $this->seedOnlineClass($other),
            'GET api/v1/parent/children/{id}/online-classes' => null,   // parent only: CrossTenantRouteTest plan
            'PUT api/v1/transport/vehicles/{id}' => fn (array $other) => $this->seedVehicle($other),   // D229 TRN.1
            'DELETE api/v1/transport/vehicles/{id}' => fn (array $other) => $this->seedVehicle($other),
            'PUT api/v1/transport/routes/{id}' => fn (array $other) => $this->seedRoute($other),
            'DELETE api/v1/transport/routes/{id}' => fn (array $other) => $this->seedRoute($other),
            'POST api/v1/transport/routes/{id}/stops' => fn (array $other) => $this->seedRoute($other),
            'GET api/v1/transport/routes/{id}/students' => fn (array $other) => $this->seedRoute($other),
            'PUT api/v1/transport/stops/{id}' => fn (array $other) => $this->seedStop($other),
            'DELETE api/v1/transport/stops/{id}' => fn (array $other) => $this->seedStop($other),
            'POST api/v1/transport/students/{id}/unassign' => fn (array $other) => $this->seedStudent($other),
            'GET api/v1/parent/children/{id}/transport' => null,   // parent only: CrossTenantRouteTest plan
            'PUT api/v1/library/books/{id}' => fn (array $other) => $this->seedBook($other),   // D227 LIB.1
            'DELETE api/v1/library/books/{id}' => fn (array $other) => $this->seedBook($other),
            'POST api/v1/library/return/{issueId}' => fn (array $other) => $this->seedBookIssue($other),
            'GET api/v1/library/history/{studentId}' => fn (array $other) => $this->seedStudent($other),
            'POST api/v1/library/issues/{id}/waive' => fn (array $other) => $this->seedBookIssue($other),
            'POST api/v1/library/issues/{id}/collect-fine' => fn (array $other) => $this->seedBookIssue($other),
            'GET api/v1/parent/children/{id}/library' => null,   // parent only: CrossTenantRouteTest plan
            'GET api/v1/parent/children/{id}/syllabus' => null,   // D224 SYL.2: parent only; CrossTenantRouteTest plan
            'DELETE api/v1/syllabus/units/{id}' => fn (array $other) => $this->seedSyllabusUnit($other),
            'PUT api/v1/lesson-plans/{id}' => fn (array $other) => $this->seedLessonPlan($other),
            'DELETE api/v1/lesson-plans/{id}' => fn (array $other) => $this->seedLessonPlan($other),
            'POST api/v1/lesson-plans/{id}/taught' => fn (array $other) => $this->seedLessonPlan($other),
            'POST api/v1/lesson-plans/{id}/skipped' => fn (array $other) => $this->seedLessonPlan($other),
            'PUT api/v1/teacher-payouts/{id}' => null,   // D223 TPO.1: coaching / private-batch module; CrossTenantRouteTest NOT_ROW_IDS
            'POST api/v1/teacher-payouts/{id}/approve' => null,
            'POST api/v1/teacher-payouts/{id}/pay' => null,
            'POST api/v1/student/qb/quizzes/{id}/attempts' => null,
            'GET api/v1/student/exams/{id}/admit-card'     => null,   // D193 ADM.1: AdmitCardTest (another institution's exam 404)
            'GET api/v1/student/qb/attempts/{id}'          => null,
            'PUT api/v1/student/qb/attempts/{id}'          => null,
            'POST api/v1/student/qb/attempts/{id}/submit'  => null,
            'GET api/v1/question-bank/papers/{id}'         => fn (array $other) => $this->seedPaper($other),
            'PUT api/v1/question-bank/papers/{id}'         => fn (array $other) => $this->seedPaper($other),
            'DELETE api/v1/question-bank/papers/{id}'      => fn (array $other) => $this->seedPaper($other),
            'POST api/v1/question-bank/papers/{id}/finalize' => fn (array $other) => $this->seedPaper($other),
            'GET api/v1/question-bank/papers/{id}/pdf'     => fn (array $other) => $this->seedPaper($other),
            'GET api/v1/question-bank/papers/{id}/revisions' => fn (array $other) => $this->seedPaper($other),   // D180 (6)
            'GET api/v1/question-bank/papers/{id}/omr-form' => fn (array $other) => $this->seedPaper($other),
            'PUT api/v1/question-bank/papers/{id}/omr-form' => fn (array $other) => $this->seedPaper($other),
            'POST api/v1/question-bank/papers/{id}/omr-form/generate' => fn (array $other) => $this->seedPaper($other),
            'POST api/v1/question-bank/papers/{id}/omr-form/unlock' => fn (array $other) => $this->seedPaper($other),
            'GET api/v1/question-bank/papers/{id}/omr-form/pdf' => fn (array $other) => $this->seedPaper($other),
            'POST api/v1/question-bank/papers/{id}/omr-form/scans' => fn (array $other) => $this->seedPaper($other),
            'GET api/v1/question-bank/papers/{id}/omr-form/scans' => fn (array $other) => $this->seedPaper($other),
            'PUT api/v1/question-bank/omr-scans/{id}' => fn (array $other) => $this->seedOmrScan($other),
            'POST api/v1/question-bank/omr-scans/{id}/approve' => fn (array $other) => $this->seedOmrScan($other),
            'POST api/v1/question-bank/omr-scans/{id}/cancel' => fn (array $other) => $this->seedOmrScan($other),
            'GET api/v1/question-bank/omr-scans/{id}/image' => fn (array $other) => $this->seedOmrScan($other),
            'GET api/v1/question-bank/papers/{id}/omr-form/results.csv' => fn (array $other) => $this->seedPaper($other),
            'PUT api/v1/question-bank/papers/{id}/folder'  => fn (array $other) => $this->seedPaper($other),            // R2.1.5 (D126)
            'PUT api/v1/question-bank/paper-folders/{id}'  => fn (array $other) => $this->seedPaperFolder($other),
            'DELETE api/v1/question-bank/paper-folders/{id}' => fn (array $other) => $this->seedPaperFolder($other),
        ];
    }

    /** D202 PUB.1: one admission lead of the tenant */
    /** D205 PERM.1: a teacher login of the tenant */
    /** D270 CDM.1: a custom domain row of another institution (no Cloudflare call) */
    private function seedDomain(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\InstitutionDomain::create(['domain' => 'iso-' . $t['institution']->slug . '-' . strtolower(\Illuminate\Support\Str::random(6)) . '.example.com', 'status' => 'pending_dns', 'verification_method' => 'cname'])->id);
    }

    private function seedGalleryItem(array $t): \App\Models\GalleryItem
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\GalleryItem::create(['album_id' => \App\Models\GalleryAlbum::create(['title' => 'Iso album'])->id, 'file_path' => 'x/iso.jpg']));
    }

    private function seedSitePerson(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\SitePerson::create(['kind' => 'founder', 'name' => 'Iso founder', 'consent_confirmed' => true])->id);
    }

    private function seedSiteAchiever(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\SiteAchiever::create(['name' => 'Iso achiever', 'achievement' => 'GPA 5', 'year' => 2026,
            'consent_guardian' => 'G', 'recorded_by' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id'), 'consent_at' => now()])->id);
    }

    private function seedSiteTestimonial(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\SiteTestimonial::create(['parent_user_id' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id'),
            'student_id' => \App\Models\Student::create(['student_id' => 'ISO-T' . random_int(1000, 9999), 'guardian_phone' => '01711111119'])->id, 'class_label' => 'C', 'comment' => 'Iso comment here'])->id);
    }

    private function seedTeacherUser(array $t): int
    {
        return \App\Models\User::where('institution_id', $t['institution']->id)->where('role', 'teacher')->value('id')
            ?? $this->makeUser($t['institution'], 'teacher')->id;
    }

    private function seedSubmission(array $t): int
    {
        $hw = $this->seedHomework($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\HomeworkSubmission::create(['homework_id' => $hw, 'student_id' => $student, 'text_answer' => 'x', 'status' => 'submitted'])->id);
    }

    private function seedRechargeRequest(array $t): int
    {
        $by = $this->seedTeacherUser($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\WalletRechargeRequest::create(['amount' => '10.00', 'method' => 'bkash', 'trx_reference' => 'T' . strtoupper(\Illuminate\Support\Str::random(10)), 'requested_by' => $by])->id);
    }

    private function seedOnlinePayment(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\OnlinePayment::create(['student_id' => $student, 'gateway' => 'fakeqr', 'flow' => 'qr', 'collected_by' => 'institution', 'amount' => '10.00',
            'net_amount' => '10.00', 'status' => 'initiated', 'gateway_ref' => 'F' . strtoupper(\Illuminate\Support\Str::random(19)), 'items' => []])->id);
    }

    private function seedBook(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\Book::firstOrCreate(['title' => 'LIB-B'], ['total_copies' => 2, 'available_copies' => 2])->id);
    }

    private function seedBookIssue(array $t): int
    {
        $book = $this->seedBook($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\BookIssue::firstOrCreate(['book_id' => $book, 'student_id' => $student],
            ['issued_by' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id'), 'issue_date' => '2026-10-01', 'due_date' => '2026-10-15', 'status' => 'returned', 'fine_amount' => '10.00', 'fine_paid' => false])->id);
    }

    private function seedOnlineExam(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($t, $student) {
            $program = \App\Models\Enrollment::where('student_id', $student)->value('program_id') ?? \App\Models\Program::create(['name' => 'OQZ-P'])->id;
            $subject = \App\Models\Subject::value('id') ?? \App\Models\Subject::create(['name' => 'OQZ-S', 'program_id' => $program])->id;
            return \App\Models\OnlineExam::firstOrCreate(['title' => 'OQZ-E'], ['program_id' => $program, 'subject_id' => $subject, 'start_time' => '2030-01-01 10:00:00',
                'end_time' => '2030-01-01 11:00:00', 'created_by' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id')])->id;
        });
    }

    private function seedExamQuestion(array $t): int
    {
        $exam = $this->seedOnlineExam($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\ExamQuestion::firstOrCreate(['online_exam_id' => $exam, 'question' => 'OQZ-Q'],
            ['type' => 'true_false', 'correct_answer' => 'true', 'marks' => 1])->id);
    }

    private function seedExamAttempt(array $t): int
    {
        $exam = $this->seedOnlineExam($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\ExamAttempt::firstOrCreate(['online_exam_id' => $exam, 'student_id' => $student],
            ['started_at' => now(), 'status' => 'submitted', 'answers' => []])->id);
    }

    private function seedTrainingProgram(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\TrainingProgram::firstOrCreate(['title' => 'CPD-B'], ['start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'duration_hours' => 6])->id);
    }

    private function seedTeacherTraining(array $t): int
    {
        $program = $this->seedTrainingProgram($t);
        $teacher = $this->seedTeacher($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\TeacherTraining::firstOrCreate(['program_id' => $program, 'teacher_id' => $teacher], ['title' => 'CPD-B', 'status' => 'planned'])->id);
    }

    private function seedAlumnus(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\Alumnus::firstOrCreate(['name' => 'ALM-B'], ['graduation_year' => 2020])->id);
    }

    private function seedEventResult(array $t): int
    {
        $event = $this->seedEvent($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\EventResult::firstOrCreate(['event_id' => $event, 'student_id' => $student], ['position' => 1, 'points' => 5])->id);
    }

    private function seedVisitor(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\VisitorLog::firstOrCreate(['visitor_name' => 'VIS-B'], ['purpose' => 'meeting', 'check_in' => now(), 'created_by' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id')])->id);
    }

    private function seedScholarship(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\Scholarship::firstOrCreate(['name' => 'SCH-B'], ['percentage' => '50.00', 'total_slots' => 2, 'available_slots' => 2, 'status' => 'open'])->id);
    }

    private function seedFeeWaiver(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($t, $student) {
            $c = \App\Models\FeeCategory::firstOrCreate(['name' => 'ADF-B'], ['amount' => '100.00', 'frequency' => 'once']);
            return \App\Models\FeeWaiver::firstOrCreate(['student_id' => $student, 'fee_category_id' => $c->id], ['waiver_type' => 'partial', 'waiver_amount' => '10.00',
                'period' => 'once', 'status' => 'pending', 'requested_by' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id')])->id;
        });
    }

    private function seedScholarshipApplication(array $t): int
    {
        $scholarship = $this->seedScholarship($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\ScholarshipApplication::firstOrCreate(['scholarship_id' => $scholarship, 'student_id' => $student], ['reason' => 'need', 'status' => 'pending'])->id);
    }

    private function seedBehavior(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\BehaviorLog::firstOrCreate(['title' => 'BHV-B'], ['student_id' => $student, 'reported_by' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id'), 'type' => 'negative', 'date' => '2026-10-01'])->id);
    }

    private function seedSmsCampaign(array $other, string $kind = 'campaign'): int
    {
        return Tenancy::as($other['institution'], fn () => \App\Models\SmsCampaign::create(['kind' => $kind, 'title' => 'T', 'body' => 'x', 'audience' => ['type' => 'all_parents'], 'status' => 'draft'])->id);
    }

    private function seedMeeting(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($t, $student) {
            $teacher = \App\Models\Teacher::value('id') ?? \App\Models\Teacher::create(['user_id' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id'), 'employee_id' => 'MTG-T', 'status' => 'active'])->id;
            return \App\Models\ParentMeeting::firstOrCreate(['subject' => 'MTG-M'], ['student_id' => $student, 'teacher_id' => $teacher, 'proposed_date' => '2030-01-01', 'proposed_time' => '10:00'])->id;
        });
    }

    private function seedHostel(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\Hostel::firstOrCreate(['name' => 'HST-H'], ['type' => 'boys', 'total_rooms' => 1])->id);
    }

    private function seedHostelVisitor(array $t): int
    {
        $hostel = $this->seedHostel($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\HostelVisitor::firstOrCreate(['hostel_id' => $hostel, 'student_id' => $student, 'visitor_name' => 'HST-V'], ['in_at' => '2026-10-02 10:00:00'])->id);
    }

    private function seedHostelBazar(array $t): int
    {
        $hostel = $this->seedHostel($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\HostelMessBazar::firstOrCreate(['hostel_id' => $hostel, 'note' => 'HST-B'], ['date' => '2026-10-02', 'amount' => '500.00'])->id);
    }

    private function seedHostelMessBill(array $t): int
    {
        $hostel = $this->seedHostel($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($hostel, $student) {
            $m = \App\Models\HostelMessMonth::firstOrCreate(['hostel_id' => $hostel, 'month' => '2026-09'], ['mode' => 'fixed_monthly', 'closed_at' => now()]);
            return \App\Models\HostelMessBill::firstOrCreate(['mess_month_id' => $m->id, 'student_id' => $student], ['amount' => '2000.00'])->id;
        });
    }

    private function seedHostelAllocation(array $t): int
    {
        $hostel = $this->seedHostel($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($hostel, $student) {
            $room = \App\Models\HostelRoom::firstOrCreate(['hostel_id' => $hostel, 'room_number' => 'HST-1'], ['capacity' => 4]);
            return \App\Models\HostelAllocation::firstOrCreate(['student_id' => $student, 'room_id' => $room->id], ['check_in_date' => '2026-10-01', 'status' => 'active'])->id;
        });
    }

    private function seedOnlineClass(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($t, $student) {
            $program = \App\Models\Enrollment::where('student_id', $student)->value('program_id') ?? \App\Models\Program::create(['name' => 'OCL-P'])->id;
            $teacher = \App\Models\Teacher::value('id') ?? \App\Models\Teacher::create(['user_id' => \App\Models\User::where('institution_id', $t['institution']->id)->value('id'), 'employee_id' => 'OCL-T', 'status' => 'active'])->id;
            return \App\Models\OnlineClass::firstOrCreate(['title' => 'OCL-C'], ['teacher_id' => $teacher, 'program_id' => $program, 'meeting_link' => 'https://meet.example.test/x', 'scheduled_at' => '2030-01-01 10:00:00'])->id;
        });
    }

    private function seedVehicle(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\Vehicle::firstOrCreate(['number_plate' => 'TRN-V'], ['name' => 'Bus', 'capacity' => 30])->id);
    }

    private function seedRoute(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\TransportRoute::firstOrCreate(['name' => 'TRN-R'], ['monthly_fee' => '500.00'])->id);
    }

    private function seedStop(array $t): int
    {
        $route = $this->seedRoute($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\RouteStop::firstOrCreate(['route_id' => $route, 'stop_name' => 'TRN-S'], ['sequence' => 1])->id);
    }

    private function seedSyllabusUnit(array $t): int
    {
        return Tenancy::as($t['institution'], function () {
            $p = \App\Models\Program::firstOrCreate(['name' => 'SYL-P']);
            $sub = \App\Models\Subject::firstOrCreate(['program_id' => $p->id, 'name' => 'SYL-S']);
            return \App\Models\SyllabusUnit::firstOrCreate(['program_id' => $p->id, 'subject_id' => $sub->id, 'title' => 'Unit'])->id;
        });
    }

    private function seedLessonPlan(array $t): int
    {
        $teacher = $this->seedTeacher($t);
        return Tenancy::as($t['institution'], function () use ($teacher) {
            $p = \App\Models\Program::firstOrCreate(['name' => 'SYL-P']);
            $sub = \App\Models\Subject::firstOrCreate(['program_id' => $p->id, 'name' => 'SYL-S']);
            return \App\Models\LessonPlan::firstOrCreate(['subject_id' => $sub->id, 'teacher_id' => $teacher, 'planned_date' => '2026-10-01'])->id;
        });
    }

    private function seedRiskFlag(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\RiskFlag::firstOrCreate(['student_id' => $student, 'kind' => 'combined', 'computed_on' => '2026-11-05'], ['level' => 'high', 'details' => []])->id);
    }

    private function seedHifz(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\HifzRecord::create(['student_id' => $student, 'record_date' => '2026-11-01', 'kind' => 'sabaq', 'from_surah' => 1, 'from_ayah' => 1, 'to_surah' => 1, 'to_ayah' => 7])->id);
    }

    private function seedEvent(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\InstitutionEvent::create(['title' => 'E', 'type' => 'sports', 'event_date' => '2026-12-20'])->id);
    }

    private function seedHoliday(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\Holiday::create(['title' => 'H', 'date' => '2026-12-' . str_pad((string) random_int(1, 28), 2, '0', STR_PAD_LEFT)])->id);
    }

    private function seedHomework(array $t): int
    {
        $teacherUser = $this->seedTeacherUser($t);
        return Tenancy::as($t['institution'], function () use ($teacherUser) {
            $teacher = \App\Models\Teacher::where('user_id', $teacherUser)->first() ?? \App\Models\Teacher::create(['user_id' => $teacherUser, 'employee_id' => 'HW-' . $teacherUser]);
            $p = \App\Models\Program::create(['name' => 'HW P']);
            $sub = \App\Models\Subject::create(['program_id' => $p->id, 'name' => 'HW S', 'full_marks' => 100, 'pass_marks' => 33]);
            return \App\Models\Homework::create(['teacher_id' => $teacher->id, 'program_id' => $p->id, 'subject_id' => $sub->id, 'title' => 'T'])->id;
        });
    }

    private function seedInstallmentPlan(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($student) {
            $cat = \App\Models\FeeCategory::value('id') ?? \App\Models\FeeCategory::create(['name' => 'Admission', 'frequency' => 'once', 'amount' => '1000'])->id;
            $plan = \App\Models\FeeInstallmentPlan::create(['student_id' => $student, 'fee_category_id' => $cat, 'total_amount' => '1000.00', 'installments' => 2, 'due_key' => '1:' . $cat . ':once']);
            \App\Models\FeeInstallment::create(['plan_id' => $plan->id, 'installment_no' => 1, 'amount' => '500.00', 'due_date' => now()->addMonth()->toDateString(), 'status' => 'pending']);
            return $plan->id;
        });
    }

    private function seedLetter(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => app(\App\Services\Documents\LetterService::class)->issue(['subject' => 'S', 'recipient' => 'R', 'body' => 'B'], $t['admin']->id)->id);
    }

    private function seedCertificate(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\Certificate::create(['student_id' => $student, 'type' => 'merit', 'title' => 'T', 'certificate_no' => 'CERT-T-' . $student . '-' . random_int(1000, 9999),
            'issued_date' => now()->toDateString(), 'issued_by' => $t['admin']->id])->id);
    }

    private function seedTc(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\TcCertificate::create(['student_id' => $student, 'tc_number' => 'TC-T-' . $student . '-' . uniqid(), 'issued_date' => now()->toDateString(), 'issued_by' => $t['admin']->id])->id);
    }

    private function seedCycle(array $t, string $status = 'draft'): int
    {
        return Tenancy::as($t['institution'], function () use ($status) {
            $p = \App\Models\Program::value('id') ?? \App\Models\Program::create(['name' => 'Cycle program'])->id;
            return \App\Models\AdmissionCycle::create(['name' => 'C', 'program_id' => $p, 'seats' => 5, 'apply_from' => '2026-01-01', 'apply_until' => '2026-12-31',
                'rule' => ['mode' => 'merit'], 'status' => $status])->id;
        });
    }

    private function seedLeadPayment(array $t): int
    {
        $lead = $this->seedLead($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\LeadPayment::create(['lead_id' => $lead, 'method' => 'cash', 'amount' => '100.00', 'receipt_no' => 'APP-T-' . $lead, 'paid_at' => now()])->id);
    }

    private function seedPendingSms(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\SmsLog::create(['to_phone' => '01711000010', 'message' => 'x', 'status' => 'pending',
            'event_key' => 'fee_paid', 'segments' => 1, 'encoding' => 'gsm', 'cost' => '0.00'])->id);
    }

    private function seedLead(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\AdmissionLead::value('id') ?? \App\Models\AdmissionLead::create(['name' => 'Lead', 'phone' => '01711000009', 'status' => 'new'])->id);
    }

    /** D197 AAD.5: one fixed routine block of the tenant */
    private function seedRoutineBlock(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\RoutineBlock::value('id') ?? \App\Models\RoutineBlock::create(['start_time' => '10:30', 'end_time' => '10:45', 'kind' => 'break'])->id);
    }

    /** D197 AAD.3: one pending leave request of the tenant's student */
    private function seedLeave(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => \App\Models\StudentLeaveRequest::value('id') ?? \App\Models\StudentLeaveRequest::create(['student_id' => $student,
            'from_date' => now()->toDateString(), 'to_date' => now()->toDateString(), 'total_days' => 1, 'status' => 'pending'])->id);
    }

    /** D197 AAD.2: one draft result sheet on the tenant's exam */
    private function seedResultSheet(array $t): int
    {
        $exam = $this->seedExam($t);
        return Tenancy::as($t['institution'], function () use ($exam) {
            if ($id = \App\Models\ResultSheet::value('id')) return $id;
            $e = \App\Models\Exam::find($exam);
            return \App\Models\ResultSheet::create(['program_id' => $e->program_id, 'name' => 'Final', 'rule' => ['components' => [['exam_id' => $e->id, 'weight' => 100]],
                'absent_policy' => 'zero', 'missing_subject_policy' => 'skip_redistribute', 'pass_rule' => 'every_subject', 'pass_percent' => 33], 'status' => 'draft', 'version' => 1])->id;
        });
    }

    /** D193 SUP.1: one support ticket of the tenant */
    private function seedTicket(array $t): int
    {
        return Tenancy::as($t['institution'], function () use ($t) {
            if ($id = \App\Models\SupportTicket::value('id')) return $id;
            return \App\Models\SupportTicket::create(['ticket_no' => 'TKT-T-' . $t['institution']->id, 'subject' => 'S', 'category' => 'general', 'priority' => 'normal', 'status' => 'open', 'created_by' => $t['admin']->id])->id;
        });
    }

    /** D193 RTN.1: one routine slot of the tenant's student's program */
    private function seedRoutine(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($student) {
            if ($id = \App\Models\Routine::value('id')) return $id;
            $program = \App\Models\Enrollment::where('student_id', $student)->value('program_id');
            $subject = \App\Models\Subject::firstOrCreate(['program_id' => $program, 'name' => 'Routine subject']);
            $teacher = \App\Models\Teacher::create(['employee_id' => 'RTN-T', 'status' => 'active']);
            return \App\Models\Routine::create(['program_id' => $program, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'day_of_week' => 'sun', 'start_time' => '09:00', 'end_time' => '09:45'])->id;
        });
    }

    /** A student (named after the tenant's marker) in a batch with a monthly fee - created once per tenant */
    private function seedExam(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($student) {
            if ($id = \App\Models\Exam::value('id')) return $id;
            $program = \App\Models\Enrollment::where('student_id', $student)->value('program_id');
            \App\Models\Subject::create(['program_id' => $program, 'name' => 'Subject']);
            return app(\App\Services\ExamService::class)->create(['name' => 'Exam', 'program_id' => $program, 'exam_type' => 'term', 'academic_year' => 2026])->id;
        });
    }

    private function seedResult(array $t): int
    {
        $exam = $this->seedExam($t);
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($exam, $student) {
            if ($id = \App\Models\Result::value('id')) return $id;
            $es = \App\Models\ExamSubject::where('exam_id', $exam)->first();
            app(\App\Services\ResultService::class)->bulkSaveMarks(\App\Models\Exam::find($exam), $es->subject_id, [['student_id' => $student, 'marks_obtained' => 50]]);
            return \App\Models\Result::value('id');
        });
    }

    private function seedStudent(array $t): int
    {
        return Tenancy::as($t['institution'], function () use ($t) {
            $slug = $t['institution']->slug;
            if ($id = Student::where('student_id', 'like', 'ISO%')->value('id')) return $id;
            \Illuminate\Support\Facades\Queue::fake();
            FeeCategory::create(['name' => "fee {$slug}", 'amount' => 100, 'frequency' => 'monthly']);
            $batch = Batch::create(['program_id' => Program::create(['name' => "program {$slug}"])->id, 'name' => "batch {$slug}"]);
            return app(StudentService::class)->create(['name' => "student {$slug}", 'student_id' => 'ISO' . $t['institution']->id, 'guardian_phone' => '01711111111'], $batch)->id;
        });
    }

    /** The tenant's first row of a model (seedStudent made a program and a batch) */
    private function rowOf(array $t, string $model): ?int
    {
        $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => $model::value('id'));
    }

    private function seedSubject(array $t): int
    {
        $this->seedStudent($t);
        return Tenancy::as($t['institution'], fn () => Subject::value('id')
            ?? Subject::create(['program_id' => Program::value('id'), 'name' => "subject {$t['institution']->slug}"])->id);
    }

    /** A teacher row (with no login, so no other tenant gains a session) */
    private function seedTeacher(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => Teacher::value('id') ?? Teacher::create(['employee_id' => 'ISO-T'])->id);
    }

    private function seedAttendance(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($student) {
            $e = \App\Models\Enrollment::where('student_id', $student)->first();
            return \App\Models\Attendance::value('id') ?? \App\Models\Attendance::create(['student_id' => $student, 'batch_id' => $e->batch_id,
                'program_id' => $e->program_id, 'date' => now()->toDateString(), 'status' => 'present'])->id;
        });
    }

    private function seedPaper(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\QbPaper::value('id')
            ?? \App\Models\QbPaper::create(['created_by' => $t['admin']->id, 'title' => 'Paper', 'status' => 'draft'])->id);
    }

    private function seedOmrScan(array $t): int   // D127
    {
        return Tenancy::as($t['institution'], function () use ($t) {
            $paper = $this->seedPaper($t);
            $form = \App\Models\QbOmrForm::firstOrCreate(['qb_paper_id' => $paper], ['code' => 'ISO' . $t['institution']->id, 'settings_json' => []]);
            return \App\Models\QbOmrScan::create(['qb_omr_form_id' => $form->id, 'layout_version' => 1, 'answers_json' => [], 'answered_count' => 0, 'status' => 'needs_review', 'source' => 'upload'])->id;
        });
    }

    private function seedQuestionComment(array $t): int   // D387 QBL.3
    {
        $subject = \App\Models\QbSubject::create(['name_bn' => 'ব', 'name_en' => 'S']);
        $question = \App\Models\QbQuestion::create(['qb_subject_id' => $subject->id, 'qb_chapter_id' => \App\Models\QbChapter::create(['qb_subject_id' => $subject->id, 'name_bn' => '১', 'name_en' => '1'])->id,
            'qb_question_type_id' => \App\Models\QbQuestionType::firstOrCreate(['slug' => 'mcq'], ['name_bn' => 'ব', 'name_en' => 'MCQ', 'family' => 'mcq'])->id, 'question_text' => 'Q', 'status' => 'published', 'created_by' => $t['admin']->id]);
        return Tenancy::as($t['institution'], fn () => \App\Models\QbQuestionComment::create(['user_id' => $t['admin']->id, 'qb_question_id' => $question->id, 'author_role' => 'teacher', 'body' => 'x'])->id);
    }

    private function seedPaperFolder(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\QbPaperFolder::value('id')
            ?? \App\Models\QbPaperFolder::create(['created_by' => $t['admin']->id, 'name' => 'Folder'])->id);
    }

    private function seedImport(array $t): int
    {
        return Tenancy::as($t['institution'], fn () => \App\Models\ImportJob::value('id')
            ?? \App\Models\ImportJob::create(['kind' => 'students', 'status' => 'uploaded', 'file_path' => 'none', 'summary' => ['headers' => ['name']]])->id);
    }

    /** One receipt line of the tenant's student (collected once) */
    private function seedReceipt(array $t): int
    {
        $student = $this->seedStudent($t);
        return Tenancy::as($t['institution'], function () use ($student) {
            if ($id = FeePayment::value('id')) return $id;
            $fees = app(FeeService::class);
            $s = Student::findOrFail($student);
            return $fees->collect($s, [['key' => $fees->dueLines($s)->first()['key']]])->first()->id;
        });
    }

    /** @return RouteDef[] the routes that only run on a tenant host */
    private function tenantRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RouteDef $r) => in_array('tenant', $r->gatherMiddleware(), true)));
    }

    private static function key(RouteDef $r, string $method): string { return "{$method} {$r->uri()}"; }

    public function test_the_framework_has_two_tenants_of_each_type_and_finds_the_tenant_routes(): void
    {
        $this->assertSame(array_merge(...array_map(fn ($t) => [$t, $t], self::TYPES)), array_values(array_map(fn ($t) => $t['institution']->institution_type, $this->tenants)));
        $this->assertNotEmpty($this->tenantRoutes());
        $this->assertNotContains('GET api/v1/bootstrap', array_map(fn ($r) => self::key($r, 'GET'), $this->tenantRoutes()), 'any-host routes are not tenant routes');
    }

    public function test_every_tenant_list_endpoint_returns_only_the_callers_own_rows(): void
    {
        $lists = array_filter($this->tenantRoutes(), fn (RouteDef $r) => in_array('GET', $r->methods(), true) && !str_contains($r->uri(), '{'));
        $this->assertNotEmpty($lists);

        foreach ($this->tenants as $slug => $me) {
            $others = array_diff(array_keys($this->tenants), [$slug]);
            foreach ($lists as $route) {
                $path = substr($route->uri(), strlen('api/v1/'));
                $res = $this->api('GET', $this->hostOf($me['institution']), $path, $me['admin']);
                $where = "{$slug} GET {$path}";
                $this->assertLessThan(500, $res->status(), $where);
                if ($res->status() !== 200) continue;   // a feature or module this type does not have: nothing leaks either way
                foreach ($others as $other) $this->assertStringNotContainsString($other, $res->getContent(), "{$where} leaked {$other}");
                foreach (self::institutionIds($res->json()) as $id) $this->assertSame($me['institution']->id, $id, "{$where} returned institution_id {$id}");
            }
        }
    }

    public function test_every_tenant_route_with_an_id_refuses_another_tenants_row(): void
    {
        config(['auth_policy.api_per_minute' => 100000]);   // one user sweeps every route within seconds; the limit itself: ApiRateLimitTest
        $byId = [];
        foreach ($this->tenantRoutes() as $route) {
            if (!str_contains($route->uri(), '{')) continue;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) $byId[self::key($route, $method)] = true;
        }
        $this->assertSame([], array_keys(array_diff_key($byId, $this->foreignIds())), 'add these routes to foreignIds()');

        $me = $this->tenants['isoschoola'];
        // D107, D214: donations and hifz are opt-in; switch them on for the caller so the tenant boundary (404), not the module gate (403), answers
        $me['institution']->forceFill(['settings' => array_replace($me['institution']->fresh()->settings ?? [], ['opt_in_modules' => config('institution_types.opt_in')])])->save();   // D214: hifz too
        $me['institution']->forceFill(['enabled_modules' => array_replace($me['institution']->fresh()->enabled_modules ?? [], ['custom_domain' => true])])->save();   // D270 CDM.1: the domain routes' flag
        foreach (array_filter($this->foreignIds()) as $key => $make) {
            [$method, $uri] = explode(' ', $key, 2);
            foreach ($this->tenants as $slug => $other) {
                if ($slug === 'isoschoola') continue;
                $id = $make($other);
                $this->assertNotNull($id, "{$key}: no row seeded for {$slug}");
                if ($key === 'PUT api/v1/admin/department-memberships/{id}/duties') {
                    $this->api($method, $this->hostOf($me['institution']), 'admin/department-memberships/'.$id.'/duties', $me['admin'], ['duty_ids' => []])->assertNotFound();
                    continue;
                }
                if ($id instanceof \App\Models\DepartmentMembership) {
                    $path = str_replace('{department}', (string) $id->department_id, substr($uri, strlen('api/v1/')));
                    $this->api($method, $this->hostOf($me['institution']), $path, $me['admin'], ['user_id' => $id->user_id])->assertNotFound();
                    continue;
                }
                if ($id instanceof \App\Models\DepartmentDuty) {
                    $path = str_replace(['{department}', '{duty}'], [(string) $id->department_id, (string) $id->id], substr($uri, strlen('api/v1/')));
                    $this->api($method, $this->hostOf($me['institution']), $path, $me['admin'], ['code' => 'VALID', 'name' => 'Valid fixture', 'permission_keys' => ['staff.dashboard.accountant']])->assertNotFound();
                    continue;
                }
                $path = str_replace(['{id}', '{code}'], (string) $id, substr($uri, strlen('api/v1/')));
                if (str_starts_with($uri, 'api/v1/hr/people/')) $path = str_replace('{type}', 'staff', $path);
                if ($uri === 'POST api/v1/hr/advances/{id}/{action}') $path = str_replace('{action}', 'approve', $path);
                if ($uri === 'POST api/v1/hr/payroll-runs/{id}/{action}') $path = str_replace('{action}', 'review', $path);
                if (str_contains($uri, 'api/v1/hr/final-settlement/') || str_contains($uri, 'api/v1/hr/pf/')) $path = str_replace('{type}', 'staff', $path);
                if ($uri === 'GET api/v1/hr/payroll-runs/{id}/{file}') $path = str_replace('{file}', 'disbursement.csv', $path);
                if (str_contains($uri, 'api/v1/accounting/')) $path = str_replace(['{account_id}', '{action}'], [(string) $id, str_contains($uri, 'vouchers') ? 'post' : 'match'], $path);
                \Illuminate\Support\Facades\Cache::flush();   // D209 ACY.3/4: route rate limits (public 60/min, result-sms 5/min) are not the tenant check
                $this->api($method, $this->hostOf($me['institution']), $path, $me['admin'])->assertNotFound();
            }
        }
        $this->assertSame(7, User::whereKeyNot($me['admin']->id)->whereHas('tokens')->count(), 'no other tenant lost a session');
    }

    private static function institutionIds(mixed $json): array
    {
        if (!is_array($json)) return [];
        $ids = [];
        foreach ($json as $k => $v) {
            if ($k === 'institution_id' && $v !== null) $ids[] = (int) $v;
            elseif (is_array($v)) array_push($ids, ...self::institutionIds($v));
        }
        return $ids;
    }

    /** D300 AY.2: an academic year of the other institution */
    private function foreignYear(array $other): int
    {
        return Tenancy::as($other['institution'], fn () => \App\Models\AcademicYear::create(['name' => 'Y'.uniqid(), 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'])->id);
    }
}
