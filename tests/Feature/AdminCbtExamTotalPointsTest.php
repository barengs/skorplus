<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminCbtExamTotalPointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
    }

    public function test_admin_cbt_exams_index_returns_total_points_sum_and_zero_for_empty_exam(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $emptyExam = Exam::create([
            'title' => 'Paket Kosong',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);

        $weightedExam = Exam::create([
            'title' => 'Try Out UTBK Fondasi 2',
            'duration_minutes' => 60,
            'is_active' => true,
        ]);

        $q1 = Question::create([
            'question_text' => 'Soal berbobot 8',
            'points' => 8,
            'is_active' => true,
        ]);
        $q2 = Question::create([
            'question_text' => 'Soal berbobot 15',
            'points' => 15,
            'is_active' => true,
        ]);
        $q3 = Question::create([
            'question_text' => 'Soal berbobot 20',
            'points' => 20,
            'is_active' => true,
        ]);

        $weightedExam->questions()->attach([$q1->id, $q2->id, $q3->id]);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/admin/cbt/exams');

        $response->assertOk();

        $exams = collect($response->json());
        $emptyItem = $exams->firstWhere('id', $emptyExam->id);
        $weightedItem = $exams->firstWhere('id', $weightedExam->id);

        $this->assertNotNull($emptyItem);
        $this->assertSame(0, $emptyItem['questions_count']);
        $this->assertSame(0, $emptyItem['total_points']);

        $this->assertNotNull($weightedItem);
        $this->assertSame(3, $weightedItem['questions_count']);
        $this->assertSame(43, $weightedItem['total_points']);
    }

    public function test_admin_cbt_exam_store_show_and_update_preserve_total_points(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $createResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/cbt/exams', [
                'title' => 'Paket Baru',
                'duration_minutes' => 45,
                'is_active' => true,
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('total_points', 0);

        $examId = $createResponse->json('id');
        $exam = Exam::findOrFail($examId);

        $q1 = Question::create(['question_text' => 'Q1', 'points' => 12, 'is_active' => true]);
        $q2 = Question::create(['question_text' => 'Q2', 'points' => 18, 'is_active' => true]);
        $exam->questions()->attach([$q1->id, $q2->id]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/admin/cbt/exams/{$examId}")
            ->assertOk()
            ->assertJsonPath('questions_count', 2)
            ->assertJsonPath('total_points', 30);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/admin/cbt/exams/{$examId}", [
                'title' => 'Paket Baru Revisi',
            ])
            ->assertOk()
            ->assertJsonPath('title', 'Paket Baru Revisi')
            ->assertJsonPath('questions_count', 2)
            ->assertJsonPath('total_points', 30);
    }
}
