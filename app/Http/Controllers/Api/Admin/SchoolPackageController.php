<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LearningPackage;
use App\Models\School;
use App\Models\SchoolContractRenewal;
use App\Models\SchoolLearningPackage;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchoolPackageController extends Controller
{
    // List packages assigned to a school (Admin)
    public function index($schoolId): JsonResponse
    {
        $school = School::withCount(['students'])->findOrFail($schoolId);

        $packages = SchoolLearningPackage::with(['learningPackage.courses', 'renewals.renewedBy'])
            ->where('school_id', $schoolId)
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($p) use ($school) {
                /** @var SchoolLearningPackage $p */
                // Update status if expired
                if ($p->end_date && Carbon::parse($p->end_date)->isPast() && $p->status === 'active') {
                    $p->update(['status' => 'expired']);
                }

                $diff = $p->end_date ? (int) now()->startOfDay()->diffInDays(Carbon::parse($p->end_date)->startOfDay(), false) : 0;
                $isPendingPayment = $p->status === 'pending_payment'
                    || in_array($p->payment_status, ['unpaid', 'pending_verification'], true);
                $isExpired = (bool) ($p->end_date && ! in_array($p->status, ['pending_payment', 'rejected'], true) && $diff < 0);

                return [
                    'id' => $p->id,
                    'learning_package_id' => $p->learning_package_id,
                    'package_name' => $p->learningPackage?->name,
                    'package_description' => $p->learningPackage?->description,
                    'thumbnail' => $p->learningPackage?->thumbnail,
                    'features' => $p->learningPackage?->features ?? [],
                    'courses_count' => $p->learningPackage?->courses?->count() ?? 0,
                    'courses' => $p->learningPackage?->courses?->map(fn ($c) => [
                        'id' => $c->id,
                        'title' => $c->title,
                        'category' => $c->category,
                        'thumbnail' => $c->thumbnail,
                    ]) ?? [],
                    'current_contract_number' => $p->current_contract_number,
                    'start_date' => $p->start_date ? Carbon::parse($p->start_date)->format('Y-m-d') : null,
                    'end_date' => $p->end_date ? Carbon::parse($p->end_date)->format('Y-m-d') : null,
                    'max_students' => $p->max_students,
                    'current_students_count' => $school->students_count,
                    'status' => $p->status,
                    'payment_status' => $p->payment_status ?? 'paid',
                    'payment_proof' => $p->payment_proof,
                    'payment_reference' => $p->payment_reference,
                    'payment_notes' => $p->payment_notes,
                    'paid_at' => $p->paid_at ? Carbon::parse($p->paid_at)->toIso8601String() : null,
                    'is_pending_payment' => $isPendingPayment,
                    'days_remaining' => $diff,
                    'is_expired' => $isExpired,
                    'renewals_count' => $p->renewals->count(),
                    'latest_renewal' => $p->renewals->first(),
                ];
            });

        // Also fetch all available packages for dropdown
        $availablePackages = LearningPackage::where('is_published', true)
            ->select('id', 'name', 'slug', 'price', 'discount_price', 'thumbnail', 'description')
            ->get();

        return response()->json([
            'school' => [
                'id' => $school->id,
                'name' => $school->name,
                'email' => $school->email,
                'phone' => $school->phone,
                'students_count' => $school->students_count,
            ],
            'packages' => $packages,
            'available_packages' => $availablePackages,
            'total_students' => $school->students_count,
        ]);
    }

    // Assign a new package to school
    public function store(Request $request, $schoolId): JsonResponse
    {
        if (! $request->user()?->hasRole('admin')) {
            return response()->json(['message' => 'Hanya Admin SkorPluss yang dapat menetapkan paket secara langsung.'], 403);
        }

        $school = School::findOrFail($schoolId);

        $validated = $request->validate([
            'learning_package_id' => 'required|exists:learning_packages,id',
            'contract_number' => 'required|string|max:100',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'max_students' => 'nullable|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        // Check if already assigned
        $existing = SchoolLearningPackage::where('school_id', $schoolId)
            ->where('learning_package_id', $validated['learning_package_id'])
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Paket ini sudah ditetapkan ke sekolah ini. Silakan gunakan fitur Perpanjang Kontrak jika ingin memperbarui kontrak.',
            ], 422);
        }

        $package = SchoolLearningPackage::create([
            'school_id' => $schoolId,
            'learning_package_id' => $validated['learning_package_id'],
            'current_contract_number' => $validated['contract_number'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'max_students' => $validated['max_students'] ?? null,
            'status' => 'active',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'verified_by' => $request->user()?->id,
        ]);

        // Create initial renewal record
        SchoolContractRenewal::create([
            'school_learning_package_id' => $package->id,
            'contract_number' => $validated['contract_number'],
            'renewal_type' => 'initial',
            'previous_end_date' => null,
            'new_end_date' => $validated['end_date'],
            'quota_students' => $validated['max_students'] ?? null,
            'renewed_by' => $request->user()?->id,
            'renewal_date' => now()->toDateString(),
            'notes' => $validated['notes'] ?? 'Penetapan kontrak awal paket pembelajaran.',
        ]);

        AuditLog::record(
            action: 'ASSIGN_PACKAGE',
            description: "Menetapkan paket {$package->learningPackage?->name} ke sekolah {$school->name} (No Kontrak: {$validated['contract_number']})",
            module: 'sekolah',
            entity: $package
        );

        return response()->json([
            'message' => 'Paket berhasil ditetapkan ke sekolah!',
            'package' => $package->load('learningPackage'),
        ], 201);
    }

    // Renew contract for a package
    public function renew(Request $request, $schoolId, $packageId): JsonResponse
    {
        $school = School::findOrFail($schoolId);
        $package = SchoolLearningPackage::where('school_id', $schoolId)
            ->where('id', $packageId)
            ->firstOrFail();

        $validated = $request->validate([
            'contract_number' => 'required|string|max:100',
            'renewal_type' => 'required|in:renewal,upgrade_quota',
            'new_end_date' => 'required|date',
            'quota_students' => 'nullable|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $previousEndDate = $package->end_date;

        // Update package
        $package->update([
            'current_contract_number' => $validated['contract_number'],
            'end_date' => $validated['new_end_date'],
            'max_students' => $validated['quota_students'] ?? $package->max_students,
            'status' => 'active', // Reactivate if it was expired
        ]);

        // Create history log
        $renewal = SchoolContractRenewal::create([
            'school_learning_package_id' => $package->id,
            'contract_number' => $validated['contract_number'],
            'renewal_type' => $validated['renewal_type'],
            'previous_end_date' => $previousEndDate,
            'new_end_date' => $validated['new_end_date'],
            'quota_students' => $validated['quota_students'] ?? $package->max_students,
            'renewed_by' => $request->user()?->id,
            'renewal_date' => now()->toDateString(),
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLog::record(
            action: 'RENEW_CONTRACT',
            description: "Memperpanjang kontrak paket {$package->learningPackage?->name} sekolah {$school->name} s/d {$validated['new_end_date']} (No: {$validated['contract_number']})",
            module: 'sekolah',
            entity: $package
        );

        return response()->json([
            'message' => 'Kontrak paket berhasil diperpanjang!',
            'package' => $package->load(['learningPackage', 'renewals.renewedBy']),
        ]);
    }

    // History of renewals
    public function history($schoolId, $packageId): JsonResponse
    {
        $package = SchoolLearningPackage::where('school_id', $schoolId)
            ->where('id', $packageId)
            ->with(['learningPackage', 'renewals.renewedBy', 'school'])
            ->firstOrFail();

        return response()->json([
            'package' => $package,
            'renewals' => $package->renewals,
        ]);
    }

    // Remove or suspend package
    public function destroy($schoolId, $packageId): JsonResponse
    {
        $package = SchoolLearningPackage::where('school_id', $schoolId)
            ->where('id', $packageId)
            ->firstOrFail();

        $packageName = $package->learningPackage?->name;
        $school = $package->school;

        $package->delete();

        AuditLog::record(
            action: 'REMOVE_PACKAGE',
            description: "Mencabut paket {$packageName} dari sekolah {$school?->name}",
            module: 'sekolah'
        );

        return response()->json([
            'message' => 'Paket berhasil dicabut dari sekolah.',
        ]);
    }

    // Endpoint for School Admin to view their school's packages & contract
    public function mySchoolPackages(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole('admin_sekolah') || ! $user->school_id) {
            return response()->json(['message' => 'Hanya Admin Sekolah terdaftar yang dapat mengakses paket sekolah.'], 403);
        }

        return $this->index($user->school_id);
    }

    /**
     * Request package enrollment by registered School Admin with payment confirmation.
     */
    public function enrollBySchoolAdmin(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole('admin_sekolah') || ! $user->school_id) {
            return response()->json([
                'message' => 'Hanya Admin Sekolah terdaftar yang dapat mendaftarkan program sekolah.',
            ], 403);
        }

        $school = School::find($user->school_id);
        if (! $school) {
            return response()->json(['message' => 'Data sekolah tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'learning_package_id' => 'required|integer|exists:learning_packages,id',
            'payment_reference' => 'required|string|max:100',
            'payment_proof' => 'nullable|string|max:1000',
            'max_students' => 'nullable|integer|min:1',
            'payment_notes' => 'nullable|string|max:1000',
        ]);

        $learningPackage = LearningPackage::where('id', $validated['learning_package_id'])
            ->where('is_published', true)
            ->first();

        if (! $learningPackage) {
            return response()->json([
                'message' => 'Paket pembelajaran tidak tersedia atau belum dipublikasikan.',
            ], 422);
        }

        $existing = SchoolLearningPackage::where('school_id', $school->id)
            ->where('learning_package_id', $learningPackage->id)
            ->first();

        if ($existing && $existing->status !== 'rejected') {
            return response()->json([
                'message' => 'Paket ini sudah terdaftar atau sedang menunggu verifikasi pembayaran untuk sekolah Anda.',
            ], 422);
        }

        $attributes = [
            'current_contract_number' => null,
            'start_date' => null,
            'end_date' => null,
            'max_students' => $validated['max_students'] ?? null,
            'status' => 'pending_payment',
            'payment_status' => 'pending_verification',
            'payment_reference' => $validated['payment_reference'],
            'payment_proof' => $validated['payment_proof'] ?? null,
            'payment_notes' => $validated['payment_notes'] ?? null,
            'paid_at' => null,
            'verified_by' => null,
        ];

        if ($existing) {
            $existing->update($attributes);
            $package = $existing;
        } else {
            $package = SchoolLearningPackage::create(array_merge($attributes, [
                'school_id' => $school->id,
                'learning_package_id' => $learningPackage->id,
            ]));
        }

        AuditLog::record(
            action: 'REQUEST_PACKAGE_ENROLLMENT',
            description: "Admin Sekolah {$user->name} mengajukan pendaftaran paket {$learningPackage->name} untuk {$school->name} (Ref: {$validated['payment_reference']})",
            module: 'sekolah',
            entity: $package
        );

        return response()->json([
            'message' => 'Pengajuan pendaftaran paket berhasil dikirim. Paket akan aktif setelah pembayaran diverifikasi oleh Admin SkorPluss.',
            'package' => $package->load('learningPackage'),
        ], 201);
    }

    /**
     * Re-submit payment reference or proof by School Admin for a pending/rejected package.
     */
    public function submitPaymentProof(Request $request, $packageId): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole('admin_sekolah') || ! $user->school_id) {
            return response()->json([
                'message' => 'Hanya Admin Sekolah terdaftar yang dapat mengirim bukti pembayaran.',
            ], 403);
        }

        $package = SchoolLearningPackage::where('id', $packageId)
            ->where('school_id', $user->school_id)
            ->firstOrFail();

        if (! in_array($package->status, ['pending_payment', 'rejected'], true)) {
            return response()->json([
                'message' => 'Paket ini sudah aktif atau tidak memerlukan konfirmasi pembayaran baru.',
            ], 422);
        }

        $validated = $request->validate([
            'payment_reference' => 'required|string|max:100',
            'payment_proof' => 'nullable|string|max:1000',
            'payment_notes' => 'nullable|string|max:1000',
        ]);

        $package->update([
            'status' => 'pending_payment',
            'payment_status' => 'pending_verification',
            'payment_reference' => $validated['payment_reference'],
            'payment_proof' => $validated['payment_proof'] ?? $package->payment_proof,
            'payment_notes' => $validated['payment_notes'] ?? $package->payment_notes,
        ]);

        AuditLog::record(
            action: 'SUBMIT_PAYMENT_PROOF',
            description: "Admin Sekolah {$user->name} memperbarui bukti pembayaran paket {$package->learningPackage?->name} (Ref: {$validated['payment_reference']})",
            module: 'sekolah',
            entity: $package
        );

        return response()->json([
            'message' => 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi Admin SkorPluss.',
            'package' => $package->fresh('learningPackage'),
        ]);
    }

    /**
     * Verify (approve or reject) a school package payment by SkorPluss Admin.
     */
    public function verifyPayment(Request $request, $schoolId, $packageId): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole('admin')) {
            return response()->json([
                'message' => 'Hanya Admin SkorPluss yang dapat memverifikasi pembayaran paket.',
            ], 403);
        }

        $school = School::findOrFail($schoolId);
        $package = SchoolLearningPackage::where('school_id', $school->id)
            ->where('id', $packageId)
            ->with('learningPackage')
            ->firstOrFail();

        $action = $request->input('action');
        if ($action === 'approve') {
            $validated = $request->validate([
                'action' => 'required|in:approve,reject',
                'contract_number' => 'required|string|max:100',
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date',
                'max_students' => 'nullable|integer|min:1',
                'notes' => 'nullable|string|max:1000',
            ]);

            $package->update([
                'current_contract_number' => $validated['contract_number'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'max_students' => $validated['max_students'] ?? $package->max_students,
                'status' => 'active',
                'payment_status' => 'paid',
                'paid_at' => now(),
                'verified_by' => $user->id,
                'payment_notes' => $validated['notes'] ?? $package->payment_notes,
            ]);

            SchoolContractRenewal::create([
                'school_learning_package_id' => $package->id,
                'contract_number' => $validated['contract_number'],
                'renewal_type' => 'initial',
                'previous_end_date' => null,
                'new_end_date' => $validated['end_date'],
                'quota_students' => $validated['max_students'] ?? $package->max_students,
                'renewed_by' => $user->id,
                'renewal_date' => now()->toDateString(),
                'notes' => $validated['notes'] ?? 'Verifikasi pembayaran & aktivasi paket sekolah.',
            ]);

            AuditLog::record(
                action: 'VERIFY_PACKAGE_PAYMENT',
                description: "Memverifikasi pembayaran & mengaktifkan paket {$package->learningPackage?->name} untuk {$school->name} (No Kontrak: {$validated['contract_number']})",
                module: 'sekolah',
                entity: $package
            );

            return response()->json([
                'message' => 'Pembayaran berhasil diverifikasi dan paket telah diaktifkan!',
                'package' => $package->fresh('learningPackage'),
            ]);
        }

        $validated = $request->validate([
            'action' => 'required|in:approve,reject',
            'notes' => 'nullable|string|max:1000',
        ]);

        $package->update([
            'status' => 'rejected',
            'payment_status' => 'rejected',
            'payment_notes' => $validated['notes'] ?? 'Bukti pembayaran ditolak oleh admin.',
            'verified_by' => $user->id,
        ]);

        AuditLog::record(
            action: 'REJECT_PACKAGE_PAYMENT',
            description: "Menolak bukti pembayaran paket {$package->learningPackage?->name} untuk {$school->name}",
            module: 'sekolah',
            entity: $package
        );

        return response()->json([
            'message' => 'Pembayaran ditolak.',
            'package' => $package->fresh('learningPackage'),
        ]);
    }
}
