<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Feature;
use App\Models\LandingHero;
use App\Models\LandingPromo;
use App\Models\LearningPackage;
use App\Models\News;
use App\Models\Program;
use App\Models\Review;
use App\Models\SchoolLearningPackage;
use App\Models\Stat;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Http\Request;

class LandingController extends Controller
{
    public function index(Request $request)
    {
        VisitorLog::recordGuestVisit($request, 'page', 'landing', '/', 'Beranda Landing Page');
        $studentReviews = Review::where('is_published', true)
            ->whereNotNull('comment')
            ->where('comment', '!=', '')
            ->with(['user', 'reviewable'])
            ->latest()
            ->take(15)
            ->get();

        $colors = [
            'from-blue-500 to-violet-600',
            'from-emerald-500 to-teal-600',
            'from-orange-500 to-amber-600',
            'from-violet-500 to-pink-600',
            'from-indigo-500 to-cyan-500',
            'from-rose-500 to-amber-500',
        ];

        // Also fetch any known PTN acceptance or high scores from Testimonial table to enrich matching users
        $testimonialsByName = Testimonial::all()->keyBy(fn ($item) => strtolower(trim($item->name)));

        $testimonials = $studentReviews->map(function ($r, $idx) use ($colors, $testimonialsByName) {
            $user = $r->user;
            $target = $r->reviewable;
            $targetTitle = $target?->title ?? $target?->name ?? 'Program SkorPluss';
            $targetType = ($r->reviewable_type === Program::class) ? 'Program' : 'Kursus';

            $name = $user?->name ?? 'Siswa SkorPluss';
            $school = $user?->school ?? ($user?->program ? 'Program '.ucfirst($user->program) : 'Siswa SkorPluss');

            // Match PTN acceptance & UTBK score if recorded
            $matchedTestimonial = $testimonialsByName->get(strtolower(trim($name)));
            $university = $matchedTestimonial?->university;
            $score = $matchedTestimonial?->score;

            $words = explode(' ', trim($name));
            $avatarText = count($words) >= 2
                ? strtoupper(substr($words[0], 0, 1).substr($words[1], 0, 1))
                : strtoupper(substr($name, 0, 2));

            return [
                'id' => $r->id,
                'name' => $name,
                'school' => $school,
                'university' => $university,
                'avatar' => $user?->avatar,
                'avatar_text' => $avatarText ?: 'SP',
                'avatar_color' => $colors[$idx % count($colors)],
                'rating' => (int) $r->rating,
                'comment' => $r->comment,
                'content' => $r->comment,
                'target_title' => $targetTitle,
                'target_type' => $targetType,
                'score' => $score,
                'date_formatted' => $r->created_at ? $r->created_at->translatedFormat('d M Y') : null,
                'is_from_student_review' => true,
            ];
        });

        if ($testimonials->isEmpty()) {
            $testimonials = Testimonial::where('is_active', true)->orderBy('sort_order')->get();
        }

        $learningPackages = LearningPackage::with(['courses' => function ($q) {
            $q->where('is_active', true)->orderBy('sort_order');
        }, 'exams'])
            ->where('is_published', true)
            ->get();

        $promo = LandingPromo::where('is_active', true)->latest()->first();
        if ($promo) {
            $promo->ensureEndsAtInitialized();
        }

        return response()->json([
            'hero' => LandingHero::where('is_active', true)->latest()->first(),
            'promo' => $promo,
            'stats' => Stat::where('is_active', true)->orderBy('sort_order')->get(),
            'features' => Feature::where('is_active', true)->orderBy('sort_order')->get(),
            'testimonials' => $testimonials,
            'learning_packages' => $learningPackages,
            'programs' => Program::with(['courses' => function ($q) {
                $q->where('is_active', true)->orderBy('sort_order');
            }])->where('is_active', true)->orderBy('sort_order')->get(),
            'news' => News::latestPublished()
                ->with('author:id,name')
                ->select([
                    'id',
                    'author_id',
                    'title',
                    'slug',
                    'excerpt',
                    'cover_image',
                    'status',
                    'published_at',
                ])
                ->take(3)
                ->get(),
        ]);
    }

    public function programDetail(Request $request, $slug)
    {
        $cleanSlug = str_replace('program-', '', strtolower($slug));

        $courseEagerLoad = function ($q): void {
            $q->where('is_active', true)
                ->withCount('enrollments')
                ->with([
                    'instructor:id,name',
                    'modules' => function ($mq): void {
                        $mq->select('id', 'course_id', 'title', 'sort_order')
                            ->orderBy('sort_order')
                            ->with(['lessons' => function ($lq): void {
                                $lq->select('id', 'module_id', 'title', 'type', 'duration_seconds', 'is_preview', 'sort_order')
                                    ->orderBy('sort_order');
                            }]);
                    },
                ])
                ->orderBy('sort_order');
        };

        // 1. Check in Program first (lightweight lookup)
        $program = Program::where('slug', $slug)
            ->orWhere('slug', $cleanSlug)
            ->orWhereRaw('LOWER(name) = ?', [$cleanSlug])
            ->orWhereRaw('LOWER(name) = ?', [strtolower(str_replace('-', ' ', $slug))])
            ->when(is_numeric($slug), fn ($q) => $q->orWhere('id', $slug))
            ->first();

        if ($program) {
            VisitorLog::recordGuestVisit($request, 'page', 'program', '/program/'.$slug, $program->name);
            $program->load(['courses' => $courseEagerLoad]);
            $allPrograms = Program::where('is_active', true)->orderBy('sort_order')->get()->each->setAppends([]);

            $user = auth('api')->user();
            $userCbtUsage = $user ? $program->getCbtUsageForUser($user) : null;
            $matchedPackageId = LearningPackage::where('is_published', true)
                ->where(function ($q) use ($program) {
                    $q->where('slug', $program->slug)
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($program->name)]);
                })
                ->value('id');
            $enrollmentContext = $this->buildEnrollmentContext($user, $matchedPackageId);

            return response()->json([
                'program' => $program,
                'courses' => $program->courses,
                'all_programs' => $allPrograms,
                'user_cbt_usage' => $userCbtUsage,
                'enrollment_access' => $enrollmentContext['enrollment_access'],
                'school_enrollment' => $enrollmentContext['school_enrollment'],
            ]);
        }

        // 2. Check in LearningPackage (Manajemen Paket)
        $pkg = LearningPackage::where('slug', $slug)
            ->orWhere('slug', $cleanSlug)
            ->orWhereRaw('LOWER(name) = ?', [$cleanSlug])
            ->orWhereRaw('LOWER(name) = ?', [strtolower(str_replace('-', ' ', $slug))])
            ->when(is_numeric($slug), fn ($q) => $q->orWhere('id', $slug))
            ->first();

        if ($pkg) {
            VisitorLog::recordGuestVisit($request, 'page', 'program', '/program/'.$slug, $pkg->name);
            $pkg->load(['courses' => $courseEagerLoad]);

            $allPackages = LearningPackage::where('is_published', true)->get()->map(function ($p) {
                $pricing = $this->formatPackagePricing($p);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'description' => $p->description,
                    'thumbnail' => $p->thumbnail,
                    'price' => $pricing['price'],
                    'strike_price' => $pricing['strike_price'],
                    'price_period' => '/paket',
                    'features' => $p->features ?? [],
                    'icon' => '📦',
                ];
            });

            $pricing = $this->formatPackagePricing($pkg);
            $user = auth('api')->user();
            $userCbtUsage = $user ? $pkg->getCbtUsageForUser($user) : null;
            $enrollmentContext = $this->buildEnrollmentContext($user, $pkg->id);

            $adaptedProgram = (object) [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'slug' => $pkg->slug,
                'description' => $pkg->description,
                'thumbnail' => $pkg->thumbnail,
                'price' => $pricing['price'],
                'strike_price' => $pricing['strike_price'],
                'savings_label' => $pricing['savings_label'],
                'price_period' => '/paket',
                'features' => $pkg->features ?? [],
                'color' => 'from-blue-700 to-violet-700',
                'ring_color' => 'ring-blue-400',
                'is_popular' => true,
                'rating' => (float) ($pkg->rating ?? 0),
                'total_reviews' => (int) ($pkg->total_reviews ?? 0),
                'learning_path' => $this->formatPackageLearningPath($pkg->courses),
                'courses' => $pkg->courses,
                'cbt_quota' => $pkg->cbt_quota,
            ];

            return response()->json([
                'program' => $adaptedProgram,
                'courses' => $pkg->courses,
                'all_programs' => $allPackages,
                'user_cbt_usage' => $userCbtUsage,
                'enrollment_access' => $enrollmentContext['enrollment_access'],
                'school_enrollment' => $enrollmentContext['school_enrollment'],
            ]);
        }

        abort(404, 'Paket atau Program tidak ditemukan');
    }

    /**
     * Build enrollment permission and school status payload for a package detail view.
     *
     * @return array{enrollment_access: array<string, mixed>, school_enrollment: ?array<string, mixed>}
     */
    private function buildEnrollmentContext(?User $user, ?int $learningPackageId): array
    {
        $isSchoolAdmin = (bool) ($user && $user->hasRole('admin_sekolah') && $user->school_id);
        $schoolEnrollment = null;

        if ($isSchoolAdmin && $learningPackageId) {
            $pkgRecord = SchoolLearningPackage::where('school_id', $user->school_id)
                ->where('learning_package_id', $learningPackageId)
                ->first();

            if ($pkgRecord) {
                $schoolEnrollment = [
                    'id' => $pkgRecord->id,
                    'learning_package_id' => $pkgRecord->learning_package_id,
                    'status' => $pkgRecord->status,
                    'payment_status' => $pkgRecord->payment_status,
                    'payment_reference' => $pkgRecord->payment_reference,
                    'payment_proof' => $pkgRecord->payment_proof,
                    'payment_notes' => $pkgRecord->payment_notes,
                    'current_contract_number' => $pkgRecord->current_contract_number,
                    'start_date' => $pkgRecord->start_date?->format('Y-m-d'),
                    'end_date' => $pkgRecord->end_date?->format('Y-m-d'),
                    'max_students' => $pkgRecord->max_students,
                    'paid_at' => $pkgRecord->paid_at?->toIso8601String(),
                ];
            }
        }

        return [
            'enrollment_access' => [
                'can_enroll' => (bool) ($isSchoolAdmin && $learningPackageId),
                'is_preview_only' => ! ($user && $user->hasRole('admin_sekolah')),
                'learning_package_id' => $learningPackageId,
            ],
            'school_enrollment' => $schoolEnrollment,
        ];
    }

    /**
     * Format price, strike-through price, and savings label for a learning package.
     *
     * @return array{price: string, strike_price: ?string, savings_label: ?string}
     */
    private function formatPackagePricing(LearningPackage $pkg): array
    {
        $priceVal = (float) $pkg->price;
        $discountVal = (float) ($pkg->discount_price ?? 0);
        $hasStrike = $discountVal > 0 && $discountVal !== $priceVal;
        $finalVal = $hasStrike ? min($priceVal, $discountVal) : $priceVal;
        $strikeVal = $hasStrike ? max($priceVal, $discountVal) : null;

        return [
            'price' => 'Rp '.number_format($finalVal, 0, ',', '.'),
            'strike_price' => $strikeVal !== null ? 'Rp '.number_format($strikeVal, 0, ',', '.') : null,
            'savings_label' => $strikeVal !== null ? 'Hemat Rp '.number_format($strikeVal - $finalVal, 0, ',', '.') : null,
        ];
    }

    /**
     * Build the structured learning_path array from a package's courses.
     *
     * @param  iterable<int, Course>  $courses
     * @return array<int, array<string, mixed>>
     */
    private function formatPackageLearningPath(iterable $courses): array
    {
        return collect($courses)->values()->map(function ($course, $index) {
            $modules = $course->modules ?? collect();
            $totalLessons = $modules->sum(fn ($m) => $m->lessons ? $m->lessons->count() : 0);
            $totalSeconds = $modules->sum(fn ($m) => $m->lessons ? $m->lessons->sum('duration_seconds') : 0);
            $totalMinutes = round($totalSeconds / 60);

            $milestones = $modules->map(function ($m) {
                $lCount = $m->lessons ? $m->lessons->count() : 0;

                return $m->title.($lCount > 0 ? " ({$lCount} Pelajaran)" : '');
            })->values()->all();

            $detailedModules = $modules->map(function ($m) {
                return [
                    'id' => $m->id,
                    'title' => $m->title,
                    'sort_order' => $m->sort_order,
                    'lessons_count' => $m->lessons ? $m->lessons->count() : 0,
                    'lessons' => ($m->lessons ?? collect())->map(function ($l) {
                        return [
                            'id' => $l->id,
                            'title' => $l->title,
                            'type' => $l->type,
                            'duration_seconds' => $l->duration_seconds,
                            'is_preview' => (bool) $l->is_preview,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();

            return [
                'step_number' => $index + 1,
                'phase' => 'Langkah '.($index + 1).' • '.($course->category ?: 'Materi Kursus'),
                'title' => $course->title,
                'course_id' => $course->id,
                'course_slug' => $course->slug,
                'category' => $course->category,
                'instructor' => $course->display_instructor,
                'thumbnail' => $course->thumbnail,
                'description' => $course->description,
                'duration' => $totalMinutes > 0 ? "~{$totalMinutes} Menit" : ($totalLessons > 0 ? "{$totalLessons} Materi" : 'Materi Terstruktur'),
                'badge' => $course->is_popular ? 'Kursus Unggulan' : 'Materi Inti',
                'total_modules' => $modules->count(),
                'total_lessons' => $totalLessons,
                'milestones' => $milestones,
                'modules' => $detailedModules,
            ];
        })->all();
    }
}
