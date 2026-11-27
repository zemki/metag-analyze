<?php

namespace Tests;

use App\Cases;
use App\Project;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, DatabaseTransactions, WithFaker;

    public User $user;

    public Project $project;

    public Cases $case;

    /**
     * Specify which database connections should be wrapped in transactions.
     * Only use mysql connection to avoid "Too many connections" errors.
     *
     * @return array
     */
    protected function connectionsToTransact()
    {
        return ['mysql'];
    }

    /**
     * A MART structure request as the app sends it: the bearer is $this->user,
     * who gets a case in the project if they have none (as check-access does).
     */
    protected function structureRequest(Project $project, array $query = []): \Illuminate\Http\Request
    {
        Cases::firstOrCreate(
            ['project_id' => $project->id, 'user_id' => $this->user->id],
            ['name' => 'P'.strtoupper(substr(md5(uniqid()), 0, 6)), 'duration' => 'startDay:'.now()->format('d.m.Y').'|'],
        );

        $request = \Illuminate\Http\Request::create('/test', 'GET', $query);
        $request->setUserResolver(fn () => $this->user);

        return $request;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // No real waiting: Laravel's login timebox sleeps 200 ms after every
        // failed attempt. Laravel resets the fake after each test.
        Sleep::fake();

        // Create test user with a case
        $this->user = User::factory()->researcher()->create([
            'email' => 'test@example.com',
            'password' => bcrypt('password123'),
            'email_verified_at' => now(),
        ]);

        $this->project = Project::factory()->create([
            'created_by' => $this->user->id,
            'inputs' => '[]',
        ]);

        $this->case = Cases::factory()->create([
            'project_id' => $this->project->id,
            'user_id' => $this->user->id,
            'duration' => 'value:24|days:1',
        ]);
    }

    protected function tearDown(): void
    {
        // Explicitly disconnect to release connections
        DB::disconnect('mysql');
        DB::disconnect('mart');

        parent::tearDown();
    }

    protected function create_user()
    {

        $user = [
            'username' => $this->faker->name,
            'email' => $this->faker->email,
            'password' => 'test',
        ];
        $this->post('/users', $user);

        $user = \App\User::where('email', $user['email'])->first();

        return $user;
    }
}
