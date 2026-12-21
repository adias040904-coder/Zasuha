<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();

            // Параметры запроса (координаты округлены до 4 знаков).
            $table->decimal('lat', 8, 4);
            $table->decimal('lon', 8, 4);
            $table->decimal('radius_km', 4, 1);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('series_from')->nullable();
            $table->string('baseline', 16);

            // Состояние расчёта.
            $table->string('status', 16)->default('pending')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error_message')->nullable();

            // Результат.
            $table->decimal('vhi_mean', 4, 1)->nullable();
            $table->jsonb('class_share')->nullable();
            $table->jsonb('series')->nullable();
            $table->jsonb('legend')->nullable();
            $table->string('image_path')->nullable();

            $table->timestamps();

            // Поиск готового результата с теми же параметрами.
            $table->index(['lat', 'lon', 'radius_km', 'year', 'month', 'series_from'], 'analyses_params_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analyses');
    }
};
