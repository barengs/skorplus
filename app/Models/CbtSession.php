<?php

namespace App\Models;

use App\Services\ItemResponseTheoryService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CbtSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'exam_id',
        'exam_type',
        'exam_title',
        'started_at',
        'submitted_at',
        'score',
        'duration_seconds',
        'status', // ongoing, submitted, expired
        'violation_count',
        'last_violation_at',
        'is_violation_submitted',
        'violation_logs',
        'total_score',
        'subtest_scores',
        'question_order',
        'strengths',
        'weaknesses',
        'predicted_score',
    ];

    protected $appends = [
        'max_score',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_violation_at' => 'datetime',
            'is_violation_submitted' => 'boolean',
            'violation_logs' => 'array',
            'subtest_scores' => 'array',
            'question_order' => 'array',
            'strengths' => 'array',
            'weaknesses' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(CbtAnswer::class);
    }

    public function getMaxScoreAttribute(): int
    {
        if (is_array($this->question_order) && ! empty($this->question_order)) {
            $sum = 0;
            foreach ($this->question_order as $question) {
                $sum += max(1, (int) ($question['points'] ?? 1));
            }

            return $sum;
        }

        if (is_array($this->subtest_scores) && ! empty($this->subtest_scores)) {
            $sum = 0;
            foreach ($this->subtest_scores as $subtest) {
                $sum += (int) ($subtest['max_points'] ?? 0);
            }

            if ($sum > 0) {
                return $sum;
            }
        }

        if ($this->relationLoaded('exam') && $this->exam && $this->exam->relationLoaded('questions')) {
            return (int) $this->exam->questions->sum(fn ($q) => max(1, (int) ($q->points ?? 1)));
        }

        return 0;
    }

    /**
     * Calculate actual elapsed duration in seconds, safely clamped between 0 and duration_seconds.
     */
    public function getActualDurationSeconds(): int
    {
        if (! $this->started_at) {
            return 0;
        }

        $endTime = ($this->status === 'submitted' && $this->submitted_at) ? $this->submitted_at : now();
        $elapsed = max(0, (int) $this->started_at->diffInSeconds($endTime, false));
        $durationSeconds = (int) ($this->duration_seconds ?: 0);

        if ($durationSeconds > 0) {
            return min($elapsed, $durationSeconds);
        }

        return $elapsed;
    }

    /**
     * Auto-submit ongoing sessions that have exceeded their duration,
     * and delete/cleanup unattempted abandoned sessions with 0 answers.
     */
    public static function autoSubmitExpiredSessions(?int $userId = null): int
    {
        $expiredSessions = self::where('status', 'ongoing')
            ->whereNotNull('started_at')
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->get()
            ->filter(function (self $session): bool {
                $duration = (int) ($session->duration_seconds ?: 5400);

                // Berikan toleransi grace period 60 detik + 15 detik buffer sebelum auto-submit server
                return $session->started_at->copy()->addSeconds($duration + 75)->isPast();
            });

        $count = 0;

        foreach ($expiredSessions as $session) {
            $submitted = DB::transaction(function () use ($session): bool {
                $locked = self::whereKey($session->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== 'ongoing') {
                    return false;
                }

                $answeredCount = $locked->answers()->whereNotNull('selected_option')->count();

                // Jangan catat ujian bila tidak dikerjakan sama sekali (0 jawaban)
                if ($answeredCount === 0) {
                    $locked->answers()->delete();
                    $locked->delete();

                    return false;
                }

                $forcedSubmittedAt = $locked->started_at
                    ? $locked->started_at->copy()->addSeconds((int) ($locked->duration_seconds ?: 5400))
                    : now();
                if ($forcedSubmittedAt->isFuture()) {
                    $forcedSubmittedAt = now();
                }

                self::finalizeLockedSession($locked, null, $forcedSubmittedAt, false, null);

                return true;
            });

            if ($submitted) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Grade and finalize a session safely inside a database transaction with row locking.
     * Supports idempotent retries and atomic syncing of offline answers from the client.
     *
     * @param  array<int|string, mixed>|null  $syncedAnswers
     * @return array<string, mixed>
     */
    public static function gradeAndSubmitSession(
        self $session,
        ?array $syncedAnswers = null,
        ?Carbon $forcedSubmittedAt = null,
        bool $recordAudit = false,
        ?string $auditNote = null
    ): array {
        $result = DB::transaction(function () use ($session, $syncedAnswers, $forcedSubmittedAt, $recordAudit, $auditNote): array {
            $locked = self::whereKey($session->id)->lockForUpdate()->first();

            if (! $locked) {
                return ['invalid_status' => true, 'session' => null];
            }

            if ($locked->status === 'submitted') {
                return self::buildAlreadySubmittedPayload($locked);
            }

            if ($locked->status !== 'ongoing') {
                return ['invalid_status' => true, 'session' => $locked];
            }

            return self::finalizeLockedSession($locked, $syncedAnswers, $forcedSubmittedAt, $recordAudit, $auditNote);
        });

        if (! empty($result['session'])) {
            $session->refresh();
        }

        return $result;
    }

    /**
     * Normalize synced answers payload from either map { "1": { selected_option, is_flagged } }
     * or array [ { question_number, selected_option, is_flagged } ].
     *
     * @param  array<int|string, mixed>|null  $syncedAnswers
     * @return array<int, array{selected_option: ?string, is_flagged: bool}>
     */
    private static function normalizeSyncedAnswers(?array $syncedAnswers, int $maxQuestions): array
    {
        if (empty($syncedAnswers)) {
            return [];
        }

        $normalized = [];

        foreach ($syncedAnswers as $key => $entry) {
            if (is_array($entry) && array_key_exists('question_number', $entry)) {
                $questionNumber = (int) $entry['question_number'];
                $rawSelected = $entry['selected_option'] ?? null;
                $isFlagged = (bool) ($entry['is_flagged'] ?? false);
            } elseif (is_numeric($key) && is_array($entry)) {
                $questionNumber = (int) $key;
                $rawSelected = $entry['selected_option'] ?? null;
                $isFlagged = (bool) ($entry['is_flagged'] ?? false);
            } elseif (is_numeric($key)) {
                $questionNumber = (int) $key;
                $rawSelected = $entry;
                $isFlagged = false;
            } else {
                continue;
            }

            if ($questionNumber < 1 || ($maxQuestions > 0 && $questionNumber > $maxQuestions)) {
                continue;
            }

            $selectedOption = null;
            if (is_array($rawSelected)) {
                $joined = implode(',', array_filter(array_map(static fn ($v) => trim((string) $v), $rawSelected)));
                $selectedOption = $joined !== '' ? $joined : null;
            } elseif ($rawSelected !== null) {
                $trimmed = trim((string) $rawSelected);
                $selectedOption = $trimmed !== '' ? $trimmed : null;
            }

            if ($selectedOption === null && ! $isFlagged) {
                continue;
            }

            $normalized[$questionNumber] = [
                'selected_option' => $selectedOption,
                'is_flagged' => $isFlagged,
            ];
        }

        return $normalized;
    }

    /**
     * Resolve session question snapshot (with fallback to Exam questions if empty).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function resolveSessionQuestions(self $session): array
    {
        $questions = $session->question_order;

        if (empty($questions) && $session->exam_id) {
            $exam = Exam::with(['questions.options', 'questions.examType'])->find($session->exam_id);
            if ($exam) {
                $questions = $exam->questions->map(function ($q, $idx): array {
                    $qType = $q->question_type ?? 'single_choice';
                    $correctKeys = $q->options->where('is_correct', true)->pluck('option_key')->toArray();

                    if ($qType === 'multiple_choice' || $qType === 'complex_choice') {
                        sort($correctKeys);
                        $correctOption = implode(',', $correctKeys);
                    } elseif ($qType === 'short_answer') {
                        $correctOpt = $q->options->firstWhere('is_correct', true);
                        $correctOption = $correctOpt ? trim($correctOpt->option_text ?? $correctOpt->option_key) : null;
                    } else {
                        $correctOption = $correctKeys[0] ?? null;
                    }

                    return [
                        'number' => $idx + 1,
                        'id' => $q->id,
                        'subject' => $q->subject,
                        'subtest' => $q->examType?->name ?? $q->subtest,
                        'question_type' => $qType,
                        'exam_type' => $q->examType ? [
                            'id' => $q->examType->id,
                            'code' => $q->examType->code,
                            'name' => $q->examType->name,
                            'icon' => $q->examType->icon,
                        ] : null,
                        'options' => $q->options->pluck('option_text', 'option_key')->toArray(),
                        'correct_option' => $correctOption,
                        'points' => $q->points ?? 1,
                    ];
                })->toArray();
            }
        }

        return $questions ?: [];
    }

    /**
     * Finalize and grade an already row-locked ongoing CBT session.
     *
     * @param  array<int|string, mixed>|null  $syncedAnswers
     * @return array<string, mixed>
     */
    private static function finalizeLockedSession(
        self $locked,
        ?array $syncedAnswers,
        ?Carbon $forcedSubmittedAt,
        bool $recordAudit,
        ?string $auditNote
    ): array {
        $questions = self::resolveSessionQuestions($locked);
        $totalQuestions = count($questions);

        $normalizedSynced = self::normalizeSyncedAnswers($syncedAnswers, $totalQuestions);
        if (! empty($normalizedSynced)) {
            $now = now();
            $rows = [];

            foreach ($normalizedSynced as $questionNumber => $ans) {
                $rows[] = [
                    'cbt_session_id' => $locked->id,
                    'question_number' => $questionNumber,
                    'selected_option' => $ans['selected_option'],
                    'is_flagged' => $ans['is_flagged'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            CbtAnswer::upsert(
                $rows,
                ['cbt_session_id', 'question_number'],
                ['selected_option', 'is_flagged', 'updated_at']
            );
        }

        $answers = $locked->answers()
            ->whereNotNull('selected_option')
            ->get()
            ->keyBy('question_number');

        $totalScore = 0;
        $maxPoints = 0;
        $correctCount = 0;
        $subtestBreakdown = [];

        foreach ($questions as $index => $questionData) {
            $questionNumber = $index + 1;
            $userAnswer = $answers->get($questionNumber);
            $subtestName = $questionData['subtest'] ?? ($questionData['subject'] ?? 'Umum');
            $points = max(1, (int) ($questionData['points'] ?? 1));
            $maxPoints += $points;

            if (! isset($subtestBreakdown[$subtestName])) {
                $subtestBreakdown[$subtestName] = [
                    'subtest' => $subtestName,
                    'total' => 0,
                    'correct' => 0,
                    'earned_points' => 0,
                    'max_points' => 0,
                    'icon' => $questionData['exam_type']['icon'] ?? '📝',
                ];
            }
            $subtestBreakdown[$subtestName]['total']++;
            $subtestBreakdown[$subtestName]['max_points'] += $points;

            $isCorrect = self::isAnswerCorrect($userAnswer, $questionData);

            if ($isCorrect) {
                $correctCount++;
                $totalScore += $points;
                $subtestBreakdown[$subtestName]['correct']++;
                $subtestBreakdown[$subtestName]['earned_points'] += $points;
            }
        }

        $normalizedScore = $maxPoints > 0 ? (int) round(($totalScore / $maxPoints) * 100) : 0;

        /** @var ItemResponseTheoryService $irtService */
        $irtService = app(ItemResponseTheoryService::class);
        $irtResult = $irtService->evaluateSession($locked, $questions, $answers);

        foreach ($subtestBreakdown as $name => &$st) {
            $matchingIrt = collect($irtResult['subtest_breakdown'])->firstWhere('subtest', $name);
            if ($matchingIrt) {
                $st['theta'] = $matchingIrt['theta'];
                $st['predicted_score'] = $matchingIrt['predicted_score'];
            }
        }
        unset($st);

        $submittedAt = $forcedSubmittedAt ? $forcedSubmittedAt->copy() : now();
        if ($submittedAt->isFuture()) {
            $submittedAt = now();
        }
        if ($locked->started_at) {
            $maxAllowedSubmittedAt = $locked->started_at->copy()->addSeconds((int) ($locked->duration_seconds ?: 5400) + 60);
            if ($submittedAt->gt($maxAllowedSubmittedAt)) {
                $submittedAt = $maxAllowedSubmittedAt;
            }
            if ($submittedAt->lt($locked->started_at)) {
                $submittedAt = $locked->started_at->copy();
            }
        }

        $locked->update([
            'status' => 'submitted',
            'submitted_at' => $submittedAt,
            'score' => $normalizedScore,
            'total_score' => $totalScore,
            'subtest_scores' => array_values($subtestBreakdown),
            'predicted_score' => $irtResult['predicted_utbk_score'],
            'strengths' => $irtResult['strengths'],
            'weaknesses' => $irtResult['weaknesses'],
        ]);

        if ($recordAudit) {
            try {
                $noteSuffix = $auditNote ? " ({$auditNote})" : '';
                AuditLog::record(
                    'SUBMIT_EXAM',
                    "Siswa {$locked->user?->name} menyelesaikan sesi ujian '{$locked->exam_title}' dengan skor {$normalizedScore} pts (Prediksi IRT UTBK: {$irtResult['predicted_utbk_score']}){$noteSuffix}.",
                    'cbt',
                    $locked->exam,
                    [
                        'score' => $normalizedScore,
                        'predicted_score' => $irtResult['predicted_utbk_score'],
                        'theta' => $irtResult['theta'],
                        'session_id' => $locked->id,
                        'note' => $auditNote,
                    ],
                    $locked->user
                );
            } catch (\Throwable $e) {
                Log::warning('Failed to record CBT submit audit log', [
                    'session_id' => $locked->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'already_submitted' => false,
            'score' => $normalizedScore,
            'total_score' => $totalScore,
            'max_score' => $maxPoints,
            'correct_count' => $correctCount,
            'total_questions' => $totalQuestions,
            'subtest_breakdown' => array_values($subtestBreakdown),
            'predicted_score' => $irtResult['predicted_utbk_score'],
            'irt_result' => $irtResult,
            'session' => $locked->fresh(),
        ];
    }

    /**
     * Check whether a student's answer matches the question's correct option.
     *
     * @param  array<string, mixed>  $questionData
     */
    private static function isAnswerCorrect(?CbtAnswer $userAnswer, array $questionData): bool
    {
        if (! $userAnswer || ! isset($questionData['correct_option'])) {
            return false;
        }

        $qType = $questionData['question_type'] ?? 'single_choice';

        if ($qType === 'multiple_choice' || $qType === 'complex_choice') {
            $userSelected = is_array($userAnswer->selected_option)
                ? $userAnswer->selected_option
                : array_map('trim', explode(',', (string) $userAnswer->selected_option));

            $correctKeys = is_array($questionData['correct_option'])
                ? $questionData['correct_option']
                : array_map('trim', explode(',', (string) $questionData['correct_option']));

            sort($userSelected);
            sort($correctKeys);

            return ! empty($userSelected) && $userSelected === $correctKeys;
        }

        if ($qType === 'short_answer') {
            $cleanUser = preg_replace('/\s+/', '', strtolower(trim((string) $userAnswer->selected_option)));
            $cleanTarget = preg_replace('/\s+/', '', strtolower(trim((string) $questionData['correct_option'])));

            return $cleanUser !== '' && $cleanUser === $cleanTarget;
        }

        return trim(strtoupper((string) $userAnswer->selected_option)) === trim(strtoupper((string) $questionData['correct_option']));
    }

    /**
     * Build idempotent response payload for an already-submitted session.
     *
     * @return array<string, mixed>
     */
    private static function buildAlreadySubmittedPayload(self $locked): array
    {
        $subtestBreakdown = is_array($locked->subtest_scores) ? $locked->subtest_scores : [];
        $totalQuestions = collect($subtestBreakdown)->sum('total');
        $correctCount = collect($subtestBreakdown)->sum('correct');

        if ($totalQuestions === 0) {
            $questions = self::resolveSessionQuestions($locked);
            $totalQuestions = count($questions);
            if ($totalQuestions > 0 && $locked->score !== null) {
                $correctCount = (int) round(($locked->score / 100) * $totalQuestions);
            }
        }

        /** @var ItemResponseTheoryService $irtService */
        $irtService = app(ItemResponseTheoryService::class);
        $predictedScore = $locked->predicted_score;
        $irtResult = null;

        if ($predictedScore !== null) {
            $irtResult = [
                'predicted_utbk_score' => $predictedScore,
                'ability_tier' => $irtService->getAbilityTier((int) $predictedScore),
                'subtest_breakdown' => $subtestBreakdown,
                'strengths' => $locked->strengths ?? [],
                'weaknesses' => $locked->weaknesses ?? [],
            ];
        }

        return [
            'already_submitted' => true,
            'score' => $locked->score,
            'total_score' => (int) ($locked->total_score ?? 0),
            'max_score' => $locked->max_score,
            'correct_count' => $correctCount,
            'total_questions' => $totalQuestions,
            'subtest_breakdown' => $subtestBreakdown,
            'predicted_score' => $predictedScore,
            'irt_result' => $irtResult,
            'session' => $locked,
        ];
    }
}
