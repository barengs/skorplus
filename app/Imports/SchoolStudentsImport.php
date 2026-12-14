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

class SchoolStudentsImport implements ToCollection, WithHeadingRow
{
    protected int $importedCount = 0;

    protected int $skippedCount = 0;

    protected array $skippedDetails = [];

    protected array $errors = [];

    protected array $importedStudents = [];

    public function __construct(
        protected School $school
    ) {}

    public function collection(Collection $rows): void
    {
        $siswaRole = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
        $existingEmails = [];
        $existingNisns = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2; // +2: 1-based index and heading row is row 1

            $name = trim($row['nama_lengkap'] ?? $row['nama'] ?? '');
            $email = strtolower(trim($row['email'] ?? ''));

            // Skip completely empty rows
            if (empty($name) && empty($email)) {
                continue;
            }

            if (empty($name)) {
                $this->errors[] = "Baris {$lineNumber}: Nama lengkap siswa wajib diisi.";

                continue;
            }

            if (empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "Baris {$lineNumber}: Format email '{$email}' tidak valid.";

                continue;
            }

            // Check duplicate in file
            if (in_array($email, $existingEmails, true)) {
                $this->skippedCount++;
                $this->skippedDetails[] = "Baris {$lineNumber}: Email '{$email}' duplikat di dalam file — dilewati.";

                continue;
            }

            // Check duplicate in database (case-insensitive)
            if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $this->skippedCount++;
                $this->skippedDetails[] = "Baris {$lineNumber}: Siswa dengan email '{$email}' sudah terdaftar — dilewati.";

                continue;
            }

            $rawNisn = $row['nisn'] ?? null;
            $trimmedNisn = $rawNisn !== null ? trim((string) $rawNisn) : '';
            $nisn = ($trimmedNisn !== '' && ! in_array(strtolower($trimmedNisn), ['-', '0', 'null', 'n/a'], true))
                ? $trimmedNisn
                : null;

            if ($nisn !== null) {
                if (in_array($nisn, $existingNisns, true)) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: NISN '{$nisn}' duplikat di dalam file — dilewati (kosongkan atau isi '-' jika belum ada NISN unik).";

                    continue;
                }

                if (User::where('nisn', $nisn)->exists()) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: Siswa dengan NISN '{$nisn}' sudah terdaftar — dilewati.";

                    continue;
                }
            }

            $existingEmails[] = $email;
            if ($nisn !== null) {
                $existingNisns[] = $nisn;
            }

            // Password (default to NISN when provided and password column is empty)
            $rawPassword = $row['password'] ?? null;
            $password = ! empty($rawPassword) ? trim((string) $rawPassword) : ($nisn ?: 'password123');

            // Phone
            $rawPhone = $row['no_whatsapp'] ?? $row['telepon'] ?? $row['phone'] ?? $row['no_hp'] ?? null;
            $phone = ! empty($rawPhone) ? trim((string) $rawPhone) : null;

            // Program
            $rawProgram = strtolower(trim($row['program'] ?? 'intensif'));
            $program = in_array($rawProgram, ['mandiri', 'intensif', 'garansi'], true) ? $rawProgram : 'intensif';

            // Gender
            $rawGender = strtolower(trim($row['jenis_kelamin'] ?? ''));
            $gender = null;
            if (in_array($rawGender, ['l', 'laki-laki', 'pria', 'laki'], true)) {
                $gender = 'laki-laki';
            } elseif (in_array($rawGender, ['p', 'perempuan', 'wanita'], true)) {
                $gender = 'perempuan';
            }

            // Birth Year
            $rawBirthYear = $row['tahun_lahir'] ?? null;
            $parsedBirthYear = is_numeric($rawBirthYear) ? (int) $rawBirthYear : null;
            $birthYear = ($parsedBirthYear !== null && $parsedBirthYear >= 1940 && $parsedBirthYear <= (int) date('Y'))
                ? $parsedBirthYear
                : null;

            // Address
            $address = ! empty($row['alamat']) ? trim((string) $row['alamat']) : null;

            // Class Level (Tingkat Kelas)
            $rawClassLevel = $row['tingkat_kelas'] ?? $row['kelas'] ?? $row['class_level'] ?? null;
            $classLevel = ! empty($rawClassLevel) ? trim((string) $rawClassLevel) : null;

            DB::beginTransaction();
            try {
                $student = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'nisn' => $nisn,
                    'phone' => $phone,
                    'school' => $this->school->name,
                    'school_id' => $this->school->id,
                    'program' => $program,
                    'is_active' => true,
                ]);

                $student->assignRole($siswaRole);

                $student->syncRoleProfile([
                    'role' => 'siswa',
                    'phone' => $phone,
                    'gender' => $gender,
                    'birth_year' => $birthYear,
                    'address' => $address,
                    'class_level' => $classLevel,
                ]);

                DB::commit();

                $this->importedCount++;
                $this->importedStudents[] = $student;
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->errors[] = "Baris {$lineNumber}: Gagal menyimpan siswa ({$e->getMessage()})";
            }
        }
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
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

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getImportedStudents(): array
    {
        return $this->importedStudents;
    }
}
