<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Creates the admin account at deployment, for lack of server access. An existing account is left untouched.
     *
     * Only the hash of a random temporary password is stored here: change it in /admin/profile after the first login.
     */
    public function up(): void
    {
        DB::table('users')->insertOrIgnore([
            'name' => 'V-ESA',
            'email' => 'support@v-esa.fr',
            'password' => '$2y$12$Sk5amIZ1/wo.WTaQmgOJSu/1Tl8Kj2GfDP7VLjLQTlL18wV4TkJH2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
