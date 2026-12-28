<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberSearchController extends Controller
{
    /** Enough to pick from; the search narrows it down. */
    private const LIMIT = 20;

    /**
     * Members by Username or Display Name, for picking Direct Conversation participants.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:64']]);
        $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim((string) $request->input('q'))));

        $members = Member::query()
            ->whereKeyNot($request->user()?->getAuthIdentifier())
            ->whereNotNull('email_verified_at')
            ->notBanned()
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('username', 'like', $term.'%')
                ->orWhereRaw('lower(display_name) like ?', ['%'.$term.'%'])))
            ->orderBy('display_name')
            ->limit(self::LIMIT)
            ->get();

        return response()->json([
            'members' => $members->map(fn (Member $member): array => $member->only(['id', 'username', 'display_name', 'avatar']))->values()->all(),
        ]);
    }
}
