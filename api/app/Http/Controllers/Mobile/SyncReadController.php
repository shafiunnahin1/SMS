<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use App\Services\Mobile\{SyncCursor, SyncScope};
use Illuminate\Http\Request;

/**
 * D273 / D276 RM.2 (mobile-app.md section 4): the phone's first load and the change feed. Read-only; rows come from
 * SyncScope (tenant scope + this role's limits) only.
 *
 * snapshot: GET /sync/snapshot[?page=] - one entity at a time, by id (keyset, so rows deleted meanwhile never shift a page).
 *   The first page fixes the start time and every entity's fingerprint; the last page returns the `cursor`.
 * changes:  GET /sync/changes?cursor= - per entity the current id list (the phone drops anything else) and either the rows
 *   changed since the cursor's time or, when the membership fingerprint changed, every row again. An unusable cursor is 410.
 */
class SyncReadController extends Controller
{
    /** Rows written up to this long before the cursor's time are sent again: covers a write in the same second and small clock drift */
    private const OVERLAP_SECONDS = 60;

    public function __construct(private SyncScope $scope, private SyncCursor $cursors) {}

    public function snapshot(Request $request)
    {
        $user = $request->user();
        $entities = $this->scope->entities($user);
        $names = array_keys($entities);

        if ($request->filled('page')) {
            $page = $this->cursors->decode((string) $request->query('page'), $user);
            if (!$page || !is_int($page['e'] ?? null) || !is_int($page['a'] ?? null) || array_keys($page['h']) !== $names) return $this->expired();
        } else {
            $page = ['t' => $this->cursors->dbNow(), 'h' => array_map(fn ($e) => $this->scope->fingerprint($e), $entities), 'e' => 0, 'a' => 0];
        }
        $index = $page['e'];
        if (!$names) {   // a role with nothing on the phone yet: an empty first load that still ends in a cursor
            return response()->json(['success' => true, 'data' => ['entity' => null, 'rows' => [], 'next_page' => null,
                'cursor' => $this->cursors->encode($user, $page['t'], []), 'entities' => []]]);
        }
        if ($index >= count($names)) return $this->expired();

        $entity = $entities[$names[$index]];
        $size = (int) config('mobile.sync.page_size');
        if (isset($entity['computed'])) {   // a computed entity (dues, cash day) is small: all of it on one page
            $rows = collect(($entity['computed'])()); $more = false;
        } else {
            $models = ($entity['query'])()->where($entity['table'] . '.id', '>', $page['a'])
                ->orderBy($entity['table'] . '.id')->limit($size + 1)->get();
            $more = $models->count() > $size;
            $models = $models->take($size);
            $rows = $models->map($entity['row'])->values();
        }

        $next = null; $cursor = null;
        if ($more) {
            $next = $this->cursors->encode($user, $page['t'], $page['h'], ['e' => $index, 'a' => (int) $models->last()->id]);
        } elseif ($index + 1 < count($names)) {
            $next = $this->cursors->encode($user, $page['t'], $page['h'], ['e' => $index + 1, 'a' => 0]);
        } else {
            $cursor = $this->cursors->encode($user, $page['t'], $page['h']);
        }

        return response()->json(['success' => true, 'data' => [
            'entity'    => $names[$index],
            'rows'      => $rows,
            'next_page' => $next,
            'cursor'    => $cursor,
            'entities'  => $names,
        ]]);
    }

    public function changes(Request $request)
    {
        $user = $request->user();
        $cursor = $this->cursors->decode($request->query('cursor'), $user);
        $entities = $this->scope->entities($user);
        if (!$cursor || array_keys($cursor['h']) !== array_keys($entities)) return $this->expired();

        $now = $this->cursors->dbNow();
        $since = SyncCursor::before($cursor['t'], self::OVERLAP_SECONDS);   // MySQL's clock on both sides (ON UPDATE CURRENT_TIMESTAMP)
        // enrollments.updated_at is written by Eloquent in the app's zone: compare it with the app's own time of the cursor
        $sinceApp = Carbon::parse($cursor['at'])->subSeconds(self::OVERLAP_SECONDS)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $hashes = []; $out = [];
        foreach ($entities as $name => $entity) {
            $hashes[$name] = $this->scope->fingerprint($entity);
            $full = $hashes[$name] !== $cursor['h'][$name];
            if (isset($entity['computed'])) {   // content hash: every row again when anything changed, nothing otherwise
                $rows = $full ? array_values(($entity['computed'])()) : [];
            } else {
                $rows = ($entity['query'])()
                    ->when(!$full, fn ($q) => $q->where($entity['table'] . '.updated_at', '>=', ($entity['clock'] ?? 'db') === 'app' ? $sinceApp : $since))
                    ->orderBy($entity['table'] . '.id')->get()->map($entity['row'])->values();
            }
            $out[$name] = ['mode' => $full ? 'full' : 'changed', 'rows' => $rows, 'ids' => $this->scope->ids($entity)];
        }

        return response()->json(['success' => true, 'data' => [
            'entities' => $out,
            'cursor'   => $this->cursors->encode($user, $now, $hashes),
        ]]);
    }

    private function expired()
    {
        return response()->json(['success' => false, 'error' => 'cursor_expired', 'message' => __('errors.cursor_expired')], 410);
    }
}
