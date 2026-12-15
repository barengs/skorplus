<?php

namespace Tests\Feature;

use App\Exports\SchoolsExport;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'siswa', 'admin_sekolah'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'api']);
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_admin_can_export_schools_in_xlsx_and_csv_and_filter_results(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $school1 = School::create([
            'name' => 'SMAN 5 Surabaya',
            'npsn' => '20532252',
            'email' => 'info@sman5sby.sch.id',
            'is_active' => true,
        ]);
        School::create([
            'name' => 'SMAN 1 Malang',
            'npsn' => '20533660',
            'email' => 'info@sman1mlg.sch.id',
            'is_active' => false,
        ]);

        $xlsxRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/schools/export?format=xlsx');

        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString(
            '.xlsx',
            (string) $xlsxRes->headers->get('content-disposition')
        );

        $csvRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/schools/export?format=csv');

        $csvRes->assertStatus(200);
        $this->assertStringContainsString(
            '.csv',
            (string) $csvRes->headers->get('content-disposition')
        );

        // Search filter scopes the exported collection cleanly
        $filteredExport = new SchoolsExport(search: 'Surabaya');
        $rows = $filteredExport->collection();
        $this->assertCount(1, $rows);
        $this->assertSame($school1->id, $rows->first()->id);
    }

    public function test_exported_schools_excel_round_trips_cleanly_through_import(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $school = School::create([
            'name' => 'SMAN Round Trip',
            'npsn' => '99887766',
            'email' => 'roundtrip@test.sch.id',
            'is_active' => true,
        ]);

        $binary = Excel::raw(new SchoolsExport, ExcelFormat::XLSX);

        // Delete school, then restore it from exported file
        $school->delete();
        $this->assertDatabaseMissing('schools', ['npsn' => '99887766']);

        $file = UploadedFile::fake()->createWithContent('schools-backup.xlsx', $binary);
        $res = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/schools/import', ['file' => $file]);

        $res->assertStatus(200)
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('errors', []);

        $this->assertDatabaseHas('schools', [
            'name' => 'SMAN Round Trip',
            'npsn' => '99887766',
            'email' => 'roundtrip@test.sch.id',
        ]);
    }
}
