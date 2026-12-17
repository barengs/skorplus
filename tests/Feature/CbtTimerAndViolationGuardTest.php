<?php

namespace Tests\Feature;

use App\Models\CbtSession;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CbtTimerAndViolationGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
    }

    private function createExam(int $durationMinutes = 60): Exam
    {
        $exam = Exam::create([
            'title' => 'Try Out UTBK Guard Test',
            'slug' => 'try-out-guard-'.uniqid(),
            'duration_minutes' => $durationMinutes,
            'is_active' => true,
        ]);

        $q = Question::create([
            'question_text' => '2 + 2 = ?',
            'subtest' => 'Pengetahuan Kuantitatif',
            'duration_seconds' => 60,
            'points' => 10,
            'is_active' => true,
        ]);
        $q->options()->createMany([
            ['option_key' => 'A', 'option_text' => '4', 'is_correct' => true],
            ['option_key' => 'B', 'option_text' => '5', 'is_correct' => false],
        ]);
        $exam->questions()->attach($q->id);

        return $exam;
    }

    public function test_rapid_burst_violations_within_cooldown_count_as_single_strike_and_do_not_force_submit(): void
    {
        $this->freezeTime();

        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $exam = $this->createExam(60);
        $sessionId = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id])
            ->assertStatus(201)
            ->json('session.id');

        // Simulasikan 3 event browser (fullscreen_exit, window_blur, tab_switch) ditembakkan bersamaan dari 1 kejadian
        $first = $this->postJson("/api/cbt/sessions/{$sessionId}/record-violation", [
            'type' => 'fullscreen_exit',
            'description' => 'Keluar dari fullscreen',
        ]);
        $first->assertOk()
            ->assertJsonPath('violation_count', 1)
            ->assertJsonPath('force_submitted', false);

        $second = $this->postJson("/api/cbt/sessions/{$sessionId}/record-violation", [
            'type' => 'window_blur',
            'description' => 'Window blur bersamaan',
        ]);
        $second->assertOk()
            ->assertJsonPath('debounced', true)
            ->assertJsonPath('violation_count', 1)
            ->assertJsonPath('force_submitted', false);

        $third = $this->postJson("/api/cbt/sessions/{$sessionId}/record-violation", [
            'type' => 'tab_switch',
            'description' => 'Tab switch bersamaan',
        ]);
        $third->assertOk()
            ->assertJsonPath('debounced', true)
            ->assertJsonPath('violation_count', 1)
            ->assertJsonPath('force_submitted', false);

        $this->assertDatabaseHas('cbt_sessions', [
            'id' => $sessionId,
            'status' => 'ongoing',
            'violation_count' => 1,
            'is_violation_submitted' => false,
        ]);

        // Setelah jeda 6 detik, pelanggaran baru dihitung sebagai strike ke-2
        $this->travel(6)->seconds();
        $this->postJson("/api/cbt/sessions/{$sessionId}/record-violation", [
            'type' => 'tab_switch',
            'description' => 'Pindah tab terpisah',
        ])->assertOk()
            ->assertJsonPath('violation_count', 2)
            ->assertJsonPath('force_submitted', false);

        // Setelah jeda 6 detik lagi, pelanggaran ke-3 baru memicu auto-submit
        $this->travel(6)->seconds();
        $this->postJson("/api/cbt/sessions/{$sessionId}/record-violation", [
            'type' => 'window_blur',
            'description' => 'Keluar ke-3',
        ])->assertOk()
            ->assertJsonPath('violation_count', 3)
            ->assertJsonPath('force_submitted', true);

        $this->assertDatabaseHas('cbt_sessions', [
            'id' => $sessionId,
            'status' => 'submitted',
            'violation_count' => 3,
            'is_violation_submitted' => true,
        ]);
    }

    public function test_start_session_enforces_exam_duration_and_returns_server_remaining_seconds(): void
    {
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $exam = $this->createExam(60);

        $res = $this->postJson('/api/cbt/sessions', [
            'exam_id' => $exam->id,
            'duration_seconds' => 42000, // 700 menit dimanipulasi dari client
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('session.duration_seconds', 3600)
            ->assertJsonPath('remaining_seconds', 3600);
        $this->assertNotEmpty($res->json('server_time'));
    }

    public function test_delayed_submit_clamps_submitted_at_and_monitoring_and_detail_return_positive_capped_elapsed_seconds(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $adminToken = auth('api')->login($admin);

        $student = User::factory()->create();
        $student->assignRole('siswa');
        $studentToken = auth('api')->login($student);

        $exam = $this->createExam(60);
        $startedAt = now()->subMinutes(700);

        $session = CbtSession::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'exam_type' => 'REAL',
            'exam_title' => $exam->title,
            'duration_seconds' => 3600,
            'started_at' => $startedAt,
            'status' => 'ongoing',
            'question_order' => [
                [
                    'number' => 1,
                    'id' => 1,
                    'question_type' => 'single_choice',
                    'subtest' => 'PK',
                    'question_text' => '2 + 2 = ?',
                    'options' => ['A' => '4', 'B' => '5'],
                    'correct_option' => 'A',
                    'points' => 10,
                ],
            ],
        ]);
        $session->answers()->create([
            'question_number' => 1,
            'selected_option' => 'A',
        ]);

        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->postJson("/api/cbt/sessions/{$session->id}/submit", [
                'answers' => ['1' => ['selected_option' => 'A', 'is_flagged' => false]],
            ])
            ->assertOk();

        $session->refresh();
        $this->assertSame('submitted', $session->status);
        $this->assertNotNull($session->submitted_at);
        // submitted_at dikunci paling lama started_at + duration + 60s grace (tidak tercatat 700 menit)
        $this->assertTrue($session->submitted_at->lte($startedAt->copy()->addSeconds(3660)));
        $this->assertLessThanOrEqual(3600, $session->getActualDurationSeconds());
        $this->assertGreaterThanOrEqual(0, $session->getActualDurationSeconds());

        $monitoring = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/admin/cbt/monitoring-sessions')
            ->assertOk();

        $monSession = collect($monitoring->json('sessions'))->firstWhere('id', $session->id);
        $this->assertNotNull($monSession);
        $this->assertStringContainsString('T', $monSession['started_at']);
        $this->assertStringContainsString('T', $monSession['submitted_at']);
        $this->assertGreaterThanOrEqual(0, $monSession['elapsed_seconds']);
        $this->assertLessThanOrEqual(3600, $monSession['elapsed_seconds']);

        $activeSessions = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson("/api/admin/cbt/exams/{$exam->id}/active-sessions")
            ->assertOk();

        $activeItem = collect($activeSessions->json('sessions'))->firstWhere('id', $session->id);
        $this->assertNotNull($activeItem);
        $this->assertGreaterThanOrEqual(0, $activeItem['elapsed_seconds']);
        $this->assertLessThanOrEqual(3600, $activeItem['elapsed_seconds']);

        $detail = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson("/api/admin/cbt/sessions/{$session->id}/detail")
            ->assertOk();

        $this->assertGreaterThanOrEqual(0, $detail->json('session.elapsed_seconds'));
        $this->assertLessThanOrEqual(3600, $detail->json('session.elapsed_seconds'));
    }
}
