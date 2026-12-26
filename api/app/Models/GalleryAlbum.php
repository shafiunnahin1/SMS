<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// D364 GAL.1: an album of the public site's photo gallery; a hidden album (and its photos) is never listed publicly
class GalleryAlbum extends Model
{
    use BelongsToInstitution;

    public const MAX_ITEMS = 200;
    public const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'title', 'description', 'is_public', 'sort_order', 'created_by'];
    protected $casts = ['is_public' => 'boolean', 'sort_order' => 'integer'];

    public function items(): HasMany
    {
        return $this->hasMany(GalleryItem::class, 'album_id')->orderBy('sort_order')->orderBy('id');
    }
}
