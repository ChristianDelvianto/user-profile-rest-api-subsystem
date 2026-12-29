<?php

namespace App\Cache;

use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Cache;

class UserCache
{
    /**
     * Get a User model by id and cache the model.
     * 
     * If User not found, store the cache with value false (boolean),
     * this way we prevents DB from querying the non-exists user multiple times.
     */
    public function getUserById(int|string $id): false|User
    {
        $cacheDuration = config('custom.cache.user.ttl_duration');
        $cacheLockDuration = config('custom.cache.lock.lock_duration');
        $cacheLockRetryInterval = config('custom.cache.lock.retry_interval');

        $cacheKey = str_replace('*', strval($id), config('custom.cache.user.pattern.id'));

        $maxAttempts = config('custom.cache.lock.max_attempts');
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            $attempt++;

            $user = Cache::get($cacheKey, null);

            if (isset($user)) {
                return $user;
            }

            $lock = Cache::lock(name: "lock:{$cacheKey}", seconds: $cacheLockDuration);

            if ($lock->get()) {
                try {
                    return Cache::remember($cacheKey, $cacheDuration, function () use ($id): false|User {
                                $user = User::where('id', $id)->first();

                                return $user ?? false;
                            });
                } catch (Exception $e) {
                    report($e);

                    /**
                     * Something went wrong during cache process above, you either:
                     * 
                     * 1. Build a failure mode; by querying the user (again),
                     *      and let next requests cache it once the cache mechanism restored
                     * 2. Throw the exception (Or custom exception like 500 / 503)
                     * 
                     * Since I'm gonna keep this repo simple, I will throw the exception like below
                     */

                    throw $e;
                } finally {
                    $lock->release();
                }
            }

            // Wait before re-check $post cache again
            if ($attempt < $maxAttempts) {
                sleep($cacheLockRetryInterval);
            }
        }

        // Let user try again from client-side
        abort(500);
    }

    /**
     * Get a User model by username and cache the user's id.
     * 
     * If User not found, store the cache with value false (boolean),
      * this way we prevents DB from querying the non-exists user multiple times.
     */
    public function getUserIdByUsername(string $username): false|string
    {
        $cacheDuration = config('custom.cache.user.ttl_duration');
        $cacheLockDuration = config('custom.cache.lock.lock_duration');
        $cacheLockRetryInterval = config('custom.cache.lock.retry_interval');

        $cacheKey = str_replace('*', $username, config('custom.cache.user.pattern.username'));

        $maxAttempts = config('custom.cache.lock.max_attempts');
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            $attempt++;

            /**
             * This line below will return STRING type, unlike Cache::remember()
             */
            $userId = Cache::get($cacheKey, null);

            if (isset($userId)) {
                return $userId;
            }

            $lock = Cache::lock(name: "lock:{$cacheKey}", seconds: $cacheLockDuration);

            if ($lock->get()) {
                try {
                    /**
                     * This line below will return INTEGER type
                     * 
                     * To make the return type consistent like Cache::get(),
                     * I will convert the value to string-based type
                     */
                    return Cache::remember($cacheKey, $cacheDuration, function () use ($username): false|string {
                                /**
                                 * If you worry about username case-insensitivity,
                                 * See migration: 2026_10_09_053113_change_user_username_to_citext.php
                                 */
                                $user = User::where('username', $username)->first();

                                return $user ? strval($user->id) : false;
                            });
                } catch (Exception $e) {
                    report($e);

                    /**
                     * Something went wrong during cache process above, you either:
                     * 
                     * 1. Build a failure mode; by querying the user (again),
                     *      and let next requests cache it once the cache mechanism restored
                     * 2. Throw the exception (Or custom exception like 500 / 503)
                     * 
                     * Since I'm gonna keep this repo simple, I will throw the exception like below
                     */

                    throw $e;
                } finally {
                    $lock->release();
                }
            }

            // Wait before re-check $post cache again
            if ($attempt < $maxAttempts) {
                sleep($cacheLockRetryInterval);
            }
        }

        // Let user try again from client-side
        abort(500);
    }
}
