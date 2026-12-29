import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import axios from 'axios';
import { LandingNav } from '../Landing/LandingPage';
import Logo from '../../atoms/Logo';
import Badge from '../../atoms/Badge';
import Button from '../../atoms/Button';
import { formatNewsDate, getSafeImageUrl } from './newsUtils';

export default function NewsPage() {
  const [articles, setArticles] = useState([]);
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
  const [searchInput, setSearchInput] = useState('');
  const [searchQuery, setSearchQuery] = useState('');
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [brokenImages, setBrokenImages] = useState({});

  useEffect(() => {
    document.title = 'Berita & Informasi Terbaru — SkorPluss';
  }, []);

  useEffect(() => {
    let active = true;
    setLoading(true);

    axios
      .get('/api/news', {
        params: {
          page,
          per_page: 9,
          search: searchQuery || undefined,
        },
      })
      .then((res) => {
        if (!active) return;
        const payload = res.data || {};
        setArticles(Array.isArray(payload.data) ? payload.data : []);
        setMeta({
          current_page: payload.current_page || 1,
          last_page: payload.last_page || 1,
          total: payload.total || 0,
        });
      })
      .catch((err) => {
        if (!active) return;
        console.error('Failed to load news list:', err);
        setArticles([]);
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [page, searchQuery]);

  const handleSearchSubmit = (e) => {
    e.preventDefault();
    setPage(1);
    setSearchQuery(searchInput.trim());
  };

  const handleResetSearch = () => {
    setSearchInput('');
    setSearchQuery('');
    setPage(1);
  };

  return (
    <div className="min-h-screen bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 flex flex-col">
      <LandingNav />

      <main className="flex-1 pt-32 pb-20 px-6">
        <div className="max-w-7xl mx-auto">
          {/* Header */}
          <div className="text-center mb-12">
            <Badge color="blue" className="mb-4">Berita &amp; Informasi</Badge>
            <h1 className="text-3xl sm:text-5xl font-black text-slate-900 dark:text-slate-100 tracking-tight mb-4">
              Semua Berita SkorPluss
            </h1>
            <p className="text-slate-600 dark:text-slate-400 max-w-2xl mx-auto text-sm sm:text-base leading-relaxed">
              Ikuti informasi terbaru seputar UTBK-SNBT, tips belajar efektif, pengumuman program, dan prestasi siswa SkorPluss.
            </p>
          </div>

          {/* Search Bar */}
          <form onSubmit={handleSearchSubmit} className="max-w-xl mx-auto mb-12 flex gap-2.5">
            <input
              type="search"
              value={searchInput}
              onChange={(e) => setSearchInput(e.target.value)}
              placeholder="Cari judul atau topik berita..."
              className="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
            <Button type="submit" size="sm" className="px-5">
              Cari
            </Button>
          </form>

          {/* Info Count */}
          {!loading && searchQuery && (
            <div className="flex items-center justify-between mb-6 text-sm text-slate-600 dark:text-slate-400">
              <span>
                Menampilkan <strong>{meta.total}</strong> hasil untuk &ldquo;{searchQuery}&rdquo;
              </span>
              <button
                type="button"
                onClick={handleResetSearch}
                className="text-blue-600 dark:text-blue-400 font-semibold hover:underline cursor-pointer"
              >
                Reset pencarian
              </button>
            </div>
          )}

          {/* Content */}
          {loading ? (
            <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
              {[1, 2, 3, 4, 5, 6].map((idx) => (
                <div
                  key={idx}
                  className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden animate-pulse"
                >
                  <div className="aspect-video bg-slate-200 dark:bg-slate-800" />
                  <div className="p-6 space-y-3">
                    <div className="h-3 w-28 bg-slate-200 dark:bg-slate-800 rounded" />
                    <div className="h-5 w-full bg-slate-200 dark:bg-slate-800 rounded" />
                    <div className="h-4 w-5/6 bg-slate-200 dark:bg-slate-800 rounded" />
                  </div>
                </div>
              ))}
            </div>
          ) : articles.length > 0 ? (
            <>
              <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-7">
                {articles.map((article) => {
                  const safeCover = getSafeImageUrl(article.cover_image);
                  const hasCover = Boolean(safeCover) && !brokenImages[article.id];

                  return (
                    <Link
                      key={article.id}
                      to={`/berita/${article.slug}`}
                      className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden flex flex-col shadow-sm hover:shadow-xl hover:border-blue-300 dark:hover:border-blue-700 transition-all duration-300 hover:-translate-y-1 group no-underline text-inherit"
                    >
                      <div className="aspect-video bg-slate-100 dark:bg-slate-800 overflow-hidden shrink-0">
                        {hasCover ? (
                          <img
                            src={safeCover}
                            alt={article.title}
                            loading="lazy"
                            onError={() => setBrokenImages((prev) => ({ ...prev, [article.id]: true }))}
                            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                          />
                        ) : (
                          <div className="w-full h-full bg-gradient-to-br from-blue-600/15 via-indigo-500/10 to-violet-600/20 flex flex-col items-center justify-center p-4 text-center">
                            <span className="text-4xl mb-1.5">📰</span>
                            <span className="text-xs font-bold text-slate-600 dark:text-slate-300">
                              Berita SkorPluss
                            </span>
                          </div>
                        )}
                      </div>

                      <div className="p-6 flex-1 flex flex-col">
                        <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400 mb-2.5">
                          <span className="font-semibold text-blue-600 dark:text-blue-400">
                            {formatNewsDate(article.published_at)}
                          </span>
                          {article.author?.name && (
                            <>
                              <span>•</span>
                              <span className="truncate">{article.author.name}</span>
                            </>
                          )}
                        </div>

                        <h2 className="font-bold text-lg text-slate-900 dark:text-slate-100 line-clamp-2 mb-2 group-hover:text-blue-600 dark:group-hover:text-blue-400 transition-colors">
                          {article.title}
                        </h2>

                        {article.excerpt && (
                          <p className="text-sm text-slate-600 dark:text-slate-400 line-clamp-3 leading-relaxed mb-4 flex-1">
                            {article.excerpt}
                          </p>
                        )}

                        <div className="pt-3 mt-auto border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs font-bold text-blue-600 dark:text-blue-400">
                          <span>Baca Selengkapnya</span>
                          <span className="group-hover:translate-x-1 transition-transform">→</span>
                        </div>
                      </div>
                    </Link>
                  );
                })}
              </div>

              {/* Pagination */}
              {meta.last_page > 1 && (
                <div className="mt-12 flex items-center justify-center gap-2">
                  <Button
                    variant="ghost"
                    size="sm"
                    disabled={meta.current_page <= 1}
                    onClick={() => {
                      setPage((prev) => Math.max(1, prev - 1));
                      window.scrollTo({ top: 0, behavior: 'smooth' });
                    }}
                  >
                    ← Sebelumnya
                  </Button>
                  <span className="px-4 py-2 text-sm font-semibold text-slate-600 dark:text-slate-400">
                    Halaman {meta.current_page} dari {meta.last_page}
                  </span>
                  <Button
                    variant="ghost"
                    size="sm"
                    disabled={meta.current_page >= meta.last_page}
                    onClick={() => {
                      setPage((prev) => Math.min(meta.last_page, prev + 1));
                      window.scrollTo({ top: 0, behavior: 'smooth' });
                    }}
                  >
                    Berikutnya →
                  </Button>
                </div>
              )}
            </>
          ) : (
            <div className="text-center py-20 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-8">
              <div className="text-5xl mb-3">📰</div>
              <h3 className="text-lg font-bold text-slate-900 dark:text-slate-100 mb-2">
                {searchQuery ? 'Berita tidak ditemukan' : 'Belum ada berita terpublikasi'}
              </h3>
              <p className="text-sm text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                {searchQuery
                  ? `Tidak ada berita yang cocok dengan kata kunci "${searchQuery}".`
                  : 'Pantau halaman ini secara berkala untuk informasi dan pengumuman terbaru dari SkorPluss.'}
              </p>
              {searchQuery && (
                <Button size="sm" onClick={handleResetSearch} className="mt-5">
                  Tampilkan Semua Berita
                </Button>
              )}
            </div>
          )}
        </div>
      </main>

      {/* Footer */}
      <footer className="border-t border-slate-200 dark:border-slate-800 py-8 px-6">
        <div className="max-w-7xl mx-auto flex flex-col md:flex-row items-center justify-between gap-4">
          <Logo />
          <p className="text-xs text-slate-500">
            © {new Date().getFullYear()} SkorPluss Learning Center. Seluruh hak cipta dilindungi undang-undang.
          </p>
          <div className="flex gap-4 text-xs text-slate-500">
            <Link to="/#program" className="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">Program Belajar</Link>
            <Link to="/kursus" className="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">Kursus</Link>
            <Link to="/berita" className="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">Berita</Link>
          </div>
        </div>
      </footer>
    </div>
  );
}
