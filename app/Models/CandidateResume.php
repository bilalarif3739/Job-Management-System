<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $candidate_profile_id
 * @property string $original_name
 * @property string $file_path
 * @property bool $is_primary
 */
class CandidateResume extends Model
{
    protected $fillable = [
        'candidate_profile_id',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
