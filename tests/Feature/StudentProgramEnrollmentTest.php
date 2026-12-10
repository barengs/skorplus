<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningPackage;
use App\Models\Program;
use App\Models\School;
use App\Models\SchoolLearningPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentProgramEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
    }

    public function test_student_dashboard_returns_available_programs_with_current_flag(): void
    {
        $program1 = Program::create([
            'name' => 'Mandiri',
            'slug' => 'mandiri',
            'price' => 'Rp 350.000',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $program2 = Program::create([
            'name' => 'Intensif',
            'slug' => 'intensif',
            'price' => 'Rp 750.000',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $student = User::factory()->create([
            'program' => 'intensif',
        ]);
        $student->assignRole('siswa');

        $token = auth('api')->login($student);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'student')
            ->assertJsonPath('available_programs.0.slug', 'mandiri')
            ->assertJsonPath('available_programs.0.is_current', false)
            ->assertJsonPath('available_programs.1.slug', 'intensif')
            ->assertJsonPath('available_programs.1.is_current', true);
    }

    public function test_student_cannot_self_enroll_before_payment(): void
    {
        $garansi = Program::create([
            'name' => 'Garansi',
            'slug' => 'garansi',
            'price' => 'Rp 1.200.000',
            'is_active' => true,
        ]);

        $courseGaransi = Course::create([
            'title' => 'Master Python FAANG',
            'slug' => 'master-python-faang',
            'category' => 'Python',
            'program_id' => $garansi->id,
            'program_name' => 'Program Garansi',
            'is_active' => true,
        ]);

        $student = User::factory()->create([
            'program' => 'mandiri',
        ]);
        $student->assignRole('siswa');

        $token = auth('api')->login($student);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/student/programs/enroll', [
                'program_id' => 'garansi',
            ]);

        $response->assertStatus(403)
            ->assertJsonFragment([
                'message' => 'Pendaftaran program tidak dapat dilakukan sebelum pembayaran. Saat ini hanya Admin Sekolah terdaftar yang dapat mendaftarkan program melalui halaman pendaftaran program sekolah.',
            ]);

        $this->assertEquals('mandiri', $student->fresh()->program);

        $this->assertDatabaseMissing('course_enrollments', [
            'user_id' => $student->id,
            'course_id' => $courseGaransi->id,
        ]);
    }

    public function test_only_registered_school_admin_can_request_package_enrollment_and_remains_pending_before_payment_verification(): void
    {
        $package = LearningPackage::create([
            'name' => 'Paket Intensif Sekolah 2027',
            'slug' => 'paket-intensif-sekolah-2027',
            'price' => 1500000,
            'is_published' => true,
        ]);

        $school = School::create([
            'name' => 'SMAN 1 Nusantara',
            'npsn' => '10101010',
        ]);

        // 1. Guest rejected (401)
        $this->postJson('/api/school-admin/packages/enroll', [
            'learning_package_id' => $package->id,
            'payment_reference' => 'TRF-GUEST-01',
        ])->assertStatus(401);

        // 2. Student rejected (403)
        $student = User::factory()->create(['school_id' => $school->id]);
        $student->assignRole('siswa');

        $this->actingAs($student, 'api')
            ->postJson('/api/school-admin/packages/enroll', [
                'learning_package_id' => $package->id,
                'payment_reference' => 'TRF-STUDENT-01',
            ])->assertStatus(403);

        // 3. School admin without linked school rejected (403)
        $orphanSchoolAdmin = User::factory()->create(['school_id' => null]);
        $orphanSchoolAdmin->assignRole('admin_sekolah');

        $this->actingAs($orphanSchoolAdmin, 'api')
            ->postJson('/api/school-admin/packages/enroll', [
                'learning_package_id' => $package->id,
                'payment_reference' => 'TRF-ORPHAN-01',
            ])->assertStatus(403);

        // 4. Registered school admin missing payment_reference fails validation (422)
        $schoolAdmin = User::factory()->create(['school_id' => $school->id]);
        $schoolAdmin->assignRole('admin_sekolah');

        $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/packages/enroll', [
                'learning_package_id' => $package->id,
            ])->assertStatus(422);

        // 5. Valid request succeeds with pending_payment & is NOT active yet
        $enrollResponse = $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/packages/enroll', [
                'learning_package_id' => $package->id,
                'payment_reference' => 'TRF-BCA-202612-001',
                'payment_proof' => '/storage/payment-proofs/sample.webp',
                'max_students' => 120,
                'payment_notes' => 'Transfer Bank BCA atas nama SMAN 1 Nusantara',
            ]);

        $enrollResponse->assertStatus(201)
            ->assertJsonPath('package.status', 'pending_payment')
            ->assertJsonPath('package.payment_status', 'pending_verification')
            ->assertJsonPath('package.payment_reference', 'TRF-BCA-202612-001');

        $this->assertDatabaseHas('school_learning_packages', [
            'school_id' => $school->id,
            'learning_package_id' => $package->id,
            'status' => 'pending_payment',
            'payment_status' => 'pending_verification',
            'start_date' => null,
            'end_date' => null,
        ]);

        // Must NOT be active before payment verification
        $this->assertCount(0, $school->fresh()->activeLearningPackages);

        // Duplicate enrollment while pending_payment rejected (422)
        $this->actingAs($schoolAdmin, 'api')
            ->postJson('/api/school-admin/packages/enroll', [
                'learning_package_id' => $package->id,
                'payment_reference' => 'TRF-DUP-002',
            ])->assertStatus(422);
    }

    public function test_admin_can_verify_or_reject_school_package_payment(): void
    {
        $package = LearningPackage::create([
            'name' => 'Paket Garansi Sekolah',
            'slug' => 'paket-garansi-sekolah',
            'price' => 2500000,
            'is_published' => true,
        ]);

        $school = School::create([
            'name' => 'SMAN 2 Unggulan',
            'npsn' => '20202020',
        ]);

        $schoolAdmin = User::factory()->create(['school_id' => $school->id]);
        $schoolAdmin->assignRole('admin_sekolah');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $enrollment = SchoolLearningPackage::create([
            'school_id' => $school->id,
            'learning_package_id' => $package->id,
            'status' => 'pending_payment',
            'payment_status' => 'pending_verification',
            'payment_reference' => 'TRF-BRI-9988',
            'max_students' => 100,
        ]);

        // Non-admin cannot verify payment (403)
        $this->actingAs($schoolAdmin, 'api')
            ->postJson("/api/admin/schools/{$school->id}/packages/{$enrollment->id}/verify-payment", [
                'action' => 'approve',
                'contract_number' => 'KTR-HACK-01',
                'start_date' => now()->toDateString(),
                'end_date' => now()->addYear()->toDateString(),
            ])->assertStatus(403);

        // Admin rejects first
        $this->actingAs($admin, 'api')
            ->postJson("/api/admin/schools/{$school->id}/packages/{$enrollment->id}/verify-payment", [
                'action' => 'reject',
                'notes' => 'Nominal transfer belum sesuai',
            ])
            ->assertStatus(200)
            ->assertJsonPath('package.status', 'rejected')
            ->assertJsonPath('package.payment_status', 'rejected');

        $this->assertCount(0, $school->fresh()->activeLearningPackages);

        // School admin resubmits proof
        $this->actingAs($schoolAdmin, 'api')
            ->postJson("/api/school-admin/packages/{$enrollment->id}/payment-proof", [
                'payment_reference' => 'TRF-BRI-9989-FIXED',
                'payment_proof' => '/storage/payment-proofs/fixed.webp',
                'payment_notes' => 'Sudah dilunasi selisihnya',
            ])
            ->assertStatus(200)
            ->assertJsonPath('package.status', 'pending_payment')
            ->assertJsonPath('package.payment_status', 'pending_verification');

        // Admin approves payment -> becomes active & paid
        $startDate = now()->toDateString();
        $endDate = now()->addYear()->toDateString();

        $this->actingAs($admin, 'api')
            ->postJson("/api/admin/schools/{$school->id}/packages/{$enrollment->id}/verify-payment", [
                'action' => 'approve',
                'contract_number' => 'KTR/2026/SMAN2-001',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'max_students' => 150,
                'notes' => 'Pembayaran terkonfirmasi lunas',
            ])
            ->assertStatus(200)
            ->assertJsonPath('package.status', 'active')
            ->assertJsonPath('package.payment_status', 'paid')
            ->assertJsonPath('package.current_contract_number', 'KTR/2026/SMAN2-001');

        $this->assertDatabaseHas('school_contract_renewals', [
            'school_learning_package_id' => $enrollment->id,
            'contract_number' => 'KTR/2026/SMAN2-001',
            'renewal_type' => 'initial',
        ]);

        $this->assertCount(1, $school->fresh()->activeLearningPackages);
    }

    public function test_program_detail_returns_preview_mode_for_guest_and_student_but_enroll_access_for_school_admin(): void
    {
        $package = LearningPackage::create([
            'name' => 'Paket Preview SNBT',
            'slug' => 'paket-preview-snbt',
            'price' => 500000,
            'is_published' => true,
        ]);

        $school = School::create([
            'name' => 'SMAN 3 Preview',
            'npsn' => '30303030',
        ]);

        // 1. Guest gets preview-only
        $this->getJson("/api/programs/{$package->slug}")
            ->assertStatus(200)
            ->assertJsonPath('enrollment_access.is_preview_only', true)
            ->assertJsonPath('enrollment_access.can_enroll', false)
            ->assertJsonPath('enrollment_access.learning_package_id', $package->id)
            ->assertJsonPath('school_enrollment', null);

        // 2. Student gets preview-only
        $student = User::factory()->create(['school_id' => $school->id]);
        $student->assignRole('siswa');

        $this->actingAs($student, 'api')
            ->getJson("/api/programs/{$package->slug}")
            ->assertStatus(200)
            ->assertJsonPath('enrollment_access.is_preview_only', true)
            ->assertJsonPath('enrollment_access.can_enroll', false);

        // 3. Registered School Admin gets enroll access
        $schoolAdmin = User::factory()->create(['school_id' => $school->id]);
        $schoolAdmin->assignRole('admin_sekolah');

        $this->actingAs($schoolAdmin, 'api')
            ->getJson("/api/programs/{$package->slug}")
            ->assertStatus(200)
            ->assertJsonPath('enrollment_access.is_preview_only', false)
            ->assertJsonPath('enrollment_access.can_enroll', true)
            ->assertJsonPath('enrollment_access.learning_package_id', $package->id);
    }

    public function test_student_dashboard_returns_learning_package_thumbnail_and_description(): void
    {
        LearningPackage::create([
            'name' => 'Paket SKORPLUSS FONDASI SMA 2027',
            'slug' => 'paket-skorpluss-fondasi-sma-2027',
            'description' => '<p>Bundling lengkap berisi Fase 1 dan Fase 2.</p>',
            'price' => 400000,
            'thumbnail' => '/storage/packages/fondasi.png',
            'features' => ['Akses 6 Bulan', 'Modul PDF Lengkap'],
            'is_published' => true,
        ]);

        $student = User::factory()->create();
        $student->assignRole('siswa');

        $token = auth('api')->login($student);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'student')
            ->assertJsonPath('available_programs.0.slug', 'paket-skorpluss-fondasi-sma-2027')
            ->assertJsonPath('available_programs.0.thumbnail', '/storage/packages/fondasi.png')
            ->assertJsonPath('available_programs.0.description', '<p>Bundling lengkap berisi Fase 1 dan Fase 2.</p>');
    }

    public function test_student_dashboard_enforces_preview_only_and_requires_paid_school_package_for_activation(): void
    {
        $package = LearningPackage::create([
            'name' => 'Paket Intensif Paid Only',
            'slug' => 'paket-intensif-paid-only',
            'price' => 950000,
            'is_published' => true,
        ]);

        $course = Course::create([
            'title' => 'TPS Penalaran Umum Terpadu',
            'slug' => 'tps-penalaran-umum-terpadu',
            'category' => 'UTBK',
            'is_active' => true,
        ]);
        $package->courses()->attach($course->id);

        $school = School::create([
            'name' => 'SMAN 4 Verifikasi',
            'npsn' => '40404040',
        ]);

        $schoolPackage = SchoolLearningPackage::create([
            'school_id' => $school->id,
            'learning_package_id' => $package->id,
            'status' => 'pending_payment',
            'payment_status' => 'pending_verification',
            'payment_reference' => 'TRF-PENDING-100',
        ]);

        $student = User::factory()->create([
            'school_id' => $school->id,
            'program' => $package->name,
        ]);
        $student->assignRole('siswa');

        // 1. Before payment is verified, dashboard shows preview-only & pending status, NOT active, NO auto-enroll
        $this->actingAs($student, 'api')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('enrollment_policy.can_enroll', false)
            ->assertJsonPath('enrollment_policy.is_preview_only', true)
            ->assertJsonPath('enrollment_policy.allowed_role', 'admin_sekolah')
            ->assertJsonPath('available_programs.0.can_enroll', false)
            ->assertJsonPath('available_programs.0.is_preview_only', true)
            ->assertJsonPath('available_programs.0.is_current', false)
            ->assertJsonPath('available_programs.0.school_package_status', 'pending_payment')
            ->assertJsonPath('available_programs.0.payment_status', 'pending_verification');

        $this->assertDatabaseMissing('course_enrollments', [
            'user_id' => $student->id,
            'course_id' => $course->id,
        ]);

        // 2. After payment is approved/paid & active, package becomes current and course auto-enrolls
        $schoolPackage->update([
            'status' => 'active',
            'payment_status' => 'paid',
            'current_contract_number' => 'KTR-PAID-4040',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'paid_at' => now(),
        ]);

        $this->actingAs($student, 'api')
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('available_programs.0.is_current', true)
            ->assertJsonPath('available_programs.0.can_enroll', false)
            ->assertJsonPath('available_programs.0.is_preview_only', true)
            ->assertJsonPath('available_programs.0.school_package_status', 'active')
            ->assertJsonPath('available_programs.0.payment_status', 'paid');

        $this->assertDatabaseHas('course_enrollments', [
            'user_id' => $student->id,
            'course_id' => $course->id,
        ]);
    }
}
