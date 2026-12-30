<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los fronts esperan las posiciones y el enfoque como los daba Luin, y
     * un solo banner predeterminado. Los banners guardados se conservan.
     */
    public function up(): void
    {
        Schema::table('banners_login', function (Blueprint $table) {
            $table->string('punto_focal', 30)->default('50% 50%')->after('posicion_texto');
        });

        DB::table('banners_login')->where('posicion_texto', 'centro')->update(['posicion_texto' => 'center-left']);
        DB::table('banners_login')->whereNotIn('posicion_texto', ['center-left', 'top-left'])->update(['posicion_texto' => 'bottom-left']);
        DB::table('banners_login')->whereNull('titulo')->update(['titulo' => DB::raw('nombre_interno')]);

        $predeterminado = DB::table('banners_login')->where('predeterminado', true)->orderByDesc('prioridad')->orderBy('orden')->orderBy('id')->value('id');

        if ($predeterminado !== null) {
            DB::table('banners_login')->where('predeterminado', true)->where('id', '!=', $predeterminado)->update(['predeterminado' => false]);
        }
    }

    public function down(): void
    {
        DB::table('banners_login')->where('posicion_texto', 'center-left')->update(['posicion_texto' => 'centro']);
        DB::table('banners_login')->whereIn('posicion_texto', ['bottom-left', 'top-left'])->update(['posicion_texto' => 'izquierda']);

        Schema::table('banners_login', function (Blueprint $table) {
            $table->dropColumn('punto_focal');
        });
    }
};
