<?php

namespace Tests\Feature\Notifications;

use App\Support\NoticeCatalog;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

// D365 (4d): every audited action says who is told, or why nobody is. Names written whole in the code are found here; a name put
// together at run time is caught by tests/TestCase.php when a test makes that audit row.
class NoticeCatalogTest extends TestCase
{
    public function test_every_audited_action_is_in_the_catalogue(): void
    {
        $missing = [];
        $seen = 0;
        foreach (File::allFiles(app_path()) as $file) {
            $code = $file->getContents();
            if (!preg_match('/AuditLog|->audit\(/', $code)) continue;
            preg_match_all("/(?:AuditLog::record\(|audit\(|'action' ?=> ?)\s*'([a-z][a-z_-]*(?:\.[a-z_-]+)+)'\s*[,\])]/", $code, $m);
            foreach (array_unique($m[1]) as $action) {
                $seen++;
                if (NoticeCatalog::find($action) === null) $missing[] = "{$action} ({$file->getRelativePathname()})";
            }
        }
        $this->assertGreaterThan(280, $seen, 'the search itself still finds the actions');
        $this->assertSame([], $missing, 'say in App\Support\NoticeCatalog who is told, or why nobody is');
    }

    public function test_the_catalogue_is_well_formed(): void
    {
        $names = array_merge(array_keys(NoticeCatalog::TOLD), ...array_values(NoticeCatalog::NONE));
        $this->assertSame([], array_values(array_diff_assoc($names, array_unique($names))), 'one line for each action');
        foreach (NoticeCatalog::TOLD + NoticeCatalog::UNAUDITED as $name => [$task, $who]) {
            $this->assertContains($task, ['now', 'BELL.1', 'BELL.3', 'PUSH.3'], $name);
            $this->assertNotSame('', $who, $name);
        }
        $this->assertNull(NoticeCatalog::find('no.such_action'));
    }
}
