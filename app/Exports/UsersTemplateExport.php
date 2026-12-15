<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UsersTemplateExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function collection(): Collection
    {
        return collect([
            [
                'nama' => 'Nadia Putri Pratama',
                'email' => 'nadia.putri@contoh.sch.id',
                'role' => 'siswa',
                'password' => 'password123',
                'nisn' => '0089988771',
                'program' => 'intensif',
                'asal_sekolah' => 'SMAN 5 Surabaya',
                'npsn_sekolah' => '20532252',
                'tingkat_kelas' => 'Kelas 12 (XII)',
                'no_whatsapp' => '081234567890',
                'jenis_kelamin' => 'perempuan',
                'tahun_lahir' => 2008,
                'alamat' => 'Jl. Darmo No. 12, Surabaya',
                'target_kampus' => 'Institut Teknologi Bandung',
                'spesialisasi' => '',
                'almamater' => '',
                'jabatan' => '',
                'departemen' => '',
                'nip' => '',
                'bio' => '',
                'status' => 'aktif',
            ],
            [
                'nama' => 'Dr. Ahmad Fadli',
                'email' => 'ahmad.fadli@contoh.skorpluss.com',
                'role' => 'tutor',
                'password' => 'password123',
                'nisn' => '',
                'program' => '',
                'asal_sekolah' => '',
                'npsn_sekolah' => '',
                'tingkat_kelas' => '',
                'no_whatsapp' => '081299887766',
                'jenis_kelamin' => 'laki-laki',
                'tahun_lahir' => 1990,
                'alamat' => 'Jl. Veteran No. 5, Malang',
                'target_kampus' => '',
                'spesialisasi' => 'Penalaran Umum & Kuantitatif',
                'almamater' => 'Universitas Indonesia',
                'jabatan' => '',
                'departemen' => '',
                'nip' => '',
                'bio' => 'Master Tutor UTBK-SNBT',
                'status' => 'aktif',
            ],
            [
                'nama' => 'Budi Santoso, S.Pd.',
                'email' => 'koordinator@contoh.sch.id',
                'role' => 'admin_sekolah',
                'password' => 'password123',
                'nisn' => '',
                'program' => '',
                'asal_sekolah' => 'SMAN 5 Surabaya',
                'npsn_sekolah' => '20532252',
                'tingkat_kelas' => '',
                'no_whatsapp' => '081344556677',
                'jenis_kelamin' => 'laki-laki',
                'tahun_lahir' => '',
                'alamat' => 'Surabaya',
                'target_kampus' => '',
                'spesialisasi' => '',
                'almamater' => '',
                'jabatan' => 'Koordinator Sekolah',
                'departemen' => '',
                'nip' => '198501012010011001',
                'bio' => '',
                'status' => 'aktif',
            ],
        ]);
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
