<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('username', 60)->nullable()->unique()->after('name');
            });
        }

        // Backfill de usuarios existentes usando la parte anterior a @ del correo.
        $existingTaken = DB::table('users')
            ->whereNotNull('username')
            ->pluck('username')
            ->map(fn ($u): string => mb_strtolower((string) $u))
            ->flip()
            ->all();

        $users = DB::table('users')
            ->whereNull('username')
            ->orderBy('id')
            ->get(['id', 'email']);

        foreach ($users as $user) {
            $local = explode('@', (string) $user->email)[0] ?? 'usuario';
            $base = preg_replace('/[^a-z0-9._-]/', '', mb_strtolower(trim($local))) ?: 'usuario';
            $base = mb_substr($base, 0, 50);

            $candidate = $base;
            $suffix = 2;
            while (isset($existingTaken[$candidate])) {
                $candidate = mb_substr($base, 0, 50) . $suffix;
                $suffix++;
            }

            $existingTaken[$candidate] = true;

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $candidate]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropUnique(['username']);
                $table->dropColumn('username');
            });
        }
    }
};
