<?php

namespace Tests\Feature;

use App\Exports\LearningPackagesTemplateExport;
use App\Models\Course;
use App\Models\Exam;
use App\Models\LearningPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LearningPackageImportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    }

    public function test_admin_can_download_learning_package_templates_in_xlsx_and_csv(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $xlsxResponse = $this->actingAs($admin, 'api')
            ->get('/api/admin/learning-packages/template');

        $xlsxResponse->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-paket-belajar.xlsx',
            (string) $xlsxResponse->headers->get('content-disposition')
        );

        $csvResponse = $this->actingAs($admin, 'api')
            ->get('/api/admin/learning-packages/template?format=csv');

        $csvResponse->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-paket-belajar.csv',
            (string) $csvResponse->headers->get('content-disposition')
        );
    }

    public function test_admin_can_export_learning_packages_in_xlsx_and_csv(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $course = Course::create([
            'title' => 'Penalaran Umum',
            'slug' => 'penalaran-umum',
            'is_active' => true,
        ]);

        $exam = Exam::create([
            'title' => 'Tryout UTBK #1',
            'duration_minutes' => 90,
            'is_active' => true,
        ]);

        $package = LearningPackage::create([
            'name' => 'Paket Super Export',
            'slug' => 'paket-super-export',
            'description' => 'Deskripsi paket export',
            'price' => 500000,
            'discount_price' => 399000,
            'features' => ['Fitur A', 'Fitur B'],
            'is_published' => true,
            'cbt_quota' => 10,
        ]);
        $package->courses()->attach($course->id);
        $package->exams()->attach($exam->id);

        $xlsxRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/learning-packages/export?format=xlsx');

        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString(
            '.xlsx',
            (string) $xlsxRes->headers->get('content-disposition')
        );

        $csvRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/learning-packages/export?format=csv');

        $csvRes->assertStatus(200);
        $this->assertStringContainsString(
            '.csv',
            (string) $csvRes->headers->get('content-disposition')
        );
    }

    public function test_admin_can_import_learning_packages_from_excel_and_skip_duplicates(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $xlsxBinary = Excel::raw(new LearningPackagesTemplateExport, ExcelFormat::XLSX);

        // 1. First import creates the 2 template packages
        $file1 = UploadedFile::fake()->createWithContent('packages.xlsx', $xlsxBinary);
        $res1 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/learning-packages/import', ['file' => $file1]);

        $res1->assertStatus(200)
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('errors', []);

        $pkg1 = LearningPackage::where('slug', 'paket-intensif-snbt-2027')->firstOrFail();
        $this->assertSame('Paket Intensif SNBT 2027', $pkg1->name);
        $this->assertTrue($pkg1->is_published);
        $this->assertSame(20, $pkg1->cbt_quota);
        $this->assertCount(3, $pkg1->features ?? []);

        $pkg2 = LearningPackage::where('slug', 'paket-mandiri-reguler')->firstOrFail();
        $this->assertFalse($pkg2->is_published);
        $this->assertNull($pkg2->discount_price);

        // 2. Re-uploading the same Excel skips already-registered packages
        $file2 = UploadedFile::fake()->createWithContent('packages.xlsx', $xlsxBinary);
        $res2 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/learning-packages/import', ['file' => $file2]);

        $res2->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('skipped', 2)
            ->assertJsonPath('errors', []);
        $this->assertCount(2, $res2->json('skipped_details'));
    }

    public function test_admin_can_import_learning_packages_from_csv_with_relations_and_validation(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $course = Course::create([
            'title' => 'Literasi Bahasa',
            'slug' => 'literasi-bahasa',
            'is_active' => true,
        ]);

        $exam = Exam::create([
            'title' => 'Simulasi SNBT 2027',
            'duration_minutes' => 90,
            'is_active' => true,
        ]);

        LearningPackage::create([
            'name' => 'Paket Existing CSV',
            'slug' => 'paket-existing-csv',
            'price' => 100000,
            'is_published' => true,
        ]);

        $csv = implode("\n", [
            'nama_paket,slug,deskripsi,harga,harga_diskon,kuota_cbt,fitur,status,kursus,ujian_cbt',
            'Paket Garansi CSV,paket-garansi-csv,Deskripsi garansi,750000,600000,bebas,Mentoring 1-on-1 | Bank Soal,publish,literasi-bahasa,Simulasi SNBT 2027',
            'Paket Existing CSV,paket-existing-csv,Duplikat,100000,,,Fitur X,publish,,',
            ',tanpa-nama,Error row,150000,,,Fitur Y,draft,,',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('packages.csv', $csv);
        $res = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/learning-packages/import', ['file' => $csvFile]);

        $res->assertStatus(207)
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('skipped', 1);
        $this->assertCount(1, $res->json('errors'));

        $created = LearningPackage::with(['courses', 'exams'])
            ->where('slug', 'paket-garansi-csv')
            ->firstOrFail();

        $this->assertEquals(750000.0, (float) $created->price);
        $this->assertEquals(600000.0, (float) $created->discount_price);
        $this->assertNull($created->cbt_quota);
        $this->assertTrue($created->is_published);
        $this->assertSame(['Mentoring 1-on-1', 'Bank Soal'], $created->features);
        $this->assertTrue($created->courses->contains('id', $course->id));
        $this->assertTrue($created->exams->contains('id', $exam->id));

        // Invalid extension returns 422
        $badFile = UploadedFile::fake()->create('packages.pdf', 10, 'application/pdf');
        $this->actingAs($admin, 'api')
            ->postJson('/api/admin/learning-packages/import', ['file' => $badFile])
            ->assertStatus(422);
    }
}
