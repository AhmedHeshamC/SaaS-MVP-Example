# Feature PRD: RSVP System
## FEAT-004: ConferenceHub SaaS

**Version:** 1.0  
**Date:** May 2026  
**Status:** Draft  
**Priority:** High

---

## 1. Feature Overview

RSVP functionality allowing users to indicate their attendance status for any conference with filtering capabilities.

---

## 2. User Stories

### US-001: RSVP to Conference
**As a** user, **I want** to mark my attendance status, **so that** I can plan my schedule.

- Acceptance Criteria:
  - Status options: `going`, `interested`, `not_going`
  - One RSVP per user per conference
  - Immediate confirmation
  - Anonymous RSVP counts visible to all users

### US-002: Change RSVP
**As a** user, **I want** to change my RSVP status, **so that** I can update my plans.

- Acceptance Criteria:
  - Unlimited changes allowed
  - History not tracked (current status only)
  - Previous status overwritten

### US-003: Cancel RSVP
**As a** user, **I want** to remove my RSVP, **so that** I can indicate no decision.

- Acceptance Criteria:
  - DELETE endpoint removes RSVP record
  - User disappears from RSVP counts

### US-004: View RSVP Counts
**As a** user, **I want** to see how many people are attending, **so that** I can gauge popularity.

- Acceptance Criteria:
  - Aggregate counts shown on conference detail
  - No individual user details exposed (privacy)
  - Real-time counts (within reasonable cache window)

### US-005: Filter by RSVP Status
**As a** user, **I want** to filter my conferences by RSVP status, **so that** I can see what I'm committed to.

- Acceptance Criteria:
  - Filter: `going`, `interested`, `not_going`, `no_response`
  - Multiple status filter (OR logic)
  - Combined with category/date filters

---

## 3. Technical Specifications

### 3.1 Database Schema
```sql
-- Stored in user_conferences pivot table (see FEAT-002)
user_conferences
├── rsvp_status (enum: 'going', 'interested', 'not_going', nullable)
├── rsvp_updated_at (timestamp, nullable)

-- For analytics (optional, can be queried from user_conferences)
rsvp_analytics (materialized view or cached)
├── conference_id (UUID FK)
├── going_count (int)
├── interested_count (int)
├── not_going_count (int)
├── total_count (int)
├── last_calculated_at (timestamp)
```

### 3.2 API Endpoints

| Method | Endpoint | Auth | Rate Limit | Description |
|--------|----------|------|------------|-------------|
| POST | /api/v1/conferences/{id}/rsvp | Yes | 60/min | Create/update RSVP |
| DELETE | /api/v1/conferences/{id}/rsvp | Yes | 60/min | Cancel RSVP |
| GET | /api/v1/conferences/{id}/rsvp-counts | Yes | 120/min | Get aggregate counts |

### 3.3 Request/Response Contracts

**POST /api/v1/conferences/{id}/rsvp**
```json
// Request
{
  "status": "going"
}

// Response 200 (update existing)
{
  "data": {
    "conference_id": "550e8400-e29b-41d4-a716-446655440002",
    "user_id": "550e8400-e29b-41d4-a716-446655440000",
    "rsvp_status": "going",
    "rsvp_updated_at": "2026-05-02T14:30:00Z"
  },
  "message": "RSVP updated successfully"
}

// Response 201 (create new)
{
  "data": { ... },
  "message": "RSVP recorded successfully"
}

// Response 422 (invalid status)
{
  "error": "Invalid RSVP status",
  "valid_options": ["going", "interested", "not_going"]
}
```

**GET /api/v1/conferences/{id}/rsvp-counts**
```json
// Response 200
{
  "data": {
    "conference_id": "550e8400-e29b-41d4-a716-446655440002",
    "counts": {
      "going": 42,
      "interested": 128,
      "not_going": 5,
      "total_responses": 175
    },
    "user_rsvp": "interested" // Current user's RSVP, null if not responded
  }
}
```

### 3.4 Query Optimization
```sql
-- Cached RSVP counts query
SELECT 
    conference_id,
    COUNT(*) FILTER (WHERE rsvp_status = 'going') as going_count,
    COUNT(*) FILTER (WHERE rsvp_status = 'interested') as interested_count,
    COUNT(*) FILTER (WHERE rsvp_status = 'not_going') as not_going_count,
    COUNT(*) as total_count
FROM user_conferences
WHERE conference_id = ?
GROUP BY conference_id;

-- Indexed for performance
CREATE INDEX idx_user_conferences_rsvp ON user_conferences(conference_id, rsvp_status);
```

---

## 4. Security Requirements

- **Authorization:** Any authenticated user can RSVP to any conference
- **Rate Limiting:** Prevent RSVP spamming (60/min)
- **Privacy:** Individual RSVPs not exposed, only aggregates
- **No Enumeration:** RSVP counts return 0 for all types if conference doesn't exist (prevents ID enumeration)

### Authorization
```php
// Any authenticated user can RSVP
// No additional gates needed - just authentication check

// RSVP counts are public to authenticated users
```

---

## 5. Testing Requirements (TDD)

### Unit Tests
```php
test('rsvp status must be valid enum value')
test('rsvp status can be going interested or not_going')
test('invalid rsvp status is rejected')
test('rsvp record is upserted on update')
test('rsvp counts are calculated correctly')
```

### Feature Tests
```php
test('authenticated user can rsvp going to conference')
test('authenticated user can rsvp interested to conference')
test('authenticated user can rsvp not_going to conference')
test('user can change their rsvp status')
test('user can cancel their rsvp')
test('rsvp counts are accurate after changes')
test('rsvp counts endpoint returns correct aggregates')
test('rsvp filter works in conference list')
test('user can filter by multiple rsvp statuses')
test('conference detail includes user current rsvp')
```

### Security Tests
```php
test('unauthenticated user cannot rsvp')
test('unauthenticated user cannot view rsvp counts')
test('individual rsvps are not exposed in api')
test('rsvp spam is rate limited')
test('non-existent conference returns zero counts not 404')
test('user cannot manipulate another users rsvp')
```

---

## 6. UI/UX Requirements

- RSVP buttons: "Going" (green), "Interested" (yellow), "Not Going" (gray)
- Selected state clearly indicated
- RSVP counts displayed prominently
- Visual indicator on conference cards in list view
- Filter pills for quick RSVP filtering in dashboard

---

## 7. Caching Strategy

```php
// Cache RSVP counts for 5 minutes to reduce DB load
$counts = Cache::remember("conference:{$id}:rsvp-counts", 300, function () {
    return RSVPService::getCounts($id);
});

// Invalidate on RSVP change
Event::listen(RSVPUpdated::class, function ($event) {
    Cache::forget("conference:{$event->conferenceId}:rsvp-counts");
});
```

---

## 8. Events

```php
class RSVPUpdated
{
    public function __construct(
        public UUID $userId,
        public UUID $conferenceId,
        public string $status,
        public ?string $previousStatus
    ) {}
}

class RS VPCancelled
{
    public function __construct(
        public UUID $userId,
        public UUID $conferenceId,
        public string $previousStatus
    ) {}
}
```

---

## 9. Dependencies

- None beyond Laravel core and existing models
