<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Параметры нового анализа. Диапазоны — из spec analysis-interface.
 */
class StoreAnalysisRequest extends FormRequest
{
    public const LAT_MIN = 40.5;

    public const LAT_MAX = 55.5;

    public const LON_MIN = 46.5;

    public const LON_MAX = 87.5;

    public const RADIUS_MIN = 1;

    public const RADIUS_MAX = 50;

    public const YEAR_MIN = 2001;

    public const MONTH_MIN = 5;

    public const MONTH_MAX = 9;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // Координаты храним и сравниваем с точностью 4 знака (~11 м).
        $this->merge(array_filter([
            'lat' => is_numeric($this->input('lat')) ? round((float) $this->input('lat'), 4) : null,
            'lon' => is_numeric($this->input('lon')) ? round((float) $this->input('lon'), 4) : null,
            'radius_km' => is_numeric($this->input('radius_km')) ? round((float) $this->input('radius_km'), 1) : null,
            'title' => is_string($this->input('title')) ? (trim($this->input('title')) ?: null) : null,
        ], fn ($value) => $value !== null) + ['title' => null]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $year = is_numeric($this->input('year')) ? (int) $this->input('year') : now()->year;

        return [
            'lat' => ['required', 'numeric', 'between:'.self::LAT_MIN.','.self::LAT_MAX],
            'lon' => ['required', 'numeric', 'between:'.self::LON_MIN.','.self::LON_MAX],
            'radius_km' => ['required', 'numeric', 'between:'.self::RADIUS_MIN.','.self::RADIUS_MAX],
            'year' => ['required', 'integer', 'between:'.self::YEAR_MIN.','.now()->year],
            'month' => ['required', 'integer', 'between:'.self::MONTH_MIN.','.self::MONTH_MAX],
            'series_from' => ['nullable', 'integer', 'min:'.self::YEAR_MIN, 'max:'.$year],
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['year', 'month'])) {
                    return;
                }

                $year = (int) $this->input('year');
                $month = (int) $this->input('month');

                if ($year === now()->year && $month >= now()->month) {
                    $validator->errors()->add('month', 'Месяц ещё не завершился — данных за него пока нет.');
                }
            },
        ];
    }

    /**
     * Проверенные параметры анализа с точными типами.
     *
     * @return array{lat: float, lon: float, radius_km: float, year: int, month: int, series_from: int|null, title: string|null}
     */
    public function analysisParams(): array
    {
        $data = $this->validated();

        return [
            'lat' => (float) $data['lat'],
            'lon' => (float) $data['lon'],
            'radius_km' => (float) $data['radius_km'],
            'year' => (int) $data['year'],
            'month' => (int) $data['month'],
            'series_from' => isset($data['series_from']) ? (int) $data['series_from'] : null,
            'title' => isset($data['title']) ? (string) $data['title'] : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'Заполните поле «:attribute».',
            'numeric' => 'Поле «:attribute» должно быть числом.',
            'integer' => 'Поле «:attribute» должно быть целым числом.',
            'between' => 'Поле «:attribute» должно быть от :min до :max.',
            'series_from.min' => 'Динамика доступна с :min года.',
            'series_from.max' => 'Год начала динамики не может быть позже года анализа.',
            'month.between' => 'VHI считается только для мая–сентября.',
            'title.max' => 'Название не длиннее :max символов.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'lat' => 'Широта',
            'lon' => 'Долгота',
            'radius_km' => 'Полуширина области, км',
            'year' => 'Год',
            'month' => 'Месяц',
            'series_from' => 'Динамика с года',
            'title' => 'Название',
        ];
    }
}
