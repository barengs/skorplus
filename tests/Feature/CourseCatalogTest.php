<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningPackage;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_endpoint_returns_popular_courses_all_courses_and_categories(): void
    {
        $program = Program::create([
            'name' => 'Intensif',
            'slug' => 'intensif',
            'price' => 'Rp 750.000',
            'is_active' => true,
        ]);

        Course::create([
            'title' => 'Python Pemula',
            'slug' => 'python-pemula',
            'category' => 'Python',
            'program_id' => $program->id,
            'program_name' => 'Program Intensif',
            'instructor_name' => 'Programmer Zaman Now',
            'rating' => 4.8,
            'total_reviews' => 100,
            'is_popular' => true,
            'is_bestseller' => true,
            'is_active' => true,
        ]);

        Course::create([
            'title' => 'SEO Marketing',
            'slug' => 'seo-marketing',
            'category' => 'Pemasaran Digital',
            'program_id' => $program->id,
            'program_name' => 'Program Intensif',
            'instructor_name' => 'Growth Academy',
            'rating' => 4.6,
            'total_reviews' => 50,
            'is_popular' => false,
            'is_bestseller' => false,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/elearning/catalog');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'popular_courses',
                'courses',
                'categories',
            ]);

        $data = $response->json();
        $this->assertCount(1, $data['popular_courses']);
        $this->assertEquals('Python Pemula', $data['popular_courses'][0]['title']);
        $this->assertCount(2, $data['courses']);
        $this->assertContains('Python', $data['categories']);
        $this->assertContains('Pemasaran Digital', $data['categories']);
    }

    public function test_courses_endpoint_can_filter_by_category_and_search(): void
    {
        $program = Program::create([
            'name' => 'Mandiri',
            'slug' => 'mandiri',
            'price' => 'Rp 350.000',
            'is_active' => true,
        ]);

        Course::create([
            'title' => 'Dasar Pemrograman Python',
            'slug' => 'dasar-pemrograman-python',
            'category' => 'Python',
            'program_id' => $program->id,
            'program_name' => 'Program Mandiri',
            'is_active' => true,
        ]);

        Course::create([
            'title' => 'Manajemen Proyek Agile',
            'slug' => 'manajemen-proyek-agile',
            'category' => 'Perencanaan Proyek',
            'program_id' => $program->id,
            'program_name' => 'Program Mandiri',
            'is_active' => true,
        ]);

        // Filter by category
        $resCategory = $this->getJson('/api/elearning/courses?category=Python');
        $resCategory->assertStatus(200);
        $this->assertCount(1, $resCategory->json());
        $this->assertEquals('Dasar Pemrograman Python', $resCategory->json()[0]['title']);

        // Search by query
        $resSearch = $this->getJson('/api/elearning/courses?search=Agile');
        $resSearch->assertStatus(200);
        $this->assertCount(1, $resSearch->json());
        $this->assertEquals('Manajemen Proyek Agile', $resSearch->json()[0]['title']);
    }

    public function test_program_detail_endpoint_returns_program_courses_and_learning_path(): void
    {
        $program = Program::create([
            'name' => 'Intensif',
            'slug' => 'intensif',
            'price' => 'Rp 750.000',
            'is_active' => true,
        ]);

        Course::create([
            'title' => 'TPS Intensif',
            'slug' => 'tps-intensif',
            'category' => 'TPS',
            'program_id' => $program->id,
            'program_name' => 'Program Intensif',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/programs/intensif');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'program' => [
                    'id',
                    'name',
                    'slug',
                    'learning_path',
                ],
                'courses',
                'all_programs',
            ]);

        $data = $response->json();
        $this->assertEquals('Intensif', $data['program']['name']);
        $this->assertNotEmpty($data['program']['learning_path']);
        $this->assertCount(1, $data['courses']);
        $this->assertEquals('TPS Intensif', $data['courses'][0]['title']);
    }

    public function test_program_detail_endpoint_returns_learning_package_details_matching_admin(): void
    {
        $course = Course::create([
            'title' => 'Penalaran Umum Fondasi',
            'slug' => 'penalaran-umum-fondasi',
            'category' => 'TPS',
            'is_active' => true,
        ]);

        $module = Module::create([
            'course_id' => $course->id,
            'title' => 'Bab 1: Logika Dasar',
            'sort_order' => 1,
        ]);

        Lesson::create([
            'module_id' => $module->id,
            'title' => 'Pengantar Silogisme',
            'type' => 'video',
            'duration_seconds' => 600,
            'sort_order' => 1,
        ]);

        $package = LearningPackage::create([
            'name' => 'Paket SKORPLUSS FONDASI SMA 2027',
            'slug' => 'paket-skorpluss-fondasi-sma-2027',
            'description' => '<p>Bundling lengkap berisi Fase 1 dan Fase 2.</p>',
            'price' => 400000,
            'discount_price' => 550000,
            'thumbnail' => '/storage/packages/fondasi.png',
            'features' => ['Akses 6 Bulan', 'Modul PDF Lengkap'],
            'cbt_quota' => 5,
            'is_published' => true,
        ]);
        $package->courses()->attach($course->id, ['sort_order' => 1]);

        $response = $this->getJson('/api/programs/paket-skorpluss-fondasi-sma-2027');

        $response->assertStatus(200)
            ->assertJsonPath('program.name', 'Paket SKORPLUSS FONDASI SMA 2027')
            ->assertJsonPath('program.description', '<p>Bundling lengkap berisi Fase 1 dan Fase 2.</p>')
            ->assertJsonPath('program.thumbnail', '/storage/packages/fondasi.png')
            ->assertJsonPath('program.price', 'Rp 400.000')
            ->assertJsonPath('program.strike_price', 'Rp 550.000')
            ->assertJsonPath('program.savings_label', 'Hemat Rp 150.000')
            ->assertJsonPath('program.cbt_quota', 5)
            ->assertJsonPath('program.features', ['Akses 6 Bulan', 'Modul PDF Lengkap']);

        $learningPath = $response->json('program.learning_path');
        $this->assertCount(1, $learningPath);
        $this->assertEquals('Penalaran Umum Fondasi', $learningPath[0]['title']);
        $this->assertEquals(1, $learningPath[0]['total_modules']);
        $this->assertEquals(1, $learningPath[0]['total_lessons']);
    }

    public function test_catalog_syncs_learning_package_name_module_counts_and_excludes_heavy_program_appends(): void
    {
        $program = Program::create([
            'name' => 'Intensif',
            'slug' => 'intensif',
            'price' => 'Rp 750.000',
            'is_active' => true,
        ]);

        $course = Course::create([
            'title' => 'Penalaran Kognitif Terpadu',
            'slug' => 'penalaran-kognitif-terpadu',
            'category' => 'TPS UTBK-SNBT',
            'description' => '<p>Materi TPS lengkap sesuai paket admin.</p>',
            'program_id' => $program->id,
            'program_name' => 'Program Intensif',
            'instructor_name' => 'Dr. Ahmad Fadli',
            'is_active' => true,
        ]);

        $module = Module::create([
            'course_id' => $course->id,
            'title' => 'Bab 1: Penalaran Logis',
            'sort_order' => 1,
        ]);

        Lesson::create([
            'module_id' => $module->id,
            'title' => 'Silogisme Dasar',
            'type' => 'video',
            'duration_seconds' => 600,
            'sort_order' => 1,
        ]);

        Lesson::create([
            'module_id' => $module->id,
            'title' => 'Latihan Silogisme',
            'type' => 'quiz',
            'duration_seconds' => 900,
            'sort_order' => 2,
        ]);

        $package = LearningPackage::create([
            'name' => 'Paket SKORPLUSS FONDASI SMA 2027',
            'slug' => 'paket-skorpluss-fondasi-sma-2027',
            'price' => 400000,
            'is_published' => true,
        ]);
        $package->courses()->attach($course->id, ['sort_order' => 1]);

        $response = $this->getJson('/api/elearning/catalog');

        $response->assertStatus(200)
            ->assertJsonPath('courses.0.display_program', 'Paket SKORPLUSS FONDASI SMA 2027')
            ->assertJsonPath('courses.0.package_names.0', 'Paket SKORPLUSS FONDASI SMA 2027')
            ->assertJsonPath('courses.0.modules_count', 1)
            ->assertJsonPath('courses.0.lessons_count', 2)
            ->assertJsonMissingPath('courses.0.program.learning_path');
    }

    public function test_catalog_excludes_draft_courses_until_published_via_admin_update(): void
    {
        Course::create([
            'title' => 'Penalaran Umum (PU) SMA',
            'slug' => 'penalaran-umum-pu-sma',
            'category' => 'TPS UTBK-SNBT',
            'is_popular' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Course::create([
            'title' => 'Penalaran Matematika Mandiri',
            'slug' => 'penalaran-matematika-mandiri',
            'category' => 'Matematika',
            'is_popular' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $draftCourse = Course::create([
            'title' => 'A2 - Pengetahuan dan Penalaran Umum (PPU) SMA',
            'slug' => 'a2-ppu-sma',
            'category' => 'TPS UTBK-SNBT',
            'is_popular' => false,
            'is_active' => false,
            'sort_order' => 3,
        ]);

        // Public catalog initially returns only the 2 active courses
        $catalogBefore = $this->getJson('/api/elearning/catalog');
        $catalogBefore->assertStatus(200);
        $this->assertCount(2, $catalogBefore->json('courses'));

        // Admin index sees all 3 courses, including draft
        $admin = User::factory()->create();
        $this->actingAs($admin, 'api');

        $adminCourses = $this->getJson('/api/admin/elearning/courses');
        $adminCourses->assertStatus(200);
        $this->assertCount(3, $adminCourses->json());
        $draftFromAdmin = collect($adminCourses->json())->firstWhere('id', $draftCourse->id);
        $this->assertFalse($draftFromAdmin['is_active']);

        // Partial update publishes the draft course while keeping slug intact
        $updateResponse = $this->putJson("/api/admin/elearning/courses/{$draftCourse->id}", [
            'is_active' => true,
        ]);
        $updateResponse->assertStatus(200)
            ->assertJsonPath('is_active', true)
            ->assertJsonPath('slug', 'a2-ppu-sma');

        // Public catalog now returns all 3 courses including the published course
        $catalogAfter = $this->getJson('/api/elearning/catalog');
        $catalogAfter->assertStatus(200);
        $this->assertCount(3, $catalogAfter->json('courses'));
        $titlesAfter = collect($catalogAfter->json('courses'))->pluck('title')->all();
        $this->assertContains('A2 - Pengetahuan dan Penalaran Umum (PPU) SMA', $titlesAfter);
    }
}
