<?php

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->analysis = Analysis::factory()->done()->create();
    Storage::disk('local')->put($this->analysis->image_path, "\x89PNG\r\n\x1a\ndata");
    Storage::disk('local')->put($this->analysis->layer_path, "\x89PNG\r\n\x1a\nlayer");
});

it('отдаёт слой засухи авторизованному пользователю', function () {
    $response = $this->actingAs($this->user)->get(route('analyses.layer', $this->analysis));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->streamedContent())->toBe("\x89PNG\r\n\x1a\nlayer");
});

it('не отдаёт слой гостю', function () {
    $this->get(route('analyses.layer', $this->analysis))->assertRedirect(route('login'));
});

it('возвращает 404 для слоя старого круглого анализа', function () {
    $legacy = Analysis::factory()->done()->legacyCircle()->create();

    $this->actingAs($this->user)->get(route('analyses.layer', $legacy))->assertNotFound();
});

it('отдаёт PNG авторизованному пользователю', function () {
    $response = $this->actingAs($this->user)->get(route('analyses.image', $this->analysis));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline');
});

it('отдаёт PNG вложением для скачивания', function () {
    $response = $this->actingAs($this->user)->get(route('analyses.image', [$this->analysis, 'download' => 1]));

    $response->assertOk()->assertDownload("vhi-{$this->analysis->id}-2025-07.png");
});

it('не отдаёт PNG гостю', function () {
    $this->get(route('analyses.image', $this->analysis))->assertRedirect(route('login'));
});

it('возвращает 404, если картинки нет', function () {
    $pending = Analysis::factory()->create();

    $this->actingAs($this->user)->get(route('analyses.image', $pending))->assertNotFound();
});

it('удаляет анализ вместе с PNG', function () {
    $this->actingAs($this->user)
        ->delete(route('analyses.destroy', $this->analysis))
        ->assertRedirect(route('analyses.index'));

    expect(Analysis::count())->toBe(0);
    Storage::disk('local')->assertMissing($this->analysis->image_path);
    Storage::disk('local')->assertMissing($this->analysis->layer_path);
});

it('разрешает удалить анализ коллеги', function () {
    $this->actingAs(User::factory()->create())
        ->delete(route('analyses.destroy', $this->analysis))
        ->assertRedirect(route('analyses.index'));

    expect(Analysis::count())->toBe(0);
});

it('не даёт гостю удалить анализ', function () {
    $this->delete(route('analyses.destroy', $this->analysis))->assertRedirect(route('login'));

    expect(Analysis::count())->toBe(1);
});

it('не открывает закрытый диск по служебному маршруту storage', function () {
    Storage::fake('local');
    Storage::disk('local')->put('analyses/1.png', 'png');

    expect(collect(Route::getRoutes()->getRoutes())->map->uri())->not->toContain('storage/{path}');
});

it('отдаёт слои VCI и TCI только авторизованному пользователю', function (string $index) {
    Storage::disk('local')->put($this->analysis->{"{$index}_layer_path"}, "\x89PNG\r\n\x1a\n{$index}");
    $url = route('analyses.layer', [$this->analysis, $index]);

    $this->get($url)->assertRedirect(route('login'));
    expect($this->actingAs($this->user)->get($url)->assertOk()->streamedContent())->toEndWith($index);
})->with(['vci', 'tci']);

it('не отдаёт неизвестный слой', function () {
    $this->actingAs($this->user)->get("/analyses/{$this->analysis->id}/layer/secret")->assertNotFound();
});

it('удаляет вместе с анализом все его картинки', function () {
    Storage::disk('local')->put($this->analysis->vci_layer_path, 'x');
    Storage::disk('local')->put($this->analysis->tci_layer_path, 'x');

    $this->actingAs($this->user)->delete(route('analyses.destroy', $this->analysis));

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});
