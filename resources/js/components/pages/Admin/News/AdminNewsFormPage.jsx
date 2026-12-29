import React, { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import ReactQuill from 'react-quill-new';
import 'react-quill-new/dist/quill.snow.css';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Input from '../../../atoms/Input';
import FormField from '../../../molecules/FormField';
import api from '../../../../services/api';
import { compressImageToFile } from '../../../../utils/imageCompressor';
import { cleanRichTextForSave } from '../../../../utils/richTextHelper';
import { getSafeImageUrl, slugifyTitle, toDateTimeLocalValue } from '../../News/newsUtils';

export default function AdminNewsFormPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const isEditing = Boolean(id);

  const [formData, setFormData] = useState({
    title: '',
    slug: '',
    excerpt: '',
    content: '',
    cover_image: '',
    status: 'draft',
    published_at: '',
  });
  const [slugTouched, setSlugTouched] = useState(isEditing);
  const [previewImg, setPreviewImg] = useState(null);
  const [loading, setLoading] = useState(isEditing);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState(false);

  useEffect(() => {
    if (!isEditing) return;

    const loadArticle = async () => {
      try {
        setLoading(true);
        const res = await api.get(`/admin/news/${id}`);
        const item = res.data;
        setFormData({
          title: item.title || '',
          slug: item.slug || '',
          excerpt: item.excerpt || '',
          content: cleanRichTextForSave(item.content || ''),
          cover_image: item.cover_image || '',
          status: item.status || 'draft',
          published_at: toDateTimeLocalValue(item.published_at),
        });
        setPreviewImg(getSafeImageUrl(item.cover_image));
        setSlugTouched(true);
      } catch {
        toast.error('Gagal memuat data berita');
        navigate('/admin/news');
      } finally {
        setLoading(false);
      }
    };

    loadArticle();
  }, [id, isEditing, navigate]);

  const handleTitleChange = (e) => {
    const nextTitle = e.target.value;
    setFormData((prev) => ({
      ...prev,
      title: nextTitle,
      slug: !slugTouched ? slugifyTitle(nextTitle) : prev.slug,
    }));
  };

  const handleSlugChange = (e) => {
    setSlugTouched(true);
    setFormData((prev) => ({ ...prev, slug: e.target.value }));
  };

  const handleImageChange = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;

    try {
      setUploading(true);
      const compressedFile = await compressImageToFile(file, {
        maxWidth: 1600,
        maxHeight: 900,
        quality: 0.82,
      });
      setPreviewImg(URL.createObjectURL(compressedFile));

      const uploadData = new FormData();
      uploadData.append('file', compressedFile);

      const res = await api.post('/admin/upload/thumbnail', uploadData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      setFormData((prev) => ({ ...prev, cover_image: res.data.url }));
      toast.success('Gambar sampul berhasil diunggah!');
    } catch {
      toast.error('Gagal mengunggah gambar sampul');
    } finally {
      setUploading(false);
    }
  };

  const handleRemoveCover = () => {
    setPreviewImg(null);
    setFormData((prev) => ({ ...prev, cover_image: '' }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    const cleanedContent = cleanRichTextForSave(formData.content);
    const plainContent = cleanedContent.replace(/<[^>]*>/g, '').trim();

    if (!formData.title.trim()) {
      toast.error('Judul berita wajib diisi');
      return;
    }

    if (!plainContent) {
      toast.error('Konten berita wajib diisi');
      return;
    }

    try {
      setSaving(true);
      const payload = {
        title: formData.title.trim(),
        slug: formData.slug.trim() || null,
        excerpt: formData.excerpt.trim() || null,
        content: cleanedContent,
        cover_image: formData.cover_image.trim() || null,
        status: formData.status,
        published_at: formData.published_at
          ? new Date(formData.published_at).toISOString()
          : null,
      };

      if (isEditing) {
        await api.put(`/admin/news/${id}`, payload);
        toast.success('Berita berhasil diperbarui!');
      } else {
        await api.post('/admin/news', payload);
        toast.success('Berita berhasil ditambahkan!');
      }
      navigate('/admin/news');
    } catch (err) {
      const msg = err?.response?.data?.errors
        ? Object.values(err.response.data.errors).flat().join(', ')
        : err?.response?.data?.message || 'Gagal menyimpan berita';
      toast.error(msg);
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <AppLayout title={isEditing ? 'Edit Berita' : 'Tambah Berita'}>
        <div className="flex justify-center items-center py-20">
          <div className="w-10 h-10 border-4 border-blue-500 border-t-transparent rounded-full animate-spin" />
        </div>
      </AppLayout>
    );
  }

  return (
    <AppLayout title={isEditing ? 'Edit Berita' : 'Tambah Berita'}>
      <div className="w-full pb-16 space-y-6">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <Link
              to="/admin/news"
              className="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
            >
              <FontAwesomeIcon icon={['fas', 'arrow-left']} />
            </Link>
            <div>
              <h1 className="text-2xl font-black text-slate-900 dark:text-white">
                {isEditing ? 'Edit Berita' : 'Tambah Berita Baru'}
              </h1>
              <p className="text-xs text-slate-500 mt-0.5">
                {isEditing
                  ? 'Perbarui isi artikel, cover, status, dan jadwal terbit berita.'
                  : 'Tulis artikel berita baru untuk dipublikasikan di website SkorPluss.'}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <Button variant="ghost" type="button" onClick={() => navigate('/admin/news')}>
              Batal
            </Button>
            <Button
              type="submit"
              form="news-form"
              loading={saving || uploading}
              className="shadow-md shadow-blue-500/20"
            >
              <FontAwesomeIcon icon={['fas', 'floppy-disk']} className="mr-1.5" />
              {isEditing ? 'Simpan Perubahan' : 'Simpan Berita'}
            </Button>
          </div>
        </div>

        <form id="news-form" onSubmit={handleSubmit} className="space-y-6">
          <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 sm:p-8 space-y-6 shadow-sm">
            <h2 className="text-base font-bold text-slate-900 dark:text-white border-b border-slate-100 dark:border-slate-800 pb-3">
              Informasi Berita
            </h2>

            <FormField label="Judul Berita" required>
              <Input
                value={formData.title}
                onChange={handleTitleChange}
                placeholder="Contoh: Tips Strategi Menghadapi UTBK-SNBT 2027"
                required
              />
            </FormField>

            <FormField
              label="Slug URL"
              hint="Otomatis dibuat dari judul. Gunakan huruf kecil dan tanda hubung (-)."
            >
              <div className="flex items-center rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 overflow-hidden">
                <span className="px-3 py-2 text-xs font-mono text-slate-500 border-r border-slate-200 dark:border-slate-800">
                  /berita/
                </span>
                <input
                  type="text"
                  value={formData.slug}
                  onChange={handleSlugChange}
                  placeholder="tips-strategi-utbk-snbt-2027"
                  className="flex-1 px-3 py-2 bg-transparent text-sm font-mono text-slate-900 dark:text-slate-100 focus:outline-none"
                />
              </div>
            </FormField>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-6">
              <FormField label="Status Publikasi" required>
                <select
                  value={formData.status}
                  onChange={(e) => setFormData({ ...formData, status: e.target.value })}
                  className="w-full p-2.5 border border-slate-300 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-hidden"
                >
                  <option value="draft">Draft (Belum tampil di publik)</option>
                  <option value="published">Published (Tampil di publik)</option>
                </select>
              </FormField>

              <FormField
                label="Tanggal Terbit"
                hint="Kosongkan agar otomatis terisi waktu saat dipublikasikan."
              >
                <Input
                  type="datetime-local"
                  value={formData.published_at}
                  onChange={(e) => setFormData({ ...formData, published_at: e.target.value })}
                />
              </FormField>
            </div>

            <FormField label="Gambar Sampul / Cover">
              <div className="flex flex-col sm:flex-row items-start sm:items-center gap-6 p-4 rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/30">
                <div className="w-48 h-28 bg-slate-200 dark:bg-slate-800 rounded-lg overflow-hidden flex items-center justify-center text-slate-400 shrink-0 border border-slate-200 dark:border-slate-700 shadow-inner">
                  {previewImg ? (
                    <img src={previewImg} alt="Preview cover" className="w-full h-full object-cover" />
                  ) : (
                    <FontAwesomeIcon icon={['fas', 'image']} className="text-3xl opacity-40" />
                  )}
                </div>
                <div className="space-y-2.5 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <input
                      type="file"
                      accept="image/*"
                      onChange={handleImageChange}
                      id="news-cover-upload"
                      className="hidden"
                    />
                    <label
                      htmlFor="news-cover-upload"
                      className="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer shadow-xs"
                    >
                      <FontAwesomeIcon icon={['fas', 'cloud-arrow-up']} />
                      {uploading ? 'Mengunggah...' : 'Pilih Gambar Sampul'}
                    </label>
                    {previewImg && (
                      <Button type="button" variant="ghost" size="sm" onClick={handleRemoveCover}>
                        Hapus Gambar
                      </Button>
                    )}
                  </div>
                  <p className="text-xs text-slate-500 leading-relaxed">
                    Format disarankan: JPG, PNG, atau WebP (rasio 16:9, otomatis dioptimalkan ke WebP).
                  </p>
                </div>
              </div>
            </FormField>

            <FormField
              label="Ringkasan Berita"
              hint="Ditampilkan pada kartu Berita Terkini di landing page dan halaman Semua Berita."
            >
              <textarea
                rows={3}
                maxLength={1000}
                value={formData.excerpt}
                onChange={(e) => setFormData({ ...formData, excerpt: e.target.value })}
                placeholder="Ringkasan singkat isi berita (1-2 kalimat)..."
                className="w-full p-3 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-hidden resize-none"
              />
            </FormField>

            <FormField label="Konten Berita" required>
              <div className="bg-white dark:bg-slate-950 rounded-lg border border-slate-300 dark:border-slate-700 overflow-hidden">
                <ReactQuill
                  theme="snow"
                  value={formData.content}
                  onChange={(value) => setFormData((prev) => ({ ...prev, content: value }))}
                  placeholder="Tulis isi lengkap berita di sini..."
                />
              </div>
            </FormField>
          </div>
        </form>
      </div>
    </AppLayout>
  );
}
