# Job Management System API

A Laravel 12 API backend for a job portal. The repository does not currently include the Vue frontend.

## Current features

- Registration and login using manually issued bearer tokens.
- Optional remember-token login.
- Authenticated current-user, logout, and change-password endpoints.
- Email verification and password-reset endpoints.
- Profile viewing and updates, profile-picture upload/removal, and account deletion.
- Candidate profiles and private PDF CV management.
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
   SESSION_DRIVER=file
   CACHE_STORE=file
   ```

   Change `DB_USERNAME` and `DB_PASSWORD` if your XAMPP MySQL account uses different credentials. `QUEUE_CONNECTION=database` stores queued email jobs in MySQL; run a queue worker with `php artisan queue:work`.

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

Profile fields are `headline`, `summary`, `phone`, `location`, `skills` (array of strings), and `experience`. CVs are stored on Laravel's private `local` disk; API responses do not include storage paths or public URLs. The default CV size limit is 10 MB and can be changed with `CANDIDATE_RESUME_MAX_KILOBYTES`.

The partner-facing model contract is `CandidateProfile` (one-to-one with `User`, via `user_id`) and `CandidateResume` (one-to-many via `candidate_profile_id`). Resume metadata includes `original_name`, `mime_type`, `file_size`, and `is_primary`. `file_path` is private storage metadata only; do not expose it or construct a public URL from it. Employer-side CV downloads must use an authenticated, authorized download flow.

### Admin

Admin endpoints require a valid Admin bearer token.

| Method | Path | Access |
| --- | --- | --- |
| `GET` | `/api/admin/overview` | Admin |
| `GET` | `/api/admin/users` | Admin; supports `search`, `role`, `is_active`, and `per_page` filters |
| `PATCH` | `/api/admin/users/{userId}/status` | Admin; JSON body: `{"is_active": false}` |

To provision the initial Admin, set `ADMIN_EMAIL` and `ADMIN_PASSWORD` (optionally `ADMIN_NAME`) in your local environment, then run `php artisan db:seed`. The seeder creates one Admin and does not reset an existing Admin's password. Do not commit credentials.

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
