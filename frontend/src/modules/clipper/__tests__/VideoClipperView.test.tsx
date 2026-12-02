import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { VideoClipperView } from '../VideoClipperView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
  },
}));

describe('VideoClipperView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/video-clipper/jobs') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 'job-1',
                source_type: 'authorized_url',
                source_filename: 'product-demo.mp4',
                source_url: 'https://cdn.example.com/product-demo.mp4',
                status: 'completed',
                progress_pct: 100,
                clip_count_target: 3,
                aspect_ratio: '9:16',
                transcript_text: 'Demo transcript',
                logs: [],
                error_message: null,
                created_at: new Date().toISOString(),
                clips: [
                  {
                    id: 'clip-1',
                    title: 'Viral Product Hook',
                    summary: 'High retention opener',
                    hook_text: 'Watch this!',
                    start_time_sec: 0,
                    end_time_sec: 20,
                    duration_sec: 20,
                    virality_score: 92,
                    aspect_ratio: '9:16',
                    subtitle_srt: '1\n00:00:00,000 --> 00:00:02,000\nWatch this!',
                    file_url: null,
                    thumbnail_url: null,
                    saved_media_asset_id: null,
                    status: 'ready',
                  },
                ],
              },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders completed clip jobs and allows switching to authorized URL import', async () => {
    render(<VideoClipperView />);
    expect(await screen.findByText('product-demo.mp4')).toBeInTheDocument();
    expect(screen.getByText('Viral Product Hook')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Import URL Terizin/i }));
    expect(screen.getByPlaceholderText(/https:\/\/cdn\.perusahaan\.com\/webinar\.mp4/i)).toBeInTheDocument();
  });
});
