import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { AnalyticsDashboardView } from '../AnalyticsDashboardView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
  },
}));

describe('AnalyticsDashboardView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/brands') {
        return Promise.resolve({ data: { success: true, data: [{ id: 'b-1', name: 'AwakAi Brand' }] } });
      }
      if (url === '/analytics/overview') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              period: { start_date: '2026-11-01', end_date: '2026-12-01', days: 30 },
              totals: { reach: 12000, impressions: 18000, views: 5000, interactions: 800, likes: 600, comments: 120, shares: 80, engagement_rate: 6.5, published_posts: 4 },
              growth_percentage: { reach: 10, impressions: 12, views: 5, interactions: 8, engagement_rate: 1.2 },
              has_real_data: true,
            },
          },
        });
      }
      if (url === '/analytics/accounts') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              { social_account_id: 'acc-1', account_name: 'AwakAi IG', username: 'awakai.id', platform: 'instagram', followers: 4200, follower_growth: 120, reach: 9000, impressions: 14000, views: 3000, interactions: 600, saves: 95, clicks: 44, watch_time_seconds: 180 },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    (api.post as any).mockResolvedValue({
      data: {
        success: true,
        data: {
          has_real_data: true,
          insights: {
            summary: 'Performa Instagram tumbuh konsisten dalam 30 hari terakhir.',
            key_findings: ['Engagement rate 6.5% melampaui rata-rata.'],
            recommendations: ['Pertahankan jadwal pagi hari.'],
            data_limitations: 'Data LinkedIn clicks belum tersedia.',
          },
        },
      },
    });
  });

  it('renders account comparison, generates AI insights, and opens real PDF/XLSX export modal', async () => {
    render(<AnalyticsDashboardView />);

    await waitFor(() => {
      expect(screen.getByText('AwakAi IG')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /Analisis AI/i }));

    await waitFor(() => {
      expect(screen.getByText(/Performa Instagram tumbuh konsisten/i)).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /Ekspor Laporan/i }));

    await waitFor(() => {
      expect(screen.getByText(/Dokumen PDF \(\.pdf\)/i)).toBeInTheDocument();
      expect(screen.getByText(/Excel Workbook \(\.xlsx\)/i)).toBeInTheDocument();
    });
  });
});
