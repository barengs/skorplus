<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exports\UsersExport;
use App\Exports\UsersTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\UsersImport;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['roles', 'profile', 'studentProfile', 'tutorProfile', 'schoolAdminProfile', 'adminProfile']);

        if ($request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        if ($request->program) {
            $query->where('program', $request->program);
        }

        if ($request->class_level) {
            $cl = $request->class_level;
            $query->where(function ($q) use ($cl) {
                $q->whereHas('studentProfile', function ($sq) use ($cl) {
                    $sq->where('class_level', $cl)->orWhere('class_level_id', $cl);
                })->orWhereHas('profile', function ($pq) use ($cl) {
                    $pq->where('class_level', $cl)->orWhere('class_level_id', $cl);
                });
            });
        }

        $users = $query->latest()->get()->map(function (User $user) {
            return $this->formatUserPayload($user);
        });

        return response()->json($users);
    }

    private function formatUserPayload(User $user): array
    {
        $user->loadMissing(['roles', 'profile', 'studentProfile', 'tutorProfile', 'schoolAdminProfile', 'adminProfile', 'schoolEntity']);
        $resolved = $user->resolvedProfileAttributes();
        $data = $user->toArray();
        $data['roles'] = $user->getRoleNames();
        $data['profile_type'] = $resolved['profile_type'];
        $data['phone'] = $resolved['phone'];
        $data['gender'] = $resolved['gender'];
        $data['birth_year'] = $resolved['birth_year'];
        $data['address'] = $resolved['address'];
        $data['social_media'] = $resolved['social_media'] ?? [];
        $data['bio'] = $resolved['bio'];
        $data['class_level_id'] = $resolved['class_level_id'];
        $data['class_level'] = $resolved['class_level'];
        $data['target_campus'] = $resolved['target_campus'];
        $data['specialization'] = $resolved['specialization'];
        $data['alma_mater'] = $resolved['alma_mater'];
        $data['position'] = $resolved['position'];
        $data['department'] = $resolved['department'];
        $data['nip'] = $resolved['nip'];
        $data['is_on_trial'] = $user->isOnTrial();
        $data['trial_days_remaining'] = $user->trialDaysRemaining();
        $data['school_name'] = $user->schoolEntity?->name ?? $user->school;

        return $data;
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'nullable|string|min:6',
            'program' => 'nullable|string',
            'phone' => 'nullable|string',
            'school' => 'nullable|string',
            'school_id' => 'nullable|integer|exists:schools,id',
            'nisn' => 'nullable|string|unique:users',
            'class_level_id' => 'nullable|integer|exists:class_levels,id',
            'class_level' => 'nullable|string|max:100',
            'target_campus' => 'nullable|string|max:255',
            'specialization' => 'nullable|string|max:255',
            'alma_mater' => 'nullable|string|max:255',
            'position' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'nip' => 'nullable|string|max:50',
            'gender' => 'nullable|string|in:laki-laki,perempuan',
            'birth_year' => 'nullable|integer',
            'address' => 'nullable|string',
            'social_media' => 'nullable|array',
            'bio' => 'nullable|string',
            'is_active' => 'boolean',
            'role' => 'nullable|string|exists:roles,name',
        ]);

        $roleName = $validated['role'] ?? 'siswa';
        $nisn = isset($validated['nisn']) && trim((string) $validated['nisn']) !== ''
            ? trim((string) $validated['nisn'])
            : null;
        $rawPassword = ! empty($validated['password'])
            ? $validated['password']
            : (($roleName === 'siswa' && $nisn) ? $nisn : 'password123');
        $validated['password'] = Hash::make($rawPassword);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'program' => $validated['program'] ?? 'mandiri',
            'phone' => $validated['phone'] ?? null,
            'school' => $validated['school'] ?? null,
            'school_id' => $validated['school_id'] ?? null,
            'nisn' => $nisn,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $role = Role::where('name', $roleName)->where('guard_name', 'api')->first();
        if ($role) {
            $user->assignRole($role);
        }

        $user->syncRoleProfile([
            'role' => $roleName,
            'phone' => $validated['phone'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'birth_year' => $validated['birth_year'] ?? null,
            'address' => $validated['address'] ?? null,
            'social_media' => $validated['social_media'] ?? null,
            'bio' => $validated['bio'] ?? null,
            'class_level_id' => $validated['class_level_id'] ?? null,
            'class_level' => $validated['class_level'] ?? null,
            'target_campus' => $validated['target_campus'] ?? null,
            'specialization' => $validated['specialization'] ?? null,
            'alma_mater' => $validated['alma_mater'] ?? null,
            'position' => $validated['position'] ?? null,
            'department' => $validated['department'] ?? null,
            'nip' => $validated['nip'] ?? null,
        ]);

        return response()->json($this->formatUserPayload($user->fresh()), 201);
    }

    public function show(User $user)
    {
        $user->load(['roles', 'profile', 'studentProfile', 'tutorProfile', 'schoolAdminProfile', 'adminProfile', 'schoolEntity', 'cbtSessions' => function ($q) {
            $q->with('exam')->latest()->take(10);
        }]);

        return response()->json($this->formatUserPayload($user));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,'.$user->id,
            'program' => 'nullable|string',
            'phone' => 'nullable|string',
            'school' => 'nullable|string',
            'school_id' => 'nullable|integer|exists:schools,id',
            'nisn' => 'nullable|string|unique:users,nisn,'.$user->id,
            'class_level_id' => 'nullable|integer|exists:class_levels,id',
            'class_level' => 'nullable|string|max:100',
            'target_campus' => 'nullable|string|max:255',
            'specialization' => 'nullable|string|max:255',
            'alma_mater' => 'nullable|string|max:255',
            'position' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'nip' => 'nullable|string|max:50',
            'gender' => 'nullable|string|in:laki-laki,perempuan',
            'birth_year' => 'nullable|integer',
            'address' => 'nullable|string',
            'social_media' => 'nullable|array',
            'bio' => 'nullable|string',
            'is_active' => 'boolean',
            'role' => 'nullable|string|exists:roles,name',
        ]);

        $user->update([
            'name' => $validated['name'] ?? $user->name,
            'email' => $validated['email'] ?? $user->email,
            'program' => $validated['program'] ?? $user->program,
            'phone' => $validated['phone'] ?? $user->phone,
            'school' => $validated['school'] ?? $user->school,
            'school_id' => array_key_exists('school_id', $validated) ? $validated['school_id'] : $user->school_id,
            'nisn' => $validated['nisn'] ?? $user->nisn,
            'is_active' => $validated['is_active'] ?? $user->is_active,
        ]);

        if (isset($validated['role'])) {
            $role = Role::where('name', $validated['role'])->where('guard_name', 'api')->first();
            if ($role) {
                $user->syncRoles([$role]);
            }
        }

        $profileInput = $request->only([
            'phone',
            'gender',
            'birth_year',
            'address',
            'social_media',
            'bio',
            'class_level_id',
            'class_level',
            'target_campus',
            'specialization',
            'alma_mater',
            'position',
            'department',
            'nip',
            'role',
        ]);
        $user->syncRoleProfile($profileInput);

        return response()->json($this->formatUserPayload($user->fresh()));
    }

    public function destroy(User $user)
    {
        $user->delete();

        return response()->json(['message' => 'User deleted successfully']);
    }

    /**
     * Export users backup to Excel (.xlsx) or CSV (.csv).
     */
    public function export(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $filename = 'backup-data-pengguna-'.date('Y-m-d').'.'.$format;

        $role = $request->query('role') ? (string) $request->query('role') : null;
        $program = $request->query('program') ? (string) $request->query('program') : null;
        $search = $request->query('search') ? (string) $request->query('search') : null;

        AuditLog::record(
            'EXPORT_USERS_BACKUP',
            'Admin mengekspor backup data pengguna ke '.strtoupper($format).'.',
            'user'
        );

        return Excel::download(new UsersExport($role, $program, $search), $filename, $writerType);
    }

    /**
     * Download Excel or CSV template for importing/restoring users.
     */
    public function downloadTemplate(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $filename = 'template-import-data-pengguna.'.$format;

        return Excel::download(new UsersTemplateExport, $filename, $writerType);
    }

    /**
     * Import or restore users from Excel (.xlsx, .xls) or CSV (.csv).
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
            $import = new UsersImport($restoreExisting);

            Excel::import($import, $request->file('file'));

            $imported = $import->getImportedCount();
            $updated = $import->getUpdatedCount();
            $skipped = $import->getSkippedCount();
            $skippedDetails = $import->getSkippedDetails();
            $errors = $import->getErrors();

            if (! empty($errors)) {
                AuditLog::record(
                    'IMPORT_USERS_RESTORE',
                    "Admin melakukan restore/import pengguna (baru: {$imported}, diperbarui: {$updated}, dilewati: {$skipped}, gagal: ".count($errors).').',
                    'user',
                    null,
                    ['errors' => $errors, 'skipped_details' => $skippedDetails, 'mode' => $restoreExisting ? 'restore' : 'skip']
                );

                return response()->json([
                    'message' => "Proses selesai: {$imported} baru, {$updated} diperbarui, {$skipped} dilewati, ".count($errors).' gagal.',
                    'imported' => $imported,
                    'updated' => $updated,
                    'skipped' => $skipped,
                    'skipped_details' => $skippedDetails,
                    'errors' => $errors,
                ], 207);
            }

            $parts = [];
            if ($imported > 0) {
                $parts[] = "{$imported} pengguna baru ditambahkan";
            }
            if ($updated > 0) {
                $parts[] = "{$updated} pengguna dipulihkan/diperbarui";
            }
            if ($skipped > 0) {
                $parts[] = "{$skipped} dilewati karena sudah terdaftar/duplikat";
            }
            $message = ! empty($parts)
                ? 'Proses selesai: '.implode(', ', $parts).'.'
                : 'Tidak ada data pengguna baru yang diproses.';

            AuditLog::record(
                'IMPORT_USERS_RESTORE',
                "Admin melakukan restore/import pengguna (baru: {$imported}, diperbarui: {$updated}, dilewati: {$skipped}).",
                'user',
                null,
                ['imported_count' => $imported, 'updated_count' => $updated, 'skipped_count' => $skipped, 'mode' => $restoreExisting ? 'restore' : 'skip']
            );

            return response()->json([
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped,
                'skipped_details' => $skippedDetails,
                'errors' => [],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Gagal mengimpor/restore data pengguna: '.$e->getMessage()], 500);
        }
    }
}
