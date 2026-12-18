<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    protected $fillable = [
        'parent_id', 'name', 'description', 'image', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Category $category) {
            $category->slug = static::uniqueSlug($category->name);
        });

        static::updating(function (Category $category) {
            if ($category->isDirty('name')) {
                $category->slug = static::uniqueSlug($category->name, $category->id);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function activeChildren(): HasMany
    {
        return $this->children()->where('is_active', true);
    }

    public function activeChildrenRecursive(): HasMany
    {
        return $this->activeChildren()->with('activeChildrenRecursive');
    }

    public function scopeActive($query)
    {
        return $query->whereIntegerInRaw('categories.id', static::visibleIds());
    }

    /** @return list<int> */
    public static function visibleIds(): array
    {
        $attributes = request()->attributes;
        if (! $attributes->has('catalog.visible_categories')) {
            $children = static::query()->where('is_active', true)->get(['id', 'parent_id'])->groupBy('parent_id');
            $queue = $children->get('', collect())->pluck('id')->all();
            $visible = [];
            while ($queue) {
                $id = array_pop($queue);
                $visible[$id] = true;
                foreach ($children->get($id, []) as $child) {
                    $queue[] = $child->id;
                }
            }
            $attributes->set('catalog.visible_categories', $visible);
        }

        return array_keys($attributes->get('catalog.visible_categories'));
    }

    public function isVisible(): bool
    {
        return $this->is_active && in_array($this->id, static::visibleIds(), true);
    }

    public function descendantIds(): array
    {
        $ids = [];
        $queue = [$this->id];

        while ($queue) {
            $children = static::whereIn('parent_id', $queue)->pluck('id')->all();
            $ids = array_merge($ids, $children);
            $queue = $children;
        }

        return $ids;
    }
}
