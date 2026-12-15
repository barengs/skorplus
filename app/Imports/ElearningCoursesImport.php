<?php

namespace App\Imports;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Program;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ElearningCoursesImport implements ToCollection, WithHeadingRow
{
    protected int $importedCoursesCount = 0;

    protected int $updatedCoursesCount = 0;

    protected int $importedLessonsCount = 0;

    protected int $skippedCount = 0;

    /**
     * @var array<int, string>
     */
    protected array $skippedDetails = [];

    /**
     * @var array<int, string>
     */
    protected array $errors = [];

    public function __construct(
        protected bool $restoreExisting = false
    ) {}

    public function collection(Collection $rows): void
    {
        /** @var array<string, Course> $handledCoursesByKey */
        $handledCoursesByKey = [];
        /** @var array<string, bool> $skippedCourseKeys */
        $skippedCourseKeys = [];
        /** @var array<string, Module> $handledModulesByKey */
        $handledModulesByKey = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2; // +2: heading row is 1 and collection index is 0-based

            $title = trim((string) ($row['judul_kursus'] ?? $row['title'] ?? $row['nama_kursus'] ?? ''));
            $rawSlug = trim((string) ($row['slug_kursus'] ?? $row['slug'] ?? ''));
            $rawCategory = trim((string) ($row['kategori'] ?? $row['category'] ?? ''));
            $rawModule = trim((string) ($row['modul'] ?? $row['module_title'] ?? ''));
            $rawLesson = trim((string) ($row['judul_materi'] ?? $row['lesson_title'] ?? ''));

            if ($title === '' && $rawSlug === '' && $rawCategory === '' && $rawModule === '' && $rawLesson === '') {
                continue;
            }

            if ($title === '') {
                $this->errors[] = "Baris {$lineNumber}: Judul kursus wajib diisi.";

                continue;
            }

            $baseSlug = $rawSlug !== '' ? Str::slug($rawSlug) : Str::slug($title);
            if ($baseSlug === '') {
                $this->errors[] = "Baris {$lineNumber}: Judul atau slug kursus tidak valid.";

                continue;
            }

            $courseKey = mb_strtolower($baseSlug);

            if (isset($skippedCourseKeys[$courseKey])) {
                continue;
            }

            $category = trim((string) ($row['kategori'] ?? $row['category'] ?? ''));
            if ($category === '') {
                $category = 'Umum';
            }

            $description = $this->nullableTrimmed($row['deskripsi_kursus'] ?? $row['description'] ?? null);
            $programName = $this->nullableTrimmed($row['program'] ?? $row['program_name'] ?? null);
            $instructorName = $this->nullableTrimmed($row['instruktur'] ?? $row['instructor_name'] ?? null);
            $thumbnail = $this->nullableTrimmed($row['thumbnail_kursus'] ?? $row['thumbnail'] ?? null);

            $rawStatus = strtolower(trim((string) ($row['status_kursus'] ?? $row['status'] ?? 'publish')));
            $isActive = ! in_array($rawStatus, ['draft', 'nonaktif', 'tidak aktif', 'inactive', '0', 'false', 'tidak', 'no', 'n'], true);

            $isPopular = $this->parseBool($row['populer'] ?? $row['is_popular'] ?? null);
            $isBestseller = $this->parseBool($row['terlaris'] ?? $row['is_bestseller'] ?? null);

            $programId = null;
            if ($programName !== null) {
                $matchedProgram = Program::query()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($programName)])
                    ->orWhere('slug', Str::slug($programName))
                    ->first();
                $programId = $matchedProgram?->id;
            }

            $moduleTitle = $this->nullableTrimmed($row['modul'] ?? $row['module_title'] ?? null);
            $rawModuleOrder = $row['urutan_modul'] ?? $row['module_sort_order'] ?? null;
            $moduleOrder = is_numeric($rawModuleOrder) ? (int) $rawModuleOrder : null;

            $lessonTitle = $this->nullableTrimmed($row['judul_materi'] ?? $row['lesson_title'] ?? null);
            $rawType = strtolower(trim((string) ($row['tipe_materi'] ?? $row['type'] ?? 'reading')));
            $lessonType = in_array($rawType, ['video', 'reading', 'quiz', 'assignment'], true) ? $rawType : 'reading';

            if ($lessonTitle !== null && $moduleTitle === null) {
                $this->errors[] = "Baris {$lineNumber}: Kolom 'modul' wajib diisi bila mengisi 'judul_materi'.";

                continue;
            }

            DB::beginTransaction();
            try {
                if (isset($handledCoursesByKey[$courseKey])) {
                    $course = $handledCoursesByKey[$courseKey];
                } else {
                    $existingCourse = Course::query()
                        ->where('slug', $baseSlug)
                        ->orWhereRaw('LOWER(title) = ?', [mb_strtolower($title)])
                        ->first();

                    if ($existingCourse && ! $this->restoreExisting) {
                        DB::rollBack();
                        $skippedCourseKeys[$courseKey] = true;
                        $this->skippedCount++;
                        $this->skippedDetails[] = "Baris {$lineNumber}: Kursus '{$title}' sudah terdaftar — dilewati.";

                        continue;
                    }

                    if ($existingCourse) {
                        $existingCourse->update([
                            'title' => $title,
                            'category' => $category,
                            'description' => $description ?? $existingCourse->description,
                            'program_id' => $programId ?? $existingCourse->program_id,
                            'program_name' => $programName ?? $existingCourse->program_name,
                            'instructor_name' => $instructorName ?? $existingCourse->instructor_name,
                            'thumbnail' => $thumbnail ?? $existingCourse->thumbnail,
                            'is_active' => $isActive,
                            'is_popular' => $isPopular,
                            'is_bestseller' => $isBestseller,
                            'has_certificate' => true,
                        ]);

                        $course = $existingCourse;
                        $this->updatedCoursesCount++;
                    } else {
                        $nextSortOrder = (int) (Course::max('sort_order') ?? 0) + 1;
                        $course = Course::create([
                            'title' => $title,
                            'slug' => $baseSlug,
                            'category' => $category,
                            'description' => $description,
                            'program_id' => $programId,
                            'program_name' => $programName,
                            'instructor_name' => $instructorName,
                            'thumbnail' => $thumbnail,
                            'is_active' => $isActive,
                            'is_popular' => $isPopular,
                            'is_bestseller' => $isBestseller,
                            'has_certificate' => true,
                            'sort_order' => $nextSortOrder,
                        ]);

                        $this->importedCoursesCount++;
                    }

                    $handledCoursesByKey[$courseKey] = $course;
                }

                if ($moduleTitle !== null) {
                    $moduleKey = $course->id.'|'.mb_strtolower($moduleTitle);
                    if (isset($handledModulesByKey[$moduleKey])) {
                        $module = $handledModulesByKey[$moduleKey];
                    } else {
                        $module = Module::query()
                            ->where('course_id', $course->id)
                            ->whereRaw('LOWER(title) = ?', [mb_strtolower($moduleTitle)])
                            ->first();

                        if (! $module) {
                            $nextModuleSort = $moduleOrder ?? ((int) ($course->modules()->max('sort_order') ?? 0) + 1);
                            $module = $course->modules()->create([
                                'title' => $moduleTitle,
                                'sort_order' => $nextModuleSort,
                            ]);
                        } elseif ($moduleOrder !== null) {
                            $module->update(['sort_order' => $moduleOrder]);
                        }

                        $handledModulesByKey[$moduleKey] = $module;
                    }

                    if ($lessonTitle !== null) {
                        $videoUrl = $this->nullableTrimmed($row['url_video'] ?? $row['video_url'] ?? null);
                        $rawDuration = $row['durasi_detik'] ?? $row['duration_seconds'] ?? null;
                        $durationSeconds = is_numeric($rawDuration) && (int) $rawDuration >= 0 ? (int) $rawDuration : 0;
                        $summary = $this->nullableTrimmed($row['ringkasan_materi'] ?? $row['summary'] ?? null);
                        $content = $this->nullableTrimmed($row['konten_materi'] ?? $row['content'] ?? null);
                        $attachmentPdf = $this->nullableTrimmed($row['lampiran_pdf'] ?? $row['attachment_pdf'] ?? null);
                        $rawMinScore = $row['skor_lulus_min'] ?? $row['min_pass_score'] ?? null;
                        $minPassScore = is_numeric($rawMinScore) ? max(0, min(100, (int) $rawMinScore)) : 60;
                        $isPreview = $this->parseBool($row['preview_gratis'] ?? $row['is_preview'] ?? null);
                        $rawLessonSort = $row['urutan_materi'] ?? $row['lesson_sort_order'] ?? null;
                        $lessonSortOrder = is_numeric($rawLessonSort)
                            ? (int) $rawLessonSort
                            : ((int) ($module->lessons()->max('sort_order') ?? 0) + 1);

                        $lessonPayload = [
                            'title' => $lessonTitle,
                            'type' => $lessonType,
                            'video_url' => $videoUrl,
                            'duration_seconds' => $durationSeconds,
                            'summary' => $summary,
                            'content' => $content,
                            'attachment_pdf' => $attachmentPdf,
                            'min_pass_score' => $minPassScore,
                            'is_preview' => $isPreview,
                            'sort_order' => $lessonSortOrder,
                        ];

                        $existingLesson = Lesson::query()
                            ->where('module_id', $module->id)
                            ->whereRaw('LOWER(title) = ?', [mb_strtolower($lessonTitle)])
                            ->first();

                        if ($existingLesson) {
                            $existingLesson->update($lessonPayload);
                        } else {
                            $module->lessons()->create($lessonPayload);
                            $this->importedLessonsCount++;
                        }
                    }
                }

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->errors[] = "Baris {$lineNumber}: Gagal mengimpor kursus '{$title}' ({$e->getMessage()})";
            }
        }
    }

    public function getImportedCount(): int
    {
        return $this->importedCoursesCount;
    }

    public function getUpdatedCount(): int
    {
        return $this->updatedCoursesCount;
    }

    public function getImportedLessonsCount(): int
    {
        return $this->importedLessonsCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /**
     * @return array<int, string>
     */
    public function getSkippedDetails(): array
    {
        return $this->skippedDetails;
    }

    /**
     * @return array<int, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return ($trimmed === '' || $trimmed === '-') ? null : $trimmed;
    }

    private function parseBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'ya', 'yes', 'y', 'aktif'], true);
    }
}
