<?php

use App\Enums\AnalysisStatus;
use App\Models\Analysis;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('создаётся фабрикой со статусом pending и связью с пользователем', function () {
    $analysis = Analysis::factory()->create();

    expect($analysis->status)->toBe(AnalysisStatus::Pending)
        ->and($analysis->user)->toBeInstanceOf(User::class);
});

it('хранит координаты с точностью 4 знака и отдаёт числами', function () {
    $analysis = Analysis::factory()->create(['lat' => 54.8700, 'lon' => 69.1500, 'radius_km' => 12.5]);

    $fresh = $analysis->fresh();

    expect($fresh->lat)->toBe(54.87)
        ->and($fresh->lon)->toBe(69.15)
        ->and($fresh->radius_km)->toBe(12.5);
});

it('хранит результат расчёта в JSON-полях', function () {
    $analysis = Analysis::factory()->done()->create();

    $fresh = $analysis->fresh();

    expect($fresh->status)->toBe(AnalysisStatus::Done)
        ->and($fresh->class_share)->toHaveCount(5)
        ->and($fresh->series)->toBeArray()
        ->and($fresh->legend)->toHaveCount(5)
        ->and($fresh->baseline)->toBe('2001-2025')
        ->and($fresh->vhi_mean)->toBeFloat();
});

it('различает финальные статусы', function () {
    expect(AnalysisStatus::Pending->isFinal())->toBeFalse()
        ->and(AnalysisStatus::Running->isFinal())->toBeFalse()
        ->and(AnalysisStatus::Done->isFinal())->toBeTrue()
        ->and(AnalysisStatus::Failed->isFinal())->toBeTrue();
});

it('при удалении анализа удаляет его PNG', function () {
    Storage::fake('local');
    $analysis = Analysis::factory()->done()->create();
    Storage::disk('local')->put($analysis->image_path, 'png');
    Storage::disk('local')->put($analysis->layer_path, 'layer');

    $analysis->delete();

    Storage::disk('local')->assertMissing($analysis->image_path);
    Storage::disk('local')->assertMissing($analysis->layer_path);
    expect(Analysis::count())->toBe(0);
});

it('сохраняет анализ при удалении пользователя', function () {
    $analysis = Analysis::factory()->create();

    $analysis->user->delete();

    expect($analysis->fresh())->not->toBeNull()
        ->and($analysis->fresh()->user_id)->toBeNull();
});

it('хранит границы прямоугольной области числами', function () {
    $analysis = Analysis::factory()->done()->create()->fresh();

    expect($analysis->bounds)->toHaveKeys(['south', 'west', 'north', 'east'])
        ->and($analysis->bounds['south'])->toBeFloat()
        ->and($analysis->isRectangular())->toBeTrue()
        ->and(Analysis::factory()->done()->legacyCircle()->create()->isRectangular())->toBeFalse();
});
