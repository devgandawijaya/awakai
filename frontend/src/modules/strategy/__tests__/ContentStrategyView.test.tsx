import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen } from '@testing-library/react';
import { ContentStrategyView } from '../ContentStrategyView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
  },
}));

describe('ContentStrategyView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/strategy') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 'strat-1',
                title: 'Weekly Growth Plan',
                period_type: 'weekly',
                period_start: '2026-12-01',
                period_end: '2026-12-07',
                goals: ['Lead gen'],
                topic_recommendations: [{ topic: 'Workflow Demo', rationale: 'Strong retention', basis: 'observed_data' }],
                keyword_recommendations: ['#AwakAi'],
                content_gaps: [{ gap: 'Short video', opportunity: '9:16 Reels' }],
                performance_evaluation: { summary: 'Steady baseline', assumptions: ['2 posts/week'] },
                ai_recommendations: ['Publish 9:16 clips'],
                items: [
                  {
                    id: 'item-1',
                    planned_date: '2026-12-02',
                    platform_code: 'instagram',
                    content_format: 'carousel',
                    topic: '5 Automation Tips',
                    keywords: ['#SaaS'],
                    brief: 'Carousel breakdown',
                    status: 'planned',
                    content_post_id: null,
                  },
                ],
                brand: { id: 'b-1', name: 'AwakAi Brand' },
              },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders generated strategy plan with planned items', async () => {
    render(<ContentStrategyView />);
    expect(await screen.findByText('Weekly Growth Plan')).toBeInTheDocument();
    expect(screen.getByText('5 Automation Tips')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Jadikan Draft/i })).toBeInTheDocument();
  });
});
