import { useEffect, useState } from 'react';
import { Notice } from './components/ui/Notice';
import { Section } from './components/ui/Section';

type HealthResponse = {
    status: 'ok';
};

type HealthRequestState =
    | { phase: 'loading' }
    | { phase: 'success'; data: HealthResponse }
    | { phase: 'error' };

function isHealthResponse(value: unknown): value is HealthResponse {
    return typeof value === 'object' && value !== null && 'status' in value && value.status === 'ok';
}

export default function ShareHouseApp() {
    const [healthState, setHealthState] = useState<HealthRequestState>({ phase: 'loading' });

    useEffect(() => {
        const controller = new AbortController();

        async function fetchHealthStatus() {
            try {
                const response = await fetch('/api/health', {
                    headers: {
                        Accept: 'application/json',
                    },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error('Health API returned an unsuccessful response.');
                }

                const data: unknown = await response.json();

                if (!isHealthResponse(data)) {
                    throw new Error('Health API returned an unexpected response.');
                }

                setHealthState({ phase: 'success', data });
            } catch {
                if (controller.signal.aborted) {
                    return;
                }

                setHealthState({ phase: 'error' });
            }
        }

        void fetchHealthStatus();

        return () => {
            controller.abort();
        };
    }, []);

    return (
        <main className="mx-auto flex min-h-screen w-full max-w-[960px] flex-col gap-10 px-4 py-12 lg:px-8">
            <header className="flex flex-col gap-2">
                <p className="text-[13px] font-medium text-text-secondary">Share House</p>
                <h1 className="text-2xl font-semibold text-text-primary">シェアハウス管理</h1>
                <p className="text-text-secondary">Laravelから配信したページ上で、Reactが正常に動作しています。</p>
            </header>

            <Section title="Laravel API">
                {healthState.phase === 'loading' && <Notice tone="info">APIの状態を確認しています…</Notice>}

                {healthState.phase === 'success' && (
                    <Notice tone="success">
                        status: <strong className="font-semibold">{healthState.data.status}</strong>
                    </Notice>
                )}

                {healthState.phase === 'error' && (
                    <Notice tone="danger">
                        APIの状態を取得できませんでした。時間をおいてページを再読み込みしてください。
                    </Notice>
                )}
            </Section>
        </main>
    );
}
