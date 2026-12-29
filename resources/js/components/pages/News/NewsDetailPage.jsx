import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import axios from 'axios';
import { LandingNav } from '../Landing/LandingPage';
import Logo from '../../atoms/Logo';
import Badge from '../../atoms/Badge';
import Button from '../../atoms/Button';
import { normalizeRichTextHtml } from '../../../utils/richTextHelper';
import { formatNewsDate, getSafeImageUrl } from './newsUtils';

export default function NewsDetailPage() {
  const { slug } = useParams();
  const [article, setArticle] = useState(null);
  const [related, setRelated] = useState([]);
  const [loading, setLoading] = useState(true);
  const [notFound, setNotFound] = useState(false);
  const [coverBroken, setCoverBroken] = useState(false);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setNotFound(false);
    setCoverBroken(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });

    axios
      .get(`/api/news/${encodeURIComponent(slug || '')}`)
      .then((res) => {
        if (!active) return;
        const news = res.data?.news || null;
        setArticle(news);
        setRelated(Array.isArray(res.data?.related) ? res.data.related : []);
        if (news?.title) {
          document.title = `${news.title} — Berita SkorPluss`;
        }
      })
      .catch((err) => {
        if (!active) return;
        if (err?.response?.status === 404) {
          setNotFound(true);
        }
        setArticle(null);
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [slug]);

  const safeCover = getSafeImageUrl(article?.cover_image);

  return (
    <div className="min-h-screen bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 flex flex-col">
      <LandingNav />

      <main className="flex-1 pt-32 pb-20 px-6">
        <div className="max-w-4xl mx-auto">
          {loading ? (
            <div className="animate-pulse space-y-6">
              <div className="h-4 w-48 bg-slate-200 dark:bg-slate-800 rounded" />
              <div className="h-10 w-5/6 bg-slate-200 dark:bg-slate-800 rounded" />
              <div className="h-4 w-64 bg-slate-200 dark:bg-slate-800 rounded" />
              <div className="aspect-video w-full bg-slate-200 dark:bg-slate-800 rounded-2xl" />
              <div className="space-y-3">
                <div className="h-4 w-full bg-slate-200 dark:bg-slate-800 rounded" />
                <div className="h-4 w-full bg-slate-200 dark:bg-slate-800 rounded" />
                <div className="h-4 w-3/4 bg-slate-200 dark:bg-slate-800 rounded" />
              </div>
            </div>
          ) : notFound || !article ? (
            <div className="text-center py-20 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-8">
              <div className="text-5xl mb-3">🔍</div>
              <h1 className="text-2xl font-black text-slate-900 dark:text-slate-100 mb-2">
                Berita Tidak Ditemukan
              </h1>
              <p className="text-sm text-slate-500 dark:text-slate-400 max-w-md mx-auto mb-6">
                Artikel yang Anda cari mungkin telah dipindahkan, belum dipublikasikan, atau tidak tersedia.
              </p>
              <Link to="/berita">
                <Button size="sm">← Kembali ke Semua Berita</Button>
              </Link>
            </div>
          ) : (
            <article>
              {/* Breadcrumb */}
              <nav className="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400 mb-6">
                <Link to="/" className="hover:text-blue-600 dark:hover:text-blue-400">Beranda</Link>
                <span>/</span>
                <Link to="/berita" className="hover:text-blue-600 dark:hover:text-blue-400">Berita</Link>
                <span>/</span>
                <span className="text-slate-700 dark:text-slate-300 font-medium truncate max-w-xs">
                  {article.title}
                </span>
              </nav>

              <Badge color="blue" className="mb-4">Berita SkorPluss</Badge>

              <h1 className="text-3xl sm:text-4xl font-black text-slate-900 dark:text-slate-100 leading-tight tracking-tight mb-4">
                {article.title}
              </h1>

              {/* Meta */}
              <div className="flex flex-wrap items-center gap-3 text-sm text-slate-500 dark:text-slate-400 pb-6 border-b border-slate-200 dark:border-slate-800 mb-8">
                <span className="font-semibold text-slate-700 dark:text-slate-300">
                  {formatNewsDate(article.published_at, true)}
                </span>
                {article.author?.name && (
                  <>
                    <span>•</span>
                    <span>Oleh <strong className="text-slate-700 dark:text-slate-300">{article.author.name}</strong></span>
                  </>
                )}
              </div>

              {/* Cover Image */}
              {safeCover && !coverBroken && (
                <div className="mb-8 rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-800 bg-slate-100 dark:bg-slate-900 shadow-sm">
                  <img
                    src={safeCover}
                    alt={article.title}
                    onError={() => setCoverBroken(true)}
                    className="w-full max-h-[500px] object-cover"
                  />
                </div>
              )}

              {/* Excerpt Callout */}
              {article.excerpt && (
                <p className="text-base sm:text-lg font-medium text-slate-700 dark:text-slate-300 leading-relaxed mb-8 pl-4 border-l-4 border-blue-500">
                  {article.excerpt}
                </p>
              )}

              {/* Rich Text Content */}
              <div
                className="prose rich-text dark:prose-invert max-w-none text-slate-800 dark:text-slate-200 text-base leading-relaxed bg-white dark:bg-slate-900/50 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-6 sm:p-8"
                dangerouslySetInnerHTML={{ __html: normalizeRichTextHtml(article.content || '') }}
              />

              {/* Back Action */}
              <div className="mt-10 pt-6 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between gap-4">
                <Link to="/berita">
                  <Button variant="ghost" size="sm">← Kembali ke Semua Berita</Button>
                </Link>
                <Link to="/">
                  <Button variant="ghost" size="sm">Ke Beranda</Button>
                </Link>
              </div>
            </article>
          )}
        </div>

        {/* Related News */}
        {!loading && related.length > 0 && (
          <section className="max-w-6xl mx-auto mt-16 pt-12 border-t border-slate-200 dark:border-slate-800">
            <div className="flex items-center justify-between gap-4 mb-8">
              <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100">
                Berita Lainnya
              </h2>
              <Link
                to="/berita"
                className="text-sm font-bold text-blue-600 dark:text-blue-400 hover:underline"
              >
                Lihat Semua →
              </Link>
            </div>

            <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
              {related.map((item) => {
                const relCover = getSafeImageUrl(item.cover_image);
                return (
                  <Link
                    key={item.id}
                    to={`/berita/${item.slug}`}
                    className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden flex flex-col shadow-sm hover:shadow-lg hover:border-blue-300 dark:hover:border-blue-700 transition-all group no-underline text-inherit"
                  >
                    <div className="aspect-video bg-slate-100 dark:bg-slate-800 overflow-hidden">
                      {relCover ? (
                        <img
                          src={relCover}
                          alt={item.title}
                          loading="lazy"
                          className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                        />
                      ) : (
                        <div className="w-full h-full bg-gradient-to-br from-blue-600/15 via-indigo-500/10 to-violet-600/20 flex items-center justify-center">
                          <span className="text-3xl">📰</span>
                        </div>
                      )}
                    </div>
                    <div className="p-5 flex-1 flex flex-col">
                      <span className="text-xs font-semibold text-blue-600 dark:text-blue-400 mb-1.5">
                        {formatNewsDate(item.published_at)}
                      </span>
                      <h3 className="font-bold text-base text-slate-900 dark:text-slate-100 line-clamp-2 group-hover:text-blue-600 dark:group-hover:text-blue-400 transition-colors">
                        {item.title}
                      </h3>
                      {item.excerpt && (
                        <p className="text-xs text-slate-500 dark:text-slate-400 line-clamp-2 mt-2">
                          {item.excerpt}
                        </p>
                      )}
                    </div>
                  </Link>
                );
              })}
            </div>
          </section>
        )}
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
