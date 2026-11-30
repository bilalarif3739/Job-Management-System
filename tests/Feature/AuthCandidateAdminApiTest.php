<?php

namespace Tests\Feature;

use App\Models\CandidateProfile;
use App\Models\CandidateResume;
use App\Models\PasswordReset;
use App\Models\User;
use App\Models\UserToken;
use App\Services\RegistrationService;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthCandidateAdminApiTest extends TestCase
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
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->string('remembertoken')->nullable();
            $table->unsignedBigInteger('last_activity')->nullable();
            $table->string('profile_picture_path')->nullable();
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

        Schema::connection('sqlite')->create('password_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('token')->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('account_verify_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('token')->unique();
            $table->unsignedTinyInteger('invitation')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('candidate_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique();
            $table->string('headline', 160)->nullable();
            $table->text('summary')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('location')->nullable();
            $table->json('skills')->nullable();
            $table->text('experience')->nullable();
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('candidate_resumes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_profile_id');
            $table->string('original_name');
            $table->string('file_path')->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
    }

    public function test_public_registration_cannot_assign_admin_role(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Candidate Person',
            'email' => 'candidate@example.com',
            'role' => User::ROLE_ADMIN,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'candidate@example.com']);

        $candidate = app(RegistrationService::class)->register([
            'name' => 'Candidate Person',
            'email' => 'candidate@example.invalid',
            'password' => 'Password123!',
        ]);
        $this->assertSame(User::ROLE_CANDIDATE, $candidate['user']->role);

        $employer = app(RegistrationService::class)->register([
            'name' => 'Employer Person',
            'email' => 'employer@example.invalid',
            'role' => User::ROLE_EMPLOYER,
            'password' => 'Password123!',
        ]);
        $this->assertSame(User::ROLE_EMPLOYER, $employer['user']->role);
    }

    public function test_login_token_is_validated_and_logout_revokes_it(): void
    {
        $user = $this->createUser('login@example.com', User::ROLE_CANDIDATE);

        $token = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertOk()->json('data.token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_candidate_profile_and_private_resume_are_owned_and_manageable(): void
    {
        Storage::fake('local');
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $candidateToken = $this->issueToken($candidate);
        $otherCandidate = $this->createUser('other@example.com', User::ROLE_CANDIDATE);
        $otherToken = $this->issueToken($otherCandidate);
        $employer = $this->createUser('employer@example.com', User::ROLE_EMPLOYER);
        $employerToken = $this->issueToken($employer);

        $this->getJson('/api/candidate/profile')->assertUnauthorized();
        $this->withToken($employerToken)->getJson('/api/candidate/profile')->assertForbidden();

        $this->withToken($candidateToken)->putJson('/api/candidate/profile', [
            'headline' => 'Backend Developer',
            'location' => 'Toronto',
            'skills' => ['PHP', 'Laravel'],
            'experience' => 'Five years building APIs.',
        ])->assertOk()
            ->assertJsonPath('data.profile.headline', 'Backend Developer')
            ->assertJsonPath('data.profile.skills.0', 'PHP');

        $upload = $this->withToken($candidateToken)->post('/api/candidate/resumes', [
            'file' => $this->fakePdf('resume.pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $resumeData = $upload->json('data.resume');
        $this->assertTrue($resumeData['is_primary']);
        $this->assertArrayNotHasKey('file_path', $resumeData);

        $resume = CandidateResume::query()->findOrFail($resumeData['id']);
        Storage::disk('local')->assertExists($resume->file_path);

        $secondUpload = $this->withToken($candidateToken)->post('/api/candidate/resumes', [
            'file' => $this->fakePdf('second-resume.pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $secondResumeId = $secondUpload->json('data.resume.id');
        $this->assertFalse($secondUpload->json('data.resume.is_primary'));

        $this->withToken($candidateToken)
            ->patchJson('/api/candidate/resumes/'.$secondResumeId.'/primary')
            ->assertOk()
            ->assertJsonPath('data.resume.is_primary', true);
        $this->assertFalse(CandidateResume::query()->findOrFail($resume->id)->is_primary);

        $this->withToken($otherToken)
            ->getJson('/api/candidate/resumes/'.$resume->id.'/download')
            ->assertNotFound();

        $this->withToken($candidateToken)
            ->get('/api/candidate/resumes/'.$resume->id.'/download')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->withToken($candidateToken)->put('/api/candidate/resumes/'.$resume->id, [
            'file' => $this->fakePdf('replacement.pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertDatabaseHas('candidate_resumes', [
            'id' => $resume->id,
            'original_name' => 'replacement.pdf',
            'is_primary' => false,
        ]);

        $this->withToken($candidateToken)
            ->deleteJson('/api/candidate/resumes/'.$resume->id)
            ->assertOk();
        $this->assertDatabaseMissing('candidate_resumes', ['id' => $resume->id]);
    }

    public function test_candidate_resume_upload_rejects_non_pdf_files(): void
    {
        Storage::fake('local');
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);

        $this->withToken($this->issueToken($candidate))
            ->post('/api/candidate/resumes', [
                'file' => UploadedFile::fake()->create('resume.txt', 10, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertSame(0, CandidateProfile::query()->count());
        $this->assertSame(0, CandidateResume::query()->count());
    }

    public function test_candidate_resume_size_limit_is_configurable(): void
    {
        Storage::fake('local');
        Config::set('candidate.resume_max_kilobytes', 1);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);

        $this->withToken($this->issueToken($candidate))
            ->post('/api/candidate/resumes', [
                'file' => UploadedFile::fake()->create('resume.pdf', 2, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertSame(0, CandidateResume::query()->count());
    }

    public function test_admin_can_search_users_suspend_them_and_revoke_their_tokens(): void
    {
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);
        $candidate = $this->createUser('candidate@example.com', User::ROLE_CANDIDATE);
        $adminToken = $this->issueToken($admin);
        $candidateToken = $this->issueToken($candidate);

        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->withToken($candidateToken)->getJson('/api/admin/users')->assertForbidden();

        $this->withToken($adminToken)
            ->getJson('/api/admin/users?search=candidate&role=candidate')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.users.0.email', 'candidate@example.com');

        $this->withToken($adminToken)
            ->patchJson('/api/admin/users/'.$candidate->id.'/status', ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.user.is_active', false);

        $this->assertDatabaseMissing('user_tokens', [
            'user_id' => $candidate->id,
            'token_hash' => hash('sha256', $candidateToken),
        ]);

        $this->withToken($candidateToken)->getJson('/api/candidate/profile')->assertUnauthorized();
        $this->postJson('/api/auth/login', [
            'email' => $candidate->email,
            'password' => 'Password123!',
        ])->assertForbidden();
    }

    public function test_admin_cannot_suspend_their_own_account(): void
    {
        $admin = $this->createUser('admin@example.com', User::ROLE_ADMIN);

        $this->withToken($this->issueToken($admin))
            ->patchJson('/api/admin/users/'.$admin->id.'/status', ['is_active' => false])
            ->assertUnprocessable();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_suspended_account_cannot_use_an_existing_token(): void
    {
        $candidate = $this->createUser('suspended@example.com', User::ROLE_CANDIDATE);
        $token = $this->issueToken($candidate);
        $candidate->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/candidate/profile')->assertForbidden();

        $this->assertDatabaseMissing('user_tokens', [
            'user_id' => $candidate->id,
            'token_hash' => hash('sha256', $token),
        ]);
    }

    public function test_password_reset_route_remains_available(): void
    {
        $user = $this->createUser('account@example.com', User::ROLE_CANDIDATE);
        $resetToken = 'password-reset-token';
        PasswordReset::query()->create([
            'user_id' => $user->id,
            'token' => $resetToken,
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->postJson('/api/forgetpassword/'.$resetToken, [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();
        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));

    }

    public function test_admin_seeder_is_repeatable_and_hashes_its_configured_password(): void
    {
        Config::set('admin.name', 'Seeded Administrator');
        Config::set('admin.email', 'seeded-admin@example.com');
        Config::set('admin.password', 'SeededPassword123!');

        $seeder = app(AdminUserSeeder::class);
        $seeder->run();
        $user = User::query()->where('email', 'seeded-admin@example.com')->firstOrFail();
        $passwordHash = $user->password;
        $seeder->run();

        $this->assertSame(1, User::query()->where('email', 'seeded-admin@example.com')->count());
        $this->assertSame($passwordHash, $user->fresh()->password);
        $this->assertTrue(Hash::check('SeededPassword123!', $user->password));
        $this->assertSame(User::ROLE_ADMIN, $user->role);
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

    private function fakePdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\nCandidate test resume\n%%EOF",
        );
    }
}
