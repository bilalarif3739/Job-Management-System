<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployerApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'cover_letter' => $this->cover_letter,
            'candidate' => [
                'id' => $this->candidate->id,
                'name' => $this->candidate->name,
                'email' => $this->candidate->email,
                'profile' => $this->candidate->relationLoaded('candidateProfile')
                    && $this->candidate->candidateProfile
                    ? new CandidateProfileResource($this->candidate->candidateProfile)
                    : null,
            ],
            'resume' => new CandidateResumeResource($this->whenLoaded('resume')),
            'resume_download_url' => $this->resume
                ? url('/api/employer/applications/'.$this->id.'/resume/download')
                : null,
            'job' => new JobResource($this->whenLoaded('job')),
            'status_history' => ApplicationStatusHistoryResource::collection(
                $this->whenLoaded('statusHistory')
            ),
            'applied_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
