import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { AIProvidersAndAgentsView } from '../AIProvidersAndAgentsView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('AIProvidersAndAgentsView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/ai/providers') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 'prov-1',
                provider_name: 'anthropic',
                label: 'Claude Production',
                api_key_masked: 'sk-ant...8899',
                default_model_code: 'claude-3-5-sonnet-latest',
                is_active: true,
                is_default: true,
                fallback_provider_id: null,
                connection_status: 'connected',
                last_tested_at: null,
                last_error_message: null,
              },
            ],
          },
        });
      }
      if (url === '/ai/agents') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 'ag-1',
                name: 'Brand Copywriter',
                role_type: 'copywriter',
                brand_id: null,
                company_ai_provider_id: 'prov-1',
                model_code: 'claude-3-5-sonnet-latest',
                system_instructions: 'Write engaging green SaaS copy.',
                prompt_template: null,
                language: 'id',
                brand_voice: null,
                responsibilities: ['Hooks', 'CTA'],
                output_format: 'structured_json',
                temperature: 0.7,
                is_active: true,
              },
            ],
          },
        });
      }
      if (url === '/brands') {
        return Promise.resolve({ data: { success: true, data: [] } });
      }
      return Promise.resolve({
        data: {
          success: true,
          data: {
            logs: { data: [] },
            summary: { total_prompt_tokens: 100, total_completion_tokens: 50, total_credits: 0, total_estimated_cost_usd: 0.0012 },
          },
        },
      });
    });
  });

  it('renders masked BYOK providers and allows switching to AI Agents tab', async () => {
    render(<AIProvidersAndAgentsView />);
    expect(await screen.findByText('Claude Production')).toBeInTheDocument();
    expect(screen.getByText('sk-ant...8899')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /AI Agents \(1\)/i }));
    await waitFor(() => {
      expect(screen.getByText('Brand Copywriter')).toBeInTheDocument();
    });
  });
});
