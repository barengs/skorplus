<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CbtSession;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\User;
use App\Services\ItemResponseTheoryService;
use App\Services\KnowledgeTracingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminStudentReportController extends Controller
{
    /**
     * Rapor siswa: ringkasan akademik, riwayat ujian CBT,
     * dan kemajuan belajar (E-Learning) untuk satu siswa.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        $sessions = CbtSession::with(['exam' => fn ($q) => $q->select('id', 'title', 'passing_score', 'total_questions')->with('questions:id,points')])
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->orderByDesc('submitted_at')
            ->get();

        $enrollments = CourseEnrollment::with(['course:id,title,category'])
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->get();

        $gradedSessions = $sessions->filter(fn ($s) => $s->score !== null);
        $avgScore = $gradedSessions->count() > 0 ? round($gradedSessions->avg('score'), 1) : 0;

        $passCount = $gradedSessions->filter(function ($s) {
            return $s->score >= ($s->exam?->passing_score ?? 70);
        })->count();

        $totalLessons = $enrollments->sum('total_lessons');
        $completedLessons = $enrollments->sum('completed_lessons');
        $avgProgress = $enrollments->count() > 0 ? round($enrollments->avg('progress_percentage'), 1) : 0;

        // Predikat rapor berdasarkan rata-rata skor CBT & progres belajar
        $predicated = 'Belum Ada Data';
        $predicatedColor = 'slate';
        if ($gradedSessions->count() > 0) {
            if ($avgScore >= 90 && $avgProgress >= 80) {
                $predicated = 'A (Sangat Baik)';
                $predicatedColor = 'emerald';
            } elseif ($avgScore >= 80) {
                $predicated = 'B (Baik)';
                $predicatedColor = 'blue';
            } elseif ($avgScore >= 70) {
                $predicated = 'C (Cukup)';
                $predicatedColor = 'amber';
            } else {
                $predicated = 'D (Perlu Bimbingan)';
                $predicatedColor = 'rose';
            }
        }

        // Agregat per mapel/subtest dari sesi CBT (mendukung list [{subtest, correct, total}] maupun map asosiatif)
        $subtestStats = [];
        foreach ($sessions as $session) {
            foreach ($session->subtest_scores ?? [] as $key => $val) {
                if (! is_array($val)) {
                    continue;
                }

                $subtestName = $val['subtest']
                    ?? $val['name']
                    ?? $val['subject']
                    ?? (is_string($key) ? $key : 'Umum');
                $subtestName = trim((string) $subtestName) !== '' ? trim((string) $subtestName) : 'Umum';

                if (! isset($subtestStats[$subtestName])) {
                    $subtestStats[$subtestName] = [
                        'subtest' => $subtestName,
                        'correct' => 0,
                        'total' => 0,
                    ];
                }
                $subtestStats[$subtestName]['correct'] += (int) ($val['correct'] ?? 0);
                $subtestStats[$subtestName]['total'] += (int) ($val['total'] ?? 0);
            }
        }
        $subtestStats = collect($subtestStats)->map(function ($st) {
            $st['accuracy'] = $st['total'] > 0 ? round(($st['correct'] / $st['total']) * 100, 1) : 0;

            return $st;
        })->values();

        $resolved = $user->resolvedProfileAttributes();

        // Evaluasi Machine Learning: BKT (Knowledge Tracing) & IRT (Rasch Model)
        $bktAnalytics = app(KnowledgeTracingService::class)->getStudentTopicMastery($user);
        $irtService = app(ItemResponseTheoryService::class);
        $irtAnalytics = $irtService->getStudentIrtSummary($user);

        // Ringkasan Hasil Evaluasi UTBK (selaras dengan Laporan Pembelajaran Sekolah)
        $lastSession = $sessions->first();
        $lastScore = $lastSession?->score;
        $hasCbtData = $sessions->isNotEmpty();
        $hasBktData = ! empty($bktAnalytics['modules']);

        $predictedUtbk = null;
        if ($hasCbtData) {
            if ($irtAnalytics['avg_utbk_score'] > 0) {
                $predictedUtbk = (int) $irtAnalytics['avg_utbk_score'];
            } elseif ($lastScore !== null) {
                $predictedUtbk = $irtService->thetaToUtbkScore((float) round(($lastScore - 50) / 15, 2));
            }
        }

        $bktMasteryValue = $hasBktData ? (float) ($bktAnalytics['overall_mastery_percentage'] ?? 0) : null;
        $bktStatusLabel = match (true) {
            $bktMasteryValue === null => 'Belum Ada Kuis',
            $bktMasteryValue >= 80 => 'Sangat Menguasai',
            $bktMasteryValue >= 60 => 'Cukup Baik',
            $bktMasteryValue >= 40 => 'Perlu Penguatan',
            default => 'Butuh Remedial',
        };

        $weakSubtest = $lastSession?->weaknesses[0] ?? null;
        $strongSubtest = $lastSession?->strengths[0] ?? null;
        $weakTopic = $bktAnalytics['needs_attention'][0] ?? null;

        $followUp = AdminReportDashboardController::classifyStudentReadiness(
            hasData: ($hasCbtData || $hasBktData || $enrollments->isNotEmpty()),
            predictedUtbk: $predictedUtbk,
            bktMastery: $bktMasteryValue,
            lastScore: $lastScore !== null ? (float) $lastScore : null,
            weakSubtest: $weakSubtest,
            weakTopic: $weakTopic,
        );

        $subtestStatsByName = $subtestStats->keyBy('subtest');
        $utbkSubtestScores = collect($irtAnalytics['subtest_radar'] ?? [])->map(function (array $row) use ($subtestStatsByName): array {
            $name = (string) ($row['subtest'] ?? 'Umum');
            $stat = $subtestStatsByName->get($name);

            return [
                'subtest' => $name,
                'predicted_score' => (int) ($row['predicted_score'] ?? 0),
                'theta' => (float) ($row['theta'] ?? 0),
                'correct' => $stat ? (int) $stat['correct'] : null,
                'total' => $stat ? (int) $stat['total'] : null,
                'accuracy' => $stat ? (float) $stat['accuracy'] : null,
            ];
        })->values();

        $utbkEvaluation = [
            'has_data' => $hasCbtData,
            'predicted_utbk_score' => $predictedUtbk,
            'highest_utbk_score' => $hasCbtData ? (int) $irtAnalytics['highest_utbk_score'] : null,
            'latest_utbk_score' => $hasCbtData ? (int) $irtAnalytics['latest_utbk_score'] : null,
            'last_cbt_score' => $lastScore,
            'last_cbt_title' => $lastSession ? ($lastSession->exam?->title ?? $lastSession->exam_title ?? 'Ujian CBT') : null,
            'theta' => $predictedUtbk !== null ? round(($predictedUtbk - 500) / 115, 2) : null,
            'ability_tier' => $irtAnalytics['ability_tier'],
            'total_sessions' => $sessions->count(),
            'bkt_mastery_percentage' => $bktMasteryValue,
            'bkt_status_label' => $bktStatusLabel,
            'weak_subtest' => $weakSubtest,
            'strong_subtest' => $strongSubtest,
            'weak_topic' => $weakTopic,
            'subtest_scores' => $utbkSubtestScores,
            'follow_up' => $followUp,
        ];

        return response()->json([
            'student' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'nisn' => $user->nisn,
                'class_level' => $resolved['class_level'],
                'target_campus' => $resolved['target_campus'],
                'school' => $user->schoolEntity?->name ?? $user->school,
                'program' => $user->program,
                'is_active' => (bool) $user->is_active,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'summary' => [
                'predicated' => $predicated,
                'predicated_color' => $predicatedColor,
                'avg_cbt_score' => $avgScore,
                'highest_cbt_score' => $gradedSessions->count() > 0 ? round((float) $gradedSessions->max('score'), 1) : 0,
                'predicted_utbk_score' => $irtAnalytics['avg_utbk_score'] > 0 ? $irtAnalytics['avg_utbk_score'] : ($avgScore > 0 ? (int) round(500 + (($avgScore - 50) * 8)) : 0),
                'highest_utbk_score' => $irtAnalytics['highest_utbk_score'],
                'avg_theta' => $irtAnalytics['avg_theta'],
                'ability_tier' => $irtAnalytics['ability_tier'],
                'bkt_mastery_percentage' => $bktAnalytics['overall_mastery_percentage'],
                'exams_taken' => $gradedSessions->count(),
                'exams_passed' => $passCount,
                'pass_rate' => $gradedSessions->count() > 0 ? round(($passCount / $gradedSessions->count()) * 100, 1) : 0,
                'courses_enrolled' => $enrollments->count(),
                'courses_completed' => $enrollments->where('progress_percentage', '>=', 100)->count(),
                'avg_progress' => $avgProgress,
                'total_lessons' => $totalLessons,
                'completed_lessons' => $completedLessons,
            ],
            'subtest_stats' => $subtestStats,
            'bkt_analytics' => $bktAnalytics,
            'irt_analytics' => $irtAnalytics,
            'utbk_evaluation' => $utbkEvaluation,
            'exam_history' => $sessions->map(function ($s) {
                $passing = $s->exam?->passing_score ?? 70;

                return [
                    'id' => $s->id,
                    'exam_id' => $s->exam_id,
                    'title' => $s->exam?->title ?? $s->exam_title ?? 'Ujian CBT',
                    'score' => $s->score,
                    'total_score' => (int) ($s->total_score ?? 0),
                    'max_score' => $s->max_score,
                    'predicted_score' => $s->predicted_score,
                    'passing_score' => $passing,
                    'is_pass' => $s->score >= $passing,
                    'duration_seconds' => $s->duration_seconds,
                    'submitted_at' => $s->submitted_at?->toIso8601String(),
                    'correct_subtests' => $s->strengths ?? [],
                    'weak_subtests' => $s->weaknesses ?? [],
                ];
            }),
            'learning_progress' => $enrollments->map(function ($enr) {
                return [
                    'id' => $enr->id,
                    'course_title' => $enr->course?->title ?? 'Kursus',
                    'category' => $enr->course?->category ?? 'Umum',
                    'progress_percentage' => $enr->progress_percentage ?? 0,
                    'completed_lessons' => $enr->completed_lessons ?? 0,
                    'total_lessons' => $enr->total_lessons ?? 0,
                    'updated_at' => $enr->updated_at?->toIso8601String(),
                ];
            }),
        ]);
    }

    /**
     * Detail pengerjaan soal per sesi CBT:
     * menampilkan setiap nomor soal beserta jawaban siswa,
     * jawaban yang benar, dan status benar/salah.
     */
    public function sessionDetail(Request $request, CbtSession $session): JsonResponse
    {
        if ($session->status !== 'submitted') {
            return response()->json(['message' => 'Sesi ujian belum disubmit.'], 422);
        }

        $exam = $session->exam_id ? Exam::with(['questions.options'])->find($session->exam_id) : null;
        $questions = $session->question_order;

        // Fallback: bangun layout soal dari exam bila question_order kosong
        if (empty($questions) && $exam) {
            $questions = $exam->questions->map(function ($q, $idx) {
                return [
                    'number' => $idx + 1,
                    'id' => $q->id,
                    'question_type' => $q->question_type ?? 'single_choice',
                    'subtest' => $q->subtest ?? ($q->subject ?? 'Umum'),
                    'question_text' => $q->question_text,
                    'options' => $q->options->pluck('option_text', 'option_key')->toArray(),
                    'correct_option' => $q->options->firstWhere('is_correct', true)?->option_key,
                    'points' => $q->points ?? 1,
                ];
            })->toArray();
        }

        $questions = collect($questions ?: []);
        $answers = $session->answers()
            ->whereNotNull('selected_option')
            ->get()
            ->keyBy('question_number');

        $items = $questions->map(function ($questionData, $index) use ($answers) {
            $questionNumber = $index + 1;
            $userAnswer = $answers->get($questionNumber);
            $correctOption = $questionData['correct_option'] ?? null;
            $selected = $userAnswer?->selected_option;
            $qType = $questionData['question_type'] ?? 'single_choice';
            $isCorrect = false;

            if ($userAnswer && $correctOption !== null) {
                if ($qType === 'multiple_choice' || $qType === 'complex_choice') {
                    $userSelected = is_array($selected)
                        ? $selected
                        : array_map('trim', explode(',', (string) $selected));
                    $correctKeys = is_array($correctOption)
                        ? $correctOption
                        : array_map('trim', explode(',', (string) $correctOption));
                    sort($userSelected);
                    sort($correctKeys);
                    $isCorrect = ! empty($userSelected) && $userSelected === $correctKeys;
                } elseif ($qType === 'short_answer') {
                    $cleanUser = preg_replace('/\s+/', '', strtolower(trim((string) $selected)));
                    $cleanTarget = preg_replace('/\s+/', '', strtolower(trim((string) $correctOption)));
                    $isCorrect = $cleanUser !== '' && $cleanUser === $cleanTarget;
                } else {
                    $isCorrect = trim(strtoupper((string) $selected)) === trim(strtoupper((string) $correctOption));
                }
            }

            return [
                'number' => $questionNumber,
                'question_id' => $questionData['id'] ?? null,
                'subtest' => $questionData['subtest'] ?? ($questionData['subject'] ?? 'Umum'),
                'question_type' => $qType,
                'question_text' => $questionData['question_text'] ?? null,
                'options' => $questionData['options'] ?? [],
                'selected_option' => $selected,
                'correct_option' => $correctOption,
                'is_correct' => $isCorrect,
                'is_answered' => $selected !== null && $selected !== '',
                'is_flagged' => (bool) $userAnswer?->is_flagged,
                'points' => $questionData['points'] ?? 1,
            ];
        });

        $maxScore = $questions->sum(fn ($q) => max(1, (int) ($q['points'] ?? 1)));

        return response()->json([
            'session' => [
                'id' => $session->id,
                'student_name' => $session->user?->name ?? 'Siswa',
                'exam_title' => $session->exam?->title ?? $session->exam_title,
                'exam_id' => $session->exam_id,
                'score' => $session->score,
                'total_score' => (int) ($session->total_score ?? 0),
                'max_score' => (int) $maxScore,
                'passing_score' => $session->exam?->passing_score ?? 70,
                'started_at' => $session->started_at?->toIso8601String(),
                'submitted_at' => $session->submitted_at?->toIso8601String(),
                'duration_seconds' => $session->duration_seconds,
                'elapsed_seconds' => $session->getActualDurationSeconds(),
                'correct_count' => $items->where('is_correct', true)->count(),
                'wrong_count' => $items->where('is_correct', false)->where('is_answered', true)->count(),
                'empty_count' => $items->where('is_answered', false)->count(),
                'total_questions' => $items->count(),
            ],
            'items' => $items->values(),
        ]);
    }
}
