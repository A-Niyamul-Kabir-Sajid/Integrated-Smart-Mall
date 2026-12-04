<?php

namespace Tests\Feature\Modules\ShopOwnerOperations;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallShopDirectory\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopProfileTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create(['name' => 'Old Name']);
        $this->owner = User::factory()->create();
        app(MembershipService::class)->grantShopRole($this->owner, $this->shop, RoleCode::ShopOwner);
    }

    public function test_the_owner_edits_the_profile_and_the_slug_stays_put(): void
    {
        $slug = $this->shop->slug;

        $this->actingAs($this->owner)->get(route('workspace.profile.edit', $this->shop))->assertOk()->assertSee('Old Name');
        $this->put(route('workspace.profile.update', $this->shop), ['name' => 'New Name', 'description' => 'Fresh text.', 'contact_phone' => '01712345678', 'slug' => 'hacked', 'status' => 'archived'])
            ->assertRedirect()->assertSessionHas('status');

        $shop = $this->shop->refresh();
        $this->assertSame('New Name', $shop->name);
        $this->assertSame('+8801712345678', $shop->contact_phone);
        $this->assertSame($slug, $shop->slug);
        $this->assertSame('active', $shop->status->value);
    }

    public function test_invalid_profile_values_are_refused(): void
    {
        $this->actingAs($this->owner);

        $this->put(route('workspace.profile.update', $this->shop), ['name' => ''])->assertSessionHasErrors('name');
        $this->put(route('workspace.profile.update', $this->shop), ['name' => 'Fine', 'contact_phone' => 'abc'])->assertSessionHasErrors('business');
        $this->assertSame('Old Name', $this->shop->refresh()->name);
    }

    public function test_the_owner_sets_each_day_its_own_hours_with_breaks_and_late_nights(): void
    {
        $this->actingAs($this->owner)->get(route('workspace.profile.edit', $this->shop))
            ->assertOk()
            ->assertSee('Now: Closed (no opening hours).')
            ->assertSee('name="schedule_type" value="closed" checked', false);

        $this->put(route('workspace.hours.update', $this->shop), [
            'schedule_type' => 'per_day',
            'per_day' => [
                '1' => [['opens' => '10:00', 'closes' => '21:00'], ['opens' => '', 'closes' => '']],
                '2' => [['opens' => '', 'closes' => '']],
                '5' => [['opens' => '18:00', 'closes' => '02:00'], ['opens' => '11:00', 'closes' => '15:00']],
            ],
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(['type' => 'per_day', 'hours' => [
            '1' => ['opens' => '10:00', 'closes' => '21:00'],
            '5' => ['intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '18:00', 'closes' => '02:00']]],
        ]], $this->shop->refresh()->opening_schedule);

        $this->get(route('workspace.profile.edit', $this->shop))
            ->assertSee('Now: Mon 10:00–21:00 · Fri 11:00–15:00, 18:00–02:00.')
            ->assertSee('name="schedule_type" value="per_day" checked', false)
            ->assertSee('name="per_day[5][1][closes]" value="02:00"', false);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>|null}>
     */
    public static function schedulesOfEachType(): array
    {
        return [
            'closed, no opening hours' => [['schedule_type' => 'closed'], null],
            'always open' => [['schedule_type' => 'always'], ['type' => 'always']],
            'one time only' => [['schedule_type' => 'once', 'once_start' => '2026-12-10T09:00', 'once_end' => '2026-12-12T21:00'], ['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-12T21:00']],
            'every day with a break' => [['schedule_type' => 'daily', 'daily' => [['opens' => '17:00', 'closes' => '23:30'], ['opens' => '11:00', 'closes' => '15:00']]], ['type' => 'daily', 'intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '17:00', 'closes' => '23:30']]]],
            'weekly on chosen days, past midnight' => [['schedule_type' => 'weekly', 'weekly_days' => ['6', '5'], 'weekly' => [['opens' => '20:00', 'closes' => '03:00']]], ['type' => 'weekly', 'days' => [5, 6], 'opens' => '20:00', 'closes' => '03:00']],
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>|null  $expected
     */
    #[DataProvider('schedulesOfEachType')]
    public function test_the_owner_chooses_any_of_the_schedule_types(array $form, ?array $expected): void
    {
        $this->shop->forceFill(['opening_schedule' => ['type' => 'daily', 'opens' => '09:00', 'closes' => '17:00']])->save();

        $this->actingAs($this->owner)->put(route('workspace.hours.update', $this->shop), $form)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($expected, $this->shop->refresh()->opening_schedule);
        $this->get(route('workspace.profile.edit', $this->shop))->assertSee('name="schedule_type" value="'.$form['schedule_type'].'" checked', false);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function refusedSchedules(): array
    {
        return [
            'a row with only an opening time' => [['schedule_type' => 'daily', 'daily' => [['opens' => '10:00', 'closes' => '']]], 'business'],
            'the same opening and closing time' => [['schedule_type' => 'daily', 'daily' => [['opens' => '10:00', 'closes' => '10:00']]], 'business'],
            'overlapping intervals' => [['schedule_type' => 'daily', 'daily' => [['opens' => '10:00', 'closes' => '15:00'], ['opens' => '14:00', 'closes' => '20:00']]], 'business'],
            'night hours running into the next day' => [['schedule_type' => 'per_day', 'per_day' => ['1' => [['opens' => '20:00', 'closes' => '04:00']], '2' => [['opens' => '03:00', 'closes' => '10:00']]]], 'business'],
            'every day without hours' => [['schedule_type' => 'daily', 'daily' => [['opens' => '', 'closes' => '']]], 'business'],
            'weekly without days' => [['schedule_type' => 'weekly', 'weekly' => [['opens' => '10:00', 'closes' => '18:00']]], 'business'],
            'each day without any day' => [['schedule_type' => 'per_day', 'per_day' => []], 'business'],
            'one time ending before it starts' => [['schedule_type' => 'once', 'once_start' => '2026-12-12T09:00', 'once_end' => '2026-12-10T09:00'], 'business'],
            'five intervals in a day' => [['schedule_type' => 'daily', 'daily' => array_fill(0, 5, ['opens' => '10:00', 'closes' => '11:00'])], 'daily'],
            'a day that does not exist' => [['schedule_type' => 'weekly', 'weekly_days' => ['9'], 'weekly' => [['opens' => '10:00', 'closes' => '18:00']]], 'weekly_days.0'],
            'not a time' => [['schedule_type' => 'daily', 'daily' => [['opens' => '25:00', 'closes' => '18:00']]], 'daily.0.opens'],
            'an unknown type' => [['schedule_type' => 'monthly'], 'schedule_type'],
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     */
    #[DataProvider('refusedSchedules')]
    public function test_invalid_hours_are_refused_and_the_saved_ones_stay(array $form, string $errorField): void
    {
        $saved = ['type' => 'daily', 'opens' => '09:00', 'closes' => '17:00'];
        $this->shop->forceFill(['opening_schedule' => $saved])->save();

        $this->actingAs($this->owner)->put(route('workspace.hours.update', $this->shop), $form)->assertSessionHasErrors($errorField);

        $this->assertSame($saved, $this->shop->refresh()->opening_schedule);
        $this->assertSame(1, $this->shop->directory_version);
    }

    public function test_the_hours_form_its_refusals_and_its_answer_speak_bangla(): void
    {
        $this->actingAs($this->owner)->withSession(['locale' => 'bn']);

        $this->get(route('workspace.profile.edit', $this->shop))->assertOk()
            ->assertSee('দোকান কখন খোলা থাকে?')
            ->assertSee('এখন: বন্ধ (খোলার সময় নেই)।')
            ->assertSee('প্রতিটি দিনের আলাদা সময়')
            // The button is made by the page's script, which gets its label as JSON.
            ->assertSee(json_encode('আরেকটি সময়সীমা যোগ করুন'), false)
            ->assertDontSee('When is the shop open?');

        $this->put(route('workspace.hours.update', $this->shop), ['schedule_type' => 'daily', 'daily' => [['opens' => '10:00', 'closes' => '10:00']]])
            ->assertSessionHasErrors(['business' => 'খোলা ও বন্ধের সময় আলাদা হতে হবে (সারা দিনের জন্য “সব সময় খোলা” বেছে নিন)।']);
        $this->put(route('workspace.hours.update', $this->shop), ['schedule_type' => 'daily', 'daily' => [['opens' => '10:00', 'closes' => '']]])
            ->assertSessionHasErrors(['business' => 'খোলা ও বন্ধ দুটো সময়ই দিন, অথবা সারিটি খালি রাখুন।']);
        $this->put(route('workspace.hours.update', $this->shop), ['schedule_type' => 'always'])->assertSessionHas('status', 'খোলার সময় সংরক্ষণ করা হয়েছে।');

        $this->get(route('workspace.profile.edit', $this->shop))->assertSee('এখন: সব সময় খোলা।');
    }

    public function test_others_cannot_change_the_profile(): void
    {
        $this->put(route('workspace.profile.update', $this->shop), ['name' => 'Hijack'])->assertRedirect(route('login'));

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->put(route('workspace.profile.update', $this->shop), ['name' => 'Hijack'])->assertForbidden();

        $otherOwner = User::factory()->create();
        app(MembershipService::class)->grantShopRole($otherOwner, Shop::factory()->create(), RoleCode::ShopOwner);
        $this->actingAs($otherOwner)->put(route('workspace.hours.update', $this->shop), ['schedule_type' => 'always'])->assertForbidden();

        $this->assertSame('Old Name', $this->shop->refresh()->name);
        $this->assertNull($this->shop->opening_schedule);
    }

    public function test_the_workspace_home_lists_the_areas_for_the_member(): void
    {
        $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->shop))
            ->assertOk()->assertSee('Catalogue')->assertSee('Staff')->assertSee('Shop profile');

        $this->get(route('workspace.dashboard', Shop::factory()->create()))->assertForbidden();
    }
}
