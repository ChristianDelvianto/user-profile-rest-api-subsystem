# Niwmi – User Profile Subsystem

![PHP](https://img.shields.io/badge/PHP-8.2-blue)
![Laravel](https://img.shields.io/badge/Laravel-12-red)
[![v1 Feature Tests](https://github.com/ChristianDelvianto/user-profile-rest-api-subsystem/actions/workflows/v1-feature-tests.yml/badge.svg)](https://github.com/ChristianDelvianto/user-profile-rest-api-subsystem/actions/workflows/v1-feature-tests.yml)
[![codecov](https://codecov.io/gh/ChristianDelvianto/user-profile-rest-api-subsystem/graph/badge.svg?token=3YEBEW9KBC)](https://codecov.io/gh/ChristianDelvianto/user-profile-rest-api-subsystem)

<sub>🚧 In Development</sub>

An independent implementation of the user profile subsystem extracted and simplified from **Niwmi**, a social media platform I previously designed, built, and operated.

This repository focuses on backend engineering practices, including modular architecture, data consistency, concurrent operations, and asynchronous processing.

## What’s Inside?

The subsystem currently consists of four modules:

- **Authentication:** Cookie-based authentication using Laravel Sanctum `(v1)`.
- **User Profile:** User profile information and management.
- **Post Like System:** Like/unlike for post.
- **Follow System:** Follow/unfollow operations and relationship management.
- **Notification (Activities) System:** Asynchronous notification processing and activity aggregation.

## Engineering Highlights

- **Data Consistency:** Transactional database operations, relationship integrity, and Redis-backed counter synchronization.
- **Asynchronous Processing:** Queue-driven notification processing and aggregation.
- **Automated Testing:** Feature and integration tests covering validation, authorization, cache, business logic, edge cases, and concurrent operations.

## Tech Stack

| Category | Technology |
|---|---|
| Backend | PHP 8.x, Laravel 12 |
| Database | PostgreSQL |
| Cache & Queue | Redis |
| Authentication | Laravel Sanctum |
| Broadcasting | Laravel Reverb
| Testing | PHPUnit |
| CI | GitHub Actions |

## Development Approach

- Each module has its own development branch, routes, and test suite.
- Modules are developed and tested independently.
- Automated tests cover both expected behavior and potential failure scenarios.

## Frontend Integration (Comming soon)

A separate frontend repository will be provided to demonstrate integration with the backend subsystem, including authentication, profile management, follow system, and notifications.

## Documentation (Coming soon)

Detailed documentation covering architecture, module implementation, engineering decisions, and testing strategies will be maintained in the [`DOCUMENTATIONS/`](DOCUMENTATIONS/) directory.

---

**Project Status:** Actively under development.