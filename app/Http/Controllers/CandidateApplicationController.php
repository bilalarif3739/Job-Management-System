<?php

namespace App\Http\Controllers;

use App\Http\Resources\CandidateApplicationResource;
use App\Models\Application;
use App\Models\CandidateResume;
use App\Models\Job;
use App\Notifications\NewJobApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;

class CandidateApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $applications = $request->user()
            ->applications()
            ->with([
                'job' => fn ($query) => $query->withTrashed()->with(['category', 'company']),
                'resume',
                'statusHistory.changedBy',
            ])
            ->latest()
            ->paginate(20);

        return Response::success('Applications retrieved successfully.', [
            'applications' => CandidateApplicationResource::collection($applications->getCollection()),
            'pagination' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'per_page' => $applications->perPage(),
                'total' => $applications->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_id' => ['required', 'integer'],
            'resume_id' => ['sometimes', 'nullable', 'integer'],
            'cover_letter' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $job = Job::query()->publiclyVisible()->findOrFail($validated['job_id']);
        $resume = $this->selectedResume($request, $validated);
        $application = DB::transaction(function () use ($request, $validated, $job, $resume): Application {
            $application = Application::withTrashed()->firstOrCreate(
                [
                    'candidate_id' => $request->user()->getKey(),
                    'job_id' => $job->getKey(),
                ],
                [
                    'resume_id' => $resume?->getKey(),
                    'cover_letter' => $validated['cover_letter'] ?? null,
                    'status' => Application::STATUS_APPLIED,
                ],
            );

            if ($application->wasRecentlyCreated) {
                $application->statusHistory()->create([
                    'previous_status' => null,
                    'new_status' => Application::STATUS_APPLIED,
                    'changed_by_user_id' => $request->user()->getKey(),
                ]);

                $job->employer->notify(new NewJobApplication(
                    $application->getKey(),
                    $job->getKey(),
                    $job->title,
                    $request->user()->name,
                ));
            }

            return $application;
        });

        if (! $application->wasRecentlyCreated) {
            return Response::error('You have already applied to this job.', 409);
        }

        $application->load([
            'job' => fn ($query) => $query->withTrashed()->with(['category', 'company']),
            'resume',
            'statusHistory.changedBy',
        ]);

        return Response::success('Application submitted successfully.', [
            'application' => new CandidateApplicationResource($application),
        ], 201);
    }

    public function show(Request $request, int $applicationId): JsonResponse
    {
        $application = $request->user()
            ->applications()
            ->with([
                'job' => fn ($query) => $query->withTrashed()->with(['category', 'company']),
                'resume',
                'statusHistory.changedBy',
            ])
            ->findOrFail($applicationId);

        return Response::success('Application retrieved successfully.', [
            'application' => new CandidateApplicationResource($application),
        ]);
    }

    private function selectedResume(Request $request, array $validated): ?CandidateResume
    {
        if (\array_key_exists('resume_id', $validated)) {
            if ($validated['resume_id'] === null) {
                return null;
            }

            return CandidateResume::query()
                ->whereHas('candidateProfile', fn (Builder $query) => $query
                    ->where('user_id', $request->user()->getKey()))
                ->findOrFail($validated['resume_id']);
        }

        $profile = $request->user()->candidateProfile;
        if (! $profile) {
            return null;
        }

        return $profile->resumes()
            ->where('is_primary', true)
            ->first();
    }
}
