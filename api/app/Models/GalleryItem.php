<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// D364 GAL.1: one gallery photo; the file and its thumbnail are deleted with the row (GalleryImage)
class GalleryItem extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'album_id', 'file_path', 'caption', 'sort_order'];
    protected $casts = ['sort_order' => 'integer'];

    public function album(): BelongsTo
    {
        return $this->belongsTo(GalleryAlbum::class, 'album_id');
    }
}
