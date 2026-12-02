<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployerCompanyApiTest extends TestCase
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

        $this->runMigration('2026_12_02_000016_create_companies_table.php');
        $this->runMigration('2026_12_02_000024_add_phone_to_companies_table.php');
    }

    public function test_employer_can_create_read_update_and_manage_company_logo(): void
    {
        Storage::fake('public');
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $token = $this->issueToken($employer);

        $this->withToken($token)->getJson('/api/employer/company')
            ->assertOk()
            ->assertJsonPath('data.company', null)
            ->assertJsonPath('data.user.email', 'employer@example.com');

        $this->withToken($token)->putJson('/api/employer/company', [
            'name' => 'Northwind Hiring',
            'description' => 'A growing company.',
            'phone' => '+1 416 555 0100',
            'website' => 'https://northwind.example',
            'location' => 'Toronto',
            'status' => Company::STATUS_APPROVED,
            'owner_id' => 999,
        ])->assertOk()
            ->assertJsonPath('data.company.name', 'Northwind Hiring')
            ->assertJsonPath('data.company.slug', 'northwind-hiring')
            ->assertJsonPath('data.company.phone', '+1 416 555 0100')
            ->assertJsonPath('data.company.status', Company::STATUS_PENDING)
            ->assertJsonMissingPath('data.company.owner_id')
            ->assertJsonMissingPath('data.company.logo_path');

        $this->withToken($token)->putJson('/api/employer/company', [
            'phone' => '+1 416 555 0111',
            'location' => 'Ottawa',
        ])->assertOk()
            ->assertJsonPath('data.company.name', 'Northwind Hiring')
            ->assertJsonPath('data.company.phone', '+1 416 555 0111')
            ->assertJsonPath('data.company.location', 'Ottawa')
            ->assertJsonPath('data.company.status', Company::STATUS_PENDING);

        $this->withToken($token)->post('/api/employer/company/logo', [
            'logo' => $this->fakePng('company.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $company = $employer->fresh()->company;
        $this->assertNotNull($company->logo_path);
        Storage::disk('public')->assertExists($company->logo_path);
        $this->withToken($token)->getJson('/api/employer/company')
            ->assertOk()
            ->assertJsonPath('data.company.logo_url', Storage::disk('public')->url($company->logo_path));

        $this->withToken($token)->deleteJson('/api/employer/company/logo')
            ->assertOk()
            ->assertJsonPath('data.company.logo_url', null);
        Storage::disk('public')->assertMissing($company->logo_path);
    }

    public function test_company_profile_routes_require_employer_role_and_authentication(): void
    {
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);

        $this->getJson('/api/employer/company')->assertUnauthorized();
        $this->withToken($this->issueToken($candidate))
            ->getJson('/api/employer/company')
            ->assertForbidden();
        $this->withToken($this->issueToken($admin))
            ->getJson('/api/employer/company')
            ->assertForbidden();
    }

    public function test_company_slug_is_unique_and_owned_by_authenticated_employer(): void
    {
        $firstEmployer = $this->createUser('first@example.com', User::ROLE_EMPLOYER);
        $secondEmployer = $this->createUser('second@example.com', User::ROLE_EMPLOYER);

        $firstCompany = $this->withToken($this->issueToken($firstEmployer))
            ->putJson('/api/employer/company', ['name' => 'Shared Name'])
            ->assertOk()
            ->json('data.company');

        $secondCompany = $this->withToken($this->issueToken($secondEmployer))
            ->putJson('/api/employer/company', ['name' => 'Shared Name'])
            ->assertOk()
            ->json('data.company');

        $this->assertSame('shared-name', $firstCompany['slug']);
        $this->assertSame('shared-name-2', $secondCompany['slug']);
        $this->assertSame($firstEmployer->id, Company::query()->findOrFail($firstCompany['id'])->owner_id);
        $this->assertSame($secondEmployer->id, Company::query()->findOrFail($secondCompany['id'])->owner_id);
    }

    public function test_company_logo_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $employer->company()->create([
            'name' => 'Northwind Hiring',
            'slug' => 'northwind-hiring',
            'status' => Company::STATUS_PENDING,
        ]);

        $this->withToken($this->issueToken($employer))
            ->post('/api/employer/company/logo', [
                'logo' => UploadedFile::fake()->create('logo.txt', 10, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();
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

    private function fakePng(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
        );
    }

    private function runMigration(string $fileName): void
    {
        $migration = require database_path('migrations/'.$fileName);
        $migration->up();
    }
}
