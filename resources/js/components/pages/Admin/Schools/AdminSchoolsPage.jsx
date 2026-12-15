import React, { useState, useEffect, useMemo, useRef } from 'react';
import { Link } from 'react-router-dom';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Badge from '../../../atoms/Badge';
import Input from '../../../atoms/Input';
import Avatar from '../../../atoms/Avatar';
import DataTable from '../../../organisms/DataTable/DataTable';
import api from '../../../../services/api';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { compressImageToFile } from '../../../../utils/imageCompressor';

export default function AdminSchoolsPage() {
  const [schools, setSchools] = useState([]);
  const [loading, setLoading] = useState(true);
  const [searchTerm, setSearchTerm] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editingSchool, setEditingSchool] = useState(null);
  const [formData, setFormData] = useState({
    name: '', npsn: '', email: '', phone: '', address: '', logo: '', photo: '', is_active: true,
    // Admin account creation (new school only)
    admin_name: '', admin_email: '', admin_password: '', admin_avatar: '',
  });
  const [saving, setSaving] = useState(false);
  const [uploadingLogo, setUploadingLogo] = useState(false);
  const [uploadingPhoto, setUploadingPhoto] = useState(false);
  const [uploadingInitialAdminAvatar, setUploadingInitialAdminAvatar] = useState(false);

  const logoInputRef = useRef(null);
  const photoInputRef = useRef(null);
  const initialAdminAvatarInputRef = useRef(null);

  const [adminModalOpen, setAdminModalOpen] = useState(false);
  const [selectedSchool, setSelectedSchool] = useState(null);
  const [adminForm, setAdminForm] = useState({ name: '', email: '', password: '', phone: '', avatar: '' });
  const [savingAdmin, setSavingAdmin] = useState(false);
  const [uploadingAdminAvatar, setUploadingAdminAvatar] = useState(false);
  const adminAvatarInputRef = useRef(null);

  const [exportingFormat, setExportingFormat] = useState(null);
  const [importModalOpen, setImportModalOpen] = useState(false);
  const [importFile, setImportFile] = useState(null);
  const [importing, setImporting] = useState(false);
  const importFileInputRef = useRef(null);

  const loadSchools = async () => {
    setLoading(true);
    try {
      const res = await api.get('/admin/schools');
      setSchools(res.data);
    } catch {
      toast.error('Gagal memuat data sekolah');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { loadSchools(); }, []);

  const handleFileUpload = async (file, type = 'avatar') => {
    if (!file) return null;
    const maxDim = type === 'thumbnail' ? 1280 : 512;
    const compressedFile = await compressImageToFile(file, { maxWidth: maxDim, maxHeight: maxDim, quality: 0.85 });
    const form = new FormData();
    form.append('file', compressedFile);
    const endpoint = type === 'thumbnail' ? '/admin/upload/thumbnail' : '/upload/avatar';
    const res = await api.post(endpoint, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return res.data.url;
  };

  const openModal = (school = null) => {
    if (school) {
      setFormData({
        name: school.name, npsn: school.npsn || '', email: school.email || '',
        phone: school.phone || '', address: school.address || '',
        logo: school.logo || '', photo: school.photo || '',
        is_active: school.is_active,
        admin_name: '', admin_email: '', admin_password: '', admin_avatar: '',
      });
      setEditingSchool(school);
    } else {
      setFormData({
        name: '', npsn: '', email: '', phone: '', address: '', logo: '', photo: '', is_active: true,
        admin_name: '', admin_email: '', admin_password: '', admin_avatar: '',
      });
      setEditingSchool(null);
    }
    setModalOpen(true);
  };

  const handleSave = async (e) => {
    e.preventDefault();
    setSaving(true);
    try {
      if (editingSchool) {
        const res = await api.put(`/admin/schools/${editingSchool.id}`, formData);
        setSchools(s => s.map(x => x.id === editingSchool.id ? res.data : x));
        toast.success('Sekolah berhasil diperbarui!');
      } else {
        const res = await api.post('/admin/schools', formData);
        setSchools(s => [res.data, ...s]);
        toast.success('Sekolah berhasil didaftarkan!');
      }
      setModalOpen(false);
    } catch (err) {
      toast.error(err?.response?.data?.message || 'Gagal menyimpan sekolah');
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async (id) => {
    if (!window.confirm('Yakin ingin menghapus sekolah ini?')) return;
    try {
      await api.delete(`/admin/schools/${id}`);
      setSchools(s => s.filter(x => x.id !== id));
      toast.success('Sekolah berhasil dihapus');
    } catch {
      toast.error('Gagal menghapus sekolah');
    }
  };

  const openAdminModal = (school) => {
    setSelectedSchool(school);
    setAdminForm({ name: '', email: '', password: '', phone: '', avatar: '' });
    setAdminModalOpen(true);
  };

  const handleSaveAdmin = async (e) => {
    e.preventDefault();
    setSavingAdmin(true);
    try {
      await api.post(`/admin/schools/${selectedSchool.id}/admin`, adminForm);
      toast.success('Akun Admin Sekolah berhasil dibuat!');
      setAdminModalOpen(false);
      loadSchools();
    } catch (err) {
      toast.error(err?.response?.data?.message || 'Gagal membuat akun admin');
    } finally {
      setSavingAdmin(false);
    }
  };

  const handleExportSchools = async (format = 'xlsx') => {
    try {
      setExportingFormat(format);
      const query = new URLSearchParams({ format });
      if (searchTerm) {
        query.set('search', searchTerm);
      }
      const response = await api.get(`/admin/schools/export?${query.toString()}`, {
        responseType: 'blob',
      });
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `data-sekolah-${new Date().toISOString().split('T')[0]}.${format}`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      toast.success(`Data sekolah (${format.toUpperCase()}) berhasil diunduh!`);
    } catch {
      toast.error(`Gagal mengekspor data sekolah (${format.toUpperCase()})`);
    } finally {
      setExportingFormat(null);
    }
  };

  const handleDownloadTemplate = async () => {
    try {
      const response = await api.get('/admin/schools/template', {
        responseType: 'blob',
      });
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', 'template-import-data-sekolah.xlsx');
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      toast.success('Template Excel sekolah berhasil diunduh!');
    } catch {
      toast.error('Gagal mengunduh template Excel sekolah');
    }
  };

  const handleImportSchools = async (e) => {
    e.preventDefault();
    if (!importFile) {
      toast.error('Pilih file Excel atau CSV terlebih dahulu');
      return;
    }

    const payload = new FormData();
    payload.append('file', importFile);

    try {
      setImporting(true);
      const response = await api.post('/admin/schools/import', payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      const {
        message,
        imported = 0,
        skipped = 0,
        skipped_details: skippedDetails = [],
        errors: rowErrors = [],
      } = response.data || {};

      if (imported > 0) {
        toast.success(message || `${imported} sekolah berhasil diimpor!`);
      } else if (skipped > 0 && rowErrors.length === 0) {
        toast.info(message || `${skipped} data sekolah dilewati karena sudah terdaftar.`);
      }

      if (skipped > 0 && skippedDetails.length > 0) {
        toast.warning(
          <div>
            <strong>{skipped} baris dilewati (duplikat / sudah terdaftar):</strong>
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
      loadSchools();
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
        toast.error(err.response?.data?.message || 'Gagal mengimpor data sekolah');
      }
    } finally {
      setImporting(false);
    }
  };

  const filteredSchools = useMemo(() => {
    if (!searchTerm) return schools;
    const s = searchTerm.toLowerCase();
    return schools.filter(x =>
      x.name.toLowerCase().includes(s) ||
      (x.npsn || '').includes(s) ||
      (x.email || '').toLowerCase().includes(s)
    );
  }, [schools, searchTerm]);

  const columns = useMemo(() => [
    {
      accessorKey: 'name',
      header: 'Sekolah & Logo',
      cell: (info) => (
        <div className="flex items-center gap-3">
          <div className="w-11 h-11 rounded-xl bg-slate-100 dark:bg-slate-800 p-1 border border-slate-200 dark:border-slate-700 flex items-center justify-center shrink-0 overflow-hidden shadow-xs">
            {info.row.original.logo ? (
              <img src={info.row.original.logo} alt="Logo" className="w-full h-full object-contain" />
            ) : (
              <FontAwesomeIcon icon={['fas', 'school']} className="text-slate-400 text-lg" />
            )}
          </div>
          <div>
            <Link
              to={`/admin/schools/${info.row.original.id}`}
              className="font-bold text-slate-900 dark:text-slate-100 hover:text-blue-600 dark:hover:text-blue-400 transition-colors"
            >
              {info.getValue()}
            </Link>
            {info.row.original.npsn && (
              <div className="text-xs text-slate-500 font-mono">NPSN: {info.row.original.npsn}</div>
            )}
          </div>
        </div>
      ),
    },
    {
      accessorKey: 'email',
      header: 'Kontak',
      cell: (info) => (
        <div className="text-sm">
          {info.row.original.email && <div>{info.row.original.email}</div>}
          {info.row.original.phone && <div className="text-xs text-slate-500">{info.row.original.phone}</div>}
        </div>
      ),
    },
    {
      accessorKey: 'students_count',
      header: () => <div className="text-center w-full">Siswa</div>,
      cell: (info) => (
        <div className="flex justify-center">
          <Badge color="blue">{info.getValue() || 0} siswa</Badge>
        </div>
      ),
    },
    {
      accessorKey: 'admins_count',
      header: () => <div className="text-center w-full">Admin</div>,
      cell: (info) => (
        <div className="flex justify-center">
          <Badge color="purple">{info.getValue() || 0} admin</Badge>
        </div>
      ),
    },
    {
      accessorKey: 'is_active',
      header: () => <div className="text-center w-full">Status</div>,
      cell: (info) => (
        <div className="flex justify-center">
          {info.getValue()
            ? <Badge color="emerald">✓ Aktif</Badge>
            : <Badge color="slate">Nonaktif</Badge>}
        </div>
      ),
    },
    {
      id: 'actions',
      header: () => <div className="text-right w-full pr-1">Aksi</div>,
      cell: ({ row }) => (
        <div className="flex items-center gap-1.5 justify-end whitespace-nowrap min-w-[210px]">
          <Link to={`/admin/schools/${row.original.id}`}>
            <Button variant="outline" size="sm" className="text-xs px-2.5 h-8 inline-flex items-center">
              <FontAwesomeIcon icon={['fas', 'eye']} className="mr-1.5 text-slate-500" /> Detail
            </Button>
          </Link>
          <Button
            variant="outline"
            size="sm"
            className="text-xs px-2.5 h-8 text-blue-600 border-blue-200 hover:bg-blue-50 dark:hover:bg-blue-900/30 inline-flex items-center"
            onClick={() => openAdminModal(row.original)}
          >
            <FontAwesomeIcon icon={['fas', 'user-plus']} className="mr-1.5" /> Admin
          </Button>
          <Button
            variant="ghost"
            size="sm"
            className="w-8 h-8 p-0 inline-flex items-center justify-center text-slate-500 hover:text-blue-600 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg border border-transparent hover:border-slate-200 dark:hover:border-slate-700"
            title="Edit Sekolah"
            onClick={() => openModal(row.original)}
          >
            <FontAwesomeIcon icon={['fas', 'pen']} className="text-xs" />
          </Button>
          <Button
            variant="ghost"
            size="sm"
            className="w-8 h-8 p-0 inline-flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/20 rounded-lg border border-transparent hover:border-rose-200 dark:hover:border-rose-900/40"
            title="Hapus Sekolah"
            onClick={() => handleDelete(row.original.id)}
          >
            <FontAwesomeIcon icon={['fas', 'trash']} className="text-xs" />
          </Button>
        </div>
      ),
    },
  ], []);

  return (
    <AppLayout title="Manajemen Sekolah">
      <div className="w-full pb-16 space-y-6">
        {/* Header */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100">Manajemen Sekolah</h2>
            <p className="text-slate-500 text-sm mt-0.5">{schools.length} sekolah terdaftar</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              onClick={() => handleExportSchools('xlsx')}
              disabled={exportingFormat !== null}
              className="text-xs flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-excel']} className="text-emerald-600" />
              <span>{exportingFormat === 'xlsx' ? 'Mengekspor...' : 'Export Excel'}</span>
            </Button>
            <Button
              variant="outline"
              onClick={() => handleExportSchools('csv')}
              disabled={exportingFormat !== null}
              className="text-xs flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-csv']} className="text-blue-600" />
              <span>{exportingFormat === 'csv' ? 'Mengekspor...' : 'Export CSV'}</span>
            </Button>
            <Button
              variant="outline"
              onClick={() => setImportModalOpen(true)}
              className="border-emerald-500/60 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40"
            >
              <FontAwesomeIcon icon={['fas', 'file-import']} className="mr-2" /> Import Excel / CSV
            </Button>
            <Button onClick={() => openModal()}>
              <FontAwesomeIcon icon={['fas', 'plus']} className="mr-2" /> Daftarkan Sekolah
            </Button>
          </div>
        </div>

        {/* Filter */}
        <div className="flex flex-wrap items-center gap-3">
          <Input
            placeholder="Cari nama, NPSN, atau email..."
            value={searchTerm}
            onChange={e => setSearchTerm(e.target.value)}
            className="w-full sm:max-w-xs"
          />
          <Button variant="ghost" onClick={loadSchools}>🔄 Refresh</Button>
        </div>

        {/* Table */}
        <DataTable columns={columns} data={filteredSchools} loading={loading} />
      </div>

      {/* School Form Modal (Wide horizontal layout) */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
          <div className={`bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full ${editingSchool ? 'max-w-3xl' : 'max-w-5xl'} max-h-[95vh] overflow-y-auto p-6 shadow-2xl`}>
            <div className="flex items-center justify-between pb-3 mb-4 border-b border-slate-200 dark:border-slate-800">
              <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100">
                {editingSchool ? 'Edit Sekolah' : 'Daftarkan Sekolah Baru'}
              </h2>
              <button
                type="button"
                onClick={() => setModalOpen(false)}
                className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer"
                aria-label="Tutup modal"
              >
                ✕
              </button>
            </div>

            <form onSubmit={handleSave} className="space-y-4">
              <div className={`grid grid-cols-1 ${editingSchool ? 'md:grid-cols-12' : 'lg:grid-cols-12'} gap-5 items-start`}>
                {/* Left Column: School Data */}
                <div className={`${editingSchool ? 'md:col-span-12' : 'lg:col-span-7'} space-y-3.5`}>
                  {/* Logo & Photo Section */}
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 bg-slate-50 dark:bg-slate-800/50 rounded-xl border border-slate-200 dark:border-slate-800">
                    {/* Logo */}
                    <div>
                      <label className="text-xs font-semibold text-slate-700 dark:text-slate-300 block mb-1">Logo Sekolah</label>
                      <div className="flex items-center gap-2.5">
                        <div className="w-11 h-11 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 flex items-center justify-center overflow-hidden shrink-0">
                          {formData.logo ? (
                            <img src={formData.logo} alt="Logo" className="w-full h-full object-contain" />
                          ) : (
                            <FontAwesomeIcon icon={['fas', 'school']} className="text-slate-400" />
                          )}
                        </div>
                        <input
                          type="file"
                          ref={logoInputRef}
                          onChange={async (e) => {
                            const file = e.target.files?.[0];
                            if (!file) return;
                            setUploadingLogo(true);
                            try {
                              const url = await handleFileUpload(file, 'thumbnail');
                              if (url) setFormData(prev => ({ ...prev, logo: url }));
                            } catch { toast.error('Gagal mengunggah logo'); }
                            finally { setUploadingLogo(false); }
                          }}
                          accept="image/*"
                          className="hidden"
                        />
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => logoInputRef.current?.click()}
                          disabled={uploadingLogo}
                        >
                          {uploadingLogo ? '...' : 'Pilih Logo'}
                        </Button>
                      </div>
                    </div>

                    {/* Photo */}
                    <div>
                      <label className="text-xs font-semibold text-slate-700 dark:text-slate-300 block mb-1">Foto Gedung</label>
                      <div className="flex items-center gap-2.5">
                        <div className="w-11 h-11 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 flex items-center justify-center overflow-hidden shrink-0">
                          {formData.photo ? (
                            <img src={formData.photo} alt="Photo" className="w-full h-full object-cover" />
                          ) : (
                            <FontAwesomeIcon icon={['fas', 'image']} className="text-slate-400" />
                          )}
                        </div>
                        <input
                          type="file"
                          ref={photoInputRef}
                          onChange={async (e) => {
                            const file = e.target.files?.[0];
                            if (!file) return;
                            setUploadingPhoto(true);
                            try {
                              const url = await handleFileUpload(file, 'thumbnail');
                              if (url) setFormData(prev => ({ ...prev, photo: url }));
                            } catch { toast.error('Gagal mengunggah foto'); }
                            finally { setUploadingPhoto(false); }
                          }}
                          accept="image/*"
                          className="hidden"
                        />
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => photoInputRef.current?.click()}
                          disabled={uploadingPhoto}
                        >
                          {uploadingPhoto ? '...' : 'Pilih Foto'}
                        </Button>
                      </div>
                    </div>
                  </div>

                  {/* School fields in compact horizontal grid */}
                  <div className="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div className="sm:col-span-8">
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                        Nama Sekolah <span className="text-red-500">*</span>
                      </label>
                      <Input value={formData.name} onChange={e => setFormData({ ...formData, name: e.target.value })} required placeholder="SMAN 1 ..." />
                    </div>
                    <div className="sm:col-span-4">
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">NPSN</label>
                      <Input value={formData.npsn} onChange={e => setFormData({ ...formData, npsn: e.target.value })} placeholder="8 digit NPSN" />
                    </div>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Email Sekolah</label>
                      <Input type="email" value={formData.email} onChange={e => setFormData({ ...formData, email: e.target.value })} placeholder="info@sekolah.sch.id" />
                    </div>
                    <div>
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">No. Telepon</label>
                      <Input value={formData.phone} onChange={e => setFormData({ ...formData, phone: e.target.value })} placeholder="021-xxxxxx" />
                    </div>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                    <div className="sm:col-span-8">
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Alamat</label>
                      <textarea
                        rows={2}
                        value={formData.address}
                        onChange={e => setFormData({ ...formData, address: e.target.value })}
                        placeholder="Jl. ..."
                        className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm resize-none"
                      />
                    </div>
                    <div className="sm:col-span-4 flex items-center gap-2 pb-2.5">
                      <input type="checkbox" id="school_is_active" checked={formData.is_active} onChange={e => setFormData({ ...formData, is_active: e.target.checked })} className="w-4 h-4 rounded text-blue-600" />
                      <label htmlFor="school_is_active" className="text-sm font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">Aktifkan Sekolah</label>
                    </div>
                  </div>
                </div>

                {/* Right Column: Optional Initial School Admin — new schools only */}
                {!editingSchool && (
                  <div className="lg:col-span-5 p-4 rounded-xl bg-slate-50/80 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-800 space-y-3">
                    <div>
                      <p className="text-sm font-bold text-slate-800 dark:text-slate-200">
                        Buat Akun Admin Sekolah (Opsional)
                      </p>
                      <p className="text-xs text-slate-500 mt-0.5">
                        Isi jika ingin langsung membuat akun pengelola sekolah.
                      </p>
                    </div>

                    {/* Initial Admin Avatar */}
                    <div className="flex items-center gap-3 p-2.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
                      <Avatar name={formData.admin_name || 'Admin'} src={formData.admin_avatar} size="md" />
                      <div>
                        <input
                          type="file"
                          ref={initialAdminAvatarInputRef}
                          onChange={async (e) => {
                            const file = e.target.files?.[0];
                            if (!file) return;
                            setUploadingInitialAdminAvatar(true);
                            try {
                              const url = await handleFileUpload(file, 'avatar');
                              if (url) setFormData(prev => ({ ...prev, admin_avatar: url }));
                            } catch { toast.error('Gagal mengunggah foto'); }
                            finally { setUploadingInitialAdminAvatar(false); }
                          }}
                          accept="image/*"
                          className="hidden"
                        />
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => initialAdminAvatarInputRef.current?.click()}
                          disabled={uploadingInitialAdminAvatar}
                        >
                          {uploadingInitialAdminAvatar ? 'Mengunggah...' : 'Foto Admin'}
                        </Button>
                      </div>
                    </div>

                    <div>
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Nama Admin</label>
                      <Input value={formData.admin_name} onChange={e => setFormData({ ...formData, admin_name: e.target.value })} placeholder="Pak/Bu ..." />
                    </div>
                    <div>
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Email Admin</label>
                      <Input type="email" value={formData.admin_email} onChange={e => setFormData({ ...formData, admin_email: e.target.value })} placeholder="admin@sekolah.sch.id" />
                    </div>
                    <div>
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Password</label>
                      <Input type="password" value={formData.admin_password} onChange={e => setFormData({ ...formData, admin_password: e.target.value })} placeholder="Min. 6 karakter" />
                    </div>
                  </div>
                )}
              </div>

              <div className="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-800">
                <Button type="button" variant="ghost" onClick={() => setModalOpen(false)} className="px-6">Batal</Button>
                <Button type="submit" className="px-6" disabled={saving || uploadingLogo || uploadingPhoto || uploadingInitialAdminAvatar}>
                  {saving ? 'Menyimpan...' : 'Simpan Sekolah'}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Create Admin Modal */}
      {adminModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
          <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md p-6 shadow-2xl">
            <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100 mb-1">
              Tambah Admin Sekolah
            </h2>
            <p className="text-slate-500 text-sm mb-4">Sekolah: <strong>{selectedSchool?.name}</strong></p>

            <form onSubmit={handleSaveAdmin} className="space-y-4">
              {/* Admin Avatar */}
              <div className="flex items-center gap-3 p-3 bg-slate-50 dark:bg-slate-800/50 rounded-xl">
                <Avatar name={adminForm.name || 'Admin'} src={adminForm.avatar} size="lg" />
                <div className="flex-1">
                  <input
                    type="file"
                    ref={adminAvatarInputRef}
                    onChange={async (e) => {
                      const file = e.target.files?.[0];
                      if (!file) return;
                      setUploadingAdminAvatar(true);
                      try {
                        const url = await handleFileUpload(file, 'avatar');
                        if (url) setAdminForm(prev => ({ ...prev, avatar: url }));
                      } catch { toast.error('Gagal mengunggah foto'); }
                      finally { setUploadingAdminAvatar(false); }
                    }}
                    accept="image/*"
                    className="hidden"
                  />
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => adminAvatarInputRef.current?.click()}
                    disabled={uploadingAdminAvatar}
                  >
                    {uploadingAdminAvatar ? 'Mengunggah...' : 'Pilih Foto Admin'}
                  </Button>
                </div>
              </div>

              <div>
                <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Nama Admin <span className="text-red-500">*</span></label>
                <Input value={adminForm.name} onChange={e => setAdminForm({ ...adminForm, name: e.target.value })} required />
              </div>
              <div>
                <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Email <span className="text-red-500">*</span></label>
                <Input type="email" value={adminForm.email} onChange={e => setAdminForm({ ...adminForm, email: e.target.value })} required />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">Password <span className="text-red-500">*</span></label>
                  <Input type="password" value={adminForm.password} onChange={e => setAdminForm({ ...adminForm, password: e.target.value })} required />
                </div>
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">No. HP</label>
                  <Input value={adminForm.phone} onChange={e => setAdminForm({ ...adminForm, phone: e.target.value })} placeholder="081..." />
                </div>
              </div>
              <div className="flex gap-3 pt-2">
                <Button type="button" variant="ghost" onClick={() => setAdminModalOpen(false)} className="flex-1">Batal</Button>
                <Button type="submit" className="flex-1" disabled={savingAdmin || uploadingAdminAvatar}>
                  {savingAdmin ? 'Menyimpan...' : 'Buat Akun Admin'}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Import Schools Modal */}
      {importModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
          <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-lg p-6 shadow-2xl">
            <div className="flex items-center justify-between mb-2">
              <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <FontAwesomeIcon icon={['fas', 'file-import']} className="text-blue-500" />
                Import Data Sekolah
              </h2>
              <button
                type="button"
                onClick={() => { setImportModalOpen(false); setImportFile(null); }}
                className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer"
                aria-label="Tutup modal import"
              >
                ✕
              </button>
            </div>
            <p className="text-xs text-slate-500 mb-4">
              Unduh template Excel di bawah, isi data sekolah (dapat juga disimpan sebagai CSV), lalu unggah file untuk impor massal.
            </p>

            <div className="mb-4 p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 flex items-center justify-between gap-3">
              <div>
                <div className="text-xs font-bold text-emerald-800 dark:text-emerald-200">Template Format Sekolah</div>
                <div className="text-[11px] text-emerald-600 dark:text-emerald-400">File format .xlsx siap isi</div>
              </div>
              <Button type="button" size="sm" variant="outline" onClick={handleDownloadTemplate} className="border-emerald-500 text-emerald-600 hover:bg-emerald-500 hover:text-white shrink-0">
                <FontAwesomeIcon icon={['fas', 'download']} className="mr-1.5" />
                Unduh Template
              </Button>
            </div>

            <div className="mb-4 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70 text-[11px] text-amber-800 dark:text-amber-300 leading-relaxed">
              <strong>Catatan:</strong> Mendukung <strong>.xlsx, .xls, dan .csv</strong>. Kolom wajib: <code>nama_sekolah</code>. Kolom opsional: <code>npsn</code>, <code>email</code>, <code>no_telepon</code>, <code>alamat</code>, <code>status</code>, <code>nama_admin</code>, <code>email_admin</code>, <code>password_admin</code>. Data sekolah yang sudah terdaftar otomatis dilewati.
            </div>

            <form onSubmit={handleImportSchools} className="space-y-4">
              <div className="p-4 rounded-xl border-2 border-dashed border-slate-200 dark:border-slate-800 hover:border-blue-500 transition-colors text-center">
                <input
                  type="file"
                  ref={importFileInputRef}
                  onChange={e => setImportFile(e.target.files?.[0] || null)}
                  accept=".xlsx,.xls,.csv"
                  className="hidden"
                  id="school_import_file_input"
                />
                <label htmlFor="school_import_file_input" className="cursor-pointer block">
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
