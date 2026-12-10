<?php

namespace Tests\Feature;

use App\Imports\SchoolStudentsImport;
use App\Models\School;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentNisnLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function assignRoleTo(User $user, string $roleName): void
    {
        $role = Role::where('name', $roleName)->where('guard_name', 'api')->firstOrFail();
        $user->assignRole($role);
    }

    public function test_student_created_without_password_uses_nisn_as_default_and_can_login_with_nisn_or_email(): void
    {
        $school = School::create(['name' => 'SMAN 1 Login', 'npsn' => '55550001']);
        $schoolAdmin = User::factory()->create(['school_id' => $school->id, 'school' => $school->name]);
        $this->assignRoleTo($schoolAdmin, 'admin_sekolah');

        $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/students', [
                'name' => 'Siswa NISN Default',
                'email' => 'siswa.nisn@test.sch.id',
                'nisn' => '0098765432',
            ])
            ->assertStatus(201);

        // Login with NISN as both username and password
        $this->postJson('/api/auth/login', [
            'email' => '0098765432',
            'password' => '0098765432',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'siswa.nisn@test.sch.id')
            ->assertJsonPath('user.nisn', '0098765432')
            ->assertJsonStructure(['token', 'user']);

        // Login with email and NISN as password
        $this->postJson('/api/auth/login', [
            'email' => 'siswa.nisn@test.sch.id',
            'password' => '0098765432',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.nisn', '0098765432');
    }

    public function test_student_with_custom_password_can_login_with_email_or_nisn(): void
    {
        $school = School::create(['name' => 'SMAN 2 Login', 'npsn' => '55550002']);
        $schoolAdmin = User::factory()->create(['school_id' => $school->id, 'school' => $school->name]);
        $this->assignRoleTo($schoolAdmin, 'admin_sekolah');

        $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/students', [
                'name' => 'Siswa Custom Pass',
                'email' => 'custom.pass@test.sch.id',
                'nisn' => '0011223344',
                'password' => 'rahasia2027',
            ])
            ->assertStatus(201);

        // Wrong password (e.g. using NISN when custom password was set) must fail
        $this->postJson('/api/auth/login', [
            'email' => '0011223344',
            'password' => '0011223344',
        ])->assertStatus(401);

        // Login with NISN + custom password succeeds
        $this->postJson('/api/auth/login', [
            'email' => '0011223344',
            'password' => 'rahasia2027',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'custom.pass@test.sch.id');

        // Login with email + custom password succeeds
        $this->postJson('/api/auth/login', [
            'email' => 'custom.pass@test.sch.id',
            'password' => 'rahasia2027',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.nisn', '0011223344');
    }

    public function test_batch_store_and_admin_student_creation_default_to_nisn_password(): void
    {
        $school = School::create(['name' => 'SMAN 3 Batch', 'npsn' => '55550003']);
        $schoolAdmin = User::factory()->create(['school_id' => $school->id, 'school' => $school->name]);
        $this->assignRoleTo($schoolAdmin, 'admin_sekolah');

        $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/students/batch', [
                'students' => [
                    [
                        'name' => 'Batch Siswa Satu',
                        'email' => 'batch1@test.sch.id',
                        'nisn' => '0077889900',
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('created_count', 1);

        $this->postJson('/api/auth/login', [
            'email' => '0077889900',
            'password' => '0077889900',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'batch1@test.sch.id');

        $admin = User::factory()->create();
        $this->assignRoleTo($admin, 'admin');

        $this->actingAs($admin, 'api')
            ->postJson("/api/admin/schools/{$school->id}/students", [
                'name' => 'Admin Added Siswa',
                'email' => 'admin.added@test.sch.id',
                'nisn' => '0066554433',
            ])
            ->assertStatus(201);

        $this->postJson('/api/auth/login', [
            'email' => '0066554433',
            'password' => '0066554433',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'admin.added@test.sch.id');

        $this->actingAs($admin, 'api')
            ->postJson('/api/admin/users', [
                'name' => 'Admin User Endpoint Siswa',
                'email' => 'user.endpoint@test.sch.id',
                'nisn' => '0044332211',
                'role' => 'siswa',
            ])
            ->assertStatus(201);

        $this->postJson('/api/auth/login', [
            'email' => '0044332211',
            'password' => '0044332211',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'user.endpoint@test.sch.id');
    }

    public function test_imported_students_without_password_use_nisn_and_can_login(): void
    {
        $school = School::create(['name' => 'SMAN 4 Import', 'npsn' => '55550004']);

        $importer = new SchoolStudentsImport($school);
        $importer->collection(new Collection([
            [
                'nama_lengkap' => 'Siswa Import Tanpa Password',
                'email' => 'import.nisn@test.sch.id',
                'nisn' => '0055667788',
            ],
            [
                'nama_lengkap' => 'Siswa Import Dengan Password',
                'email' => 'import.custom@test.sch.id',
                'nisn' => '0055667799',
                'password' => 'custom999',
            ],
        ]));

        $this->assertSame(2, $importer->getImportedCount());
        $this->assertEmpty($importer->getErrors());

        $this->postJson('/api/auth/login', [
            'email' => '0055667788',
            'password' => '0055667788',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'import.nisn@test.sch.id');

        $this->postJson('/api/auth/login', [
            'email' => '0055667799',
            'password' => 'custom999',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'import.custom@test.sch.id');
    }

    public function test_non_student_cannot_login_with_nisn_and_email_login_still_works(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin.check@test.sch.id',
            'nisn' => '9999888877',
            'password' => Hash::make('9999888877'),
        ]);
        $this->assignRoleTo($admin, 'admin');

        // Cannot login via NISN because role is not siswa
        $this->postJson('/api/auth/login', [
            'email' => '9999888877',
            'password' => '9999888877',
        ])->assertStatus(401);

        // Standard email login still works
        $this->postJson('/api/auth/login', [
            'email' => 'admin.check@test.sch.id',
            'password' => '9999888877',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'admin.check@test.sch.id');
    }
}
