<?php

namespace App\Exports;

use App\Models\Course;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ElearningCoursesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function collection(): Collection
    {
        $courses = Course::with([
            'program:id,name',
            'instructor:id,name',
            'modules' => function ($query) {
                $query->orderBy('sort_order')->with([
                    'lessons' => fn ($lq) => $lq->orderBy('sort_order'),
                ]);
            },
        ])->orderBy('sort_order')->orderBy('id')->get();

        $rows = collect();

        foreach ($courses as $course) {
            $baseCourse = [
                'judul_kursus' => $course->title,
                'slug_kursus' => $course->slug,
                'kategori' => $course->category ?? '',
                'deskripsi_kursus' => $course->description ?? '',
                'program' => $course->program_name ?: ($course->program?->name ?? ''),
                'instruktur' => $course->instructor_name ?: ($course->instructor?->name ?? ''),
                'status_kursus' => $course->is_active ? 'publish' : 'draft',
                'populer' => $course->is_popular ? 'ya' : 'tidak',
                'terlaris' => $course->is_bestseller ? 'ya' : 'tidak',
                'thumbnail_kursus' => $course->thumbnail ?? '',
            ];

            if ($course->modules->isEmpty()) {
                $rows->push(array_merge($baseCourse, [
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
                ]));

                continue;
            }

            foreach ($course->modules as $module) {
                if ($module->lessons->isEmpty()) {
                    $rows->push(array_merge($baseCourse, [
                        'modul' => $module->title,
                        'urutan_modul' => (int) $module->sort_order,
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
                    ]));

                    continue;
                }

                foreach ($module->lessons as $lesson) {
                    $rows->push(array_merge($baseCourse, [
                        'modul' => $module->title,
                        'urutan_modul' => (int) $module->sort_order,
                        'judul_materi' => $lesson->title,
                        'tipe_materi' => $lesson->type ?? 'reading',
                        'url_video' => $lesson->video_url ?? '',
                        'durasi_detik' => (int) ($lesson->duration_seconds ?? 0),
                        'ringkasan_materi' => $lesson->summary ?? '',
                        'konten_materi' => $lesson->content ?? '',
                        'lampiran_pdf' => $lesson->attachment_pdf ?? '',
                        'skor_lulus_min' => $lesson->min_pass_score !== null ? (int) $lesson->min_pass_score : 60,
                        'preview_gratis' => $lesson->is_preview ? 'ya' : 'tidak',
                        'urutan_materi' => (int) ($lesson->sort_order ?? 1),
                    ]));
                }
            }
        }

        return $rows;
    }

    public function headings(): array
    {
        return [
            'judul_kursus',
            'slug_kursus',
            'kategori',
            'deskripsi_kursus',
            'program',
            'instruktur',
            'status_kursus',
            'populer',
            'terlaris',
            'thumbnail_kursus',
            'modul',
            'urutan_modul',
            'judul_materi',
            'tipe_materi',
            'url_video',
            'durasi_detik',
            'ringkasan_materi',
            'konten_materi',
            'lampiran_pdf',
            'skor_lulus_min',
            'preview_gratis',
            'urutan_materi',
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
