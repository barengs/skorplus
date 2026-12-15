<?php

namespace App\Imports;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Spatie\Permission\Models\Role;

class UsersImport implements ToCollection, WithHeadingRow
{
    protected int $importedCount = 0;

    protected int $updatedCount = 0;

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
        $allowedRoles = ['siswa', 'tutor', 'admin_sekolah', 'admin'];
        $seenEmails = [];
        $seenNisns = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2; // +2: heading row is 1 and collection index is 0-based

            $name = trim((string) ($row['nama'] ?? $row['nama_lengkap'] ?? $row['name'] ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? '')));

            if ($name === '' && $email === '') {
                continue;
            }

            if ($name === '') {
                $this->errors[] = "Baris {$lineNumber}: Nama pengguna wajib diisi.";

                continue;
            }

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "Baris {$lineNumber}: Format email '{$email}' tidak valid.";

                continue;
            }

            if (in_array($email, $seenEmails, true)) {
                $this->skippedCount++;
                $this->skippedDetails[] = "Baris {$lineNumber}: Email '{$email}' duplikat di dalam file — dilewati.";

                continue;
            }

            $rawNisn = $row['nisn'] ?? null;
            $trimmedNisn = $rawNisn !== null ? trim((string) $rawNisn) : '';
            $nisn = ($trimmedNisn !== '' && ! in_array(strtolower($trimmedNisn), ['-', '0', 'null', 'n/a'], true))
                ? $trimmedNisn
                : null;

            $existingUser = User::whereRaw('LOWER(email) = ?', [$email])->first();

            if ($existingUser && ! $this->restoreExisting) {
                $this->skippedCount++;
                $this->skippedDetails[] = "Baris {$lineNumber}: Pengguna dengan email '{$email}' sudah terdaftar — dilewati.";

                continue;
            }

            if ($nisn !== null) {
                if (in_array($nisn, $seenNisns, true)) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: NISN '{$nisn}' duplikat di dalam file — dilewati.";

                    continue;
                }

                $nisnConflict = User::where('nisn', $nisn)
                    ->when($existingUser, fn ($q) => $q->where('id', '!=', $existingUser->id))
                    ->exists();

                if ($nisnConflict) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: NISN '{$nisn}' sudah digunakan pengguna lain — dilewati.";

                    continue;
                }
            }

            $rawRole = strtolower(trim((string) ($row['role'] ?? 'siswa')));
            $roleName = in_array($rawRole, $allowedRoles, true) ? $rawRole : 'siswa';
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']);

            $rawPassword = $row['password'] ?? null;
            $plainPassword = $rawPassword !== null ? trim((string) $rawPassword) : '';

            $schoolNameInput = trim((string) ($row['asal_sekolah'] ?? $row['sekolah'] ?? $row['school'] ?? ''));
            $schoolNpsnInput = trim((string) ($row['npsn_sekolah'] ?? $row['school_npsn'] ?? ''));
            $schoolNpsnInput = in_array(strtolower($schoolNpsnInput), ['', '-', '0', 'null'], true) ? '' : $schoolNpsnInput;

            $school = $this->resolveSchool($schoolNameInput, $schoolNpsnInput);
            $resolvedSchoolId = $school?->id;
            $resolvedSchoolName = $school?->name ?? ($schoolNameInput !== '' && $schoolNameInput !== '-' ? $schoolNameInput : null);

            $rawProgram = trim((string) ($row['program'] ?? ''));
            $program = $rawProgram !== '' && $rawProgram !== '-'
                ? $rawProgram
                : ($roleName === 'siswa' ? 'mandiri' : null);

            $rawPhone = $row['no_whatsapp'] ?? $row['telepon'] ?? $row['phone'] ?? $row['no_hp'] ?? null;
            $phone = $this->nullableTrimmed($rawPhone);

            $rawGender = strtolower(trim((string) ($row['jenis_kelamin'] ?? $row['gender'] ?? '')));
            $gender = null;
            if (in_array($rawGender, ['l', 'laki-laki', 'pria', 'laki'], true)) {
                $gender = 'laki-laki';
            } elseif (in_array($rawGender, ['p', 'perempuan', 'wanita'], true)) {
                $gender = 'perempuan';
            }

            $rawBirthYear = $row['tahun_lahir'] ?? $row['birth_year'] ?? null;
            $parsedBirthYear = is_numeric($rawBirthYear) ? (int) $rawBirthYear : null;
            $birthYear = ($parsedBirthYear !== null && $parsedBirthYear >= 1940 && $parsedBirthYear <= (int) date('Y'))
                ? $parsedBirthYear
                : null;

            $address = $this->nullableTrimmed($row['alamat'] ?? $row['address'] ?? null);
            $classLevel = $this->nullableTrimmed($row['tingkat_kelas'] ?? $row['kelas'] ?? $row['class_level'] ?? null);
            $targetCampus = $this->nullableTrimmed($row['target_kampus'] ?? $row['target_campus'] ?? null);
            $specialization = $this->nullableTrimmed($row['spesialisasi'] ?? $row['specialization'] ?? null);
            $almaMater = $this->nullableTrimmed($row['almamater'] ?? $row['alma_mater'] ?? null);
            $position = $this->nullableTrimmed($row['jabatan'] ?? $row['position'] ?? null);
            $department = $this->nullableTrimmed($row['departemen'] ?? $row['department'] ?? null);
            $nip = $this->nullableTrimmed($row['nip'] ?? null);
            $bio = $this->nullableTrimmed($row['bio'] ?? null);

            $rawStatus = strtolower(trim((string) ($row['status'] ?? $row['is_active'] ?? 'aktif')));
            $isActive = ! in_array($rawStatus, ['nonaktif', 'tidak aktif', 'inactive', '0', 'false', 'no', 'tidak', 'n'], true);

            DB::beginTransaction();
            try {
                if ($existingUser) {
                    $updatePayload = [
                        'name' => $name,
                        'program' => $program ?? $existingUser->program,
                        'phone' => $phone ?? $existingUser->phone,
                        'school' => $resolvedSchoolName ?? $existingUser->school,
                        'school_id' => $resolvedSchoolId ?? $existingUser->school_id,
                        'nisn' => $nisn ?? $existingUser->nisn,
                        'is_active' => $isActive,
                    ];

                    if ($plainPassword !== '') {
                        $updatePayload['password'] = Hash::make($plainPassword);
                    }

                    $existingUser->update($updatePayload);
                    $existingUser->syncRoles([$role]);
                    $user = $existingUser;
                } else {
                    $defaultPassword = ($roleName === 'siswa' && $nisn !== null) ? $nisn : 'password123';
                    $passwordToUse = $plainPassword !== '' ? $plainPassword : $defaultPassword;

                    $user = User::create([
                        'name' => $name,
                        'email' => $email,
                        'password' => Hash::make($passwordToUse),
                        'nisn' => $nisn,
                        'phone' => $phone,
                        'school' => $resolvedSchoolName,
                        'school_id' => $resolvedSchoolId,
                        'program' => $program,
                        'is_active' => $isActive,
                    ]);

                    $user->assignRole($role);
                }

                $user->syncRoleProfile([
                    'role' => $roleName,
                    'phone' => $phone,
                    'gender' => $gender,
                    'birth_year' => $birthYear,
                    'address' => $address,
                    'class_level' => $classLevel,
                    'target_campus' => $targetCampus,
                    'specialization' => $specialization,
                    'alma_mater' => $almaMater,
                    'position' => $position,
                    'department' => $department,
                    'nip' => $nip,
                    'bio' => $bio,
                ]);

                DB::commit();

                $seenEmails[] = $email;
                if ($nisn !== null) {
                    $seenNisns[] = $nisn;
                }

                if ($existingUser) {
                    $this->updatedCount++;
                } else {
                    $this->importedCount++;
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->errors[] = "Baris {$lineNumber}: Gagal menyimpan pengguna ({$e->getMessage()})";
            }
        }
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getUpdatedCount(): int
    {
        return $this->updatedCount;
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

    private function resolveSchool(string $schoolName, string $schoolNpsn): ?School
    {
        if ($schoolNpsn !== '') {
            $byNpsn = School::where('npsn', $schoolNpsn)->first();
            if ($byNpsn) {
                return $byNpsn;
            }
        }

        if ($schoolName !== '' && $schoolName !== '-') {
            return School::whereRaw('LOWER(name) = ?', [mb_strtolower($schoolName)])->first();
        }

        return null;
    }
}
