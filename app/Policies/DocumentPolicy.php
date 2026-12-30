<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Policy Decision Point (PDP) for Academic Documents.
 */
class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    public function view(User $user, Document $document): Response
    {
        if ($user->isAdmin() || $document->user_id === $user->id) {
            return Response::allow();
        }

        return Response::deny('You are not authorized to access this document.');
    }

    public function download(User $user, Document $document): Response
    {
        if ($user->isAdmin() || $document->user_id === $user->id) {
            return Response::allow();
        }

        return Response::deny('You are not authorized to download this document.');
    }
}
