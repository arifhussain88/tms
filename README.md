# Laravel Translation Management Service (TMS)

A high-performance, robust API for managing multi-language translations in distributed systems. Built with Laravel 11, designed for scalability, caching, and developer experience.

## Features

- **RESTful JSON API**: Full CRUD operations for translations, keys, and locales.
- **High Performance**:
  - Validated Search: Enforces locale filters on value searches to prevent full-table scans.
  - Tagging System: Organize translations by context (web, mobile, mail) using efficient many-to-many relationships.
  - Smart Caching: ETag support and tag-based cache invalidation for export endpoints.
  - Optimized Queries: N+1 problem prevention and indexed calls.
- **Security**:
  - Granular Rate Limiting (strict limits for export/search).
  - Validation-first approach to data integrity.

## Tech Stack

- **Framework**: Laravel 11
- **Language**: PHP 8.2+
- **Database**: MySQL 8.0+
- **Testing**: PHPUnit

## Getting Started

### Prerequisites

- PHP >= 8.2
- Composer
- MySQL

### Installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/arifhussain88/tms.git
   cd tms
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```

3. **Environment Setup**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   *Configure your database settings in `.env`.*

4. **Database & Seeding**
   ```bash
   php artisan migrate --seed
   ```

5. **Start the Server**
   ```bash
   php artisan serve
   ```

## API Overview

### Authentication
The API is public and does not currently force authentication, but supports Sanctum if enabled later.

### Rate Limiting
All endpoints have strict rate limiting to prevent abuse.

### Endpoints

| Method | Endpoint | Description | Rate Limit |
|--------|----------|-------------|------------|
| `GET` | `/api/translations` | List with pagination | 60/min |
| `POST` | `/api/translations` | Create new translation | 60/min |
| `GET` | `/api/translations/search` | Search keys/values/tags | 30/min |
| `GET` | `/api/export/{locale}` | Download JSON export | 10/min |

### Search
Search is optimized to require context.
- **By Key**: No restrictions. `?q=login&search_in=key`
- **By Tag**: No restrictions. `?tags=mobile`
- **By Value**: Requires locale. `?q=Welcome&locale=en`

## Testing

Run the comprehensive feature and unit test suite:

```bash
php artisan test
```

## Performance & Security

- **Rate Limiting**: Custom throttle configurations in `AppServiceProvider` protect resource-intensive endpoints like Search and Export.
- **Caching**: The export endpoint uses `Cache-Control` headers and ETags. Backend caching uses tagged cache stores for instant invalidation upon updates.
- **Data Integrity**: Database-level foreign key constraints and cascade deletions ensure clean relational data.
