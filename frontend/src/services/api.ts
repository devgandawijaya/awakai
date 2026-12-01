import axios from 'axios';

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
  },
});

// Request Interceptor: Auto-inject Bearer Token & X-Company-ID header
api.interceptors.request.use((config) => {
  const token = localStorage.getItem('auth_token');
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  const activeCompanyId = localStorage.getItem('active_company_id');
  if (activeCompanyId) {
    config.headers['X-Company-ID'] = activeCompanyId;
  }

  return config;
});

// Response Interceptor: Handle unauthenticated redirects
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      localStorage.removeItem('auth_token');
      localStorage.removeItem('auth_companies');
      localStorage.removeItem('active_company_id');
      localStorage.removeItem('active_company');
      window.dispatchEvent(new Event('auth:unauthorized'));
    }
    return Promise.reject(error);
  }
);

export default api;
