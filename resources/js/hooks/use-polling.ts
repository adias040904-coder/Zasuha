import { useEffect, useRef } from 'react';

/** Вызывает onTick каждые intervalMs, пока active; останавливается при active=false и размонтировании. */
export function usePolling(
    active: boolean,
    onTick: () => void,
    intervalMs = 5000,
): void {
    const tick = useRef(onTick);

    useEffect(() => {
        tick.current = onTick;
    });

    useEffect(() => {
        if (!active) {
            return;
        }

        const id = setInterval(() => tick.current(), intervalMs);

        return () => clearInterval(id);
    }, [active, intervalMs]);
}
