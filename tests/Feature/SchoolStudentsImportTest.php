<?php

namespace Tests\Feature;

use App\Exports\SchoolStudentsTemplateExport;
use App\Imports\SchoolStudentsImport;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolStudentsImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);
    }

    public function test_import_skips_existing_students_by_email_case_insensitive_and_imports_only_new_rows(): void
    {
        $school = School::create(['name' => 'SMAN 1 Import Test', 'npsn' => '11223344']);

        $existingStudent = User::factory()->create([
            'name' => 'Tengku Existing',
            'email' => 'tengku@gmail.com',
            'school_id' => $school->id,
            'school' => $school->name,
        ]);

        $importer = new SchoolStudentsImport($school);
        $importer->collection(new Collection([
            [
                'nama_lengkap' => 'Tengku Duplicate DB',
                'email' => 'Tengku@gmail.com',
                'nisn' => '0011223301',
            ],
            [
                'nama_lengkap' => 'Richie Baru',
                'email' => 'richie@gmail.com',
                'nisn' => '0011223302',
            ],
            [
                'nama_lengkap' => 'Richie Duplikat File',
                'email' => 'Richie@gmail.com',
                'nisn' => '0011223303',
            ],
            [
                'nama_lengkap' => 'Ferlita Baru',
                'email' => 'ferlita@gmail.com',
                'nisn' => '0011223304',
            ],
        ]));

        $this->assertSame(2, $importer->getImportedCount());
        $this->assertSame(2, $importer->getSkippedCount());
        $this->assertEmpty($importer->getErrors());
        $this->assertCount(2, $importer->getSkippedDetails());

        // Existing student should remain unchanged
        $existingStudent->refresh();
        $this->assertSame('Tengku Existing', $existingStudent->name);

        $this->assertDatabaseHas('users', ['email' => 'richie@gmail.com']);
        $this->assertDatabaseHas('users', ['email' => 'ferlita@gmail.com']);
        $this->assertSame(3, User::where('school_id', $school->id)->count());
    }

    public function test_import_skips_duplicate_nisn_allows_blank_or_dash_nisn_and_normalizes_zero_birth_year(): void
    {
        $school = School::create(['name' => 'SMAN 2 Import Test', 'npsn' => '22334455']);

        $importer = new SchoolStudentsImport($school);
        $importer->collection(new Collection([
            [
                'nama_lengkap' => 'Siswa Satu',
                'email' => 'satu@gmail.com',
                'nisn' => '12345',
                'tahun_lahir' => 0,
            ],
            [
                'nama_lengkap' => 'Siswa Dua NISN Sama',
                'email' => 'dua@gmail.com',
                'nisn' => '12345',
                'tahun_lahir' => 0,
            ],
            [
                'nama_lengkap' => 'Siswa Tiga Dash NISN',
                'email' => 'tiga@gmail.com',
                'nisn' => '-',
                'tahun_lahir' => 0,
            ],
            [
                'nama_lengkap' => 'Siswa Empat Blank NISN',
                'email' => 'empat@gmail.com',
                'nisn' => '',
                'tahun_lahir' => 2008,
            ],
        ]));

        $this->assertSame(3, $importer->getImportedCount());
        $this->assertSame(1, $importer->getSkippedCount());
        $this->assertEmpty($importer->getErrors());

        $siswa1 = User::with('studentProfile')->where('email', 'satu@gmail.com')->firstOrFail();
        $siswa3 = User::with('studentProfile')->where('email', 'tiga@gmail.com')->firstOrFail();
        $siswa4 = User::with('studentProfile')->where('email', 'empat@gmail.com')->firstOrFail();

        $this->assertSame('12345', $siswa1->nisn);
        $this->assertNull($siswa1->studentProfile?->birth_year);

        $this->assertNull($siswa3->nisn);
        $this->assertNull($siswa4->nisn);
        $this->assertSame(2008, $siswa4->studentProfile?->birth_year);
        $this->assertDatabaseMissing('users', ['email' => 'dua@gmail.com']);
    }

    public function test_import_skips_student_when_nisn_already_registered_in_database(): void
    {
        $school = School::create(['name' => 'SMAN 3 Import Test', 'npsn' => '33445566']);

        User::factory()->create([
            'email' => 'pemilik.nisn@gmail.com',
            'nisn' => '0099887766',
            'school_id' => $school->id,
        ]);

        $importer = new SchoolStudentsImport($school);
        $importer->collection(new Collection([
            [
                'nama_lengkap' => 'Siswa Bentrok NISN',
                'email' => 'bentrok.nisn@gmail.com',
                'nisn' => '0099887766',
            ],
            [
                'nama_lengkap' => 'Siswa NISN Unik',
                'email' => 'unik@gmail.com',
                'nisn' => '0099887767',
            ],
        ]));

        $this->assertSame(1, $importer->getImportedCount());
        $this->assertSame(1, $importer->getSkippedCount());
        $this->assertEmpty($importer->getErrors());

        $this->assertDatabaseMissing('users', ['email' => 'bentrok.nisn@gmail.com']);
        $this->assertDatabaseHas('users', ['email' => 'unik@gmail.com', 'nisn' => '0099887767']);
    }

    public function test_admin_and_school_admin_import_endpoints_return_structured_skipped_summary(): void
    {
        $school = School::create(['name' => 'SMAN 4 Endpoint Import', 'npsn' => '44556677']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $schoolAdmin = User::factory()->create([
            'school_id' => $school->id,
            'school' => $school->name,
        ]);
        $schoolAdmin->assignRole('admin_sekolah');

        $xlsxBinary = Excel::raw(new SchoolStudentsTemplateExport, ExcelFormat::XLSX);

        // 1. First upload via Admin endpoint imports all 3 template students
        $file1 = UploadedFile::fake()->createWithContent('students.xlsx', $xlsxBinary);
        $res1 = $this->actingAs($admin, 'api')
            ->postJson("/api/admin/schools/{$school->id}/students/import", [
                'file' => $file1,
            ]);

        $res1->assertStatus(200)
            ->assertJsonPath('imported', 3)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('errors', []);

        // 2. Second upload via Admin endpoint skips all 3 already-registered students
        $file2 = UploadedFile::fake()->createWithContent('students.xlsx', $xlsxBinary);
        $res2 = $this->actingAs($admin, 'api')
            ->postJson("/api/admin/schools/{$school->id}/students/import", [
                'file' => $file2,
            ]);

        $res2->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('skipped', 3)
            ->assertJsonPath('errors', []);
        $this->assertCount(3, $res2->json('skipped_details'));

        // 3. School Admin upload also cleanly skips all 3 without HTTP error
        $file3 = UploadedFile::fake()->createWithContent('students.xlsx', $xlsxBinary);
        $res3 = $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/students/import', [
                'file' => $file3,
            ]);

        $res3->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('skipped', 3)
            ->assertJsonPath('errors', []);
        $this->assertCount(3, $res3->json('skipped_details'));
    }
}
