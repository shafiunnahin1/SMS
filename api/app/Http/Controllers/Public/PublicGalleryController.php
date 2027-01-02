<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\{GalleryAlbum, GalleryItem};
use App\Services\PublicSite\PublicSiteService;
use App\Support\GalleryImage;

// D364 GAL.1: the public gallery (no login) - public albums that hold photos, and the newest photos for the home page; 404 while the
// site is switched off or the album is hidden
class PublicGalleryController extends Controller
{
    private const LATEST = 5;

    public function __construct(private PublicSiteService $site) {}

    public function index()
    {
        $this->open();
        $albums = GalleryAlbum::where('is_public', true)->has('items')->withCount('items')->orderBy('sort_order')->orderByDesc('id')->get();
        $covers = GalleryItem::whereIn('album_id', $albums->modelKeys())->orderBy('sort_order')->orderBy('id')->get(['id', 'album_id', 'file_path'])->unique('album_id')->keyBy('album_id');
        $latest = GalleryItem::whereIn('album_id', $albums->modelKeys())->orderByDesc('id')->limit(self::LATEST)->get();
        return response()->json(['success' => true, 'data' => [
            'albums' => $albums->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'description' => $a->description, 'count' => $a->items_count,
                'cover_url' => GalleryImage::urls($covers[$a->id]->file_path)['thumb_url']])->values(),
            'latest' => $latest->map(fn ($i) => $this->item($i) + ['album_id' => $i->album_id])->values(),
        ]]);
    }

    public function show(int $id)
    {
        $this->open();
        $a = GalleryAlbum::where('is_public', true)->with('items')->findOrFail($id);
        return response()->json(['success' => true, 'data' => ['id' => $a->id, 'title' => $a->title, 'description' => $a->description,
            'items' => $a->items->map(fn ($i) => $this->item($i))->values()]]);
    }

    private function open(): void
    {
        abort_unless($this->site->settings(app('currentInstitution'))['enabled'], 404);
    }

    private function item(GalleryItem $i): array
    {
        return ['id' => $i->id, 'caption' => $i->caption] + GalleryImage::urls($i->file_path);
    }
}
