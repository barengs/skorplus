<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LearningPackagesTemplateExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function collection(): Collection
    {
        return collect([
            [
                'nama_paket' => 'Paket Intensif SNBT 2027',
                'slug' => 'paket-intensif-snbt-2027',
                'deskripsi' => 'Program bimbingan intensif persiapan UTBK-SNBT lengkap dengan simulasi CBT dan pembahasan.',
                'harga' => 450000,
                'harga_diskon' => 350000,
                'kuota_cbt' => 20,
                'fitur' => 'Akses Video & Modul | 20x Tryout CBT IRT | Forum Tanya Tutor',
                'status' => 'publish',
                'kursus' => '',
                'ujian_cbt' => '',
                'thumbnail' => '',
            ],
            [
                'nama_paket' => 'Paket Mandiri Reguler',
                'slug' => 'paket-mandiri-reguler',
                'deskripsi' => 'Belajar mandiri fleksibel dengan akses materi TPS dan literasi.',
                'harga' => 200000,
                'harga_diskon' => '',
                'kuota_cbt' => 5,
                'fitur' => 'Akses Modul Mandiri | 5x Simulasi CBT',
                'status' => 'draft',
                'kursus' => '',
                'ujian_cbt' => '',
                'thumbnail' => '',
            ],
        ]);
    }

    public function headings(): array
    {
        return [
            'nama_paket',
            'slug',
            'deskripsi',
            'harga',
            'harga_diskon',
            'kuota_cbt',
            'fitur',
            'status',
            'kursus',
            'ujian_cbt',
            'thumbnail',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '059669'], // Emerald 600
                ],
            ],
        ];
    }
}
