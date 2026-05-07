# Feature PRD: Conference Management
## FEAT-002: ConferenceHub SaaS

**Version:** 1.0  
**Date:** May 2026  
**Status:** Draft  
**Priority:** Critical

---

## 1. Feature Overview

User dashboard for CRUD operations on conferences with category filtering and search capabilities.

---

## 2. User Stories

### US-001: Create Conference
**As a** user, **I want** to add a conference to my list, **so that** I can track it.

- Acceptance Criteria:
  - Required: title, start_date, end_date
  - Optional: description, location, website_url, category
  - End date must be >= start date
  - Title max 200 characters

### US-002: View Conferences
**As a** user, **I want** to see all conferences I'm tracking, **so that** I can manage them.

- Acceptance Criteria:
  - List view with pagination (20 per page)
  - Filter by category, date range, RSVP status
  - Search by title, location, description
  - Sort by date, title, created_at

### US-003: Update Conference
**As a** user, **I want** to edit conference details, **so that** I can correct or update information.

- Acceptance Criteria:
  - Only owner can edit
  - All fields editable except id
  - Audit log of changes

### US-004: Delete Conference
**As a** user, **I want** to remove a conference, **so that** I can clean up my list.

- Acceptance Criteria:
  - Soft delete (recoverable within 30 days)
  - Confirmation required
  - Cascading removal of user's comments on that conference

### US-005: Filter by Category
**As a** user, **I want** to filter conferences by category, **so that** I can find relevant events.

- Acceptance Criteria:
  - Color-coded category badges
  - Multi-select category filter
  - Uncategorized option

---

## 3. Technical Specifications

### 3.1 Database Schema
```sql
categories
├── id (UUID PK)
├── name (varchar:50, unique, not null)
├── slug (varchar:50, unique, not null)
├── description (text, nullable)
├── color (char:7, not null, default '#3B82F6') -- hex color
├── is_active (boolean, default: true)
├── display_order (int, default: 0)
├── timestamps

conferences
├── id (UUID PK)
├── title (varchar:200, not null)
├── description (text, nullable)
├── location (varchar:255, nullable)
├── start_date (date, not null)
├── end_date (date, not null)
├── website_url (varchar:500, nullable)
├── category_id (UUID FK -> categories, nullable)
├── external_id (varchar:100, nullable) -- for API imports
├── source_api_id (UUID FK -> api_sources, nullable)
├── status (enum: 'draft', 'published', 'cancelled', default: 'published')
├── is_featured (boolean, default: false)
├── created_by (UUID FK -> users, nullable)
├── timestamps
├── soft_deletes

user_conferences (pivot table)
├── id (UUID PK)
├── user_id (UUID FK -> users, not null)
├── conference_id (UUID FK -> conferences, not null)
├── rsvp_status (enum: 'going', 'interested', 'not_going', nullable)
├── personal_notes (text, nullable)
├── is_archived (boolean, default: false)
├── created_at (timestamp)
├── updated_at (timestamp)
├── UNIQUE(user_id, conference_id)

conference_audit_logs
├── id (UUID PK)
├── conference_id (UUID FK)
├── user_id (UUID FK)
├── action (enum: 'created', 'updated', 'deleted', 'restored')
├── changes (jsonb) -- old vs new values
├── ip_address (varchar:45)
├── user_agent (text)
├── created_at (timestamp)
```

### 3.2 API Endpoints

| Method | Endpoint | Auth | Rate Limit | Description |
|--------|----------|------|------------|-------------|
| GET | /api/v1/my-conferences | Yes | 60/min | List user's conferences |
| POST | /api/v1/my-conferences | Yes | 30/min | Create new conference |
| GET | /api/v1/my-conferences/{id} | Yes | 60/min | Get conference details |
| PUT | /api/v1/my-conferences/{id} | Yes | 30/min | Update conference |
| DELETE | /api/v1/my-conferences/{id} | Yes | 30/min | Soft delete conference |
| GET | /api/v1/conferences | Yes | 60/min | List all conferences (public) |
| GET | /api/v1/conferences/{id} | Yes | 60/min | Get public conference details |
| GET | /api/v1/categories | Yes | 60/min | List all categories |

### 3.3 Request/Response Contracts

**POST /api/v1/my-conferences**
```json
// Request
{
  "title": "LaravelCon 2026",
  "description": "The biggest Laravel conference of the year",
  "location": "Amsterdam, Netherlands",
  "start_date": "2026-09-15",
  "end_date": "2026-09-17",
  "website_url": "https://laravelcon.com",
  "category_id": "550e8400-e29b-41d4-a716-446655440001"
}

// Response 201
{
  "data": {
    "id": "550e8400-e29b-41d4-a716-446655440002",
    "title": "LaravelCon 2026",
    "description": "The biggest Laravel conference of the year",
    "location": "Amsterdam, Netherlands",
    "start_date": "2026-09-15",
    "end_date": "2026-09-17",
    "website_url": "https://laravelcon.com",
    "category": {
      "id": "550e8400-e29b-41d4-a716-446655440001",
      "name": "Technology",
      "color": "#3B82F6"
    },
    "status": "published",
    "rsvp_status": null,
    "personal_notes": null,
    "created_at": "2026-05-02T10:00:00Z",
    "updated_at": "2026-05-02T10:00:00Z"
  }
}
```

**GET /api/v1/my-conferences**
```json
// Query params: ?category_id=xxx&search=laravel&sort=start_date&order=asc&page=1

// Response 200
{
  "data": [
    {
      "id": "550e8400-e29b-41d4-a716-446655440002",
      "title": "LaravelCon 2026",
      "start_date": "2026-09-15",
      "end_date": "2026-09-17",
      "location": "Amsterdam, Netherlands",
      "category": {
        "name": "Technology",
        "color": "#3B82F6"
      },
      "rsvp_status": "going"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 5,
    "per_page": 20,
    "total": 98
  },
  "links": {
    "first": "/api/v1/my-conferences?page=1",
    "last": "/api/v1/my-conferences?page=5",
    "next": "/api/v1/my-conferences?page=2",
    "prev": null
  }
}
```

---

## 4. Security Requirements

- **Authorization:** Users can only CRUD their own conferences
- **IDOR Prevention:** UUIDs used for all resource identifiers
- **Input Validation:** Strict FormRequest validation on all endpoints
- **SQL Injection:** Query binding via Eloquent only
- **XSS Prevention:** Output escaping on all text fields
- **Audit Logging:** All create/update/delete actions logged with IP and user agent

### Authorization Gates
```php
Gate::define('manage-conference', function (User $user, Conference $conference) {
    // User can manage if they created it or are admin
    return $conference->created_by === $user->id || $user->isAdmin();
});

Gate::define('view-conference', function (User $user, Conference $conference) {
    // Users can view any published conference
    // Or their own draft conferences
    return $conference->status === 'published' 
        || $conference->created_by === $user->id;
});
```

---

## 5. Testing Requirements (TDD)

### Unit Tests
```php
test('conference requires title')
test('conference title max 200 characters')
test('end date must be after or equal to start date')
test('website url must be valid format when provided')
test('category must exist when provided')
test('soft delete does not hard delete')
test('audit log is created on update')
```

### Feature Tests
```php
test('authenticated user can create conference')
test('user cannot create conference with invalid dates')
test('user can view their conferences list')
test('user can filter conferences by category')
test('user can search conferences by title')
test('user can update their own conference')
test('user cannot update another users conference')
test('user can soft delete their conference')
test('soft deleted conference is recoverable')
test('user can view public conference details')
test('pagination works correctly')
test('sorting by date works correctly')
```

### Security Tests
```php
test('user cannot access another users conferences through id manipulation')
test('sql injection in search parameter is prevented')
test('xss in conference title is escaped in response')
test('mass assignment protection is enforced')
test('unauthorized user cannot create conference')
test('unauthorized user cannot update conference')
test('unauthorized user cannot delete conference')
test('audit log captures ip and user agent on changes')
```

---

## 6. UI/UX Requirements

- Card-based layout with category color badges
- Inline search with debounce (300ms)
- Filter sidebar with:
  - Category checkboxes (multi-select)
  - Date range picker
  - RSVP status dropdown
- Sort dropdown (date, title, created)
- Empty state illustration for no conferences
- Confirmation modal for delete action
- Toast notifications for success/error

---

## 7. Dependencies

- `spatie/laravel-query-builder` - Filtering, sorting
- `laravel/scout` - Full-text search (optional)

---

## 8. Seed Data

Default categories to seed:
- Technology (#3B82F6)
- Business (#10B981)
- Design (#F59E0B)
- Marketing (#EF4444)
- Healthcare (#8B5CF6)
- Education (#EC4899)
- Other (#6B7280)
