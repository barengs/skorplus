import axios from 'axios';
import { store } from '../app/store';
import { logout, setToken } from '../features/auth/authSlice';

const api = axios.create({
  baseURL: '/api',
  timeout: 30000,
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
});

// Inject JWT on every request
api.interceptors.request.use((config) => {
  const token = store.getState().auth.token;
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

// Auto-refresh on 401, retry once
let isRefreshing = false;
let queue = [];

const processQueue = (err, token = null) => {
  queue.forEach((p) => (err ? p.reject(err) : p.resolve(token)));
  queue = [];
};

api.interceptors.response.use(
  (res) => res,
  async (err) => {
    const original = err.config;

    // Prevent interceptor deadlock if the refresh request itself fails
    // DO NOT attempt to refresh token on auth routes (login, register, logout)
    if (
      original.url?.includes('/auth/refresh') ||
      original.url?.includes('/auth/login') ||
      original.url?.includes('/auth/register') ||
      original.url?.includes('/auth/logout')
    ) {
      if (original.url?.includes('/auth/refresh') || original.url?.includes('/auth/logout')) {
        processQueue(err, null);
        localStorage.removeItem('skorpluss_token');
        localStorage.removeItem('lastActivity');
        store.dispatch(logout());
        if (window.location.pathname !== '/login') {
          window.location.assign('/login');
        }
      }
      return Promise.reject(err);
    }

    if (err.response?.status === 401 && !original._retry) {
      if (isRefreshing) {
        return new Promise((resolve, reject) => {
          queue.push({ resolve, reject });
        })
          .then((token) => {
            original.headers.Authorization = `Bearer ${token}`;
            return api(original);
          })
          .catch((e) => Promise.reject(e));
      }

      original._retry = true;
      isRefreshing = true;

      try {
        const { data } = await api.post('/auth/refresh');
        store.dispatch(setToken(data.token));
        processQueue(null, data.token);
        original.headers.Authorization = `Bearer ${data.token}`;
        return api(original);
      } catch (refreshErr) {
        processQueue(refreshErr, null);
        // Hanya hapus sesi & redirect ke login jika server merespons 4xx/5xx, bukan saat jaringan putus
        if (refreshErr.response) {
          localStorage.removeItem('skorpluss_token');
          localStorage.removeItem('lastActivity');
          store.dispatch(logout());
          if (window.location.pathname !== '/login') {
            window.location.assign('/login');
          }
        }
        return Promise.reject(refreshErr);
      } finally {
        isRefreshing = false;
      }
    }
    return Promise.reject(err);
  }
);

export default api;
