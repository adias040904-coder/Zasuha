import { cleanup, render } from '@testing-library/react';
import { cloneElement } from 'react';
import type { ReactElement } from 'react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import { IndexSeriesChart } from '@/components/analyses/index-series-chart';

// jsdom не считает размеры, а без них график не рисуется: задаём их напрямую
vi.mock('recharts', async (original) => ({
    ...(await original<typeof import('recharts')>()),
    ResponsiveContainer: ({
        children,
    }: {
        children: ReactElement<{ width: number; height: number }>;
    }) => cloneElement(children, { width: 600, height: 250 }),
}));

afterEach(cleanup);

it('рисует точки в цветах класса выбранного индекса', () => {
    const { container } = render(
        <IndexSeriesChart
            index="spi3"
            data={[
                { year: 2023, value: -1.2 },
                { year: 2024, value: null },
                { year: 2025, value: 0.4 },
            ]}
        />,
    );

    const fills = [...container.querySelectorAll('circle')].map((c) =>
        c.getAttribute('fill'),
    );
    expect(fills).toEqual(['#fd8d3c', '#41ab5d']);
    expect(container.textContent).toContain('−0.5 — граница засухи');
});
