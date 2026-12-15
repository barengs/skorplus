<?php

namespace Tests\Feature;

use App\Exports\UsersExport;
use App\Exports\UsersTemplateExport;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserBackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'siswa', 'tutor', 'admin_sekolah'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'api']);
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_admin_can_download_users_templates_in_xlsx_and_csv(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $xlsxRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/users/template');

        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-data-pengguna.xlsx',
            (string) $xlsxRes->headers->get('content-disposition')
        );

        $csvRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/users/template?format=csv');

        $csvRes->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-data-pengguna.csv',
            (string) $csvRes->headers->get('content-disposition')
        );
    }

    public function test_admin_can_export_users_backup_without_exposing_passwords(): void
    {
        $admin = User::factory()->create(['email' => 'admin.backup@test.com']);
        $admin->assignRole('admin');

        $school = School::create(['name' => 'SMAN 5 Surabaya', 'npsn' => '20532252']);
        $student = User::factory()->create([
            'name' => 'Siswa Backup',
            'email' => 'siswa.backup@test.com',
            'nisn' => '0099112233',
            'school_id' => $school->id,
            'school' => $school->name,
        ]);
        $student->assignRole('siswa');

        $export = new UsersExport;
        $mapped = $export->map($student);
        $this->assertSame('', $mapped[3]); // password column must remain blank

        $xlsxRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/users/export?format=xlsx');

        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString(
            '.xlsx',
            (string) $xlsxRes->headers->get('content-disposition')
        );

        $csvRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/users/export?format=csv');

        $csvRes->assertStatus(200);
        $this->assertStringContainsString(
            '.csv',
            (string) $csvRes->headers->get('content-disposition')
        );
    }

    public function test_admin_can_import_template_in_skip_mode_and_restore_from_backup_preserving_passwords(): void
    {
        $admin = User::factory()->create(['email' => 'admin.utama@test.com']);
        $admin->assignRole('admin');

        $school = School::create(['name' => 'SMAN 5 Surabaya', 'npsn' => '20532252']);

        $templateBinary = Excel::raw(new UsersTemplateExport, ExcelFormat::XLSX);

        // 1. Initial import from Excel template creates 3 users across siswa, tutor, admin_sekolah
        $file1 = UploadedFile::fake()->createWithContent('users.xlsx', $templateBinary);
        $res1 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/users/import', [
                'file' => $file1,
                'mode' => 'skip',
            ]);

        $res1->assertStatus(200)
            ->assertJsonPath('imported', 3)
            ->assertJsonPath('updated', 0)
            ->assertJsonPath('skipped', 0);

        $siswa = User::with('studentProfile')->where('email', 'nadia.putri@contoh.sch.id')->firstOrFail();
        $this->assertSame($school->id, $siswa->school_id);
        $this->assertTrue($siswa->hasRole('siswa', 'api'));
        $this->assertSame('Institut Teknologi Bandung', $siswa->studentProfile?->target_campus);

        $tutor = User::with('tutorProfile')->where('email', 'ahmad.fadli@contoh.skorpluss.com')->firstOrFail();
        $this->assertTrue($tutor->hasRole('tutor', 'api'));
        $this->assertSame('Universitas Indonesia', $tutor->tutorProfile?->alma_mater);

        // 2. Backup all users before deleting/mutating
        $backupBinary = Excel::raw(new UsersExport, ExcelFormat::XLSX);

        // Mutate existing student & delete tutor to simulate accidental loss
        $siswa->update([
            'name' => 'Nama Rusak',
            'password' => Hash::make('custom-secret-pass'),
        ]);
        $tutor->delete();
        $this->assertDatabaseMissing('users', ['email' => 'ahmad.fadli@contoh.skorpluss.com']);

        // 3. Skip mode ignores existing users and only restores the deleted tutor
        $fileSkip = UploadedFile::fake()->createWithContent('backup.xlsx', $backupBinary);
        $resSkip = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/users/import', [
                'file' => $fileSkip,
                'mode' => 'skip',
            ]);

        $resSkip->assertStatus(200)
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('updated', 0);
        $this->assertSame('Nama Rusak', $siswa->fresh()->name);
        $this->assertDatabaseHas('users', ['email' => 'ahmad.fadli@contoh.skorpluss.com']);

        // 4. Restore mode updates mutated user back to backup snapshot while preserving password
        $fileRestore = UploadedFile::fake()->createWithContent('backup.xlsx', $backupBinary);
        $resRestore = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/users/import', [
                'file' => $fileRestore,
                'mode' => 'restore',
            ]);

        $resRestore->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('skipped', 0);
        $this->assertGreaterThanOrEqual(4, $resRestore->json('updated'));

        $restoredSiswa = $siswa->fresh();
        $this->assertSame('Nadia Putri Pratama', $restoredSiswa->name);
        $this->assertTrue(Hash::check('custom-secret-pass', $restoredSiswa->password));
    }

    public function test_csv_import_handles_errors_with_207_and_rejects_invalid_extensions(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $badFile = UploadedFile::fake()->create('users.pdf', 10, 'application/pdf');
        $this->actingAs($admin, 'api')
            ->postJson('/api/admin/users/import', ['file' => $badFile])
            ->assertStatus(422);

        $csv = implode("\n", [
            'nama,email,role,nisn,status',
            'Siswa CSV Valid,siswa.csv@test.com,siswa,0077665544,aktif',
            'Email Tidak Valid,bukan-email,siswa,,aktif',
            ',tanpanama@test.com,siswa,,aktif',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('users.csv', $csv);
        $res = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/users/import', [
                'file' => $csvFile,
                'mode' => 'skip',
            ]);

        $res->assertStatus(207)
            ->assertJsonPath('imported', 1);
        $this->assertCount(2, $res->json('errors'));
        $this->assertDatabaseHas('users', ['email' => 'siswa.csv@test.com', 'nisn' => '0077665544']);
    }
}
