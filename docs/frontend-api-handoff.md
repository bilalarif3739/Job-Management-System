# Frontend API Integration Guide

This is the human-readable contract for the implemented backend APIs. Import the Postman collection linked at the end to send requests and inspect real responses. Email verification is intentionally deferred and its endpoint is not included here.

## 1. Configure the API client

Set the API base URL for the environment:

```text
Local:        http://127.0.0.1:8000
Frontend URL: {{baseUrl}}/api/...
```

For protected JSON requests, send:

```http
Accept: application/json
Authorization: Bearer <token>
Content-Type: application/json
```

Use the token returned by login. If login uses `is_remember: true`, use the returned remember token in `X-Remember-Token` instead of `Authorization`. Do not send both token forms in a request.

For multipart requests, send the auth and `Accept` headers but let the browser/HTTP client set the multipart `Content-Type` and boundary.

All successful JSON responses use this envelope:

```json
{
  "success": true,
  "message": "Request message.",
  "data": {}
}
```

Paginated responses include a `data.pagination` object with `current_page`, `last_page`, `per_page`, and `total`. Lists that are not paginated return the named array in `data`.

Authentication/role failures normally return `401` or `403`; missing or non-owned records return `404`; invalid lifecycle actions and duplicate actions may return `409`; field validation errors return `422`. Handle both the API's error envelope and Laravel's standard validation-error response (`message` and `errors`).

## 2. Authentication and password

Registration and login are public. Registration creates only Candidate or Employer accounts; Admin accounts are provisioned separately.

| Method | Path | Access |
| --- | --- | --- |
| `POST` | `/api/auth/register` | Public |
| `POST` | `/api/auth/login` | Public |
| `POST` | `/api/forgetpassword` | Public |
| `POST` | `/api/forgetpassword/{resetToken}` | Public |
| `POST` | `/api/change-password` | Authenticated |
| `GET` | `/api/auth/me` | Authenticated |
| `POST` | `/api/auth/logout` | Authenticated |

### Register

```json
{
  "name": "Taylor Candidate",
  "email": "taylor@example.com",
  "role": "candidate",
  "password": "Password123!",
  "password_confirmation": "Password123!"
}
```

`role` is optional and may be `candidate` or `employer`; it defaults to Candidate. Passwords must be at least 8 characters and contain uppercase, lowercase, a number, and a symbol. `password_confirmation` must match.

### Login

```json
{
  "email": "taylor@example.com",
  "password": "Password123!",
  "is_remember": false
}
```

`is_remember` is optional and defaults to `false`. A regular login returns `data.token`. A remember login returns `data.remembertoken`. Store the chosen token securely; do not put it in a URL.

### Request password reset

```json
{
  "email": "taylor@example.com"
}
```

The current endpoint returns a `reset-pass-token` in its response data as well as dispatching the reset email. Use the token in the reset URL path.

### Set a new password

`POST /api/forgetpassword/{resetToken}`:

```json
{
  "password": "NewPassword123!",
  "password_confirmation": "NewPassword123!"
}
```

### Change password while signed in

`POST /api/change-password`:

```json
{
  "old_password": "Password123!",
  "new_password": "NewPassword456!",
  "new_password_confirmation": "NewPassword456!"
}
```

### Current user and logout

`GET /api/auth/me` returns the signed-in user under `data.user`. `POST /api/auth/logout` has no body; it revokes the active token (or clears the remember token).

## 3. Shared user profile

All routes require an authenticated token.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/profile` | Get name, email, and profile-picture URL |
| `PATCH` | `/api/profile` | Update name and/or email |
| `POST` | `/api/profile/picture` | Upload/replace profile picture |
| `DELETE` | `/api/profile/picture` | Remove profile picture |
| `DELETE` | `/api/profile` | Delete account |

### Update user details

Send one or both fields:

```json
{
  "name": "Taylor Candidate",
  "email": "taylor.new@example.com"
}
```

### Upload a profile picture

Use `multipart/form-data` with a file field named `profile_picture`. JPG, JPEG, PNG, and WebP files up to 5 MB are accepted. The response includes `data.user.profile_picture_url`.

### Delete account

`DELETE /api/profile` requires:

```json
{
  "current_password": "Password123!"
}
```

## 4. Candidate profile and resumes

All routes require a Candidate token.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/candidate/profile` | Get Candidate profile and resume metadata |
| `PUT` | `/api/candidate/profile` | Create or update Candidate profile |
| `GET` | `/api/candidate/resumes` | List own resumes |
| `POST` | `/api/candidate/resumes` | Upload a resume |
| `PUT` | `/api/candidate/resumes/{resumeId}` | Replace a resume |
| `PATCH` | `/api/candidate/resumes/{resumeId}/primary` | Set primary resume |
| `GET` | `/api/candidate/resumes/{resumeId}/download` | Download own private resume |
| `DELETE` | `/api/candidate/resumes/{resumeId}` | Delete own resume |

### Candidate profile body

`PUT /api/candidate/profile` accepts one or more of:

```json
{
  "headline": "Backend Engineer",
  "summary": "Experienced in building APIs.",
  "phone": "+1 416 555 0100",
  "location": "Toronto",
  "skills": ["PHP", "Laravel", "MySQL"],
  "experience": "Five years building web applications."
}
```

`headline` max 160 characters; `summary` max 5,000; `phone` max 30; `location` max 255; `skills` is an array of up to 50 strings, each max 100; `experience` max 10,000.

### Upload or replace resume

Use `multipart/form-data` with the file field `file`. Upload may also include boolean `is_primary`. Only PDF files are accepted; the default maximum is 10 MB. Resume responses include metadata (`id`, `original_name`, `mime_type`, `file_size`, `is_primary`, timestamps), never the private storage path.

## 5. Candidate saved jobs, applications, and job reports

All routes require a Candidate token and are scoped to that Candidate.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/candidate/saved-jobs` | List saved jobs that are still public |
| `POST` | `/api/candidate/saved-jobs` | Save a public job |
| `DELETE` | `/api/candidate/saved-jobs/{jobId}` | Remove a saved job |
| `GET` | `/api/candidate/applications` | List own applications |
| `POST` | `/api/candidate/applications` | Apply to a public job |
| `GET` | `/api/candidate/applications/{applicationId}` | Get own application and status history |
| `GET` | `/api/candidate/job-reports` | List own job reports |
| `POST` | `/api/candidate/job-reports` | Report a public job |

### Save a job

`POST /api/candidate/saved-jobs`:

```json
{
  "job_id": 42
}
```

Saving a non-public job returns `404`; saving the same job twice returns `409`.

### Apply to a job

`POST /api/candidate/applications`:

```json
{
  "job_id": 42,
  "resume_id": 7,
  "cover_letter": "I am interested in this role."
}
```

`job_id` is required. `resume_id` and `cover_letter` are optional; cover letter max 10,000 characters. If `resume_id` is omitted, the Candidate's primary resume is used if available. Send `"resume_id": null` to apply without a resume. A selected resume must belong to the Candidate. Applications start at `applied`; duplicate applications return `409`. Withdrawal is not implemented.

### Report a job

`POST /api/candidate/job-reports`:

```json
{
  "job_id": 42,
  "reason": "Misleading information",
  "details": "The listing contains inaccurate information."
}
```

`job_id` and `reason` are required; `reason` max 120 characters and optional `details` max 10,000. Only publicly visible jobs can be reported. Reports start as `pending`.

## 6. Public categories and job browsing

These read endpoints are guest-accessible:

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/categories` | List active categories |
| `GET` | `/api/jobs` | Search/list publicly visible jobs |
| `GET` | `/api/jobs/{jobId}` | Get public job details |

`GET /api/jobs` accepts optional query parameters:

| Parameter | Meaning |
| --- | --- |
| `search` | Partial match on title, description, location, or company name |
| `category_id` | Active category ID |
| `location` | Partial location match |
| `job_type` | Exact job type |
| `page` | Page number, starting at 1 |
| `per_page` | 1–100; defaults to 20 |

Only approved jobs with an approved company, active category, and reached publication date (or no `published_at`) are public. Public company data omits phone and internal status.

## 7. Employer company and job management

All routes require an Employer token and are scoped to that Employer.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/employer/company` | Get own company profile |
| `PUT` | `/api/employer/company` | Create/update company profile |
| `POST` | `/api/employer/company/logo` | Upload/replace company logo |
| `DELETE` | `/api/employer/company/logo` | Remove company logo |
| `GET` | `/api/employer/jobs` | List own jobs |
| `POST` | `/api/employer/jobs` | Create a job draft |
| `GET` | `/api/employer/jobs/{jobId}` | Get an owned job |
| `PUT` | `/api/employer/jobs/{jobId}` | Update an editable job |
| `DELETE` | `/api/employer/jobs/{jobId}` | Delete a draft/rejected job |
| `POST` | `/api/employer/jobs/{jobId}/submit` | Submit job for Admin review |
| `POST` | `/api/employer/jobs/{jobId}/close` | Close an approved job |

### Create/update company

`PUT /api/employer/company`:

```json
{
  "name": "Northwind Hiring",
  "description": "A growing company.",
  "phone": "+1 416 555 0100",
  "website": "https://northwind.example",
  "location": "Toronto"
}
```

The first request requires `name`; later updates may send only changed fields. `description` max 10,000 characters, `phone` max 30, and `website`/`location` max 255. New company profiles start as `pending`; Employers cannot change status. Personal name/email are managed through `/api/profile`.

### Upload company logo

`POST /api/employer/company/logo` uses multipart file field `logo`. JPG, JPEG, PNG, or WebP up to 5 MB are accepted. The company profile must exist first; response includes `data.company.logo_url`.

### Create/update job

`POST /api/employer/jobs`:

```json
{
  "category_id": 1,
  "title": "Backend Developer",
  "description": "Build reliable APIs.",
  "location": "Toronto",
  "job_type": "full_time",
  "salary_min": 70000,
  "salary_max": 100000
}
```

Required: `category_id`, `title`, `description`, `location`, `job_type`. Category must be active. `job_type` is a string max 40 (not a fixed enum). Salary values are optional and non-negative; if both are set, `salary_max` must be at least `salary_min`.

The company profile must exist. New jobs always start as `draft`; client-supplied status and ownership IDs are not used. `PUT /api/employer/jobs/{jobId}` accepts one or more of the editable fields above. Only `draft` or `rejected` jobs can be edited/deleted. Submission requires an approved company and active category, and changes status to `pending`.

## 8. Employer applicant review

All routes require an Employer token. Applicant data and resume downloads are restricted to applications for the Employer's jobs.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/employer/jobs/{jobId}/applications` | List applicants for an owned job |
| `GET` | `/api/employer/applications/{applicationId}` | Get an owned application/history |
| `PATCH` | `/api/employer/applications/{applicationId}/status` | Change application status |
| `GET` | `/api/employer/applications/{applicationId}/resume/download` | Download attached private resume |

The applicant list accepts optional `status` and `per_page`.

`PATCH /api/employer/applications/{applicationId}/status`:

```json
{
  "status": "under_review"
}
```

Statuses progress `applied` → `under_review` → `shortlisted` → `interview` → `offered` → `hired`. `rejected` is allowed from any non-terminal status; `hired` and `rejected` are terminal. Successful changes are added to status history and notify the Candidate. Resume paths are never exposed in JSON.

## 9. Admin APIs

All Admin routes require an Admin token.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/admin/overview` | User-count overview |
| `GET` | `/api/admin/users` | Search/list users |
| `PATCH` | `/api/admin/users/{userId}/status` | Activate/suspend user |
| `GET` | `/api/admin/categories` | List active and inactive categories |
| `POST` | `/api/admin/categories` | Create category |
| `PATCH` | `/api/admin/categories/{categoryId}` | Update category |
| `GET` | `/api/admin/companies` | List/filter companies |
| `PATCH` | `/api/admin/companies/{companyId}/status` | Set company status |
| `GET` | `/api/admin/jobs` | List/filter jobs |
| `PATCH` | `/api/admin/jobs/{jobId}/status` | Approve/reject pending job |
| `GET` | `/api/admin/job-reports` | List/filter job reports |
| `PATCH` | `/api/admin/job-reports/{reportId}/status` | Update report review status |

### Search/filter lists

- `GET /api/admin/users`: optional `search`, `role`, `is_active`, `per_page`.
- `GET /api/admin/companies`: optional `status`, `search`, `per_page`.
- `GET /api/admin/jobs`: optional `status`, `search`, `per_page`.
- `GET /api/admin/job-reports`: optional `status`, `search`, `per_page`.

For company/job/report lists, `per_page` is 1–100 and defaults to 20. Company search covers company name/location/owner email; job search covers title/company/employer email; report search covers reason/job title.

### User status

`PATCH /api/admin/users/{userId}/status`:

```json
{
  "is_active": false
}
```

Suspending a user revokes their active tokens. An Admin cannot suspend their own account.

### Categories

Create with `POST /api/admin/categories`:

```json
{
  "name": "Engineering",
  "is_active": true
}
```

`is_active` is optional and defaults to `true`; slug is generated by the API. `PATCH /api/admin/categories/{categoryId}` accepts `name`, `is_active`, or both:

```json
{
  "is_active": false
}
```

### Company/job moderation

`PATCH /api/admin/companies/{companyId}/status`:

```json
{
  "status": "approved"
}
```

Company statuses: `pending`, `approved`, `rejected`, `suspended`.

`PATCH /api/admin/jobs/{jobId}/status`:

```json
{
  "status": "approved"
}
```

Only `approved` or `rejected` can be set, and only while a job is `pending`. Approval requires an approved company and active category. Admin status changes notify the Employer in-app.

### Job report review

`PATCH /api/admin/job-reports/{reportId}/status`:

```json
{
  "status": "resolved"
}
```

Statuses: `pending`, `reviewed`, `resolved`, `dismissed`. A non-pending status records the reviewing Admin and timestamp; changing a report status notifies its Candidate reporter in-app.

## 10. Notifications

These routes require any authenticated user and only access that user's notifications.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/notifications` | List notifications, unread count, and pagination |
| `PATCH` | `/api/notifications/{notificationId}/read` | Mark one owned notification as read |
| `PATCH` | `/api/notifications/read-all` | Mark all own notifications as read |

Database notifications are in-app only; these workflows do not send email. Application and moderation notifications expose event data in `data.notifications[].data`.

## 11. Frontend/Postman workflow

1. Import [Job-Management-System-Auth.postman_collection.json](../postman/Job-Management-System-Auth.postman_collection.json).
2. Set `baseUrl` to the backend URL.
3. Register or sign in with a Candidate, Employer, or Admin account, then use that role's token for protected calls.
4. Create/approve a company and category before the Employer submits a job.
5. An Admin approves a pending job before it appears in public search or can be saved/applied to/reported.
6. Apply as a Candidate, review applicants as the owning Employer, and moderate companies/jobs/reports as Admin.

The collection has 64 request examples, including repeated examples for some endpoints. Never commit or share real account passwords or bearer tokens.
