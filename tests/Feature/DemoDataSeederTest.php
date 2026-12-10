<?php

namespace Tests\Feature;

use Database\Factories\PropietarioFactory;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeders_do_not_create_demo_accounts_and_preserve_existing_records(): void
    {
        $existingOwner = PropietarioFactory::new()->create();

        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertModelExists($existingOwner);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseMissing('users', ['email' => 'admin@patitas.test']);
    }
}
