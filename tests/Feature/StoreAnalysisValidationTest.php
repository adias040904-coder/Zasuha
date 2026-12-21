<?php

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-07-15 10:00:00');
    $this->user = User::factory()->create();
});

function validPayload(array $overrides = []): array
{
    return array_replace([
        'lat' => 54.87,
        'lon' => 69.15,
        'radius_km' => 10,
        'year' => 2025,
        'month' => 7,
        'series_from' => 2015,
        'title' => 'Тестовый округ',
    ], $overrides);
}

it('принимает корректные данные', function () {
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload())
        ->assertSessionHasNoErrors();

    expect(Analysis::count())->toBe(1);
});

it('отклоняет некорректное значение поля', function (string $field, mixed $value) {
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload([$field => $value]))
        ->assertSessionHasErrors($field);

    expect(Analysis::count())->toBe(0);
})->with([
    'широта ниже диапазона' => ['lat', 40.4],
    'широта выше диапазона' => ['lat', 55.6],
    'широта не число' => ['lat', 'abc'],
    'долгота ниже диапазона' => ['lon', 46.4],
    'долгота выше диапазона' => ['lon', 87.6],
    'радиус меньше 1' => ['radius_km', 0.5],
    'радиус больше 50' => ['radius_km', 51],
    'год раньше 2001' => ['year', 2000],
    'будущий год' => ['year', 2027],
    'год дробный' => ['year', 2025.5],
    'апрель' => ['month', 4],
    'октябрь' => ['month', 10],
    'динамика раньше 2001' => ['series_from', 2000],
    'динамика позже года запроса' => ['series_from', 2026],
    'слишком длинное название' => ['title', str_repeat('а', 256)],
]);

it('требует обязательные поля', function (string $field) {
    $payload = validPayload();
    unset($payload[$field]);

    $this->actingAs($this->user)
        ->post(route('analyses.store'), $payload)
        ->assertSessionHasErrors($field);
})->with(['lat', 'lon', 'radius_km', 'year', 'month']);

it('принимает граничные значения', function () {
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload([
            'lat' => 40.5, 'lon' => 87.5, 'radius_km' => 50, 'year' => 2001, 'month' => 5, 'series_from' => 2001,
        ]))
        ->assertSessionHasNoErrors();
});

it('не требует год динамики и название', function () {
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload(['series_from' => null, 'title' => null]))
        ->assertSessionHasNoErrors();

    expect(Analysis::first())->series_from->toBeNull()->title->toBeNull();
});

it('запрещает ещё не завершившийся месяц', function () {
    // Сейчас 15 июля 2026 года.
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload(['year' => 2026, 'month' => 7, 'series_from' => null]))
        ->assertSessionHasErrors(['month' => 'Месяц ещё не завершился — данных за него пока нет.']);

    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload(['year' => 2026, 'month' => 8, 'series_from' => null]))
        ->assertSessionHasErrors('month');
});

it('разрешает завершившийся месяц текущего года', function () {
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload(['year' => 2026, 'month' => 6, 'series_from' => null]))
        ->assertSessionHasNoErrors();
});

it('округляет координаты до 4 знаков', function () {
    $this->actingAs($this->user)
        ->post(route('analyses.store'), validPayload(['lat' => 54.870049, 'lon' => 69.150051]))
        ->assertSessionHasNoErrors();

    expect(Analysis::first())->lat->toBe(54.87)->lon->toBe(69.1501);
});

it('не пускает гостя', function () {
    $this->post(route('analyses.store'), validPayload())->assertRedirect(route('login'));

    expect(Analysis::count())->toBe(0);
});
