<?php

use App\Enums\AnalysisStatus;
use App\Jobs\RunVhiAnalysis;
use App\Models\Analysis;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    Storage::fake('local');
    $this->travelTo('2026-07-15 10:00:00');
    $this->user = User::factory()->create();
    RateLimiter::clear("analyses:{$this->user->id}");
});

function params(array $overrides = []): array
{
    return array_replace([
        'lat' => 54.87, 'lon' => 69.15, 'radius_km' => 10, 'year' => 2025, 'month' => 7, 'series_from' => 2015,
    ], $overrides);
}

it('создаёт анализ в очереди и ведёт на его страницу', function () {
    $response = $this->actingAs($this->user)->post(route('analyses.store'), params(['title' => 'Округ']));

    $analysis = Analysis::sole();
    $response->assertRedirect(route('analyses.show', $analysis));

    expect($analysis->status)->toBe(AnalysisStatus::Pending)
        ->and($analysis->user_id)->toBe($this->user->id)
        ->and($analysis->title)->toBe('Округ')
        ->and($analysis->baseline)->toBe('2001-2025');

    Queue::assertPushed(RunVhiAnalysis::class, 1);
    Queue::assertPushed(fn (RunVhiAnalysis $job) => $job->analysis->is($analysis));
});

it('переиспользует готовый результат с теми же параметрами', function () {
    $done = Analysis::factory()->done()->create(params());

    $this->actingAs($this->user)
        ->post(route('analyses.store'), params(['title' => 'Другое название']))
        ->assertRedirect(route('analyses.show', $done));

    expect(Analysis::count())->toBe(1);
    Queue::assertNothingPushed();
});

it('переиспользует результат с пустым годом динамики', function () {
    $done = Analysis::factory()->done()->create(params(['series_from' => null]));

    $this->actingAs($this->user)
        ->post(route('analyses.store'), params(['series_from' => null]))
        ->assertRedirect(route('analyses.show', $done));

    Queue::assertNothingPushed();
});

it('не переиспользует результат с другими параметрами', function (array $diff) {
    Analysis::factory()->done()->create(params());

    $this->actingAs($this->user)->post(route('analyses.store'), params($diff));

    expect(Analysis::count())->toBe(2);
    Queue::assertPushed(RunVhiAnalysis::class, 1);
})->with([
    'радиус' => [['radius_km' => 11]],
    'месяц' => [['month' => 8]],
    'год динамики' => [['series_from' => 2016]],
    'без динамики' => [['series_from' => null]],
    'широта' => [['lat' => 54.8701]],
]);

it('не переиспользует результат с другой нормой', function () {
    Analysis::factory()->done()->create(params(['baseline' => '2001-2020']));

    $this->actingAs($this->user)->post(route('analyses.store'), params());

    expect(Analysis::count())->toBe(2);
});

it('не переиспользует анализ с ошибкой или в процессе', function (string $state) {
    Analysis::factory()->{$state}()->create(params());

    $this->actingAs($this->user)->post(route('analyses.store'), params());

    expect(Analysis::count())->toBe(2);
    Queue::assertPushed(RunVhiAnalysis::class, 1);
})->with(['failed', 'running']);

it('ограничивает 10 новыми расчётами в час на пользователя', function () {
    foreach (range(1, 10) as $i) {
        $this->actingAs($this->user)->post(route('analyses.store'), params(['radius_km' => $i]))
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($this->user)
        ->post(route('analyses.store'), params(['radius_km' => 20]))
        ->assertSessionHasErrors('limit');

    expect(Analysis::count())->toBe(10);

    // Лимит личный: другой пользователь может запускать расчёты.
    $this->actingAs(User::factory()->create())
        ->post(route('analyses.store'), params(['radius_km' => 20]))
        ->assertSessionHasNoErrors();

    // Через час лимит сбрасывается.
    $this->travel(61)->minutes();
    $this->actingAs($this->user)
        ->post(route('analyses.store'), params(['radius_km' => 21]))
        ->assertSessionHasNoErrors();
});

it('не тратит лимит на переиспользование готового результата', function () {
    $done = Analysis::factory()->done()->create(params());

    foreach (range(1, 12) as $i) {
        $this->actingAs($this->user)->post(route('analyses.store'), params())
            ->assertRedirect(route('analyses.show', $done));
    }

    $this->actingAs($this->user)
        ->post(route('analyses.store'), params(['radius_km' => 5]))
        ->assertSessionHasNoErrors();
});

it('не переиспользует старый анализ, посчитанный по кругу', function () {
    Analysis::factory()->done()->legacyCircle()->create(params());

    $this->actingAs($this->user)
        ->post(route('analyses.store'), params())
        ->assertRedirect();

    expect(Analysis::count())->toBe(2);
    Queue::assertPushed(RunVhiAnalysis::class);
});

it('показывает список анализов всех пользователей, новые сверху', function () {
    $old = Analysis::factory()->create(['created_at' => now()->subDay()]);
    $new = Analysis::factory()->done()->create(['created_at' => now()]);

    $this->actingAs($this->user)
        ->get(route('analyses.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('analyses/index')
            ->has('analyses.data', 2)
            ->where('analyses.data.0.id', $new->id)
            ->where('analyses.data.1.id', $old->id)
            ->where('analyses.data.0.vhi_mean', 27.4)
            ->where('analyses.data.0.status', 'done'));
});

it('разбивает список на страницы по 25', function () {
    Analysis::factory()->count(30)->create();

    $this->actingAs($this->user)
        ->get(route('analyses.index'))
        ->assertInertia(fn (Assert $page) => $page->has('analyses.data', 25));
});

it('открывает форму с параметрами по умолчанию', function () {
    $this->actingAs($this->user)
        ->get(route('analyses.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('analyses/create')
            ->where('defaults.radius_km', 10)
            ->where('limits.maxYear', 2026)
            ->where('limits.currentMonth', 7));
});

it('заполняет форму параметрами прошлого анализа для повтора', function () {
    $failed = Analysis::factory()->failed()->create(params(['title' => 'Старый']));

    $this->actingAs($this->user)
        ->get(route('analyses.create', ['from' => $failed->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('defaults.lat', 54.87)
            ->where('defaults.lon', 69.15)
            ->where('defaults.month', 7)
            ->where('defaults.series_from', 2015)
            ->where('defaults.title', 'Старый'));
});

it('показывает страницу результата', function () {
    $analysis = Analysis::factory()->done()->create();

    $this->actingAs($this->user)
        ->get(route('analyses.show', $analysis))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('analyses/show')
            ->where('analysis.id', $analysis->id)
            ->where('analysis.status', 'done')
            ->where('analysis.vhi_mean', 27.4)
            ->has('analysis.class_share', 5)
            ->has('analysis.series', 6)
            ->where('analysis.image_url', route('analyses.image', $analysis))
            ->where('analysis.layer_url', route('analyses.layer', $analysis))
            ->where('analysis.bounds', $analysis->bounds));
});

it('для старого круглого анализа не передаёт слой и границы', function () {
    $analysis = Analysis::factory()->done()->legacyCircle()->create();

    $this->actingAs($this->user)
        ->get(route('analyses.show', $analysis))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysis.layer_url', null)
            ->where('analysis.bounds', null)
            ->where('analysis.image_url', route('analyses.image', $analysis)));
});

it('не раскрывает путь к файлу на странице результата', function () {
    $analysis = Analysis::factory()->done()->create();

    $this->actingAs($this->user)
        ->get(route('analyses.show', $analysis))
        ->assertInertia(fn (Assert $page) => $page->missing('analysis.image_path')->missing('analysis.layer_path'));
});

it('не пускает гостя на страницы анализов', function (string $route) {
    $analysis = Analysis::factory()->done()->create();

    $this->get(route($route, $analysis))->assertRedirect(route('login'));
})->with(['analyses.show', 'analyses.image']);
