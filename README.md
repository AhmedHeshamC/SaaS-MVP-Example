# Conference Hub

A modern conference management SaaS API built with Laravel 13, featuring secure authentication, real-time RSVP tracking, comment moderation, and external API integration capabilities.

## Features

### Core Functionality
- **User Management** - Registration, login, profile management with email verification
- **Conference Management** - Create, read, update conferences with categories and search
- **RSVP System** - Track attendance (going, interested, not going) with real-time counts
- **Comments** - Threaded comments with moderation and editing (24-hour window)
- **Categories** - Organize conferences by topic (Technology, Business, Design, etc.)
- **API Integration** - Sync conferences from external sources with SSRF protection

### Security Features
- **SSRF Protection** - Comprehensive validation for external API calls
- **XSS Prevention** - Multi-layer content sanitization
- **SQL Injection Protection** - Input validation and parameterized queries
- **Rate Limiting** - Configurable limits on all endpoints
- **Authentication** - Laravel Sanctum with token expiration (2 hours)
- **Password Security** - Strong requirements (12+ chars, complexity rules)
- **Account Lockout** - Automatic lock after 5 failed login attempts
- **UUID Primary Keys** - Prevents IDOR and enumeration attacks
- **Audit Logging** - Track all conference modifications with IP logging

## Tech Stack

| Component | Version |
|-----------|---------|
| PHP | 8.4+ |
| Laravel | 13.7.0 |
| Database | SQLite (dev) / PostgreSQL 14+ (prod) |
| Authentication | Laravel Sanctum |
| Authorization | spatie/laravel-permission |
| Query Building | spatie/laravel-query-builder |

## Requirements

- PHP 8.4 or higher
- Composer
- SQLite (development) or PostgreSQL (production)
- Redis (optional, for caching/queues)

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/your-org/conference-hub.git
cd conference-hub
```

### 2. Install Dependencies

```bash
composer install
```

### 3. Environment Setup

```bash
cp .env.example .env
php artisan key:generate
```

### 4. Database Setup

```bash
# For development (SQLite)
touch database/database.sqlite

# For production (PostgreSQL)
# Configure DB_* settings in .env
```

### 5. Run Migrations

```bash
php artisan migrate
php artisan db:seed --class=CategorySeeder
```

### 6. Start Development Server

```bash
php artisan serve
```

The API will be available at `http://localhost:8000/api/v1`

## API Documentation

### Base URL
```
http://localhost:8000/api/v1
```

### Authentication

All protected endpoints require a Bearer token:

```bash
Authorization: Bearer {your_token}
```

#### Register
```http
POST /api/v1/auth/register
Content-Type: application/json

{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "SecurePass123!",
  "password_confirmation": "SecurePass123!"
}
```

#### Login
```http
POST /api/v1/auth/login
Content-Type: application/json

{
  "email": "john@example.com",
  "password": "SecurePass123!"
}
```

Response:
```json
{
  "data": {
    "access_token": "2|abc123...",
    "token_type": "Bearer",
    "expires_in": 7200,
    "user": {
      "id": "uuid",
      "name": "John Doe",
      "email": "john@example.com"
    }
  }
}
```

### Conferences

#### List All Conferences
```http
GET /api/v1/conferences?category_id={uuid}&search={query}&sort_by={field}&sort_order={asc|desc}&per_page={1-100}
```

#### Create Conference
```http
POST /api/v1/my-conferences
Content-Type: application/json

{
  "title": "Tech Summit 2025",
  "description": "Annual tech conference",
  "location": "San Francisco",
  "start_date": "2025-06-01",
  "end_date": "2025-06-03",
  "website_url": "https://example.com",
  "category_id": "uuid"
}
```

#### Update Conference
```http
PUT /api/v1/my-conferences/{id}
```

#### Delete Conference
```http
DELETE /api/v1/my-conferences/{id}
```

### RSVP

#### Set RSVP Status
```http
POST /api/v1/conferences/{id}/rsvp
Content-Type: application/json

{
  "status": "going|interested|not_going"
}
```

#### Get RSVP Counts
```http
GET /api/v1/conferences/{id}/rsvp-counts
```

### Comments

#### List Comments
```http
GET /api/v1/conferences/{id}/comments?per_page={1-100}
```

#### Create Comment
```http
POST /api/v1/conferences/{id}/comments
Content-Type: application/json

{
  "content": "Looking forward to this!"
}
```

#### Update Comment
```http
PUT /api/v1/comments/{id}
Content-Type: application/json

{
  "content": "Updated comment text"
}
```

**Note:** Comments can only be edited within 24 hours of creation.

#### Delete Comment
```http
DELETE /api/v1/comments/{id}
```

### Rate Limits

| Endpoint | Limit | Window |
|----------|-------|--------|
| Login | 5 attempts | 1 minute |
| Password Reset | 3 requests | 1 hour |
| Conference List | 60 requests | 1 minute |
| Create Conference | 10 requests | 1 minute |
| Create Comment | 15 requests | 1 minute |
| Admin Sync | 5 requests | 1 minute |

## Security

### Vulnerabilities Addressed

| Severity | Issue | Status |
|----------|-------|--------|
| Critical | SQL Injection via LIKE | ✅ Fixed |
| Critical | Mass Assignment (Comment/Conference) | ✅ Fixed |
| Critical | SSRF in API Integration | ✅ Fixed |
| High | Role Exposure | ✅ Fixed |
| High | Password Reset Tokens Logged | ✅ Fixed |
| High | Status Mass Assignment | ✅ Fixed |
| Medium | Token Expiration Mismatch | ✅ Fixed |
| Medium | IP Spoofing in Logs | ✅ Fixed |
| Medium | Sensitive Data in Audit Logs | ✅ Fixed |
| Medium | Email Enumeration | ✅ Fixed |

### Security Headers

Add to your web server configuration:

```nginx
add_header X-Frame-Options "SAMEORIGIN";
add_header X-Content-Type-Options "nosniff";
add_header X-XSS-Protection "1; mode=block";
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains";
```

## Testing

### Run All Tests
```bash
php artisan test
```

### Run Security Tests Only
```bash
php artisan test --filter=Security
```

### Run Specific Test
```bash
php artisan test --filter=LoginTest
```

### Test Coverage
- **Total Tests:** 192
- **Security Tests:** 57
- **Feature Tests:** 95
- **Unit Tests:** 40

## Deployment

### Production Checklist

- [ ] Set `APP_DEBUG=false` in `.env`
- [ ] Set `APP_URL` to production domain
- [ ] Configure PostgreSQL database
- [ ] Set `APP_ENV=production`
- [ ] Configure `SANCTUM_STATEFUL_DOMAINS`
- [ ] Set up queue worker (`php artisan queue:work`)
- [ ] Configure SSL/TLS certificate
- [ ] Set up backups
- [ ] Configure logging (e.g., Loggly, Papertrail)
- [ ] Set up monitoring (e.g., Sentry, Bugsnag)
- [ ] Run `php artisan config:cache`
- [ ] Run `php artisan route:cache`
- [ ] Run `php artisan view:cache`
- [ ] Set `APP_KEY` via environment (not in .env)

### Environment Variables

```bash
APP_NAME="Conference Hub"
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://your-domain.com

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=conference_hub
DB_USERNAME=your_user
DB_PASSWORD=your_password

BROADCAST_DRIVER=log
CACHE_DRIVER=redis
FILESYSTEM_DISK=local
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=15

SANCTUM_STATEFUL_DOMAINS=your-domain.com
SANCTUM_EXPIRATION=120
```

## Project Structure

```
├── app/
│   ├── Casts/              # Custom Eloquent casts
│   ├── Http/Controllers/   # API controllers
│   ├── Jobs/               # Background jobs
│   ├── Models/             # Eloquent models
│   ├── Policies/           # Authorization policies
│   └── Services/           # Business logic services
├── database/
│   ├── factories/          # Model factories
│   └── migrations/         # Database migrations
├── routes/
│   └── api.php             # API routes
└── tests/
    ├── Feature/            # HTTP endpoint tests
    │   └── Security/       # Security-specific tests
    └── Unit/               # Unit tests
```

## Contributing

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

### Coding Standards

- Follow PSR-12 coding standards
- Write tests for all new features
- Run tests before committing
- Use TDD approach when possible
- Document security-related changes

## License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Security

For security vulnerabilities, please email security@yourdomain.com rather than using issue tracker.

## Changelog

### v1.0.0 (2026-05-02)
- Initial release
- User authentication with Sanctum
- Conference CRUD operations
- RSVP tracking system
- Comment system with moderation
- API source integration with SSRF protection
- Comprehensive security hardening (16 vulnerabilities fixed)
- 192 automated tests including 57 security tests
