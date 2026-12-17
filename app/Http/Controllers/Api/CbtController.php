<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CbtAnswer;
use App\Models\CbtSession;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\LearningPackage;
use App\Models\Program;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CbtController extends Controller
{
    /**
     * List all active dynamic exam types.
     */
    public function examTypes(): JsonResponse
    {
        $types = ExamType::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json($types);
    }

    /**
     * List all available active exams and exam types.
     */
    public function availableExams(): JsonResponse
    {
        $user = auth('api')->user();

        // Auto-submit any expired sessions for this user first so they don't linger
        if ($user) {
            CbtSession::autoSubmitExpiredSessions($user->id);
        }

        $userSubmittedSessions = $user ? CbtSession::where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->get()
            ->keyBy('exam_id') : collect();

        $user = auth('api')->user();
        $quotaInfo = null;
        $learningPackage = null;

        if ($user && $user->program) {
            $learningPackage = LearningPackage::where('is_published', true)
                ->where(function ($q) use ($user) {
                    $q->where('slug', $user->program)
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($user->program)])
                        ->orWhereRaw('LOWER(slug) = ?', [strtolower($user->program)]);
                })
                ->first();

            if ($learningPackage) {
                $quotaInfo = $learningPackage->getCbtUsageForUser($user);
                $quotaInfo['program_name'] = $learningPackage->name;
            } else {
                // Legacy fallback
                $program = Program::where('is_active', true)
                    ->where(function ($q) use ($user) {
                        $q->where('slug', $user->program)
                            ->orWhereRaw('LOWER(name) = ?', [strtolower($user->program)])
                            ->orWhereRaw('LOWER(slug) = ?', [strtolower($user->program)]);
                    })
                    ->first();

                if ($program) {
                    $quotaInfo = $program->getCbtUsageForUser($user);
                    $quotaInfo['program_name'] = $program->name;
                }
            }
        }

        $examQuery = Exam::where('is_active', true)
            ->has('questions')
            ->with(['examType', 'questions.examType'])
            ->withCount('questions')
            ->latest();

        // Apply package restriction
        if ($learningPackage) {
            $packageExamIds = $learningPackage->exams()->pluck('exams.id');
            if ($packageExamIds->isNotEmpty()) {
                $examQuery->whereIn('id', $packageExamIds);
            } else {
                // If package has no exams selected, student sees nothing
                $examQuery->whereRaw('1 = 0');
            }
        }

        $exams = $examQuery->get()
            ->map(function ($exam) use ($userSubmittedSessions) {
                $subtests = $exam->questions
                    ->map(fn ($q) => $q->examType?->name ?? $q->subtest)
                    ->filter()
                    ->unique()
                    ->values();
                $exam->subtests_list = $subtests;

                $lastSession = $userSubmittedSessions->get($exam->id);
                if ($lastSession && $lastSession->submitted_at) {
                    $cooldownMinutes = ($exam->interval_hours !== null && $exam->interval_hours > 0)
                        ? ($exam->interval_hours * 60)
                        : 30;

                    if ($cooldownMinutes > 0) {
                        $allowedAt = $lastSession->submitted_at->copy()->addMinutes($cooldownMinutes);
                        if (now()->lt($allowedAt)) {
                            $diffSeconds = now()->diffInSeconds($allowedAt);
                            $exam->cooldown_info = [
                                'in_cooldown' => true,
                                'cooldown_minutes' => $cooldownMinutes,
                                'remaining_minutes' => (int) ceil($diffSeconds / 60),
                                'retry_at' => $allowedAt->format('Y-m-d H:i:s'),
                                'retry_at_time' => $allowedAt->format('H:i'),
                            ];
                        }
                    }
                }

                return $exam;
            });

        $examTypes = ExamType::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'exams' => $exams,
            'exam_types' => $examTypes,
            'quota_info' => $quotaInfo,
        ]);
    }

    /**
     * List all sessions for the authenticated user.
     */
    public function sessions(): JsonResponse
    {
        $userId = auth('api')->id();
        if ($userId) {
            CbtSession::autoSubmitExpiredSessions($userId);
        }

        $sessions = CbtSession::where('user_id', $userId)
            ->where('status', '!=', 'cancelled')
            ->latest()
            ->get();

        return response()->json(['sessions' => $sessions]);
    }

    /**
     * Get current ongoing CBT session for the authenticated user, if any.
     */
    public function getActiveSession(): JsonResponse
    {
        $userId = auth('api')->id();
        if ($userId) {
            CbtSession::autoSubmitExpiredSessions($userId);
        }

        $session = CbtSession::where('user_id', $userId)
            ->where('status', 'ongoing')
            ->latest('started_at')
            ->first();

        if (! $session) {
            return response()->json(['active_session' => null]);
        }

        $durationSeconds = (int) ($session->duration_seconds ?: 5400);
        $elapsedSeconds = $session->started_at ? max(0, (int) $session->started_at->diffInSeconds(now(), false)) : 0;
        $remainingSeconds = max(0, min($durationSeconds, $durationSeconds - $elapsedSeconds));

        // Auto-submit if session is well past duration + grace period
        if ($session->started_at && $session->started_at->copy()->addSeconds($durationSeconds + 75)->isPast()) {
            CbtSession::gradeAndSubmitSession($session);

            return response()->json([
                'active_session' => null,
                'message' => 'Sesi ujian Anda telah berakhir dan otomatis dikumpulkan.',
            ]);
        }

        $questions = $session->question_order ?? [];
        if (empty($questions) && $session->exam_id) {
            $exam = Exam::find($session->exam_id);
            if ($exam) {
                $questions = $this->getQuestionsFromExam($exam);
            }
        }

        $clientQuestions = array_map(function ($q) {
            unset($q['correct_option']);

            return $q;
        }, $questions);

        $answers = CbtAnswer::where('cbt_session_id', $session->id)
            ->get()
            ->mapWithKeys(function ($ans) {
                return [$ans->question_number => [
                    'selected_option' => $ans->selected_option,
                    'is_flagged' => (bool) $ans->is_flagged,
                ]];
            });

        return response()->json([
            'active_session' => [
                'session' => $session,
                'questions' => $clientQuestions,
                'answers' => $answers,
                'remaining_seconds' => $remainingSeconds,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Start a new CBT session.
     */
    public function startSession(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $learningPackage = null;

        // Resolve the student's learning package (new scheme first, legacy program as fallback)
        if ($user && $user->program) {
            $learningPackage = LearningPackage::where('is_published', true)
                ->where(function ($q) use ($user) {
                    $q->where('slug', $user->program)
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($user->program)])
                        ->orWhereRaw('LOWER(slug) = ?', [strtolower($user->program)]);
                })
                ->first();
        }

        // Enforce CBT quota limit if package/program has a limit
        if ($learningPackage && $learningPackage->cbt_quota !== null && $learningPackage->cbt_quota > 0) {
            $used = CbtSession::where('user_id', $user->id)
                ->where('status', '!=', 'cancelled')
                ->count();
            if ($used >= $learningPackage->cbt_quota) {
                return response()->json([
                    'message' => "Batas kuota pengerjaan CBT untuk paket {$learningPackage->name} telah tercapai ({$learningPackage->cbt_quota}x).",
                    'limit_reached' => true,
                    'quota' => $learningPackage->cbt_quota,
                    'used' => $used,
                    'program_name' => $learningPackage->name,
                ], 403);
            }
        } elseif (! $learningPackage && $user && $user->program) {
            $program = Program::where('is_active', true)
                ->where(function ($q) use ($user) {
                    $q->where('slug', $user->program)
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($user->program)])
                        ->orWhereRaw('LOWER(slug) = ?', [strtolower($user->program)]);
                })
                ->first();

            if ($program && $program->cbt_quota !== null && $program->cbt_quota > 0) {
                $used = CbtSession::where('user_id', $user->id)
                    ->where('status', '!=', 'cancelled')
                    ->count();
                if ($used >= $program->cbt_quota) {
                    return response()->json([
                        'message' => "Batas kuota pengerjaan CBT untuk Program {$program->name} telah tercapai ({$program->cbt_quota}x).",
                        'limit_reached' => true,
                        'quota' => $program->cbt_quota,
                        'used' => $used,
                        'program_name' => $program->name,
                    ], 403);
                }
            }
        }

        $validator = Validator::make($request->all(), [
            'exam_id' => 'nullable|exists:exams,id',
            'exam_type' => 'required_without:exam_id|string',
            'exam_title' => 'required_without:exam_id|string',
            'duration_seconds' => 'nullable|integer|min:60',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = null;
        $questions = [];

        // If exam_id provided, use exam from database
        if ($request->exam_id) {
            $exam = Exam::findOrFail($request->exam_id);

            // Block exams outside the student's learning package selection
            if ($learningPackage) {
                $allowedExamIds = $learningPackage->exams()->pluck('exams.id');
                if (! $allowedExamIds->contains($exam->id)) {
                    return response()->json([
                        'message' => 'Ujian ini tidak termasuk dalam paket belajar Anda. Silakan hubungi admin untuk info akses.',
                        'not_in_package' => true,
                    ], 403);
                }
            }

            if (! $exam->isAvailableNow()) {
                $status = $exam->schedule_status;
                $desc = $exam->schedule_description;

                if ($status === 'upcoming') {
                    return response()->json([
                        'message' => "Ujian ini belum dapat dimulai. Jadwal ujian: {$desc}.",
                        'schedule_status' => 'upcoming',
                    ], 422);
                } elseif ($status === 'expired') {
                    return response()->json([
                        'message' => "Jadwal pengerjaan ujian ini telah berakhir ({$desc}).",
                        'schedule_status' => 'expired',
                    ], 422);
                }

                return response()->json([
                    'message' => "Ujian sedang di luar jadwal pelaksanaan ({$desc}).",
                    'schedule_status' => $status,
                ], 422);
            }

            $questions = $this->getQuestionsFromExam($exam);
        } else {
            // Fallback to legacy mode (dummy questions)
            $questions = $this->getDummyQuestions($request->exam_type);
        }

        $userId = auth('api')->id();

        // 1. Auto-submit any expired ongoing sessions for this user so they don't linger
        if ($userId) {
            CbtSession::autoSubmitExpiredSessions($userId);
        }

        // 2. Cooldown check: cegah siswa mengulang ujian secara beruntun (estafet) tanpa jeda waktu
        $lastSubmitted = CbtSession::where('user_id', $userId)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->where(function ($q) use ($request, $exam) {
                if ($exam) {
                    $q->where('exam_id', $exam->id);
                } else {
                    $q->where('exam_type', $request->exam_type);
                }
            })
            ->latest('submitted_at')
            ->first();

        if ($lastSubmitted && $lastSubmitted->submitted_at) {
            $cooldownMinutes = ($exam && $exam->interval_hours !== null && $exam->interval_hours > 0)
                ? ($exam->interval_hours * 60)
                : 30;

            if ($cooldownMinutes > 0) {
                $allowedAt = $lastSubmitted->submitted_at->copy()->addMinutes($cooldownMinutes);
                if (now()->lt($allowedAt)) {
                    $diffSeconds = now()->diffInSeconds($allowedAt);
                    $remainingMinutes = (int) ceil($diffSeconds / 60);
                    $allowedAtTime = $allowedAt->format('H:i');

                    return response()->json([
                        'message' => "Terdapat pembatasan jeda waktu ujian selama {$cooldownMinutes} menit agar Anda dapat beristirahat dan tidak mengulang ujian secara beruntun (estafet). Anda dapat mengulang kembali ujian ini pada pukul {$allowedAtTime} WIB (sisa waktu: {$remainingMinutes} menit).",
                        'cooldown' => true,
                        'cooldown_minutes' => $cooldownMinutes,
                        'remaining_minutes' => $remainingMinutes,
                        'retry_at' => $allowedAt->format('Y-m-d H:i:s'),
                    ], 422);
                }
            }
        }
        // 3. Resume existing ongoing session if explicitly requested with resume flag
        if ($request->boolean('resume')) {
            $existingSession = CbtSession::where('user_id', $userId)
                ->where('status', 'ongoing')
                ->where(function ($q) use ($exam, $request) {
                    if ($exam) {
                        $q->where('exam_id', $exam->id);
                    } else {
                        $q->where('exam_type', $request->exam_type);
                    }
                })
                ->latest('started_at')
                ->first();

            if ($existingSession) {
                $durationSeconds = (int) ($existingSession->duration_seconds ?: 5400);
                $elapsedSeconds = $existingSession->started_at ? max(0, (int) $existingSession->started_at->diffInSeconds(now(), false)) : 0;
                $remainingSeconds = max(0, min($durationSeconds, $durationSeconds - $elapsedSeconds));

                if ($remainingSeconds > 0) {
                    $questions = $existingSession->question_order ?? [];
                    $clientQuestions = array_map(function ($q) {
                        unset($q['correct_option']);

                        return $q;
                    }, $questions);

                    $answers = CbtAnswer::where('cbt_session_id', $existingSession->id)
                        ->get()
                        ->mapWithKeys(function ($ans) {
                            return [$ans->question_number => [
                                'selected_option' => $ans->selected_option,
                                'is_flagged' => (bool) $ans->is_flagged,
                            ]];
                        });

                    return response()->json([
                        'session' => $existingSession,
                        'questions' => $clientQuestions,
                        'answers' => $answers,
                        'remaining_seconds' => $remainingSeconds,
                        'server_time' => now()->toIso8601String(),
                        'is_resumed' => true,
                        'message' => 'Melanjutkan sesi ujian Anda yang sedang berlangsung.',
                    ], 200);
                } else {
                    CbtSession::gradeAndSubmitSession($existingSession);
                }
            }
        }

        $resolvedDurationSeconds = ($exam && (int) $exam->duration_minutes > 0)
            ? (int) $exam->duration_minutes * 60
            : min(14400, max(60, (int) ($request->duration_seconds ?? 5400)));

        $session = CbtSession::create([
            'user_id' => auth('api')->id(),
            'exam_id' => $exam?->id,
            'exam_type' => $request->exam_type ?? ($exam ? 'REAL' : 'PPU'),
            'exam_title' => $request->exam_title ?? ($exam?->title ?? 'Ujian CBT'),
            'duration_seconds' => $resolvedDurationSeconds,
            'started_at' => now(),
            'status' => 'ongoing',
            'question_order' => $questions,
        ]);

        // Strip correct_option before sending questions to frontend
        $clientQuestions = array_map(function ($q) {
            unset($q['correct_option']);

            return $q;
        }, $questions);

        return response()->json([
            'session' => $session,
            'questions' => $clientQuestions,
            'remaining_seconds' => $resolvedDurationSeconds,
            'server_time' => now()->toIso8601String(),
        ], 201);
    }

    /**
     * Cancel an ongoing exam session if no questions have been answered.
     */
    public function cancel(CbtSession $session): JsonResponse
    {
        if ($session->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($session->status !== 'ongoing') {
            return response()->json(['message' => 'Hanya sesi ujian yang sedang berlangsung yang dapat dibatalkan.'], 422);
        }

        $answeredCount = CbtAnswer::where('cbt_session_id', $session->id)
            ->whereNotNull('selected_option')
            ->count();

        if ($answeredCount > 0) {
            return response()->json([
                'message' => 'Ujian tidak dapat dibatalkan karena Anda sudah mulai menjawab soal. Silakan lanjutkan pengerjaan atau submit ujian.',
            ], 422);
        }

        // Delete the session and any uncompleted answers
        $session->answers()->delete();
        $session->delete();

        return response()->json([
            'message' => 'Ujian berhasil dibatalkan. Kuota pengerjaan Anda tidak terpotong.',
        ]);
    }

    /**
     * Record an exam integrity violation (e.g. exiting fullscreen, switching tab, or losing focus).
     */
    public function recordViolation(Request $request, CbtSession $session): JsonResponse
    {
        if ($session->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $type = $request->input('type', 'focus_loss'); // fullscreen_exit, tab_switch, focus_loss, window_blur
        $description = $request->input('description', 'Meninggalkan layar ujian / membuka aplikasi lain');
        $maxViolations = 3;

        $outcome = DB::transaction(function () use ($session, $type, $description, $maxViolations): array {
            $locked = CbtSession::whereKey($session->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'ongoing') {
                return ['inactive' => true];
            }

            if ($locked->last_violation_at !== null && abs((int) $locked->last_violation_at->diffInSeconds(now(), false)) < 5) {
                return [
                    'inactive' => false,
                    'debounced' => true,
                    'locked' => $locked,
                    'violation_count' => (int) $locked->violation_count,
                    'force_submitted' => false,
                ];
            }

            $violationCount = ((int) $locked->violation_count) + 1;
            $logs = $locked->violation_logs ?? [];
            $logs[] = [
                'type' => $type,
                'description' => $description,
                'time' => now()->toIso8601String(),
                'violation_number' => $violationCount,
            ];

            $locked->violation_count = $violationCount;
            $locked->last_violation_at = Carbon::now();
            $locked->violation_logs = $logs;

            $forceSubmitted = $violationCount >= $maxViolations;
            if ($forceSubmitted) {
                $locked->is_violation_submitted = true;
            }
            $locked->save();

            return [
                'inactive' => false,
                'debounced' => false,
                'locked' => $locked,
                'violation_count' => $violationCount,
                'force_submitted' => $forceSubmitted,
            ];
        });

        if ($outcome['inactive']) {
            return response()->json(['message' => 'Sesi sudah tidak aktif.'], 422);
        }

        if (! empty($outcome['debounced'])) {
            return response()->json([
                'message' => 'Pelanggaran masih dalam kejadian yang sama dan tidak dihitung ganda.',
                'debounced' => true,
                'violation_count' => $outcome['violation_count'],
                'remaining_strikes' => max(0, $maxViolations - $outcome['violation_count']),
                'force_submitted' => false,
            ]);
        }

        /** @var CbtSession $lockedSession */
        $lockedSession = $outcome['locked'];
        $violationCount = $outcome['violation_count'];

        try {
            AuditLog::record(
                'CBT_EXAM_VIOLATION',
                "Siswa {$lockedSession->user?->name} terdeteksi melakukan pelanggaran ujian CBT (#{$violationCount}): {$description}",
                'cbt',
                $lockedSession->exam,
                ['session_id' => $lockedSession->id, 'violation_count' => $violationCount, 'type' => $type]
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to record CBT violation audit log', [
                'session_id' => $lockedSession->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Jika mencapai atau melebihi batas toleransi pelanggaran, kunci & auto-submit
        if ($outcome['force_submitted']) {
            CbtSession::gradeAndSubmitSession($lockedSession, null, now(), true, 'Auto-submit pelanggaran integritas');

            return response()->json([
                'message' => "Batas maksimal toleransi pelanggaran ({$maxViolations}x) telah tercapai. Ujian Anda otomatis diserahkan oleh sistem karena terdeteksi meninggalkan layar ujian.",
                'violation_count' => $violationCount,
                'force_submitted' => true,
                'session' => $lockedSession->fresh(),
            ]);
        }

        return response()->json([
            'message' => "Peringatan pelanggaran #{$violationCount} tercatat.",
            'violation_count' => $violationCount,
            'remaining_strikes' => max(0, $maxViolations - $violationCount),
            'force_submitted' => false,
        ]);
    }

    /**
     * Save/update an answer for a specific question.
     */
    public function saveAnswer(Request $request, CbtSession $session): JsonResponse
    {
        if ($session->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if ($session->status !== 'ongoing') {
            return response()->json(['message' => 'Sesi sudah selesai.'], 422);
        }

        // Cek jika durasi ujian telah habis -> lembar soal dibekukan (read-only)
        $durationSeconds = (int) ($session->duration_seconds ?: 5400);
        if ($session->started_at && $session->started_at->copy()->addSeconds($durationSeconds)->isPast()) {
            return response()->json([
                'message' => 'Waktu pengerjaan ujian telah habis. Lembar soal telah dibekukan dan jawaban tidak dapat diubah lagi.',
                'is_frozen' => true,
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'question_number' => 'required|integer|min:1',
            'selected_option' => 'nullable',
            'is_flagged' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $selectedOption = $request->selected_option;
        if (is_array($selectedOption)) {
            $selectedOption = implode(',', array_filter($selectedOption));
        } elseif ($selectedOption !== null) {
            $selectedOption = (string) $selectedOption;
        }

        CbtAnswer::updateOrCreate(
            ['cbt_session_id' => $session->id, 'question_number' => $request->question_number],
            ['selected_option' => $selectedOption, 'is_flagged' => $request->is_flagged ?? false]
        );

        return response()->json(['message' => 'Jawaban disimpan.']);
    }

    /**
     * Submit the session and calculate score (idempotent + offline answer sync + row lock).
     */
    public function submit(Request $request, CbtSession $session): JsonResponse
    {
        if ($session->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'answers' => 'nullable|array',
        ]);

        $result = CbtSession::gradeAndSubmitSession(
            $session,
            $validated['answers'] ?? null,
            null,
            true
        );

        if (! empty($result['invalid_status'])) {
            return response()->json(['message' => 'Sesi tidak dapat disubmit.'], 422);
        }

        $alreadySubmitted = (bool) ($result['already_submitted'] ?? false);

        return response()->json([
            'message' => $alreadySubmitted ? 'Ujian sudah diselesaikan sebelumnya.' : 'Ujian berhasil diselesaikan.',
            'already_submitted' => $alreadySubmitted,
            'score' => $result['score'],
            'total_score' => $result['total_score'],
            'max_score' => $result['max_score'],
            'correct_count' => $result['correct_count'],
            'total_questions' => $result['total_questions'],
            'subtest_breakdown' => $result['subtest_breakdown'],
            'predicted_score' => $result['predicted_score'],
            'irt_result' => $result['irt_result'],
            'session' => $result['session'],
        ]);
    }

    /**
     * Get questions from an exam with randomized question order and randomized options (> 2 choices).
     */
    private function getQuestionsFromExam(Exam $exam): array
    {
        $questions = $exam->questions()
            ->where('is_active', true)
            ->with(['options', 'examType'])
            ->get();

        // Acak urutan butir soal agar tiap kali siswa mengerjakan/mengulang ujian mendapatkan urutan beda
        $shuffledQuestions = $questions->shuffle()->values();

        $totalQuestions = $shuffledQuestions->count();
        $proportionalDuration = $exam->duration_minutes
            ? (int) round(($exam->duration_minutes * 60) / max(1, $totalQuestions))
            : 90;

        return $shuffledQuestions->map(function ($question, $index) use ($proportionalDuration) {
            $qType = $question->question_type ?? 'single_choice';
            $optionsCollection = $question->options;
            $optionsCount = $optionsCollection->count();

            // Acak posisi pilihan jika memiliki lebih dari 2 pilihan, jangan acak jika <= 2 (misal Benar/Salah)
            if ($optionsCount > 2) {
                $orderedOptions = $optionsCollection->shuffle()->values();
            } else {
                $orderedOptions = $optionsCollection->sortBy('option_key')->values();
            }

            $letters = range('A', 'Z');
            $mappedOptions = [];
            $correctOptionKeys = [];

            foreach ($orderedOptions as $optIndex => $opt) {
                $newKey = $letters[$optIndex] ?? (string) ($optIndex + 1);
                $mappedOptions[$newKey] = $opt->option_text;

                if ($opt->is_correct) {
                    $correctOptionKeys[] = $newKey;
                }
            }

            $correctOption = null;
            if ($qType === 'multiple_choice' || $qType === 'complex_choice') {
                sort($correctOptionKeys);
                $correctOption = implode(',', $correctOptionKeys);
            } elseif ($qType === 'short_answer') {
                $correctOpt = $question->options->firstWhere('is_correct', true);
                $correctOption = $correctOpt ? trim($correctOpt->option_text ?? $correctOpt->option_key) : null;
            } else {
                $correctOption = $correctOptionKeys[0] ?? null;
            }

            return [
                'number' => $index + 1,
                'id' => $question->id,
                'subject' => $question->subject,
                'subtest' => $question->examType?->name ?? $question->subtest,
                'question_type' => $qType,
                'exam_type' => $question->examType ? [
                    'id' => $question->examType->id,
                    'code' => $question->examType->code,
                    'name' => $question->examType->name,
                    'icon' => $question->examType->icon,
                ] : null,
                'text' => $question->question_text,
                'options' => $mappedOptions,
                'correct_option' => $correctOption, // Hidden from frontend, used for scoring
                'points' => $question->points ?? 1,
                'duration_seconds' => $question->duration_seconds ?? $proportionalDuration,
            ];
        })->toArray();
    }

    /**
     * Get dummy questions for legacy mode.
     */
    private function getDummyQuestions(string $type): array
    {
        $questions = [];
        $letters = range('A', 'E');
        for ($i = 1; $i <= 20; $i++) {
            $baseOptions = [
                'Pilihan A — Jawaban pertama yang memungkinkan',
                'Pilihan B — Jawaban kedua yang memungkinkan',
                'Pilihan C — Jawaban ketiga yang memungkinkan',
                'Pilihan D — Jawaban keempat yang memungkinkan',
                'Pilihan E — Jawaban kelima yang memungkinkan',
            ];
            shuffle($baseOptions);
            $options = [];
            foreach ($baseOptions as $idx => $optText) {
                $options[$letters[$idx]] = $optText;
            }

            $questions[] = [
                'number' => $i,
                'subject' => $type,
                'question_type' => 'single_choice',
                'text' => "Pertanyaan No. {$i} — {$type}: Lorem ipsum dolor sit amet, consectetur adipiscing elit. Pilih jawaban yang paling tepat.",
                'duration_seconds' => 90,
                'options' => $options,
                'correct_option' => 'A',
                'points' => 1,
            ];
        }

        shuffle($questions);
        foreach ($questions as $idx => &$q) {
            $q['number'] = $idx + 1;
        }

        return $questions;
    }
}
