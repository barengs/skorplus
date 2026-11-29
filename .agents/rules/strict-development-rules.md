---
trigger: always_on
---

# Aturan Ketat Pengembangan (Strict Development Rules)

Aturan berikut WAJIB dipatuhi tanpa pengecualian pada setiap perubahan di repositori ini:

1. **Jangan melakukan perubahan kode program di luar bagian yang seharusnya diubah.**
   - Hanya ubah bagian/komponen/fungsi yang secara eksplisit diminta oleh pengguna.
2. **Tidak boleh menyentuh kode yang tidak dibutuhkan untuk dilakukan perubahan.**
   - Dilarang memodifikasi, me-refactor, atau mengubah perilaku file, section, endpoint, maupun query lain yang tidak diminta.
3. **Setiap melakukan perubahan wajib melakukan unit test.**
   - Jalankan unit/feature test yang relevan (`php artisan test --compact`) serta build/verifikasi terkait setelah perubahan selesai.
4. **Setelah melakukan uji, commit semua perubahan.**
   - Setelah seluruh pengujian lulus, lakukan commit terhadap semua perubahan yang dibuat.
