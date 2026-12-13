<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CbtAnswer;
use App\Models\CbtSession;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CbtResilienceAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);
    }

    private function createExamWithTwoQuestions(): Exam
    {
        $exam = Exam::create([
            'title' => 'Simulasi UTBK Resilience',
            'slug' => 'simulasi-utbk-resilience-'.uniqid(),
            'duration_minutes' => 90,
            'is_active' => true,
        ]);

        $q1 = Question::create([
            'question_text' => 'Ibu kota Kalimantan Timur?',
            'subtest' => 'Pengetahuan Umum',
            'duration_seconds' => 60,
            'is_active' => true,
        ]);
        $q1->options()->createMany([
            ['option_key' => 'A', 'option_text' => 'Samarinda', 'is_correct' => true],
            ['option_key' => 'B', 'option_text' => 'Balikpapan', 'is_correct' => false],
        ]);
        $exam->questions()->attach($q1->id);

        $q2 = Question::create([
            'question_text' => 'Hasil 5 x 5?',
            'subtest' => 'Pengetahuan Kuantitatif',
            'duration_seconds' => 60,
            'is_active' => true,
        ]);
        $q2->options()->createMany([
            ['option_key' => 'A', 'option_text' => '25', 'is_correct' => true],
            ['option_key' => 'B', 'option_text' => '30', 'is_correct' => false],
        ]);
        $exam->questions()->attach($q2->id);

        return $exam;
    }

    public function test_submit_syncs_offline_answers_payload_and_computes_score_and_irt(): void
    {
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $exam = $this->createExamWithTwoQuestions();

        $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id]);
        $startRes->assertStatus(201);

        $sessionId = $startRes->json('session.id');
        $questions = $startRes->json('questions');
        $this->assertCount(2, $questions);

        // Only Q1 saved online; Q2 remains offline locally until final submit sync
        $this->postJson("/api/cbt/sessions/{$sessionId}/answer", [
            'question_number' => 1,
            'selected_option' => 'A',
        ])->assertStatus(200);

        // Submit carries full local answers map including Q2 & flag on Q1
        $submitRes = $this->postJson("/api/cbt/sessions/{$sessionId}/submit", [
            'answers' => [
                '1' => ['selected_option' => 'A', 'is_flagged' => true],
                '2' => ['selected_option' => 'A', 'is_flagged' => false],
            ],
        ]);

        $submitRes->assertStatus(200)
            ->assertJsonPath('already_submitted', false)
            ->assertJsonPath('score', 100)
            ->assertJsonPath('correct_count', 2)
            ->assertJsonPath('total_questions', 2);

        $this->assertNotNull($submitRes->json('predicted_score'));
        $this->assertNotEmpty($submitRes->json('subtest_breakdown'));

        $this->assertDatabaseHas('cbt_answers', [
            'cbt_session_id' => $sessionId,
            'question_number' => 1,
            'selected_option' => 'A',
            'is_flagged' => true,
        ]);
        $this->assertDatabaseHas('cbt_answers', [
            'cbt_session_id' => $sessionId,
            'question_number' => 2,
            'selected_option' => 'A',
            'is_flagged' => false,
        ]);
    }

    public function test_submit_is_idempotent_when_retried_after_dropped_response(): void
    {
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $exam = $this->createExamWithTwoQuestions();

        $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id]);
        $startRes->assertStatus(201);
        $sessionId = $startRes->json('session.id');

        // First submit succeeds
        $first = $this->postJson("/api/cbt/sessions/{$sessionId}/submit", [
            'answers' => [
                '1' => ['selected_option' => 'A', 'is_flagged' => false],
                '2' => ['selected_option' => 'A', 'is_flagged' => false],
            ],
        ]);
        $first->assertStatus(200)
            ->assertJsonPath('already_submitted', false)
            ->assertJsonPath('score', 100);

        $firstSubmittedAt = $first->json('session.submitted_at');

        // Retry after dropped response returns 200 with identical data and no duplicate audit log
        $second = $this->postJson("/api/cbt/sessions/{$sessionId}/submit", [
            'answers' => [
                '1' => ['selected_option' => 'B', 'is_flagged' => false],
                '2' => ['selected_option' => 'B', 'is_flagged' => false],
            ],
        ]);
        $second->assertStatus(200)
            ->assertJsonPath('already_submitted', true)
            ->assertJsonPath('score', 100)
            ->assertJsonPath('session.submitted_at', $firstSubmittedAt);

        $this->assertSame(1, AuditLog::where('action', 'SUBMIT_EXAM')->count());
    }

    public function test_thirty_students_submit_same_exam_cleanly_without_crosstalk(): void
    {
        $exam = $this->createExamWithTwoQuestions();

        $sessionIds = [];

        for ($i = 1; $i <= 30; $i++) {
            $student = User::factory()->create(['name' => "Peserta CBT {$i}"]);
            $student->assignRole('siswa');
            $this->actingAs($student, 'api');

            $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id]);
            $startRes->assertStatus(201);
            $sessionId = $startRes->json('session.id');
            $sessionIds[$i] = $sessionId;

            // Varied answer patterns: i%3===0 -> 100, i%3===1 -> 50, i%3===2 -> 0
            $ans1 = ($i % 3 !== 2) ? 'A' : 'B';
            $ans2 = ($i % 3 === 0) ? 'A' : 'B';
            $expectedScore = $i % 3 === 0 ? 100 : ($i % 3 === 1 ? 50 : 0);

            $submitRes = $this->postJson("/api/cbt/sessions/{$sessionId}/submit", [
                'answers' => [
                    '1' => ['selected_option' => $ans1, 'is_flagged' => false],
                    '2' => ['selected_option' => $ans2, 'is_flagged' => false],
                ],
            ]);

            $submitRes->assertStatus(200)
                ->assertJsonPath('score', $expectedScore);

            $session = CbtSession::findOrFail($sessionId);
            $this->assertSame('submitted', $session->status);
            $this->assertSame($expectedScore, (int) $session->score);
            $this->assertNotNull($session->predicted_score);
        }

        $this->assertCount(30, array_unique($sessionIds));
        $this->assertSame(30, CbtSession::where('exam_id', $exam->id)->where('status', 'submitted')->count());
        $this->assertSame(30, AuditLog::where('action', 'SUBMIT_EXAM')->count());
    }

    public function test_auto_submit_expired_sessions_scopes_by_user_computes_irt_and_runs_via_artisan_command(): void
    {
        $exam = $this->createExamWithTwoQuestions();

        $student1 = User::factory()->create();
        $student2 = User::factory()->create();

        $questionSnapshot = $exam->questions()->with(['options', 'examType'])->get()->map(function ($q, $idx): array {
            return [
                'number' => $idx + 1,
                'id' => $q->id,
                'subject' => $q->subject,
                'subtest' => $q->subtest,
                'question_type' => 'single_choice',
                'options' => $q->options->pluck('option_text', 'option_key')->toArray(),
                'correct_option' => 'A',
                'points' => 1,
            ];
        })->toArray();

        $session1 = CbtSession::create([
            'user_id' => $student1->id,
            'exam_id' => $exam->id,
            'exam_type' => 'REAL',
            'exam_title' => $exam->title,
            'duration_seconds' => 600,
            'status' => 'ongoing',
            'started_at' => now()->subMinutes(20),
            'question_order' => $questionSnapshot,
        ]);
        CbtAnswer::create([
            'cbt_session_id' => $session1->id,
            'question_number' => 1,
            'selected_option' => 'A',
        ]);

        $session2 = CbtSession::create([
            'user_id' => $student2->id,
            'exam_id' => $exam->id,
            'exam_type' => 'REAL',
            'exam_title' => $exam->title,
            'duration_seconds' => 600,
            'status' => 'ongoing',
            'started_at' => now()->subMinutes(20),
            'question_order' => $questionSnapshot,
        ]);
        CbtAnswer::create([
            'cbt_session_id' => $session2->id,
            'question_number' => 1,
            'selected_option' => 'A',
        ]);

        // Scoped auto-submit only touches student1
        $count = CbtSession::autoSubmitExpiredSessions($student1->id);
        $this->assertSame(1, $count);

        $session1->refresh();
        $session2->refresh();

        $this->assertSame('submitted', $session1->status);
        $this->assertSame(50, (int) $session1->score);
        $this->assertNotNull($session1->predicted_score);
        $this->assertNotEmpty($session1->subtest_scores);

        $this->assertSame('ongoing', $session2->status);

        // Global scheduler command auto-submits remaining expired sessions
        $this->artisan('cbt:auto-submit-expired')->assertSuccessful();

        $session2->refresh();
        $this->assertSame('submitted', $session2->status);
        $this->assertNotNull($session2->predicted_score);
    }

    public function test_admin_can_force_submit_ongoing_student_session_idempotently(): void
    {
        $exam = $this->createExamWithTwoQuestions();

        $student = User::factory()->create();
        $student->assignRole('siswa');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($student, 'api');
        $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id]);
        $startRes->assertStatus(201);
        $sessionId = $startRes->json('session.id');

        $this->postJson("/api/cbt/sessions/{$sessionId}/answer", [
            'question_number' => 1,
            'selected_option' => 'A',
        ])->assertStatus(200);
        $this->postJson("/api/cbt/sessions/{$sessionId}/answer", [
            'question_number' => 2,
            'selected_option' => 'A',
        ])->assertStatus(200);

        $this->actingAs($admin, 'api');

        $forceRes1 = $this->postJson("/api/admin/cbt/sessions/{$sessionId}/force-submit");
        $forceRes1->assertStatus(200)
            ->assertJsonPath('already_submitted', false)
            ->assertJsonPath('score', 100);
        $this->assertNotNull($forceRes1->json('predicted_score'));

        $forceRes2 = $this->postJson("/api/admin/cbt/sessions/{$sessionId}/force-submit");
        $forceRes2->assertStatus(200)
            ->assertJsonPath('already_submitted', true)
            ->assertJsonPath('score', 100);
    }
}
