<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('urutan_pegawai')->default(100)->after('jabatan')->index();
        });

        // Isi otomatis nilai awal urutan_pegawai untuk akun yang sudah ada di server
        DB::table('users')->select('id', 'jabatan', 'role')->orderBy('id')->chunkById(100, function ($users) {
            foreach ($users as $user) {
                $urutan = User::detectUrutanFromJabatan($user->jabatan, $user->role);
                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['urutan_pegawai' => $urutan]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['urutan_pegawai']);
            $table->dropColumn('urutan_pegawai');
        });
    }
};

