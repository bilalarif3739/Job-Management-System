<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublicJobApiTest extends TestCase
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

        foreach ([
            '2026_12_02_000016_create_companies_table.php',
            '2026_12_02_000017_create_categories_table.php',
            '2026_12_02_000018_create_jobs_table.php',
            '2026_12_02_000024_add_phone_to_companies_table.php',
        ] as $migration) {
            $this->runMigration($migration);
        }
    }

    public function test_public_job_search_filters_and_pagination_only_include_visible_jobs(): void
    {
        $employer = $this->createEmployer('employer@example.com');
        $approvedCompany = $this->createCompany($employer, 'Northwind', Company::STATUS_APPROVED);
        $activeCategory = $this->createCategory('Engineering', true);

        $firstJob = $this->createJob($employer, $approvedCompany, $activeCategory, [
            'title' => 'Laravel Engineer',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ]);
        $this->createJob($employer, $approvedCompany, $activeCategory, [
            'title' => 'Laravel Team Lead',
            'location' => 'Remote',
            'job_type' => 'part_time',
            'published_at' => now()->subDay(),
        ]);

        $pendingEmployer = $this->createEmployer('pending-employer@example.com');
        $pendingCompany = $this->createCompany($pendingEmployer, 'Pending Company', Company::STATUS_PENDING);
        $this->createJob($pendingEmployer, $pendingCompany, $activeCategory, ['title' => 'Hidden Company Job']);
        $this->createJob($employer, $approvedCompany, $activeCategory, [
            'title' => 'Pending Job',
            'status' => Job::STATUS_PENDING,
        ]);
        $inactiveCategory = $this->createCategory('Inactive', false);
        $this->createJob($employer, $approvedCompany, $inactiveCategory, ['title' => 'Inactive Category Job']);
        $this->createJob($employer, $approvedCompany, $activeCategory, [
            'title' => 'Scheduled Job',
            'published_at' => now()->addDay(),
        ]);
        $deletedJob = $this->createJob($employer, $approvedCompany, $activeCategory, [
            'title' => 'Deleted Job',
        ]);
        $deletedJob->delete();

        $this->getJson('/api/jobs?search=Laravel&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.jobs')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.last_page', 2);

        $this->getJson('/api/jobs?category_id='.$activeCategory->id.'&location=Toronto&job_type=full_time')
            ->assertOk()
            ->assertJsonCount(1, 'data.jobs')
            ->assertJsonPath('data.jobs.0.id', $firstJob->id);

        $this->getJson('/api/jobs?category_id='.$inactiveCategory->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
        $this->getJson('/api/jobs?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_public_job_details_expose_only_public_company_information(): void
    {
        $employer = $this->createEmployer('employer@example.com');
        $company = $this->createCompany($employer, 'Northwind', Company::STATUS_APPROVED);
        $company->update([
            'description' => 'A public company description.',
            'phone' => 'private-contact-number',
            'website' => 'https://northwind.example',
            'location' => 'Toronto',
        ]);
        $category = $this->createCategory('Engineering', true);
        $visibleJob = $this->createJob($employer, $company, $category, [
            'title' => 'Laravel Engineer',
            'description' => 'Build APIs.',
        ]);

        $this->getJson('/api/jobs/'.$visibleJob->id)
            ->assertOk()
            ->assertJsonPath('data.job.title', 'Laravel Engineer')
            ->assertJsonPath('data.job.company.name', 'Northwind')
            ->assertJsonPath('data.job.company.description', 'A public company description.')
            ->assertJsonMissingPath('data.job.company.phone')
            ->assertJsonMissingPath('data.job.company.status')
            ->assertJsonMissingPath('data.job.employer_id');

        $pendingEmployer = $this->createEmployer('pending-employer@example.com');
        $unapprovedCompany = $this->createCompany($pendingEmployer, 'Awaiting Approval', Company::STATUS_PENDING);
        $hiddenJob = $this->createJob($pendingEmployer, $unapprovedCompany, $category);

        $this->getJson('/api/jobs/'.$hiddenJob->id)->assertNotFound();
        $this->getJson('/api/jobs/999999')->assertNotFound();
    }

    private function createEmployer(string $email): User
    {
        return User::query()->create([
            'name' => 'Employer',
            'email' => $email,
            'password' => 'Password123!',
            'role' => User::ROLE_EMPLOYER,
            'is_active' => true,
        ]);
    }

    private function createCompany(User $employer, string $name, string $status): Company
    {
        return $employer->company()->create([
            'name' => $name,
            'slug' => str()->slug($name),
            'status' => $status,
        ]);
    }

    private function createCategory(string $name, bool $isActive): Category
    {
        return Category::query()->create([
            'name' => $name,
            'slug' => str()->slug($name),
            'is_active' => $isActive,
        ]);
    }

    private function createJob(User $employer, Company $company, Category $category, array $attributes = []): Job
    {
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

    private function runMigration(string $fileName): void
    {
        $migration = require database_path('migrations/'.$fileName);
        $migration->up();
    }
}
