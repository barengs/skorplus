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

class SchoolsImport implements ToCollection, WithHeadingRow
{
    protected int $importedCount = 0;

    protected int $skippedCount = 0;

    /**
     * @var array<int, string>
     */
    protected array $skippedDetails = [];

    /**
     * @var array<int, string>
     */
    protected array $errors = [];

    /**
     * @var array<int, School>
     */
    protected array $importedSchools = [];

    public function collection(Collection $rows): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'api']);
        $seenNpsns = [];
        $seenNamesWithoutNpsn = [];
        $seenAdminEmails = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2; // +2: heading row is 1 and collection index is 0-based

            $name = trim((string) ($row['nama_sekolah'] ?? $row['nama'] ?? $row['name'] ?? $row['school_name'] ?? ''));
            $rawNpsn = $row['npsn'] ?? null;
            $trimmedNpsn = $rawNpsn !== null ? trim((string) $rawNpsn) : '';
            $npsn = ($trimmedNpsn !== '' && ! in_array(strtolower($trimmedNpsn), ['-', '0', 'null', 'n/a'], true))
                ? $trimmedNpsn
                : null;

            $rawEmail = $row['email'] ?? $row['email_sekolah'] ?? '';
            $email = strtolower(trim((string) $rawEmail));

            // Skip completely empty rows
            if ($name === '' && $npsn === null && $email === '') {
                continue;
            }

            if ($name === '') {
                $this->errors[] = "Baris {$lineNumber}: Nama sekolah wajib diisi.";

                continue;
            }

            if (mb_strlen($name) > 255) {
                $this->errors[] = "Baris {$lineNumber}: Nama sekolah maksimal 255 karakter.";

                continue;
            }

            if ($npsn !== null && mb_strlen($npsn) > 30) {
                $this->errors[] = "Baris {$lineNumber}: NPSN '{$npsn}' maksimal 30 karakter.";

                continue;
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "Baris {$lineNumber}: Format email sekolah '{$email}' tidak valid.";

                continue;
            }

            // Duplicate check: by NPSN when available, or by normalized name when NPSN is absent
            if ($npsn !== null) {
                if (in_array($npsn, $seenNpsns, true)) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: NPSN '{$npsn}' ({$name}) duplikat di dalam file — dilewati.";

                    continue;
                }

                if (School::where('npsn', $npsn)->exists()) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: Sekolah dengan NPSN '{$npsn}' sudah terdaftar — dilewati.";

                    continue;
                }
            } else {
                $normalizedName = mb_strtolower($name);
                if (in_array($normalizedName, $seenNamesWithoutNpsn, true)) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: Sekolah '{$name}' duplikat di dalam file — dilewati.";

                    continue;
                }

                if (School::whereRaw('LOWER(name) = ?', [$normalizedName])->exists()) {
                    $this->skippedCount++;
                    $this->skippedDetails[] = "Baris {$lineNumber}: Sekolah '{$name}' sudah terdaftar — dilewati.";

                    continue;
                }
            }

            $rawPhone = $row['no_telepon'] ?? $row['telepon'] ?? $row['phone'] ?? $row['no_hp'] ?? null;
            $phone = $rawPhone !== null && trim((string) $rawPhone) !== '' ? mb_substr(trim((string) $rawPhone), 0, 30) : null;

            $rawAddress = $row['alamat'] ?? $row['address'] ?? null;
            $address = $rawAddress !== null && trim((string) $rawAddress) !== '' ? trim((string) $rawAddress) : null;

            $rawStatus = strtolower(trim((string) ($row['status'] ?? $row['is_active'] ?? 'aktif')));
            $isActive = ! in_array($rawStatus, ['nonaktif', 'tidak aktif', 'inactive', '0', 'false', 'no', 'tidak', 'n'], true);

            // Optional initial school admin fields
            $adminName = trim((string) ($row['nama_admin'] ?? $row['admin_name'] ?? ''));
            $adminEmail = strtolower(trim((string) ($row['email_admin'] ?? $row['admin_email'] ?? '')));
            $adminPassword = trim((string) ($row['password_admin'] ?? $row['admin_password'] ?? ''));

            if ($adminEmail !== '') {
                if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                    $this->errors[] = "Baris {$lineNumber}: Format email admin '{$adminEmail}' tidak valid.";

                    continue;
                }

                if (in_array($adminEmail, $seenAdminEmails, true) || User::whereRaw('LOWER(email) = ?', [$adminEmail])->exists()) {
                    $this->errors[] = "Baris {$lineNumber}: Email admin '{$adminEmail}' sudah terdaftar atau duplikat.";

                    continue;
                }
            }

            DB::beginTransaction();
            try {
                $school = School::create([
                    'name' => $name,
                    'npsn' => $npsn,
                    'email' => $email !== '' ? $email : null,
                    'phone' => $phone,
                    'address' => $address,
                    'is_active' => $isActive,
                ]);

                if ($adminEmail !== '') {
                    $adminUser = User::create([
                        'name' => $adminName !== '' ? $adminName : 'Admin '.$school->name,
                        'email' => $adminEmail,
                        'password' => Hash::make($adminPassword !== '' ? $adminPassword : 'password123'),
                        'school' => $school->name,
                        'school_id' => $school->id,
                        'is_active' => true,
                    ]);

                    $adminUser->assignRole($adminRole);
                    $adminUser->syncRoleProfile([
                        'role' => 'admin_sekolah',
                        'phone' => $phone,
                        'position' => 'Koordinator Sekolah',
                    ]);

                    $seenAdminEmails[] = $adminEmail;
                }

                DB::commit();

                if ($npsn !== null) {
                    $seenNpsns[] = $npsn;
                } else {
                    $seenNamesWithoutNpsn[] = mb_strtolower($name);
                }

                $this->importedCount++;
                $this->importedSchools[] = $school;
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->errors[] = "Baris {$lineNumber}: Gagal menyimpan sekolah ({$e->getMessage()})";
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

    /**
     * @return array<int, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<int, School>
     */
    public function getImportedSchools(): array
    {
        return $this->importedSchools;
    }
}
