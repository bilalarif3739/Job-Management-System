<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobReportResource;
use App\Models\Job;
use App\Models\JobReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class CandidateJobReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $reports = $request->user()
            ->jobReports()
            ->with([
                'job' => fn ($query) => $query->withTrashed()->with(['category', 'company']),
            ])
            ->latest()
            ->paginate(20);

        return Response::success('Your job reports were retrieved successfully.', [
            'reports' => JobReportResource::collection($reports->getCollection()),
            'pagination' => [
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:120'],
            'details' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);
        $job = Job::query()->publiclyVisible()->findOrFail($validated['job_id']);
        $report = $request->user()->jobReports()->create([
            'job_id' => $job->getKey(),
            'reason' => $validated['reason'],
            'details' => $validated['details'] ?? null,
            'status' => JobReport::STATUS_PENDING,
        ]);
        $report->load([
            'job' => fn ($query) => $query->withTrashed()->with(['category', 'company']),
        ]);

        return Response::success('Job report submitted successfully.', [
            'report' => new JobReportResource($report),
        ], 201);
    }
}
