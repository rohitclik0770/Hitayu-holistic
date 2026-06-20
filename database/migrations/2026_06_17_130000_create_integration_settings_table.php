<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_key')->index();
            $table->string('provider_name');
            $table->string('provider_description')->nullable();
            $table->string('provider_icon')->default('ti ti-plug-connected');
            $table->string('setting_key');
            $table->string('label');
            $table->string('env_key')->nullable();
            $table->text('value')->nullable();
            $table->boolean('is_required')->default(true);
            $table->boolean('is_secret')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['provider_key', 'setting_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_settings');
    }
};
