<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Job extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CLOSED,
    ];

    protected $fillable = [
        'employer_id',
        'company_id',
        'category_id',
        'title',
        'description',
        'location',
        'job_type',
        'salary_min',
        'salary_max',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'salary_min' => 'decimal:2',
            'salary_max' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employer_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(JobReport::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('jobs.status', self::STATUS_APPROVED)
            ->whereNull('jobs.deleted_at')
            ->where(function (Builder $query): void {
                $query->whereNull('jobs.published_at')
                    ->orWhere('jobs.published_at', '<=', now());
            })
            ->whereHas('company', fn (Builder $company) => $company
                ->where('status', Company::STATUS_APPROVED))
            ->whereHas('category', fn (Builder $category) => $category
                ->where('is_active', true));
    }
}
