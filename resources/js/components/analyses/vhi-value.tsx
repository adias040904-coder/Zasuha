import { vhiClass } from '@/lib/vhi';

/** Значение VHI с цветной точкой класса засухи. */
export function VhiValue({ value }: { value: number | null }) {
    const cls = vhiClass(value);

    if (!cls || value === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span
            className="inline-flex items-center gap-1.5 tabular-nums"
            title={cls.label}
        >
            <span
                className="size-2.5 rounded-full"
                style={{ backgroundColor: cls.color }}
            />
            {value.toFixed(1)}
        </span>
    );
}
