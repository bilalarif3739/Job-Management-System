# Job Management System API

A Laravel 12 API backend for a job portal. The repository does not currently include the Vue frontend.

## Current features

- Registration and login using manually issued bearer tokens.
- Optional remember-token login.
- Authenticated current-user, logout, and change-password endpoints.
- Email verification and password-reset endpoints.
- Profile viewing and updates, profile-picture upload/removal, and account deletion.
- Candidate profiles and private PDF CV management.
- Candidate saved jobs and job applications.
- Employer applicant review, private CV downloads, status history, and in-app notifications.
- Admin company/job moderation and Candidate job-report workflows.
- Employer company profiles and public company-logo management.
- Employer job drafts and public job browsing.
- Admin user search, activation/suspension, and user-count overview.
- A consistent JSON response envelope with `success`, `message`, and `data` fields.

## Requirements

- PHP 8.2 or newer with the `pdo_mysql` extension enabled.
- Composer.
- MySQL or MariaDB. XAMPP's MySQL service is suitable for local development.

## Local setup (XAMPP / MySQL)

1. Start **MySQL** from the XAMPP Control Panel.
2. Create a new, empty database in phpMyAdmin, for example `job_management_system`.
3. Install PHP dependencies:

   ```powershell
   composer install
   ```

4. Create `.env` from `.env.example` if you do not already have one:

   ```powershell
   Copy-Item .env.example .env
   ```

   If `.env` already exists, edit it instead of overwriting it. Set the project-specific values, for example:

   ```dotenv
   APP_NAME="Job Management System"
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000
   FRONTEND_URL=http://localhost:5173

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=job_management_system
   DB_USERNAME=root
   DB_PASSWORD=

   QUEUE_CONNECTION=database
   DB_QUEUE_TABLE=queue_jobs
   SESSION_DRIVER=file
   CACHE_STORE=file
   ```

   Change `DB_USERNAME` and `DB_PASSWORD` if your XAMPP MySQL account uses different credentials. `QUEUE_CONNECTION=database` stores queued email jobs in MySQL's `queue_jobs` table; run a queue worker with `php artisan queue:work`. The queue table uses this separate name to avoid colliding with the job-portal `jobs` table. The migration renames Laravel's existing queue table without deleting its queued records.

5. Keep your working SMTP settings in `.env`, and do not commit real mail credentials. This app's [mail configuration](config/mail.php) reads `MAIL_SCHEME`; the sample environment file currently uses `MAIL_ENCRYPTION` instead. For SMTP on port 587, configure the scheme and provider values that match your mail service. Email verification code remains in the backend but is deferred for now.
6. Generate the application key, clear cached configuration, and run migrations:

   ```powershell
   php artisan key:generate
   php artisan config:clear
   php artisan migrate
   ```

   Run migrations against a new, empty database. Do not use `migrate:fresh` on a database containing data you need.
7. Set the Admin credentials in `.env` before seeding. Use a unique email and a strong password that meets the auth rules:

   ```dotenv
   ADMIN_NAME="Platform Administrator"
   ADMIN_EMAIL=admin@example.com
   ADMIN_PASSWORD="Choose-A-Strong-Password123!"
   ```

   Then seed the configured Admin account:

   ```powershell
   php artisan db:seed
   ```

   The seeder is repeatable and will not reset the password of an existing Admin account. Do not commit `.env`.
8. Enable public profile-picture URLs:

   ```powershell
   php artisan storage:link
   ```

9. Start the API:

   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   The local API base URL is `http://127.0.0.1:8000`.

## API endpoints

All API routes are prefixed with `/api`. Protected routes require either an `Authorization: Bearer <token>` header or an `X-Remember-Token: <token>` header.

### Authentication

| Method | Path | Access |
| --- | --- | --- |
| `POST` | `/api/auth/register` | Public |
| `POST` | `/api/auth/login` | Public |
| `POST` | `/api/forgetpassword` | Public |
| `POST` | `/api/forgetpassword/{token}` | Public, password-reset token required |
| `GET` | `/api/auth/me` | Authenticated |
| `POST` | `/api/auth/logout` | Authenticated |
| `POST` | `/api/change-password` | Authenticated |

Registration requires `name`, `email`, `password`, and `password_confirmation`; `role` is optional and may be `candidate` or `employer`. Public registration cannot create Admin accounts. Passwords must be at least 8 characters and include uppercase and lowercase letters, a number, and a symbol. Login accepts `email`, `password`, and optional boolean `is_remember`.

The regular login token is returned in `data.token`. Remember login returns `data.remembertoken`; use it in the `X-Remember-Token` header. The API stores token hashes rather than the plain authentication tokens.

### Profile

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/profile` | Authenticated |
| `PATCH` | `/api/profile` | Authenticated |
| `POST` | `/api/profile/picture` | Authenticated, multipart upload |
| `DELETE` | `/api/profile/picture` | Authenticated |
| `DELETE` | `/api/profile` | Authenticated, requires `current_password` |

Profile updates accept `name` and/or `email`. Picture uploads use the multipart field `profile_picture` and accept JPG, JPEG, PNG, or WebP images up to 5 MB.

### Candidate

All Candidate endpoints require a Candidate bearer token. A Candidate can only view or change their own profile and CVs.

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/candidate/profile` | Candidate |
| `PUT` | `/api/candidate/profile` | Candidate |
| `GET` | `/api/candidate/resumes` | Candidate |
| `POST` | `/api/candidate/resumes` | Candidate, multipart PDF upload |
| `PUT` | `/api/candidate/resumes/{resumeId}` | Candidate, replace PDF |
| `PATCH` | `/api/candidate/resumes/{resumeId}/primary` | Candidate |
| `GET` | `/api/candidate/resumes/{resumeId}/download` | Candidate, private download |
| `DELETE` | `/api/candidate/resumes/{resumeId}` | Candidate |
| `GET` | `/api/candidate/saved-jobs` | Candidate; list saved public jobs |
| `POST` | `/api/candidate/saved-jobs` | Candidate; save a public job |
| `DELETE` | `/api/candidate/saved-jobs/{jobId}` | Candidate; remove a saved job |
| `GET` | `/api/candidate/applications` | Candidate; list own applications |
| `POST` | `/api/candidate/applications` | Candidate; apply to a public job |
| `GET` | `/api/candidate/applications/{applicationId}` | Candidate; get own application |
| `GET` | `/api/candidate/job-reports` | Candidate; list own job reports |
| `POST` | `/api/candidate/job-reports` | Candidate; report a public job |

Profile fields are `headline`, `summary`, `phone`, `location`, `skills` (array of strings), and `experience`. CVs are stored on Laravel's private `local` disk; API responses do not include storage paths or public URLs. The default CV size limit is 10 MB and can be changed with `CANDIDATE_RESUME_MAX_KILOBYTES`.

The partner-facing model contract is `CandidateProfile` (one-to-one with `User`, via `user_id`) and `CandidateResume` (one-to-many via `candidate_profile_id`). Resume metadata includes `original_name`, `mime_type`, `file_size`, and `is_primary`. `file_path` is private storage metadata only; do not expose it or construct a public URL from it. Employer-side CV downloads must use an authenticated, authorized download flow.

Saved-job and application actions are limited to publicly visible jobs. Application creation accepts `job_id`, optional `resume_id`, and optional `cover_letter`; omitting `resume_id` uses the Candidate's primary CV if available, while explicitly sending `null` applies without a CV. A selected CV must belong to the Candidate. Applications start with status `applied`, and the initial status-history entry is recorded. The Candidate application details response includes status history. Duplicate applications return `409`; application withdrawal is not currently supported.

To report a public job, submit `job_id`, a `reason` (max 120 characters), and optional `details` (max 10,000 characters) to `/api/candidate/job-reports`. Reports start as `pending`; Candidates can only list their own reports.

### Public Jobs

These endpoints are guest-accessible:

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/jobs` | Public, paginated list and search |
| `GET` | `/api/jobs/{jobId}` | Public; only publicly visible jobs |

The list accepts optional `search` (matches job title, description, location, or company name), `category_id`, partial `location`, exact `job_type`, `page`, and `per_page` (1-100; default 20). A job is returned only when its status is `approved`, its Company is `approved`, its Category is active, and it is not soft-deleted. A null `published_at` means publish immediately; otherwise the scheduled date must have been reached. Public company data includes its name, slug, description, website, location, and logo URL, not its phone or internal status.

### Categories

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/categories` | Public; returns active categories |
| `GET` | `/api/admin/categories` | Admin; includes inactive categories |
| `POST` | `/api/admin/categories` | Admin |
| `PATCH` | `/api/admin/categories/{categoryId}` | Admin; update name and/or `is_active` |

Category slugs are generated by the API. Deactivate categories instead of deleting them so existing jobs retain their category.

### Employer

Employer endpoints require an Employer bearer token. Each Employer can manage only their own company and jobs.

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/employer/company` | Employer |
| `PUT` | `/api/employer/company` | Employer; create or update the company profile |
| `POST` | `/api/employer/company/logo` | Employer, multipart image upload |
| `DELETE` | `/api/employer/company/logo` | Employer |
| `GET` | `/api/employer/jobs` | Employer; paginated list of own jobs |
| `POST` | `/api/employer/jobs` | Employer; create a draft |
| `GET` | `/api/employer/jobs/{jobId}` | Employer; own job only |
| `PUT` | `/api/employer/jobs/{jobId}` | Employer; edit draft or rejected job |
| `DELETE` | `/api/employer/jobs/{jobId}` | Employer; delete draft or rejected job |
| `POST` | `/api/employer/jobs/{jobId}/submit` | Employer; submit draft/rejected job for review |
| `POST` | `/api/employer/jobs/{jobId}/close` | Employer; close an approved job |
| `GET` | `/api/employer/jobs/{jobId}/applications` | Employer; list applicants for an owned job; optional `status` and `per_page` filters |
| `GET` | `/api/employer/applications/{applicationId}` | Employer; get an application for an owned job, including Candidate profile and status history |
| `PATCH` | `/api/employer/applications/{applicationId}/status` | Employer; advance an application or reject it |
| `GET` | `/api/employer/applications/{applicationId}/resume/download` | Employer; securely download the attached private CV |

The first `PUT` requires `name`; later updates may send only changed fields. Supported company fields are `name`, `description`, `phone`, `website`, and `location`. Company slugs are unique. Upload a JPG, JPEG, PNG, or WebP image up to 5 MB using multipart field `logo`; the response returns `logo_url`. Ensure `php artisan storage:link` has been run so public logo URLs resolve. Personal name and email are managed separately through `/api/profile`.

Job creation requires an existing company profile and an active `category_id`. The Employer/company IDs and job status are assigned by the API; new jobs start as `draft`. Submit changes status to `pending`, and is allowed only after the company is approved and while its category remains active. Admins can approve or reject pending jobs. Employers cannot edit pending or approved jobs. Salary bounds are optional, but when both are supplied the maximum must not be less than the minimum.

Applications are scoped to jobs owned by the authenticated Employer. Status transitions move forward from `applied` to `under_review`, `shortlisted`, `interview`, `offered`, and `hired`. `rejected` is allowed from any non-terminal status; `hired` and `rejected` are terminal. Each change is recorded in application status history. Employers can download only the CV attached to applications for their own jobs; the API does not expose private file paths.

### Notifications

These endpoints require any authenticated user and only return or modify that user's notifications.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/notifications` | List notifications with pagination and unread count |
| `PATCH` | `/api/notifications/{notificationId}/read` | Mark one owned notification as read |
| `PATCH` | `/api/notifications/read-all` | Mark all of the signed-in user's notifications as read |

Notifications are stored in the database for in-app use. A new application notifies its Employer; Employer application status changes notify the Candidate; Admin moderation changes notify the affected Employer or reporting Candidate. These notifications do not send email.

### Admin

Admin endpoints require a valid Admin bearer token.

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/admin/overview` | Admin |
| `GET` | `/api/admin/users` | Admin; supports `search`, `role`, `is_active`, and `per_page` filters |
| `PATCH` | `/api/admin/users/{userId}/status` | Admin; JSON body: `{"is_active": false}` |
| `GET` | `/api/admin/companies` | Admin; filter by `status` and search company/owner |
| `PATCH` | `/api/admin/companies/{companyId}/status` | Admin; set company status |
| `GET` | `/api/admin/jobs` | Admin; filter by `status` and search job/company/employer |
| `PATCH` | `/api/admin/jobs/{jobId}/status` | Admin; approve or reject a pending job |
| `GET` | `/api/admin/job-reports` | Admin; filter reports by `status` and search |
| `PATCH` | `/api/admin/job-reports/{reportId}/status` | Admin; update report review status |

Company status accepts `pending`, `approved`, `rejected`, or `suspended`. Job moderation accepts `approved` or `rejected` and only applies to jobs with `pending` status. Approval additionally requires an approved company and active category. Job report status accepts `pending`, `reviewed`, `resolved`, or `dismissed`; each non-pending review records the Admin and review time. Moderation changes notify the affected Employer or report Candidate in-app.

To provision the initial Admin, set `ADMIN_EMAIL` and `ADMIN_PASSWORD` (optionally `ADMIN_NAME`) in your local environment, then run `php artisan db:seed`. The seeder creates one Admin and does not reset an existing Admin's password. Do not commit credentials.

## Job portal data contract

The job-portal domain uses these MySQL tables and relationships:

- `companies`: one company per Employer (`owner_id` is unique); includes phone, description, website, location, and a public logo; company lifecycle is `pending`, `approved`, `rejected`, or `suspended`.
- `categories`: `name`, unique `slug`, and `is_active`.
- `jobs`: belongs to an Employer, Company, and Category; includes title, description, location, `job_type`, optional salary bounds, `published_at`, and lifecycle `draft`, `pending`, `approved`, `rejected`, or `closed`.
- `applications`: belongs to a Candidate and Job, may reference a private `CandidateResume`, accepts an optional cover letter, and enforces one application per Candidate per Job. Status codes are `applied`, `under_review`, `shortlisted`, `interview`, `offered`, `hired`, and `rejected`.
- `saved_jobs`: unique Candidate/Job pairs.
- `application_status_histories`: transition entries with previous/new status, actor, and timestamp.
- `job_reports`: links a Job and reporter; review states are `pending`, `reviewed`, `resolved`, or `dismissed`.
- `notifications`: Laravel's standard polymorphic database notification storage for in-app application and moderation workflow notifications.

Status values are stored as lowercase snake-case codes; frontends may display corresponding labels such as “Under Review”. Candidate resume file paths remain private and must not be exposed in API responses. A Job is not public merely because its status is `approved`; public job queries also require an approved Company, an active Category, no soft deletion, and a reached scheduled publication date (or no scheduled date).

### Other

- `GET /` returns a simple API health message.
- `GET /up` is Laravel's configured health endpoint.

## Email flow notes

- Email verification is deferred. Its backend code remains in place, but the flow is not included in the current Postman collection.
- The password-reset request queues an email job. With `QUEUE_CONNECTION=sync`, it runs immediately; with the database queue, keep `php artisan queue:work` running.
- The current password-reset endpoint also includes its reset token in the API response. Treat that token as sensitive.

## Current limitations

- Admin company, category, job moderation and reports are deferred until the partner-owned models and status/report contracts are agreed.

## Tests

Run the test suite with:

```powershell
php artisan test
```
