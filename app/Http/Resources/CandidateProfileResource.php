<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidateProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'headline' => $this->headline,
            'summary' => $this->summary,
            'phone' => $this->phone,
            'location' => $this->location,
            'skills' => $this->skills ?? [],
            'experience' => $this->experience,
            'resumes' => CandidateResumeResource::collection($this->whenLoaded('resumes')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
