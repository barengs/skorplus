import React, { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faNewspaper,
  faPlus,
  faEdit,
  faTrash,
  faArrowUpRightFromSquare,
} from '@fortawesome/free-solid-svg-icons';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Badge from '../../../atoms/Badge';
import Input from '../../../atoms/Input';
import DataTable from '../../../organisms/DataTable/DataTable';
import api from '../../../../services/api';
import { formatNewsDate, getSafeImageUrl } from '../../News/newsUtils';

export default function AdminNewsPage() {
  const navigate = useNavigate();
  const [articles, setArticles] = useState([]);
  const [loading, setLoading] = useState(true);
  const [searchTerm, setSearchTerm] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');

  const loadArticles = async () => {
    setLoading(true);
    try {
      const res = await api.get('/admin/news');
      setArticles(Array.isArray(res.data) ? res.data : []);
    } catch {
      toast.error('Gagal memuat daftar berita');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadArticles();
  }, []);

  const handleDelete = async (article) => {
    if (!window.confirm(`Hapus berita "${article.title}"?`)) return;
    try {
      await api.delete(`/admin/news/${article.id}`);
      setArticles((prev) => prev.filter((item) => item.id !== article.id));
      toast.success('Berita berhasil dihapus');
    } catch {
      toast.error('Gagal menghapus berita');
    }
  };

  const filteredArticles = useMemo(() => {
    const q = searchTerm.trim().toLowerCase();
    return articles.filter((item) => {
      const matchStatus = statusFilter === 'all' || item.status === statusFilter;
      const matchSearch =
        !q ||
        (item.title || '').toLowerCase().includes(q) ||
        (item.slug || '').toLowerCase().includes(q) ||
        (item.excerpt || '').toLowerCase().includes(q);
      return matchStatus && matchSearch;
    });
  }, [articles, searchTerm, statusFilter]);

  const columns = useMemo(
    () => [
      {
        accessorKey: 'title',
        header: 'Berita',
        cell: ({ row }) => {
          const item = row.original;
          const safeCover = getSafeImageUrl(item.cover_image);
          return (
            <div className="flex items-center gap-3 min-w-[260px]">
              <div className="w-16 h-11 rounded-lg bg-slate-100 dark:bg-slate-800 overflow-hidden border border-slate-200 dark:border-slate-700 shrink-0 flex items-center justify-center">
                {safeCover ? (
                  <img src={safeCover} alt={item.title} className="w-full h-full object-cover" />
                ) : (
                  <FontAwesomeIcon icon={faNewspaper} className="text-slate-400" />
                )}
              </div>
              <div className="min-w-0">
                <div className="font-bold text-slate-900 dark:text-slate-100 line-clamp-1">
                  {item.title}
                </div>
                <div className="text-[11px] font-mono text-slate-500 truncate max-w-xs">
                  /berita/{item.slug}
                </div>
              </div>
            </div>
          );
        },
      },
      {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row }) => {
          const item = row.original;
          const isScheduled =
            item.status === 'published' &&
            item.published_at &&
            new Date(item.published_at).getTime() > Date.now();

          if (isScheduled) {
            return <Badge color="blue">Terjadwal</Badge>;
          }

          return item.status === 'published' ? (
            <Badge color="emerald">Published</Badge>
          ) : (
            <Badge color="slate">Draft</Badge>
          );
        },
      },
      {
        accessorKey: 'published_at',
        header: 'Tanggal Terbit',
        cell: (info) => (
          <span className="text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
            {info.getValue() ? formatNewsDate(info.getValue(), true) : '-'}
          </span>
        ),
      },
      {
        accessorKey: 'author',
        header: 'Penulis',
        cell: ({ row }) => (
          <span className="text-xs text-slate-500 dark:text-slate-400">
            {row.original.author?.name || '-'}
          </span>
        ),
      },
      {
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => {
          const item = row.original;
          const isLive =
            item.status === 'published' &&
            item.published_at &&
            new Date(item.published_at).getTime() <= Date.now();

          return (
            <div className="flex gap-1 justify-end">
              {isLive && (
                <a
                  href={`/berita/${item.slug}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center px-2.5 py-1.5 rounded-md text-xs font-semibold text-blue-600 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-950/50 transition-colors"
                  title="Lihat di halaman publik"
                >
                  <FontAwesomeIcon icon={faArrowUpRightFromSquare} />
                </a>
              )}
              <Button
                variant="ghost"
                size="sm"
                onClick={() => navigate(`/admin/news/${item.id}/edit`)}
              >
                <FontAwesomeIcon icon={faEdit} className="mr-1" /> Edit
              </Button>
              <Button variant="danger" size="sm" onClick={() => handleDelete(item)}>
                <FontAwesomeIcon icon={faTrash} />
              </Button>
            </div>
          );
        },
      },
    ],
    [navigate]
  );

  return (
    <AppLayout title="Kelola Berita">
      <div className="w-full pb-16 space-y-6">
        <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100 flex items-center gap-2.5">
              <FontAwesomeIcon icon={faNewspaper} className="text-blue-600" />
              <span>CMS Berita &amp; Artikel</span>
            </h2>
            <p className="text-slate-500 text-sm mt-0.5">
              Kelola artikel berita yang ditampilkan pada bagian Berita Terkini di landing page dan halaman Semua Berita.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            <a href="/berita" target="_blank" rel="noopener noreferrer">
              <Button variant="outline" size="sm">
                Lihat Halaman Berita <FontAwesomeIcon icon={faArrowUpRightFromSquare} className="ml-1.5 text-xs" />
              </Button>
            </a>
            <Link to="/admin/news/create">
              <Button>
                <FontAwesomeIcon icon={faPlus} className="mr-2" /> Tambah Berita
              </Button>
            </Link>
          </div>
        </div>

        <div className="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
          <div className="flex-1 max-w-md">
            <Input
              placeholder="Cari judul, slug, atau ringkasan berita..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
            />
          </div>

          <div className="flex items-center gap-2">
            {[
              { value: 'all', label: 'Semua' },
              { value: 'published', label: 'Published' },
              { value: 'draft', label: 'Draft' },
            ].map((opt) => (
              <button
                key={opt.value}
                type="button"
                onClick={() => setStatusFilter(opt.value)}
                className={`px-3.5 py-2 rounded-lg text-xs font-semibold transition-all cursor-pointer ${
                  statusFilter === opt.value
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
                }`}
              >
                {opt.label}
              </button>
            ))}
          </div>
        </div>

        <DataTable columns={columns} data={filteredArticles} loading={loading} />
      </div>
    </AppLayout>
  );
}
