<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Conference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConferenceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Validate search parameters with security constraints
        $validated = $request->validate([
            'category_id' => ['nullable', 'uuid', 'exists:categories,id'],
            'search' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9\s\-\.\,\@\+\(\)\_]+$/'],
            'sort_by' => ['nullable', 'in:start_date,title,created_at'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Conference::query()
            ->with('category:id,name,color')
            ->published();

        if (isset($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        if (!empty($validated['search'])) {
            $searchTerm = trim($validated['search']);

            // Reject wildcard-only searches
            if (preg_match('/^[\%]+$/', $searchTerm) || strlen($searchTerm) < 2) {
                return response()->json([
                    'error' => 'Search term must be at least 2 characters and not only wildcards.',
                ], 422);
            }

            // Escape LIKE wildcards to prevent injection
            $searchTerm = str_replace(['%', '_'], ['\\%', '\\_'], $searchTerm);

            $query->where(function ($q) use ($searchTerm) {
                $q->where('title', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('location', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('description', 'LIKE', "%{$searchTerm}%");
            });
        }

        $sortBy = $validated['sort_by'] ?? 'start_date';
        $sortOrder = $validated['sort_order'] ?? 'asc';

        if (in_array($sortBy, ['start_date', 'title', 'created_at'])) {
            $query->orderBy($sortBy, $sortOrder === 'desc' ? 'desc' : 'asc');
        }

        $perPage = $validated['per_page'] ?? 20;
        $conferences = $query->paginate($perPage);

        return response()->json([
            'data' => $conferences->map(function ($conference) {
                return [
                    'id' => $conference->id,
                    'title' => $conference->title,
                    'description' => $conference->description,
                    'location' => $conference->location,
                    'start_date' => $conference->start_date->format('Y-m-d'),
                    'end_date' => $conference->end_date->format('Y-m-d'),
                    'website_url' => $conference->website_url,
                    'category' => $conference->category ? [
                        'id' => $conference->category->id,
                        'name' => $conference->category->name,
                        'color' => $conference->category->color,
                    ] : null,
                    'status' => $conference->status,
                    'is_featured' => $conference->is_featured,
                    'created_at' => $conference->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'current_page' => $conferences->currentPage(),
                'last_page' => $conferences->lastPage(),
                'per_page' => $conferences->perPage(),
                'total' => $conferences->total(),
            ],
            'links' => [
                'first' => $conferences->url(1),
                'last' => $conferences->url($conferences->lastPage()),
                'next' => $conferences->nextPageUrl(),
                'prev' => $conferences->previousPageUrl(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date', 'after:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'website_url' => ['nullable', 'url', 'max:500'],
            'category_id' => ['nullable', 'exists:categories,id'],
        ]);

        $conference = new Conference($validated);
        $conference->status = 'published';
        $conference->created_by = $request->user()->id;
        $conference->save();

        $this->logAuditAction($conference, $request->user(), 'created');

        $conference->load('category:id,name,color');

        return response()->json([
            'data' => $this->formatConference($conference),
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $conference = Conference::with('category:id,name,color,description')
            ->with('creator:id,name,email')
            ->where('id', $id)
            ->where('status', 'published')
            ->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $conference->id,
                'title' => $conference->title,
                'description' => $conference->description,
                'location' => $conference->location,
                'start_date' => $conference->start_date->format('Y-m-d'),
                'end_date' => $conference->end_date->format('Y-m-d'),
                'website_url' => $conference->website_url,
                'category' => $conference->category ? [
                    'id' => $conference->category->id,
                    'name' => $conference->category->name,
                    'color' => $conference->category->color,
                    'description' => $conference->category->description,
                ] : null,
                'status' => $conference->status,
                'is_featured' => $conference->is_featured,
                'creator' => $conference->creator ? [
                    'id' => $conference->creator->id,
                    'name' => $conference->creator->name,
                ] : null,
                'created_at' => $conference->created_at->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $conference = Conference::findOrFail($id);

        if (!$conference->isOwnedBy($request->user())) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'start_date' => ['sometimes', 'date', 'after:today'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
            'website_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'category_id' => ['sometimes', 'nullable', 'exists:categories,id'],
        ]);

        // Only admins can change status - prevent mass assignment
        if ($request->has('status') || $request->has('is_featured')) {
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'error' => 'Only administrators can change status or featured flag',
                ], 403);
            }

            // Admin can change status and is_featured
            if ($request->has('status')) {
                $request->validate(['status' => ['in:draft,published,cancelled']]);
                $conference->status = $request->input('status');
            }
            if ($request->has('is_featured')) {
                $request->validate(['is_featured' => ['boolean']]);
                $conference->is_featured = $request->boolean('is_featured');
            }
        }

        $oldValues = $conference->toArray();
        $conference->fill($validated);
        $conference->save();

        $this->logAuditAction($conference, $request->user(), 'updated', $oldValues);

        $conference->load('category:id,name,color');

        return response()->json([
            'data' => $this->formatConference($conference),
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $conference = Conference::findOrFail($id);

        if (!$conference->isOwnedBy($request->user())) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $this->logAuditAction($conference, $request->user(), 'deleted');

        $conference->delete();

        return response()->json(null, 204);
    }

    public function myConferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'uuid', 'exists:categories,id'],
            'search' => ['nullable', 'string', 'min:1', 'max:100', 'regex:/^[a-zA-Z0-9\s\-\.\,\@\+\(\)\_\%]+$/'],
            'sort_by' => ['nullable', 'in:start_date,title,created_at'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Conference::query()
            ->with('category:id,name,color')
            ->where('created_by', $request->user()->id);

        if (isset($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        if (!empty($validated['search'])) {
            $searchTerm = trim($validated['search']);

            if (preg_match('/^[\%]+$/', $searchTerm) || strlen($searchTerm) < 2) {
                return response()->json([
                    'error' => 'Search term must be at least 2 characters and not only wildcards.',
                ], 422);
            }

            $searchTerm = str_replace(['%', '_'], ['\\%', '\\_'], $searchTerm);
            $query->where(function ($q) use ($searchTerm) {
                $q->where('title', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('location', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('description', 'LIKE', "%{$searchTerm}%");
            });
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortOrder = $validated['sort_order'] ?? 'desc';

        if (in_array($sortBy, ['start_date', 'title', 'created_at'])) {
            $query->orderBy($sortBy, $sortOrder === 'desc' ? 'desc' : 'asc');
        }

        $perPage = $validated['per_page'] ?? 20;
        $conferences = $query->paginate($perPage);

        return response()->json([
            'data' => $conferences->map(function ($conference) {
                return [
                    'id' => $conference->id,
                    'title' => $conference->title,
                    'description' => $conference->description,
                    'location' => $conference->location,
                    'start_date' => $conference->start_date->format('Y-m-d'),
                    'end_date' => $conference->end_date->format('Y-m-d'),
                    'website_url' => $conference->website_url,
                    'category' => $conference->category ? [
                        'id' => $conference->category->id,
                        'name' => $conference->category->name,
                        'color' => $conference->category->color,
                    ] : null,
                    'status' => $conference->status,
                    'rsvp_status' => null, // TODO: Implement with user relationship
                    'created_at' => $conference->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'current_page' => $conferences->currentPage(),
                'last_page' => $conferences->lastPage(),
                'per_page' => $conferences->perPage(),
                'total' => $conferences->total(),
            ],
            'links' => [
                'first' => $conferences->url(1),
                'last' => $conferences->url($conferences->lastPage()),
                'next' => $conferences->nextPageUrl(),
                'prev' => $conferences->previousPageUrl(),
            ],
        ]);
    }

    public function categories(): JsonResponse
    {
        $categories = Category::active()
            ->orderBy('display_order')
            ->get(['id', 'name', 'slug', 'color', 'description']);

        return response()->json([
            'data' => $categories,
        ]);
    }

    private function formatConference(Conference $conference): array
    {
        return [
            'id' => $conference->id,
            'title' => $conference->title,
            'description' => $conference->description,
            'location' => $conference->location,
            'start_date' => $conference->start_date->format('Y-m-d'),
            'end_date' => $conference->end_date->format('Y-m-d'),
            'website_url' => $conference->website_url,
            'category' => $conference->category ? [
                'id' => $conference->category->id,
                'name' => $conference->category->name,
                'color' => $conference->category->color,
            ] : null,
            'status' => $conference->status,
            'rsvp_status' => null, // Will be populated when user joins
            'personal_notes' => null,
            'created_at' => $conference->created_at->toIso8601String(),
            'updated_at' => $conference->updated_at->toIso8601String(),
        ];
    }

    private function logAuditAction(Conference $conference, $user, string $action, array $oldValues = []): void
    {
        $changes = null;
        if ($action === 'updated') {
            // Redact sensitive data from audit logs
            $oldSafe = $this->redactSensitiveFields($oldValues);
            $newSafe = $this->redactSensitiveFields($conference->getAttributes());
            $changes = json_encode([
                'old' => array_intersect_key($oldSafe, array_flip(['title', 'description', 'location', 'start_date', 'end_date', 'status'])),
                'new' => array_intersect_key($newSafe, array_flip(['title', 'description', 'location', 'start_date', 'end_date', 'status'])),
            ]);
        }

        DB::table('conference_audit_logs')->insert([
            'conference_id' => $conference->id,
            'user_id' => $user->id,
            'action' => $action,
            'changes' => $changes,
            'ip_address' => $this->getSecureIpAddress(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    private function redactSensitiveFields(array $data): array
    {
        $redacted = $data;

        // Truncate description to prevent PII exposure in logs
        if (isset($redacted['description']) && is_string($redacted['description'])) {
            if (strlen($redacted['description']) > 100) {
                $redacted['description'] = substr($redacted['description'], 0, 100) . '... [TRUNCATED]';
            }
        }

        return $redacted;
    }

    private function getSecureIpAddress(): string
    {
        $request = request();

        // Get the client IP from the request
        // Laravel's ip() method already handles X-Forwarded-For
        // In production with proper trusted proxy config, this is secure
        $ip = $request->ip();

        // Validate it's a valid IP format
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }

        return '0.0.0.0';
    }
}
