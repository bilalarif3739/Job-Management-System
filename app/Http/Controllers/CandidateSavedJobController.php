<?php

namespace App\Http\Controllers;

use App\Http\Resources\SavedJobResource;
use App\Models\Job;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class CandidateSavedJobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $savedJobs = $request->user()
            ->savedJobs()
            ->whereHas('job', fn (Builder $query) => $query->publiclyVisible())
            ->with(['job.category', 'job.company'])
            ->latest()
            ->paginate(20);

        return Response::success('Saved jobs retrieved successfully.', [
            'saved_jobs' => SavedJobResource::collection($savedJobs->getCollection()),
            'pagination' => [
                'current_page' => $savedJobs->currentPage(),
                'last_page' => $savedJobs->lastPage(),
                'per_page' => $savedJobs->perPage(),
                'total' => $savedJobs->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_id' => ['required', 'integer'],
        ]);
        $job = Job::query()->publiclyVisible()->findOrFail($validated['job_id']);

        $savedJob = $request->user()->savedJobs()->firstOrCreate([
            'job_id' => $job->getKey(),
        ]);

        if (! $savedJob->wasRecentlyCreated) {
            return Response::error('This job is already saved.', 409);
        }

        $savedJob->load(['job.category', 'job.company']);

        return Response::success('Job saved successfully.', [
            'saved_job' => new SavedJobResource($savedJob),
        ], 201);
    }

    public function destroy(Request $request, int $jobId): JsonResponse
    {
        $savedJob = $request->user()
            ->savedJobs()
            ->where('job_id', $jobId)
            ->firstOrFail();
        $savedJob->delete();

        return Response::success('Saved job removed successfully.');
    }
}
