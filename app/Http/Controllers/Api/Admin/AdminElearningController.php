<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exports\ElearningCoursesExport;
use App\Exports\ElearningCoursesTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\ElearningCoursesImport;
use App\Models\AuditLog;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminElearningController extends Controller
{
    public function index()
    {
        return response()->json(Course::orderBy('sort_order')->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
            'thumbnail' => 'nullable|string',
            'program_id' => 'nullable|exists:programs,id',
            'program_name' => 'nullable|string|max:255',
            'instructor_name' => 'nullable|string|max:255',
            'is_popular' => 'boolean',
            'is_bestseller' => 'boolean',
            'rating' => 'nullable|numeric|min:0|max:5',
            'total_reviews' => 'nullable|integer|min:0',
        ]);

        $validated['slug'] = Str::slug($validated['title']).'-'.time();
        $validated['sort_order'] = Course::max('sort_order') + 1;
        $validated['has_certificate'] = true; // Always true per request

        $course = Course::create($validated);

        return response()->json($course, 201);
    }

    public function show($id)
    {
        return response()->json(Course::with(['program', 'instructor'])->findOrFail($id));
    }

    public function update(Request $request, $id)
    {
        $course = Course::findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'category' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
            'thumbnail' => 'nullable|string',
            'program_id' => 'nullable|exists:programs,id',
            'program_name' => 'nullable|string|max:255',
            'instructor_name' => 'nullable|string|max:255',
            'is_popular' => 'boolean',
            'is_bestseller' => 'boolean',
            'rating' => 'nullable|numeric|min:0|max:5',
            'total_reviews' => 'nullable|integer|min:0',
        ]);

        if (isset($validated['title']) && $validated['title'] !== $course->title) {
            $validated['slug'] = Str::slug($validated['title']).'-'.time();
        }

        $course->update($validated);

        return response()->json($course);
    }

    public function destroy($id)
    {
        Course::destroy($id);

        return response()->json(null, 204);
    }

    /**
     * Export all E-Learning courses, modules, and lessons to Excel (.xlsx) or CSV (.csv).
     */
    public function export(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $filename = 'data-elearning-'.date('Y-m-d').'.'.$format;

        AuditLog::record(
            'EXPORT_ELEARNING',
            'Admin mengekspor data kursus & materi E-Learning ke '.strtoupper($format).'.',
            'course'
        );

        return Excel::download(new ElearningCoursesExport, $filename, $writerType);
    }

    /**
     * Download import template for E-Learning courses & lessons (.xlsx or .csv).
     */
    public function downloadTemplate(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $filename = 'template-import-elearning.'.$format;

        return Excel::download(new ElearningCoursesTemplateExport, $filename, $writerType);
    }

    /**
     * Import E-Learning courses, modules, and lessons from Excel (.xlsx, .xls) or CSV (.csv).
     */
    public function import(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|extensions:xlsx,xls,csv|max:10240',
            'mode' => 'nullable|string|in:skip,restore',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $restoreExisting = $request->input('mode', 'skip') === 'restore';

        try {
            $import = new ElearningCoursesImport($restoreExisting);

            Excel::import($import, $request->file('file'));

            $imported = $import->getImportedCount();
            $updated = $import->getUpdatedCount();
            $importedLessons = $import->getImportedLessonsCount();
            $skipped = $import->getSkippedCount();
            $skippedDetails = $import->getSkippedDetails();
            $errors = $import->getErrors();

            if (! empty($errors)) {
                AuditLog::record(
                    'IMPORT_ELEARNING',
                    "Admin mengimpor E-Learning (kursus baru: {$imported}, diperbarui: {$updated}, materi baru: {$importedLessons}, dilewati: {$skipped}, gagal: ".count($errors).').',
                    'course',
                    null,
                    ['errors' => $errors, 'skipped_details' => $skippedDetails]
                );

                return response()->json([
                    'message' => "Import selesai: {$imported} kursus baru, {$updated} diperbarui, {$importedLessons} materi, {$skipped} dilewati, ".count($errors).' gagal.',
                    'imported' => $imported,
                    'updated' => $updated,
                    'imported_lessons' => $importedLessons,
                    'skipped' => $skipped,
                    'skipped_details' => $skippedDetails,
                    'errors' => $errors,
                ], 207);
            }

            $parts = [];
            if ($imported > 0) {
                $parts[] = "{$imported} kursus baru ditambahkan";
            }
            if ($updated > 0) {
                $parts[] = "{$updated} kursus diperbarui";
            }
            if ($importedLessons > 0) {
                $parts[] = "{$importedLessons} materi ditambahkan";
            }
            if ($skipped > 0) {
                $parts[] = "{$skipped} kursus dilewati karena sudah terdaftar";
            }

            $message = ! empty($parts)
                ? 'Import selesai: '.implode(', ', $parts).'.'
                : 'Tidak ada data E-Learning baru yang diproses.';

            AuditLog::record(
                'IMPORT_ELEARNING',
                "Admin mengimpor E-Learning (kursus baru: {$imported}, diperbarui: {$updated}, materi baru: {$importedLessons}, dilewati: {$skipped}).",
                'course',
                null,
                ['imported' => $imported, 'updated' => $updated, 'imported_lessons' => $importedLessons, 'skipped' => $skipped]
            );

            return response()->json([
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'imported_lessons' => $importedLessons,
                'skipped' => $skipped,
                'skipped_details' => $skippedDetails,
                'errors' => [],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Gagal mengimpor data E-Learning: '.$e->getMessage()], 500);
        }
    }
}
