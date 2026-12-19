<?php

namespace Tests\Feature\Imports;

use App\Jobs\RunImportJob;
use App\Models\{AuditLog, Batch, ImportJob, Program, Student};
use App\Services\ImportService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Queue, Storage};
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

// FIX.1 (D337, owner/BUG-import-run-audit-user.md): a run on the queue has no logged-in user; its audit row names the user who
// started the import, the job ends done (not failed) and it can still be rolled back.
class QueuedImportAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_queued_run_is_done_audited_by_its_starter_and_can_be_rolled_back(): void
    {
        Storage::fake('private');
        $i = $this->makeInstitution('impqueue', 'school');
        Tenancy::as($i, fn () => Batch::create(['program_id' => Program::create(['name' => 'Class 6'])->id, 'name' => 'A', 'max_capacity' => 50]));
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([['name', 'guardian_phone', 'batch'], ['A', '01711110001', 'A'], ['B', '01711110002', 'A']], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        (new Xlsx($book))->save($path);
        $file = new UploadedFile($path, 'q.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $id = $this->api('POST', $host, 'imports', $admin, ['kind' => 'students', 'file' => $file])->json('data.id');
        $this->api('PUT', $host, "imports/{$id}/mapping", $admin, ['mapping' => ['name' => 'name', 'guardian_phone' => 'guardian_phone', 'batch' => 'batch']]);
        $this->api('POST', $host, "imports/{$id}/dry-run", $admin);
        Queue::fake([RunImportJob::class]);
        $this->api('POST', $host, "imports/{$id}/run", $admin)->assertOk();
        $pushed = null;
        Queue::assertPushed(RunImportJob::class, function ($j) use (&$pushed) { $pushed = $j; return true; });

        // the worker: no logged-in user
        $this->app->instance('request', new \Illuminate\Http\Request());
        auth()->forgetGuards();
        $this->assertNull(auth()->id());
        Tenancy::as($i, fn () => $pushed->handle(app(ImportService::class)));

        $job = Tenancy::as($i, fn () => ImportJob::find($id));
        $this->assertSame('done', $job->status);
        $this->assertSame(2, Tenancy::as($i, fn () => Student::count()));
        $log = Tenancy::as($i, fn () => AuditLog::where('action', 'import.run')->where('model_id', $id)->first());
        $this->assertNotNull($log);
        $this->assertSame($admin->id, (int) $log->user_id);

        $this->assertNotNull($this->api('GET', $host, "imports/{$id}", $admin)->json('data.rollback_until'));
        $this->api('POST', $host, "imports/{$id}/rollback", $admin)->assertOk()->assertJsonPath('data.status', 'rolled_back');
    }
}
