<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function super_admin_sees_own_password_form_on_profile(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->get(route('admin.profile'))
            ->assertOk()
            ->assertSee('Huidig wachtwoord', false)
            ->assertSee('Herhaal nieuw wachtwoord', false)
            ->assertSee(route('admin.profile.password'), false);
    }

    #[Test]
    public function other_admin_does_not_see_or_change_password_here(): void
    {
        Role::firstOrCreate(['name' => 'company-admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('company-admin');

        $this->actingAs($user)
            ->get(route('admin.profile'))
            ->assertOk()
            ->assertDontSee('Herhaal nieuw wachtwoord', false);

        $this->actingAs($user)
            ->post(route('admin.profile.password'), [
                'current_password' => 'password',
                'password' => 'NieuwWacht1',
                'password_confirmation' => 'NieuwWacht1',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function super_admin_must_confirm_the_current_password_before_changing_it(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->from(route('admin.profile'))
            ->post(route('admin.profile.password'), [
                'current_password' => 'fout',
                'password' => 'NieuwWacht1',
                'password_confirmation' => 'NieuwWacht1',
            ])
            ->assertRedirect(route('admin.profile'))
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    #[Test]
    public function super_admin_changes_only_their_own_password(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('admin.profile.password'), [
                'current_password' => 'password',
                'password' => 'NieuwWacht1',
                'password_confirmation' => 'AnderWacht1',
            ])
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->post(route('admin.profile.password'), [
                'current_password' => 'password',
                'password' => 'NieuwWacht1',
                'password_confirmation' => 'NieuwWacht1',
            ])
            ->assertRedirect(route('admin.profile', ['saved' => 1]))
            ->assertSessionHas('success');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('NieuwWacht1', $fresh->password));
        $this->assertFalse((bool) $fresh->must_change_password);
    }

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $user = User::factory()->create([
            'must_change_password' => true,
        ]);
        $user->assignRole('super-admin');

        return $user;
    }
}
