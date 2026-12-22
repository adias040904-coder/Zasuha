<?php

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Models\Analysis;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Analysis>
 */
class AnalysisFactory extends Factory
{
    public const LEGEND = [
        ['class' => 1, 'vhi' => '< 10', 'label' => 'экстремальная засуха', 'color' => '#8b0000'],
        ['class' => 2, 'vhi' => '10–20', 'label' => 'сильная засуха', 'color' => '#e31a1c'],
        ['class' => 3, 'vhi' => '20–30', 'label' => 'умеренная засуха', 'color' => '#fd8d3c'],
        ['class' => 4, 'vhi' => '30–40', 'label' => 'слабая засуха', 'color' => '#fed976'],
        ['class' => 5, 'vhi' => '≥ 40', 'label' => 'засухи нет', 'color' => '#41ab5d'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => null,
            'lat' => round(fake()->randomFloat(4, 50, 55), 4),
            'lon' => round(fake()->randomFloat(4, 60, 80), 4),
            'radius_km' => 10,
            'year' => 2025,
            'month' => 7,
            'series_from' => null,
            'baseline' => '2001-2025',
            'status' => AnalysisStatus::Pending,
        ];
    }

    public function running(): static
    {
        return $this->state(fn () => [
            'status' => AnalysisStatus::Running,
            'started_at' => now(),
        ]);
    }

    private const INDICES = ['vci' => 30.1, 'tci' => 24.7, 'spi3' => -1.2, 'sei' => -0.85, 'smci' => 12.0, 'cdi' => -1.4];

    public function done(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AnalysisStatus::Done,
            'series_from' => 2020,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'vhi_mean' => 27.4,
            'class_share' => [
                'экстремальная засуха' => 5.0,
                'сильная засуха' => 15.0,
                'умеренная засуха' => 40.0,
                'слабая засуха' => 25.0,
                'засухи нет' => 15.0,
            ],
            'series' => [
                ['year' => 2020, 'vhi' => 45.2],
                ['year' => 2021, 'vhi' => 31.0],
                ['year' => 2022, 'vhi' => null],
                ['year' => 2023, 'vhi' => 38.5],
                ['year' => 2024, 'vhi' => 52.1],
                ['year' => 2025, 'vhi' => 27.4],
            ],
            'legend' => self::LEGEND,
            'bounds' => ['south' => 54.809709, 'west' => 68.99389, 'north' => 54.930291, 'east' => 69.30611],
            'image_path' => 'analyses/'.($n = fake()->unique()->numberBetween(1, 1_000_000)).'.png',
            'layer_path' => "analyses/{$n}-layer.png",
            'vci_layer_path' => "analyses/{$n}-vci.png",
            'tci_layer_path' => "analyses/{$n}-tci.png",
            'indices' => self::INDICES,
            'index_series' => array_map(fn (int $year) => ['year' => $year, ...self::INDICES], range(2020, 2025)),
        ]);
    }

    /** Анализ, посчитанный по кругу до появления прямоугольной области: без границ и слоя. */
    public function legacyCircle(): static
    {
        return $this->withoutIndices()->state(fn () => ['bounds' => null, 'layer_path' => null]);
    }

    /** Анализ, посчитанный до появления индексов: только VHI. */
    public function withoutIndices(): static
    {
        return $this->state(fn () => [
            'indices' => null, 'index_series' => null, 'vci_layer_path' => null, 'tci_layer_path' => null,
        ]);
    }

    public function failed(string $message = 'Ошибка расчёта'): static
    {
        return $this->state(fn () => [
            'status' => AnalysisStatus::Failed,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'error_message' => $message,
        ]);
    }
}
