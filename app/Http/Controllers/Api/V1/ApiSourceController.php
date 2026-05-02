<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreApiSourceRequest;
use App\Http\Requests\UpdateApiSourceRequest;
use App\Http\Resources\ApiSourceResource;
use App\Http\Resources\SyncLogResource;
use App\Models\ApiSource;
use App\Models\SyncLog;
use App\Services\SecureHttpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class ApiSourceController extends Controller
{
    public function __construct(
        private SecureHttpClient $httpClient
    ) {
    }

    /**
     * Display a listing of API sources (admin only).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ApiSource::class);

        $sources = QueryBuilder::for(ApiSource::class)
            ->allowedFilters(
                AllowedFilter::exact('is_active'),
                AllowedFilter::partial('name'),
                AllowedFilter::exact('sync_frequency')
            )
            ->allowedSorts(
                AllowedSort::field('name'),
                AllowedSort::field('created_at'),
                AllowedSort::field('last_sync_at')
            )
            ->defaultSort('-created_at')
            ->paginate($request->input('per_page', 15));

        return ApiSourceResource::collection($sources);
    }

    /**
     * Store a newly created API source (admin only).
     */
    public function store(StoreApiSourceRequest $request): JsonResponse
    {
        Gate::authorize('create', ApiSource::class);

        // Additional SSRF validation for URL
        $this->httpClient->validateUrl($request->input('base_url'));

        $source = ApiSource::create([
            'name' => $request->input('name'),
            'base_url' => $request->input('base_url'),
            'auth_type' => $request->input('auth_type'),
            'auth_credentials' => $request->input('auth_credentials'),
            'mapping_config' => $request->input('mapping_config'),
            'sync_frequency' => $request->input('sync_frequency', 'manual'),
            'sync_cron' => $request->input('sync_cron'),
            'sync_timezone' => $request->input('sync_timezone', 'UTC'),
            'is_active' => $request->input('is_active', true),
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'message' => 'API source created successfully',
            'data' => new ApiSourceResource($source),
        ], 201);
    }

    /**
     * Display the specified API source (admin only).
     */
    public function show(ApiSource $apiSource): ApiSourceResource
    {
        Gate::authorize('view', $apiSource);

        return new ApiSourceResource($apiSource);
    }

    /**
     * Update the specified API source (admin only).
     */
    public function update(UpdateApiSourceRequest $request, ApiSource $apiSource): JsonResponse
    {
        Gate::authorize('update', $apiSource);

        // Validate URL if it's being updated
        if ($request->has('base_url')) {
            $this->httpClient->validateUrl($request->input('base_url'));
        }

        $apiSource->update($request->only([
            'name',
            'base_url',
            'auth_type',
            'auth_credentials',
            'mapping_config',
            'sync_frequency',
            'sync_cron',
            'sync_timezone',
            'is_active',
        ]));

        return response()->json([
            'message' => 'API source updated successfully',
            'data' => new ApiSourceResource($apiSource->fresh()),
        ]);
    }

    /**
     * Remove the specified API source (admin only).
     */
    public function destroy(ApiSource $apiSource): JsonResponse
    {
        Gate::authorize('delete', $apiSource);

        $apiSource->delete();

        return response()->json(null, 204);
    }

    /**
     * Trigger a manual sync for an API source (admin only).
     */
    public function sync(Request $request, ApiSource $apiSource): JsonResponse
    {
        Gate::authorize('update', $apiSource);

        // Check if source is active
        if (!$apiSource->is_active) {
            return response()->json([
                'message' => 'Cannot sync inactive API source',
            ], 400);
        }

        // Check if a sync is already running
        $runningSync = SyncLog::where('api_source_id', $apiSource->id)
            ->where('status', 'running')
            ->first();

        if ($runningSync) {
            return response()->json([
                'message' => 'A sync is already running for this source',
                'sync_log_id' => $runningSync->id,
            ], 409);
        }

        // Create a sync log entry
        $syncLog = SyncLog::create([
            'api_source_id' => $apiSource->id,
            'status' => 'running',
            'records_total' => 0,
            'records_processed' => 0,
            'records_created' => 0,
            'records_updated' => 0,
            'records_skipped' => 0,
            'records_failed' => 0,
            'started_at' => now(),
            'triggered_by' => 'manual',
            'triggered_by_user_id' => Auth::id(),
            'metadata' => [
                'initiated_by' => 'admin_manual_trigger',
            ],
        ]);

        // Dispatch the sync job to the queue
        // This will be handled by a background job
        // For now, we'll create a simple sync job
        \App\Jobs\SyncApiSourceJob::dispatch($apiSource, $syncLog);

        return response()->json([
            'message' => 'Sync job dispatched',
            'data' => [
                'sync_log_id' => $syncLog->id,
                'status' => 'running',
            ],
        ], 202);
    }

    /**
     * Get sync logs for an API source (admin only).
     */
    public function syncLogs(Request $request, ApiSource $apiSource): AnonymousResourceCollection
    {
        Gate::authorize('view', $apiSource);

        $logs = QueryBuilder::for(SyncLog::class)
            ->where('api_source_id', $apiSource->id)
            ->allowedFilters(AllowedFilter::exact('status'))
            ->allowedSorts(
                AllowedSort::field('started_at'),
                AllowedSort::field('created_at')
            )
            ->defaultSort('-started_at')
            ->paginate($request->input('per_page', 15));

        return SyncLogResource::collection($logs);
    }

    /**
     * Test the connection to an API source (admin only).
     */
    public function testConnection(Request $request, ApiSource $apiSource): JsonResponse
    {
        Gate::authorize('update', $apiSource);

        try {
            $client = $this->httpClient->createClient();
            $client = $this->httpClient->withAuth(
                $client,
                $apiSource->auth_type,
                $apiSource->auth_credentials ?: []
            );

            // Make a simple GET request to test connectivity
            $response = $client->get($apiSource->base_url);

            return response()->json([
                'message' => 'Connection successful',
                'data' => [
                    'status_code' => $response->status(),
                    'response_time_ms' => $response->handlerStats()['total_time'] ?? null,
                ],
            ]);

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            return response()->json([
                'message' => 'Connection failed',
                'error' => 'Could not connect to the specified URL',
            ], 400);
        } catch (\Illuminate\Http\Client\RequestException $e) {
            return response()->json([
                'message' => 'Connection failed',
                'error' => 'The server returned an error response',
            ], 400);
        } catch (\Exception $e) {
            // Log detailed error for debugging
            \Log::warning('API connection test failed', [
                'api_source_id' => $apiSource->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Connection failed',
                'error' => 'An error occurred while testing the connection',
            ], 400);
        }
    }
}
