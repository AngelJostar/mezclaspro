<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_access_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 10);
            $table->unsignedBigInteger('subject_id');
            $table->json('access');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id']);
        });
        Schema::create('menu_access_audits', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 10);
            $table->unsignedBigInteger('subject_id');
            $table->string('action', 30);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->json('before');
            $table->json('after');
            $table->timestamp('created_at');
            $table->index(['subject_type', 'subject_id', 'created_at']);
        });

        // Positions are roles. Existing permissions remain unchanged until explicitly configured.
        $positions = collect(\App\Support\PersonnelPositions::catalog())->flatten()->unique();
        if (Schema::hasTable('personnel_profiles')) {
            foreach (DB::table('personnel_profiles')->select('user_id', 'positions')->get() as $profile) {
                $names = json_decode($profile->positions ?? '[]', true) ?: [];
                foreach ($names as $name) {
                    if (! $positions->contains($name)) continue;
                    $role = \Spatie\Permission\Models\Role::findOrCreate($name, 'web');
                    DB::table('model_has_roles')->insertOrIgnore(['role_id' => $role->id, 'model_id' => $profile->user_id, 'model_type' => \App\Models\User::class]);
                }
            }
        }
        foreach ($positions as $name) \Spatie\Permission\Models\Role::findOrCreate($name, 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_access_audits');
        Schema::dropIfExists('menu_access_profiles');
    }
};
