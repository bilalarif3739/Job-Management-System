<?php

namespace App\Http\Controllers;

use App\Http\Resources\CandidateProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class CandidateProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()
            ->candidateProfile()
            ->with('resumes')
            ->first();

        return Response::success('Candidate profile retrieved successfully.', [
            'profile' => $profile ? new CandidateProfileResource($profile) : null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (! $request->hasAny(['headline', 'summary', 'phone', 'location', 'skills', 'experience'])) {
            return Response::error('Provide at least one candidate profile field to update.', 422);
        }

        $validated = $request->validate([
            'headline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'skills' => ['sometimes', 'nullable', 'array', 'max:50'],
            'skills.*' => ['string', 'max:100'],
            'experience' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $profile = $request->user()->candidateProfile()->updateOrCreate(
            ['user_id' => $request->user()->getKey()],
            $validated,
        );
        $profile->load('resumes');

        return Response::success('Candidate profile saved successfully.', [
            'profile' => new CandidateProfileResource($profile),
        ]);
    }
}
