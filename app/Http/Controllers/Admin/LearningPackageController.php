<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LearningPackagesExport;
use App\Exports\LearningPackagesTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\LearningPackagesImport;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Exam;
use App\Models\LearningPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LearningPackageController extends Controller
{
    public function index()
    {
        $packages = LearningPackage::with(['courses', 'exams'])->paginate(15);

        return response()->json($packages);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'thumbnail' => 'nullable|string',
            'features' => 'nullable|array',
            'is_published' => 'boolean',
            'cbt_quota' => 'nullable|integer|min:0',
            'course_ids' => 'nullable|array',
            'exam_ids' => 'nullable|array',
        ]);

        $validated['slug'] = Str::slug($validated['name']);

        $package = LearningPackage::create($validated);

        if (! empty($validated['course_ids'])) {
            $package->courses()->sync($validated['course_ids']);
        }

        if (! empty($validated['exam_ids'])) {
            $package->exams()->sync($validated['exam_ids']);
        }

        return response()->json($package->load(['courses', 'exams']), 201);
    }

    public function show($id)
    {
        $package = LearningPackage::with([
            'courses' => function ($query) {
                $query->withCount(['modules', 'enrollments'])
                    ->with(['instructor', 'modules.lessons']);
            },
            'exams' => function ($query) {
                $query->with('examType:id,name,code')->withCount('questions');
            },
        ])->findOrFail($id);

        return response()->json($package);
    }

    public function update(Request $request, $id)
    {
        $package = LearningPackage::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'thumbnail' => 'nullable|string',
            'features' => 'nullable|array',
            'is_published' => 'boolean',
            'cbt_quota' => 'nullable|integer|min:0',
            'course_ids' => 'nullable|array',
            'exam_ids' => 'nullable|array',
        ]);

        if ($validated['name'] !== $package->name) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $package->update($validated);

        if (isset($validated['course_ids'])) {
            $package->courses()->sync($validated['course_ids']);
        }

        if (isset($validated['exam_ids'])) {
            $package->exams()->sync($validated['exam_ids']);
        }

        return response()->json($package->load(['courses', 'exams']));
    }

    public function destroy($id)
    {
        $package = LearningPackage::findOrFail($id);
        $package->delete();

        return response()->json(null, 204);
    }

    public function getCourses()
    {
        $courses = Course::select('id', 'title', 'slug', 'thumbnail')->get();

        return response()->json($courses);
    }

    public function getExams()
    {
        $exams = Exam::with('examType:id,name,code')
            ->withCount('questions')
            ->select('id', 'title', 'exam_type_id', 'duration_minutes', 'is_active', 'start_time', 'end_time', 'schedule_type')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json($exams);
    }

    /**
     * Export all learning packages to Excel (.xlsx) or CSV (.csv).
     */
    public function export(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $filename = 'data-paket-belajar-'.date('Y-m-d').'.'.$format;

        AuditLog::record(
            'EXPORT_LEARNING_PACKAGES',
            'Admin mengekspor data paket belajar ke '.strtoupper($format).'.',
            'learning_package'
        );

        return Excel::download(new LearningPackagesExport, $filename, $writerType);
    }

    /**
     * Download import template for learning packages (.xlsx or optional .csv).
     */
    public function downloadTemplate(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $filename = 'template-import-paket-belajar.'.$format;

        return Excel::download(new LearningPackagesTemplateExport, $filename, $writerType);
    }

    /**
     * Import learning packages from Excel (.xlsx, .xls) or CSV (.csv) file.
     */
    public function import(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|extensions:xlsx,xls,csv|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $import = new LearningPackagesImport;

            Excel::import($import, $request->file('file'));

            $imported = $import->getImportedCount();
            $skipped = $import->getSkippedCount();
            $skippedDetails = $import->getSkippedDetails();
            $errors = $import->getErrors();

            if (! empty($errors)) {
                AuditLog::record(
                    'IMPORT_LEARNING_PACKAGES',
                    "Admin mengimpor paket belajar (berhasil: {$imported}, dilewati: {$skipped}, gagal: ".count($errors).').',
                    'learning_package',
                    null,
                    ['errors' => $errors, 'skipped_details' => $skippedDetails]
                );

                return response()->json([
                    'message' => "Import selesai: {$imported} berhasil, {$skipped} dilewati, ".count($errors).' gagal.',
                    'imported' => $imported,
                    'skipped' => $skipped,
                    'skipped_details' => $skippedDetails,
                    'errors' => $errors,
                ], 207);
            }

            $message = $skipped > 0
                ? "Import selesai: {$imported} paket belajar berhasil diimpor, {$skipped} dilewati karena sudah terdaftar/duplikat."
                : "Berhasil mengimpor {$imported} paket belajar.";

            AuditLog::record(
                'IMPORT_LEARNING_PACKAGES',
                "Admin mengimpor paket belajar (berhasil: {$imported}, dilewati: {$skipped}).",
                'learning_package',
                null,
                ['imported_count' => $imported, 'skipped_count' => $skipped]
            );

            return response()->json([
                'message' => $message,
                'imported' => $imported,
                'skipped' => $skipped,
                'skipped_details' => $skippedDetails,
                'errors' => [],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Gagal mengimpor paket belajar: '.$e->getMessage()], 500);
        }
    }
}
