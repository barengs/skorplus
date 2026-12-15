<?php

namespace Tests\Feature;

use App\Exports\ElearningCoursesExport;
use App\Exports\ElearningCoursesTemplateExport;
use App\Models\Course;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ElearningImportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    }

    public function test_admin_can_download_elearning_templates_in_xlsx_and_csv(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $xlsxRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/elearning/courses/template');

        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-elearning.xlsx',
            (string) $xlsxRes->headers->get('content-disposition')
        );

        $csvRes = $this->actingAs($admin, 'api')
            ->get('/api/admin/elearning/courses/template?format=csv');

        $csvRes->assertStatus(200);
        $this->assertStringContainsString(
            'template-import-elearning.csv',
            (string) $csvRes->headers->get('content-disposition')
        );
    }

    public function test_admin_can_export_elearning_courses_with_modules_and_lessons(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $course = Course::create([
            'title' => 'Penalaran Matematika',
            'slug' => 'penalaran-matematika',
            'category' => 'Matematika',
            'description' => '<p>Materi MTK</p>',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $module = $course->modules()->create(['title' => 'Modul 1', 'sort_order' => 1]);
        $module->lessons()->create([
            'title' => 'Pelajaran 1',
            'type' => 'video',
            'video_url' => 'https://youtu.be/test',
            'duration_seconds' => 300,
            'sort_order' => 1,
        ]);

        $export = new ElearningCoursesExport;
        $rows = $export->collection();
        $this->assertCount(1, $rows);
        $this->assertSame('Modul 1', $rows->first()['modul']);
        $this->assertSame('Pelajaran 1', $rows->first()['judul_materi']);

        $this->actingAs($admin, 'api')
            ->get('/api/admin/elearning/courses/export?format=xlsx')
            ->assertStatus(200);

        $this->actingAs($admin, 'api')
            ->get('/api/admin/elearning/courses/export?format=csv')
            ->assertStatus(200);
    }

    public function test_admin_can_import_elearning_template_with_nested_modules_and_lessons_and_restore(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $program = Program::create([
            'name' => 'Program Intensif',
            'slug' => 'program-intensif',
            'price' => 'Rp 350.000',
            'is_active' => true,
        ]);

        $templateBinary = Excel::raw(new ElearningCoursesTemplateExport, ExcelFormat::XLSX);

        // 1. Initial import creates 2 courses and 2 lessons inside Modul 1 of the first course
        $file1 = UploadedFile::fake()->createWithContent('elearning.xlsx', $templateBinary);
        $res1 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/elearning/courses/import', [
                'file' => $file1,
                'mode' => 'skip',
            ]);

        $res1->assertStatus(200)
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('imported_lessons', 2)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('errors', []);

        $course1 = Course::with('modules.lessons')
            ->where('slug', 'penalaran-kuantitatif-snbt-2027')
            ->firstOrFail();

        $this->assertSame($program->id, $course1->program_id);
        $this->assertTrue($course1->is_active);
        $this->assertTrue($course1->is_popular);
        $this->assertCount(1, $course1->modules);
        $this->assertCount(2, $course1->modules->first()->lessons);

        $course2 = Course::where('slug', 'literasi-bahasa-inggris-dasar')->firstOrFail();
        $this->assertFalse($course2->is_active);

        // 2. Skip mode skips both already-registered courses
        $file2 = UploadedFile::fake()->createWithContent('elearning.xlsx', $templateBinary);
        $res2 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/elearning/courses/import', [
                'file' => $file2,
                'mode' => 'skip',
            ]);

        $res2->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('skipped', 2);

        // 3. Restore mode updates existing courses without duplicating them
        $course1->update(['is_active' => false]);
        $file3 = UploadedFile::fake()->createWithContent('elearning.xlsx', $templateBinary);
        $res3 = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/elearning/courses/import', [
                'file' => $file3,
                'mode' => 'restore',
            ]);

        $res3->assertStatus(200)
            ->assertJsonPath('imported', 0)
            ->assertJsonPath('updated', 2)
            ->assertJsonPath('skipped', 0);

        $this->assertTrue($course1->fresh()->is_active);
    }

    public function test_csv_import_validates_errors_with_207_and_rejects_bad_extensions(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $badFile = UploadedFile::fake()->create('courses.pdf', 10, 'application/pdf');
        $this->actingAs($admin, 'api')
            ->postJson('/api/admin/elearning/courses/import', ['file' => $badFile])
            ->assertStatus(422);

        $csv = implode("\n", [
            'judul_kursus,kategori,status_kursus,modul,judul_materi,tipe_materi',
            'Kursus CSV Valid,TPS UTBK-SNBT,publish,Modul Awal,Materi Satu,video',
            'Kursus Tanpa Modul,TPS UTBK-SNBT,publish,,Materi Tanpa Modul,reading',
            ',Matematika,publish,,,',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('courses.csv', $csv);
        $res = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/elearning/courses/import', [
                'file' => $csvFile,
                'mode' => 'skip',
            ]);

        $res->assertStatus(207)
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('imported_lessons', 1);
        $this->assertCount(2, $res->json('errors'));
        $this->assertDatabaseHas('courses', ['title' => 'Kursus CSV Valid']);
        $this->assertDatabaseMissing('courses', ['title' => 'Kursus Tanpa Modul']);
    }
}
