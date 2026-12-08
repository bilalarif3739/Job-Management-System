<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobReport;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JobPortalDomainSchemaTest extends TestCase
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
            $table->timestamps();
            $table->softDeletes();
        });

        $this->runMigration('2026_11_27_000014_create_candidate_profiles_table.php');
        $this->runMigration('2026_11_27_000015_create_candidate_resumes_table.php');

        foreach ([
            '2026_12_02_000016_create_companies_table.php',
            '2026_12_02_000017_create_categories_table.php',
            '2026_12_02_000018_create_jobs_table.php',
            '2026_12_02_000019_create_applications_table.php',
            '2026_12_02_000020_create_saved_jobs_table.php',
            '2026_12_02_000021_create_application_status_histories_table.php',
            '2026_12_02_000022_create_job_reports_table.php',
            '2026_12_02_000023_create_notifications_table.php',
        ] as $migration) {
            $this->runMigration($migration);
        }
    }

    public function test_domain_models_create_expected_relationships_and_initial_states(): void
    {
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);

        $company = $employer->company()->create([
            'name' => 'Example Company',
            'slug' => 'example-company',
            'location' => 'Toronto',
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
        ]);
        $job = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Build APIs.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ]);

        $application = $job->applications()->create([
            'candidate_id' => $candidate->id,
            'status' => Application::STATUS_APPLIED,
        ]);
        $history = $application->statusHistory()->create([
            'previous_status' => null,
            'new_status' => Application::STATUS_APPLIED,
            'changed_by_user_id' => $candidate->id,
        ]);
        $savedJob = $candidate->savedJobs()->create(['job_id' => $job->id]);
        $report = $job->reports()->create([
            'reporter_id' => $candidate->id,
            'reason' => 'Suspicious listing',
        ]);

        $this->assertSame($employer->id, $company->owner->id);
        $this->assertSame($company->id, $job->company->id);
        $this->assertSame($category->id, $job->category->id);
        $this->assertSame($candidate->id, $application->candidate->id);
        $this->assertSame($job->id, $application->job->id);
        $this->assertSame($application->id, $history->application->id);
        $this->assertSame($candidate->id, $history->changedBy->id);
        $this->assertSame($job->id, $savedJob->job->id);
        $this->assertSame($candidate->id, $report->reporter->id);
        $this->assertSame(Company::STATUS_PENDING, $company->fresh()->status);
        $this->assertSame(Job::STATUS_DRAFT, $job->fresh()->status);
        $this->assertSame(Application::STATUS_APPLIED, $application->fresh()->status);
        $this->assertSame(JobReport::STATUS_PENDING, $report->fresh()->status);
    }

    public function test_unique_constraints_prevent_duplicate_companies_applications_and_saved_jobs(): void
    {
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $company = $employer->company()->create([
            'name' => 'Example Company',
            'slug' => 'example-company',
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
        ]);
        $job = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Build APIs.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ]);

        $this->assertUniqueViolation(fn () => $employer->company()->create([
            'name' => 'Another Company',
            'slug' => 'another-company',
        ]));

        $application = $job->applications()->create([
            'candidate_id' => $candidate->id,
            'status' => Application::STATUS_APPLIED,
        ]);
        $this->assertUniqueViolation(fn () => $job->applications()->create([
            'candidate_id' => $candidate->id,
            'status' => Application::STATUS_APPLIED,
        ]));

        $candidate->savedJobs()->create(['job_id' => $job->id]);
        $this->assertUniqueViolation(fn () => $candidate->savedJobs()->create(['job_id' => $job->id]));

        $this->assertSame($candidate->id, $application->candidate->id);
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

    private function runMigration(string $fileName): void
    {
        $migration = require database_path('migrations/'.$fileName);
        $migration->up();
    }

    private function assertUniqueViolation(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected the database unique constraint to reject a duplicate.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        }
    }
}
