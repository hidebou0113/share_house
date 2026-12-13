import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { admin, json, noContent, resident, stubApi } from '../test/fakeApi';
import { LineLinkPage } from './LineLinkPage';

const LINE_URL = 'https://access.line.me/dialog/bot/accountLink?linkToken=abc&nonce=xyz';

describe('LineLinkPage', () => {
    it('住人が連携するを押した場合、APIが返したLINEのURLを開くこと', async () => {
        const fetchMock = stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/resident/line-link': () => json(200, { data: { redirect_url: LINE_URL } }),
        });
        const openUrl = vi.fn();
        render(<LineLinkPage user={resident} linkToken="abc" openUrl={openUrl} />);

        fireEvent.click(screen.getByRole('button', { name: '連携する' }));

        await vi.waitFor(() => expect(openUrl).toHaveBeenCalledWith(LINE_URL));
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/resident/line-link',
            expect.objectContaining({ body: JSON.stringify({ link_token: 'abc' }) }),
        );
    });

    it('ページを開いただけの場合、APIを呼ばないこと', () => {
        const fetchMock = stubApi({});

        render(<LineLinkPage user={resident} linkToken="abc" openUrl={vi.fn()} />);

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('連携トークンが正しくない場合、LINEでやり直すよう表示すること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/resident/line-link': () => json(422, { errors: { link_token: ['invalid'] } }),
        });
        const openUrl = vi.fn();
        render(<LineLinkPage user={resident} linkToken="abc" openUrl={openUrl} />);

        fireEvent.click(screen.getByRole('button', { name: '連携する' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('新しいリンクを開いてください');
        expect(openUrl).not.toHaveBeenCalled();
    });

    it('URLに連携トークンがない場合、ボタンを出さずにやり直すよう表示すること', () => {
        render(<LineLinkPage user={resident} linkToken={undefined} openUrl={vi.fn()} />);

        expect(screen.getByRole('alert')).toHaveTextContent('新しいリンクを開いてください');
        expect(screen.queryByRole('button')).not.toBeInTheDocument();
    });

    it('管理者の場合、住人のアカウントでログインするよう表示すること', () => {
        render(<LineLinkPage user={admin} linkToken="abc" openUrl={vi.fn()} />);

        expect(screen.getByRole('status')).toHaveTextContent('住人のアカウントでログインし直してください');
        expect(screen.queryByRole('button')).not.toBeInTheDocument();
    });

    it('連携の説明の場合、いつでも解除できることを伝えること', () => {
        render(<LineLinkPage user={resident} linkToken="abc" openUrl={vi.fn()} />);

        expect(screen.getByText('連携は、アプリの設定画面からいつでも解除できます。')).toBeInTheDocument();
    });
});
