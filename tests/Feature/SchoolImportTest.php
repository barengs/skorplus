<?php

namespace Tests\Feature;

use App\Exports\SchoolsTemplateExport;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'web']);
    }

    public function test_admin_can_download_schools_excel_template(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin, 'api')
            ->get('/api/admin/schools/template');

        $response->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-data-sekolah.xlsx',
            (string) $response->headers->get('content-disposition')
        );
    }

    public function test_admin_can_import_schools_from_excel_and_skip_existing_schools(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $xlsxBinary = Excel::raw(new SchoolsTemplateExport, ExcelFormat::XLSX);

        // 1. First import creates both template schools and the optional admin user for row 1
        $file1 = UploadedFile::fake()->createWithContent('schools.xlsx', $xlsxBinary);
        $res1 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/schools/import', ['file' => $file1]);

        $res1->assertStatus(200)
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('errors', []);

        $this->assertDatabaseHas('schools', [
            'name' => 'SMAN 10 Harapan Bangsa',
            'npsn' => '20532299',
        ]);
        $this->assertDatabaseHas('schools', [
            'name' => 'SMAS Cendekia Nusantara',
            'npsn' => '20533688',
        ]);

        $schoolAdmin = User::where('email', 'admin@sman10hb.sch.id')->first();
        $this->assertNotNull($schoolAdmin);
        $this->assertTrue($schoolAdmin->hasRole('admin_sekolah', 'api'));

        // 2. Re-uploading the same Excel cleanly skips already registered schools
        $file2 = UploadedFile::fake()->createWithContent('schools.xlsx', $xlsxBinary);
        $res2 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/schools/import', ['file' => $file2]);

        $res2->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('skipped', 2)
            ->assertJsonPath('errors', []);
        $this->assertCount(2, $res2->json('skipped_details'));
    }

    public function test_admin_can_import_schools_from_csv_with_duplicate_and_placeholder_npsn(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        School::create([
            'name' => 'SMAN Existing CSV',
            'npsn' => null,
        ]);

        $csv = implode("\n", [
            'nama_sekolah,npsn,email,no_telepon,alamat,status',
            'SMAN Baru CSV Satu,30101010,info@smanbarucsv1.sch.id,021-888111,Jl. Asia Afrika No. 1,aktif',
            'SMAN Baru CSV Dua,-,info@smanbarucsv2.sch.id,021-888222,Jl. Merdeka No. 2,nonaktif',
            'sman existing csv,,info@duplikat.sch.id,021-888333,Jl. Sama,aktif',
            'SMAN Duplikat NPSN,30101010,info@dup.sch.id,021-888444,Jl. Sama NPSN,aktif',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('schools.csv', $csv);

        $response = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/schools/import', ['file' => $csvFile]);

        $response->assertStatus(200)
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('skipped', 2)
            ->assertJsonPath('errors', []);

        $this->assertDatabaseHas('schools', [
            'name' => 'SMAN Baru CSV Satu',
            'npsn' => '30101010',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('schools', [
            'name' => 'SMAN Baru CSV Dua',
            'npsn' => null,
            'is_active' => false,
        ]);
    }

    public function test_import_reports_row_errors_with_207_and_rejects_invalid_file_types(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // 1. Invalid extension rejected with 422
        $badFile = UploadedFile::fake()->create('schools.pdf', 10, 'application/pdf');
        $this->actingAs($admin, 'api')
            ->postJson('/api/admin/schools/import', ['file' => $badFile])
            ->assertStatus(422);

        // 2. Partial valid + invalid row returns 207
        $csv = implode("\n", [
            'nama_sekolah,npsn,email',
            ',40101010,tanpanama@test.sch.id',
            'SMAN Valid Sebagian,40101011,valid@test.sch.id',
            'SMAN Email Buruk,40101012,bukan-email',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('partial.csv', $csv);

        $res = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/schools/import', ['file' => $csvFile]);

        $res->assertStatus(207)
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('skipped', 0);
        $this->assertCount(2, $res->json('errors'));
        $this->assertDatabaseHas('schools', ['npsn' => '40101011']);
        $this->assertDatabaseMissing('schools', ['npsn' => '40101012']);
    }
}
