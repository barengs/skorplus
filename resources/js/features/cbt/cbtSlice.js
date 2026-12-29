import { createAsyncThunk, createSlice } from '@reduxjs/toolkit';
import api from '../../services/api';

const CBT_BACKUP_PREFIX = 'skorpluss_cbt_backup_';

const saveBackupToStorage = (sessionId, answers, pendingAnswers = {}) => {
  if (!sessionId) return;
  try {
    localStorage.setItem(
      `${CBT_BACKUP_PREFIX}${sessionId}`,
      JSON.stringify({ answers, pendingAnswers, updatedAt: Date.now() })
    );
  } catch (e) {
    // Ignore storage quota errors
  }
};

const loadBackupFromStorage = (sessionId) => {
  if (!sessionId) return null;
  try {
    const raw = localStorage.getItem(`${CBT_BACKUP_PREFIX}${sessionId}`);
    if (!raw) return null;
    return JSON.parse(raw);
  } catch (e) {
    return null;
  }
};

const clearBackupFromStorage = (sessionId) => {
  if (!sessionId) return;
  try {
    localStorage.removeItem(`${CBT_BACKUP_PREFIX}${sessionId}`);
  } catch (e) {
    // Ignore storage errors
  }
};

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const computeDeadlineMs = (session, serverRemainingSeconds) => {
  const durationSeconds = Number(session?.duration_seconds) || 5400;
  if (serverRemainingSeconds !== undefined && serverRemainingSeconds !== null && Number.isFinite(Number(serverRemainingSeconds))) {
    const clamped = Math.max(0, Math.min(durationSeconds, Math.floor(Number(serverRemainingSeconds))));
    return Date.now() + clamped * 1000;
  }

  if (session?.started_at) {
    const raw = typeof session.started_at === 'string' && session.started_at.includes(' ') && !session.started_at.includes('T')
      ? session.started_at.replace(' ', 'T')
      : session.started_at;
    const startedMs = new Date(raw).getTime();
    if (!Number.isNaN(startedMs)) {
      const elapsed = Math.max(0, Math.floor((Date.now() - startedMs) / 1000));
      const clamped = Math.max(0, Math.min(durationSeconds, durationSeconds - elapsed));
      return Date.now() + clamped * 1000;
    }
  }

  return Date.now() + durationSeconds * 1000;
};

const shouldRetryRequest = (err) => {
  if (!err?.response) return true;
  const status = err.response.status;
  return status >= 500 || status === 408 || status === 429;
};

const retryableRequest = async (fn, delays = [600, 1500]) => {
  let lastError;
  for (let attempt = 0; attempt <= delays.length; attempt++) {
    try {
      return await fn();
    } catch (err) {
      lastError = err;
      if (attempt < delays.length && shouldRetryRequest(err)) {
        await sleep(delays[attempt]);
        continue;
      }
      throw err;
    }
  }
  throw lastError;
};

export const fetchAvailableExams = createAsyncThunk('cbt/fetchAvailableExams', async (_, { rejectWithValue }) => {
  try {
    const { data } = await api.get('/cbt/available-exams');
    return data;
  } catch (err) {
    return rejectWithValue(err.response?.data?.message);
  }
});

export const fetchExamTypes = createAsyncThunk('cbt/fetchExamTypes', async (_, { rejectWithValue }) => {
  try {
    const { data } = await api.get('/cbt/exam-types');
    return data;
  } catch (err) {
    return rejectWithValue(err.response?.data?.message);
  }
});

export const startSession = createAsyncThunk('cbt/start', async (payload, { rejectWithValue }) => {
  try {
    const { data } = await api.post('/cbt/sessions', payload);
    return data;
  } catch (err) {
    return rejectWithValue(err.response?.data || { message: 'Gagal memulai sesi.' });
  }
});

export const saveAnswer = createAsyncThunk('cbt/saveAnswer', async ({ sessionId, ...body }, { rejectWithValue }) => {
  try {
    await retryableRequest(() => api.post(`/cbt/sessions/${sessionId}/answer`, body), [600, 1500]);
    return body;
  } catch (err) {
    return rejectWithValue({
      message: err.response?.data?.message || (!err.response ? 'Koneksi terputus saat menyimpan jawaban.' : 'Gagal menyimpan jawaban.'),
      is_frozen: Boolean(err.response?.data?.is_frozen),
      isNetworkError: !err.response,
      question_number: body.question_number,
    });
  }
});

export const submitSession = createAsyncThunk('cbt/submit', async (arg, { rejectWithValue }) => {
  const isObject = arg && typeof arg === 'object';
  const sessionId = isObject ? arg.sessionId : arg;
  const answers = isObject ? arg.answers : undefined;
  const payload = answers ? { answers } : {};

  try {
    const { data } = await retryableRequest(() => api.post(`/cbt/sessions/${sessionId}/submit`, payload), [1000, 2000, 4000]);
    return data;
  } catch (err) {
    return rejectWithValue({
      message: err.response?.data?.message ?? (!err.response
        ? 'Koneksi terputus saat menyerahkan ujian. Jawaban tetap tersimpan lokal, silakan coba lagi.'
        : 'Gagal submit ujian.'),
      isNetworkError: !err.response,
    });
  }
});

export const cancelSession = createAsyncThunk('cbt/cancel', async (sessionId, { rejectWithValue }) => {
  try {
    const { data } = await api.post(`/cbt/sessions/${sessionId}/cancel`);
    return data;
  } catch (err) {
    return rejectWithValue(err.response?.data?.message ?? 'Gagal membatalkan sesi ujian.');
  }
});

export const fetchActiveSession = createAsyncThunk('cbt/fetchActiveSession', async (_, { rejectWithValue }) => {
  try {
    const { data } = await api.get('/cbt/active-session');
    return data.active_session;
  } catch (err) {
    return rejectWithValue(err.response?.data?.message);
  }
});

export const recordViolation = createAsyncThunk('cbt/recordViolation', async ({ sessionId, type, description }, { rejectWithValue }) => {
  try {
    const { data } = await api.post(`/cbt/sessions/${sessionId}/record-violation`, { type, description });
    return data;
  } catch (err) {
    return rejectWithValue(err.response?.data || { message: 'Gagal mencatat pelanggaran.' });
  }
});

export const fetchSessions = createAsyncThunk('cbt/fetchSessions', async (_, { rejectWithValue }) => {
  try {
    const { data } = await api.get('/cbt/sessions');
    return data;
  } catch (err) {
    return rejectWithValue(err.response?.data?.message);
  }
});

const cbtSlice = createSlice({
  name: 'cbt',
  initialState: {
    availableExams: [],
    examTypes: [],
    sessions: [],
    currentSession: null,
    questions: [],
    answers: {}, // { questionNumber: { selected_option, is_flagged } }
    currentQuestion: 1,
    loading: false,
    submitting: false,
    result: null,
    error: null,
    quotaInfo: null,
    activeSessionChecked: false,
    violationCount: 0,
    isViolationForceSubmitted: false,
    lastViolationMessage: null,
    resumedRemainingSeconds: null,
    sessionDeadlineMs: null,
    pendingAnswers: {},
    syncStatus: 'idle', // 'idle' | 'saving' | 'saved' | 'offline' | 'error'
    submitError: null,
  },
  reducers: {
    setCurrentQuestion(state, action) { state.currentQuestion = action.payload; },
    setLocalAnswer(state, action) {
      const { question_number, selected_option, is_flagged } = action.payload;
      state.answers[question_number] = { selected_option, is_flagged: is_flagged ?? state.answers[question_number]?.is_flagged ?? false };
      if (state.currentSession?.id) {
        state.pendingAnswers[question_number] = true;
        saveBackupToStorage(state.currentSession.id, state.answers, state.pendingAnswers);
      }
    },
    toggleFlag(state, action) {
      const n = action.payload;
      if (state.answers[n]) state.answers[n].is_flagged = !state.answers[n].is_flagged;
      else state.answers[n] = { selected_option: null, is_flagged: true };
      if (state.currentSession?.id) {
        state.pendingAnswers[n] = true;
        saveBackupToStorage(state.currentSession.id, state.answers, state.pendingAnswers);
      }
    },
    clearSession(state) {
      if (state.currentSession?.id) {
        clearBackupFromStorage(state.currentSession.id);
      }
      state.currentSession = null;
      state.questions = [];
      state.answers = {};
      state.currentQuestion = 1;
      state.result = null;
      state.violationCount = 0;
      state.isViolationForceSubmitted = false;
      state.lastViolationMessage = null;
      state.resumedRemainingSeconds = null;
      state.sessionDeadlineMs = null;
      state.pendingAnswers = {};
      state.syncStatus = 'idle';
      state.submitError = null;
    },
    clearSubmitError(state) {
      state.submitError = null;
    },
    setResumedRemainingSeconds(state, action) {
      state.resumedRemainingSeconds = action.payload;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchAvailableExams.fulfilled, (state, action) => {
        state.availableExams = action.payload.exams || [];
        if (action.payload.exam_types) {
          state.examTypes = action.payload.exam_types;
        }
        state.quotaInfo = action.payload.quota_info || null;
      })
      .addCase(fetchExamTypes.fulfilled, (state, action) => {
        state.examTypes = action.payload || [];
      })
      .addCase(fetchActiveSession.pending, (state) => {
        state.activeSessionChecked = false;
      })
      .addCase(fetchActiveSession.fulfilled, (state, action) => {
        state.activeSessionChecked = true;
        if (action.payload) {
          state.currentSession = action.payload.session;
          state.questions = action.payload.questions || [];
          const serverAnswers = action.payload.answers || {};
          const backup = loadBackupFromStorage(action.payload.session?.id);
          const mergedAnswers = { ...serverAnswers };
          const restoredPending = {};

          if (backup?.answers && backup?.pendingAnswers) {
            Object.keys(backup.pendingAnswers).forEach((qNum) => {
              if (backup.answers[qNum]) {
                mergedAnswers[qNum] = backup.answers[qNum];
                restoredPending[qNum] = true;
              }
            });
          }

          state.answers = mergedAnswers;
          state.pendingAnswers = restoredPending;
          state.syncStatus = Object.keys(restoredPending).length > 0 ? 'offline' : 'saved';
          state.violationCount = action.payload.session?.violation_count || 0;
          state.resumedRemainingSeconds = action.payload.remaining_seconds;
          state.sessionDeadlineMs = computeDeadlineMs(action.payload.session, action.payload.remaining_seconds);
        }
      })
      .addCase(fetchActiveSession.rejected, (state) => {
        state.activeSessionChecked = true;
      })
      .addCase(startSession.pending, (state) => { state.loading = true; state.error = null; state.submitError = null; })
      .addCase(startSession.fulfilled, (state, action) => {
        state.loading = false;
        state.currentSession = action.payload.session;
        state.questions = action.payload.questions;
        const serverAnswers = action.payload.answers || {};
        const backup = loadBackupFromStorage(action.payload.session?.id);
        const mergedAnswers = { ...serverAnswers };
        const restoredPending = {};

        if (backup?.answers && backup?.pendingAnswers) {
          Object.keys(backup.pendingAnswers).forEach((qNum) => {
            if (backup.answers[qNum]) {
              mergedAnswers[qNum] = backup.answers[qNum];
              restoredPending[qNum] = true;
            }
          });
        }

        state.answers = mergedAnswers;
        state.pendingAnswers = restoredPending;
        state.syncStatus = Object.keys(restoredPending).length > 0 ? 'offline' : 'saved';
        state.submitError = null;
        state.currentQuestion = 1;
        state.violationCount = action.payload.session?.violation_count || 0;
        state.isViolationForceSubmitted = false;
        state.lastViolationMessage = null;
        if (action.payload.remaining_seconds !== undefined) {
          state.resumedRemainingSeconds = action.payload.remaining_seconds;
        }
        state.sessionDeadlineMs = computeDeadlineMs(action.payload.session, action.payload.remaining_seconds);
      })
      .addCase(startSession.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload?.message || (typeof action.payload === 'string' ? action.payload : 'Gagal memulai sesi.');
        if (action.payload?.quota_info) {
          state.quotaInfo = action.payload.quota_info;
        }
      })
      .addCase(saveAnswer.pending, (state, action) => {
        const qNum = action.meta.arg?.question_number;
        if (qNum !== undefined) {
          state.pendingAnswers[qNum] = true;
        }
        state.syncStatus = 'saving';
      })
      .addCase(saveAnswer.fulfilled, (state, action) => {
        const qNum = action.payload?.question_number;
        if (qNum !== undefined) {
          delete state.pendingAnswers[qNum];
        }
        state.syncStatus = Object.keys(state.pendingAnswers).length === 0 ? 'saved' : 'saving';
        if (state.currentSession?.id) {
          saveBackupToStorage(state.currentSession.id, state.answers, state.pendingAnswers);
        }
      })
      .addCase(saveAnswer.rejected, (state, action) => {
        const qNum = action.payload?.question_number ?? action.meta.arg?.question_number;
        if (action.payload?.is_frozen) {
          if (qNum !== undefined) {
            delete state.pendingAnswers[qNum];
          }
          state.syncStatus = 'saved';
          return;
        }
        if (qNum !== undefined) {
          state.pendingAnswers[qNum] = true;
        }
        state.syncStatus = action.payload?.isNetworkError ? 'offline' : 'error';
        if (state.currentSession?.id) {
          saveBackupToStorage(state.currentSession.id, state.answers, state.pendingAnswers);
        }
      })
      .addCase(recordViolation.fulfilled, (state, action) => {
        if (action.payload.debounced) {
          state.violationCount = action.payload.violation_count ?? state.violationCount;
          return;
        }
        state.violationCount = action.payload.violation_count ?? state.violationCount + 1;
        state.lastViolationMessage = action.payload.message;
        if (action.payload.force_submitted) {
          if (state.currentSession?.id) {
            clearBackupFromStorage(state.currentSession.id);
          }
          state.isViolationForceSubmitted = true;
          state.result = {
            score: action.payload.session?.score ?? 0,
            force_submitted: true,
            reason: action.payload.message,
          };
          if (action.payload.session) {
            state.currentSession = action.payload.session;
          }
        }
      })
      .addCase(submitSession.pending, (state) => {
        state.submitting = true;
        state.submitError = null;
      })
      .addCase(submitSession.fulfilled, (state, action) => {
        if (state.currentSession?.id) {
          clearBackupFromStorage(state.currentSession.id);
        }
        state.submitting = false;
        state.submitError = null;
        state.pendingAnswers = {};
        state.sessionDeadlineMs = null;
        state.syncStatus = 'saved';
        state.result = action.payload;
      })
      .addCase(submitSession.rejected, (state, action) => {
        const msg = typeof action.payload === 'string'
          ? action.payload
          : (action.payload?.message || 'Gagal submit ujian.');
        state.submitting = false;
        state.submitError = msg;
        state.error = msg;
      })
      .addCase(cancelSession.pending, (state) => { state.loading = true; })
      .addCase(cancelSession.fulfilled, (state) => {
        if (state.currentSession?.id) {
          clearBackupFromStorage(state.currentSession.id);
        }
        state.loading = false;
        state.currentSession = null;
        state.questions = [];
        state.answers = {};
        state.currentQuestion = 1;
        state.result = null;
        state.violationCount = 0;
        state.isViolationForceSubmitted = false;
        state.resumedRemainingSeconds = null;
        state.sessionDeadlineMs = null;
        state.pendingAnswers = {};
        state.syncStatus = 'idle';
        state.submitError = null;
      })
      .addCase(cancelSession.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload;
      })
      .addCase(fetchSessions.fulfilled, (state, action) => { state.sessions = action.payload.sessions; });
  },
});

export const { setCurrentQuestion, setLocalAnswer, toggleFlag, clearSession, clearSubmitError, setResumedRemainingSeconds } = cbtSlice.actions;
export default cbtSlice.reducer;
