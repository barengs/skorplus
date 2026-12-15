<?php

namespace App\Imports;

use App\Models\Course;
use App\Models\Exam;
use App\Models\LearningPackage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class LearningPackagesImport implements ToCollection, WithHeadingRow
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
     * @var array<int, LearningPackage>
     */
    protected array $importedPackages = [];

    public function collection(Collection $rows): void
    {
        $seenSlugs = [];
        $seenNames = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2; // +2: heading row is 1 and collection index is 0-based

            $name = trim((string) ($row['nama_paket'] ?? $row['nama'] ?? $row['name'] ?? ''));
            $rawSlug = trim((string) ($row['slug'] ?? ''));
            $rawPrice = $row['harga'] ?? $row['price'] ?? null;

            // Skip completely empty rows
            if ($name === '' && $rawSlug === '' && ($rawPrice === null || trim((string) $rawPrice) === '')) {
                continue;
            }

            if ($name === '') {
                $this->errors[] = "Baris {$lineNumber}: Nama paket wajib diisi.";

                continue;
            }

            if (mb_strlen($name) > 255) {
                $this->errors[] = "Baris {$lineNumber}: Nama paket maksimal 255 karakter.";

                continue;
            }

            $slug = $rawSlug !== '' ? Str::slug($rawSlug) : Str::slug($name);
            if ($slug === '') {
                $this->errors[] = "Baris {$lineNumber}: Slug paket tidak valid.";

                continue;
            }

            $normalizedName = mb_strtolower($name);

            if (in_array($slug, $seenSlugs, true) || in_array($normalizedName, $seenNames, true)) {
                $this->skippedCount++;
                $this->skippedDetails[] = "Baris {$lineNumber}: Paket '{$name}' duplikat di dalam file — dilewati.";

                continue;
            }

            if (
                LearningPackage::where('slug', $slug)->exists()
                || LearningPackage::whereRaw('LOWER(name) = ?', [$normalizedName])->exists()
            ) {
                $this->skippedCount++;
                $this->skippedDetails[] = "Baris {$lineNumber}: Paket '{$name}' sudah terdaftar — dilewati.";

                continue;
            }

            $price = $this->parseMoney($rawPrice);
            if ($price === null || $price < 0) {
                $this->errors[] = "Baris {$lineNumber}: Harga paket tidak valid (wajib angka >= 0).";

                continue;
            }

            $rawDiscount = $row['harga_diskon'] ?? $row['discount_price'] ?? null;
            $discountPrice = null;
            if ($rawDiscount !== null && ! in_array(strtolower(trim((string) $rawDiscount)), ['', '-', 'null'], true)) {
                $discountPrice = $this->parseMoney($rawDiscount);
                if ($discountPrice === null || $discountPrice < 0) {
                    $this->errors[] = "Baris {$lineNumber}: Harga diskon tidak valid.";

                    continue;
                }
            }

            $rawQuota = $row['kuota_cbt'] ?? $row['cbt_quota'] ?? null;
            $cbtQuota = null;
            if ($rawQuota !== null) {
                $trimmedQuota = strtolower(trim((string) $rawQuota));
                if (! in_array($trimmedQuota, ['', '-', 'null', 'bebas', 'unlimited', 'tak terbatas'], true)) {
                    if (! is_numeric($trimmedQuota) || (int) $trimmedQuota < 0) {
                        $this->errors[] = "Baris {$lineNumber}: Kuota CBT harus berupa angka >= 0 atau dikosongkan.";

                        continue;
                    }
                    $cbtQuota = (int) $trimmedQuota;
                }
            }

            $rawFeatures = (string) ($row['fitur'] ?? $row['features'] ?? '');
            $features = $this->parseList($rawFeatures);

            $rawStatus = strtolower(trim((string) ($row['status'] ?? $row['is_published'] ?? 'draft')));
            $isPublished = in_array($rawStatus, ['publish', 'published', 'aktif', 'active', '1', 'true', 'ya', 'y'], true);

            $description = isset($row['deskripsi']) || isset($row['description'])
                ? trim((string) ($row['deskripsi'] ?? $row['description'] ?? ''))
                : null;
            $description = $description !== '' ? $description : null;

            $thumbnail = isset($row['thumbnail']) ? trim((string) $row['thumbnail']) : null;
            $thumbnail = $thumbnail !== '' ? $thumbnail : null;

            $courseTokens = $this->parseList((string) ($row['kursus'] ?? $row['courses'] ?? ''));
            $courseIds = $this->resolveCourseIds($courseTokens);

            $examTokens = $this->parseList((string) ($row['ujian_cbt'] ?? $row['exams'] ?? ''));
            $examIds = $this->resolveExamIds($examTokens);

            DB::beginTransaction();
            try {
                $package = LearningPackage::create([
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $description,
                    'price' => $price,
                    'discount_price' => $discountPrice,
                    'thumbnail' => $thumbnail,
                    'features' => $features,
                    'is_published' => $isPublished,
                    'cbt_quota' => $cbtQuota,
                ]);

                if (! empty($courseIds)) {
                    $package->courses()->sync($courseIds);
                }

                if (! empty($examIds)) {
                    $package->exams()->sync($examIds);
                }

                DB::commit();

                $seenSlugs[] = $slug;
                $seenNames[] = $normalizedName;

                $this->importedCount++;
                $this->importedPackages[] = $package;
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->errors[] = "Baris {$lineNumber}: Gagal menyimpan paket belajar ({$e->getMessage()})";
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
     * @return array<int, LearningPackage>
     */
    public function getImportedPackages(): array
    {
        return $this->importedPackages;
    }

    private function parseMoney(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        // Remove currency symbols/whitespace, normalize Indonesian thousands separator if used cleanly
        $cleaned = preg_replace('/[^\d.,-]/', '', $raw);
        if ($cleaned === null || $cleaned === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $cleaned)) {
            $cleaned = str_replace('.', '', $cleaned);
        } elseif (str_contains($cleaned, ',') && ! str_contains($cleaned, '.')) {
            $cleaned = str_replace(',', '.', $cleaned);
        }

        return is_numeric($cleaned) ? (float) $cleaned : null;
    }

    /**
     * @return array<int, string>
     */
    private function parseList(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        // Support JSON array string or delimited string (| or ; or newline)
        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $decoded)));
            }
        }

        $parts = preg_split('/\s*\|\s*|\s*;\s*|\r?\n/', $trimmed) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $item) => $item !== ''));
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, int>
     */
    private function resolveCourseIds(array $tokens): array
    {
        if (empty($tokens)) {
            return [];
        }

        $ids = [];
        foreach ($tokens as $token) {
            $course = Course::query()
                ->where('slug', $token)
                ->orWhereRaw('LOWER(title) = ?', [mb_strtolower($token)])
                ->when(ctype_digit($token), fn ($q) => $q->orWhere('id', (int) $token))
                ->first();

            if ($course && ! in_array($course->id, $ids, true)) {
                $ids[] = $course->id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, int>
     */
    private function resolveExamIds(array $tokens): array
    {
        if (empty($tokens)) {
            return [];
        }

        $ids = [];
        foreach ($tokens as $token) {
            $exam = Exam::query()
                ->whereRaw('LOWER(title) = ?', [mb_strtolower($token)])
                ->when(ctype_digit($token), fn ($q) => $q->orWhere('id', (int) $token))
                ->first();

            if ($exam && ! in_array($exam->id, $ids, true)) {
                $ids[] = $exam->id;
            }
        }

        return $ids;
    }
}
