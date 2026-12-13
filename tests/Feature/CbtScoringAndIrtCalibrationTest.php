<?php

namespace Tests\Feature;

use App\Models\CbtSession;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CbtScoringAndIrtCalibrationTest extends TestCase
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

    /**
     * Build a 63-question exam across 7 subtests with 8-point (35x) and 15-point (28x)
     * questions totaling exactly 700 points (9 questions = 100 pts per subtest).
     */
    private function create700PointExam(): Exam
    {
        $exam = Exam::create([
            'title' => 'Tryout UTBK SNBT 700 Poin',
            'slug' => 'tryout-utbk-700-poin-'.uniqid(),
            'duration_minutes' => 120,
            'is_active' => true,
        ]);

        $subtests = [
            'PU — Penalaran Umum',
            'PPU — Pengetahuan & Pemahaman Umum',
            'PBM — Pemahaman Bacaan & Menulis',
            'PK — Pengetahuan Kuantitatif',
            'LBI — Literasi dalam Bahasa Indonesia',
            'LBE — Literasi dalam Bahasa Inggris',
            'PM — Penalaran Matematika',
        ];

        foreach ($subtests as $sIdx => $subtestName) {
            for ($i = 1; $i <= 5; $i++) {
                $q = Question::create([
                    'question_text' => "Soal {$subtestName} 8pt #{$i}",
                    'subtest' => $subtestName,
                    'points' => 8,
                    'duration_seconds' => 60,
                    'is_active' => true,
                ]);
                $q->options()->createMany([
                    ['option_key' => 'A', 'option_text' => 'Benar', 'is_correct' => true],
                    ['option_key' => 'B', 'option_text' => 'Salah', 'is_correct' => false],
                ]);
                $exam->questions()->attach($q->id, ['sort_order' => ($sIdx * 9) + $i]);
            }

            for ($i = 1; $i <= 4; $i++) {
                $q = Question::create([
                    'question_text' => "Soal {$subtestName} 15pt #{$i}",
                    'subtest' => $subtestName,
                    'points' => 15,
                    'duration_seconds' => 90,
                    'is_active' => true,
                ]);
                $q->options()->createMany([
                    ['option_key' => 'A', 'option_text' => 'Benar', 'is_correct' => true],
                    ['option_key' => 'B', 'option_text' => 'Salah', 'is_correct' => false],
                ]);
                $exam->questions()->attach($q->id, ['sort_order' => ($sIdx * 9) + 5 + $i]);
            }
        }

        return $exam;
    }

    public function test_weighted_exam_accumulates_700_points_and_calibrates_irt_without_flat_903(): void
    {
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $exam = $this->create700PointExam();

        $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id]);
        $startRes->assertStatus(201);
        $sessionId = $startRes->json('session.id');
        $questions = $startRes->json('questions');
        $this->assertCount(63, $questions);

        // Answer all 63 questions correctly
        $answersPayload = [];
        foreach ($questions as $q) {
            $answersPayload[(string) $q['number']] = [
                'selected_option' => 'A',
                'is_flagged' => false,
            ];
        }

        $submitRes = $this->postJson("/api/cbt/sessions/{$sessionId}/submit", [
            'answers' => $answersPayload,
        ]);

        $submitRes->assertStatus(200)
            ->assertJsonPath('total_score', 700)
            ->assertJsonPath('max_score', 700)
            ->assertJsonPath('score', 100)
            ->assertJsonPath('correct_count', 63)
            ->assertJsonPath('total_questions', 63)
            ->assertJsonPath('session.max_score', 700);

        $predictedScore = (int) $submitRes->json('predicted_score');
        $this->assertGreaterThan(700, $predictedScore);
        $this->assertLessThanOrEqual(1000, $predictedScore);
        $this->assertNotSame(903, $predictedScore);

        $subtests = $submitRes->json('subtest_breakdown');
        $this->assertCount(7, $subtests);

        $earnedSum = 0;
        $maxSum = 0;
        foreach ($subtests as $st) {
            $earnedSum += $st['earned_points'];
            $maxSum += $st['max_points'];
            $this->assertNotSame(903, (int) $st['predicted_score']);
            $this->assertGreaterThanOrEqual(600, (int) $st['predicted_score']);
            $this->assertLessThanOrEqual(850, (int) $st['predicted_score']);
        }

        $this->assertSame(700, $earnedSum);
        $this->assertSame(700, $maxSum);
    }

    public function test_weighted_points_and_irt_reward_harder_high_point_questions_over_easy_questions(): void
    {
        $exam = Exam::create([
            'title' => 'Ujian Bobot 8 vs 15',
            'slug' => 'ujian-bobot-8-vs-15-'.uniqid(),
            'duration_minutes' => 60,
            'is_active' => true,
        ]);

        // 4 easy (8 pt) + 4 hard (15 pt) = 92 max points
        for ($i = 1; $i <= 4; $i++) {
            $qEasy = Question::create([
                'question_text' => "Mudah {$i}",
                'subtest' => 'Logika',
                'points' => 8,
                'is_active' => true,
            ]);
            $qEasy->options()->createMany([
                ['option_key' => 'A', 'option_text' => 'Benar', 'is_correct' => true],
                ['option_key' => 'B', 'option_text' => 'Salah', 'is_correct' => false],
            ]);
            $exam->questions()->attach($qEasy->id, ['sort_order' => $i]);

            $qHard = Question::create([
                'question_text' => "Sulit {$i}",
                'subtest' => 'Logika',
                'points' => 15,
                'is_active' => true,
            ]);
            $qHard->options()->createMany([
                ['option_key' => 'A', 'option_text' => 'Benar', 'is_correct' => true],
                ['option_key' => 'B', 'option_text' => 'Salah', 'is_correct' => false],
            ]);
            $exam->questions()->attach($qHard->id, ['sort_order' => 4 + $i]);
        }

        $studentHard = User::factory()->create(['name' => 'Penjawab Soal Sulit']);
        $studentEasy = User::factory()->create(['name' => 'Penjawab Soal Mudah']);

        // Student A answers only 15-pt questions correctly
        $this->actingAs($studentHard, 'api');
        $startHard = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id])->assertStatus(201);
        $ansHard = [];
        foreach ($startHard->json('questions') as $q) {
            $ansHard[(string) $q['number']] = [
                'selected_option' => ((int) $q['points'] === 15) ? 'A' : 'B',
                'is_flagged' => false,
            ];
        }
        $resHard = $this->postJson("/api/cbt/sessions/{$startHard->json('session.id')}/submit", ['answers' => $ansHard])
            ->assertStatus(200);

        // Student B answers only 8-pt questions correctly
        $this->actingAs($studentEasy, 'api');
        $startEasy = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id])->assertStatus(201);
        $ansEasy = [];
        foreach ($startEasy->json('questions') as $q) {
            $ansEasy[(string) $q['number']] = [
                'selected_option' => ((int) $q['points'] === 8) ? 'A' : 'B',
                'is_flagged' => false,
            ];
        }
        $resEasy = $this->postJson("/api/cbt/sessions/{$startEasy->json('session.id')}/submit", ['answers' => $ansEasy])
            ->assertStatus(200);

        $this->assertSame(60, (int) $resHard->json('total_score'));
        $this->assertSame(92, (int) $resHard->json('max_score'));
        $this->assertSame(65, (int) $resHard->json('score'));

        $this->assertSame(32, (int) $resEasy->json('total_score'));
        $this->assertSame(92, (int) $resEasy->json('max_score'));
        $this->assertSame(35, (int) $resEasy->json('score'));

        $this->assertGreaterThan((int) $resEasy->json('predicted_score'), (int) $resHard->json('predicted_score'));
    }

    public function test_low_accuracy_on_high_point_questions_does_not_falsely_inflate_irt_to_903(): void
    {
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $exam = $this->create700PointExam();
        $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id])->assertStatus(201);

        $answers = [];
        $correct15Left = 15;
        foreach ($startRes->json('questions') as $q) {
            $chooseCorrect = false;
            if ((int) $q['points'] === 15 && $correct15Left > 0) {
                $chooseCorrect = true;
                $correct15Left--;
            }

            $answers[(string) $q['number']] = [
                'selected_option' => $chooseCorrect ? 'A' : 'B',
                'is_flagged' => false,
            ];
        }

        $submitRes = $this->postJson("/api/cbt/sessions/{$startRes->json('session.id')}/submit", [
            'answers' => $answers,
        ])->assertStatus(200);

        $submitRes->assertJsonPath('total_score', 225)
            ->assertJsonPath('max_score', 700)
            ->assertJsonPath('score', 32);

        $this->assertLessThan(500, (int) $submitRes->json('predicted_score'));
    }

    public function test_admin_monitoring_returns_total_score_and_max_score(): void
    {
        $exam = $this->create700PointExam();

        $student = User::factory()->create();
        $student->assignRole('siswa');
        $this->actingAs($student, 'api');

        $startRes = $this->postJson('/api/cbt/sessions', ['exam_id' => $exam->id])->assertStatus(201);
        $sessionId = $startRes->json('session.id');

        $answers = [];
        foreach ($startRes->json('questions') as $q) {
            $answers[(string) $q['number']] = [
                'selected_option' => 'A',
                'is_flagged' => false,
            ];
        }
        $this->postJson("/api/cbt/sessions/{$sessionId}/submit", ['answers' => $answers])->assertStatus(200);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'api');

        $monRes = $this->getJson('/api/admin/cbt/monitoring-sessions?status=submitted');
        $monRes->assertStatus(200);

        $sessionRow = collect($monRes->json('sessions'))->firstWhere('id', $sessionId);
        $this->assertNotNull($sessionRow);
        $this->assertSame(700, (int) $sessionRow['total_score']);
        $this->assertSame(700, (int) $sessionRow['max_score']);
        $this->assertSame(100, (int) $sessionRow['score']);

        // Also verify sessions list endpoint for student includes max_score
        $this->actingAs($student, 'api');
        $studentSessionsRes = $this->getJson('/api/cbt/sessions')->assertStatus(200);
        $studentRow = collect($studentSessionsRes->json('sessions'))->firstWhere('id', $sessionId);
        $this->assertSame(700, (int) $studentRow['total_score']);
        $this->assertSame(700, (int) $studentRow['max_score']);

        // Ensure CbtSession::find still agrees
        $this->assertSame(700, CbtSession::findOrFail($sessionId)->max_score);
    }
}
