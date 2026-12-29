<?php

namespace Tests\Feature;

use App\Models\CbtSession;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminStudentReportExamScoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
    }

    public function test_student_report_and_session_detail_include_exam_point_scores(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $student = User::factory()->create(['name' => 'Siswa Rapor']);
        $student->assignRole('siswa');

        $exam = Exam::create([
            'title' => 'Try Out UTBK Paket 1',
            'duration_minutes' => 60,
            'passing_score' => 70,
            'total_questions' => 2,
            'is_active' => true,
        ]);

        $q1 = Question::create([
            'question_text' => 'Soal 1',
            'points' => 300,
            'is_active' => true,
        ]);
        QuestionOption::create([
            'question_id' => $q1->id,
            'option_key' => 'A',
            'option_text' => 'Benar 1',
            'is_correct' => true,
        ]);

        $q2 = Question::create([
            'question_text' => 'Soal 2',
            'points' => 400,
            'is_active' => true,
        ]);
        QuestionOption::create([
            'question_id' => $q2->id,
            'option_key' => 'B',
            'option_text' => 'Benar 2',
            'is_correct' => true,
        ]);

        $exam->questions()->attach([$q1->id, $q2->id]);

        $questionOrder = [
            [
                'number' => 1,
                'id' => $q1->id,
                'question_type' => 'single_choice',
                'subtest' => 'PU',
                'question_text' => 'Soal 1',
                'options' => ['A' => 'Benar 1'],
                'correct_option' => 'A',
                'points' => 300,
            ],
            [
                'number' => 2,
                'id' => $q2->id,
                'question_type' => 'single_choice',
                'subtest' => 'PM',
                'question_text' => 'Soal 2',
                'options' => ['B' => 'Benar 2'],
                'correct_option' => 'B',
                'points' => 400,
            ],
        ];

        $session1 = CbtSession::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'exam_type' => 'utbk',
            'exam_title' => $exam->title,
            'status' => 'submitted',
            'score' => 92,
            'total_score' => 643,
            'predicted_score' => 765,
            'subtest_scores' => [
                ['subtest' => 'PU — Penalaran Umum', 'correct' => 6, 'total' => 8],
                ['subtest' => 'PM — Penalaran Matematika', 'correct' => 7, 'total' => 10],
            ],
            'question_order' => $questionOrder,
            'started_at' => now()->subMinutes(40),
            'submitted_at' => now()->subMinutes(10),
        ]);

        $session2 = CbtSession::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'exam_type' => 'utbk',
            'exam_title' => 'Try Out UTBK Paket 2',
            'status' => 'submitted',
            'score' => 80,
            'total_score' => 560,
            'predicted_score' => 690,
            'subtest_scores' => [
                ['subtest' => 'PU — Penalaran Umum', 'correct' => 2, 'total' => 2],
            ],
            'question_order' => null,
            'started_at' => now()->subDays(1)->subMinutes(40),
            'submitted_at' => now()->subDays(1),
        ]);

        $reportResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/admin/users/{$student->id}/report");

        $reportResponse->assertOk()
            ->assertJsonPath('summary.avg_cbt_score', 86)
            ->assertJsonPath('summary.highest_cbt_score', 92);

        $history = collect($reportResponse->json('exam_history'));
        $firstHistory = $history->firstWhere('id', $session1->id);
        $secondHistory = $history->firstWhere('id', $session2->id);

        $this->assertNotNull($firstHistory);
        $this->assertSame(92, $firstHistory['score']);
        $this->assertSame(643, $firstHistory['total_score']);
        $this->assertSame(700, $firstHistory['max_score']);

        $this->assertNotNull($secondHistory);
        $this->assertSame(80, $secondHistory['score']);
        $this->assertSame(560, $secondHistory['total_score']);
        $this->assertSame(700, $secondHistory['max_score']);

        $subtests = collect($reportResponse->json('subtest_stats'));
        $pu = $subtests->firstWhere('subtest', 'PU — Penalaran Umum');
        $pm = $subtests->firstWhere('subtest', 'PM — Penalaran Matematika');

        $this->assertNull($subtests->firstWhere('subtest', 0));
        $this->assertNotNull($pu);
        $this->assertSame(8, $pu['correct']);
        $this->assertSame(10, $pu['total']);
        $this->assertSame(80, (int) $pu['accuracy']);

        $this->assertNotNull($pm);
        $this->assertSame(7, $pm['correct']);
        $this->assertSame(10, $pm['total']);
        $this->assertSame(70, (int) $pm['accuracy']);

        $detailResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/admin/cbt/sessions/{$session1->id}/detail");

        $detailResponse->assertOk()
            ->assertJsonPath('session.score', 92)
            ->assertJsonPath('session.total_score', 643)
            ->assertJsonPath('session.max_score', 700);

        $utbkEvaluation = $reportResponse->json('utbk_evaluation');
        $this->assertNotNull($utbkEvaluation);
        $this->assertTrue($utbkEvaluation['has_data']);
        $this->assertSame(728, $utbkEvaluation['predicted_utbk_score']);
        $this->assertSame(765, $utbkEvaluation['highest_utbk_score']);
        $this->assertSame(765, $utbkEvaluation['latest_utbk_score']);
        $this->assertSame(92, $utbkEvaluation['last_cbt_score']);
        $this->assertSame('mastered', $utbkEvaluation['follow_up']['status_key']);
        $this->assertSame('Siap Top PTN (Mastered)', $utbkEvaluation['follow_up']['status_label']);
        $this->assertNotEmpty($utbkEvaluation['follow_up']['action_title']);
        $this->assertNotEmpty($utbkEvaluation['follow_up']['action_detail']);
    }

    public function test_student_report_handles_empty_utbk_evaluation_gracefully(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $student = User::factory()->create(['name' => 'Siswa Baru']);
        $student->assignRole('siswa');

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/admin/users/{$student->id}/report");

        $response->assertOk()
            ->assertJsonPath('utbk_evaluation.has_data', false)
            ->assertJsonPath('utbk_evaluation.predicted_utbk_score', null)
            ->assertJsonPath('utbk_evaluation.highest_utbk_score', null)
            ->assertJsonPath('utbk_evaluation.theta', null)
            ->assertJsonPath('utbk_evaluation.bkt_mastery_percentage', null)
            ->assertJsonPath('utbk_evaluation.bkt_status_label', 'Belum Ada Kuis')
            ->assertJsonPath('utbk_evaluation.subtest_scores', [])
            ->assertJsonPath('utbk_evaluation.follow_up.status_key', 'belum_mulai')
            ->assertJsonPath('utbk_evaluation.follow_up.status_label', 'Belum Ada Aktivitas');
    }
}
