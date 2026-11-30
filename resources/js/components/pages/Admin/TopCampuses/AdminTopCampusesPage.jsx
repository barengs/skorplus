import React, { useState, useEffect, useMemo } from 'react';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Badge from '../../../atoms/Badge';
import Input from '../../../atoms/Input';
import DataTable from '../../../organisms/DataTable/DataTable';
import api from '../../../../services/api';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faBuildingColumns,
  faPlus,
  faEdit,
  faTrash,
  faArrowsRotate,
  faArrowUpRightFromSquare,
} from '@fortawesome/free-solid-svg-icons';

const EMPTY_FORM = {
  name: '',
  abbreviation: '',
  location: '',
  national_rank: 1,
  world_rank: '',
  accreditation: 'Unggul',
  min_utbk_score: 650,
  favorite_majors: '',
  highlight: '',
  website_url: '',
  source: 'Admin SkorPluss',
  sort_order: 1,
  is_active: true,
};

export default function AdminTopCampusesPage() {
  const [campuses, setCampuses] = useState([]);
  const [loading, setLoading] = useState(true);
  const [syncing, setSyncing] = useState(false);
  const [searchTerm, setSearchTerm] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [editingCampus, setEditingCampus] = useState(null);
  const [saving, setSaving] = useState(false);
  const [formData, setFormData] = useState(EMPTY_FORM);

  const loadCampuses = async () => {
    setLoading(true);
    try {
      const res = await api.get('/admin/top-campuses');
      setCampuses(Array.isArray(res.data) ? res.data : []);
    } catch {
      toast.error('Gagal memuat data info kampus terbaik');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadCampuses();
  }, []);

  const openModal = (campus = null) => {
    if (campus) {
      setEditingCampus(campus);
      setFormData({
        name: campus.name || '',
        abbreviation: campus.abbreviation || '',
        location: campus.location || '',
        national_rank: campus.national_rank ?? 1,
        world_rank: campus.world_rank || '',
        accreditation: campus.accreditation || 'Unggul',
        min_utbk_score: campus.min_utbk_score ?? '',
        favorite_majors: campus.favorite_majors || '',
        highlight: campus.highlight || '',
        website_url: campus.website_url || '',
        source: campus.source || 'Admin SkorPluss',
        sort_order: campus.sort_order ?? 1,
        is_active: Boolean(campus.is_active),
      });
    } else {
      setEditingCampus(null);
      setFormData({
        ...EMPTY_FORM,
        national_rank: campuses.length + 1,
        sort_order: campuses.length + 1,
      });
    }
    setModalOpen(true);
  };

  const handleSave = async (e) => {
    e.preventDefault();
    setSaving(true);
    try {
      const payload = {
        ...formData,
        national_rank: parseInt(formData.national_rank, 10) || 1,
        sort_order: parseInt(formData.sort_order, 10) || 0,
        min_utbk_score: formData.min_utbk_score !== '' && formData.min_utbk_score !== null
          ? parseInt(formData.min_utbk_score, 10)
          : null,
        website_url: formData.website_url?.trim() || null,
      };

      if (editingCampus) {
        const res = await api.put(`/admin/top-campuses/${editingCampus.id}`, payload);
        setCampuses((prev) =>
          prev.map((item) => (item.id === editingCampus.id ? res.data.campus : item))
        );
        toast.success('Info kampus terbaik berhasil diperbarui!');
      } else {
        const res = await api.post('/admin/top-campuses', payload);
        setCampuses((prev) => [...prev, res.data.campus]);
        toast.success('Info kampus terbaik berhasil ditambahkan!');
      }
      setModalOpen(false);
    } catch (err) {
      const msg =
        err?.response?.data?.errors
          ? Object.values(err.response.data.errors).flat().join(', ')
          : err?.response?.data?.message || 'Gagal menyimpan info kampus terbaik';
      toast.error(msg);
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async (campus) => {
    if (!window.confirm(`Hapus info kampus "${campus.name}"?`)) return;
    try {
      await api.delete(`/admin/top-campuses/${campus.id}`);
      setCampuses((prev) => prev.filter((item) => item.id !== campus.id));
      toast.success('Info kampus terbaik berhasil dihapus');
    } catch {
      toast.error('Gagal menghapus info kampus terbaik');
    }
  };

  const handleSyncFromSource = async () => {
    setSyncing(true);
    try {
      const res = await api.post('/admin/top-campuses/sync');
      if (Array.isArray(res.data?.campuses)) {
        setCampuses(res.data.campuses);
      } else {
        await loadCampuses();
      }
      toast.success(res.data?.message || 'Berhasil sinkronisasi data kampus terbaik!');
    } catch {
      toast.error('Gagal melakukan sinkronisasi data kampus terbaik');
    } finally {
      setSyncing(false);
    }
  };

  const filteredCampuses = useMemo(() => {
    return campuses.filter((c) => {
      if (!searchTerm) return true;
      const q = searchTerm.toLowerCase();
      return (
        (c.name || '').toLowerCase().includes(q) ||
        (c.abbreviation || '').toLowerCase().includes(q) ||
        (c.location || '').toLowerCase().includes(q) ||
        (c.favorite_majors || '').toLowerCase().includes(q)
      );
    });
  }, [campuses, searchTerm]);

  const columns = useMemo(
    () => [
      {
        accessorKey: 'national_rank',
        header: 'Peringkat',
        cell: (info) => (
          <div className="flex flex-col gap-1">
            <span className="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 w-fit">
              #{info.getValue()} Nasional
            </span>
            {info.row.original.world_rank && (
              <span className="text-[11px] font-semibold text-violet-600 dark:text-violet-400">
                {info.row.original.world_rank}
              </span>
            )}
          </div>
        ),
      },
      {
        accessorKey: 'name',
        header: 'Nama Kampus',
        cell: (info) => (
          <div>
            <div className="font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
              <span>{info.getValue()}</span>
              {info.row.original.abbreviation && (
                <Badge color="slate">{info.row.original.abbreviation}</Badge>
              )}
            </div>
            <div className="text-xs text-slate-500 mt-0.5">
              {info.row.original.location || '-'}
              {info.row.original.website_url && (
                <a
                  href={info.row.original.website_url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="ml-2 text-blue-600 hover:underline inline-flex items-center gap-1"
                >
                  Web <FontAwesomeIcon icon={faArrowUpRightFromSquare} className="text-[10px]" />
                </a>
              )}
            </div>
          </div>
        ),
      },
      {
        accessorKey: 'min_utbk_score',
        header: 'Target UTBK',
        cell: (info) => (
          <div className="space-y-1">
            <Badge color="gold">
              {info.getValue() ? `≥ ${info.getValue()}` : 'Fleksibel'}
            </Badge>
            <div className="text-[11px] text-emerald-600 dark:text-emerald-400 font-semibold">
              Akreditasi: {info.row.original.accreditation || 'Unggul'}
            </div>
          </div>
        ),
      },
      {
        accessorKey: 'favorite_majors',
        header: 'Prodi Favorit',
        cell: (info) => (
          <span className="text-xs text-slate-600 dark:text-slate-300 line-clamp-2 max-w-xs block">
            {info.getValue() || '-'}
          </span>
        ),
      },
      {
        accessorKey: 'source',
        header: 'Sumber',
        cell: (info) => (
          <span className="text-xs text-slate-500 dark:text-slate-400">
            {info.getValue() || 'Admin SkorPluss'}
          </span>
        ),
      },
      {
        accessorKey: 'is_active',
        header: 'Status',
        cell: (info) =>
          info.getValue() ? (
            <Badge color="emerald">✓ Tampil</Badge>
          ) : (
            <Badge color="slate">Nonaktif</Badge>
          ),
      },
      {
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => (
          <div className="flex gap-1 justify-end">
            <Button variant="ghost" size="sm" onClick={() => openModal(row.original)}>
              <FontAwesomeIcon icon={faEdit} className="mr-1" /> Edit
            </Button>
            <Button variant="danger" size="sm" onClick={() => handleDelete(row.original)}>
              <FontAwesomeIcon icon={faTrash} />
            </Button>
          </div>
        ),
      },
    ],
    []
  );

  return (
    <AppLayout title="Info Kampus Terbaik">
      <div className="w-full pb-16 space-y-6">
        <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100 flex items-center gap-2.5">
              <FontAwesomeIcon icon={faBuildingColumns} className="text-blue-600" />
              <span>Kelola Info Kampus Terbaik</span>
            </h2>
            <p className="text-slate-500 text-sm mt-0.5">
              Atur daftar informasi kampus terbaik yang tampil berjalan di beranda siswa, atau grab/sinkron data otomatis dari sumber eksternal (Hipolabs API & QS WUR).
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            <Button variant="outline" onClick={handleSyncFromSource} disabled={syncing}>
              <FontAwesomeIcon icon={faArrowsRotate} spin={syncing} className="mr-2" />
              {syncing ? 'Menyinkronkan...' : 'Grab / Sinkron Data Kampus Terbaik'}
            </Button>
            <Button onClick={() => openModal()}>
              <FontAwesomeIcon icon={faPlus} className="mr-2" /> Tambah Kampus
            </Button>
          </div>
        </div>

        <div className="grid md:grid-cols-3 gap-3">
          <Input
            placeholder="Cari nama kampus, singkatan, lokasi, atau prodi..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
          />
        </div>

        <DataTable columns={columns} data={filteredCampuses} loading={loading} />
      </div>

      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4 overflow-y-auto">
          <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-xl p-6 shadow-2xl my-auto">
            <h2 className="text-xl font-bold text-slate-900 dark:text-slate-100 mb-4">
              {editingCampus ? 'Edit Info Kampus Terbaik' : 'Tambah Info Kampus Terbaik'}
            </h2>

            <form onSubmit={handleSave} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div className="sm:col-span-2">
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Nama Kampus <span className="text-red-500">*</span>
                  </label>
                  <Input
                    value={formData.name}
                    onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                    placeholder="Contoh: Universitas Indonesia"
                    required
                  />
                </div>
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Singkatan
                  </label>
                  <Input
                    value={formData.abbreviation}
                    onChange={(e) => setFormData({ ...formData, abbreviation: e.target.value })}
                    placeholder="UI"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Peringkat Nasional
                  </label>
                  <Input
                    type="number"
                    min="1"
                    value={formData.national_rank}
                    onChange={(e) => setFormData({ ...formData, national_rank: e.target.value })}
                  />
                </div>
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Peringkat Dunia
                  </label>
                  <Input
                    value={formData.world_rank}
                    onChange={(e) => setFormData({ ...formData, world_rank: e.target.value })}
                    placeholder="QS WUR #206"
                  />
                </div>
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Target Skor UTBK
                  </label>
                  <Input
                    type="number"
                    min="100"
                    max="1000"
                    value={formData.min_utbk_score}
                    onChange={(e) => setFormData({ ...formData, min_utbk_score: e.target.value })}
                    placeholder="685"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div className="sm:col-span-2">
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Lokasi
                  </label>
                  <Input
                    value={formData.location}
                    onChange={(e) => setFormData({ ...formData, location: e.target.value })}
                    placeholder="Depok, Jawa Barat"
                  />
                </div>
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Akreditasi
                  </label>
                  <Input
                    value={formData.accreditation}
                    onChange={(e) => setFormData({ ...formData, accreditation: e.target.value })}
                    placeholder="Unggul"
                  />
                </div>
              </div>

              <div>
                <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                  Program Studi Favorit
                </label>
                <Input
                  value={formData.favorite_majors}
                  onChange={(e) => setFormData({ ...formData, favorite_majors: e.target.value })}
                  placeholder="Kedokteran, Ilmu Komputer, Hukum, Manajemen"
                />
              </div>

              <div>
                <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                  Ringkasan / Highlight Kampus
                </label>
                <textarea
                  rows={2}
                  value={formData.highlight}
                  onChange={(e) => setFormData({ ...formData, highlight: e.target.value })}
                  placeholder="Keunggulan atau info penting seleksi masuk..."
                  className="w-full px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 text-sm resize-none"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div className="sm:col-span-2">
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Website Resmi
                  </label>
                  <Input
                    type="url"
                    value={formData.website_url}
                    onChange={(e) => setFormData({ ...formData, website_url: e.target.value })}
                    placeholder="https://www.ui.ac.id"
                  />
                </div>
                <div>
                  <label className="text-sm font-semibold text-slate-700 dark:text-slate-300 block mb-1">
                    Urutan Tampil
                  </label>
                  <Input
                    type="number"
                    min="0"
                    value={formData.sort_order}
                    onChange={(e) => setFormData({ ...formData, sort_order: e.target.value })}
                  />
                </div>
              </div>

              <div className="flex items-center gap-2 pt-1">
                <input
                  type="checkbox"
                  id="top_campus_active"
                  checked={formData.is_active}
                  onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                  className="w-4 h-4 rounded text-blue-600"
                />
                <label
                  htmlFor="top_campus_active"
                  className="text-sm font-semibold text-slate-700 dark:text-slate-300"
                >
                  Aktifkan (Tampil di info berjalan beranda siswa)
                </label>
              </div>

              <div className="flex gap-3 pt-4">
                <Button
                  type="button"
                  variant="ghost"
                  onClick={() => setModalOpen(false)}
                  className="flex-1"
                >
                  Batal
                </Button>
                <Button type="submit" className="flex-1" disabled={saving}>
                  {saving ? 'Menyimpan...' : 'Simpan'}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
