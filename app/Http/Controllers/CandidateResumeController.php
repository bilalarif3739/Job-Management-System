<?php

namespace App\Http\Controllers;

use App\Http\Resources\CandidateResumeResource;
use App\Models\CandidateProfile;
use App\Models\CandidateResume;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CandidateResumeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $profile = $request->user()->candidateProfile;

        return Response::success('Candidate resumes retrieved successfully.', [
            'resumes' => CandidateResumeResource::collection(
                $profile ? $profile->resumes()->latest()->get() : collect()
            ),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => $this->resumeRules(),
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $profile = $this->getOrCreateProfile($request->user());
        $file = $validated['file'];
        $path = $file->store('candidate-resumes', 'local');

        if (! \is_string($path) || $path === '') {
            Log::error('Unable to store a candidate resume.', ['user_id' => $request->user()->getKey()]);

            return Response::error('Unable to save the CV.', 500);
        }

        $makePrimary = $validated['is_primary'] ?? ! $profile->resumes()->exists();
        $resume = DB::transaction(function () use ($profile, $file, $path, $makePrimary): CandidateResume {
            if ($makePrimary) {
                $profile->resumes()->update(['is_primary' => false]);
            }

            return $profile->resumes()->create([
                'original_name' => $this->safeOriginalName($file),
                'file_path' => $path,
                'mime_type' => 'application/pdf',
                'file_size' => (int) $file->getSize(),
                'is_primary' => $makePrimary,
            ]);
        });

        return Response::success('CV uploaded successfully.', [
            'resume' => new CandidateResumeResource($resume),
        ], 201);
    }

    public function replace(Request $request, int $resumeId): JsonResponse
    {
        $validated = $request->validate([
            'file' => $this->resumeRules(),
        ]);

        $resume = $this->ownedResume($request->user(), $resumeId);
        $file = $validated['file'];
        $oldPath = $resume->file_path;
        $newPath = $file->store('candidate-resumes', 'local');

        if (! \is_string($newPath) || $newPath === '') {
            Log::error('Unable to replace a candidate resume.', [
                'user_id' => $request->user()->getKey(),
                'resume_id' => $resumeId,
            ]);

            return Response::error('Unable to replace the CV.', 500);
        }

        $resume->update([
            'original_name' => $this->safeOriginalName($file),
            'file_path' => $newPath,
            'mime_type' => 'application/pdf',
            'file_size' => (int) $file->getSize(),
        ]);

        $disk = Storage::disk('local');
        if ($disk->exists($oldPath) && ! $disk->delete($oldPath)) {
            Log::error('Unable to remove the replaced candidate resume.', [
                'user_id' => $request->user()->getKey(),
                'resume_id' => $resumeId,
            ]);

            return Response::error('CV replaced, but the previous file could not be removed.', 500);
        }

        return Response::success('CV replaced successfully.', [
            'resume' => new CandidateResumeResource($resume->fresh()),
        ]);
    }

    public function download(Request $request, int $resumeId): BinaryFileResponse|JsonResponse
    {
        $resume = $this->ownedResume($request->user(), $resumeId);

        if (! Storage::disk('local')->exists($resume->file_path)) {
            return Response::error('The requested CV file is not available.', 404);
        }

        return response()->download(
            Storage::disk('local')->path($resume->file_path),
            $resume->original_name,
            ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function makePrimary(Request $request, int $resumeId): JsonResponse
    {
        $resume = $this->ownedResume($request->user(), $resumeId);

        DB::transaction(function () use ($resume): void {
            CandidateResume::query()
                ->where('candidate_profile_id', $resume->candidate_profile_id)
                ->update(['is_primary' => false]);

            $resume->update(['is_primary' => true]);
        });

        return Response::success('Primary CV updated successfully.', [
            'resume' => new CandidateResumeResource($resume->fresh()),
        ]);
    }

    public function destroy(Request $request, int $resumeId): JsonResponse
    {
        $resume = $this->ownedResume($request->user(), $resumeId);

        $disk = Storage::disk('local');
        if ($disk->exists($resume->file_path) && ! $disk->delete($resume->file_path)) {
            Log::error('Unable to remove a candidate resume.', [
                'user_id' => $request->user()->getKey(),
                'resume_id' => $resumeId,
            ]);

            return Response::error('Unable to delete the CV file.', 500);
        }

        DB::transaction(function () use ($resume): void {
            $wasPrimary = $resume->is_primary;
            $profile = $resume->candidateProfile;
            $resume->delete();

            if ($wasPrimary) {
                $nextResume = $profile->resumes()->oldest()->first();
                if ($nextResume) {
                    $nextResume->update(['is_primary' => true]);
                }
            }
        });

        return Response::success('CV deleted successfully.');
    }

    /**
     * @return array<int, string>
     */
    private function resumeRules(): array
    {
        $maximumKilobytes = max(1, (int) config('candidate.resume_max_kilobytes', 10240));

        return [
            'required',
            'file',
            'mimes:pdf',
            'mimetypes:application/pdf',
            'max:'.$maximumKilobytes,
        ];
    }

    private function getOrCreateProfile(User $user): CandidateProfile
    {
        return $user->candidateProfile()->firstOrCreate(['user_id' => $user->getKey()]);
    }

    private function ownedResume(User $user, int $resumeId): CandidateResume
    {
        return CandidateResume::query()
            ->whereHas('candidateProfile', fn ($query) => $query->where('user_id', $user->getKey()))
            ->findOrFail($resumeId);
    }

    private function safeOriginalName(UploadedFile $file): string
    {
        $name = preg_replace(
            '/[\x00-\x1F\x7F]/u',
            '',
            basename(str_replace('\\', '/', $file->getClientOriginalName())),
        ) ?: '';
        $name = Str::limit($name, 255, '');

        return $name !== '' ? $name : 'resume.pdf';
    }
}
