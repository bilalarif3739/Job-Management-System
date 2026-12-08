# Frontend API Quick Reference

Base URL: `http://127.0.0.1:8000`

Protected requests: `Authorization: Bearer <token>` and `Accept: application/json`. Use the token for the required role. For file uploads, use `multipart/form-data`.

## Registration

`POST /api/auth/register`
```json
{"name":"Taylor Candidate","email":"taylor@example.com","role":"candidate","password":"Password123!","password_confirmation":"Password123!"}
```
Role: `candidate` or `employer` (optional; defaults to `candidate`).

## Login

`POST /api/auth/login`
```json
{"email":"taylor@example.com","password":"Password123!","is_remember":false}
```
Use returned `token` as Bearer token. If `is_remember` is true, use returned `remembertoken` in `X-Remember-Token`.

## Password Reset

`POST /api/forgetpassword`
```json
{"email":"taylor@example.com"}
```

`POST /api/forgetpassword/{resetToken}`
```json
{"password":"NewPassword123!","password_confirmation":"NewPassword123!"}
```

`POST /api/change-password` (authenticated)
```json
{"old_password":"Password123!","new_password":"NewPassword456!","new_password_confirmation":"NewPassword456!"}
```

## Admin

Admin token required.

```text
GET    /api/admin/overview
GET    /api/admin/users                         ?search=&role=&is_active=&per_page=
PATCH  /api/admin/users/{userId}/status         {"is_active":false}
GET    /api/admin/categories
POST   /api/admin/categories                    {"name":"Engineering","is_active":true}
PATCH  /api/admin/categories/{categoryId}       {"name":"Engineering","is_active":true}
GET    /api/admin/companies                     ?status=&search=&per_page=
PATCH  /api/admin/companies/{companyId}/status  {"status":"approved"}
GET    /api/admin/jobs                          ?status=&search=&per_page=
PATCH  /api/admin/jobs/{jobId}/status           {"status":"approved"}
GET    /api/admin/job-reports                   ?status=&search=&per_page=
PATCH  /api/admin/job-reports/{reportId}/status {"status":"resolved"}
```

Company statuses: `pending`, `approved`, `rejected`, `suspended`. Job review: `approved` or `rejected`. Report statuses: `pending`, `reviewed`, `resolved`, `dismissed`.

## Candidate

Candidate token required.

```text
GET    /api/candidate/profile
PUT    /api/candidate/profile
GET    /api/candidate/resumes
POST   /api/candidate/resumes                         multipart: file (PDF), optional is_primary
PUT    /api/candidate/resumes/{resumeId}              multipart: file (PDF)
PATCH  /api/candidate/resumes/{resumeId}/primary      no body
GET    /api/candidate/resumes/{resumeId}/download
DELETE /api/candidate/resumes/{resumeId}
GET    /api/candidate/saved-jobs
POST   /api/candidate/saved-jobs                      {"job_id":42}
DELETE /api/candidate/saved-jobs/{jobId}
GET    /api/candidate/applications
POST   /api/candidate/applications
GET    /api/candidate/applications/{applicationId}
GET    /api/candidate/job-reports
POST   /api/candidate/job-reports
```

`PUT /api/candidate/profile`
```json
{"headline":"Backend Engineer","summary":"API developer","phone":"+1 416 555 0100","location":"Toronto","skills":["PHP","Laravel"],"experience":"3 years"}
```

`POST /api/candidate/applications`
```json
{"job_id":42,"resume_id":7,"cover_letter":"I am interested in this role."}
```
Omit `resume_id` to use the primary resume if available; set it to `null` to apply without one.

`POST /api/candidate/job-reports`
```json
{"job_id":42,"reason":"Misleading information","details":"The listing has inaccurate information."}
```

## Profile

Authenticated token required.

```text
GET    /api/profile
PATCH  /api/profile                 {"name":"Taylor Candidate","email":"taylor@example.com"}
POST   /api/profile/picture         multipart: profile_picture (JPG, PNG, WebP)
DELETE /api/profile/picture
DELETE /api/profile                 {"current_password":"Password123!"}
```

## Categories

```text
GET /api/categories
```
Admin category endpoints are listed under **Admin**.

## Employer

Employer token required.

```text
GET    /api/employer/company
PUT    /api/employer/company
POST   /api/employer/company/logo                     multipart: logo (JPG, PNG, WebP)
DELETE /api/employer/company/logo
GET    /api/employer/jobs
POST   /api/employer/jobs
GET    /api/employer/jobs/{jobId}
PUT    /api/employer/jobs/{jobId}
DELETE /api/employer/jobs/{jobId}
POST   /api/employer/jobs/{jobId}/submit              no body
POST   /api/employer/jobs/{jobId}/close               no body
GET    /api/employer/jobs/{jobId}/applications        ?status=&per_page=
GET    /api/employer/applications/{applicationId}
PATCH  /api/employer/applications/{applicationId}/status
GET    /api/employer/applications/{applicationId}/resume/download
```

`PUT /api/employer/company`
```json
{"name":"Northwind Hiring","description":"A growing company.","phone":"+1 416 555 0100","website":"https://northwind.example","location":"Toronto"}
```

`POST /api/employer/jobs`
```json
{"category_id":1,"title":"Backend Developer","description":"Build APIs.","location":"Toronto","job_type":"full_time","salary_min":70000,"salary_max":100000}
```

`PUT /api/employer/jobs/{jobId}` accepts the same job fields; send only fields to change.

`PATCH /api/employer/applications/{applicationId}/status`
```json
{"status":"under_review"}
```
Statuses progress `applied` → `under_review` → `shortlisted` → `interview` → `offered` → `hired`; `rejected` is also allowed before a terminal status.

## Public Jobs

```text
GET /api/jobs                  ?search=&category_id=&location=&job_type=&page=&per_page=
GET /api/jobs/{jobId}
```

## Authenticated Session

```text
GET  /api/auth/me
POST /api/auth/logout          no body
```

## Notifications

Authenticated token required.

```text
GET   /api/notifications
PATCH /api/notifications/{notificationId}/read
PATCH /api/notifications/read-all
```

## Postman

Import [Job-Management-System-Auth.postman_collection.json](../postman/Job-Management-System-Auth.postman_collection.json), set `baseUrl`, then use a token for the endpoint's role.
