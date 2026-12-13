import React, { useEffect, useRef, useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { Link, useNavigate } from 'react-router-dom';
import { toast } from 'react-toastify';
import api from '../../../services/api';
import { fetchDashboard } from '../../../features/dashboard/dashboardSlice';
import AppLayout from '../../templates/AppLayout';
import StatCard from '../../molecules/StatCard';
import Badge from '../../atoms/Badge';
import Button from '../../atoms/Button';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';

function TopCampusesTicker({ campuses }) {
  const trackRef = useRef(null);
  const pausedRef = useRef(false);

  useEffect(() => {
    const el = trackRef.current;
    if (!el || !campuses || campuses.length <= 1) return;

    let frameId;
    let lastTime = performance.now();
    const speedPxPerSec = 36;

    const tick = (now) => {
      const dt = Math.min((now - lastTime) / 1000, 0.1);
      lastTime = now;

      if (!pausedRef.current) {
        el.scrollLeft += speedPxPerSec * dt;
        const halfWidth = el.scrollWidth / 2;
        if (halfWidth > 0 && el.scrollLeft >= halfWidth) {
          el.scrollLeft -= halfWidth;
        }
      }
      frameId = requestAnimationFrame(tick);
    };

    frameId = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(frameId);
  }, [campuses]);

  if (!campuses || campuses.length === 0) return null;

  const items = campuses.length > 1 ? [...campuses, ...campuses] : campuses;

  const scrollByAmount = (delta) => {
    const el = trackRef.current;
    if (!el) return;
    el.scrollBy({ left: delta, behavior: 'smooth' });
  };

  return (
    <div
      className="space-y-3"
      onMouseEnter={() => { pausedRef.current = true; }}
      onMouseLeave={() => { pausedRef.current = false; }}
      onTouchStart={() => { pausedRef.current = true; }}
      onTouchEnd={() => { pausedRef.current = false; }}
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2">
          <h3 className="font-bold text-slate-800 dark:text-slate-200 text-base sm:text-lg flex items-center gap-2">
            <FontAwesomeIcon icon={['fas', 'building-columns']} className="text-blue-500" />
            <span>Info Kampus Terbaik</span>
          </h3>
          <span className="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-300 border border-blue-200 dark:border-blue-800/60">
            Referensi PTN &amp; Target UTBK
          </span>
        </div>

        <div className="flex items-center gap-1.5">
          <button
            type="button"
            onClick={() => scrollByAmount(-320)}
            aria-label="Geser info kampus ke kiri"
            className="w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:border-blue-400 hover:text-blue-600 flex items-center justify-center transition-colors cursor-pointer"
          >
            <FontAwesomeIcon icon={['fas', 'chevron-left']} className="text-xs" />
          </button>
          <button
            type="button"
            onClick={() => scrollByAmount(320)}
            aria-label="Geser info kampus ke kanan"
            className="w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:border-blue-400 hover:text-blue-600 flex items-center justify-center transition-colors cursor-pointer"
          >
            <FontAwesomeIcon icon={['fas', 'chevron-right']} className="text-xs" />
          </button>
        </div>
      </div>

      <div
        ref={trackRef}
        className="flex gap-4 overflow-x-auto pb-1 scrollbar-none"
        style={{ scrollbarWidth: 'none', msOverflowStyle: 'none' }}
      >
        {items.map((campus, idx) => (
          <div
            key={`${campus.id ?? campus.name}-${idx}`}
            className="w-[290px] sm:w-[320px] shrink-0 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs hover:border-blue-400 dark:hover:border-blue-500 transition-colors flex flex-col justify-between gap-2.5"
          >
            <div className="space-y-2">
              <div className="flex flex-wrap items-center justify-between gap-1.5">
                <div className="flex flex-wrap items-center gap-1.5">
                  <span className="text-[11px] font-black px-2 py-0.5 rounded-md bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-300">
                    #{campus.national_rank || idx + 1} Nasional
                  </span>
                  {campus.world_rank && (
                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-violet-100 text-violet-700 dark:bg-violet-950/60 dark:text-violet-300">
                      {campus.world_rank}
                    </span>
                  )}
                </div>
                <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                  {campus.accreditation || 'Unggul'}
                </span>
              </div>

              <div>
                <h4 className="font-bold text-sm sm:text-base text-slate-900 dark:text-slate-100 leading-snug line-clamp-1">
                  {campus.name}
                  {campus.abbreviation ? ` (${campus.abbreviation})` : ''}
                </h4>
                {campus.location && (
                  <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                    📍 {campus.location}
                  </p>
                )}
              </div>

              {campus.highlight && (
                <p className="text-xs text-slate-600 dark:text-slate-300 leading-relaxed line-clamp-2">
                  {campus.highlight}
                </p>
              )}
            </div>

            <div className="pt-2.5 border-t border-slate-100 dark:border-slate-800 space-y-1.5">
              {campus.favorite_majors && (
                <p className="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-1">
                  <span className="font-semibold text-slate-700 dark:text-slate-300">Prodi Favorit:</span> {campus.favorite_majors}
                </p>
              )}
              <div className="flex items-center justify-between gap-2 text-xs">
                <span className="font-bold text-amber-600 dark:text-amber-400">
                  {campus.min_utbk_score ? `🎯 Target UTBK ≥ ${campus.min_utbk_score}` : '🎯 Jalur SNBP & SNBT'}
                </span>
                {campus.website_url && (
                  <a
                    href={campus.website_url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-[11px] font-semibold text-blue-600 dark:text-blue-400 hover:underline shrink-0"
                  >
                    Portal Resmi →
                  </a>
                )}
              </div>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

export default function DashboardPage() {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { data, loading } = useSelector((s) => s.dashboard);
  const user = useSelector((s) => s.auth.user);

  const [activeCbtSession, setActiveCbtSession] = useState(null);

  useEffect(() => {
    dispatch(fetchDashboard());
    // Cek jika siswa memiliki sesi ujian CBT yang sedang berjalan
    api.get('/cbt/active-session')
      .then((res) => {
        if (res.data?.active_session) {
          setActiveCbtSession(res.data.active_session);
        }
      })
      .catch(() => {});
  }, [dispatch]);

  const stats = data?.stats;
  const elearningStats = data?.elearning_stats;
  const adminStats = data?.admin_stats;
  const visitorStats = data?.visitor_stats;
  const courseStats = data?.course_stats;
  const cbtStats = data?.cbt_stats;
  const tutorStats = data?.tutor_stats;
  const recentSessions = data?.recent_sessions || [];
  const recentCourses = data?.recent_courses || [];
  const topCampuses = data?.top_campuses || [];


  const availablePrograms = data?.available_programs || [];

  if (data?.dashboard_type === 'admin_sekolah') {
    const schoolStats = data?.stats;
    const schoolInfo = data?.school;
    const recentStudents = data?.recent_students || [];
    const recentSchoolSessions = data?.recent_sessions || [];
    const mlGrowth = data?.ml_growth;

    return (
      <AppLayout title="Dashboard Sekolah">
        <div className="w-full flex flex-col gap-6 sm:gap-8 pb-10">
          {/* Header Banner */}
          <div className="relative rounded-2xl overflow-hidden border border-blue-500/20 shadow-xs min-h-40 sm:min-h-48 flex items-center">
            {/* Cover Photo */}
            <div className="absolute inset-0 bg-gradient-to-r from-blue-600/20 to-indigo-600/20">
              {schoolInfo?.photo ? (
                <img src={schoolInfo.photo} alt="Foto Sekolah" className="w-full h-full object-cover" />
              ) : (
                <div className="w-full h-full" />
              )}
              <div className="absolute inset-0 bg-gradient-to-r from-white/95 via-white/80 to-white/40 dark:from-slate-900/95 dark:via-slate-900/80 dark:to-slate-900/40" />
            </div>
            {/* Content */}
            <div className="relative z-10 w-full p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div className="flex items-start sm:items-center gap-4">
                {/* Logo Badge */}
                <div className="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 shadow-lg flex items-center justify-center overflow-hidden shrink-0">
                  {schoolInfo?.logo ? (
                    <img src={schoolInfo.logo} alt="Logo Sekolah" className="w-full h-full object-contain" />
                  ) : (
                    <FontAwesomeIcon icon={['fas', 'school']} className="text-2xl text-blue-600" />
                  )}
                </div>
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2 mb-1">
                    <Badge color="blue">Admin Mitra Sekolah</Badge>
                    {schoolInfo?.npsn && <span className="text-xs text-slate-500 font-mono">NPSN: {schoolInfo.npsn}</span>}
                  </div>
                  <h2 className="text-xl sm:text-2xl font-black text-slate-900 dark:text-slate-100 mb-1">
                    {schoolInfo?.name || 'Sekolah'}
                  </h2>
                  <p className="text-slate-600 dark:text-slate-400 text-xs sm:text-sm">
                    Selamat datang kembali, <strong>{user?.name}</strong>. Pantau aktivitas dan kemajuan belajar seluruh siswa Anda.
                  </p>
                </div>
              </div>
              <div className="flex flex-wrap gap-2 shrink-0">
                <Link to="/school-admin/students">
                  <Button variant="outline" size="sm">
                    <FontAwesomeIcon icon={['fas', 'file-pdf']} className="mr-1.5 text-rose-500" /> Cetak Laporan
                  </Button>
                </Link>
                <Link to="/school-admin/students">
                  <Button size="sm">
                    <FontAwesomeIcon icon={['fas', 'user-plus']} className="mr-1.5" /> Kelola Siswa
                  </Button>
                </Link>
                <Link to="/school-admin/profile">
                  <Button variant="outline" size="sm">
                    <FontAwesomeIcon icon={['fas', 'school']} className="mr-1.5" /> Profil Sekolah
                  </Button>
                </Link>
              </div>
            </div>
          </div>

          {/* KPI Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <StatCard
              label="Total Siswa Terdaftar"
              value={loading ? '—' : schoolStats?.total_students ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'users']} className="text-blue-500" />}
              color="blue"
              to="/school-admin/students"
            />
            <StatCard
              label="Siswa Aktif"
              value={loading ? '—' : schoolStats?.active_students ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'user-check']} className="text-emerald-500" />}
              color="emerald"
            />
            <StatCard
              label="Sesi Ujian CBT"
              value={loading ? '—' : schoolStats?.total_cbt_sessions ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'file-signature']} className="text-purple-500" />}
              color="purple"
            />
            <StatCard
              label="Rata-rata Nilai CBT"
              value={loading ? '—' : `${schoolStats?.avg_score ?? 0} pts`}
              icon={<FontAwesomeIcon icon={['fas', 'chart-line']} className="text-amber-500" />}
              color="gold"
            />
          </div>

          {/* Analisis Machine Learning: Peta Peningkatan & Kesiapan Siswa */}
          <div className="bg-gradient-to-br from-indigo-900/10 via-purple-900/5 to-blue-900/10 border border-indigo-200 dark:border-indigo-800/40 rounded-2xl p-6 shadow-xs space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-indigo-100 dark:border-indigo-900/40">
              <div>
                <div className="flex items-center gap-2">
                  <span className="text-xl">🤖</span>
                  <h3 className="text-lg font-black text-slate-900 dark:text-slate-100">
                    Analisis Machine Learning: Peta Peningkatan & Kesiapan Siswa
                  </h3>
                </div>
                <p className="text-xs text-slate-500 mt-0.5">
                  Estimasi kemampuan laten riil dengan Rasch Model IRT (simulasi UTBK) dan Bayesian Knowledge Tracing (penguasaan materi).
                </p>
              </div>
              <div className="flex items-center gap-2">
                <Link to="/school-admin/students">
                  <Button size="sm" variant="outline">
                    <FontAwesomeIcon icon={['fas', 'users-viewfinder']} className="mr-1.5" />
                    Lihat Detail & Intervensi Siswa
                  </Button>
                </Link>
              </div>
            </div>

            {/* ML Growth KPI Cards */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
              <div className="p-4 rounded-xl bg-white dark:bg-slate-900 border border-indigo-100 dark:border-indigo-950 shadow-xs">
                <div className="text-[11px] font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400 mb-1">
                  Rata-rata Prediksi UTBK (IRT)
                </div>
                <div className="text-2xl sm:text-3xl font-black text-indigo-700 dark:text-indigo-300">
                  {mlGrowth?.avg_predicted_utbk || 500} <span className="text-sm font-semibold text-slate-400">pts</span>
                </div>
                <div className="text-[10px] text-slate-400 mt-1">Skala UTBK SNBT (200 - 1000)</div>
              </div>

              <div className="p-4 rounded-xl bg-white dark:bg-slate-900 border border-emerald-100 dark:border-emerald-950 shadow-xs">
                <div className="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                  Penguasaan Materi (BKT)
                </div>
                <div className="text-2xl sm:text-3xl font-black text-emerald-700 dark:text-emerald-300">
                  {mlGrowth?.avg_bkt_mastery || 0}%
                </div>
                <div className="text-[10px] text-slate-400 mt-1">Tingkat penguasaan konsep</div>
              </div>

              <div className="p-4 rounded-xl bg-white dark:bg-slate-900 border border-rose-100 dark:border-rose-950 shadow-xs">
                <div className="text-[11px] font-bold uppercase tracking-wider text-rose-600 dark:text-rose-400 mb-1">
                  Butuh Pendampingan
                </div>
                <div className="text-2xl sm:text-3xl font-black text-rose-600 dark:text-rose-400">
                  {mlGrowth?.students_at_risk_count || 0} <span className="text-sm font-semibold text-slate-400">Siswa</span>
                </div>
                <div className="text-[10px] text-rose-500 font-semibold mt-1">Perlu Klinik Belajar Segera</div>
              </div>

              <div className="p-4 rounded-xl bg-white dark:bg-slate-900 border border-amber-100 dark:border-amber-950 shadow-xs">
                <div className="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400 mb-1">
                  Rekomendasi Tingkat Lanjut
                </div>
                <div className="text-2xl sm:text-3xl font-black text-amber-600 dark:text-amber-400">
                  {mlGrowth?.students_advanced_count || 0} <span className="text-sm font-semibold text-slate-400">Siswa</span>
                </div>
                <div className="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold mt-1">Siap Soal Super HOTS / Top PTN</div>
              </div>
            </div>

            {/* Prioritas Tindak Lanjut Siswa */}
            <div className="grid lg:grid-cols-2 gap-6 pt-2">
              {/* Siswa Butuh Pendampingan */}
              <div className="bg-white dark:bg-slate-900 border border-rose-100 dark:border-rose-900/30 rounded-xl p-5 shadow-xs space-y-3">
                <div className="flex items-center justify-between pb-2 border-b border-rose-50 dark:border-rose-950">
                  <h4 className="font-bold text-sm text-rose-600 dark:text-rose-400 flex items-center gap-1.5">
                    <span>🚨</span> Siswa Prioritas Pendampingan (At-Risk)
                  </h4>
                  <span className="text-xs bg-rose-50 dark:bg-rose-950/60 text-rose-600 font-bold px-2 py-0.5 rounded-full">
                    {mlGrowth?.priority_at_risk_students?.length || 0} Terdeteksi
                  </span>
                </div>

                {(!mlGrowth?.priority_at_risk_students || mlGrowth.priority_at_risk_students.length === 0) ? (
                  <div className="py-6 text-center text-xs text-slate-400">
                    🎉 Hebat! Tidak ada siswa yang berada dalam kategori butuh pendampingan darurat saat ini.
                  </div>
                ) : (
                  <div className="space-y-2.5">
                    {mlGrowth.priority_at_risk_students.map((st) => (
                      <div key={st.id} className="p-3 rounded-lg bg-rose-50/40 dark:bg-rose-950/20 border border-rose-100 dark:border-rose-900/30 flex items-center justify-between gap-3">
                        <div className="min-w-0">
                          <div className="font-bold text-xs text-slate-800 dark:text-slate-200 truncate">{st.name}</div>
                          <div className="text-[11px] text-slate-500 mt-0.5">
                            {st.target_campus ? <span className="text-blue-600 font-semibold mr-1.5">{st.target_campus}</span> : null}
                            {st.irt?.weak_subtest ? (
                              <span className="text-rose-600 font-medium">Subtes Lemah: {st.irt.weak_subtest}</span>
                            ) : (
                              <span>Perlu latihan CBT lanjutan</span>
                            )}
                          </div>
                          <div className="text-[10px] text-rose-700 dark:text-rose-300 font-semibold mt-1">
                            💡 Rencana: {st.follow_up?.action_title || 'Klinik Belajar 1-on-1'}
                          </div>
                        </div>

                        <div className="flex items-center gap-1.5 shrink-0">
                          {st.follow_up?.whatsapp_url && (
                            <a
                              href={st.follow_up.whatsapp_url}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="p-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold transition-all"
                              title="Hubungi Siswa via WhatsApp"
                            >
                              <FontAwesomeIcon icon={['fab', 'whatsapp']} />
                            </a>
                          )}
                          <Link
                            to="/school-admin/students"
                            className="px-2 py-1 rounded bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold hover:bg-slate-50"
                          >
                            Detail
                          </Link>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              {/* Siswa Tingkat Lanjut */}
              <div className="bg-white dark:bg-slate-900 border border-emerald-100 dark:border-emerald-900/30 rounded-xl p-5 shadow-xs space-y-3">
                <div className="flex items-center justify-between pb-2 border-b border-emerald-50 dark:border-emerald-950">
                  <h4 className="font-bold text-sm text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5">
                    <span>🏆</span> Siswa Rekomendasi Tingkat Lanjut (Top PTN Ready)
                  </h4>
                  <span className="text-xs bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 font-bold px-2 py-0.5 rounded-full">
                    {mlGrowth?.top_advanced_students?.length || 0} Siswa
                  </span>
                </div>

                {(!mlGrowth?.top_advanced_students || mlGrowth.top_advanced_students.length === 0) ? (
                  <div className="py-6 text-center text-xs text-slate-400">
                    Belum ada siswa yang mencapai ambang batas predikat Mastered/Top PTN (≥680 pts).
                  </div>
                ) : (
                  <div className="space-y-2.5">
                    {mlGrowth.top_advanced_students.map((st) => (
                      <div key={st.id} className="p-3 rounded-lg bg-emerald-50/40 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/30 flex items-center justify-between gap-3">
                        <div className="min-w-0">
                          <div className="font-bold text-xs text-slate-800 dark:text-slate-200 truncate">{st.name}</div>
                          <div className="text-[11px] text-slate-500 mt-0.5 flex items-center gap-2">
                            <span className="font-black text-indigo-600">
                              {st.irt?.predicted_utbk_score ? `${st.irt.predicted_utbk_score} pts (IRT)` : ''}
                            </span>
                            <span>•</span>
                            <span className="font-bold text-emerald-600">
                              {st.bkt?.mastery_percentage !== null && st.bkt?.mastery_percentage !== undefined ? `${st.bkt.mastery_percentage}% Mastered` : ''}
                            </span>
                          </div>
                          <div className="text-[10px] text-emerald-700 dark:text-emerald-300 font-semibold mt-1">
                            🎯 Rencana: {st.follow_up?.action_title || 'Tantangan Soal Super HOTS & Top PTN'}
                          </div>
                        </div>

                        <div className="flex items-center gap-1.5 shrink-0">
                          {st.follow_up?.whatsapp_url && (
                            <a
                              href={st.follow_up.whatsapp_url}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="p-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold transition-all"
                              title="Apresiasi Siswa via WhatsApp"
                            >
                              <FontAwesomeIcon icon={['fab', 'whatsapp']} />
                            </a>
                          )}
                          <Link
                            to="/school-admin/students"
                            className="px-2 py-1 rounded bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold hover:bg-slate-50"
                          >
                            Detail
                          </Link>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          </div>

          {/* Quick Tables: Recent Students & Recent CBT Results */}
          <div className="grid lg:grid-cols-2 gap-6">
            {/* Recent Students */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-xs">
              <div className="flex items-center justify-between mb-4">
                <h3 className="font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'user-graduate']} className="text-blue-500" />
                  Siswa Terbaru Terdaftar
                </h3>
                <Link to="/school-admin/students" className="text-xs text-blue-600 hover:underline">
                  Lihat Semua →
                </Link>
              </div>

              {recentStudents.length === 0 ? (
                <div className="text-center py-8 text-slate-400 text-sm">
                  Belum ada siswa terdaftar. <Link to="/school-admin/students" className="text-blue-500 underline">Tambah siswa pertama</Link>
                </div>
              ) : (
                <div className="space-y-3">
                  {recentStudents.map((st) => (
                    <div key={st.id} className="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50">
                      <div>
                        <div className="font-semibold text-slate-800 dark:text-slate-200 text-sm">{st.name}</div>
                        <div className="text-xs text-slate-400">{st.email} {st.nisn ? `• NISN: ${st.nisn}` : ''}</div>
                      </div>
                      <Badge color="blue">{st.program || 'intensif'}</Badge>
                    </div>
                  ))}
                </div>
              )}
            </div>

            {/* Recent CBT Activities */}
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-xs">
              <div className="flex items-center justify-between mb-4">
                <h3 className="font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'file-circle-check']} className="text-purple-500" />
                  Aktivitas Ujian CBT Siswa
                </h3>
                <span className="text-xs text-slate-400">Hasil Terkini</span>
              </div>

              {recentSchoolSessions.length === 0 ? (
                <div className="text-center py-8 text-slate-400 text-sm">
                  Belum ada riwayat pengerjaan CBT dari siswa sekolah Anda.
                </div>
              ) : (
                <div className="space-y-3">
                  {recentSchoolSessions.map((ss) => (
                    <div key={ss.id} className="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50">
                      <div>
                        <div className="font-semibold text-slate-800 dark:text-slate-200 text-sm">
                          {ss.user?.name || 'Siswa'}
                        </div>
                        <div className="text-xs text-slate-400">{ss.exam_title || ss.exam_type || 'Ujian CBT'}</div>
                      </div>
                      <div className="text-right">
                        <div className="font-bold text-slate-900 dark:text-slate-100 text-sm">
                          {ss.score !== null ? `${ss.score} pts` : '—'}
                        </div>
                        <div className="text-[10px] text-slate-400 uppercase">{ss.status}</div>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>
      </AppLayout>
    );
  }

  if (data?.dashboard_type && data?.dashboard_type !== 'student') {
    const isTutor = data?.dashboard_type === 'tutor';
    const rolePrefix = isTutor ? 'Tutor' : 'Admin';
    const displayName = user?.name || '';
    const greetingName = displayName.toLowerCase().startsWith(rolePrefix.toLowerCase())
      ? displayName
      : `${rolePrefix} ${displayName}`.trim();

    return (
      <AppLayout title={isTutor ? "Tutor Dashboard" : "Dashboard Pengelola"}>
        <div className="w-full flex flex-col gap-6 sm:gap-8 pb-10">
          {/* Header Banner */}
          <div className={`bg-gradient-to-r ${isTutor ? 'from-emerald-600/20 to-teal-600/20 border-emerald-500/20' : 'from-violet-600/20 to-purple-600/20 border-violet-500/20'} border rounded-2xl p-5 sm:p-6 shadow-xs`}>
            <h2 className="text-xl sm:text-2xl font-black text-slate-900 dark:text-slate-100 mb-1">
              Halo, {greetingName} 👋
            </h2>
            <p className="text-slate-600 dark:text-slate-400 text-xs sm:text-sm">
              {isTutor ? 'Kelola kelas, materi pengajaran, dan diskusi siswa.' : 'Ringkasan performa platform SkorPluss hari ini.'}
            </p>
          </div>

          {/* Quick Primary KPI Cards */}
          {isTutor ? (
            <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
              <StatCard label="Kursus Diampu" value={loading ? '—' : tutorStats?.my_courses ?? 0} icon={<FontAwesomeIcon icon={['fas', 'book-open-reader']} className="text-blue-500" />} color="blue" to="/admin/elearning" />
              <StatCard label="Total Seluruh Siswa" value={loading ? '—' : tutorStats?.total_students ?? 0} icon={<FontAwesomeIcon icon={['fas', 'users']} className="text-emerald-500" />} color="emerald" />
              <StatCard label="Bank Soal / Ujian" value={loading ? '—' : tutorStats?.active_exams ?? 0} icon={<FontAwesomeIcon icon={['fas', 'file-signature']} className="text-purple-500" />} color="purple" to="/admin/cbt" />
              <StatCard label="Diskusi Belum Dijawab" value={loading ? '—' : tutorStats?.forum_unanswered ?? 0} icon={<FontAwesomeIcon icon={['fas', 'comments']} className="text-amber-500" />} color="gold" to="/forum" />
            </div>
          ) : (
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
              <StatCard compact label="Total Siswa" value={loading ? '—' : adminStats?.total_siswa ?? 0} icon={<FontAwesomeIcon icon={['fas', 'users']} className="text-blue-500" />} color="blue" to="/admin/users" />
              <StatCard compact label="Total Kursus" value={loading ? '—' : adminStats?.total_courses ?? 0} icon={<FontAwesomeIcon icon={['fas', 'book-open-reader']} className="text-emerald-500" />} color="emerald" to="/admin/elearning" />
              <StatCard compact label="Total Ujian CBT" value={loading ? '—' : adminStats?.total_exams ?? 0} icon={<FontAwesomeIcon icon={['fas', 'file-signature']} className="text-purple-500" />} color="purple" to="/admin/cbt" />
              <StatCard compact label="Sesi Ujian Selesai" value={loading ? '—' : adminStats?.total_cbt_sessions ?? 0} icon={<FontAwesomeIcon icon={['fas', 'check-double']} className="text-amber-500" />} color="gold" to="/admin/cbt" />
              <StatCard compact label="Total Pengunjung" value={loading ? '—' : adminStats?.total_visitors ?? 0} icon={<FontAwesomeIcon icon={['fas', 'eye']} className="text-orange-500" />} color="orange" />
            </div>
          )}

          {/* Quick Action Navigation Buttons */}
          <div className="flex flex-wrap items-center gap-3">
            {!isTutor && (
              <Link to="/admin/users">
                <Button size="md" className="flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'users']} /> Kelola Siswa
                </Button>
              </Link>
            )}
            <Link to="/admin/elearning">
              <Button color="emerald" size="md" className="flex items-center gap-2">
                <FontAwesomeIcon icon={['fas', 'book']} /> Kelola Kursus
              </Button>
            </Link>
            {!isTutor && (
              <Link to="/admin/cbt">
                <Button color="purple" size="md" className="flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'file-signature']} /> Kelola CBT
                </Button>
              </Link>
            )}
            {isTutor && (
              <Link to="/forum">
                <Button size="md" className="flex items-center gap-2">
                  <FontAwesomeIcon icon={['fas', 'comments']} /> Jawab Forum Diskusi
                </Button>
              </Link>
            )}
          </div>

          {/* ========================================================================= */}
          {/* ADMIN ONLY: STATISTIK KURSUS & STATISTIK UJIAN CBT                      */}
          {/* ========================================================================= */}
          {!isTutor && (
            <>
              {/* SECTION: STATISTIK KURSUS (E-LEARNING) */}
              <div className="space-y-4 pt-4 border-t border-slate-200 dark:border-slate-800">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <h3 className="font-bold text-slate-800 dark:text-slate-200 text-lg flex items-center gap-2">
                      <span className="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-sm">
                        <FontAwesomeIcon icon={['fas', 'book-open-reader']} />
                      </span>
                      Statistik Kursus & E-Learning
                    </h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                      Metrik pendaftaran kelas, kemajuan belajar siswa, dan kursus terpopuler
                    </p>
                  </div>
                  <Link to="/admin/elearning">
                    <Button variant="outline" size="sm" className="text-xs flex items-center gap-1.5">
                      <span>Kelola E-Learning</span>
                      <FontAwesomeIcon icon={['fas', 'arrow-right']} className="text-xs" />
                    </Button>
                  </Link>
                </div>

                {/* Kursus Mini KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Total Pendaftaran</div>
                      <div className="text-2xl font-black text-slate-900 dark:text-slate-100">
                        {loading ? '—' : courseStats?.total_enrollments ?? 0}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Siswa terdaftar di kelas</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'user-graduate']} className="text-3xl text-blue-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Kursus Selesai (100%)</div>
                      <div className="text-2xl font-black text-emerald-600 dark:text-emerald-400">
                        {loading ? '—' : courseStats?.completed_enrollments ?? 0}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Sertifikat kelulusan tercapai</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'circle-check']} className="text-3xl text-emerald-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0 flex-1">
                      <div className="text-slate-500 text-xs mb-1">Rata-rata Progres</div>
                      <div className="text-2xl font-black text-purple-600 dark:text-purple-400">
                        {loading ? '—' : `${courseStats?.avg_progress ?? 0}%`}
                      </div>
                      <div className="w-full bg-slate-100 dark:bg-slate-800 h-1.5 rounded-full mt-2 overflow-hidden">
                        <div
                          className="bg-purple-500 h-full rounded-full transition-all"
                          style={{ width: `${Math.min(courseStats?.avg_progress ?? 0, 100)}%` }}
                        />
                      </div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'chart-simple']} className="text-3xl text-purple-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Total Pelajaran</div>
                      <div className="text-2xl font-black text-slate-900 dark:text-slate-100">
                        {loading ? '—' : courseStats?.total_lessons ?? 0}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Dalam {courseStats?.total_modules ?? 0} modul materi</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'list-check']} className="text-3xl text-amber-500/80 shrink-0" />
                  </div>
                </div>

                {/* Kursus Details Grid: Top Courses & Recent Learning Activity */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                  {/* Top Courses */}
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs flex flex-col justify-between">
                    <div>
                      <div className="flex items-center justify-between mb-4">
                        <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                          <FontAwesomeIcon icon={['fas', 'fire']} className="text-rose-500" />
                          Kursus Paling Banyak Diikuti
                        </h4>
                        <span className="text-xs text-slate-400 font-medium">Berdasarkan pendaftar</span>
                      </div>

                      {courseStats?.top_courses?.length > 0 ? (
                        <div className="space-y-3">
                          {courseStats.top_courses.map((course, idx) => (
                            <div
                              key={course.id}
                              className="flex items-center justify-between p-3 rounded-lg bg-slate-50/70 dark:bg-slate-800/40 hover:bg-slate-100 dark:hover:bg-slate-800/70 transition-all border border-slate-100 dark:border-slate-800"
                            >
                              <div className="flex items-center gap-3 min-w-0 pr-2">
                                <div className="w-7 h-7 rounded-md bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 font-bold text-xs flex items-center justify-center shrink-0">
                                  #{idx + 1}
                                </div>
                                <div className="min-w-0">
                                  <p className="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-200 truncate">
                                    {course.title}
                                  </p>
                                  <div className="flex items-center gap-2 mt-0.5 text-[11px] text-slate-500">
                                    <span className="truncate">{course.category || course.program_name || 'Umum'}</span>
                                    {course.rating > 0 && (
                                      <span>· ⭐ {parseFloat(course.rating).toFixed(1)}</span>
                                    )}
                                  </div>
                                </div>
                              </div>
                              <div className="text-right shrink-0">
                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 border border-blue-200 dark:border-blue-800/50">
                                  <FontAwesomeIcon icon={['fas', 'users']} className="text-[10px]" />
                                  {course.enrollments_count ?? 0} Siswa
                                </span>
                                <div className="text-[10px] text-slate-400 mt-1">
                                  Avg: {Math.round(course.avg_progress || 0)}% progres
                                </div>
                              </div>
                            </div>
                          ))}
                        </div>
                      ) : (
                        <div className="text-center py-8 text-slate-400 text-xs">Belum ada data pendaftaran kursus</div>
                      )}
                    </div>

                    {/* Kategori chips */}
                    {courseStats?.categories?.length > 0 && (
                      <div className="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800/80 flex flex-wrap items-center gap-1.5">
                        <span className="text-[11px] font-semibold text-slate-500 mr-1">Kategori Populer:</span>
                        {courseStats.categories.map((cat, i) => (
                          <span
                            key={i}
                            className="text-[11px] font-medium px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300"
                          >
                            {cat.category} ({cat.count})
                          </span>
                        ))}
                      </div>
                    )}
                  </div>

                  {/* Recent Learning Activity */}
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs flex flex-col justify-between">
                    <div>
                      <div className="flex items-center justify-between mb-4">
                        <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                          <FontAwesomeIcon icon={['fas', 'clock-rotate-left']} className="text-blue-500" />
                          Aktivitas Belajar Siswa Terkini
                        </h4>
                        <span className="text-xs text-slate-400 font-medium">Update progres</span>
                      </div>

                      {courseStats?.recent_enrollments?.length > 0 ? (
                        <div className="space-y-3">
                          {courseStats.recent_enrollments.map((enr) => (
                            <div
                              key={enr.id}
                              className="p-3 rounded-lg bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800"
                            >
                              <div className="flex items-start justify-between gap-2 mb-1.5">
                                <div className="min-w-0">
                                  <p className="text-xs font-bold text-slate-800 dark:text-slate-200 truncate">
                                    {enr.user?.name || 'Siswa'}
                                  </p>
                                  <p className="text-[11px] text-slate-500 truncate">
                                    {enr.course?.title || 'Kursus'}
                                  </p>
                                </div>
                                <span className={`text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0 ${
                                  enr.progress_percentage >= 100
                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                    : enr.progress_percentage > 0
                                    ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'
                                    : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'
                                }`}>
                                  {enr.progress_percentage >= 100 ? '✓ Selesai 100%' : `${enr.progress_percentage}% Selesai`}
                                </span>
                              </div>
                              <div className="flex items-center justify-between text-[10px] text-slate-400 mt-1">
                                <span>{enr.completed_lessons ?? 0} dari {enr.total_lessons ?? 0} materi selesai</span>
                                <span>{new Date(enr.updated_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}</span>
                              </div>
                              <div className="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full mt-1.5 overflow-hidden">
                                <div
                                  className={`h-full rounded-full transition-all ${
                                    enr.progress_percentage >= 100 ? 'bg-emerald-500' : 'bg-blue-500'
                                  }`}
                                  style={{ width: `${Math.min(enr.progress_percentage, 100)}%` }}
                                />
                              </div>
                            </div>
                          ))}
                        </div>
                      ) : (
                        <div className="text-center py-8 text-slate-400 text-xs">Belum ada aktivitas pendaftaran kursus</div>
                      )}
                    </div>

                    <div className="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800/80 text-center">
                      <Link to="/admin/elearning" className="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline">
                        Kelola seluruh modul dan silabus kelas →
                      </Link>
                    </div>
                  </div>
                </div>
              </div>

              {/* SECTION: STATISTIK UJIAN CBT */}
              <div className="space-y-4 pt-4 border-t border-slate-200 dark:border-slate-800">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <h3 className="font-bold text-slate-800 dark:text-slate-200 text-lg flex items-center gap-2">
                      <span className="w-8 h-8 rounded-lg bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center text-sm">
                        <FontAwesomeIcon icon={['fas', 'file-signature']} />
                      </span>
                      Statistik & Kinerja Ujian CBT
                    </h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                      Performa skor siswa, sesi tryout yang berjalan, dan evaluasi hasil ujian
                    </p>
                  </div>
                  <Link to="/admin/cbt">
                    <Button variant="outline" size="sm" className="text-xs flex items-center gap-1.5">
                      <span>Kelola CBT</span>
                      <FontAwesomeIcon icon={['fas', 'arrow-right']} className="text-xs" />
                    </Button>
                  </Link>
                </div>

                {/* CBT Mini KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Rata-rata Nilai</div>
                      <div className="text-2xl font-black text-emerald-600 dark:text-emerald-400">
                        {loading ? '—' : (cbtStats?.avg_score ?? 0)}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Dari seluruh sesi tryout selesai</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'gauge-high']} className="text-3xl text-emerald-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Skor Tertinggi</div>
                      <div className="text-2xl font-black text-purple-600 dark:text-purple-400">
                        {loading ? '—' : (cbtStats?.highest_score ?? 0)}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Nilai terendah: {cbtStats?.lowest_score ?? 0}</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'trophy']} className="text-3xl text-purple-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Tingkat Kelulusan (≥70)</div>
                      <div className="text-2xl font-black text-blue-600 dark:text-blue-400">
                        {loading ? '—' : `${cbtStats?.pass_rate ?? 0}%`}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">{cbtStats?.completed_sessions ?? 0} sesi selesai dievaluasi</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'percent']} className="text-3xl text-blue-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Bank Soal CBT</div>
                      <div className="text-2xl font-black text-slate-900 dark:text-slate-100">
                        {loading ? '—' : (cbtStats?.total_questions ?? 0)} Soal
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Tersebar di {cbtStats?.total_exams ?? 0} paket ujian aktif</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'circle-question']} className="text-3xl text-amber-500/80 shrink-0" />
                  </div>
                </div>

                {/* CBT Chart & Live Feed Grid */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                  {/* CBT Score Distribution Bar Chart */}
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs flex flex-col justify-between">
                    <div>
                      <div className="flex items-center justify-between mb-4">
                        <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                          <FontAwesomeIcon icon={['fas', 'chart-column']} className="text-purple-500" />
                          Distribusi Skor Sesi Ujian Selesai
                        </h4>
                        <span className="text-xs text-slate-400 font-medium">Tryout CBT</span>
                      </div>

                      {/* Visual Chart with Reference Gridlines */}
                      <div className="relative h-48 mt-2 pt-4 flex flex-col justify-end">
                        <div className="absolute inset-0 flex flex-col justify-between pointer-events-none pb-7">
                          <div className="border-b border-dashed border-slate-200 dark:border-slate-800 flex justify-end">
                            <span className="text-[10px] text-slate-400 -mt-2.5 px-1 bg-white dark:bg-slate-900">100</span>
                          </div>
                          <div className="border-b border-dashed border-slate-200 dark:border-slate-800 flex justify-end">
                            <span className="text-[10px] text-slate-400 -mt-2.5 px-1 bg-white dark:bg-slate-900">50</span>
                          </div>
                          <div className="border-b border-slate-200 dark:border-slate-700" />
                        </div>

                        {cbtStats?.recent_sessions?.filter(s => s.status === 'submitted').length === 0 ? (
                          <div className="h-full flex flex-col items-center justify-center text-slate-400 text-xs z-10">
                            <span>Belum ada sesi ujian yang selesai</span>
                          </div>
                        ) : (
                          <div className="relative z-10 flex items-end gap-3 h-full pb-7">
                            {cbtStats.recent_sessions
                              .filter(s => s.status === 'submitted')
                              .slice(0, 6)
                              .reverse()
                              .map((session) => (
                                <div
                                  key={session.id}
                                  className="flex-1 h-full flex flex-col justify-end items-center group/bar relative"
                                  title={`${session.user?.name || 'Siswa'} - ${session.exam_title}: Skor ${session.score}`}
                                >
                                  <span className="text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1 group-hover/bar:scale-110 transition-transform">
                                    {session.score || 0}
                                  </span>
                                  <div
                                    className={`w-full max-w-10 rounded-t-sm transition-all duration-500 hover:brightness-110 shadow-xs ${
                                      session.score >= 80 ? 'bg-emerald-500' : session.score >= 60 ? 'bg-amber-500' : 'bg-rose-500'
                                    }`}
                                    style={{ height: `${Math.max(session.score || 0, 8)}%` }}
                                  />
                                  <div className="absolute -bottom-6 w-full text-center text-[10px] text-slate-500 truncate px-0.5">
                                    {session.user?.name?.split(' ')[0] || `Sesi #${session.id}`}
                                  </div>
                                </div>
                              ))}
                          </div>
                        )}
                      </div>
                    </div>

                    {/* Sesi Status Breakdown */}
                    <div className="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800/80 flex flex-wrap items-center justify-between gap-2 text-xs">
                      <div className="flex flex-wrap items-center gap-4">
                        <span className="flex items-center gap-1.5 text-slate-600 dark:text-slate-400">
                          <span className="w-2.5 h-2.5 rounded-full bg-emerald-500" />
                          <span>Selesai: <strong>{cbtStats?.completed_sessions ?? 0}</strong></span>
                        </span>
                        <span className="flex items-center gap-1.5 text-slate-600 dark:text-slate-400">
                          <span className="w-2.5 h-2.5 rounded-full bg-amber-500 animate-pulse" />
                          <span>Sedang Berjalan: <strong>{cbtStats?.ongoing_sessions ?? 0}</strong></span>
                        </span>
                      </div>
                      <Link to="/admin/cbt" className="text-blue-600 dark:text-blue-400 font-semibold hover:underline">
                        Detail CBT →
                      </Link>
                    </div>
                  </div>

                  {/* Live Feed Sesi Ujian Terkini */}
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs flex flex-col justify-between">
                    <div>
                      <div className="flex items-center justify-between mb-4">
                        <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                          <FontAwesomeIcon icon={['fas', 'bolt']} className="text-amber-500" />
                          Aktivitas Sesi Ujian Terkini
                        </h4>
                        <span className="text-xs text-slate-400 font-medium">Live Feed</span>
                      </div>

                      {cbtStats?.recent_sessions?.length > 0 ? (
                        <div className="space-y-2.5">
                          {cbtStats.recent_sessions.map((session) => (
                            <div
                              key={session.id}
                              className="flex items-center justify-between p-2.5 rounded-lg bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800"
                            >
                              <div className="min-w-0 pr-2">
                                <div className="flex items-center gap-2">
                                  <p className="text-xs font-bold text-slate-800 dark:text-slate-200 truncate">
                                    {session.user?.name || 'Siswa'}
                                  </p>
                                  <span className="text-[10px] text-slate-400 truncate hidden sm:inline">
                                    ({session.user?.email})
                                  </span>
                                </div>
                                <p className="text-[11px] text-slate-500 truncate mt-0.5">
                                  {session.exam_title || session.exam?.title || 'Ujian CBT'}
                                </p>
                              </div>
                              <div className="text-right shrink-0">
                                {session.status === 'submitted' ? (
                                  <span className={`inline-block font-extrabold text-xs px-2 py-0.5 rounded-md ${
                                    session.score >= 80
                                      ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                      : session.score >= 60
                                      ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'
                                      : 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'
                                  }`}>
                                    Skor {session.score}
                                  </span>
                                ) : (
                                  <span className="inline-flex items-center gap-1 font-bold text-[10px] px-2 py-0.5 rounded-md bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                                    <span className="w-1.5 h-1.5 rounded-full bg-amber-500 animate-ping" />
                                    Mengerjakan
                                  </span>
                                )}
                                <div className="text-[10px] text-slate-400 mt-0.5">
                                  {new Date(session.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}
                                </div>
                              </div>
                            </div>
                          ))}
                        </div>
                      ) : (
                        <div className="text-center py-8 text-slate-400 text-xs">Belum ada riwayat sesi ujian CBT</div>
                      )}
                    </div>

                    <div className="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800/80 text-center">
                      <Link to="/admin/cbt" className="text-xs font-semibold text-purple-600 dark:text-purple-400 hover:underline">
                        Lihat seluruh sesi dan evaluasi CBT →
                      </Link>
                    </div>
                  </div>
                </div>

                {/* Ringkasan Performa Paket Ujian */}
                {cbtStats?.exams_performance?.length > 0 && (
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-3">
                      <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                        <FontAwesomeIcon icon={['fas', 'list-ol']} className="text-blue-500" />
                        Ringkasan Paket Ujian CBT
                      </h4>
                      <span className="text-xs text-slate-400 font-medium">Performa per Paket</span>
                    </div>
                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-xs">
                        <thead>
                          <tr className="border-b border-slate-200 dark:border-slate-800 text-slate-500">
                            <th className="py-2 px-3 font-semibold">Nama Paket Ujian</th>
                            <th className="py-2 px-3 font-semibold">Durasi</th>
                            <th className="py-2 px-3 font-semibold text-center">Jumlah Soal</th>
                            <th className="py-2 px-3 font-semibold text-center">Total Peserta</th>
                            <th className="py-2 px-3 font-semibold text-center">Rata-rata Skor</th>
                            <th className="py-2 px-3 font-semibold text-center">Skor Tertinggi</th>
                            <th className="py-2 px-3 font-semibold text-right">Aksi</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                          {cbtStats.exams_performance.map((exam) => (
                            <tr key={exam.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors">
                              <td className="py-2.5 px-3 font-bold text-slate-800 dark:text-slate-200">
                                {exam.title}
                              </td>
                              <td className="py-2.5 px-3 text-slate-500">
                                {exam.duration_minutes} Menit
                              </td>
                              <td className="py-2.5 px-3 text-center">
                                <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-medium text-slate-700 dark:text-slate-300">
                                  {exam.questions_count ?? 0} Soal
                                </span>
                              </td>
                              <td className="py-2.5 px-3 text-center font-semibold text-slate-700 dark:text-slate-300">
                                {exam.total_sessions_count ?? 0} Sesi
                              </td>
                              <td className="py-2.5 px-3 text-center">
                                <span className="font-extrabold text-emerald-600 dark:text-emerald-400">
                                  {exam.avg_score ? parseFloat(exam.avg_score).toFixed(1) : '—'}
                                </span>
                              </td>
                              <td className="py-2.5 px-3 text-center font-bold text-purple-600 dark:text-purple-400">
                                {exam.max_score ?? '—'}
                              </td>
                              <td className="py-2.5 px-3 text-right">
                                <Link
                                  to={`/admin/cbt/exams/${exam.id}/questions`}
                                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-semibold bg-blue-50 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400 hover:bg-blue-100 transition-colors"
                                >
                                  <span>Soal</span>
                                  <FontAwesomeIcon icon={['fas', 'arrow-right']} className="text-[9px]" />
                                </Link>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </div>
                )}
              </div>

              {/* SECTION: STATISTIK PENGUNJUNG LANDING PAGE (NON-TERDAFTAR) */}
              <div className="space-y-4 pt-4 border-t border-slate-200 dark:border-slate-800">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <h3 className="font-bold text-slate-800 dark:text-slate-200 text-lg flex items-center gap-2">
                      <span className="w-8 h-8 rounded-lg bg-orange-500/10 text-orange-600 dark:text-orange-400 flex items-center justify-center text-sm">
                        <FontAwesomeIcon icon={['fas', 'eye']} />
                      </span>
                      Statistik Pengunjung Landing Page (Non-Terdaftar)
                    </h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                      Pemantauan pengguna tamu (di luar akun terdaftar) yang mengunjungi halaman dan melihat kursus melalui landing page
                    </p>
                  </div>
                  <span className="text-xs font-semibold px-3 py-1 rounded-full bg-orange-50 dark:bg-orange-950/40 text-orange-600 dark:text-orange-300 border border-orange-200 dark:border-orange-800/60 w-fit">
                    Hari ini: {loading ? '—' : `${visitorStats?.today_visits ?? 0} kunjungan (${visitorStats?.today_unique_visitors ?? 0} unik)`}
                  </span>
                </div>

                {/* Visitor Mini KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Total Kunjungan</div>
                      <div className="text-2xl font-black text-orange-600 dark:text-orange-400">
                        {loading ? '—' : (visitorStats?.total_visits ?? 0)}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Akses pengunjung tamu</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'eye']} className="text-3xl text-orange-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Pengunjung Unik</div>
                      <div className="text-2xl font-black text-blue-600 dark:text-blue-400">
                        {loading ? '—' : (visitorStats?.unique_visitors ?? 0)}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Berdasarkan perangkat &amp; IP</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'user-secret']} className="text-3xl text-blue-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Melihat Halaman</div>
                      <div className="text-2xl font-black text-emerald-600 dark:text-emerald-400">
                        {loading ? '—' : (visitorStats?.page_views ?? 0)}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Landing, program &amp; katalog</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'globe']} className="text-3xl text-emerald-500/80 shrink-0" />
                  </div>

                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-xs flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="text-slate-500 text-xs mb-1">Melihat Kursus</div>
                      <div className="text-2xl font-black text-purple-600 dark:text-purple-400">
                        {loading ? '—' : (visitorStats?.course_views ?? 0)}
                      </div>
                      <div className="text-[11px] text-slate-500 mt-1">Detail kursus dari landing</div>
                    </div>
                    <FontAwesomeIcon icon={['fas', 'book-open']} className="text-3xl text-purple-500/80 shrink-0" />
                  </div>
                </div>

                {/* Agent & Device Detector Breakdown */}
                <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs space-y-4">
                  <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                      <FontAwesomeIcon icon={['fas', 'robot']} className="text-indigo-500" />
                      Deteksi Agent &amp; Perangkat Pengunjung
                    </h4>
                    <div className="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                      <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800">
                        Desktop: <strong>{visitorStats?.device_breakdown?.desktop ?? 0}</strong>
                      </span>
                      <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800">
                        Mobile: <strong>{visitorStats?.device_breakdown?.mobile ?? 0}</strong>
                      </span>
                      <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800">
                        Tablet: <strong>{visitorStats?.device_breakdown?.tablet ?? 0}</strong>
                      </span>
                      <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800">
                        Bot/Agent: <strong>{visitorStats?.device_breakdown?.bot ?? 0}</strong>
                      </span>
                    </div>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div className="p-3.5 rounded-lg bg-emerald-50/70 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/40 flex items-center justify-between gap-3">
                      <div>
                        <div className="text-xs text-slate-500 dark:text-slate-400">Manusia (Browser)</div>
                        <div className="text-xl font-black text-emerald-600 dark:text-emerald-400">
                          {loading ? '—' : (visitorStats?.human_visits ?? 0)}
                        </div>
                      </div>
                      <FontAwesomeIcon icon={['fas', 'user']} className="text-2xl text-emerald-500/80 shrink-0" />
                    </div>

                    <div className="p-3.5 rounded-lg bg-indigo-50/70 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-900/40 flex items-center justify-between gap-3">
                      <div>
                        <div className="text-xs text-slate-500 dark:text-slate-400">AI Agent</div>
                        <div className="text-xl font-black text-indigo-600 dark:text-indigo-400">
                          {loading ? '—' : (visitorStats?.ai_agent_visits ?? 0)}
                        </div>
                      </div>
                      <FontAwesomeIcon icon={['fas', 'microchip']} className="text-2xl text-indigo-500/80 shrink-0" />
                    </div>

                    <div className="p-3.5 rounded-lg bg-amber-50/70 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/40 flex items-center justify-between gap-3">
                      <div>
                        <div className="text-xs text-slate-500 dark:text-slate-400">Bot / Crawler</div>
                        <div className="text-xl font-black text-amber-600 dark:text-amber-400">
                          {loading ? '—' : (visitorStats?.bot_visits ?? 0)}
                        </div>
                      </div>
                      <FontAwesomeIcon icon={['fas', 'robot']} className="text-2xl text-amber-500/80 shrink-0" />
                    </div>
                  </div>

                  {visitorStats?.top_agents?.length > 0 && (
                    <div className="pt-3 border-t border-slate-100 dark:border-slate-800/80 flex flex-wrap items-center gap-1.5">
                      <span className="text-[11px] font-semibold text-slate-500 mr-1">Agent Terdeteksi Terbanyak:</span>
                      {visitorStats.top_agents.map((ag, idx) => (
                        <span
                          key={`${ag.agent_type}-${ag.agent_name}-${idx}`}
                          className={`text-[11px] font-semibold px-2.5 py-0.5 rounded-full border ${
                            ag.agent_type === 'ai_agent'
                              ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800/60'
                              : ag.agent_type === 'bot'
                              ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60'
                              : 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'
                          }`}
                        >
                          {ag.agent_name} ({ag.visits_count}x)
                        </span>
                      ))}
                    </div>
                  )}
                </div>

                {/* Visitor Details Grid: Top Viewed Courses & Recent Guest Visits */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                  {/* Top Viewed Courses by Guest Visitors */}
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-4">
                      <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                        <FontAwesomeIcon icon={['fas', 'arrow-trend-up']} className="text-orange-500" />
                        Kursus Paling Banyak Dilihat Pengunjung
                      </h4>
                      <span className="text-xs text-slate-400 font-medium">Pengguna non-terdaftar</span>
                    </div>

                    {visitorStats?.top_viewed_courses?.length > 0 ? (
                      <div className="space-y-3">
                        {visitorStats.top_viewed_courses.map((item, idx) => (
                          <div
                            key={`${item.course_id}-${idx}`}
                            className="flex items-center justify-between p-3 rounded-lg bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800"
                          >
                            <div className="flex items-center gap-3 min-w-0 pr-2">
                              <div className="w-7 h-7 rounded-md bg-orange-500/15 text-orange-600 dark:text-orange-400 font-bold text-xs flex items-center justify-center shrink-0">
                                #{idx + 1}
                              </div>
                              <div className="min-w-0">
                                <p className="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-200 truncate">
                                  {item.title}
                                </p>
                                <p className="text-[11px] text-slate-500 truncate">{item.path}</p>
                              </div>
                            </div>
                            <div className="text-right shrink-0">
                              <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-orange-50 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300 border border-orange-200 dark:border-orange-800/50">
                                <FontAwesomeIcon icon={['fas', 'eye']} className="text-[10px]" />
                                {item.views_count}x
                              </span>
                              <div className="text-[10px] text-slate-400 mt-1">
                                {item.unique_visitors} pengunjung unik
                              </div>
                            </div>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <div className="text-center py-8 text-slate-400 text-xs">
                        Belum ada pengunjung tamu yang melihat detail kursus
                      </div>
                    )}
                  </div>

                  {/* Recent Guest Visits */}
                  <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-4">
                      <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm flex items-center gap-2">
                        <FontAwesomeIcon icon={['fas', 'clock-rotate-left']} className="text-blue-500" />
                        Aktivitas Pengunjung Terkini
                      </h4>
                      <span className="text-xs text-slate-400 font-medium">Landing Page</span>
                    </div>

                    {visitorStats?.recent_visits?.length > 0 ? (
                      <div className="space-y-2.5">
                        {visitorStats.recent_visits.map((visit) => (
                          <div
                            key={visit.id}
                            className="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800"
                          >
                            <div className="min-w-0">
                              <p className="text-xs font-bold text-slate-800 dark:text-slate-200 truncate">
                                {visit.title || visit.path}
                              </p>
                              <p className="text-[11px] text-slate-500 truncate">{visit.path}</p>
                            </div>
                            <div className="text-right shrink-0 flex flex-wrap items-center justify-end gap-1.5">
                              <span
                                className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${
                                  visit.agent_type === 'ai_agent'
                                    ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'
                                    : visit.agent_type === 'bot'
                                    ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'
                                    : 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200'
                                }`}
                              >
                                {visit.agent_type === 'ai_agent'
                                  ? `AI Agent · ${visit.agent_name || 'AI'}`
                                  : visit.agent_type === 'bot'
                                  ? `Bot · ${visit.agent_name || 'Bot'}`
                                  : `${visit.device_type === 'mobile' ? 'Mobile' : visit.device_type === 'tablet' ? 'Tablet' : 'Desktop'} · ${visit.agent_name || 'Browser'}`}
                              </span>
                              <span
                                className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${
                                  visit.visit_type === 'course'
                                    ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300'
                                    : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                }`}
                              >
                                {visit.visit_type === 'course' ? 'Kursus' : 'Halaman'}
                              </span>
                              <span className="text-[10px] text-slate-400">
                                {visit.created_at
                                  ? new Date(visit.created_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
                                  : ''}
                              </span>
                            </div>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <div className="text-center py-8 text-slate-400 text-xs">
                        Belum ada aktivitas pengunjung dari landing page
                      </div>
                    )}
                  </div>
                </div>
              </div>
            </>
          )}
        </div>
      </AppLayout>
    );
  }


  return (
    <AppLayout title="Dashboard">
      <div className="w-full flex flex-col gap-6 sm:gap-8 pb-10">
        {/* Banner Sesi Ujian Sedang Berlangsung */}
        {activeCbtSession && (
          <div className="bg-gradient-to-r from-amber-500 via-rose-500 to-rose-600 rounded-2xl p-4 sm:p-5 text-white shadow-lg flex flex-col sm:flex-row sm:items-center justify-between gap-4 animate-pulse">
            <div className="flex items-center gap-3.5">
              <div className="w-12 h-12 rounded-xl bg-white/20 backdrop-blur-xs flex items-center justify-center text-2xl shrink-0">
                ⏱️
              </div>
              <div>
                <div className="flex items-center gap-2">
                  <span className="text-[11px] font-black uppercase tracking-wider bg-white/25 px-2.5 py-0.5 rounded-full">
                    Ujian Sedang Berlangsung
                  </span>
                  <span className="text-xs font-bold text-amber-100">
                    Sisa Waktu: {Math.max(1, Math.round(activeCbtSession.remaining_seconds / 60))} Menit
                  </span>
                </div>
                <h4 className="text-lg font-black mt-1">
                  {activeCbtSession.session?.exam_title || 'Ujian CBT'}
                </h4>
                <p className="text-xs text-amber-100">
                  Ujian Anda belum selesai. Seluruh jawaban Anda tersimpan aman di server.
                </p>
              </div>
            </div>
            <Link
              to="/cbt"
              className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-black bg-white text-rose-600 hover:bg-amber-50 shadow-md transition-all shrink-0 active:scale-95"
            >
              <span>Lanjutkan Ujian Sekarang →</span>
            </Link>
          </div>
        )}

        {/* Greeting */}
        <div className="bg-gradient-to-r from-blue-600/20 via-indigo-600/15 to-violet-600/20 border border-blue-500/20 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100 mb-1">
              Halo, {user?.name?.split(' ')[0]} 👋
            </h2>
            <p className="text-slate-600 dark:text-slate-400 text-sm flex flex-wrap items-center gap-2">
              <span>Program:</span>
              <span className="px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300 capitalize border border-blue-200 dark:border-blue-800">
                Program {user?.program ?? 'mandiri'}
              </span>
              {user?.school && <span>· {user.school}</span>}
            </p>
          </div>
          <div className="shrink-0">
            <a
              href="#penawaran-program"
              className="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold bg-white/80 dark:bg-slate-900/80 hover:bg-white dark:hover:bg-slate-900 text-blue-600 dark:text-blue-400 border border-blue-200 dark:border-blue-800/80 shadow-sm transition-all"
            >
              <span>⭐</span>
              <span>Preview Paket Belajar</span>
              <span>↓</span>
            </a>
          </div>
        </div>

        {/* Running Top Campuses Ticker */}
        <TopCampusesTicker campuses={topCampuses} />

        {/* E-Learning Progress */}
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="font-bold text-slate-800 dark:text-slate-200 text-lg flex items-center gap-2">
              <FontAwesomeIcon icon={['fas', 'book-open-reader']} className="text-blue-500" /> Capaian Belajar
            </h3>
            <Link
              to="/elearning?tab=progress"
              className="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 flex items-center gap-1 transition-colors"
            >
              Lihat Rincian Belajar →
            </Link>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <StatCard
              label="Kursus Diikuti"
              value={loading ? '—' : elearningStats?.enrolled_courses ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'play-circle']} className="text-blue-500" />}
              color="blue"
              trendLabel="Kelas dalam program"
              to="/elearning?tab=progress&status=in_progress"
            />
            <StatCard
              label="Kursus Selesai"
              value={loading ? '—' : elearningStats?.completed_courses ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'graduation-cap']} className="text-purple-500" />}
              color="purple"
              trendLabel="Kelas tamat 100%"
              to="/elearning?tab=progress&status=completed"
            />
            <StatCard
              label="Materi Selesai"
              value={loading ? '—' : elearningStats?.completed_lessons ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'list-check']} className="text-emerald-500" />}
              color="emerald"
              trendLabel="Pelajaran / modul selesai"
              to="/elearning?tab=progress&status=in_progress"
            />
            <StatCard
              label="Sertifikat"
              value={loading ? '—' : elearningStats?.certificates ?? 0}
              icon={<FontAwesomeIcon icon={['fas', 'award']} className="text-amber-500" />}
              color="gold"
              trendLabel="Sertifikat kelulusan"
              to="/elearning?tab=progress&status=completed&action=certificate"
            />
          </div>
        </div>

        {/* Charts Section */}
        <div className="grid md:grid-cols-2 gap-6 mt-4 border-t border-slate-200 dark:border-slate-800 pt-6">
          {/* CBT Chart */}
          <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 hover:border-blue-400/60 dark:hover:border-blue-500/60 rounded-lg p-5 transition-all shadow-xs hover:shadow-md flex flex-col justify-between group">
            <div>
              <div className="flex items-center justify-between mb-4">
                <Link to="/cbt" className="font-bold text-slate-800 dark:text-slate-200 flex items-center gap-2 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                  <FontAwesomeIcon icon={['fas', 'chart-line']} className="text-blue-500" /> Tren Skor CBT
                </Link>
                <Link to="/cbt" className="text-xs font-semibold text-blue-600 dark:text-blue-400 group-hover:translate-x-0.5 transition-transform flex items-center gap-1">
                  Lihat Riwayat CBT →
                </Link>
              </div>
              {/* Chart Body with Reference Gridlines */}
              <div className="relative h-44 mt-2 pt-4 flex flex-col justify-end">
                {/* Background Gridlines */}
                <div className="absolute inset-0 flex flex-col justify-between pointer-events-none pb-7">
                  <div className="border-b border-dashed border-slate-200 dark:border-slate-800 flex justify-end">
                    <span className="text-[10px] text-slate-400 -mt-2.5 px-1 bg-white dark:bg-slate-900">100</span>
                  </div>
                  <div className="border-b border-dashed border-slate-200 dark:border-slate-800 flex justify-end">
                    <span className="text-[10px] text-slate-400 -mt-2.5 px-1 bg-white dark:bg-slate-900">50</span>
                  </div>
                  <div className="border-b border-slate-200 dark:border-slate-700" />
                </div>

                {/* Bars Container */}
                {recentSessions.length === 0 ? (
                  <Link to="/cbt" className="h-full flex flex-col items-center justify-center text-slate-400 text-sm hover:text-blue-500 transition-colors z-10">
                    <span>Belum ada data ujian</span>
                    <span className="text-xs text-blue-500 mt-1">Mulai Ujian Sekarang →</span>
                  </Link>
                ) : (
                  <div className="relative z-10 flex items-end gap-3 h-full pb-7">
                    {recentSessions.slice().reverse().map((session) => (
                      <Link
                        key={session.id}
                        to="/cbt"
                        className="flex-1 h-full flex flex-col justify-end items-center group/bar cursor-pointer relative"
                        title={`${session.exam_title || 'Ujian CBT'}: Skor ${session.score || 0}`}
                      >
                        <span className="text-xs font-bold text-slate-700 dark:text-slate-200 mb-1 group-hover/bar:scale-110 transition-transform">
                          {session.score || 0}
                        </span>
                        <div
                          className={`w-full max-w-10 rounded-t-sm transition-all duration-500 hover:brightness-110 shadow-xs ${
                            session.score >= 80 ? 'bg-emerald-500' : session.score >= 60 ? 'bg-amber-500' : 'bg-rose-500'
                          }`}
                          style={{ height: `${Math.max(session.score || 0, 8)}%` }}
                        />
                        <div className="absolute -bottom-6 w-max text-[10px] text-slate-500 truncate px-1">
                          {new Date(session.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}
                        </div>
                      </Link>
                    ))}
                  </div>
                )}
              </div>
            </div>
            <Link to="/cbt" className="mt-8 text-xs text-center text-slate-500 hover:text-blue-600 dark:hover:text-blue-400 block transition-colors">
              {recentSessions.length > 1
                ? `Berdasarkan ${recentSessions.length} ujian terakhir · Klik untuk buka riwayat CBT`
                : recentSessions.length === 1
                ? 'Berdasarkan 1 ujian · Klik untuk buka ujian CBT'
                : 'Belum ada data ujian · Klik untuk mulai ujian CBT'}
            </Link>
          </div>

          {/* Elearning Progress Pie Chart */}
          <div className="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 hover:border-purple-400/60 dark:hover:border-purple-500/60 rounded-lg p-5 transition-all shadow-xs hover:shadow-md flex flex-col justify-between group">
            <div>
              <div className="flex items-center justify-between mb-4">
                <Link to="/elearning?tab=progress" className="font-bold text-slate-800 dark:text-slate-200 flex items-center gap-2 hover:text-purple-600 dark:hover:text-purple-400 transition-colors">
                  <FontAwesomeIcon icon={['fas', 'chart-pie']} className="text-purple-500" /> Progres Belajar Kursus
                </Link>
                <Link to="/elearning?tab=progress" className="text-xs font-semibold text-purple-600 dark:text-purple-400 group-hover:translate-x-0.5 transition-transform flex items-center gap-1">
                  Lihat Progres Kelas →
                </Link>
              </div>

              {/* Pie Chart Body */}
              <div className="relative min-h-44 mt-2 flex items-center justify-center">
                {recentCourses.length === 0 ? (
                  <Link to="/elearning?tab=catalog" className="h-44 flex flex-col items-center justify-center text-slate-400 text-sm hover:text-blue-500 transition-colors z-10">
                    <span>Belum ada kursus aktif</span>
                    <span className="text-xs text-blue-500 mt-1">Mulai pilih kursus di katalog →</span>
                  </Link>
                ) : (() => {
                  const SLICE_COLORS = ['#8b5cf6', '#3b82f6', '#10b981', '#f59e0b', '#ec4899'];
                  const totalCourseSlots = recentCourses.length * 100;
                  let currentDeg = 0;
                  const gradientStops = [];

                  const normalizedCourses = recentCourses.map((enr, idx) => {
                    const pct = Math.min(100, Math.max(0, Number(enr.progress_percentage) || 0));
                    const color = pct === 100 ? '#10b981' : SLICE_COLORS[idx % SLICE_COLORS.length];
                    const sliceDeg = (pct / totalCourseSlots) * 360;
                    if (sliceDeg > 0) {
                      const nextDeg = currentDeg + sliceDeg;
                      gradientStops.push(`${color} ${currentDeg.toFixed(2)}deg ${nextDeg.toFixed(2)}deg`);
                      currentDeg = nextDeg;
                    }
                    return { ...enr, clampedPct: pct, color };
                  });

                  if (currentDeg < 360) {
                    gradientStops.push(`rgba(148, 163, 184, 0.22) ${currentDeg.toFixed(2)}deg 360deg`);
                  }

                  const avgProgress = Math.round(
                    normalizedCourses.reduce((sum, item) => sum + item.clampedPct, 0) / normalizedCourses.length
                  );

                  return (
                    <div className="w-full flex flex-col sm:flex-row items-center gap-6 py-2">
                      {/* Pie Chart Visual */}
                      <div className="relative shrink-0 flex items-center justify-center">
                        <div
                          className="w-36 h-36 rounded-full shadow-inner transition-transform duration-500 group-hover:scale-105 flex items-center justify-center"
                          style={{
                            background: `conic-gradient(${gradientStops.join(', ')})`,
                          }}
                          title={`Rata-rata Progres Belajar: ${avgProgress}%`}
                        >
                          <div className="w-20 h-20 rounded-full bg-white dark:bg-slate-900 flex flex-col items-center justify-center shadow-xs border border-slate-100 dark:border-slate-800">
                            <span className="text-lg font-black text-slate-900 dark:text-white leading-none">
                              {avgProgress}%
                            </span>
                            <span className="text-[9px] font-semibold text-slate-400 uppercase tracking-wider mt-0.5">
                              Selesai
                            </span>
                          </div>
                        </div>
                      </div>

                      {/* Legend & Course List */}
                      <div className="flex-1 w-full space-y-2.5 min-w-0">
                        {normalizedCourses.map((enr) => (
                          <Link
                            key={enr.id}
                            to={enr.course?.slug ? `/elearning/${enr.course.slug}` : '/elearning?tab=progress'}
                            className="flex flex-col gap-1 p-2 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors group/item"
                            title={`${enr.course?.title || 'Kursus'}: ${enr.clampedPct}%`}
                          >
                            <div className="flex items-center justify-between gap-2 text-xs">
                              <div className="flex items-center gap-2 min-w-0">
                                <span
                                  className="w-2.5 h-2.5 rounded-full shrink-0"
                                  style={{ backgroundColor: enr.color }}
                                />
                                <span className="font-semibold text-slate-700 dark:text-slate-200 truncate group-hover/item:text-purple-600 dark:group-hover/item:text-purple-400 transition-colors">
                                  {enr.course?.title || 'Kursus'}
                                </span>
                              </div>
                              <span className="font-extrabold text-slate-800 dark:text-slate-100 shrink-0">
                                {enr.clampedPct}%
                              </span>
                            </div>
                            <div className="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                              <div
                                className="h-full rounded-full transition-all duration-500"
                                style={{
                                  width: `${enr.clampedPct}%`,
                                  backgroundColor: enr.color,
                                }}
                              />
                            </div>
                          </Link>
                        ))}
                      </div>
                    </div>
                  );
                })()}
              </div>
            </div>
            <Link to="/elearning?tab=progress" className="mt-4 text-xs text-center text-slate-500 hover:text-purple-600 dark:hover:text-purple-400 block transition-colors">
              {recentCourses.length > 0
                ? `Berdasarkan ${recentCourses.length} kursus aktif dipelajari · Klik kursus untuk buka materi`
                : 'Belum ada kursus aktif · Mulai belajar di katalog'}
            </Link>
          </div>
        </div>

        {/* Quick Actions */}
        <div className="flex flex-wrap gap-3">
          <Link to="/cbt">
            <Button size="md" className="flex items-center gap-2">
              <FontAwesomeIcon icon={['fas', 'pen-to-square']} /> Mulai Ujian CBT
            </Button>
          </Link>
          <Link to="/elearning">
            <Button color="emerald" size="md" className="flex items-center gap-2">
              <FontAwesomeIcon icon={['fas', 'play']} /> Lanjutkan Belajar
            </Button>
          </Link>
          <Link to="/forum">
            <Button variant="ghost" size="md" className="flex items-center gap-2">
              <FontAwesomeIcon icon={['fas', 'comments']} /> Tanya Tutor
            </Button>
          </Link>
        </div>

        {/* ══════════════════════════════════════════════════════════════════
            PENAWARAN PROGRAM BELAJAR (STUDENT PROGRAM ENROLLMENT)
            ══════════════════════════════════════════════════════════════════ */}
        {availablePrograms.length > 0 && (
          <div id="penawaran-program" className="space-y-6 pt-6 border-t border-slate-200 dark:border-slate-800">
            <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
              <div>
                <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300 border border-blue-200 dark:border-blue-800/50 mb-2">
                  <span>✨</span> Preview Paket Belajar
                </div>
                <h3 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                  Preview Paket Program Belajar
                </h3>
                <p className="text-xs sm:text-sm text-slate-600 dark:text-slate-400 mt-1 max-w-2xl">
                  Lihat rincian kurikulum materi, simulasi CBT IRT, dan informasi paket belajar Anda. Pendaftaran paket hanya dapat dilakukan melalui Admin Sekolah setelah pembayaran terverifikasi.
                </p>
              </div>
              <div className="text-xs text-slate-500 dark:text-slate-400 shrink-0">
                Program Saat Ini: <span className="font-bold text-blue-600 dark:text-blue-400 capitalize">Program {user?.program || 'mandiri'}</span>
              </div>
            </div>

            <div className="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2.5">
              <FontAwesomeIcon icon={['fas', 'circle-info']} className="text-amber-500 mt-0.5 shrink-0" />
              <span>
                <strong>Mode Preview:</strong> Siswa tidak dapat mendaftar paket secara langsung sebelum pembayaran. Pendaftaran dan aktivasi paket dilakukan oleh <strong>Admin Sekolah</strong> terdaftar setelah konfirmasi pembayaran.
              </span>
            </div>

            <div className="grid md:grid-cols-3 gap-6">
              {availablePrograms.map((prog) => {
                const isCurrent = Boolean(prog.is_current);
                const isPendingPayment = prog.school_package_status === 'pending_payment' || prog.payment_status === 'pending_verification';
                const isRejected = prog.school_package_status === 'rejected' || prog.payment_status === 'rejected';
                const plainDescription = prog.description
                  ? prog.description.replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').trim()
                  : '';

                return (
                  <div
                    key={prog.id}
                    className={`relative rounded-2xl transition-all duration-300 flex flex-col justify-between cursor-pointer group ${
                      isCurrent
                        ? 'bg-gradient-to-b from-blue-50/90 to-white dark:from-blue-950/30 dark:to-slate-900 border-2 border-blue-500 shadow-xl shadow-blue-500/10 dark:shadow-blue-500/5 hover:border-blue-600'
                        : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-blue-400 dark:hover:border-blue-600 hover:shadow-lg hover:scale-[1.01]'
                    }`}
                    onClick={(e) => {
                      if (!e.target.closest('button') && !e.target.closest('a')) {
                        navigate(`/program/${prog.slug || prog.id}`);
                      }
                    }}
                  >
                    {/* Top Badge */}
                    {isCurrent ? (
                      <div className="absolute -top-3 left-1/2 -translate-x-1/2 z-10 bg-emerald-500 text-white text-[11px] font-black px-3.5 py-0.5 rounded-full shadow-md flex items-center gap-1.5 whitespace-nowrap">
                        <span>✓</span> PAKET AKTIF SEKOLAH ANDA
                      </div>
                    ) : isPendingPayment ? (
                      <div className="absolute -top-3 left-1/2 -translate-x-1/2 z-10 bg-amber-500 text-white text-[11px] font-black px-3.5 py-0.5 rounded-full shadow-md flex items-center gap-1.5 whitespace-nowrap">
                        <span>⏳</span> MENUNGGU VERIFIKASI PEMBAYARAN
                      </div>
                    ) : isRejected ? (
                      <div className="absolute -top-3 left-1/2 -translate-x-1/2 z-10 bg-red-500 text-white text-[11px] font-black px-3.5 py-0.5 rounded-full shadow-md flex items-center gap-1.5 whitespace-nowrap">
                        <span>✕</span> PEMBAYARAN DITOLAK
                      </div>
                    ) : (
                      <div className="absolute -top-3 left-1/2 -translate-x-1/2 z-10 bg-slate-800/90 dark:bg-slate-700 text-white text-[11px] font-black px-3.5 py-0.5 rounded-full shadow-md flex items-center gap-1.5 whitespace-nowrap">
                        MODE PREVIEW
                      </div>
                    )}

                    {/* Full-bleed Portrait Thumbnail */}
                    {prog.thumbnail && (
                      <div className="w-full aspect-[3/4] bg-slate-100 dark:bg-slate-800 rounded-t-2xl relative overflow-hidden shrink-0">
                        <img
                          src={prog.thumbnail}
                          alt={prog.name}
                          className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                        />
                      </div>
                    )}

                    <div className="p-6 flex-1 flex flex-col justify-between">
                      <div>
                        <div className="flex items-center justify-between mb-4">
                          {!prog.thumbnail ? (
                            <span className="text-3xl p-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/60">
                              {prog.icon || '🚀'}
                            </span>
                          ) : <span />}
                          <span className="text-xs font-semibold px-2.5 py-1 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700/50">
                            {prog.courses_count || 0} Kursus
                          </span>
                        </div>

                        <h4 className="text-xl font-black text-slate-900 dark:text-white mb-1 group-hover:text-blue-600 dark:group-hover:text-blue-400 transition-colors">
                          Program {prog.name}
                        </h4>

                        {plainDescription && (
                          <p className="text-xs text-slate-500 dark:text-slate-400 mb-3 line-clamp-2">{plainDescription}</p>
                        )}

                        <div className="flex items-baseline gap-1 mb-5">
                          <span className="text-2xl font-black text-slate-900 dark:text-white">{prog.price}</span>
                          <span className="text-xs text-slate-500">{prog.price_period || '/bulan'}</span>
                        </div>

                        <div className="pt-4 border-t border-slate-100 dark:border-slate-800/80 mb-6">
                          <p className="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2.5">
                            Fasilitas Unggulan:
                          </p>
                          <ul className="space-y-2 text-xs text-slate-700 dark:text-slate-300">
                            {(prog.features || []).map((feat, fIdx) => (
                              <li key={fIdx} className="flex items-start gap-2">
                                <span className="text-emerald-500 font-bold shrink-0 mt-0.5">✓</span>
                                <span>{feat}</span>
                              </li>
                            ))}
                          </ul>
                        </div>
                      </div>

                      {/* Preview Status Footer */}
                      <div className="pt-4 border-t border-slate-100 dark:border-slate-800">
                        {isCurrent ? (
                          <div className="w-full py-2.5 px-4 rounded-xl text-xs font-bold bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800/50 flex items-center justify-center gap-2">
                            <span>✓</span> Aktif Digunakan (Terverifikasi)
                          </div>
                        ) : isPendingPayment ? (
                          <div className="w-full py-2.5 px-4 rounded-xl text-xs font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 flex items-center justify-center gap-2">
                            <span>⏳</span> Menunggu Verifikasi Pembayaran Admin
                          </div>
                        ) : isRejected ? (
                          <div className="w-full py-2.5 px-4 rounded-xl text-xs font-bold bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-800/60 flex items-center justify-center gap-2">
                            <span>✕</span> Perlu Konfirmasi Ulang Admin Sekolah
                          </div>
                        ) : (
                          <div className="flex items-center justify-between text-xs font-semibold text-blue-600 dark:text-blue-400">
                            <span className="text-slate-500 dark:text-slate-400 font-medium">Daftar via Admin Sekolah</span>
                            <span className="group-hover:translate-x-0.5 transition-transform">Lihat Preview →</span>
                          </div>
                        )}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
