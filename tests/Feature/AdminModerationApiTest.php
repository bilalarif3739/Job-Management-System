<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobReport;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminModerationApiTest extends TestCase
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
            '2026_12_02_000016_create_companies_table.php',
            '2026_12_02_000017_create_categories_table.php',
            '2026_12_02_000018_create_jobs_table.php',
            '2026_12_02_000022_create_job_reports_table.php',
            '2026_12_02_000023_create_notifications_table.php',
        ] as $migration) {
            $this->runMigration($migration);
        }
    }

    public function test_admin_can_moderate_companies_and_jobs(): void
    {
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $adminToken = $this->issueToken($admin);
        $employerToken = $this->issueToken($employer);

        $this->getJson('/api/admin/companies')->assertUnauthorized();
        $this->withToken($employerToken)->getJson('/api/admin/companies')->assertForbidden();

        $companyResponse = $this->withToken($employerToken)
            ->putJson('/api/employer/company', [
                'name' => 'Northwind Hiring',
                'location' => 'Toronto',
            ])
            ->assertOk()
            ->assertJsonPath('data.company.status', Company::STATUS_PENDING);
        $company = Company::query()->findOrFail($companyResponse->json('data.company.id'));
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
            'is_active' => true,
        ]);
        $job = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Build APIs.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
            'status' => Job::STATUS_PENDING,
        ]);

        $this->withToken($adminToken)
            ->getJson('/api/admin/companies?status=pending&search=Northwind')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.companies.0.owner.email', $employer->email);

        $this->withToken($adminToken)
            ->patchJson('/api/admin/companies/'.$company->id.'/status', [
                'status' => Company::STATUS_APPROVED,
            ])
            ->assertOk()
            ->assertJsonPath('data.company.status', Company::STATUS_APPROVED);

        $this->withToken($adminToken)
            ->getJson('/api/admin/jobs?status=pending')
            ->assertOk()
            ->assertJsonPath('data.jobs.0.id', $job->id)
            ->assertJsonPath('data.jobs.0.reports_count', 0);

        $this->withToken($adminToken)
            ->patchJson('/api/admin/jobs/'.$job->id.'/status', [
                'status' => Job::STATUS_APPROVED,
            ])
            ->assertOk()
            ->assertJsonPath('data.job.status', Job::STATUS_APPROVED);

        $this->getJson('/api/jobs/'.$job->id)->assertOk();
        $this->withToken($adminToken)
            ->patchJson('/api/admin/jobs/'.$job->id.'/status', [
                'status' => Job::STATUS_REJECTED,
            ])
            ->assertStatus(409);

        $this->withToken($adminToken)
            ->patchJson('/api/admin/companies/'.$company->id.'/status', [
                'status' => Company::STATUS_SUSPENDED,
            ])
            ->assertOk();
        $this->getJson('/api/jobs/'.$job->id)->assertNotFound();

        $this->withToken($this->issueToken($candidate))
            ->getJson('/api/admin/jobs')
            ->assertForbidden();
    }

    public function test_admin_cannot_approve_job_until_company_and_category_are_eligible(): void
    {
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $adminToken = $this->issueToken($admin);
        $company = $employer->company()->create([
            'name' => 'Pending Company',
            'slug' => 'pending-company',
            'status' => Company::STATUS_PENDING,
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
            'is_active' => false,
        ]);
        $job = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Build APIs.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
            'status' => Job::STATUS_PENDING,
        ]);

        $this->withToken($adminToken)
            ->patchJson('/api/admin/jobs/'.$job->id.'/status', [
                'status' => Job::STATUS_APPROVED,
            ])
            ->assertStatus(409);

        $company->update(['status' => Company::STATUS_APPROVED]);
        $this->withToken($adminToken)
            ->patchJson('/api/admin/jobs/'.$job->id.'/status', [
                'status' => Job::STATUS_APPROVED,
            ])
            ->assertStatus(409);

        $this->withToken($adminToken)
            ->patchJson('/api/admin/jobs/'.$job->id.'/status', [
                'status' => Job::STATUS_REJECTED,
            ])
            ->assertOk()
            ->assertJsonPath('data.job.status', Job::STATUS_REJECTED);
    }

    public function test_candidates_can_submit_and_track_job_reports_and_admin_can_review_them(): void
    {
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $otherCandidate = $this->createUser('other-candidate@example.com', User::ROLE_CANDIDATE);
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $adminToken = $this->issueToken($admin);
        $candidateToken = $this->issueToken($candidate);
        $otherCandidateToken = $this->issueToken($otherCandidate);
        $company = $employer->company()->create([
            'name' => 'Approved Company',
            'slug' => 'approved-company',
            'status' => Company::STATUS_APPROVED,
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
            'is_active' => true,
        ]);
        $job = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Build APIs.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
            'status' => Job::STATUS_APPROVED,
        ]);
        $hiddenJob = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Private Draft',
            'description' => 'Not public.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ]);

        $this->withToken($candidateToken)
            ->postJson('/api/candidate/job-reports', [
                'job_id' => $job->id,
                'reason' => 'Misleading information',
                'details' => 'The listing contains inaccurate information.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.report.status', JobReport::STATUS_PENDING)
            ->assertJsonMissingPath('data.report.reporter');

        $this->withToken($candidateToken)
            ->getJson('/api/candidate/job-reports')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->withToken($otherCandidateToken)
            ->getJson('/api/candidate/job-reports')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
        $this->withToken($candidateToken)
            ->postJson('/api/candidate/job-reports', [
                'job_id' => $hiddenJob->id,
                'reason' => 'Private job',
            ])
            ->assertNotFound();

        $this->withToken($adminToken)
            ->getJson('/api/admin/job-reports?status=pending')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.reports.0.reporter.email', $candidate->email);

        $report = JobReport::query()->firstOrFail();
        $this->withToken($adminToken)
            ->patchJson('/api/admin/job-reports/'.$report->id.'/status', [
                'status' => JobReport::STATUS_RESOLVED,
            ])
            ->assertOk()
            ->assertJsonPath('data.report.status', JobReport::STATUS_RESOLVED)
            ->assertJsonPath('data.report.reviewer.id', $admin->id);

        $this->assertDatabaseHas('job_reports', [
            'id' => $report->id,
            'reviewed_by' => $admin->id,
            'status' => JobReport::STATUS_RESOLVED,
        ]);
        $this->assertDatabaseCount('notifications', 1);
        $this->withToken($candidateToken)
            ->getJson('/api/candidate/job-reports')
            ->assertOk()
            ->assertJsonPath('data.reports.0.status', JobReport::STATUS_RESOLVED);
    }

    private function createUser(string $email, string $role): User
    {
        return User::query()->create([
            'name' => ucfirst(strstr($email, '@', true)),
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
            'user_id' => $user->getKey(),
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
