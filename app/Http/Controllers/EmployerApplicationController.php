<?php

namespace App\Http\Controllers;

use App\Http\Resources\EmployerApplicationResource;
use App\Models\Application;
use App\Notifications\ApplicationStatusChanged;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployerApplicationController extends Controller
{
    public function index(Request $request, int $jobId): JsonResponse
    {
        $job = $request->user()->jobs()->findOrFail($jobId);
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(Application::STATUSES)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $applications = $job->applications()
            ->with($this->applicationRelations())
            ->when(
                isset($validated['status']),
                fn(Builder $query) => $query->where('status', $validated['status']),
            )
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return Response::success('Job applications retrieved successfully.', [
            'applications' => EmployerApplicationResource::collection($applications->getCollection()),
            'pagination' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'per_page' => $applications->perPage(),
                'total' => $applications->total(),
            ],
        ]);
    }

    public function show(Request $request, int $applicationId): JsonResponse
    {
        $application = $this->ownedApplication($request, $applicationId);

        return Response::success('Application retrieved successfully.', [
            'application' => new EmployerApplicationResource($application),
        ]);
    }

    public function downloadResume(Request $request, int $applicationId): BinaryFileResponse|JsonResponse
    {
        $application = $this->ownedApplication($request, $applicationId, ['resume']);
        if (!$application->resume) {
            return Response::error('This application has no CV attached.', 404);
        }

        $disk = Storage::disk('local');
        if (!$disk->exists($application->resume->file_path)) {
            return Response::error('The requested CV file is not available.', 404);
        }

        return response()->download(
            $disk->path($application->resume->file_path),
            $application->resume->original_name,
            ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function updateStatus(Request $request, int $applicationId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Application::STATUSES)],
        ]);
        $newStatus = $validated['status'];

        $transition = DB::transaction(function () use ($request, $applicationId, $newStatus): array {
            /** @var Application $application */
            $application = Application::query()
                ->whereKey($applicationId)
                ->whereHas('job', fn(Builder $query) => $query
                    ->where('employer_id', $request->user()->getKey()))
                ->with(['candidate', 'job'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!\in_array($newStatus, $this->allowedNextStatuses($application->status), true)) {
                return ['updated' => false, 'current_status' => $application->status];
            }

            $previousStatus = $application->status;
            $application->update(['status' => $newStatus]);
            $application->statusHistory()->create([
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'changed_by_user_id' => $request->user()->getKey(),
            ]);

            $application->candidate->notify(new ApplicationStatusChanged(
                $application->getKey(),
                $application->job->getKey(),
                $application->job->title,
                $newStatus,
            ));

            return ['updated' => true, 'current_status' => $previousStatus];
        });

        if (!$transition['updated']) {
            return Response::error(
                'This application cannot transition from ' . $transition['current_status'] . ' to ' . $newStatus . '.',
                409,
            );
        }

        $application = $this->ownedApplication($request, $applicationId);

        return Response::success('Application status updated successfully.', [
            'application' => new EmployerApplicationResource($application),
        ]);
    }

    private function ownedApplication(Request $request, int $applicationId, array $relations = []): Application
    {
        return Application::query()
            ->whereKey($applicationId)
            ->whereHas('job', fn(Builder $query) => $query
                ->where('employer_id', $request->user()->getKey()))
            ->with($relations ?: $this->applicationRelations())
            ->firstOrFail();
    }

    private function applicationRelations(): array
    {
        return [
            'candidate.candidateProfile',
            'resume',
            'job.category',
            'job.company',
            'statusHistory.changedBy',
        ];
    }

    private function allowedNextStatuses(string $currentStatus): array
    {
        return match ($currentStatus) {
            Application::STATUS_APPLIED => [
                Application::STATUS_UNDER_REVIEW,
                Application::STATUS_REJECTED,
            ],
            Application::STATUS_UNDER_REVIEW => [
                Application::STATUS_SHORTLISTED,
                Application::STATUS_REJECTED,
            ],
            Application::STATUS_SHORTLISTED => [
                Application::STATUS_INTERVIEW,
                Application::STATUS_REJECTED,
            ],
            Application::STATUS_INTERVIEW => [
                Application::STATUS_OFFERED,
                Application::STATUS_REJECTED,
            ],
            Application::STATUS_OFFERED => [
                Application::STATUS_HIRED,
                Application::STATUS_REJECTED,
            ],
            default => [],
        };
    }
}
