<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bl_oauth_clients', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('name');
            $table->string('secret')->nullable();
            $table->json('redirect_uris');
            $table->json('grant_types');
            $table->string('user_id')->nullable();
            $table->timestamps();
        });
        Schema::create('bl_oauth_authorization_codes', function (Blueprint $table) {
            $table->string('code_hash', 64)->primary();
            $table->string('client_id', 64)->index();
            $table->string('user_id');
            $table->text('redirect_uri');
            $table->string('code_challenge');
            $table->json('scopes');
            $table->timestamp('expires_at');
        });
        Schema::create('bl_oauth_refresh_tokens', function (Blueprint $table) {
            $table->string('token_hash', 64)->primary();
            $table->string('client_id', 64)->index();
            $table->string('user_id')->index();
            $table->unsignedBigInteger('access_token_id')->nullable();
            $table->json('scopes');
            $table->timestamp('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bl_oauth_refresh_tokens');
        Schema::dropIfExists('bl_oauth_authorization_codes');
        Schema::dropIfExists('bl_oauth_clients');
    }
};
