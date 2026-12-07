<?php

namespace Tests\Feature\Modules\AccountsAccess\Http\Controllers;

use App\Modules\AccountsAccess\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_the_signed_in_users_own_details(): void
    {
        $user = User::factory()->create(['display_name' => 'Rafiq Islam', 'email' => 'rafiq@example.com', 'phone' => '01812345678']);
        User::factory()->create(['display_name' => 'Someone Else']);

        $this->actingAs($user)
            ->get(route('account.show'))
            ->assertOk()
            ->assertSeeInOrder(['Rafiq Islam', 'rafiq@example.com', '+8801812345678'])
            ->assertDontSee('Someone Else');
    }

    public function test_account_overview_groups_links_and_preserves_their_destinations(): void
    {
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get(route('account.show'));

        $page->assertOk()
            ->assertSeeInOrder([
                'Profile details', 'Edit profile',
                'Shopping', 'Orders', 'Purchases', 'Saved', 'Shopping lists', 'Your reviews',
                'Account settings', 'Preferences', 'Change password',
                'Mall services', 'Support', 'Complaints', 'Shop applications',
            ]);

        foreach ([
            'account.profile.edit', 'orders.index', 'account.purchases.index', 'account.saved',
            'account.lists.index', 'account.reviews', 'account.preferences.edit', 'account.password.edit',
            'support.index', 'account.complaints.index', 'shop-applications.index',
        ] as $routeName) {
            $page->assertSee('href="'.e(route($routeName)).'"', false);
        }
    }
}
