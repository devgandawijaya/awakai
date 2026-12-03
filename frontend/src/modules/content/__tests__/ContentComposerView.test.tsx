import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { ContentComposerView } from '../ContentComposerView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('ContentComposerView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/brands') {
        return Promise.resolve({ data: { success: true, data: [{ id: 'b-1', name: 'AwakAi Brand' }] } });
      }
      if (url === '/content/categories') {
        return Promise.resolve({ data: { success: true, data: [{ id: 'cat-1', name: 'Edukasi' }] } });
      }
      if (url === '/content/tags') {
        return Promise.resolve({ data: { success: true, data: [{ id: 'tag-1', name: 'TipsAI' }] } });
      }
      if (url === '/content/templates') {
        return Promise.resolve({
          data: {
            success: true,
            data: [{ id: 'tpl-1', title: 'Promo Mingguan', template_body: 'Gunakan kode PROMO10 sekarang!', default_hashtags: ['#Promo'] }],
          },
        });
      }
      if (url.startsWith('/content/posts')) {
        return Promise.resolve({ data: { success: true, data: [] } });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('loads categories, tags, and opens ConfirmDialog on publish instead of native confirm', async () => {
    render(<ContentComposerView />);

    await waitFor(() => {
      expect(screen.getByText('Edukasi')).toBeInTheDocument();
      expect(screen.getByText('TipsAI')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /Terbitkan Sekarang/i }));

    await waitFor(() => {
      expect(screen.getByText('Terbitkan Konten Sekarang?')).toBeInTheDocument();
    });
  });
});
