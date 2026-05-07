# Feature PRD: Admin API Integration
## FEAT-003: ConferenceHub SaaS

**Version:** 1.0  
**Date:** May 2026  
**Status:** Draft  
**Priority:** Critical

---

## 1. Feature Overview

Administrative interface for configuring external APIs to import conference data with field mapping, scheduling, and conflict resolution.

---

## 2. User Stories

### US-001: Configure API Source
**As an** admin, **I want** to add an external API source, **so that** I can import conferences.

- Acceptance Criteria:
  - Name, base URL, authentication type required
  - Support for Bearer, API Key, OAuth2, or no auth
  - Credentials encrypted at rest
  - URL validation with strict allowlist

### US-002: Field Mapping
**As an** admin, **I want** to map external API fields to internal schema, **so that** data imports correctly.

- Acceptance Criteria:
  - JSON path mapping support (e.g., `event.name.text`)
  - Default values for missing fields
  - Data transformation options (date formats, etc.)
  - Preview mapping before saving

### US-003: Manual Sync
**As an** admin, **I want** to trigger an immediate data sync, **so that** I can get latest conferences.

- Acceptance Criteria:
  - Async processing via queue
  - Progress indicator
  - Preview changes before commit
  - Rollback option for failed imports

### US-004: Scheduled Sync
**As an** admin, **I want** to schedule automatic syncs, **so that** data stays current.

- Acceptance Criteria:
  - Frequency options: hourly, daily, weekly, custom cron
  - Timezone selection
  - Skip if previous sync still running

### US-005: View Sync Logs
**As an** admin, **I want** to see sync history and errors, **so that** I can troubleshoot issues.

- Acceptance Criteria:
  - Log retention: 90 days
  - Filter by status, date range, API source
  - Error details with stack traces
  - Export logs option

### US-006: Conflict Resolution
**As an** admin, **I want** to handle duplicate conferences, **so that** data remains clean.

- Acceptance Criteria:
  - Deduplication by external_id
  - Options: skip, update, create duplicate
  - Manual review queue for conflicts

---

## 3. Technical Specifications

### 3.1 Database Schema
```sql
api_sources
├── id (UUID PK)
├── name (varchar:100, not null)
├── base_url (varchar:500, not null)
├── auth_type (enum: 'none', 'bearer', 'api_key', 'oauth2', not null)
├── auth_credentials (text, not null, encrypted) -- JSON encrypted
├── mapping_config (jsonb, not null) -- Field mappings
├── sync_frequency (enum: 'manual', 'hourly', 'daily', 'weekly', 'custom')
├── sync_cron (varchar:100, nullable) -- Custom cron expression
├── sync_timezone (varchar:50, default: 'UTC')
├── last_sync_at (timestamp, nullable)
├── last_sync_status (enum: 'success', 'partial', 'failed', 'running', nullable)
├── is_active (boolean, default: true)
├── created_by (UUID FK -> users, not null)
├── timestamps
├── soft_deletes

api_source_webhooks (for webhook-based sources)
api_source_rate_limits (track external API limits)

sync_logs
├── id (UUID PK)
├── api_source_id (UUID FK -> api_sources, not null)
├── status (enum: 'success', 'partial', 'failed', 'cancelled', not null)
├── records_total (int, default: 0)
├── records_processed (int, default: 0)
├── records_created (int, default: 0)
├── records_updated (int, default: 0)
├── records_skipped (int, default: 0)
├── records_failed (int, default: 0)
├── errors (jsonb, nullable) -- Array of error objects
├── started_at (timestamp, not null)
├── completed_at (timestamp, nullable)
├── triggered_by (enum: 'manual', 'scheduled', 'webhook', not null)
├── triggered_by_user_id (UUID FK -> users, nullable)
├── metadata (jsonb, nullable) -- Additional context
├── created_at (timestamp)

sync_conflicts
├── id (UUID PK)
├── sync_log_id (UUID FK -> sync_logs, not null)
├── external_id (varchar:100, not null)
├── external_data (jsonb, not null) -- Raw data from API
├── existing_conference_id (UUID FK -> conferences, nullable)
├── conflict_type (enum: 'duplicate', 'validation_failed', 'data_mismatch')
├── resolution (enum: 'pending', 'created', 'updated', 'skipped', 'failed')
├── resolution_notes (text, nullable)
├── resolved_by (UUID FK -> users, nullable)
├── resolved_at (timestamp, nullable)
├── created_at (timestamp)

failed_sync_records (for debugging)
```

### 3.2 API Endpoints

| Method | Endpoint | Auth | Rate Limit | Description |
|--------|----------|------|------------|-------------|
| GET | /api/v1/admin/api-sources | Admin | 60/min | List API sources |
| POST | /api/v1/admin/api-sources | Admin | 10/min | Create API source |
| GET | /api/v1/admin/api-sources/{id} | Admin | 60/min | Get API source details |
| PUT | /api/v1/admin/api-sources/{id} | Admin | 10/min | Update API source |
| DELETE | /api/v1/admin/api-sources/{id} | Admin | 10/min | Delete API source |
| POST | /api/v1/admin/api-sources/{id}/test | Admin | 5/min | Test connection |
| POST | /api/v1/admin/api-sources/{id}/sync | Admin | 5/min | Trigger manual sync |
| POST | /api/v1/admin/api-sources/{id}/preview | Admin | 5/min | Preview sync data |
| GET | /api/v1/admin/sync-logs | Admin | 60/min | List sync logs |
| GET | /api/v1/admin/sync-logs/{id} | Admin | 60/min | Get sync log details |
| GET | /api/v1/admin/sync-conflicts | Admin | 60/min | List pending conflicts |
| POST | /api/v1/admin/sync-conflicts/{id}/resolve | Admin | 30/min | Resolve conflict |

### 3.3 Request/Response Contracts

**POST /api/v1/admin/api-sources**
```json
// Request
{
  "name": "Eventbrite API",
  "base_url": "https://www.eventbriteapi.com/v3",
  "auth_type": "bearer",
  "auth_credentials": {
    "token": "ABC123XYZ"
  },
  "mapping_config": {
    "external_id": "id",
    "title": "name.text",
    "description": "description.html",
    "start_date": "start.utc",
    "end_date": "end.utc",
    "location": "venue.address.localized_address_display",
    "website_url": "url"
  },
  "sync_frequency": "daily",
  "sync_timezone": "America/New_York"
}

// Response 201
{
  "data": {
    "id": "550e8400-e29b-41d4-a716-446655440003",
    "name": "Eventbrite API",
    "base_url": "https://www.eventbriteapi.com/v3",
    "auth_type": "bearer",
    "mapping_config": { ... },
    "sync_frequency": "daily",
    "is_active": true,
    "last_sync_at": null,
    "created_at": "2026-05-02T10:00:00Z"
  }
}
```

**POST /api/v1/admin/api-sources/{id}/sync**
```json
// Response 202 Accepted (async)
{
  "message": "Sync job queued",
  "job_id": "sync-550e8400-abc",
  "status_url": "/api/v1/admin/sync-logs/550e8400-e29b-41d4-a716-446655440004"
}

// Check status
GET /api/v1/admin/sync-logs/550e8400-e29b-41d4-a716-446655440004

// Response 200 (in progress)
{
  "data": {
    "id": "550e8400-e29b-41d4-a716-446655440004",
    "status": "running",
    "records_total": 150,
    "records_processed": 75,
    "started_at": "2026-05-02T10:00:00Z",
    "progress_percent": 50
  }
}
```

---

## 4. Security Requirements

**CRITICAL: This is the highest-risk feature due to external HTTP requests.**

- **SSRF Prevention:** 
  - Strict URL allowlist validation
  - DNS resolution check (no private IPs)
  - No redirects followed automatically
  - Request timeout: 30 seconds max
  
- **Credential Security:**
  - AES-256-GCM encryption for all stored credentials
  - Credentials never logged or displayed in UI
  - Rotation reminder after 90 days
  
- **Rate Limiting:**
  - Respect external API rate limits (configurable)
  - Backoff on 429 responses
  - Circuit breaker on repeated failures
  
- **Input Validation:**
  - URL must be HTTPS only (except localhost for testing)
  - No private IP ranges allowed
  - No localhost in production
  
- **Queue Security:**
  - Sync jobs run in isolated queue workers
  - Job payload encrypted
  - Failed job retention: 7 days

### SSRF Protection Implementation
```php
class SecureHttpClient
{
    public function request(string $url): Response
    {
        // 1. Validate URL format
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidUrlException();
        }
        
        // 2. Parse and validate host
        $host = parse_url($url, PHP_URL_HOST);
        $ip = gethostbyname($host);
        
        // 3. Check against private IP ranges
        if ($this->isPrivateIp($ip)) {
            throw new PrivateIpException();
        }
        
        // 4. Make request with strict timeout
        return Http::timeout(30)
            ->withoutRedirecting()
            ->get($url);
    }
}
```

---

## 5. Testing Requirements (TDD)

### Unit Tests
```php
test('api source requires https url in production')
test('private ip addresses are rejected')
test('auth credentials are encrypted on save')
test('auth credentials are decrypted on use')
test('mapping config must be valid json')
test('cron expression is validated for custom frequency')
test('url redirects are not followed')
test('request timeout is enforced')
test('circuit breaker opens after threshold failures')
```

### Feature Tests
```php
test('admin can create api source with bearer auth')
test('admin can create api source with api key auth')
test('admin can test api connection before saving')
test('admin can update api source configuration')
test('admin can delete api source')
test('admin can trigger manual sync')
test('sync job is queued for async processing')
test('admin can view sync progress')
test('admin can view sync logs')
test('admin can filter sync logs by status')
test('admin can view pending conflicts')
test('admin can resolve conflict by updating existing')
test('admin can resolve conflict by creating new')
test('admin can resolve conflict by skipping')
```

### Security Tests
```php
test('ssrf via dns rebinding is prevented')
test('localhost urls are rejected in production')
test('internal network ips are rejected')
test('malformed urls are rejected')
test('non-admin cannot access admin endpoints')
test('sync job cannot access internal services')
test('credentials are not exposed in logs')
test('credentials are not exposed in api responses')
test('failed sync does not expose stack trace to client')
test('excessive sync requests are rate limited')
```

### Integration Tests
```php
test('successful sync creates conferences from api data')
test('duplicate external_id updates existing conference')
test('invalid api response is handled gracefully')
test('api timeout is handled gracefully')
test('partial failure logs successful and failed records')
test('webhook sync triggers processing job')
```

---

## 6. UI/UX Requirements

- Form sections: Basic Info, Authentication, Field Mapping, Scheduling
- "Test Connection" button with visual status indicator
- Field mapping: visual mapper with JSON path preview
- Sync status dashboard with real-time progress
- Log viewer with filtering and pagination
- Conflict resolution: side-by-side comparison view
- Credential fields: masked input with reveal toggle

---

## 7. Background Jobs

```php
class SyncConferencesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    
    public $timeout = 3600; // 1 hour max
    public $tries = 1;
    
    public function handle(SyncService $service): void
    {
        $service->sync($this->apiSource);
    }
    
    public function failed(Throwable $exception): void
    {
        // Log to sync_logs with failed status
        // Alert admin if critical
    }
}
```

---

## 8. Dependencies

- `guzzlehttp/guzzle` - HTTP client (included with Laravel)
- `cron/cron-expression` - Cron validation

---

## 9. Monitoring & Alerting

| Event | Severity | Action |
|-------|----------|--------|
| Sync failed | High | Email admin immediately |
| Sync partial | Medium | Email admin daily digest |
| 5+ conflicts pending | Medium | Slack notification |
| Circuit breaker opened | Critical | Page on-call |
| API credential expires soon | Low | Email reminder |
