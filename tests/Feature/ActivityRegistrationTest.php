<?php

namespace Pilot\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Pilot\Core\Livewire\Admin\Activity\Index;
use Pilot\Core\Models\Activity;
use Tests\TestCase;

class ActivityRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.activity.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_open_the_activity_page(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSeeLivewire(Index::class)
            ->assertSee('No activity found');
    }

    #[DataProvider('componentAliases')]
    public function test_activity_aliases_render_and_filter_history(string $alias): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['published', 'restored'] as $action) {
            Activity::create([
                'user_id' => $user->id,
                'action' => $action,
                'subject_type' => User::class,
                'subject_id' => $user->id,
            ]);
        }

        Livewire::test($alias)
            ->assertOk()
            ->assertSee($user->name)
            ->assertViewHas('activities', fn ($activities) => $activities->total() === 2)
            ->set('actionFilter', 'published')
            ->assertViewHas('activities', fn ($activities) => $activities->pluck('action')->all() === ['published'])
            ->set('actionFilter', 'all')
            ->set('search', 'restored')
            ->assertViewHas('activities', fn ($activities) => $activities->pluck('action')->all() === ['restored']);
    }

    public static function componentAliases(): array
    {
        return [
            'admin alias' => ['admin.activity'],
            'package alias' => ['pilot.core.livewire.admin.activity'],
        ];
    }
}
