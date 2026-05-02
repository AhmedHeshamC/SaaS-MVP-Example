<?php

namespace App\Jobs;

use App\Models\ApiSource;
use App\Models\Conference;
use App\Models\SyncConflict;
use App\Models\SyncLog;
use App\Services\SecureHttpClient;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncApiSourceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of unhandled exceptions to allow before failing.
     */
    public int $maxExceptions = 2;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private ApiSource $apiSource,
        private SyncLog $syncLog
    ) {
        $this->onQueue('sync');
    }

    /**
     * Execute the job.
     */
    public function handle(SecureHttpClient $httpClient): void
    {
        $startTime = now();

        try {
            // Update sync log to show we're processing
            $this->syncLog->update(['started_at' => $startTime]);

            // Create HTTP client with auth
            $client = $httpClient->createClient();
            $client = $httpClient->withAuth(
                $client,
                $this->apiSource->auth_type,
                $this->apiSource->auth_credentials ?: []
            );

            // Fetch data from external API
            $response = $client->get($this->apiSource->base_url);

            if (!$response->successful()) {
                throw new Exception("API returned status: {$response->status()}");
            }

            $externalData = $response->json();

            if (!is_array($externalData)) {
                $externalData = [$externalData];
            }

            // Handle nested data structures (common in APIs)
            $events = $this->extractEvents($externalData);

            $this->syncLog->update(['records_total' => count($events)]);

            // Process each event
            foreach ($events as $event) {
                $this->processEvent($event);
            }

            // Mark sync as complete
            $this->syncLog->update([
                'status' => $this->syncLog->records_failed > 0 ? 'partial' : 'success',
                'completed_at' => now(),
            ]);

            // Update the API source's last sync info
            $this->apiSource->update([
                'last_sync_at' => now(),
                'last_sync_status' => $this->syncLog->status,
            ]);

        } catch (Exception $e) {
            Log::error("API sync failed for source {$this->apiSource->id}: " . $e->getMessage());

            $this->syncLog->update([
                'status' => 'failed',
                'completed_at' => now(),
                'errors' => array_merge($this->syncLog->errors ?: [], [$e->getMessage()]),
            ]);

            $this->apiSource->update([
                'last_sync_at' => now(),
                'last_sync_status' => 'failed',
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(Exception $exception): void
    {
        Log::error("Sync job failed for API source {$this->apiSource->id}: " . $exception->getMessage());

        $this->syncLog->update([
            'status' => 'failed',
            'completed_at' => now(),
        ]);
    }

    /**
     * Extract events from API response data.
     */
    private function extractEvents(array $data): array
    {
        // Common API response structures
        if (isset($data['events'])) {
            return $data['events'];
        }

        if (isset($data['data'])) {
            return is_array($data['data']) && isset($data['data'][0]) ? $data['data'] : [$data['data']];
        }

        return $data;
    }

    /**
     * Process a single event from the external API.
     */
    private function processEvent(array $event): void
    {
        DB::beginTransaction();

        try {
            // Map external data to internal structure
            $mappedData = $this->mapEventData($event);

            // Check if conference already exists (by external_id)
            $existingConference = Conference::withTrashed()
                ->where('source_api_id', $this->apiSource->id)
                ->where('external_id', $mappedData['external_id'])
                ->first();

            if ($existingConference) {
                // Handle conflict or update
                $this->handleExistingConference($existingConference, $mappedData, $event);
            } else {
                // Create new conference
                $this->createConference($mappedData);
            }

            $this->syncLog->increment('records_processed');

            DB::commit();

        } catch (Exception $e) {
            DB::rollBack();
            $this->syncLog->increment('records_failed');

            $externalId = $mappedData['external_id'] ?? 'unknown';
            $this->syncLog->update([
                'errors' => array_merge($this->syncLog->errors ?: [], [
                    "event: {$externalId} - {$e->getMessage()}",
                ]),
            ]);
        }
    }

    /**
     * Map external event data to internal structure.
     */
    private function mapEventData(array $event): array
    {
        $mapping = $this->apiSource->mapping_config ?? [];

        $mapped = [
            'external_id' => $this->getNestedValue($event, $mapping['title'] ?? 'id') ?? $event['id'] ?? uniqid(),
            'title' => $this->getNestedValue($event, $mapping['title'] ?? 'name') ?? 'Untitled Event',
            'description' => $this->getNestedValue($event, $mapping['description'] ?? 'description'),
            'location' => $this->getNestedValue($event, $mapping['location'] ?? 'venue.name'),
            'start_date' => $this->getNestedValue($event, $mapping['start_date'] ?? 'start_date'),
            'end_date' => $this->getNestedValue($event, $mapping['end_date'] ?? 'end_date'),
            'website_url' => $this->getNestedValue($event, $mapping['website_url'] ?? 'url'),
            'status' => 'published',
            'is_featured' => false,
        ];

        // Ensure dates are in correct format
        if (isset($mapped['start_date']) && is_string($mapped['start_date'])) {
            try {
                $mapped['start_date'] = date('Y-m-d', strtotime($mapped['start_date']));
            } catch (\Exception $e) {
                $mapped['start_date'] = null;
            }
        }

        if (isset($mapped['end_date']) && is_string($mapped['end_date'])) {
            try {
                $mapped['end_date'] = date('Y-m-d', strtotime($mapped['end_date']));
            } catch (\Exception $e) {
                $mapped['end_date'] = null;
            }
        }

        return $mapped;
    }

    /**
     * Get nested value from array using dot notation.
     */
    private function getNestedValue(array $data, string $key): mixed
    {
        $keys = explode('.', $key);
        $value = $data;

        foreach ($keys as $k) {
            if (is_array($value) && isset($value[$k])) {
                $value = $value[$k];
            } else {
                return null;
            }
        }

        return $value;
    }

    /**
     * Create a new conference from mapped data.
     */
    private function createConference(array $data): void
    {
        Conference::create(array_merge($data, [
            'source_api_id' => $this->apiSource->id,
            'created_by' => $this->apiSource->created_by,
        ]));

        $this->syncLog->increment('records_created');
    }

    /**
     * Handle an existing conference.
     */
    private function handleExistingConference(Conference $existing, array $mappedData, array $externalData): void
    {
        // Check for significant conflicts
        $conflicts = $this->detectConflicts($existing, $mappedData);

        if (!empty($conflicts)) {
            // Create a sync conflict record
            SyncConflict::create([
                'sync_log_id' => $this->syncLog->id,
                'external_id' => $mappedData['external_id'],
                'external_data' => $externalData,
                'existing_conference_id' => $existing->id,
                'conflict_type' => 'conflicting_data',
                'resolution' => 'pending',
            ]);
            $this->syncLog->increment('records_skipped');
        } else {
            // Safe to update
            $existing->update($mappedData);
            $this->syncLog->increment('records_updated');
        }
    }

    /**
     * Detect conflicts between existing and new data.
     */
    private function detectConflicts(Conference $existing, array $newData): array
    {
        $conflicts = [];

        // Check if key fields have materially changed
        if ($newData['title'] !== $existing->title && !str_contains(strtolower($newData['title']), strtolower($existing->title))) {
            $conflicts[] = 'title';
        }

        if ($newData['start_date'] && $newData['start_date'] !== $existing->start_date?->format('Y-m-d')) {
            $conflicts[] = 'start_date';
        }

        return $conflicts;
    }
}
