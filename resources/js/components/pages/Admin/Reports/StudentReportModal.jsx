import React, { useEffect, useState } from 'react';
import api from '../../../../services/api';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Badge from '../../../atoms/Badge';
import Button from '../../../atoms/Button';
import { printStudentReportPDF, printCbtSessionDetailPDF } from '../../../../utils/pdfReportGenerator';

export default function StudentReportModal({ userId, onClose, apiEndpoint = null }) {
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(true);

  // For Detail CBT Session
  const [selectedSessionId, setSelectedSessionId] = useState(null);
  const [sessionDetail, setSessionDetail] = useState(null);
  const [detailLoading, setDetailLoading] = useState(false);

  useEffect(() => {
    if (userId) {
      fetchReport();
    }
  }, [userId, apiEndpoint]);

  const fetchReport = async () => {
    setLoading(true);
    try {
      const endpoint = apiEndpoint || `/admin/users/${userId}/report`;
      const res = await api.get(endpoint);
      setReport(res.data);
    } catch {
      toast.error('Gagal memuat rapor siswa.');
      onClose();
    } finally {
      setLoading(false);
    }
  };

  const fetchSessionDetail = async (sessionId) => {
    setDetailLoading(true);
    setSelectedSessionId(sessionId);
    try {
      const res = await api.get(`/admin/cbt/sessions/${sessionId}/detail`);
      setSessionDetail(res.data);
    } catch {
      toast.error('Gagal memuat detail pengerjaan soal.');
      setSelectedSessionId(null);
    } finally {
      setDetailLoading(false);
    }
  };

  const handlePrintReport = () => {
    if (report) {
      printStudentReportPDF(report);
    }
  };

  const handlePrintSessionDetail = () => {
    if (sessionDetail) {
      printCbtSessionDetailPDF(sessionDetail);
    }
  };

  if (loading) {
    return (
      <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
        <div className="bg-white dark:bg-slate-900 rounded-2xl p-8 flex flex-col items-center">
          <div className="w-10 h-10 border-4 border-blue-500 border-t-transparent rounded-full animate-spin mb-4" />
          <p className="text-slate-600 dark:text-slate-300 font-semibold">Memuat Rapor Siswa...</p>
        </div>
      </div>
    );
  }

  if (!report) return null;

  const {
    student,
    summary,
    subtest_stats = [],
    exam_history = [],
    learning_progress = [],
    bkt_analytics = {},
    irt_analytics = {},
    utbk_evaluation = null,
  } = report;

  const utbkEval = utbk_evaluation || {
    has_data: (exam_history.length > 0 || (irt_analytics?.total_sessions || 0) > 0),
    predicted_utbk_score: (exam_history.length > 0 && summary.predicted_utbk_score > 0) ? summary.predicted_utbk_score : null,
    highest_utbk_score: (exam_history.length > 0 && irt_analytics?.highest_utbk_score > 0) ? irt_analytics.highest_utbk_score : null,
    latest_utbk_score: (exam_history.length > 0 && irt_analytics?.latest_utbk_score > 0) ? irt_analytics.latest_utbk_score : null,
    last_cbt_score: exam_history[0]?.score ?? null,
    last_cbt_title: exam_history[0]?.title ?? null,
    theta: exam_history.length > 0 ? (irt_analytics?.avg_theta ?? summary.avg_theta ?? null) : null,
    ability_tier: irt_analytics?.ability_tier || summary.ability_tier || {},
    total_sessions: exam_history.length,
    bkt_mastery_percentage: (bkt_analytics?.modules?.length > 0) ? (bkt_analytics?.overall_mastery_percentage ?? summary.bkt_mastery_percentage ?? null) : null,
    bkt_status_label: (bkt_analytics?.modules?.length > 0) ? 'Terekam' : 'Belum Ada Kuis',
    weak_subtest: exam_history[0]?.weak_subtests?.[0] ?? null,
    strong_subtest: exam_history[0]?.correct_subtests?.[0] ?? null,
    weak_topic: bkt_analytics?.needs_attention?.[0] ?? null,
    subtest_scores: irt_analytics?.subtest_radar || [],
    follow_up: {
      status_key: exam_history.length > 0 ? 'kompetitif' : 'belum_mulai',
      status_label: exam_history.length > 0 ? 'Kompetitif (Siap Seleksi)' : 'Belum Ada Aktivitas',
      badge_color: exam_history.length > 0 ? 'blue' : 'slate',
      action_title: exam_history.length > 0 ? 'Simulasi Tryout Berwaktu & Target Skor' : 'Kirim Pengingat Memulai Belajar',
      action_detail: exam_history.length > 0
        ? 'Pertahankan konsistensi latihan soal dan evaluasi subtes secara berkala.'
        : 'Siswa belum memulai pengerjaan tryout CBT atau materi e-learning.',
    },
  };
  const utbkFollowUp = utbkEval.follow_up || {};
  const utbkSubtests = Array.isArray(utbkEval.subtest_scores) ? utbkEval.subtest_scores : [];

  // Render detail pengerjaan ujian CBT
  if (selectedSessionId && sessionDetail) {
    const { session, items } = sessionDetail;
    return (
      <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 overflow-y-auto pt-10 pb-10">
        <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-4xl shadow-2xl overflow-hidden print-area flex flex-col max-h-[90vh]">
          {/* Header */}
          <div className="flex items-center justify-between p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/50">
            <div>
              <h2 className="font-black text-xl text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <FontAwesomeIcon icon={['fas', 'file-lines']} className="text-purple-500" /> Detail Pengerjaan Ujian
              </h2>
              <p className="text-xs text-slate-500 mt-1">{session.exam_title} • {session.student_name}</p>
            </div>
            <div className="flex gap-2 no-print">
              <Button variant="outline" size="sm" onClick={() => setSelectedSessionId(null)}>
                <FontAwesomeIcon icon={['fas', 'arrow-left']} className="mr-1.5 text-slate-500" /> Kembali
              </Button>
              <Button variant="primary" size="sm" onClick={handlePrintSessionDetail} title="Cetak lembar evaluasi pengerjaan soal (PDF)">
                <FontAwesomeIcon icon={['fas', 'file-pdf']} className="mr-1.5 text-white" /> Cetak PDF
              </Button>
            </div>
          </div>
          
          <div className="p-6 overflow-y-auto flex-1">
             <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                <div className="p-4 rounded-xl border border-emerald-200 bg-emerald-50 dark:bg-emerald-900/20 text-center">
                   <div className="text-2xl font-black text-emerald-600 dark:text-emerald-400">{session.correct_count}</div>
                   <div className="text-[10px] uppercase font-bold text-emerald-700/70 dark:text-emerald-500">Benar</div>
                </div>
                <div className="p-4 rounded-xl border border-rose-200 bg-rose-50 dark:bg-rose-900/20 text-center">
                   <div className="text-2xl font-black text-rose-600 dark:text-rose-400">{session.wrong_count}</div>
                   <div className="text-[10px] uppercase font-bold text-rose-700/70 dark:text-rose-500">Salah</div>
                </div>
                <div className="p-4 rounded-xl border border-slate-200 bg-slate-50 dark:bg-slate-800/50 text-center">
                   <div className="text-2xl font-black text-slate-600 dark:text-slate-400">{session.empty_count}</div>
                   <div className="text-[10px] uppercase font-bold text-slate-500">Kosong</div>
                </div>
                <div className="p-4 rounded-xl border border-blue-200 bg-blue-50 dark:bg-blue-900/20 text-center">
                   <div className="text-2xl font-black text-blue-600 dark:text-blue-400">
                     {session.max_score > 0 ? `${session.total_score ?? 0} / ${session.max_score}` : session.score}
                   </div>
                   <div className="text-[10px] uppercase font-bold text-blue-700/70 dark:text-blue-500">
                     {session.max_score > 0 ? `Skor Ujian (${session.score ?? 0}%)` : 'Skor Akhir'}
                   </div>
                </div>
             </div>

             <div className="space-y-4">
               {items.map((q, idx) => (
                 <div key={idx} className={`p-4 rounded-xl border ${q.is_correct ? 'border-emerald-200 bg-emerald-50/30 dark:border-emerald-900/50 dark:bg-emerald-900/10' : (q.is_answered ? 'border-rose-200 bg-rose-50/30 dark:border-rose-900/50 dark:bg-rose-900/10' : 'border-slate-200 bg-slate-50/50 dark:border-slate-800 dark:bg-slate-800/30')}`}>
                    <div className="flex gap-4">
                       <div className={`w-8 h-8 shrink-0 flex items-center justify-center rounded-lg font-black text-sm ${q.is_correct ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-400' : (q.is_answered ? 'bg-rose-100 text-rose-700 dark:bg-rose-900 dark:text-rose-400' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-400')}`}>
                         {q.number}
                       </div>
                       <div className="flex-1">
                          <div className="flex items-center gap-2 mb-2">
                             <Badge color="slate">{q.subtest}</Badge>
                             {q.is_correct ? <Badge color="emerald">Benar</Badge> : (q.is_answered ? <Badge color="rose">Salah</Badge> : <Badge color="slate">Kosong</Badge>)}
                          </div>
                          
                          <div className="text-sm font-medium text-slate-800 dark:text-slate-200 mb-3" dangerouslySetInnerHTML={{__html: q.question_text}} />
                          
                          <div className="grid sm:grid-cols-2 gap-4 mt-4">
                             <div>
                                <span className="text-[10px] font-bold uppercase text-slate-400 mb-1 block">Jawaban Siswa:</span>
                                <div className={`px-3 py-2 rounded border text-sm font-semibold ${q.is_correct ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400' : (q.is_answered ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-900/30 dark:text-rose-400' : 'border-slate-200 bg-slate-100 text-slate-500 dark:border-slate-700 dark:bg-slate-800')}`}>
                                  {q.is_answered ? (
                                     q.question_type === 'single_choice' ? (q.options[q.selected_option] || q.selected_option) : JSON.stringify(q.selected_option)
                                  ) : 'Tidak Menjawab'}
                                </div>
                             </div>
                             <div>
                                <span className="text-[10px] font-bold uppercase text-slate-400 mb-1 block">Kunci Jawaban:</span>
                                <div className="px-3 py-2 rounded border border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400 text-sm font-semibold">
                                  {q.question_type === 'single_choice' ? (q.options[q.correct_option] || q.correct_option) : JSON.stringify(q.correct_option)}
                                </div>
                             </div>
                          </div>
                       </div>
                    </div>
                 </div>
               ))}
             </div>
          </div>
        </div>
      </div>
    );
  }

  // Render Rapor Siswa Utama
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 overflow-y-auto pt-10 pb-10">
      <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-5xl shadow-2xl overflow-hidden print-area flex flex-col max-h-[95vh]">
        {/* Modal Header */}
        <div className="flex items-center justify-between p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/50">
          <div>
            <h2 className="font-black text-xl text-slate-900 dark:text-slate-100 flex items-center gap-2">
              <FontAwesomeIcon icon={['fas', 'id-card']} className="text-blue-500" /> Rapor Akademik Siswa
            </h2>
            <p className="text-xs text-slate-500 mt-1">Laporan komprehensif performa tryout & kemajuan belajar</p>
          </div>
          <div className="flex gap-2 no-print">
             <Button variant="outline" size="sm" onClick={onClose}>
                <FontAwesomeIcon icon={['fas', 'xmark']} className="mr-1.5 text-slate-500" /> Batal / Tutup
             </Button>
             <Button variant="primary" size="sm" onClick={handlePrintReport} title="Cetak rapor akademik siswa (PDF)">
                <FontAwesomeIcon icon={['fas', 'file-pdf']} className="mr-1.5 text-white" /> Cetak Rapor PDF
             </Button>
          </div>
        </div>

        {/* Scrollable Content */}
        <div className="p-6 md:p-8 overflow-y-auto flex-1 space-y-8 bg-slate-50/30 dark:bg-slate-950/50">
           
           {/* Section 1: Identitas & Overview KPI */}
           <div className="flex flex-col lg:flex-row gap-6">
              {/* Identitas Card */}
              <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 flex-1 shadow-sm">
                 <div className="flex items-start justify-between mb-4 pb-4 border-b border-slate-100 dark:border-slate-800">
                    <div>
                       <div className="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Identitas Peserta Didik</div>
                       <h3 className="text-2xl font-black text-slate-900 dark:text-slate-100">{student.name}</h3>
                       <div className="text-sm text-slate-500">{student.school}</div>
                    </div>
                    <Badge color={summary.predicated_color} className="text-sm px-3 py-1.5 shadow-sm">
                       Predikat: {summary.predicated}
                    </Badge>
                 </div>
                 <div className="grid grid-cols-2 gap-y-4 gap-x-2 text-sm">
                    <div>
                       <span className="block text-[11px] text-slate-400 font-semibold mb-0.5">NISN / ID</span>
                       <span className="font-medium text-slate-800 dark:text-slate-200">{student.nisn || student.id}</span>
                    </div>
                    <div>
                       <span className="block text-[11px] text-slate-400 font-semibold mb-0.5">Tingkat Kelas</span>
                       <span className="font-medium text-slate-800 dark:text-slate-200">{student.class_level || '-'}</span>
                    </div>
                    <div>
                       <span className="block text-[11px] text-slate-400 font-semibold mb-0.5">Program</span>
                       <span className="font-medium text-slate-800 dark:text-slate-200 uppercase">{student.program || 'Umum'}</span>
                    </div>
                    <div>
                       <span className="block text-[11px] text-slate-400 font-semibold mb-0.5">Status Akun</span>
                       <span className="font-medium text-emerald-600 dark:text-emerald-400">Aktif</span>
                    </div>
                    <div>
                       <span className="block text-[11px] text-slate-400 font-semibold mb-0.5">Tanggal Terdaftar</span>
                       <span className="font-medium text-slate-800 dark:text-slate-200">{new Date(student.created_at).toLocaleDateString('id-ID')}</span>
                    </div>
                 </div>
              </div>

              {/* KPI Mini */}
              <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 lg:w-[480px] shrink-0">
                 <div className="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/60 rounded-2xl p-3.5 shadow-xs flex flex-col justify-center">
                    <FontAwesomeIcon icon={['fas', 'gauge-high']} className="text-xl text-blue-600 dark:text-blue-400 mb-1.5" />
                    <div className="text-2xl font-black text-slate-900 dark:text-slate-100">{summary.avg_cbt_score}</div>
                    <div className="text-[11px] font-medium text-slate-500">Rata-rata CBT</div>
                 </div>
                 <div className="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/60 rounded-2xl p-3.5 shadow-xs flex flex-col justify-center">
                    <FontAwesomeIcon icon={['fas', 'trophy']} className="text-xl text-indigo-600 dark:text-indigo-400 mb-1.5" />
                    <div className="text-2xl font-black text-slate-900 dark:text-slate-100">{summary.highest_cbt_score ?? '-'}</div>
                    <div className="text-[11px] font-medium text-slate-500">Skor Tertinggi CBT</div>
                 </div>
                 <div className="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/60 rounded-2xl p-3.5 shadow-xs flex flex-col justify-center">
                    <FontAwesomeIcon icon={['fas', 'graduation-cap']} className="text-xl text-emerald-600 dark:text-emerald-400 mb-1.5" />
                    <div className="text-2xl font-black text-slate-900 dark:text-slate-100">{summary.bkt_mastery_percentage !== undefined ? `${summary.bkt_mastery_percentage}%` : '-'}</div>
                    <div className="text-[11px] font-medium text-slate-500">Penguasaan (BKT)</div>
                 </div>
                 <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-3.5 shadow-sm flex flex-col justify-center">
                    <FontAwesomeIcon icon={['fas', 'check-double']} className="text-emerald-500 text-xl mb-1.5" />
                    <div className="text-2xl font-black text-slate-900 dark:text-slate-100">{summary.pass_rate}%</div>
                    <div className="text-[11px] font-medium text-slate-500">Kelulusan CBT</div>
                 </div>
                 <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-3.5 shadow-sm flex flex-col justify-center">
                    <FontAwesomeIcon icon={['fas', 'book-open-reader']} className="text-purple-500 text-xl mb-1.5" />
                    <div className="text-2xl font-black text-slate-900 dark:text-slate-100">{summary.courses_enrolled}</div>
                    <div className="text-[11px] font-medium text-slate-500">Kursus Diikuti</div>
                 </div>
                 <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-3.5 shadow-sm flex flex-col justify-center">
                    <FontAwesomeIcon icon={['fas', 'bars-progress']} className="text-amber-500 text-xl mb-1.5" />
                    <div className="text-2xl font-black text-slate-900 dark:text-slate-100">{summary.avg_progress}%</div>
                    <div className="text-[11px] font-medium text-slate-500">Progres Belajar</div>
                 </div>
              </div>
           </div>

           {/* Section BKT: Tingkat Penguasaan Materi (Mastery Index) */}
           <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-xs">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-6 pb-4 border-b border-slate-100 dark:border-slate-800">
                 <div>
                    <h3 className="font-black text-lg text-slate-900 dark:text-slate-100 flex items-center gap-2">
                       <span className="text-emerald-600 dark:text-emerald-400">🧠</span> Tingkat Penguasaan Materi (BKT)
                    </h3>
                    <p className="text-xs text-slate-500 mt-0.5">
                       Evaluasi penguasaan topik dan kompetensi materi pembelajaran siswa berdasarkan hasil latihan.
                    </p>
                 </div>
              </div>

              <div className="grid grid-cols-1 gap-6">
                 {/* Card: BKT Model (Penguasaan Topik & Materi) */}
                 <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-sm">
                    <div className="flex items-center justify-between mb-4">
                       <div>
                          <div className="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Metode 1: Bayesian Knowledge Tracing (BKT)</div>
                          <h4 className="font-bold text-slate-800 dark:text-slate-200 text-sm mt-0.5">Tingkat Penguasaan Materi (Mastery Index)</h4>
                       </div>
                       <span className="text-2xl">🧠</span>
                    </div>

                    <div className="grid grid-cols-3 gap-3 mb-4 p-3.5 bg-slate-50 dark:bg-slate-800/40 rounded-xl border border-slate-100 dark:border-slate-800 text-center">
                       <div>
                          <div className="text-xl font-black text-emerald-600 dark:text-emerald-400">
                             {bkt_analytics?.overall_mastery_percentage || summary.bkt_mastery_percentage || 0}%
                          </div>
                          <div className="text-[10px] uppercase font-bold text-slate-400 mt-0.5">Mastery Index</div>
                       </div>
                       <div>
                          <div className="text-xl font-black text-blue-600 dark:text-blue-400">
                             {bkt_analytics?.mastered_topics_count || 0}
                          </div>
                          <div className="text-[10px] uppercase font-bold text-slate-400 mt-0.5">Topik Dikuasai</div>
                       </div>
                       <div>
                          <div className="text-xl font-black text-rose-500">
                             {bkt_analytics?.remedial_topics_count || 0}
                          </div>
                          <div className="text-[10px] uppercase font-bold text-slate-400 mt-0.5">Butuh Remedial</div>
                       </div>
                    </div>

                    {/* Breakdown Modul BKT */}
                    <div className="space-y-2.5 max-h-48 overflow-y-auto pr-1">
                       {bkt_analytics?.modules && bkt_analytics.modules.length > 0 ? (
                          bkt_analytics.modules.map((mod, i) => (
                             <div key={i} className="p-2.5 rounded-lg border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30 space-y-1.5">
                                <div className="flex items-center justify-between text-xs">
                                   <span className="font-semibold text-slate-800 dark:text-slate-200 truncate">{mod.module_title}</span>
                                   <Badge color={mod.badge_color || 'slate'} className="text-[10px] px-2 py-0.5">
                                      {mod.status_label || `${mod.mastery_percentage}%`}
                                   </Badge>
                                </div>
                                <div className="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full overflow-hidden">
                                   <div
                                      className={`h-full rounded-full ${mod.mastery_percentage >= 80 ? 'bg-emerald-500' : (mod.mastery_percentage >= 60 ? 'bg-blue-500' : (mod.mastery_percentage >= 40 ? 'bg-amber-500' : 'bg-rose-500'))}`}
                                      style={{ width: `${mod.mastery_percentage}%` }}
                                   />
                                </div>
                                {Array.isArray(mod.knowledge_components) && mod.knowledge_components.length > 0 && (
                                   <div className="flex flex-wrap gap-1 pt-1">
                                      {mod.knowledge_components.map((kc, kIdx) => (
                                         <span
                                            key={kIdx}
                                            className="inline-flex items-center gap-1 text-[10px] px-1.5 py-0.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300"
                                         >
                                            <i className="fas fa-tag text-[9px] text-indigo-500"></i>
                                            <span>{kc.name}:</span>
                                            <strong className="text-slate-800 dark:text-slate-100">{kc.mastery_percentage}%</strong>
                                         </span>
                                      ))}
                                   </div>
                                )}
                             </div>
                          ))
                       ) : (
                          <p className="text-xs text-slate-500 italic">Siswa belum mengerjakan kuis materi untuk evaluasi BKT.</p>
                       )}
                    </div>

                    {/* Remedial Warning if any */}
                    {bkt_analytics?.needs_attention && bkt_analytics.needs_attention.length > 0 && (
                       <div className="mt-3 p-2.5 rounded-lg bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-900/40 text-[11px] text-rose-700 dark:text-rose-300">
                          <strong>⚠️ Rekomendasi Klinik Belajar:</strong> Topik yang butuh pendalaman: {bkt_analytics.needs_attention.join(', ')}.
                       </div>
                    )}
                 </div>
              </div>
           </div>

           {/* Section I: Kompetensi & Akurasi Subtest */}
           <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
              <h3 className="font-bold text-slate-900 dark:text-slate-100 mb-4 text-lg">I. Analisis Kompetensi &amp; Akurasi Subtest</h3>
              {subtest_stats.length > 0 ? (
                 <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
                    {subtest_stats.map((st, i) => (
                       <div key={i} className="p-4 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/30">
                          <div className="text-xs font-bold text-slate-500 uppercase truncate mb-2">{st.subtest}</div>
                          <div className="flex items-end justify-between">
                             <div>
                                <span className={`text-xl font-black ${st.accuracy >= 70 ? 'text-emerald-500' : (st.accuracy >= 40 ? 'text-amber-500' : 'text-rose-500')}`}>
                                   {st.accuracy}%
                                </span>
                             </div>
                             <div className="text-[10px] font-semibold text-slate-400 text-right">
                                {st.correct} / {st.total} Benar
                             </div>
                          </div>
                          <div className="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full mt-2 overflow-hidden">
                              <div className={`h-full rounded-full ${st.accuracy >= 70 ? 'bg-emerald-500' : (st.accuracy >= 40 ? 'bg-amber-500' : 'bg-rose-500')}`} style={{width: `${st.accuracy}%`}}></div>
                          </div>
                       </div>
                    ))}
                 </div>
              ) : (
                 <div className="text-center py-6 text-sm text-slate-500 bg-slate-50 dark:bg-slate-800/30 rounded-xl">Siswa belum mengerjakan soal CBT apapun.</div>
              )}
           </div>

           {/* Section II: Riwayat CBT */}
           <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
              <h3 className="font-bold text-slate-900 dark:text-slate-100 mb-4 text-lg">II. Riwayat Ujian (CBT Tryout)</h3>
              {exam_history.length > 0 ? (
                 <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm border-collapse min-w-[700px]">
                       <thead>
                          <tr className="border-b-2 border-slate-100 dark:border-slate-800">
                             <th className="py-3 px-2 font-bold text-slate-600 dark:text-slate-300">Tanggal</th>
                             <th className="py-3 px-2 font-bold text-slate-600 dark:text-slate-300">Paket Ujian / Tryout</th>
                             <th className="py-3 px-2 font-bold text-slate-600 dark:text-slate-300 text-center">Skor Ujian</th>
                             <th className="py-3 px-2 font-bold text-slate-600 dark:text-slate-300 text-center">Akurasi (%)</th>
                             <th className="py-3 px-2 font-bold text-slate-600 dark:text-slate-300 text-center">Status</th>
                             <th className="py-3 px-2 font-bold text-slate-600 dark:text-slate-300 text-right no-print">Aksi</th>
                          </tr>
                       </thead>
                       <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                          {exam_history.map(ex => (
                             <tr key={ex.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/30">
                                <td className="py-3 px-2 text-slate-500 text-xs">{new Date(ex.submitted_at).toLocaleDateString('id-ID', {day:'numeric', month:'short', year:'numeric'})}</td>
                                <td className="py-3 px-2 font-bold text-slate-800 dark:text-slate-200">{ex.title}</td>
                                <td className="py-3 px-2 text-center font-black text-slate-900 dark:text-slate-100">
                                   {ex.max_score > 0 ? `${ex.total_score ?? 0} / ${ex.max_score}` : (ex.score ?? '-')}
                                </td>
                                <td className="py-3 px-2 text-center font-bold text-blue-600 dark:text-blue-400">
                                   {ex.score !== null && ex.score !== undefined ? `${ex.score}%` : '-'}
                                </td>
                                <td className="py-3 px-2 text-center">
                                   <Badge color={ex.is_pass ? 'emerald' : 'rose'}>{ex.is_pass ? 'Lulus' : 'Remedial'}</Badge>
                                </td>
                                <td className="py-3 px-2 text-right no-print">
                                   <Button variant="outline" size="sm" onClick={() => fetchSessionDetail(ex.id)}>
                                      <FontAwesomeIcon icon={['fas', 'eye']} className="mr-1 text-blue-600" /> Detail
                                   </Button>
                                </td>
                             </tr>
                          ))}
                       </tbody>
                    </table>
                 </div>
              ) : (
                 <div className="text-center py-6 text-sm text-slate-500 bg-slate-50 dark:bg-slate-800/30 rounded-xl">Belum ada riwayat ujian.</div>
              )}
           </div>

           {/* Section III: Laporan E-Learning */}
           <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
              <h3 className="font-bold text-slate-900 dark:text-slate-100 mb-4 text-lg">III. Progres Kelas &amp; E-Learning</h3>
              {learning_progress.length > 0 ? (
                 <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {learning_progress.map(lp => (
                       <div key={lp.id} className="p-4 rounded-xl border border-slate-100 dark:border-slate-800 flex items-center justify-between">
                          <div>
                             <div className="font-bold text-slate-800 dark:text-slate-200">{lp.course_title}</div>
                             <div className="text-xs text-slate-500 mt-1">{lp.completed_lessons} / {lp.total_lessons} Materi Selesai</div>
                          </div>
                          <div className="text-right shrink-0">
                             <div className={`text-xl font-black ${lp.progress_percentage >= 100 ? 'text-emerald-500' : 'text-blue-500'}`}>{lp.progress_percentage}%</div>
                             <div className="text-[10px] text-slate-400 mt-0.5">Tuntas</div>
                          </div>
                       </div>
                    ))}
                 </div>
              ) : (
                 <div className="text-center py-6 text-sm text-slate-500 bg-slate-50 dark:bg-slate-800/30 rounded-xl">Belum ada kelas E-Learning yang diikuti.</div>
              )}
           </div>

           {/* Section IV: Hasil Evaluasi UTBK */}
           <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-5">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100 dark:border-slate-800">
                 <div>
                    <h3 className="font-bold text-slate-900 dark:text-slate-100 text-lg">IV. Hasil Evaluasi UTBK</h3>
                    <p className="text-xs text-slate-500 mt-0.5">
                       Analisis Berbasis Item Response Theory (IRT) &amp; Bayesian Knowledge Tracing (BKT)
                    </p>
                 </div>
                 <Badge color="blue" className="text-[11px] font-bold px-2.5 py-1 w-fit">
                    IRT &amp; BKT
                 </Badge>
              </div>

              {(utbkEval.has_data || utbkEval.bkt_mastery_percentage !== null) ? (
                 <>
                    {/* Mini KPI Evaluasi UTBK */}
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                       <div className="p-4 rounded-xl border border-indigo-200/80 dark:border-indigo-900/50 bg-indigo-50/50 dark:bg-indigo-950/20 text-center">
                          <div className="text-2xl font-black text-indigo-600 dark:text-indigo-400">
                             {utbkEval.predicted_utbk_score ? `${utbkEval.predicted_utbk_score} pts` : '-'}
                          </div>
                          <div className="text-[10px] font-bold uppercase tracking-wider text-slate-500 mt-1">
                             Prediksi UTBK (IRT)
                          </div>
                          {utbkEval.highest_utbk_score > 0 && (
                             <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Tertinggi: {utbkEval.highest_utbk_score} pts
                             </div>
                          )}
                       </div>

                       <div className="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 text-center">
                          <div className="text-2xl font-black text-slate-900 dark:text-slate-100">
                             {utbkEval.theta !== null && utbkEval.theta !== undefined
                                ? `${utbkEval.theta > 0 ? '+' : ''}${utbkEval.theta}`
                                : '-'}
                          </div>
                          <div className="text-[10px] font-bold uppercase tracking-wider text-slate-500 mt-1">
                             Kemampuan Laten (θ)
                          </div>
                          <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate" title={utbkEval.ability_tier?.label}>
                             {utbkEval.ability_tier?.label || '-'}
                          </div>
                       </div>

                       <div className="p-4 rounded-xl border border-emerald-200/80 dark:border-emerald-900/50 bg-emerald-50/50 dark:bg-emerald-950/20 text-center">
                          <div className={`text-2xl font-black ${utbkEval.bkt_mastery_percentage !== null && utbkEval.bkt_mastery_percentage >= 70 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}>
                             {utbkEval.bkt_mastery_percentage !== null && utbkEval.bkt_mastery_percentage !== undefined
                                ? `${utbkEval.bkt_mastery_percentage}%`
                                : '-'}
                          </div>
                          <div className="text-[10px] font-bold uppercase tracking-wider text-slate-500 mt-1">
                             Penguasaan Materi (BKT)
                          </div>
                          <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                             {utbkEval.bkt_status_label || 'Belum Ada Kuis'}
                          </div>
                       </div>

                       <div className="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 flex flex-col items-center justify-center text-center">
                          <Badge color={utbkFollowUp.badge_color || 'slate'} className="text-xs font-bold px-2.5 py-1">
                             {utbkFollowUp.status_label || 'Belum Ada Aktivitas'}
                          </Badge>
                          <div className="text-[10px] font-bold uppercase tracking-wider text-slate-500 mt-2">
                             Klasifikasi Kesiapan
                          </div>
                       </div>
                    </div>

                    {/* Tabel Ringkasan IRT/BKT & Rencana Tindak Lanjut */}
                    <div className="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                       <table className="w-full text-left text-sm border-collapse min-w-[680px]">
                          <thead>
                             <tr className="border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50">
                                <th className="py-3 px-4 text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400 text-center">Prediksi UTBK (IRT)</th>
                                <th className="py-3 px-4 text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 text-center">BKT Mastery</th>
                                <th className="py-3 px-4 text-xs font-bold uppercase tracking-wider text-slate-500">Klasifikasi Kesiapan</th>
                                <th className="py-3 px-4 text-xs font-bold uppercase tracking-wider text-slate-500">Rekomendasi Tindak Lanjut</th>
                             </tr>
                          </thead>
                          <tbody>
                             <tr>
                                <td className="py-4 px-4 text-center align-top">
                                   {utbkEval.predicted_utbk_score ? (
                                      <div>
                                         <div className="font-black text-base text-indigo-600 dark:text-indigo-400">
                                            {utbkEval.predicted_utbk_score} pts
                                         </div>
                                         <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                            CBT: {utbkEval.last_cbt_score ?? '-'} pts {utbkEval.theta !== null && utbkEval.theta !== undefined ? `(θ ${utbkEval.theta > 0 ? '+' : ''}${utbkEval.theta})` : ''}
                                         </div>
                                         {utbkEval.weak_subtest && (
                                            <div className="text-[11px] text-rose-600 dark:text-rose-400 font-medium mt-1">
                                               ⚠️ {utbkEval.weak_subtest}
                                            </div>
                                         )}
                                      </div>
                                   ) : (
                                      <span className="text-xs text-slate-400 italic">Belum ada tes</span>
                                   )}
                                </td>
                                <td className="py-4 px-4 text-center align-top">
                                   {utbkEval.bkt_mastery_percentage !== null && utbkEval.bkt_mastery_percentage !== undefined ? (
                                      <div>
                                         <div className={`font-black text-base ${utbkEval.bkt_mastery_percentage >= 70 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}>
                                            {utbkEval.bkt_mastery_percentage}%
                                         </div>
                                         <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                            {utbkEval.bkt_status_label || 'Terekam'}
                                         </div>
                                         {utbkEval.weak_topic && (
                                            <div className="text-[11px] text-amber-600 dark:text-amber-400 font-medium mt-1">
                                               ⚠️ {utbkEval.weak_topic}
                                            </div>
                                         )}
                                      </div>
                                   ) : (
                                      <span className="text-xs text-slate-400 italic">Belum ada kuis</span>
                                   )}
                                </td>
                                <td className="py-4 px-4 align-top">
                                   <Badge color={utbkFollowUp.badge_color || 'slate'} className="text-xs font-bold">
                                      {utbkFollowUp.status_label || 'Belum Ada Aktivitas'}
                                   </Badge>
                                   {utbkEval.strong_subtest && (
                                      <div className="text-[11px] text-emerald-600 dark:text-emerald-400 mt-2">
                                         ✓ Unggul: {utbkEval.strong_subtest}
                                      </div>
                                   )}
                                </td>
                                <td className="py-4 px-4 align-top max-w-sm">
                                   <div className="text-xs font-bold text-slate-800 dark:text-slate-200">
                                      {utbkFollowUp.action_title || 'Tindak Lanjut Belajar'}
                                   </div>
                                   <div className="text-xs text-slate-600 dark:text-slate-400 leading-relaxed mt-1">
                                      {utbkFollowUp.action_detail || '-'}
                                   </div>
                                </td>
                             </tr>
                          </tbody>
                       </table>
                    </div>

                    {/* Rincian Skor IRT per Subtes UTBK */}
                    {utbkSubtests.length > 0 && (
                       <div className="space-y-3 pt-1">
                          <h4 className="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                             Pemetaan Skor UTBK (IRT) per Subtes
                          </h4>
                          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                             {utbkSubtests.map((st, idx) => {
                                const score = Number(st.predicted_score || 0);
                                const barPct = Math.max(0, Math.min(100, ((score - 200) / 800) * 100));
                                return (
                                   <div key={idx} className="p-3.5 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/30 space-y-2">
                                      <div className="flex items-start justify-between gap-2">
                                         <span className="text-xs font-bold text-slate-800 dark:text-slate-200 line-clamp-2">{st.subtest}</span>
                                         <span className={`text-sm font-black shrink-0 ${score >= 650 ? 'text-emerald-600 dark:text-emerald-400' : (score >= 500 ? 'text-indigo-600 dark:text-indigo-400' : 'text-rose-600 dark:text-rose-400')}`}>
                                            {score}
                                         </span>
                                      </div>
                                      <div className="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full overflow-hidden">
                                         <div
                                            className={`h-full rounded-full ${score >= 650 ? 'bg-emerald-500' : (score >= 500 ? 'bg-indigo-500' : 'bg-rose-500')}`}
                                            style={{ width: `${barPct}%` }}
                                         />
                                      </div>
                                      <div className="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                         <span>θ {Number(st.theta) > 0 ? '+' : ''}{st.theta ?? 0}</span>
                                         {st.accuracy !== null && st.accuracy !== undefined && (
                                            <span>Akurasi: {st.accuracy}%</span>
                                         )}
                                      </div>
                                   </div>
                                );
                             })}
                          </div>
                       </div>
                    )}
                 </>
              ) : (
                 <div className="text-center py-8 px-4 bg-slate-50 dark:bg-slate-800/30 rounded-xl border border-dashed border-slate-200 dark:border-slate-700">
                    <p className="text-sm font-semibold text-slate-700 dark:text-slate-300">
                       Belum ada data evaluasi UTBK untuk siswa ini.
                    </p>
                    <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                       {utbkFollowUp.action_detail || 'Siswa perlu menyelesaikan minimal satu sesi tryout CBT untuk menampilkan prediksi skor UTBK (IRT) dan klasifikasi kesiapan.'}
                    </p>
                 </div>
              )}
           </div>

        </div>
      </div>
    </div>
  );
}
