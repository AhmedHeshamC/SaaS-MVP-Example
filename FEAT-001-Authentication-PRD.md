# Feature PRD: Authentication & User Management
## FEAT-001: ConferenceHub SaaS

**Version:** 1.0  
**Date:** May 2026  
**Status:** Ready for Implementation  
**Priority:** Critical

---

## 1. Feature Overview

User authentication system supporting email/password and OAuth (GitHub) with role-based access control.

---

## 2. User Stories

### US-001: Email Registration
**As a** new user, **I want** to register with my email, **so that** I can access the platform.

- Acceptance Criteria:
  - Valid email format required
  - Password: min 12 chars, 1 uppercase, 1 lowercase, 1 number, 1 special char
  - Email verification required before access
  - Duplicate email prevention

### US-002: Email Login
**As a** registered user, **I want** to login with email/password, **so that** I can access my account.

- Acceptance Criteria:
  - Rate limited: 5 attempts per minute
  - Session timeout after 30 minutes inactivity
  - "Remember me" option (7 days max)

### US-003: GitHub OAuth
**As a** user, **I want** to login with GitHub, **so that** I don't need a separate password.

- Acceptance Criteria:
  - GitHub scopes: `read:user`, `user:email`
  - Email matching for existing accounts
  - New account creation if no match

### US-004: Password Reset
**As a** user, **I want** to reset my forgotten password, **so that** I can regain access.

- Acceptance Criteria:
  - Secure token via email (1-hour expiry)
  - Rate limited: 3 requests per hour

### US-005: Role Assignment
**As an** admin, **I want** to assign roles to users, **so that** I can control access.

- Acceptance Criteria:
  - Roles: `user`, `admin`
  - Only admins can assign admin role
  - Default role: `user`

---

## 3. Technical Specifications

### 3.1 Database Schema
```sql
users
├── id (UUID PK)
├── name (varchar:100, not null)
├── email (varchar:255, unique, not null)
├── email_verified_at (timestamp, nullable)
├── password (varchar:255, nullable - for OAuth users)
├── role (enum: 'user', 'admin', default: 'user')
├── avatar_url (varchar:500, nullable)
├── github_id (varchar:100, nullable, unique)
├── github_token (varchar:500, nullable, encrypted)
├── remember_token (varchar:100, nullable)
├── last_login_at (timestamp, nullable)
├── failed_login_attempts (int, default: 0)
├── locked_until (timestamp, nullable)
├── timestamps
├── soft_deletes

password_resets
├── email (varchar:255, indexed)
├── token (varchar:255, hashed)
├── created_at (timestamp)

login_attempts (for rate limiting)
├── id (PK)
├── ip_address (varchar:45)
├── email (varchar:255, nullable)
├── attempted_at (timestamp)
├── was_successful (boolean)
├── INDEX on (ip_address, attempted_at)
```

### 3.2 API Endpoints

| Method | Endpoint | Auth | Rate Limit | Description |
|--------|----------|------|------------|-------------|
| POST | /api/v1/auth/register | No | 5/min | Register new account |
| POST | /api/v1/auth/login | No | 5/min | Email/password login |
| POST | /api/v1/auth/logout | Yes | 60/min | Logout current session |
| POST | /api/v1/auth/forgot-password | No | 3/hour | Request reset link |
| POST | /api/v1/auth/reset-password | No | 5/min | Reset with token |
| GET | /api/v1/auth/github/redirect | No | 10/min | Initiate OAuth flow |
| GET | /api/v1/auth/github/callback | No | 10/min | OAuth callback |
| GET | /api/v1/auth/me | Yes | 60/min | Get current user |
| PUT | /api/v1/auth/me | Yes | 30/min | Update profile |

### 3.3 Request/Response Contracts

**POST /api/v1/auth/register**
```json
// Request
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "SecurePass123!",
  "password_confirmation": "SecurePass123!"
}

// Response 201
{
  "data": {
    "id": "550e8400-e29b-41d4-a716-446655440000",
    "name": "John Doe",
    "email": "john@example.com",
    "role": "user",
    "email_verified": false,
    "created_at": "2026-05-02T10:00:00Z"
  },
  "message": "Registration successful. Please verify your email."
}
```

**POST /api/v1/auth/login**
```json
// Request
{
  "email": "john@example.com",
  "password": "SecurePass123!",
  "remember": false
}

// Response 200
{
  "data": {
    "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "token_type": "Bearer",
    "expires_in": 3600,
    "user": {
      "id": "550e8400-e29b-41d4-a716-446655440000",
      "name": "John Doe",
      "email": "john@example.com",
      "role": "user",
      "avatar_url": null
    }
  }
}

// Response 429 (Rate Limited)
{
  "error": "Too many login attempts",
  "retry_after": 60
}
```

---

## 4. Security Requirements

- **Password Hashing:** Bcrypt cost 12
- **Token Security:** Sanctum with short-lived tokens (1 hour)
- **Rate Limiting:** Per IP + per email combination
- **Account Lockout:** 5 failed attempts = 15-minute lockout
- **Session Security:** HttpOnly, Secure, SameSite=Strict
- **OAuth State:** Cryptographically random 32-byte state parameter
- **CSRF:** Required for all state-changing operations

---

## 5. Testing Requirements (TDD)

### Unit Tests
```php
test('password must be at least 12 characters')
test('password requires uppercase, lowercase, number, and special char')
test('email must be valid format')
test('duplicate email registration fails')
test('password is hashed with bcrypt')
test('oauth state parameter is generated securely')
test('account locks after 5 failed attempts')
```

### Feature Tests
```php
test('user can register with valid credentials')
test('user receives verification email after registration')
test('user can login with valid credentials')
test('login fails with invalid credentials')
test('rate limiting blocks excessive login attempts')
test('github oauth flow creates new user')
test('github oauth links to existing user by email')
test('password reset email is sent')
test('password can be reset with valid token')
test('invalid reset token is rejected')
test('authenticated user can fetch profile')
test('authenticated user can update profile')
test('unauthenticated user cannot access protected routes')
```

### Security Tests
```php
test('sql injection in email field is prevented')
test('xss in name field is escaped')
test('session fixation is prevented on login')
test('brute force attacks are rate limited')
test('oauth callback without state is rejected')
test('oauth callback with invalid state is rejected')
test('csrf token required for logout')
```

---

## 6. UI/UX Requirements

- Clean registration form with real-time validation
- Password strength indicator
- "Show password" toggle
- Clear error messages without system details
- Loading states on all async operations
- Redirect to intended page after login

---

## 7. Dependencies

- `laravel/sanctum` - API authentication
- `laravel/socialite` - OAuth integration
- `laravel/framework` - Core

---

## 8. Decisions

| Question | Decision | Rationale |
|----------|----------|-----------|
| 2FA for admin accounts | ❌ Deferred to v2 | Adds dev time and user friction; scope reduction for MVP |
| Email provider | ✅ Mailgun | Laravel-native, no SMTP server needed, fast setup |
| OAuth providers | ✅ GitHub only (MVP) | Reduce scope; reassess Google/LinkedIn in v2 |

---

**Status:** Ready for Implementation
