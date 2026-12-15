import React, { useState, useEffect, useMemo } from 'react';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Input from '../../../atoms/Input';
import FormField from '../../../molecules/FormField';
import api from '../../../../services/api';
import { toast } from 'react-toastify';

const CRUD_COLUMNS = [
  { key: 'create', short: 'C', label: 'Create (Tambah)', color: 'text-emerald-600 dark:text-emerald-400', accent: 'accent-emerald-600' },
  { key: 'read', short: 'R', label: 'Read (Lihat / Sidebar)', color: 'text-blue-600 dark:text-blue-400', accent: 'accent-blue-600' },
  { key: 'update', short: 'U', label: 'Update (Ubah)', color: 'text-amber-600 dark:text-amber-400', accent: 'accent-amber-600' },
  { key: 'delete', short: 'D', label: 'Delete (Hapus)', color: 'text-rose-600 dark:text-rose-400', accent: 'accent-rose-600' },
];

const ICON_PRESETS = [
  'fa-house', 'fa-file-signature', 'fa-user-graduate', 'fa-video', 'fa-comments',
  'fa-users', 'fa-graduation-cap', 'fa-school', 'fa-cubes', 'fa-list-check',
  'fa-book-open-reader', 'fa-palette', 'fa-user-shield', 'fa-chart-pie',
  'fa-shield-halved', 'fa-gear', 'fa-book-bookmark', 'fa-building-columns', 'fa-headset',
];

function renderMenuIcon(icon) {
  if (!icon) {
    return <FontAwesomeIcon icon={['fas', 'circle']} className="text-xs text-slate-400" />;
  }
  if (typeof icon === 'string' && icon.startsWith('fa-')) {
    return <FontAwesomeIcon icon={['fas', icon.replace('fa-', '')]} />;
  }
  return <span>{icon}</span>;
}

export default function AdminRolesPage() {
  const [activeTab, setActiveTab] = useState('matrix'); // 'matrix' | 'menus'
  const [matrix, setMatrix] = useState([]);
  const [roles, setRoles] = useState([]);
  const [loading, setLoading] = useState(true);

  // Matrix Filters
  const [selectedRoleFilter, setSelectedRoleFilter] = useState('all');
  const [menuSearch, setMenuSearch] = useState('');

  // Drag & Drop State
  const [draggedMenuId, setDraggedMenuId] = useState(null);
  const [dropTarget, setDropTarget] = useState(null); // { id: number | null, section: 'main' | 'system', position: 'before' | 'after' | 'end' }
  const [savingOrder, setSavingOrder] = useState(false);

  // Modal New Role
  const [roleModalOpen, setRoleModalOpen] = useState(false);
  const [newRoleName, setNewRoleName] = useState('');

  // Modal Add/Edit Menu
  const [menuModalOpen, setMenuModalOpen] = useState(false);
  const [editingMenuId, setEditingMenuId] = useState(null);
  const [menuForm, setMenuForm] = useState({
    label: '',
    path: '',
    icon: 'fa-circle',
    section: 'main',
    is_active: true,
    assign_admin: true,
  });

  useEffect(() => {
    fetchMatrix();
  }, []);

  const notifySidebarUpdated = () => {
    window.dispatchEvent(new CustomEvent('menus-updated'));
  };

  const fetchMatrix = async () => {
    try {
      setLoading(true);
      const res = await api.get('/admin/roles/matrix');
      setMatrix(res.data.menus || []);
      setRoles(res.data.roles || []);
    } catch {
      toast.error('Gagal memuat data Role & Menu');
    } finally {
      setLoading(false);
    }
  };

  const getRoleCrud = (menu, roleId) => {
    const perm = menu.permissions?.[String(roleId)];
    if (perm) {
      return {
        create: !!perm.create,
        read: !!perm.read,
        update: !!perm.update,
        delete: !!perm.delete,
      };
    }
    const legacy = Array.isArray(menu.roles) && menu.roles.includes(roleId);
    return { create: legacy, read: legacy, update: legacy, delete: legacy };
  };

  const handleToggleCrud = async (menuId, roleId, permKey, currentVal) => {
    const nextVal = !currentVal;

    // Optimistic UI update
    setMatrix((prev) =>
      prev.map((menu) => {
        if (menu.id !== menuId) return menu;
        const current = getRoleCrud(menu, roleId);
        const updatedCrud =
          permKey === 'all'
            ? { create: nextVal, read: nextVal, update: nextVal, delete: nextVal }
            : { ...current, [permKey]: nextVal };

        const anyEnabled = updatedCrud.create || updatedCrud.read || updatedCrud.update || updatedCrud.delete;
        const nextRoles = anyEnabled
          ? Array.from(new Set([...(menu.roles || []), roleId]))
          : (menu.roles || []).filter((id) => id !== roleId);

        return {
          ...menu,
          roles: nextRoles,
          permissions: {
            ...(menu.permissions || {}),
            [String(roleId)]: updatedCrud,
          },
        };
      })
    );

    try {
      await api.post('/admin/roles/matrix/toggle', {
        menu_id: menuId,
        role_id: roleId,
        permission: permKey,
        value: nextVal,
      });
      notifySidebarUpdated();
    } catch {
      toast.error('Gagal memperbarui permission CRUD');
      fetchMatrix();
    }
  };

  const handleAddRole = async (e) => {
    e.preventDefault();
    try {
      await api.post('/admin/roles', { name: newRoleName });
      toast.success(`Role '${newRoleName}' berhasil dibuat!`);
      setNewRoleName('');
      setRoleModalOpen(false);
      fetchMatrix();
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal menambahkan role');
    }
  };

  const handleDeleteRole = async (role) => {
    if (confirm(`Yakin ingin menghapus role '${role.name}'? Akses menu terkait role ini akan hilang.`)) {
      try {
        await api.delete(`/admin/roles/${role.id}`);
        toast.success(`Role '${role.name}' berhasil dihapus!`);
        if (String(selectedRoleFilter) === String(role.id)) {
          setSelectedRoleFilter('all');
        }
        fetchMatrix();
        notifySidebarUpdated();
      } catch (err) {
        toast.error(err.response?.data?.message || 'Gagal menghapus role');
      }
    }
  };

  const isCoreRole = (name) => ['admin', 'siswa', 'tutor'].includes(name.toLowerCase());

  // ── Menu CRUD & Reordering ──────────────────────────────────────────────────
  const openCreateMenuModal = (defaultSection = 'main') => {
    setEditingMenuId(null);
    setMenuForm({
      label: '',
      path: '',
      icon: 'fa-circle',
      section: defaultSection,
      is_active: true,
      assign_admin: true,
    });
    setMenuModalOpen(true);
  };

  const openEditMenuModal = (menu) => {
    setEditingMenuId(menu.id);
    setMenuForm({
      label: menu.label || '',
      path: menu.path || '',
      icon: menu.icon || 'fa-circle',
      section: menu.section || 'main',
      is_active: !!menu.is_active,
      assign_admin: true,
    });
    setMenuModalOpen(true);
  };

  const handleSaveMenu = async (e) => {
    e.preventDefault();
    try {
      if (editingMenuId) {
        await api.put(`/admin/menus/${editingMenuId}`, {
          label: menuForm.label,
          path: menuForm.path,
          icon: menuForm.icon,
          section: menuForm.section,
          is_active: menuForm.is_active,
        });
        toast.success('Data menu berhasil diperbarui dan disimpan ke database!');
      } else {
        await api.post('/admin/menus', menuForm);
        toast.success('Menu baru berhasil disimpan ke database!');
      }
      setMenuModalOpen(false);
      await fetchMatrix();
      notifySidebarUpdated();
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal menyimpan data menu');
    }
  };

  const handleToggleMenuActive = async (menu) => {
    try {
      await api.put(`/admin/menus/${menu.id}`, { is_active: !menu.is_active });
      setMatrix((prev) => prev.map((m) => (m.id === menu.id ? { ...m, is_active: !menu.is_active } : m)));
      toast.success(`Menu '${menu.label}' ${!menu.is_active ? 'diaktifkan' : 'dinonaktifkan'}.`);
      notifySidebarUpdated();
    } catch {
      toast.error('Gagal mengubah status menu');
    }
  };

  const handleDeleteMenu = async (menu) => {
    if (!confirm(`Yakin ingin menghapus menu '${menu.label}' (${menu.path}) dari database?`)) {
      return;
    }
    try {
      await api.delete(`/admin/menus/${menu.id}`);
      toast.success(`Menu '${menu.label}' berhasil dihapus.`);
      await fetchMatrix();
      notifySidebarUpdated();
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal menghapus menu');
    }
  };

  const persistMenuOrder = async (nextOrderedList) => {
    const mainItems = nextOrderedList
      .filter((m) => m.section === 'main')
      .map((m, idx) => ({ ...m, sort_order: idx + 1 }));
    const systemItems = nextOrderedList
      .filter((m) => m.section === 'system')
      .map((m, idx) => ({ ...m, sort_order: idx + 1 }));

    const normalizedList = [...mainItems, ...systemItems];
    setMatrix(normalizedList);

    const payload = normalizedList.map((m) => ({
      id: m.id,
      section: m.section,
      sort_order: m.sort_order,
    }));

    try {
      setSavingOrder(true);
      await api.post('/admin/menus/reorder', { items: payload });
      toast.success('Posisi menu tersimpan ke database!');
      notifySidebarUpdated();
    } catch {
      toast.error('Gagal menyimpan urutan menu ke database');
      fetchMatrix();
    } finally {
      setSavingOrder(false);
    }
  };

  const handleDragStart = (e, menu) => {
    setDraggedMenuId(menu.id);
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', String(menu.id));
  };

  const handleDragOverRow = (e, targetMenu) => {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    if (!draggedMenuId || draggedMenuId === targetMenu.id) return;

    const rect = e.currentTarget.getBoundingClientRect();
    const midY = rect.top + rect.height / 2;
    const position = e.clientY < midY ? 'before' : 'after';

    if (
      dropTarget?.id !== targetMenu.id ||
      dropTarget?.section !== targetMenu.section ||
      dropTarget?.position !== position
    ) {
      setDropTarget({ id: targetMenu.id, section: targetMenu.section, position });
    }
  };

  const handleDragOverSectionEnd = (e, section) => {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    if (!draggedMenuId) return;
    if (dropTarget?.id !== null || dropTarget?.section !== section || dropTarget?.position !== 'end') {
      setDropTarget({ id: null, section, position: 'end' });
    }
  };

  const handleDropOnRow = async (e, targetMenu) => {
    e.preventDefault();
    e.stopPropagation();

    const sourceId = draggedMenuId || Number(e.dataTransfer.getData('text/plain'));
    const dropPos = dropTarget?.position || 'after';
    setDraggedMenuId(null);
    setDropTarget(null);

    if (!sourceId || sourceId === targetMenu.id) return;

    const sourceItem = matrix.find((m) => m.id === sourceId);
    if (!sourceItem) return;

    const remaining = matrix.filter((m) => m.id !== sourceId);
    const updatedSource = { ...sourceItem, section: targetMenu.section };
    const targetIdx = remaining.findIndex((m) => m.id === targetMenu.id);
    if (targetIdx === -1) return;

    const insertIdx = dropPos === 'before' ? targetIdx : targetIdx + 1;
    const nextList = [
      ...remaining.slice(0, insertIdx),
      updatedSource,
      ...remaining.slice(insertIdx),
    ];

    await persistMenuOrder(nextList);
  };

  const handleDropOnSectionEnd = async (e, targetSection) => {
    e.preventDefault();
    const sourceId = draggedMenuId || Number(e.dataTransfer.getData('text/plain'));
    setDraggedMenuId(null);
    setDropTarget(null);

    if (!sourceId) return;
    const sourceItem = matrix.find((m) => m.id === sourceId);
    if (!sourceItem) return;

    const remaining = matrix.filter((m) => m.id !== sourceId);
    const updatedSource = { ...sourceItem, section: targetSection };
    const nextList = [...remaining, updatedSource];

    await persistMenuOrder(nextList);
  };

  const handleDragEnd = () => {
    setDraggedMenuId(null);
    setDropTarget(null);
  };

  const handleMoveStep = async (menu, direction) => {
    const sectionItems = matrix.filter((m) => m.section === menu.section);
    const currentIndex = sectionItems.findIndex((m) => m.id === menu.id);
    const targetIndex = direction === 'up' ? currentIndex - 1 : currentIndex + 1;
    if (currentIndex === -1 || targetIndex < 0 || targetIndex >= sectionItems.length) return;

    const reorderedSection = [...sectionItems];
    const [moved] = reorderedSection.splice(currentIndex, 1);
    reorderedSection.splice(targetIndex, 0, moved);

    const otherSectionItems = matrix.filter((m) => m.section !== menu.section);
    const nextList =
      menu.section === 'main'
        ? [...reorderedSection, ...otherSectionItems]
        : [...otherSectionItems, ...reorderedSection];

    await persistMenuOrder(nextList);
  };

  const visibleRoles = useMemo(() => {
    if (selectedRoleFilter === 'all') return roles;
    return roles.filter((r) => String(r.id) === String(selectedRoleFilter));
  }, [roles, selectedRoleFilter]);

  const filteredMatrixMenus = useMemo(() => {
    const q = menuSearch.trim().toLowerCase();
    if (!q) return matrix;
    return matrix.filter(
      (m) => m.label.toLowerCase().includes(q) || m.path.toLowerCase().includes(q)
    );
  }, [matrix, menuSearch]);

  const mainMenus = useMemo(() => matrix.filter((m) => m.section === 'main'), [matrix]);
  const systemMenus = useMemo(() => matrix.filter((m) => m.section === 'system'), [matrix]);

  const renderDraggableMenuSection = (title, sectionKey, items, badgeStyle) => (
    <div
      className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs"
      onDragOver={(e) => handleDragOverSectionEnd(e, sectionKey)}
      onDrop={(e) => handleDropOnSectionEnd(e, sectionKey)}
    >
      <div className="px-5 py-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 flex items-center justify-between gap-3">
        <div className="flex items-center gap-2.5">
          <h3 className="font-bold text-slate-900 dark:text-slate-100">{title}</h3>
          <span className={`px-2 py-0.5 rounded-full text-xs font-bold ${badgeStyle}`}>
            {items.length} menu
          </span>
        </div>
        <Button size="sm" variant="outline" onClick={() => openCreateMenuModal(sectionKey)}>
          + Tambah di Bagian Ini
        </Button>
      </div>

      <div className="divide-y divide-slate-100 dark:divide-slate-800">
        {items.length === 0 ? (
          <div
            className={`p-8 text-center text-sm text-slate-400 border-2 border-dashed m-4 rounded-lg transition-colors ${
              dropTarget?.section === sectionKey && dropTarget?.id === null
                ? 'border-blue-500 bg-blue-50/40 dark:bg-blue-900/20 text-blue-600'
                : 'border-slate-200 dark:border-slate-700'
            }`}
          >
            Belum ada menu pada bagian ini. Seret menu ke sini atau klik tambah menu.
          </div>
        ) : (
          items.map((menu, index) => {
            const isDragging = draggedMenuId === menu.id;
            const isDropBefore = dropTarget?.id === menu.id && dropTarget?.position === 'before';
            const isDropAfter = dropTarget?.id === menu.id && dropTarget?.position === 'after';

            return (
              <div
                key={menu.id}
                draggable
                onDragStart={(e) => handleDragStart(e, menu)}
                onDragOver={(e) => handleDragOverRow(e, menu)}
                onDrop={(e) => handleDropOnRow(e, menu)}
                onDragEnd={handleDragEnd}
                className={`px-4 sm:px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-all cursor-grab active:cursor-grabbing ${
                  isDragging
                    ? 'opacity-40 bg-blue-50 dark:bg-blue-950/30'
                    : 'hover:bg-slate-50 dark:hover:bg-slate-800/40'
                } ${isDropBefore ? 'border-t-2 border-t-blue-500 bg-blue-50/30 dark:bg-blue-950/20' : ''} ${
                  isDropAfter ? 'border-b-2 border-b-blue-500 bg-blue-50/30 dark:bg-blue-950/20' : ''
                }`}
              >
                <div className="flex items-center gap-3 min-w-0">
                  <span
                    className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 px-1"
                    title="Seret ke atas / ke bawah untuk mengatur urutan"
                  >
                    <FontAwesomeIcon icon={['fas', 'grip-vertical']} />
                  </span>

                  <span className="w-7 h-7 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold flex items-center justify-center shrink-0">
                    #{index + 1}
                  </span>

                  <span className="w-9 h-9 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center text-base shrink-0">
                    {renderMenuIcon(menu.icon)}
                  </span>

                  <div className="min-w-0">
                    <div className="flex items-center gap-2 flex-wrap">
                      <p className="font-bold text-slate-900 dark:text-slate-100 truncate">{menu.label}</p>
                      {!menu.is_active && (
                        <span className="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
                          Nonaktif
                        </span>
                      )}
                    </div>
                    <p className="text-xs font-mono text-slate-500 truncate">{menu.path}</p>
                  </div>
                </div>

                <div
                  className="flex items-center gap-2 justify-end shrink-0"
                  onMouseDown={(e) => e.stopPropagation()}
                  onClick={(e) => e.stopPropagation()}
                >
                  <button
                    type="button"
                    disabled={index === 0 || savingOrder}
                    onClick={() => handleMoveStep(menu, 'up')}
                    className="w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-blue-600 hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center text-xs transition-colors"
                    title="Geser ke Atas"
                  >
                    <FontAwesomeIcon icon={['fas', 'arrow-up']} />
                  </button>
                  <button
                    type="button"
                    disabled={index === items.length - 1 || savingOrder}
                    onClick={() => handleMoveStep(menu, 'down')}
                    className="w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-blue-600 hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center text-xs transition-colors"
                    title="Geser ke Bawah"
                  >
                    <FontAwesomeIcon icon={['fas', 'arrow-down']} />
                  </button>

                  <label className="relative inline-flex items-center cursor-pointer mx-1" title="Aktif/Nonaktifkan Menu">
                    <input
                      type="checkbox"
                      className="sr-only peer"
                      checked={!!menu.is_active}
                      onChange={() => handleToggleMenuActive(menu)}
                    />
                    <div className="w-10 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600" />
                  </label>

                  <button
                    type="button"
                    onClick={() => openEditMenuModal(menu)}
                    className="w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-blue-600 hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-xs transition-colors"
                    title="Edit Menu"
                  >
                    <FontAwesomeIcon icon={['fas', 'pen']} />
                  </button>
                  <button
                    type="button"
                    onClick={() => handleDeleteMenu(menu)}
                    className="w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 flex items-center justify-center text-xs transition-colors"
                    title="Hapus Menu"
                  >
                    <FontAwesomeIcon icon={['fas', 'trash']} />
                  </button>
                </div>
              </div>
            );
          })
        )}
      </div>
    </div>
  );

  return (
    <AppLayout title="Kelola Role & Menu">
      <div className="w-full pb-16 space-y-6">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100">
              Role, Permission CRUD & Pengaturan Menu
            </h2>
            <p className="text-slate-600 dark:text-slate-400 text-sm">
              Atur matriks hak akses CRUD (Create, Read, Update, Delete) tiap role serta kelola dan urutkan menu aplikasi secara dinamis.
            </p>
          </div>
          <div className="flex items-center gap-2 shrink-0">
            <Button variant="outline" onClick={() => openCreateMenuModal('main')}>
              + Tambah Menu
            </Button>
            <Button onClick={() => setRoleModalOpen(true)}>+ Tambah Role Baru</Button>
          </div>
        </div>

        {/* Navigation Tabs */}
        <div className="flex border-b border-slate-200 dark:border-slate-800 gap-2">
          <button
            type="button"
            onClick={() => setActiveTab('matrix')}
            className={`px-5 py-2.5 font-bold text-sm border-b-2 transition-all cursor-pointer ${
              activeTab === 'matrix'
                ? 'border-blue-600 text-blue-600 dark:text-blue-400'
                : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'
            }`}
          >
            🔐 Matrix Role &amp; Permission CRUD
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('menus')}
            className={`px-5 py-2.5 font-bold text-sm border-b-2 transition-all cursor-pointer ${
              activeTab === 'menus'
                ? 'border-blue-600 text-blue-600 dark:text-blue-400'
                : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'
            }`}
          >
            ↕️ Pengaturan Menu ({matrix.length})
          </button>
        </div>

        {loading ? (
          <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl flex justify-center p-12">
            <div className="w-8 h-8 border-4 border-blue-500 border-t-transparent rounded-full animate-spin" />
          </div>
        ) : activeTab === 'matrix' ? (
          <div className="space-y-4">
            {/* Toolbar: Role Filter, Search, and CRUD Legend */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
              <div className="flex flex-wrap items-center gap-2">
                <span className="text-xs font-bold uppercase text-slate-400 mr-1">Filter Role:</span>
                <button
                  type="button"
                  onClick={() => setSelectedRoleFilter('all')}
                  className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                    selectedRoleFilter === 'all'
                      ? 'bg-blue-600 text-white'
                      : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'
                  }`}
                >
                  Semua Role ({roles.length})
                </button>
                {roles.map((role) => (
                  <button
                    key={role.id}
                    type="button"
                    onClick={() => setSelectedRoleFilter(String(role.id))}
                    className={`px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition-colors cursor-pointer ${
                      String(selectedRoleFilter) === String(role.id)
                        ? 'bg-blue-600 text-white'
                        : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'
                    }`}
                  >
                    {role.name}
                  </button>
                ))}
              </div>

              <div className="flex flex-wrap items-center gap-3">
                <div className="flex flex-wrap items-center gap-2 text-[11px] font-semibold bg-slate-50 dark:bg-slate-800/60 px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700">
                  {CRUD_COLUMNS.map((c) => (
                    <span key={c.key} className="inline-flex items-center gap-1">
                      <span className={`font-black ${c.color}`}>{c.short}</span>
                      <span className="text-slate-500 dark:text-slate-400">= {c.label.split(' ')[0]}</span>
                    </span>
                  ))}
                </div>
                <Input
                  value={menuSearch}
                  onChange={(e) => setMenuSearch(e.target.value)}
                  placeholder="Cari menu atau path..."
                  className="w-56"
                />
              </div>
            </div>

            {/* Matrix Table */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-x-auto shadow-xs">
              <table className="w-full text-sm text-left border-collapse">
                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700">
                  <tr>
                    <th
                      rowSpan={2}
                      className="px-5 py-3 font-semibold text-slate-600 dark:text-slate-300 uppercase min-w-[240px] sticky left-0 z-10 bg-slate-50 dark:bg-slate-800 border-r border-slate-200 dark:border-slate-700"
                    >
                      Menu Aplikasi
                    </th>
                    <th
                      rowSpan={2}
                      className="px-4 py-3 font-semibold text-slate-600 dark:text-slate-300 uppercase text-center border-r border-slate-200 dark:border-slate-700"
                    >
                      Bagian
                    </th>
                    {visibleRoles.map((role) => (
                      <th
                        key={role.id}
                        colSpan={4}
                        className="px-3 py-2.5 font-bold text-slate-700 dark:text-slate-200 uppercase text-center border-r border-b border-slate-200 dark:border-slate-700 last:border-r-0"
                      >
                        <div className="flex items-center justify-center gap-1.5">
                          <span>{role.name}</span>
                          {!isCoreRole(role.name) && (
                            <button
                              type="button"
                              onClick={() => handleDeleteRole(role)}
                              className="text-rose-500 hover:text-rose-700 text-xs px-1 rounded hover:bg-rose-50 dark:hover:bg-rose-900/30"
                              title="Hapus Role Ini"
                            >
                              ×
                            </button>
                          )}
                        </div>
                      </th>
                    ))}
                  </tr>
                  <tr>
                    {visibleRoles.map((role) =>
                      CRUD_COLUMNS.map((col, cIdx) => (
                        <th
                          key={`${role.id}-${col.key}`}
                          title={col.label}
                          className={`px-2 py-2 text-center text-xs font-black ${col.color} ${
                            cIdx === 3 ? 'border-r border-slate-200 dark:border-slate-700 last:border-r-0' : ''
                          }`}
                        >
                          {col.short}
                        </th>
                      ))
                    )}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                  {filteredMatrixMenus.length === 0 ? (
                    <tr>
                      <td
                        colSpan={2 + visibleRoles.length * 4}
                        className="px-6 py-10 text-center text-slate-500 text-sm"
                      >
                        Tidak ada menu yang cocok dengan pencarian.
                      </td>
                    </tr>
                  ) : (
                    filteredMatrixMenus.map((menu) => (
                      <tr key={menu.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                        <td className="px-5 py-3.5 sticky left-0 z-10 bg-white dark:bg-slate-900 border-r border-slate-100 dark:border-slate-800">
                          <div className="flex items-center gap-3">
                            <span className="text-base text-slate-600 dark:text-slate-300 w-6 text-center">
                              {renderMenuIcon(menu.icon)}
                            </span>
                            <div className="min-w-0">
                              <p className="font-bold text-slate-900 dark:text-slate-100 truncate">
                                {menu.label}
                              </p>
                              <p className="text-[11px] font-mono text-slate-500 truncate">{menu.path}</p>
                            </div>
                          </div>
                        </td>
                        <td className="px-4 py-3.5 text-center border-r border-slate-100 dark:border-slate-800">
                          <span
                            className={`px-2 py-0.5 rounded text-[11px] font-bold uppercase ${
                              menu.section === 'main'
                                ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400'
                                : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400'
                            }`}
                          >
                            {menu.section}
                          </span>
                        </td>
                        {visibleRoles.map((role) => {
                          const crud = getRoleCrud(menu, role.id);
                          const allOn = crud.create && crud.read && crud.update && crud.delete;

                          return CRUD_COLUMNS.map((col, cIdx) => {
                            const checked = !!crud[col.key];
                            return (
                              <td
                                key={`${menu.id}-${role.id}-${col.key}`}
                                className={`px-2 py-3 text-center ${
                                  cIdx === 3
                                    ? 'border-r border-slate-100 dark:border-slate-800 last:border-r-0'
                                    : ''
                                }`}
                              >
                                <div className="flex items-center justify-center gap-1">
                                  <input
                                    type="checkbox"
                                    checked={checked}
                                    onChange={() => handleToggleCrud(menu.id, role.id, col.key, checked)}
                                    title={`${role.name} · ${menu.label} · ${col.label}`}
                                    aria-label={`${role.name} ${menu.label} ${col.key}`}
                                    className={`w-4 h-4 rounded cursor-pointer ${col.accent}`}
                                  />
                                  {cIdx === 3 && (
                                    <button
                                      type="button"
                                      onClick={() => handleToggleCrud(menu.id, role.id, 'all', allOn)}
                                      className={`ml-0.5 text-[10px] px-1 py-0.5 rounded font-bold transition-colors ${
                                        allOn
                                          ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                          : 'text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800'
                                      }`}
                                      title={allOn ? `Cabut semua CRUD (${role.name})` : `Berikan penuh CRUD (${role.name})`}
                                    >
                                      All
                                    </button>
                                  )}
                                </div>
                              </td>
                            );
                          });
                        })}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        ) : (
          <div className="space-y-6">
            <div className="bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-900/50 rounded-xl px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-blue-800 dark:text-blue-200">
              <span>
                💡 <strong>Drag &amp; drop</strong> baris menu ke atas atau ke bawah (atau antar bagian <strong>Menu Utama</strong> &amp; <strong>Sistem</strong>) untuk mengatur posisi Sidebar secara dinamis. Perubahan langsung disimpan ke database.
              </span>
              {savingOrder && (
                <span className="font-bold text-blue-600 dark:text-blue-300 shrink-0">
                  Menyimpan urutan...
                </span>
              )}
            </div>

            {renderDraggableMenuSection(
              '📂 Menu Utama (Main)',
              'main',
              mainMenus,
              'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'
            )}

            {renderDraggableMenuSection(
              '⚙️ Sistem & Administrasi (System)',
              'system',
              systemMenus,
              'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300'
            )}
          </div>
        )}

        {/* Modal Tambah Role */}
        {roleModalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl w-full max-w-md p-6 shadow-xl">
              <h3 className="text-xl font-bold mb-4 text-slate-900 dark:text-slate-100">Tambah Role Baru</h3>
              <form onSubmit={handleAddRole} className="space-y-4">
                <FormField label="Nama Role (Misal: staf_akademik, staf_keuangan)">
                  <Input
                    value={newRoleName}
                    onChange={(e) => setNewRoleName(e.target.value)}
                    placeholder="nama_role"
                    required
                  />
                </FormField>
                <p className="text-xs text-slate-500">
                  Role baru akan langsung ditambahkan ke matriks CRUD dan dapat diatur hak akses Create, Read, Update, Delete per menu.
                </p>
                <div className="flex justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-800">
                  <Button type="button" variant="ghost" onClick={() => setRoleModalOpen(false)}>Batal</Button>
                  <Button type="submit">Buat Role</Button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Modal Tambah / Edit Menu */}
        {menuModalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl w-full max-w-lg p-6 shadow-xl">
              <h3 className="text-xl font-bold mb-4 text-slate-900 dark:text-slate-100">
                {editingMenuId ? 'Edit Menu Aplikasi' : 'Tambah Menu Aplikasi Baru'}
              </h3>
              <form onSubmit={handleSaveMenu} className="space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <FormField label="Label Menu" required>
                    <Input
                      value={menuForm.label}
                      onChange={(e) => setMenuForm({ ...menuForm, label: e.target.value })}
                      placeholder="Contoh: Jadwal Tryout"
                      required
                    />
                  </FormField>
                  <FormField label="Bagian Sidebar" required>
                    <select
                      value={menuForm.section}
                      onChange={(e) => setMenuForm({ ...menuForm, section: e.target.value })}
                      className="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    >
                      <option value="main">Menu Utama (main)</option>
                      <option value="system">Sistem (system)</option>
                    </select>
                  </FormField>
                </div>

                <FormField label="Path Route" required>
                  <Input
                    value={menuForm.path}
                    onChange={(e) => setMenuForm({ ...menuForm, path: e.target.value })}
                    placeholder="Contoh: /admin/custom-menu"
                    required
                  />
                </FormField>

                <FormField label="Ikon Menu (FontAwesome / Emoji)">
                  <div className="space-y-2">
                    <div className="flex items-center gap-2">
                      <span className="w-10 h-10 rounded-lg border border-slate-200 dark:border-slate-700 flex items-center justify-center text-blue-600 dark:text-blue-400 bg-slate-50 dark:bg-slate-800 shrink-0">
                        {renderMenuIcon(menuForm.icon)}
                      </span>
                      <Input
                        value={menuForm.icon}
                        onChange={(e) => setMenuForm({ ...menuForm, icon: e.target.value })}
                        placeholder="fa-house"
                      />
                    </div>
                    <div className="flex flex-wrap gap-1.5 pt-1">
                      {ICON_PRESETS.map((preset) => (
                        <button
                          key={preset}
                          type="button"
                          onClick={() => setMenuForm({ ...menuForm, icon: preset })}
                          className={`w-8 h-8 rounded-md border text-xs flex items-center justify-center transition-colors ${
                            menuForm.icon === preset
                              ? 'border-blue-600 bg-blue-50 text-blue-600 dark:bg-blue-900/40 dark:text-blue-300'
                              : 'border-slate-200 dark:border-slate-700 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800'
                          }`}
                          title={preset}
                        >
                          <FontAwesomeIcon icon={['fas', preset.replace('fa-', '')]} />
                        </button>
                      ))}
                    </div>
                  </div>
                </FormField>

                <div className="flex flex-col gap-2 pt-1">
                  <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={!!menuForm.is_active}
                      onChange={(e) => setMenuForm({ ...menuForm, is_active: e.target.checked })}
                      className="w-4 h-4 rounded accent-blue-600"
                    />
                    <span>Menu Aktif (ditampilkan pada Sidebar)</span>
                  </label>
                  {!editingMenuId && (
                    <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={!!menuForm.assign_admin}
                        onChange={(e) => setMenuForm({ ...menuForm, assign_admin: e.target.checked })}
                        className="w-4 h-4 rounded accent-blue-600"
                      />
                      <span>Otomatis beri akses CRUD penuh untuk role Admin</span>
                    </label>
                  )}
                </div>

                <div className="flex justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-800">
                  <Button type="button" variant="ghost" onClick={() => setMenuModalOpen(false)}>Batal</Button>
                  <Button type="submit">{editingMenuId ? 'Simpan Perubahan' : 'Simpan Menu'}</Button>
                </div>
              </form>
            </div>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
