<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AchatEtPropositionTest extends TestCase
{
    private const SECRET = 'secret-inter-services-test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.catalogue.url', 'http://catalogue.test');
        config()->set('services.catalogue.internal_token', self::SECRET);
        $this->artisan('migrate')->assertSuccessful();
    }

    private function jetonPour(int $userId, string $nom = 'Acheteur'): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode([
            'uid' => $userId,
            'nom' => $nom,
            'exp' => time() + 900,
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $payload.'.'.hash_hmac('sha256', $payload, self::SECRET);
    }

    public function test_direct_object_purchase_confirms_reveals_address_and_closes_offers(): void
    {
        Http::fake([
            'http://catalogue.test/api/internal/v1/annonces/10*' => Http::response([
                'data' => [
                    'annonce_id' => 10,
                    'vendeur_id' => 1,
                    'type_annonce' => 'OBJET',
                    'titre' => 'Lampe artisanale',
                    'prix_unitaire' => '30.00',
                    'disponible' => true,
                    'offre_repas_id' => null,
                    'lieu_retrait_id' => 3,
                    'zone' => 'Namur',
                    'commune' => 'Namur',
                    'code_postal' => '5000',
                    'adresse' => 'Rue de Fer 12, 5000 Namur',
                    'limite_achat' => null,
                    'debut_retrait' => '2030-01-02 17:00:00',
                    'fin_retrait' => '2030-01-02 18:00:00',
                ],
            ]),
            'http://catalogue.test/api/internal/v1/disponibilite/reserver' => Http::response([
                'data' => [
                    'adresse' => 'Rue de Fer 12, 5000 Namur',
                ],
            ]),
        ]);

        // Un premier acheteur (3) dépose une proposition de 27 € acceptée par le vendeur (1).
        $prop = $this->withToken($this->jetonPour(3, 'Lucas'))
            ->postJson('/api/v1/propositions', ['annonce_id' => 10, 'montant' => 27])
            ->assertCreated()
            ->json('data');

        $this->withToken($this->jetonPour(1))
            ->patchJson("/api/v1/propositions/{$prop['id']}", ['statut' => 'ACCEPTEE'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'ACCEPTEE');

        // Un autre acheteur (2) achète directement au prix affiché (30 €) avant lui.
        $cle = (string) Str::uuid();
        $this->withToken($this->jetonPour(2, 'Camille Acheteuse'))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => $cle,
                'annonce_id' => 10,
            ])
            ->assertCreated()
            ->assertJsonPath('data.statut', 'CONFIRMEE')
            ->assertJsonPath('data.acheteur_nom', 'Camille Acheteuse')
            ->assertJsonPath('data.prix_unitaire', '30.00')
            ->assertJsonPath('data.adresse', 'Rue de Fer 12, 5000 Namur');

        // Répéter avec la même clé ne recrée pas de commande.
        $this->withToken($this->jetonPour(2))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => $cle,
                'annonce_id' => 10,
            ])
            ->assertOk()
            ->assertJsonPath('data.statut', 'CONFIRMEE');

        // La proposition concurrente est automatiquement clôturée.
        $this->assertDatabaseHas('propositions_prix', [
            'id' => $prop['id'],
            'statut' => 'CLOTUREE',
        ]);
    }

    public function test_buyer_can_finalize_an_accepted_offer_at_negotiated_price(): void
    {
        Http::fake([
            'http://catalogue.test/api/internal/v1/annonces/10*' => Http::response([
                'data' => [
                    'annonce_id' => 10,
                    'vendeur_id' => 1,
                    'type_annonce' => 'OBJET',
                    'titre' => 'Lampe artisanale',
                    'prix_unitaire' => '30.00',
                    'disponible' => true,
                    'offre_repas_id' => null,
                    'lieu_retrait_id' => 3,
                    'zone' => 'Namur',
                    'commune' => 'Namur',
                    'code_postal' => '5000',
                    'adresse' => 'Rue de Fer 12, 5000 Namur',
                    'limite_achat' => null,
                    'debut_retrait' => '2030-01-02 17:00:00',
                    'fin_retrait' => '2030-01-02 18:00:00',
                ],
            ]),
            'http://catalogue.test/api/internal/v1/disponibilite/reserver' => Http::response([
                'data' => [
                    'adresse' => 'Rue de Fer 12, 5000 Namur',
                ],
            ]),
        ]);

        $offer1 = $this->withToken($this->jetonPour(3, 'Lucas Acheteur'))
            ->postJson('/api/v1/propositions', ['annonce_id' => 10, 'montant' => 25])
            ->assertCreated()
            ->json('data');

        $offer2 = $this->withToken($this->jetonPour(4, 'Emma'))
            ->postJson('/api/v1/propositions', ['annonce_id' => 10, 'montant' => 22])
            ->assertCreated()
            ->json('data');

        $this->withToken($this->jetonPour(1))
            ->patchJson("/api/v1/propositions/{$offer1['id']}", ['statut' => 'ACCEPTEE'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'ACCEPTEE');

        // Tant que l'acheteur n'a pas confirmé, aucune commande n'est encore créée.
        $this->assertDatabaseCount('commandes', 0);

        $this->withToken($this->jetonPour(3, 'Lucas Acheteur'))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => (string) Str::uuid(),
                'annonce_id' => 10,
                'proposition_prix_id' => $offer1['id'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.statut', 'CONFIRMEE')
            ->assertJsonPath('data.prix_unitaire', '25.00')
            ->assertJsonPath('data.acheteur_nom', 'Lucas Acheteur')
            ->assertJsonPath('data.adresse', 'Rue de Fer 12, 5000 Namur');

        $this->assertDatabaseHas('propositions_prix', [
            'id' => $offer1['id'],
            'statut' => 'CLOTUREE',
        ]);
        $this->assertDatabaseHas('propositions_prix', [
            'id' => $offer2['id'],
            'statut' => 'CLOTUREE',
        ]);
    }

    public function test_buyer_can_cancel_pending_or_accepted_offer_anytime(): void
    {
        Http::fake([
            'http://catalogue.test/api/internal/v1/annonces/10*' => Http::response([
                'data' => [
                    'annonce_id' => 10,
                    'vendeur_id' => 1,
                    'type_annonce' => 'OBJET',
                    'titre' => 'Lampe artisanale',
                    'prix_unitaire' => '30.00',
                    'disponible' => true,
                    'offre_repas_id' => null,
                    'lieu_retrait_id' => 3,
                    'zone' => 'Namur',
                    'commune' => 'Namur',
                    'code_postal' => '5000',
                    'adresse' => 'Rue de Fer 12, 5000 Namur',
                    'limite_achat' => null,
                    'debut_retrait' => '2030-01-02 17:00:00',
                    'fin_retrait' => '2030-01-02 18:00:00',
                ],
            ]),
        ]);

        $offer = $this->withToken($this->jetonPour(3, 'Lucas'))
            ->postJson('/api/v1/propositions', ['annonce_id' => 10, 'montant' => 25])
            ->assertCreated()
            ->json('data');

        $this->withToken($this->jetonPour(1))
            ->patchJson("/api/v1/propositions/{$offer['id']}", ['statut' => 'ACCEPTEE'])
            ->assertOk();

        // Un autre utilisateur ne peut pas annuler à sa place.
        $this->withToken($this->jetonPour(4))
            ->postJson("/api/v1/propositions/{$offer['id']}/annuler")
            ->assertForbidden();

        $this->withToken($this->jetonPour(3, 'Lucas'))
            ->postJson("/api/v1/propositions/{$offer['id']}/annuler")
            ->assertOk()
            ->assertJsonPath('data.statut', 'CLOTUREE');
    }

    public function test_seller_cannot_buy_own_announcement_and_non_seller_cannot_decide_offer(): void
    {
        Http::fake([
            'http://catalogue.test/api/internal/v1/annonces/15*' => Http::response([
                'data' => [
                    'annonce_id' => 15,
                    'vendeur_id' => 5,
                    'type_annonce' => 'OBJET',
                    'titre' => 'Panier tressé',
                    'prix_unitaire' => '24.00',
                    'disponible' => true,
                    'offre_repas_id' => null,
                    'lieu_retrait_id' => 1,
                    'zone' => 'Bruxelles',
                    'commune' => 'Bruxelles',
                    'code_postal' => '1000',
                    'adresse' => 'Adresse secrète',
                    'limite_achat' => null,
                    'debut_retrait' => '2030-01-02 17:00:00',
                    'fin_retrait' => '2030-01-02 18:00:00',
                ],
            ]),
        ]);

        $this->withToken($this->jetonPour(5))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => (string) Str::uuid(),
                'annonce_id' => 15,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tu ne peux pas acheter ta propre annonce.');

        $prop = $this->withToken($this->jetonPour(8))
            ->postJson('/api/v1/propositions', ['annonce_id' => 15, 'montant' => 20])
            ->assertCreated()
            ->json('data');

        $this->withToken($this->jetonPour(99))
            ->patchJson("/api/v1/propositions/{$prop['id']}", ['statut' => 'ACCEPTEE'])
            ->assertForbidden();
    }

    public function test_failed_meal_purchase_is_rejected_and_absent_from_purchases_list(): void
    {
        Http::fake([
            'http://catalogue.test/api/internal/v1/annonces/3*' => Http::response([
                'data' => [
                    'annonce_id' => 3,
                    'vendeur_id' => 1,
                    'type_annonce' => 'REPAS',
                    'titre' => 'Couscous maison',
                    'prix_unitaire' => '8.50',
                    'disponible' => true,
                    'offre_repas_id' => 1,
                    'portions_restantes' => 3,
                    'lieu_retrait_id' => 1,
                    'zone' => 'Namur',
                    'commune' => 'Namur',
                    'code_postal' => '5000',
                    'adresse' => 'Adresse secrète vendeur',
                    'limite_achat' => '2030-01-02 15:00:00',
                    'debut_retrait' => '2030-01-02 17:00:00',
                    'fin_retrait' => '2030-01-02 18:00:00',
                ],
            ]),
            'http://catalogue.test/api/internal/v1/disponibilite/reserver' => Http::response([
                'message' => 'Il ne reste pas assez de portions pour cette commande.',
            ], 409),
        ]);

        // Quantité supérieure aux portions connues : refus immédiat (422) sans créer de commande.
        $this->withToken($this->jetonPour(2))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => (string) Str::uuid(),
                'annonce_id' => 3,
                'offre_repas_id' => 1,
                'quantite' => 4,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Il ne reste pas assez de portions pour cette commande.');

        // Refus tardif lors de la réservation (409) : la commande échoue et n'apparaît pas dans Mes achats.
        $this->withToken($this->jetonPour(2))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => (string) Str::uuid(),
                'annonce_id' => 3,
                'offre_repas_id' => 1,
                'quantite' => 3,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Il ne reste pas assez de portions pour cette commande.');

        $this->assertDatabaseHas('commandes', [
            'acheteur_id' => 2,
            'annonce_id' => 3,
            'statut' => 'ECHOUEE',
        ]);

        $achats = $this->withToken($this->jetonPour(2))
            ->getJson('/api/v1/commandes/achats')
            ->assertOk()
            ->json('data');

        $this->assertCount(0, $achats);
    }

    public function test_scheduled_command_retries_and_confirms_pending_orders(): void
    {
        Http::fake([
            'http://catalogue.test/api/internal/v1/annonces/10*' => Http::response([
                'data' => [
                    'annonce_id' => 10,
                    'vendeur_id' => 1,
                    'type_annonce' => 'OBJET',
                    'titre' => 'Lampe artisanale',
                    'prix_unitaire' => '30.00',
                    'disponible' => true,
                    'offre_repas_id' => null,
                    'lieu_retrait_id' => 3,
                    'zone' => 'Namur',
                    'commune' => 'Namur',
                    'code_postal' => '5000',
                    'adresse' => 'Rue de Fer 12, 5000 Namur',
                    'limite_achat' => null,
                    'debut_retrait' => '2030-01-02 17:00:00',
                    'fin_retrait' => '2030-01-02 18:00:00',
                ],
            ]),
            'http://catalogue.test/api/internal/v1/disponibilite/reserver' => Http::sequence()
                ->push(['message' => 'Service indisponible'], 503)
                ->push(['data' => ['adresse' => 'Rue de Fer 12, 5000 Namur']], 200),
        ]);

        $this->withToken($this->jetonPour(2, 'Camille'))
            ->postJson('/api/v1/commandes', [
                'cle_achat' => (string) Str::uuid(),
                'annonce_id' => 10,
            ])
            ->assertStatus(503);

        $this->assertDatabaseHas('commandes', ['annonce_id' => 10, 'statut' => 'EN_COURS']);

        $this->artisan('commandes:reprendre')->assertSuccessful();

        $this->assertDatabaseHas('commandes', ['annonce_id' => 10, 'statut' => 'CONFIRMEE']);
    }
}
