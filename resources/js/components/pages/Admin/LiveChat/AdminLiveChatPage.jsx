import React, { useState, useEffect, useRef, useCallback } from 'react';
import AppLayout from '../../../templates/AppLayout';
import Button from '../../../atoms/Button';
import Badge from '../../../atoms/Badge';
import Avatar from '../../../atoms/Avatar';
import Input from '../../../atoms/Input';
import api from '../../../../services/api';
import { toast } from 'react-toastify';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';

function formatRelativeOrTime(iso) {
  if (!iso) return '';
  try {
    const date = new Date(iso);
    const now = new Date();
    const sameDay = date.toDateString() === now.toDateString();
    return sameDay
      ? date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
      : date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
  } catch {
    return '';
  }
}

export default function AdminLiveChatPage() {
  const [conversations, setConversations] = useState([]);
  const [totalUnread, setTotalUnread] = useState(0);
  const [loadingList, setLoadingList] = useState(true);
  const [statusFilter, setStatusFilter] = useState('all');
  const [searchTerm, setSearchTerm] = useState('');

  const [selectedId, setSelectedId] = useState(null);
  const [activeConversation, setActiveConversation] = useState(null);
  const [messages, setMessages] = useState([]);
  const [loadingChat, setLoadingChat] = useState(false);

  const [replyText, setReplyText] = useState('');
  const [sending, setSending] = useState(false);

  const messagesEndRef = useRef(null);

  const loadConversations = useCallback(
    async ({ silent = false } = {}) => {
      if (!silent) setLoadingList(true);
      try {
        const res = await api.get('/admin/live-chat/conversations', {
          params: {
            status: statusFilter,
            search: searchTerm || undefined,
          },
        });
        const list = res.data?.conversations || [];
        setConversations(list);
        setTotalUnread(res.data?.total_unread || 0);
      } catch {
        if (!silent) toast.error('Gagal memuat daftar Live Chat');
      } finally {
        if (!silent) setLoadingList(false);
      }
    },
    [statusFilter, searchTerm]
  );

  const loadConversationDetail = useCallback(async (id, { silent = false } = {}) => {
    if (!id) return;
    if (!silent) setLoadingChat(true);
    try {
      const res = await api.get(`/admin/live-chat/conversations/${id}`);
      const conv = res.data?.conversation || null;
      setActiveConversation(conv);
      setMessages(res.data?.messages || []);
      setConversations((prev) =>
        prev.map((item) => (item.id === id ? { ...item, unread_for_admin: 0 } : item))
      );
    } catch {
      if (!silent) toast.error('Gagal memuat riwayat percakapan');
    } finally {
      if (!silent) setLoadingChat(false);
    }
  }, []);

  useEffect(() => {
    loadConversations();
  }, [loadConversations]);

  // Poll every 5 seconds for incoming messages
  useEffect(() => {
    const timer = setInterval(() => {
      loadConversations({ silent: true });
      if (selectedId) {
        loadConversationDetail(selectedId, { silent: true });
      }
    }, 5000);

    return () => clearInterval(timer);
  }, [loadConversations, loadConversationDetail, selectedId]);

  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages.length, selectedId]);

  const handleSelectConversation = (conv) => {
    setSelectedId(conv.id);
    loadConversationDetail(conv.id);
  };

  const handleSendReply = async (e) => {
    e.preventDefault();
    const trimmed = replyText.trim();
    if (!trimmed || !selectedId || sending) return;

    try {
      setSending(true);
      const res = await api.post(`/admin/live-chat/conversations/${selectedId}/reply`, {
        message: trimmed,
      });

      const updatedConv = res.data?.conversation;
      const newMsg = res.data?.message;

      if (updatedConv) {
        setActiveConversation(updatedConv);
        setConversations((prev) =>
          prev.map((c) => (c.id === updatedConv.id ? updatedConv : c))
        );
      }
      if (newMsg) {
        setMessages((prev) => [...prev, newMsg]);
      }
      setReplyText('');
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal mengirim balasan');
    } finally {
      setSending(false);
    }
  };

  const handleToggleStatus = async () => {
    if (!activeConversation) return;
    const nextStatus = activeConversation.status === 'resolved' ? 'open' : 'resolved';
    try {
      const res = await api.patch(`/admin/live-chat/conversations/${activeConversation.id}/status`, {
        status: nextStatus,
      });
      const updated = res.data?.conversation;
      if (updated) {
        setActiveConversation(updated);
        setConversations((prev) =>
          prev.map((c) => (c.id === updated.id ? updated : c))
        );
      }
      toast.success(nextStatus === 'resolved' ? 'Percakapan ditandai selesai.' : 'Percakapan dibuka kembali.');
    } catch {
      toast.error('Gagal memperbarui status percakapan');
    }
  };

  const handleDeleteConversation = async () => {
    if (!activeConversation) return;
    if (!window.confirm(`Hapus percakapan dari "${activeConversation.visitor_name}"?`)) return;

    try {
      await api.delete(`/admin/live-chat/conversations/${activeConversation.id}`);
      setConversations((prev) => prev.filter((c) => c.id !== activeConversation.id));
      setSelectedId(null);
      setActiveConversation(null);
      setMessages([]);
      toast.success('Percakapan dihapus.');
    } catch {
      toast.error('Gagal menghapus percakapan');
    }
  };

  const roleBadgeLabel = (conv) => {
    const role = conv.user?.roles?.[0]?.name;
    if (role === 'siswa') return 'Siswa';
    if (role === 'admin_sekolah') return 'Admin Sekolah';
    if (role === 'tutor') return 'Tutor';
    return conv.user_id ? 'Pengguna' : 'Tamu';
  };

  return (
    <AppLayout title="Live Chat">
      <div className="w-full h-[calc(100vh-8.5rem)] flex flex-col gap-4">
        {/* Header */}
        <div className="flex flex-wrap items-center justify-between gap-3 shrink-0">
          <div>
            <h2 className="text-2xl font-black text-slate-900 dark:text-slate-100 flex items-center gap-2.5">
              <span>Live Chat Pengguna</span>
              {totalUnread > 0 && (
                <Badge color="rose">{totalUnread} belum dibaca</Badge>
              )}
            </h2>
            <p className="text-slate-500 text-sm">
              Kelola dan balas pesan langsung dari siswa, mitra sekolah, maupun pengunjung landing page.
            </p>
          </div>
          <Button variant="outline" size="sm" onClick={() => loadConversations()}>
            <FontAwesomeIcon icon={['fas', 'rotate']} className="mr-1.5" /> Refresh
          </Button>
        </div>

        {/* Split Chat Workspace */}
        <div className="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
          {/* Left Pane: Conversations List */}
          <div className="lg:col-span-4 border-b lg:border-b-0 lg:border-r border-slate-200 dark:border-slate-800 flex flex-col min-h-0">
            <div className="p-3.5 border-b border-slate-200 dark:border-slate-800 space-y-2.5">
              <Input
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Cari nama, email, atau no. HP..."
              />
              <div className="flex gap-1.5">
                {[
                  { key: 'all', label: 'Semua' },
                  { key: 'open', label: 'Terbuka' },
                  { key: 'resolved', label: 'Selesai' },
                ].map((tab) => (
                  <button
                    key={tab.key}
                    type="button"
                    onClick={() => setStatusFilter(tab.key)}
                    className={`flex-1 py-1.5 px-2.5 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                      statusFilter === tab.key
                        ? 'bg-blue-600 text-white'
                        : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'
                    }`}
                  >
                    {tab.label}
                  </button>
                ))}
              </div>
            </div>

            <div className="flex-1 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
              {loadingList ? (
                <div className="flex items-center justify-center p-10">
                  <div className="w-6 h-6 border-2 border-blue-500 border-t-transparent rounded-full animate-spin" />
                </div>
              ) : conversations.length === 0 ? (
                <div className="p-8 text-center text-xs text-slate-400">
                  Belum ada percakapan Live Chat.
                </div>
              ) : (
                conversations.map((conv) => {
                  const isSelected = conv.id === selectedId;
                  const unread = conv.unread_for_admin || 0;
                  return (
                    <button
                      key={conv.id}
                      type="button"
                      onClick={() => handleSelectConversation(conv)}
                      className={`w-full p-3.5 text-left transition-colors flex items-start gap-3 cursor-pointer ${
                        isSelected
                          ? 'bg-blue-50/90 dark:bg-blue-950/40 border-l-4 border-l-blue-600'
                          : 'hover:bg-slate-50 dark:hover:bg-slate-800/40'
                      }`}
                    >
                      <Avatar name={conv.visitor_name} src={conv.user?.avatar} size="sm" />
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center justify-between gap-2">
                          <span className="font-bold text-sm text-slate-900 dark:text-slate-100 truncate">
                            {conv.visitor_name}
                          </span>
                          <span className="text-[10px] text-slate-400 shrink-0">
                            {formatRelativeOrTime(conv.last_message_at || conv.created_at)}
                          </span>
                        </div>
                        <div className="flex items-center gap-1.5 mt-0.5">
                          <span className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                            {roleBadgeLabel(conv)}
                          </span>
                          {conv.status === 'resolved' && (
                            <span className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300">
                              Selesai
                            </span>
                          )}
                          {unread > 0 && (
                            <span className="ml-auto min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center">
                              {unread}
                            </span>
                          )}
                        </div>
                        <p className="text-xs text-slate-500 dark:text-slate-400 truncate mt-1">
                          {conv.latest_message?.message || 'Percakapan dimulai'}
                        </p>
                      </div>
                    </button>
                  );
                })
              )}
            </div>
          </div>

          {/* Right Pane: Active Conversation */}
          <div className="lg:col-span-8 flex flex-col min-h-0 bg-slate-50/50 dark:bg-slate-950/40">
            {!activeConversation ? (
              <div className="flex-1 flex flex-col items-center justify-center p-8 text-center text-slate-400 space-y-2">
                <div className="w-14 h-14 rounded-2xl bg-blue-50 dark:bg-blue-950/40 text-blue-500 flex items-center justify-center text-2xl">
                  <FontAwesomeIcon icon={['fas', 'comments']} />
                </div>
                <p className="font-bold text-slate-700 dark:text-slate-200 text-sm">
                  Pilih Percakapan di Samping
                </p>
                <p className="text-xs max-w-sm">
                  Klik salah satu percakapan pengguna atau tamu di daftar sebelah kiri untuk melihat riwayat dan membalas pesan.
                </p>
              </div>
            ) : (
              <>
                {/* Conversation Header */}
                <div className="px-5 py-3.5 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 shrink-0">
                  <div className="flex items-center gap-3 min-w-0">
                    <Avatar name={activeConversation.visitor_name} src={activeConversation.user?.avatar} size="md" />
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <h3 className="font-bold text-slate-900 dark:text-slate-100 truncate">
                          {activeConversation.visitor_name}
                        </h3>
                        <Badge color={activeConversation.status === 'resolved' ? 'emerald' : 'blue'}>
                          {activeConversation.status === 'resolved' ? 'Selesai' : 'Terbuka'}
                        </Badge>
                      </div>
                      <div className="text-xs text-slate-500 truncate">
                        {roleBadgeLabel(activeConversation)}
                        {activeConversation.visitor_email ? ` • ${activeConversation.visitor_email}` : ''}
                        {activeConversation.visitor_phone ? ` • ${activeConversation.visitor_phone}` : ''}
                        {activeConversation.user?.school ? ` • ${activeConversation.user.school}` : ''}
                      </div>
                    </div>
                  </div>

                  <div className="flex items-center gap-2">
                    <Button
                      size="sm"
                      variant={activeConversation.status === 'resolved' ? 'outline' : 'soft'}
                      onClick={handleToggleStatus}
                      className="text-xs"
                    >
                      <FontAwesomeIcon
                        icon={['fas', activeConversation.status === 'resolved' ? 'rotate-left' : 'circle-check']}
                        className="mr-1.5"
                      />
                      {activeConversation.status === 'resolved' ? 'Buka Kembali' : 'Tandai Selesai'}
                    </Button>
                    <Button
                      size="sm"
                      variant="danger"
                      onClick={handleDeleteConversation}
                      className="text-xs"
                      title="Hapus Percakapan"
                    >
                      <FontAwesomeIcon icon={['fas', 'trash']} />
                    </Button>
                  </div>
                </div>

                {/* Messages History */}
                <div className="flex-1 overflow-y-auto p-5 space-y-3">
                  {loadingChat ? (
                    <div className="flex items-center justify-center h-40">
                      <div className="w-6 h-6 border-2 border-blue-500 border-t-transparent rounded-full animate-spin" />
                    </div>
                  ) : (
                    messages.map((msg) => {
                      const isAdminMsg = msg.sender_type === 'admin';
                      return (
                        <div
                          key={msg.id}
                          className={`flex flex-col ${isAdminMsg ? 'items-end' : 'items-start'}`}
                        >
                          <div
                            className={`max-w-[78%] rounded-2xl px-4 py-2.5 text-sm whitespace-pre-wrap break-words shadow-2xs ${
                              isAdminMsg
                                ? 'bg-blue-600 text-white rounded-br-xs'
                                : 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-800 rounded-bl-xs'
                            }`}
                          >
                            <div className={`text-[10px] font-bold mb-0.5 ${isAdminMsg ? 'text-blue-100' : 'text-blue-600 dark:text-blue-400'}`}>
                              {msg.sender_name}
                            </div>
                            <div>{msg.message}</div>
                          </div>
                          <span className="text-[10px] text-slate-400 mt-1 px-1">
                            {formatRelativeOrTime(msg.created_at)}
                          </span>
                        </div>
                      );
                    })
                  )}
                  <div ref={messagesEndRef} />
                </div>

                {/* Reply Composer */}
                <form
                  onSubmit={handleSendReply}
                  className="p-4 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 flex items-end gap-3 shrink-0"
                >
                  <textarea
                    rows={2}
                    value={replyText}
                    onChange={(e) => setReplyText(e.target.value)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        handleSendReply(e);
                      }
                    }}
                    placeholder="Tulis balasan ke pengguna... (Enter untuk kirim, Shift+Enter baris baru)"
                    className="flex-1 px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                  />
                  <Button type="submit" disabled={sending || !replyText.trim()} className="px-5 h-11">
                    <FontAwesomeIcon icon={['fas', 'paper-plane']} className="mr-2" />
                    {sending ? 'Mengirim...' : 'Kirim'}
                  </Button>
                </form>
              </>
            )}
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
