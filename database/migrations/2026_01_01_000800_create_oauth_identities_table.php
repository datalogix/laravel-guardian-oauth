<?php

use Datalogix\Guardian\Support\Database\GuardianTables;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return app(OAuthIdentities::class)->connectionName();
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $tableName = app(OAuthIdentities::class)->table();

        if (GuardianTables::isAlreadyCreated($schema, $tableName, [
            'fortress_id', 'auth_guard', 'authenticatable_type', 'authenticatable_id',
            'provider', 'provider_user_id', 'email', 'name', 'avatar',
            'access_token', 'refresh_token', 'token_expires_at', 'last_used_at',
        ])) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->string('fortress_id', 20);
            $table->string('auth_guard', 20);
            // A string: the keys of the user may be UUIDs or ULIDs, not only integers.
            $table->string('authenticatable_type');
            $table->string('authenticatable_id', 64);
            $table->index(['authenticatable_type', 'authenticatable_id'], 'guardian_oauth_authenticatable_idx');
            $table->string('provider', 50)->index();
            $table->string('provider_user_id', 191);
            $table->string('email')->nullable()->index();
            $table->string('name')->nullable();
            $table->text('avatar')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['fortress_id', 'auth_guard', 'provider', 'provider_user_id'], 'guardian_oauth_provider');
            $table->unique(['fortress_id', 'auth_guard', 'authenticatable_type', 'authenticatable_id', 'provider'], 'guardian_oauth_lookup');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(app(OAuthIdentities::class)->table());
    }
};
