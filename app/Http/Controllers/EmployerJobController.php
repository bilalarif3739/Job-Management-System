<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobResource;
use App\Models\Company;
use App\Models\Job;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployerJobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $jobs = $request->user()
            ->jobs()
            ->with('category')
            ->latest()
            ->paginate(20);

        return Response::success('Employer jobs retrieved successfully.', [
            'jobs' => JobResource::collection($jobs->getCollection()),
            'pagination' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'per_page' => $jobs->perPage(),
                'total' => $jobs->total(),
            ],
        ]);
    }

    public function show(Request $request, int $jobId): JsonResponse
    {
        $job = $request->user()
            ->jobs()
            ->with('category')
            ->findOrFail($jobId);

        return Response::success('Employer job retrieved successfully.', [
            'job' => new JobResource($job),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $request->user()->company;
        if (! $company) {
            return Response::error('Create the company profile before posting a job.', 409);
        }

        $validated = $this->validatedJobData($request);
        $job = $request->user()->jobs()->create([
            ...$validated,
            'company_id' => $company->getKey(),
            'status' => Job::STATUS_DRAFT,
        ]);
        $job->load('category');

        return Response::success('Job draft created successfully.', [
            'job' => new JobResource($job),
        ], 201);
    }

    public function update(Request $request, int $jobId): JsonResponse
    {
        $job = $request->user()->jobs()->findOrFail($jobId);
        if (! \in_array($job->status, [Job::STATUS_DRAFT, Job::STATUS_REJECTED], true)) {
            return Response::error('Only draft or rejected jobs can be edited.', 409);
        }

        $validated = $this->validatedJobData($request, $job);
        $job->fill($validated)->save();
        $job->load('category');

        return Response::success('Job updated successfully.', [
            'job' => new JobResource($job->fresh('category')),
        ]);
    }

    public function destroy(Request $request, int $jobId): JsonResponse
    {
        $job = $request->user()->jobs()->findOrFail($jobId);
        if (! \in_array($job->status, [Job::STATUS_DRAFT, Job::STATUS_REJECTED], true)) {
            return Response::error('Only draft or rejected jobs can be deleted.', 409);
        }

        $job->delete();

        return Response::success('Job draft deleted successfully.');
    }

    public function submit(Request $request, int $jobId): JsonResponse
    {
        $job = $request->user()->jobs()->with(['category', 'company'])->findOrFail($jobId);
        if (! \in_array($job->status, [Job::STATUS_DRAFT, Job::STATUS_REJECTED], true)) {
            return Response::error('Only draft or rejected jobs can be submitted for review.', 409);
        }
        if ($job->company->status !== Company::STATUS_APPROVED) {
            return Response::error('The company profile must be approved before submitting a job.', 409);
        }
        if (! $job->category->is_active) {
            return Response::error('The job category is inactive and must be changed before submission.', 409);
        }

        $job->update(['status' => Job::STATUS_PENDING]);

        return Response::success('Job submitted for review.', [
            'job' => new JobResource($job->fresh('category')),
        ]);
    }

    public function close(Request $request, int $jobId): JsonResponse
    {
        $job = $request->user()->jobs()->with('category')->findOrFail($jobId);
        if ($job->status !== Job::STATUS_APPROVED) {
            return Response::error('Only approved jobs can be closed.', 409);
        }

        $job->update(['status' => Job::STATUS_CLOSED]);

        return Response::success('Job closed successfully.', [
            'job' => new JobResource($job->fresh('category')),
        ]);
    }

    private function validatedJobData(Request $request, ?Job $job = null): array
    {
        $required = $job ? ['sometimes', 'required'] : ['required'];
        $fields = ['category_id', 'title', 'description', 'location', 'job_type', 'salary_min', 'salary_max'];
        if ($job && ! $request->hasAny($fields)) {
            throw ValidationException::withMessages([
                'job' => ['Provide at least one job field to update.'],
            ]);
        }

        $validator = Validator::make($request->all(), [
            'category_id' => [
                ...$required,
                'integer',
                Rule::exists('categories', 'id')->where(function ($query): void {
                    $query->where('is_active', true)->whereNull('deleted_at');
                }),
            ],
            'title' => [...$required, 'string', 'max:255'],
            'description' => [...$required, 'string', 'max:20000'],
            'location' => [...$required, 'string', 'max:255'],
            'job_type' => [...$required, 'string', 'max:40'],
            'salary_min' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'salary_max' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);
        $validator->after(function ($validator) use ($request, $job): void {
            $salaryMin = \array_key_exists('salary_min', $request->all())
                ? $request->input('salary_min')
                : $job?->salary_min;
            $salaryMax = \array_key_exists('salary_max', $request->all())
                ? $request->input('salary_max')
                : $job?->salary_max;

            if (
                is_numeric($salaryMin)
                && is_numeric($salaryMax)
                && (float) $salaryMax < (float) $salaryMin
            ) {
                $validator->errors()->add('salary_max', 'The maximum salary must be at least the minimum salary.');
            }
        });

        return $validator->validate();
    }
}
