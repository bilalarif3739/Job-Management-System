<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidateApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'cover_letter' => $this->cover_letter,
            'resume' => new CandidateResumeResource($this->whenLoaded('resume')),
            'job' => new JobResource($this->whenLoaded('job')),
            'status_history' => ApplicationStatusHistoryResource::collection(
                $this->whenLoaded('statusHistory')
            ),
            'applied_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
