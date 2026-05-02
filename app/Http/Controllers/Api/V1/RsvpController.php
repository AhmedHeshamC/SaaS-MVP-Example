<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Conference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RsvpController extends Controller
{
    public function store(Request $request, string $conferenceId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:going,interested,not_going'],
        ]);

        $conference = Conference::published()->find($conferenceId);

        if (!$conference) {
            return response()->json(['error' => 'Conference not found'], 404);
        }

        // Check if user already has an RSVP record for this conference
        $existingRsvp = $conference->users()->where('user_id', $request->user()->id)->first();

        if ($existingRsvp) {
            // Update existing RSVP
            $conference->users()->updateExistingPivot($request->user()->id, [
                'rsvp_status' => $validated['status'],
                'updated_at' => now(),
            ]);

            $message = $existingRsvp->pivot->rsvp_status === $validated['status']
                ? 'RSVP status unchanged.'
                : 'RSVP updated successfully.';
        } else {
            // Create new RSVP
            $conference->users()->attach($request->user()->id, [
                'rsvp_status' => $validated['status'],
            ]);

            $message = 'RSVP recorded successfully.';
        }

        // Invalidate RSVP counts cache
        Cache::forget("conference:{$conferenceId}:rsvp-counts");

        return response()->json([
            'data' => [
                'conference_id' => $conference->id,
                'user_id' => $request->user()->id,
                'rsvp_status' => $validated['status'],
                'rsvp_updated_at' => now()->toIso8601String(),
            ],
            'message' => $message,
        ], $existingRsvp ? 200 : 201);
    }

    public function destroy(Request $request, string $conferenceId): JsonResponse
    {
        $conference = Conference::published()->find($conferenceId);

        if (!$conference) {
            return response()->json(['error' => 'Conference not found'], 404);
        }

        $existingRsvp = $conference->users()->where('user_id', $request->user()->id)->first();

        if (!$existingRsvp) {
            return response()->json(['error' => 'RSVP not found'], 404);
        }

        $previousStatus = $existingRsvp->pivot->rsvp_status;

        $conference->users()->detach($request->user()->id);

        // Invalidate RSVP counts cache
        Cache::forget("conference:{$conferenceId}:rsvp-counts");

        return response()->json([
            'message' => 'RSVP cancelled successfully.',
            'previous_status' => $previousStatus,
        ], 204);
    }

    public function counts(Request $request, string $conferenceId): JsonResponse
    {
        // Prevent enumeration by returning zero counts for non-existent conferences
        $conference = Conference::published()->find($conferenceId);

        if (!$conference) {
            return response()->json([
                'data' => [
                    'conference_id' => $conferenceId,
                    'counts' => [
                        'going' => 0,
                        'interested' => 0,
                        'not_going' => 0,
                        'total_responses' => 0,
                    ],
                    'user_rsvp' => null,
                ],
            ]);
        }

        // Cache RSVP counts for 5 minutes
        $counts = Cache::remember("conference:{$conferenceId}:rsvp-counts", 300, function () use ($conference) {
            $rsvps = $conference->users()->get();

            $goingCount = 0;
            $interestedCount = 0;
            $notGoingCount = 0;

            foreach ($rsvps as $user) {
                $status = $user->pivot->rsvp_status;
                if ($status === 'going') $goingCount++;
                elseif ($status === 'interested') $interestedCount++;
                elseif ($status === 'not_going') $notGoingCount++;
            }

            return [
                'going' => $goingCount,
                'interested' => $interestedCount,
                'not_going' => $notGoingCount,
                'total_responses' => $rsvps->count(),
            ];
        });

        // Get current user's RSVP
        $userRsvp = $conference->users()
            ->where('user_id', $request->user()->id)
            ->first()?->pivot->rsvp_status;

        return response()->json([
            'data' => [
                'conference_id' => $conference->id,
                'counts' => $counts,
                'user_rsvp' => $userRsvp,
            ],
        ]);
    }
}
