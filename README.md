# Hitayu CRM / OMS

Hitayu CRM / OMS is a Laravel based CRM and order management system for Shopify order intake, payment webhooks, Shiprocket tracking, notifications, IVR callbacks, activity logging, and operational dashboards.

This README is the team guide for setting up the project and extending it with the same architecture and coding standards across every module.

## Tech Stack

- PHP 8.2+
- Laravel 12
- MySQL or SQLite for local testing
- Laravel queues for external integrations
- Laravel Pint for formatting
- PHPStan/Larastan at max level for static analysis
- PHPUnit feature and unit tests

## Local Setup

1. Clone the project and open the project directory.

```bash
cd "C:\xampp\htdocs\Hitayu CRM\hitayu-crm"
```

2. Install dependencies.

```bash
composer install
```

3. Create the environment file.

```bash
copy .env.example .env
```

4. Generate the application key.

```bash
php artisan key:generate
```

5. Configure database values in `.env`.

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hitayu_crm
DB_USERNAME=root
DB_PASSWORD=
```

6. Run migrations and seeders.

```bash
php artisan migrate --seed
```

7. Start the application.

```bash
php artisan serve
```

8. Start the queue worker in another terminal.

```bash
php artisan queue:work
```

## Useful Commands

```bash
php artisan migrate:fresh --seed
php artisan test
vendor\bin\pint --test
vendor\bin\phpstan analyse --memory-limit=1G
composer quality
php artisan optimize:clear
php artisan route:list
```

Use `composer quality` before pushing or merging code. It runs formatting check, static analysis, and tests.

## Environment Keys

```dotenv
SHOPIFY_STORE_DOMAIN=
SHOPIFY_WEBHOOK_SECRET=
SHOPIFY_ADMIN_ACCESS_TOKEN=
SHOPIFY_ADMIN_CLIENT_ID=
SHOPIFY_ADMIN_CLIENT_SECRET=
SHOPIFY_ADMIN_SESSION_TOKEN=
SHOPIFY_ADMIN_GRANT_TYPE=client_credentials
SHOPIFY_API_VERSION=2026-04
SHOPIFY_ORDER_SYNC_ENABLED=false

SHIPROCKET_EMAIL=
SHIPROCKET_PASSWORD=
SHIPROCKET_WEBHOOK_TOKEN=
SHIPROCKET_WEBHOOK_QUEUE_ENABLED=true
SHIPROCKET_QUEUE=shiprocket
SHIPROCKET_PICKUP_LOCATION=
SHIPROCKET_CREATE_ORDERS_ENABLED=true
SHIPROCKET_DEFAULT_LENGTH=10
SHIPROCKET_DEFAULT_BREADTH=10
SHIPROCKET_DEFAULT_HEIGHT=10
SHIPROCKET_DEFAULT_WEIGHT=0.5
SHIPROCKET_SYNC_ENABLED=false
SHIPROCKET_SYNC_LIMIT=100
SHIPROCKET_SYNC_DAYS=30

WHATSAPP_PROVIDER=meta
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_VERIFY_TOKEN=

SMS_PROVIDER=exotel
SMS_API_KEY=
SMS_API_TOKEN=
SMS_SENDER_ID=

PAYMENT_PROVIDER=payu
PAYU_MERCHANT_KEY=
PAYU_MERCHANT_SALT=
PAYU_BASE_URL=https://test.payu.in/_payment
RAZORPAY_KEY=
RAZORPAY_SECRET=
RAZORPAY_WEBHOOK_SECRET=
CASHFREE_APP_ID=
CASHFREE_SECRET_KEY=
CASHFREE_ENVIRONMENT=sandbox
CASHFREE_API_VERSION=2023-08-01

IVR_PROVIDER=exotel
EXOTEL_API_KEY=
EXOTEL_API_TOKEN=
EXOTEL_ACCOUNT_SID=
EXOTEL_CALLER_ID=
```

## Webhook URLs

- `POST /api/webhooks/shopify/orders/create`
- `POST /api/webhooks/shopify/orders/updated`
- `POST /api/webhooks/shopify/orders/cancelled`
- `POST /api/webhooks/shopify/refunds/create`
- `POST /api/webhooks/shiprocket/tracking`
- `POST /api/webhooks/shiprocket/ndr`
- `POST /api/webhooks/carrier/tracking` (recommended Shiprocket tracking URL)
- `POST /api/webhooks/payment/razorpay`
- `POST /api/webhooks/payment/cashfree`
- `POST /api/webhooks/whatsapp/status`
- `POST /api/webhooks/sms/status`
- `POST /api/webhooks/ivr/call-status`

### Shiprocket Tracking Webhook

Configure Shiprocket tracking callbacks to:

```text
https://your-domain.com/api/webhooks/carrier/tracking
```

If `SHIPROCKET_WEBHOOK_TOKEN` is set, send it as one of:

```text
x-api-key: your-token
x-shiprocket-token: your-token
Authorization: Bearer your-token
```

Tracking webhooks are queued by default with `SHIPROCKET_WEBHOOK_QUEUE_ENABLED=true` and processed on the `SHIPROCKET_QUEUE` queue. For direct testing, post to:

```text
/api/webhooks/carrier/tracking?mode=direct
```

## Project Structure

```text
app/
  DTOs/                 Data transfer objects for view/service data
  Enums/                Order, payment, shipment and other fixed states
  Events/               Domain events
  Http/
    Controllers/        Thin controllers only
    Middleware/         Request middleware such as activity recording
    Requests/           Form Request validation classes
  Jobs/                 Queued work for imports, webhooks and notifications
  Listeners/            Event listeners
  Models/               Eloquent models and relationships
  Observers/            Model observers for activity logging and lifecycle hooks
  Policies/             Policy based authorization
  Repositories/
    Contracts/          Repository interfaces
    Eloquent/           Eloquent implementations
  Services/             Business logic and integration orchestration

database/
  factories/            Model factories for tests
  migrations/           Database schema
  seeders/              Roles, permissions and admin users

resources/views/
  components/           Reusable Blade components
  crm/                  CRM pages
  layout/               Shared CRM layout
    partials/           Layout partials for header/footer/loader shell pieces

routes/
  web.php               Browser routes
  api.php               API and webhook routes

tests/
  Feature/              Feature and architecture tests
  Unit/                 Unit tests for DTOs/services
```

## Architecture Followed

The project follows Enterprise Laravel Architecture:

- Action classes for single domain operations
- Repository Pattern
- Service Layer Pattern
- DTO Pattern
- Observer Pattern
- Policy Based Authorization
- Event Driven Architecture
- Queue based external integrations
- Activity logging
- Integration logging
- Reusable Blade components
- PSR-12 formatting through Laravel Pint
- PHPStan/Larastan max level
- Eager loading for relationship reads
- No business logic in controllers
- No direct database queries in views
- Mandatory feature and unit tests

## ERP Lifecycle Scope

The ERP is designed around this complete order lifecycle:

```text
Shopify Order
  -> Calling Team
  -> Payment Collection
  -> Packing
  -> Shiprocket
  -> Delivery
  -> NDR / RTO
  -> Reports
```

Supported order sources:

- Shopify webhooks/API
- Manual calling orders
- Abandoned carts/checkouts

Core lifecycle modules:

- Shopify order import and duplicate prevention
- Manual order creation path
- Abandoned cart recovery
- Round-robin calling team assignment
- Calling outcomes and followups
- IVR/call logs and recordings
- Payment links, PayU transactions, COD and manual collections
- SMS and WhatsApp communication logs
- Packing workflow
- Shiprocket shipment, AWB, label, manifest and tracking flow
- NDR and RTO management
- Dynamic statuses through `status_master`
- Activity logs and audit logs
- Automation rules
- Reports and exports

Current foundation tables include:

- `order_assignments`
- `order_followups`
- `payment_transactions`
- `payment_links`
- `call_recordings`
- `sms_logs`
- `whatsapp_logs`
- `communication_templates`
- `audit_logs`
- `automation_rules`
- `settings`
- `status_master`

The first domain action pattern is implemented in `app/Actions/AssignOrderRoundRobinAction.php`.

## Request Flow

Use this flow for normal pages:

```text
Route
  -> Controller
  -> Form Request validation, when state changing
  -> Policy authorization
  -> Service
  -> Repository
  -> Model
  -> DTO or View Data
  -> Blade View
```

Use this flow for external webhooks:

```text
Webhook Route
  -> WebhookController
  -> WebhookRequest
  -> Intake Service
  -> Webhook Log
  -> Queue Job
  -> Processing Service
  -> Domain Model Updates
  -> Activity Log / Integration Log
```

Use this flow for model state changes:

```text
Controller or Job
  -> Service
  -> Domain Event
  -> Listener
  -> ActivityLogService
```

## Module Implementation Checklist

Every new business module must include:

- Migration
- Model
- Form Request
- Policy
- Service
- Repository contract
- Repository implementation
- Observer when model lifecycle logging is needed
- Activity log coverage
- Permission mapping
- Feature test
- Unit test where business rules exist
- Blade component reuse where UI is needed
- README or internal documentation update when behavior changes

Example module layout:

```text
app/Models/Customer.php
app/Http/Requests/StoreCustomerRequest.php
app/Http/Requests/UpdateCustomerRequest.php
app/Policies/CustomerPolicy.php
app/Services/CustomerService.php
app/Repositories/Contracts/CustomerRepositoryInterface.php
app/Repositories/Eloquent/EloquentCustomerRepository.php
app/Observers/CustomerObserver.php
tests/Feature/CustomerManagementTest.php
tests/Unit/CustomerServiceTest.php
```

## Naming Conventions

Classes must use PascalCase:

```php
UserService
LoanService
OrderWorkflowService
CustomerService
InventoryReservationService
```

Methods must use camelCase:

```php
calculateInterest()
getUserDetails()
createShipment()
processTrackingWebhook()
```

Variables must use snake_case:

```php
$customer_name
$loan_amount
$order_status
$tracking_url
```

Database columns must use snake_case:

```text
customer_id
loan_amount
created_by
updated_by
deleted_by
```

## File Length Rules

- Controllers: maximum 300 lines
- Services: maximum 500 lines
- Methods: maximum 100 lines

These rules are enforced by `tests/Feature/ArchitectureStandardsTest.php`.

## Controller Standards

Controllers must stay thin.

Allowed in controllers:

- Accept requests
- Call Form Request validated data
- Authorize using policies
- Call services
- Return response or view

Not allowed in controllers:

- Business logic
- Direct inventory/payment/shipment logic
- Inline `$request->validate([...])`
- Direct provider integration logic
- Heavy queries

Correct pattern:

```text
OrderController
  -> OrderService
  -> InventoryService
  -> NotificationService
```

## Service Layer Standards

Every business module needs a service layer. Services own business decisions and reusable workflows.

Examples:

- `AuthenticationService`
- `DashboardService`
- `OrderReadService`
- `OrderWorkflowService`
- `PaymentGatewayService`
- `ShiprocketTrackingService`
- `ShopifyWebhookService`
- `ShopifyOrderImportService`
- `NotificationService`

Services may call repositories, jobs, events, and other services. Controllers should not duplicate service logic.

## Repository Standards

Repositories isolate read/write persistence details.

Rules:

- Create an interface in `app/Repositories/Contracts`.
- Create an Eloquent implementation in `app/Repositories/Eloquent`.
- Bind the interface to implementation in `AppServiceProvider`.
- Return typed models, paginators, collections, or DTOs.
- Eager load relationships inside repositories when the view/service needs them.

## DTO Standards

DTOs are used when a service returns structured data to controllers or views.

Examples:

- `DashboardData`
- `HeaderViewData`
- `NotificationIndexData`
- `OrderFilterData`

DTOs should be readonly where possible and should expose `toViewData()` when passing data to Blade.

## Validation Standards

Every POST, PUT, PATCH, and DELETE controller action must use Form Request validation.

Allowed:

```php
public function store(StoreOrderRequest $request, OrderService $service)
```

Not allowed:

```php
$request->validate([...]);
```

This is enforced by `ArchitectureStandardsTest`.

## Authorization Standards

Use policies for authorization.

Allowed:

```php
$this->authorize('view', $order);
$this->authorize('update', $order);
```

Not allowed:

```php
auth()->user()->role == 'admin';
$user->is_admin;
```

Add a policy for every module that has restricted actions.

## Authentication Standards

Authentication must include:

- Password hashing
- Session management
- Failed login tracking
- Login history
- Account locking
- Login and logout activity logging

Implemented files:

- `app/Http/Requests/LoginRequest.php`
- `app/Services/AuthenticationService.php`
- `app/Models/LoginHistory.php`
- `tests/Feature/AuthenticationStandardsTest.php`

For API token authentication, use Laravel Sanctum or Passport before exposing protected APIs to external clients.

## Database Design Standards

Every business table should include:

- `id`
- `created_at`
- `updated_at`
- `created_by`
- `updated_by`
- `deleted_at`
- `deleted_by`

Foreign keys are mandatory wherever possible.

Indexes are required on:

- Foreign keys
- Search fields
- Report fields
- Status fields used in filters
- Provider/event IDs used for webhook idempotency

## Activity Log Policy

Mandatory events:

- Created
- Updated
- Deleted
- Restored
- Approved
- Rejected
- Assigned
- Login
- Logout

Activity logging uses `activity_logs`.

Required columns:

- `user_id`
- `module`
- `record_id`
- `action`
- `old_data`
- `new_data`
- `ip_address`
- `created_at`

Use `ActivityLogService` from services, observers, listeners, middleware, and authentication flows.

## Queue Standards

Queue these operations:

- Emails
- SMS
- WhatsApp notifications
- Reports
- Large imports
- Large exports
- External webhook processing
- Provider API calls

Recommended production queue driver: Redis.

Local queue worker:

```bash
php artisan queue:work
```

## Logging Standards

Allowed:

```php
Log::info()
Log::warning()
Log::error()
```

Forbidden in production code:

```php
dd()
dump()
print_r()
var_dump()
```

The forbidden debug calls are checked by `ArchitectureStandardsTest`.

## Performance Standards

Use:

- Eager loading with `with()`
- Pagination with `paginate()`
- Database indexes
- Caching with `Cache::remember()` when data is reused
- Queue processing for slow work

Avoid:

- N+1 queries
- Unindexed searches
- Heavy loops in controllers
- Direct DB calls from Blade views

## Blade Standards

- Reuse components from `resources/views/components`.
- Keep views presentation focused.
- Do not query the database in Blade.
- Do not put business rules in Blade.
- Build shared layout behavior in services or view composers.

## External Integration Standards

External systems must be handled through:

- Intake controller
- Form Request
- Service
- Webhook/integration log
- Queue job
- Processing service
- Activity/integration log

Provider-specific signature verification and retry policies belong in integration services, not controllers.

## Code Review Checklist

Before merge:

- Validation added
- Policy added
- Observer added when model lifecycle logging is needed
- Activity log added
- Integration log added for external calls
- No N+1 queries
- Security checked
- Feature tests added
- Unit tests added where business logic exists
- Documentation updated
- `composer quality` passed

## Monitoring Standards

Track in production:

- Application errors
- API failures
- Queue failures
- Slow queries
- Memory usage
- CPU usage
- Corrective actions
- Preventive actions

## Backup Policy

- Database backup: daily
- File backup: daily
- Retention: 90 days
- Restore testing: quarterly

## Architecture Review Checklist

Review every major feature for:

- Scalability
- Security
- Performance
- Maintainability
- Availability

## Production Release Checklist

Before deployment:

- Tests passed
- Static analysis passed
- Pint passed
- Code review approved
- Migration reviewed
- Backup taken
- Rollback prepared
- Monitoring enabled
- Queue worker configured
- Scheduler configured if scheduled jobs exist

## Current Quality Gates

Run these before handing code to another team member:

```bash
vendor\bin\pint --test
vendor\bin\phpstan analyse --memory-limit=1G
php artisan test
```

The current suite includes architecture tests that enforce important project standards automatically.
