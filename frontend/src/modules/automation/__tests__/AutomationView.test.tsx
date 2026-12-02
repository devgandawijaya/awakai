import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { AutomationView } from '../AutomationView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
  },
}));

describe('AutomationView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/automations') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 'auto-1',
                name: 'Daily LinkedIn Authority',
                brand_id: 'b-1',
                ai_agent_id: null,
                status: 'active',
                approval_mode: 'manual_approval',
                topics: ['AI Governance', 'SaaS Architecture'],
                categories: [],
                target_account_ids: ['acc-1'],
                frequency_type: 'daily',
                daily_limit: 2,
                timezone: 'Asia/Jakarta',
                monthly_credit_budget: 500,
                credits_spent_this_month: 20,
                last_run_at: null,
                next_run_at: null,
                executions_count: 3,
                brand: { id: 'b-1', name: 'AwakAi Brand' },
              },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders active automations and opens emergency stop dialog', async () => {
    render(<AutomationView />);
    expect(await screen.findByText('Daily LinkedIn Authority')).toBeInTheDocument();
    expect(screen.getByText('Manual Approval Queue')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Emergency Stop All/i }));
    expect(screen.getByRole('dialog')).toBeInTheDocument();
    expect(screen.getByText('Konfirmasi Emergency Stop')).toBeInTheDocument();
  });
});
