<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SchoolsTemplateExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function collection(): Collection
    {
        return collect([
            [
                'nama_sekolah' => 'SMAN 10 Harapan Bangsa',
                'npsn' => '20532299',
                'email' => 'info@sman10hb.sch.id',
                'no_telepon' => '031-5345999',
                'alamat' => 'Jl. Pendidikan No. 10, Surabaya',
                'status' => 'aktif',
                'nama_admin' => 'Drs. Hendra Wijaya',
                'email_admin' => 'admin@sman10hb.sch.id',
                'password_admin' => 'password123',
            ],
            [
                'nama_sekolah' => 'SMAS Cendekia Nusantara',
                'npsn' => '20533688',
                'email' => 'kontak@cendekia.sch.id',
                'no_telepon' => '0341-366888',
                'alamat' => 'Jl. Merdeka No. 25, Malang',
                'status' => 'aktif',
                'nama_admin' => '',
                'email_admin' => '',
                'password_admin' => '',
            ],
        ]);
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
            'nama_admin',
            'email_admin',
            'password_admin',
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
