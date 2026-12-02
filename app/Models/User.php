<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const ROLE_CANDIDATE = 'candidate';

    public const ROLE_EMPLOYER = 'employer';

    public const ROLE_ADMIN = 'admin';

    public const ROLES = [
        self::ROLE_CANDIDATE,
        self::ROLE_EMPLOYER,
        self::ROLE_ADMIN,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public const STATUS_MODES = ['online', 'away', 'offline', 'dnd'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [

        'name',
        'email',
        // 'profile_picture_path',
        'password',
        'email_verified_at',
        'ip_address',
        'user_agent',
        'role',
        'password_changed_at',
        'remembertoken',
        'last_activity',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remembertoken',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'is_active' => 'boolean',

        ];
    }

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function company(): HasOne
    {
        return $this->hasOne(Company::class, 'owner_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class, 'employer_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'candidate_id');
    }

    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class, 'candidate_id');
    }

    public function jobReports(): HasMany
    {
        return $this->hasMany(JobReport::class, 'reporter_id');
    }
}
