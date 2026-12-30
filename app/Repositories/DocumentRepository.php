<?php

namespace App\Repositories;

use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Scoped query repository for Documents (Defense-in-Depth against BOLA/IDOR).
 */
class DocumentRepository
{
    /**
     * @return Collection<int, Document>
     */
    public function listScopedForUser(User $user): Collection
    {
        return $this->scopedQueryForUser($user)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Document
    {
        return Document::query()->create($attributes);
    }

    /**
     * @return Builder<Document>
     */
    private function scopedQueryForUser(User $user): Builder
    {
        $query = Document::query();

        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where('user_id', $user->id);
    }
}
