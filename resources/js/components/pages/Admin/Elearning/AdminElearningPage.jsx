import React, { useState, useEffect, useRef } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { Link, useNavigate } from 'react-router-dom';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Badge from '../../../atoms/Badge';
import Input from '../../../atoms/Input';
import FormField from '../../../molecules/FormField';
import { fetchAdminCourses, createAdminCourse, updateAdminCourse, deleteAdminCourse } from '../../../../features/admin/adminElearningSlice';
import { toast } from 'react-toastify';
import api from '../../../../services/api';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import AiCourseGeneratorModal from '../../../molecules/AiCourseGeneratorModal';

export default function AdminElearningPage() {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { courses, loading } = useSelector((state) => state.adminElearning);
  const [isAiModalOpen, setIsAiModalOpen] = useState(false);
  const [togglingId, setTogglingId] = useState(null);
  const [publishingAll, setPublishingAll] = useState(false);
  const [exportingFormat, setExportingFormat] = useState(null);
  const [importModalOpen, setImportModalOpen] = useState(false);
  const [importFile, setImportFile] = useState(null);
  const [importMode, setImportMode] = useState('skip');
  const [importing, setImporting] = useState(false);
  const importFileInputRef = useRef(null);

  const draftCourses = courses.filter((course) => !course.is_active);
  const publishedCount = courses.length - draftCourses.length;

  useEffect(() => {
    dispatch(fetchAdminCourses());
  }, [dispatch]);

  const handleTogglePublish = async (course) => {
    try {
      setTogglingId(course.id);
      await dispatch(updateAdminCourse({ id: course.id, data: { is_active: !course.is_active } })).unwrap();
      toast.success(
        course.is_active
          ? 'Materi diubah menjadi Draft (disembunyikan dari landing page).'
          : 'Materi berhasil dipublikasikan ke halaman kursus!'
      );
    } catch (err) {
      toast.error('Gagal memperbarui status publikasi materi');
    } finally {
      setTogglingId(null);
    }
  };

  const handlePublishAllDrafts = async () => {
    if (draftCourses.length === 0) return;

    try {
      setPublishingAll(true);
      await Promise.all(
        draftCourses.map((course) =>
          dispatch(updateAdminCourse({ id: course.id, data: { is_active: true } })).unwrap()
        )
      );
      toast.success(`${draftCourses.length} materi Draft berhasil dipublikasikan ke halaman kursus!`);
    } catch (err) {
      toast.error('Sebagian materi gagal dipublikasikan');
    } finally {
      setPublishingAll(false);
    }
  };

  const handleDelete = async (id) => {
    if (confirm('Yakin ingin menghapus pelajaran ini?')) {
      try {
        await dispatch(deleteAdminCourse(id)).unwrap();
        toast.success('Pelajaran berhasil dihapus!');
      } catch (err) {
        toast.error('Gagal menghapus pelajaran');
      }
    }
  };

  const handleExport = async (format = 'xlsx') => {
    try {
      setExportingFormat(format);
      const response = await api.get(`/admin/elearning/courses/export?format=${format}`, {
        responseType: 'blob',
      });
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `data-elearning-${new Date().toISOString().split('T')[0]}.${format}`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      toast.success(`Data E-Learning (${format.toUpperCase()}) berhasil diunduh!`);
    } catch {
      toast.error(`Gagal mengekspor data E-Learning (${format.toUpperCase()})`);
    } finally {
      setExportingFormat(null);
    }
  };

  const handleDownloadTemplate = async (format = 'xlsx') => {
    try {
      const response = await api.get(`/admin/elearning/courses/template?format=${format}`, {
        responseType: 'blob',
      });
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `template-import-elearning.${format}`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      toast.success(`Template ${format.toUpperCase()} E-Learning berhasil diunduh!`);
    } catch {
      toast.error('Gagal mengunduh template E-Learning');
    }
  };

  const handleImport = async (e) => {
    e.preventDefault();
    if (!importFile) {
      toast.error('Pilih file Excel atau CSV terlebih dahulu');
      return;
    }

    const payload = new FormData();
    payload.append('file', importFile);
    payload.append('mode', importMode);

    try {
      setImporting(true);
      const response = await api.post('/admin/elearning/courses/import', payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      const {
        message,
        imported = 0,
        updated = 0,
        skipped = 0,
        skipped_details: skippedDetails = [],
        errors: rowErrors = [],
      } = response.data || {};

      if (imported > 0 || updated > 0) {
        toast.success(message || 'Data E-Learning berhasil diimpor!');
      } else if (skipped > 0 && rowErrors.length === 0) {
        toast.info(message || `${skipped} kursus dilewati karena sudah terdaftar.`);
      }

      if (skipped > 0 && skippedDetails.length > 0) {
        toast.warning(
          <div>
            <strong>{skipped} kursus dilewati (duplikat / sudah terdaftar):</strong>
            <ul className="list-disc pl-4 mt-1 text-xs">
              {skippedDetails.slice(0, 3).map((item, idx) => <li key={idx}>{item}</li>)}
              {skippedDetails.length > 3 && <li>...dan {skippedDetails.length - 3} lainnya</li>}
            </ul>
          </div>,
          { autoClose: 7000 }
        );
      }

      if (rowErrors.length > 0) {
        toast.error(
          <div>
            <strong>{rowErrors.length} baris gagal diimpor:</strong>
            <ul className="list-disc pl-4 mt-1 text-xs">
              {rowErrors.slice(0, 3).map((item, idx) => <li key={idx}>{item}</li>)}
              {rowErrors.length > 3 && <li>...dan {rowErrors.length - 3} lainnya</li>}
            </ul>
          </div>,
          { autoClose: 8000 }
        );
      }

      setImportModalOpen(false);
      setImportFile(null);
      if (importFileInputRef.current) {
        importFileInputRef.current.value = '';
      }
      dispatch(fetchAdminCourses());
    } catch (err) {
      const errors = err.response?.data?.errors;
      if (errors) {
        toast.error(
          <div>
            <strong>Validasi gagal:</strong>
            <ul className="list-disc pl-4 mt-1 text-xs">
              {Object.values(errors).flat().map((e, i) => <li key={i}>{e}</li>)}
            </ul>
          </div>
        );
      } else {
        toast.error(err.response?.data?.message || 'Gagal mengimpor data E-Learning');
      }
    } finally {
      setImporting(false);
    }
  };

  const renderStars = (rating) => {
    const stars = [];
    for (let i = 1; i <= 5; i++) {
      stars.push(
        <span key={i} className={i <= Math.round(rating) ? 'text-yellow-400' : 'text-slate-300'}>
          ★
        </span>
      );
    }
    return stars;
  };

  return (
    <AppLayout title="Kelola E-Learning">
      <div className="w-full pb-16 space-y-6">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 sm:mb-8">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100">Manajemen Materi E-Learning</h2>
            <p className="text-slate-600 dark:text-slate-400 text-sm">Kelola daftar pelajaran, modul, dan video.</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button
              variant="outline"
              onClick={() => handleExport('xlsx')}
              disabled={exportingFormat !== null}
              className="text-xs flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-excel']} className="text-emerald-600" />
              <span>{exportingFormat === 'xlsx' ? 'Mengekspor...' : 'Export Excel'}</span>
            </Button>
            <Button
              variant="outline"
              onClick={() => handleExport('csv')}
              disabled={exportingFormat !== null}
              className="text-xs flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-csv']} className="text-blue-600" />
              <span>{exportingFormat === 'csv' ? 'Mengekspor...' : 'Export CSV'}</span>
            </Button>
            <Button
              variant="outline"
              onClick={() => setImportModalOpen(true)}
              className="text-xs border-emerald-500/60 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-import']} />
              <span>Import Excel / CSV</span>
            </Button>
            <Button variant="soft" onClick={() => setIsAiModalOpen(true)}>
              <FontAwesomeIcon icon={['fas', 'wand-magic-sparkles']} /> Generate dari Dokumen (AI)
            </Button>
            <Button onClick={() => navigate('/admin/elearning/courses/create')}>
              <FontAwesomeIcon icon={['fas', 'plus']} /> Tambah Pelajaran
            </Button>
          </div>
        </div>

        <AiCourseGeneratorModal
          isOpen={isAiModalOpen}
          onClose={() => setIsAiModalOpen(false)}
          onSaved={(course) => {
            setIsAiModalOpen(false);
            dispatch(fetchAdminCourses());
            navigate(`/admin/elearning/courses/${course.id}/curriculum`);
          }}
        />

        {!loading && draftCourses.length > 0 && (
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70">
            <div className="flex items-start sm:items-center gap-3 text-sm text-amber-900 dark:text-amber-200">
              <FontAwesomeIcon icon={['fas', 'circle-exclamation']} className="text-amber-600 dark:text-amber-400 mt-0.5 sm:mt-0 shrink-0" />
              <span>
                Ada <strong>{draftCourses.length}</strong> dari <strong>{courses.length}</strong> materi berstatus{' '}
                <strong>Draft</strong> ({publishedCount} dipublikasikan). Materi Draft tidak ditampilkan pada halaman kursus landing page.
              </span>
            </div>
            <Button
              size="sm"
              onClick={handlePublishAllDrafts}
              loading={publishingAll}
              disabled={publishingAll}
              className="shrink-0 bg-amber-600 hover:bg-amber-700 text-white"
            >
              Publikasikan Semua Draft
            </Button>
          </div>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
          {loading ? (
            <div className="col-span-full flex justify-center p-12">
              <div className="w-8 h-8 border-4 border-blue-500 border-t-transparent rounded-full animate-spin" />
            </div>
          ) : (
            courses.map(course => (
              <div key={course.id} className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-lg overflow-hidden hover:shadow-lg transition-shadow flex flex-col justify-between">
                {/* Clickable Area for Card */}
                <Link to={`/admin/elearning/courses/${course.id}/curriculum`} className="block hover:opacity-90 transition-opacity cursor-pointer">
                  {/* Thumbnail */}
                  <div className="relative w-full h-40 bg-slate-100 dark:bg-slate-800">
                    {course.thumbnail ? (
                      <img src={course.thumbnail} alt={course.title} className="w-full h-full object-cover" />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center text-4xl text-slate-300">
                        <FontAwesomeIcon icon={['fas', 'image']} />
                      </div>
                    )}
                    <span
                      className={`absolute top-2.5 right-2.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold shadow-xs ${
                        course.is_active
                          ? 'bg-emerald-600/90 text-white'
                          : 'bg-amber-500/95 text-white'
                      }`}
                    >
                      {course.is_active ? 'Dipublikasikan' : 'Draft'}
                    </span>
                  </div>

                  {/* Content */}
                  <div className="p-4 pb-0">
                    <Badge color="blue" className="mb-2">{course.category}</Badge>
                    <h3 className="font-bold text-lg text-slate-900 dark:text-slate-100 mb-2 line-clamp-2">{course.title}</h3>
                    <div 
                      className="text-sm text-slate-600 dark:text-slate-400 line-clamp-2 mb-3 rich-text prose dark:prose-invert" 
                      dangerouslySetInnerHTML={{ __html: course.description }}
                    />

                    {/* Stats */}
                    <div className="flex items-center justify-between text-xs text-slate-500 mb-3">
                      <span className="flex items-center gap-1.5"><FontAwesomeIcon icon={['fas', 'users']} /> {course.participants || 0} peserta</span>
                      <div className="flex items-center gap-1">
                        {renderStars(course.rating || 0)}
                        <span className="ml-1">{(Number(course.rating) || 0).toFixed(1)}</span>
                      </div>
                    </div>
                  </div>
                </Link>

                {/* Actions */}
                <div className="p-4 pt-3 mt-auto border-t border-slate-100 dark:border-slate-800 flex justify-between items-center bg-slate-50/50 dark:bg-slate-800/20">
                  <Link to={`/admin/elearning/courses/${course.id}/curriculum`}>
                    <Button variant="ghost" size="sm" className="text-blue-600 hover:bg-blue-50 font-semibold">
                      <FontAwesomeIcon icon={['fas', 'folder-open']} className="mr-2" /> Kurikulum
                    </Button>
                  </Link>
                  <div className="flex gap-1">
                    <button
                      type="button"
                      onClick={() => handleTogglePublish(course)}
                      disabled={togglingId === course.id || publishingAll}
                      className={`p-2 rounded transition-colors disabled:opacity-50 ${
                        course.is_active
                          ? 'text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/30'
                          : 'text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-900/30'
                      }`}
                      title={
                        course.is_active
                          ? 'Jadikan Draft (Sembunyikan dari Landing Page)'
                          : 'Publikasikan ke Landing Page'
                      }
                    >
                      <FontAwesomeIcon icon={['fas', course.is_active ? 'eye-slash' : 'eye']} />
                    </button>
                    <button 
                      onClick={() => navigate(`/admin/elearning/courses/${course.id}/edit`)} 
                      className="p-2 text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-900/30 rounded transition-colors" 
                      title="Edit Course"
                    >
                      <FontAwesomeIcon icon={['fas', 'pen-to-square']} />
                    </button>
                    <button 
                      onClick={() => handleDelete(course.id)} 
                      className="p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 rounded transition-colors" 
                      title="Hapus Course"
                    >
                      <FontAwesomeIcon icon={['fas', 'trash-can']} />
                    </button>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>

      </div>

      {/* Import E-Learning Modal */}
      {importModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
          <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-6 shadow-2xl">
            <div className="flex items-center justify-between mb-2">
              <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <FontAwesomeIcon icon={['fas', 'file-import']} className="text-blue-500" />
                Import Materi E-Learning
              </h2>
              <button
                type="button"
                onClick={() => { setImportModalOpen(false); setImportFile(null); }}
                className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer"
                aria-label="Tutup modal import E-Learning"
              >
                ✕
              </button>
            </div>
            <p className="text-xs text-slate-500 mb-4">
              Unduh template Excel atau CSV di bawah untuk mengimpor kursus beserta modul dan materinya secara massal.
            </p>

            <div className="mb-4 p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 flex flex-wrap items-center justify-between gap-2">
              <div>
                <div className="text-xs font-bold text-emerald-800 dark:text-emerald-200">Template Materi E-Learning</div>
                <div className="text-[11px] text-emerald-600 dark:text-emerald-400">Format .xlsx &amp; .csv siap isi</div>
              </div>
              <div className="flex items-center gap-2">
                <Button type="button" size="sm" variant="outline" onClick={() => handleDownloadTemplate('xlsx')} className="border-emerald-500 text-emerald-600 hover:bg-emerald-500 hover:text-white text-xs">
                  <FontAwesomeIcon icon={['fas', 'download']} className="mr-1.5" />
                  Template Excel
                </Button>
                <Button type="button" size="sm" variant="outline" onClick={() => handleDownloadTemplate('csv')} className="border-blue-500 text-blue-600 hover:bg-blue-500 hover:text-white text-xs">
                  <FontAwesomeIcon icon={['fas', 'download']} className="mr-1.5" />
                  Template CSV
                </Button>
              </div>
            </div>

            <div className="mb-4 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-800 space-y-2">
              <div className="text-xs font-bold text-slate-700 dark:text-slate-200">Mode Jika Kursus Sudah Terdaftar:</div>
              <label className="flex items-start gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                <input
                  type="radio"
                  name="elearning_import_mode"
                  value="skip"
                  checked={importMode === 'skip'}
                  onChange={() => setImportMode('skip')}
                  className="mt-0.5 text-blue-600"
                />
                <span>
                  <strong>Lewati Kursus Terdaftar (Aman)</strong> — hanya menambah kursus baru beserta modul &amp; materinya.
                </span>
              </label>
              <label className="flex items-start gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                <input
                  type="radio"
                  name="elearning_import_mode"
                  value="restore"
                  checked={importMode === 'restore'}
                  onChange={() => setImportMode('restore')}
                  className="mt-0.5 text-blue-600"
                />
                <span>
                  <strong>Perbarui / Restore Kursus</strong> — memperbarui info kursus serta menambah/memperbarui modul dan materi dari file backup.
                </span>
              </label>
            </div>

            <div className="mb-4 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70 text-[11px] text-amber-800 dark:text-amber-300 leading-relaxed">
              <strong>Catatan:</strong> Mendukung <strong>.xlsx, .xls, dan .csv</strong>. Kolom utama: <code>judul_kursus</code>, <code>kategori</code>, <code>deskripsi_kursus</code>, <code>status_kursus</code> (<code>publish</code>/<code>draft</code>), <code>modul</code>, <code>judul_materi</code>, <code>tipe_materi</code> (<code>video</code>/<code>reading</code>/<code>quiz</code>/<code>assignment</code>), <code>url_video</code>, <code>konten_materi</code>.
            </div>

            <form onSubmit={handleImport} className="space-y-4">
              <div className="p-4 rounded-xl border-2 border-dashed border-slate-200 dark:border-slate-800 hover:border-blue-500 transition-colors text-center">
                <input
                  type="file"
                  ref={importFileInputRef}
                  onChange={e => setImportFile(e.target.files?.[0] || null)}
                  accept=".xlsx,.xls,.csv"
                  className="hidden"
                  id="elearning_import_file_input"
                />
                <label htmlFor="elearning_import_file_input" className="cursor-pointer block">
                  <div className="w-12 h-12 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-600 mx-auto flex items-center justify-center text-xl mb-2">
                    <FontAwesomeIcon icon={['fas', 'file-excel']} />
                  </div>
                  <div className="text-sm font-semibold text-slate-700 dark:text-slate-200">
                    {importFile ? importFile.name : 'Klik untuk memilih file Excel atau CSV'}
                  </div>
                  <div className="text-xs text-slate-400 mt-1">
                    Format yang didukung: .xlsx, .xls, .csv
                  </div>
                </label>
              </div>

              <div className="flex gap-3 pt-2">
                <Button type="button" variant="ghost" onClick={() => { setImportModalOpen(false); setImportFile(null); }} className="flex-1">
                  Batal
                </Button>
                <Button type="submit" className="flex-1" disabled={importing || !importFile}>
                  {importing ? 'Memproses...' : 'Mulai Import'}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
