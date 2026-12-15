<?php

namespace App\Exports;

use App\Models\School;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SchoolsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected ?string $search = null,
        protected ?bool $isActive = null,
    ) {}

    public function collection(): Collection
    {
        $query = School::withCount(['students', 'admins'])->orderBy('id');

        if ($this->search !== null && $this->search !== '') {
            $search = $this->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('npsn', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($this->isActive !== null) {
            $query->where('is_active', $this->isActive);
        }

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'nama_sekolah',
            'npsn',
            'email',
            'no_telepon',
            'alamat',
            'status',
            'jumlah_siswa',
            'jumlah_admin',
            'tanggal_terdaftar',
        ];
    }

    /**
     * @param  School  $school
     */
    public function map($school): array
    {
        return [
            $school->name,
            $school->npsn ? (string) $school->npsn : '',
            $school->email ?? '',
            $school->phone ?? '',
            $school->address ?? '',
            $school->is_active ? 'aktif' : 'nonaktif',
            (int) ($school->students_count ?? 0),
            (int) ($school->admins_count ?? 0),
            $school->created_at ? $school->created_at->format('d/m/Y H:i') : '-',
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
