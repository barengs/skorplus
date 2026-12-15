import React, { useState, useEffect, useRef, useCallback } from 'react';
import { useSelector } from 'react-redux';
import { useLocation } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { toast } from 'react-toastify';
import api from '../../../services/api';

const GUEST_TOKEN_KEY = 'skorpluss_live_chat_token';

function formatChatTime(iso) {
  if (!iso) return '';
  try {
    return new Date(iso).toLocaleTimeString('id-ID', {
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return '';
  }
}

export default function LiveChatWidget() {
  const { user, token } = useSelector((s) => s.auth);
  const location = useLocation();

  const isAdminUser = Boolean(user?.roles?.includes('admin'));
  const isHiddenRoute =
    location.pathname.startsWith('/cbt') ||
    location.pathname.startsWith('/admin') ||
    location.pathname === '/login' ||
    location.pathname === '/daftar';

  const shouldHide = isAdminUser || isHiddenRoute;

  const [isOpen, setIsOpen] = useState(false);
  const [conversation, setConversation] = useState(null);
  const [messages, setMessages] = useState([]);
  const [loading, setLoading] = useState(false);
  const [sending, setSending] = useState(false);
  const [unreadCount, setUnreadCount] = useState(0);

  const [messageInput, setMessageInput] = useState('');
  const [guestName, setGuestName] = useState('');
  const [guestContact, setGuestContact] = useState('');
  const [guestToken, setGuestToken] = useState(() => {
    try {
      return localStorage.getItem(GUEST_TOKEN_KEY) || '';
    } catch {
      return '';
    }
  });

  const messagesEndRef = useRef(null);

  const scrollToBottom = useCallback(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, []);

  const fetchConversation = useCallback(
    async ({ markRead = false, silent = true } = {}) => {
      if (shouldHide) return;
      if (!token && !guestToken) return;

      if (!silent) setLoading(true);
      try {
        const params = {};
        if (markRead) params.mark_read = 1;
        if (!token && guestToken) params.guest_token = guestToken;

        const headers = !token && guestToken ? { 'X-Live-Chat-Token': guestToken } : {};
        const res = await api.get('/live-chat/conversation', { params, headers });
        const conv = res.data?.conversation || null;
        const msgs = Array.isArray(res.data?.messages) ? res.data.messages : [];

        setConversation(conv);
        setMessages(msgs);
        setUnreadCount(conv?.unread_for_user || 0);
      } catch {
        // Ignore transient polling failures
      } finally {
        if (!silent) setLoading(false);
      }
    },
    [shouldHide, token, guestToken]
  );

  // Initial load & when auth state changes
  useEffect(() => {
    if (shouldHide) return;
    fetchConversation({ markRead: isOpen, silent: true });
  }, [shouldHide, token, guestToken, isOpen, fetchConversation]);

  // Poll for new admin replies (every 5s while open, 20s while closed with active thread)
  useEffect(() => {
    if (shouldHide) return;
    if (!token && !guestToken) return;

    const intervalMs = isOpen ? 5000 : 20000;
    const timer = setInterval(() => {
      fetchConversation({ markRead: isOpen, silent: true });
    }, intervalMs);

    return () => clearInterval(timer);
  }, [shouldHide, isOpen, token, guestToken, fetchConversation]);

  useEffect(() => {
    if (isOpen) {
      scrollToBottom();
    }
  }, [isOpen, messages.length, scrollToBottom]);

  const handleOpenToggle = () => {
    const nextOpen = !isOpen;
    setIsOpen(nextOpen);
    if (nextOpen) {
      fetchConversation({ markRead: true, silent: messages.length > 0 });
    }
  };

  const handleSendMessage = async (e) => {
    e.preventDefault();
    const trimmed = messageInput.trim();
    if (!trimmed || sending) return;

    const needsGuestIntro = !token && !conversation;
    if (needsGuestIntro && !guestName.trim()) {
      toast.warning('Silakan isi nama Anda terlebih dahulu.');
      return;
    }

    const payload = { message: trimmed };
    if (!token) {
      if (guestToken) payload.guest_token = guestToken;
      if (needsGuestIntro) {
        payload.name = guestName.trim();
        const contact = guestContact.trim();
        if (contact) {
          if (contact.includes('@')) {
            payload.email = contact;
          } else {
            payload.phone = contact;
          }
        }
      }
    }

    try {
      setSending(true);
      const headers = !token && guestToken ? { 'X-Live-Chat-Token': guestToken } : {};
      const res = await api.post('/live-chat/messages', payload, { headers });

      const savedConv = res.data?.conversation || null;
      const savedMsg = res.data?.message || null;
      const returnedToken = res.data?.guest_token;

      if (!token && returnedToken) {
        setGuestToken(returnedToken);
        try {
          localStorage.setItem(GUEST_TOKEN_KEY, returnedToken);
        } catch {
          // Ignore storage error
        }
      }

      if (savedConv) setConversation(savedConv);
      if (savedMsg) setMessages((prev) => [...prev, savedMsg]);
      setMessageInput('');
      setUnreadCount(0);
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal mengirim pesan. Coba lagi.');
    } finally {
      setSending(false);
    }
  };

  if (shouldHide) return null;

  const needsGuestIntro = !token && !conversation;

  return (
    <div className="fixed bottom-5 right-5 z-40 flex flex-col items-end gap-3">
      {/* Chat Panel */}
      {isOpen && (
        <div className="w-[calc(100vw-2.5rem)] sm:w-[370px] bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[520px]">
          {/* Header */}
          <div className="bg-gradient-to-r from-blue-600 to-indigo-600 text-white px-4 py-3.5 flex items-center justify-between gap-3">
            <div className="flex items-center gap-2.5 min-w-0">
              <div className="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                <FontAwesomeIcon icon={['fas', 'headset']} className="text-base" />
              </div>
              <div className="min-w-0">
                <div className="font-bold text-sm truncate">Live Chat SkorPluss</div>
                <div className="text-[11px] text-blue-100 flex items-center gap-1.5">
                  <span className="w-2 h-2 rounded-full bg-emerald-400 inline-block" />
                  <span>Tim Admin siap membantu</span>
                </div>
              </div>
            </div>
            <button
              type="button"
              onClick={() => setIsOpen(false)}
              className="w-8 h-8 rounded-lg hover:bg-white/15 flex items-center justify-center transition-colors cursor-pointer"
              aria-label="Tutup Live Chat"
            >
              <FontAwesomeIcon icon={['fas', 'xmark']} />
            </button>
          </div>

          {/* Messages Body */}
          <div className="flex-1 overflow-y-auto p-3.5 space-y-3 bg-slate-50/70 dark:bg-slate-950/60 min-h-[250px] max-h-[340px]">
            {loading ? (
              <div className="flex items-center justify-center h-40">
                <div className="w-6 h-6 border-2 border-blue-500 border-t-transparent rounded-full animate-spin" />
              </div>
            ) : messages.length === 0 ? (
              <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5 text-xs text-slate-600 dark:text-slate-300 space-y-1.5 shadow-2xs">
                <div className="font-bold text-slate-900 dark:text-slate-100">
                  Halo{user?.name ? `, ${user.name}` : ''}! 👋
                </div>
                <p>
                  Ada pertanyaan seputar program belajar, CBT, akun sekolah, atau kendala lainnya? Kirim pesan Anda di sini, tim admin kami akan segera membalas.
                </p>
              </div>
            ) : (
              messages.map((msg) => {
                const isFromAdmin = msg.sender_type === 'admin';
                return (
                  <div
                    key={msg.id}
                    className={`flex flex-col ${isFromAdmin ? 'items-start' : 'items-end'}`}
                  >
                    <div
                      className={`max-w-[82%] rounded-2xl px-3.5 py-2 text-xs sm:text-sm whitespace-pre-wrap break-words shadow-2xs ${
                        isFromAdmin
                          ? 'bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 rounded-bl-xs'
                          : 'bg-blue-600 text-white rounded-br-xs'
                      }`}
                    >
                      {isFromAdmin && (
                        <div className="text-[10px] font-bold text-blue-600 dark:text-blue-400 mb-0.5">
                          {msg.sender_name || 'Admin SkorPluss'}
                        </div>
                      )}
                      <div>{msg.message}</div>
                    </div>
                    <span className="text-[10px] text-slate-400 mt-1 px-1">
                      {formatChatTime(msg.created_at)}
                    </span>
                  </div>
                );
              })
            )}
            <div ref={messagesEndRef} />
          </div>

          {/* Input / Guest Form */}
          <form
            onSubmit={handleSendMessage}
            className="p-3 border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 space-y-2"
          >
            {needsGuestIntro && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <input
                  type="text"
                  value={guestName}
                  onChange={(e) => setGuestName(e.target.value)}
                  placeholder="Nama lengkap *"
                  required
                  className="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
                <input
                  type="text"
                  value={guestContact}
                  onChange={(e) => setGuestContact(e.target.value)}
                  placeholder="Email / No. WA (opsional)"
                  className="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
              </div>
            )}

            <div className="flex items-end gap-2">
              <textarea
                rows={1}
                value={messageInput}
                onChange={(e) => setMessageInput(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    handleSendMessage(e);
                  }
                }}
                placeholder="Tulis pesan Anda..."
                className="flex-1 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-xs sm:text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none max-h-24"
              />
              <button
                type="submit"
                disabled={sending || !messageInput.trim()}
                className="w-9 h-9 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white flex items-center justify-center shrink-0 transition-colors cursor-pointer"
                aria-label="Kirim pesan"
              >
                <FontAwesomeIcon icon={['fas', 'paper-plane']} className="text-xs" />
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Floating Launcher Button */}
      <button
        type="button"
        onClick={handleOpenToggle}
        className="relative group flex items-center gap-2.5 px-4 py-3 rounded-full bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white shadow-xl shadow-blue-600/30 transition-all duration-200 hover:scale-[1.03] cursor-pointer"
        aria-label="Buka Live Chat"
      >
        <FontAwesomeIcon icon={['fas', isOpen ? 'chevron-down' : 'comments']} className="text-base" />
        <span className="text-xs sm:text-sm font-bold hidden sm:inline">
          {isOpen ? 'Tutup Chat' : 'Live Chat'}
        </span>
        {unreadCount > 0 && !isOpen && (
          <span className="absolute -top-1 -right-1 min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-black flex items-center justify-center ring-2 ring-white dark:ring-slate-950">
            {unreadCount > 9 ? '9+' : unreadCount}
          </span>
        )}
      </button>
    </div>
  );
}
