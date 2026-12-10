# Kalavanta Edutech Staff Portal (MVC + 3-Database Architecture)

Self-contained PHP 8 MVC application for staff operations, using three separate databases:

- **`staff`** (`groott_o1_staff`) — Staff authentication (`staff_users`)
- **`student`** (`groott_o1_student`) — Student profiles, attendance (`student_attendance`), and submissions (`assessment_submissions`)
- **`content`** (`groott_o1_content`) — Curricula, modules, lessons, assessments (`assignments`), notices (`portal_notices`), career openings (`career_openings`), company projects (`company_projects`), and `portal_settings`

## Directory Layout

- `app/Core/` — `Env`, `Database` (`staff()`, `student()`, `content()`), `Request`, `Response`, `Router`, `Session`, `Csrf`, `View`
- `app/Controllers/` — `AuthController`, `DashboardController`, `AcademicsController`, `AttendanceController`, `NoticeController`, `OpeningController`, `ProjectController`, `ReportController`, `SettingController`, `DiagnosticsController`
- `app/Models/` — `StaffUser`, `Student`, `Attendance`, `Submission`, `Curriculum`, `Assignment`, `Notice`, `Opening`, `Project`, `Setting`
- `app/Middleware/` — `AuthMiddleware`, `CsrfMiddleware`
- `app/Services/` — `SchemaService`
- `app/Views/` — Layouts, partials, and page views
- `config/` — `app.php`, `database.php`, `mail.php`
- `database/` — `schema_staff.sql`, `schema_student.sql`, `schema_content.sql`, `setup_local.php`, `switch_db.php`, `create_staff.php`
- `public/` — Document root (`public/index.php`, `public/portal.css`, `public/assets/`)
- `routes/web.php` — Route definitions (supports clean routes and legacy `.php` redirects)

## Local Setup & Commands

1. Configure `.env` (`DB_TARGET=local` is active by default).
2. Initialize the 3 local databases and tables:
   ```bash
   php database/setup_local.php
   ```
3. Create or update a staff account:
   ```bash
   php database/create_staff.php arif@groott.in "<password>" "Arif"
   ```
4. Check or switch database targets (`local` / `remote`):
   ```bash
   php database/switch_db.php status
   php database/switch_db.php local
   php database/switch_db.php remote
   ```
5. Run locally:
   ```bash
   php -S localhost:8000 -t public
   ```
   (Or `php -S localhost:8000 index.php` from the project root.)
