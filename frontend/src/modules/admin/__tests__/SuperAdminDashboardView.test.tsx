import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { SuperAdminDashboardView } from '../SuperAdminDashboardView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
  },
}));

describe('SuperAdminDashboardView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/admin/kpis') {
        return Promise.resolve({
          data: {
            success: true,
            data: { total_tenants: 1, total_users: 2, total_published_posts: 0, mrr: 0, arr: 0, total_ai_credits_used: 0, pending_tickets: 0, growth_rate: 0 },
          },
        });
      }
      if (url === '/admin/queue-jobs') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              { id: 'job-1', status: 'failed', error_message: 'Timeout API', post: { title: 'Post Gagal' }, company: { name: 'AwakAi' }, social_account: { account_name: 'IG Official' } },
            ],
          },
        });
      }
      if (url === '/admin/audit-logs') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              { id: 'log-1', action: 'brand.created', target_entity: 'brand', created_at: '2026-12-03T10:00:00Z', company: { name: 'AwakAi' }, actor: { name: 'Admin', email: 'admin@awakai.com' } },
            ],
          },
        });
      }
      if (url === '/admin/system-settings') {
        return Promise.resolve({
          data: {
            success: true,
            data: [{ key: 'maintenance_mode', value: { enabled: false }, description: 'Flag pemeliharaan' }],
          },
        });
      }
      if (url === '/admin/system/health') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              database: { status: 'healthy', latency_ms: 1, engine: 'pgsql' },
              redis: { status: 'healthy', latency_ms: 1, service: 'Redis' },
              storage: { status: 'healthy', driver: 's3' },
              workers: { status: 'operational', active_queues_count: 1, queues: ['publish-instagram'] },
              timestamp: '2026-12-03T10:00:00Z',
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    (api.post as any).mockResolvedValue({ data: { success: true, data: { id: 'job-1', status: 'queued' } } });
  });

  it('switches to Queue & Jobs, Audit Logs, and System Settings tabs and triggers retry', async () => {
    render(<SuperAdminDashboardView />);

    await waitFor(() => {
      expect(screen.getByText('Super Admin Control Plane')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /Queue & Jobs/i }));
    await waitFor(() => {
      expect(screen.getByText('Post Gagal')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /Retry Job/i }));
    await waitFor(() => {
      expect(api.post).toHaveBeenCalledWith('/admin/queue-jobs/job-1/retry');
    });

    fireEvent.click(screen.getByRole('button', { name: /Audit Logs/i }));
    await waitFor(() => {
      expect(screen.getByText('brand.created')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /System Settings/i }));
    await waitFor(() => {
      expect(screen.getByText('maintenance_mode')).toBeInTheDocument();
    });
  });
});
