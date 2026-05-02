<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\CommentModerationLog;
use App\Models\Conference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommentController extends Controller
{
    public function index(Request $request, string $conferenceId): JsonResponse
    {
        $conference = Conference::published()->find($conferenceId);

        if (!$conference) {
            return response()->json(['error' => 'Conference not found'], 404);
        }

        $perPage = $request->input('per_page', 20);

        $comments = $conference->comments()
            ->with('user:id,name,avatar_url')
            ->active()
            ->orderBy('created_at', 'asc')
            ->paginate($perPage);

        return response()->json([
            'data' => $comments->map(function ($comment) {
                return [
                    'id' => $comment->id,
                    'user' => [
                        'id' => $comment->user->id,
                        'name' => $comment->user->name,
                        'avatar_url' => $comment->user->avatar_url,
                    ],
                    'content' => $comment->content,
                    'edited' => $comment->edited_at !== null,
                    'edited_at' => $comment->edited_at?->toIso8601String(),
                    'created_at' => $comment->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'current_page' => $comments->currentPage(),
                'last_page' => $comments->lastPage(),
                'per_page' => $comments->perPage(),
                'total' => $comments->total(),
            ],
        ]);
    }

    public function store(Request $request, string $conferenceId): JsonResponse
    {
        $conference = Conference::published()->find($conferenceId);

        if (!$conference) {
            return response()->json(['error' => 'Conference not found'], 404);
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        // Sanitize: strip all HTML tags AND escape special characters
        $cleanContent = strip_tags($validated['content']);
        $cleanContent = htmlspecialchars($cleanContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Additional safety: remove any remaining suspicious patterns
        $cleanContent = preg_replace('/javascript:/i', '', $cleanContent);
        $cleanContent = preg_replace('/data:/i', '', $cleanContent);
        $cleanContent = preg_replace('/vbscript:/i', '', $cleanContent);
        $cleanContent = preg_replace('/on\w+\s*=/i', '', $cleanContent);

        $comment = Comment::create([
            'content' => $cleanContent,
            'conference_id' => $conference->id,
            'user_id' => $request->user()->id,
        ]);

        $comment->load('user:id,name,avatar_url');

        return response()->json([
            'data' => [
                'id' => $comment->id,
                'user' => [
                    'id' => $comment->user->id,
                    'name' => $comment->user->name,
                    'avatar_url' => $comment->user->avatar_url,
                ],
                'content' => $comment->content,
                'edited' => false,
                'created_at' => $comment->created_at->toIso8601String(),
            ],
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $comment = Comment::with('conference')->find($id);

        if (!$comment || $comment->is_deleted) {
            return response()->json(['error' => 'Comment not found'], 404);
        }

        if (!$comment->canBeEditedBy($request->user()) && !$comment->canBeModeratedBy($request->user())) {
            return response()->json(['error' => 'Comment can no longer be edited'], 403);
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        // Sanitize: strip all HTML tags AND escape special characters
        $cleanContent = strip_tags($validated['content']);
        $cleanContent = htmlspecialchars($cleanContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Additional safety: remove any remaining suspicious patterns
        $cleanContent = preg_replace('/javascript:/i', '', $cleanContent);
        $cleanContent = preg_replace('/data:/i', '', $cleanContent);
        $cleanContent = preg_replace('/vbscript:/i', '', $cleanContent);
        $cleanContent = preg_replace('/on\w+\s*=/i', '', $cleanContent);

        $previousContent = $comment->content;
        $isAdminAction = $comment->canBeModeratedBy($request->user());

        $comment->content = $cleanContent;
        $comment->edited_at = now();
        $comment->edit_count = $comment->edit_count + 1;
        $comment->save();

        // Log admin moderation
        if ($isAdminAction) {
            CommentModerationLog::create([
                'comment_id' => $comment->id,
                'action' => 'edited',
                'performed_by' => $request->user()->id,
                'previous_content' => $previousContent,
            ]);
        }

        $comment->load('user:id,name,avatar_url');

        return response()->json([
            'data' => [
                'id' => $comment->id,
                'user' => [
                    'id' => $comment->user->id,
                    'name' => $comment->user->name,
                    'avatar_url' => $comment->user->avatar_url,
                ],
                'content' => $comment->content,
                'edited' => true,
                'edited_at' => $comment->edited_at->toIso8601String(),
                'created_at' => $comment->created_at->toIso8601String(),
            ],
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $comment = Comment::find($id);

        if (!$comment || $comment->is_deleted) {
            return response()->json(['error' => 'Comment not found'], 404);
        }

        $isAdminAction = $comment->canBeModeratedBy($request->user());

        if (!$comment->canBeDeletedBy($request->user())) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $comment->is_deleted = true;
        $comment->deleted_at = now();
        $comment->deleted_by = $request->user()->id;
        $comment->save();

        // Log admin moderation
        if ($isAdminAction && $comment->deleted_by) {
            CommentModerationLog::create([
                'comment_id' => $comment->id,
                'action' => 'deleted',
                'performed_by' => $comment->deleted_by,
            ]);
        }

        return response()->json(null, 204);
    }
}
