<?php

namespace App\Http\Controllers;

use App\Http\Resources\AdminCompanyResource;
use App\Http\Resources\AdminJobReportResource;
use App\Http\Resources\AdminJobResource;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobReport;
use App\Notifications\ModerationStatusChanged;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;

class AdminModerationController extends Controller
{
    public function companies(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(Company::STATUSES)],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $companies = Company::query()
            ->with('owner')
            ->when(
                isset($validated['status']),
                fn(Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                $validated['search'] ?? null,
                fn(Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%' . $search . '%')
                        ->orWhere('location', 'like', '%' . $search . '%')
                        ->orWhereHas('owner', fn(Builder $owner) => $owner
                            ->where('email', 'like', '%' . $search . '%'));
                }),
            )
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return Response::success('Companies retrieved successfully.', [
            'companies' => AdminCompanyResource::collection($companies->getCollection()),
            'pagination' => $this->pagination($companies),
        ]);
    }

    public function updateCompanyStatus(Request $request, int $companyId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Company::STATUSES)],
        ]);
        $company = Company::query()->with('owner')->findOrFail($companyId);
        $previousStatus = $company->status;
        DB::transaction(function () use ($company, $previousStatus, $validated): void {
            $company->update(['status' => $validated['status']]);
            if ($previousStatus !== $company->status && $company->owner) {
                $company->owner->notify(new ModerationStatusChanged(
                    'company_moderation_updated',
                    'Company',
                    $company->getKey(),
                    $company->name,
                    $company->status,
                ));
            }
        });

        return Response::success('Company status updated successfully.', [
            'company' => new AdminCompanyResource($company->fresh('owner')),
        ]);
    }

    public function jobs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(Job::STATUSES)],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $jobs = Job::query()
            ->with(['category', 'company.owner', 'employer'])
            ->withCount('reports')
            ->when(
                isset($validated['status']),
                fn(Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                $validated['search'] ?? null,
                fn(Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', '%' . $search . '%')
                        ->orWhereHas('company', fn(Builder $company) => $company
                            ->where('name', 'like', '%' . $search . '%'))
                        ->orWhereHas('employer', fn(Builder $employer) => $employer
                            ->where('email', 'like', '%' . $search . '%'));
                }),
            )
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return Response::success('Jobs retrieved successfully.', [
            'jobs' => AdminJobResource::collection($jobs->getCollection()),
            'pagination' => $this->pagination($jobs),
        ]);
    }

    public function updateJobStatus(Request $request, int $jobId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([Job::STATUS_APPROVED, Job::STATUS_REJECTED])],
        ]);
        $job = Job::query()->with(['company', 'category'])->findOrFail($jobId);

        if ($job->status !== Job::STATUS_PENDING) {
            return Response::error('Only jobs pending review can be approved or rejected.', 409);
        }

        if (
            $validated['status'] === Job::STATUS_APPROVED
            && (!$job->company || $job->company->status !== Company::STATUS_APPROVED)
        ) {
            return Response::error('The Employer company must be approved before approving this job.', 409);
        }

        if (
            $validated['status'] === Job::STATUS_APPROVED
            && (!$job->category || !$job->category->is_active)
        ) {
            return Response::error('The job category must be active before approving this job.', 409);
        }

        DB::transaction(function () use ($job, $validated): void {
            $job->update(['status' => $validated['status']]);
            if ($job->employer) {
                $job->employer->notify(new ModerationStatusChanged(
                    'job_moderation_updated',
                    'Job',
                    $job->getKey(),
                    $job->title,
                    $job->status,
                ));
            }
        });

        return Response::success('Job moderation status updated successfully.', [
            'job' => new AdminJobResource($job->fresh([
                'category',
                'company.owner',
                'employer',
            ])->loadCount('reports')),
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(JobReport::STATUSES)],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $reports = JobReport::query()
            ->with([
                'job' => fn($query) => $query->withTrashed()->with([
                    'category',
                    'company.owner',
                    'employer',
                ]),
                'reporter',
                'reviewer',
            ])
            ->when(
                isset($validated['status']),
                fn(Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                $validated['search'] ?? null,
                fn(Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                    $query->where('reason', 'like', '%' . $search . '%')
                        ->orWhereHas('job', fn(Builder $job) => $job
                            ->where('title', 'like', '%' . $search . '%'));
                }),
            )
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return Response::success('Job reports retrieved successfully.', [
            'reports' => AdminJobReportResource::collection($reports->getCollection()),
            'pagination' => $this->pagination($reports),
        ]);
    }

    public function updateReportStatus(Request $request, int $reportId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(JobReport::STATUSES)],
        ]);
        $report = JobReport::query()->findOrFail($reportId);
        $status = $validated['status'];
        $previousStatus = $report->status;
        DB::transaction(function () use ($report, $previousStatus, $request, $status): void {
            $report->update([
                'status' => $status,
                'reviewed_by' => $status === JobReport::STATUS_PENDING
                    ? null
                    : $request->user()->getKey(),
                'reviewed_at' => $status === JobReport::STATUS_PENDING
                    ? null
                    : now(),
            ]);
            if (
                $previousStatus !== $report->status
                && $status !== JobReport::STATUS_PENDING
                && $report->reporter
            ) {
                $report->reporter->notify(new ModerationStatusChanged(
                    'job_report_status_changed',
                    'Job report',
                    $report->getKey(),
                    $report->reason,
                    $report->status,
                ));
            }
        });

        return Response::success('Job report status updated successfully.', [
            'report' => new AdminJobReportResource($report->fresh([
                'job' => fn($query) => $query->withTrashed()->with([
                    'category',
                    'company.owner',
                    'employer',
                ]),
                'reporter',
                'reviewer',
            ])),
        ]);
    }

    private function pagination(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
