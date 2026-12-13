<?php

namespace Tests\Feature;

use App\Models\CbtSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\LearningPackage;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Question;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'tutor', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'api']);
    }

    public function test_admin_dashboard_returns_course_and_cbt_stats(): void
    {
        $admin = User::factory()->create(['name' => 'Admin Test', 'email' => 'admin.test@skorpluss.com']);
        $admin->assignRole('admin');

        $student = User::factory()->create(['name' => 'Siswa Test', 'email' => 'siswa.test@skorpluss.com']);
        $student->assignRole('siswa');

        // Setup Course and Lessons
        $course = Course::create([
            'title' => 'Mastering AI & Data Science',
            'slug' => 'mastering-ai-data-science',
            'category' => 'AI & Otomasi',
            'is_active' => true,
        ]);
        $module = Module::create([
            'course_id' => $course->id,
            'title' => 'Pengenalan AI',
            'sort_order' => 1,
        ]);
        Lesson::create([
            'module_id' => $module->id,
            'title' => 'Dasar Algoritma Machine Learning',
            'content_type' => 'text',
            'sort_order' => 1,
        ]);
        CourseEnrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'progress_percentage' => 100,
            'completed_lessons' => 1,
            'total_lessons' => 1,
        ]);

        // Setup CBT Exam & Sessions
        $exam = Exam::create([
            'title' => 'Tryout Akbar SNBT 2026',
            'duration_minutes' => 60,
            'is_active' => true,
        ]);
        $question = Question::create([
            'question_text' => 'Berapakah 2 + 2?',
            'points' => 1,
            'subtest' => 'Penalaran Matematika',
        ]);
        $exam->questions()->attach($question->id);

        CbtSession::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'exam_title' => $exam->title,
            'exam_type' => 'REAL',
            'score' => 85,
            'status' => 'submitted',
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(30),
        ]);

        CbtSession::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'exam_title' => $exam->title,
            'exam_type' => 'REAL',
            'score' => null,
            'status' => 'ongoing',
            'started_at' => now()->subMinutes(10),
        ]);

        $token = auth('api')->login($admin);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'admin')
            ->assertJsonPath('admin_stats.total_courses', 1)
            ->assertJsonPath('admin_stats.total_exams', 1)
            ->assertJsonPath('admin_stats.total_cbt_sessions', 2)
            ->assertJsonPath('admin_stats.total_visitors', 0)
            ->assertJsonPath('course_stats.total_courses', 1)
            ->assertJsonPath('course_stats.total_enrollments', 1)
            ->assertJsonPath('course_stats.completed_enrollments', 1)
            ->assertJsonPath('course_stats.total_lessons', 1)
            ->assertJsonPath('cbt_stats.total_exams', 1)
            ->assertJsonPath('cbt_stats.total_sessions', 2)
            ->assertJsonPath('cbt_stats.completed_sessions', 1)
            ->assertJsonPath('cbt_stats.ongoing_sessions', 1)
            ->assertJsonPath('cbt_stats.highest_score', 85)
            ->assertJsonPath('cbt_stats.pass_rate', 100);
    }

    public function test_landing_and_course_guest_visits_are_tracked_and_registered_users_are_excluded(): void
    {
        $package = LearningPackage::create([
            'name' => 'Paket UTBK Visitor Test',
            'slug' => 'paket-utbk-visitor-test',
            'price' => 350000,
            'is_published' => true,
        ]);

        $course = Course::create([
            'title' => 'Penalaran Kuantitatif Landing',
            'slug' => 'penalaran-kuantitatif-landing',
            'category' => 'TPS',
            'is_active' => true,
        ]);

        // Unregistered guest visitor #1 views landing page, program detail, course catalog, and course detail
        $this->withHeader('User-Agent', 'Mozilla/5.0 VisitorOne')
            ->getJson('/api/landing')
            ->assertStatus(200)
            ->assertJsonMissingPath('visitor_stats');

        $this->withHeader('User-Agent', 'Mozilla/5.0 VisitorOne')
            ->getJson("/api/programs/{$package->slug}")
            ->assertStatus(200);

        $this->withHeader('User-Agent', 'Mozilla/5.0 VisitorOne')
            ->getJson('/api/elearning/catalog')
            ->assertStatus(200);

        $this->withHeader('User-Agent', 'Mozilla/5.0 VisitorOne')
            ->getJson("/api/elearning/courses/{$course->slug}")
            ->assertStatus(200);

        // Unregistered guest visitor #2 views the same course detail
        $this->withHeader('User-Agent', 'Mozilla/5.0 VisitorTwo')
            ->getJson("/api/elearning/courses/{$course->slug}")
            ->assertStatus(200);

        // Registered student accessing landing & courses must NOT be counted as guest visitor
        $student = User::factory()->create(['name' => 'Registered Siswa']);
        $student->assignRole('siswa');

        $this->actingAs($student, 'api')
            ->getJson('/api/landing')
            ->assertStatus(200);
        $this->actingAs($student, 'api')
            ->getJson("/api/programs/{$package->slug}")
            ->assertStatus(200);
        $this->actingAs($student, 'api')
            ->getJson('/api/elearning/catalog')
            ->assertStatus(200);
        $this->actingAs($student, 'api')
            ->getJson("/api/elearning/courses/{$course->slug}")
            ->assertStatus(200);

        // Admin dashboard shows only the 5 unregistered guest visits (3 page views, 2 course views, 2 unique visitors)
        $admin = User::factory()->create(['name' => 'Admin Visitor', 'email' => 'admin.visitor@skorpluss.com']);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin, 'api')
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'admin')
            ->assertJsonPath('admin_stats.total_visitors', 5)
            ->assertJsonPath('visitor_stats.total_visits', 5)
            ->assertJsonPath('visitor_stats.unique_visitors', 2)
            ->assertJsonPath('visitor_stats.page_views', 3)
            ->assertJsonPath('visitor_stats.course_views', 2)
            ->assertJsonPath('visitor_stats.today_visits', 5)
            ->assertJsonPath('visitor_stats.top_viewed_courses.0.course_id', $course->id)
            ->assertJsonPath('visitor_stats.top_viewed_courses.0.title', 'Penalaran Kuantitatif Landing')
            ->assertJsonPath('visitor_stats.top_viewed_courses.0.views_count', 2)
            ->assertJsonPath('visitor_stats.top_viewed_courses.0.unique_visitors', 2);
    }

    public function test_visitor_stats_are_only_exposed_on_admin_dashboard(): void
    {
        $this->getJson('/api/landing')->assertStatus(200);

        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'student')
            ->assertJsonMissingPath('visitor_stats');

        $tutor = User::factory()->create();
        $tutor->assignRole('tutor');
        $this->actingAs($tutor, 'api')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'tutor')
            ->assertJsonMissingPath('visitor_stats');

        $school = School::create(['name' => 'SMAN Visitor Check', 'npsn' => '88881111']);
        $schoolAdmin = User::factory()->create(['school_id' => $school->id]);
        $schoolAdmin->assignRole('admin_sekolah');
        $this->actingAs($schoolAdmin, 'api')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'admin_sekolah')
            ->assertJsonMissingPath('visitor_stats');

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'api')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'admin')
            ->assertJsonPath('visitor_stats.total_visits', 1);
    }

    public function test_visitor_agent_detector_classifies_humans_ai_agents_and_bots(): void
    {
        $course = Course::create([
            'title' => 'Literasi Bahasa Agent Test',
            'slug' => 'literasi-bahasa-agent-test',
            'category' => 'Literasi',
            'is_active' => true,
        ]);

        // 1. Human Desktop Chrome (Windows)
        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36'
        )->getJson('/api/landing')->assertStatus(200);

        // 2. Human Mobile Safari (iOS)
        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1'
        )->getJson("/api/elearning/courses/{$course->slug}")->assertStatus(200);

        // 3. AI Agent (GPTBot)
        $this->withHeader('User-Agent', 'Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2; +https://openai.com/gptbot)')
            ->getJson("/api/elearning/courses/{$course->slug}")
            ->assertStatus(200);

        // 4. AI Agent (ClaudeBot)
        $this->withHeader('User-Agent', 'Mozilla/5.0 AppleWebKit/537.36 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)')
            ->getJson('/api/landing')
            ->assertStatus(200);

        // 5. Search Crawler Bot (Googlebot)
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
            ->getJson('/api/landing')
            ->assertStatus(200);

        // 6. CLI Bot (curl)
        $this->withHeader('User-Agent', 'curl/8.7.1')
            ->getJson('/api/elearning/catalog')
            ->assertStatus(200);

        $this->assertDatabaseHas('visitor_logs', [
            'agent_type' => 'human',
            'agent_name' => 'Chrome',
            'device_type' => 'desktop',
            'os_name' => 'Windows',
        ]);

        $this->assertDatabaseHas('visitor_logs', [
            'agent_type' => 'human',
            'agent_name' => 'Safari',
            'device_type' => 'mobile',
            'os_name' => 'iOS',
        ]);

        $this->assertDatabaseHas('visitor_logs', [
            'agent_type' => 'ai_agent',
            'agent_name' => 'GPTBot',
            'device_type' => 'bot',
        ]);

        $this->assertDatabaseHas('visitor_logs', [
            'agent_type' => 'ai_agent',
            'agent_name' => 'ClaudeBot',
            'device_type' => 'bot',
        ]);

        $this->assertDatabaseHas('visitor_logs', [
            'agent_type' => 'bot',
            'agent_name' => 'Googlebot',
            'device_type' => 'bot',
        ]);

        $this->assertDatabaseHas('visitor_logs', [
            'agent_type' => 'bot',
            'agent_name' => 'cURL',
            'device_type' => 'bot',
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin, 'api')
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('visitor_stats.total_visits', 6)
            ->assertJsonPath('visitor_stats.human_visits', 2)
            ->assertJsonPath('visitor_stats.ai_agent_visits', 2)
            ->assertJsonPath('visitor_stats.bot_visits', 2)
            ->assertJsonPath('visitor_stats.automated_visits', 4)
            ->assertJsonPath('visitor_stats.device_breakdown.desktop', 1)
            ->assertJsonPath('visitor_stats.device_breakdown.mobile', 1)
            ->assertJsonPath('visitor_stats.device_breakdown.bot', 4)
            ->assertJsonPath('visitor_stats.recent_visits.0.agent_type', 'bot')
            ->assertJsonPath('visitor_stats.recent_visits.0.agent_name', 'cURL');
    }
}
