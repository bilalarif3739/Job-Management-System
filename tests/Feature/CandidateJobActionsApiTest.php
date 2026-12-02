<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\CandidateResume;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CandidateJobActionsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->string('remembertoken')->nullable();
            $table->unsignedBigInteger('last_activity')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::connection('sqlite')->create('user_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('token_hash')->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        foreach ([
            '2026_11_27_000014_create_candidate_profiles_table.php',
            '2026_11_27_000015_create_candidate_resumes_table.php',
            '2026_12_02_000016_create_companies_table.php',
            '2026_12_02_000017_create_categories_table.php',
            '2026_12_02_000017_rename_laravel_queue_jobs_table.php',
            '2026_12_02_000018_create_jobs_table.php',
            '2026_12_02_000019_create_applications_table.php',
            '2026_12_02_000020_create_saved_jobs_table.php',
            '2026_12_02_000021_create_application_status_histories_table.php',
            '2026_12_02_000024_add_phone_to_companies_table.php',
            '2026_12_02_000023_create_notifications_table.php',
        ] as $migration) {
            $this->runMigration($migration);
        }
    }

    public function test_candidate_can_save_and_remove_only_public_jobs(): void
    {
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $otherCandidate = $this->createUser('other-candidate@example.com', User::ROLE_CANDIDATE);
        $candidateToken = $this->issueToken($candidate);
        $otherCandidateToken = $this->issueToken($otherCandidate);
        $job = $this->createPublicJob();
        $hiddenJob = $this->createPublicJob(['status' => Job::STATUS_PENDING]);

        $this->withToken($candidateToken)->postJson('/api/candidate/saved-jobs', [
            'job_id' => $job->id,
        ])->assertCreated()
            ->assertJsonPath('data.saved_job.job.id', $job->id)
            ->assertJsonPath('data.saved_job.job.title', 'Backend Developer');

        $this->withToken($candidateToken)->postJson('/api/candidate/saved-jobs', [
            'job_id' => $job->id,
        ])->assertStatus(409);

        $this->withToken($candidateToken)->postJson('/api/candidate/saved-jobs', [
            'job_id' => $hiddenJob->id,
        ])->assertNotFound();

        $this->withToken($candidateToken)->getJson('/api/candidate/saved-jobs')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.saved_jobs.0.job.id', $job->id);

        $this->withToken($otherCandidateToken)
            ->deleteJson('/api/candidate/saved-jobs/'.$job->id)
            ->assertNotFound();

        $this->withToken($candidateToken)
            ->deleteJson('/api/candidate/saved-jobs/'.$job->id)
            ->assertOk();

        $this->withToken($candidateToken)->getJson('/api/candidate/saved-jobs')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
    }

    public function test_candidate_can_apply_with_primary_resume_and_only_see_own_applications(): void
    {
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $otherCandidate = $this->createUser('other-candidate@example.com', User::ROLE_CANDIDATE);
        $candidateToken = $this->issueToken($candidate);
        $otherCandidateToken = $this->issueToken($otherCandidate);
        $primaryResume = $this->createResume($candidate, 'primary.pdf', true);
        $otherResume = $this->createResume($otherCandidate, 'other.pdf', true);
        $job = $this->createPublicJob();
        $hiddenJob = $this->createPublicJob(['status' => Job::STATUS_PENDING]);

        $application = $this->withToken($candidateToken)
            ->postJson('/api/candidate/applications', [
                'job_id' => $job->id,
                'cover_letter' => 'I am interested in this role.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.application.status', Application::STATUS_APPLIED)
            ->assertJsonPath('data.application.resume.id', $primaryResume->id)
            ->assertJsonMissingPath('data.application.resume.file_path')
            ->json('data.application');

        $this->assertDatabaseHas('application_status_histories', [
            'application_id' => $application['id'],
            'previous_status' => null,
            'new_status' => Application::STATUS_APPLIED,
            'changed_by_user_id' => $candidate->id,
        ]);
        $this->assertSame(
            'new_job_application',
            $job->employer->notifications()->firstOrFail()->data['event'],
        );
        $this->assertSame(
            Application::STATUS_APPLIED,
            $application['status_history'][0]['new_status'],
        );

        $this->withToken($candidateToken)->postJson('/api/candidate/applications', [
            'job_id' => $job->id,
        ])->assertStatus(409);

        $this->withToken($candidateToken)->postJson('/api/candidate/applications', [
            'job_id' => $job->id,
            'resume_id' => $otherResume->id,
        ])->assertNotFound();

        $this->withToken($candidateToken)->postJson('/api/candidate/applications', [
            'job_id' => $hiddenJob->id,
        ])->assertNotFound();

        $this->withToken($candidateToken)->getJson('/api/candidate/applications')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.applications.0.id', $application['id']);

        $this->withToken($candidateToken)->getJson('/api/candidate/applications/'.$application['id'])
            ->assertOk()
            ->assertJsonPath('data.application.cover_letter', 'I am interested in this role.');

        $this->withToken($otherCandidateToken)
            ->getJson('/api/candidate/applications/'.$application['id'])
            ->assertNotFound();
    }

    public function test_candidate_job_actions_require_candidate_authentication(): void
    {
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $this->getJson('/api/candidate/applications')->assertUnauthorized();

        $this->withToken($this->issueToken($employer))
            ->getJson('/api/candidate/applications')
            ->assertForbidden();
    }

    public function test_employer_can_review_owned_applications_and_change_status_forward_only(): void
    {
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $candidate->candidateProfile()->create([
            'headline' => 'Backend Engineer',
            'skills' => ['PHP', 'Laravel'],
        ]);
        $otherEmployer = $this->createUser('other-employer@example.com', User::ROLE_EMPLOYER);
        $job = $this->createPublicJob();
        $application = $job->applications()->create([
            'candidate_id' => $candidate->id,
            'status' => Application::STATUS_APPLIED,
            'cover_letter' => 'Please consider my application.',
        ]);
        $application->statusHistory()->create([
            'previous_status' => null,
            'new_status' => Application::STATUS_APPLIED,
            'changed_by_user_id' => $candidate->id,
        ]);
        $employerToken = $this->issueToken($job->employer);
        $otherEmployerToken = $this->issueToken($otherEmployer);
        $candidateToken = $this->issueToken($candidate);

        $this->withToken($employerToken)
            ->getJson('/api/employer/jobs/'.$job->id.'/applications?status=applied')
            ->assertOk()
            ->assertJsonPath('data.applications.0.candidate.email', $candidate->email)
            ->assertJsonPath('data.applications.0.candidate.profile.headline', 'Backend Engineer')
            ->assertJsonPath('data.applications.0.status_history.0.new_status', Application::STATUS_APPLIED);

        $this->withToken($otherEmployerToken)
            ->getJson('/api/employer/jobs/'.$job->id.'/applications')
            ->assertNotFound();
        $this->withToken($otherEmployerToken)
            ->getJson('/api/employer/applications/'.$application->id)
            ->assertNotFound();

        $nextStatuses = [
            Application::STATUS_UNDER_REVIEW,
            Application::STATUS_SHORTLISTED,
            Application::STATUS_INTERVIEW,
            Application::STATUS_OFFERED,
            Application::STATUS_HIRED,
        ];
        foreach ($nextStatuses as $status) {
            $this->withToken($employerToken)
                ->patchJson('/api/employer/applications/'.$application->id.'/status', [
                    'status' => $status,
                ])
                ->assertOk()
                ->assertJsonPath('data.application.status', $status);
        }

        $this->withToken($employerToken)
            ->patchJson('/api/employer/applications/'.$application->id.'/status', [
                'status' => Application::STATUS_REJECTED,
            ])
            ->assertStatus(409);
        $this->assertDatabaseCount('application_status_histories', 6);
        $this->assertDatabaseCount('notifications', 5);

        $notificationsResponse = $this->withToken($candidateToken)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 5)
            ->assertJsonPath('data.notifications.0.data.event', 'application_status_changed');
        $notificationId = $notificationsResponse->json('data.notifications.0.id');

        $this->withToken($candidateToken)
            ->patchJson('/api/notifications/'.$notificationId.'/read')
            ->assertOk();
        $this->withToken($candidateToken)
            ->patchJson('/api/notifications/read-all')
            ->assertOk();
        $this->withToken($candidateToken)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_employer_can_download_only_an_owned_applications_private_resume(): void
    {
        Storage::fake('local');
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $resume = $this->createResume($candidate, 'candidate.pdf', true);
        $job = $this->createPublicJob();
        $application = $job->applications()->create([
            'candidate_id' => $candidate->id,
            'resume_id' => $resume->id,
            'status' => Application::STATUS_APPLIED,
        ]);
        Storage::disk('local')->put($resume->file_path, '%PDF test document');
        $employerToken = $this->issueToken($job->employer);
        $otherEmployer = $this->createUser('other-employer@example.com', User::ROLE_EMPLOYER);

        $this->withToken($employerToken)
            ->get('/api/employer/applications/'.$application->id.'/resume/download')
            ->assertOk();
        $this->withToken($this->issueToken($otherEmployer))
            ->getJson('/api/employer/applications/'.$application->id.'/resume/download')
            ->assertNotFound();
    }

    public function test_users_can_only_mark_their_own_notifications_as_read(): void
    {
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $otherCandidate = $this->createUser('other-candidate@example.com', User::ROLE_CANDIDATE);
        $notification = $candidate->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'test',
            'data' => ['event' => 'test'],
        ]);

        $this->withToken($this->issueToken($otherCandidate))
            ->patchJson('/api/notifications/'.$notification->id.'/read')
            ->assertNotFound();
        $this->withToken($this->issueToken($candidate))
            ->patchJson('/api/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.notification.read_at', fn ($value) => $value !== null);
        $this->withToken($this->issueToken($candidate))
            ->patchJson('/api/notifications/read-all')
            ->assertOk();
    }

    private function createPublicJob(array $attributes = []): Job
    {
        $employer = $this->createUser(uniqid('employer-', true).'@example.com', User::ROLE_EMPLOYER);
        $company = $employer->company()->create([
            'name' => 'Northwind '.uniqid(),
            'slug' => 'northwind-'.uniqid(),
            'status' => Company::STATUS_APPROVED,
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering-'.uniqid(),
            'is_active' => true,
        ]);

        return $employer->jobs()->create(array_merge([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Develop backend systems.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
            'status' => Job::STATUS_APPROVED,
        ], $attributes));
    }

    private function createResume(User $candidate, string $fileName, bool $isPrimary): CandidateResume
    {
        $profile = $candidate->candidateProfile()->create([]);

        return $profile->resumes()->create([
            'original_name' => $fileName,
            'file_path' => 'candidate-resumes/'.$candidate->id.'/'.$fileName,
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'is_primary' => $isPrimary,
        ]);
    }

    private function createUser(string $email, string $role): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'Password123!',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function issueToken(User $user): string
    {
        $plainTextToken = bin2hex(random_bytes(32));

        UserToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainTextToken),
            'expires_at' => now()->addHour(),
        ]);

        return $plainTextToken;
    }

    private function runMigration(string $fileName): void
    {
        $migration = require database_path('migrations/'.$fileName);
        $migration->up();
    }
}
