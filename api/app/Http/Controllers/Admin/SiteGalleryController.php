<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, GalleryAlbum, GalleryItem};
use App\Support\GalleryImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D364 GAL.1 (docs/modules/public-website-plus.md section 1): the admin's photo albums. One photo per request (the page sends several
// one after another). No consent box: what is public is the institution's decision and responsibility (D364). Deleting removes the files.
class SiteGalleryController extends Controller
{
    public function index()
    {
        $rows = GalleryAlbum::with('items')->orderBy('sort_order')->orderByDesc('id')->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($a) => $this->album($a))->values()]);
    }

    public function store(Request $request)
    {
        $v = $request->validate($this->rules(true));
        $a = GalleryAlbum::create($v + ['is_public' => true, 'created_by' => $request->user()->id, 'sort_order' => (int) GalleryAlbum::min('sort_order') - 1]);   // the newest first
        AuditLog::record('site.album_added', $a);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->album($a->load('items'))], 201);
    }

    public function update(Request $request, int $id)
    {
        $a = GalleryAlbum::findOrFail($id);
        $a->update($request->validate($this->rules(false)));
        AuditLog::record('site.album_updated', $a, ['is_public' => $a->is_public]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->album($a->load('items'))]);
    }

    public function destroy(int $id)
    {
        $a = GalleryAlbum::findOrFail($id);
        $paths = DB::transaction(function () use ($a) {
            GalleryAlbum::whereKey($a->id)->lockForUpdate()->first();   // a photo still being uploaded waits and then finds no album
            $paths = $a->items()->pluck('file_path')->all();
            GalleryItem::where('album_id', $a->id)->delete();
            $a->delete();
            return $paths;
        });
        foreach ($paths as $p) GalleryImage::delete($p);
        AuditLog::record('site.album_deleted', $a, ['photos' => count($paths)]);
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    /** PUT /admin/site/albums/order { ids: [...] } */
    public function order(Request $request)
    {
        $this->reorder(GalleryAlbum::query(), $request);
        return $this->index();
    }

    /** POST /admin/site/albums/{id}/items (multipart `photo`, optional `caption`) */
    public function storeItem(Request $request, int $id)
    {
        $a = GalleryAlbum::findOrFail($id);
        $v = $request->validate(['photo' => GalleryImage::RULES, 'caption' => 'nullable|string|max:255']);
        $this->room($a);
        $path = GalleryImage::store($a->institution_id, $request->file('photo'));
        try {
            $item = DB::transaction(function () use ($a, $path, $v) {
                GalleryAlbum::whereKey($a->id)->lockForUpdate()->firstOrFail();
                $this->room($a);
                return GalleryItem::create(['album_id' => $a->id, 'file_path' => $path, 'caption' => $v['caption'] ?? null,
                    'sort_order' => (int) GalleryItem::where('album_id', $a->id)->max('sort_order') + 1]);
            });
        } catch (\Throwable $e) {
            GalleryImage::delete($path);
            throw $e;
        }
        AuditLog::record('site.photo_added', $a, ['item_id' => $item->id]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->item($item)], 201);
    }

    /** PUT /admin/site/albums/{id}/items/order { ids: [...] } */
    public function orderItems(Request $request, int $id)
    {
        $a = GalleryAlbum::findOrFail($id);
        $this->reorder(GalleryItem::where('album_id', $a->id), $request);
        return response()->json(['success' => true, 'data' => $this->album($a->load('items'))]);
    }

    public function updateItem(Request $request, int $id)
    {
        $item = GalleryItem::findOrFail($id);
        $item->update($request->validate(['caption' => 'present|nullable|string|max:255']));
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->item($item)]);
    }

    public function destroyItem(int $id)
    {
        $item = GalleryItem::findOrFail($id);
        $item->delete();
        GalleryImage::delete($item->file_path);
        AuditLog::record('site.photo_deleted', $item, ['album_id' => $item->album_id]);
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    private function rules(bool $new): array
    {
        return ['title' => [$new ? 'required' : 'sometimes', 'required', 'string', 'max:150'], 'description' => 'nullable|string|max:500', 'is_public' => 'sometimes|boolean'];
    }

    private function room(GalleryAlbum $a): void
    {
        if (GalleryItem::where('album_id', $a->id)->count() >= GalleryAlbum::MAX_ITEMS) {
            throw ValidationException::withMessages(['photo' => __('messages.album_full', ['max' => GalleryAlbum::MAX_ITEMS])]);
        }
    }

    /** the given ids take places 1, 2, 3...; an id that is not in the list (another album or institution) is skipped */
    private function reorder(\Illuminate\Database\Eloquent\Builder $rows, Request $request): void
    {
        $ids = $request->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer|distinct'])['ids'];
        $found = $rows->whereKey($ids)->get()->keyBy('id');
        DB::transaction(function () use ($ids, $found) {
            foreach (array_values($ids) as $n => $id) $found->get($id)?->update(['sort_order' => $n + 1]);
        });
    }

    private function album(GalleryAlbum $a): array
    {
        return ['id' => $a->id, 'title' => $a->title, 'description' => $a->description, 'is_public' => $a->is_public, 'max' => GalleryAlbum::MAX_ITEMS,
            'items' => $a->items->map(fn ($i) => $this->item($i))->values()];
    }

    private function item(GalleryItem $i): array
    {
        return ['id' => $i->id, 'caption' => $i->caption] + GalleryImage::urls($i->file_path);
    }
}
