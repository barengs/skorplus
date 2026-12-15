<?php

namespace App\Exports;

use App\Models\LearningPackage;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LearningPackagesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function collection(): Collection
    {
        return LearningPackage::with(['courses:id,title,slug', 'exams:id,title'])
            ->orderBy('id')
            ->get();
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

    /**
     * @param  LearningPackage  $package
     */
    public function map($package): array
    {
        $features = is_array($package->features)
            ? implode(' | ', array_filter($package->features, fn ($item) => trim((string) $item) !== ''))
            : '';

        $courses = $package->courses
            ->map(fn ($course) => $course->slug ?: $course->title)
            ->filter()
            ->implode(' | ');

        $exams = $package->exams
            ->pluck('title')
            ->filter()
            ->implode(' | ');

        return [
            $package->name,
            $package->slug,
            $package->description ?? '',
            (float) $package->price,
            $package->discount_price !== null ? (float) $package->discount_price : '',
            $package->cbt_quota !== null ? (int) $package->cbt_quota : '',
            $features,
            $package->is_published ? 'publish' : 'draft',
            $courses,
            $exams,
            $package->thumbnail ?? '',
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
