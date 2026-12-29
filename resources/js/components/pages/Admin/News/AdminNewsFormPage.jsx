import React, { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import ReactQuill from 'react-quill-new';
import 'react-quill-new/dist/quill.snow.css';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Input from '../../../atoms/Input';
import api from '../../../../services/api';
import { compressImageToFile } from '../../../../utils/imageCompressor';
import { cleanRichTextForSave } from '../../../../utils/richTextHelper';
import { getSafeImageUrl, slugifyTitle, toDateTimeLocalValue } from '../../News/newsUtils';

const QUILL_MODULES = {
  toolbar: [
    [{ header: [1, 2, 3, false] }],
    ['bold', 'italic', 'underline', 'strike'],
    [{ list: 'ordered' }, { list: 'bullet' }],
    ['blockquote', 'link', 'image'],
    ['clean'],
  ],
};

export default function AdminNewsFormPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const isEditing = Boolean(id);

  const [formData, setFormData] = useState({
    title: '',
    slug: '',
    content: '',
    cover_image: '',
    status: 'draft',
    published_at: '',
  });
  const [slugTouched, setSlugTouched] = useState(isEditing);
  const [editingSlug, setEditingSlug] = useState(false);
  const [previewImg, setPreviewImg] = useState(null);
  const [coverBroken, setCoverBroken] = useState(false);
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
          content: cleanRichTextForSave(item.content || ''),
          cover_image: item.cover_image || '',
          status: item.status || 'draft',
          published_at: toDateTimeLocalValue(item.published_at),
        });
        setPreviewImg(getSafeImageUrl(item.cover_image));
        setCoverBroken(false);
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

  const handleCoverUrlChange = (e) => {
    const nextUrl = e.target.value;
    setFormData((prev) => ({ ...prev, cover_image: nextUrl }));
    setCoverBroken(false);
    setPreviewImg(getSafeImageUrl(nextUrl));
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
      setCoverBroken(false);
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
    setCoverBroken(false);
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

  const submitLabel = isEditing
    ? (formData.status === 'published' ? 'Perbarui Berita' : 'Simpan Draft')
    : (formData.status === 'published' ? 'Terbitkan Berita' : 'Simpan Draft');

  const displaySlug = formData.slug.trim() || 'judul-berita-otomatis';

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
      <div className="w-full pb-16 space-y-5">
        {/* Compact Header Bar */}
        <div className="flex items-center gap-3">
          <Link
            to="/admin/news"
            className="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors shrink-0"
            title="Kembali ke daftar berita"
          >
            <FontAwesomeIcon icon={['fas', 'arrow-left']} />
          </Link>
          <div className="min-w-0">
            <h1 className="text-xl sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">
              {isEditing ? 'Edit Berita' : 'Tambah Berita Baru'}
            </h1>
            <p className="text-xs text-slate-500 dark:text-slate-400">
              Ringkasan artikel otomatis dibuat dari 200 kata pertama konten saat disimpan.
            </p>
          </div>
        </div>

        {/* WordPress-style 2-Column Editor Layout */}
        <form id="news-form" onSubmit={handleSubmit} className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          {/* Main Left Column (~2/3) */}
          <div className="lg:col-span-8 space-y-4">
            {/* Title + Permalink */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 sm:p-6 shadow-sm space-y-3">
              <input
                type="text"
                value={formData.title}
                onChange={handleTitleChange}
                placeholder="Tambahkan judul berita..."
                required
                className="w-full text-2xl sm:text-3xl font-black tracking-tight text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 bg-transparent border-0 border-b border-transparent focus:border-blue-500 focus:outline-none pb-2 transition-colors"
              />

              {/* Compact Permalink / Slug Row */}
              <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400 pt-1">
                <span className="font-semibold text-slate-600 dark:text-slate-300">Permalink:</span>
                {editingSlug ? (
                  <div className="flex flex-wrap items-center gap-1.5 flex-1 min-w-[220px]">
                    <div className="flex items-center rounded-md border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 overflow-hidden flex-1 min-w-[180px]">
                      <span className="px-2 py-1 font-mono text-slate-500 border-r border-slate-200 dark:border-slate-800 shrink-0">
                        /berita/
                      </span>
                      <input
                        type="text"
                        value={formData.slug}
                        onChange={handleSlugChange}
                        placeholder="slug-berita"
                        aria-label="Slug URL"
                        className="flex-1 px-2 py-1 bg-transparent font-mono text-slate-900 dark:text-slate-100 focus:outline-none"
                      />
                    </div>
                    <button
                      type="button"
                      onClick={() => setEditingSlug(false)}
                      className="px-2.5 py-1 rounded-md bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors cursor-pointer"
                    >
                      OK
                    </button>
                  </div>
                ) : (
                  <>
                    <span className="font-mono text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/40 px-2 py-0.5 rounded break-all">
                      /berita/{displaySlug}
                    </span>
                    <button
                      type="button"
                      onClick={() => setEditingSlug(true)}
                      className="px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 font-semibold transition-colors cursor-pointer"
                    >
                      Edit
                    </button>
                  </>
                )}
              </div>
            </div>

            {/* Spacious Content Editor */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden [&_.ql-toolbar]:border-0 [&_.ql-toolbar]:border-b [&_.ql-toolbar]:border-slate-200 dark:[&_.ql-toolbar]:border-slate-800 dark:[&_.ql-toolbar]:bg-slate-900/80 [&_.ql-container]:border-0 [&_.ql-editor]:min-h-[420px] [&_.ql-editor]:text-base [&_.ql-editor]:leading-relaxed [&_.ql-editor]:text-slate-900 dark:[&_.ql-editor]:text-slate-100 dark:[&_.ql-editor.ql-blank::before]:text-slate-500 dark:[&_.ql-picker-label]:text-slate-300 dark:[&_.ql-stroke]:stroke-slate-300 dark:[&_.ql-fill]:fill-slate-300 dark:[&_.ql-picker-options]:bg-slate-900 dark:[&_.ql-picker-options]:border-slate-700">
              <ReactQuill
                theme="snow"
                modules={QUILL_MODULES}
                value={formData.content}
                onChange={(value) => setFormData((prev) => ({ ...prev, content: value }))}
                placeholder="Tulis isi lengkap berita di sini..."
              />
            </div>
          </div>

          {/* Right Sidebar Column (~1/3) */}
          <aside className="lg:col-span-4 space-y-5 lg:sticky lg:top-20">
            {/* Panel: Publikasi */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
              <div className="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 flex items-center justify-between">
                <h2 className="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'paper-plane']} className="text-blue-600 text-xs" />
                  <span>Publikasi</span>
                </h2>
                <span
                  className={`text-[11px] font-bold px-2 py-0.5 rounded-full ${
                    formData.status === 'published'
                      ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                      : 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300'
                  }`}
                >
                  {formData.status === 'published' ? 'Published' : 'Draft'}
                </span>
              </div>

              <div className="p-5 space-y-4">
                <div className="space-y-1.5">
                  <label htmlFor="news-status" className="text-xs font-semibold text-slate-700 dark:text-slate-300 block">
                    Status
                  </label>
                  <select
                    id="news-status"
                    value={formData.status}
                    onChange={(e) => setFormData({ ...formData, status: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-950 text-slate-800 dark:text-slate-200 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-hidden"
                  >
                    <option value="draft">Draft (Belum tampil di publik)</option>
                    <option value="published">Published (Tampil di publik)</option>
                  </select>
                </div>

                <div className="space-y-1.5">
                  <label htmlFor="news-published-at" className="text-xs font-semibold text-slate-700 dark:text-slate-300 block">
                    Tanggal Terbit
                  </label>
                  <Input
                    id="news-published-at"
                    type="datetime-local"
                    value={formData.published_at}
                    onChange={(e) => setFormData({ ...formData, published_at: e.target.value })}
                  />
                  <p className="text-[11px] text-slate-500 dark:text-slate-400">
                    Kosongkan agar otomatis terisi waktu saat dipublikasikan.
                  </p>
                </div>
              </div>

              <div className="px-5 py-3.5 border-t border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 flex items-center justify-between gap-2.5">
                <Button variant="ghost" size="sm" type="button" onClick={() => navigate('/admin/news')}>
                  Batal
                </Button>
                <Button
                  type="submit"
                  size="sm"
                  loading={saving || uploading}
                  className="shadow-md shadow-blue-500/20"
                >
                  <FontAwesomeIcon icon={['fas', 'floppy-disk']} className="mr-1.5" />
                  {submitLabel}
                </Button>
              </div>
            </div>

            {/* Panel: Gambar Sampul / Featured Image */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
              <div className="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40">
                <h2 className="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'image']} className="text-blue-600 text-xs" />
                  <span>Gambar Sampul / Featured Image</span>
                </h2>
              </div>

              <div className="p-5 space-y-4">
                <div className="aspect-video w-full rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 overflow-hidden flex items-center justify-center">
                  {previewImg && !coverBroken ? (
                    <img
                      src={previewImg}
                      alt="Preview gambar sampul"
                      onError={() => setCoverBroken(true)}
                      className="w-full h-full object-cover"
                    />
                  ) : (
                    <div className="text-center p-4 text-slate-400 dark:text-slate-500">
                      <FontAwesomeIcon icon={['fas', 'image']} className="text-3xl mb-2 opacity-50" />
                      <p className="text-xs">Belum ada gambar sampul</p>
                    </div>
                  )}
                </div>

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
                    className="inline-flex items-center justify-center gap-2 flex-1 px-3.5 py-2 rounded-lg text-xs font-bold bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
                  >
                    <FontAwesomeIcon icon={['fas', 'cloud-arrow-up']} />
                    {uploading ? 'Mengunggah...' : 'Upload Gambar'}
                  </label>
                  {formData.cover_image && (
                    <Button type="button" variant="danger" size="sm" onClick={handleRemoveCover}>
                      Hapus
                    </Button>
                  )}
                </div>

                <div className="space-y-1.5">
                  <label htmlFor="news-cover-url" className="text-xs font-semibold text-slate-600 dark:text-slate-400 block">
                    Atau URL Gambar
                  </label>
                  <Input
                    id="news-cover-url"
                    type="text"
                    value={formData.cover_image}
                    onChange={handleCoverUrlChange}
                    placeholder="https://... atau /storage/..."
                  />
                </div>

                <p className="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                  Format disarankan: JPG, PNG, atau WebP (rasio 16:9). File unggahan otomatis dioptimalkan ke WebP.
                </p>
              </div>
            </div>
          </aside>
        </form>
      </div>
    </AppLayout>
  );
}
