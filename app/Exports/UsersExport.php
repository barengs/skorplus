<?php

namespace App\Exports;

use App\Models\User;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UsersExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected ?string $role = null,
        protected ?string $program = null,
        protected ?string $search = null,
    ) {}

    public function collection(): Collection
    {
        $query = User::with([
            'roles',
            'profile',
            'studentProfile',
            'tutorProfile',
            'schoolAdminProfile',
            'adminProfile',
            'schoolEntity:id,name,npsn',
        ])->orderBy('id');

        if ($this->role !== null && $this->role !== '') {
            $role = $this->role;
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if ($this->program !== null && $this->program !== '') {
            $query->where('program', $this->program);
        }

        if ($this->search !== null && $this->search !== '') {
            $search = $this->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'nama',
            'email',
            'role',
            'password',
            'nisn',
            'program',
            'asal_sekolah',
            'npsn_sekolah',
            'tingkat_kelas',
            'no_whatsapp',
            'jenis_kelamin',
            'tahun_lahir',
            'alamat',
            'target_kampus',
            'spesialisasi',
            'almamater',
            'jabatan',
            'departemen',
            'nip',
            'bio',
            'status',
        ];
    }

    /**
     * @param  User  $user
     */
    public function map($user): array
    {
        $resolved = $user->resolvedProfileAttributes();
        $role = $user->primaryRoleName();
        $schoolName = $user->schoolEntity?->name ?? $user->school ?? '';
        $schoolNpsn = $user->schoolEntity?->npsn ?? '';

        return [
            $user->name,
            $user->email,
            $role,
            '', // Never expose raw passwords/hashes in backup files
            $user->nisn ? (string) $user->nisn : '',
            $user->program ?? '',
            $schoolName,
            $schoolNpsn ? (string) $schoolNpsn : '',
            $resolved['class_level'] ?? '',
            $resolved['phone'] ?? '',
            $resolved['gender'] ?? '',
            $resolved['birth_year'] ?? '',
            $resolved['address'] ?? '',
            $resolved['target_campus'] ?? '',
            $resolved['specialization'] ?? '',
            $resolved['alma_mater'] ?? '',
            $resolved['position'] ?? '',
            $resolved['department'] ?? '',
            $resolved['nip'] ?? '',
            $resolved['bio'] ?? '',
            $user->is_active ? 'aktif' : 'nonaktif',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '2563EB'], // Blue 600
                ],
            ],
        ];
    }
}
