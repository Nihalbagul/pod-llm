## Pod LMS – Mock & Grand All-India Tests Platform

Pod LMS is a Laravel 12 application that powers timed mock tests, scheduled national tests, automated ranking, instructor chat support, and bulk exam management for ed-tech institutions.

### Feature Highlights
- Role-based access for Admins, Instructors, and Students (Sanctum-protected APIs).
- Question bank with category tagging, difficulty levels, and MCQ randomisation.
- Mock (rolling) and Grand (fixed window) exams with per-student attempts and auto-grading.
- Real-time national ranking updates for Grand tests.
- Student–Instructor chat workflow with file attachments, admin oversight, and manual instructor assignment.
- CSV import/export utilities and seed data to bootstrap demo content quickly.

## Getting Started

### Prerequisites
- PHP 8.2+
- Composer 2.6+
- SQLite (bundled) or any Laravel-supported database
- Node 18+ (optional, for asset builds)

### Installation
```bash
composer install
cp .env.example .env   # configure DB/mail as needed
php artisan key:generate
php artisan migrate --seed
php artisan storage:link   # required for chat attachments
```

The seeder provisions three default users (`password` for all):
| Role | Email | Notes |
| --- | --- | --- |
| Admin | `admin@podlms.test` | Full access, manage content |
| Instructor | `instructor@podlms.test` | Responds to assigned chats |
| Student | `student@podlms.test` | Can attempt exams and raise doubts |

### Running the App
```bash
php artisan serve
```
Use an API client (Insomnia/Postman) or connect a front-end to `http://localhost:8000/api/v1`.

### Test Suite
```bash
php artisan test
```

## API Overview (prefix `/api/v1`)

### Authentication
- `POST /register` – student sign-up.
- `POST /login` – email/password login.
- `POST /logout` and `GET /me` – protected by `auth:sanctum`.

### Categories (admin)
- `GET /categories` – public list.
- `POST /categories` – create.
- `PUT /categories/{category}` – update.
- `DELETE /categories/{category}` – soft remove.

### Questions (admin only)
- `GET /questions` – filtered/paginated list.
- `GET /questions/{question}` – detail with options.
- `POST /questions` – create question + options.
- `PUT /questions/{question}` – update question.
- `DELETE /questions/{question}` – delete.
- `GET /questions/export` – download CSV snapshot.
- `GET /questions/template` – CSV template with headers.
- `POST /questions/import` – bulk load from CSV (see format below).

**CSV Columns (exact header order)**
```
category_slug,title,body,type,marks,negative_marks,difficulty,tags,options
```
- `tags` – pipe separated list (e.g. `constitution|polity`).
- `options` – JSON array `[{ "value": "...", "is_correct": true }]`.
- MCQ rows must include at least one `is_correct=true`. For `mcq_single`, exactly one correct option.

### Exams
- `GET /exams` – public catalogue (filters by type/category/search).
- `GET /exams/{exam}` – detail (supports `?include=questions,blueprintRules` etc.).
- `GET /exams/{exam}/availability` – status window check.
- `GET /exams/{exam}/ranking` – leaderboard for Grand tests.
- `POST /exams` / `PUT /exams/{exam}` / `DELETE /exams/{exam}` – admin management.
- `POST /exams/{exam}/publish|unpublish` – toggle visibility.
- `POST /exams/{exam}/start` – student attempt initialisation.
- `POST /exam-attempts/{attempt}/submit` – submit answers (auto-graded).
- `GET /exam-attempts/{attempt}` – view attempt summary (owner/admin).

### Chat & Doubts
- `GET /chats` – admin/instructor view all relevant chats; students see their own.
- `POST /chats` – student raises new doubt (optional file upload).
- `GET /chats/{chat}` – conversation history.
- `POST /chats/{chat}/reply` – instructor/student response.
- `POST /chats/{chat}/assign` – admin assigns instructor.
- `POST /chats/{chat}/resolve` – instructor/admin resolution.

## Data Model Snapshot
- `categories` – hierarchical grouping for exams and instructors.
- `questions` & `question_options` – bank with tagging metadata.
- `exams`, `exam_blueprint_rules`, `exam_question` – scheduling and randomisation.
- `exam_enrollments`, `exam_attempts`, `exam_attempt_answers` – attempt lifecycle.
- `chats`, `chat_messages` – instructor support channel.
- Pivot tables: `category_instructor`, `instructor_student`.

## Developer Notes & Next Steps
- Attachments currently use the public disk – consider integrating S3/GCS and virus scanning for production.
- Optional AI chatbot replies can be added by hooking into `ChatController@store` events.
- Queue-intensive workflows (notifications, grading) can move to jobs once Redis/queue driver is configured.
- Consider adding feature tests covering import/export, grading edge cases, and chat flows.

## Useful Commands
```bash
# Rebuild database with demo data
php artisan migrate:fresh --seed

# Lint & format
./vendor/bin/pint

# Generate API tokens
php artisan tinker
```

Feel free to adapt the seed data, CSV structure, or routing to plug in your front-end UI or mobile app. With the provided scaffolding the platform is production-ready once a UI, billing, and notification layer are connected. Enjoy building!

