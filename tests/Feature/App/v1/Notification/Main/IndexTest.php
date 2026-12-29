<?php

namespace Tests\Feature\App\v1\Notification\Main;

use App\Enums\NotificationType;
use App\Jobs\Notification\UpdateGroupsCountCacheJob;
use App\Jobs\Notification\User\CreateAccountFollowerTypeOrAttachNewUserJob;
use App\Models\Notification;
use App\Models\Post;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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
            ->assertOk();
    }

    public function test_can_fetch_notifications_next_pagination(): void
    {
        $notificationsCount = rand(100, 200);

        for ($index = 0; $index < $notificationsCount; $index++) {
            $this->travel(10)->minutes();

            Notification::factory()
            ->has(
                User::factory()->has(UserStat::factory(), 'stats')
            , 'users')
            ->create([
                'type' => NotificationType::AccountFollower->value,
                'user_id' => $this->user->id
            ]);
        }

        $totalPagination = intval(ceil($notificationsCount / 20)); // 20 per page
        $totalLastItems = $notificationsCount - (($totalPagination - 1) * 20);
        $nextCursor = null;
        $notificationUuids = [];

        for ($index = 0; $index < $totalPagination; $index++) {
            if ($index === 0) { // First pagination
                $response = $this->actingAs($this->user, 'web')
                            ->getJson(route('api.v1.notifications.index'))
                            ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Set $nextCursor value
                $nextCursor = $response->json('cursor');
            } else if (($index + 1) === $totalPagination) { // Last pagination
                $this->assertNotNull($nextCursor);

                $response = $this->actingAs($this->user, 'web')
                            ->getJson(route('api.v1.notifications.index', ['cursor' => $nextCursor]))
                            ->assertOk();

                $this->assertFalse($response->json('has_more'));
                $this->assertTrue(is_null($response->json('cursor')));
                $this->assertCount($totalLastItems, $response->json('items')); // Last items
            } else { // Middle pagination
                $this->assertNotNull($nextCursor);

                $response = $this->actingAs($this->user, 'web')
                            ->getJson(route('api.v1.notifications.index', ['cursor' => $nextCursor]))
                            ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Update $nextCursor value
                $nextCursor = $response->json('cursor');
            }

            array_push($notificationUuids, ...collect($response->json('items'))->pluck('uuid')->all());
        }

        $this->assertCount($notificationsCount, array_unique($notificationUuids));
    }

    public function test_notifications_route_exists(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.notifications.index'))
            ->assertUnauthorized();

        /**
         * Requesting as Authenticate userd user
         */
        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk();
    }

    public function test_notifications_throws_401_error_if_request_sent_by_guest(): void
    {
        $this->getJson(route('api.v1.notifications.index'))
            ->assertUnauthorized();
    }

    public function test_notifications_throws_429_error_if_request_being_sent_more_than_throttle_max_attempts(): void
    {
        // We will enable throttle middleware for this test
        $this->withMiddleware(ThrottleRequestsWithRedis::class);

        /**
         * To speed things up, we will modify the 'max_attempts' in config/custom/throttle.php
         * 
         * We will set the 'max_attempts' to 5
         */
        $maxAttempts = 5;
        $attempts = $maxAttempts * 2; // 10

        /**
         * The throttle is 'api.global' throttle
         */
        config(['custom.throttle.api.global.max_attempts' => $maxAttempts]);

        for ($index = 0; $index < $attempts; $index++) {
            if ($index < $maxAttempts) {
                $this->actingAs($this->user, 'web')
                    ->getJson(route('api.v1.notifications.index'))
                    ->assertOk();
            } else {
                $this->actingAs($this->user, 'web')
                    ->getJson(route('api.v1.notifications.index'))
                    ->assertTooManyRequests();
            }
        }
    }

    public function test_notifications_throws_500_error_if_user_stat_not_found(): void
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
                        'type' => NotificationType::AccountFollower->value,
                        'user_id' => $this->user->id
                    ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertServerError();
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_notifications_will_be_ordered_by_the_latest_user_of_each_group(): void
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

        DB::table('notification_user')
        ->where('id', $earliestUserOfTheOldestNotification->id)
        ->update(['created_at' => now()]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($latestNotification, $oldestNotification) {
                // Ensures $oldestNotification, become the first item in order
                $json->where('items.0.uuid', $oldestNotification->uuid)
                    // Ensures $latestNotification, become the second item in order
                    ->where('items.1.uuid', $latestNotification->uuid)
                    ->etc();
            });
    }

    public function test_notifications_will_filter_out_notifications_that_has_no_users(): void
    {
        $firstNotification = Notification::factory()
                            ->has(
                                User::factory()->has(UserStat::factory(), 'stats')
                            , 'users')
                            ->create([
                                'type' => NotificationType::AccountFollower->value,
                                'user_id' => $this->user->id
                            ]);

        // Second notification (No users)
        Notification::factory()
        ->create([
            'type' => NotificationType::AccountFollower->value,
            'user_id' => $this->user->id
        ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($firstNotification) {
                $json->has('items', 1)
                        ->where('items.0.uuid', $firstNotification->uuid)
                        ->missing('items.1') // $secondNotification will not appear
                    ->etc();
            });
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_notifications_will_have_value_is_read_set_to_true(): void
    {
        config(['cache.default' => 'array']);

        $firstNotification = Notification::factory()
                            ->has(
                                User::factory()->has(UserStat::factory(), 'stats')
                            , 'users')
                            ->create([
                                'type' => NotificationType::AccountFollower->value,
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
                                'type' => NotificationType::AccountFollower->value,
                                'user_id' => $this->user->id
                            ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($firstNotification, $secondNotification) {
                $json->has('items', 2)
                        ->where('items.0.uuid', $secondNotification->uuid)
                        ->where('items.0.is_read', false)
                        ->where('items.1.uuid', $firstNotification->uuid)
                        ->where('items.1.is_read', true)
                    ->etc();
            });
    }

    /**
     * If fetching notification got N+1 query problem, this test will show it
     */
    public function test_notifications_will_only_perform_max_up_to_4_queries(): void
    {
        $notificationsCount = 20; // One full pagination

        for ($index = 0; $index < $notificationsCount; $index++) {
            // Gives time gap between each notification
            $this->travel(rand(1, 10))->minutes();

            $notificationData = [
                'user_id' => $this->user->id
            ];

            if (rand(0, 1) === 0) { // Account follower type
                $notificationData['type'] = NotificationType::AccountFollower->value;
            } else { // Post like type
                $post = Post::factory()->create(['user_id' => $this->user->id]);

                $notificationData['type'] = NotificationType::PostLike->value;
                $notificationData['post_id'] = $post->id;
            }

            $notification = Notification::factory()->create($notificationData);
            
            $users = User::factory()
                    ->has(UserStat::factory(), 'stats')
                    ->count(rand(1, 30))
                    ->create();

            $notification->users()->attach($users->pluck('id')->toArray());
        }

        DB::enableQueryLog();

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($notificationsCount) {
                $json->has('items', $notificationsCount)
                    ->etc();
            });

        $queries = DB::getQueryLog();

        /**
         * The queries:
         * 
         * 1. User stat (To compare timestamp and set 'is_read' attribute to notification collections)
         * 2. Notification (main notification) query
         * 3. Users (notification_user) query
         * 4. Post (For post_like type)
         */
        $this->assertTrue(count($queries) <= 4);
    }

    public function test_notifications_will_return_response_contains_expected_fields(): void
    {
        // We will create some notifications first
        
        $post = Post::factory()->create(['user_id' => $this->user->id]);

        // Post like type 
        $firstNotification = Notification::factory()
                            ->has(
                                User::factory()->has(UserStat::factory(), 'stats')
                            , 'users')
                            ->create([
                                'type' => NotificationType::PostLike->value,
                                'post_id' => $post->id,
                                'user_id' => $this->user->id
                            ]);

        // Account follower type
        $secondNotification = Notification::factory()
                            ->has(
                                User::factory()->has(UserStat::factory(), 'stats')
                            , 'users')
                            ->create([
                                'type' => NotificationType::AccountFollower->value,
                                'user_id' => $this->user->id
                            ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($firstNotification, $post, $secondNotification) {
                $json->has('has_more')
                    ->has('cursor')
                    ->has('items', 2)
                        ->has('items.0', function (AssertableJson $json) use ($secondNotification) {
                            $json->has('uuid')->where('uuid', $secondNotification->uuid)
                                ->has('type')
                                ->has('groups_count')
                                ->has('last_activity_at')->whereType('last_activity_at', 'integer') // Unix timestamp (integer-based)
                                ->has('is_read')
                                ->missing('post') // Account followers type
                                ->has('users', function (AssertableJson $json) {
                                    $json->has('0.id')
                                        ->has('0.username')
                                        ->etc();
                                })
                                ->etc();
                        })
                        ->has('items.1', function (AssertableJson $json) use ($firstNotification, $post) {
                            $json->has('uuid')->where('uuid', $firstNotification->uuid)
                                ->has('type')
                                ->has('groups_count')
                                ->has('last_activity_at')->whereType('last_activity_at', 'integer') // Unix timestamp (integer-based)
                                ->has('is_read')
                                ->has('post', function (AssertableJson $json) use ($post) {
                                    $json->has('uuid')->where('uuid', $post->uuid)
                                        ->etc();
                                })
                                ->has('users', function (AssertableJson $json) {
                                    $json->has('0.id')
                                        ->has('0.username')
                                        ->etc();
                                })
                                ->etc();
                        })
                    ->etc();
            });
    }

    public function test_notifications_will_return_response_with_precise_groups_count_value_using_cache(): void
    {
        $usersCount = 20;

        $users = User::factory()
                ->has(UserStat::factory(), 'stats')
                ->count($usersCount)
                ->create();

        // We will trigger an action that could create notification (Following a user)
        foreach ($users as $index => $user) {
            $this->actingAs($user, 'web')
                ->postJson(route('api.v1.user.follow', ['user' => $this->user->id]))
                ->assertNoContent();

            Queue::pushed(CreateAccountFollowerTypeOrAttachNewUserJob::class)->last()->handle();

            $job = Queue::pushed(UpdateGroupsCountCacheJob::class)->last();

            if ($index === 0) { // First user of notification
                $this->assertNull($job);
            } else {
                $this->assertNotNull($job);

                $job->handle();
            }
        }

        $this->assertDatabaseCount('notification_user', $usersCount)
            ->assertDatabaseCount(Notification::class, 1)
            ->assertDatabaseHas(Notification::class, [
                'type' => NotificationType::AccountFollower->value,
                'user_id' => $this->user->id
            ]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($usersCount) {
                $json->has('items', 1)
                    ->where('items.0.groups_count', $usersCount)
                    ->etc();
            });
    }
}
