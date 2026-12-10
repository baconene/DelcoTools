<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Uploads made without sign-in belong to a browser session token instead of a user.
     */
    public function up(): void
    {
        Schema::table('uploads', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('owner_token', 64)->nullable()->after('user_id');
            $table->index(['owner_token', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('uploads', function (Blueprint $table) {
            $table->dropIndex(['owner_token', 'created_at']);
            $table->dropColumn('owner_token');
        });
    }
};
