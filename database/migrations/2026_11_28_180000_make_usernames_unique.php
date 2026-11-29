<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Conserva los nombres existentes y agrega una clave única para las cuentas. */
    public function up(): void
    {
        $keys = [];
        $accounts = [];
        foreach (DB::table('users')->select('id', 'name')->orderBy('id')->cursor() as $user) {
            $key = hash('sha256', Str::lower(Str::squish($user->name)));
            if (isset($keys[$key])) {
                throw new RuntimeException('Hay nombres de usuario repetidos en las cuentas '.$keys[$key].' y '.$user->id.'. Corregilos antes de ejecutar la migración.');
            }
            $keys[$key] = $user->id;
            $accounts[$user->id] = $key;
        }

        Schema::table('users', fn (Blueprint $table) => $table->string('name_key', 64)->nullable());
        foreach ($accounts as $id => $key) {
            DB::table('users')->where('id', $id)->update(['name_key' => $key]);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('name_key', 64)->nullable(false)->change();
            $table->unique('name_key');
        });
    }

    /** Retira únicamente la restricción agregada; conserva las cuentas y sus nombres. */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['name_key']);
            $table->dropColumn('name_key');
        });
    }
};
