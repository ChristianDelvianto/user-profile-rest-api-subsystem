<?php

namespace Tests\Feature\v1\Notification\Main;

use App\Enums\NotificationType;
use App\Jobs\Notification\UpdateGroupsCountCacheJob;
use App\Jobs\Notification\User\CreateAccountFollowerTypeOrAttachNewUserJob;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Override;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->withHeaders(['Accept' => 'application/json', 'Origin' => config('app.url')]);

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();
    }

    public function test_can_fetch_notifications_successfully(): void
    {
        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('items', 0)
                    ->etc();
            });
    }

    /**
     * CACHE_STORE must use 'redis', otherwise this test below will not work.
     * (Because we are using Redis SCAN)
     */
    public function test_notification_groups_count_cache_can_be_synchronize_successfully(): void
    {
        config(['cache.default' => 'redis']);

        $user = User::factory()->has(UserStat::factory(), 'stats')->create();

        $usersCount = 3;

        $notification = Notification::factory()
                        ->has(
                            User::factory()->has(UserStat::factory(), 'stats')->count($usersCount)
                        , 'users')
                        ->create([
                            'uuid' => Str::uuid()->toString(),
                            'type' => NotificationType::AccountFollower->value,
                            'groups_count' => 1,
                            'user_id' => $user->id
                        ]);

        $groupsCountCacheKey = str_replace('*', $notification->uuid, config('custom.cache.notification.pattern.groups_count'));

        Cache::put($groupsCountCacheKey, $usersCount, now()->addSeconds(10));

        $this->assertTrue(Cache::has($groupsCountCacheKey));

        // Run the cron
        $this->artisan('notification:sync-groups-count-value')
            ->assertExitCode(0);

        // Ensures cache removed
        $this->assertFalse(Cache::has($groupsCountCacheKey));

        // Ensures grous_count value updated
        $this->assertDatabaseHas(Notification::class, [
            'uuid' => $notification->uuid,
            'groups_count' => $usersCount
        ]);
    }

    public function test_notification_route_exist(): void
    {
        $this->getJson(route('api.v1.notifications.index'))
            ->assertUnauthorized();
    }

    public function test_notification_route_requires_authentication(): void
    {
        $this->getJson(route('api.v1.notifications.index'))
            ->assertUnauthorized();
    }

    public function test_notification_throws_503_if_user_stat_not_found(): void
    {
        // Delete the user stats, so we can simulate the scenario where user stats not found
        $this->user->stats()->delete();

        /**
         * Create a notification, otherwise the API will return 200 status code,
         * because UserStat only will be fetched if the user has notifications.
         */
        Notification::factory()
                    ->has(
                        User::factory()->has(UserStat::factory(), 'stats')
                    , 'users')
                    ->create([
                        'uuid' => Str::uuid()->toString(),
                        'type' => NotificationType::AccountFollower->value,
                        'groups_count' => 1,
                        'user_id' => $this->user->id
                    ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertServiceUnavailable();
    }

    /**
     * The goal: The oldest notification become the first in order.
     * 
     * Note: Time travel will not work if CACHE_STORE has value 'redis',
     * use other driver and clear app cache.
     */
    public function test_notification_will_be_ordered_by_the_latest_of_each_group(): void
    {
        config(['cache.default' => 'array']);

        /**
         * The reason we put min 21 is to ensure that the oldest notification (out of first pagination page) will be in the first pagination page.
         * (We paginate the notifications by 20 items per page)
         */
        $notificationsCount = rand(21, 41);

        for ($index = 0; $index < $notificationsCount; $index++) {
            // Gives time gap between each notification
            $this->travel(rand(3, 7))->minutes();

            $notification = Notification::factory()
                            ->create([
                                'uuid' => Str::uuid()->toString(),
                                'type' => NotificationType::AccountFollower->value,
                                'user_id' => $this->user->id
                            ]);

            // Each notification has 3 users
            $usersCount = 3;

            for ($userIndex = 0; $userIndex < $usersCount; $userIndex++) {
                // Gives time gap between each user in the same notification group,
                // so we can clearly see if users in the same notification group will be ordered by the latest user (from notification_user.created_at column)
                $this->travel(rand(1, 30))->seconds();

                $user = User::factory()->has(UserStat::factory(), 'stats')->create();

                $notification->users()->attach($user->id);
            }
        }

        // Store the latest notification into a variable, so we can compare later
        $latestNotification = $this->user->notifications()->latest()->first();

        // Store the oldest notification into a variable, so we can compare later
        $oldestNotification = $this->user->notifications()->oldest()->first();

        $response = $this->actingAs($this->user, 'web')
                    ->getJson(route('api.v1.notifications.index'))
                    ->assertOk()
                    ->assertJson(function (AssertableJson $json) use ($latestNotification, $oldestNotification) {
                        // Ensures the latest notification's uuid match with the first item from the API response
                        $json->where('items.0.uuid', $latestNotification->uuid)
                            ->etc();
                    });

        $notifications = collect($response->json('items'));

        // Ensures $oldestNotification does not exists in the first pagination
        $this->assertFalse($notifications->contains('uuid', '=', $oldestNotification->uuid));

        // Fast forward 10 seconds to the future
        $this->travel(10)->seconds();

        /**
         * Now we begin the update, the earliest user in $oldestNotification users group become the newest
         * (We order the notifications based from column 'created_at' from notification_user table)
         */
        $earliestUserOfTheOldestNotification = DB::table('notification_user')
                                                ->where('notification_id', $oldestNotification->id)
                                                ->oldest()
                                                ->first();

        DB::table('notification_user')->where('id', $earliestUserOfTheOldestNotification->id)->update(['created_at' => now()]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($latestNotification, $oldestNotification) {
                // Ensures the oldest notification (before update), become the first item in order
                $json->where('items.0.uuid', $oldestNotification->uuid)
                    // Ensures the latest notification (before update), become the second item in order
                    ->where('items.1.uuid', $latestNotification->uuid)
                    ->etc();
            });
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis',
     * use other driver and clear app cache.
     */
    public function test_notification_will_have_value_is_read_set_to_false(): void
    {
        config(['cache.default' => 'array']);

        $firstNotification = Notification::factory()
                            ->has(
                                User::factory()->has(UserStat::factory(), 'stats')
                            , 'users')
                            ->create([
                                'uuid' => Str::uuid()->toString(),
                                'type' => NotificationType::AccountFollower->value,
                                'groups_count' => 1,
                                'user_id' => $this->user->id
                            ]);

        $this->travel(3)->seconds();

        // User sees the notifications, and we update the last_read_notification_at
        $this->user->stats()->update(['last_read_notification_at' => now()]);

        // New notification came in
        $this->travel(3)->seconds();

        $secondNotification = Notification::factory()
                            ->has(
                                User::factory()->has(UserStat::factory(), 'stats')
                            , 'users')
                            ->create([
                                'uuid' => Str::uuid()->toString(),
                                'type' => NotificationType::AccountFollower->value,
                                'groups_count' => 1,
                                'user_id' => $this->user->id
                            ]);

        // User re-open / re-visit the notifications, and see the second notification is unread
        $response = $this->actingAs($this->user, 'web')
                    ->getJson(route('api.v1.notifications.index'))
                    ->assertOk()
                    ->assertJson(function (AssertableJson $json) {
                        $json->has('items', 2)
                            ->etc();
                    });

        $notifications = collect($response->json('items'));

        // Ensures $firstNotification (the oldest) has 'is_read' value set to true
        $this->assertTrue($notifications->where('uuid', '=', $firstNotification->uuid)->first()['is_read']);

        // Ensures $secondNotification (the newest) has 'is_read' value set to false
        $this->assertFalse($notifications->where('uuid', '=', $secondNotification->uuid)->first()['is_read']);
    }

    public function test_notification_will_return_response_contains_expected_fields(): void
    {
        // Create a notification to check its json keys
        Notification::factory()
                    ->has(
                        User::factory()->has(UserStat::factory(), 'stats')
                    , 'users')
                    ->create([
                        'uuid' => Str::uuid()->toString(),
                        'type' => NotificationType::AccountFollower->value,
                        'groups_count' => 1,
                        'user_id' => $this->user->id
                    ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('has_more')
                    ->has('cursor')
                    ->has('items', 1)
                        // See NotificationResource for more details
                        ->has('items.0', function (AssertableJson $json) {
                            $json->has('uuid')
                                ->has('type')
                                ->has('groups_count')
                                ->has('created_at')
                                ->has('last_activity_id')
                                ->has('last_activity_at')
                                ->has('is_read')
                                ->has('users', function (AssertableJson $json) {
                                    $json->has(1)
                                        ->has('0', function (AssertableJson $json) {
                                            $json->has('id')
                                                ->has('username')
                                                ->has('name')
                                                ->has('activity_id')
                                                ->has('activity_created_at')
                                                ->etc();
                                        })
                                        ->etc();            
                                })
                                ->etc();
                        })
                    ->etc();
            });
    }

    public function test_notification_will_response_with_precise_groups_count_value(): void
    {
        $usersCount = 6;

        $users = User::factory()
                ->has(UserStat::factory(), 'stats')
                ->count($usersCount)
                ->create();

        foreach ($users as $index => $user) {
            $this->actingAs($user, 'web')
                ->postJson(route('api.v1.user.follow', ['user' => $this->user->id]))
                ->assertNoContent();

            Queue::pushed(CreateAccountFollowerTypeOrAttachNewUserJob::class)->last()->handle();

            $job = Queue::pushed(UpdateGroupsCountCacheJob::class)->last();

            if ($index === 0) {
                $this->assertNull($job); // First user of notification
            } else {
                $this->assertNotNull($job);

                $job->handle();
            }
        }

        $this->assertDatabaseCount('notification_user', $usersCount)
            ->assertDatabaseCount(Notification::class, 1)
            ->assertDatabaseHas(Notification::class, [
                'type' => NotificationType::AccountFollower->value,
                'groups_count' => 1,
                'user_id' => $this->user->id
            ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($usersCount) {
                $json->has('items', 1)
                    ->has('items.0', function (AssertableJson $json) use ($usersCount) {
                        $json->has('groups_count')->where('groups_count', $usersCount)
                            ->has('users', function (AssertableJson $json) {
                                $json->has(5) // Max 5 users
                                    ->has('0', function (AssertableJson $json) {
                                        $json->has('id')
                                            ->has('username')
                                            ->has('name')
                                            ->has('activity_id')
                                            ->has('activity_created_at')
                                            ->etc();
                                    })
                                    ->etc();
                            })
                            ->etc();
                    })
                    ->etc();
            });
    }
}
