<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobResource;
use App\Models\Job;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;

class PublicJobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'category_id' => [
                'sometimes',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query): void {
                    $query->where('is_active', true)->whereNull('deleted_at');
                }),
            ],
            'location' => ['sometimes', 'string', 'max:255'],
            'job_type' => ['sometimes', 'string', 'max:40'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Job::query()
            ->publiclyVisible()
            ->with(['category', 'company'])
            ->when(
                $validated['search'] ?? null,
                function (Builder $query, string $search): void {
                    $term = '%'.$search.'%';
                    $query->where(function (Builder $query) use ($term): void {
                        $query->where('jobs.title', 'like', $term)
                            ->orWhere('jobs.description', 'like', $term)
                            ->orWhere('jobs.location', 'like', $term)
                            ->orWhereHas('company', fn (Builder $company) => $company->where('name', 'like', $term));
                    });
                },
            )
            ->when(
                isset($validated['category_id']),
                fn (Builder $query) => $query->where('jobs.category_id', $validated['category_id']),
            )
            ->when(
                $validated['location'] ?? null,
                fn (Builder $query, string $location) => $query->where('jobs.location', 'like', '%'.$location.'%'),
            )
            ->when(
                $validated['job_type'] ?? null,
                fn (Builder $query, string $jobType) => $query->where('jobs.job_type', $jobType),
            )
            ->orderByDesc('jobs.published_at')
            ->orderByDesc('jobs.id');

        $jobs = $query->paginate($validated['per_page'] ?? 20);

        return Response::success('Public jobs retrieved successfully.', [
            'jobs' => JobResource::collection($jobs->getCollection()),
            'pagination' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'per_page' => $jobs->perPage(),
                'total' => $jobs->total(),
            ],
        ]);
    }

    public function show(int $jobId): JsonResponse
    {
        $job = Job::query()
            ->publiclyVisible()
            ->with(['category', 'company'])
            ->findOrFail($jobId);

        return Response::success('Public job retrieved successfully.', [
            'job' => new JobResource($job),
        ]);
    }
}
