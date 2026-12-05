<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan role 'kasipidum' ke kolom users.role.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('pidum', 'kasipidum', 'jaksa') NOT NULL DEFAULT 'jaksa'");
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('jaksa')->change();
            });
        }
    }

    /**
     * Kembalikan role 'kasipidum' menjadi 'pidum' lalu hapus dari ENUM.
     */
    public function down(): void
    {
        DB::table('users')->where('role', 'kasipidum')->update(['role' => 'pidum']);

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('pidum', 'jaksa') NOT NULL DEFAULT 'jaksa'");
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->enum('role', ['pidum', 'jaksa'])->default('jaksa')->change();
            });
        }
    }
};

