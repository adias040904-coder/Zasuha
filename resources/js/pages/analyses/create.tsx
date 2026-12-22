import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { PointPickerMap } from '@/components/analyses/point-picker-map';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { areaSizeLabel, parsePoint, parseRadiusKm } from '@/lib/geo';
import { cn } from '@/lib/utils';
import { seasonMonths } from '@/lib/indices';
import type { SeasonLimits } from '@/lib/indices';
import { create, index, store } from '@/routes/analyses';

type Defaults = {
    lat: number | null;
    lon: number | null;
    radius_km: number;
    year: number;
    month: number;
    series_from: number | null;
    title: string | null;
};

type Limits = {
    latMin: number;
    latMax: number;
    lonMin: number;
    lonMax: number;
    radiusMin: number;
    radiusMax: number;
    minYear: number;
    maxYear: number;
    currentMonth: number;
} & SeasonLimits;

type Props = { defaults: Defaults; limits: Limits };

type FormData = {
    lat: string;
    lon: string;
    radius_km: string;
    year: string;
    month: string;
    series_from: string;
    title: string;
};

const asText = (value: number | string | null) =>
    value === null ? '' : String(value);

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30';

function Field({
    id,
    label,
    hint,
    error,
    children,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && (
                <p className="text-xs text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} />
        </div>
    );
}

export default function AnalysesCreate({ defaults, limits }: Props) {
    const form = useForm<FormData>({
        lat: asText(defaults.lat),
        lon: asText(defaults.lon),
        radius_km: asText(defaults.radius_km),
        year: asText(defaults.year),
        month: asText(defaults.month),
        series_from: asText(defaults.series_from),
        title: asText(defaults.title),
    });
    const { data, setData, errors, processing } = form;
    const radiusKm = parseRadiusKm(data.radius_km);
    const months = seasonMonths(data.lat, limits);

    // Сезон зависит от широты: месяц вне нового сезона заменяем ближайшим доступным.
    const withSeason = (next: FormData): FormData => {
        const allowed = seasonMonths(next.lat, limits).map((m) => m.value);
        const month = Math.min(
            Math.max(Number(next.month), allowed[0]),
            allowed[allowed.length - 1],
        );

        return { ...next, month: String(month) };
    };
    const allErrors = errors as Partial<
        Record<keyof FormData | 'limit', string>
    >;

    const years = Array.from(
        { length: limits.maxYear - limits.minYear + 1 },
        (_, i) => limits.maxYear - i,
    );
    const isCurrentYear = Number(data.year) === limits.maxYear;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Новый анализ" />
            <div className="grid items-start gap-6 p-4 xl:grid-cols-[minmax(0,34rem)_minmax(0,1fr)]">
                <form onSubmit={submit} className="grid gap-6" noValidate>
                    <div>
                        <h1 className="text-xl font-semibold">Новый анализ</h1>
                        <p className="text-sm text-muted-foreground">
                            Индекс засухи VHI в прямоугольной области вокруг
                            точки за выбранный месяц вегетационного сезона.
                        </p>
                    </div>

                    <fieldset className="grid gap-4 sm:grid-cols-3">
                        <legend className="sr-only">Место</legend>
                        <Field
                            id="lat"
                            label="Широта"
                            hint={`${limits.latMin} … ${limits.latMax}`}
                            error={errors.lat}
                        >
                            <Input
                                id="lat"
                                inputMode="decimal"
                                placeholder="например, 54.87"
                                value={data.lat}
                                onChange={(e) =>
                                    setData(
                                        withSeason({
                                            ...data,
                                            lat: e.target.value.replace(
                                                ',',
                                                '.',
                                            ),
                                        }),
                                    )
                                }
                                aria-invalid={!!errors.lat}
                                autoFocus={defaults.lat === null}
                            />
                        </Field>
                        <Field
                            id="lon"
                            label="Долгота"
                            hint={`${limits.lonMin} … ${limits.lonMax}`}
                            error={errors.lon}
                        >
                            <Input
                                id="lon"
                                inputMode="decimal"
                                placeholder="например, 69.15"
                                value={data.lon}
                                onChange={(e) =>
                                    setData(
                                        'lon',
                                        e.target.value.replace(',', '.'),
                                    )
                                }
                                aria-invalid={!!errors.lon}
                            />
                        </Field>
                        <Field
                            id="radius_km"
                            label="Полуширина, км"
                            hint={
                                radiusKm === null
                                    ? `${limits.radiusMin} … ${limits.radiusMax}`
                                    : `область ${areaSizeLabel(radiusKm)}`
                            }
                            error={errors.radius_km}
                        >
                            <Input
                                id="radius_km"
                                inputMode="decimal"
                                value={data.radius_km}
                                onChange={(e) =>
                                    setData(
                                        'radius_km',
                                        e.target.value.replace(',', '.'),
                                    )
                                }
                                aria-invalid={!!errors.radius_km}
                            />
                        </Field>
                    </fieldset>

                    <fieldset className="grid gap-4 sm:grid-cols-3">
                        <legend className="sr-only">Период</legend>
                        <Field id="month" label="Месяц" error={errors.month}>
                            <select
                                id="month"
                                className={selectClass}
                                value={data.month}
                                onChange={(e) =>
                                    setData('month', e.target.value)
                                }
                                aria-invalid={!!errors.month}
                            >
                                {months.map((m) => (
                                    <option
                                        key={m.value}
                                        value={m.value}
                                        disabled={
                                            isCurrentYear &&
                                            m.value >= limits.currentMonth
                                        }
                                    >
                                        {m.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field id="year" label="Год" error={errors.year}>
                            <select
                                id="year"
                                className={selectClass}
                                value={data.year}
                                onChange={(e) =>
                                    setData('year', e.target.value)
                                }
                                aria-invalid={!!errors.year}
                            >
                                {years.map((y) => (
                                    <option key={y} value={y}>
                                        {y}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            id="series_from"
                            label="Динамика с года"
                            hint="необязательно"
                            error={errors.series_from}
                        >
                            <select
                                id="series_from"
                                className={selectClass}
                                value={data.series_from}
                                onChange={(e) =>
                                    setData('series_from', e.target.value)
                                }
                                aria-invalid={!!errors.series_from}
                            >
                                <option value="">без динамики</option>
                                {years
                                    .filter((y) => y <= Number(data.year))
                                    .map((y) => (
                                        <option key={y} value={y}>
                                            {y}
                                        </option>
                                    ))}
                            </select>
                        </Field>
                    </fieldset>

                    <Field
                        id="title"
                        label="Название или комментарий"
                        hint="необязательно"
                        error={errors.title}
                    >
                        <Input
                            id="title"
                            maxLength={255}
                            placeholder="Например: поле у Петропавловска"
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            aria-invalid={!!errors.title}
                        />
                    </Field>

                    {allErrors.limit && (
                        <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                            {allErrors.limit}
                        </p>
                    )}

                    <div className="flex items-center gap-3">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Рассчитать
                        </Button>
                        <p className={cn('text-xs text-muted-foreground')}>
                            Обычно расчёт занимает 10–60 секунд.
                        </p>
                    </div>
                </form>
                <PointPickerMap
                    point={parsePoint(data.lat, data.lon)}
                    radiusKm={radiusKm}
                    bounds={limits}
                    onPick={(fields) =>
                        setData((current) =>
                            withSeason({ ...current, ...fields }),
                        )
                    }
                />
            </div>
        </>
    );
}

AnalysesCreate.layout = {
    breadcrumbs: [
        { title: 'Анализы', href: index() },
        { title: 'Новый анализ', href: create() },
    ],
};
