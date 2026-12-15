import React, { useState, useEffect, useMemo, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { useDispatch, useSelector } from 'react-redux';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Badge from '../../../atoms/Badge';
import Input from '../../../atoms/Input';
import DataTable from '../../../organisms/DataTable/DataTable';
import {
  fetchAdminUsers,
  createAdminUser,
  updateAdminUser,
  deleteAdminUser,
} from '../../../../features/admin/adminUsersSlice';
import api from '../../../../services/api';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';

export default function AdminUsersPage() {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { users, loading } = useSelector((state) => state.adminUsers);

  const [searchTerm, setSearchTerm] = useState('');
  const [filterProgram, setFilterProgram] = useState('');
  const [filterClassLevel, setFilterClassLevel] = useState('');
  const [filterRole, setFilterRole] = useState('');
  const [availableRoles, setAvailableRoles] = useState([]);
  const [availablePrograms, setAvailablePrograms] = useState([]);
  const [classLevels, setClassLevels] = useState([]);
  
  const [availableSchools, setAvailableSchools] = useState([]);
  
  const [modalOpen, setModalOpen] = useState(false);
  const [editingUser, setEditingUser] = useState(null);
  const [exportingFormat, setExportingFormat] = useState(null);
  const [importModalOpen, setImportModalOpen] = useState(false);
  const [importFile, setImportFile] = useState(null);
  const [restoreMode, setRestoreMode] = useState('skip');
  const [importing, setImporting] = useState(false);
  const importFileInputRef = useRef(null);
  const [formData, setFormData] = useState({
    name: '',
    email: '',
    program: '',
    phone: '',
    school_id: '',
    school: '',
    nisn: '',
    class_level: '',
    gender: '',
    birth_year: '',
    address: '',
    role: 'siswa',
    is_active: true,
  });

  useEffect(() => {
    dispatch(fetchAdminUsers());
    api.get('/admin/roles').then((res) => setAvailableRoles(res.data)).catch(() => {});
    api.get('/learning-packages').then((res) => setAvailablePrograms(res.data)).catch(() => {});
    api.get('/schools/public').then((res) => setAvailableSchools(res.data)).catch(() => {});
    api.get('/class-levels').then((res) => {
      if (Array.isArray(res.data)) setClassLevels(res.data);
    }).catch(() => {});
  }, [dispatch]);

  const handleSchoolChange = (e) => {
    const selectedId = e.target.value;
    const selectedSchool = availableSchools.find(s => String(s.id) === String(selectedId));
    
    setFormData(prev => {
      const nextData = { ...prev, school_id: selectedId, school: selectedSchool ? selectedSchool.name : '' };
      // Auto-select program if school has an active package
      if (selectedSchool && selectedSchool.active_learning_packages && selectedSchool.active_learning_packages.length > 0) {
        nextData.program = selectedSchool.active_learning_packages[0].name;
      }
      return nextData;
    });
  };

  const openModal = (user = null) => {
    if (user) {
      const userSchool = availableSchools.find(
        (s) => String(s.id) === String(user.school_id) || (s.name && s.name.toLowerCase() === (user.school || '').toLowerCase())
      );
      const schoolProgram = userSchool?.active_learning_packages?.[0]?.name;

      setFormData({
        name: user.name,
        email: user.email,
        program: schoolProgram || user.program || '',
        phone: user.phone || '',
        school_id: user.school_id || (userSchool ? String(userSchool.id) : ''),
        school: user.school || (userSchool ? userSchool.name : ''),
        nisn: user.nisn || '',
        class_level: user.class_level || '',
        gender: user.gender || '',
        birth_year: user.birth_year ? String(user.birth_year) : '',
        address: user.address || '',
        role: user.roles?.[0] || 'siswa',
        is_active: user.is_active,
      });
      setEditingUser(user);
    } else {
      setEditingUser(null);
      setFormData({
        name: '',
        email: '',
        program: '',
        phone: '',
        school_id: '',
        school: '',
        nisn: '',
        class_level: '',
        gender: '',
        birth_year: '',
        address: '',
        role: 'siswa',
        is_active: true,
      });
    }
    setModalOpen(true);
  };

  const handleSave = async (e) => {
    e.preventDefault();
    try {
      if (editingUser) {
        await dispatch(updateAdminUser({ id: editingUser.id, ...formData })).unwrap();
        toast.success('Pengguna berhasil diperbarui!');
      } else {
        await dispatch(createAdminUser(formData)).unwrap();
        toast.success('Pengguna berhasil ditambahkan!');
      }
      setModalOpen(false);
    } catch (err) {
      toast.error(err || 'Gagal menyimpan pengguna');
    }
  };

  const handleDelete = async (userId) => {
    if (window.confirm('Yakin ingin menghapus pengguna ini?')) {
      try {
        await dispatch(deleteAdminUser(userId)).unwrap();
        toast.success('Pengguna berhasil dihapus');
      } catch (err) {
        toast.error(err || 'Gagal menghapus pengguna');
      }
    }
  };

  const handleExportBackup = async (format = 'xlsx') => {
    try {
      setExportingFormat(format);
      const response = await api.get(`/admin/users/export?format=${format}`, {
        responseType: 'blob',
      });
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `backup-data-pengguna-${new Date().toISOString().split('T')[0]}.${format}`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      toast.success(`Backup data pengguna (${format.toUpperCase()}) berhasil diunduh!`);
    } catch {
      toast.error(`Gagal mengekspor backup pengguna (${format.toUpperCase()})`);
    } finally {
      setExportingFormat(null);
    }
  };

  const handleDownloadTemplate = async (format = 'xlsx') => {
    try {
      const response = await api.get(`/admin/users/template?format=${format}`, {
        responseType: 'blob',
      });
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `template-import-data-pengguna.${format}`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      toast.success(`Template ${format.toUpperCase()} pengguna berhasil diunduh!`);
    } catch {
      toast.error('Gagal mengunduh template pengguna');
    }
  };

  const handleImportRestore = async (e) => {
    e.preventDefault();
    if (!importFile) {
      toast.error('Pilih file Excel atau CSV terlebih dahulu');
      return;
    }

    const payload = new FormData();
    payload.append('file', importFile);
    payload.append('mode', restoreMode);

    try {
      setImporting(true);
      const response = await api.post('/admin/users/import', payload, {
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
        toast.success(message || `Berhasil memproses ${imported + updated} pengguna!`);
      } else if (skipped > 0 && rowErrors.length === 0) {
        toast.info(message || `${skipped} pengguna dilewati karena sudah terdaftar.`);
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
            <strong>{rowErrors.length} baris gagal diproses:</strong>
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
      dispatch(fetchAdminUsers());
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
        toast.error(err.response?.data?.message || 'Gagal melakukan import/restore data pengguna');
      }
    } finally {
      setImporting(false);
    }
  };

  const currentSchool = useMemo(() => {
    return availableSchools.find(
      (s) => String(s.id) === String(formData.school_id) || (s.name && s.name.toLowerCase() === (formData.school || '').toLowerCase())
    );
  }, [availableSchools, formData.school_id, formData.school]);

  const currentSchoolPackages = currentSchool?.active_learning_packages || [];

  const getProgramBadgeColor = (val) => {
    const colors = { mandiri: 'slate', intensif: 'blue', garansi: 'gold' };
    return colors[val?.toLowerCase()] || 'purple';
  };

  const [activeTab, setActiveTab] = useState('siswa');

  // Filtered dataset
  const filteredUsers = useMemo(() => {
    return users.filter((u) => {
      const matchSearch = searchTerm === '' || u.name.toLowerCase().includes(searchTerm.toLowerCase()) || u.email.includes(searchTerm);
      const matchProgram = filterProgram === '' || u.program === filterProgram;
      const matchClassLevel = filterClassLevel === '' || u.class_level === filterClassLevel;
      
      const isSiswa = u.roles?.includes('siswa');
      const hasNoRole = !u.roles || u.roles.length === 0;

      let matchTab = false;
      if (activeTab === 'siswa') {
        matchTab = isSiswa || hasNoRole;
      } else if (activeTab === 'pengurus') {
        matchTab = !isSiswa && !hasNoRole;
      } else if (activeTab === 'semua') {
        matchTab = true;
      }

      return matchSearch && matchProgram && (activeTab !== 'siswa' || matchClassLevel) && matchTab;
    });
  }, [users, searchTerm, filterProgram, filterClassLevel, activeTab]);

  // TanStack Table Column Definitions
  const columns = useMemo(
    () => [
      {
        accessorKey: 'name',
        header: 'Nama',
        cell: (info) => <span className="font-bold text-slate-900 dark:text-slate-100">{info.getValue()}</span>,
      },
      {
        accessorKey: 'email',
        header: 'Email',
      },
      {
        accessorKey: 'class_level',
        header: 'Tingkat Kelas',
        cell: (info) => {
          const val = info.getValue();
          return val ? <Badge color="blue">{val}</Badge> : <span className="text-xs text-slate-400">-</span>;
        },
      },
      {
        accessorKey: 'program',
        header: 'Program',
        cell: (info) => {
          const val = info.getValue();
          return val ? <Badge color={getProgramBadgeColor(val)}>{val}</Badge> : '-';
        },
      },
      {
        accessorKey: 'roles',
        header: 'Role',
        cell: (info) => {
          const roles = info.getValue() || [];
          if (roles.length === 0) {
            return <Badge color="rose">⚠️ Tanpa Role</Badge>;
          }
          return (
            <div className="flex gap-1">
              {roles.map((r) => (
                <Badge key={r} color="blue">{r}</Badge>
              ))}
            </div>
          );
        },
      },
      {
        accessorKey: 'is_active',
        header: 'Status',
        cell: (info) => (
          info.getValue() ? <Badge color="emerald">✓ Aktif</Badge> : <Badge color="slate">Nonaktif</Badge>
        ),
      },
      {
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => (
          <div className="flex gap-2 justify-end">
            <Button variant="ghost" size="sm" onClick={(e) => { e.stopPropagation(); openModal(row.original); }}>
              Edit
            </Button>
            <Button variant="danger" size="sm" onClick={(e) => { e.stopPropagation(); handleDelete(row.original.id); }}>
              Hapus
            </Button>
          </div>
        ),
      },
    ],
    []
  );

  const handleRowClick = (user) => {
    if (user.roles?.includes('siswa') || activeTab === 'siswa') {
      navigate(`/admin/users/${user.id}`);
    }
  };

  return (
    <AppLayout title="Kelola Pengguna & Siswa">
      <div className="w-full pb-16 space-y-6">
        {/* Header */}
        <div className="flex flex-wrap items-center justify-between gap-3 mb-8">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100">Manajemen Pengguna</h2>
            <p className="text-slate-600 dark:text-slate-400 text-sm">Total Pengguna Terdaftar: {users.length}</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              onClick={() => handleExportBackup('xlsx')}
              disabled={exportingFormat !== null}
              className="text-xs flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-excel']} className="text-emerald-600" />
              <span>{exportingFormat === 'xlsx' ? 'Mengekspor...' : 'Backup Excel'}</span>
            </Button>
            <Button
              variant="outline"
              onClick={() => handleExportBackup('csv')}
              disabled={exportingFormat !== null}
              className="text-xs flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-csv']} className="text-blue-600" />
              <span>{exportingFormat === 'csv' ? 'Mengekspor...' : 'Backup CSV'}</span>
            </Button>
            <Button
              variant="outline"
              onClick={() => setImportModalOpen(true)}
              className="text-xs border-emerald-500/60 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 flex items-center gap-1.5"
            >
              <FontAwesomeIcon icon={['fas', 'file-import']} />
              <span>Restore / Import</span>
            </Button>
            <Button variant="outline" onClick={() => navigate('/admin/class-levels')}>
              🎓 Master Tingkat Kelas
            </Button>
            <Button onClick={() => openModal()}>+ Tambah Pengguna</Button>
          </div>
        </div>

        {/* Tabs for Separation */}
        <div className="flex gap-2 mb-6 border-b border-slate-200 dark:border-slate-800 pb-2">
          <button
            onClick={() => setActiveTab('siswa')}
            className={`px-4 py-2 font-semibold text-sm rounded-md transition-all ${
              activeTab === 'siswa'
                ? 'bg-blue-600 text-white shadow-lg shadow-blue-500/25'
                : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
            }`}
          >
            Data Siswa
          </button>
          <button
            onClick={() => setActiveTab('pengurus')}
            className={`px-4 py-2 font-semibold text-sm rounded-md transition-all ${
              activeTab === 'pengurus'
                ? 'bg-blue-600 text-white shadow-lg shadow-blue-500/25'
                : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
            }`}
          >
            Data Pengurus (Admin & Tutor)
          </button>
          <button
            onClick={() => setActiveTab('semua')}
            className={`px-4 py-2 font-semibold text-sm rounded-md transition-all ${
              activeTab === 'semua'
                ? 'bg-blue-600 text-white shadow-lg shadow-blue-500/25'
                : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
            }`}
          >
            Semua Pengguna
          </button>
        </div>

        {/* Filters */}
        <div className="grid md:grid-cols-4 gap-4 mb-6">
          <Input
            placeholder="Cari nama atau email..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
          />
          {activeTab === 'siswa' && (
            <>
              <select
                value={filterClassLevel}
                onChange={(e) => setFilterClassLevel(e.target.value)}
                className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                <option value="">Semua Tingkat Kelas</option>
                {classLevels.map((lvl) => (
                  <option key={lvl.id} value={lvl.name}>{lvl.name}</option>
                ))}
              </select>
              <select
                value={filterProgram}
                onChange={(e) => setFilterProgram(e.target.value)}
                className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                <option value="">Semua Program</option>
                {availablePrograms.map((p) => (
                  <option key={p.id} value={p.name}>{p.name}</option>
                ))}
              </select>
            </>
          )}
          <Button variant="ghost" onClick={() => dispatch(fetchAdminUsers())}>
            🔄 Refresh Data
          </Button>
        </div>

        {/* TanStack Paginated Table */}
        <DataTable columns={columns} data={filteredUsers} loading={loading} onRowClick={handleRowClick} />

        {/* Modal (Wide horizontal layout) */}
        {modalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-5xl max-h-[95vh] overflow-y-auto p-6 shadow-2xl">
              <div className="flex items-center justify-between pb-3 mb-4 border-b border-slate-200 dark:border-slate-800">
                <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100">
                  {editingUser ? 'Edit Pengguna' : 'Tambah Pengguna'}
                </h2>
                <button
                  type="button"
                  onClick={() => setModalOpen(false)}
                  className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer"
                  aria-label="Tutup modal pengguna"
                >
                  ✕
                </button>
              </div>

              <form onSubmit={handleSave} className="space-y-4">
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                  {/* Left Column: Account, Role & School */}
                  <div className="lg:col-span-6 space-y-3.5">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Nama Lengkap <span className="text-red-500">*</span>
                        </label>
                        <Input
                          value={formData.name}
                          onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                          required
                          placeholder="Nama lengkap"
                        />
                      </div>

                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Email <span className="text-red-500">*</span>
                        </label>
                        <Input
                          type="email"
                          value={formData.email}
                          onChange={(e) => setFormData({ ...formData, email: e.target.value })}
                          required
                          placeholder="email@domain.com"
                        />
                      </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Role Pengguna
                        </label>
                        <select
                          value={formData.role}
                          onChange={(e) => setFormData({ ...formData, role: e.target.value })}
                          className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                        >
                          {availableRoles.map(role => (
                            <option key={role.id} value={role.name}>{role.name}</option>
                          ))}
                        </select>
                      </div>

                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Program
                        </label>
                        <select
                          value={formData.program}
                          onChange={(e) => setFormData({ ...formData, program: e.target.value })}
                          className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                        >
                          <option value="">Pilih Program</option>
                          {currentSchoolPackages.length > 0 && (
                            <optgroup label={`Paket Mitra: ${currentSchool?.name}`}>
                              {currentSchoolPackages.map((p) => (
                                <option key={`school-pkg-${p.id}`} value={p.name}>
                                  ⭐ {p.name}
                                </option>
                              ))}
                            </optgroup>
                          )}
                          <optgroup label="Daftar Paket Program">
                            {availablePrograms.map((p) => (
                              <option key={p.id} value={p.name}>{p.name}</option>
                            ))}
                          </optgroup>
                          <optgroup label="Program Standar (Legacy)">
                            <option value="intensif">Intensif</option>
                            <option value="mandiri">Mandiri</option>
                            <option value="garansi">Garansi</option>
                          </optgroup>
                        </select>
                        {currentSchoolPackages.length > 0 && (
                          <p className="text-[11px] text-emerald-600 dark:text-emerald-400 mt-1 flex items-center gap-1">
                            <span>✓</span> Terpilih otomatis dari paket sekolah
                          </p>
                        )}
                      </div>
                    </div>

                    <div className={`grid grid-cols-1 ${formData.role === 'siswa' ? 'sm:grid-cols-2' : ''} gap-3`}>
                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Asal Sekolah
                        </label>
                        <select
                          value={formData.school_id}
                          onChange={handleSchoolChange}
                          className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                        >
                          <option value="">Pilih Sekolah (Opsional)</option>
                          {availableSchools.map((s) => (
                            <option key={s.id} value={s.id}>{s.name}</option>
                          ))}
                        </select>
                      </div>

                      {formData.role === 'siswa' && (
                        <div>
                          <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                            Tingkat Kelas
                          </label>
                          <select
                            value={formData.class_level}
                            onChange={(e) => setFormData({ ...formData, class_level: e.target.value })}
                            className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                          >
                            <option value="">Pilih Tingkat Kelas</option>
                            {classLevels.map((lvl) => (
                              <option key={lvl.id} value={lvl.name}>{lvl.name}</option>
                            ))}
                            {formData.class_level && !classLevels.some((lvl) => lvl.name === formData.class_level) && (
                              <option value={formData.class_level}>{formData.class_level}</option>
                            )}
                          </select>
                        </div>
                      )}
                    </div>

                    <div className="flex items-center gap-2 pt-1">
                      <input
                        type="checkbox"
                        id="is_active"
                        checked={formData.is_active}
                        onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                        className="w-4 h-4 rounded text-blue-600"
                      />
                      <label htmlFor="is_active" className="text-sm font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                        Aktifkan Pengguna
                      </label>
                    </div>
                  </div>

                  {/* Right Column: Contact & Profile */}
                  <div className="lg:col-span-6 p-4 rounded-xl bg-slate-50/80 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-800 space-y-3.5">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Nomor HP / WA
                        </label>
                        <Input
                          value={formData.phone}
                          onChange={(e) => setFormData({ ...formData, phone: e.target.value })}
                          placeholder="08123456789"
                        />
                      </div>

                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Jenis Kelamin
                        </label>
                        <select
                          value={formData.gender}
                          onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                          className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                        >
                          <option value="">Pilih Gender</option>
                          <option value="laki-laki">Laki-laki</option>
                          <option value="perempuan">Perempuan</option>
                        </select>
                      </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          Tahun Lahir
                        </label>
                        <Input
                          type="number"
                          value={formData.birth_year}
                          onChange={(e) => setFormData({ ...formData, birth_year: e.target.value })}
                          placeholder="Contoh: 2006"
                          min="1950"
                          max="2030"
                        />
                      </div>

                      <div>
                        <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                          NISN
                        </label>
                        <Input
                          value={formData.nisn}
                          onChange={(e) => setFormData({ ...formData, nisn: e.target.value })}
                          placeholder="10 digit NISN"
                        />
                      </div>
                    </div>

                    <div>
                      <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                        Alamat Lengkap
                      </label>
                      <textarea
                        rows={2}
                        value={formData.address}
                        onChange={(e) => setFormData({ ...formData, address: e.target.value })}
                        placeholder="Alamat domisili atau tempat tinggal"
                        className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm resize-none"
                      />
                    </div>
                  </div>
                </div>

                <div className="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-800">
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setModalOpen(false)}
                    className="px-6"
                  >
                    Batal
                  </Button>
                  <Button type="submit" className="px-6">
                    Simpan
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Backup/Restore & Import Modal */}
        {importModalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-6 shadow-2xl">
              <div className="flex items-center justify-between mb-2">
                <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'file-import']} className="text-blue-500" />
                  Restore / Import Data Pengguna
                </h2>
                <button
                  type="button"
                  onClick={() => { setImportModalOpen(false); setImportFile(null); }}
                  className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer"
                  aria-label="Tutup modal import pengguna"
                >
                  ✕
                </button>
              </div>
              <p className="text-xs text-slate-500 mb-4">
                Unggah file hasil Backup atau file berdasarkan Template untuk memulihkan dan mengimpor seluruh akun pengguna (siswa, tutor, admin sekolah, admin).
              </p>

              <div className="mb-4 p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 flex flex-wrap items-center justify-between gap-2">
                <div>
                  <div className="text-xs font-bold text-emerald-800 dark:text-emerald-200">Template Data Pengguna</div>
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
                <div className="text-xs font-bold text-slate-700 dark:text-slate-200">Mode Penanganan Email yang Sudah Ada:</div>
                <label className="flex items-start gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                  <input
                    type="radio"
                    name="restore_mode"
                    value="skip"
                    checked={restoreMode === 'skip'}
                    onChange={() => setRestoreMode('skip')}
                    className="mt-0.5 text-blue-600"
                  />
                  <span>
                    <strong>Lewati Pengguna Terdaftar (Aman)</strong> — hanya menambah akun baru dan melewati email/NISN yang sudah ada.
                  </span>
                </label>
                <label className="flex items-start gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                  <input
                    type="radio"
                    name="restore_mode"
                    value="restore"
                    checked={restoreMode === 'restore'}
                    onChange={() => setRestoreMode('restore')}
                    className="mt-0.5 text-blue-600"
                  />
                  <span>
                    <strong>Restore / Perbarui Data Lama</strong> — menimpa data profil, role, sekolah, dan status pengguna yang cocok berdasarkan email (password lama dipertahankan bila kolom <code>password</code> kosong).
                  </span>
                </label>
              </div>

              <div className="mb-4 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70 text-[11px] text-amber-800 dark:text-amber-300 leading-relaxed">
                <strong>Catatan Keamanan Backup:</strong> Demi keamanan, kolom <code>password</code> pada file Backup sengaja dikosongkan. Untuk akun baru tanpa password, password default-nya adalah <code>NISN</code> (bagi siswa) atau <code>password123</code>.
              </div>

              <form onSubmit={handleImportRestore} className="space-y-4">
                <div className="p-4 rounded-xl border-2 border-dashed border-slate-200 dark:border-slate-800 hover:border-blue-500 transition-colors text-center">
                  <input
                    type="file"
                    ref={importFileInputRef}
                    onChange={e => setImportFile(e.target.files?.[0] || null)}
                    accept=".xlsx,.xls,.csv"
                    className="hidden"
                    id="users_import_file_input"
                  />
                  <label htmlFor="users_import_file_input" className="cursor-pointer block">
                    <div className="w-12 h-12 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-600 mx-auto flex items-center justify-center text-xl mb-2">
                      <FontAwesomeIcon icon={['fas', 'file-excel']} />
                    </div>
                    <div className="text-sm font-semibold text-slate-700 dark:text-slate-200">
                      {importFile ? importFile.name : 'Klik untuk memilih file Backup / Excel / CSV'}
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
                    {importing ? 'Memproses...' : (restoreMode === 'restore' ? 'Mulai Restore' : 'Mulai Import')}
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
