<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\LessonProgress;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ElearningController extends Controller
{
    public function courses(Request $request)
    {
        $user = auth('api')->user();
        $query = $this->buildPublicCourseQuery($user);

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s): void {
                $q->where('title', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%")
                    ->orWhere('instructor_name', 'like', "%{$s}%");
            });
        }

        $courses = $query->orderBy('sort_order')
            ->get()
            ->map(fn (Course $course): Course => $this->formatCatalogCourse($course));

        return response()->json($courses);
    }

    public function catalog(Request $request)
    {
        VisitorLog::recordGuestVisit($request, 'page', 'course_catalog', '/kursus', 'Katalog Kursus');
        $user = auth('api')->user();

        $allCourses = $this->buildPublicCourseQuery($user)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Course $course): Course => $this->formatCatalogCourse($course));

        $popularCourses = $allCourses->where('is_popular', true)->values();
        if ($popularCourses->isEmpty()) {
            $popularCourses = $allCourses->sortByDesc('rating')->take(6)->values();
        }

        $categories = $allCourses
            ->pluck('category')
            ->filter()
            ->map(fn ($category): string => trim((string) $category))
            ->filter()
            ->unique()
            ->values();

        return response()->json([
            'popular_courses' => $popularCourses,
            'courses' => $allCourses,
            'categories' => $categories,
        ]);
    }

    private function buildPublicCourseQuery(?User $user): Builder
    {
        return Course::with([
            'instructor:id,name',
            'program:id,name,slug',
            'learningPackages' => function ($pq): void {
                $pq->where('is_published', true)
                    ->select('learning_packages.id', 'learning_packages.name', 'learning_packages.slug');
            },
        ])
            ->withCount(['enrollments', 'modules', 'lessons'])
            ->where('is_active', true)
            ->when($user, function ($q) use ($user): void {
                $q->with(['enrollments' => function ($eq) use ($user): void {
                    $eq->where('user_id', $user->id);
                }]);
            });
    }

    private function formatCatalogCourse(Course $course): Course
    {
        $course->program?->setAppends([]);
        $course->participants = $course->enrollments_count ?? 0;
        $course->is_enrolled = $course->enrollments && $course->enrollments->count() > 0;
        $course->package_names = $course->relationLoaded('learningPackages')
            ? $course->learningPackages->pluck('name')->values()->all()
            : [];

        return $course;
    }

    public function courseDetail(Request $request, $slug)
    {
        $user = auth('api')->user();

        $course = Course::with([
            'instructor:id,name',
            'program:id,name,slug',
            'learningPackages' => function ($pq): void {
                $pq->where('is_published', true)
                    ->select('learning_packages.id', 'learning_packages.name', 'learning_packages.slug');
            },
            'modules' => function ($mq): void {
                $mq->orderBy('sort_order');
            },
            'modules.lessons' => function ($lq): void {
                $lq->orderBy('sort_order');
            },
        ])->where('slug', $slug)->firstOrFail();

        $course->program?->setAppends([]);
        $course->package_names = $course->learningPackages->pluck('name')->values()->all();

        VisitorLog::recordGuestVisit($request, 'course', 'course_detail', '/kursus/'.$course->slug, $course->title, $course->id);

        $course->is_enrolled = $user
            ? $course->enrollments()->where('user_id', $user->id)->exists()
            : false;

        $totalLessons = $course->modules->sum(fn ($m) => $m->lessons->count());
        $totalDurationSeconds = $course->modules->sum(fn ($m) => $m->lessons->sum('duration_seconds'));

        $course->stats = [
            'total_sections' => $course->modules->count(),
            'total_lessons' => $totalLessons,
            'total_duration_minutes' => round($totalDurationSeconds / 60),
            'has_preview' => $course->modules->some(fn ($m) => $m->lessons->some('is_preview')),
        ];

        return response()->json($course);
    }

    public function markComplete($lessonId)
    {
        $user = auth()->user();

        $progress = LessonProgress::updateOrCreate(
            ['user_id' => $user->id, 'lesson_id' => $lessonId],
            ['is_completed' => true]
        );

        return response()->json(['message' => 'Lesson marked as complete', 'progress' => $progress]);
    }
}
