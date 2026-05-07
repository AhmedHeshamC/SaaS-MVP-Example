# Feature PRD: Comment System
## FEAT-005: ConferenceHub SaaS

**Version:** 1.0  
**Date:** May 2026  
**Status:** Draft  
**Priority:** High

---

## 1. Feature Overview

Non-real-time commenting system for conferences with ownership, editing (within 24h), soft deletion, and admin moderation capabilities.

---

## 2. User Stories

### US-001: Create Comment
**As a** user, **I want** to leave a comment on a conference, **so that** I can share my thoughts.

- Acceptance Criteria:
  - Plain text only (no HTML)
  - Max 2000 characters
  - Line breaks preserved
  - Associated with user's identity

### US-002: View Comments
**As a** user, **I want** to see all comments on a conference, **so that** I can read discussions.

- Acceptance Criteria:
  - Chronological order (oldest first)
  - Pagination: 20 per page
  - Soft-deleted comments hidden
  - User info (name, avatar) displayed

### US-003: Edit Comment
**As a** user, **I want** to edit my comment, **so that** I can fix mistakes.

- Acceptance Criteria:
  - Only within 24 hours of creation
  - "Edited" indicator shown
  - Edit timestamp recorded
  - Unlimited edits within window

### US-004: Delete Comment
**As a** user, **I want** to delete my comment, **so that** I can remove it.

- Acceptance Criteria:
  - Soft delete (recoverable by admin)
  - Confirmation required
  - "Deleted" placeholder shown (optional)
  - Children comments preserved with [deleted] parent

### US-005: Admin Moderation
**As an** admin, **I want** to moderate comments, **so that** I can maintain quality.

- Acceptance Criteria:
  - Edit any comment
  - Soft delete any comment
  - No time restrictions
  - Moderation actions logged

---

## 3. Technical Specifications

### 3.1 Database Schema
```sql
comments
├── id (UUID PK)
├── conference_id (UUID FK -> conferences, not null, indexed)
├── user_id (UUID FK -> users, not null, indexed)
├── parent_id (UUID FK -> comments, nullable, indexed) -- for threading (future)
├── content (text, not null, max 2000 chars)
├── edited_at (timestamp, nullable)
├── edit_count (int, default: 0)
├── is_deleted (boolean, default: false) -- soft delete flag
├── deleted_at (timestamp, nullable)
├── deleted_by (UUID FK -> users, nullable)
├── deletion_reason (varchar:255, nullable)
├── created_at (timestamp)
├── updated_at (timestamp)

-- Indexes for performance
CREATE INDEX idx_comments_conference ON comments(conference_id, created_at);
CREATE INDEX idx_comments_user ON comments(user_id);
CREATE INDEX idx_comments_parent ON comments(parent_id) WHERE parent_id IS NOT NULL;

comment_moderation_logs
├── id (UUID PK)
├── comment_id (UUID FK, not null)
├── action (enum: 'edited', 'deleted', 'restored', not null)
├── performed_by (UUID FK -> users, not null)
├── previous_content (text, nullable) -- for edits
├── reason (text, nullable)
├── created_at (timestamp)
```

### 3.2 API Endpoints

| Method | Endpoint | Auth | Rate Limit | Description |
|--------|----------|------|------------|-------------|
| GET | /api/v1/conferences/{id}/comments | Yes | 120/min | List comments |
| POST | /api/v1/conferences/{id}/comments | Yes | 30/min | Create comment |
| PUT | /api/v1/comments/{id} | Yes | 30/min | Edit comment |
| DELETE | /api/v1/comments/{id} | Yes | 30/min | Soft delete comment |
| GET | /api/v1/admin/comments | Admin | 60/min | List all comments (moderation) |
| PUT | /api/v1/admin/comments/{id} | Admin | 30/min | Admin edit any comment |
| DELETE | /api/v1/admin/comments/{id} | Admin | 30/min | Admin delete any comment |

### 3.3 Request/Response Contracts

**POST /api/v1/conferences/{id}/comments**
```json
// Request
{
  "content": "This conference was amazing! Great speakers and networking opportunities."
}

// Response 201
{
  "data": {
    "id": "550e8400-e29b-41d4-a716-446655440005",
    "conference_id": "550e8400-e29b-41d4-a716-446655440002",
    "user": {
      "id": "550e8400-e29b-41d4-a716-446655440000",
      "name": "John Doe",
      "avatar_url": "https://..."
    },
    "content": "This conference was amazing! Great speakers and networking opportunities.",
    "edited": false,
    "created_at": "2026-05-02T14:30:00Z"
  }
}
```

**GET /api/v1/conferences/{id}/comments**
```json
// Query: ?page=1&per_page=20

// Response 200
{
  "data": [
    {
      "id": "550e8400-e29b-41d4-a716-446655440005",
      "user": {
        "id": "550e8400-e29b-41d4-a716-446655440000",
        "name": "John Doe",
        "avatar_url": "https://..."
      },
      "content": "This conference was amazing!",
      "edited": true,
      "edited_at": "2026-05-02T15:00:00Z",
      "created_at": "2026-05-02T14:30:00Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 3,
    "per_page": 20,
    "total": 45
  }
}
```

**PUT /api/v1/comments/{id}**
```json
// Request
{
  "content": "This conference was absolutely fantastic! Best one yet."
}

// Response 200
{
  "data": {
    "id": "550e8400-e29b-41d4-a716-446655440005",
    "content": "This conference was absolutely fantastic! Best one yet.",
    "edited": true,
    "edited_at": "2026-05-02T15:00:00Z",
    "created_at": "2026-05-02T14:30:00Z"
  }
}

// Response 403 (after 24h window)
{
  "error": "Comment can no longer be edited",
  "editable_until": "2026-05-03T14:30:00Z"
}
```

**DELETE /api/v1/comments/{id}**
```json
// Request
{
  "reason": "Accidental post" // Optional, for user tracking
}

// Response 204 No Content
```

---

## 4. Security Requirements

- **Content Security:** Plain text only - no HTML allowed
- **XSS Prevention:** All content escaped on output
- **Rate Limiting:** Prevent spam (30 comments/min)
- **Ownership:** Users can only edit/delete own comments (within 24h)
- **Admin Override:** Admins can moderate any comment anytime
- **Edit Window:** Hard 24-hour limit enforced server-side

### Authorization Gates
```php
Gate::define('edit-comment', function (User $user, Comment $comment) {
    // Owner can edit within 24 hours
    if ($comment->user_id === $user->id) {
        return $comment->created_at->diffInHours(now()) < 24;
    }
    return false;
});

Gate::define('delete-comment', function (User $user, Comment $comment) {
    // Owner can delete own comment
    // Admin can delete any comment
    return $comment->user_id === $user->id || $user->isAdmin();
});

Gate::define('moderate-comment', function (User $user, Comment $comment) {
    // Only admins can moderate
    return $user->isAdmin();
});
```

### Input Sanitization
```php
class CommentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }
    
    protected function prepareForValidation(): void
    {
        // Strip all HTML tags
        $this->merge([
            'content' => strip_tags($this->content),
        ]);
    }
}
```

---

## 5. Testing Requirements (TDD)

### Unit Tests
```php
test('comment content is required')
test('comment content max 2000 characters')
test('html tags are stripped from content')
test('edit window is 24 hours from creation')
test('edit count increments on each edit')
test('edited_at timestamp updated on edit')
test('soft delete sets is_deleted flag')
test('soft delete preserves comment in database')
```

### Feature Tests
```php
test('authenticated user can create comment')
test('comment appears in conference comments list')
test('user can edit own comment within 24 hours')
test('user cannot edit own comment after 24 hours')
test('user cannot edit another users comment')
test('user can delete own comment')
test('user cannot delete another users comment')
test('deleted comment is soft deleted not hard deleted')
test('deleted comments are not shown in list')
test('admin can edit any comment')
test('admin can delete any comment')
test('admin edit is logged in moderation_logs')
test('admin delete is logged in moderation_logs')
test('pagination works on comments list')
test('comments ordered by created_at ascending')
```

### Security Tests
```php
test('xss payload in comment is escaped in response')
test('javascript protocol in content is sanitized')
test('sql injection in comment content is prevented')
test('excessive commenting is rate limited')
test('unauthenticated user cannot create comment')
test('unauthenticated user cannot edit comment')
test('unauthenticated user cannot delete comment')
test('mass assignment protection on comment fields')
test('comment ownership cannot be forged')
test('edit window bypass attempt is blocked server side')
```

---

## 6. UI/UX Requirements

- Comment form: textarea with character counter (0/2000)
- Comments list: Avatar, name, timestamp, content
- "Edited" badge with tooltip showing edit time
- Edit button only visible to owner within 24h window
- Delete button with confirmation modal
- Empty state: "Be the first to comment"
- Loading skeleton for comments list

---

## 7. No Real-Time Implementation

As per requirements, **no WebSockets or real-time updates** in v1:
- Comments load on page load/navigation
- New comments visible after page refresh
- Edit/delete actions require refresh to see updates
- Future versions may add polling or WebSockets

---

## 8. Dependencies

- None beyond Laravel core
