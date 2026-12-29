<?php

namespace Database\Seeders;

use App\Models\News;
use App\Models\User;
use Illuminate\Database\Seeder;

class NewsSeeder extends Seeder
{
    /**
     * Seed sample Indonesian news articles for SkorPluss CMS.
     */
    public function run(): void
    {
        $admin = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->orderBy('id')
            ->first();

        $articles = [
            [
                'slug' => 'strategi-persiapan-utbk-snbt-2027-efektif',
                'title' => 'Strategi Efektif Mempersiapkan UTBK-SNBT 2027 Sejak Kelas 12',
                'excerpt' => 'Mulai langkah persiapan UTBK-SNBT lebih awal dengan pemetaan subtes prioritas, jadwal belajar terukur, dan evaluasi tryout rutin bersama SkorPluss.',
                'content' => '<p>Persaingan masuk Perguruan Tinggi Negeri (PTN) melalui jalur <strong>UTBK-SNBT 2027</strong> menuntut strategi belajar yang terarah, bukan sekadar menghafal rumus. Siswa yang memulai persiapan sejak awal tahun ajaran memiliki keunggulan besar dalam penguasaan konsep dan ketahanan mental saat ujian.</p><h3>1. Petakan Kekuatan dan Kelemahan Subtes</h3><p>Lakukan tes diagnostik awal untuk mengetahui subtes mana yang sudah kuat dan mana yang masih membutuhkan pendampingan intensif, baik pada rumpun TPS maupun Literasi dan Penalaran Matematika.</p><ul><li><strong>Penalaran Umum &amp; Kuantitatif:</strong> Latih logika deduktif serta ketelitian membaca grafik dan data.</li><li><strong>Literasi Bahasa Indonesia &amp; Inggris:</strong> Biasakan membaca bacaan panjang untuk menangkap ide pokok dan inferensi secara cepat.</li><li><strong>Penalaran Matematika:</strong> Fokus pada pemodelan masalah kontekstual kehidupan sehari-hari.</li></ul><h3>2. Gunakan Evaluasi Tryout Berkala</h3><p>Setiap selesai mengikuti simulasi CBT di SkorPluss, luangkan waktu untuk meninjau pembahasan soal yang masih keliru. Catat pola kesalahan agar tidak terulang pada sesi tryout berikutnya.</p><blockquote>Konsistensi belajar 90 menit setiap hari dengan evaluasi terukur jauh lebih efektif daripada sistem kebut semalam menjelang ujian.</blockquote>',
                'cover_image' => null,
                'status' => News::STATUS_PUBLISHED,
                'published_at' => now()->subDay(),
            ],
            [
                'slug' => 'pemahaman-sistem-penilaian-irt-tryout-cbt-skorpluss',
                'title' => 'Memahami Sistem Penilaian IRT pada Tryout CBT SkorPluss',
                'excerpt' => 'Mengenal cara kerja Item Response Theory (IRT) dalam pembobotan skor tryout agar siswa lebih fokus pada akurasi pengerjaan soal yang tepat.',
                'content' => '<p>Dalam seleksi nasional berbasis komputer seperti UTBK-SNBT, nilai akhir tidak lagi dihitung sekadar dari jumlah jawaban benar dikalikan poin tetap. Metode yang digunakan adalah <strong>Item Response Theory (IRT)</strong> yang mempertimbangkan tingkat kesulitan setiap butir soal berdasarkan performa seluruh peserta.</p><h3>Bagaimana Skor IRT Bekerja?</h3><ol><li>Setiap soal memiliki bobot kesulitan yang dikalibrasi secara statistik dari pola jawaban peserta.</li><li>Menjawab benar pada soal dengan tingkat kesulitan tinggi akan memberikan kontribusi skor lebih besar.</li><li>Konsistensi menjawab benar pada soal dasar hingga menengah tetap penting untuk menjaga stabilitas estimasi kemampuan.</li></ol><h3>Penerapan di SkorPluss</h3><p>Platform CBT SkorPluss menerapkan analisis performa berbasis IRT sehingga laporan hasil tryout siswa menggambarkan posisi kesiapan belajar secara realistis, lengkap dengan rekomendasi materi E-Learning yang perlu diprioritaskan.</p>',
                'cover_image' => null,
                'status' => News::STATUS_PUBLISHED,
                'published_at' => now()->subDays(4),
            ],
            [
                'slug' => 'tips-mengatur-waktu-pengerjaan-subtes-tps-snbt',
                'title' => 'Tips Mengatur Waktu Pengerjaan 7 Subtes SNBT Tanpa Panik',
                'excerpt' => 'Atur ritme pengerjaan soal di bawah tekanan timer CBT dengan teknik pemindaian cepat, penandaan ragu-ragu, dan disiplin pindah soal.',
                'content' => '<p>Banyak siswa sebenarnya menguasai materi, tetapi kehilangan poin berharga karena kehabisan waktu pada menit-menit terakhir ujian. Manajemen waktu adalah keterampilan praktis yang harus dilatih bersamaan dengan pendalaman materi.</p><h3>Trik Dua Putaran Saat Ujian</h3><ul><li><strong>Putaran Pertama (Cepat &amp; Pasti):</strong> Kerjakan soal yang langsung terlihat jalan penyelesaiannya. Hindari bertahan lebih dari 90 detik pada satu nomor.</li><li><strong>Tandai Ragu-Ragu:</strong> Manfaatkan fitur navigator soal di antarmuka CBT untuk menandai nomor yang membutuhkan perhitungan lebih panjang.</li><li><strong>Putaran Kedua (Evaluasi):</strong> Gunakan sisa waktu untuk menyelesaikan soal bertanda dan pastikan seluruh jawaban telah terisi sebelum waktu berakhir.</li></ul><p>Dengan rutin berlatih menggunakan mode timer terintegrasi di SkorPluss, ritme pengerjaan Anda akan terbentuk secara alami menjelang hari ujian sesungguhnya.</p>',
                'cover_image' => null,
                'status' => News::STATUS_PUBLISHED,
                'published_at' => now()->subDays(8),
            ],
            [
                'slug' => 'kisah-sukses-mitra-sekolah-tingkatkan-kelulusan-ptn',
                'title' => 'Kolaborasi SkorPluss Bersama Sekolah Mitra Tingkatkan Peluang Lolos PTN',
                'excerpt' => 'Program kemitraan sekolah menghadirkan dashboard pemantauan nilai tryout CBT dan progres E-Learning siswa secara real-time bagi guru dan sekolah.',
                'content' => '<p>SkorPluss terus memperluas kolaborasi bersama berbagai SMA, MA, dan SMK mitra untuk memperkuat pendampingan belajar siswa kelas akhir menuju PTN dan sekolah kedinasan impian.</p><h3>Keunggulan Dashboard Mitra Sekolah</h3><p>Melalui akses <strong>Admin Sekolah</strong>, pihak sekolah dan guru BK dapat memantau perkembangan belajar seluruh siswa dalam satu tempat:</p><ul><li>Rekapitulasi nilai tryout CBT dan perkembangan skor dari waktu ke waktu.</li><li>Tingkat penyelesaian modul dan kuis E-Learning setiap kelas.</li><li>Identifikasi dini subtes yang memerlukan sesi pengayaan tambahan di sekolah.</li></ul><p>Sinergi antara kurikulum sekolah, tutor SkorPluss, dan evaluasi berbasis data membantu siswa lebih percaya diri dalam menentukan strategi pemilihan program studi dan kampus tujuan.</p>',
                'cover_image' => null,
                'status' => News::STATUS_PUBLISHED,
                'published_at' => now()->subDays(12),
            ],
            [
                'slug' => 'jadwal-tryout-nasional-akbar-skorpluss-semester-genap',
                'title' => 'Draft: Jadwal Tryout Nasional Akbar SkorPluss Semester Genap',
                'excerpt' => 'Rancangan jadwal pelaksanaan Tryout Nasional Akbar SkorPluss semester genap lengkap dengan sesi pembahasan langsung bersama Master Tutor.',
                'content' => '<p><em>Artikel ini masih berupa draf internal dan menunggu konfirmasi jadwal final sebelum dipublikasikan ke halaman publik.</em></p><h3>Rencana Agenda</h3><ul><li>Pendaftaran peserta sekolah mitra dan siswa mandiri.</li><li>Pelaksanaan simulasi CBT serentak lintas zona waktu.</li><li>Rilis hasil penilaian IRT dan sesi bedah soal bersama tim tutor.</li></ul>',
                'cover_image' => null,
                'status' => News::STATUS_DRAFT,
                'published_at' => null,
            ],
        ];

        foreach ($articles as $article) {
            News::updateOrCreate(
                ['slug' => $article['slug']],
                [
                    'author_id' => $admin?->id,
                    'title' => $article['title'],
                    'excerpt' => $article['excerpt'],
                    'content' => $article['content'],
                    'cover_image' => $article['cover_image'],
                    'status' => $article['status'],
                    'published_at' => $article['published_at'],
                ]
            );
        }

        $this->command?->info('News seeded (5 sample articles).');
    }
}
