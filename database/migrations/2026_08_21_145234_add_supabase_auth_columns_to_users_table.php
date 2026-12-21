<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('supabase_user_id', 64)->nullable()->unique()->after('id');
            $table->boolean('password_login_enabled')->default(true)->after('password');
            $table->timestamp('supabase_linked_at')->nullable()->after('password_login_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['supabase_user_id']);
            $table->dropColumn(['supabase_user_id', 'password_login_enabled', 'supabase_linked_at']);
        });
    }
};
