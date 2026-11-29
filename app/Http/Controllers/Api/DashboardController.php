<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Admin\AdminReportDashboardController;
use App\Http\Controllers\Controller;
use App\Models\CbtSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ForumPost;
use App\Models\LearningPackage;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Program;
use App\Models\Question;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $user = auth('api')->user();

        // Check user primary role / group
        if ($user->hasRole('siswa')) {
            return $this->studentDashboard($user);
        }

        if ($user->hasRole('tutor')) {
            return $this->tutorDashboard($user);
        }

        if ($user->hasRole('admin_sekolah')) {
            return $this->schoolAdminDashboard($user);
        }

        // Default to Admin / Management Staff
        return $this->adminDashboard($user);
    }

    private function studentDashboard($user): JsonResponse
    {
        // Auto-enroll/sync active courses under student's program if assigned
        if (! empty($user->program)) {
            $learningPkg = LearningPackage::where('is_published', true)
                ->where(function ($q) use ($user) {
                    $q->where('slug', $user->program)
                        ->orWhere('name', $user->program)
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($user->program)])
                        ->orWhereRaw('LOWER(slug) = ?', [strtolower($user->program)]);
                })
                ->first();

            if ($learningPkg) {
                $courses = $learningPkg->courses()->where('is_active', true)->get();
            } else {
                $legacyProg = Program::where('is_active', true)
                    ->where(function ($q) use ($user) {
                        $q->where('slug', $user->program)
                            ->orWhere('name', $user->program)
                            ->orWhereRaw('LOWER(name) = ?', [strtolower($user->program)])
                            ->orWhereRaw('LOWER(slug) = ?', [strtolower($user->program)]);
                    })
                    ->first();

                $courses = $legacyProg ? Course::where('is_active', true)
                    ->where(function ($q) use ($legacyProg) {
                        $q->where('program_id', $legacyProg->id)
                            ->orWhere('program_name', $legacyProg->name)
                            ->orWhereRaw('LOWER(program_name) = ?', [strtolower($legacyProg->slug)]);
                    })
                    ->get() : collect();
            }

            foreach ($courses as $course) {
                /** @var Course $course */
                $totalLessons = $course->modules()->withCount('lessons')->get()->sum('lessons_count');
                CourseEnrollment::firstOrCreate(
                    ['user_id' => $user->id, 'course_id' => $course->id],
                    [
                        'total_lessons' => $totalLessons,
                        'progress_percentage' => 0,
                        'completed_lessons' => 0,
                    ]
                );
            }
        }

        $totalSessions = CbtSession::where('user_id', $user->id)->count();
        $bestScore = CbtSession::where('user_id', $user->id)
            ->where('status', 'submitted')
            ->max('score') ?? 0;
        $recentSessions = CbtSession::where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get(['id', 'exam_title', 'exam_type', 'score', 'status', 'submitted_at', 'created_at']);

        $enrollments = CourseEnrollment::where('user_id', $user->id)->with('course')->latest('updated_at')->get();

        foreach ($enrollments as $enr) {
            if (($enr->progress_percentage ?? 0) > 100) {
                $enr->progress_percentage = 100;
                $enr->total_lessons = max((int) $enr->total_lessons, (int) $enr->completed_lessons);
                if (! $enr->completed_at) {
                    $enr->completed_at = now();
                }
                $enr->save();
            }
        }

        $completedLessonsCount = LessonProgress::where('user_id', $user->id)
            ->where('is_completed', true)
            ->count();

        $elearningStats = [
            'enrolled_courses' => $enrollments->count(),
            'completed_courses' => $enrollments->where('progress_percentage', '>=', 100)->count(),
            'completed_lessons' => max($completedLessonsCount, (int) $enrollments->sum('completed_lessons')),
            'certificates' => $enrollments->whereNotNull('completed_at')->count(),
        ];

        $publishedPackages = LearningPackage::where('is_published', true)
            ->withCount(['courses' => function ($q) {
                $q->where('is_active', true);
            }])
            ->get();

        if ($publishedPackages->isNotEmpty()) {
            $availablePrograms = $publishedPackages->map(function ($p) use ($user) {
                $isCurrent = strtolower($user->program ?? '') === strtolower($p->slug)
                    || strtolower($user->program ?? '') === strtolower($p->name);

                $priceVal = (float) $p->price;
                $discountVal = (float) ($p->discount_price ?? 0);
                $hasStrike = $discountVal > 0 && $discountVal !== $priceVal;
                $finalVal = $hasStrike ? min($priceVal, $discountVal) : $priceVal;
                $strikeVal = $hasStrike ? max($priceVal, $discountVal) : null;

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'icon' => '🚀',
                    'thumbnail' => $p->thumbnail,
                    'description' => $p->description,
                    'cbt_quota' => $p->cbt_quota,
                    'price' => 'Rp '.number_format($finalVal, 0, ',', '.'),
                    'strike_price' => $strikeVal !== null ? 'Rp '.number_format($strikeVal, 0, ',', '.') : null,
                    'price_period' => '/paket',
                    'courses_count' => $p->courses_count,
                    'features' => is_array($p->features) ? $p->features : [],
                    'is_current' => $isCurrent,
                    'is_popular' => false,
                ];
            });
        } else {
            $availablePrograms = Program::where('is_active', true)
                ->withCount(['courses' => function ($q) {
                    $q->where('is_active', true);
                }])
                ->orderBy('sort_order')
                ->get()
                ->map(function ($p) use ($user) {
                    $isCurrent = strtolower($user->program ?? '') === strtolower($p->slug)
                        || strtolower($user->program ?? '') === strtolower($p->name);

                    return [
                        'id' => $p->id,
                        'name' => $p->name,
                        'slug' => $p->slug,
                        'icon' => $p->icon ?? '🚀',
                        'thumbnail' => $p->thumbnail ?? null,
                        'description' => $p->description ?? null,
                        'cbt_quota' => $p->cbt_quota ?? null,
                        'price' => $p->price,
                        'strike_price' => null,
                        'price_period' => $p->price_period ?? '/bulan',
                        'courses_count' => $p->courses_count,
                        'features' => is_array($p->features) ? $p->features : [],
                        'is_current' => $isCurrent,
                        'is_popular' => (bool) $p->is_popular,
                    ];
                });
        }

        // Prioritize courses with active progress (> 0%)
        $activeWithProgress = $enrollments->filter(fn ($enr) => ($enr->progress_percentage ?? 0) > 0)->sortByDesc('progress_percentage')->values();
        $recentCourses = $activeWithProgress->isNotEmpty()
            ? $activeWithProgress->take(5)
            : $enrollments->take(5)->values();

        return response()->json([
            'dashboard_type' => 'student',
            'user' => [
                'name' => $user->name,
                'program' => $user->program,
                'nisn' => $user->nisn,
                'school' => $user->school,
            ],
            'available_programs' => $availablePrograms,
            'stats' => [
                'total_sessions' => $totalSessions,
                'best_score' => $bestScore,
                'completed' => CbtSession::where('user_id', $user->id)->where('status', 'submitted')->count(),
            ],
            'elearning_stats' => $elearningStats,
            'recent_sessions' => $recentSessions,
            'recent_courses' => $recentCourses,
        ]);
    }

    public function enrollProgram(Request $request): JsonResponse
    {
        $request->validate([
            'program_id' => 'required',
        ]);

        $user = auth('api')->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $learningPkg = LearningPackage::where('is_published', true)
            ->where(function ($q) use ($request) {
                $q->where('id', $request->program_id)
                    ->orWhere('slug', $request->program_id);
            })
            ->first();

        if ($learningPkg) {
            $user->program = $learningPkg->name;
            $user->save();
            $courses = $learningPkg->courses()->where('is_active', true)->get();
            $enrolledProgram = $learningPkg;
        } else {
            $legacyProg = Program::where('is_active', true)
                ->where(function ($q) use ($request) {
                    $q->where('id', $request->program_id)
                        ->orWhere('slug', $request->program_id);
                })
                ->firstOrFail();

            $user->program = strtolower($legacyProg->slug ?: $legacyProg->name);
            $user->save();
            $courses = Course::where('is_active', true)
                ->where(function ($q) use ($legacyProg) {
                    $q->where('program_id', $legacyProg->id)
                        ->orWhere('program_name', $legacyProg->name)
                        ->orWhereRaw('LOWER(program_name) = ?', [strtolower($legacyProg->slug)]);
                })
                ->get();
            $enrolledProgram = $legacyProg;
        }

        $enrolledCount = 0;
        foreach ($courses as $course) {
            $totalLessons = $course->modules()->withCount('lessons')->get()->sum('lessons_count');
            CourseEnrollment::firstOrCreate(
                ['user_id' => $user->id, 'course_id' => $course->id],
                ['total_lessons' => $totalLessons]
            );
            $enrolledCount++;
        }

        return response()->json([
            'message' => "Selamat! Anda berhasil mengambil Program {$enrolledProgram->name}.",
            'program' => [
                'id' => $enrolledProgram->id,
                'name' => $enrolledProgram->name,
                'slug' => $enrolledProgram->slug,
            ],
            'enrolled_courses_count' => $enrolledCount,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roles->first()?->name,
                'program' => $user->program,
                'nisn' => $user->nisn,
                'school' => $user->school,
            ],
        ]);

    }

    private function tutorDashboard($user): JsonResponse
    {
        // Tutor specific metrics
        $tutorStats = [
            'my_courses' => Course::where('instructor_id', $user->id)->count(),
            'total_students' => User::role('siswa', 'api')->count(),
            'active_exams' => Exam::count(),
            'forum_unanswered' => ForumPost::doesntHave('replies')->count(),
        ];

        return response()->json([
            'dashboard_type' => 'tutor',
            'user' => [
                'name' => $user->name,
                'roles' => $user->getRoleNames(),
            ],
            'tutor_stats' => $tutorStats,
        ]);
    }

    private function adminDashboard($user): JsonResponse
    {
        $totalSiswa = User::role('siswa', 'api')->count();
        $totalCourses = Course::count();
        $totalExams = Exam::count();
        $totalCbtSessions = CbtSession::count();
        $completedSessionsCount = CbtSession::where('status', 'submitted')->count();
        $ongoingSessionsCount = CbtSession::where('status', 'ongoing')->count();

        $adminStats = [
            'total_users' => User::count(),
            'total_siswa' => $totalSiswa,
            'total_courses' => $totalCourses,
            'total_exams' => $totalExams,
            'total_cbt_sessions' => $totalCbtSessions,
            'completed_cbt_sessions' => $completedSessionsCount,
            'ongoing_cbt_sessions' => $ongoingSessionsCount,
            'recent_users' => User::latest()->take(5)->get(['id', 'name', 'email', 'created_at']),
        ];

        // 1. Course Statistics
        $totalEnrollments = CourseEnrollment::count();
        $completedEnrollments = CourseEnrollment::where('progress_percentage', '>=', 100)->count();
        $avgCourseProgress = round(CourseEnrollment::avg('progress_percentage') ?? 0, 1);
        $totalLessons = Lesson::count();
        $totalModules = Module::count();

        $topCourses = Course::withCount('enrollments')
            ->withAvg('enrollments as avg_progress', 'progress_percentage')
            ->orderByDesc('enrollments_count')
            ->take(5)
            ->get(['id', 'title', 'category', 'program_name', 'is_active', 'rating', 'total_reviews', 'thumbnail']);

        $recentEnrollments = CourseEnrollment::with([
            'user:id,name,email',
            'course:id,title,category',
        ])
            ->latest('updated_at')
            ->take(5)
            ->get(['id', 'user_id', 'course_id', 'progress_percentage', 'completed_lessons', 'total_lessons', 'updated_at']);

        $courseCategories = Course::select('category', DB::raw('count(*) as count'))
            ->whereNotNull('category')
            ->groupBy('category')
            ->orderByDesc('count')
            ->take(6)
            ->get();

        $courseStats = [
            'total_courses' => $totalCourses,
            'active_courses' => Course::where('is_active', true)->count(),
            'total_enrollments' => $totalEnrollments,
            'completed_enrollments' => $completedEnrollments,
            'avg_progress' => $avgCourseProgress,
            'total_lessons' => $totalLessons,
            'total_modules' => $totalModules,
            'top_courses' => $topCourses,
            'recent_enrollments' => $recentEnrollments,
            'categories' => $courseCategories,
        ];

        // 2. CBT Exam Statistics
        $avgScore = round(CbtSession::where('status', 'submitted')->avg('score') ?? 0, 1);
        $maxScore = CbtSession::where('status', 'submitted')->max('score') ?? 0;
        $minScore = CbtSession::where('status', 'submitted')->min('score') ?? 0;
        $passCount = CbtSession::where('status', 'submitted')->where('score', '>=', 70)->count();
        $passRate = $completedSessionsCount > 0 ? round(($passCount / $completedSessionsCount) * 100, 1) : 0;

        $recentCbtSessions = CbtSession::with(['user:id,name,email', 'exam:id,title'])
            ->latest()
            ->take(6)
            ->get(['id', 'user_id', 'exam_id', 'exam_title', 'exam_type', 'score', 'status', 'started_at', 'submitted_at', 'created_at']);

        $examsPerformance = Exam::with(['examType:id,name,code'])
            ->withCount([
                'questions',
                'sessions as total_sessions_count',
                'sessions as completed_sessions_count' => function ($q) {
                    $q->where('status', 'submitted');
                },
            ])
            ->withAvg(['sessions as avg_score' => function ($q) {
                $q->where('status', 'submitted');
            }], 'score')
            ->withMax(['sessions as max_score' => function ($q) {
                $q->where('status', 'submitted');
            }], 'score')
            ->take(5)
            ->get(['id', 'title', 'duration_minutes', 'is_active', 'exam_type_id']);

        $cbtStats = [
            'total_exams' => $totalExams,
            'active_exams' => Exam::where('is_active', true)->count(),
            'total_questions' => Question::count(),
            'total_sessions' => $totalCbtSessions,
            'completed_sessions' => $completedSessionsCount,
            'ongoing_sessions' => $ongoingSessionsCount,
            'avg_score' => $avgScore,
            'highest_score' => $maxScore,
            'lowest_score' => $minScore,
            'pass_rate' => $passRate,
            'recent_sessions' => $recentCbtSessions,
            'exams_performance' => $examsPerformance,
        ];

        return response()->json([
            'dashboard_type' => 'admin',
            'user' => [
                'name' => $user->name,
                'roles' => $user->getRoleNames(),
            ],
            'admin_stats' => $adminStats,
            'course_stats' => $courseStats,
            'cbt_stats' => $cbtStats,
        ]);
    }

    private function schoolAdminDashboard($user): JsonResponse
    {
        $school = $user->school_id ? School::find($user->school_id) : null;

        if (! $school) {
            return response()->json([
                'dashboard_type' => 'admin_sekolah',
                'user' => [
                    'name' => $user->name,
                    'roles' => $user->getRoleNames(),
                ],
                'message' => 'Akun Anda belum terhubung dengan sekolah mana pun. Silakan hubungi Admin SkorPluss.',
            ]);
        }

        $totalStudents = $school->students()->count();
        $activeStudents = $school->students()->where('is_active', true)->count();

        // Get student IDs for this school
        $studentIds = $school->students()->pluck('id');

        $totalCbtSessions = CbtSession::whereIn('user_id', $studentIds)->count();
        $completedSessions = CbtSession::whereIn('user_id', $studentIds)
            ->where('status', 'submitted')
            ->count();
        $avgScore = round(CbtSession::whereIn('user_id', $studentIds)
            ->where('status', 'submitted')
            ->avg('score') ?? 0, 1);

        $recentStudents = $school->students()
            ->latest()
            ->take(5)
            ->get(['id', 'name', 'email', 'nisn', 'program', 'created_at']);

        $recentSessions = CbtSession::whereIn('user_id', $studentIds)
            ->with(['user:id,name,email'])
            ->latest()
            ->take(5)
            ->get(['id', 'user_id', 'exam_title', 'exam_type', 'score', 'status', 'submitted_at', 'created_at']);

        // Analitik Peningkatan Siswa Sekolah berbasis Machine Learning (IRT & BKT)
        $allSchoolStudents = $school->students()
            ->with(['studentProfile', 'profile', 'schoolEntity'])
            ->get();

        $interventionStudents = app(AdminReportDashboardController::class)
            ->formatStudentsWithIntervention($allSchoolStudents);

        $atRiskStudents = $interventionStudents->filter(fn ($s) => $s['follow_up']['status_key'] === 'perlu_tindak_lanjut')->values();
        $advancedStudents = $interventionStudents->filter(fn ($s) => $s['follow_up']['status_key'] === 'mastered')->values();
        $strengtheningStudents = $interventionStudents->filter(fn ($s) => $s['follow_up']['status_key'] === 'butuh_penguatan')->values();
        $competitiveStudents = $interventionStudents->filter(fn ($s) => $s['follow_up']['status_key'] === 'kompetitif')->values();

        $scoresList = $interventionStudents->pluck('irt.predicted_utbk_score')->filter();
        $avgPredictedUtbk = $scoresList->isNotEmpty() ? (int) round($scoresList->avg()) : 500;

        $masteryList = $interventionStudents->pluck('bkt.mastery_percentage')->filter();
        $avgBktMastery = $masteryList->isNotEmpty() ? (int) round($masteryList->avg()) : 0;

        return response()->json([
            'dashboard_type' => 'admin_sekolah',
            'user' => [
                'name' => $user->name,
                'roles' => $user->getRoleNames(),
            ],
            'school' => [
                'id' => $school->id,
                'name' => $school->name,
                'npsn' => $school->npsn,
                'logo' => $school->logo,
            ],
            'stats' => [
                'total_students' => $totalStudents,
                'active_students' => $activeStudents,
                'total_cbt_sessions' => $totalCbtSessions,
                'completed_sessions' => $completedSessions,
                'avg_score' => $avgScore,
            ],
            'ml_growth' => [
                'avg_predicted_utbk' => $avgPredictedUtbk,
                'avg_bkt_mastery' => $avgBktMastery,
                'students_at_risk_count' => $atRiskStudents->count(),
                'students_advanced_count' => $advancedStudents->count(),
                'students_strengthening_count' => $strengtheningStudents->count(),
                'students_competitive_count' => $competitiveStudents->count(),
                'priority_at_risk_students' => $atRiskStudents->take(5),
                'top_advanced_students' => $advancedStudents->take(5),
            ],
            'recent_students' => $recentStudents,
            'recent_sessions' => $recentSessions,
        ]);
    }
}
