<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CommandesSanteTest extends TestCase
{
    public function test_health_endpoint_responds_independently(): void
    {
        $this->getJson('/api/v1/commandes/sante')
            ->assertOk()
            ->assertJsonPath('data.service', 'commandes')
            ->assertJsonPath('data.statut', 'ok');
    }

    public function test_migrations_create_propositions_and_commandes_tables(): void
    {
        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('propositions_prix'));
        $this->assertTrue(Schema::hasTable('commandes'));
    }
}
