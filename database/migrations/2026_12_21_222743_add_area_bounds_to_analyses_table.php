<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Прямоугольная область анализа: границы и отдельная картинка слоя засухи.
     * У старых (круглых) анализов обе колонки пустые.
     */
    public function up(): void
    {
        Schema::table('analyses', function (Blueprint $table) {
            $table->jsonb('bounds')->nullable()->after('legend');
            $table->string('layer_path')->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('analyses', function (Blueprint $table) {
            $table->dropColumn(['bounds', 'layer_path']);
        });
    }
};
