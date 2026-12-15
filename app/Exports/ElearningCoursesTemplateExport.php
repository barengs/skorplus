<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ElearningCoursesTemplateExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function collection(): Collection
    {
        return collect([
            [
                'judul_kursus' => 'Penalaran Kuantitatif SNBT 2027',
                'slug_kursus' => 'penalaran-kuantitatif-snbt-2027',
                'kategori' => 'TPS UTBK-SNBT',
                'deskripsi_kursus' => 'Pembahasan konsep dasar hingga soal HOTS Penalaran Kuantitatif UTBK-SNBT.',
                'program' => 'Program Intensif',
                'instruktur' => 'Dr. Ahmad Fadli',
                'status_kursus' => 'publish',
                'populer' => 'ya',
                'terlaris' => 'tidak',
                'thumbnail_kursus' => '',
                'modul' => 'Modul 1: Aljabar & Pertidaksamaan',
                'urutan_modul' => 1,
                'judul_materi' => 'Konsep Dasar Persamaan Linear',
                'tipe_materi' => 'video',
                'url_video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'durasi_detik' => 900,
                'ringkasan_materi' => 'Memahami sistem persamaan linear dua dan tiga variabel.',
                'konten_materi' => '<p>Materi video pengantar aljabar SNBT.</p>',
                'lampiran_pdf' => '',
                'skor_lulus_min' => 60,
                'preview_gratis' => 'ya',
                'urutan_materi' => 1,
            ],
            [
                'judul_kursus' => 'Penalaran Kuantitatif SNBT 2027',
                'slug_kursus' => 'penalaran-kuantitatif-snbt-2027',
                'kategori' => 'TPS UTBK-SNBT',
                'deskripsi_kursus' => 'Pembahasan konsep dasar hingga soal HOTS Penalaran Kuantitatif UTBK-SNBT.',
                'program' => 'Program Intensif',
                'instruktur' => 'Dr. Ahmad Fadli',
                'status_kursus' => 'publish',
                'populer' => 'ya',
                'terlaris' => 'tidak',
                'thumbnail_kursus' => '',
                'modul' => 'Modul 1: Aljabar & Pertidaksamaan',
                'urutan_modul' => 1,
                'judul_materi' => 'Rangkuman Rumus Cepat Pertidaksamaan',
                'tipe_materi' => 'reading',
                'url_video' => '',
                'durasi_detik' => 600,
                'ringkasan_materi' => 'Catatan rumus cepat penyelesaian pertidaksamaan kuadrat dan rasional.',
                'konten_materi' => '<p>Gunakan metode garis bilangan untuk menentukan himpunan penyelesaian pertidaksamaan.</p>',
                'lampiran_pdf' => '',
                'skor_lulus_min' => 60,
                'preview_gratis' => 'tidak',
                'urutan_materi' => 2,
            ],
            [
                'judul_kursus' => 'Literasi Bahasa Inggris Dasar',
                'slug_kursus' => 'literasi-bahasa-inggris-dasar',
                'kategori' => 'Literasi',
                'deskripsi_kursus' => 'Strategi cepat memahami main idea dan inference pada teks bahasa Inggris.',
                'program' => 'Program Mandiri',
                'instruktur' => 'Siti Rahmawati, M.Si.',
                'status_kursus' => 'draft',
                'populer' => 'tidak',
                'terlaris' => 'tidak',
                'thumbnail_kursus' => '',
                'modul' => '',
                'urutan_modul' => '',
                'judul_materi' => '',
                'tipe_materi' => '',
                'url_video' => '',
                'durasi_detik' => '',
                'ringkasan_materi' => '',
                'konten_materi' => '',
                'lampiran_pdf' => '',
                'skor_lulus_min' => '',
                'preview_gratis' => '',
                'urutan_materi' => '',
            ],
        ]);
    }

    public function headings(): array
    {
        return (new ElearningCoursesExport)->headings();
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
