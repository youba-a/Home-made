<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            if (! Schema::hasTable('propositions_prix')) {
                DB::statement("CREATE TABLE propositions_prix (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    annonce_id BIGINT UNSIGNED NOT NULL,
                    acheteur_id BIGINT UNSIGNED NOT NULL,
                    vendeur_id BIGINT UNSIGNED NOT NULL,
                    montant DECIMAL(10, 2) NOT NULL,
                    statut ENUM('EN_ATTENTE', 'ACCEPTEE', 'REFUSEE', 'CLOTUREE') NOT NULL DEFAULT 'EN_ATTENTE',
                    decision_at DATETIME NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_propositions_acheteur (acheteur_id, created_at),
                    KEY idx_propositions_vendeur (vendeur_id, statut),
                    KEY idx_propositions_annonce (annonce_id, statut),
                    CONSTRAINT chk_propositions_montant CHECK (montant > 0)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }

            if (! Schema::hasTable('commandes')) {
                DB::statement("CREATE TABLE commandes (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    cle_achat CHAR(36) NOT NULL,
                    acheteur_id BIGINT UNSIGNED NOT NULL,
                    vendeur_id BIGINT UNSIGNED NOT NULL,
                    annonce_id BIGINT UNSIGNED NOT NULL,
                    type_annonce ENUM('OBJET', 'REPAS') NOT NULL,
                    proposition_prix_id BIGINT UNSIGNED NULL,
                    offre_repas_id BIGINT UNSIGNED NULL,
                    lieu_retrait_id BIGINT UNSIGNED NOT NULL,
                    quantite INT NOT NULL,
                    prix_unitaire DECIMAL(10, 2) NOT NULL,
                    montant_total DECIMAL(20, 2) GENERATED ALWAYS AS (prix_unitaire * quantite) STORED,
                    statut ENUM('EN_COURS', 'CONFIRMEE', 'ECHOUEE') NOT NULL DEFAULT 'EN_COURS',
                    instantane_titre VARCHAR(255) NOT NULL,
                    instantane_zone VARCHAR(120) NOT NULL,
                    instantane_commune VARCHAR(120) NOT NULL,
                    instantane_code_postal VARCHAR(10) NOT NULL,
                    instantane_adresse VARCHAR(255) NOT NULL,
                    limite_achat DATETIME NULL,
                    debut_retrait DATETIME NOT NULL,
                    fin_retrait DATETIME NOT NULL,
                    parametres_achat JSON NOT NULL,
                    derniere_tentative_at DATETIME NULL,
                    erreur VARCHAR(255) NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE KEY uq_commandes_cle (cle_achat),
                    UNIQUE KEY uq_commandes_proposition (proposition_prix_id),
                    KEY idx_commandes_acheteur_date (acheteur_id, created_at),
                    KEY idx_commandes_vendeur_statut (vendeur_id, statut),
                    KEY idx_commandes_annonce (annonce_id),
                    KEY idx_commandes_offre (offre_repas_id),
                    CONSTRAINT fk_commandes_proposition FOREIGN KEY (proposition_prix_id) REFERENCES propositions_prix (id),
                    CONSTRAINT chk_commandes_quantite CHECK (quantite > 0),
                    CONSTRAINT chk_commandes_prix CHECK (prix_unitaire > 0),
                    CONSTRAINT chk_commandes_retrait CHECK (debut_retrait < fin_retrait),
                    CONSTRAINT chk_commandes_type CHECK (
                        (type_annonce = 'OBJET' AND quantite = 1 AND offre_repas_id IS NULL AND limite_achat IS NULL)
                        OR (type_annonce = 'REPAS' AND offre_repas_id IS NOT NULL
                            AND proposition_prix_id IS NULL AND limite_achat IS NOT NULL
                            AND limite_achat < debut_retrait)
                    ),
                    CONSTRAINT chk_commandes_parametres CHECK (JSON_TYPE(parametres_achat) = 'OBJECT')
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }

            return;
        }

        if (! Schema::hasTable('propositions_prix')) {
            Schema::create('propositions_prix', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('annonce_id');
                $table->unsignedBigInteger('acheteur_id');
                $table->unsignedBigInteger('vendeur_id');
                $table->decimal('montant', 10, 2);
                $table->string('statut')->default('EN_ATTENTE');
                $table->dateTime('decision_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('commandes')) {
            Schema::create('commandes', function (Blueprint $table): void {
                $table->id();
                $table->char('cle_achat', 36)->unique();
                $table->unsignedBigInteger('acheteur_id');
                $table->unsignedBigInteger('vendeur_id');
                $table->unsignedBigInteger('annonce_id');
                $table->string('type_annonce');
                $table->unsignedBigInteger('proposition_prix_id')->nullable()->unique();
                $table->unsignedBigInteger('offre_repas_id')->nullable();
                $table->unsignedBigInteger('lieu_retrait_id');
                $table->integer('quantite');
                $table->decimal('prix_unitaire', 10, 2);
                $table->decimal('montant_total', 20, 2)
                    ->storedAs('prix_unitaire * quantite');
                $table->string('statut')->default('EN_COURS');
                $table->string('instantane_titre');
                $table->string('instantane_zone', 120);
                $table->string('instantane_commune', 120);
                $table->string('instantane_code_postal', 10);
                $table->string('instantane_adresse');
                $table->dateTime('limite_achat')->nullable();
                $table->dateTime('debut_retrait');
                $table->dateTime('fin_retrait');
                $table->json('parametres_achat');
                $table->dateTime('derniere_tentative_at')->nullable();
                $table->string('erreur')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Cette migration conserve les données existantes.');
    }
};
