<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DisponibiliteReservationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.internal.token', 'secret-interne-test');
        $this->createCatalogueTables();
        $this->seedCatalogueReferences();
    }

    public function test_requesting_three_portions_when_two_remain_is_rejected_without_consuming_stock(): void
    {
        DB::table('annonces')->insert([
            'id' => 10,
            'vendeur_id' => 1,
            'type' => 'REPAS',
            'titre' => 'Couscous maison',
            'description' => 'Plat maison.',
            'prix' => 9.50,
            'image' => '/storage/produits/demo-couscous.jpg',
            'categorie' => 'Plats',
        ]);
        DB::table('repas')->insert(['id' => 10, 'annonce_id' => 10, 'vendeur_id' => 1]);
        DB::table('offres_repas')->insert([
            'id' => 10,
            'repas_id' => 10,
            'annonce_id' => 10,
            'vendeur_id' => 1,
            'lieu_retrait_id' => 1,
            'portions_restantes' => 2,
            'est_active' => true,
            'limite_achat' => '2030-01-01 15:00:00',
            'debut_retrait' => '2030-01-01 17:00:00',
            'fin_retrait' => '2030-01-01 18:00:00',
        ]);

        $this->withHeader('X-Internal-Token', 'secret-interne-test')
            ->postJson('/api/internal/v1/disponibilite/reserver', [
                'commande_id' => 501,
                'annonce_id' => 10,
                'acheteur_id' => 2,
                'quantite' => 3,
                'offre_repas_id' => 10,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Il ne reste pas assez de portions pour cette commande.');

        $this->assertSame(2, (int) DB::table('offres_repas')->where('id', 10)->value('portions_restantes'));
        $this->assertDatabaseCount('operations_disponibilite', 0);
    }

    public function test_meal_reservation_deducts_only_target_dish_and_is_idempotent(): void
    {
        DB::table('annonces')->insert([
            [
                'id' => 1, 'vendeur_id' => 1, 'type' => 'REPAS', 'titre' => 'Couscous',
                'description' => 'Couscous', 'prix' => 8.50, 'image' => '/storage/a.jpg', 'categorie' => 'Plats',
            ],
            [
                'id' => 2, 'vendeur_id' => 1, 'type' => 'REPAS', 'titre' => 'Lasagnes',
                'description' => 'Lasagnes', 'prix' => 9.50, 'image' => '/storage/b.jpg', 'categorie' => 'Plats',
            ],
        ]);
        DB::table('repas')->insert([
            ['id' => 1, 'annonce_id' => 1, 'vendeur_id' => 1],
            ['id' => 2, 'annonce_id' => 2, 'vendeur_id' => 1],
        ]);
        DB::table('offres_repas')->insert([
            [
                'id' => 1, 'repas_id' => 1, 'annonce_id' => 1, 'vendeur_id' => 1, 'lieu_retrait_id' => 1,
                'portions_restantes' => 10, 'est_active' => true,
                'limite_achat' => '2030-01-01 15:00:00', 'debut_retrait' => '2030-01-01 17:00:00', 'fin_retrait' => '2030-01-01 18:00:00',
            ],
            [
                'id' => 2, 'repas_id' => 2, 'annonce_id' => 2, 'vendeur_id' => 1, 'lieu_retrait_id' => 1,
                'portions_restantes' => 5, 'est_active' => true,
                'limite_achat' => '2030-01-01 15:00:00', 'debut_retrait' => '2030-01-01 17:00:00', 'fin_retrait' => '2030-01-01 18:00:00',
            ],
        ]);

        $payload = [
            'commande_id' => 777,
            'annonce_id' => 1,
            'acheteur_id' => 2,
            'quantite' => 2,
            'offre_repas_id' => 1,
        ];

        $this->withHeader('X-Internal-Token', 'secret-interne-test')
            ->postJson('/api/internal/v1/disponibilite/reserver', $payload)
            ->assertOk()
            ->assertJsonPath('data.portions_restantes', 8);

        // Un second appel identique restitue le succès sans déduire une deuxième fois.
        $this->withHeader('X-Internal-Token', 'secret-interne-test')
            ->postJson('/api/internal/v1/disponibilite/reserver', $payload)
            ->assertOk()
            ->assertJsonPath('data.portions_restantes', 8);

        $this->assertSame(8, (int) DB::table('offres_repas')->where('id', 1)->value('portions_restantes'));
        $this->assertSame(5, (int) DB::table('offres_repas')->where('id', 2)->value('portions_restantes'));
    }

    public function test_object_cannot_be_sold_twice_or_to_its_own_seller(): void
    {
        DB::table('annonces')->insert([
            'id' => 20,
            'vendeur_id' => 1,
            'type' => 'OBJET',
            'titre' => 'Vase artisanal',
            'description' => 'Pièce unique.',
            'prix' => 22.00,
            'image' => '/storage/vase.jpg',
            'categorie' => 'Déco',
            'etat_objet' => 'DISPONIBLE',
            'lieu_retrait_id' => 1,
            'debut_retrait' => '2030-01-01 17:00:00',
            'fin_retrait' => '2030-01-01 18:00:00',
        ]);

        $this->withHeader('X-Internal-Token', 'secret-interne-test')
            ->postJson('/api/internal/v1/disponibilite/reserver', [
                'commande_id' => 901,
                'annonce_id' => 20,
                'acheteur_id' => 1,
                'quantite' => 1,
            ])
            ->assertStatus(409);

        $this->withHeader('X-Internal-Token', 'secret-interne-test')
            ->postJson('/api/internal/v1/disponibilite/reserver', [
                'commande_id' => 902,
                'annonce_id' => 20,
                'acheteur_id' => 2,
                'quantite' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.adresse', 'Adresse fictive Namur');

        $this->withHeader('X-Internal-Token', 'secret-interne-test')
            ->postJson('/api/internal/v1/disponibilite/reserver', [
                'commande_id' => 903,
                'annonce_id' => 20,
                'acheteur_id' => 2,
                'quantite' => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Cet objet a déjà été vendu.');
    }
}
