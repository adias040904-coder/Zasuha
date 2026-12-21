import { renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { usePolling } from '@/hooks/use-polling';

describe('usePolling', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('вызывает обновление каждые 5 секунд, пока активно', () => {
        const reload = vi.fn();
        renderHook(() => usePolling(true, reload, 5000));

        vi.advanceTimersByTime(4999);
        expect(reload).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1);
        expect(reload).toHaveBeenCalledTimes(1);

        vi.advanceTimersByTime(10000);
        expect(reload).toHaveBeenCalledTimes(3);
    });

    it('останавливается, когда статус стал финальным', () => {
        const reload = vi.fn();
        const { rerender } = renderHook(
            ({ active }) => usePolling(active, reload, 5000),
            { initialProps: { active: true } },
        );

        vi.advanceTimersByTime(5000);
        expect(reload).toHaveBeenCalledTimes(1);

        rerender({ active: false });
        vi.advanceTimersByTime(30000);
        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('не опрашивает, если с самого начала неактивно', () => {
        const reload = vi.fn();
        renderHook(() => usePolling(false, reload, 5000));

        vi.advanceTimersByTime(60000);
        expect(reload).not.toHaveBeenCalled();
    });

    it('останавливается при уходе со страницы', () => {
        const reload = vi.fn();
        const { unmount } = renderHook(() => usePolling(true, reload, 5000));

        unmount();
        vi.advanceTimersByTime(30000);
        expect(reload).not.toHaveBeenCalled();
    });
});
