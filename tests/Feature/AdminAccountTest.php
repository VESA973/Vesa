<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_creates_an_admin_who_can_open_the_panel_and_profile(): void
    {
        $admin = User::query()->where('email', 'support@v-esa.fr')->sole();

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->get('/admin/profile')->assertOk();
    }

    public function test_migration_keeps_an_existing_account(): void
    {
        $admin = User::query()->where('email', 'support@v-esa.fr')->sole();
        $admin->update(['password' => 'my-own-password']);
        $password = $admin->password;

        (require glob(database_path('migrations/*_create_admin_account.php'))[0])->up();

        $this->assertSame($password, User::query()->where('email', 'support@v-esa.fr')->sole()->password);
    }
}
