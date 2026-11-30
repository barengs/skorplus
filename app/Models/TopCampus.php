<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class TopCampus extends Model
{
    protected $fillable = [
        'name',
        'abbreviation',
        'location',
        'national_rank',
        'world_rank',
        'accreditation',
        'min_utbk_score',
        'favorite_majors',
        'highlight',
        'website_url',
        'source',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'national_rank' => 'integer',
            'min_utbk_score' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('national_rank')->orderBy('id');
    }

    /**
     * Curated Indonesian top PTN dataset (QS WUR & SNPMB reference).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultTopCampuses(): array
    {
        return [
            [
                'name' => 'Universitas Indonesia',
                'abbreviation' => 'UI',
                'location' => 'Depok, Jawa Barat',
                'national_rank' => 1,
                'world_rank' => 'QS WUR #206',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 685,
                'favorite_majors' => 'Pendidikan Dokter, Ilmu Komputer, Hukum, Manajemen',
                'highlight' => 'Kampus terbaik #1 Indonesia versi QS WUR dengan daya tampung SNBT kompetitif.',
                'website_url' => 'https://www.ui.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Universitas Gadjah Mada',
                'abbreviation' => 'UGM',
                'location' => 'Sleman, DI Yogyakarta',
                'national_rank' => 2,
                'world_rank' => 'QS WUR #239',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 680,
                'favorite_majors' => 'Kedokteran, Teknik Elektro, Psikologi, Akuntansi',
                'highlight' => 'Pusat riset nasional dengan 93 program studi sarjana terakreditasi unggul.',
                'website_url' => 'https://ugm.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Institut Teknologi Bandung',
                'abbreviation' => 'ITB',
                'location' => 'Bandung, Jawa Barat',
                'national_rank' => 3,
                'world_rank' => 'QS WUR #256',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 690,
                'favorite_majors' => 'STEI-K, FTTM, FTSL, SBM ITB',
                'highlight' => 'Rujukan utama bidang teknik, sains, informatika, dan manajemen bisnis.',
                'website_url' => 'https://www.itb.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'name' => 'Universitas Airlangga',
                'abbreviation' => 'UNAIR',
                'location' => 'Surabaya, Jawa Timur',
                'national_rank' => 4,
                'world_rank' => 'QS WUR #308',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 665,
                'favorite_majors' => 'Kedokteran, Farmasi, Keperawatan, Ilmu Hukum',
                'highlight' => 'Unggul di rumpun kesehatan, hukum, serta ilmu sosial dan humaniora.',
                'website_url' => 'https://www.unair.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'name' => 'IPB University',
                'abbreviation' => 'IPB',
                'location' => 'Bogor, Jawa Barat',
                'national_rank' => 5,
                'world_rank' => 'QS WUR #426',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 650,
                'favorite_majors' => 'Ilmu Komputer, Statistika & Sains Data, Agribisnis, Gizi',
                'highlight' => 'Pelopor inovasi sains hayati, teknologi pangan, dan analitik data.',
                'website_url' => 'https://www.ipb.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'name' => 'Institut Teknologi Sepuluh Nopember',
                'abbreviation' => 'ITS',
                'location' => 'Surabaya, Jawa Timur',
                'national_rank' => 6,
                'world_rank' => 'QS WUR #585',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 665,
                'favorite_majors' => 'Teknik Informatika, Sistem Informasi, Teknik Elektro, Arsitektur',
                'highlight' => 'Kampus teknologi maritim dan robotika terbaik dengan koneksi industri kuat.',
                'website_url' => 'https://www.its.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 6,
            ],
            [
                'name' => 'Universitas Padjadjaran',
                'abbreviation' => 'UNPAD',
                'location' => 'Sumedang, Jawa Barat',
                'national_rank' => 7,
                'world_rank' => 'QS WUR #596',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 655,
                'favorite_majors' => 'Pendidikan Dokter, Ilmu Komunikasi, Psikologi, Hubungan Internasional',
                'highlight' => 'Salah satu PTN dengan peminat terbanyak di jalur SNBP dan SNBT.',
                'website_url' => 'https://www.unpad.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 7,
            ],
            [
                'name' => 'Universitas Diponegoro',
                'abbreviation' => 'UNDIP',
                'location' => 'Semarang, Jawa Tengah',
                'national_rank' => 8,
                'world_rank' => 'QS WUR #721-730',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 645,
                'favorite_majors' => 'Kedokteran, Teknik Sipil, Akuntansi, Psikologi',
                'highlight' => 'Daya serap lulusan tinggi di BUMN dan perusahaan multinasional.',
                'website_url' => 'https://www.undip.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 8,
            ],
            [
                'name' => 'Universitas Brawijaya',
                'abbreviation' => 'UB',
                'location' => 'Malang, Jawa Timur',
                'national_rank' => 9,
                'world_rank' => 'QS WUR #801-850',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 640,
                'favorite_majors' => 'Teknik Informatika, Kedokteran, Manajemen, Ilmu Hukum',
                'highlight' => 'PTN dengan kuota penerimaan mahasiswa baru terbesar secara nasional.',
                'website_url' => 'https://ub.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 9,
            ],
            [
                'name' => 'Universitas Sebelas Maret',
                'abbreviation' => 'UNS',
                'location' => 'Surakarta, Jawa Tengah',
                'national_rank' => 10,
                'world_rank' => 'QS WUR #1001-1200',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 635,
                'favorite_majors' => 'Kedokteran, Informatika, Psikologi, Desain Komunikasi Visual',
                'highlight' => 'Kampus hijau unggulan dengan tingkat keketatan SNBT yang terus meningkat.',
                'website_url' => 'https://uns.ac.id',
                'source' => 'QS WUR & SNPMB',
                'is_active' => true,
                'sort_order' => 10,
            ],
        ];
    }

    /**
     * Return active campuses ordered for display, falling back to curated defaults if empty.
     *
     * @return Collection<int, self|array<string, mixed>>
     */
    public static function getActiveOrDefaults(): Collection
    {
        if (! Schema::hasTable('top_campuses') || self::query()->count() === 0) {
            return collect(self::defaultTopCampuses());
        }

        return self::active()->ordered()->get();
    }
}
