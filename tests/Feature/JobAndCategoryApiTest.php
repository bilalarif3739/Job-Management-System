<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JobAndCategoryApiTest extends TestCase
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
            '2026_12_02_000016_create_companies_table.php',
            '2026_12_02_000017_create_categories_table.php',
            '2026_12_02_000018_create_jobs_table.php',
            '2026_12_02_000024_add_phone_to_companies_table.php',
        ] as $migration) {
            $this->runMigration($migration);
        }
    }

    public function test_admin_manages_categories_and_public_list_only_returns_active_categories(): void
    {
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $adminToken = $this->issueToken($admin);

        $this->postJson('/api/admin/categories', ['name' => 'Engineering'])
            ->assertUnauthorized();

        $this->withToken($this->issueToken($candidate))
            ->postJson('/api/admin/categories', ['name' => 'Engineering'])
            ->assertForbidden();

        $category = $this->withToken($adminToken)
            ->postJson('/api/admin/categories', ['name' => 'Engineering'])
            ->assertCreated()
            ->assertJsonPath('data.category.slug', 'engineering')
            ->assertJsonPath('data.category.is_active', true)
            ->json('data.category');

        $this->withToken($adminToken)
            ->patchJson('/api/admin/categories/'.$category['id'], [
                'name' => 'Software Engineering',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.category.slug', 'software-engineering')
            ->assertJsonPath('data.category.is_active', false);

        $this->withToken($adminToken)->getJson('/api/admin/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.is_active', false);

        Category::query()->create([
            'name' => 'Design',
            'slug' => 'design',
            'is_active' => true,
        ]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.slug', 'design');
    }

    public function test_employer_can_create_edit_submit_and_close_only_owned_jobs(): void
    {
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $otherEmployer = $this->createUser('other@example.com', User::ROLE_EMPLOYER);
        $token = $this->issueToken($employer);
        $company = $employer->company()->create([
            'name' => 'Northwind',
            'slug' => 'northwind',
            'status' => Company::STATUS_APPROVED,
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
        ]);

        $job = $this->withToken($token)->postJson('/api/employer/jobs', [
            'category_id' => $category->id,
            'title' => 'Backend Developer',
            'description' => 'Build reliable APIs.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
            'salary_min' => 70000,
            'salary_max' => 100000,
            'status' => Job::STATUS_APPROVED,
            'company_id' => 999,
            'employer_id' => 999,
        ])->assertCreated()
            ->assertJsonPath('data.job.status', Job::STATUS_DRAFT)
            ->assertJsonPath('data.job.category.slug', 'engineering')
            ->assertJsonMissingPath('data.job.company_id')
            ->assertJsonMissingPath('data.job.employer_id')
            ->json('data.job');

        $this->assertSame($company->id, Job::query()->findOrFail($job['id'])->company_id);
        $this->assertSame($employer->id, Job::query()->findOrFail($job['id'])->employer_id);

        $this->withToken($token)->putJson('/api/employer/jobs/'.$job['id'], [
            'title' => 'Senior Backend Developer',
            'salary_min' => 80000,
        ])->assertOk()
            ->assertJsonPath('data.job.title', 'Senior Backend Developer')
            ->assertJsonPath('data.job.salary_max', '100000.00');

        $this->withToken($this->issueToken($otherEmployer))
            ->getJson('/api/employer/jobs/'.$job['id'])
            ->assertNotFound();

        $this->withToken($token)->postJson('/api/employer/jobs/'.$job['id'].'/submit')
            ->assertOk()
            ->assertJsonPath('data.job.status', Job::STATUS_PENDING);

        $this->withToken($token)
            ->putJson('/api/employer/jobs/'.$job['id'], ['title' => 'Changed after submission'])
            ->assertStatus(409);

        $approvedJob = Job::query()->create([
            'employer_id' => $employer->id,
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Approved job',
            'description' => 'Already approved.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
            'status' => Job::STATUS_APPROVED,
        ]);

        $this->withToken($token)->postJson('/api/employer/jobs/'.$approvedJob->id.'/close')
            ->assertOk()
            ->assertJsonPath('data.job.status', Job::STATUS_CLOSED);

        $draftToDelete = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Draft to delete',
            'description' => 'Not submitted.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ]);
        $this->withToken($token)->deleteJson('/api/employer/jobs/'.$draftToDelete->id)
            ->assertOk();
        $this->assertSoftDeleted($draftToDelete);

        $this->withToken($token)->getJson('/api/employer/jobs')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);
    }

    public function test_job_creation_requires_company_and_valid_salary_and_category_values(): void
    {
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $token = $this->issueToken($employer);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
        ]);

        $payload = [
            'category_id' => $category->id,
            'title' => 'Developer',
            'description' => 'Build software.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ];

        $this->withToken($token)->postJson('/api/employer/jobs', $payload)
            ->assertStatus(409);

        $employer->company()->create([
            'name' => 'Northwind',
            'slug' => 'northwind',
            'status' => Company::STATUS_APPROVED,
        ]);

        $this->withToken($token)->postJson('/api/employer/jobs', [
            ...$payload,
            'salary_min' => 100000,
            'salary_max' => 50000,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('salary_max');

        $inactiveCategory = Category::query()->create([
            'name' => 'Inactive',
            'slug' => 'inactive',
            'is_active' => false,
        ]);

        $this->withToken($token)->postJson('/api/employer/jobs', [
            ...$payload,
            'category_id' => $inactiveCategory->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
    }

    public function test_company_must_be_approved_and_category_active_to_submit_job(): void
    {
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $token = $this->issueToken($employer);
        $company = $employer->company()->create([
            'name' => 'Northwind',
            'slug' => 'northwind',
            'status' => Company::STATUS_PENDING,
        ]);
        $category = Category::query()->create([
            'name' => 'Engineering',
            'slug' => 'engineering',
        ]);
        $job = $employer->jobs()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'title' => 'Developer',
            'description' => 'Build software.',
            'location' => 'Toronto',
            'job_type' => 'full_time',
        ]);

        $this->withToken($token)->postJson('/api/employer/jobs/'.$job->id.'/submit')
            ->assertStatus(409);

        $company->update(['status' => Company::STATUS_APPROVED]);
        $category->update(['is_active' => false]);

        $this->withToken($token)->postJson('/api/employer/jobs/'.$job->id.'/submit')
            ->assertStatus(409)
            ->assertJsonPath('message', 'The job category is inactive and must be changed before submission.');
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
