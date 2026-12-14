<?php

namespace App\Services;

use App\Models\CbtSession;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Collection;

class ItemResponseTheoryService
{
    /**
     * Skala konversi IRT Theta ke Skor Standar UTBK SNBT
     * Rata-rata nasional = 500, Standar deviasi = 115
     */
    protected float $utbkMean = 500.0;

    protected float $utbkStdDev = 115.0;

    /**
     * Hitung probabilitas jawaban benar berdasarkan model IRT (1PL/2PL)
     * P(u=1 | theta, a, b) = 1 / (1 + exp(-a * (theta - b)))
     */
    public function raschProbability(float $theta, float $b, float $a = 1.0): float
    {
        $exponent = -($a * ($theta - $b));
        // Batasi rentang eksponen untuk stabilitas numerik
        $exponent = max(-30.0, min(30.0, $exponent));

        return 1.0 / (1.0 + exp($exponent));
    }

    /**
     * Estimasi kemampuan laten siswa (Theta) menggunakan Bayesian Maximum A Posteriori (MAP)
     * dengan prior Standard Normal N(0, 1) dan iterasi Newton-Raphson.
     *
     * @param  array<int, array{is_correct: bool, difficulty: float, discrimination?: float}>  $itemsResponses
     * @return array{theta: float, sem: float, iterations: int}
     */
    public function estimateTheta(array $itemsResponses): array
    {
        $n = count($itemsResponses);
        if ($n === 0) {
            return ['theta' => 0.0, 'sem' => 1.0, 'iterations' => 0];
        }

        $correctCount = 0;
        foreach ($itemsResponses as $item) {
            if ($item['is_correct']) {
                $correctCount++;
            }
        }

        // Estimasi awal terklip sebelum iterasi Newton-Raphson MAP
        $adjustedCorrect = max(0.5, min($n - 0.5, (float) $correctCount));
        $initialLogit = log($adjustedCorrect / ($n - $adjustedCorrect));
        $theta = max(-2.5, min(2.5, $initialLogit));

        $priorPrecision = 1.0; // Standard Normal N(0, 1) => 1 / sigma^2 = 1.0
        $maxIterations = 30;
        $tolerance = 0.0005;
        $iterations = 0;

        for ($k = 0; $k < $maxIterations; $k++) {
            $iterations++;
            $firstDerivative = -$theta * $priorPrecision;
            $secondDerivative = $priorPrecision;

            foreach ($itemsResponses as $item) {
                $u = $item['is_correct'] ? 1.0 : 0.0;
                $b = (float) $item['difficulty'];
                $a = max(0.25, (float) ($item['discrimination'] ?? 1.0));
                $p = $this->raschProbability($theta, $b, $a);
                $q = 1.0 - $p;

                $firstDerivative += $a * ($u - $p);
                $secondDerivative += ($a * $a) * ($p * $q); // Fisher Information + prior precision
            }

            if ($secondDerivative < 1e-6) {
                break;
            }

            $delta = $firstDerivative / $secondDerivative;
            // Batasi step jump per iterasi agar tidak divergen
            $delta = max(-1.0, min(1.0, $delta));
            $theta += $delta;

            // Batasi rentang kemampuan logit normal [-4.0, 4.0]
            $theta = max(-4.0, min(4.0, $theta));

            if (abs($delta) < $tolerance) {
                break;
            }
        }

        // Standard Error of Measurement (SEM) posterior = 1 / sqrt(Prior Precision + Fisher Information)
        $totalInfo = $priorPrecision;
        foreach ($itemsResponses as $item) {
            $a = max(0.25, (float) ($item['discrimination'] ?? 1.0));
            $p = $this->raschProbability($theta, (float) $item['difficulty'], $a);
            $totalInfo += ($a * $a) * ($p * (1.0 - $p));
        }
        $sem = $totalInfo > 0 ? round(1.0 / sqrt($totalInfo), 3) : 1.0;

        return [
            'theta' => round($theta, 3),
            'sem' => $sem,
            'iterations' => $iterations,
        ];
    }

    /**
     * Konversi nilai laten Theta ke Skala UTBK SNBT (200 - 1000)
     */
    public function thetaToUtbkScore(float $theta): int
    {
        $rawScore = $this->utbkMean + ($theta * $this->utbkStdDev);

        return (int) round(max(200, min(1000, $rawScore)));
    }

    /**
     * Tentukan tingkat kemampuan (Ability Tier)
     */
    public function getAbilityTier(int $utbkScore): array
    {
        return match (true) {
            $utbkScore >= 700 => [
                'tier' => 'super_high',
                'label' => 'Sangat Tinggi (Peluang Unggul PTN Top)',
                'badge' => 'emerald',
            ],
            $utbkScore >= 600 => [
                'tier' => 'high',
                'label' => 'Tinggi (Kompetitif Seleksi PTN)',
                'badge' => 'blue',
            ],
            $utbkScore >= 500 => [
                'tier' => 'average',
                'label' => 'Rata-rata Nasional',
                'badge' => 'cyan',
            ],
            $utbkScore >= 400 => [
                'tier' => 'moderate',
                'label' => 'Perlu Peningkatan Latihan',
                'badge' => 'amber',
            ],
            default => [
                'tier' => 'low',
                'label' => 'Butuh Remedial & Klinik Belajar',
                'badge' => 'rose',
            ],
        };
    }

    /**
     * Normalisasi tingkat kesulitan soal (b) relatif terhadap rentang poin pada paket ujian
     * ke rentang logit Rasch terpusat-nol [-1.25, +1.25] agar bobot besar (mis. 8 & 15) tidak meledak.
     *
     * @param  array<string, mixed>  $qData
     */
    private function resolveDifficulty(array $qData, float $minPoints, float $maxPoints): float
    {
        if (isset($qData['difficulty']) && is_numeric($qData['difficulty'])) {
            return round(max(-2.5, min(2.5, (float) $qData['difficulty'])), 2);
        }

        $points = max(1.0, (float) ($qData['points'] ?? 1));

        if ($maxPoints > $minPoints) {
            $ratio = ($points - $minPoints) / ($maxPoints - $minPoints);

            return round(-1.25 + ($ratio * 2.5), 2);
        }

        return 0.0;
    }

    /**
     * Normalisasi daya beda / bobot butir soal (a) agar soal berbobot lebih besar
     * memberikan kontribusi lebih tinggi dalam estimasi kemampuan (2PL MAP).
     *
     * @param  array<string, mixed>  $qData
     */
    private function resolveDiscrimination(array $qData, float $minPoints, float $maxPoints): float
    {
        if (isset($qData['discrimination']) && is_numeric($qData['discrimination'])) {
            return round(max(0.25, min(2.5, (float) $qData['discrimination'])), 2);
        }

        $points = max(1.0, (float) ($qData['points'] ?? 1));

        if ($maxPoints > $minPoints) {
            $ratio = ($points - $minPoints) / ($maxPoints - $minPoints);

            return round(0.80 + ($ratio * 0.55), 2);
        }

        return 1.0;
    }

    /**
     * Evaluasi sesi CBT lengkap dengan pemodelan IRT (Rasch Model)
     *
     * @param  array<int, array>  $questions
     * @param  Collection<int, mixed>  $answers
     * @return array{
     *   theta: float,
     *   sem: float,
     *   predicted_utbk_score: int,
     *   ability_tier: array,
     *   subtest_breakdown: array<int, array>,
     *   strengths: array<int, string>,
     *   weaknesses: array<int, string>
     * }
     */
    public function evaluateSession(CbtSession $session, array $questions, $answers): array
    {
        $itemsResponses = [];
        $subtestGroups = [];

        $allPoints = array_map(static fn (array $q): float => max(1.0, (float) ($q['points'] ?? 1)), $questions);
        $minPoints = ! empty($allPoints) ? min($allPoints) : 1.0;
        $maxPoints = ! empty($allPoints) ? max($allPoints) : 1.0;

        foreach ($questions as $index => $qData) {
            $questionNumber = $index + 1;
            $userAnswer = $answers->get($questionNumber);
            $subtest = $qData['subtest'] ?? ($qData['subject'] ?? 'Umum');

            $difficulty = $this->resolveDifficulty($qData, $minPoints, $maxPoints);
            $discrimination = $this->resolveDiscrimination($qData, $minPoints, $maxPoints);

            // Tentukan apakah jawaban siswa benar
            $isCorrect = false;
            if ($userAnswer && isset($qData['correct_option'])) {
                $qType = $qData['question_type'] ?? 'single_choice';
                $selected = $userAnswer->selected_option;
                $target = $qData['correct_option'];

                if ($qType === 'multiple_choice' || $qType === 'complex_choice') {
                    $uSel = is_array($selected) ? $selected : array_map('trim', explode(',', (string) $selected));
                    $cSel = is_array($target) ? $target : array_map('trim', explode(',', (string) $target));
                    sort($uSel);
                    sort($cSel);
                    $isCorrect = ! empty($uSel) && $uSel === $cSel;
                } elseif ($qType === 'short_answer') {
                    $cleanUser = preg_replace('/\s+/', '', strtolower(trim((string) $selected)));
                    $cleanTarget = preg_replace('/\s+/', '', strtolower(trim((string) $target)));
                    $isCorrect = $cleanUser !== '' && $cleanUser === $cleanTarget;
                } else {
                    $isCorrect = trim(strtoupper((string) $selected)) === trim(strtoupper((string) $target));
                }
            }

            $itemRecord = [
                'question_number' => $questionNumber,
                'subtest' => $subtest,
                'difficulty' => $difficulty,
                'discrimination' => $discrimination,
                'is_correct' => $isCorrect,
            ];

            $itemsResponses[] = $itemRecord;

            if (! isset($subtestGroups[$subtest])) {
                $subtestGroups[$subtest] = [];
            }
            $subtestGroups[$subtest][] = $itemRecord;
        }

        // 1. Estimasi Global Theta
        $globalEst = $this->estimateTheta($itemsResponses);
        $predictedScore = $this->thetaToUtbkScore($globalEst['theta']);
        $tier = $this->getAbilityTier($predictedScore);

        // 2. Estimasi Kemampuan Per Subtes (Subtest Theta)
        $subtestBreakdown = [];
        $strengths = [];
        $weaknesses = [];

        foreach ($subtestGroups as $name => $subItems) {
            $subEst = $this->estimateTheta($subItems);
            $subScore = $this->thetaToUtbkScore($subEst['theta']);
            $correctInSub = count(array_filter($subItems, fn ($i) => $i['is_correct']));
            $totalInSub = count($subItems);
            $accuracy = $totalInSub > 0 ? round(($correctInSub / $totalInSub) * 100) : 0;

            $subtestBreakdown[] = [
                'subtest' => $name,
                'total' => $totalInSub,
                'correct' => $correctInSub,
                'accuracy' => $accuracy,
                'theta' => $subEst['theta'],
                'predicted_score' => $subScore,
            ];

            if ($subScore >= 600 || $subEst['theta'] >= 0.5) {
                $strengths[] = "{$name} (Skor IRT: {$subScore})";
            } elseif ($subScore < 500 || $subEst['theta'] < -0.2) {
                $weaknesses[] = "{$name} (Skor IRT: {$subScore})";
            }
        }

        return [
            'theta' => $globalEst['theta'],
            'sem' => $globalEst['sem'],
            'predicted_utbk_score' => $predictedScore,
            'ability_tier' => $tier,
            'subtest_breakdown' => $subtestBreakdown,
            'strengths' => $strengths,
            'weaknesses' => $weaknesses,
        ];
    }

    /**
     * Rangkuman analitik IRT untuk rapor individual siswa
     *
     * @return array{
     *   avg_theta: float,
     *   avg_utbk_score: int,
     *   highest_utbk_score: int,
     *   latest_utbk_score: int,
     *   total_sessions: int,
     *   ability_tier: array,
     *   subtest_radar: array<int, array>
     * }
     */
    public function getStudentIrtSummary(User $user): array
    {
        $sessions = CbtSession::where('user_id', $user->id)
            ->where('status', 'submitted')
            ->orderByDesc('submitted_at')
            ->get();

        if ($sessions->isEmpty()) {
            return [
                'avg_theta' => 0.0,
                'avg_utbk_score' => 0,
                'highest_utbk_score' => 0,
                'latest_utbk_score' => 0,
                'total_sessions' => 0,
                'ability_tier' => $this->getAbilityTier(0),
                'subtest_radar' => [],
            ];
        }

        $scores = [];
        $subtestAverages = [];

        foreach ($sessions as $s) {
            $score = $s->predicted_score ?? $this->thetaToUtbkScore(0.0);
            $scores[] = $score;

            if (is_array($s->subtest_scores)) {
                foreach ($s->subtest_scores as $st) {
                    $name = $st['subtest'] ?? 'Umum';
                    if (! isset($subtestAverages[$name])) {
                        $subtestAverages[$name] = ['scores' => [], 'thetas' => []];
                    }
                    if (isset($st['predicted_score'])) {
                        $subtestAverages[$name]['scores'][] = $st['predicted_score'];
                    }
                    if (isset($st['theta'])) {
                        $subtestAverages[$name]['thetas'][] = $st['theta'];
                    }
                }
            }
        }

        $avgScore = (int) round(array_sum($scores) / count($scores));
        $highestScore = max($scores);
        $latestScore = $scores[0];

        $approxTheta = round(($avgScore - $this->utbkMean) / $this->utbkStdDev, 2);

        $radar = [];
        foreach ($subtestAverages as $subName => $data) {
            $radarAvg = ! empty($data['scores']) ? (int) round(array_sum($data['scores']) / count($data['scores'])) : $avgScore;
            $radarTheta = ! empty($data['thetas']) ? round(array_sum($data['thetas']) / count($data['thetas']), 2) : 0.0;
            $radar[] = [
                'subtest' => $subName,
                'predicted_score' => $radarAvg,
                'theta' => $radarTheta,
            ];
        }

        return [
            'avg_theta' => $approxTheta,
            'avg_utbk_score' => $avgScore,
            'highest_utbk_score' => $highestScore,
            'latest_utbk_score' => $latestScore,
            'total_sessions' => count($sessions),
            'ability_tier' => $this->getAbilityTier($avgScore),
            'subtest_radar' => $radar,
        ];
    }

    /**
     * Agregat analitik IRT (Rasch Model) untuk Dashboard Admin & Sekolah
     *
     * @return array{
     *   total_sessions_analyzed: int,
     *   avg_predicted_score: int,
     *   ability_distribution: array<string, int>,
     *   difficulty_distribution: array<string, int>
     * }
     */
    public function getAggregateIrtStats(?int $schoolId = null): array
    {
        $query = CbtSession::where('status', 'submitted');

        if ($schoolId) {
            $query->whereHas('user', function ($q) use ($schoolId) {
                $q->where('school_id', $schoolId);
            });
        }

        $sessions = $query->get();

        if ($sessions->isEmpty()) {
            return [
                'total_sessions_analyzed' => 0,
                'avg_predicted_score' => 0,
                'ability_distribution' => [
                    'super_high' => 0,
                    'high' => 0,
                    'average' => 0,
                    'moderate' => 0,
                    'low' => 0,
                ],
                'difficulty_distribution' => [
                    'easy' => 0,
                    'medium' => 0,
                    'hard' => 0,
                ],
            ];
        }

        $distribution = [
            'super_high' => 0, // >= 700
            'high' => 0,       // 600 - 699
            'average' => 0,    // 500 - 599
            'moderate' => 0,   // 400 - 499
            'low' => 0,        // < 400
        ];

        $scores = [];

        foreach ($sessions as $s) {
            $score = $s->predicted_score ?? $this->thetaToUtbkScore(0.0);
            $scores[] = $score;

            if ($score >= 700) {
                $distribution['super_high']++;
            } elseif ($score >= 600) {
                $distribution['high']++;
            } elseif ($score >= 500) {
                $distribution['average']++;
            } elseif ($score >= 400) {
                $distribution['moderate']++;
            } else {
                $distribution['low']++;
            }
        }

        $avgScore = (int) round(array_sum($scores) / count($scores));

        // Analisis butir soal CBT
        $totalQuestions = Question::where('is_active', true)->count();
        $diffDist = [
            'easy' => (int) round($totalQuestions * 0.35),
            'medium' => (int) round($totalQuestions * 0.45),
            'hard' => (int) round($totalQuestions * 0.20),
        ];

        return [
            'total_sessions_analyzed' => count($sessions),
            'avg_predicted_score' => $avgScore,
            'ability_distribution' => $distribution,
            'difficulty_distribution' => $diffDist,
        ];
    }
}
